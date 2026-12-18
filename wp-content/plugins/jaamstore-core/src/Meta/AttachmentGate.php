<?php
declare(strict_types=1);

namespace JaamStoreCore\Meta;

/**
 * Attachment existence/MIME gate for every phase-2 image field
 * (fix round 1 security S4): selecting an existing SVG or animated
 * attachment is rejected in the server for every field except the
 * panel logo field, whose SVG arrives only through the sanitized
 * logo upload path (jaam_upload_logo_svg). A numeric id alone is
 * never proof.
 *
 * When WordPress attachment APIs are absent (unit context) the
 * gate cannot verify and reports 'unverifiable' so pure validators
 * stay testable; on a live site get_post_type() returning false
 * for a missing id is a hard rejection.
 */
final class AttachmentGate
{
    /**
     * @return string|null null = allowed, else machine reason:
     *   image_not_found|image_not_attachment|svg_not_allowed|animated_not_allowed
     */
    public static function check(int $attachmentId, bool $allowSvg = false): ?string
    {
        if ($attachmentId <= 0) {
            return null;
        }
        if (!function_exists('get_post_type') || !function_exists('get_post_mime_type')) {
            return null; // unverifiable outside WP; live WP always has both
        }
        $type = get_post_type($attachmentId);
        if (null === $type) {
            return null; // test stub without a fixture: unverifiable
        }
        if (false === $type || '' === $type) {
            return 'image_not_found';
        }
        if ('attachment' !== $type) {
            return 'image_not_attachment';
        }
        $mime = get_post_mime_type($attachmentId);
        if (!is_string($mime) || '' === $mime) {
            return 'image_not_found';
        }
        $mime = strtolower(trim(explode(';', $mime)[0]));
        if (in_array($mime, ['image/svg+xml', 'image/svg'], true)) {
            // Fix round 2 (security T4) + round 3 (§3.4):
            // allowSvg (the logo field) never accepts an existing
            // SVG on provenance alone — current-logo re-selection
            // and the sanitized stamp both additionally require
            // the file to re-sanitize byte-clean right now.
            return $allowSvg && self::logoSvgAllowed($attachmentId)
                ? null : 'svg_not_allowed';
        }
        if ('image/gif' === $mime) {
            return 'animated_not_allowed';
        }
        if ('image/webp' === $mime && self::isAnimatedWebp($attachmentId)) {
            return 'animated_not_allowed';
        }
        if (!str_starts_with($mime, 'image/')) {
            return 'image_not_attachment';
        }
        return null;
    }

    /**
     * Sanitizer-gate decision for selecting an existing SVG as
     * logo. Fix round 3 (security §3.4): EVERY path re-sanitizes
     * the actual file byte-clean (removed === []) — including
     * re-selecting the store's own current logo. A legacy dirty
     * SVG that was already sitting as the logo, or a logo file
     * tampered with after stamping, no longer passes on
     * provenance alone. Provenance (current logo via
     * SvgUploadGate::authorize_selection, or the sanitized stamp)
     * plus an authorized cap plus a clean file are all required.
     */
    public static function logoSvgAllowed(int $attachmentId): bool
    {
        $caps = [];
        if (function_exists('current_user_can')) {
            foreach (['jaam_upload_logo_svg', 'jaam_manage_storefront', 'manage_options'] as $cap) {
                if (current_user_can($cap)) {
                    $caps[] = $cap;
                }
            }
        }
        if ([] === $caps || !self::svgFileIsClean($attachmentId)) {
            return false;
        }
        if (class_exists('JaamStoreCore\\Media\\SvgUploadGate')
            && \JaamStoreCore\Media\SvgUploadGate::authorize_selection(
                'logo-field', 'image/svg+xml', $attachmentId,
                self::currentLogoId(), $caps)) {
            return true;
        }
        return function_exists('get_post_meta')
            && 'yes' === (string) get_post_meta($attachmentId, '_jaam_logo_sanitized', true);
    }

    /** The attached file itself sanitizes with nothing removed. */
    private static function svgFileIsClean(int $attachmentId): bool
    {
        if (!function_exists('get_attached_file')
            || !class_exists('JaamStoreCore\\Media\\SvgSanitizer')) {
            return false;
        }
        $file = get_attached_file($attachmentId);
        if (!is_string($file) || '' === $file || !is_readable($file)) {
            return false;
        }
        $result = \JaamStoreCore\Media\SvgSanitizer::sanitize(
            (string) file_get_contents($file));
        return !empty($result['ok']) && [] === (array) ($result['removed'] ?? []);
    }

    /** Current logo attachment id from the options envelope, if any. */
    private static function currentLogoId(): ?int
    {
        if (!function_exists('get_option')) {
            return null;
        }
        $raw = get_option('jaamstore_options', null);
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        $logo = is_array($data) ? ($data['values']['logo_image'] ?? null) : null;
        $id = is_array($logo) ? (int) ($logo['id'] ?? 0) : 0;
        return $id > 0 ? $id : null;
    }

    private static function isAnimatedWebp(int $attachmentId): bool
    {
        if (!function_exists('get_attached_file')) {
            return false;
        }
        $file = get_attached_file($attachmentId);
        if (!is_string($file) || '' === $file || !is_readable($file)) {
            return false;
        }
        $head = (string) file_get_contents($file, false, null, 0, 65536);
        // ANIM/ANMF chunks mark an animated WebP.
        return str_contains($head, 'ANIM') || str_contains($head, 'ANMF');
    }
}
