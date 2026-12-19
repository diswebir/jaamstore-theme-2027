<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Options\Grapheme;

/**
 * Mode-1 order body validation (phase 6 doc 03 §4.1, governing
 * 00/04 §5 /orders row). Pure: the caller supplies the WooCommerce
 * IR state list and whether terms/note are panel-enabled, so the
 * exact field rules unit-test without WordPress. Unknown keys and
 * wrong types are field errors, never silently ignored (§5.1:
 * price/total/stock from the client are never accepted).
 */
final class OrderInput
{
    /** Body keys of the governing schema; anything else is rejected. */
    public const KEYS = [
        'name', 'mobile', 'province', 'city', 'postcode', 'address',
        'note', 'email', 'shipping_method', 'coupon', 'terms_accepted',
        'honeypot', 'form_token',
    ];

    /** Grapheme caps (§10: counted in graphemes, not bytes). */
    public const CAPS = [
        'name' => 80, 'city' => 60, 'address' => 300, 'note' => 500,
        'email' => 254, 'coupon' => 64, 'shipping_method' => 64,
    ];

    /**
     * Normalize an Iranian mobile to 09xxxxxxxxx: Persian/Arabic
     * digits to Latin, every WooCommerce-allowed phone separator
     * dropped (whitespace incl. tab, . / _ # - parentheses;
     * WC_Validation::is_phone_format, phase6 fix3 #6 — a dotted
     * form must not zero the guest identity), +98/0098/98 prefix
     * folded. Returns '' when the result is not a valid mobile.
     * The one normalizer for order, trace and coupon identity.
     */
    public static function normalizeMobile(string $raw): string
    {
        $digits = strtr(trim($raw), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $digits = preg_replace('/[\s.\/_#()\-]/', '', $digits) ?? '';
        if (str_starts_with($digits, '+98')) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '0098')) {
            $digits = '0' . substr($digits, 4);
        } elseif (preg_match('/^98(9\d{9})$/', $digits, $m)) {
            $digits = '0' . $m[1];
        }
        return preg_match('/^09\d{9}$/', $digits) ? $digits : '';
    }

    /** Latin digits only (postcode, tracking code display). */
    public static function latinDigits(string $raw): string
    {
        return strtr($raw, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    /**
     * Validate + normalize the /orders body.
     *
     * @param array<string,mixed> $body decoded JSON body
     * @param array<string,string> $states Woo IR state code => label
     * @param array{terms_required?:bool,note_enabled?:bool} $opts
     * @return array{ok:bool,fields:array<string,string>,data:array<string,mixed>}
     */
    public static function validate(array $body, array $states, array $opts = []): array
    {
        $fields = [];
        foreach (array_keys($body) as $key) {
            if (!in_array($key, self::KEYS, true)) {
                $fields[(string) $key] = 'این فیلد پذیرفته نیست.';
            }
        }
        $text = static function (string $key) use ($body, &$fields): string {
            $value = $body[$key] ?? '';
            if (null === $value) {
                return '';
            }
            if (!is_string($value)) {
                $fields[$key] = 'مقدار این فیلد معتبر نیست.';
                return '';
            }
            // Name/address take no HTML (§4.1): tags are an error,
            // not something to strip silently into another value.
            if (str_contains($value, '<') || str_contains($value, '>')) {
                $fields[$key] = 'در این فیلد نشانه‌گذاری مجاز نیست.';
            }
            return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        };

        $data = [];
        $data['name'] = $text('name');
        if ('' === $data['name']) {
            $fields['name'] = 'نام و نام خانوادگی را بنویسید.';
        }
        $data['mobile'] = self::normalizeMobile($text('mobile'));
        if ('' === $data['mobile']) {
            $fields['mobile'] = 'شماره موبایل معتبر نیست؛ نمونه: 09123456789';
        }
        $data['province'] = $text('province');
        if (!isset($states[$data['province']])) {
            $fields['province'] = 'استان را از فهرست انتخاب کنید.';
        }
        $data['city'] = $text('city');
        if ('' === $data['city']) {
            $fields['city'] = 'شهر را بنویسید.';
        }
        $postcode = self::latinDigits(str_replace([' ', '-'], '', $text('postcode')));
        $data['postcode'] = $postcode;
        if ('' !== $postcode && !preg_match('/^\d{10}$/', $postcode)) {
            $fields['postcode'] = 'کدپستی باید ۱۰ رقم باشد.';
        }
        $data['address'] = $text('address');
        if ('' === $data['address']) {
            $fields['address'] = 'نشانی کامل را بنویسید.';
        }
        $data['note'] = !empty($opts['note_enabled']) ? $text('note') : '';
        if (empty($opts['note_enabled']) && '' !== $text('note')) {
            // Note disabled in panel: a sent note is dropped, not
            // stored — the form never promised it (§4.1).
            $data['note'] = '';
        }
        $email = strtolower($text('email'));
        $data['email'] = $email;
        if ('' !== $email
            && (false === filter_var($email, FILTER_VALIDATE_EMAIL)
                || str_contains($email, "\r") || str_contains($email, "\n"))) {
            $fields['email'] = 'ایمیل معتبر نیست.';
        }
        $data['shipping_method'] = $text('shipping_method');
        if ('' !== $data['shipping_method']
            && !preg_match('/^[A-Za-z0-9_-]+:\d+$/', $data['shipping_method'])) {
            $fields['shipping_method'] = 'روش ارسال معتبر نیست؛ دوباره انتخاب کنید.';
        }
        // Coupon code is normalized the WooCommerce way (lowercase
        // compare) but kept as sent for the coupon line item.
        $data['coupon'] = $text('coupon');
        $data['honeypot'] = is_string($body['honeypot'] ?? null)
            ? (string) $body['honeypot'] : '';
        $data['form_token'] = is_string($body['form_token'] ?? null)
            ? (string) $body['form_token'] : '';
        $terms = $body['terms_accepted'] ?? null;
        $data['terms_accepted'] = true === $terms;
        if (!empty($opts['terms_required']) && true !== $terms) {
            $fields['terms_accepted'] = 'پذیرش شرایط فروشگاه لازم است.';
        }
        foreach (self::CAPS as $key => $cap) {
            if (isset($data[$key]) && is_string($data[$key])
                && Grapheme::length($data[$key]) > $cap) {
                $fields[$key] = 'این فیلد بیش از حد مجاز طولانی است.';
            }
        }
        return ['ok' => [] === $fields, 'fields' => $fields, 'data' => $data];
    }

    /** Split a full name into Woo first/last (last word = family). */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        if (count($parts) < 2) {
            return [trim($name), ''];
        }
        $last = (string) array_pop($parts);
        return [implode(' ', $parts), $last];
    }
}
