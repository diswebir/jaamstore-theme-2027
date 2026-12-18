<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

/**
 * Tab-6 handlers: send test email / confirm receipt. Settings
 * themselves save only through the single schema form
 * (OptionsStore CAS); fix round 2 (architect B5 / wp-woo #9)
 * removed the duplicate jaam_notifications_save endpoint, a
 * second write path to the same settings with no UI.
 * Field-level capability (§7.1): recipients + template + order
 * mode are manage_options-only in the schema validator.
 */
final class NotificationHooks
{
    private const OPTION = 'jaam_test_email_confirmation';

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('admin_post_jaam_notifications_test', [self::class, 'handleTest']);
        add_action('admin_post_jaam_test_email_confirm', [self::class, 'handleConfirm']);
        add_action('admin_post_nopriv_jaam_test_email_confirm', [self::class, 'handleConfirm']);
    }

    private static function confirmation(): TestEmailConfirmation
    {
        return new TestEmailConfirmation(
            static fn (): ?array => function_exists('get_option')
                ? (get_option(self::OPTION, null) ?: null) : null,
            static function (?array $value): void {
                if (function_exists('update_option')) {
                    update_option(self::OPTION, $value, false);
                }
            }
        );
    }

    private static function unslash(mixed $value): mixed
    {
        return function_exists('wp_unslash') ? wp_unslash($value) : $value;
    }

    private static function nonceOk(string $action): bool
    {
        return function_exists('wp_verify_nonce')
            && wp_verify_nonce((string) self::unslash($_POST['_wpnonce'] ?? ''), $action);
    }

    /** Consume the stashed result transient (theme interface). */
    public static function takeResult(int $userId): ?array
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $value = get_transient('jaam_notifications_result_' . $userId);
        if (function_exists('delete_transient')) {
            delete_transient('jaam_notifications_result_' . $userId);
        }
        return is_array($value) ? $value : null;
    }

    /** @param array<string,mixed> $result */
    private static function back(array $result): void
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if (function_exists('set_transient')) {
            set_transient('jaam_notifications_result_' . $userId, $result, 600);
        }
        $url = function_exists('wp_get_referer') ? wp_get_referer() : false;
        if (!$url && function_exists('admin_url')) {
            // No referer must not strand the seller on a blank 200
            // or bare dashboard: return to the panel (fix round 1 C).
            $url = admin_url('admin.php?page=jaamstore-panel');
        }
        if ($url && function_exists('wp_safe_redirect')) {
            wp_safe_redirect($url);
            exit;
        }
    }

    public static function handleTest(): void
    {
        if (!self::nonceOk('jaam_notifications_test')
            || !\JaamStoreCore\Roles\CapabilityMatrix::currentUserAllows('change_order_settings')) {
            self::back(['ok' => false, 'error' => 'forbidden']);
            return;
        }
        $settings = OrderNotificationSettings::load();
        $confirmation = self::confirmation();
        $token = $confirmation->issue(implode(',', (array) $settings['recipients']));
        if (function_exists('delete_option')) {
            // A fresh test supersedes any earlier confirmation, so
            // onboarding reflects this send, not an old one (C).
            delete_option('jaam_test_email_confirmed_at');
        }
        // Token rides IN the link (fix round 1) + typed-code fallback.
        $confirmUrl = function_exists('admin_url')
            ? admin_url('admin-post.php?action=jaam_test_email_confirm&token='
                . rawurlencode($token))
            : '';
        $extra = '' !== $confirmUrl
            ? 'برای تأیید رسیدن این ایمیل، این نشانی را باز کنید و دکمه تأیید را بزنید: '
                . $confirmUrl . ' (کد تأیید: ' . $token . ')'
            : '';
        $result = (new OrderNotificationMailer())->sendTest($settings, $extra);
        self::back(['ok' => [] !== $result['sent'], 'result' => $result]);
    }

    /** Confirmation landing: GET shows a POST form; POST confirms once. */
    public static function handleConfirm(): void
    {
        $token = trim((string) self::unslash(
            $_POST['token'] ?? $_POST['code'] ?? $_GET['token'] ?? ''
        ));
        if ('POST' !== (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) {
            $action = function_exists('admin_url')
                ? admin_url('admin-post.php?action=jaam_test_email_confirm') : '';
            echo '<form method="post" action="' . esc_url($action) . '">'
                . '<p><label for="jaam-confirm-token">'
                . esc_html__('کد تأیید رسیدن ایمیل آزمایشی (اگر لینک کامل باز نشد، کد داخل ایمیل را اینجا بنویسید)', 'jaamstore-core') . '</label> '
                . '<input id="jaam-confirm-token" type="text" name="token" dir="ltr"'
                . ' autocomplete="off" required value="' . esc_attr($token) . '"></p>'
                . '<button type="submit">' . esc_html__('تأیید رسیدن ایمیل آزمایشی', 'jaamstore-core') . '</button></form>';
            return;
        }
        $ok = self::confirmation()->confirm($token);
        if ($ok) {
            // Audit fail-closed (fix round 2): the onboarding
            // tick is written only with its audit row; on audit
            // failure the confirmation does not count and a fresh
            // test email can be sent.
            $audited = class_exists(\JaamStoreCore\Roles\AuditLog::class)
                && \JaamStoreCore\Roles\AuditLog::record(
                    'test_email_confirmed', 0, [], 'notifications');
            if ($audited && function_exists('update_option')) {
                update_option('jaam_test_email_confirmed_at', time(), false);
            } else {
                $ok = false;
            }
        }
        if (function_exists('wp_die')) {
            wp_die(esc_html__($ok
                ? 'رسیدن ایمیل آزمایشی تأیید شد.'
                : 'این لینک تأیید معتبر نیست یا قبلاً استفاده شده است.', 'jaamstore-core'));
        }
    }
}
