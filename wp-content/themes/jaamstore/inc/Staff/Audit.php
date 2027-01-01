<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** Event journal. Store object identifiers and allowlisted changes, never request bodies. */
final class Audit {
	public static function register(): void {
		add_action( 'init', array( self::class, 'install' ), 1 );
		add_action( 'admin_menu', array( Panel::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( Panel::class, 'assets' ) );
		add_action( 'admin_post_jaam_staff', array( Panel::class, 'save' ) );
		Bale::register();
		Owner::register();
		Guard::register();
		add_action(
			'wp_login',
			static function ( $login, $user ) {
				self::log( 'ورود', 'user', $user->ID, '', $user );
			},
			10,
			2
		);
		add_action(
			'wp_logout',
			static function ( $id ) {
				self::log( 'خروج', 'user', $id, '', get_userdata( $id ) ? get_userdata( $id ) : null );
			}
		);
		add_action(
			'current_screen',
			static function ( $screen ) {
				if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_products' ) && ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'edit_posts' ) ) {
					return;
				}
				self::log( 'بازدید مدیریت', 'screen', 0, $screen->id );
			}
		);
		add_action(
			'edit_form_after_title',
			static function ( $post ) {
				if ( 'auto-draft' !== $post->post_status ) {
					self::log( 'باز کردن ویرایشگر', $post->post_type, $post->ID );
				}
			}
		);
		add_action(
			'woocommerce_admin_order_data_after_order_details',
			static function ( $order ) {
				self::log( 'مشاهده جزئیات', 'shop_order', $order->get_id() );
			}
		);
		add_action(
			'wp_after_insert_post',
			static function ( $id, $post, $update, $before ) {
				if ( in_array( $post->post_type, array( 'revision', 'shop_order', 'shop_order_refund' ), true ) || 'auto-draft' === $post->post_status || wp_is_post_autosave( $id ) ) {
					return;
				}
				$fields = array();
				foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_parent', 'post_author' ) as $key ) {
					if ( $before && $before->$key !== $post->$key ) {
						$fields[] = 'post_status' === $key ? $before->$key . ' → ' . $post->$key : $key;
					}
				}
				self::log( $update ? 'ذخیره' : 'ایجاد', $post->post_type, $id, implode( '، ', $fields ) );
			},
			10,
			4
		);
		add_action(
			'before_delete_post',
			static function ( $id, $post ) {
				self::log( 'حذف دائمی', $post->post_type, $id );
			},
			10,
			2
		);
		foreach ( array( 'product', 'order' ) as $kind ) {
			add_action(
				'woocommerce_before_' . $kind . '_object_save',
				static function ( $entity ) use ( $kind ) {
					if ( ! $entity->get_id() || ! $entity->get_changes() ) {
						return;
					}
					$fields = array();
					$old    = $entity->get_data();
					foreach ( $entity->get_changes() as $key => $value ) {
						$fields[] = in_array( $key, array( 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'status', 'total' ), true ) && is_scalar( $value ) ? $key . ': ' . ( $old[ $key ] ?? '' ) . ' → ' . $value : $key;
					}
					$type = 'order' === $kind ? 'shop_order' : ( $entity->is_type( 'variation' ) ? 'product_variation' : 'product' );
					self::log( 'درخواست تغییر', $type, $entity->get_id(), implode( '، ', $fields ) );
				}
			);
		}
		foreach ( array(
			'new_order'      => 'ثبت سفارش',
			'update_order'   => 'ذخیره سفارش',
			'delete_order'   => 'حذف سفارش',
			'trash_order'    => 'انتقال به زباله‌دان',
			'untrash_order'  => 'بازیابی سفارش',
			'order_refunded' => 'بازپرداخت',
		) as $hook => $label ) {
			add_action(
				'woocommerce_' . $hook,
				static function ( $id ) use ( $label ) {
					self::log( $label, 'shop_order', (int) $id );
				}
			);
		}
		add_action(
			'woocommerce_order_status_changed',
			static function ( $id, $from, $to ) {
				self::log( 'تغییر وضعیت', 'shop_order', $id, $from . ' → ' . $to );
			},
			10,
			3
		);
		foreach ( array(
			'profile_update'   => 'ویرایش کاربر',
			'user_register'    => 'ایجاد کاربر',
			'delete_user'      => 'حذف کاربر',
			'set_user_role'    => 'تغییر نقش',
			'add_user_role'    => 'افزودن نقش',
			'remove_user_role' => 'حذف نقش',
		) as $hook => $label ) {
			add_action(
				$hook,
				static function ( $id ) use ( $label ) {
					self::log( $label, 'user', $id );
				}
			);
		}
		foreach ( array(
			'created_term' => 'ایجاد مقدار',
			'edited_term'  => 'ویرایش مقدار',
			'delete_term'  => 'حذف مقدار',
		) as $hook => $label ) {
			add_action(
				$hook,
				static function ( $id, $tt, $tax ) use ( $label ) {
					self::log( $label, 'term', $id, $tax );
				},
				10,
				3
			);
		}
		foreach ( array(
			'activated_plugin'   => 'فعال‌سازی افزونه',
			'deactivated_plugin' => 'غیرفعال‌سازی افزونه',
		) as $hook => $label ) {
			add_action(
				$hook,
				static function ( $file ) use ( $label ) {
					self::log( $label, 'plugin', 0, $file );
				}
			);
		}
		add_action(
			'updated_option',
			static function ( $key ) {
				if (
					in_array(
						$key,
						array(
							'jaamstore_options',
							'jaam_sms_settings',
							'jaam_sms_secret',
							'jaam_staff_settings',
							'jaam_bale_secret',
							'jaam_wallet_secret',
							'blogname',
							'home',
							'siteurl',
							'users_can_register',
							'default_role',
							'permalink_structure',
							'admin_email',
						),
						true
					) ||
					str_starts_with( $key, 'jaam_wallet_' ) ||
					( str_starts_with( $key, 'woocommerce_' ) && str_ends_with( $key, '_settings' ) )
				) {
					self::log( 'تغییر تنظیمات', 'settings', 0, $key );
				}
			}
		);
	}

	public static function install(): void {
		global $wpdb;
		if ( ! get_option( 'jaam_staff_schema' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$charset = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE {$wpdb->prefix}jaam_staff (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 stamp bigint unsigned NOT NULL,
 actor bigint unsigned NOT NULL,
 event varchar(100) NOT NULL,
 kind varchar(100) NOT NULL,
 target bigint unsigned NOT NULL,
 detail varchar(500) NOT NULL,
 PRIMARY KEY  (id),
 KEY stamp (stamp),
 KEY actor (actor,stamp),
 KEY target (target,kind)
) $charset;"
			);
			dbDelta(
				"CREATE TABLE {$wpdb->prefix}jaam_delivery (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 ref varchar(100) NOT NULL,
 recipient varchar(32) NOT NULL,
 due bigint unsigned NOT NULL,
 tries int unsigned NOT NULL DEFAULT 0,
 sent bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY  (id),
 UNIQUE KEY delivery (ref,recipient),
 KEY due (sent,due)
) $charset;"
			);
			foreach ( array( 'jaam_staff', 'jaam_delivery' ) as $suffix ) {
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $suffix ) ) ) ) {
					return;
				}
			}
			update_option( 'jaam_staff_schema', 1 );
		}
		if ( ! wp_next_scheduled( 'jaam_staff_tick' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'jaam_staff_tick' );
		}
	}

	public static function log( string $event, string $kind, int|string $target = 0, string $detail = '', ?\WP_User $user = null ): void {
		global $wpdb;
		if ( ( wp_doing_cron() && 'wallet' !== $kind ) || ! get_option( 'jaam_staff_schema' ) ) {
			return;
		}
		$user ??= wp_get_current_user();
		$caps   = array( 'manage_options', 'manage_woocommerce', 'edit_products', 'edit_shop_orders', 'edit_others_posts', 'edit_users', 'edit_pages', 'publish_products', 'view_woocommerce_reports', 'jaam_wallet_review', 'jaam_wallet_manage', 'install_plugins', 'activate_plugins', 'edit_themes', 'upload_files' );
		if ( ! ( wp_doing_cron() && 'wallet' === $kind ) && ( ! $user->ID || ! array_intersect( array_keys( array_filter( $user->allcaps ) ), $caps ) ) ) {
			return;
		}
		if ( in_array( $kind, array( 'product', 'product_variation' ), true ) && $target ) {
			$detail = trim( $detail . ' | ' . get_post_field( 'post_title', (int) $target, 'raw' ), ' |' );
		}
		$wpdb->insert(
			$wpdb->prefix . 'jaam_staff',
			array(
				'stamp'  => time(),
				'actor'  => $user->ID,
				'event'  => $event,
				'kind'   => $kind,
				'target' => absint( $target ),
				'detail' => wp_html_excerpt( sanitize_text_field( $detail ), 490 ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);
	}

	public static function digest( string $date ): string {
		global $wpdb;
		$start = new \DateTimeImmutable( $date, wp_timezone() );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT actor, COUNT(*) AS total, SUM(kind='product' OR kind='product_variation') AS products, SUM(kind='shop_order') AS orders FROM {$wpdb->prefix}jaam_staff WHERE stamp >= %d AND stamp < %d GROUP BY actor ORDER BY total DESC", $start->getTimestamp(), $start->modify( '+1 day' )->getTimestamp() ) );
		$rows  = is_array( $rows ) ? $rows : array();
		$text  = 'گزارش فعالیت کارکنان | ' . $date . "\n";
		foreach ( $rows as $row ) {
			$name  = get_userdata( (int) $row->actor );
			$text .= '#' . $row->actor . ' ' . ( $name ? $name->display_name : '' ) . ' | رویداد: ' . $row->total . ' | محصول: ' . $row->products . ' | سفارش: ' . $row->orders . "\n";
		}
		$recent = $wpdb->get_results( $wpdb->prepare( "SELECT actor,event,kind,target,stamp FROM {$wpdb->prefix}jaam_staff WHERE stamp >= %d AND stamp < %d AND kind IN ('shop_order','product','product_variation') ORDER BY id DESC LIMIT 12", $start->getTimestamp(), $start->modify( '+1 day' )->getTimestamp() ) );
		$recent = is_array( $recent ) ? $recent : array();
		foreach ( $recent as $entry ) {
			$text .= wp_date( 'H:i', (int) $entry->stamp ) . ' | #' . $entry->actor . ' | ' . $entry->event . ' ' . $entry->kind . ' #' . $entry->target . "\n";
		}
		return $text . ( $rows ? 'جزئیات: مدیریت کارمندان' : 'بدون فعالیت ثبت‌شده' );
	}
}
