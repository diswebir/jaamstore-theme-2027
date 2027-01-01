<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** Enforce policy at capability and write boundaries shared by REST, AJAX and admin. */
final class Owner {
	public static function register(): void {
		add_action( 'admin_post_jaam_revoke', array( self::class, 'revoke' ) );
		foreach ( array( 'set_user_role', 'add_user_role', 'remove_user_role' ) as $hook ) {
			add_action(
				$hook,
				static function ( $id, $role, $previous = array() ) use ( $hook ) {
					Audit::log( 'تاریخچه نقش', 'security', (int) $id, $hook . ' ' . implode( ',', $previous ) . ' → ' . $role );
				},
				10,
				3
			);
		}
		if ( ! Approval::owner() ) {
			return;
		}
		add_filter(
			'rest_pre_dispatch',
			static function ( $result, $server, $request ) {
				if ( ! Approval::allowed() && preg_match( '~^/wc/v[1-9][0-9]*/(?:payment_gateways|settings/payment)(?:/|$)~', $request->get_route() ) ) {
					return new \WP_Error( 'jaam_owner_only', __( 'دسترسی ویژه مالک', 'jaamstore' ), array( 'status' => 403 ) );
				}
				return $result;
			},
			10,
			3
		);
		foreach ( array( 'woocommerce_toggle_gateway_enabled', 'woocommerce_gateway_ordering', 'destroy_sessions' ) as $ajax ) {
			add_action(
				'wp_ajax_' . $ajax,
				static function () {
					if ( ! Approval::allowed() ) {
						Approval::stop();
					}
				},
				-100
			);
		}
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user, $args ) {
				$owner = Approval::owner();
				if ( (int) ( $args[0] ?? 0 ) === $owner && ( in_array( $cap, array( 'delete_user', 'remove_user', 'promote_user' ), true ) || ( 'edit_user' === $cap && $user !== $owner ) ) ) {
					return array( 'do_not_allow' );
				}
				if ( $owner !== $user && in_array( $cap, array( 'edit_plugins', 'edit_themes', 'install_plugins', 'upload_plugins', 'delete_plugins', 'install_themes', 'switch_themes', 'delete_themes', 'update_themes', 'update_plugins', 'activate_plugins', 'activate_plugin', 'deactivate_plugin', 'deactivate_plugins', 'update_core' ), true ) ) {
					return array( 'do_not_allow' );
				}
				return $caps;
			},
			PHP_INT_MAX,
			4
		);
		foreach ( array( 'delete_user', 'wpmu_delete_user' ) as $action ) {
			add_action(
				$action,
				static function ( $id ) {
					if ( Approval::owner() === (int) $id ) {
						Approval::stop();
					}
				},
				1
			);
		}
		foreach ( array( 'add_user_metadata', 'update_user_metadata', 'delete_user_metadata' ) as $hook ) {
			add_filter(
				$hook,
				static function ( $check, $id, $key, $value ) use ( $hook ) {
					global $wpdb;
					if ( Approval::owner() === (int) $id && $key === $wpdb->prefix . 'capabilities' && ( 'delete_user_metadata' === $hook || ! is_array( $value ) || empty( $value['administrator'] ) || ( Approval::owner() !== get_current_user_id() && get_user_meta( $id, $key, true ) !== $value ) ) ) {
						Approval::stop();
					}
					return $check;
				},
				1,
				4
			);
		}
		add_filter(
			'wp_pre_insert_user_data',
			static function ( $data, $update, $id ) {
				if ( $update && Approval::owner() === (int) $id && Approval::owner() !== get_current_user_id() ) {
					Approval::stop();
				}
				return $data;
			},
			1,
			3
		);
		add_filter(
			'upgrader_package_options',
			static function ( $options ) {
				$extra = $options['hook_extra'] ?? array();
				if ( 'plugin' === ( $extra['type'] ?? '' ) && 'install' === ( $extra['action'] ?? '' ) ) {
					$package = $options['package'] ?? '';
					if ( ! is_string( $package ) || '' === $package ) {
						Approval::stop();
					}
					$remote  = preg_match( '~^https?://~i', $package );
					$binding = $remote ? $package : ( ! wp_is_stream( $package ) && is_file( $package ) ? hash_file( 'sha256', $package ) : false );
					if ( ! $binding ) {
						Approval::stop();
					}
					$name = $remote ? wp_parse_url( $package, PHP_URL_HOST ) . '/' . basename( (string) wp_parse_url( $package, PHP_URL_PATH ) ) : 'ZIP ' . substr( $binding, 0, 12 );
					Approval::check( 'نصب افزونه: ' . $name, $binding );
				}
				return $options;
			},
			PHP_INT_MAX
		);
		$deleting = array();
		foreach ( array( 'pre_uninstall_plugin', 'delete_plugin' ) as $hook ) {
			add_action(
				$hook,
				static function ( $plugin ) use ( &$deleting ) {
					if ( ! isset( $deleting[ $plugin ] ) ) {
						Approval::check( 'حذف افزونه: ' . $plugin );
						$deleting[ $plugin ] = true;
					}
				},
				1
			);
		}
		foreach ( array( 'add_option', 'delete_option', 'update_option' ) as $hook ) {
			add_action(
				$hook,
				static function ( $name ) {
					if ( in_array( $name, array( 'jaam_staff_settings', 'jaam_bale_secret' ), true ) && ! Approval::allowed() ) {
						Approval::stop();
					}
				},
				1
			);
		}
		$adding = false;
		add_action(
			'add_option',
			static function ( $key, $value ) use ( &$adding ) {
				if ( $adding || ! self::financial( (string) $key ) || Approval::allowed() ) {
					return;
				}
				global $wpdb;
				$wpdb->delete( $wpdb->options, array( 'option_name' => (string) $key ) );
				wp_cache_delete( (string) $key, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				Approval::check( 'افزودن تنظیمات مالی: ' . $key, serialize( $value ) );
				$adding = true;
				try {
					add_option( (string) $key, $value );
				} finally {
					$adding = false;
				}
			},
			1,
			2
		);
		add_action(
			'delete_option',
			static function ( $key ) {
				if ( self::financial( $key ) ) {
					Approval::check( 'حذف تنظیمات مالی: ' . $key );
				}
			},
			1
		);
		add_filter(
			'pre_update_option',
			static function ( $value, $key, $old ) {
				if ( $value !== $old && self::financial( $key ) ) {
					Approval::check( 'تغییر تنظیمات مالی: ' . $key, serialize( array( $old, $value ) ) );
				}
				return $value;
			},
			PHP_INT_MAX,
			3
		);
	}
	private static function financial( string $key ): bool {
		return in_array( $key, array( 'woocommerce_bacs_accounts', 'woocommerce_gateway_order', 'woocommerce_default_gateway', 'woocommerce_currency' ), true ) || (bool) preg_match( '/^woocommerce_(?:bacs|cod|cheque|paypal|stripe.*|.*gateway.*|.*payment.*|.*pay.*|.*zarin.*)_settings$/iD', $key ) || in_array( $key, (array) apply_filters( 'jaam_protected_payment_options', array() ), true );
	}

	public static function revoke(): void {
		if ( ! Approval::allowed() ) {
			Approval::stop();
		}
		$id = absint( $_POST['staff_user'] ?? 0 );
		check_admin_referer( 'jaam_revoke_' . $id );
		if ( ! $id || ! current_user_can( 'edit_user', $id ) ) {
			Approval::stop();
		}
		$manager = \WP_Session_Tokens::get_instance( $id );
		if ( get_current_user_id() === $id ) {
			$manager->destroy_others( wp_get_session_token() );
		} else {
			$manager->destroy_all();
		}
		Audit::log( 'خاتمه نشست‌ها', 'security', $id );
		wp_safe_redirect( admin_url( 'admin.php?page=jaam-staff&sessions=' . $id ) );
		exit;
	}

	public static function sessions(): void {
		$id = absint( filter_input( INPUT_GET, 'sessions', FILTER_VALIDATE_INT ) );
		?>
		<details class="card" <?php echo $id ? 'open' : ''; ?>><summary>امنیت مالک و نشست‌های فعال</summary>
		<p>شناسه مالک: <?php echo (int) Approval::owner(); ?> • برای فعال‌سازی تأیید دستی، JAAM_OWNER_ID و JAAM_OWNER_CHAT را همراه با توکن ربات اختصاصی بدون وب‌هوک در wp-config.php تعریف کنید.</p>
		<form method="get"><input type="hidden" name="page" value="jaam-staff"><input name="sessions" type="number" min="1" required placeholder="شناسه کاربر"><button class="button">بررسی نشست‌ها</button></form>
		<?php if ( $id && get_userdata( $id ) && current_user_can( 'edit_user', $id ) ) : ?>
		<h3><?php echo esc_html( get_the_author_meta( 'display_name', $id ) ); ?></h3>
			<?php foreach ( \WP_Session_Tokens::get_instance( $id )->get_all() as $session ) : ?>
		<p><?php echo esc_html( \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d H:i', (int) ( $session['login'] ?? 0 ) ) . ' | ' . ( $session['ua'] ?? '' ) . ' | انقضا: ' . \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d H:i', (int) $session['expiration'] ) ); ?></p>
		<?php endforeach; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'jaam_revoke_' . $id ); ?><input type="hidden" name="action" value="jaam_revoke"><input type="hidden" name="staff_user" value="<?php echo (int) $id; ?>"><button class="button">خاتمه همه نشست‌های این کاربر به‌جز نشست جاری شما</button></form>
		<?php endif; ?></details>
		<?php
	}
}
