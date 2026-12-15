<?php
/**
 * jaamstore — متاباکس کلاسیک صفحه ویرایش محصول
 *
 * باکس «تنظیمات نمایشی و مشخصات جم استور»: نام کوتاه کارت، زیرعنوان،
 * حالت استعلامی، انتخابگر بصری رنگ‌بندی، گارانتی/اقلام همراه و جدول سریع
 * ورود مشخصات فنی گروه‌بندی‌شده.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductMetaBox {

	/**
	 * پالت ۲۰ رنگ آماده جم استور (نام فارسی => کد هگزادسیمال).
	 */
	public const PALETTE = array(
		'مشکی'      => '#242630',
		'سرمه‌ای'   => '#253c60',
		'تیره'      => '#455269',
		'آبی'       => '#89bde5',
		'نقره‌ای'   => '#c5c8cd',
		'طوسی'      => '#9e9e9d',
		'خاکستری'   => '#777e84',
		'گرافیت'    => '#494a4d',
		'مدادی'     => '#4a4a4d',
		'بنفش'      => '#b6a4e1',
		'یاسی'      => '#d3bbee',
		'صورتی'     => '#f9adbf',
		'سبز'       => '#80c4a7',
		'زیتونی'    => '#909979',
		'طلایی'     => '#ddbf83',
		'نارنجی'    => '#ee782d',
		'قرمز'      => '#c13645',
		'زرد'       => '#fbdd62',
		'سفید'      => '#f6f6f6',
		'تیتانیوم'  => '#b6aa9c',
	);

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save' ) );
	}

	/**
	 * افزودن متاباکس کلاسیک.
	 */
	public static function add( \WP_Post $post ): void {
		add_meta_box(
			'jaam_product_settings',
			__( 'تنظیمات نمایشی و مشخصات جم استور', 'jaamstore' ),
			array( __CLASS__, 'render' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * رندر متاباکس.
	 */
	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_product_meta', 'jaam_product_nonce' );

		$short_name = get_post_meta( $post->ID, '_jaam_short_name', true );
		$caption    = get_post_meta( $post->ID, '_jaam_caption', true );
		$price_mode = get_post_meta( $post->ID, '_jaam_price_mode', true ) ?: 'auto';
		$colors     = get_post_meta( $post->ID, '_jaam_colors', true );
		$colors     = is_array( $colors ) ? $colors : array();
		$warranty   = get_post_meta( $post->ID, '_jaam_warranty', true );
		$in_box     = get_post_meta( $post->ID, '_jaam_in_box', true );
		$specs      = get_post_meta( $post->ID, '_jaam_custom_specs', true );
		$specs      = is_array( $specs ) ? $specs : array();
		?>
		<div class="jaam-metabox">

			<!-- بخش ۱: عنوان کارت و وضعیت فروش استعلامی -->
			<h4><?php esc_html_e( '۱) عنوان کارت و وضعیت فروش', 'jaamstore' ); ?></h4>

			<label class="jaam-field">
				<span><?php esc_html_e( 'نام کوتاه نمایشی در کارت', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_short_name" value="<?php echo esc_attr( $short_name ); ?>">
				<small><?php esc_html_e( 'مثلاً «آیفون ۱۷ پرو مکس» — در صورت خالی، به صورت هوشمند از عنوان محصول ساخته می‌شود.', 'jaamstore' ); ?></small>
			</label>

			<label class="jaam-field">
				<span><?php esc_html_e( 'زیرعنوان کوتاه کارت', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_caption" value="<?php echo esc_attr( $caption ); ?>">
				<small><?php esc_html_e( 'مثلاً «۲۵۶ گیگابایت | رم ۸ گیگابایت» — در صورت خالی از ویژگی‌های حافظه و رم تولید می‌شود.', 'jaamstore' ); ?></small>
			</label>

			<label class="jaam-field jaam-field-sm">
				<span><?php esc_html_e( 'حالت نمایش قیمت و خرید', 'jaamstore' ); ?></span>
				<select name="jaam_price_mode">
					<option value="auto" <?php selected( $price_mode, 'auto' ); ?>><?php esc_html_e( 'خودکار استاندارد (پیش‌فرض)', 'jaamstore' ); ?></option>
					<option value="inquiry" <?php selected( $price_mode, 'inquiry' ); ?>><?php esc_html_e( 'اجبار به حالت استعلام قیمت تلفنی', 'jaamstore' ); ?></option>
				</select>
			</label>

			<!-- بخش ۲: انتخابگر بصری رنگ‌بندی -->
			<h4><?php esc_html_e( '۲) رنگ‌بندی محصول (Swatch)', 'jaamstore' ); ?></h4>

			<div class="jaam-field" data-jaam-colors>
				<span><?php esc_html_e( 'رنگ‌های موجود محصول', 'jaamstore' ); ?></span>
				<div class="jaam-swatches">
					<?php foreach ( self::PALETTE as $name => $hex ) : ?>
						<button type="button"
							class="jaam-swatch<?php echo in_array( $hex, $colors, true ) ? ' is-active' : ''; ?>"
							style="background:<?php echo esc_attr( $hex ); ?>"
							data-color="<?php echo esc_attr( $hex ); ?>"
							title="<?php echo esc_attr( $name ); ?>"
							aria-label="<?php echo esc_attr( $name ); ?>"></button>
					<?php endforeach; ?>
				</div>
				<input type="hidden" name="jaam_colors" value="<?php echo esc_attr( implode( ',', $colors ) ); ?>">
				<small><?php esc_html_e( 'با کلیک روی پالت ۲۰ رنگه انتخاب کنید (رنگ دلخواه: کد هگزادسیمال در کادر بالا). همچنین رنگ‌های انتخاب‌شده در ویژگی «رنگ» ووکامرس به صورت خودکار خوانده می‌شوند.', 'jaamstore' ); ?></small>
				<input type="text" class="jaam-custom-color" placeholder="#242630" style="max-width:130px;margin-top:6px;">
				<button type="button" class="button jaam-add-color"><?php esc_html_e( 'افزودن رنگ دلخواه', 'jaamstore' ); ?></button>
			</div>

			<!-- بخش ۳: گارانتی و اقلام همراه -->
			<h4><?php esc_html_e( '۳) گارانتی و اقلام همراه (تب «درباره محصول»)', 'jaamstore' ); ?></h4>

			<label class="jaam-field">
				<span><?php esc_html_e( 'گارانتی محصول', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_warranty" value="<?php echo esc_attr( $warranty ); ?>" placeholder="<?php esc_attr_e( 'گارانتی ۱۸ ماهه شرکتی + کد فعال‌سازی همتا', 'jaamstore' ); ?>">
			</label>

			<label class="jaam-field">
				<span><?php esc_html_e( 'اقلام همراه کالا', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_in_box" value="<?php echo esc_attr( $in_box ); ?>" placeholder="<?php esc_attr_e( 'کابل USB-C، دفترچه راهنما، سوزن سیم‌کارت', 'jaamstore' ); ?>">
			</label>

			<!-- بخش ۴: جدول سریع ورود مشخصات فنی گروه‌بندی‌شده -->
			<h4><?php esc_html_e( '۴) جدول سریع مشخصات فنی گروه‌بندی‌شده', 'jaamstore' ); ?></h4>

			<p class="description" style="margin-top:0">
				<?php esc_html_e( 'یا از تب استاندارد «ویژگی‌ها»ی ووکامرس استفاده کنید یا برای سرعت، مستقیماً اینجا وارد کنید — قالب هر دو منبع را ادغام می‌کند.', 'jaamstore' ); ?>
			</p>

			<div class="jaam-specs" data-jaam-specs>
				<table class="jaam-spec-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'گروه', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'عنوان ویژگی', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'مقدار', 'jaamstore' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $specs as $row ) : ?>
							<tr>
								<td>
									<select name="jaam_custom_specs[]">
										<?php self::spec_group_options( $row['group'] ?? '' ); ?>
									</select>
								</td>
								<td><input type="text" name="jaam_spec_key[]" value="<?php echo esc_attr( $row['key'] ?? '' ); ?>"></td>
								<td><input type="text" name="jaam_spec_value[]" value="<?php echo esc_attr( $row['value'] ?? '' ); ?>"></td>
								<td><button type="button" class="jaam-row-del" title="<?php esc_attr_e( 'حذف', 'jaamstore' ); ?>">×</button></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<script type="text/html" class="jaam-tpl">
					<tr>
						<td><select name="jaam_custom_specs[]"><?php self::spec_group_options( '' ); ?></select></td>
						<td><input type="text" name="jaam_spec_key[]"></td>
						<td><input type="text" name="jaam_spec_value[]"></td>
						<td><button type="button" class="jaam-row-del">×</button></td>
					</tr>
				</script>
				<button type="button" class="button jaam-spec-add"><?php esc_html_e( '+ افزودن ردیف مشخصات', 'jaamstore' ); ?></button>
			</div>
		</div>
		<script>
		(function ($) {
			function syncColors($box) {
				var list = [];
				$box.find('.jaam-swatch.is-active').each(function () { list.push($(this).data('color')); });
				$box.find('input[name="jaam_colors"]').val(list.join(','));
			}
			$(document).on('click', '[data-jaam-colors] .jaam-swatch', function (e) {
				e.preventDefault();
				$(this).toggleClass('is-active');
				syncColors($(this).closest('[data-jaam-colors]'));
			});
			$(document).on('click', '[data-jaam-colors] .jaam-add-color', function (e) {
				e.preventDefault();
				var $box = $(this).closest('[data-jaam-colors]');
				var val = ($box.find('.jaam-custom-color').val() || '').trim();
				if (!/^#[0-9a-fA-F]{6}$/.test(val)) return;
				if ($box.find('.jaam-swatch[data-color="' + val.toLowerCase() + '"]').length) {
					$box.find('.jaam-swatch[data-color="' + val.toLowerCase() + '"]').addClass('is-active');
				} else {
					$('<button type="button" class="jaam-swatch is-active"></button>')
						.css('background', val).attr('data-color', val.toLowerCase()).attr('title', val)
						.appendTo($box.find('.jaam-swatches'));
				}
				$box.find('.jaam-custom-color').val('');
				syncColors($box);
			});
			$(document).on('click', '[data-jaam-specs] .jaam-spec-add', function (e) {
				e.preventDefault();
				var $wrap = $(this).closest('[data-jaam-specs]');
				$wrap.find('tbody').append($wrap.children('script.jaam-tpl').html());
			});
			$(document).on('click', '[data-jaam-specs] .jaam-row-del', function (e) {
				e.preventDefault();
				$(this).closest('tr').remove();
			});
		})(jQuery);
		</script>
		<?php
	}

	/**
	 * گزینه‌های گروه مشخصات (۵ گروه پیش‌فرض + سایر مشخصات).
	 */
	private static function spec_group_options( string $selected ): void {
		$groups = OptionsSchema::get( 'shop.spec_groups', array() );
		$names  = array();

		foreach ( (array) $groups as $group ) {
			if ( ! empty( $group['name'] ) ) {
				$names[] = $group['name'];
			}
		}

		if ( empty( $names ) ) {
			$names = array( 'صفحه‌نمایش و طراحی', 'سخت‌افزار و حافظه', 'دوربین', 'باتری و شارژ', 'ارتباطات و امکانات' );
		}

		$names[] = 'سایر مشخصات';

		foreach ( $names as $name ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $name ),
				selected( $selected, $name, false ),
				esc_html( $name )
			);
		}
	}

	/**
	 * ذخیره امن متاباکس.
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jaam_product_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jaam_product_nonce'] ) ), 'jaam_product_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_jaam_short_name', sanitize_text_field( wp_unslash( $_POST['jaam_short_name'] ?? '' ) ) );
		update_post_meta( $post_id, '_jaam_caption', sanitize_text_field( wp_unslash( $_POST['jaam_caption'] ?? '' ) ) );
		update_post_meta( $post_id, '_jaam_price_mode', ( 'inquiry' === ( $_POST['jaam_price_mode'] ?? '' ) ) ? 'inquiry' : 'auto' );
		update_post_meta( $post_id, '_jaam_warranty', sanitize_text_field( wp_unslash( $_POST['jaam_warranty'] ?? '' ) ) );
		update_post_meta( $post_id, '_jaam_in_box', sanitize_text_field( wp_unslash( $_POST['jaam_in_box'] ?? '' ) ) );

		// رنگ‌ها: لیست کدهای هگزادسیمال.
		$colors_raw = sanitize_text_field( wp_unslash( $_POST['jaam_colors'] ?? '' ) );
		$colors     = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $colors_raw ) ) ) as $hex ) {
			if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) {
				$colors[] = strtolower( $hex );
			}
		}
		update_post_meta( $post_id, '_jaam_colors', array_values( array_unique( $colors ) ) );

		// مشخصات فنی: ادغام سه ستون گروه/کلید/مقدار.
		$groups = (array) ( $_POST['jaam_custom_specs'] ?? array() );
		$keys   = (array) ( $_POST['jaam_spec_key'] ?? array() );
		$values = (array) ( $_POST['jaam_spec_value'] ?? array() );
		$rows   = array();

		foreach ( $keys as $i => $key ) {
			$key = sanitize_text_field( wp_unslash( $key ) );
			if ( '' === $key ) {
				continue;
			}
			$rows[] = array(
				'group' => sanitize_text_field( wp_unslash( $groups[ $i ] ?? 'سایر مشخصات' ) ),
				'key'   => $key,
				'value' => sanitize_text_field( wp_unslash( $values[ $i ] ?? '' ) ),
			);
		}

		update_post_meta( $post_id, '_jaam_custom_specs', $rows );

		// به‌روزرسانی ایندکس سریع (فیلتر و جستجوی فارسی).
		if ( class_exists( \JaamStore\Catalog\ProductAdapter::class ) ) {
			\JaamStore\Catalog\ProductAdapter::index_product( $post_id );
		}
	}
}
