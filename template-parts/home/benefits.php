<?php
/**
 * jaamstore — نوار ۴ مزیت پایانی (بخش benefits).
 *
 * @package JaamStore
 */

use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$items = HomeBuilder::benefits();

if ( ! $items ) {
	return;
}
?>
<div class="benefits">
	<?php foreach ( $items as $item ) : ?>
		<a href="<?php echo esc_url( $item['url'] ); ?>">
			<?php echo Icons::get( $item['icon'] ? $item['icon'] : 'ShieldCheck', 26 ); // phpcs:ignore ?>
			<div>
				<strong><?php echo esc_html( $item['title'] ); ?></strong>
				<?php if ( '' !== $item['text'] ) : ?>
					<small><?php echo esc_html( $item['text'] ); ?></small>
				<?php endif; ?>
			</div>
		</a>
	<?php endforeach; ?>
</div>
