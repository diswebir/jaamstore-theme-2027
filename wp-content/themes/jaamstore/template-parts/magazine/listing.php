<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
// The shared magazine listing shell: live search box, capsule category strip,
// optional featured card, the 3-column grid and Persian pagination.
// $args: title, description?, posts (WP_Post[]), feature? (WP_Post), blogUrl.
$title = (string) ($args['title'] ?? 'مجله جم');
$items = (array) ($args['posts'] ?? []);
$feature = $args['feature'] ?? null;
$blogUrl = (string) ($args['blogUrl'] ?? jaam_page_url('blog'));
$currentCat = is_category() ? (int) get_queried_object_id() : 0;
?>
<div class="wrap inner-page mag-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => [$title]]); ?>
    <?php get_template_part('template-parts/ui/page-head', null, [
        'title' => $title,
        'description' => $args['description'] ?? '',
        'actions' => static function (): void {
            echo '<label class="input-search">', Icons::get('search', 19);
            echo '<input type="search" data-mag-search aria-label="جستجو در مجله" placeholder="جستجو در مقاله‌ها">';
            echo '</label>';
        },
    ]); ?>
    <nav class="category-strip" aria-label="موضوعات مجله">
        <a href="<?php echo esc_url($blogUrl); ?>"<?php echo $currentCat ? '' : ' aria-current="page"'; ?>>همه مقاله‌ها</a>
        <?php foreach (get_categories(['hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC']) as $category): ?>
            <a href="<?php echo esc_url(get_category_link($category)); ?>"<?php
                echo $currentCat === (int) $category->term_id ? ' aria-current="page"' : '';
            ?>><?php echo esc_html($category->name); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($feature): ?>
        <?php get_template_part('template-parts/magazine/card', null, ['post' => $feature, 'featured' => true, 'eager' => true]); ?>
    <?php endif; ?>
    <?php if ($items): ?>
        <div class="article-grid" data-mag-grid>
            <?php foreach ($items as $item): ?>
                <?php if ($feature && (int) $item->ID === (int) $feature->ID) continue; ?>
                <?php get_template_part('template-parts/magazine/card', null, ['post' => $item]); ?>
            <?php endforeach; ?>
        </div>
        <div class="empty-state" data-mag-empty hidden>
            <div class="empty-symbol"><?php echo Icons::get('search-x', 32); ?></div>
            <h2>مقاله‌ای پیدا نشد</h2>
            <p>موضوع یا عبارت جستجو را تغییر دهید.</p>
            <button type="button" class="button yellow" data-mag-reset>
                همه مقاله‌ها <?php echo Icons::get('arrow-left', 18); ?>
            </button>
        </div>
        <?php
        $links = paginate_links([
            'prev_text' => Icons::get('chevron-right', 16) . ' قبلی',
            'next_text' => 'بعدی ' . Icons::get('chevron-left', 16),
            'type' => 'plain',
            'mid_size' => 1,
        ]);
        if ($links) {
            // Persian digits in the link labels only; hrefs stay latin.
            $links = preg_replace_callback('/>(\d+)</', static fn(array $m): string => '>' . Normalizer::fa($m[1]) . '<', $links) ?? $links;
            echo '<nav class="pagination" data-mag-pagination>', $links, '</nav>';
        }
        ?>
    <?php else: ?>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'book-open',
            'title' => 'مقاله‌ای منتشر نشده است',
            'description' => 'به‌زودی مطالب تازه‌ای در مجله جم منتشر می‌شود.',
            'url' => home_url('/'),
            'label' => 'بازگشت به خانه',
        ]); ?>
    <?php endif; ?>
</div>
