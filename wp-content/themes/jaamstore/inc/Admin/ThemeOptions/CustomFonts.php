<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Store, validate and expose administrator-uploaded custom webfonts. */
final class CustomFonts {
	public const OPTION = 'jaamstore_custom_fonts';
	public const DIR    = 'jaamstore-fonts';
	private const LOCK  = 'jaam_fonts_write_lock';

	/** Supported webfont extensions and their canonical MIME types. */
	public const FORMATS = array(
		'woff2' => array(
			'mime'   => 'font/woff2',
			'format' => 'woff2',
		),
		'woff'  => array(
			'mime'   => 'font/woff',
			'format' => 'woff',
		),
		'ttf'   => array(
			'mime'   => 'font/ttf',
			'format' => 'truetype',
		),
		'otf'   => array(
			'mime'   => 'font/otf',
			'format' => 'opentype',
		),
		'eot'   => array(
			'mime'   => 'application/vnd.ms-fontobject',
			'format' => 'embedded-opentype',
		),
	);

	private const FORMAT_ORDER = array( 'woff2', 'woff', 'opentype', 'truetype', 'embedded-opentype' );
	private const WEIGHTS      = array( 'variable', '100', '200', '300', '400', '500', '600', '700', '800', '900' );
	private const STYLES       = array( 'normal', 'italic' );

	/** Return a cache-busting counter that advances when custom fonts change. */
	public static function generation(): string {
		$count = did_action( 'update_option_' . self::OPTION )
			+ did_action( 'add_option_' . self::OPTION )
			+ did_action( 'delete_option_' . self::OPTION );
		return get_current_blog_id() . ':' . $count;
	}

	/** Effective maximum upload size in bytes for a single font file. */
	public static function max_bytes(): int {
		$cap = 15 * 1024 * 1024;
		$wp  = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : $cap;
		return $wp > 0 ? min( $wp, $cap ) : $cap;
	}

