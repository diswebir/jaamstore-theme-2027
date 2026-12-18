<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Onboarding checklist seam extracted from Panel (GW8, ADR-027
 * phase-3 entry): onboardingItems/onboardingContext/onboardingHtml
 * moved mechanically, behaviour unchanged. Panel keeps delegating
 * wrappers for its public onboarding API. Status comes from real
 * data, no manual ticks (§7.2).
 */
final class PanelOnboarding
{
    /** @param list<array<string,mixed>> $items */
    public static function onboardingHtml(array $items, bool $summary): string
    {
        if ([] === $items) {
            return '';
        }
        $done = count(array_filter($items, static fn ($item) => !empty($item['done'])));
        $html = '<section class="jaam-onboarding" aria-label="چک‌لیست راه‌اندازی فروشگاه">'
            . '<h3>چک‌لیست راه‌اندازی (' . esc_html(CoreOptions::faDigits($done . ' از ' . count($items)))
            . ')</h3>';
        if ($summary) {
            // Dedupe (fix round 2): the checklist itself renders
            // ONCE (tools tab); the top summary is count + link,
            // so screen-reader/keyboard users never meet it twice.
            $open = count($items) - $done;
            return $html . '<p class="jaam-hint">'
                . esc_html(CoreOptions::faDigits((string) $open))
                . ' مورد هنوز باز است. <a class="jaam-touch jaam-onboarding-link"'
                . ' href="#jaam-tab-tools">دیدن چک‌لیست در تب ابزارها</a></p></section>';
        }
        $shown = $items;
        $html .= '<ol>';
        foreach ($shown as $item) {
            $state = !empty($item['done']) ? 'done' : 'open';
            $stateText = null === ($item['done'] ?? null)
                ? 'بررسی نشده' : ('done' === $state ? 'انجام شده' : 'انجام نشده');
            $html .= '<li class="jaam-onboarding-item is-' . $state . '">'
                . '<span aria-hidden="true">' . ('done' === $state ? '✓' : '○') . '</span> '
                . '<span class="screen-reader-text">' . esc_html($stateText) . ': </span>'
                . esc_html((string) $item['label'])
                . (null === ($item['done'] ?? null) ? ' <span class="jaam-hint">(بررسی نشده)</span>' : '')
                . ('' !== (string) ($item['help'] ?? '')
                    ? '<br><span class="jaam-hint">' . esc_html((string) $item['help']) . '</span>' : '')
                . (empty($item['done']) && '' !== (string) ($item['link'] ?? '')
                    ? ' <a class="jaam-touch jaam-onboarding-link" href="' . esc_attr((string) $item['link'])
                        . '" aria-label="' . esc_attr('رفتن به بخش مربوط: ' . (string) $item['label']) . '">'
                        . esc_html((string) ($item['link_label'] ?? 'رفتن به بخش مربوط')) . '</a>' : '')
                . '</li>';
        }
        return $html . '</ol></section>';
    }

