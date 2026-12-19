<?php
declare(strict_types=1);
namespace JaamStore\Store;

use JaamStore\Bootstrap;
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;

/**
 * The request-order cycle: one custom status, one JM tracking code, live
 * validation against WooCommerce stock, and a lookup that always matches the
 * code and the customer phone together.
 */
final class Orders
{
    public const STATUS = 'jaam-pending';
    public const STATUS_LABEL = 'در انتظار تماس و تأیید';
    public const META_CODE = '_jaam_track_code';
    public const META_PHONE = '_jaam_phone';

    public static function mode(): string
    {
        $mode = Bootstrap::settings('order')['mode'] ?? 'request';
        return $mode === 'online' ? 'online' : 'request';
    }

    /** Persian, Arabic and formatted input all end up as 09xxxxxxxxx. */
    public static function phone(string $value): string
    {
        $digits = preg_replace('/\D/', '', Normalizer::digits($value)) ?? '';
        if (preg_match('/^(?:0098|98)(9\d{9})$/', $digits, $match)) {
            return '0' . $match[1];
        }
        if (preg_match('/^9\d{9}$/', $digits)) {
            return '0' . $digits;
        }
        return $digits;
    }

    /**
     * Server side mirror of the checkout form rules. Returns either the cleaned
     * payload or the exact Persian message the customer should see.
     *
     * @return array{ok: bool, error?: string, field?: string, clean?: array}
     */
    public static function validate(array $input, ?callable $orderable = null): array
    {
        $orderable ??= [Session::class, 'productOrderable'];
        $fail = static fn(string $error, string $field): array => ['ok' => false, 'error' => $error, 'field' => $field];
        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) > 100) {
            $name = mb_substr($name, 0, 100);
        }
        if (mb_strlen($name) < 3) {
            return $fail('نام و نام خانوادگی را کامل وارد کنید.', 'name');
        }
        $phone = self::phone((string) ($input['phone'] ?? ''));
        if (!preg_match('/^09\d{9}$/', $phone)) {
            return $fail('شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.', 'phone');
        }
        $address = trim((string) ($input['address'] ?? ''));
        if (mb_strlen($address) > 500) {
            $address = mb_substr($address, 0, 500);
        }
        if (mb_strlen($address) < 10) {
            return $fail('نشانی تحویل را به صورت کامل بنویسید.', 'address');
        }
        $items = $input['items'] ?? [];
        if (!is_array($items) || !$items || count($items) > Session::LIMITS['cart']) {
            return $fail('سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', 'items');
        }
        $clean = [];
        $seen = [];
        foreach ($items as $entry) {
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;
            $quantity = is_array($entry) ? ($entry['quantity'] ?? null) : null;
            if (!is_int($id) || $id < 1 || !is_int($quantity) || $quantity < 1 || $quantity > 20) {
                return $fail('سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', 'items');
            }
            if (!$orderable($id)) {
                return $fail('سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', 'items');
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $clean[] = ['id' => $id, 'quantity' => $quantity];
        }
        return ['ok' => true, 'clean' => ['name' => $name, 'phone' => $phone, 'address' => $address, 'items' => $clean]];
    }

    /** JM + seven clock digits + four hex characters, unique on the site. */
    public static function code(?callable $taken = null): string
    {
        $taken ??= [self::class, 'codeTaken'];
        for ($try = 0; $try < 16; $try++) {
            $code = 'JM' . substr((string) time(), -7) . strtoupper(bin2hex(random_bytes(2)));
            if (!$taken($code)) {
                return $code;
            }
        }
        throw new \RuntimeException('tracking code collision');
    }

    public static function codeTaken(string $code): bool
    {
        $ids = wc_get_orders([
            'meta_key' => self::META_CODE,
            'meta_value' => $code,
            'limit' => 1,
            'return' => 'ids',
        ]);
        return !empty($ids);
    }

    /**
     * Register a real WooCommerce order from a validated request.
     *
     * @return array{code: string, id: int, redirect?: string}|\WP_Error
     */
    public static function create(array $input, string $gateway = '')
    {
        $checked = self::validate($input);
        if (!$checked['ok']) {
            return new \WP_Error('jaam_invalid', $checked['error']);
        }
        $clean = $checked['clean'];
        $online = self::mode() === 'online' && $gateway !== '';
        $order = wc_create_order([
            'status' => $online ? 'pending' : self::STATUS,
            'customer_id' => get_current_user_id(),
        ]);
        if (!$order || is_wp_error($order)) {
            return new \WP_Error('jaam_order', 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.');
        }
        $parts = preg_split('/\s+/u', $clean['name'], 2) ?: [$clean['name']];
        $order->set_billing_first_name($parts[0]);
        $order->set_billing_last_name($parts[1] ?? '');
        $order->set_billing_phone($clean['phone']);
        $order->set_billing_address_1($clean['address']);
        foreach ($clean['items'] as $line) {
            $product = wc_get_product($line['id']);
            if (!$product) {
                $order->delete(true);
                return new \WP_Error('jaam_order', 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.');
            }
            $price = ProductAdapter::price($product);
            $order->add_product($product, $line['quantity'], [
                'subtotal' => $price * $line['quantity'],
                'total' => $price * $line['quantity'],
            ]);
        }
        $order->calculate_totals();
        $code = self::code();
        $order->update_meta_data(self::META_CODE, $code);
        $order->update_meta_data(self::META_PHONE, $clean['phone']);
        $order->save();

        if ($online) {
            $gateways = function_exists('WC') && WC()->payment_gateways()
                ? WC()->payment_gateways()->get_available_payment_gateways() : [];
            if (!isset($gateways[$gateway])) {
                $order->update_status('failed', 'درگاه پرداخت انتخابی در دسترس نیست.');
                return new \WP_Error('jaam_gateway', 'درگاه پرداخت در دسترس نیست. دوباره تلاش کنید.');
            }
            $order->set_payment_method($gateways[$gateway]);
            $order->save();
            $result = $gateways[$gateway]->process_payment($order->get_id());
            if (is_array($result) && ($result['result'] ?? '') === 'success') {
                $response = ['code' => $code, 'id' => $order->get_id()];
                if (!empty($result['redirect'])) {
                    $response['redirect'] = (string) $result['redirect'];
                }
                return $response;
            }
            $order->update_status('failed', 'پرداخت ناموفق بود.');
            return new \WP_Error('jaam_payment', 'پرداخت انجام نشد. درگاه را دوباره انتخاب کنید.');
        }
        return ['code' => $code, 'id' => $order->get_id()];
    }

    /**
     * Code plus phone, or a plain WooCommerce order number plus phone.
     * Never exposes an order to a caller who only knows half of the pair.
     */
    public static function find(string $code, string $phone): ?array
    {
        $phone = self::phone($phone);
        if (!preg_match('/^09\d{9}$/', $phone)) {
            return null;
        }
        $code = Normalizer::digits(trim($code));
        $ids = [];
        if (preg_match('/^JM\d{7}[0-9A-F]{4,}$/', strtoupper($code))) {
            $ids = (array) wc_get_orders([
                'meta_key' => self::META_CODE,
                'meta_value' => strtoupper($code),
                'limit' => 1,
                'return' => 'ids',
            ]);
        } elseif (ctype_digit($code)) {
            $ids = [(int) $code];
        }
        foreach ($ids as $id) {
            $order = wc_get_order((int) $id);
            if (!$order || $order->get_status() === 'trash') {
                continue;
            }
            if (self::phone((string) $order->get_billing_phone()) !== $phone) {
                continue;
            }
            return self::present($order);
        }
        return null;
    }

    /** Live status: whatever the shop owner picked in wp-admin a second ago. */
    public static function present(\WC_Order $order): array
    {
        $status = $order->get_status();
        $created = $order->get_date_created();
        $code = (string) $order->get_meta(self::META_CODE);
        return [
            'code' => $code !== '' ? $code : '#' . $order->get_id(),
            'status' => $status,
            'label' => wc_get_order_statuses()['wc-' . $status] ?? $status,
            'created' => $created ? $created->getTimestamp() : 0,
            'total_toman' => (int) round(Normalizer::toman((float) $order->get_total())),
        ];
    }
}
