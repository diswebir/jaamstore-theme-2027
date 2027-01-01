<?php
$notice  = JaamStore\Meta::page( 'terms_notice' );
$clauses = \JaamStore\Meta::populated( JaamStore\Meta::rows( get_post_meta( get_the_ID(), '_jaam_clauses', true ), array( 'title', 'body' ) ) ) ?? array();
$clauses = array_values( array_filter( $clauses, static fn( $item )=>trim( $item['title'] ) !== '' && trim( $item['body'] ) !== '' ) );
if ( $notice ) : ?>
	<div class="notice"><?php echo wp_kses( JaamStore\UI\Icons::get( 'shield-check' ), \JaamStore\UI\Icons::allowed() ), esc_html( $notice ); ?></div>
	<?php
endif;
if ( ! $clauses ) {
	$content = (string) apply_filters( 'the_content', get_the_content() );
	$parts   = preg_split( '~<h[23]\b[^>]*>(.*?)</h[23]>~is', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) || count( $parts ) === 1 ) {
		echo wp_kses_post( $content );
		return;
	}
	echo wp_kses_post( $parts[0] );
	for ( $i = 1; $i < count( $parts ); $i += 2 ) {
		$clauses[] = array(
			'title' => html_entity_decode( wp_strip_all_tags( $parts[ $i ] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'body'  => $parts[ $i + 1 ],
		);
	}
}
?>
<div class="faq-list jaam-entry">
	<?php foreach ( $clauses as $index => $clause ) : ?>
		<details
		<?php
		if ( 0 === $index ) {
			echo 'open';
		}
		?>
		>
			<summary><?php echo esc_html( $clause['title'] ); ?></summary>
			<?php echo wp_kses_post( wpautop( $clause['body'] ) ); ?>
		</details>
	<?php endforeach; ?>
</div>
