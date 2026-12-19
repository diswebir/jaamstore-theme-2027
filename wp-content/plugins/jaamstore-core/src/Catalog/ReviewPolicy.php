<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** Review policy seam (ADR-027 split from ReviewGuard). */
final class ReviewPolicy
{
    /**
     * Only the classic storefront form (POST to
     * wp-comments-post.php) owes our nonce. The exemption is
     * by channel (wp-admin / REST / programmatic), never by
     * role: a moderator posting through the storefront form
     * owes the nonce like anyone else (fix round 2).
     */
    public static function isStorefrontSubmission(): bool
    {
        if (function_exists('is_admin') && is_admin()) {
            return false;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return false;
        }
        $uri = isset($_SERVER['REQUEST_URI'])
            && is_scalar($_SERVER['REQUEST_URI'])
            ? (string) $_SERVER['REQUEST_URI'] : '';
        if (str_contains($uri, 'wp-comments-post.php')) {
            return true;
        }
        // Direct form POST shape (unit/live probes without URI).
        return isset($_POST['comment_post_ID'])
            && 'POST' === strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'));
    }

    /**
     * Woo "verified owners only" setting
     * (woocommerce_review_rating_verification_required): the
     * form is hidden with an honest notice instead of Woo
     * dying on submit (phase5 fix1 #7).
     */
    public static function canReview(int $productId, int $userId): bool
    {
        $required = function_exists('get_option')
            && 'yes' === (string) get_option(
                'woocommerce_review_rating_verification_required', 'no');
        if (!$required) {
            return true;
        }
        if ($userId <= 0) {
            return false;
        }
        if (function_exists('wc_customer_bought_product')) {
            $email = '';
            if (function_exists('get_userdata')) {
                $user = get_userdata($userId);
                $email = is_object($user)
                    ? (string) ($user->user_email ?? '') : '';
            }
            return (bool) wc_customer_bought_product(
                $email, $userId, $productId);
        }
        return false;
    }

}
