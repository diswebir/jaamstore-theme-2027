<?php
/**
 * jaamstore — فرم فیلتر فروشگاه (سایدبار دسکتاپ + شیت موبایل).
 *
 * بدون JS هم کار می‌کند (GET استاندارد)؛ JS فقط ارسال خودکار و جداکنندهٔ زنده را اضافه می‌کند.
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type string $action  آدرس پایهٔ آرشیو (بدون کوئری).
 *     @type array  $args    آرگومان‌های کوئری جاری (CollectionQuery).
 *     @type string $q       عبارت جستجوی جاری.
 *     @type array  $result  خروجی CollectionQuery::query (facets).
 *     @type bool   $mobile  حالت شیت موبایل.
 * }
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\Storefront\ArchiveView;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = isset( $args['action'] ) ? (string) $args['action'] : home_url( '/' );
$cq     = isset( $args['args'] ) && is_array( $args['args'] ) ? $args['args'] : array();
$q      = isset( $args['q'] ) ? (string) $args['q'] : '';
$result = isset( $args['result'] ) && is_array( $args['result'] ) ? $args['result'] : array();
$mobile = ! empty( $args['mobile'] );

$brands  = (array) ( $result['brands'] ?? array() );
$storage = (array) ( $result['storage'] ?? array() );
$ram     = (array) ( $result['ram'] ?? array() );
?>
<form class="filter-form" method="get" action="<?php echo esc_url( $action ); ?>" data-filter-form>
	<?php if ( '' !== $q ) : ?>
		<input type="hidden" name="q" value="<?php echo esc_attr( $q ); ?>">
	<?php endif; ?>
	<?php if ( ! empty( $cq['sort'] ) && 'default' !== $cq['sort'] ) : ?>
		<input type="hidden" name="sort" value="<?php echo esc_attr( (string) $cq['sort'] ); ?>">
	<?php endif; ?>
	<?php if ( ! empty( $cq['view'] ) ) : ?>
		<input type="hidden" name="view" value="<?php echo esc_attr( (string) $cq['view'] ); ?>">
	<?php endif; ?>

	<div class="filter-top">
		<strong>
			<?php echo Icons::get( 'SlidersHorizontal', 18 ); // phpcs:ignore ?>
			<?php esc_html_e( 'فیلترها', 'jaamstore' ); ?>
		</strong>
		<a href="<?php echo esc_url( $action ); ?>"><?php esc_html_e( 'حذف فیلترها', 'jaamstore' ); ?></a>
	</div>

	<label class="toggle-line">
		<span><?php esc_html_e( 'فقط محصولات موجود', 'jaamstore' ); ?></span>
		<input type="checkbox" role="switch" name="available" value="1" data-auto-submit<?php checked( ! empty( $cq['available'] ) ); ?>>
	</label>

	<?php if ( count( $brands ) > 1 ) : ?>
		<details open class="filter-group">
			<summary>
				<?php esc_html_e( 'برند', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
			</summary>
			<div class="filter-options">
				<?php foreach ( $brands as $brand ) : ?>
					<label>
						<input type="checkbox" name="brand" value="<?php echo esc_attr( $brand ); ?>" data-auto-submit<?php checked( (string) ( $cq['brand'] ?? '' ), $brand ); ?>>
						<?php echo esc_html( $brand ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</details>
	<?php endif; ?>

	<details open class="filter-group">
		<summary>
			<?php esc_html_e( 'محدوده قیمت', 'jaamstore' ); ?>
			<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
		</summary>
		<div class="amount-inputs">
			<label>
				<span><?php esc_html_e( 'از', 'jaamstore' ); ?></span>
				<input type="text" inputmode="numeric" name="min" data-price-input placeholder="<?php esc_attr_e( '۰', 'jaamstore' ); ?>" value="<?php echo esc_attr( ! empty( $cq['min'] ) ? (string) $cq['min'] : '' ); ?>">
				<span><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
			</label>
			<label>
				<span><?php esc_html_e( 'تا', 'jaamstore' ); ?></span>
				<input type="text" inputmode="numeric" name="max" data-price-input placeholder="<?php esc_attr_e( 'بدون محدودیت', 'jaamstore' ); ?>" value="<?php echo esc_attr( ! empty( $cq['max'] ) ? (string) $cq['max'] : '' ); ?>">
				<span><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
			</label>
			<p class="form-error" role="alert" data-price-error hidden></p>
			<button type="submit" class="button outline"><?php esc_html_e( 'اعمال محدوده قیمت', 'jaamstore' ); ?></button>
		</div>
	</details>

	<?php if ( $storage ) : ?>
		<details class="filter-group"<?php echo ! empty( $cq['storage'] ) ? ' open' : ''; ?>>
			<summary>
				<?php esc_html_e( 'حافظه داخلی', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
			</summary>
			<div class="filter-options">
				<?php foreach ( $storage as $value ) : ?>
					<label>
						<input type="checkbox" name="storage" value="<?php echo esc_attr( $value ); ?>" data-auto-submit<?php checked( is_array( $cq['storage'] ?? null ) ? '' : (string) ( $cq['storage'] ?? '' ), $value ); ?>>
						<?php echo esc_html( '1' === (string) $value ? __( '۱ ترابایت', 'jaamstore' ) : Normalizer::fa( (string) $value ) . ' گیگابایت' ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</details>
	<?php endif; ?>

	<?php if ( $ram ) : ?>
		<details class="filter-group"<?php echo ! empty( $cq['ram'] ) ? ' open' : ''; ?>>
			<summary>
				<?php esc_html_e( 'حافظه رم', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
			</summary>
			<div class="filter-options">
				<?php foreach ( $ram as $value ) : ?>
					<label>
						<input type="checkbox" name="ram" value="<?php echo esc_attr( $value ); ?>" data-auto-submit<?php checked( is_array( $cq['ram'] ?? null ) ? '' : (string) ( $cq['ram'] ?? '' ), $value ); ?>>
						<?php echo esc_html( Normalizer::fa( (string) $value ) . ' گیگابایت' ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</details>
	<?php endif; ?>

	<?php foreach ( ArchiveView::extra_filters() as $taxonomy ) : ?>
		<?php
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			)
		);
		if ( ! is_array( $terms ) || is_wp_error( $terms ) || ! $terms ) {
			continue;
		}
		$tax_obj   = get_taxonomy( $taxonomy );
		$tax_label = ( $tax_obj && ! is_wp_error( $tax_obj ) ) ? (string) $tax_obj->label : $taxonomy;
		$current   = (string) ( $cq['tax'][ $taxonomy ] ?? '' );
		?>
		<details class="filter-group"<?php echo $current ? ' open' : ''; ?>>
			<summary>
				<?php echo esc_html( $tax_label ); ?>
				<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore ?>
			</summary>
			<div class="filter-options">
				<?php foreach ( $terms as $term ) : ?>
					<label>
						<input type="checkbox" name="f_<?php echo esc_attr( $taxonomy ); ?>" value="<?php echo esc_attr( $term->slug ); ?>" data-auto-submit<?php checked( $current, $term->slug ); ?>>
						<?php echo esc_html( $term->name ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</details>
	<?php endforeach; ?>

	<?php if ( $mobile ) : ?>
		<div class="mobile-filter-foot">
			<button type="submit" class="button yellow">
				<?php esc_html_e( 'اعمال فیلترها', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
			</button>
		</div>
	<?php else : ?>
		<noscript>
			<button type="submit" class="button outline"><?php esc_html_e( 'اعمال فیلترها', 'jaamstore' ); ?></button>
		</noscript>
	<?php endif; ?>
</form>
