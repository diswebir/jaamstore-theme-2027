<?php
/**
 * jaamstore — بخش «خرید بر اساس برند» (بخش brands).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $data خروجی HomeBuilder::brands().
 * }
 */

use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$data = isset( $args['data'] ) && is_array( $args['data'] ) ? $args['data'] : HomeBuilder::brands();

if ( empty( $data['items'] ) ) {
	return;
}
?>
<section class="brand-choices">
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title' => (string) $data['title'],
			'href'  => (string) $data['url'],
		)
	);
	?>
	<div>
		<?php foreach ( $data['items'] as $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>">
				<strong><?php echo esc_html( $item['name'] ); ?></strong>
				<?php echo Icons::get( 'ChevronLeft', 18 ); // phpcs:ignore ?>
			</a>
		<?php endforeach; ?>
	</div>
</section>
