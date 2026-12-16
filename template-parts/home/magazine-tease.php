<?php
/**
 * jaamstore — بخش «تازه‌های مجله جم» (بخش magazine).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $posts مقالات ساخته‌شده توسط HomeBuilder::magazine().
 * }
 */

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$posts = isset( $args['posts'] ) && is_array( $args['posts'] ) ? $args['posts'] : HomeBuilder::magazine();

if ( ! $posts ) {
	return;
}
?>
<section class="mag-tease">
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title' => (string) OptionsSchema::get( 'home.magazine.title', 'تازه‌های مجله جم' ),
			'icon'  => (string) OptionsSchema::get( 'home.magazine.icon', 'BookOpen' ),
			'href'  => HomeBuilder::url( (string) OptionsSchema::get( 'home.magazine.url', '/blog' ) ),
			'label' => (string) OptionsSchema::get( 'home.magazine.label', 'همه مقاله‌ها' ),
		)
	);
	?>
	<div class="article-grid">
		<?php foreach ( $posts as $post ) : ?>
			<a class="article-card" href="<?php echo esc_url( $post['url'] ); ?>">
				<div class="article-image">
					<?php if ( $post['image'] ) : ?>
						<img width="460" height="260" src="<?php echo esc_url( $post['image'] ); ?>" alt="" loading="lazy">
					<?php endif; ?>
				</div>
				<div class="article-preview">
					<div class="article-meta">
						<?php if ( '' !== $post['tag'] ) : ?>
							<span class="article-tag"><?php echo esc_html( $post['tag'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $post['date'] ) : ?>
							<time>
								<?php echo Icons::get( 'CalendarDays', 15 ); // phpcs:ignore ?>
								<?php echo esc_html( $post['date'] ); ?>
							</time>
						<?php endif; ?>
					</div>
					<h2><?php echo esc_html( $post['title'] ); ?></h2>
					<?php if ( '' !== $post['excerpt'] ) : ?>
						<p><?php echo esc_html( $post['excerpt'] ); ?></p>
					<?php endif; ?>
					<span class="read-more">
						<?php esc_html_e( 'خواندن مقاله', 'jaamstore' ); ?>
						<?php echo Icons::get( 'ArrowLeft', 17 ); // phpcs:ignore ?>
					</span>
				</div>
			</a>
		<?php endforeach; ?>
	</div>
</section>
