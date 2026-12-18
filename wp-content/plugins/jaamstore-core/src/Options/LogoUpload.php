<?php
declare(strict_types=1);

namespace JaamStoreCore\Options;

use JaamStoreCore\Media\SvgUploadGate;
use JaamStoreCore\Roles\AuditLog;

/**
 * The sole allowed SVG path (plan 01/03 §4 + 02/01 §7.1; fix
 * round 1 security S4): panel logo field -> nonce +
 * jaam_upload_logo_svg -> SvgUploadGate::handle_logo_upload()
 * (authorize + sanitize + atomic replace, previous logo kept on
 * failure) -> attachment record for the sanitized file -> logo
 * image saved through OptionsStore CAS. Selecting an existing
 * SVG anywhere else stays rejected (AttachmentGate).
 *
 * Panel contract (theme agent B): multipart POST to
 * admin-post.php, action=jaam_logo_upload, file field jaam_logo,
 * _wpnonce for 'jaam_logo_upload', revision_token of the panel.
 */
final class LogoUpload
{
    public const ACTION = 'jaam_logo_upload';
    public const NONCE_ACTION = 'jaam_logo_upload';
    public const FILE_FIELD = 'jaam_logo';

    public static function register(): void
    {
        if (function_exists('add_action')) {
            add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
        }
    }

    public static function handle(): void
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $nonceOk = function_exists('wp_verify_nonce')
            && wp_verify_nonce((string) ($_POST['_wpnonce'] ?? ''), self::NONCE_ACTION);
        $capOk = \JaamStoreCore\Roles\CapabilityMatrix::currentUserAllows('upload_logo_svg');
        if (!$nonceOk || !$capOk) {
            self::back($userId, ['ok' => false, 'error' => 'forbidden']);
            return;
        }
        $file = $_FILES[self::FILE_FIELD] ?? null;
        if (!is_array($file)) {
            self::back($userId, ['ok' => false, 'error' => 'upload_invalid']);
            return;
        }
        // Audit intent fail-closed before touching the stored logo.
        if (!AuditLog::record('logo_svg_uploaded', $userId,
            ['phase' => 'intent', 'name' => (string) ($file['name'] ?? '')], 'options')) {
            self::back($userId, ['ok' => false, 'error' => 'audit_failed']);
            return;
        }
        $target = self::targetPath();
        if (null === $target) {
            self::back($userId, ['ok' => false, 'error' => 'upload_invalid']);
            return;
        }
        $caps = SvgUploadGate::current_capabilities();
        $result = SvgUploadGate::handle_logo_upload($file, $caps, $target);
        if (empty($result['ok'])) {
            self::back($userId, ['ok' => false, 'error' => $result['errors'][0] ?? 'upload_invalid',
                'message' => $result['message'] ?? '']);
            return;
        }
        $attachmentId = self::registerAttachment($target, $userId);
        $store = OptionsStore::make();
        $token = (string) ($_POST['revision_token'] ?? '');
        if ('' === $token) {
            $token = $store->revision_token();
        }
        $values = $store->get();
        $current = $values['logo_image'] ?? ['alt' => '', 'decorative' => false];
        $saved = $store->save_tab('identity', [
            'logo_image' => [
                'id' => $attachmentId,
                // Live-found (fix-round-2 integration): a first logo
                // upload has empty stored alt and the image validator
                // requires alt unless decorative, so the save always
                // failed and left an orphan attachment. Default the
                // alt from the brand name; the merchant can edit it.
                'alt' => self::logoAlt(
                    is_array($current) ? $current : [],
                    (string) ($values['brand_name'] ?? '')
                ),
                'decorative' => !empty($current['decorative']),
                'focal_x' => 50, 'focal_y' => 50,
            ],
        ], $token, $userId, [
            'can_manage_options' => function_exists('current_user_can')
                && current_user_can('manage_options'),
        ]);
        // Completion audit fail-closed in reporting: an unaudited
        // completion is reported as failure, never success.
        $audited = AuditLog::record('logo_svg_uploaded', $userId,
            ['phase' => 'completed', 'attachment_id' => $attachmentId], 'options', $attachmentId);
        self::back($userId, ['ok' => !empty($saved['ok']) && $audited,
            'attachment_id' => $attachmentId,
            'error' => !$audited ? 'audit_failed' : ($saved['code'] ?? null)]);
    }

    /** Alt for an uploaded logo: keep stored, else brand, else generic. */
    public static function logoAlt(array $current, string $brandName): string
    {
        $alt = trim((string) ($current['alt'] ?? ''));
        if ('' !== $alt || !empty($current['decorative'])) {
            return $alt;
        }
        $brand = trim($brandName);
        return '' !== $brand ? 'لوگوی ' . $brand : 'لوگوی فروشگاه';
    }

    private static function targetPath(): ?string
    {
        if (!function_exists('wp_upload_dir')) {
            return null;
        }
        $uploads = wp_upload_dir();
        $base = (string) ($uploads['basedir'] ?? '');
        if ('' === $base) {
            return null;
        }
        $dir = $base . '/jaamstore';
        if (!is_dir($dir) && function_exists('wp_mkdir_p')) {
            wp_mkdir_p($dir);
        }
        return $dir . '/logo.svg';
    }

    /** Attachment record for the already-sanitized logo file. */
    private static function registerAttachment(string $target, int $userId): int
    {
        if (!function_exists('wp_insert_post')) {
            return 0;
        }
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $url = (string) ($uploads['baseurl'] ?? '') . '/jaamstore/logo.svg';
        $id = wp_insert_post([
            'post_title' => 'لوگوی جم استور',
            'post_status' => 'inherit',
            'post_type' => 'attachment',
            'post_author' => $userId,
            'post_mime_type' => 'image/svg+xml',
            'guid' => $url,
        ]);
        $id = is_int($id) ? $id : 0;
        if ($id > 0 && function_exists('update_post_meta')) {
            update_post_meta($id, '_wp_attached_file', 'jaamstore/logo.svg');
            // Sanitized-logo stamp: the only provenance that lets
            // this SVG be re-selected in the logo field later
            // (AttachmentGate sanitizer gate, security T4).
            update_post_meta($id, '_jaam_logo_sanitized', 'yes');
        }
        return $id;
    }

    /** @param array<string,mixed> $result */
    private static function back(int $userId, array $result): void
    {
        if (function_exists('set_transient')) {
            set_transient('jaam_logo_result_' . $userId, $result, 600);
        }
        $url = function_exists('wp_get_referer') ? wp_get_referer() : false;
        if (!$url && function_exists('admin_url')) {
            $url = admin_url('admin.php?page=jaamstore-panel');
        }
        if ($url && function_exists('wp_safe_redirect')) {
            wp_safe_redirect($url);
            exit;
        }
    }
}
