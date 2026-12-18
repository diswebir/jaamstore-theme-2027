<?php
declare(strict_types=1);

namespace JaamStoreCore\Meta;

/**
 * Typed meta registry (JS-P2-T25, T39-T46).
 *
 * Single owner of every `_jaam_*` meta key from plan phase-2 steps 2/3:
 * type, default, grapheme/item caps (canon table 01 §3.2), sensitivity.
 * Unregistered keys are never written. Overflow on save is REJECTED
 * (never silently truncated); only the decoder may truncate legacy /
 * corrupt stored data, and then only with an explicit warning.
 * Empty value = unset (saver deletes the row), except booleans whose
 * default is true (`store_false`), where false must be stored.
 */
final class MetaRegistry
{
    /** @return array<string,array<string,mixed>> key => definition */
    public static function definitions(): array
    {
        return [
            // ---- Product (02 §4) ----
            '_jaam_short_name' => ['type' => 'string', 'context' => 'product', 'default' => '', 'max' => 80, 'soft_warn' => 60, 'label' => 'نام کوتاه نمایشی'],
            '_jaam_caption' => ['type' => 'string', 'context' => 'product', 'default' => '', 'max' => 80, 'label' => 'زیرعنوان کارت'],
            '_jaam_price_mode' => ['type' => 'enum', 'context' => 'product', 'default' => 'auto', 'options' => ['auto', 'inquiry'], 'label' => 'حالت قیمت و خرید'],
            '_jaam_colors' => ['type' => 'colors', 'context' => 'product', 'default' => [], 'max_items' => 12, 'label' => 'رنگ‌بندی محصول'],
            '_jaam_warranty' => ['type' => 'string', 'context' => 'product', 'default' => '', 'max' => 160, 'label' => 'گارانتی'],
            '_jaam_in_box' => ['type' => 'string', 'context' => 'product', 'default' => '', 'max' => 240, 'label' => 'اقلام همراه'],
            '_jaam_custom_specs' => ['type' => 'specs', 'context' => 'product', 'default' => [], 'max_items' => 60, 'label' => 'مشخصات فنی'],
            // Governing manual brand (00/04 §7, JS-P3-T06): the
            // metabox writes ONLY this term id; the phase-2
            // _jaam_brand_key is legacy read-fallback in the index
            // source, never written again. 0/empty = automatic.
            '_jaam_brand_term_id' => ['type' => 'int', 'context' => 'product', 'default' => null, 'min' => 0, 'max_value' => 2147483647, 'label' => 'برند محصول'],
            // ---- Product category term (02 §5) ----
            '_jaam_cat_art' => ['type' => 'image', 'context' => 'term', 'default' => null, 'label' => 'تصویر گرافیکی دسته'],
            '_jaam_orb_style' => ['type' => 'enum', 'context' => 'term', 'default' => 'default', 'options' => ['default', 'orange', 'blue', 'dark', 'cream', 'green', 'lilac'], 'label' => 'استایل پس‌زمینه گوی'],
            '_jaam_orb_cord' => ['type' => 'bool', 'context' => 'term', 'default' => false, 'label' => 'سیم مکمل شارژر'],
            '_jaam_fallback_img' => ['type' => 'image', 'context' => 'term', 'default' => null, 'label' => 'تصویر پیش‌فرض محصولات بدون عکس'],
            '_jaam_short_label' => ['type' => 'string', 'context' => 'term', 'default' => '', 'max' => 32, 'label' => 'عنوان کوتاه دسته'],
            '_jaam_show_in_orbs' => ['type' => 'bool', 'context' => 'term', 'default' => false, 'label' => 'نمایش در گوی‌های صفحه اصلی'],
            '_jaam_orb_order' => ['type' => 'int', 'context' => 'term', 'default' => null, 'min' => 0, 'max_value' => 999, 'label' => 'ترتیب نمایش گوی'],
            // ---- Magazine article (03 §3) ----
            '_jaam_is_featured_post' => ['type' => 'bool', 'context' => 'post', 'default' => false, 'label' => 'مقاله ویژه'],
            '_jaam_menu_short_title' => ['type' => 'string', 'context' => 'post', 'default' => '', 'max' => 64, 'label' => 'عنوان کوتاه مگامنو'],
            '_jaam_reading_time' => ['type' => 'int', 'context' => 'post', 'default' => null, 'min' => 1, 'max_value' => 600, 'label' => 'زمان مطالعه (دقیقه)'],
            '_jaam_enable_toc' => ['type' => 'bool', 'context' => 'post', 'default' => true, 'store_false' => true, 'label' => 'فهرست مطالب خودکار'],
            // ---- Service pages (03 §4) ----
            '_jaam_faq_sections' => ['type' => 'faq', 'context' => 'page', 'default' => [], 'max_items' => 12, 'label' => 'بخش‌های سوالات متداول'],
            '_jaam_terms_notice' => ['type' => 'string', 'context' => 'page', 'default' => '', 'max' => 400, 'label' => 'متن کادر هشدار قوانین', 'guard' => 'manage_options'],
            '_jaam_terms_items' => ['type' => 'terms', 'context' => 'page', 'default' => [], 'max_items' => 60, 'label' => 'بندهای قوانین', 'guard' => 'manage_options'],
            '_jaam_licenses_title' => ['type' => 'string', 'context' => 'page', 'default' => 'مجوزهای شرکت همراه جم اسپادانا', 'max' => 80, 'label' => 'عنوان کارت مجوزها'],
            '_jaam_licenses_desc' => ['type' => 'string', 'context' => 'page', 'default' => '', 'max' => 400, 'label' => 'متن توضیحی مجوزها'],
            '_jaam_trust_badges' => ['type' => 'badges', 'context' => 'page', 'default' => [], 'max_items' => 6, 'label' => 'نمادهای اعتماد (ساختاریافته)'],
            '_jaam_trust_badge_raw' => ['type' => 'badge_raw', 'context' => 'page', 'default' => null, 'sensitive' => true, 'label' => 'کد نماد اعتماد'],
            '_jaam_license_images' => ['type' => 'images', 'context' => 'page', 'default' => [], 'max_items' => 6, 'label' => 'تصاویر مجوز'],
            '_jaam_contact_store_image' => ['type' => 'image', 'context' => 'page', 'default' => null, 'label' => 'تصویر کارت فروشگاه', 'guard' => 'manage_options'],
            '_jaam_contact_map_iframe' => ['type' => 'map_iframe', 'context' => 'page', 'default' => null, 'sensitive' => true, 'label' => 'نقشه فروشگاه'],
            '_jaam_contact_hours' => ['type' => 'string', 'context' => 'page', 'default' => '', 'max' => 120, 'label' => 'ساعت کاری', 'guard' => 'manage_options'],
            '_jaam_contact_channels' => ['type' => 'channels', 'context' => 'page', 'default' => [], 'max_items' => 12, 'label' => 'کانال‌ها و شعب', 'guard' => 'manage_options'],
        ];
    }

