<?php
/**
 * jaamstore — نوار منوی دسکتاپ + پنل مگامنو
 *
 * دکمهٔ اول «دسته‌بندی کالاها» (trigger)، آیتم‌های تب ۳ پنل، دکمهٔ هر گروه
 * مگامنو، باکس تماس مشاوره و پنل کامل (#mega-menu) با ریل گروه‌ها و
 * محتوای همهٔ گروه‌ها (server-render، جابه‌جایی با navigation.js).
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$groups    = MegaMenuResolver::groups();
$nav_items = MegaMenuResolver::nav_items();
$support   = MegaMenuResolver::support();

// دکمهٔ trigger از آیتم «/categories» (یا پیش‌فرض).
$trigger_title = __( 'دسته‌بندی کالاها', 'jaamstore' );
$trigger_url   = MegaMenuResolver::url( '/categories' );
foreach ( $nav_items as $item ) {
	if ( $item['trigger'] ) {
		$trigger_title = $item['title'];
		$trigger_url   = $item['url'];
		break;
	}
}

$first_group = $groups ? $groups[0]['id'] : '';
?>
<nav class="desktop-nav" aria-label="<?php esc_attr_e( 'منوی اصلی', 'jaamstore' ); ?>" data-megamenu>
	<div class="wrap nav-inner">
		<div class="nav-row">
			<button
				type="button"
				class="nav-choice category-trigger"
				data-mega-trigger="all"
				aria-expanded="false"
				aria-controls="mega-menu"
			>
				<?php echo Icons::get( 'Menu', 20, array( 'stroke-width' => 2.2 ) ); // phpcs:ignore -- خروجی SVG امن ?>
				<?php echo esc_html( $trigger_title ); ?>
				<?php echo Icons::get( 'ChevronDown', 15 ); // phpcs:ignore -- خروجی SVG امن ?>
			</button>

			<?php foreach ( $nav_items as $item ) : ?>
				<?php
				if ( $item['trigger'] ) {
					continue;
				}
				$path  = $item['path'];
				$class = '';
				if ( '/shop' === $path ) {
					$class = ' store-nav';
				} elseif ( '/daily-price' === $path ) {
					$class = ' price-nav';
				} elseif ( '/compare' === $path ) {
					$class = ' compare-nav';
				}
				?>
				<a
					href="<?php echo esc_url( $item['url'] ); ?>"
					class="<?php echo esc_attr( ltrim( $class ) ); ?>"
					data-nav-link
				>
					<?php if ( '/compare' === $path ) : ?>
						<?php echo Icons::get( 'ArrowRightLeft', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
					<?php endif; ?>
					<?php echo esc_html( $item['title'] ); ?>
					<?php if ( '/compare' === $path ) : ?>
						<i data-count="compare" hidden></i>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>

			<?php foreach ( $groups as $group ) : ?>
				<button
					type="button"
					class="nav-choice"
					data-mega-trigger="<?php echo esc_attr( $group['id'] ); ?>"
					aria-expanded="false"
					aria-controls="mega-menu"
				>
					<?php echo esc_html( $group['title'] ); ?>
					<?php echo Icons::get( 'ChevronDown', 15 ); // phpcs:ignore -- خروجی SVG امن ?>
				</button>
			<?php endforeach; ?>
		</div>

		<a class="support" href="tel:<?php echo esc_attr( $support['mobile'] ); ?>" dir="rtl">
			<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
			<b dir="ltr"><?php echo esc_html( $support['label'] ); ?></b>
			<?php echo Icons::get( 'Headset', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
		</a>

		<?php if ( $groups ) : ?>
			<div class="mega-container" data-mega-container hidden>
				<div
					id="mega-menu"
					class="mega-menu"
					role="region"
					aria-label="<?php esc_attr_e( 'دسته‌بندی فروشگاه', 'jaamstore' ); ?>"
					data-mega-panel
				>
					<div class="mega-rail">
						<?php foreach ( $groups as $group ) : ?>
							<button
								type="button"
								data-mega-section="<?php echo esc_attr( $group['id'] ); ?>"
								aria-pressed="<?php echo $group['id'] === $first_group ? 'true' : 'false'; ?>"
								class="<?php echo $group['id'] === $first_group ? 'chosen' : ''; ?>"
							>
								<?php echo Icons::has( $group['icon'] ) ? Icons::get( $group['icon'], 20 ) : Icons::get( 'LayoutGrid', 20 ); // phpcs:ignore -- خروجی SVG امن ?>
								<?php echo esc_html( $group['title'] ); ?>
								<?php echo Icons::get( 'ChevronLeft', 15 ); // phpcs:ignore -- خروجی SVG امن ?>
							</button>
						<?php endforeach; ?>
						<a href="<?php echo esc_url( MegaMenuResolver::url( '/categories' ) ); ?>">
							<?php echo Icons::get( 'LayoutGrid', 17 ); // phpcs:ignore -- خروجی SVG امن ?>
							<?php esc_html_e( 'همه دسته‌بندی‌ها', 'jaamstore' ); ?>
						</a>
					</div>

					<?php foreach ( $groups as $group ) : ?>
						<div class="mega-content" data-group="<?php echo esc_attr( $group['id'] ); ?>"<?php echo $group['id'] === $first_group ? '' : ' hidden'; ?>>
							<div class="mega-heading">
								<a href="<?php echo esc_url( $group['url'] ); ?>">
									<?php echo esc_html( $group['all'] ); ?>
									<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore -- خروجی SVG امن ?>
								</a>
								<button type="button" class="icon-button" data-mega-close aria-label="<?php esc_attr_e( 'بستن منو', 'jaamstore' ); ?>">
									<?php echo Icons::get( 'X', 19 ); // phpcs:ignore -- خروجی SVG امن ?>
								</button>
							</div>
							<div class="mega-groups">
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

								<?php if ( $group['promo'] ) : ?>
									<?php $promo = $group['promo']; ?>
									<a class="menu-promo <?php echo esc_attr( $promo['style'] ); ?>" href="<?php echo esc_url( $promo['url'] ); ?>">
										<span><?php echo esc_html( $promo['label'] ); ?></span>
										<b><?php echo esc_html( $promo['title'] ); ?></b>
										<?php if ( '' !== $promo['image'] ) : ?>
											<img src="<?php echo esc_url( $promo['image'] ); ?>" alt="" loading="lazy" />
										<?php endif; ?>
										<span>
											<?php echo 'journal' === $group['id'] ? esc_html__( 'مشاهده مقاله', 'jaamstore' ) : esc_html__( 'مشاهده مدل‌ها', 'jaamstore' ); ?>
											<?php echo Icons::get( 'ArrowLeft', 16 ); // phpcs:ignore -- خروجی SVG امن ?>
										</span>
									</a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</nav>
