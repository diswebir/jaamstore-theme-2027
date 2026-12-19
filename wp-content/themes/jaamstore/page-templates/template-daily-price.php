<?php
declare(strict_types=1);

/**
 * Template Name: لیست قیمت روز
 * Template Post Type: page
 *
 * Daily price list (JS-P5-T27/T28/T29, plan 05/04 §3-§4).
 * Prices are the current WooCommerce prices (DailyPriceQueryService,
 * single source); search/brand/sort are client-side and create no
 * URL parameters — incoming filter parameters from old links are
 * ignored in rendering, canonical stays the page base (/daily-price/)
 * and the page stays index,follow with no separate noindex rule.
 * Bulk editing is only linked (phase-2 tab 5, jaam_edit_prices);
 * no second bulk logic lives here.
 *
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_options = class_exists('JaamStoreCore\\Options\\OptionsStore')
    ? \JaamStoreCore\Options\OptionsStore::make()->get() : [];
$jaam_data = class_exists('JaamStoreCore\\Catalog\\DailyPriceQueryService')
    ? \JaamStoreCore\Catalog\DailyPriceQueryService::query($jaam_options)
    : ['rows' => [], 'brands' => [], 'updated_at' => null, 'per_page' => 100];
$jaam_rows = (array) $jaam_data['rows'];
$jaam_updated_at = $jaam_data['updated_at'] ?? null;
$jaam_threshold = class_exists('JaamStoreCore\\Pricing\\PriceFreshness')
    ? \JaamStoreCore\Pricing\PriceFreshness::thresholdHours($jaam_options) : 24;
$jaam_stale = class_exists('JaamStoreCore\\Pricing\\PriceFreshness')
    && \JaamStoreCore\Pricing\PriceFreshness::isStale(
        is_int($jaam_updated_at) ? $jaam_updated_at : null, time(), $jaam_threshold);
$jaam_banner = trim((string) ($jaam_options['daily_price_banner'] ?? ''));
$jaam_phone = preg_replace('/[^0-9+]/', '',
    (string) ($jaam_options['consult_mobile'] ?? $jaam_options['landline_phone'] ?? ''));
$jaam_per_page = max(1, min(100, (int) ($jaam_data['per_page'] ?? 100)));
$jaam_can_edit_prices = current_user_can('jaam_edit_prices')
    || current_user_can('manage_options');
$jaam_timezone = (string) get_option('timezone_string', 'Asia/Tehran');

// Canonical base + index,follow regardless of incoming parameters.
add_filter('get_canonical_url',
    static fn (): string => (string) get_permalink(get_queried_object_id()));
add_filter('wp_robots', static function (array $robots): array {
    unset($robots['noindex'], $robots['nofollow']);
    $robots['index'] = true;
    $robots['follow'] = true;
    return $robots;
});
// Route CSS/JS (daily-price) is Enqueue's budget-guarded path.

$jaam_price_cell = static function (array $row): void {
    if (!empty($row['is_inquiry']) || 'inquiry' === ($row['price_state'] ?? '')) {
        echo esc_html__('استعلام قیمت', 'jaamstore');
        return;
    }
    if ('range' === ($row['price_state'] ?? '')) {
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $row['price_min'], 'currency' => 'toman', 'state' => 'price']);
        echo ' ' . esc_html__('تا', 'jaamstore') . ' ';
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $row['price_max'], 'currency' => 'toman', 'state' => 'price']);
        return;
    }
    get_template_part('template-parts/ui/money', null,
        ['amount' => (int) $row['price_toman'], 'currency' => 'toman', 'state' => 'price']);
    if ('default_variation' === ($row['price_state'] ?? '')) {
        echo ' ' . esc_html__('(واریانت پیش‌فرض)', 'jaamstore');
    }
};
get_header();
?>
<main id="main" class="site-main daily-price" tabindex="-1" data-jaam-daily-price>
    <div class="daily-price__head">
        <h1><?php the_title(); ?></h1>
        <?php if ('' !== $jaam_phone) : ?>
            <a class="daily-price__call" href="<?php echo esc_url('tel:' . $jaam_phone); ?>">
                <?php echo esc_html__('استعلام تلفنی', 'jaamstore'); ?></a>
        <?php endif; ?>
    </div>
    <?php if ('' !== $jaam_banner) : ?>
        <p class="daily-price__banner"><?php echo esc_html($jaam_banner); ?></p>
    <?php endif; ?>
    <?php if (is_int($jaam_updated_at)
        && class_exists('JaamStoreCore\\Pricing\\PriceFreshness')) : ?>
        <p class="daily-price__updated">
            <?php echo esc_html__('آخرین به‌روزرسانی قیمت‌ها:', 'jaamstore'); ?>
            <time datetime="<?php echo esc_attr(gmdate('c', $jaam_updated_at)); ?>">
                <?php echo esc_html(\JaamStoreCore\Pricing\PriceFreshness::formatJalali(
                    $jaam_updated_at, $jaam_timezone)); ?>
            </time>
        </p>
    <?php endif; ?>
    <?php if ($jaam_stale) : ?>
        <p class="daily-price__stale" role="alert">
            <?php echo esc_html__(
                'قیمت‌ها ممکن است تغییر کرده باشند؛ برای اطمینان استعلام تلفنی بگیرید.',
                'jaamstore'); ?>
        </p>
    <?php endif; ?>
    <?php if ($jaam_can_edit_prices) : ?>
        <p><a class="daily-price__edit-link"
              href="<?php echo esc_url(admin_url('admin.php?page=jaamstore-panel#shop')); ?>">
            <?php echo esc_html__('ویرایش گروهی قیمت‌ها', 'jaamstore'); ?></a></p>
    <?php endif; ?>

    <?php if ([] === $jaam_rows) : ?>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'search-x',
            'title' => __('هنوز قیمتی برای نمایش ثبت نشده است.', 'jaamstore'),
            'action_label' => '' !== $jaam_phone ? __('استعلام تلفنی', 'jaamstore') : '',
            'action_url' => '' !== $jaam_phone ? 'tel:' . $jaam_phone : '',
        ]); ?>
    <?php else : ?>
        <script type="application/json" data-jaam-daily-data><?php
            echo wp_json_encode(['rows' => $jaam_rows, 'per_page' => $jaam_per_page],
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        ?></script>
        <div class="daily-price__controls">
            <label><?php echo esc_html__('جستجوی مدل', 'jaamstore'); ?>
                <input type="search" data-jaam-daily-search
                       placeholder="<?php echo esc_attr__('نام مدل…', 'jaamstore'); ?>">
            </label>
            <label><?php echo esc_html__('برند', 'jaamstore'); ?>
                <select data-jaam-daily-brand>
                    <option value=""><?php echo esc_html__('همه برندها', 'jaamstore'); ?></option>
                    <?php foreach ((array) $jaam_data['brands'] as $jaam_brand) : ?>
                        <option value="<?php echo esc_attr((string) $jaam_brand); ?>">
                            <?php echo esc_html((string) $jaam_brand); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?php echo esc_html__('مرتب‌سازی', 'jaamstore'); ?>
                <select data-jaam-daily-sort>
                    <option value="default"><?php echo esc_html__('پیش‌فرض', 'jaamstore'); ?></option>
                    <option value="price-asc"><?php echo esc_html__('ارزان‌ترین', 'jaamstore'); ?></option>
                    <option value="price-desc"><?php echo esc_html__('گران‌ترین', 'jaamstore'); ?></option>
                    <option value="name"><?php echo esc_html__('نام مدل', 'jaamstore'); ?></option>
                </select>
            </label>
            <p data-jaam-daily-count aria-live="polite"></p>
        </div>
        <div class="daily-price__table-wrap">
            <table class="daily-price__table">
                <thead>
                    <tr>
                        <th scope="col"><?php echo esc_html__('مدل', 'jaamstore'); ?></th>
                        <th scope="col"><?php echo esc_html__('حافظه و رم', 'jaamstore'); ?></th>
                        <th scope="col"><?php echo esc_html__('قیمت (تومان)', 'jaamstore'); ?></th>
                        <th scope="col"><?php echo esc_html__('مقایسه', 'jaamstore'); ?></th>
                    </tr>
                </thead>
                <tbody data-jaam-daily-rows>
                    <?php foreach (array_slice($jaam_rows, 0, $jaam_per_page) as $jaam_row) : ?>
                        <tr data-product-id="<?php echo esc_attr((string) (int) $jaam_row['id']); ?>">
                            <td class="daily-price__name">
                                <?php if (!empty($jaam_row['image']['src'])) : ?>
                                    <img src="<?php echo esc_url((string) $jaam_row['image']['src']); ?>"
                                         alt="<?php echo esc_attr((string) ($jaam_row['image']['alt'] ?? '')); ?>"
                                         width="48" height="48" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <a href="<?php echo esc_url((string) $jaam_row['url']); ?>">
                                    <?php echo esc_html((string) $jaam_row['title']); ?></a>
                                <?php if (empty($jaam_row['in_stock'])
                                    && empty($jaam_row['is_inquiry'])) : ?>
                                    <span class="daily-price__badge">
                                        <?php echo esc_html__('ناموجود', 'jaamstore'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="daily-price__spec"><?php echo esc_html(
                                implode(' / ', array_filter([
                                    (string) $jaam_row['storage'],
                                    (string) $jaam_row['ram']])) ?: '—'); ?></td>
                            <td class="daily-price__price"><?php $jaam_price_cell($jaam_row); ?></td>
                            <td>
                                <?php if (!empty($jaam_row['can_buy'])) : ?>
                                <button type="button" class="daily-price__buy"
                                        data-jaam-daily-buy="<?php echo esc_attr((string) (int) $jaam_row['id']); ?>">
                                    <?php echo esc_html__('افزودن به سبد', 'jaamstore'); ?>
                                </button>
                                <?php endif; ?>
                                <button type="button" class="daily-price__compare"
                                        data-jaam-compare="<?php echo esc_attr((string) (int) $jaam_row['id']); ?>"
                                        aria-pressed="false">
                                    <?php echo esc_html__('افزودن به مقایسه', 'jaamstore'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p data-jaam-daily-empty hidden>
            <?php echo esc_html__('مدلی با این جستجو پیدا نشد.', 'jaamstore'); ?></p>
        <?php if (!empty($jaam_data['capped'])) : ?>
            <p class="daily-price__capped" role="status"><?php echo esc_html(sprintf(
                /* translators: %s: row cap */
                __('نمایش %s مدل اول؛ برای مدل‌های بیشتر از فروشگاه جستجو کنید یا استعلام تلفنی بگیرید.', 'jaamstore'),
                number_format_i18n(count($jaam_rows)))); ?></p>
        <?php endif; ?>
        <button type="button" class="daily-price__more" data-jaam-daily-more
                <?php echo count($jaam_rows) > $jaam_per_page ? '' : 'hidden'; ?>>
            <?php echo esc_html__('نمایش بیشتر', 'jaamstore'); ?></button>
    <?php endif; ?>
</main>
<?php
get_footer();
wp_footer();
?>
</body>
</html>
