<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

/** Register the settings dashboard and its screen-specific assets. */
final class OptionsPage {
	/** @var list<string> */
	private static array $hooks = array();

	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function () {
				$icon        = 'data:image/svg+xml;base64,' . base64_encode( Icons::get( 'brand' ) );
				$parent      = add_menu_page( __( 'داشبورد جم استور', 'jaamstore' ), __( 'جم استور', 'jaamstore' ), 'manage_options', 'jaamstore', array( self::class, 'render' ), $icon, 58 );
				$studio      = add_submenu_page(
					'jaamstore',
					__( 'استودیو تنظیمات پیشرفته جم استور', 'jaamstore' ),
					__( 'استودیو تنظیمات', 'jaamstore' ),
					'manage_options',
					'jaamstore-studio',
					array( self::class, 'render_studio' ),
				);
				self::$hooks = array( $parent );
				if ( is_string( $studio ) ) {
					self::$hooks[] = $studio;
				}
			}
		);
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		AjaxHandlers::register();
		Swatches::register();
	}

	/** Load editor dependencies only on supported admin screens. */
	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$panel  = in_array( $hook, self::$hooks, true );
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
		if ( $panel ) {
			$custom_font_css = CustomFonts::css();
			if ( '' !== $custom_font_css ) {
				wp_add_inline_style( 'jaam-fonts', $custom_font_css );
			}
		}
		wp_enqueue_style( 'jaam-panel', get_theme_file_uri( 'assets/css/admin-panel.css' ), array( 'jaam-fonts' ), filemtime( get_theme_file_path( 'assets/css/admin-panel.css' ) ) );
		wp_enqueue_script( 'jaam-panel', get_theme_file_uri( 'assets/js/admin-panel.js' ), $deps, filemtime( get_theme_file_path( 'assets/js/admin-panel.js' ) ), true );
		wp_set_script_translations( 'jaam-panel', 'jaamstore', get_template_directory() . '/languages' );
		$groups = $product ? jaam_settings( 'shop' )['groups'] : array();
		wp_localize_script(
			'jaam-panel',
			'JaamAdmin',
			array(
				'nonce'        => wp_create_nonce( 'jaam_admin' ),
				'icons'        => ( $panel || 'page' === $screen->post_type ) ? Icons::all_choices() : array(),
				'images'       => $media ? StudioPresets::all() : array(),
				'revision'     => $panel ? AjaxHandlers::revision() : '',
				'maxBytes'     => AjaxHandlers::MAX_BYTES,
				'colors'       => ( $product || $swatch ) ? OptionsSchema::colors() : array(),
				'groups'       => array_column( $groups, 'title' ),
				'customFonts'  => $panel ? CustomFonts::admin_payload() : array(),
				'fontMaxBytes' => $panel ? CustomFonts::max_bytes() : 0,
				'fontFormats'  => $panel ? array_keys( CustomFonts::FORMATS ) : array(),
			)
		);
	}

	/** Render the legacy settings dashboard. */
	public static function render(): void {
		self::render_screen( false );
	}

	/** Render the separate advanced settings studio. */
	public static function render_studio(): void {
		self::render_screen( true );
	}

	/** Render either settings experience from the same schema and storage. */
	private static function render_screen( bool $studio ): void {
		$schema = OptionsSchema::fields();
		$tabs   = OptionsSchema::tabs();
		$hints  = array(
			'brand'       => __( 'نام فروشگاه، هویت بصری و متن‌های پایه را یک‌جا مدیریت کنید.', 'jaamstore' ),
			'contact'     => __( 'راه‌های ارتباطی و مقصدهای شبکه‌های اجتماعی در سربرگ و پاورقی استفاده می‌شوند.', 'jaamstore' ),
			'header'      => __( 'پیشنهادهای جست‌وجو، پیوندها و گروه‌های مگامنو را تنظیم کنید.', 'jaamstore' ),
			'masthead'    => __( 'چیدمان سربرگ را برای دسکتاپ و موبایل جداگانه بسازید.', 'jaamstore' ),
			'footbuilder' => __( 'اجزای پاورقی را مرتب کنید و نمایش هر بخش را کنترل کنید.', 'jaamstore' ),
			'home'        => __( 'ترتیب و محتوای بخش‌های صفحهٔ اصلی را بدون کدنویسی تغییر دهید.', 'jaamstore' ),
			'variants'    => __( 'ظاهر گزینه‌های متغیر محصول و نگاشت ویژگی‌ها را مشخص کنید.', 'jaamstore' ),
			'shop'        => __( 'اندازهٔ صفحه، ویژگی‌های قابل فیلتر و مشخصات محصولات را تعیین کنید.', 'jaamstore' ),
			'orders'      => __( 'روش ثبت سفارش و پیام‌های راهنمای خرید و پیگیری را مدیریت کنید.', 'jaamstore' ),
			'wallet'      => __( 'شارژ آنلاین، حواله کارت‌به‌کارت، کارت‌های بانکی مقصد، سقف‌ها و اعلان‌های کیف پول جم را مدیریت کنید.', 'jaamstore' ),
			'typography'  => __( 'قلم، اندازه و فاصلهٔ متن‌ها را با پیش‌نمایش زنده تنظیم کنید.', 'jaamstore' ),
			'appearance'  => __( 'رنگ‌ها، فاصله‌ها، گوشه‌ها و اجزای نمایشی قالب را تغییر دهید.', 'jaamstore' ),
			'labels'      => __( 'عنوان‌ها و عبارت‌های قابل ویرایش فروشگاه را شخصی‌سازی کنید.', 'jaamstore' ),
			'placements'  => __( 'بنرها و محتوای سفارشی را در جایگاه‌ها و صفحه‌های دلخواه نمایش دهید.', 'jaamstore' ),
			'tools'       => __( 'پشتیبان بگیرید، تنظیمات را بازیابی کنید و ایندکس کاتالوگ را بازسازی کنید.', 'jaamstore' ),
		);
		?>
		<div class="wrap jaam-panel<?php echo $studio ? ' jaam-studio' : ''; ?>" dir="rtl">
			<?php if ( $studio ) : ?>
				<header class="j-studio-hero">
					<div class="j-studio-hero-copy">
						<span class="j-studio-eyebrow"><?php esc_html_e( 'کنترل کامل فروشگاه', 'jaamstore' ); ?></span>
						<h1><?php echo wp_kses( Icons::get( 'brand', 40 ), Icons::allowed() ); ?> <?php esc_html_e( 'استودیو تنظیمات جم استور', 'jaamstore' ); ?></h1>
						<p><?php esc_html_e( 'همهٔ قابلیت‌های قالب در یک فضای منظم، جست‌وجوپذیر و امن؛ تغییرات فقط پس از ذخیره اعمال می‌شوند.', 'jaamstore' ); ?></p>
						<div class="j-studio-actions">
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jaamstore' ) ); ?>"><?php esc_html_e( 'بازگشت به پنل ساده', 'jaamstore' ); ?></a>
							<a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'مشاهده فروشگاه', 'jaamstore' ); ?> ↗</a>
						</div>
					</div>
					<div class="j-studio-orbit" aria-hidden="true">
						<span>JAAM / CONTROL</span>
						<strong><?php echo esc_html( (string) count( $tabs ) ); ?></strong>
						<span><?php esc_html_e( 'بخش قابل تنظیم', 'jaamstore' ); ?></span>
						<i></i><i></i><i></i>
					</div>
				</header>
			<?php else : ?>
				<h1><?php echo wp_kses( Icons::get( 'brand', 42 ), Icons::allowed() ); ?> <?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
			<?php endif; ?>
			<div class="j-find">
				<label for="jaam-find"><?php esc_html_e( 'جستجو در تنظیمات', 'jaamstore' ); ?></label>
				<input type="search" id="jaam-find" autocomplete="off" aria-controls="jaam-matches" placeholder="<?php esc_attr_e( 'مثلاً رنگ اصلی یا متن دکمه', 'jaamstore' ); ?>">
				<div id="jaam-matches" aria-live="polite" hidden></div>
			</div>
			<div class="j-workbench">
				<?php if ( ! $studio ) : ?>
					<a class="j-studio-link" href="<?php echo esc_url( admin_url( 'admin.php?page=jaamstore-studio' ) ); ?>"><?php esc_html_e( 'ورود به استودیو تنظیمات پیشرفته', 'jaamstore' ); ?> ←</a>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'مشاهده سایت ↗', 'jaamstore' ); ?></a>
				<?php else : ?>
					<span class="j-studio-saving-tip"><?php esc_html_e( 'جستجو: Ctrl + K • ذخیره بخش: Ctrl + S', 'jaamstore' ); ?></span>
				<?php endif; ?>
				<div class="j-pending" aria-live="polite"></div>
				<button type="button" class="button button-primary" data-tool="bulk" disabled><?php esc_html_e( 'ذخیره همه تغییرات', 'jaamstore' ); ?></button>
			</div>
			<div class="j-layout">
				<nav aria-label="<?php esc_attr_e( 'تنظیمات جم استور', 'jaamstore' ); ?>">
					<?php if ( $studio ) : ?>
						<strong class="j-nav-title"><?php esc_html_e( 'مرکز کنترل', 'jaamstore' ); ?></strong>
					<?php endif; ?>
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a href="#<?php echo esc_attr( $key ); ?>">
							<?php
							if ( $studio ) :
								?>
								<span class="j-nav-index"><?php echo esc_html( sprintf( '%02d', array_search( $key, array_keys( $tabs ), true ) + 1 ) ); ?></span><?php endif; ?>
							<span><?php echo esc_html( $label ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>
				<div class="j-panel-content">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<section data-tab="<?php echo esc_attr( $key ); ?>" hidden>
							<?php if ( $studio ) : ?>
								<header class="j-section-heading">
									<div><span class="j-section-eyebrow"><?php esc_html_e( 'بخش تنظیمات', 'jaamstore' ); ?></span><h2><?php echo esc_html( $label ); ?></h2><p><?php echo esc_html( $hints[ $key ] ?? '' ); ?></p></div>
									<span class="j-section-counter"><?php echo esc_html( sprintf( '%02d / %02d', array_search( $key, array_keys( $tabs ), true ) + 1, count( $tabs ) ) ); ?></span>
								</header>
							<?php else : ?>
								<h2><?php echo esc_html( $label ); ?></h2>
							<?php endif; ?>
							<?php if ( 'tools' === $key ) : ?>
								<div class="j-tools">
									<button type="button" class="button" data-tool="export"><?php esc_html_e( 'دانلود پشتیبان JSON', 'jaamstore' ); ?></button>
									<label class="button j-file-button"><?php esc_html_e( 'درون‌ریزی JSON', 'jaamstore' ); ?><input type="file" accept=".json" aria-label="<?php esc_attr_e( 'درون‌ریزی JSON', 'jaamstore' ); ?>"></label>
									<button type="button" class="button" data-tool="index"><?php esc_html_e( 'پاک‌سازی شمارنده‌ها و بازسازی ایندکس فارسی', 'jaamstore' ); ?></button>
									<a class="button" href="#header"><?php esc_html_e( 'درون‌ریزی منو و مگامنو پیش‌فرض', 'jaamstore' ); ?></a>
								</div>
								<h3><?php esc_html_e( 'طراحی برگه با المنتور', 'jaamstore' ); ?></h3>
								<p><?php esc_html_e( 'برای استایل جم استور، قالب پیش‌فرض برگه را نگه دارید. برای طراحی آزاد، از ویژگی‌های برگه «تمام عرض المنتور» را انتخاب، ذخیره و سپس با المنتور ویرایش کنید. این انتخاب برای خانهٔ ثابت هم قابل استفاده است. قالب برگه‌های سبد و تسویه را تغییر ندهید.', 'jaamstore' ); ?></p>
								<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'مدیریت برگه‌ها', 'jaamstore' ); ?></a>
								<?php \JaamStore\Setup\ThemeUpdater::settings_panel( $studio ); ?>
								<?php Permalinks::tools(); ?>
							<?php else : ?>
								<?php if ( isset( $schema[ $key ]['layout'] ) ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'سازنده ردیفی جدید است: برای هر دستگاه ردیف بسازید، چیدمان هر ردیف (تک‌ناحیه، راست‌چپ، سه‌ناحیه یا ستون‌ها) را انتخاب کنید و اجزا را بین ناحیه‌ها بکشید. پیش‌نمایش زنده دقیقاً خروجی سایت را نشان می‌دهد؛ با کلیک روی هر جزء یا ردیف، تنظیماتش در پنل کنار کانوس باز می‌شود و اجزای استفاده‌نشده در کتابخانه می‌مانند.', 'jaamstore' ); ?></p>
									<p class="j-context-note"><?php esc_html_e( 'منوها، اطلاعات تماس و برند از تنظیمات مشترک خوانده می‌شوند. برای فوتر، نمایش را در بخش ظاهر نیز فعال کنید. در ویرایش هر برگه می‌توانید انتخاب عمومی را تغییر دهید.', 'jaamstore' ); ?></p>
								<?php endif; ?>
								<?php if ( 'variants' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'در محصولات ← ویژگی‌ها، پیکربندی مقادیر را باز کنید و رنگ یا تصویر هر مقدار را ثبت کنید. برای ویژگی محلی، نمونه‌ها را داخل ویرایش محصول تعریف کنید. قیمت، موجودی و تصویر هر ترکیب از بخش متغیرهای ووکامرس خوانده می‌شود. در حالت استعلام از سرور، موجودی پس از تکمیل انتخاب‌ها بررسی می‌شود.', 'jaamstore' ); ?></p>
									<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); ?>"><?php esc_html_e( 'مدیریت ویژگی‌های ووکامرس', 'jaamstore' ); ?></a>
								<?php endif; ?>
								<?php if ( 'wallet' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'برای بررسی درخواست‌های حواله کارت‌به‌کارت، مشاهده دفتر تراکنش‌های تغییرناپذیر و شارژ یا کسر دستی کیف پول کاربران از پیشخوان اختصاصی کیف پول استفاده کنید.', 'jaamstore' ); ?></p>
									<div class="j-tools">
										<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet' ) ); ?>"><?php esc_html_e( 'پیشخوان کیف پول', 'jaamstore' ); ?></a>
										<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-transfers&status=pending' ) ); ?>"><?php esc_html_e( 'درخواست‌های حواله', 'jaamstore' ); ?></a>
									</div>
								<?php endif; ?>
								<?php if ( 'shop' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'برای ساخت و مرتب‌سازی دسته‌بندی ویژگی‌ها (گروه‌های مشخصات فنی) و افزودن یک‌جای ویژگی‌های هر دسته به محصولات، از صفحه اختصاصی «دسته‌بندی ویژگی‌ها» در منوی محصولات استفاده کنید.', 'jaamstore' ); ?></p>
									<div class="j-tools">
										<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=jaam-attribute-groups' ) ); ?>"><?php esc_html_e( 'مدیریت دسته‌بندی ویژگی‌ها', 'jaamstore' ); ?></a>
										<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); ?>"><?php esc_html_e( 'ویژگی‌های ووکامرس', 'jaamstore' ); ?></a>
									</div>
								<?php endif; ?>
								<?php if ( 'header' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'با کلیک روی دکمهٔ زیر، منوهای قابل ویرایش وردپرس (منوی اصلی، میانبرهای موبایل و خدمات مشتریان) به‌همراه مگامنو کامل ۵گروهی مطابق نسخهٔ رفرنس با دسته‌بندی‌ها و مقاله‌های واقعی سایت شما درون‌ریزی و فعال می‌شوند.', 'jaamstore' ); ?></p>
									<div class="j-tools">
										<button type="button" class="button button-primary" data-tool="import_menu"><?php esc_html_e( 'درون‌ریزی منو و مگامنو پیش‌فرض (مطابق رفرنس)', 'jaamstore' ); ?></button>
										<a class="button" href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>"><?php esc_html_e( 'ویرایش فهرست‌های وردپرس', 'jaamstore' ); ?></a>
									</div>
								<?php endif; ?>
								<?php if ( 'contact' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'تمام اطلاعات تماس، ساعات کاری و شبکه‌های اجتماعی سایت را در همین بخش ویرایش کنید و یکی از ۵ طرح بخش «پشتیبانی و مشاوره» فوتر را با پیش‌نمایش و کنترل کامل برچسب‌ها و دکمه‌ها انتخاب کنید.', 'jaamstore' ); ?> <a href="#brand"><?php esc_html_e( 'درباره فروشگاه و کپی‌رایت', 'jaamstore' ); ?></a> · <a href="#labels"><?php esc_html_e( 'متن‌های عمومی', 'jaamstore' ); ?></a> · <a href="#footbuilder"><?php esc_html_e( 'فوترساز', 'jaamstore' ); ?></a> · <a href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>"><?php esc_html_e( 'فهرست‌های فوتر', 'jaamstore' ); ?></a></p>
								<?php endif; ?>
								<?php if ( 'home' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'برای تغییر طرح کارت محصول در ریل اول، ریل دوم یا پیش‌فرض کل فروشگاه (۷ طرح آماده شامل کلاسیک، مدرن، پرکنتراست، فشرده، دارک پریمیوم، بلیت مشخصات فنی و لایه‌دار شناور)، به تب «ظاهر» مراجعه کنید.', 'jaamstore' ); ?> <a href="#appearance"><?php esc_html_e( 'انتخاب طرح کارت محصول', 'jaamstore' ); ?> ←</a></p>
								<?php endif; ?>
								<?php if ( 'brand' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'برای انتخاب فونت‌های فارسی محلی (لاله‌زار، ساحل، شبنم، صمیم، پرستو، گندم، کوفی، روبیک، چانگا، بالو، المسیری، مرکزی و...) یا آپلود فونت سفارشی به بخش «فونت و تایپوگرافی» مراجعه کنید.', 'jaamstore' ); ?> <a href="#typography"><?php esc_html_e( 'رفتن به فونت و تایپوگرافی', 'jaamstore' ); ?> ←</a></p>
								<?php endif; ?>
								<?php if ( 'typography' === $key ) : ?>
									<p class="j-context-note"><?php esc_html_e( 'تمامی فونت‌های فارسی فهرست‌شده (وزیرمتن، لاله‌زار، ساحل، شبنم، صمیم، پرستو، گندم، نوتو کوفی، روبیک، چانگا، بالو، المسیری، مرکزی، نوتو سنس و نوتو نسخ) به‌صورت محلی از خود قالب بارگذاری می‌شوند. همچنین می‌توانید فونت دلخواه خود را با فرمت‌های WOFF2، WOFF، TTF، OTF یا EOT آپلود کنید (فرمت SVG به‌دلیل مسائل امنیتی پذیرفته نمی‌شود).', 'jaamstore' ); ?></p>
								<?php endif; ?>
								<?php Fields::render( $key, $schema[ $key ], jaam_settings( $key ) ); ?>
								<div class="j-bar">
									<button type="button" class="button button-primary" data-tool="save"><?php esc_html_e( 'ذخیره تغییرات', 'jaamstore' ); ?></button>
									<button type="button" class="button" data-tool="reset"><?php esc_html_e( 'بازنشانی این بخش', 'jaamstore' ); ?></button>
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
