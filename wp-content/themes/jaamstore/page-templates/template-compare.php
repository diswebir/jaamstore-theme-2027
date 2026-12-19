<?php
/**
 * Template Name: مقایسه محصولات
 * Template Post Type: page
 *
 * Advanced compare (JS-P6-T13; plan 06/02 §2.3–§2.5). The board
 * model is core's ComparisonBoard; this template only renders.
 * Selection order = column order, max 4. The list itself lives in
 * the phase-6 Store (doc 01); ?ids= renders the same board
 * server-side for shared links and for compare.js fragment
 * rebuilds, then the Store syncs the visitor's own list.
 * Inquiry prices never print a number (DtoPrice via the board).
 *
 * @package JaamStore
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_options = class_exists('JaamStoreCore\\Options\\OptionsStore')
    ? \JaamStoreCore\Options\OptionsStore::make()->get() : [];
$jaam_config = array_intersect_key($jaam_options, array_flip(
    ['attr_brand', 'attr_storage', 'attr_ram', 'attr_color',
     'filter_attributes', 'spec_groups', 'spec_aliases', 'spec_priority']));
$jaam_rest_base = function_exists('rest_url')
    ? rest_url('jaamstore/v1') : '';
$jaam_compare_url = (string) get_permalink(get_queried_object_id());
$jaam_phone = preg_replace('/[^0-9+]/', '',
    (string) ($jaam_options['consult_mobile']
        ?? $jaam_options['landline_phone'] ?? ''));

$jaam_ids = [];
foreach (explode(',', (string) ($_GET['ids'] ?? '')) as $jaam_raw) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only board render.
    $jaam_id = (int) trim($jaam_raw);
    if ($jaam_id > 0 && !in_array($jaam_id, $jaam_ids, true)) {
        $jaam_ids[] = $jaam_id;
    }
}
$jaam_ids = array_slice($jaam_ids, 0, 4);

$jaam_board = ['products' => [], 'groups' => [], 'truncated' => 0];
if ([] !== $jaam_ids
    && class_exists('JaamStoreCore\\Catalog\\IndexWooSource')
    && class_exists('JaamStoreCore\\Catalog\\ComparisonBoard')) {
    $jaam_source = new \JaamStoreCore\Catalog\IndexWooSource();
    $jaam_products = [];
    foreach ($jaam_ids as $jaam_id) {
        if ('publish' !== get_post_status($jaam_id)) {
            continue;
        }
        $jaam_row = $jaam_source->product($jaam_id);
        if (is_array($jaam_row)
            && 'hidden' !== (string) ($jaam_row['visibility'] ?? '')) {
            $jaam_products[] = $jaam_row;
        }
    }
    $jaam_board = (new \JaamStoreCore\Catalog\ComparisonBoard())
        ->build($jaam_products, $jaam_config);
}
$jaam_cols = count($jaam_board['products']);
// Same-category picker suggestions (fix round 1 item 18):
// first board product's category_slug for compare-picker.js.
$jaam_suggest_slug = (string) ($jaam_board['products'][0]['category_slug'] ?? '');
$jaam_rendered_ids = implode(',', array_column($jaam_board['products'], 'id'));

// Parent categories for the picker filter (dynamic, classic).
$jaam_parent_cats = get_terms(['taxonomy' => 'product_cat',
    'parent' => 0, 'hide_empty' => true]);
if (!is_array($jaam_parent_cats)) {
    $jaam_parent_cats = [];
}

// ?ids= is a shared-link render only: canonical is the bare
// permalink and Enqueue::robots sends noindex,follow, so
// id combinations never become indexable URLs (item 6).
add_filter('get_canonical_url',
    static fn (): string => (string) get_permalink(
        get_queried_object_id()));
get_header();
?>
<main id="main" class="site-main comparison-page" tabindex="-1"
    data-compare-page data-rest-base="<?php echo esc_url($jaam_rest_base); ?>"
    data-compare-url="<?php echo esc_url($jaam_compare_url); ?>">
    <div class="wrap">
        <div class="page-head">
            <h1><?php the_title(); ?></h1>
        </div>

        <div data-compare-dynamic>
        <?php if (0 === $jaam_cols) : ?>
            <div class="compare-start" data-board-ids="">
                <button type="button" data-compare-add>
                    <span><?php echo Icons::get('plus', 26); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></span>
                    <?php esc_html_e('انتخاب محصول اول', 'jaamstore'); ?>
                    <small><?php esc_html_e('برای شروع مقایسه یک محصول انتخاب کنید', 'jaamstore'); ?></small>
                </button>
                <div aria-hidden="true">
                    <?php echo Icons::get('arrow-right-left', 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                </div>
                <button type="button" data-compare-add>
                    <span><?php echo Icons::get('plus', 26); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></span>
                    <?php esc_html_e('انتخاب محصول دوم', 'jaamstore'); ?>
                    <small><?php esc_html_e('حداکثر ۴ محصول کنار هم مقایسه می‌شوند', 'jaamstore'); ?></small>
                </button>
            </div>
            <div class="compare-suggestions" data-compare-suggestions
                aria-label="<?php esc_attr_e('پیشنهاد برای مقایسه', 'jaamstore'); ?>"></div>
        <?php else : ?>
            <?php if (1 === $jaam_cols) : ?>
                <p class="compare-guide" role="status">
                    <?php esc_html_e('یک محصول دیگر اضافه کنید تا تفاوت‌ها را کنار هم ببینید.', 'jaamstore'); ?>
                </p>
            <?php endif; ?>
            <div class="comparison-controls">
                <label class="toggle-line">
                    <input type="checkbox" data-compare-diff>
                    <?php esc_html_e('فقط تفاوت‌ها', 'jaamstore'); ?>
                </label>
                <label>
                    <span class="visually-hidden"><?php esc_html_e('جستجوی مشخصات', 'jaamstore'); ?></span>
                    <input type="search" class="input-search" data-compare-search
                        placeholder="<?php esc_attr_e('جستجوی مشخصات…', 'jaamstore'); ?>">
                </label>
                <?php if ($jaam_cols < 4) : ?>
                    <button type="button" class="button" data-compare-add>
                        <?php esc_html_e('افزودن محصول', 'jaamstore'); ?>
                    </button>
                <?php endif; ?>
            </div>
            <p class="swipe-help">
                <?php echo Icons::get('chevrons-left-right', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                <?php esc_html_e('برای دیدن بقیه ستون‌ها جدول را بکشید', 'jaamstore'); ?>
            </p>
            <div class="comparison-board" data-board-ids="<?php echo esc_attr($jaam_rendered_ids); ?>"
                data-category-slug="<?php echo esc_attr($jaam_suggest_slug); ?>"
                tabindex="0" role="table"
                aria-label="<?php esc_attr_e('جدول مقایسه محصولات', 'jaamstore'); ?>">
                <div class="compare-table cols-<?php echo (int) $jaam_cols; ?>"
                    style="--cols:<?php echo (int) $jaam_cols; ?>">
                    <div class="comp-line compare-intro" role="row">
                        <div class="comparison-key" role="columnheader">
                            <strong><?php esc_html_e('مقایسه', 'jaamstore'); ?></strong>
                            <small><?php
                                echo esc_html(sprintf(
                                    /* translators: %s: product count. */
                                    __('%s محصول', 'jaamstore'),
                                    number_format_i18n($jaam_cols)));
                            ?></small>
                        </div>
                        <?php foreach ($jaam_board['products'] as $jaam_p) : ?>
                            <div class="compare-product" role="columnheader">
                                <button type="button" class="icon-button"
                                    data-compare-remove="<?php echo (int) $jaam_p['id']; ?>"
                                    aria-label="<?php echo esc_attr(sprintf(
                                        /* translators: %s: product name. */
                                        __('حذف «%s» از مقایسه', 'jaamstore'),
                                        (string) $jaam_p['short_name'])); ?>">
                                    <?php echo Icons::get('x', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                </button>
                                <a href="<?php echo esc_url((string) $jaam_p['url']); ?>">
                                    <?php if ('' !== (string) ($jaam_p['image']['src'] ?? '')) : ?>
                                        <img src="<?php echo esc_url((string) $jaam_p['image']['src']); ?>"
                                            alt="<?php echo esc_attr((string) ($jaam_p['image']['alt'] ?? '')); ?>"
                                            width="105" height="105" loading="lazy" decoding="async">
                                    <?php endif; ?>
                                    <strong><?php echo esc_html((string) $jaam_p['short_name']); ?></strong>
                                </a>
                                <small data-price-label="<?php echo (int) $jaam_p['id']; ?>">
                                    <?php if (!empty($jaam_p['price']['is_inquiry'])) : ?>
                                        <?php esc_html_e('استعلامی', 'jaamstore'); ?>
                                    <?php else : ?>
                                        <?php get_template_part('template-parts/ui/money', null, [
                                            'amount' => (int) $jaam_p['price']['price_toman'],
                                            'currency' => 'toman', 'state' => 'price']); ?>
                                    <?php endif; ?>
                                </small>
                                <?php if (!empty($jaam_p['lowest_price'])) : ?>
                                    <span class="lowest-price-badge">
                                        <?php esc_html_e('کمترین قیمت', 'jaamstore'); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (empty($jaam_p['in_stock'])) : ?>
                                    <span class="compare-stock"><?php esc_html_e('ناموجود', 'jaamstore'); ?></span>
                                <?php elseif (!empty($jaam_p['price']['is_inquiry'])) : ?>
                                    <?php if ('' !== $jaam_phone) : ?>
                                        <a class="button" href="<?php echo esc_url('tel:' . $jaam_phone); ?>">
                                            <?php esc_html_e('استعلام قیمت', 'jaamstore'); ?>
                                        </a>
                                    <?php endif; ?>
                                <?php elseif (!empty($jaam_p['purchasable'])
                                    && 'variable' !== $jaam_p['type']) : ?>
                                    <button type="button" class="button"
                                        data-compare-cart="<?php echo (int) $jaam_p['id']; ?>">
                                        <?php esc_html_e('افزودن به سبد', 'jaamstore'); ?>
                                    </button>
                                <?php else : ?>
                                    <a class="button" href="<?php echo esc_url((string) $jaam_p['url']); ?>">
                                        <?php esc_html_e('مشاهده محصول', 'jaamstore'); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach ($jaam_board['groups'] as $jaam_group) : ?>
                        <details class="compare-group" open role="rowgroup">
                            <summary><span><?php echo esc_html((string) $jaam_group['title']); ?></span></summary>
                            <?php foreach ($jaam_group['rows'] as $jaam_row) : ?>
                                <div class="comp-line compare-spec<?php echo !empty($jaam_row['diff']) ? ' show-diff' : ''; ?>" role="row"
                                    data-diff="<?php echo !empty($jaam_row['diff']) ? '1' : '0'; ?>"
                                    data-search="<?php echo esc_attr((string) $jaam_row['label'] . ' '
                                        . implode(' ', array_map('strval', $jaam_row['values']))); ?>">
                                    <div class="comparison-key" role="rowheader"><span>
                                        <?php echo esc_html((string) $jaam_row['label']); ?>
                                        <?php if (!empty($jaam_row['diff'])) : ?>
                                            <small class="diff-badge"><?php esc_html_e('متفاوت', 'jaamstore'); ?></small>
                                        <?php endif; ?>
                                    </span></div>
                                    <?php foreach ($jaam_row['values'] as $jaam_i => $jaam_value) : ?>
                                        <div class="compare-value" role="cell"
                                            aria-label="<?php echo esc_attr(
                                                (string) ($jaam_board['products'][$jaam_i]['short_name'] ?? '')
                                                . '، ' . (string) $jaam_row['label']
                                                . ': ' . (string) $jaam_value); ?>"><bdi><?php echo esc_html((string) $jaam_value); ?></bdi></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ((int) $jaam_board['truncated'] > 0) : ?>
                <p class="compare-truncated" role="status"><?php
                    echo esc_html(sprintf(
                        /* translators: %s: hidden row count. */
                        __('%s مشخصه کم‌اهمیت‌تر برای خوانایی جدول نمایش داده نشد.', 'jaamstore'),
                        number_format_i18n((int) $jaam_board['truncated'])));
                ?></p>
            <?php endif; ?>
            <div class="compare-filter-empty" data-compare-filter-empty hidden>
                <p><?php esc_html_e('مشخصه‌ای با این پالایه پیدا نشد.', 'jaamstore'); ?></p>
                <button type="button" class="button" data-compare-filter-clear>
                    <?php esc_html_e('پاک کردن پالایه‌ها', 'jaamstore'); ?>
                </button>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <dialog class="modal compare-picker" id="jaam-compare-picker"
        data-compare-picker data-rest-base="<?php echo esc_url($jaam_rest_base); ?>"
        aria-labelledby="jaam-compare-picker-title">
        <div class="modal-inside">
            <div class="modal-title">
                <h2 id="jaam-compare-picker-title"><?php esc_html_e('انتخاب محصول برای مقایسه', 'jaamstore'); ?></h2>
                <button type="button" class="icon-button modal-close" data-modal-close
                    aria-label="<?php esc_attr_e('بستن پنجره', 'jaamstore'); ?>">
                    <?php echo Icons::get('x', 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                </button>
            </div>
            <div class="picker-form">
                <label>
                    <span class="visually-hidden"><?php esc_html_e('جستجوی محصول', 'jaamstore'); ?></span>
                    <input type="search" data-picker-search data-initial-focus
                        placeholder="<?php esc_attr_e('جستجوی محصول…', 'jaamstore'); ?>">
                </label>
                <label>
                    <span class="visually-hidden"><?php esc_html_e('دسته‌بندی', 'jaamstore'); ?></span>
                    <select data-picker-category>
                        <option value=""><?php esc_html_e('همه دسته‌ها', 'jaamstore'); ?></option>
                        <?php foreach ($jaam_parent_cats as $jaam_cat) : ?>
                            <option value="<?php echo esc_attr((string) $jaam_cat->slug); ?>">
                                <?php echo esc_html((string) $jaam_cat->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="text-action" data-picker-clear-search>
                    <?php esc_html_e('پاک کردن جستجو', 'jaamstore'); ?>
                </button>
            </div>
            <div class="picker-state" data-picker-state role="status" hidden></div>
            <div class="picker-items" data-picker-items></div>
            <div class="picker-end">
                <button type="button" class="button" data-picker-prev>
                    <?php esc_html_e('قبلی', 'jaamstore'); ?>
                </button>
                <span data-picker-page aria-live="polite"></span>
                <button type="button" class="button" data-picker-next>
                    <?php esc_html_e('بعدی', 'jaamstore'); ?>
                </button>
            </div>
        </div>
    </dialog>
</main>
<?php
get_footer();
wp_footer();