    public static function has(string $key): bool
    {
        return isset(self::definitions()[$key]);
    }

    /** @return array<string,mixed>|null */
    public static function definition(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    /** @return string[] */
    public static function keysFor(string $context): array
    {
        $keys = [];
        foreach (self::definitions() as $key => $def) {
            if ($context === $def['context']) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /** Unicode grapheme-cluster length after NFC (single impl). */
    public static function graphemeLength(string $text): int
    {
        return \JaamStoreCore\Options\Grapheme::length($text);
    }

    public static function graphemeSlice(string $text, int $max): string
    {
        return \JaamStoreCore\Options\Grapheme::truncate($text, $max);
    }

    private static function nfc(string $text): string
    {
        return \JaamStoreCore\Options\Grapheme::nfc($text);
    }

    public static function validate(string $key, mixed $value): array
    {
        $def = self::definition($key);
        if (null === $def) {
            return self::fail('meta_unknown_field');
        }
        $label = (string) $def['label'];
        switch ($def['type']) {
            case 'string':
                if (!is_string($value) && !is_numeric($value)) {
                    return self::fail('meta_must_be_text', ['label' => $label]);
                }
                $value = trim(self::nfc((string) $value));
                if (preg_match('/<[^>]+>/', $value)) {
                    return self::fail('meta_html_forbidden', ['label' => $label]);
                }
                if ('' === $value) {
                    return self::ok(null);
                }
                $len = self::graphemeLength($value);
                if ($len > (int) $def['max']) {
                    return self::fail('meta_too_long', ['label' => $label, 'max' => (int) $def['max'], 'len' => $len]);
                }
                $warnings = [];
                if (isset($def['soft_warn']) && $len > (int) $def['soft_warn']) {
                    $warnings[] = \JaamStoreCore\Support\ErrorMessages::message('meta_soft_warn', ['label' => $label, 'max' => (int) $def['soft_warn']]);
                }
                return self::ok($value, $warnings);
            case 'enum':
                $value = is_string($value) ? trim($value) : '';
                if (!in_array($value, $def['options'], true)) {
                    return self::fail('meta_invalid_choice', ['label' => $label]);
                }
                return self::ok($value === $def['default'] ? null : $value);
            case 'bool':
                $bool = self::toBool($value);
                if (null === $bool) {
                    return self::fail('meta_invalid_value', ['label' => $label]);
                }
                if (!$bool && empty($def['store_false'])) {
                    return self::ok(null);
                }
                return self::ok($bool ? 1 : 0);
            case 'int':
                if ('' === $value || null === $value) {
                    return self::ok(null);
                }
                if (is_string($value)) {
                    $value = trim(strtr($value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
                }
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
                    return self::fail('meta_must_be_int', ['label' => $label]);
                }
                $int = (int) $value;
                if ($int < (int) $def['min'] || $int > (int) $def['max_value']) {
                    return self::fail('meta_out_of_range', ['label' => $label, 'min' => (int) $def['min'], 'max' => (int) $def['max_value']]);
                }
                return self::ok($int);
            case 'colors':
                return self::validateColors($value, (int) $def['max_items']);
            case 'specs':
                return self::validateSpecs($value, (int) $def['max_items']);
            case 'image':
                return self::validateImage($value, $label);
            case 'images':
                if (!is_array($value)) {
                    return self::fail('meta_image_invalid', ['label' => $label]);
                }
                if (count($value) > (int) $def['max_items']) {
                    return self::fail('meta_too_many_images', ['label' => $label, 'max' => (int) $def['max_items']]);
                }
                $out = [];
                foreach ($value as $row) {
                    $r = self::validateImage($row, $label);
                    if (!$r['ok']) {
                        return $r;
                    }
                    if (null !== $r['value']) {
                        $out[] = $r['value'];
                    }
                }
                return self::ok([] === $out ? null : $out);
            case 'faq':
                return self::validateFaq($value, (int) $def['max_items']);
            case 'terms':
                return self::validateTerms($value, (int) $def['max_items']);
            case 'badges':
                return self::validateBadges($value, (int) $def['max_items']);
            case 'badge_raw':
                if (null === $value || '' === $value || [] === $value) {
                    return self::ok(null);
                }
                if (is_array($value)) {
                    // Stored struct round-trip (fix-round-2
                    // integration, live-found): the extracted
                    // struct is what update_post_meta stores, so
                    // the register_post_meta sanitize callback and
                    // decode() re-validate the STRUCT, not raw
                    // code. Re-judge it against the same allowlist;
                    // never silently null a valid stored badge.
                    $href = is_string($value['href'] ?? null) ? trim($value['href']) : '';
                    $img = is_string($value['img_src'] ?? null) ? trim($value['img_src']) : '';
                    $provider = TrustBadgeExtractor::providerForUrl($href);
                    if (null === $provider
                        || !TrustBadgeExtractor::urlAllowedFor($provider, $img)
                        || preg_match('/\.svg(\?|#|$)/i', $img)) {
                        return self::fail('meta_badge_rejected');
                    }
                    $alt = is_string($value['alt'] ?? null)
                        ? trim(strip_tags($value['alt'])) : '';
                    if (self::graphemeLength($alt) > 160) {
                        $alt = self::graphemeSlice($alt, 160);
                    }
                    return self::ok(['href' => $href, 'img_src' => $img,
                        'alt' => $alt, 'provider' => $provider]);
                }
                if (!is_string($value) || '' === trim($value)) {
                    return self::ok(null);
                }
                $extracted = TrustBadgeExtractor::extract($value);
                if (null === $extracted) {
                    return self::fail('meta_badge_rejected');
                }
                return self::ok($extracted);
            case 'map_iframe':
                if (null === $value || '' === $value || [] === $value) {
                    return self::ok(null);
                }
                if (is_array($value)) {
                    // Stored ['src' => …] struct round-trip, same
                    // live-found sanitize/decode path as badge_raw.
                    $value = is_string($value['src'] ?? null) ? $value['src'] : '';
                    if ('' === trim($value)) {
                        return self::fail('meta_map_rejected');
                    }
                }
                if (!is_string($value) || '' === trim($value)) {
                    return self::ok(null);
                }
                $src = TrustBadgeExtractor::mapIframeSrc($value);
                if (null === $src) {
                    return self::fail('meta_map_rejected');
                }
                return self::ok(['src' => $src]);
            case 'channels':
                return self::validateChannels($value, (int) $def['max_items']);
        }
        return self::fail('meta_unknown_type');
    }

    /**
     * Decode stored (possibly corrupt/legacy) data. Never throws:
     * bad shape falls back to the field default, other fields are
     * unaffected, every repair is reported as a Persian warning.
     *
     * @return array{value:mixed,warnings:string[]}
     */
    public static function decode(string $key, mixed $raw): array
    {
        $def = self::definition($key);
        if (null === $def) {
            return ['value' => null, 'warnings' => [\JaamStoreCore\Support\ErrorMessages::message('meta_unknown_key_ignored')]];
        }
        $label = (string) $def['label'];
        if ('' === $raw || null === $raw) {
            return ['value' => $def['default'], 'warnings' => []];
        }
        $result = self::validate($key, $raw);
        if ($result['ok']) {
            $value = $result['value'];
            if (null === $value) {
                // Stored default/empty: present the effective default,
                // except bool store_false where 0 is meaningful.
                $value = ('bool' === $def['type'] && !empty($def['store_false']))
                    ? false : $def['default'];
            } elseif ('bool' === $def['type']) {
                $value = (bool) $value;
            }
            return ['value' => $value, 'warnings' => $result['warnings']];
        }
        // Corrupt/legacy: repair what is safely repairable, warn loudly.
        if ('string' === $def['type'] && is_string($raw)) {
            $clean = trim(strip_tags(self::nfc($raw)));
            $before = self::graphemeLength($clean);
            if ($before > (int) $def['max']) {
                return [
                    'value' => self::graphemeSlice($clean, (int) $def['max']),
                    'warnings' => [\JaamStoreCore\Support\ErrorMessages::message('meta_stored_truncated', ['label' => $label, 'before' => $before, 'max' => (int) $def['max']])],
                ];
            }
            return ['value' => '' === $clean ? $def['default'] : $clean,
                'warnings' => [\JaamStoreCore\Support\ErrorMessages::message('meta_stored_cleaned', ['label' => $label])]];
        }
        if (in_array($def['type'], ['colors', 'specs', 'faq', 'terms', 'badges', 'channels', 'images'], true) && is_array($raw)) {
            // Drop invalid rows one by one; keep the healthy rest.
            $kept = [];
            $dropped = 0;
            foreach ($raw as $row) {
                $single = self::validate($key, [$row]);
                if ($single['ok'] && is_array($single['value']) && [] !== $single['value']) {
                    $kept[] = $single['value'][0];
                } elseif ('faq' === $def['type']) {
                    $dropped++;
                } else {
                    $dropped++;
                }
            }
            $max = (int) ($def['max_items'] ?? PHP_INT_MAX);
            if (count($kept) > $max) {
                $dropped += count($kept) - $max;
                $kept = array_slice($kept, 0, $max);
            }
            $warnings = $dropped > 0
                ? [\JaamStoreCore\Support\ErrorMessages::message('meta_stored_rows_dropped', ['label' => $label, 'dropped' => $dropped])]
                : [];
            return ['value' => $kept, 'warnings' => $warnings];
        }
        return [
            'value' => $def['default'],
            'warnings' => [\JaamStoreCore\Support\ErrorMessages::message('meta_stored_defaulted', ['label' => $label])],
        ];
    }

    // ---------- row validators ----------

    private static function validateColors(mixed $value, int $max): array
    {
        if (!is_array($value)) {
            return self::fail('meta_colors_invalid');
        }
        $rows = array_values(array_filter($value, static fn ($r) => is_array($r)
            && ('' !== trim((string) ($r['name'] ?? '')) || '' !== trim((string) ($r['hex'] ?? '')))));
        if (count($rows) > $max) {
            return self::fail('meta_colors_too_many', ['max' => $max]);
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $name = trim(self::nfc((string) ($row['name'] ?? '')));
            $hex = strtolower(trim((string) ($row['hex'] ?? '')));
            if ('' === $name) {
                return self::fail('meta_color_name_required', ['row' => $i + 1]);
            }
            if (self::graphemeLength($name) > 32) {
                return self::fail('meta_color_name_too_long', ['row' => $i + 1]);
            }
            if (!preg_match('/^#[0-9a-f]{6}$/', $hex)) {
                return self::fail('meta_color_code_invalid', ['row' => $i + 1]);
            }
            $out[] = ['name' => $name, 'hex' => $hex];
        }
        return self::ok([] === $out ? null : $out);
    }

    private static function validateSpecs(mixed $value, int $max): array
    {
        if (!is_array($value)) {
            return self::fail('meta_specs_invalid');
        }
        $rows = array_values(array_filter($value, static fn ($r) => is_array($r)
            && ('' !== trim((string) ($r['key'] ?? '')) || '' !== trim((string) ($r['value'] ?? '')))));
        if (count($rows) > $max) {
            return self::fail('meta_specs_too_many', ['max' => $max]);
        }
        $out = [];
        $seen = [];
        $warnings = [];
        foreach ($rows as $i => $row) {
            $group = trim(self::nfc((string) ($row['group'] ?? '')));
            $k = trim(self::nfc((string) ($row['key'] ?? '')));
            $v = trim(self::nfc((string) ($row['value'] ?? '')));
            if ('' === $k || '' === $v) {
                return self::fail('meta_spec_row_incomplete', ['row' => $i + 1]);
            }
            if (self::graphemeLength($group) > 48 || self::graphemeLength($k) > 64 || self::graphemeLength($v) > 240) {
                return self::fail('meta_spec_too_long', ['row' => $i + 1]);
            }
            if (isset($seen[$k])) {
                $warnings[] = \JaamStoreCore\Support\ErrorMessages::message('meta_spec_duplicate_key', ['key' => $k]);
            }
            $seen[$k] = true;
            $out[] = ['group' => '' === $group ? 'سایر مشخصات' : $group, 'key' => $k, 'value' => $v];
        }
        return self::ok([] === $out ? null : $out, $warnings);
    }

    private static function validateImage(mixed $value, string $label): array
    {
        if (null === $value || '' === $value || [] === $value) {
            return self::ok(null);
        }
        if (is_numeric($value)) {
            $value = ['id' => (int) $value];
        }
        if (!is_array($value)) {
            return self::fail('meta_image_invalid', ['label' => $label]);
        }
        $id = isset($value['id']) && is_numeric($value['id']) ? (int) $value['id'] : 0;
        // Precedence (fix round 2, ux §2): attachment beats preset;
        // a submitted pair stores the attachment only.
        $preset = $id > 0 ? '' : trim((string) ($value['preset'] ?? ''));
        if ('' !== $preset && !preg_match('/^[a-z0-9][a-z0-9_-]*\.(webp|png|jpg|jpeg)$/', $preset)) {
            return self::fail('meta_image_preset_invalid', ['label' => $label]);
        }
        if ($id <= 0 && '' === $preset) {
            return self::ok(null);
        }
        if ($id > 0) {
            $gate = AttachmentGate::check($id, false);
            if (null !== $gate) {
                return self::fail('meta_image_gate_invalid', ['label' => $label, 'gate' => $gate]);
            }
        }
        $alt = trim(self::nfc((string) ($value['alt'] ?? '')));
        $decorative = true === self::toBool($value['decorative'] ?? false);
        if (!$decorative && '' === $alt) {
            return self::fail('meta_image_alt_required', ['label' => $label]);
        }
        if (self::graphemeLength($alt) > 160) {
            return self::fail('meta_image_alt_too_long', ['label' => $label]);
        }
        $fx = $value['focal_x'] ?? 50;
        $fy = $value['focal_y'] ?? 50;
        foreach ([$fx, $fy] as $f) {
            if (!is_numeric($f) || (int) $f < 0 || (int) $f > 100) {
                return self::fail('meta_image_focal_range', ['label' => $label]);
            }
        }
        return self::ok([
            'id' => $id, 'preset' => $preset, 'alt' => $alt,
            'decorative' => $decorative,
            'focal_x' => (int) $fx, 'focal_y' => (int) $fy,
        ]);
    }

    private static function validateFaq(mixed $value, int $maxSections): array
    {
        if (!is_array($value)) {
            return self::fail('meta_faq_invalid');
        }
        $sections = array_values(array_filter($value, static fn ($s) => is_array($s)
            && ('' !== trim((string) ($s['title'] ?? '')) || !empty($s['items']))));
        if (count($sections) > $maxSections) {
            return self::fail('meta_faq_too_many_sections', ['max' => $maxSections]);
        }
        $out = [];
        $warnings = [];
        foreach ($sections as $si => $section) {
            $title = trim(self::nfc((string) ($section['title'] ?? '')));
            if (self::graphemeLength($title) > 120) {
                return self::fail('meta_faq_section_title_too_long');
            }
            $items = is_array($section['items'] ?? null) ? array_values($section['items']) : [];
            $items = array_values(array_filter($items, static fn ($r) => is_array($r)
                && ('' !== trim((string) ($r['question'] ?? '')) || '' !== trim((string) ($r['answer'] ?? '')))));
            if (count($items) > 30) {
                return self::fail('meta_faq_too_many_questions');
            }
            $rows = [];
            foreach ($items as $row) {
                $q = trim(self::nfc((string) ($row['question'] ?? '')));
                $a = trim((string) ($row['answer'] ?? ''));
                if (self::graphemeLength($q) > 160) {
                    return self::fail('meta_faq_question_too_long');
                }
                if (self::graphemeLength(strip_tags($a)) > 2000) {
                    return self::fail('meta_faq_answer_too_long');
                }
                if ('' === $q) {
                    return self::fail('meta_faq_question_empty');
                }
                if ('' === trim(strip_tags($a))) {
                    // Canon 01 §3.2: saved as draft, not published/schema.
                    $warnings[] = \JaamStoreCore\Support\ErrorMessages::message('meta_faq_no_answer', ['question' => $q]);
                }
                $rows[] = ['question' => $q, 'answer' => self::limitedHtml($a)];
            }
            if ('' !== $title || [] !== $rows) {
                $out[] = ['title' => $title, 'items' => $rows];
            }
        }
        return self::ok([] === $out ? null : $out, $warnings);
    }

    private static function validateTerms(mixed $value, int $max): array
    {
        if (!is_array($value)) {
            return self::fail('meta_terms_invalid');
        }
        $rows = array_values(array_filter($value, static fn ($r) => is_array($r)
            && ('' !== trim((string) ($r['title'] ?? '')) || '' !== trim((string) ($r['body'] ?? '')))));
        if (count($rows) > $max) {
            return self::fail('meta_terms_too_many', ['max' => $max]);
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $title = trim(self::nfc((string) ($row['title'] ?? '')));
            $body = trim((string) ($row['body'] ?? ''));
            if ('' === $title || '' === trim(strip_tags($body))) {
                return self::fail('meta_term_incomplete', ['row' => $i + 1]);
            }
            if (self::graphemeLength($title) > 120 || self::graphemeLength(strip_tags($body)) > 4000) {
                return self::fail('meta_term_too_long', ['row' => $i + 1]);
            }
            $out[] = ['title' => $title, 'body' => self::limitedHtml($body)];
        }
        return self::ok([] === $out ? null : $out);
    }

    private static function validateBadges(mixed $value, int $max): array
    {
        if (!is_array($value)) {
            return self::fail('meta_badges_invalid');
        }
        $rows = array_values(array_filter($value, static fn ($r) => is_array($r)
            && ('' !== trim((string) ($r['id'] ?? '')) || '' !== trim((string) ($r['url'] ?? '')))));
        if (count($rows) > $max) {
            return self::fail('meta_badges_too_many', ['max' => $max]);
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $provider = trim((string) ($row['provider'] ?? ''));
            $id = trim((string) ($row['id'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            $imageId = isset($row['image_id']) && is_numeric($row['image_id']) ? (int) $row['image_id'] : 0;
            if (!isset(TrustBadgeExtractor::PROVIDERS[$provider])) {
                return self::fail('meta_badge_provider_invalid', ['row' => $i + 1]);
            }
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
                return self::fail('meta_badge_id_invalid', ['row' => $i + 1]);
            }
            if ($imageId > 0 && null !== AttachmentGate::check($imageId, false)) {
                return self::fail('meta_badge_image_invalid', ['row' => $i + 1]);
            }
            if (!TrustBadgeExtractor::urlAllowedFor($provider, $url)) {
                return self::fail('meta_badge_link_invalid', ['row' => $i + 1]);
            }
            $out[] = ['provider' => $provider, 'id' => $id, 'url' => $url, 'image_id' => $imageId];
        }
        return self::ok([] === $out ? null : $out);
    }

    private static function validateChannels(mixed $value, int $max): array
    {
        if (!is_array($value)) {
            return self::fail('meta_channels_invalid');
        }
        $rows = array_values(array_filter($value, static fn ($r) => is_array($r)
            && ('' !== trim((string) ($r['label'] ?? '')) || '' !== trim((string) ($r['url'] ?? '')))));
        if (count($rows) > $max) {
            return self::fail('meta_channels_too_many', ['max' => $max]);
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $label = trim(self::nfc((string) ($row['label'] ?? '')));
            $url = trim((string) ($row['url'] ?? ''));
            $note = trim(self::nfc((string) ($row['note'] ?? '')));
            if ('' === $label || '' === $url) {
                return self::fail('meta_channel_incomplete', ['row' => $i + 1]);
            }
            if (self::graphemeLength($label) > 64 || self::graphemeLength($note) > 120) {
                return self::fail('meta_channel_label_too_long', ['row' => $i + 1]);
            }
            if (strlen($url) > 2048
                || preg_match('/[\x00-\x20\x7F"\'`<>\\\\]/', $url)
                || !preg_match('#^(https://[^/\s]+/?.*|tel:\+?[0-9][0-9\-]{2,14}|mailto:[^@\s]+@[^@\s]+\.[^@\s]+)$#i', $url)) {
                return self::fail('meta_channel_url_invalid', ['row' => $i + 1]);
            }
            if (!self::channelDomainAllowed($label, $url)) {
                return self::fail('meta_channel_domain_mismatch', ['row' => $i + 1]);
            }
            $out[] = ['label' => $label, 'url' => $url, 'note' => $note];
        }
        return self::ok([] === $out ? null : $out);
    }


    /**
     * Contact-channel domain binding (fix round 3, security
     * §3.5): a channel whose label names a network must link to
     * that network's own domain — «اینستاگرام» pointing at an
     * arbitrary https host was accepted before, with only the
     * manage_options saver guard in front of the seller. The
     * validator now binds label kind to host/scheme itself:
     * social networks to their domains (exact host or subdomain,
     * never a lookalike suffix, never URL userinfo), phone
     * labels to tel:, email labels to mailto:, map labels to
     * map providers. A generic branch label keeps any clean
     * https/tel/mailto (the field stays manage_options-guarded).
     */
    public static function channelDomainAllowed(string $label, string $url): bool
    {
        $kind = self::channelKind($label);
        if (null === $kind) {
            // Generic label: still no userinfo masquerade.
            return !self::urlHasUserinfo($url);
        }
        if ('tel' === $kind) {
            return 1 === preg_match('/^tel:/i', $url);
        }
        if ('mailto' === $kind) {
            return 1 === preg_match('/^mailto:/i', $url);
        }
        if (self::urlHasUserinfo($url)) {
            return false;
        }
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        if ('' === $host || 1 !== preg_match('/^[a-z0-9.\-]+$/', $host)) {
            return false;
        }
        foreach (self::CHANNEL_DOMAINS[$kind] as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }
        return false;
    }

    /** @var array<string,string[]> channel kind => allowed hosts */
    private const CHANNEL_DOMAINS = [
        'instagram' => ['instagram.com'],
        'telegram' => ['t.me', 'telegram.me', 'telegram.org'],
        'whatsapp' => ['wa.me', 'whatsapp.com'],
        'eitaa' => ['eitaa.com'],
        'rubika' => ['rubika.ir'],
        'bale' => ['ble.ir', 'bale.ai'],
        'soroush' => ['splus.ir', 'sapp.ir'],
        'aparat' => ['aparat.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'linkedin' => ['linkedin.com'],
        'map' => ['google.com', 'maps.google.com', 'goo.gl', 'neshan.org', 'balad.ir'],
    ];

    /** Label (Persian or English) => channel kind, or null generic. */
    private static function channelKind(string $label): ?string
    {
        $s = mb_strtolower(self::nfc($label), 'UTF-8');
        $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => '']);
        $map = [
            'instagram' => ['اینستاگرام', 'instagram', 'insta'],
            'telegram' => ['تلگرام', 'telegram'],
            'whatsapp' => ['واتساپ', 'واتس‌اپ', 'whatsapp'],
            'eitaa' => ['ایتا', 'eitaa'],
            'rubika' => ['روبیکا', 'rubika'],
            'bale' => ['بله', 'bale'],
            'soroush' => ['سروش', 'soroush'],
            'aparat' => ['آپارات', 'aparat'],
            'youtube' => ['یوتیوب', 'youtube'],
            'linkedin' => ['لینکدین', 'linkedin'],
            'map' => ['نقشه', 'مسیریابی', 'گوگل‌مپ', 'گوگلمپ', 'map', 'neshan', 'balad'],
            'tel' => ['تلفن', 'موبایل', 'phone', 'tel'],
            'mailto' => ['ایمیل', 'پست الکترونیک', 'email', 'mail'],
        ];
        foreach ($map as $kind => $needles) {
            foreach ($needles as $needle) {
                $needle = strtr($needle, ["\u{200C}" => '']);
                // English needles match whole words only
                // ('tel' must not fire inside 'hotel').
                $hit = 1 === preg_match('/^[a-z]+$/', $needle)
                    ? 1 === preg_match('/\b' . $needle . '\b/', $s)
                    : str_contains($s, $needle);
                if ($hit) {
                    return $kind;
                }
            }
        }
        return null;
    }

    private static function urlHasUserinfo(string $url): bool
    {
        if (1 !== preg_match('#^https://#i', $url)) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts) && (isset($parts['user']) || isset($parts['pass']));
    }

    /** Limited formatting for FAQ answers / terms bodies; no script/iframe/on*. */
    public static function limitedHtml(string $html): string
    {
        $allowed = [
            'p' => [], 'br' => [], 'strong' => [], 'em' => [],
            'ul' => [], 'ol' => [], 'li' => [],
            'a' => ['href' => true],
        ];
        if (function_exists('wp_kses')) {
            return trim(wp_kses($html, $allowed, ['https', 'tel', 'mailto']));
        }
        $html = (string) preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<p><br><strong><em><ul><ol><li><a>');
        $html = (string) preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace_callback(
            '/<a\b[^>]*>/i',
            static function (array $m): string {
                if (!preg_match('/href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[0], $h)) {
                    return '<a>';
                }
                $href = trim($h[1] ?? $h[2] ?? $h[3] ?? '');
                if (preg_match('/[\s"\'`<>\\]/', $href)
                    || !preg_match('#^(https://|tel:|mailto:)#i', $href)) {
                    return '<a>';
                }
                return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
            },
            $html
        );
        return trim($html);
    }

    /**
     * register_post_meta/register_term_meta args with sanitize +
     * auth callbacks (fix round 1): REST-hidden, single, and a
     * direct meta write still passes validation + edit capability.
     *
     * @return array<string,mixed>
     */
    public static function registrationArgs(string $key): array
    {
        return [
            'single' => true,
            'show_in_rest' => false,
            'sanitize_callback' => static function (mixed $value) use ($key): mixed {
                $result = self::validate($key, $value);
                return $result['ok'] ? $result['value'] : null;
            },
            'auth_callback' => static function (
                bool $allowed, string $metaKey, int $objectId
            ) use ($key): bool {
                $def = self::definition($key);
                if (null === $def || !function_exists('current_user_can')) {
                    return false;
                }
                $cap = 'term' === ($def['context'] ?? '') ? 'edit_term' : 'edit_post';
                try {
                    return (bool) current_user_can($cap, $objectId);
                } catch (\ArgumentCountError) {
                    return false;
                }
            },
        ];
    }

    private static function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (1 === $value || '1' === $value || 'yes' === $value || 'on' === $value) {
            return true;
        }
        if (0 === $value || '0' === $value || '' === $value || null === $value || 'no' === $value) {
            return false;
        }
        return null;
    }

    private static function ok(mixed $value, array $warnings = []): array
    {
        return ['ok' => true, 'value' => $value, 'errors' => [], 'warnings' => $warnings];
    }

    /**
     * Catalog-backed failure (fix round 3, architect C7): the
     * Persian text lives in ErrorMessages, never inline here.
     *
     * @param array<string,scalar> $params
     */
    private static function fail(string $code, array $params = []): array
    {
        return ['ok' => false, 'value' => null,
            'errors' => [\JaamStoreCore\Support\ErrorMessages::message($code, $params)],
            'warnings' => []];
    }
}
