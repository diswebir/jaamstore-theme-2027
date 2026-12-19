<?php
$sections = \JaamStore\Meta::populated( JaamStore\Meta::sections( get_post_meta( get_the_ID(), '_jaam_faq_sections', true ) ) ) ?? array();
$entities = array();
if ( ! $sections ) {
	echo '<div class="jaam-entry">';
	the_content();
	echo '</div>';
	return;
}
?>
<div data-faq>
	<input class="input-search" type="search" aria-label="<?php esc_attr_e( 'جستجو در سوالات', 'jaamstore' ); ?>" placeholder="<?php esc_attr_e( 'جستجو در سوالات', 'jaamstore' ); ?>">
	<?php foreach ( $sections as $section ) : ?>
		<section>
			<h2><?php echo esc_html( $section['title'] ); ?></h2>
			<div class="faq-list">
				<?php
				foreach ( $section['questions'] as $question ) :
					if ( ! $question['title'] || ! $question['answer'] ) {
						continue;
					}
					$entities[] = array(
						'@type'          => 'Question',
						'name'           => $question['title'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => wp_strip_all_tags( $question['answer'] ),
						),
					);
					?>
					<details>
						<summary><?php echo esc_html( $question['title'] ); ?></summary>
						<?php echo wp_kses_post( wpautop( $question['answer'] ) ); ?>
					</details>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>
	<p role="status" hidden><?php esc_html_e( 'پرسشی پیدا نشد.', 'jaamstore' ); ?></p>
</div>
<?php if ( $entities && JaamStore\Setup\Seo::enabled() ) : ?>
<script type="application/ld+json">
	<?php
	echo wp_json_encode(
		array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		),
		JSON_HEX_TAG | JSON_UNESCAPED_UNICODE
	);
	?>
									</script>
<?php endif; ?>
