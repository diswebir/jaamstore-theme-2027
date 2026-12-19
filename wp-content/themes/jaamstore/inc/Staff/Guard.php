<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** Synchronous preflight for privileged writes. No passwords or tokens in messages. */
final class Guard {
	private static string $approved_login = '';

	public static function register(): void {
		add_filter(
			'wp_pre_insert_user_data',
			static function ( $data, $update, $id, $input ) {
				$before = $update ? get_userdata( (int) $id ) : false;
				$role   = $input['role'] ?? get_option( 'default_role' );
				if ( ! $update && self::privileged( array( $role => true ) ) ) {
					self::require_notice( 'ایجاد حساب مدیریتی: ' . $data['user_login'] . ' | ' . $role );
					self::$approved_login = $data['user_login'];
				}
				if ( $before && self::privileged( $before->caps ) && isset( $data['user_pass'] ) && $data['user_pass'] !== $before->user_pass ) {
					self::require_notice( 'تغییر رمز حساب مدیریتی #' . $id );
				}
				return $data;
			},
			PHP_INT_MAX,
			4
		);
		add_action(
			'password_reset',
			static function ( $user ) {
				if ( self::privileged( $user->caps ) ) {
					self::require_notice( 'بازنشانی رمز حساب مدیریتی #' . $user->ID );
				}
			},
			1
		);
		foreach ( array( 'add_user_metadata', 'update_user_metadata' ) as $hook ) {
			add_filter(
				$hook,
				static function ( $check, $id, $key, $value ) use ( $hook ) {
					global $wpdb;
					if ( null !== $check || $key !== $wpdb->prefix . 'capabilities' || ! is_array( $value ) || ! self::privileged( $value ) ) {
						return $check;
					}
					// WordPress delegates first-time updates to add_metadata; guard the actual insert once.
					if ( 'update_user_metadata' === $hook && ! metadata_exists( 'user', $id, $key ) ) {
						return $check;
					}
					$user = get_userdata( $id );
					if ( $user && '' !== self::$approved_login && $user->user_login === self::$approved_login ) {
						self::$approved_login = '';
						return $check;
					}
					$old   = get_user_meta( $id, $key, true );
					$added = array_diff_key( array_filter( $value ), is_array( $old ) ? array_filter( $old ) : array() );
					if ( self::privileged( $added ) ) {
						self::require_notice( 'افزودن دسترسی مدیریتی به حساب #' . $id . ' | ' . implode( ', ', array_keys( $added ) ) );
					}
					return $check;
				},
				PHP_INT_MAX,
				4
			);
		}
	}

	/** @param array<array-key,mixed> $caps */
	private static function privileged( array $caps ): bool {
		foreach ( array_keys( array_filter( $caps ) ) as $name ) {
			if ( in_array( $name, array( 'administrator', 'shop_manager', 'manage_options', 'manage_woocommerce', 'promote_users', 'edit_users', 'install_plugins' ), true ) ) {
				return true;
			}
			$role = get_role( (string) $name );
			if ( $role && ( $role->has_cap( 'manage_options' ) || $role->has_cap( 'manage_woocommerce' ) || $role->has_cap( 'promote_users' ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function require_notice( string $event ): void {
		Approval::check( $event );
		$ids = Bale::settings()['ids'];
		if ( ! $ids || ! Bale::token() || ( defined( 'JAAM_BALE_RECOVERY' ) && true === constant( 'JAAM_BALE_RECOVERY' ) ) ) {
			return;
		}
		$user = wp_get_current_user();
		$text = "هشدار امنیتی • درخواست پیش از اعمال تغییر\n" . $event . "\nدرخواست‌کننده: " . ( $user->ID ? $user->user_login . ' #' . $user->ID : 'بدون نشست' ) . "\n" . wp_date( 'Y-m-d H:i:s' );
		$ok   = true;
		foreach ( $ids as $id ) {
			if ( ! Bale::send( $id, $text ) ) {
				$ok = false;
			}
		}
		Audit::log( $ok ? 'هشدار ارسال شد' : 'تغییر مسدود شد', 'security', 0, $event );
		if ( ! $ok ) {
			wp_die( esc_html__( 'تغییر متوقف شد؛ ارسال هشدار به همه مدیران قبلی بله تأیید نشد.', 'jaamstore' ), '', array( 'response' => 503 ) );
		}
	}
}
