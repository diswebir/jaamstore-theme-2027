<?php
declare(strict_types=1);
namespace JaamStore\Navigation;

/** Render one row-built header/footer DOM tree for both devices. */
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
	 * Flatten one device's rows into per-component placement data. The same
	 * component is rendered once; CSS order variables and the small script in
	 * navigation.js reproduce the desktop/mobile row order in that one tree.
	 *
	 * @param array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}> $rows
	 * @return array<string,array{order:int,row:int,area:int,layout:string,cols:int,auto_start:bool,auto_end:bool,span:bool}>
	 */
	private static function placements( array $rows ): array {
		$result = array();
		$order  = 0;
		foreach ( $rows as $row_index => $row ) {
			$layout = $row['layout'];
			$areas  = $row['areas'];
			foreach ( $areas as $area_index => $area ) {
				$is_center = 'trio' === $layout && 1 === $area_index;
				$is_end    = ( 'split' === $layout && 1 === $area_index ) || ( 'trio' === $layout && 2 === $area_index );
				foreach ( $area as $position => $id ) {
					if ( isset( $result[ $id ] ) ) {
						continue;
					}
					$result[ $id ] = array(
						'order'      => $order++,
						'row'        => $row_index,
						'area'       => $area_index,
						'layout'     => $layout,
						'cols'       => 'columns' === $layout ? count( $areas ) : 0,
						'auto_start' => ( $is_center || $is_end ) && 0 === $position,
						'auto_end'   => $is_center && ( count( $area ) - 1 ) === $position,
						'span'       => 'stack' === $layout && isset( $areas[0] ) && 1 === count( $areas[0] ),
					);
				}
			}
		}
		return $result;
	}

	/**
	 * Flattened order values at which row breaks belong on one device.
	 *
	 * @param array<int,array{layout:string,areas:array<int,array<int,string>>,border:bool}> $rows
	 * @return array<int,array{order:int,row:int,border:bool}>
	 */
	private static function breaks( array $rows ): array {
		$result = array();
		$order  = 0;
		foreach ( $rows as $row_index => $row ) {
			if ( $row_index > 0 ) {
				$result[] = array(
					'order'  => $order,
					'row'    => $row_index,
					'border' => $row['border'],
				);
			}
			foreach ( $row['areas'] as $area ) {
				$order += count( $area );
			}
		}
		return $result;
	}

	/** @param array<string,mixed> $config */
	public static function render( array $config, bool $header ): void {
		$layout        = is_array( $config['layout'] ?? null ) ? $config['layout'] : array();
		$desktop_rows  = is_array( $layout['desktop'] ?? null ) ? $layout['desktop'] : array();
		$mobile_rows   = is_array( $layout['mobile'] ?? null ) ? $layout['mobile'] : array();
		$desktop       = self::placements( $desktop_rows );
		$mobile        = self::placements( $mobile_rows );
		$desktop_break = self::breaks( $desktop_rows );
		$mobile_break  = self::breaks( $mobile_rows );
		$style         = '';
		foreach ( array( 'background', 'foreground', 'accent' ) as $var ) {
			if ( ! empty( $config[ $var ] ) && is_string( $config[ $var ] ) ) {
				$style .= '--frame-' . $var . ':' . $config[ $var ] . ';';
			}
		}
		// One event stream: components in desktop order, with the row breaks of
		// both devices interleaved. Breaks hide on the other breakpoint and
		// their order variables place them on the active one.
		$events = array();
		foreach ( array_keys( $desktop + $mobile ) as $id ) {
			$events[] = array(
				'kind'   => 'item',
				'id'     => $id,
				'seq'    => 2 * ( $desktop[ $id ]['order'] ?? 500 + ( $mobile[ $id ]['order'] ?? 0 ) ) + 1,
				'row'    => 0,
				'border' => false,
				'order'  => 0,
			);
		}
		foreach ( $desktop_break as $break ) {
			$events[] = array(
				'kind'   => 'dbreak',
				'id'     => '',
				'seq'    => 2 * $break['order'],
				'row'    => $break['row'],
				'border' => $break['border'],
				'order'  => $break['order'],
			);
		}
		foreach ( $mobile_break as $index => $break ) {
			$events[] = array(
				'kind'   => 'mbreak',
				'id'     => '',
				'seq'    => 900000 + 2 * $index,
				'row'    => $break['row'],
				'border' => $break['border'],
				'order'  => $break['order'],
			);
		}
		$by_seq = /**
		 * @param array{kind:string,id:string,seq:int,row:int,border:bool,order:int} $a
		 * @param array{kind:string,id:string,seq:int,row:int,border:bool,order:int} $b
		 */
		static fn( array $a, array $b ): int => $a['seq'] <=> $b['seq'];
		usort( $events, $by_seq );
		?>
		<div class="js-frame frame-<?php echo $header ? 'head' : 'foot'; ?> frame-<?php echo esc_attr( is_string( $config['spacing'] ?? null ) ? $config['spacing'] : 'regular' ); ?>" style="<?php echo esc_attr( $style ); ?>"><div class="wrap frame-flow">
		<?php
		foreach ( $events as $event ) {
			if ( 'dbreak' === $event['kind'] || 'mbreak' === $event['kind'] ) {
				$break_class = 'frame-row-break ' . ( 'dbreak' === $event['kind'] ? 'is-desktop-b' : 'is-mobile-b' ) . ( $event['border'] ? ' is-border' : '' );
				$break_style = 'dbreak' === $event['kind']
					? '--desktop:' . $event['order'] . ';--mobile:900;'
					: '--desktop:900;--mobile:' . $event['order'] . ';';
				?>
				<span class="<?php echo esc_attr( $break_class ); ?>" style="<?php echo esc_attr( $break_style ); ?>" aria-hidden="true"></span>
				<?php
				continue;
			}
			$id = $event['id'];
			if ( ( 'copyright' === $id && '' === trim( (string) ( jaam_settings( 'brand' )['copyright'] ?? '' ) ) )
				|| ( 'content' === $id && '' === trim( (string) ( $config['copy'] ?? '' ) ) && empty( $config['picture'] ) )
				|| ( 'cta' === $id && ( '' === trim( (string) ( $config['cta_text'] ?? '' ) ) || empty( $config['cta_url'] ) ) )
				|| ( in_array( $id, array( 'links', 'badges' ), true ) && empty( $config[ $id ] ) ) ) {
				continue;
			}
			$d       = $desktop[ $id ] ?? null;
			$m       = $mobile[ $id ] ?? null;
			$classes = 'frame-item frame-' . $id;
			if ( ! $d ) {
				$classes .= ' frame-mobile-only';
			}
			if ( ! $m ) {
				$classes .= ' frame-desktop-only';
			}
			if ( $d && $d['cols'] ) {
				$classes .= ' frame-column';
			}
			if ( $m && $m['cols'] ) {
				$classes .= ' frame-mobile-column';
			}
			if ( $d && $d['span'] ) {
				$classes .= ' frame-span-d';
			}
			if ( $m && $m['span'] ) {
				$classes .= ' frame-span-m';
			}
			if ( $d && $d['auto_start'] ) {
				$classes .= ' frame-d-start';
			}
			if ( $d && $d['auto_end'] ) {
				$classes .= ' frame-d-end';
			}
			if ( $m && $m['auto_start'] ) {
				$classes .= ' frame-m-start';
			}
			if ( $m && $m['auto_end'] ) {
				$classes .= ' frame-m-end';
			}
			$item_style = '--desktop:' . ( $d['order'] ?? 99 ) . ';--mobile:' . ( $m['order'] ?? 99 ) . ';';
			if ( $d && $d['cols'] ) {
				$item_style .= '--dcols:' . $d['cols'] . ';';
			}
			if ( $m && $m['cols'] ) {
				$item_style .= '--mcols:' . $m['cols'] . ';';
			}
			?>
			<div class="<?php echo esc_attr( $classes ); ?>" data-row-desktop="<?php echo null === $d ? '' : esc_attr( (string) $d['row'] ); ?>" data-row-mobile="<?php echo null === $m ? '' : esc_attr( (string) $m['row'] ); ?>" style="<?php echo esc_attr( $item_style ); ?>">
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
		</div></div>
		<?php
	}
}
