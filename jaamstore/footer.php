<?php
/**
 * فوتر قالب جم استور (فاز ۴ گام ۳).
 *
 * چهار ستون: درباره (تب «عمومی» + آدرس تماس)، دسترسی سریع و خدمات مشتریان
 * (منوهای کلاسیک footer_quick/footer_service با فال‌بک پیش‌فرض) و پشتیبانی
 * (تب «تماس»). متن کپی‌رایت از تنظیمات تب «عمومی» می‌آید.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$copyright   = (string) jaam_option( 'general', 'copyright_text', '' );
$back_to_top = (bool) jaam_option( 'general', 'back_to_top', true );
$about_text  = (string) jaam_option( 'general', 'footer_about', '' );
$contact_url = jaam_page_url( 'contact', '/contact' );
$address     = (string) jaam_option( 'contact', 'address', '' );

$mobile_raw    = (string) jaam_option( 'contact', 'mobile', '' );
$landline_raw  = (string) jaam_option( 'contact', 'phone', '' );
$email         = (string) jaam_option( 'contact', 'email', '' );
$instagram_url = (string) jaam_option( 'contact', 'social_instagram', '' );

$quick_menu   = wp_nav_menu(
	array(
		'theme_location' => 'footer_quick',
		'container'      => false,
		'echo'           => false,
		'items_wrap'     => '<ul>%3$s</ul>',
		'fallback_cb'    => false,
	)
);
$service_menu = wp_nav_menu(
	array(
		'theme_location' => 'footer_service',
		'container'      => false,
		'echo'           => false,
		'items_wrap'     => '<ul>%3$s</ul>',
		'fallback_cb'    => false,
	)
);

$quick_fallback = array(
	array( __( 'فروشگاه', 'jaamstore' ), jaam_page_url( 'shop', '/shop' ) ),
	array( __( 'همه دسته‌بندی‌ها', 'jaamstore' ), jaam_page_url( 'categories', '/categories' ) ),
	array( __( 'لیست قیمت', 'jaamstore' ), jaam_page_url( 'daily-price', '/daily-price' ) ),
	array( __( 'مقایسه محصولات', 'jaamstore' ), jaam_page_url( 'compare', '/compare' ) ),
	array( __( 'مجله جم', 'jaamstore' ), jaam_page_url( 'blog', '/blog' ) ),
	array( __( 'حساب کاربری', 'jaamstore' ), jaam_page_url( 'account', '/my-account' ) ),
);

$service_fallback = array(
	array( __( 'پیگیری سفارش', 'jaamstore' ), jaam_page_url( 'tracing', '/tracing' ) ),
	array( __( 'سوالات متداول', 'jaamstore' ), jaam_page_url( 'faq', '/faq' ) ),
	array( __( 'قوانین و مقررات', 'jaamstore' ), jaam_page_url( 'terms', '/terms' ) ),
	array( __( 'مجوزهای فروشگاه', 'jaamstore' ), jaam_page_url( 'licenses', '/licenses' ) ),
	array( __( 'ارتباط با ما', 'jaamstore' ), jaam_page_url( 'contact', '/contact' ) ),
);
?>
<footer class="footer">
	<div class="wrap">
		<div class="footer-head">
			<?php get_template_part( 'template-parts/navigation/brand' ); ?>
			<?php if ( $back_to_top ) : ?>
				<div class="footer-head-actions">
					<a class="back-top" href="#top">
						<?php esc_html_e( 'بازگشت به بالا', 'jaamstore' ); ?>
						<?php echo Icons::get( 'arrow-up', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<div class="footer-grid">
			<div>
				<h3><?php esc_html_e( 'درباره جم استور', 'jaamstore' ); ?></h3>
				<?php if ( '' !== $about_text ) : ?>
					<p><?php echo esc_html( $about_text ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $address ) : ?>
					<a class="foot-address" href="<?php echo esc_url( $contact_url ); ?>">
						<?php echo Icons::get( 'map-pin', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php echo esc_html( $address ); ?>
					</a>
				<?php endif; ?>
			</div>
			<div>
				<h3><?php esc_html_e( 'دسترسی سریع', 'jaamstore' ); ?></h3>
				<?php if ( is_string( $quick_menu ) && '' !== trim( $quick_menu ) ) : ?>
					<?php echo $quick_menu; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nav_menu از آیتم‌های منوی مدیر است. ?>
				<?php else : ?>
					<?php foreach ( $quick_fallback as $quick_link ) : ?>
						<a href="<?php echo esc_url( $quick_link[1] ); ?>"><?php echo esc_html( $quick_link[0] ); ?></a>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<div>
				<h3><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h3>
				<?php if ( is_string( $service_menu ) && '' !== trim( $service_menu ) ) : ?>
					<?php echo $service_menu; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nav_menu از آیتم‌های منوی مدیر است. ?>
				<?php else : ?>
					<?php foreach ( $service_fallback as $service_link ) : ?>
						<a href="<?php echo esc_url( $service_link[1] ); ?>"><?php echo esc_html( $service_link[0] ); ?></a>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<div>
				<h3><?php esc_html_e( 'پشتیبانی و مشاوره', 'jaamstore' ); ?></h3>
				<?php if ( '' !== MegaMenuResolver::tel_href( $mobile_raw ) ) : ?>
					<a href="tel:<?php echo esc_attr( MegaMenuResolver::tel_href( $mobile_raw ) ); ?>">
						<?php echo Icons::get( 'headset', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<b dir="ltr"><?php echo esc_html( MegaMenuResolver::phone_label( $mobile_raw ) ); ?></b>
					</a>
				<?php endif; ?>
				<?php if ( '' !== MegaMenuResolver::tel_href( $landline_raw ) ) : ?>
					<a href="tel:<?php echo esc_attr( MegaMenuResolver::tel_href( $landline_raw ) ); ?>">
						<?php echo Icons::get( 'phone', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<b dir="ltr"><?php echo esc_html( MegaMenuResolver::phone_label( $landline_raw ) ); ?></b>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $email ) : ?>
					<a href="mailto:<?php echo esc_attr( $email ); ?>">
						<?php echo Icons::get( 'mail', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<span dir="ltr"><?php echo esc_html( $email ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $instagram_url ) : ?>
					<a href="<?php echo esc_url( $instagram_url ); ?>" target="_blank" rel="noreferrer">
						<?php esc_html_e( 'اینستاگرام جم استور', 'jaamstore' ); ?>
						<?php echo Icons::get( 'arrow-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( '' !== $copyright ) : ?>
			<div class="footer-end"><?php echo esc_html( $copyright ); ?></div>
		<?php endif; ?>
	</div>
</footer>
<?php get_template_part( 'template-parts/navigation/compare-tray' ); ?>
<?php get_template_part( 'template-parts/ui/toast' ); ?>
<?php wp_footer(); ?>
</body>
</html>
