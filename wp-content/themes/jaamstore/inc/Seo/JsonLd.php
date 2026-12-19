<?php
declare(strict_types=1);
namespace JaamStore\Seo;

use JaamStore\Admin\Content;
use JaamStore\Bootstrap;
use JaamStore\Store\Rest;
use JaamStore\UI\Breadcrumbs;

/**
 * Schema.org JSON-LD graphs: Store, BreadcrumbList, Product, Article and
 * FAQPage. Like Seo, everything stays silent while Yoast SEO or Rank Math
 * is active — the plugins emit their own schema.
 */
final class JsonLd
{
    public static function boot(): void
    {
        add_action('wp_head', [self::class, 'render'], 20);
    }

    public static function render(): void
    {
        if (Seo::pluginActive()) {
            return;
        }
        foreach (self::graphs() as $graph) {
            echo '<script type="application/ld+json">'
                . wp_json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)
                . "</script>\n";
        }
    }

    /** @return list<array<string, mixed>> */
    public static function graphs(): array
    {
        $graphs = [];
        if (function_exists('is_front_page') && is_front_page()) {
            $graphs[] = self::store();
        }
        $crumbs = self::breadcrumb();
        if ($crumbs !== null) {
            $graphs[] = $crumbs;
        }
        if (function_exists('is_singular') && is_singular('product')) {
            $product = self::product();
            if ($product !== null) {
                $graphs[] = $product;
            }
        }
        if (function_exists('is_singular') && is_singular('post')) {
            $article = self::article();
            if ($article !== null) {
                $graphs[] = $article;
            }
        }
        if (self::isFaqPage()) {
            $faq = self::faq();
            if ($faq !== null) {
                $graphs[] = $faq;
            }
        }
        return array_values(array_filter($graphs));
    }

    /** Store / LocalBusiness card from the classic contact + identity panels. */
    public static function store(): array
    {
        $identity = Bootstrap::settings('identity');
        $contact = Bootstrap::settings('contact');
        $social = [];
        foreach ((array) ($contact['social'] ?? []) as $row) {
            $url = is_array($row) ? trim((string) ($row['url'] ?? '')) : '';
            if ($url !== '') {
                $social[] = $url;
            }
        }
        $phone = trim((string) ($contact['mobile'] ?? ''));
        $landline = trim((string) ($contact['phone'] ?? ''));
        $graph = [
            '@context' => 'https://schema.org',
            '@type' => 'Store',
            'name' => trim((string) ($identity['name'] ?? '')),
            'url' => home_url('/'),
            'logo' => trim((string) ($identity['logo'] ?? $identity['favicon'] ?? '')),
            'telephone' => $phone !== '' ? $phone : $landline,
            'email' => trim((string) ($contact['email'] ?? '')),
            'address' => trim((string) ($contact['address'] ?? '')),
            'postalCode' => trim((string) ($contact['postal'] ?? '')),
            'inLanguage' => 'fa',
        ];
        if ($social !== []) {
            $graph['sameAs'] = $social;
        }
        return array_filter($graph, static fn ($value): bool => $value !== '' && $value !== null);
    }

    /** BreadcrumbList mirroring the on-page `Crumbs` trail. */
    public static function breadcrumb(): ?array
    {
        if (function_exists('is_front_page') && is_front_page()) {
            return null;
        }
        $context = function_exists('get_queried_object') ? get_queried_object() : null;
        $trail = Breadcrumbs::trail($context, '');
        $items = [];
        $position = 1;
        foreach ($trail as $entry) {
            $label = is_array($entry) ? trim((string) ($entry[0] ?? '')) : trim((string) $entry);
            $url = is_array($entry) ? (string) ($entry[1] ?? '') : '';
            if ($label === '') {
                continue;
            }
            $item = ['@type' => 'ListItem', 'position' => $position++, 'name' => $label];
            if ($url !== '') {
                $item['item'] = $url;
            }
            $items[] = $item;
        }
        if (count($items) < 2) {
            return null;
        }
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /** Product graph with brand, SKU, gallery and toman→rial offer pricing. */
    public static function product(): ?array
    {
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        $data = Rest::product($id, true);
        if ($data === null) {
            return null;
        }
        $images = [];
        if (function_exists('get_the_post_thumbnail_url')) {
            $cover = get_the_post_thumbnail_url($id, 'large');
            if (is_string($cover) && $cover !== '') {
                $images[] = $cover;
            }
        }
        if (function_exists('wc_get_product')) {
            $product = wc_get_product($id);
            if ($product && method_exists($product, 'get_gallery_image_ids')) {
                foreach ((array) $product->get_gallery_image_ids() as $imageId) {
                    $url = wp_get_attachment_image_url((int) $imageId, 'large');
                    if (is_string($url) && $url !== '') {
                        $images[] = $url;
                    }
                }
            }
        }
        $sku = (string) get_post_meta($id, '_sku', true);
        $toman = (int) ($data['price_toman'] ?? 0);
        // The graph speaks the store's own currency: IRR stores price in rials (toman × 10).
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'IRR';
        $amount = $currency === 'IRR' ? $toman * 10 : $toman;
        $graph = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) ($data['name'] ?? ''),
            'url' => (string) ($data['url'] ?? ''),
            'description' => Seo::description(),
            'offers' => [
                '@type' => 'Offer',
                'price' => (string) $amount,
                'priceCurrency' => $currency,
                'availability' => 'https://schema.org/'
                    . (!empty($data['inStock']) ? 'InStock' : 'OutOfStock'),
                'url' => (string) ($data['url'] ?? ''),
            ],
        ];
        $brand = (string) ($data['brand'] ?? '');
        if ($brand !== '') {
            $graph['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }
        if ($sku !== '') {
            $graph['sku'] = $sku;
        }
        if ($images !== []) {
            $graph['image'] = array_values(array_unique($images));
        }
        return array_filter($graph, static fn ($value): bool => $value !== '' && $value !== null && $value !== []);
    }

    /** Article graph for magazine posts. */
    public static function article(): ?array
    {
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        $post = get_post($id);
        if (!$post || $post->post_type !== 'post') {
            return null;
        }
        $identity = Bootstrap::settings('identity');
        $published = trim((string) ($post->post_date_gmt ?? ''));
        $modified = trim((string) ($post->post_modified_gmt ?? ''));
        $graph = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => wp_strip_all_tags((string) $post->post_title),
            'inLanguage' => 'fa',
            'author' => [
                '@type' => 'Person',
                'name' => get_the_author_meta('display_name', (int) $post->post_author),
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => trim((string) ($identity['name'] ?? '')),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => trim((string) ($identity['logo'] ?? '')),
                ],
            ],
        ];
        $url = get_permalink($id);
        if ($url) {
            $graph['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => (string) $url];
        }
        if ($published !== '' && $published !== '0000-00-00 00:00:00') {
            $graph['datePublished'] = gmdate('c', (int) strtotime($published . ' UTC'));
        }
        if ($modified !== '' && $modified !== '0000-00-00 00:00:00') {
            $graph['dateModified'] = gmdate('c', (int) strtotime($modified . ' UTC'));
        }
        if (function_exists('get_the_post_thumbnail_url')) {
            $image = get_the_post_thumbnail_url($id, 'large');
            if (is_string($image) && $image !== '') {
                $graph['image'] = $image;
            }
        }
        return array_filter($graph, static fn ($value): bool => $value !== '' && $value !== null);
    }

    /** FAQPage from the classic repeater of the services FAQ page. */
    public static function faq(): ?array
    {
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        $data = Content::service($id);
        $entities = [];
        foreach ((array) ($data['faq'] ?? []) as $section) {
            foreach ((array) ($section['questions'] ?? []) as $question) {
                $title = trim((string) ($question['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $entities[] = [
                    '@type' => 'Question',
                    'name' => $title,
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => wp_strip_all_tags((string) ($question['answer'] ?? '')),
                    ],
                ];
            }
        }
        if ($entities === []) {
            return null;
        }
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        ];
    }

    private static function isFaqPage(): bool
    {
        if (!function_exists('is_singular') || !is_singular('page')) {
            return false;
        }
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        $slug = basename((string) get_page_template_slug($id), '.php');
        return $slug === 'template-faq';
    }
}
