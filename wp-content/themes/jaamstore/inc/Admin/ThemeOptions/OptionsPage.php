<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

/** Register the settings dashboard and its screen-specific assets. */
final class OptionsPage {
	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function () {
				$icon = 'data:image/svg+xml;base64,' . base64_encode( Icons::get( 'brand' ) );
				add_menu_page( __( 'داشبورد جم استور', 'jaamstore' ), __( 'جم استور', 'jaamstore' ), 'manage_options', 'jaamstore', array( self::class, 'render' ), $icon, 58 );
			}
		);
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		AjaxHandlers::register();
		Swatches::register();
	}

	/** Load editor dependencies only on supported admin screens. */
	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		$panel  = 'toplevel_page_jaamstore' === $hook;
		$swatch = str_starts_with( (string) $screen->taxonomy, 'pa_' );
		if ( ! $swatch && ! $panel && ! ( 'post' === $screen->base && in_array( $screen->post_type, array( 'product', 'post', 'page' ), true ) )
			&& 'product_cat' !== $screen->taxonomy ) {
			return;
		}
		$product = 'product' === $screen->post_type && 'post' === $screen->base;
		$media   = $panel || $swatch || $product || 'product_cat' === $screen->taxonomy || 'page' === $screen->post_type;
		$deps    = array( 'jquery-ui-sortable', 'wp-i18n' );
		if ( $media ) {
			wp_enqueue_media();
		}
		if ( $panel || $product || $swatch ) {
			wp_enqueue_style( 'wp-color-picker' );
			$deps[] = 'wp-color-picker';
		}
		wp_enqueue_style( 'jaam-fonts', get_theme_file_uri( 'assets/css/fonts.css' ), array(), filemtime( get_theme_file_path( 'assets/css/fonts.css' ) ) );
		wp_enqueue_style( 'jaam-panel', get_theme_file_uri( 'assets/css/admin-panel.css' ), array( 'jaam-fonts' ), filemtime( get_theme_file_path( 'assets/css/admin-panel.css' ) ) );
		wp_enqueue_script( 'jaam-panel', get_theme_file_uri( 'assets/js/admin-panel.js' ), $deps, filemtime( get_theme_file_path( 'assets/js/admin-panel.js' ) ), true );
		wp_set_script_translations( 'jaam-panel', 'jaamstore', get_template_directory() . '/languages' );
		$groups = $product ? jaam_settings( 'shop' )['groups'] : array();
		wp_localize_script(
			'jaam-panel',
			'JaamAdmin',
			array(
				'nonce'    => wp_create_nonce( 'jaam_admin' ),
				'icons'    => ( $panel || 'page' === $screen->post_type ) ? Icons::all_choices() : array(),
				'images'   => $media ? StudioPresets::all() : array(),
				'revision' => $panel ? AjaxHandlers::revision() : '',
				'maxBytes' => AjaxHandlers::MAX_BYTES,
				'colors'   => ( $product || $swatch ) ? OptionsSchema::colors() : array(),
				'groups'   => array_column( $groups, 'title' ),
			)
		);
	}

	/** Render the settings dashboard. */
	public static function render(): void {
		$schema = OptionsSchema::fields();
		?>
		<div class="wrap jaam-panel" dir="rtl">
			<h1><?php echo wp_kses( Icons::get( 'brand', 42 ), Icons::allowed() ); ?> <?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
			<div class="j-find">
				<label for="jaam-find"><?php esc_html_e( 'جستجو در تنظیمات', 'jaamstore' ); ?></label>
				<input type="search" id="jaam-find" autocomplete="off" aria-controls="jaam-matches" placeholder="<?php esc_attr_e( 'مثلاً رنگ اصلی یا متن دکمه', 'jaamstore' ); ?>">
				<div id="jaam-matches" aria-live="polite" hidden></div>
			</div>
			<div class="j-workbench">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'مشاهده سایت ↗', 'jaamstore' ); ?></a>
				<span><?php esc_html_e( 'جستجو: Ctrl + K • ذخیره بخش: Ctrl + S', 'jaamstore' ); ?></span>
				<div class="j-pending" aria-live="polite"></div>
				<button type="button" class="button button-primary" data-tool="bulk" disabled><?php esc_html_e( 'ذخیره همه تغییرات', 'jaamstore' ); ?></button>
			</div>
			<div class="j-layout">
				<nav aria-label="<?php esc_attr_e( 'تنظیمات جم استور', 'jaamstore' ); ?>">
					<?php foreach ( OptionsSchema::tabs() as $key => $label ) : ?>
						<a href="#<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<div>
				<?php foreach ( OptionsSchema::tabs() as $key => $label ) : ?>
					<section data-tab="<?php echo esc_attr( $key ); ?>" hidden>
						<h2><?php echo esc_html( $label ); ?></h2>
						<?php if ( 'tools' === $key ) : ?>
							<div class="j-tools">
								<button type="button" class="button" data-tool="export"><?php esc_html_e( 'دانلود پشتیبان JSON', 'jaamstore' ); ?></button>
								<label class="button"><?php esc_html_e( 'درون‌ریزی JSON', 'jaamstore' ); ?><input type="file" accept=".json" hidden></label>
								<button type="button" class="button" data-tool="index"><?php esc_html_e( 'پاک‌سازی شمارنده‌ها و بازسازی ایندکس فارسی', 'jaamstore' ); ?></button>
							</div>
							<h3><?php esc_html_e( 'طراحی برگه با المنتور', 'jaamstore' ); ?></h3>
							<p><?php esc_html_e( 'برای استایل جم استور، قالب پیش‌فرض برگه را نگه دارید. برای طراحی آزاد، از ویژگی‌های برگه «تمام عرض المنتور» را انتخاب، ذخیره و سپس با المنتور ویرایش کنید. این انتخاب برای خانهٔ ثابت هم قابل استفاده است. قالب برگه‌های سبد و تسویه را تغییر ندهید.', 'jaamstore' ); ?></p>
							<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'مدیریت برگه‌ها', 'jaamstore' ); ?></a>
							<?php Permalinks::tools(); ?>
						<?php else : ?>
							<?php if ( isset( $schema[ $key ]['desktop']['compact'] ) ) : ?>
								<p><?php esc_html_e( 'برای جابه‌جایی، نام هر جزء را بکشید یا از فلش‌ها و فهرست ردیف استفاده کنید. پیش‌نمایش، ترتیب اجزا را نشان می‌دهد؛ محتوای خالی نمایش داده نمی‌شود. تغییرات پس از ذخیره اعمال می‌شوند.', 'jaamstore' ); ?></p>
								<p><?php esc_html_e( 'منوها، اطلاعات تماس و برند از تنظیمات مشترک خوانده می‌شوند. برای فوتر، نمایش را در بخش ظاهر نیز فعال کنید. در ویرایش هر برگه می‌توانید انتخاب عمومی را تغییر دهید.', 'jaamstore' ); ?></p>
							<?php endif; ?>
							<?php if ( 'variants' === $key ) : ?>
								<p><?php esc_html_e( 'در محصولات ← ویژگی‌ها، پیکربندی مقادیر را باز کنید و رنگ یا تصویر هر مقدار را ثبت کنید. برای ویژگی محلی، نمونه‌ها را داخل ویرایش محصول تعریف کنید. قیمت، موجودی و تصویر هر ترکیب از بخش متغیرهای ووکامرس خوانده می‌شود. در حالت استعلام از سرور، موجودی پس از تکمیل انتخاب‌ها بررسی می‌شود.', 'jaamstore' ); ?></p>
								<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); ?>"><?php esc_html_e( 'مدیریت ویژگی‌های ووکامرس', 'jaamstore' ); ?></a>
							<?php endif; ?>
							<?php if ( 'typography' === $key ) : ?>
								<p><?php esc_html_e( 'وزیرمتن و دو فونت نوتو از خود قالب بارگذاری می‌شوند. فونت سیستم و تاهوما به دستگاه کاربر بستگی دارند. پیش‌فرض، قواعد واکنش‌گرای قالب را حفظ می‌کند. نسخ تا وزن ۷۰۰ را پشتیبانی می‌کند.', 'jaamstore' ); ?></p>
							<?php endif; ?>
							<?php Fields::render( $key, $schema[ $key ], jaam_settings( $key ) ); ?>
							<div class="j-bar">
								<button type="button" data-tool="save"><?php esc_html_e( 'ذخیره تغییرات', 'jaamstore' ); ?></button>
								<button type="button" data-tool="reset"><?php esc_html_e( 'بازنشانی این بخش', 'jaamstore' ); ?></button>
							</div>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
				</div>
			</div>
			<div role="status" class="j-status" hidden></div>
		</div>
		<?php
	}
}
