<?php
/**
 * فرم فیلتر آرشیو فروشگاه (FilterForm رفرنس — listing.tsx).
 *
 * نسخه سمت سرور: GET به نشانی صفحه جاری؛ دسکتاپ سابمیت خودکار روی تغییر
 * (sliders.js)، شیت موبایل دکمه «اعمال فیلترها» دارد.
 *
 * $args:
 *  - state: خروجی CollectionQuery::normalize_params
 *  - facets: ['brands','storage','ram'] از نتیجه CollectionQuery::query
 *  - action: نشانی صفحه جاری بدون کوئری (فرم GET)
 *  - clear_url: نشانی پاک‌کردن همه فیلترها (حفظ جستجو/مرتب‌سازی/نما)
 *  - keep: مقادیر نمایشی حفظ‌شدنی برای input مخفی — ['q','sort','view']
 *  - mobile: true داخل شیت موبایل (دکمه پایانی اعمال)
 *
 * @package JaamStore
 */

use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$state       = isset( $args['state'] ) && is_array( $args['state'] ) ? $args['state'] : array();
$facets      = isset( $args['facets'] ) && is_array( $args['facets'] ) ? $args['facets'] : array();
$form_action = isset( $args['action'] ) ? (string) $args['action'] : home_url( '/shop' );
$clear_url   = isset( $args['clear_url'] ) ? (string) $args['clear_url'] : $form_action;
$keep        = isset( $args['keep'] ) && is_array( $args['keep'] ) ? $args['keep'] : array();
$is_mobile   = ! empty( $args['mobile'] );

$brands         = isset( $facets['brands'] ) && is_array( $facets['brands'] ) ? $facets['brands'] : array();
$storage_values = isset( $facets['storage'] ) && is_array( $facets['storage'] ) ? $facets['storage'] : array();
$ram_values     = isset( $facets['ram'] ) && is_array( $facets['ram'] ) ? $facets['ram'] : array();

$min_display = ! empty( $state['min'] ) ? Normalizer::format_price( (float) $state['min'] ) : '';
$max_display = ! empty( $state['max'] ) ? Normalizer::format_price( (float) $state['max'] ) : '';
?>
<form class="filter-form" method="get" action="<?php echo esc_url( $form_action ); ?>" data-jaam-filter-form>
	<div class="filter-top">
		<strong>
			<?php echo Icons::get( 'sliders-horizontal', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php esc_html_e( 'فیلترها', 'jaamstore' ); ?>
		</strong>
		<a class="filter-reset" href="<?php echo esc_url( $clear_url ); ?>"><?php esc_html_e( 'حذف فیلترها', 'jaamstore' ); ?></a>
	</div>

	<label class="toggle-line">
		<span><?php esc_html_e( 'فقط محصولات موجود', 'jaamstore' ); ?></span>
		<input
			type="checkbox"
			role="switch"
			name="available"
			value="1"
			<?php checked( ! empty( $state['available'] ) ); ?>
		>
	</label>

	<?php if ( count( $brands ) > 1 ) : ?>
	<details open class="filter-group">
		<summary>
			<?php esc_html_e( 'برند', 'jaamstore' ); ?>
			<?php echo Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</summary>
		<div class="filter-options">
			<?php foreach ( $brands as $brand ) : ?>
			<label>
				<input
					type="checkbox"
					name="brand"
					value="<?php echo esc_attr( $brand ); ?>"
					<?php checked( (string) ( $state['brand'] ?? '' ) === (string) $brand ); ?>
				>
				<?php echo esc_html( $brand ); ?>
			</label>
			<?php endforeach; ?>
		</div>
	</details>
	<?php endif; ?>

	<details open class="filter-group">
		<summary>
			<?php esc_html_e( 'محدوده قیمت', 'jaamstore' ); ?>
			<?php echo Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</summary>
		<div class="amount-inputs">
			<label>
				<span><?php esc_html_e( 'از', 'jaamstore' ); ?></span>
				<input
					type="text"
					inputmode="numeric"
					name="min"
					value="<?php echo esc_attr( $min_display ); ?>"
					placeholder="۰"
					aria-label="<?php esc_attr_e( 'حداقل قیمت به تومان', 'jaamstore' ); ?>"
				>
				<span><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
			</label>
			<label>
				<span><?php esc_html_e( 'تا', 'jaamstore' ); ?></span>
				<input
					type="text"
					inputmode="numeric"
					name="max"
					value="<?php echo esc_attr( $max_display ); ?>"
					placeholder="<?php esc_attr_e( 'بدون محدودیت', 'jaamstore' ); ?>"
					aria-label="<?php esc_attr_e( 'حداکثر قیمت به تومان', 'jaamstore' ); ?>"
				>
				<span><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
			</label>
			<p class="form-error" role="alert" hidden></p>
			<?php if ( ! $is_mobile ) : ?>
			<button type="submit" class="button outline"><?php esc_html_e( 'اعمال محدوده قیمت', 'jaamstore' ); ?></button>
			<?php endif; ?>
		</div>
	</details>

	<?php
	$facet_groups = array();
	if ( $storage_values ) {
		$facet_groups['storage'] = array( __( 'حافظه داخلی', 'jaamstore' ), $storage_values );
	}
	if ( $ram_values ) {
		$facet_groups['ram'] = array( __( 'حافظه رم', 'jaamstore' ), $ram_values );
	}
	foreach ( $facet_groups as $field => $group ) {
		list( $group_label, $values ) = $group;
		?>
	<details class="filter-group"<?php echo ! empty( $state[ $field ] ) ? ' open' : ''; ?>>
		<summary>
			<?php echo esc_html( $group_label ); ?>
			<?php echo Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</summary>
		<div class="filter-options">
			<?php
			foreach ( $values as $value ) {
				$label = 'storage' === $field
					? ArchivePresenter::storage_label( (string) $value )
					: ArchivePresenter::ram_label( (string) $value );
				?>
			<label>
				<input
					type="checkbox"
					name="<?php echo esc_attr( $field ); ?>"
					value="<?php echo esc_attr( $value ); ?>"
					<?php checked( (string) ( $state[ $field ] ?? '' ) === (string) $value ); ?>
				>
				<?php echo esc_html( $label ); ?>
			</label>
			<?php } ?>
		</div>
	</details>
	<?php } ?>

	<?php foreach ( $keep as $key => $value ) : ?>
		<?php if ( '' !== (string) $value ) : ?>
	<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( $is_mobile ) : ?>
	<div class="mobile-filter-foot">
		<button type="submit" class="button yellow">
			<?php esc_html_e( 'اعمال فیلترها', 'jaamstore' ); ?>
			<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
	</div>
	<?php endif; ?>
</form>
