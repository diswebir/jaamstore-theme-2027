<?php
/**
 * Template Name: همه دسته‌بندی‌ها
 *
 * jaamstore — صفحهٔ همه دسته‌بندی‌ها (کارت‌های خانواده از دسته‌های واقعی).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$terms = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'parent'     => 0,
	)
);

if ( ! is_array( $terms ) || is_wp_error( $terms ) ) {
	$terms = array();
}

// حذف «دسته‌بندی‌نشده» وقتی محصولی ندارد.
$terms = array_values(
	array_filter(
		$terms,
		static function ( $term ) {
			if ( 'uncategorized' === (string) $term->slug ) {
				return (int) $term->count > 0;
			}

			return true;
		}
	)
);
?>
<div class="wrap inner-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'دسته‌بندی کالاها', 'jaamstore' ) ) ) ); ?>

	<?php
	get_template_part(
		'template-parts/ui/page-head',
		null,
		array(
			'title'   => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
			'actions' => '<a class="button outline" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'فروشگاه', 'jaamstore' ) . Icons::get( 'ArrowLeft', 17 ) . '</a>',
		)
	);
	?>

	<?php if ( ! $terms ) : ?>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'   => 'LayoutGrid',
				'title'  => __( 'هنوز دسته‌بندی‌ای ساخته نشده است', 'jaamstore' ),
				'text'   => __( 'پس از ساخت دسته‌بندی‌ها در ووکامرس، این صفحه به‌صورت خودکار پر می‌شود.', 'jaamstore' ),
				'href'   => wc_get_page_permalink( 'shop' ),
				'action' => __( 'رفتن به فروشگاه', 'jaamstore' ),
			)
		);
		?>
	<?php else : ?>
		<div class="family-cards">
			<?php foreach ( $terms as $group ) : ?>
				<?php
				$children = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false,
						'parent'     => (int) $group->term_id,
					)
				);
				$children = ( is_array( $children ) && ! is_wp_error( $children ) ) ? $children : array();

				$total = (int) $group->count;
				foreach ( $children as $child ) {
					$total += (int) $child->count;
				}

				$art = trim( (string) get_term_meta( $group->term_id, '_jaam_cat_art', true ) );
				$img = '';
				if ( '' !== $art ) {
					$img = str_starts_with( $art, 'http' ) || str_starts_with( $art, '/' )
						? $art
						: \JaamStore\Admin\ThemeOptions\StudioPresets::url( $art );
				}
				?>
				<section class="family-card family-<?php echo esc_attr( $group->slug ); ?>">
					<a href="<?php echo esc_url( get_term_link( $group, 'product_cat' ) ); ?>" class="family-heading">
						<div>
							<h2><?php echo esc_html( $group->name ); ?></h2>
							<span>
								<?php
								printf(
									/* translators: %s: تعداد محصولات */
									esc_html__( 'مشاهده %s محصول', 'jaamstore' ),
									esc_html( \JaamStore\Catalog\Normalizer::fa( number_format( $total, 0, '.', '٬' ) ) )
								);
								?>
								<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore ?>
							</span>
						</div>
						<?php if ( $img ) : ?>
							<img src="<?php echo esc_url( $img ); ?>" alt="" loading="lazy">
						<?php endif; ?>
					</a>
					<?php if ( $children ) : ?>
						<div class="family-links">
							<?php foreach ( $children as $child ) : ?>
								<a href="<?php echo esc_url( get_term_link( $child, 'product_cat' ) ); ?>">
									<?php echo esc_html( $child->name ); ?>
									<small>
										<?php
										echo (int) $child->count > 0
											? esc_html( \JaamStore\Catalog\Normalizer::fa( (string) (int) $child->count ) )
											: esc_html__( 'بدون محصول', 'jaamstore' );
										?>
									</small>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
<?php
get_footer();