	/**
	 * Resolve and initialize the dedicated uploads folder for custom fonts.
	 *
	 * @return array{path:string,url:string}|null
	 */
	public static function dir( bool $create = false ): ?array {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return null;
		}
		$path = trailingslashit( $uploads['basedir'] ) . self::DIR;
		$url  = trailingslashit( $uploads['baseurl'] ) . self::DIR;
		if ( $create ) {
			if ( ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
				return null;
			}
			$index = $path . '/index.php';
			if ( ! is_file( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}
			$htaccess = $path . '/.htaccess';
			if ( ! is_file( $htaccess ) ) {
				$rules = "Options -Indexes\n"
					. "<IfModule mod_mime.c>\n"
					. "\tAddType font/woff2 .woff2\n"
					. "\tAddType font/woff .woff\n"
					. "\tAddType font/ttf .ttf\n"
					. "\tAddType font/otf .otf\n"
					. "\tAddType application/vnd.ms-fontobject .eot\n"
					. "</IfModule>\n"
					. "<FilesMatch \"\\.(?i:php|phtml|php[0-9]|phar|pl|py|cgi|sh|html?|svg)$\">\n"
					. "\t<IfModule mod_authz_core.c>\n"
					. "\t\tRequire all denied\n"
					. "\t</IfModule>\n"
					. "\t<IfModule !mod_authz_core.c>\n"
					. "\t\tOrder allow,deny\n"
					. "\t\tDeny from all\n"
					. "\t</IfModule>\n"
					. "</FilesMatch>\n";
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $htaccess, $rules );
			}
		}
		return array(
			'path' => $path,
			'url'  => $url,
		);
	}

	/**
	 * Read and sanitize all stored custom font families.
	 *
	 * @return array<string,array{id:string,name:string,faces:list<array{id:string,file:string,orig:string,format:string,ext:string,weight:string,style:string,size:int}>}>
	 */
	public static function all(): array {
		$raw   = get_option( self::OPTION, array() );
		$items = array();
		if ( ! is_array( $raw ) ) {
			return $items;
		}
		foreach ( $raw as $id => $entry ) {
			if ( ! is_string( $id ) || 1 !== preg_match( '/^cf_[a-f0-9]{10}$/', $id ) || ! is_array( $entry ) ) {
				continue;
			}
			$name = trim( sanitize_text_field( (string) ( $entry['name'] ?? '' ) ) );
			if ( '' === $name ) {
				continue;
			}
			$faces = array();
			if ( is_array( $entry['faces'] ?? null ) ) {
				foreach ( $entry['faces'] as $face ) {
					if ( ! is_array( $face ) ) {
						continue;
					}
					$face_id = (string) ( $face['id'] ?? '' );
					$file    = basename( (string) ( $face['file'] ?? '' ) );
					$ext     = strtolower( (string) ( $face['ext'] ?? '' ) );
					$format  = (string) ( $face['format'] ?? '' );
					$weight  = (string) ( $face['weight'] ?? 'variable' );
					$style   = (string) ( $face['style'] ?? 'normal' );
					if ( 1 !== preg_match( '/^f_[a-f0-9]{10}$/', $face_id ) ) {
						continue;
					}
					if ( ! isset( self::FORMATS[ $ext ] ) || 1 !== preg_match( '/^[a-z0-9._-]+\.' . $ext . '$/', $file ) ) {
						continue;
					}
					if ( ! in_array( $format, self::FORMAT_ORDER, true ) ) {
						$format = self::FORMATS[ $ext ]['format'];
					}
					if ( ! in_array( $weight, self::WEIGHTS, true ) ) {
						$weight = 'variable';
					}
					if ( ! in_array( $style, self::STYLES, true ) ) {
						$style = 'normal';
					}
					$faces[] = array(
						'id'     => $face_id,
						'file'   => $file,
						'orig'   => sanitize_file_name( (string) ( $face['orig'] ?? $file ) ),
						'format' => $format,
						'ext'    => $ext,
						'weight' => $weight,
						'style'  => $style,
						'size'   => max( 0, (int) ( $face['size'] ?? 0 ) ),
					);
				}
			}
			if ( $faces ) {
				$items[ $id ] = array(
					'id'    => $id,
					'name'  => $name,
					'faces' => $faces,
				);
			}
		}
		return $items;
	}

	/**
	 * Map custom font IDs to their display labels.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		$choices = array();
		foreach ( self::all() as $id => $font ) {
			$choices[ $id ] = $font['name'];
		}
		return $choices;
	}

	/** Safe CSS font-family identifier for a custom font ID. */
	public static function family_css( string $id ): string {
		return 'JaamCF_' . $id;
	}

	/**
	 * Map custom font IDs to CSS font-family stacks.
	 *
	 * @return array<string,string>
	 */
	public static function stacks(): array {
		$stacks = array();
		foreach ( self::all() as $id => $font ) {
			$stacks[ $id ] = self::family_css( $id ) . ',Vazirmatn,sans-serif';
		}
		return $stacks;
	}

	/** Return a clean URL for preloading a custom font's primary WOFF2 face. */
	public static function preload_url( string $id ): string {
		$fonts = self::all();
		$dir   = self::dir( false );
		if ( ! isset( $fonts[ $id ] ) || ! $dir ) {
			return '';
		}
		$fallback = '';
		foreach ( $fonts[ $id ]['faces'] as $face ) {
			if ( 'woff2' !== $face['ext'] || 'normal' !== $face['style'] ) {
				continue;
			}
			if ( ! is_file( $dir['path'] . '/' . $face['file'] ) ) {
				continue;
			}
			$url = esc_url_raw( $dir['url'] . '/' . $face['file'] );
			if ( in_array( $face['weight'], array( 'variable', '400' ), true ) ) {
				return $url;
			}
			if ( '' === $fallback ) {
				$fallback = $url;
			}
		}
		return $fallback;
	}

	/**
	 * Build valid @font-face CSS rules for all custom fonts or only the given IDs.
	 *
	 * @param list<string>|null $only
	 */
	public static function css( ?array $only = null ): string {
		$fonts = self::all();
		$dir   = self::dir( false );
		if ( ! $fonts || ! $dir ) {
			return '';
		}
		$filter = null === $only ? null : array_fill_keys( $only, true );
		$css    = '';
		foreach ( $fonts as $id => $font ) {
			if ( null !== $filter && ! isset( $filter[ $id ] ) ) {
				continue;
			}
			$groups = array();
			foreach ( $font['faces'] as $face ) {
				if ( ! is_file( $dir['path'] . '/' . $face['file'] ) ) {
					continue;
				}
				$key              = $face['weight'] . '|' . $face['style'];
				$groups[ $key ][] = $face;
			}
			foreach ( $groups as $key => $faces ) {
				usort(
					$faces,
					static fn( array $a, array $b ): int => ( (int) array_search( $a['format'], self::FORMAT_ORDER, true ) ) <=> ( (int) array_search( $b['format'], self::FORMAT_ORDER, true ) )
				);
				list( $weight, $style ) = explode( '|', $key );
				$sources                = array();
				$eot_url                = '';
				foreach ( $faces as $face ) {
					$url = esc_url_raw( $dir['url'] . '/' . $face['file'] );
					if ( ! $url ) {
						continue;
					}
					if ( 'embedded-opentype' === $face['format'] && '' === $eot_url ) {
						$eot_url = $url;
					}
					$sources[] = "url('" . $url . "') format('" . $face['format'] . "')";
				}
				if ( ! $sources ) {
					continue;
				}
				$weight_css = 'variable' === $weight ? '100 900' : $weight;
				$src_css    = ( $eot_url ? "src:url('" . $eot_url . "');" : '' ) . 'src:' . implode( ',', $sources ) . ';';
				$css       .= '@font-face{font-family:' . self::family_css( $id ) . ';font-display:swap;font-style:' . $style . ';font-weight:' . $weight_css . ';' . $src_css . '}';
			}
		}
		return $css;
	}

	/**
	 * Build the admin payload describing uploaded fonts and their runtime URLs.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function admin_payload(): array {
		$dir    = self::dir( false );
		$result = array();
		foreach ( self::all() as $font ) {
			$faces = array();
			foreach ( $font['faces'] as $face ) {
				$exists  = $dir && is_file( $dir['path'] . '/' . $face['file'] );
				$faces[] = $face + array(
					'url'     => $exists ? esc_url_raw( $dir['url'] . '/' . $face['file'] ) : '',
					'missing' => ! $exists,
				);
			}
			$result[] = array(
				'id'    => $font['id'],
				'name'  => $font['name'],
				'css'   => self::family_css( $font['id'] ),
				'stack' => self::family_css( $font['id'] ) . ',Vazirmatn,sans-serif',
				'faces' => $faces,
			);
		}
		return $result;
	}

	/**
	 * Validate binary magic bytes and header structure of a font file.
	 * Returns the canonical CSS format name, or null if invalid or spoofed.
	 */
	public static function inspect_file( string $path, string $ext ): ?string {
		$ext = strtolower( $ext );
		if ( ! isset( self::FORMATS[ $ext ] ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$size = filesize( $path );
		if ( false === $size || $size < 12 || $size > self::max_bytes() ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( $path, 'rb' );
		if ( ! is_resource( $handle ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$head = fread( $handle, 40 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );
		if ( ! is_string( $head ) || strlen( $head ) < 12 ) {
			return null;
		}
		$sig = substr( $head, 0, 4 );
		if ( 'woff2' === $ext ) {
			if ( 'wOF2' !== $sig ) {
				return null;
			}
			$flavor = substr( $head, 4, 4 );
			$length = unpack( 'N', substr( $head, 8, 4 ) );
			if ( ! in_array( $flavor, array( "\x00\x01\x00\x00", 'OTTO', 'true', 'typ1' ), true ) || ! is_array( $length ) || (int) $length[1] !== $size ) {
				return null;
			}
			return 'woff2';
		}
		if ( 'woff' === $ext ) {
			if ( 'wOFF' !== $sig ) {
				return null;
			}
			$flavor = substr( $head, 4, 4 );
			$length = unpack( 'N', substr( $head, 8, 4 ) );
			if ( ! in_array( $flavor, array( "\x00\x01\x00\x00", 'OTTO', 'true', 'typ1' ), true ) || ! is_array( $length ) || (int) $length[1] !== $size ) {
				return null;
			}
			return 'woff';
		}
		if ( 'ttf' === $ext || 'otf' === $ext ) {
			$sfnt = array( "\x00\x01\x00\x00", 'OTTO', 'true', 'typ1' );
			if ( ! in_array( $sig, $sfnt, true ) ) {
				return null;
			}
			$tables = unpack( 'n', substr( $head, 4, 2 ) );
			if ( ! is_array( $tables ) || $tables[1] < 1 || $tables[1] > 512 || $size < ( 12 + $tables[1] * 16 ) ) {
				return null;
			}
			// Derive the CSS format from the real signature in case an OTF is saved as .ttf or vice versa.
			return 'OTTO' === $sig ? 'opentype' : 'truetype';
		}
		// All remaining valid extensions are EOT (checked against self::FORMATS above).
		if ( $size < 36 || strlen( $head ) < 36 || 'LP' !== substr( $head, 34, 2 ) ) {
			return null;
		}
		$eot_size = unpack( 'V', substr( $head, 0, 4 ) );
		if ( ! is_array( $eot_size ) || (int) $eot_size[1] !== $size ) {
			return null;
		}
		return 'embedded-opentype';
	}

	/** Guess font weight from filename when the uploader selects automatic detection. */
	public static function detect_weight( string $filename ): string {
		$name = strtolower( pathinfo( $filename, PATHINFO_FILENAME ) );
		if ( preg_match( '/(?:^|[\s_-])(?:vf|var|variable|wght)(?:$|[\s_-])/i', $name ) ) {
			return 'variable';
		}
		$map = array(
			'100' => '/(?:thin|hairline|(?<!\d)100(?!\d))/',
			'200' => '/(?:extra[\s_-]?light|ultra[\s_-]?light|(?<!\d)200(?!\d))/',
			'300' => '/(?:light|(?<!\d)300(?!\d))/',
			'600' => '/(?:semi[\s_-]?bold|demi[\s_-]?bold|(?<!\d)600(?!\d))/',
			'800' => '/(?:extra[\s_-]?bold|ultra[\s_-]?bold|(?<!\d)800(?!\d))/',
			'900' => '/(?:black|heavy|(?<!\d)900(?!\d))/',
			'700' => '/(?:bold|(?<!\d)700(?!\d))/',
			'500' => '/(?:medium|(?<!\d)500(?!\d))/',
			'400' => '/(?:regular|normal|book|(?<!\d)400(?!\d))/',
		);
		foreach ( $map as $weight => $pattern ) {
			if ( 1 === preg_match( $pattern, $name ) ) {
				return (string) $weight;
			}
		}
		return 'variable';
	}

	/** Guess font style from filename when the uploader selects automatic detection. */
	public static function detect_style( string $filename ): string {
		return 1 === preg_match( '/(?:italic|oblique)/i', pathinfo( $filename, PATHINFO_FILENAME ) ) ? 'italic' : 'normal';
	}

	/** Derive a readable display name from a font filename. */
	private static function default_name( string $filename ): string {
		$base = (string) preg_replace( '/\.[^.]+$/', '', wp_basename( $filename ) );
		$base = (string) preg_replace( '/[\s_-]+(?:regular|normal|book|bold|medium|light|thin|black|heavy|semibold|demibold|extrabold|ultrabold|extralight|ultralight|italic|oblique|vf|variable|wght|fd|web|webfont|[1-9]00)+$/i', '', $base );
		$base = trim( (string) preg_replace( '/[_-]+/', ' ', $base ) );
		return '' !== $base ? sanitize_text_field( $base ) : __( 'فونت سفارشی', 'jaamstore' );
	}

	/** Map PHP upload error codes to clear Persian messages. */
	public static function upload_error_message( int $code ): string {
		return match ( $code ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'حجم فایل فونت از حد مجاز سرور بیشتر است.', 'jaamstore' ),
			UPLOAD_ERR_PARTIAL => __( 'آپلود فایل ناقص انجام شد. دوباره تلاش کنید.', 'jaamstore' ),
			UPLOAD_ERR_NO_FILE => __( 'هیچ فایل فونتی انتخاب نشده است.', 'jaamstore' ),
			UPLOAD_ERR_NO_TMP_DIR => __( 'پوشهٔ موقت سرور برای آپلود در دسترس نیست.', 'jaamstore' ),
			UPLOAD_ERR_CANT_WRITE => __( 'ذخیرهٔ فایل فونت روی دیسک سرور ممکن نشد.', 'jaamstore' ),
			UPLOAD_ERR_EXTENSION => __( 'یک افزونهٔ سرور آپلود فایل فونت را متوقف کرد.', 'jaamstore' ),
			default => __( 'خطا در آپلود فایل فونت.', 'jaamstore' ),
		};
	}

	/**
	 * Handle a validated upload (or local sideload in automated tests).
	 *
	 * @param array<string,mixed> $file
	 * @return array{ok:bool,error?:string,status?:int,family_id?:string,face_id?:string,fonts?:list<array<string,mixed>>}
	 */
	public static function upload( array $file, string $name = '', string $family_id = '', string $weight = 'auto', string $style = 'auto', bool $sideload = false ): array {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error ) {
			return array(
				'ok'     => false,
				'status' => 400,
				'error'  => self::upload_error_message( $error ),
			);
		}
		$orig = (string) ( $file['name'] ?? '' );
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		$ext  = strtolower( pathinfo( $orig, PATHINFO_EXTENSION ) );
		if ( 'svg' === $ext ) {
			return array(
				'ok'     => false,
				'status' => 415,
				'error'  => __( 'آپلود فونت با فرمت SVG به‌دلیل مخاطرهٔ امنیتی مجاز نیست. از WOFF2، WOFF، TTF، OTF یا EOT استفاده کنید.', 'jaamstore' ),
			);
		}
		if ( ! isset( self::FORMATS[ $ext ] ) ) {
			return array(
				'ok'     => false,
				'status' => 415,
				'error'  => __( 'فرمت فایل مجاز نیست. فرمت‌های پشتیبانی‌شده: WOFF2، WOFF، TTF، OTF و EOT.', 'jaamstore' ),
			);
		}
		if ( ! $tmp || ! is_file( $tmp ) || ( ! $sideload && ! is_uploaded_file( $tmp ) ) ) {
			return array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'فایل آپلودشده معتبر نیست.', 'jaamstore' ),
			);
		}
		$size = filesize( $tmp );
		if ( false === $size || $size <= 0 ) {
			return array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'فایل فونت خالی است.', 'jaamstore' ),
			);
		}
		$max = self::max_bytes();
		if ( $size > $max ) {
			return array(
				'ok'     => false,
				'status' => 413,
				'error'  => sprintf(
					/* translators: %s: max upload size in megabytes */
					__( 'حداکثر حجم مجاز برای هر فایل فونت %s مگابایت است.', 'jaamstore' ),
					number_format_i18n( round( $max / 1048576, 1 ), 1 )
				),
			);
		}
		$format = self::inspect_file( $tmp, $ext );
		if ( null === $format ) {
			return array(
				'ok'     => false,
				'status' => 415,
				'error'  => __( 'محتوای فایل با فرمت فونت انتخاب‌شده مطابقت ندارد یا فایل خراب است.', 'jaamstore' ),
			);
		}
		$dir = self::dir( true );
		if ( ! $dir ) {
			return array(
				'ok'     => false,
				'status' => 500,
				'error'  => __( 'ایجاد پوشهٔ ذخیرهٔ فونت‌ها در uploads ناموفق بود.', 'jaamstore' ),
			);
		}
		$weight = in_array( $weight, self::WEIGHTS, true ) ? $weight : self::detect_weight( $orig );
		$style  = in_array( $style, self::STYLES, true ) ? $style : self::detect_style( $orig );
		$name   = trim( sanitize_text_field( $name ) );

		$moved = '';
		$lock  = self::acquire_lock();
		if ( ! $lock ) {
			return array(
				'ok'     => false,
				'status' => 409,
				'error'  => __( 'عملیات دیگری روی فونت‌ها در جریان است. لحظه‌ای بعد تلاش کنید.', 'jaamstore' ),
			);
		}
		try {
			self::flush_option_cache();
			$fonts = self::all();
			if ( '' !== $family_id ) {
				if ( ! isset( $fonts[ $family_id ] ) ) {
					return array(
						'ok'     => false,
						'status' => 404,
						'error'  => __( 'خانوادهٔ فونت انتخاب‌شده پیدا نشد.', 'jaamstore' ),
					);
				}
				$target_id = $family_id;
			} else {
				$target_id = 'cf_' . substr( bin2hex( random_bytes( 5 ) ), 0, 10 );
				if ( '' === $name ) {
					$name = self::default_name( $orig );
				}
			}
			$face_id      = 'f_' . substr( bin2hex( random_bytes( 5 ) ), 0, 10 );
			$filename     = sprintf(
				'%s-%s-%s-%s.%s',
				str_replace( '_', '-', $target_id ),
				$weight,
				$style,
				substr( bin2hex( random_bytes( 5 ) ), 0, 10 ),
				$ext
			);
			$file['name'] = $filename;
			$moved        = self::move_with_wp( $file, $ext, $format, $filename, $dir, $sideload );
			if ( '' === $moved || ! is_file( $moved ) ) {
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'ذخیرهٔ فایل فونت روی سرور انجام نشد. مجوز نوشتن پوشهٔ uploads را بررسی کنید.', 'jaamstore' ),
				);
			}
			$safe_orig = sanitize_file_name( $orig );
			$face      = array(
				'id'     => $face_id,
				'file'   => basename( $moved ),
				'orig'   => '' !== $safe_orig ? $safe_orig : basename( $moved ),
				'format' => $format,
				'ext'    => $ext,
				'weight' => $weight,
				'style'  => $style,
				'size'   => (int) $size,
			);
			if ( ! isset( $fonts[ $target_id ] ) ) {
				$fonts[ $target_id ] = array(
					'id'    => $target_id,
					'name'  => $name,
					'faces' => array( $face ),
				);
			} else {
				$fonts[ $target_id ]['faces'][] = $face;
			}
			if ( ! self::persist( $fonts ) ) {
				self::unlink_safe( basename( $moved ), $dir['path'] );
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'ثبت اطلاعات فونت در پایگاه داده ناموفق بود.', 'jaamstore' ),
				);
			}
			return array(
				'ok'        => true,
				'family_id' => $target_id,
				'face_id'   => $face_id,
				'fonts'     => self::admin_payload(),
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Rename an existing custom font family.
	 *
	 * @return array{ok:bool,error?:string,status?:int,fonts?:list<array<string,mixed>>}
	 */
	public static function rename_family( string $family_id, string $name ): array {
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name ) {
			return array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'نام فونت نمی‌تواند خالی باشد.', 'jaamstore' ),
			);
		}
		$lock = self::acquire_lock();
		if ( ! $lock ) {
			return array(
				'ok'     => false,
				'status' => 409,
				'error'  => __( 'عملیات دیگری روی فونت‌ها در جریان است.', 'jaamstore' ),
			);
		}
		try {
			self::flush_option_cache();
			$fonts = self::all();
			if ( ! isset( $fonts[ $family_id ] ) ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			$fonts[ $family_id ]['name'] = $name;
			if ( ! self::persist( $fonts ) ) {
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'ذخیرهٔ نام جدید فونت ناموفق بود.', 'jaamstore' ),
				);
			}
			return array(
				'ok'    => true,
				'fonts' => self::admin_payload(),
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Update the weight and style metadata of a single uploaded font face.
	 *
	 * @return array{ok:bool,error?:string,status?:int,fonts?:list<array<string,mixed>>}
	 */
	public static function update_face( string $family_id, string $face_id, string $weight, string $style ): array {
		if ( ! in_array( $weight, self::WEIGHTS, true ) || ! in_array( $style, self::STYLES, true ) ) {
			return array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'وزن یا سبک فونت نامعتبر است.', 'jaamstore' ),
			);
		}
		$lock = self::acquire_lock();
		if ( ! $lock ) {
			return array(
				'ok'     => false,
				'status' => 409,
				'error'  => __( 'عملیات دیگری روی فونت‌ها در جریان است.', 'jaamstore' ),
			);
		}
		try {
			self::flush_option_cache();
			$fonts = self::all();
			if ( ! isset( $fonts[ $family_id ] ) ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			$found = false;
			foreach ( $fonts[ $family_id ]['faces'] as $i => $face ) {
				if ( $face['id'] === $face_id ) {
					$fonts[ $family_id ]['faces'][ $i ]['weight'] = $weight;
					$fonts[ $family_id ]['faces'][ $i ]['style']  = $style;
					$found                                        = true;
					break;
				}
			}
			if ( ! $found ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فایل فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			if ( ! self::persist( $fonts ) ) {
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'ذخیرهٔ تنظیمات فایل فونت ناموفق بود.', 'jaamstore' ),
				);
			}
			return array(
				'ok'    => true,
				'fonts' => self::admin_payload(),
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Delete a single uploaded font face (and the family if it was the last face).
	 *
	 * @return array{ok:bool,error?:string,status?:int,removed_family?:bool,fonts?:list<array<string,mixed>>}
	 */
	public static function delete_face( string $family_id, string $face_id ): array {
		$lock = self::acquire_lock();
		if ( ! $lock ) {
			return array(
				'ok'     => false,
				'status' => 409,
				'error'  => __( 'عملیات دیگری روی فونت‌ها در جریان است.', 'jaamstore' ),
			);
		}
		try {
			self::flush_option_cache();
			$fonts = self::all();
			if ( ! isset( $fonts[ $family_id ] ) ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			$remaining = array();
			$deleted   = null;
			foreach ( $fonts[ $family_id ]['faces'] as $face ) {
				if ( $face['id'] === $face_id ) {
					$deleted = $face;
				} else {
					$remaining[] = $face;
				}
			}
			if ( null === $deleted ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فایل فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			$removed_family = empty( $remaining );
			if ( $removed_family ) {
				unset( $fonts[ $family_id ] );
			} else {
				$fonts[ $family_id ]['faces'] = $remaining;
			}
			if ( ! self::persist( $fonts ) ) {
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'حذف اطلاعات فایل فونت ناموفق بود.', 'jaamstore' ),
				);
			}
			$dir = self::dir( false );
			if ( $dir ) {
				self::unlink_safe( $deleted['file'], $dir['path'] );
			}
			return array(
				'ok'             => true,
				'removed_family' => $removed_family,
				'fonts'          => self::admin_payload(),
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Delete an entire custom font family and all of its stored files.
	 *
	 * @return array{ok:bool,error?:string,status?:int,fonts?:list<array<string,mixed>>}
	 */
	public static function delete_family( string $family_id ): array {
		$lock = self::acquire_lock();
		if ( ! $lock ) {
			return array(
				'ok'     => false,
				'status' => 409,
				'error'  => __( 'عملیات دیگری روی فونت‌ها در جریان است.', 'jaamstore' ),
			);
		}
		try {
			self::flush_option_cache();
			$fonts = self::all();
			if ( ! isset( $fonts[ $family_id ] ) ) {
				return array(
					'ok'     => false,
					'status' => 404,
					'error'  => __( 'فونت مورد نظر پیدا نشد.', 'jaamstore' ),
				);
			}
			$files = array_column( $fonts[ $family_id ]['faces'], 'file' );
			unset( $fonts[ $family_id ] );
			if ( ! self::persist( $fonts ) ) {
				return array(
					'ok'     => false,
					'status' => 500,
					'error'  => __( 'حذف اطلاعات فونت ناموفق بود.', 'jaamstore' ),
				);
			}
			$dir = self::dir( false );
			if ( $dir ) {
				foreach ( $files as $file ) {
					self::unlink_safe( $file, $dir['path'] );
				}
			}
			return array(
				'ok'    => true,
				'fonts' => self::admin_payload(),
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Use WordPress's upload API with narrowly scoped temporary filters.
	 *
	 * @param array<string,mixed> $file
	 * @param array{path:string,url:string} $dir
	 */
	private static function move_with_wp( array $file, string $ext, string $format, string $filename, array $dir, bool $sideload ): string {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$mime         = self::FORMATS[ $ext ]['mime'];
		$dir_filter   = static fn( array $uploads ): array => array(
			'path'    => $dir['path'],
			'url'     => $dir['url'],
			'subdir'  => '/' . self::DIR,
			'basedir' => $uploads['basedir'],
			'baseurl' => $uploads['baseurl'],
			'error'   => false,
		);
		$mimes_filter = static fn(): array => array( $ext => $mime );
		$check_filter = static function ( array $checked, string $path, string $name ) use ( $ext, $mime ): array {
			if ( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) === $ext && null !== self::inspect_file( $path, $ext ) ) {
				return array(
					'ext'             => $ext,
					'type'            => $mime,
					'proper_filename' => $checked['proper_filename'] ?? false,
				);
			}
			return $checked;
		};
		$overrides    = array(
			'test_form'                => false,
			'mimes'                    => array( $ext => $mime ),
			'unique_filename_callback' => static fn(): string => $filename,
		);
		add_filter( 'upload_dir', $dir_filter, 999 );
		add_filter( 'upload_mimes', $mimes_filter, 999 );
		add_filter( 'wp_check_filetype_and_ext', $check_filter, 999, 3 );
		try {
			$result = $sideload ? wp_handle_sideload( $file, $overrides ) : wp_handle_upload( $file, $overrides );
		} finally {
			remove_filter( 'upload_dir', $dir_filter, 999 );
			remove_filter( 'upload_mimes', $mimes_filter, 999 );
			remove_filter( 'wp_check_filetype_and_ext', $check_filter, 999 );
		}
		if ( ! empty( $result['error'] ) || empty( $result['file'] ) ) {
			return '';
		}
		return (string) $result['file'];
	}

	/** Remove a stored font file only when it resolves inside the dedicated fonts directory. */
	private static function unlink_safe( string $filename, string $dir_path ): void {
		$base_dir = realpath( $dir_path );
		$target   = realpath( trailingslashit( $dir_path ) . basename( $filename ) );
		if ( false === $base_dir || false === $target || ! is_file( $target ) ) {
			return;
		}
		$prefix = rtrim( $base_dir, '/\\' ) . DIRECTORY_SEPARATOR;
		if ( str_starts_with( $target, $prefix ) ) {
			wp_delete_file( $target );
		}
	}

	/**
	 * @param array<string,mixed> $fonts
	 */
	private static function persist( array $fonts ): bool {
		if ( empty( $fonts ) ) {
			if ( false === get_option( self::OPTION, false ) ) {
				return true;
			}
			$deleted = delete_option( self::OPTION );
			self::flush_option_cache();
			return $deleted;
		}
		update_option( self::OPTION, $fonts, false );
		self::flush_option_cache();
		$stored = get_option( self::OPTION );
		return is_array( $stored ) && count( $stored ) === count( $fonts ) && array() === array_diff_key( $fonts, $stored );
	}

	private static function flush_option_cache(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}

	private static function acquire_lock(): string {
		global $wpdb;
		$owner = time() . ':' . wp_generate_uuid4();
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value < %s",
				self::LOCK,
				(string) ( time() - 60 ),
			)
		);
		$locked = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
				self::LOCK,
				$owner,
			)
		);
		return 1 === $locked ? $owner : '';
	}

	private static function release_lock( string $owner ): void {
		global $wpdb;
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => self::LOCK,
				'option_value' => $owner,
			)
		);
	}
}
