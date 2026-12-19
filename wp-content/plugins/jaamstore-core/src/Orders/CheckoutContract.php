<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Security\OrderAntiAbuse;

/**
 * Two-mode checkout contract (JS-P6-T21, doc 03 §3): panel tab-6
 * order_mode (inquiry|online) bridges to the theme filter
 * (inquiry|gateway); endpoint order-pay/order-received outranks
 * panel mode in BOTH modes; exactly one form renders; Woo page
 * options and system pages share one truth with an admin health
 * warning on drift. Mode 1 is the Jaam custom form (honestly not
 * classic checkout); mode 2 is the classic shortcode handler.
 */
final class CheckoutContract
{
    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        add_filter('jaamstore_checkout_mode', [self::class, 'mode']);
        add_action('jaamstore_render_inquiry_checkout',
            [self::class, 'renderInquiryForm']);
        add_action('admin_notices', [self::class, 'pageHealthNotice']);
        // Mode-2 order creation stamps Jaam marker + tracking once.
        add_action('woocommerce_checkout_order_created',
            [PaymentReturnHandler::class, 'onCheckoutOrderCreated']);
        // Server-side mode enforcement (phase6 fix1 #18): the
        // render choice is not a gate. Classic checkout and
        // Store API checkout are closed in inquiry mode
        // (order-pay stays open in both modes); POST /orders
        // and /shipping/quote are closed in gateway mode
        // (RestBootstrap).
        add_action('woocommerce_checkout_process',
            [self::class, 'guardClassicCheckout'], 1);
        add_action(
            'woocommerce_store_api_checkout_update_order_from_request',
            [self::class, 'guardStoreCheckout'], 1);
    }

    /** Panel order_mode -> theme mode; unknown falls to inquiry. */
    public static function mode($current = 'inquiry'): string
    {
        $panel = 'inquiry';
        if (class_exists('JaamStoreCore\\Options\\OptionsStore')) {
            try {
                $values = \JaamStoreCore\Options\OptionsStore::make()->get();
                $panel = (string) ($values['order_mode'] ?? 'inquiry');
            } catch (\Throwable) {
                $panel = 'inquiry';
            }
        }
        return 'online' === $panel ? 'gateway' : 'inquiry';
    }

    /** Panel order_note_enabled (tab 6); default on. */
    public static function noteEnabled(): bool
    {
        if (class_exists('JaamStoreCore\\Options\\OptionsStore')) {
            try {
                $values = \JaamStoreCore\Options\OptionsStore::make()->get();
                return !array_key_exists('order_note_enabled', $values)
                    || !empty($values['order_note_enabled']);
            } catch (\Throwable) {
            }
        }
        return true;
    }

    /** Classic checkout POST is mode-2 only (order-pay exempt). */
    public static function guardClassicCheckout(): void
    {
        if ('gateway' === self::mode()) {
            return;
        }
        $isPay = function_exists('is_wc_endpoint_url')
            && is_wc_endpoint_url('order-pay');
        if (!$isPay && function_exists('wc_add_notice')) {
            wc_add_notice(
                'ثبت سفارش از فرم درخواست فروشگاه انجام می‌شود.',
                'error');
        }
    }

    /** Store API checkout is mode-2 only. */
    public static function guardStoreCheckout(): void
    {
        if ('gateway' === self::mode()) {
            return;
        }
        $class = 'Automattic\\WooCommerce\\StoreApi\\Exceptions'
            . '\\RouteException';
        if (class_exists($class)) {
            throw new $class('jaam_checkout_mode',
                'ثبت سفارش از فرم درخواست فروشگاه انجام می‌شود.', 403);
        }
        throw new \RuntimeException(
            'ثبت سفارش از فرم درخواست فروشگاه انجام می‌شود.');
    }

    /**
     * Render decision (pure): endpoint first, then panel mode.
     *
     * @return 'woo_endpoint'|'inquiry_form'|'classic_checkout'
     */
    public static function renderDecision(
        bool $isEndpoint,
        string $mode
    ): string {
        if ($isEndpoint) {
            return 'woo_endpoint';
        }
        return 'gateway' === $mode ? 'classic_checkout' : 'inquiry_form';
    }

    /**
     * Page-option drift: cart/checkout/myaccount options must
     * point at published pages; checkout content must not carry
     * the checkout shortcode (handler runs in the template, §3).
     *
     * @return list<string> Persian health warnings
     */
    public static function pageHealth(): array
    {
        $warnings = [];
        if (!function_exists('get_option')) {
            return $warnings;
        }
        foreach ([
            'woocommerce_cart_page_id' => 'سبد خرید',
            'woocommerce_checkout_page_id' => 'تسویه حساب',
            'woocommerce_myaccount_page_id' => 'حساب کاربری',
        ] as $option => $label) {
            $id = (int) get_option($option, 0);
            if ($id <= 0 || !function_exists('get_post_status')
                || 'publish' !== get_post_status($id)) {
                $warnings[] = 'برگه سیستمی «' . $label
                    . '» با تنظیمات ووکامرس هم‌گام نیست.';
                continue;
            }
            // A different published page carrying the system
            // slug means customers land on the wrong page
            // (phase6 fix1 #16 minor).
            $slug = [
                'woocommerce_cart_page_id' => 'cart',
                'woocommerce_checkout_page_id' => 'checkout',
                'woocommerce_myaccount_page_id' => 'my-account',
            ][$option] ?? '';
            if ('' !== $slug && function_exists('get_page_by_path')) {
                $other = get_page_by_path($slug);
                if (is_object($other) && (int) $other->ID !== $id
                    && 'publish' === (string) ($other->post_status ?? '')) {
                    $warnings[] = 'برگه منتشرشده دیگری با نشانی «'
                        . $label . '» هست ولی برگه سیستمی ووکامرس'
                        . ' برگه دیگری است.';
                }
            }
            if ('woocommerce_checkout_page_id' === $option
                && function_exists('get_post_field')) {
                $content = (string) get_post_field('post_content', $id);
                if (str_contains($content, '[woocommerce_checkout]')) {
                    $warnings[] = 'محتوای برگه تسویه نباید شورت‌کد'
                        . ' تسویه داشته باشد؛ قالب آن را اجرا می‌کند.';
                }
                if (str_contains($content, 'wp:woocommerce/checkout')) {
                    $warnings[] = 'برگه تسویه بلوکی است؛ جایگزینی آن'
                        . ' فقط با گزارش و تأیید مدیر انجام می‌شود.';
                }
            }
            if ('woocommerce_cart_page_id' === $option
                && function_exists('get_post_field')) {
                $content = (string) get_post_field('post_content', $id);
                if (str_contains($content, 'wp:woocommerce/cart')) {
                    $warnings[] = 'برگه سبد بلوکی است؛ جایگزینی آن'
                        . ' فقط با گزارش و تأیید مدیر انجام می‌شود.';
                }
            }
        }
        return $warnings;
    }

    public static function pageHealthNotice(): void
    {
        if (!function_exists('current_user_can')
            || !current_user_can('manage_options')) {
            return;
        }
        foreach (self::pageHealth() as $warning) {
            echo '<div class="notice notice-warning"><p>'
                . esc_html($warning) . '</p></div>';
        }
    }

    /**
     * Mode-1 custom form (rendered through the theme action).
     * Dynamic: provinces from Woo IR states, terms link from Woo
     * option, cart summary from WC()->cart only. Submission and
     * shipping quote run through assets/js/orders.js against
     * POST /orders and POST /shipping/quote.
     */
    public static function renderInquiryForm(): void
    {
        if (!function_exists('WC') || !WC() || !WC()->cart) {
            echo '<p>ثبت سفارش موقتاً در دسترس نیست.</p>';
            return;
        }
        $cart = WC()->cart;
        if ($cart->is_empty()) {
            $shop = function_exists('wc_get_page_permalink')
                ? (string) wc_get_page_permalink('shop') : '';
            echo '<div class="empty-state"><h2>سبد خرید خالی است</h2>'
                . '<p>برای ثبت سفارش ابتدا محصولی به سبد اضافه کنید.</p>'
                . ($shop ? '<a class="button" href="' . esc_url($shop)
                    . '">بازگشت به فروشگاه</a>' : '')
                . '</div>';
            return;
        }
        $states = WC()->countries
            ? (array) WC()->countries->get_states('IR') : [];
        $termsId = (int) get_option('woocommerce_terms_page_id', 0);
        $termsUrl = $termsId > 0 && function_exists('get_permalink')
            ? (string) get_permalink($termsId) : '';
        $token = OrderAntiAbuse::issueToken(time());
        $nonce = function_exists('wp_create_nonce')
            ? wp_create_nonce('wp_rest') : '';
        ?>
        <ol class="order-steps">
            <li class="complete"><span>۱</span> سبد خرید</li>
            <li aria-current="step"><span>۲</span> مشخصات تحویل</li>
            <li><span>۳</span> ثبت درخواست</li>
        </ol>
        <div class="order-layout">
        <form class="form-panel" id="jaam-order-form" novalidate
              data-rest-base="<?php echo esc_url(rest_url('jaamstore/v1')); ?>"
              data-nonce="<?php echo esc_attr($nonce); ?>">
            <h2>مشخصات تحویل</h2>
            <p>موجودی تا لحظه ثبت سفارش رزرو نمی‌شود.</p>
            <div class="form-grid">
                <label>نام و نام خانوادگی
                    <input name="name" required maxlength="80"
                           autocomplete="name">
                    <span class="form-error" data-error="name"></span>
                </label>
                <label>شماره موبایل
                    <input name="mobile" required inputmode="tel"
                           dir="ltr" autocomplete="tel"
                           placeholder="09123456789">
                    <span class="form-error" data-error="mobile"></span>
                </label>
                <label>استان
                    <select name="province" required>
                        <option value="">انتخاب کنید</option>
                        <?php foreach ($states as $code => $label) : ?>
                        <option value="<?php echo esc_attr((string) $code); ?>">
                            <?php echo esc_html((string) $label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-error" data-error="province"></span>
                </label>
                <label>شهر
                    <input name="city" required maxlength="60">
                    <span class="form-error" data-error="city"></span>
                </label>
                <label>کدپستی (اختیاری)
                    <input name="postcode" inputmode="numeric" dir="ltr"
                           maxlength="10">
                    <span class="form-error" data-error="postcode"></span>
                </label>
                <label>ایمیل (اختیاری)
                    <input name="email" type="email" dir="ltr"
                           autocomplete="email">
                    <span class="form-error" data-error="email"></span>
                </label>
                <label class="full-field">نشانی کامل
                    <textarea name="address" required maxlength="300"
                              rows="3"></textarea>
                    <span class="form-error" data-error="address"></span>
                </label>
                <?php if (self::noteEnabled()) : ?>
                <label class="full-field">یادداشت (اختیاری)
                    <textarea name="note" maxlength="500" rows="2"></textarea>
                </label>
                <?php endif; ?>
                <label>کد تخفیف (اختیاری)
                    <input name="coupon" dir="ltr" maxlength="64">
                    <span class="form-error" data-error="coupon"></span>
                </label>
                <fieldset class="full-field" id="jaam-shipping-methods">
                    <legend>روش ارسال</legend>
                    <p data-shipping-state>پس از انتخاب استان، هزینه
                        ارسال از فروشگاه محاسبه می‌شود.</p>
                </fieldset>
                <?php if ($termsId > 0) : ?>
                <label class="full-field">
                    <input type="checkbox" name="terms_accepted" value="1">
                    <a href="<?php echo esc_url($termsUrl); ?>"
                       target="_blank" rel="noopener">شرایط فروشگاه</a>
                    را می‌پذیرم.
                    <span class="form-error"
                          data-error="terms_accepted"></span>
                </label>
                <?php endif; ?>
            </div>
            <input type="text" name="honeypot" value=""
                   autocomplete="off" tabindex="-1" aria-hidden="true"
                   style="position:absolute;left:-9999px" >
            <input type="hidden" name="form_token"
                   value="<?php echo esc_attr($token); ?>">
            <p class="form-error" data-error="form" role="alert"></p>
            <button class="button" type="submit" id="jaam-order-submit">
                ثبت درخواست سفارش</button>
            <p>پرداخت پس از تماس و تأیید فروشگاه انجام می‌شود.</p>
        </form>
        <aside class="summary-wrap"><div class="summary-box">
            <h2>خلاصه سبد</h2>
            <?php foreach ($cart->get_cart() as $item) : ?>
            <div class="cost-line">
                <span><?php echo esc_html($item['data']->get_name()); ?>
                    × <?php echo esc_html((string) $item['quantity']); ?></span>
                <b><?php echo esc_html(number_format(
                    OrderDto::toman((float) $item['line_total'])))
                    . ' تومان'; ?></b>
            </div>
            <?php endforeach; ?>
            <div class="cost-line total-line"><span>جمع سبد</span>
                <b data-cart-total><?php echo esc_html(number_format(
                    OrderDto::toman((float) $cart->get_total('edit'))))
                    . ' تومان'; ?></b></div>
            <p>هزینه ارسال و تخفیف نهایی هنگام ثبت سفارش در سرور
                محاسبه می‌شود.</p>
        </div></aside>
        </div>
        <div id="jaam-order-success" hidden></div>
        <?php
    }
}
