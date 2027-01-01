<?php
declare(strict_types=1);
namespace JaamStore\Magazine;

/** Add stable heading anchors without replacing editor markup. */
final class ContentParser {

	/**
	 * Preserve editor markup and anchors, including IDs owned by later non-heading elements.
	 *
	 * @return array{html:string,toc:list<array<string,mixed>>}
	 */
	public static function parse( string $html ): array {
		$reserved = array();
		$scan     = new \WP_HTML_Tag_Processor( $html );
		while ( $scan->next_tag() ) {
			$id = $scan->get_attribute( 'id' );
			if ( is_string( $id ) ) {
				$reserved[ $id ] = ( $reserved[ $id ] ?? 0 ) + 1;
			}
		}
		$tags    = new \WP_HTML_Tag_Processor( $html );
		$toc     = array();
		$current = null;
		$number  = 0;
		while ( $tags->next_token() ) {
			if ( '#text' === $tags->get_token_type() && null !== $current ) {
				$toc[ $current ]['title'] .= html_entity_decode( $tags->get_modifiable_text(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			$tag = $tags->get_tag();
			if ( ! in_array( $tag, array( 'H2', 'H3' ), true ) ) {
				continue;
			}
			if ( $tags->is_tag_closer() ) {
				$current = null;
				continue;
			}
			$id = $tags->get_attribute( 'id' );
			if ( ! is_string( $id ) || ! preg_match( '/^[\pL\pN_.:-]+$/uD', $id ) || 1 !== $reserved[ $id ] ) {
				do {
					$id = 'jaam-heading-' . ++$number;
				} while ( isset( $reserved[ $id ] ) );
				$tags->set_attribute( 'id', $id );
			}
			$current = count( $toc );
			$toc[]   = array(
				'id'    => $id,
				'level' => $tag,
				'title' => '',
			);
		}
		foreach ( $toc as $i => $entry ) {
			$title = trim( $entry['title'] );
			if ( '' === $title ) {
				unset( $toc[ $i ] );
			} else {
				$toc[ $i ]['title'] = $title;
			}
		}
		return array(
			'html' => $tags->get_updated_html(),
			'toc'  => array_values( $toc ),
		);
	}
}
