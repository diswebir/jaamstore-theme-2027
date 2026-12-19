<?php
declare(strict_types=1);
namespace JaamStore\Store;

use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;

/**
 * The only state surface the browser talks to: catalog lookup for search and
 * the compare picker, the per-device session, and the request-order API.
 * Live prices and stock are re-read on every request — the session never
 * trusts a stale number.
 */
final class Rest
{
    public const NS = 'jaamstore/v1';
    public const MAX_PAGE = 20;

    public static function boot(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        register_rest_route(self::NS, '/catalog', [
            'methods' => 'GET',
            'callback' => [self::class, 'catalog'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::NS, '/state', [
            ['methods' => 'GET', 'callback' => [self::class, 'stateGet'], 'permission_callback' => '__return_true'],
            ['methods' => 'POST', 'callback' => [self::class, 'statePost'], 'permission_callback' => '__return_true'],
        ]);
        register_rest_route(self::NS, '/orders', [
            ['methods' => 'GET', 'callback' => [self::class, 'orderGet'], 'permission_callback' => '__return_true'],
            ['methods' => 'POST', 'callback' => [self::class, 'orderPost'], 'permission_callback' => '__return_true'],
        ]);
    }

    /** Wire-format product: the same shape the reference API serves. */
    public static function shape(array $data, bool $full): array
    {
        // Session, compare, search and checkout speak toman; the catalog index stores store currency.
        $price = (int) round(Normalizer::toman((float) ($data['price'] ?? 0)));
        $regular = (int) round(Normalizer::toman((float) ($data['regular'] ?? 0)));
        $out = [
            'id' => (int) ($data['id'] ?? 0),
            'name' => (string) ($data['name'] ?? ''),
            'url' => (string) ($data['url'] ?? ''),
            'image' => (string) ($data['image'] ?? ''),
            'fallback' => (string) ($data['fallback'] ?? ''),
            'caption' => (string) ($data['caption'] ?? ''),
            'price' => $price,
            'price_toman' => $price,
            'regular_toman' => $regular > 0 ? $regular : null,
            'canOrder' => (bool) ($data['canOrder'] ?? false),
            'inStock' => (bool) ($data['available'] ?? false),
            'status' => (string) ($data['status'] ?? ''),
            'brand' => (string) ($data['brand'] ?? ''),
            'colors' => array_values((array) ($data['colors'] ?? [])),
        ];
        if ($full) {
            $out['specs'] = (array) ($data['specs'] ?? []);
            $out['groups'] = (array) ($data['groups'] ?? []);
        }
        return $out;
    }

    /** One live product read; null for anything that is not a published product. */
    public static function product(int $id, bool $full = false): ?array
    {
        if ($id < 1 || !function_exists('wc_get_product') || get_post_status($id) !== 'publish') {
            return null;
        }
        $product = wc_get_product($id);
        if (!$product) {
            return null;
        }
        $data = ProductAdapter::read($product);
        if (!$data) {
            return null;
        }
        $shape = self::shape($data, $full);
        $shape['type'] = $product->get_type();
        return $shape;
    }

    public static function catalog(\WP_REST_Request $request)
    {
        $page = self::int($request, 'page', 1, 1, 10000);
        $per = self::int($request, 'per_page', 12, 1, self::MAX_PAGE);
        // The search bar documents `limit`; keep it as an alias of per_page.
        $limit = self::arg($request, 'limit');
        if ($limit !== '') {
            $per = max(1, min(self::MAX_PAGE, (int) Normalizer::digits($limit)));
        }
        $params = [];
        $q = self::arg($request, 'q');
        if ($q === '') {
            $q = self::arg($request, 'search');
        }
        if ($q !== '') {
            $params['q'] = $q;
        }
        foreach (['category', 'brand', 'storage', 'ram', 'available'] as $key) {
            $value = self::arg($request, $key);
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        $sort = self::arg($request, 'sort');
        if (in_array($sort, ['new', 'cheap', 'expensive'], true)) {
            $params['sort'] = $sort;
        }
        $result = CollectionQuery::run($params, $page, $per, false);
        $items = [];
        foreach ($result['ids'] as $id) {
            $product = self::product((int) $id);
            if ($product !== null) {
                $items[] = $product;
            }
        }
        // Live-search category pills: up to three matching product categories.
        $categories = [];
        if ($q !== '') {
            $terms = get_terms([
                'taxonomy' => 'product_cat',
                'search' => $q,
                'hide_empty' => false,
                'number' => 3,
                'orderby' => 'count',
                'order' => 'DESC',
            ]);
            if (!is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $href = get_term_link($term);
                    $categories[] = [
                        'name' => $term->name,
                        'url' => is_wp_error($href) ? home_url('/') : $href,
                    ];
                }
            }
        }
        return self::respond([
            'items' => $items,
            'total' => (int) $result['total'],
            'pages' => (int) $result['pages'],
            'page' => $page,
            'per_page' => $per,
            'categories' => $categories,
        ]);
    }

    public static function stateGet()
    {
        $state = Session::read();
        return self::respond([
            'favorites' => self::shapedList($state['favorites'], false),
            'compare' => self::shapedList($state['compare'], true),
            'cart' => self::shapedCart($state['cart']),
        ]);
    }

    public static function statePost(\WP_REST_Request $request)
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return self::fail('درخواست نامعتبر است.', 400);
        }
        Session::write([
            'favorites' => $body['favorites'] ?? [],
            'compare' => $body['compare'] ?? [],
            'cart' => $body['cart'] ?? [],
        ]);
        // Online payments keep the WooCommerce cart as the gateway sees it.
        Session::syncWooCommerce();
        $written = Session::read();
        return self::respond([
            'ok' => true,
            'favorites' => self::shapedList($written['favorites'], false),
            'compare' => self::shapedList($written['compare'], true),
            'cart' => self::shapedCart($written['cart']),
        ]);
    }

