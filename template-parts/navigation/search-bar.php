<?php
/**
 * jaamstore — باکس جستجوی هوشمند هدر (پنل پیشنهاد + میزبان رندر زندهٔ JS)
 *
 * حالت خالی: کپسول‌های «جستجوهای پیشنهادی» تب ۳ + لینک همه محصولات.
 * حالت تایپ: JS با `180ms` debounce از `JaamNav.rest` می‌خواند و داخل
 * کانتینرهای `data-search-*` رندر می‌کند (دسته‌ها، محصولات، وضعیت‌ها).
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$placeholder = (string) OptionsSchema::get( 'header.search_placeholder', 'جستجو در محصولات، برندها و دسته‌بندی‌ها…' );
$suggested   = MegaMenuResolver::suggested();
$shop_url    = MegaMenuResolver::shop_url();
?>
<div class="header-search" data-search>
	<form class="search-field" role="search" method="get" action="<?php echo esc_url( $shop_url ); ?>" data-search-form>
		<button class="search-submit" type="submit" aria-label="<?php esc_attr_e( 'جستجو', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'Search', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
		</button>
		<input
			type="text"
			name="q"
			data-search-input
			autocomplete="off"
			maxlength="100"
			enterkeyhint="search"
			role="combobox"
			aria-expanded="false"
			aria-controls="search-results"
			aria-haspopup="dialog"
			aria-label="<?php esc_attr_e( 'جستجو در فروشگاه', 'jaamstore' ); ?>"
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
		/>
		<kbd data-search-kbd>/</kbd>
		<button type="button" class="icon-button" data-search-clear hidden aria-label="<?php esc_attr_e( 'پاک کردن جستجو', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'X', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
		</button>
	</form>

	<div class="search-panel" id="search-results" role="dialog" aria-label="<?php esc_attr_e( 'پیشنهادهای جستجو', 'jaamstore' ); ?>" data-search-panel hidden>
		<div data-search-empty>
			<h3>
				<?php echo Icons::get( 'TrendingUp', 19 ); // phpcs:ignore -- خروجی SVG امن ?>
				<?php esc_html_e( 'جستجوهای پیشنهادی', 'jaamstore' ); ?>
			</h3>
			<?php if ( $suggested ) : ?>
				<div class="search-pills">
					<?php foreach ( $suggested as $item ) : ?>
						<a href="<?php echo esc_url( $item['url'] ); ?>">
							<?php echo esc_html( $item['title'] ); ?>
							<?php echo Icons::get( 'ArrowUpLeft', 15 ); // phpcs:ignore -- خروجی SVG امن ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<a class="search-all" href="<?php echo esc_url( $shop_url ); ?>">
				<?php esc_html_e( 'همه محصولات فروشگاه', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore -- خروجی SVG امن ?>
			</a>
		</div>

		<div data-search-live hidden>
			<div class="search-pills" data-search-cats></div>
			<div data-search-state role="status"></div>
			<div data-search-items></div>
			<a class="search-all" data-search-all href="<?php echo esc_url( $shop_url ); ?>" hidden>
				<?php esc_html_e( 'مشاهده همه نتایج', 'jaamstore' ); ?>
				(<span data-search-total></span>)
				<?php echo Icons::get( 'CornerDownLeft', 17 ); // phpcs:ignore -- خروجی SVG امن ?>
			</a>
		</div>
	</div>
</div>
