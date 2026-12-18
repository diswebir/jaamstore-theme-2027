<?php
declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Roles\AuditLog;

/**
 * Contact / external-link change confirmation (JS-P2-T57; fix
 * round 1 security S5): changing an existing contact value or
 * adding/changing any external https link in the panel requires an
 * explicit confirmation bound by HMAC to the exact before/after
 * values + actor + revision token. A direct save without it, or
 * with a confirmation issued for a different change, is refused
 * by the server. Confirmed changes are audited masked and alert
 * the administrator immediately (dashboard notice + email) when
 * the actor is not the administrator; the settings revision makes
 * the change one-click reversible.
 *
 * Panel contract (theme agent B): save_tab() returns
 * {ok:false,status:428,code:'contact_confirmation_required',
 *  changes:[{field,label,before,after,domain}],confirmation_token}
 * — show the dialog (before -> after + destination domain), then
 * resubmit the same values/token with
 * $context['contact_confirmation'] = confirmation_token.
 */
final class ContactChangeGuard
{
    /** Contact fields whose existing value may not change silently. */
    public const CONTACT_FIELDS = [
        'consult_mobile', 'landline_phone', 'contact_email',
        'store_address', 'postal_code', 'map_url',
        'social_instagram', 'social_telegram', 'social_whatsapp',
        'social_eitaa', 'social_rubika',
    ];

    /**
     * Guarded changes between current and proposed full values.
     *
     * @param array<string,mixed> $current
     * @param array<string,mixed> $proposed
     * @return array<int,array{field:string,label:string,before:string,after:string,domain:string}>
     */
    public static function changes(array $current, array $proposed): array
    {
        $fields = OptionsSchema::fields();
        $out = [];
        foreach (self::CONTACT_FIELDS as $key) {
            $before = (string) ($current[$key] ?? '');
            $after = (string) ($proposed[$key] ?? '');
            if ($before === $after) {
                continue;
            }
            // First fill is a guarded change too (fix round 2,
            // security T5): the first phone/link that lands on
            // the site is exactly the one that needs the dialog
            // and the contact_changed event. Previously it was
            // skipped entirely — no dialog, no event.
            $out[] = [
                'field' => $key,
                'label' => (string) ($fields[$key]['label'] ?? $key),
                'before' => $before,
                'after' => $after,
                'domain' => self::domainOf($after),
                'first_fill' => '' === $before,
            ];
        }
        // External https links anywhere else in the panel (hero,
        // banners, megamenu, home): a new/changed external URL set
        // per top-level field is a guarded change.
        foreach ($proposed as $key => $value) {
            if (in_array($key, self::CONTACT_FIELDS, true)) {
                continue;
            }
            $beforeUrls = self::externalUrls($current[$key] ?? null);
            $afterUrls = self::externalUrls($value);
            if ($beforeUrls === $afterUrls) {
                continue;
            }
            $added = array_values(array_diff($afterUrls, $beforeUrls));
            $removed = array_values(array_diff($beforeUrls, $afterUrls));
            if ([] === $added && [] === $removed) {
                continue;
            }
            $out[] = [
                'field' => (string) $key,
                'label' => (string) ($fields[$key]['label'] ?? $key),
                'before' => implode(' ', $removed),
                'after' => implode(' ', $added),
                'domain' => self::domainOf($added[0] ?? ''),
            ];
        }
        return $out;
    }

    /** @param array<int,array<string,string>> $changes */
    public static function tokenFor(array $changes, int $userId, string $revisionToken): string
    {
        $canonical = [];
        foreach ($changes as $c) {
            $canonical[] = [$c['field'], $c['before'], $c['after']];
        }
        sort($canonical);
        $key = function_exists('wp_salt') ? (string) wp_salt() : 'jaamstore-contact-guard';
        return hash_hmac(
            'sha256',
            (string) json_encode([$canonical, $userId, $revisionToken]),
            $key
        );
    }

