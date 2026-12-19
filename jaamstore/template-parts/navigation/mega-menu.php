<?php
/**
 * مگامنوی دسکتاپ: ریل گروه‌ها + پنل محتوای هر گروه (فاز ۴ گام ۲).
 *
 * ورودی: $args['mega'] — خروجی MegaMenuResolver::resolve(). همه پنل‌ها سمت
 * سرور رندر می‌شوند (فقط اولی باز) و تعویض/بازوبسته‌شدن با navigation.js است.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$mega   = isset( $args['mega'] ) && is_array( $args['mega'] ) ? $args['mega'] : MegaMenuResolver::resolve();
$groups = isset( $mega['groups'] ) && is_array( $mega['groups'] ) ? $mega['groups'] : array();
if ( ! $groups ) {
	return;
}
$categories_url = jaam_page_url( 'categories', '/categories' );
$first_id       = (string) ( $groups[0]['id'] ?? '' );
?>
<div class="mega-container" data-mega-container hidden>
	<div class="mega-menu" id="mega-menu" role="region" aria-label="<?php esc_attr_e( 'دسته‌بندی فروشگاه', 'jaamstore' ); ?>" data-mega-menu>
		<div class="mega-rail" data-mega-rail>
			<?php foreach ( $groups as $group ) : ?>
				<button
					type="button"
					class="<?php echo esc_attr( (string) $group['id'] === $first_id ? 'chosen' : '' ); ?>"
					data-mega-section="<?php echo esc_attr( (string) $group['id'] ); ?>"
					aria-pressed="<?php echo (string) $group['id'] === $first_id ? 'true' : 'false'; ?>"
				>
					<?php echo Icons::get( (string) $group['icon'], 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php echo esc_html( (string) $group['title'] ); ?>
					<?php echo Icons::get( 'chevron-left', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</button>
			<?php endforeach; ?>
			<a href="<?php echo esc_url( $categories_url ); ?>">
				<?php echo Icons::get( 'layout-grid', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'همه دسته‌بندی‌ها', 'jaamstore' ); ?>
			</a>
		</div>
		<?php foreach ( $groups as $group ) : ?>
			<div class="mega-content" data-mega-panel="<?php echo esc_attr( (string) $group['id'] ); ?>" <?php echo (string) $group['id'] === $first_id ? '' : 'hidden'; ?>>
				<div class="mega-heading">
					<a href="<?php echo esc_url( (string) $group['href_display'] ); ?>">
						<?php echo esc_html( (string) $group['heading'] ); ?>
						<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
					<button class="icon-button" type="button" data-mega-close aria-label="<?php esc_attr_e( 'بستن منو', 'jaamstore' ); ?>">
						<?php echo Icons::get( 'x', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</button>
				</div>
				<div class="mega-groups">
					<?php get_template_part( 'template-parts/navigation/menu-columns', null, array( 'columns' => $group['columns'] ) ); ?>
					<?php if ( ! empty( $group['promo'] ) && is_array( $group['promo'] ) ) : ?>
						<?php $promo = $group['promo']; ?>
						<a class="menu-promo <?php echo esc_attr( (string) $promo['style'] ); ?>" href="<?php echo esc_url( (string) $promo['href'] ); ?>">
							<?php if ( '' !== (string) $promo['label'] ) : ?>
								<span><?php echo esc_html( (string) $promo['label'] ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== (string) $promo['title'] ) : ?>
								<b><?php echo esc_html( (string) $promo['title'] ); ?></b>
							<?php endif; ?>
							<?php if ( '' !== (string) $promo['image'] ) : ?>
								<img src="<?php echo esc_url( (string) $promo['image'] ); ?>" alt="" loading="lazy">
							<?php endif; ?>
							<span>
								<?php echo esc_html( (string) $promo['cta'] ); ?>
								<?php echo Icons::get( 'arrow-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							</span>
						</a>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
