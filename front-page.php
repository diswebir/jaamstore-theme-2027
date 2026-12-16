<?php
/**
 * jaamstore — صفحهٔ اصلی پویا (فاز ۵).
 *
 * ترتیب و on/off بخش‌ها از «صفحه اصلی ساز کلاسیک» (تب ۴ پنل) خوانده می‌شود.
 * هیچ محتوای هاردکدشده‌ای در این فایل نیست.
 *
 * @package JaamStore
 */

use JaamStore\Storefront\HomeBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

foreach ( HomeBuilder::sections() as $section ) {
	if ( ! $section['on'] ) {
		continue;
	}

	switch ( $section['id'] ) {
		case 'hero':
			// بنرهای کناری داخل هیرو رندر می‌شوند (شبیه رفرنس).
			get_template_part(
				'template-parts/home/store-hero',
				null,
				array( 'banners_on' => HomeBuilder::section_on( 'banners' ) )
			);
			break;

		case 'banners':
			// در store-hero اجرا می‌شود.
			break;

		case 'category_row':
			$orbs = HomeBuilder::orbs();
			if ( $orbs ) {
				get_template_part( 'template-parts/home/category-row', null, array( 'items' => $orbs ) );
			}
			break;

		case 'rail_1':
			get_template_part(
				'template-parts/home/product-rail',
				null,
				array(
					'rail'        => HomeBuilder::rail( 'rail_1' ),
					'empty_hint'  => true,
				)
			);

			// یادداشت زیر کاتالوگ بلافاصله بعد از ریل اول.
			$note = HomeBuilder::note();
			if ( $note['on'] && '' !== trim( $note['text'] ) ) {
				?>
				<p class="catalog-note"><?php echo esc_html( $note['text'] ); ?></p>
				<?php
			}
			break;

		case 'decision':
			get_template_part( 'template-parts/home/decision-links' );
			break;

		case 'brands':
			$brands = HomeBuilder::brands();
			if ( $brands['items'] ) {
				get_template_part( 'template-parts/home/brand-choices', null, array( 'data' => $brands ) );
			}
			break;

		case 'rail_2':
			get_template_part(
				'template-parts/home/product-rail',
				null,
				array(
					'rail'       => HomeBuilder::rail( 'rail_2' ),
					'empty_hint' => true,
				)
			);
			break;

		case 'magazine':
			$posts = HomeBuilder::magazine();
			if ( $posts ) {
				get_template_part( 'template-parts/home/magazine-tease', null, array( 'posts' => $posts ) );
			}
			break;

		case 'benefits':
			get_template_part( 'template-parts/home/benefits' );
			break;
	}
}

get_footer();
