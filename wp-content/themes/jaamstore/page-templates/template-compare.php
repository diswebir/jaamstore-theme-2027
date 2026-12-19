<?php
/* Template Name: مقایسه محصولات */
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
get_header();
$state = Session::read();
$compareIds = [];
foreach ($state['compare'] as $entry) {
    $id = (int) ($entry['id'] ?? 0);
    if ($id > 0) {
        $compareIds[] = $id;
    }
}
$count = count($compareIds);
$suggestions = [];
if ($count < 2) {
    $result = CollectionQuery::run([], 1, 10, false);
    _prime_post_caches($result['ids'], true, true);
    foreach ($result['ids'] as $id) {
        if (in_array((int) $id, $compareIds, true)) {
            continue;
        }
        $item = function_exists('wc_get_product') ? wc_get_product((int) $id) : false;
        if ($item) {
            $suggestions[] = $item;
        }
        if (count($suggestions) >= 8) {
            break;
        }
    }
}
?>
<main class="wrap inner-page comparison-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => ['مقایسه محصولات']]); ?>
    <?php get_template_part('template-parts/ui/page-head', null, [
        'title' => 'مقایسه پیشرفته محصولات',
        'description' => 'حداکثر ۴ محصول را انتخاب کنید و مشخصات آن‌ها را کنار هم ببینید.',
        'actions' => static function () use ($count): void { ?>
            <div class="comp-buttons" data-comp-actions<?php echo $count ? '' : ' hidden'; ?>>
                <button type="button" class="text-action" data-compare-clear><?php echo Icons::get('trash-2', 17); ?> پاک کردن همه</button>
                <button type="button" class="button yellow" data-picker data-add-compare<?php echo $count >= 4 ? ' hidden' : ''; ?>><?php echo Icons::get('plus', 19); ?> افزودن محصول</button>
            </div>
        <?php },
    ]); ?>
    <div data-compare-body>
        <?php if ($count): ?>
            <div class="comparison-board" data-board>
                <p class="lookup-state" role="status"><?php echo Icons::get('loader-circle', 18); ?> در حال بارگذاری جدول…</p>
            </div>
        <?php else: ?>
            <section class="compare-start">
                <button type="button" data-picker>
                    <span><?php echo Icons::get('plus', 24); ?></span>
                    <strong>انتخاب محصول اول</strong>
                    <small>جستجو و افزودن</small>
                </button>
                <div><?php echo Icons::get('arrow-right-left', 24); ?></div>
                <button type="button" data-picker>
                    <span><?php echo Icons::get('plus', 24); ?></span>
                    <strong>انتخاب محصول دوم</strong>
                    <small>جستجو و افزودن</small>
                </button>
            </section>
        <?php endif; ?>
    </div>
    <?php if ($count < 2 && $suggestions): ?>
        <div data-compare-rail>
            <?php get_template_part('template-parts/catalog/product-rail', null, [
                'items' => $suggestions,
                'settings' => ['title' => 'پیشنهادهای مقایسه', 'icon' => 'sparkles'],
            ]); ?>
        </div>
    <?php endif; ?>
    <?php
    $parents = get_terms([
        'taxonomy' => 'product_cat',
        'parent' => 0,
        'hide_empty' => false,
        'number' => 8,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (is_wp_error($parents)) {
        $parents = [];
    }
    ?>
    <?php get_template_part('template-parts/ui/dialog', null, [
        'id' => 'jaam-picker',
        'class' => 'picker',
        'title' => 'انتخاب محصول برای مقایسه',
        'render' => static function () use ($parents): void { ?>
            <div class="picker-form">
                <label class="input-search">
                    <?php echo Icons::get('search', 20); ?>
                    <input type="search" data-picker-search data-initial-focus placeholder="نام مدل یا برند را بنویسید" aria-label="جستجوی محصول برای مقایسه">
                </label>
                <select data-picker-category aria-label="دسته محصول">
                    <option value="">همه دسته‌ها</option>
                    <?php foreach ($parents as $term): ?>
                        <option value="<?php echo esc_attr($term->slug); ?>"><?php echo esc_html($term->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="picker-items" data-picker-items></div>
            <div class="picker-end">
                <span data-picker-count>۰ از ۴ محصول</span>
                <div data-picker-pages hidden>
                    <button type="button" class="icon-button" data-picker-prev aria-label="صفحه قبلی محصولات"><?php echo Icons::get('chevron-right', 18); ?></button>
                    <span data-picker-page>۱ از ۱</span>
                    <button type="button" class="icon-button" data-picker-next aria-label="صفحه بعدی محصولات"><?php echo Icons::get('chevron-left', 18); ?></button>
                </div>
            </div>
        <?php },
    ]); ?>
</main>
<?php get_footer(); ?>
