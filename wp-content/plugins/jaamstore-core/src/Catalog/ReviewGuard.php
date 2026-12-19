<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Product review form guard (JS-P5-T23, plan 05/04 §2.5).
 * WooCommerce's classic review form carries no nonce; ours adds
 * one (jaam_review_{product_id}) and verifies it plus the rating
 * range on preprocess_comment, before anything is stored. On
 * failure the visitor returns to the product with an explicit
 * Persian error and their typed text restored from a short-lived
 * transient keyed by an HttpOnly cookie token — the text itself
 * never travels in the URL. Login/approval/verified-owner rules
 * stay WooCommerce's own settings.
 */
final class ReviewGuard
{
    public const COOKIE = 'jaam_review_draft';
    public const TTL = 600;

    public static function register(): void
    {
        if (function_exists('add_filter')) {
            add_filter('preprocess_comment', [self::class, 'guard']);
        }
    }

    public static function nonceAction(int $productId): string
    {
        return 'jaam_review_' . $productId;
    }

    /**
     * @param array<string,mixed> $commentData
     * @return array<string,mixed>
     */
    public static function guard(array $commentData): array
    {
        $productId = (int) ($commentData['comment_post_ID'] ?? 0);
        $type = (string) ($commentData['comment_type'] ?? '');
        if (!in_array($type, ['', 'comment', 'review'], true)) {
            return $commentData; // Ping/trackback are not reviews.
        }
        if (!self::isStorefrontSubmission()) {
            // wp-admin reply, REST and programmatic wp_new_comment
            // carry no storefront nonce and must not break
            // (phase5 fix1 #7); they have their own auth/caps.
            return $commentData;
        }
        if ($productId <= 0 || !function_exists('get_post_type')
            || 'product' !== get_post_type($productId)) {
            return $commentData;
        }
        $nonce = isset($_POST['_jaam_review_nonce']) && is_scalar($_POST['_jaam_review_nonce'])
            ? (string) $_POST['_jaam_review_nonce'] : '';
        if (!function_exists('wp_verify_nonce')
            || !wp_verify_nonce($nonce, self::nonceAction($productId))) {
            self::fail($productId, $commentData, 'nonce');
        }
        $rating = $_POST['rating'] ?? null;
        if (null !== $rating && '' !== $rating
            && (!is_scalar($rating) || !is_numeric($rating)
                || (int) $rating < 1 || (int) $rating > 5)) {
            self::fail($productId, $commentData, 'rating');
        }
        if ('' === trim((string) ($commentData['comment_content'] ?? ''))) {
            self::fail($productId, $commentData, 'empty');
        }
        return $commentData;
    }

    public static function isStorefrontSubmission(): bool
    { return ReviewPolicy::isStorefrontSubmission(); }
    public static function canReview(int $productId, int $userId): bool
    { return ReviewPolicy::canReview($productId, $userId); }

    /** @param array<string,mixed> $commentData */
    private static function fail(int $productId, array $commentData, string $code): never
    {
        $text = (string) ($commentData['comment_content'] ?? '');
        if ('' !== $text && function_exists('set_transient')
            && function_exists('wp_generate_password')) {
            $token = wp_generate_password(32, false);
            set_transient('jaam_review_' . hash('sha256', $token),
                ['product_id' => $productId, 'text' => $text], self::TTL);
            if (!headers_sent()) {
                setcookie(self::COOKIE, $token, [
                    'expires' => time() + self::TTL, 'path' => '/',
                    'httponly' => true, 'samesite' => 'Lax',
                    'secure' => function_exists('is_ssl') && is_ssl(),
                ]);
            }
        }
        $url = function_exists('get_permalink') ? (string) get_permalink($productId) : '/';
        $url = add_query_arg('review_error', $code, $url) . '#reviews';
        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect($url);
        } elseif (!headers_sent()) {
            header('Location: ' . $url);
        }
        exit;
    }

    /** Restored draft text for this product, consumed once. */
    public static function draftText(int $productId): string
    {
        $token = isset($_COOKIE[self::COOKIE]) && is_scalar($_COOKIE[self::COOKIE])
            ? (string) $_COOKIE[self::COOKIE] : '';
        if ('' === $token || !function_exists('get_transient')) {
            return '';
        }
        $key = 'jaam_review_' . hash('sha256', $token);
        $draft = get_transient($key);
        if (!is_array($draft) || (int) ($draft['product_id'] ?? 0) !== $productId) {
            return '';
        }
        if (function_exists('delete_transient')) {
            delete_transient($key);
        }
        return (string) ($draft['text'] ?? '');
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            'nonce' => 'نشست فرم منقضی شده است؛ متن شما حفظ شد، دوباره ارسال کنید.',
            'rating' => 'امتیاز باید بین ۱ تا ۵ باشد.',
            'empty' => 'متن دیدگاه خالی است.',
            default => 'ثبت دیدگاه انجام نشد؛ دوباره تلاش کنید.',
        };
    }
}