    /**
     * @param array<string,mixed> $ctx flags gathered from real data
     * @return list<array{id:string,label:string,done:?bool,link:string}>
     */
    public static function onboardingItems(array $ctx): array
    {
        $flag = static fn (string $key): ?bool => array_key_exists($key, $ctx)
            ? (null === $ctx[$key] ? null : (bool) $ctx[$key]) : null;
        $items = [
            ['id' => 'core', 'label' => 'افزونه همراه «جم استور کور» فعال و با قالب سازگار است', 'done' => $flag('core_active'), 'link' => '#jaam-tab-tools'],
            ['id' => 'seller', 'label' => 'کاربر فروشنده با نقش فروشنده جم استور ساخته شده و کار روزانه با حساب مدیر کل انجام نمی‌شود', 'done' => $flag('seller_user'),
                'link' => function_exists('admin_url') ? admin_url('user-new.php') : 'user-new.php',
                'link_label' => 'ساخت کاربر تازه در وردپرس',
                'help' => 'مدیر کل این کار را می‌کند: از منوی وردپرس «کاربران ← افزودن کاربر تازه» را بزنید، نام کاربری و ایمیل فروشنده را بنویسید، نقش را «فروشنده جم استور» انتخاب کنید و رمز قوی بگذارید. بعد از آن کار روزانه فروشگاه با همان حساب فروشنده انجام شود، نه حساب مدیر کل.'],
            ['id' => 'brand', 'label' => 'لوگو و نام برند تنظیم شده است', 'done' => $flag('brand'), 'link' => '#jaam-tab-identity'],
            ['id' => 'contact', 'label' => 'موبایل مشاوره و اطلاعات تماس کامل است', 'done' => $flag('contact'), 'link' => '#jaam-tab-contact'],
            ['id' => 'system_pages', 'label' => 'برگه‌های سیستمی ساخته و به قالب درست وصل‌اند', 'done' => $flag('system_pages'), 'link' => '#jaam-tab-tools'],
            ['id' => 'catalog', 'label' => 'دست‌کم یک دسته و یک محصول منتشر شده است', 'done' => $flag('catalog'), 'link' => '#jaam-tab-shop'],
            ['id' => 'attribute_map', 'label' => 'نگاشت ویژگی‌ها بررسی و ذخیره شده است (تشخیص خودکار یا هر چهار نگاشت)', 'done' => $flag('attribute_map'), 'link' => '#jaam-tab-shop'],
            ['id' => 'megamenu', 'label' => 'مگامنو به دسته‌های واقعی وصل است', 'done' => $flag('megamenu'), 'link' => '#jaam-tab-header'],
            ['id' => 'order_mode', 'label' => 'حالت سفارش و گیرنده اعلان سفارش مشخص است', 'done' => $flag('order_mode'), 'link' => '#jaam-tab-orders'],
            ['id' => 'test_email', 'label' => 'اعلان آزمایشی ارسال و رسیدنش تأیید شده است', 'done' => $flag('test_email_confirmed'), 'link' => '#jaam-tab-orders'],
            ['id' => 'test_order', 'label' => 'یک سفارش آزمایشی ثبت و کد پیگیری گرفته شده است', 'done' => $flag('test_order'), 'link' => '#jaam-tab-orders'],
            ['id' => 'backup', 'label' => 'از تنظیمات برون‌بری پشتیبان گرفته شده است', 'done' => $flag('backup_exported'), 'link' => '#jaam-tab-tools'],
            ['id' => 'sku', 'label' => 'گزارش سلامت SKU بررسی شده است (SKU تکراری صفر)', 'done' => $flag('sku_health'), 'link' => '#jaam-tab-shop'],
        ];
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_panel_onboarding_items', $items, $ctx);
            if (is_array($filtered) && [] !== $filtered) {
                return array_values($filtered);
            }
        }
        return $items;
    }

    /**
     * Gather onboarding flags from real data, defensively: anything
     * this layer cannot observe stays null («بررسی نشده», item open)
     * rather than a fake tick. Core/agent D can fill the rest via
     * the jaam_panel_onboarding_context filter.
     *
     * @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    public static function onboardingContext(array $values): array
    {
        $text = static fn (string $key): string => is_scalar($values[$key] ?? null)
            ? trim((string) $values[$key]) : '';
        $logo = $values['logo_image'] ?? null;
        $logoSet = is_array($logo)
            ? (int) ($logo['id'] ?? 0) > 0
            : (is_numeric($logo) && (int) $logo > 0);
        $groups = is_array($values['megamenu_groups'] ?? null) ? $values['megamenu_groups'] : [];
        $megamenuConnected = false;
        foreach ($groups as $group) {
            if (is_array($group) && (int) ($group['category_id'] ?? 0) > 0) {
                $megamenuConnected = true;
                break;
            }
        }
        $recipients = [];
        foreach ((array) ($values['notification_recipients'] ?? []) as $row) {
            $email = is_array($row) ? (string) ($row['email'] ?? '') : (string) $row;
            if ('' !== trim($email)) {
                $recipients[] = trim($email);
            }
        }
        // Truthful ticks only (audit merchant §3): schema defaults
        // alone never complete an item — brand needs a real logo,
        // contact needs mobile + a second channel + address,
        // megamenu needs a group wired to a real category, order
        // needs a mode AND a recipient, attribute map reads the
        // real attr_* keys.
        $ctx = [
            'core_active' => CoreOptions::available(),
            'seller_user' => null,
            'brand' => $logoSet && '' !== $text('brand_name'),
            'contact' => '' !== $text('consult_mobile')
                && ('' !== $text('landline_phone') || '' !== $text('contact_email'))
                && '' !== $text('store_address'),
            'system_pages' => null,
            'catalog' => null,
            // No early tick (fix round 3, merchant §1): the
            // all-empty default is NOT a review. Partial map =
            // open (false); all-empty (auto-detect) or all-set
            // counts only after the shop tab was actually saved
            // (jaam_attr_map_reviewed_at stamp in ajaxSaveTab);
            // before that it is unchecked (null).
            'attribute_map' => null,
            'megamenu' => $megamenuConnected,
            'order_mode' => '' !== $text('order_mode') && [] !== $recipients,
            'test_email_confirmed' => false,
            'test_order' => null,
            'backup_exported' => null,
            'sku_health' => null,
        ];
        $attrValues = [$text('attr_brand'), $text('attr_storage'),
            $text('attr_ram'), $text('attr_color')];
        $attrSet = count(array_filter($attrValues, static fn ($v) => '' !== $v));
        if ($attrSet > 0 && $attrSet < 4) {
            $ctx['attribute_map'] = false;
        } elseif (function_exists('get_option')
            && get_option('jaam_attr_map_reviewed_at', false)) {
            $ctx['attribute_map'] = true;
        }
        if (function_exists('get_users')) {
            $sellers = get_users(['role' => 'jaam_shop_manager', 'number' => 1, 'fields' => 'ID']);
            // Seller exists but the §7.2 security checks (app
            // passwords / XML-RPC / daily-account audit) are core
            // data this layer cannot see: open-unchecked, not a tick.
            // Core fills 'seller_security' via the context filter.
            $ctx['seller_user'] = is_array($sellers) && [] !== $sellers ? null : false;
        }
        if (function_exists('wp_count_posts') && function_exists('get_terms')) {
            $products = wp_count_posts('product');
            $published = is_object($products) ? (int) ($products->publish ?? 0) : 0;
            $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 1]);
            $ctx['catalog'] = $published > 0 && is_array($terms) && [] !== $terms;
        }
        if (function_exists('wc_get_page_id')) {
            $pages = ['shop', 'cart', 'checkout', 'myaccount'];
            $ctx['system_pages'] = array_reduce(
                $pages,
                static fn ($carry, $page) => $carry && wc_get_page_id($page) > 0,
                true
            );
        }
        if (function_exists('get_option')) {
            $ctx['backup_exported'] = (bool) get_option('jaam_last_export_at', false);
            $ctx['test_email_confirmed'] = (bool) get_option('jaam_test_email_confirmed_at', false);
            // Core stamps these when the SKU report / test order
            // actually run; absent stamp stays null (unchecked).
            $sku = get_option('jaam_sku_health_ok', null);
            $ctx['sku_health'] = null === $sku ? null : (bool) $sku;
            $testOrder = get_option('jaam_test_order_done', null);
            $ctx['test_order'] = null === $testOrder ? null : (bool) $testOrder;
        }
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_panel_onboarding_context', $ctx, $values);
            if (is_array($filtered)) {
                $ctx = array_merge($ctx, $filtered);
            }
            // Core may report the seller security checks separately.
            if (array_key_exists('seller_security', $ctx)) {
                $ctx['seller_user'] = null === $ctx['seller_security']
                    ? $ctx['seller_user'] : (bool) $ctx['seller_security'];
            }
        }
        return $ctx;
    }
}
