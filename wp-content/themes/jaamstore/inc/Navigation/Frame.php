<?php
declare(strict_types=1);
namespace JaamStore\Navigation;

/** One DOM tree for both layouts, including the live search and cart counters. */
final class Frame {
	/** @return array<string,mixed> */
	public static function settings( string $key ): array {
		$config = jaam_settings( $key );
		$mode   = is_page() ? get_post_meta( get_queried_object_id(), '_jaam_' . $key . '_mode', true ) : '';
		if ( is_string( $mode ) && isset( \JaamStore\Admin\ThemeOptions\FrameSchema::variants()[ $mode ] ) ) {
			return array( 'mode' => 'builder' ) + $config[ $mode ];
		}
		if ( ! in_array( $mode, array( 'hidden', 'builder', 'classic' ), true ) ) {
			$mode = $config['enabled'] ? 'builder' : 'classic';
			if ( 'footbuilder' === $key && ! jaam_settings( 'appearance' )['footer'] ) {
				$mode = 'hidden';
			}
		}
		$config['mode'] = $mode;
		return $config;
	}

	/**
	 * @param array<string,list<string>> $board
	 * @return array<string,int>
	 */
	private static function positions( array $board ): array {
		$result = array();
		foreach ( array(
			'top'    => 0,
			'main'   => 20,
			'bottom' => 40,
		) as $row => $offset ) {
			foreach ( $board[ $row ] as $index => $item ) {
				$result[ $item ] = $offset + $index;
			}
		}
		return $result;
	}

	/**
	 * @param array<string,list<string>> $board
	 * @return string
	 */
	private static function lane( array $board, string $id ): string {
		foreach ( array( 'top', 'main', 'bottom', 'off' ) as $lane ) {
			if ( in_array( $id, $board[ $lane ], true ) ) {
				return $lane;
			}
		}
		return 'off';
	}

	/** @param array<string,mixed> $config */
	public static function render( array $config, bool $header ): void {
		$desktop = self::positions( $config['desktop'] );
		$mobile  = self::positions( $config['mobile'] );
		$style   = '';
		foreach ( array( 'background', 'foreground', 'accent' ) as $var ) {
			if ( $config[ $var ] ) {
				$style .= '--frame-' . $var . ':' . $config[ $var ] . ';';
			}
		}
		$style .= '--frame-cols:' . ( array(
			'two'   => 2,
			'three' => 3,
			'four'  => 4,
			'five'  => 5,
		)[ $config['columns'] ?? 'four' ] ?? 4 );
		?>
		<div class="js-frame frame-<?php echo $header ? 'head' : 'foot'; ?> frame-<?php echo esc_attr( $config['spacing'] ); ?>" data-frame="<?php echo $header ? 'header' : 'footer'; ?>" style="<?php echo esc_attr( $style ); ?>">
			<div class="wrap frame-flow">
				<?php
				foreach ( array_keys( $desktop + $mobile ) as $id ) {
					if ( ( 'copyright' === $id && '' === trim( jaam_settings( 'brand' )['copyright'] ) )
						|| ( 'content' === $id && '' === trim( $config['copy'] ) && ! $config['picture'] )
						|| ( 'cta' === $id && ( ! trim( $config['cta_text'] ) || ! $config['cta_url'] ) )
						|| ( in_array( $id, array( 'links', 'badges' ), true ) && ! $config[ $id ] ) ) {
						continue;
					}
					$classes  = 'frame-item frame-' . $id;
					$classes .= isset( $desktop[ $id ] ) ? '' : ' frame-mobile-only';
					$classes .= isset( $mobile[ $id ] ) ? '' : ' frame-desktop-only';
					if ( ! $header && in_array( $id, $config['desktop']['main'], true ) ) {
						$classes .= ' frame-column';
					}
					if ( ! $header && in_array( $id, $config['mobile']['main'], true ) ) {
						$classes .= ' frame-mobile-column';
					}
					$desktop_lane = self::lane( $config['desktop'], $id );
					$mobile_lane  = self::lane( $config['mobile'], $id );
					?>
					<div class="<?php echo esc_attr( $classes ); ?>" data-component="<?php echo esc_attr( $id ); ?>" data-desktop-lane="<?php echo esc_attr( $desktop_lane ); ?>" data-mobile-lane="<?php echo esc_attr( $mobile_lane ); ?>" style="--desktop:<?php echo (int) ( $desktop[ $id ] ?? 99 ); ?>;--mobile:<?php echo (int) ( $mobile[ $id ] ?? 99 ); ?>">
						<?php
						get_template_part(
							'template-parts/navigation/frame-item',
							null,
							array(
								'id'     => $id,
								'config' => $config,
							)
						);
						?>
					</div>
					<?php
				}
				?>
				<span class="frame-break frame-break--top" data-break="top" aria-hidden="true"></span>
				<span class="frame-break frame-break--main" data-break="main" aria-hidden="true"></span>
			</div>
		</div>
		<?php
	}
}
