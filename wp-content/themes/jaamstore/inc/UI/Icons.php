<?php
declare(strict_types=1);
namespace JaamStore\UI;

final class Icons {
    /**
     * @return array<string,array{string,string}>
     */
    private static function paths(): array {
        static $paths;
        return $paths ??= require __DIR__ . '/paths.php';
    }

    /**
     * Return a trusted icon with validated SVG attributes.
     *
     * @param array<string,mixed> $attrs
     */
    public static function get( string $name, int $size = 20, array $attrs = array() ): string {
        $name = strtolower( preg_replace( '/(?<=[a-z0-9])[A-Z]/', '-$0', $name ) );
        $icon = self::paths()[ $name ] ?? null;
        if ( ! $icon ) {
            return '';
        }
        $size                   = min( 512, max( 1, $size ) );
        [$box, $height, $paint] = match ( $name ) {
            'brand' => array( '54 48', round( $size * 47 / 52 ), 'fill="none"' ),
            'apple-mark' => array( '36 42', round( $size * 39 / 34 ), 'fill="currentColor"' ),
            default => array( '24 24', $size, 'fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"' ),
        };
        $extra = empty( $attrs['aria-label'] ) ? ' aria-hidden="true"' : ' role="img"';
        foreach ( $attrs as $key => $value ) {
            if ( preg_match( '/^(class|id|aria-label|data-[a-z0-9-]+)$/D', $key ) && is_scalar( $value ) ) {
                $extra .= sprintf( ' %s="%s"', $key, esc_attr( $value ) );
            }
        }
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $box\" width=\"$size\" height=\"$height\" $paint$extra>{$icon[1]}</svg>";
    }

    /**
     * Build the icon picker labels and previews.
     *
     * @return array<string,array{label:string,svg:string}>
     */
    public static function all_choices(): array {
        $choices = array();
        foreach ( self::paths() as $name => [$label] ) {
            $choices[ $name ] = array(
                'label' => $label,
                'svg'   => self::get( $name ),
            );
        }
        return $choices;
    }
}
