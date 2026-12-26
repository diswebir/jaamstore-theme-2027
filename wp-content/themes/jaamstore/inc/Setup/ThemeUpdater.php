<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Check GitHub Releases and wire native WordPress theme updates with SHA-256 verification. */
final class ThemeUpdater {

	public const OPTIONS_KEY = 'jaam_updater_settings';

	private const SLUG          = 'jaamstore';
	private const REPOSITORY    = 'diswebir/jaamstore-theme-2027';
	private const CACHE_KEY     = 'jaam_theme_release_v1';
	private const ERROR_TTL     = 15 * MINUTE_IN_SECONDS;
	private const SEMVER_STABLE = '/^v?((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*))$/D';
	private const SEMVER_ANY    = '/^v?((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?)$/D';
	private const ALLOWED_HOSTS = array(
		'github.com',
		'api.github.com',
		'objects.githubusercontent.com',
		'release-assets.githubusercontent.com',
	);

	/** Register WordPress update, upgrader, and settings-panel hooks. */
	public static function register(): void {
		add_action( 'admin_post_jaam_updater_save', array( self::class, 'save_settings' ) );
		if ( self::is_constant_disabled() ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_themes', array( self::class, 'inject_update' ) );
		add_filter( 'upgrader_pre_download', array( self::class, 'verify_download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( self::class, 'normalize_source' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( self::class, 'after_upgrade' ), 10, 2 );
		add_action( 'load-update-core.php', array( self::class, 'maybe_force_refresh' ) );
		add_action( 'load-themes.php', array( self::class, 'maybe_force_refresh' ) );
	}

	/**
	 * Read validated updater settings stored separately from portable JSON exports.
	 *
	 * @return array{enabled:bool,channel:string,interval:int,verify_sha256:bool}
	 */
	public static function settings(): array {
		$raw      = get_site_option( self::OPTIONS_KEY, array() );
		$saved    = is_array( $raw ) ? $raw : array();
		$channel  = isset( $saved['channel'] ) && in_array( $saved['channel'], array( 'stable', 'prerelease' ), true )
			? (string) $saved['channel']
			: 'stable';
		$interval = isset( $saved['interval'] ) && in_array( (int) $saved['interval'], array( 6, 12, 24 ), true )
			? (int) $saved['interval']
			: 6;
		return array(
			'enabled'       => array_key_exists( 'enabled', $saved ) ? (bool) $saved['enabled'] : true,
			'channel'       => $channel,
			'interval'      => $interval,
			'verify_sha256' => array_key_exists( 'verify_sha256', $saved ) ? (bool) $saved['verify_sha256'] : true,
		);
	}

	/** Clear the cached release metadata. */
	public static function clear_cache(): void {
		delete_site_transient( self::CACHE_KEY );
	}

	/** Honour WordPress's manual "Check Again" button on update screens. */
	public static function maybe_force_refresh(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Matches core update-core.php force-check query flag.
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_themes' ) ) {
			self::clear_cache();
		}
	}

	/**
	 * Inject a newer GitHub Release into WordPress's theme update transient.
	 *
	 * @param mixed $transient Update transient object from WordPress core.
	 * @return mixed
	 */
	public static function inject_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( self::is_constant_disabled() || ! self::settings()['enabled'] ) {
			if ( isset( $transient->response ) && is_array( $transient->response ) ) {
				unset( $transient->response[ self::SLUG ] );
			}
			return $transient;
		}
		$checked = isset( $transient->checked ) && is_array( $transient->checked ) ? $transient->checked : array();
		$theme   = wp_get_theme( self::SLUG );
		$current = isset( $checked[ self::SLUG ] ) && is_string( $checked[ self::SLUG ] )
			? $checked[ self::SLUG ]
			: self::theme_header( $theme, 'Version', '' );
		if ( '' === $current ) {
			return $transient;
		}
		$release = self::latest();
		if ( null === $release ) {
			return $transient;
		}
		$item = array(
			'theme'        => self::SLUG,
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires'     => self::theme_header( $theme, 'RequiresWP', '6.6' ),
			'requires_php' => self::theme_header( $theme, 'RequiresPHP', '8.2' ),
		);
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}
		if ( version_compare( $release['version'], $current, '>' ) ) {
			$transient->response[ self::SLUG ] = $item;
			unset( $transient->no_update[ self::SLUG ] );
		} else {
			unset( $transient->response[ self::SLUG ] );
			$item['package']                      = '';
			$transient->no_update[ self::SLUG ] = $item;
		}
		return $transient;
	}

