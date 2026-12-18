<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

/**
 * Tab-6 order-notification settings (JS-P2-T19; canon plan 02/01 §6
 * tab 6 + §3.2 caps): recipients, admin/customer toggles, editable
 * subject/body. Placeholders are ONLY {name}, {amount} and
 * {tracking_last4} — a full tracking-code placeholder does not exist
 * and unknown placeholders are rejected. No token/API key is ever
 * stored in the option (canon §3): secret-looking keys are refused.
 * Changing these fields needs manage_options (field-level cap §7.1);
 * jaam_manage_orders may only view.
 */
final class OrderNotificationSettings
{
    public const PLACEHOLDERS = ['{name}', '{amount}', '{tracking_last4}'];
    public const SUBJECT_MAX = 120; // graphemes, §3.2
    public const BODY_MAX = 2000;   // graphemes, §3.2
    /** Single recipient cap (schema mirrors this; fix round 1). */
    public const MAX_RECIPIENTS = 10;
    public const OPTION_KEY = 'jaamstore_options';

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'recipients' => [],
            'admin_enabled' => true,
            'customer_enabled' => true,
            'subject' => 'سفارش تازه جم استور — {name}',
            'body' => "سفارش تازه‌ای ثبت شد.\nنام مشتری: {name}\nمبلغ: {amount} تومان\nچهار رقم آخر کد پیگیری: {tracking_last4}",
        ];
    }

    /**
     * Validate raw input; returns [settings|null, errors field=>code].
     * Overflow is rejected, never truncated (canon §3.2).
     *
     * @param array<string,mixed> $input
     * @return array{0:?array<string,mixed>,1:array<string,string>}
     */
    public static function validate(array $input): array
    {
        $errors = [];
        foreach (array_keys($input) as $key) {
            if (1 === preg_match('/token|api[_-]?key|secret|password/i', (string) $key)) {
                $errors[(string) $key] = 'secret_not_allowed_in_option';
            }
        }
        $recipients = [];
        foreach ((array) ($input['recipients'] ?? []) as $email) {
            $email = trim((string) $email);
            if ('' === $email) {
                continue;
            }
            if (strlen($email) > 254 || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['recipients'] = 'invalid_email';
                continue;
            }
            $recipients[] = $email;
        }
        if (count(array_unique($recipients)) > self::MAX_RECIPIENTS) {
            $errors['recipients'] = 'too_many_recipients';
        }
        $subject = trim((string) ($input['subject'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        if ('' === $subject || self::graphemes($subject) > self::SUBJECT_MAX) {
            $errors['subject'] = 'subject_length';
        }
        if ('' === $body || self::graphemes($body) > self::BODY_MAX) {
            $errors['body'] = 'body_length';
        }
        foreach (['subject' => $subject, 'body' => $body] as $field => $text) {
            if (preg_match_all('/\{[a-z0-9_]+\}/', $text, $m)) {
                foreach ($m[0] as $placeholder) {
                    if (!in_array($placeholder, self::PLACEHOLDERS, true)) {
                        $errors[$field] = 'unknown_placeholder:' . $placeholder;
                    }
                }
            }
        }
        if ([] !== $errors) {
            return [null, $errors];
        }
        return [[
            'recipients' => array_values(array_unique($recipients)),
            'admin_enabled' => !empty($input['admin_enabled']),
            'customer_enabled' => !empty($input['customer_enabled']),
            'subject' => $subject,
            'body' => $body,
        ], []];
    }

    public static function graphemes(string $s): int
    {
        return \JaamStoreCore\Options\Grapheme::length($s);
    }

    /**
     * Read through the schema-owned store (builder A): the tab-6
     * fields live flat in jaamstore_options under OptionsSchema keys
     * (notification_recipients repeater, notify_* toggles,
     * notification_subject/template), inside the revision/CAS
     * envelope. Phase-2 integration: this class must never write the
     * option directly — a nested ['notifications'] write would wipe
     * the envelope. Empty subject/template fall back to defaults
     * (schema defaults are empty strings).
     *
     * @param null|\JaamStoreCore\Options\OptionsStore $store test seam
     * @return array<string,mixed>
     */
    public static function load($store = null): array
    {
        $store = $store ?? self::store();
        if (null === $store) {
            return self::defaults();
        }
        try {
            $values = $store->get();
        } catch (\Throwable) {
            return self::defaults();
        }
        $recipients = [];
        foreach ((array) ($values['notification_recipients'] ?? []) as $row) {
            $email = is_array($row) ? (string) ($row['email'] ?? '') : (string) $row;
            if ('' !== trim($email)) {
                $recipients[] = trim($email);
            }
        }
        $defaults = self::defaults();
        $subject = trim((string) ($values['notification_subject'] ?? ''));
        $body = trim((string) ($values['notification_template'] ?? ''));
        [$valid] = self::validate([
            'recipients' => $recipients,
            'admin_enabled' => $values['notify_admin_enabled'] ?? true,
            'customer_enabled' => $values['notify_customer_enabled'] ?? true,
            'subject' => '' !== $subject ? $subject : $defaults['subject'],
            'body' => '' !== $body ? $body : $defaults['body'],
        ]);
        return $valid ?? $defaults;
    }

    private static function store(): ?\JaamStoreCore\Options\OptionsStore
    {
        if (!class_exists('JaamStoreCore\\Options\\OptionsStore')
            || !isset($GLOBALS['wpdb'])) {
            return null;
        }
        try {
            return \JaamStoreCore\Options\OptionsStore::make();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Persist through OptionsStore::save_tab('orders', ...) so the
     * write rides the same CAS + revision path as every panel save
     * (phase-2 integration with builder A's schema). Caller must
     * have checked manage_options; the context flag records that.
     * Returns false on conflict/validation failure — never a
     * direct update_option on jaamstore_options.
     *
     * @param array<string,mixed> $settings validated settings
     * @param null|\JaamStoreCore\Options\OptionsStore $store test seam
     */
    public static function save(array $settings, int $userId = 0, $store = null): bool
    {
        $store = $store ?? self::store();
        if (null === $store) {
            return false;
        }
        $recipients = [];
        foreach ((array) ($settings['recipients'] ?? []) as $email) {
            $recipients[] = ['email' => (string) $email];
        }
        try {
            $result = $store->save_tab('orders', [
                'notification_recipients' => $recipients,
                'notify_admin_enabled' => !empty($settings['admin_enabled']),
                'notify_customer_enabled' => !empty($settings['customer_enabled']),
                'notification_subject' => (string) ($settings['subject'] ?? ''),
                'notification_template' => (string) ($settings['body'] ?? ''),
            ], $store->revision_token(), $userId, ['can_manage_options' => true]);
        } catch (\Throwable) {
            return false;
        }
        return !empty($result['ok']);
    }
}
