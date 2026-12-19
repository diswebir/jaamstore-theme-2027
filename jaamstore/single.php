<?php
/**
 * صفحه مطالعه مقاله (ArticleDetail رفرنس — magazine.tsx).
 *
 * سایدبار ابزار مطالعه (اندازه متن + TOC خودکار از تیترهای H2/H3 با
 * ContentParser)، بدنه تایپوگرافی کلاسیک، دیدگاه وردپرس در صورت بازبودن،
 * و مطالب مرتبط هم‌دسته.
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Catalog\Normalizer;
use JaamStore\Magazine\ArticlePresenter;
use JaamStore\Magazine\ContentParser;
use JaamStore\UI\Icons;

get_header();

$blog_url = home_url( '/blog' );
if ( function_exists( 'get_option' ) ) {
	$posts_page = (int) get_option( 'page_for_posts' );
	if ( $posts_page > 0 && function_exists( 'get_permalink' ) ) {
		$posts_link = (string) get_permalink( $posts_page );
		if ( '' !== $posts_link ) {
			$blog_url = $posts_link;
		}
	}
}

while ( have_posts() ) :
	the_post();
	$article_post_id = get_the_ID();
	$article_title   = get_the_title();

	$raw_content = get_the_content();
	$toc_enabled = ArticleMetaBox::toc_enabled( $article_post_id );
	$toc         = $toc_enabled ? ContentParser::toc_from_content( $raw_content ) : array();
	$body_html   = $toc
		? ContentParser::add_heading_ids( $raw_content, $toc )
		: $raw_content;
	if ( function_exists( 'apply_filters' ) ) {
		$body_html = (string) apply_filters( 'the_content', $body_html );
	}

	$category        = ArticlePresenter::primary_category( $article_post_id );
	$date_label      = ArticlePresenter::date_label( $article_post_id );
	$reading_minutes = ContentParser::reading_time( $article_post_id, $raw_content );
	$related_ids     = ArticlePresenter::related_post_ids( $article_post_id, 3 );
	?>
	<main id="main-content">
		<div class="wrap inner-page article-page">
			<?php
			get_template_part(
				'template-parts/ui/crumbs',
				null,
				array(
					'items' => array(
						array( __( 'مجله جم', 'jaamstore' ), $blog_url ),
						$article_title,
					),
					'auto'  => false,
				)
			);
			?>

			<div class="read-layout">
				<aside class="read-sidebar">
					<div class="type-size">
						<?php echo Icons::get( 'type', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php esc_html_e( 'اندازه متن', 'jaamstore' ); ?>
						<div>
							<button type="button" data-jaam-font-dec aria-label="<?php esc_attr_e( 'کوچک کردن متن', 'jaamstore' ); ?>">
								<?php echo Icons::get( 'minus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							</button>
							<b data-jaam-font-size><?php echo esc_html( Normalizer::fa( '17' ) ); ?></b>
							<button type="button" data-jaam-font-inc aria-label="<?php esc_attr_e( 'بزرگ کردن متن', 'jaamstore' ); ?>">
								<?php echo Icons::get( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							</button>
						</div>
					</div>

					<?php if ( $toc ) : ?>
						<?php
						ob_start();
						?>
						<nav aria-label="<?php esc_attr_e( 'سرفصل‌های مقاله', 'jaamstore' ); ?>">
							<?php foreach ( $toc as $toc_item ) : ?>
								<a href="#<?php echo esc_attr( $toc_item['id'] ); ?>"<?php echo 3 === $toc_item['level'] ? ' class="toc-level-3"' : ''; ?>>
									<?php echo esc_html( Normalizer::fa( $toc_item['text'] ) ); ?>
								</a>
							<?php endforeach; ?>
						</nav>
						<?php
						$toc_nav_html = (string) ob_get_clean();
						?>
						<div class="toc">
							<h3>
								<?php echo Icons::get( 'list', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
								<?php esc_html_e( 'فهرست مطالب', 'jaamstore' ); ?>
							</h3>
							<?php echo $toc_nav_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML تولیدشده توسط خود قالب از تیترهای مقاله. ?>
						</div>
						<details class="toc-mobile">
							<summary>
								<?php esc_html_e( 'فهرست مطالب', 'jaamstore' ); ?>
								<?php echo Icons::get( 'chevron-down', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							</summary>
							<?php echo $toc_nav_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML تولیدشده توسط خود قالب از تیترهای مقاله. ?>
						</details>
					<?php endif; ?>
				</aside>

				<article class="article-detail">
					<div class="article-meta">
						<?php if ( '' !== $category['name'] ) : ?>
							<?php if ( '' !== $category['url'] ) : ?>
								<a class="article-tag" href="<?php echo esc_url( $category['url'] ); ?>">
									<?php echo esc_html( Normalizer::fa( $category['name'] ) ); ?>
								</a>
							<?php else : ?>
								<span class="article-tag"><?php echo esc_html( Normalizer::fa( $category['name'] ) ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( '' !== $date_label ) : ?>
							<time>
								<?php echo Icons::get( 'calendar-days', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
								<?php echo esc_html( $date_label ); ?>
							</time>
						<?php endif; ?>
						<span>
							<?php echo Icons::get( 'clock-3', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							<?php echo esc_html( Normalizer::fa( (string) $reading_minutes ) ); ?> <?php esc_html_e( 'دقیقه مطالعه', 'jaamstore' ); ?>
						</span>
					</div>

					<h1><?php echo esc_html( Normalizer::fa( $article_title ) ); ?></h1>

					<?php if ( has_post_thumbnail() ) : ?>
						<?php
						the_post_thumbnail(
							'jaam-article-cover',
							array(
								'class' => 'article-cover',
								'alt'   => esc_attr( $article_title ),
							)
						);
						?>
					<?php endif; ?>

					<div class="article-body" data-jaam-article-body>
						<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای ادیتور کلاسیک پس از فیلتر the_content وردپرس. ?>
					</div>

					<div class="article-end">
						<a class="text-action" href="<?php echo esc_url( $blog_url ); ?>">
							<?php esc_html_e( 'بازگشت به مجله', 'jaamstore' ); ?>
							<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</a>
					</div>

					<?php
					if ( ( function_exists( 'comments_open' ) && comments_open() ) || ( function_exists( 'get_comments_number' ) && (int) get_comments_number() > 0 ) ) {
						comments_template();
					}
					?>
				</article>
			</div>

			<?php if ( $related_ids ) : ?>
				<?php
				get_template_part(
					'template-parts/ui/section-title',
					null,
					array(
						'title' => __( 'مطالب مرتبط', 'jaamstore' ),
						'href'  => $blog_url,
						'label' => __( 'همه مقاله‌ها', 'jaamstore' ),
					)
				);
				?>
				<div class="article-grid">
					<?php foreach ( $related_ids as $related_id ) : ?>
						<?php
						get_template_part(
							'template-parts/magazine/article-card',
							null,
							array( 'post_id' => $related_id )
						);
						?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</main>
	<?php
endwhile;

get_footer();
