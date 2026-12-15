<?php
/**
 * تست‌های واحد نگاشت هوشمند ویژگی‌ها و گروه‌بندی مشخصات فنی.
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\AttributeMapper;
use PHPUnit\Framework\TestCase;

final class AttributeMapperTest extends TestCase {

	protected function setUp(): void {
		jaam_test_reset();
	}

	/* --------------------------------------------------------- تشخیص نقش‌ها */

	public function test_detects_brand_attribute(): void {
		$this->assertTrue( AttributeMapper::matches_role( 'brand', 'برند' ) );
		$this->assertTrue( AttributeMapper::matches_role( 'brand', 'شرکت سازنده' ) );
		$this->assertTrue( AttributeMapper::matches_role( 'brand', 'Brand' ) );
		$this->assertFalse( AttributeMapper::matches_role( 'brand', 'وزن' ) );
	}

	public function test_detects_storage_but_not_ram(): void {
		$this->assertTrue( AttributeMapper::matches_role( 'storage', 'حافظه داخلی' ) );
		$this->assertTrue( AttributeMapper::matches_role( 'storage', 'ظرفیت' ) );
		// «حافظه رم» نباید به عنوان حافظه داخلی شناخته شود.
		$this->assertFalse( AttributeMapper::matches_role( 'storage', 'حافظه رم' ) );
	}

	public function test_detects_ram_attribute(): void {
		$this->assertTrue( AttributeMapper::matches_role( 'ram', 'حافظه رم' ) );
		$this->assertTrue( AttributeMapper::matches_role( 'ram', 'رم' ) );
		$this->assertFalse( AttributeMapper::matches_role( 'ram', 'رنگ بندی' ) );
	}

	public function test_detects_color_attribute(): void {
		$this->assertTrue( AttributeMapper::matches_role( 'color', 'رنگ بندی' ) );
		$this->assertTrue( AttributeMapper::matches_role( 'color', 'رنگ' ) );
		$this->assertFalse( AttributeMapper::matches_role( 'color', 'وزن' ) );
	}

	/* ------------------------------------------------- نگاشت دستی ادمین */

	public function test_manual_mapping_wins_over_detection(): void {
		OptionsSchema::update(
			array(
				'shop' => array( 'map_brand' => 'CustomBrandAttr' ),
			)
		);

		$this->assertSame(
			'CustomBrandAttr',
			AttributeMapper::resolve_role( 'brand', array( 'برند' ) )
		);
	}

	public function test_auto_detection_falls_back_to_attribute_names(): void {
		$this->assertSame( 'حافظه داخلی', AttributeMapper::resolve_role( 'storage', array( 'وزن', 'حافظه داخلی' ) ) );
		$this->assertSame( 'حافظه رم', AttributeMapper::resolve_role( 'ram', array( 'حافظه رم' ) ) );
		$this->assertSame( '', AttributeMapper::resolve_role( 'brand', array( 'وزن' ) ) );
	}

	public function test_brand_prefers_product_brand_taxonomy(): void {
		$GLOBALS['jaam_test']['taxonomies'] = array( 'product_brand' );
		$GLOBALS['jaam_test']['postmeta'][12]['_terms_product_brand'] = array( 'شیائومی' );

		$product = new \WC_Product( 12 );
		$product->set_name( 'گوشی موبایل مدل ناشناخته' );

		$this->assertSame( 'شیائومی', AttributeMapper::brand_from_context( $product ) );
	}

	/* -------------------------------------------------- گروه‌بندی مشخصات */

	public function test_group_specs_buckets_by_configured_groups(): void {
		$specs = array(
			'حافظه داخلی' => '256 گیگابایت',
			'وزن'        => '200 گرم',
		);

		$groups = AttributeMapper::group_specs( $specs );
		$names  = array_column( $groups, 'name' );

		$this->assertContains( 'صفحه‌نمایش و طراحی', $names );
		$this->assertContains( 'سخت‌افزار و حافظه', $names );
		$this->assertNotContains( 'سایر مشخصات', $names );

		foreach ( $groups as $group ) {
			$this->assertNotEmpty( $group['rows'], 'گروه خالی نباید برگردانده شود.' );
		}
	}

	public function test_group_specs_puts_unknown_keys_in_others(): void {
		$specs = array(
			'حافظه داخلی'    => '256',
			'قلم استایلوس'  => 'بله',
		);

		$groups = AttributeMapper::group_specs( $specs );
		$names  = array_column( $groups, 'name' );

		$this->assertContains( 'سایر مشخصات', $names );

		$others = null;
		foreach ( $groups as $group ) {
			if ( 'سایر مشخصات' === $group['name'] ) {
				$others = $group;
			}
		}

		$this->assertNotNull( $others );
		$this->assertSame( array( 'قلم استایلوس' ), array_column( $others['rows'], 0 ) );
	}

	public function test_group_specs_hides_all_groups_when_specs_empty(): void {
		$this->assertSame( array(), AttributeMapper::group_specs( array() ) );
	}

	public function test_group_specs_respects_admin_configured_groups(): void {
		OptionsSchema::update(
			array(
				'shop' => array(
					'spec_groups' => array(
						array( 'name' => 'گروه سفارشی', 'keys' => 'ویژگی خاص,رنگ' ),
					),
				),
			)
		);

		$groups = AttributeMapper::group_specs( array( 'ویژگی خاص' => 'مقدار', 'چیز دیگر' => 'x' ) );
		$names  = array_column( $groups, 'name' );

		$this->assertContains( 'گروه سفارشی', $names );
		$this->assertContains( 'سایر مشخصات', $names );
		$this->assertNotContains( 'سخت‌افزار و حافظه', $names );
	}

	/* ------------------------------------------- متادیتای سفارشی محصول */

	public function test_custom_specs_reads_classic_metabox_rows(): void {
		update_post_meta(
			10,
			'_jaam_custom_specs',
			array(
				array( 'group' => 'A', 'key' => 'رنگ', 'value' => 'مشکی' ),
				array( 'group' => 'A', 'key' => 'ضخامت', 'value' => '۷٫۸ میلی‌متر' ),
			)
		);

		$product = new \WC_Product( 10 );
		$specs   = AttributeMapper::custom_specs( $product );

		$this->assertSame( 'مشکی', $specs['رنگ'] );
		$this->assertSame( '۷٫۸ میلی‌متر', $specs['ضخامت'] );
	}

	public function test_merged_specs_includes_attributes_custom_and_warranty(): void {
		$product = new \WC_Product( 11 );
		$product->set_attributes(
			array(
				'pa_color' => new \WC_Product_Attribute( 'pa_color', array( 'مشکی' ) ),
			)
		);
		update_post_meta( 11, '_jaam_custom_specs', array( array( 'key' => 'تعداد سیم کارت', 'value' => 'دو' ) ) );
		update_post_meta( 11, '_jaam_warranty', '۱۲ ماه' );
		update_post_meta( 11, '_jaam_in_box', 'قاب، گلس، شارژر' );

		$specs = AttributeMapper::merged_specs( $product );

		$this->assertSame( 'مشکی', $specs['Color'] );
		$this->assertSame( 'دو', $specs['تعداد سیم کارت'] );
		$this->assertSame( '۱۲ ماه', $specs['گارانتی'] );
		$this->assertSame( 'قاب، گلس، شارژر', $specs['اقلام همراه'] );
	}

	public function test_taxonomy_attribute_term_ids_resolve_to_names(): void {
		// در ووکامرس واقعی get_options() برای ویژگی سراسری «شناسه ترم» برمی‌گرداند؛
		// باید به نام واقعی ترم ترجمه شود (نه عدد خام).
		$GLOBALS['jaam_test']['terms'][5] = (object) array(
			'term_id' => 5,
			'name'    => 'مشکی',
		);

		$product = new \WC_Product( 12 );
		$product->set_attributes(
			array(
				'pa_color' => new \WC_Product_Attribute( 'pa_color', array( 5 ) ),
			)
		);

		$attrs = AttributeMapper::product_attributes( $product );

		$this->assertSame( array( 'Color' => 'مشکی' ), $attrs );
	}
}
