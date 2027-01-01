<?php
declare(strict_types=1);
namespace JaamStore\UI;

/** Render trusted local SVG paths and editor choices. */
final class Icons {
	/**
	 * Limit inline artwork to the shapes used by the icon registry.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed(): array {
		$shape = array_fill_keys( array( 'transform', 'ry', 'stroke-linejoin', 'd', 'stroke', 'cx', 'r', 'rx', 'fill', 'y', 'width', 'stroke-width', 'height', 'x', 'cy' ), true );
		return array(
			'svg'    => $shape + array_fill_keys( array( 'xmlns', 'viewbox', 'role', 'stroke-linecap', 'class', 'id', 'data-*', 'aria-hidden', 'aria-label' ), true ),
			'path'   => $shape,
			'circle' => $shape,
			'rect'   => $shape,
		);
	}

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
				$extra .= sprintf( ' %s="%s"', $key, esc_attr( (string) $value ) );
			}
		}
		return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $box\" width=\"$size\" height=\"$height\" $paint$extra>{$icon[1]}</svg>";
	}

	/**
	 * Map supported storefront brand slugs to their cropped inline SVG marks.
	 *
	 * @return array<string,array{string,string}>
	 */
	private static function brand_marks(): array {
		static $marks;
		if ( null !== $marks ) {
			return $marks;
		}
		$apple = self::paths()['apple-mark'][1] ?? '';
		$marks = array(
			'apple'    => array( '0 0 36 42', $apple ),
			'samsung'  => array( '0 0 24 3.9', '<path d="M19.8166 10.2808l.0459 2.6934h-.023l-.7793-2.6934h-1.2837v3.3925h.8481l-.0458-2.785h.023l.8366 2.785h1.2264v-3.3925zm-16.149 0l-.6418 3.427h.9284l.4699-3.1175h.0229l.4585 3.1174h.9169l-.6304-3.4269zm5.1805 0l-.424 2.6132h-.023l-.424-2.6132H6.5788l-.0688 3.427h.8596l.023-3.0832h.0114l.573 3.0831h.8711l.5731-3.083h.023l.0228 3.083h.8596l-.0802-3.4269zm-7.2664 2.4527c.0343.0802.0229.1949.0114.2522-.0229.1146-.1031.2292-.3324.2292-.2177 0-.3438-.126-.3438-.3095v-.3323H0v.2636c0 .7679.6074.9971 1.2493.9971.6189 0 1.1346-.2178 1.2149-.7794.0458-.298.0114-.4928 0-.5616-.1605-.722-1.467-.9283-1.5588-1.3295-.0114-.0688-.0114-.1375 0-.1834.023-.1146.1032-.2292.3095-.2292.2063 0 .321.126.321.3095v.2063h.8595v-.2407c0-.745-.6762-.8596-1.1576-.8596-.6074 0-1.1117.2063-1.2034.7564-.023.149-.0344.2866.0114.4585.1376.7106 1.364.9169 1.5358 1.3524m11.152 0c.0343.0803.0228.1834.0114.2522-.023.1146-.1032.2292-.3324.2292-.2178 0-.3438-.126-.3438-.3095v-.3323h-.917v.2636c0 .7564.596.9857 1.2379.9857.6189 0 1.1232-.2063 1.2034-.7794.0459-.298.0115-.4814 0-.5616-.1375-.7106-1.4327-.9284-1.5243-1.318-.0115-.0688-.0115-.1376 0-.1835.0229-.1146.1031-.2292.3094-.2292.1948 0 .321.126.321.3095v.2063h.848v-.2407c0-.745-.6647-.8596-1.146-.8596-.6075 0-1.1004.1948-1.192.7564-.023.149-.023.2866.0114.4585.1376.7106 1.341.9054 1.513 1.3524m2.8882.4585c.2407 0 .3094-.1605.3323-.2522.0115-.0343.0115-.0917.0115-.126v-2.533h.871v2.4642c0 .0688 0 .1948-.0114.2292-.0573.6419-.5616.8482-1.192.8482-.6303 0-1.1346-.2063-1.192-.8482 0-.0344-.0114-.1604-.0114-.2292v-2.4642h.871v2.533c0 .0458 0 .0916.0115.126 0 .0917.0688.2522.3095.2522m7.1518-.0344c.2522 0 .3324-.1605.3553-.2522.0115-.0343.0115-.0917.0115-.126v-.4929h-.3553v-.5043H24v.917c0 .0687 0 .1145-.0115.2292-.0573.6303-.596.8481-1.2034.8481-.6075 0-1.1461-.2178-1.2034-.8481-.0115-.1147-.0115-.1605-.0115-.2293v-1.444c0-.0574.0115-.172.0115-.2293.0802-.6419.596-.8482 1.2034-.8482s1.1347.2063 1.2034.8482c.0115.1031.0115.2292.0115.2292v.1146h-.8596v-.1948s0-.0803-.0115-.1261c-.0114-.0802-.0802-.2521-.3438-.2521-.2521 0-.321.1604-.3438.2521-.0115.0458-.0115.1032-.0115.1605v1.5702c0 .0458 0 .0916.0115.126 0 .0917.0917.2522.3323.2522" transform="translate(0 -10.05)" />' ),
			'xiaomi'   => array( '0 0 14.6 9.4', '<path d="M4.906 7.405h5.624c1.47 0 3.007.068 3.764.827.746.746.827 2.233.83 3.676v4.54a.15.15 0 0 1-.152.147h-1.947a.15.15 0 0 1-.152-.148V11.83c-.002-.806-.048-1.634-.464-2.051-.358-.36-1.026-.441-1.72-.458H7.158a.15.15 0 0 0-.151.147v6.98a.15.15 0 0 1-.152.148H4.906a.15.15 0 0 1-.15-.148V7.554a.15.15 0 0 1 .15-.149zM17.037 7.405h1.949a.15.15 0 0 1 .15.15v8.892a.15.15 0 0 1-.15.148h-1.949a.15.15 0 0 1-.151-.148V7.554a.15.15 0 0 1 .151-.149zM8.92 10.948h2.046c.083 0 .15.066.15.147v5.352a.15.15 0 0 1-.15.148H8.92a.15.15 0 0 1-.152-.148v-5.352a.15.15 0 0 1 .152-.147Z" transform="translate(-4.65 -7.3)" />' ),
			'motorola' => array( '0 0 16.6 15.3', '<path d="M19.327 18.065s-.581-2.627-1.528-4.197c-.514-.857-1.308-1.553-2.368-1.532-.745 0-1.399.423-2.2 1.553-.469.77-.882 1.573-1.235 2.403 0 0-.29-.675-.63-1.343a8.038 8.038 0 0 0-.605-1.049c-.804-1.13-1.455-1.539-2.2-1.553-1.049-.021-1.854.675-2.364 1.528-.948 1.574-1.528 4.197-1.528 4.197h-.864l4.606-15.12 3.56 11.804.024.021.024-.021 3.56-11.804 4.61 15.113h-.862z" transform="translate(-3.7 -2.85)" />' ),
			'honor'    => array( '0 0 24 5.05', '<path d="M2.601 9.753v1.823H.807V9.753H0v4.498h.807v-1.874h1.794v1.874h.807V9.753h-.807Zm18.671.801h.898c.369 0 .667.297.667.662a.665.665 0 0 1-.667.663h-.898v-1.325Zm-.806-.801v4.498h.806v-2.002l1.68 2.002H24l-1.376-1.64a1.462 1.462 0 0 0-.444-2.858h-1.716.002Zm-7.63-.014v2.807l-1.959-2.807h-.644v4.498h.807v-2.82l1.968 2.82h.633V9.739h-.805Zm-7.532 2.26c0-.832.68-1.506 1.517-1.506A1.51 1.51 0 0 1 8.337 12c0 .832-.679 1.506-1.516 1.506-.403 0-.789-.159-1.073-.441A1.504 1.504 0 0 1 5.304 12v-.001ZM4.497 12c0 .933.566 1.774 1.434 2.132.869.357 1.868.16 2.533-.5.664-.66.863-1.653.503-2.515a2.324 2.324 0 0 0-2.146-1.425 2.316 2.316 0 0 0-2.323 2.307L4.497 12Zm11.04-.001a1.513 1.513 0 0 1 1.518-1.506c.838 0 1.516.675 1.516 1.507a1.513 1.513 0 0 1-1.518 1.506c-.402 0-.788-.159-1.072-.441a1.5 1.5 0 0 1-.444-1.066ZM14.73 12c0 .933.566 1.774 1.434 2.132.868.357 1.868.16 2.532-.5.665-.66.864-1.653.504-2.515a2.325 2.325 0 0 0-2.147-1.425 2.316 2.316 0 0 0-2.323 2.307V12Z" transform="translate(0 -9.55)" />' ),
			'nokia'    => array( '0 0 24 5.8', '<path d="M16.59 9.348v5.304h.796V9.348Zm-8.497-.09c-1.55 0-2.752 1.127-2.752 2.742 0 1.687 1.202 2.742 2.752 2.742 1.55 0 2.754-1.055 2.751-2.742a2.72 2.72 0 0 0-2.751-2.742ZM10.05 12c0 1.195-.876 1.987-1.957 1.987-1.082 0-1.958-.792-1.958-1.987 0-1.174.876-1.987 1.958-1.987 1.08 0 1.957.813 1.957 1.987zM0 9.176v5.476h.812v-3.619l4.218 3.79v-1.135zM11.442 12l2.952 2.652h1.184L12.622 12l2.956-2.652h-1.184ZM24 14.652h-.875l-.64-1.175h-2.898l-.64 1.175h-.875l1.06-1.958h2.937l-1.465-2.72.432-.798Z" transform="translate(0 -9.1)" />' ),
		);
		return $marks;
	}

	/**
	 * Return a trusted minimal monochrome SVG logo for a known brand key.
	 */
	public static function brand_mark( string $key ): string {
		$mark = self::brand_marks()[ strtolower( $key ) ] ?? null;
		if ( ! $mark || '' === $mark[1] ) {
			return '';
		}
		return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"{$mark[0]}\" class=\"brand-logo\" fill=\"currentColor\" aria-hidden=\"true\">{$mark[1]}</svg>";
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
