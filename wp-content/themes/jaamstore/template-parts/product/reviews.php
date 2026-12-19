<?php
declare(strict_types=1);

/**
 * Product reviews tab (JS-P5-T23, plan 05/04 §2.5).
 * Standard Woo/WP comments only — no separate review table.
 * Approved reviews for everyone; the author's own pending review
 * carries the «در انتظار تأیید» label. The tab counter (caller)
 * counts approved only. Form = classic comment form + rating
 * radios (keyboard usable, text-labelled) + ReviewGuard nonce;
 * login/approval/verified-owner follow Woo settings.
 *
 * @param array{product_id:int} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_product_id = (int) ($args['product_id'] ?? 0);
if ($jaam_product_id <= 0) {
    return;
}
$jaam_per_page = max(1, (int) get_option('comments_per_page', 10));
$jaam_page = max(1, (int) get_query_var('cpage'));
$jaam_user_id = get_current_user_id();
// Reviews + legacy plain comments together (mixed stores keep
// both); type__in is the Woo/WP way to ask for both.
$jaam_comment_args = [
    'post_id' => $jaam_product_id,
    'status' => 'approve',
    'number' => $jaam_per_page,
    'offset' => ($jaam_page - 1) * $jaam_per_page,
    'orderby' => 'comment_date_gmt',
    'order' => 'DESC',
    'type__in' => ['review', 'comment'],
];
$jaam_comments = get_comments($jaam_comment_args);
$jaam_pending = [];
if ($jaam_user_id > 0 && 1 === $jaam_page) {
    // Own pending review shows once (first page), not on every
    // cpage (phase5 fix1 #7).
    $jaam_pending = get_comments([
        'post_id' => $jaam_product_id, 'status' => 'hold',
        'user_id' => $jaam_user_id, 'number' => 5,
        'type__in' => ['review', 'comment'],
    ]);
}
$jaam_total = (int) get_comments([
    'post_id' => $jaam_product_id, 'status' => 'approve',
    'count' => true, 'type__in' => ['review', 'comment'],
]);
$jaam_pages = (int) ceil($jaam_total / $jaam_per_page);
$jaam_can_review = !class_exists('JaamStoreCore\\Catalog\\ReviewGuard')
    || \JaamStoreCore\Catalog\ReviewGuard::canReview(
        $jaam_product_id, $jaam_user_id);
$jaam_error = isset($_GET['review_error']) && is_scalar($_GET['review_error'])
    ? sanitize_key((string) $_GET['review_error']) : '';
$jaam_draft = class_exists('JaamStoreCore\\Catalog\\ReviewGuard')
    ? \JaamStoreCore\Catalog\ReviewGuard::draftText($jaam_product_id) : '';
$jaam_rating_required = function_exists('wc_review_ratings_required')
    && wc_review_ratings_required();
?>
<div class="single-product__reviews" data-jaam-reviews>
    <?php if ('' !== $jaam_error && class_exists('JaamStoreCore\\Catalog\\ReviewGuard')) : ?>
        <p class="single-product__review-error" role="alert">
            <?php echo esc_html(\JaamStoreCore\Catalog\ReviewGuard::errorMessage($jaam_error)); ?>
        </p>
    <?php endif; ?>
    <ol class="commentlist" data-jaam-review-list>
        <?php foreach ([...$jaam_pending, ...$jaam_comments] as $jaam_comment) :
            $jaam_rating = (int) get_comment_meta($jaam_comment->comment_ID, 'rating', true);
            $jaam_is_pending = '0' === (string) $jaam_comment->comment_approved;
            $jaam_verified = function_exists('wc_review_is_from_verified_owner')
                && wc_review_is_from_verified_owner((int) $jaam_comment->comment_ID);
            ?>
            <li class="comment" id="comment-<?php echo esc_attr((string) $jaam_comment->comment_ID); ?>">
                <p>
                    <strong><?php echo esc_html(get_comment_author($jaam_comment)); ?></strong>
                    <?php if ($jaam_verified) : ?>
                        <span><?php echo esc_html__('خریدار تأییدشده', 'jaamstore'); ?></span>
                    <?php endif; ?>
                    <?php if ($jaam_is_pending) : ?>
                        <span class="single-product__pending">
                            <?php echo esc_html__('در انتظار تأیید', 'jaamstore'); ?></span>
                    <?php endif; ?>
                    <time datetime="<?php echo esc_attr(get_comment_date('c', $jaam_comment)); ?>">
                        <?php echo esc_html(get_comment_date('', $jaam_comment)); ?></time>
                </p>
                <?php if ($jaam_rating >= 1 && $jaam_rating <= 5) : ?>
                    <p aria-label="<?php echo esc_attr(sprintf(
                        /* translators: %d: rating */
                        __('امتیاز %d از ۵', 'jaamstore'), $jaam_rating)); ?>">
                        <?php echo esc_html(str_repeat('★', $jaam_rating)
                            . str_repeat('☆', 5 - $jaam_rating)); ?>
                    </p>
                <?php endif; ?>
                <div><?php echo wp_kses_post(wpautop((string) $jaam_comment->comment_content)); ?></div>
            </li>
        <?php endforeach; ?>
        <?php if ([] === $jaam_comments && [] === $jaam_pending) : ?>
            <li><?php echo esc_html__('هنوز دیدگاهی برای این محصول ثبت نشده است.', 'jaamstore'); ?></li>
        <?php endif; ?>
    </ol>
    <?php if ($jaam_pages > 1) : ?>
        <nav data-jaam-review-pagination
             aria-label="<?php echo esc_attr__('صفحه‌بندی دیدگاه‌ها', 'jaamstore'); ?>">
            <?php
            echo paginate_links([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links escapes.
                'base' => add_query_arg('cpage', '%#%'),
                'format' => '',
                'current' => $jaam_page,
                'total' => $jaam_pages,
                'prev_text' => __('قبلی', 'jaamstore'),
                'next_text' => __('بعدی', 'jaamstore'),
            ]);
            ?>
        </nav>
    <?php endif; ?>

    <?php if (comments_open($jaam_product_id)) : ?>
        <?php if (!$jaam_can_review) : ?>
            <p><?php echo esc_html__(
                'فقط خریداران تأییدشده این محصول می‌توانند دیدگاه ثبت کنند.',
                'jaamstore'); ?></p>
        <?php elseif (get_option('comment_registration') && $jaam_user_id <= 0) : ?>
            <p><?php echo esc_html__('برای ثبت دیدگاه وارد حساب کاربری شوید.', 'jaamstore'); ?>
                <a href="<?php echo esc_url(wp_login_url(get_permalink($jaam_product_id) . '#reviews')); ?>">
                    <?php echo esc_html__('ورود', 'jaamstore'); ?></a></p>
        <?php else : ?>
            <?php do_action('comment_form_before'); ?>
            <form method="post" action="<?php echo esc_url(site_url('/wp-comments-post.php')); ?>"
                  class="single-product__review-form" id="commentform">
                <?php do_action('comment_form_top'); ?>
                <fieldset>
                    <legend><?php echo esc_html__('امتیاز شما', 'jaamstore'); ?></legend>
                    <div class="single-product__rating">
                        <?php for ($jaam_star = 5; $jaam_star >= 1; $jaam_star--) : ?>
                            <label>
                                <input type="radio" name="rating"
                                       value="<?php echo esc_attr((string) $jaam_star); ?>"
                                       <?php echo $jaam_rating_required ? 'required' : ''; ?>>
                                <?php echo esc_html(sprintf(
                                    /* translators: %d: stars */
                                    __('%d ستاره', 'jaamstore'), $jaam_star)); ?>
                            </label>
                        <?php endfor; ?>
                    </div>
                </fieldset>
                <p>
                    <label for="jaam-review-text"><?php echo esc_html__('دیدگاه شما', 'jaamstore'); ?></label>
                    <textarea id="jaam-review-text" name="comment" rows="5" required><?php
                        echo esc_textarea($jaam_draft); ?></textarea>
                </p>
                <?php if ($jaam_user_id <= 0) : ?>
                    <p><label><?php echo esc_html__('نام', 'jaamstore'); ?>
                        <input type="text" name="author" required autocomplete="name"></label></p>
                    <p><label><?php echo esc_html__('ایمیل', 'jaamstore'); ?>
                        <input type="email" name="email" required autocomplete="email"></label></p>
                <?php endif; ?>
                <input type="hidden" name="comment_post_ID"
                       value="<?php echo esc_attr((string) $jaam_product_id); ?>">
                <input type="hidden" name="comment_parent" value="0">
                <?php if (class_exists('JaamStoreCore\\Catalog\\ReviewGuard')) :
                    wp_nonce_field(
                        \JaamStoreCore\Catalog\ReviewGuard::nonceAction($jaam_product_id),
                        '_jaam_review_nonce');
                endif; ?>
                <?php
                // Captcha/anti-spam plugins hook here (fix1 #7).
                do_action('comment_form', $jaam_product_id);
                ?>
                <button type="submit"><?php echo esc_html__('ثبت دیدگاه', 'jaamstore'); ?></button>
            </form>
            <?php do_action('comment_form_after'); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
