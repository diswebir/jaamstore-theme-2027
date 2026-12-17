<?php
declare(strict_types=1);
namespace JaamStore;

/** Reject malformed rows independently. Never coerce serialized arrays or objects to text. */
final class Meta {

    /** Convert supported scalar metadata to valid UTF-8 text. */
    public static function text( mixed $value ): string {
        if ( is_string( $value ) ) {
            return preg_match( '//u', $value ) ? $value : '';
        }
        return is_int( $value ) || is_float( $value ) ? (string) $value : '';
    }

    /**
     * Discard malformed rows and retain only requested scalar fields.
     *
     * @param list<string> $keys
     * @return list<array<string,string>>
     */
    public static function rows( mixed $raw, array $keys ): array {
        $result = array();
        foreach ( is_array( $raw ) ? $raw : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $clean = array();
            foreach ( $keys as $key ) {
                $value = $row[ $key ] ?? null;
                if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
                    continue 2;
                }
                if ( is_string( $value ) && ! preg_match( '//u', $value ) ) {
                    continue 2;
                }
                $clean[ $key ] = (string) $value;
            }
            $result[] = $clean;
        }
        return $result;
    }

    /** Read a text field from the current system page. */
    public static function page( string $name ): string {
        return self::text( get_post_meta( get_the_ID(), '_jaam_' . $name, true ) );
    }

    /**
     * Normalize nested FAQ sections and questions.
     *
     * @return list<array<string,mixed>>
     */
    public static function sections( mixed $raw ): array {
        $sections = array();
        foreach ( is_array( $raw ) ? $raw : array() as $section ) {
            if ( ! is_array( $section ) || ! is_string( $section['title'] ?? null ) ) {
                continue;
            }
            $questions = self::rows( $section['questions'] ?? null, array( 'title', 'answer' ) );
            $questions = array_values( array_filter( $questions, static fn( $q )=>trim( $q['title'] ) !== '' && trim( $q['answer'] ) !== '' ) );
            if ( $questions ) {
                $sections[] = array(
                    'title'     => $section['title'],
                    'questions' => $questions,
                );
            }
        }
        return $sections;
    }
}
