<?php
use JaamStore\Admin\Content;
use JaamStore\Admin\MetaBoxes;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\{ContentParser, Icons, Jalali};
// The reading page: sticky tools sidebar (type size + auto TOC), the classic
// editor body with anchored headings, comments and three related articles.
get_header();
the_post();
$id = get_the_ID();
$settings = Content::values('post', $id);
$body = ContentParser::anchor(apply_filters('the_content', get_the_content()));
$headings = ContentParser::headings($body);
$showToc = !empty($settings['enable_toc']) && $headings;
$categories = get_the_category($id);
$tag = $categories ? $categories[0] : null;
$minutes = MetaBoxes::minutes($id);
$hasComments = (bool) get_comments(['post_id' => $id, 'number' => 1]);
$relatedArgs = [
    'post_type' => 'post',
    'post_status' => 'publish',
    'has_password' => false,
    'numberposts' => 3,
    'post__not_in' => [$id],
];
if ($tag) {
    $relatedArgs['category__in'] = [(int) $tag->term_id];
}
$related = get_posts($relatedArgs);
if (count($related) < 3) {
    $seen = array_map(static fn($p) => (int) $p->ID, $related);
    foreach (get_posts([
        'post_type' => 'post',
        'post_status' => 'publish',
        'has_password' => false,
        'numberposts' => 3,
        'post__not_in' => array_merge([$id], $seen),
    ]) as $extra) {
        $related[] = $extra;
        if (count($related) >= 3) {
            break;
        }
    }
}
?>
<div class="wrap inner-page article-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => [
        ['مجله جم', jaam_page_url('blog')],
        get_the_title($id),
    ]]); ?>
    <div class="read-layout">
        <aside class="read-sidebar">
            <div class="type-size">
                <?php echo Icons::get('type', 18); ?>
                اندازه متن
                <div>
                    <button type="button" data-size="down" aria-label="کوچک کردن متن"><?php echo Icons::get('minus', 16); ?></button>
                    <b data-size-value>۱۷</b>
                    <button type="button" data-size="up" aria-label="بزرگ کردن متن"><?php echo Icons::get('plus', 16); ?></button>
                </div>
            </div>
            <?php if ($showToc): ?>
                <nav class="toc" aria-label="سرفصل‌های مقاله">
                    <h3><?php echo Icons::get('list', 18); ?> فهرست مطالب</h3>
                    <?php foreach ($headings as [$headingId, $label]): ?>
                        <a href="#<?php echo esc_attr($headingId); ?>"><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
                <details class="toc-mobile">
                    <summary>فهرست مطالب <?php echo Icons::get('chevron-down', 17); ?></summary>
                    <nav aria-label="سرفصل‌های مقاله">
                        <?php foreach ($headings as [$headingId, $label]): ?>
                            <a href="#<?php echo esc_attr($headingId); ?>"><?php echo esc_html($label); ?></a>
                        <?php endforeach; ?>
                    </nav>
                </details>
            <?php endif; ?>
        </aside>
        <article class="article-detail">
            <div class="article-meta">
                <a class="article-tag" href="<?php echo esc_url($tag ? get_category_link($tag) : jaam_page_url('blog')); ?>">
                    <?php echo esc_html($tag ? $tag->name : 'مقالات'); ?>
                </a>
                <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                    <?php echo Icons::get('calendar-days', 16), esc_html(Jalali::date((int) get_post_time('U', true))); ?>
                </time>
                <span><?php echo Icons::get('clock-3', 16), esc_html(Normalizer::fa($minutes)), ' دقیقه مطالعه'; ?></span>
            </div>
            <h1><?php the_title(); ?></h1>
            <?php if (has_post_thumbnail()): ?>
                <?php the_post_thumbnail('jaam-article-cover', ['class' => 'article-cover', 'alt' => get_the_title(), 'width' => 820, 'height' => 461]); ?>
            <?php endif; ?>
            <div class="article-body"><?php echo $body; ?></div>
            <div class="article-end">
                <a href="<?php echo esc_url(jaam_page_url('blog')); ?>"><?php echo Icons::get('arrow-left', 16); ?> بازگشت به مجله</a>
                <?php if ($hasComments || comments_open($id)): ?>
                    <a href="#comments"><?php echo Icons::get('info', 16); ?> دیدگاه‌ها</a>
                <?php endif; ?>
            </div>
        </article>
    </div>
    <?php if ($hasComments || comments_open($id)): ?>
        <?php comments_template(); ?>
    <?php endif; ?>
    <?php if ($related): ?>
        <?php get_template_part('template-parts/ui/section-title', null, [
            'title' => 'مطالب مرتبط',
            'icon' => 'book-open',
            'url' => jaam_page_url('blog'),
        ]); ?>
        <div class="article-grid">
            <?php foreach ($related as $item): ?>
                <?php get_template_part('template-parts/magazine/card', null, ['post' => $item]); ?>
            <?php endforeach; ?>
        </div>
        <?php wp_reset_postdata(); ?>
    <?php endif; ?>
</div>
<?php get_footer(); ?>
