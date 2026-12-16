<?php
/**
 * jaamstore — دراور منوی موبایل (<dialog class="modal phone-drawer">)
 *
 * از همان منبع یکپارچهٔ MegaMenuResolver تغذیه می‌شود: هر تغییر مگامنو/دسته‌ها
 * هم‌زمان در دسکتاپ و موبایل اعمال می‌شود.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$groups   = MegaMenuResolver::groups();
$shortcuts = array_slice( MegaMenuResolver::shortcuts(), 0, 4 );
$help     = MegaMenuResolver::help_links();
$support  = MegaMenuResolver::support();

$shortcut_icons = array( 'ShoppingBag', 'LayoutGrid', 'ListFilter', 'ArrowRightLeft' );

ob_start();
?>
<div class="drawer-body">
	<div class="drawer-shortcuts">
		<?php foreach ( $shortcuts as $i => $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>">
				<?php echo Icons::get( $shortcut_icons[ $i % 4 ], 17 ); // phpcs:ignore -- خروجی SVG امن ?>
				<?php echo esc_html( $item['title'] ); ?>
			</a>
		<?php endforeach; ?>
	</div>

	<h3><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?></h3>

	<?php foreach ( $groups as $group ) : ?>
		<div class="drawer-group">
			<button type="button" data-drawer-toggle aria-expanded="false">
				<?php echo Icons::has( $group['icon'] ) ? Icons::get( $group['icon'], 21 ) : Icons::get( 'LayoutGrid', 21 ); // phpcs:ignore -- خروجی SVG امن ?>
				<?php echo esc_html( $group['title'] ); ?>
				<?php echo Icons::get( 'ChevronDown', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
			</button>
			<div class="drawer-child" hidden>
				<a href="<?php echo esc_url( $group['url'] ); ?>">
					<?php echo 'journal' === $group['id'] ? esc_html__( 'تمام مقالات', 'jaamstore' ) : esc_html__( 'همه محصولات این دسته', 'jaamstore' ); ?>
					<?php echo Icons::get( 'ArrowLeft', 16 ); // phpcs:ignore -- خروجی SVG امن ?>
				</a>
				<div class="menu-cols">
					<?php foreach ( $group['columns'] as $column ) : ?>
						<div class="menu-column">
							<?php if ( '' !== $column['title'] ) : ?>
								<h3><?php echo esc_html( $column['title'] ); ?></h3>
							<?php endif; ?>
							<?php foreach ( $column['links'] as $link ) : ?>
								<a href="<?php echo esc_url( $link['url'] ); ?>">
									<?php echo esc_html( $link['title'] ); ?>
									<?php if ( $link['badge'] ) : ?>
										<small><?php esc_html_e( 'بدون محصول', 'jaamstore' ); ?></small>
									<?php endif; ?>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	<?php endforeach; ?>

	<h3><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h3>

	<?php foreach ( $help as $item ) : ?>
		<a class="drawer-info" href="<?php echo esc_url( $item['url'] ); ?>">
			<?php echo esc_html( $item['title'] ); ?>
			<?php echo Icons::get( 'ChevronLeft', 16 ); // phpcs:ignore -- خروجی SVG امن ?>
		</a>
	<?php endforeach; ?>

	<a class="drawer-call" href="tel:<?php echo esc_attr( $support['mobile'] ); ?>">
		<?php echo Icons::get( 'Headset', 19 ); // phpcs:ignore -- خروجی SVG امن ?>
		<?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?>
		<b dir="ltr"><?php echo esc_html( $support['label'] ); ?></b>
	</a>
</div>
<?php
$content = ob_get_clean();

get_template_part(
	'template-parts/ui/modal',
	null,
	array(
		'id'      => 'jaam-phone-drawer',
		'title'   => __( 'منوی جم استور', 'jaamstore' ),
		'content' => $content,
		'class'   => 'phone-drawer',
	)
);
