<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Tab-6 order-notification actions (JS-P2-T19), fix round 1:
 * exactly ONE editing UI for notification settings — the schema
 * fields of the tab-6 form above (recipients, toggles, subject,
 * template; sensitive/manage_options in core). This slot, rendered
 * OUTSIDE that form, only adds placeholder guidance and the
 * test-email action, so no second form can fight the schema form
 * over the same data (audit UX §1 / merchant §2).
 */
final class NotificationsTab
{
    public static function register(): void
    {
        if (function_exists('add_action')) {
            add_action('jaam_panel_tab6_extra', [self::class, 'render']);
        }
    }

    public static function render(): void
    {
        if (!class_exists('JaamStoreCore\\Notifications\\OrderNotificationSettings')) {
            echo '<p>' . esc_html__('تنظیمات اعلان سفارش به افزونه جم استور کور نیاز دارد.', 'jaamstore') . '</p>';
            return;
        }
        $canEdit = function_exists('current_user_can') && current_user_can('manage_options');
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $result = function_exists('get_transient')
            ? get_transient('jaam_notifications_result_' . $userId) : false;
        if (is_array($result) && function_exists('delete_transient')) {
            delete_transient('jaam_notifications_result_' . $userId);
        }
        echo self::html($canEdit, is_array($result) ? $result : null);
    }

    /**
     * @param array<string,mixed>|null $result last handler result
     */
    public static function html(bool $canEdit, ?array $result = null): string
    {
        $nonce = static fn (string $action): string => function_exists('wp_nonce_field')
            ? wp_nonce_field($action, '_wpnonce', true, false) : '<input type="hidden" name="_wpnonce" value="">';
        $post = function_exists('admin_url') ? admin_url('admin-post.php') : 'admin-post.php';
        $h = '<section class="jaam-notifications-tab" aria-label="ایمیل آزمایشی اعلان سفارش">'
            . '<h2>ایمیل آزمایشی اعلان</h2>'
            . '<p class="jaam-hint">گیرنده، موضوع و متن اعلان در فرم بالای همین تب ویرایش می‌شود. '
            . 'جای‌نگهدارهای مجاز قالب ایمیل: <code>{name}</code> (نام مشتری)، '
            . '<code>{amount}</code> (مبلغ) و <code>{tracking_last4}</code> '
            . '(فقط چهار رقم آخر کد پیگیری؛ کد کامل هرگز در ایمیل نمی‌نشیند).</p>';
        if (null !== $result) {
            $message = is_string($result['message'] ?? null) ? $result['message']
                : (!empty($result['ok']) ? 'انجام شد.' : 'انجام نشد.');
            $h .= '<p role="status" tabindex="-1" data-jaam-notifications-result>'
                . esc_html($message) . '</p>';
        }
        if (!$canEdit) {
            // Honest recipient path (fix round 4): the seller
            // cannot edit recipients (sensitive, admin-only in
            // core); say exactly who does it and where.
            $h .= '<p class="jaam-hint">گیرنده‌های ایمیل سفارش را شما نمی‌توانید عوض کنید؛ '
                . 'تغییر گیرنده و قالب و ارسال ایمیل آزمایشی فقط با مدیر کل است. '
                . 'اگر ایمیل گیرنده باید عوض شود، نشانی تازه را به مدیر کل بدهید تا در همین تب، '
                . 'در فرم بالای صفحه و بخش «گیرنده‌های ایمیل سفارش جدید» وارد و ذخیره کند.</p>';
        } else {
            $h .= '<p class="jaam-hint">برای عوض‌کردن گیرنده‌ها: در فرم بالای همین تب، '
                . 'بخش «گیرنده‌های ایمیل سفارش جدید» را ویرایش و «ذخیره این بخش» را بزنید؛ '
                . 'بعد با دکمه زیر ایمیل آزمایشی بفرستید تا رسیدنش معلوم شود.</p>';
        }
        $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
            . ' data-jaam-confirm-title="ارسال ایمیل آزمایشی"'
            . ' data-jaam-confirm-message="ایمیل آزمایشی به گیرنده‌های اعلان همین تب فرستاده می‌شود '
            . 'و لینک تأیید رسیدن دارد." data-jaam-confirm-ok="ارسال ایمیل آزمایشی">'
            . '<input type="hidden" name="action" value="jaam_notifications_test">'
            . $nonce('jaam_notifications_test')
            . '<button type="submit" class="button jaam-touch"' . ($canEdit ? '' : ' disabled')
            . '>ارسال ایمیل آزمایشی</button></form>';
        return $h . '</section>';
    }
}
