<?php
/**
 * نوار جستجوی هدر با پنل پیشنهادها/نتایج زنده (فاز ۴ گام ۱).
 *
 * فرم بدون JS هم کار می‌کند (GET به صفحه فروشگاه با پارامتر q)؛ رفتار تعاملی
 * (پنل، جستجوی AJAX، میانبرها) در navigation.js سوار همین مارکاپ می‌شود.
 * بلوک «پیشنهادهای جستجو» از تنظیمات تب «هدر» می‌آید و بلوک نتایج توسط JS پر
 * می‌شود.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$shop_url    = jaam_page_url( 'shop', '/shop' );
$placeholder = (string) jaam_option( 'header', 'search_placeholder', __( 'جستجو در محصولات، برندها و دسته‌بندی‌ها…', 'jaamstore' ) );
$suggestions = jaam_option( 'header', 'search_suggestions', array() );
if ( ! is_array( $suggestions ) ) {
	$suggestions = array();
}
?>
<div class="header-search" data-jaam-search>
	<form class="search-field" role="search" method="get" action="<?php echo esc_url( $shop_url ); ?>">
		<button class="search-submit" type="submit" aria-label="<?php esc_attr_e( 'جستجو', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'search', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<input
			id="jaam-search-input"
			type="search"
			name="q"
			value=""
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			autocomplete="off"
			maxlength="100"
			role="combobox"
			aria-expanded="false"
			aria-haspopup="listbox"
			aria-autocomplete="list"
			aria-controls="search-results"
			aria-label="<?php esc_attr_e( 'جستجو در فروشگاه', 'jaamstore' ); ?>"
		>
		<kbd data-search-kbd>/</kbd>
		<button class="icon-button search-clear" type="button" data-search-clear aria-label="<?php esc_attr_e( 'پاک کردن جستجو', 'jaamstore' ); ?>" hidden>
			<?php echo Icons::get( 'x', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
	</form>
	<div class="search-panel" id="search-results" role="dialog" aria-label="<?php esc_attr_e( 'پیشنهادهای جستجو', 'jaamstore' ); ?>" hidden>
		<div data-search-block="suggestions">
			<h3>
				<?php echo Icons::get( 'trending-up', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'جستجوهای پیشنهادی', 'jaamstore' ); ?>
			</h3>
			<?php if ( $suggestions ) : ?>
				<div class="search-pills">
					<?php foreach ( $suggestions as $suggestion ) : ?>
						<?php
						if ( ! is_array( $suggestion ) ) {
							continue;
						}
						$s_label = trim( (string) ( $suggestion['label'] ?? '' ) );
						$s_query = trim( (string) ( $suggestion['query'] ?? '' ) );
						$s_url   = trim( (string) ( $suggestion['url'] ?? '' ) );
						if ( '' === $s_label && '' === $s_query ) {
							continue;
						}
						if ( '' === $s_url ) {
							$s_url = add_query_arg( 'q', '' !== $s_query ? $s_query : $s_label, $shop_url );
						} elseif ( '/' === substr( $s_url, 0, 1 ) ) {
							$s_url = home_url( $s_url );
						}
						?>
						<a href="<?php echo esc_url( $s_url ); ?>">
							<?php echo esc_html( '' !== $s_label ? $s_label : $s_query ); ?>
							<?php echo Icons::get( 'arrow-up-left', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<a class="search-all" href="<?php echo esc_url( $shop_url ); ?>">
				<?php esc_html_e( 'همه محصولات فروشگاه', 'jaamstore' ); ?>
				<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		</div>
		<div data-search-block="results" hidden>
			<div class="search-pills" data-search-cats></div>
			<div data-search-state></div>
			<div data-search-items></div>
			<a class="search-all" data-search-all href="<?php echo esc_url( $shop_url ); ?>">
				<span data-search-all-text><?php esc_html_e( 'مشاهده همه نتایج', 'jaamstore' ); ?></span>
				<?php echo Icons::get( 'corner-down-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		</div>
	</div>
</div>
