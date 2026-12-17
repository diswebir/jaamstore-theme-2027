<?php
/* Template Name: علاقه‌مندی‌ها */
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
get_header();
$state = Session::read();
$cards = [];
foreach (array_reverse($state['favorites']) as $entry) {
    $id = (int) ($entry['id'] ?? 0);
    $item = $id > 0 && function_exists('wc_get_product') ? wc_get_product($id) : false;
    if ($item && $item->get_status() === 'publish') {
        $cards[] = $item;
    }
}
$suggestions = CollectionQuery::run([], 1, 8, false);
?>
<main class="wrap inner-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => ['علاقه‌مندی‌ها']]); ?>
    <?php get_template_part('template-parts/ui/page-head', null, [
        'title' => 'علاقه‌مندی‌ها',
        'actions' => static function () use ($cards): void {
            echo '<span class="count" data-wishlist-count>', esc_html(JaamStore\Catalog\Normalizer::fa((string) count($cards)) . ' محصول'), '</span>';
        },
    ]); ?>
    <div class="product-grid" data-wishlist-grid<?php echo $cards ? '' : ' hidden'; ?>>
        <?php foreach ($cards as $item): ?>
            <?php get_template_part('template-parts/catalog/product-card', null, ['item' => $item]); ?>
        <?php endforeach; ?>
    </div>
    <div data-wishlist-empty<?php echo $cards ? ' hidden' : ''; ?>>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'heart',
            'title' => 'لیست علاقه‌مندی‌ها خالی است',
            'description' => 'با انتخاب قلب روی کارت هر محصول، آن را اینجا نگه دارید.',
            'actions' => static function (): void {
            },
        ]); ?>
        <?php if ($suggestions['ids']): _prime_post_caches($suggestions['ids'], true, true); ?>
        <div data-wishlist-rail>
            <?php
            $items = [];
            foreach ($suggestions['ids'] as $id) {
                $item = function_exists('wc_get_product') ? wc_get_product((int) $id) : false;
                if ($item) {
                    $items[] = $item;
                }
            }
            if ($items) {
                get_template_part('template-parts/catalog/product-rail', null, [
                    'items' => $items,
                    'settings' => ['title' => 'پیشنهادهای جم', 'icon' => 'sparkles'],
                ]);
            }
            ?>
        </div>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