    public static function orderGet(\WP_REST_Request $request)
    {
        $code = self::arg($request, 'code');
        $phone = self::arg($request, 'phone');
        if ($code === '' || $phone === '') {
            return self::fail('کد پیگیری و شماره موبایل را وارد کنید.', 400);
        }
        // Throttle per code + client so tracking codes cannot be guessed.
        $limit = RateLimit::guard('order-lookup:' . $code, RateLimit::identity(), 10, 300);
        if ($limit !== null) {
            return $limit;
        }
        $order = Orders::find($code, $phone);
        if ($order === null) {
            return self::fail('سفارشی با این مشخصات پیدا نشد.', 404);
        }
        return self::respond($order);
    }

    public static function orderPost(\WP_REST_Request $request)
    {
        // Spam guard: five order attempts per client per ten minutes.
        $limit = RateLimit::guard('order-create', RateLimit::identity(), 5, 600);
        if ($limit !== null) {
            return $limit;
        }
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return self::fail('درخواست نامعتبر است.', 400);
        }
        $result = Orders::create($body, self::arg($request, 'gateway'));
        if (is_wp_error($result)) {
            $status = in_array($result->get_error_code(), ['jaam_order'], true) ? 500 : 400;
            return self::fail((string) $result->get_error_message(), $status);
        }
        return self::respond($result);
    }

    /** @param array<int, mixed> $entries */
    private static function shapedList(array $entries, bool $full): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $id = is_array($entry) ? (int) ($entry['id'] ?? 0) : 0;
            $product = $id > 0 ? self::product($id, $full) : null;
            if ($product !== null) {
                $out[] = $product;
            }
        }
        return $out;
    }

    /** @param array<int, mixed> $entries */
    private static function shapedCart(array $entries): array
    {
        $out = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = (int) ($entry['id'] ?? 0);
            $product = $id > 0 ? self::product($id) : null;
            if ($product === null) {
                continue;
            }
            $product['quantity'] = (int) ($entry['quantity'] ?? 1);
            $out[] = $product;
        }
        return $out;
    }

    private static function arg(\WP_REST_Request $request, string $key): string
    {
        $value = $request->get_param($key);
        return is_scalar($value) ? trim(sanitize_text_field((string) $value)) : '';
    }

    /** $default applies when the parameter is absent or invalid; $min is only a floor (page must reach 2+). */
    private static function int(\WP_REST_Request $request, string $key, int $default, int $min, int $max): int
    {
        $value = self::arg($request, $key);
        $digits = Normalizer::digits($value);
        $number = $value === '' || !preg_match('/^\d+$/D', $digits) ? $default : (int) $digits;
        return max($min, min($max, $number));
    }

    private static function respond(array $data, int $status = 200): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    private static function fail(string $message, int $status): \WP_Error
    {
        return new \WP_Error('jaam_request', $message, ['status' => $status]);
    }
}
