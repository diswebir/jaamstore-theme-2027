<?php
/**
 * Component sample fixture (JS-P1-T40, deferrable; axe fixture JS-P1-T38).
 * Test environment only — never routed in production. Renders every ui
 * primitive in empty/long/full states for visual review (README §2.1
 * matrix) and axe serious=0 at G1. Include inside a WP test page with
 * theme CSS/JS enqueued, or standalone with wp-stubs for markup checks.
 */

declare(strict_types=1);

if (!class_exists('JaamStore\\UI\\Icons')) {
	require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';
}
if (!class_exists('JaamStore\\UI\\SlotHtml')) {
	require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/SlotHtml.php';
}

$jaam_ui = __DIR__ . '/../../wp-content/themes/jaamstore/template-parts/ui/';
$jaam_render = static function (string $part, array $args) use ($jaam_ui): void {
	include $jaam_ui . $part . '.php';
};
?>
<main id="main" class="jaam-ui-fixture" lang="fa" dir="rtl" tabindex="-1">
	<?php $jaam_render('crumbs', ['items' => [['فروشگاه', '/shop/'], ['گوشی موبایل', '/product-category/mobile/'], 'عنوان بسیار بلند محصول برای بررسی برش بصری در موبایل']]); ?>
	<?php $jaam_render('page-head', ['title' => 'فروشگاه', 'description' => 'توضیح کوتاه صفحه']); ?>
	<?php $jaam_render('page-head', ['title' => '']); ?>
	<?php $jaam_render('section-title', ['title' => 'پیشنهادهای امروز', 'icon' => 'zap', 'url' => '/shop/']); ?>
	<?php $jaam_render('section-title', ['title' => 'بدون لینک مشاهده همه']); ?>
	<?php $jaam_render('empty-state', ['title' => 'محصولی پیدا نشد', 'text' => 'جستجو نتیجه‌ای نداشت.', 'action_label' => 'رفتن به فروشگاه', 'action_url' => '/shop/']); ?>
	<?php $jaam_render('empty-state', ['title' => 'حالت خالی بدون اقدام']); ?>
	<p><?php $jaam_render('money', ['amount' => 1234567]); ?></p>
	<p><?php $jaam_render('money', ['amount' => 12345670, 'currency' => 'rial']); ?></p>
	<p><?php $jaam_render('money', ['amount' => 0]); ?></p>
	<p><?php $jaam_render('money', ['state' => 'inquiry']); ?></p>
	<?php $jaam_render('skeleton', ['rows' => 3]); ?>
	<button type="button" class="button" data-modal-open="fixture-modal">باز کردن مودال</button>
	<?php $jaam_render('modal', ['id' => 'fixture-modal', 'title' => 'مودال نمونه', 'content_html' => '<button type="button" data-initial-focus>اقدام اصلی</button> <button type="button" data-modal-open="fixture-gallery">گالری</button>']); ?>
	<?php $jaam_render('modal', ['id' => 'fixture-gallery', 'title' => 'گالری نمونه', 'content_html' => '<button type="button" data-initial-focus>تصویر بعدی</button>']); ?>
	<?php $jaam_render('toast', []); ?>
</main>
