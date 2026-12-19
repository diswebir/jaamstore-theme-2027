<?php
use JaamStore\UI\Icons;
use JaamStore\UI\Jalali;
// One article card for the magazine grids. $args: post (WP_Post), featured?
// (wide golden card), eager? (above-the-fold cover).
$article = $args['post'];
$featured = !empty($args['featured']);
$eager = !empty($args['eager']);
$articleId = $article->ID;
$categories = get_the_category($articleId);
$tag = $categories ? $categories[0]->name : 'مقالات';
$excerpt = has_excerpt($articleId)
    ? wp_strip_all_tags(get_the_excerpt($articleId))
    : wp_trim_words(wp_strip_all_tags((string) $article->post_content), 24);
$search = mb_strtolower(get_the_title($articleId) . ' ' . $excerpt . ' ' . $tag);
$width = $featured ? 820 : 460;
$height = $featured ? 461 : 260;
$loading = $eager ? 'eager' : 'lazy';
$cover = get_the_post_thumbnail(
    $articleId,
    $featured ? 'jaam-article-cover' : 'jaam-article-card',
    ['loading' => $loading, 'width' => $width, 'height' => $height]
);
if ($cover === '') {
    // Same fallback pipeline as the shop cards: ui.js swaps it on error too.
    $cover = sprintf(
        '<img src="%s" data-jaam-fallback alt="" width="%d" height="%d" loading="%s">',
        esc_url(get_theme_file_uri('assets/images/fallbacks/category-tech.png')),
        $width,
        $height,
        $loading
    );
}
?>
<a class="article-card<?php echo $featured ? ' article-feature' : ''; ?>"
   href="<?php echo esc_url(get_permalink($articleId)); ?>"
   data-search="<?php echo esc_attr($search); ?>">
    <div class="article-image"><?php echo $cover ?: ''; ?></div>
    <div class="article-preview">
        <div class="article-meta">
            <span class="article-tag"><?php echo esc_html($tag); ?></span>
            <time datetime="<?php echo esc_attr(get_the_date('c', $articleId)); ?>">
                <?php echo Icons::get('calendar-days', 15), esc_html(Jalali::date((int) strtotime($article->post_date_gmt))); ?>
            </time>
        </div>
        <h2><?php echo esc_html(get_the_title($articleId)); ?></h2>
        <p><?php echo esc_html($excerpt); ?>…</p>
        <span class="read-more">خواندن مقاله <?php echo Icons::get('arrow-left', 17); ?></span>
    </div>
</a>
