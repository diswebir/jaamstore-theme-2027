<?php
/**
 * صفحه اصلی پویای فروشگاه (فاز ۵ — پلن 01).
 *
 * هشت بخش از تب ۴ تنظیمات («صفحه اصلی ساز») با ترتیب و فعال/غیرفعال پنل؛
 * داده محصولات از موتور کاتالوگ فاز ۳ و داده ساختاری از HomepageResolver.
 * بخش خالی (مثلاً ریلی بدون محصول) طبق پلن مخفی می‌شود.
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsStorage;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Homepage\HomepageResolver;
use JaamStore\UI\Icons;

get_header();

$data    = HomepageResolver::resolve();
$general = OptionsStorage::get_section( 'general' );

$categories_page = function_exists( 'get_page_by_path' ) ? get_page_by_path( 'categories' ) : null;
$categories_url  = $categories_page ? (string) get_permalink( $categories_page ) : home_url( '/categories' );

// رندر یک ریل محصول صفحه اصلی (+ راهنمای مدیر وقتی خالی است).
$render_rail = static function ( array $rail, bool $is_first ) use ( $general ): void {
	$result     = CollectionQuery::query( (array) ( $rail['query'] ?? array() ) );
	$products   = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();

	if ( $products ) {
		get_template_part(
			'template-parts/catalog/product-rail',
			null,
			array(
				'title'    => (string) ( $rail['title'] ?? '' ),
				'icon'     => (string) ( $rail['icon'] ?? '' ),
				'href'     => (string) ( $rail['url'] ?? '' ),
				'products' => $products,
			)
		);
	} elseif ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		// راهنمای مدیر: ریل خالی برای بازدیدکننده مخفی است.
		?>
		<div class="catalog-note" role="note">
			<?php
			echo Icons::get( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب.
			printf(
				/* translators: %s لینک افزودن محصول در پیشخوان */
				esc_html__( 'ریل «%1$s» هنوز محصولی ندارد و برای بازدیدکنندگان نمایش داده نمی‌شود. %2$s', 'jaamstore' ),
				esc_html( (string) ( $rail['title'] ?? '' ) ),
				'<a href="' . esc_url( admin_url( 'post-new.php?post_type=product' ) ) . '">' . esc_html__( 'افزودن محصول', 'jaamstore' ) . '</a>' // phpcs:ignore WordPress.Security.EscapeOutput -- لینک داخلی با esc_url ساخته شده است.
			);
			?>
		</div>
		<?php
	}

	if ( $is_first && ! empty( $general['catalog_note_enabled'] ) && '' !== trim( (string) ( $general['catalog_note_text'] ?? '' ) ) ) {
		?>
		<p class="catalog-note"><?php echo esc_html( (string) $general['catalog_note_text'] ); ?></p>
		<?php
	}
};
?>
<main id="main-content">
	<div class="wrap home-wrap">
		<?php
		foreach ( $data['sections'] as $section ) {
			if ( empty( $section['enabled'] ) ) {
				continue;
			}
			switch ( $section['key'] ) {
				case 'hero':
					get_template_part(
						'template-parts/home/hero',
						null,
						array(
							'slides'       => $data['slides'],
							'side_banners' => $data['side_banners'],
						)
					);
					break;

				case 'category_row':
					get_template_part(
						'template-parts/home/category-row',
						null,
						array(
							'items'          => $data['categories'],
							'categories_url' => $categories_url,
						)
					);
					break;

				case 'rail1':
					$render_rail( $data['rails']['rail1'], true );
					break;

				case 'decision':
					get_template_part( 'template-parts/home/decision', null, array( 'decision' => $data['decision'] ) );
					break;

				case 'brands':
					get_template_part( 'template-parts/home/brands', null, array( 'brands' => $data['brands'] ) );
					break;

				case 'rail2':
					$render_rail( $data['rails']['rail2'], false );
					break;

				case 'magazine':
					get_template_part( 'template-parts/home/magazine-tease', null, array( 'magazine' => $data['magazine'] ) );
					break;

				case 'benefits':
					get_template_part( 'template-parts/home/benefits', null, array( 'benefits' => $data['benefits'] ) );
					break;
			}
		}

		// محتوای دستی برگه اصلی (در صورت وجود) انتهای صفحه می‌آید تا چیزی از دست نرود.
		if ( have_posts() ) {
			while ( have_posts() ) {
				the_post();
				if ( '' !== trim( (string) get_the_content() ) ) {
					?>
					<div class="article-body"><?php the_content(); ?></div>
					<?php
				}
			}
		}
		?>
	</div>
</main>
<?php
get_footer();
