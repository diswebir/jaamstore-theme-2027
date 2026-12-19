<?php
/**
 * Template Name: قوانین و مقررات
 *
 * صفحه «قوانین و مقررات» (Terms رفرنس — service.tsx): کادر هشدار از متاباکس،
 * آکاردئون از `_jaam_terms_items` وگرنه تبدیل تیترهای H2/H3 ادیتور کلاسیک
 * به آکاردئون (ContentParser::accordion_groups_from_content).
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\Magazine\ContentParser;
use JaamStore\UI\Icons;

get_header();

$terms_post_id     = get_the_ID();
$notice_text = trim( ServicePagesMetaBox::terms_notice( $terms_post_id ) );
if ( '' === $notice_text ) {
	$notice_text = __( 'ثبت درخواست در این نسخه به معنای رزرو کالا یا پرداخت وجه نیست. متن زیر قوانین منتشرشده در فروشگاه اصلی است.', 'jaamstore' );
}
$items = ServicePagesMetaBox::terms_items( $terms_post_id );

ob_start();
?>
<div class="terms-text">
	<div class="notice">
		<?php echo Icons::get( 'shield-check', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<p><?php echo esc_html( $notice_text ); ?></p>
	</div>

	<?php if ( $items ) : ?>
		<div class="faq-list">
			<?php foreach ( $items as $index => $item ) : ?>
				<details<?php echo 0 === $index ? ' open' : ''; ?>>
					<summary>
						<?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?>
						<?php echo Icons::get( 'chevron-down', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</summary>
					<?php
					$paragraphs = preg_split( '/\n\s*\n/u', (string) ( $item['body'] ?? '' ) ) ? preg_split( '/\n\s*\n/u', (string) ( $item['body'] ?? '' ) ) : array();
					foreach ( $paragraphs as $paragraph ) :
						if ( '' === trim( $paragraph ) ) {
							continue;
						}
						?>
						<p><?php echo esc_html( trim( $paragraph ) ); ?></p>
					<?php endforeach; ?>
				</details>
			<?php endforeach; ?>
		</div>

	<?php else : ?>
		<?php
		$editor_content = get_the_content();
		$groups         = '' !== trim( $editor_content )
			? ContentParser::accordion_groups_from_content( (string) apply_filters( 'the_content', $editor_content ) )
			: array();

		if ( 1 === count( $groups ) && '' === $groups[0]['title'] ) :
			?>
			<div class="article-body">
				<?php echo $groups[0]['body']; // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای ادیتور کلاسیک پس از فیلتر وردپرس. ?>
			</div>
		<?php elseif ( $groups ) : ?>
			<div class="faq-list">
				<?php foreach ( $groups as $index => $group ) : ?>
					<details<?php echo 0 === $index ? ' open' : ''; ?>>
						<summary>
							<?php echo esc_html( $group['title'] ); ?>
							<?php echo Icons::get( 'chevron-down', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</summary>
						<?php echo $group['body']; // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای ادیتور کلاسیک پس از فیلتر وردپرس. ?>
					</details>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<a
		class="text-action"
		href="https://jaamstore.ir/قوانین-و-مقررات/"
		target="_blank"
		rel="noreferrer"
	>
		<?php esc_html_e( 'مشاهده در سایت اصلی', 'jaamstore' ); ?>
		<?php echo Icons::get( 'external-link', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	</a>
</div>
<?php
$service_content = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page service-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'قوانین و مقررات', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array( 'title' => __( 'قوانین و مقررات', 'jaamstore' ) )
		);

		get_template_part(
			'template-parts/services/service-layout',
			null,
			array(
				'kind'         => 'terms',
				'content_html' => $service_content,
			)
		);
		?>
	</div>
</main>

<?php get_footer(); ?>
