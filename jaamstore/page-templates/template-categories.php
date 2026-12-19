<?php
/**
 * Template Name: همه دسته‌بندی‌ها
 *
 * صفحه «همه دسته‌بندی‌ها» (CategoriesPage رفرنس — home.tsx):
 * کارت خانواده هر دسته سطح اول با شمارنده تجمیعی و لینک زیردسته‌ها.
 * داده از CategoryTree (فاز ۵)؛ تصویر کارت از متای `_jaam_cat_art` دسته.
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\CategoryTermMeta;
use JaamStore\Catalog\CategoryTree;
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

$families = CategoryTree::families();
$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
if ( '' === $shop_url ) {
	$shop_url = home_url( '/shop' );
}

ob_start();
?>
<a class="button outline" href="<?php echo esc_url( $shop_url ); ?>">
	<?php esc_html_e( 'فروشگاه', 'jaamstore' ); ?>
	<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
</a>
<?php
$head_actions = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'دسته‌بندی کالاها', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array(
				'title'        => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
				'actions_html' => $head_actions,
			)
		);

		if ( $families ) :
			?>
		<div class="family-cards">
			<?php
			foreach ( $families as $family ) {
				$family_term     = $family['term'];
				$term_url = get_term_link( $family_term );
				if ( is_wp_error( $term_url ) ) {
					continue;
				}
				$art = CategoryTermMeta::art_url( (int) $family_term->term_id );
				?>
			<section class="family-card family-<?php echo esc_attr( $family_term->slug ); ?>">
				<a href="<?php echo esc_url( $term_url ); ?>" class="family-heading">
					<div>
						<h2><?php echo esc_html( $family_term->name ); ?></h2>
						<span>
							<?php
							printf(
								/* translators: %s شمار محصول خانواده به‌صورت فارسی */
								esc_html__( 'مشاهده %s محصول', 'jaamstore' ),
								esc_html( Normalizer::fa( (string) $family['count'] ) )
							);
							?>
							<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</span>
					</div>
					<?php if ( '' !== $art ) : ?>
					<img src="<?php echo esc_url( $art ); ?>" alt="" loading="lazy">
					<?php endif; ?>
				</a>
				<div class="family-links">
					<?php
					foreach ( $family['children'] as $child ) {
						$child_term = $child['term'];
						$child_url  = get_term_link( $child_term );
						if ( is_wp_error( $child_url ) ) {
							continue;
						}
						?>
					<a href="<?php echo esc_url( $child_url ); ?>">
						<?php echo esc_html( $child_term->name ); ?>
						<small><?php echo $child['count'] > 0 ? esc_html( Normalizer::fa( (string) $child['count'] ) ) : esc_html__( 'بدون محصول', 'jaamstore' ); ?></small>
					</a>
						<?php
					}

					// میان‌بُرهای مدل‌محور رفرنس برای دو خانواده پرتردد.
					if ( 'apple-macbook' === (string) $family_term->slug ) {
						foreach ( array( __( 'مک‌بوک ایر', 'jaamstore' ), __( 'مک‌بوک پرو', 'jaamstore' ) ) as $model_label ) {
							?>
					<a href="<?php echo esc_url( add_query_arg( 'q', $model_label, (string) $term_url ) ); ?>">
							<?php echo esc_html( $model_label ); ?>
							<?php echo Icons::get( 'chevron-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
							<?php
						}
					} elseif ( 'janebi' === (string) $family_term->slug ) {
						?>
					<a href="<?php echo esc_url( add_query_arg( 'q', __( 'پاوربانک', 'jaamstore' ), (string) $term_url ) ); ?>">
						<?php echo esc_html__( 'پاوربانک', 'jaamstore' ); ?>
						<?php echo Icons::get( 'chevron-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
						<?php
					}
					?>
				</div>
			</section>
			<?php } ?>
		</div>
			<?php
		else :
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				array(
					'icon'  => 'layout-grid',
					'title' => __( 'هنوز دسته‌بندی‌ای ثبت نشده است', 'jaamstore' ),
					'text'  => __( 'پس از ساخت دسته‌های محصول در پیشخوان، اینجا نمایش داده می‌شوند.', 'jaamstore' ),
				)
			);
		endif;
		?>
	</div>
</main>
<?php
get_footer();
