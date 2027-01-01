<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

/** Store, sanitize, re-encode, and serve private bank transfer receipts securely. */
final class Receipts {

	/** @var array<string,string> */
	private const ALLOWED_MIMES = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
	);

	/** Register authenticated receipt streaming endpoint (never exposed to nopriv). */
	public static function register(): void {
		add_action( 'wp_ajax_jaam_wallet_receipt', array( self::class, 'serve' ) );
	}

	/** Absolute path to the private wallet receipts directory. */
	public static function dir(): string {
		$upload = wp_upload_dir();
		return untrailingslashit( (string) $upload['basedir'] ) . '/jaam-private/wallet';
	}

	/** Ensure the private storage directory and protective Apache/index files exist. */
	public static function ensure_dir(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$parent   = dirname( $dir );
		$htaccess = "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
		foreach ( array( $parent, $dir ) as $folder ) {
			if ( ! is_dir( $folder ) || ! is_writable( $folder ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Pre-check before writing hardening files.
				continue;
			}
			$ht = $folder . '/.htaccess';
			if ( ! is_file( $ht ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Hardening guard file inside private uploads dir.
				file_put_contents( $ht, $htaccess );
			}
			$idx = $folder . '/index.php';
			if ( ! is_file( $idx ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Hardening guard file inside private uploads dir.
				file_put_contents( $idx, "<?php\n// Silence is golden.\n" );
			}
		}
		return is_dir( $dir );
	}

	/**
	 * Validate, strip EXIF/polyglot payloads via re-encoding, and save a receipt image privately.
	 *
	 * @param array<string,mixed> $file Entry from $_FILES.
	 * @return array{file:string,sha256:string,mime:string,size:int}|\WP_Error
	 */
	public static function store( array $file, bool $allow_local = false ): array|\WP_Error {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error ) {
			return new \WP_Error( 'jaam_wallet_receipt_upload', __( 'لطفاً تصویر رسید واریز را به‌درستی انتخاب کنید.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$tmp  = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		$name = is_string( $file['name'] ?? null ) ? sanitize_file_name( $file['name'] ) : '';
		$size = (int) ( $file['size'] ?? 0 );
		if ( '' === $tmp || ! is_file( $tmp ) || ( ! $allow_local && ! is_uploaded_file( $tmp ) ) ) {
			return new \WP_Error( 'jaam_wallet_receipt_invalid', __( 'فایل رسید نامعتبر است.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$max_bytes = Wallet::max_receipt_mb() * 1024 * 1024;
		$real_size = (int) filesize( $tmp );
		if ( $size <= 0 || $real_size <= 0 || $real_size > $max_bytes ) {
			return new \WP_Error(
				'jaam_wallet_receipt_size',
				/* translators: %d: max megabytes */
				sprintf( __( 'حجم تصویر رسید باید کمتر از %d مگابایت باشد.', 'jaamstore' ), Wallet::max_receipt_mb() ),
				array( 'status' => 400 )
			);
		}
		$check = wp_check_filetype_and_ext( $tmp, $name, self::ALLOWED_MIMES );
		$ext   = is_string( $check['ext'] ) ? strtolower( $check['ext'] ) : '';
		$mime  = is_string( $check['type'] ) ? strtolower( $check['type'] ) : '';
		if ( '' === $ext || '' === $mime || ! isset( self::ALLOWED_MIMES[ $ext ] ) || self::ALLOWED_MIMES[ $ext ] !== $mime ) {
			return new \WP_Error( 'jaam_wallet_receipt_type', __( 'فقط تصاویر JPG، PNG یا WEBP مجاز هستند.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Non-image probes must fail closed.
		if ( ! is_array( $info ) ) {
			return new \WP_Error( 'jaam_wallet_receipt_corrupt', __( 'فایل ارسال‌شده یک تصویر معتبر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$width      = (int) $info[0];
		$height     = (int) $info[1];
		$image_type = (int) $info[2];
		$allowed_id = array(
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_PNG  => 'png',
			IMAGETYPE_WEBP => 'webp',
		);
		if ( ! isset( $allowed_id[ $image_type ] ) || $width < 20 || $height < 20 || $width > 8000 || $height > 8000 || ( $width * $height ) > 16000000 ) {
			return new \WP_Error( 'jaam_wallet_receipt_dims', __( 'ابعاد یا نوع تصویر رسید معتبر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		$canon_ext  = $allowed_id[ $image_type ];
		$canon_mime = self::ALLOWED_MIMES[ $canon_ext ];
		if ( ! self::ensure_dir() ) {
			return new \WP_Error( 'jaam_wallet_receipt_dir', __( 'خطا در آماده‌سازی فضای ذخیره امن رسیدها.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$filename = bin2hex( random_bytes( 16 ) ) . '.' . $canon_ext;
		$dest     = self::dir() . '/' . $filename;
		$editor   = wp_get_image_editor( $tmp, array( 'mime_type' => $canon_mime ) );
		if ( is_wp_error( $editor ) ) {
			return new \WP_Error( 'jaam_wallet_receipt_editor', __( 'پردازش تصویر رسید امکان‌پذیر نیست.', 'jaamstore' ), array( 'status' => 400 ) );
		}
		if ( $width > 2000 || $height > 2000 ) {
			$editor->resize( 2000, 2000, false );
		}
		$saved      = $editor->save( $dest, $canon_mime );
		$final_path = ( ! is_wp_error( $saved ) && is_string( $saved['path'] ?? null ) && '' !== $saved['path'] ) ? $saved['path'] : $dest;
		if ( is_wp_error( $saved ) || ! is_file( $final_path ) ) {
			if ( is_file( $dest ) ) {
				wp_delete_file( $dest );
			}
			if ( $final_path !== $dest && is_file( $final_path ) ) {
				wp_delete_file( $final_path );
			}
			return new \WP_Error( 'jaam_wallet_receipt_save', __( 'ذخیره تصویر رسید ناموفق بود.', 'jaamstore' ), array( 'status' => 500 ) );
		}
		$final_name = basename( $final_path );
		$sha256     = (string) hash_file( 'sha256', $final_path );
		return array(
			'file'   => $final_name,
			'sha256' => $sha256,
			'mime'   => $canon_mime,
			'size'   => (int) filesize( $final_path ),
		);
	}

	/** Safely delete a stored receipt file inside the private directory. */
	public static function delete( string $filename ): void {
		$base = basename( trim( $filename ) );
		if ( '' === $base || 1 !== preg_match( '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $base ) ) {
			return;
		}
		$path = self::dir() . '/' . $base;
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/** Build an authenticated nonce-signed URL for viewing a receipt. */
	public static function url( int $transfer_id ): string {
		return add_query_arg(
			array(
				'action'   => 'jaam_wallet_receipt',
				'id'       => $transfer_id,
				'_wpnonce' => wp_create_nonce( 'jaam_wallet_receipt_' . $transfer_id ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/** Stream a receipt image only to its owner or a user with jaam_wallet_review capability. */
	public static function serve(): void {
		if ( ! is_user_logged_in() ) {
			status_header( 401 );
			exit;
		}
		$transfer_id = absint( wp_unslash( $_GET['id'] ?? 0 ) );
		$nonce       = is_string( $_GET['_wpnonce'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( $transfer_id <= 0 || ! wp_verify_nonce( $nonce, 'jaam_wallet_receipt_' . $transfer_id ) ) {
			status_header( 403 );
			exit;
		}
		$transfer = Transfers::find( $transfer_id );
		if ( null === $transfer ) {
			status_header( 404 );
			exit;
		}
		$uid = get_current_user_id();
		if ( ! current_user_can( Schema::CAP_REVIEW ) && (int) $transfer['user_id'] !== $uid ) {
			status_header( 403 );
			exit;
		}
		$base = basename( (string) $transfer['receipt_file'] );
		if ( 1 !== preg_match( '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $base ) ) {
			status_header( 404 );
			exit;
		}
		$path = self::dir() . '/' . $base;
		if ( ! is_file( $path ) ) {
			status_header( 404 );
			exit;
		}
		$ext  = strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) );
		$mime = self::ALLOWED_MIMES[ $ext ] ?? 'application/octet-stream';
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox" );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: inline; filename="receipt-' . $transfer_id . '.' . $ext . '"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming authenticated private image bytes.
		readfile( $path );
		exit;
	}
}