	/**
	 * Fetch and cache the latest matching GitHub Release metadata.
	 *
	 * @return array{version:string,url:string,package:string,checksum:string,prerelease:bool,checked_at:int}|null
	 */
	public static function latest( bool $force = false ): ?array {
		$settings = self::settings();
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return self::is_release_shape( $cached ) ? $cached : null;
			}
		}
		$version         = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0' );
		$headers         = array(
			'Accept'               => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'User-Agent'           => 'JaamStore-WordPress-Updater/' . $version,
		);
		if ( defined( 'JAAM_GITHUB_TOKEN' ) ) {
			$token = constant( 'JAAM_GITHUB_TOKEN' );
			if ( is_string( $token ) && '' !== $token ) {
				$headers['Authorization'] = 'Bearer ' . $token;
			}
		}
		$allow_pre = 'prerelease' === $settings['channel'];
		$endpoint  = $allow_pre
			? 'https://api.github.com/repos/' . self::REPOSITORY . '/releases?per_page=10'
			: 'https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest';
		$response  = wp_remote_get(
			$endpoint,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => true,
				'headers'     => $headers,
			)
		);
		$release   = self::parse_response( $response, $allow_pre );
		if ( null === $release ) {
			set_site_transient(
				self::CACHE_KEY,
				array(
					'status'     => 'error',
					'checked_at' => time(),
				),
				self::ERROR_TTL
			);
			return null;
		}
		set_site_transient( self::CACHE_KEY, $release, $settings['interval'] * HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * Download our release archive and verify its SHA-256 digest when enabled or published.
	 *
	 * @param bool|string|\WP_Error $reply    Existing short-circuit result.
	 * @param string                $package  Package URL requested by the upgrader.
	 * @param \WP_Upgrader          $upgrader Active upgrader instance.
	 * @param array<string,mixed>   $extra    Hook extra context passed by core.
	 * @return bool|string|\WP_Error
	 */
	public static function verify_download( mixed $reply, string $package, \WP_Upgrader $upgrader, array $extra = array() ): mixed {
		unset( $upgrader );
		if ( false !== $reply || ( $extra['theme'] ?? '' ) !== self::SLUG ) {
			return $reply;
		}
		$release = self::latest();
		if ( null === $release || $package !== $release['package'] || ! self::is_allowed_url( $package ) ) {
			return $reply;
		}
		$tmp_file = download_url( $package, 300 );
		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}
		if ( ! self::settings()['verify_sha256'] ) {
			return $tmp_file;
		}
		if ( '' === $release['checksum'] ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'jaam_checksum_missing',
				__( 'فایل کنترل اصالت (SHA-256) برای این انتشار یافت نشد؛ نصب متوقف شد.', 'jaamstore' )
			);
		}
		$expected = self::fetch_checksum( $release['checksum'] );
		if ( null === $expected ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'jaam_checksum_unavailable',
				__( 'دریافت فایل کنترل اصالت (SHA-256) از گیت‌هاب ناموفق بود؛ به‌روزرسانی متوقف شد.', 'jaamstore' )
			);
		}
		$actual = hash_file( 'sha256', $tmp_file );
		if ( ! is_string( $actual ) || ! hash_equals( $expected, strtolower( $actual ) ) ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'jaam_checksum_mismatch',
				__( 'بررسی اصالت فایل به‌روزرسانی (SHA-256) ناموفق بود؛ نصب متوقف شد.', 'jaamstore' )
			);
		}
		return $tmp_file;
	}

	/**
	 * Ensure extracted theme packages always install under the jaamstore directory.
	 *
	 * @param string|\WP_Error    $source        Extracted folder path.
	 * @param string              $remote_source Parent extraction folder path.
	 * @param \WP_Upgrader        $upgrader      Active upgrader instance.
	 * @param array<string,mixed> $extra         Hook extra context passed by core.
	 * @return string|\WP_Error
	 */
	public static function normalize_source( mixed $source, string $remote_source, \WP_Upgrader $upgrader, array $extra = array() ): mixed {
		unset( $upgrader );
		if ( is_wp_error( $source ) || ( $extra['theme'] ?? '' ) !== self::SLUG ) {
			return $source;
		}
		$trimmed = untrailingslashit( $source );
		if ( basename( $trimmed ) === self::SLUG ) {
			return $source;
		}
		$style = $trimmed . '/style.css';
		if ( ! is_file( $style ) ) {
			return new \WP_Error(
				'jaam_invalid_package',
				__( 'بستهٔ به‌روزرسانی شامل فایل style.css قالب نیست.', 'jaamstore' )
			);
		}
		$headers = get_file_data( $style, array( 'text_domain' => 'Text Domain' ) );
		if ( ( $headers['text_domain'] ?? '' ) !== self::SLUG ) {
			return new \WP_Error(
				'jaam_invalid_package',
				__( 'بستهٔ به‌روزرسانی متعلق به قالب جم استور نیست.', 'jaamstore' )
			);
		}
		global $wp_filesystem;
		$target = trailingslashit( untrailingslashit( $remote_source ) ) . self::SLUG;
		if ( ! $wp_filesystem || ! $wp_filesystem->move( $trimmed, $target, true ) ) {
			return new \WP_Error(
				'jaam_rename_failed',
				__( 'آماده‌سازی پوشهٔ قالب برای نصب به‌روزرسانی ناموفق بود.', 'jaamstore' )
			);
		}
		return trailingslashit( $target );
	}

	/**
	 * Refresh caches after the theme is upgraded.
	 *
	 * @param \WP_Upgrader        $upgrader Active upgrader instance.
	 * @param array<string,mixed> $options  Upgrade options from WordPress core.
	 */
	public static function after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		unset( $upgrader );
		if ( ( $options['type'] ?? '' ) !== 'theme' ) {
			return;
		}
		$themes = $options['themes'] ?? array();
		if ( is_array( $themes ) && in_array( self::SLUG, $themes, true ) ) {
			self::clear_cache();
			wp_clean_themes_cache();
		}
	}

	/** Handle settings save and manual "Check now" submissions from the theme panel. */
	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_themes' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز', 'jaamstore' ) );
		}
		check_admin_referer( 'jaam_updater_save' );
		$raw_return  = sanitize_key( wp_unslash( $_POST['return_page'] ?? 'jaamstore' ) );
		$return_page = in_array( $raw_return, array( 'jaamstore', 'jaamstore-studio' ), true ) ? $raw_return : 'jaamstore';
		$raw_channel = sanitize_key( wp_unslash( $_POST['channel'] ?? 'stable' ) );
		$raw_hours   = absint( wp_unslash( $_POST['interval'] ?? 6 ) );
		$settings    = array(
			'enabled'       => isset( $_POST['enabled'] ),
			'channel'       => in_array( $raw_channel, array( 'stable', 'prerelease' ), true ) ? $raw_channel : 'stable',
			'interval'      => in_array( $raw_hours, array( 6, 12, 24 ), true ) ? $raw_hours : 6,
			'verify_sha256' => isset( $_POST['verify_sha256'] ),
		);
		update_site_option( self::OPTIONS_KEY, $settings );

		// Sync with WordPress core's native theme auto-update toggle.
		$auto_themes = get_site_option( 'auto_update_themes', array() );
		$auto_list   = is_array( $auto_themes ) ? array_filter( $auto_themes, 'is_string' ) : array();
		$want_auto   = isset( $_POST['auto_update'] );
		$auto_list   = array_values( array_diff( $auto_list, array( self::SLUG ) ) );
		if ( $want_auto ) {
			$auto_list[] = self::SLUG;
		}
		update_site_option( 'auto_update_themes', $auto_list );

		self::clear_cache();
		$notice    = 'saved';
		$check_now = '1' === sanitize_key( wp_unslash( $_POST['check_now'] ?? '' ) );
		if ( $check_now && ! self::is_constant_disabled() && $settings['enabled'] ) {
			$release = self::latest( true );
			$current = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '' );
			$updates = get_site_transient( 'update_themes' );
			if ( is_object( $updates ) ) {
				set_site_transient( 'update_themes', self::inject_update( $updates ) );
			}
			if ( null === $release ) {
				$notice = 'failed';
			} elseif ( '' !== $current && version_compare( $release['version'], $current, '>' ) ) {
				$notice = 'available';
			} else {
				$notice = 'up_to_date';
			}
		} elseif ( $check_now ) {
			$notice = 'disabled';
		} else {
			$updates = get_site_transient( 'update_themes' );
			if ( is_object( $updates ) ) {
				set_site_transient( 'update_themes', self::inject_update( $updates ) );
			}
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'               => $return_page,
					'jaam_update_notice' => $notice,
				),
				admin_url( 'admin.php' )
			) . '#tools'
		);
		exit;
	}

	/** Render inline-update status and configuration inside the Tools tab. */
	public static function settings_panel( bool $studio ): void {
		$settings    = self::settings();
		$locked      = self::is_constant_disabled();
		$has_token   = defined( 'JAAM_GITHUB_TOKEN' ) && is_string( constant( 'JAAM_GITHUB_TOKEN' ) ) && '' !== constant( 'JAAM_GITHUB_TOKEN' );
		$current     = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0.0.0' );
		$cached      = get_site_transient( self::CACHE_KEY );
		$release     = is_array( $cached ) && self::is_release_shape( $cached ) ? $cached : null;
		$checked_at  = is_array( $cached ) && isset( $cached['checked_at'] ) && is_int( $cached['checked_at'] ) ? $cached['checked_at'] : 0;
		$has_error   = is_array( $cached ) && ( $cached['status'] ?? '' ) === 'error';
		$has_update  = null !== $release && version_compare( $release['version'], $current, '>' );
		$auto_themes = get_site_option( 'auto_update_themes', array() );
		$auto_on     = is_array( $auto_themes ) && in_array( self::SLUG, $auto_themes, true );
		$return_page = $studio ? 'jaamstore-studio' : 'jaamstore';

		$alerts = array(
			'saved'      => array( 'is-ok', __( 'تنظیمات به‌روزرسانی ذخیره شد.', 'jaamstore' ) ),
			'up_to_date' => array( 'is-ok', __( 'قالب جم استور روی آخرین نسخه قرار دارد.', 'jaamstore' ) ),
			'available'  => array( 'is-update', __( 'نسخهٔ جدید قالب شناسایی شد! می‌توانید از صفحهٔ به‌روزرسانی‌های وردپرس آن را نصب کنید.', 'jaamstore' ) ),
			'failed'     => array( 'is-error', __( 'برقراری ارتباط با GitHub Releases ناموفق بود. اتصال اینترنت سرور یا محدودیت درخواست گیت‌هاب را بررسی کنید.', 'jaamstore' ) ),
			'disabled'   => array( 'is-error', __( 'بررسی به‌روزرسانی غیرفعال است.', 'jaamstore' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status flag after redirect.
		$notice_key = isset( $_GET['jaam_update_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_update_notice'] ) ) : '';
		?>
		<div class="j-update-panel">
			<h3><?php esc_html_e( 'به‌روزرسانی خودکار از GitHub Releases (اینلاین آپدیت)', 'jaamstore' ); ?></h3>
			<p class="j-context-note"><?php esc_html_e( 'با انتشار هر نسخهٔ جدید در گیت‌هاب، اعلان به‌روزرسانی به‌صورت خودکار در «پیشخوان ← به‌روزرسانی‌ها» و «نمایش ← پوسته‌ها» نمایش داده می‌شود. این تنظیمات مستقل از فایل پشتیبان JSON ذخیره می‌شوند.', 'jaamstore' ); ?></p>

			<?php if ( isset( $alerts[ $notice_key ] ) ) : ?>
				<div class="j-update-notice <?php echo esc_attr( $alerts[ $notice_key ][0] ); ?>" role="status"><?php echo esc_html( $alerts[ $notice_key ][1] ); ?></div>
			<?php endif; ?>

			<?php if ( $locked ) : ?>
				<div class="j-update-notice is-error" role="status"><?php esc_html_e( 'بررسی به‌روزرسانی با ثابت JAAM_DISABLE_AUTO_UPDATE در wp-config.php غیرفعال شده است.', 'jaamstore' ); ?></div>
			<?php endif; ?>

			<div class="j-update-summary">
				<article>
					<span><?php esc_html_e( 'نسخهٔ فعلی نصب‌شده', 'jaamstore' ); ?></span>
					<strong dir="ltr"><?php echo esc_html( $current ); ?></strong>
				</article>
				<article>
					<span><?php esc_html_e( 'آخرین نسخهٔ گیت‌هاب', 'jaamstore' ); ?></span>
					<strong dir="ltr" class="<?php echo $has_update ? 'is-update' : ( $has_error ? 'is-error' : '' ); ?>">
						<?php
						if ( null !== $release ) {
							echo esc_html( $release['version'] );
						} elseif ( $has_error ) {
							esc_html_e( 'خطا در بررسی', 'jaamstore' );
						} else {
							esc_html_e( 'بررسی نشده', 'jaamstore' );
						}
						?>
					</strong>
				</article>
				<article>
					<span><?php esc_html_e( 'آخرین بررسی', 'jaamstore' ); ?></span>
					<strong dir="ltr"><?php echo $checked_at > 0 ? esc_html( wp_date( 'Y-m-d H:i', $checked_at ) ) : esc_html__( '—', 'jaamstore' ); ?></strong>
				</article>
				<article>
					<span><?php esc_html_e( 'توکن گیت‌هاب (اختیاری)', 'jaamstore' ); ?></span>
					<strong><?php echo $has_token ? esc_html__( 'تنظیم‌شده در wp-config', 'jaamstore' ) : esc_html__( 'مخزن عمومی', 'jaamstore' ); ?></strong>
				</article>
			</div>

			<?php if ( $has_update && null !== $release ) : ?>
				<div class="j-update-actions">
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'update-core.php' ) ); ?>"><?php esc_html_e( 'رفتن به صفحهٔ به‌روزرسانی وردپرس', 'jaamstore' ); ?> ←</a>
					<a class="button" href="<?php echo esc_url( $release['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'مشاهده جزئیات انتشار', 'jaamstore' ); ?> ↗</a>
				</div>
			<?php endif; ?>

			<form class="j-update-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jaam_updater_save' ); ?>
				<input type="hidden" name="action" value="jaam_updater_save">
				<input type="hidden" name="return_page" value="<?php echo esc_attr( $return_page ); ?>">

				<div class="j-fields">
					<div class="j-field j-toggle">
						<strong><?php esc_html_e( 'فعال‌سازی بررسی به‌روزرسانی از گیت‌هاب', 'jaamstore' ); ?></strong>
						<input type="checkbox" name="enabled" value="1" aria-label="<?php esc_attr_e( 'فعال‌سازی بررسی به‌روزرسانی از گیت‌هاب', 'jaamstore' ); ?>" <?php checked( $settings['enabled'] ); ?> <?php disabled( $locked ); ?>>
					</div>
					<div class="j-field j-toggle">
						<strong><?php esc_html_e( 'تأیید اجباری اصالت فایل با SHA-256', 'jaamstore' ); ?></strong>
						<input type="checkbox" name="verify_sha256" value="1" aria-label="<?php esc_attr_e( 'تأیید اجباری اصالت فایل با SHA-256', 'jaamstore' ); ?>" <?php checked( $settings['verify_sha256'] ); ?> <?php disabled( $locked ); ?>>
					</div>
					<div class="j-field j-toggle">
						<strong><?php esc_html_e( 'به‌روزرسانی خودکار قالب توسط وردپرس', 'jaamstore' ); ?></strong>
						<input type="checkbox" name="auto_update" value="1" aria-label="<?php esc_attr_e( 'به‌روزرسانی خودکار قالب توسط وردپرس', 'jaamstore' ); ?>" <?php checked( $auto_on ); ?> <?php disabled( $locked ); ?>>
					</div>
					<div class="j-field">
						<strong><?php esc_html_e( 'کانال انتشار', 'jaamstore' ); ?></strong>
						<select name="channel" aria-label="<?php esc_attr_e( 'کانال انتشار', 'jaamstore' ); ?>" <?php disabled( $locked ); ?>>
							<option value="stable" <?php selected( $settings['channel'], 'stable' ); ?>><?php esc_html_e( 'فقط نسخه‌های پایدار (پیشنهادی)', 'jaamstore' ); ?></option>
							<option value="prerelease" <?php selected( $settings['channel'], 'prerelease' ); ?>><?php esc_html_e( 'شامل نسخه‌های آزمایشی (beta / rc)', 'jaamstore' ); ?></option>
						</select>
					</div>
					<div class="j-field">
						<strong><?php esc_html_e( 'فاصلهٔ بررسی خودکار', 'jaamstore' ); ?></strong>
						<select name="interval" aria-label="<?php esc_attr_e( 'فاصلهٔ بررسی خودکار', 'jaamstore' ); ?>" <?php disabled( $locked ); ?>>
							<option value="6" <?php selected( $settings['interval'], 6 ); ?>><?php esc_html_e( 'هر ۶ ساعت', 'jaamstore' ); ?></option>
							<option value="12" <?php selected( $settings['interval'], 12 ); ?>><?php esc_html_e( 'هر ۱۲ ساعت', 'jaamstore' ); ?></option>
							<option value="24" <?php selected( $settings['interval'], 24 ); ?>><?php esc_html_e( 'هر ۲۴ ساعت', 'jaamstore' ); ?></option>
						</select>
					</div>
				</div>

				<div class="j-update-actions">
					<button type="submit" class="button button-primary" <?php disabled( $locked ); ?>><?php esc_html_e( 'ذخیره تنظیمات به‌روزرسانی', 'jaamstore' ); ?></button>
					<button type="submit" name="check_now" value="1" class="button" <?php disabled( $locked ); ?>><?php esc_html_e( 'ذخیره و بررسی اکنون', 'jaamstore' ); ?></button>
					<a class="button" href="<?php echo esc_url( admin_url( 'themes.php' ) ); ?>"><?php esc_html_e( 'پوسته‌های وردپرس', 'jaamstore' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Parse and validate a GitHub Releases HTTP response.
	 *
	 * @param array<string,mixed>|\WP_Error $response  Return value from wp_remote_get().
	 * @param bool                          $allow_pre Whether prerelease tags are accepted.
	 * @return array{version:string,url:string,package:string,checksum:string,prerelease:bool,checked_at:int}|null
	 */
	private static function parse_response( array|\WP_Error $response, bool $allow_pre ): ?array {
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		if ( ! $allow_pre ) {
			return self::parse_release_item( $data, false );
		}
		if ( ! array_is_list( $data ) ) {
			return null;
		}
		$best = null;
		foreach ( $data as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$candidate = self::parse_release_item( $item, true );
			if ( null === $candidate ) {
				continue;
			}
			if ( null === $best || version_compare( $candidate['version'], $best['version'], '>' ) ) {
				$best = $candidate;
			}
		}
		return $best;
	}

	/**
	 * Validate one GitHub release JSON object.
	 *
	 * @param array<array-key,mixed> $data      Decoded release record.
	 * @param bool                   $allow_pre Whether prereleases are accepted.
	 * @return array{version:string,url:string,package:string,checksum:string,prerelease:bool,checked_at:int}|null
	 */
	private static function parse_release_item( array $data, bool $allow_pre ): ?array {
		if ( ! empty( $data['draft'] ) || ( ! $allow_pre && ! empty( $data['prerelease'] ) ) ) {
			return null;
		}
		$tag     = isset( $data['tag_name'] ) && is_string( $data['tag_name'] ) ? trim( $data['tag_name'] ) : '';
		$pattern = $allow_pre ? self::SEMVER_ANY : self::SEMVER_STABLE;
		if ( 1 !== preg_match( $pattern, $tag, $matches ) ) {
			return null;
		}
		$version = $matches[1];
		$assets  = isset( $data['assets'] ) && is_array( $data['assets'] ) ? $data['assets'] : array();
		$package = self::find_asset_url(
			$assets,
			array( self::SLUG . '-' . $version . '.zip', self::SLUG . '.zip' )
		);
		if ( '' === $package ) {
			return null;
		}
		$checksum = self::find_asset_url(
			$assets,
			array( self::SLUG . '-' . $version . '.zip.sha256', self::SLUG . '.zip.sha256' )
		);
		$html_url = isset( $data['html_url'] ) && is_string( $data['html_url'] ) ? $data['html_url'] : '';
		if ( ! self::is_allowed_url( $html_url ) ) {
			$html_url = 'https://github.com/' . self::REPOSITORY . '/releases/tag/v' . $version;
		}
		return array(
			'version'    => $version,
			'url'        => $html_url,
			'package'    => $package,
			'checksum'   => $checksum,
			'prerelease' => ! empty( $data['prerelease'] ),
			'checked_at' => time(),
		);
	}

	/**
	 * Find the first matching HTTPS GitHub asset URL by priority order.
	 *
	 * @param array<array-key,mixed> $assets Asset records from GitHub Releases API.
	 * @param list<string>           $names  Accepted filenames in priority order.
	 */
	private static function find_asset_url( array $assets, array $names ): string {
		foreach ( $names as $wanted ) {
			foreach ( $assets as $asset ) {
				if ( ! is_array( $asset ) ) {
					continue;
				}
				$name = isset( $asset['name'] ) && is_string( $asset['name'] ) ? $asset['name'] : '';
				$url  = isset( $asset['browser_download_url'] ) && is_string( $asset['browser_download_url'] ) ? $asset['browser_download_url'] : '';
				if ( $name === $wanted && self::is_allowed_url( $url ) ) {
					return $url;
				}
			}
		}
		return '';
	}

	/** Download and parse a published SHA-256 checksum file. */
	private static function fetch_checksum( string $url ): ?string {
		if ( ! self::is_allowed_url( $url ) ) {
			return null;
		}
		$version  = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0' );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => true,
				'headers'     => array(
					'User-Agent' => 'JaamStore-WordPress-Updater/' . $version,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = trim( wp_remote_retrieve_body( $response ) );
		if ( 1 !== preg_match( '/^([a-f0-9]{64})(?:\s|$)/i', $body, $matches ) ) {
			return null;
		}
		return strtolower( $matches[1] );
	}

	/** Read a scalar theme header safely. */
	private static function theme_header( \WP_Theme $theme, string $header, string $fallback ): string {
		$value = $theme->get( $header );
		return is_string( $value ) && '' !== $value ? $value : $fallback;
	}

	/** Check whether the wp-config kill switch is enabled. */
	private static function is_constant_disabled(): bool {
		return defined( 'JAAM_DISABLE_AUTO_UPDATE' ) && (bool) constant( 'JAAM_DISABLE_AUTO_UPDATE' );
	}

	/** Restrict release metadata and downloads to HTTPS GitHub origins. */
	private static function is_allowed_url( string $url ): bool {
		if ( '' === $url || esc_url_raw( $url, array( 'https' ) ) !== $url ) {
			return false;
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $scheme ) && 'https' === strtolower( $scheme )
			&& is_string( $host ) && in_array( strtolower( $host ), self::ALLOWED_HOSTS, true );
	}

	/** @param array<array-key,mixed> $value */
	private static function is_release_shape( array $value ): bool {
		return isset( $value['version'], $value['url'], $value['package'], $value['checksum'], $value['prerelease'], $value['checked_at'] )
			&& is_string( $value['version'] )
			&& is_string( $value['url'] )
			&& is_string( $value['package'] )
			&& is_string( $value['checksum'] )
			&& is_bool( $value['prerelease'] )
			&& is_int( $value['checked_at'] );
	}
}