    /** @param array<int,array<string,string>> $changes */
    public static function verify(string $token, array $changes, int $userId, string $revisionToken): bool
    {
        return '' !== $token
            && hash_equals(self::tokenFor($changes, $userId, $revisionToken), $token);
    }

    /**
     * Masked audit rows for a confirmed change. Fix round 2
     * (security T5 / architect B4): audit and alert are split —
     * the caller writes these rows inside the CAS transaction
     * (a losing concurrent save rolls them back) and fires
     * alert() only after the commit wins, so no false alert
     * for a change that never landed. The injected audit writer
     * is honoured (previously ignored in favour of AuditLog).
     *
     * @param array<int,array<string,string>> $changes
     */
    public static function audit(array $changes, int $userId, ?callable $audit = null): bool
    {
        foreach ($changes as $c) {
            $event = in_array($c['field'], self::CONTACT_FIELDS, true)
                ? 'contact_changed' : 'external_link_changed';
            $details = [
                'field' => $c['field'],
                'before' => $c['before'],
                'after' => $c['after'],
                'domain' => $c['domain'],
                'first_fill' => !empty($c['first_fill']),
            ];
            $ok = null !== $audit
                ? (bool) $audit($event, $userId, $details, 'options', 0)
                : AuditLog::record($event, $userId, $details, 'options');
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    /**
     * Immediate admin alert, fired by the caller AFTER the CAS
     * commit succeeds. Values are masked (security T3: the
     * alert option previously kept full before/after numbers).
     *
     * @param array<int,array<string,string>> $changes
     */
    public static function alert(array $changes, int $userId, bool $isAdmin): void
    {
        if (!$isAdmin && [] !== $changes) {
            self::alertAdmin($changes, $userId);
        }
    }

    /** @deprecated split into audit() + alert() around the CAS */
    public static function auditAndAlert(array $changes, int $userId, bool $isAdmin, ?callable $audit = null): bool
    {
        if (!self::audit($changes, $userId, $audit)) {
            return false;
        }
        self::alert($changes, $userId, $isAdmin);
        return true;
    }

    /** @param array<int,array<string,string>> $changes */
    private static function alertAdmin(array $changes, int $userId): void
    {
        $lines = [];
        foreach ($changes as $c) {
            $masked = AuditLog::mask([
                'before' => $c['before'], 'after' => $c['after'],
            ]);
            $lines[] = $c['label'] . ': ' . $masked['before'] . ' ← ' . $masked['after']
                . ('' !== $c['domain'] ? ' (' . $c['domain'] . ')' : '');
        }
        $message = 'تغییر تماس یا لینک بیرونی توسط کاربر ' . $userId
            . " ثبت شد:\n" . implode("\n", $lines)
            . "\nاز بازبینی تنظیمات در تب ابزارها قابل برگشت است.";
        if (function_exists('update_option')) {
            update_option('jaam_contact_change_alert', [
                'message' => $message, 'user_id' => $userId, 'at' => time(),
            ], false);
        }
        if (function_exists('wp_mail') && function_exists('get_option')) {
            $admin = (string) get_option('admin_email', '');
            if ('' !== $admin) {
                wp_mail($admin, 'هشدار تغییر تماس/لینک جم استور', $message);
            }
        }
    }

    /** @return string[] sorted unique external https URLs in a value tree */
    private static function externalUrls(mixed $value): array
    {
        $urls = [];
        $walk = static function (mixed $node) use (&$walk, &$urls): void {
            if (is_string($node)) {
                if (str_starts_with($node, 'https://')) {
                    $urls[] = $node;
                }
                return;
            }
            if (is_array($node)) {
                foreach ($node as $child) {
                    $walk($child);
                }
            }
        };
        $walk($value);
        $urls = array_values(array_unique($urls));
        sort($urls);
        return $urls;
    }

    private static function domainOf(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? strtolower($host) : '';
    }
}
