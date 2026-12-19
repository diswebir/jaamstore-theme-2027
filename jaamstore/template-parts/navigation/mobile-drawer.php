<?php
/**
 * دراور ناوبری موبایل (فاز ۴ گام ۳) — روی قرارداد دیالوگ ui.js سوار است.
 *
 * گروه‌ها از همان خروجی MegaMenuResolver می‌آیند که مگامنوی دسکتاپ را تغذیه
 * می‌کند؛ آکاردئون در navigation.js مدیریت می‌شود.
 *
 * ورودی: $args['mega'] — خروجی MegaMenuResolver::resolve().
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$mega   = isset( $args['mega'] ) && is_array( $args['mega'] ) ? $args['mega'] : MegaMenuResolver::resolve();
$groups = isset( $mega['groups'] ) && is_array( $mega['groups'] ) ? $mega['groups'] : array();

$shortcuts = array(
	array( __( 'فروشگاه', 'jaamstore' ), jaam_page_url( 'shop', '/shop' ), 'shopping-bag' ),
	array( __( 'همه دسته‌بندی‌ها', 'jaamstore' ), jaam_page_url( 'categories', '/categories' ), 'layout-grid' ),
	array( __( 'لیست قیمت', 'jaamstore' ), jaam_page_url( 'daily-price', '/daily-price' ), 'list-filter' ),
	array( __( 'مقایسه', 'jaamstore' ), jaam_page_url( 'compare', '/compare' ), 'arrow-right-left' ),
);

$help_links = array(
	array( __( 'پیگیری سفارش', 'jaamstore' ), jaam_page_url( 'tracing', '/tracing' ) ),
	array( __( 'سوالات متداول', 'jaamstore' ), jaam_page_url( 'faq', '/faq' ) ),
	array( __( 'قوانین و مقررات', 'jaamstore' ), jaam_page_url( 'terms', '/terms' ) ),
	array( __( 'مجوزهای فروشگاه', 'jaamstore' ), jaam_page_url( 'licenses', '/licenses' ) ),
	array( __( 'ارتباط با ما', 'jaamstore' ), jaam_page_url( 'contact', '/contact' ) ),
);

$support_raw   = (string) jaam_option( 'contact', 'mobile', '' );
$support_label = MegaMenuResolver::phone_label( $support_raw );
$support_href  = MegaMenuResolver::tel_href( $support_raw );
?>
<dialog class="modal phone-drawer" id="jaam-drawer" aria-label="<?php esc_attr_e( 'منوی جم استور', 'jaamstore' ); ?>">
	<div class="modal-inside">
		<div class="modal-title">
			<h2><?php esc_html_e( 'منوی جم استور', 'jaamstore' ); ?></h2>
			<button class="icon-button" type="button" data-jaam-close aria-label="<?php esc_attr_e( 'بستن پنجره', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'x', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
		</div>
		<div class="drawer-body">
			<div class="drawer-shortcuts">
				<?php foreach ( $shortcuts as $shortcut ) : ?>
					<a href="<?php echo esc_url( $shortcut[1] ); ?>">
						<?php echo Icons::get( $shortcut[2], 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php echo esc_html( $shortcut[0] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
			<h3><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?></h3>
			<?php foreach ( $groups as $group ) : ?>
				<div class="drawer-group">
					<button type="button" data-drawer-toggle aria-expanded="false">
						<?php echo Icons::get( (string) $group['icon'], 21 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php echo esc_html( (string) $group['title'] ); ?>
						<?php echo Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</button>
					<div class="drawer-child" hidden>
						<a href="<?php echo esc_url( (string) $group['href_display'] ); ?>">
							<?php echo esc_html( (string) $group['drawer_first'] ); ?>
							<?php echo Icons::get( 'arrow-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</a>
						<?php get_template_part( 'template-parts/navigation/menu-columns', null, array( 'columns' => $group['columns'] ) ); ?>
					</div>
				</div>
			<?php endforeach; ?>
			<h3><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h3>
			<?php foreach ( $help_links as $help_link ) : ?>
				<a class="drawer-info" href="<?php echo esc_url( $help_link[1] ); ?>">
					<?php echo esc_html( $help_link[0] ); ?>
					<?php echo Icons::get( 'chevron-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			<?php endforeach; ?>
			<?php if ( '' !== $support_href ) : ?>
				<a class="drawer-call" href="tel:<?php echo esc_attr( $support_href ); ?>">
					<?php echo Icons::get( 'headset', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?>
					<b dir="ltr"><?php echo esc_html( $support_label ); ?></b>
				</a>
			<?php endif; ?>
		</div>
	</div>
</dialog>
