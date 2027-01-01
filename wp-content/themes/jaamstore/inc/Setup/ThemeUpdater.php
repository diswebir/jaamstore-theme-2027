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
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}
		if ( self::is_constant_disabled() || ! self::settings()['enabled'] ) {
			unset( $transient->response[ self::SLUG ], $transient->no_update[ self::SLUG ] );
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
		if ( self::compare_semver( $release['version'], $current ) > 0 ) {
			$transient->response[ self::SLUG ] = $item;
			unset( $transient->no_update[ self::SLUG ] );
		} else {
			unset( $transient->response[ self::SLUG ] );
			$item['package']                    = '';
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
		$version = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0' );
		$headers = array(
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
		$response  = self::github_get( $endpoint, $headers );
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
	 * Download our release archive and verify its SHA-256 digest (fail-closed when enforced).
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
		if ( ! self::is_allowed_url( $package ) ) {
			return new \WP_Error(
				'jaam_disallowed_package',
				__( 'نشانی بستهٔ به‌روزرسانی خارج از دامنه‌های مجاز گیت‌هاب است؛ نصب متوقف شد.', 'jaamstore' )
			);
		}
		$enforce_sha = self::settings()['verify_sha256'];
		$release     = self::latest();
		if ( $enforce_sha ) {
			if ( null === $release || $package !== $release['package'] ) {
				$release = self::latest( true );
			}
			if ( null === $release ) {
				return new \WP_Error(
					'jaam_release_unavailable',
					__( 'امکان تأیید اطلاعات انتشار از گیت‌هاب وجود ندارد؛ برای امنیت بیشتر نصب متوقف شد. دوباره بررسی کنید.', 'jaamstore' )
				);
			}
			if ( $package !== $release['package'] ) {
				return new \WP_Error(
					'jaam_stale_package',
					__( 'بستهٔ انتخاب‌شده با آخرین انتشار گیت‌هاب تطابق ندارد؛ لطفاً صفحهٔ به‌روزرسانی را دوباره بررسی کنید.', 'jaamstore' )
				);
			}
		}
		$tmp_file = self::download_asset( $package );
		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}
		if ( ! $enforce_sha ) {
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
	 * Refresh caches after either a single-theme or bulk theme upgrade.
	 *
	 * @param \WP_Upgrader        $upgrader Active upgrader instance.
	 * @param array<string,mixed> $options  Upgrade options from WordPress core.
	 */
	public static function after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		unset( $upgrader );
		if ( ( $options['type'] ?? '' ) !== 'theme' ) {
			return;
		}
		$single = ( $options['theme'] ?? '' ) === self::SLUG;
		$themes = $options['themes'] ?? array();
		$bulk   = is_array( $themes ) && in_array( self::SLUG, $themes, true );
		if ( $single || $bulk ) {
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
		if ( self::is_constant_disabled() ) {
			self::redirect_panel( $return_page, 'disabled' );
		}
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
		if ( $check_now && $settings['enabled'] ) {
			$release = self::latest( true );
			$current = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '' );
			if ( null === $release ) {
				$notice = 'failed';
			} elseif ( '' !== $current && self::compare_semver( $release['version'], $current ) > 0 ) {
				$notice = 'available';
			} else {
				$notice = 'up_to_date';
			}
		} elseif ( $check_now ) {
			$notice = 'disabled';
		}

		// Clear stale theme entries before core's pre_set_site_transient_update_themes runs once.
		$updates = get_site_transient( 'update_themes' );
		if ( is_object( $updates ) ) {
			if ( isset( $updates->response ) && is_array( $updates->response ) ) {
				unset( $updates->response[ self::SLUG ] );
			}
			if ( isset( $updates->no_update ) && is_array( $updates->no_update ) ) {
				unset( $updates->no_update[ self::SLUG ] );
			}
			set_site_transient( 'update_themes', $updates );
		}
		self::redirect_panel( $return_page, $notice );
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
		$has_update  = ! $locked && $settings['enabled'] && null !== $release && self::compare_semver( $release['version'], $current ) > 0;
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
						if ( $locked || ! $settings['enabled'] ) {
							esc_html_e( 'غیرفعال', 'jaamstore' );
						} elseif ( null !== $release ) {
							echo esc_html( $release['version'] . ( $release['prerelease'] ? ' (pre)' : '' ) );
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
					<strong dir="ltr"><?php echo $checked_at > 0 ? esc_html( \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d H:i', $checked_at ) ) : esc_html__( '—', 'jaamstore' ); ?></strong>
				</article>
				<article>
					<span><?php esc_html_e( 'سهمیه API گیت‌هاب', 'jaamstore' ); ?></span>
					<strong><?php echo $has_token ? esc_html__( 'با توکن (wp-config)', 'jaamstore' ) : esc_html__( 'مخزن عمومی', 'jaamstore' ); ?></strong>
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

				<div class="j-update-toggles">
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
				</div>
				<div class="j-fields">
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
	 * Compare two SemVer 2.0.0 version strings accurately (including arbitrary prerelease tags).
	 */
	public static function compare_semver( string $left, string $right ): int {
		$parse = static function ( string $version ): ?array {
			if ( 1 !== preg_match( self::SEMVER_ANY, trim( $version ), $m ) ) {
				return null;
			}
			$parts = explode( '-', $m[1], 2 );
			$core  = array_map( 'intval', explode( '.', $parts[0] ) );
			$pre   = isset( $parts[1] ) ? explode( '.', $parts[1] ) : array();
			return array( $core, $pre );
		};
		$a     = $parse( $left );
		$b     = $parse( $right );
		if ( null === $a || null === $b ) {
			return version_compare( $left, $right );
		}
		for ( $i = 0; $i < 3; $i++ ) {
			if ( $a[0][ $i ] !== $b[0][ $i ] ) {
				return $a[0][ $i ] <=> $b[0][ $i ];
			}
		}
		if ( ! $a[1] && ! $b[1] ) {
			return 0;
		}
		if ( ! $a[1] ) {
			return 1;
		}
		if ( ! $b[1] ) {
			return -1;
		}
		$max = max( count( $a[1] ), count( $b[1] ) );
		for ( $i = 0; $i < $max; $i++ ) {
			if ( ! isset( $a[1][ $i ] ) ) {
				return -1;
			}
			if ( ! isset( $b[1][ $i ] ) ) {
				return 1;
			}
			$x     = $a[1][ $i ];
			$y     = $b[1][ $i ];
			$x_num = ctype_digit( $x );
			$y_num = ctype_digit( $y );
			if ( $x_num && $y_num ) {
				if ( (int) $x !== (int) $y ) {
					return (int) $x <=> (int) $y;
				}
			} elseif ( $x_num !== $y_num ) {
				return $x_num ? -1 : 1;
			} else {
				$cmp = strcmp( $x, $y );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
			}
		}
		return 0;
	}

	/**
	 * Perform an HTTPS GET restricted strictly to GitHub hosts across redirects,
	 * stripping Authorization headers before leaving api.github.com.
	 *
	 * @param array<string,string> $headers Request headers.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function github_get( string $url, array $headers ): array|\WP_Error {
		$current = $url;
		for ( $hop = 0; $hop <= 3; $hop++ ) {
			if ( ! self::is_allowed_url( $current ) ) {
				return new \WP_Error( 'jaam_disallowed_host', __( 'نشانی مقصد خارج از دامنه‌های مجاز گیت‌هاب است.', 'jaamstore' ) );
			}
			$host            = wp_parse_url( $current, PHP_URL_HOST );
			$request_headers = $headers;
			if ( ! is_string( $host ) || 'api.github.com' !== strtolower( $host ) ) {
				unset( $request_headers['Authorization'] );
			}
			$response = wp_remote_get(
				$current,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'sslverify'   => true,
					'headers'     => $request_headers,
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$status = wp_remote_retrieve_response_code( $response );
			if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				return $response;
			}
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( ! is_string( $location ) || '' === $location ) {
				return $response;
			}
			if ( str_starts_with( $location, '/' ) ) {
				$base     = wp_parse_url( $current );
				$scheme   = is_array( $base ) && isset( $base['scheme'] ) ? (string) $base['scheme'] : 'https';
				$host_val = is_array( $base ) && isset( $base['host'] ) ? (string) $base['host'] : '';
				$location = '' !== $host_val ? $scheme . '://' . $host_val . $location : $location;
			}
			$current = $location;
		}
		return new \WP_Error( 'jaam_too_many_redirects', __( 'تعداد تغییر مسیرهای گیت‌هاب بیش از حد مجاز است.', 'jaamstore' ) );
	}

	/**
	 * Parse and validate a GitHub Releases HTTP response.
	 *
	 * @param array<string,mixed>|\WP_Error $response  Return value from github_get().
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
			if ( null === $best || self::compare_semver( $candidate['version'], $best['version'] ) > 0 ) {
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

	/** Download a release ZIP, using authenticated asset API headers when JAAM_GITHUB_TOKEN is set. */
	private static function download_asset( string $package ): string|\WP_Error {
		$token = defined( 'JAAM_GITHUB_TOKEN' ) && is_string( constant( 'JAAM_GITHUB_TOKEN' ) ) ? trim( (string) constant( 'JAAM_GITHUB_TOKEN' ) ) : '';
		$host  = wp_parse_url( $package, PHP_URL_HOST );
		if ( '' === $token || ! is_string( $host ) || 'api.github.com' !== strtolower( $host ) ) {
			return download_url( $package, 300 );
		}
		$response = self::github_get(
			$package,
			array(
				'Accept'        => 'application/octet-stream',
				'Authorization' => 'Bearer ' . $token,
				'User-Agent'    => 'JaamStore-WordPress-Updater/' . self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'jaam_download_failed', __( 'دانلود بستهٔ به‌روزرسانی از گیت‌هاب ناموفق بود.', 'jaamstore' ) );
		}
		$tmp = wp_tempnam( $package );
		if ( ! is_string( $tmp ) || '' === $tmp ) {
			return new \WP_Error( 'jaam_tmp_failed', __( 'ایجاد فایل موقت برای دانلود به‌روزرسانی ناموفق بود.', 'jaamstore' ) );
		}
		if ( false === file_put_contents( $tmp, wp_remote_retrieve_body( $response ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing temp download file for WP upgrader.
			wp_delete_file( $tmp );
			return new \WP_Error( 'jaam_tmp_write_failed', __( 'ذخیره فایل موقت به‌روزرسانی ناموفق بود.', 'jaamstore' ) );
		}
		return $tmp;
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
		$version  = self::theme_header( wp_get_theme( self::SLUG ), 'Version', '0' );
		$response = self::github_get(
			$url,
			array(
				'User-Agent' => 'JaamStore-WordPress-Updater/' . $version,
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

	/** Redirect back to the allowed theme settings page on the Tools tab. */
	private static function redirect_panel( string $page, string $notice ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'               => $page,
					'jaam_update_notice' => $notice,
				),
				admin_url( 'admin.php' )
			) . '#tools'
		);
		exit;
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
