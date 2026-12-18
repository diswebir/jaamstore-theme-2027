<?php
/**
 * ثبت درخواست سفارش و پیگیری (فاز ۶ گام ۳ — معادل api/orders رفرنس).
 *
 * اعتبارسنجی و پیام‌ها عین رفرنس‌اند؛ سفارش به‌صورت سفارش واقعی ووکامرس با
 * وضعیت سفارشی «در انتظار تماس و تأیید» ساخته می‌شود تا در پیشخوان کلاسیک
 * مدیریت شود. مبلغ اسنپ‌شات (تومان) در متای `_jaam_order_total` می‌ماند.
 *
 * @package JaamStore
 * @subpackage Orders
 */

declare( strict_types=1 );

namespace JaamStore\Orders;

use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\ProductAdapter;

/**
 * Order service.
 */
final class OrderService {

	/** نام وضعیت سفارش سفارشی (بدون پیشوند wc-). */
	public const STATUS_KEY = 'jaam-awaiting';

	/** برچسب وضعیت سفارش درخواستی. */
	public const STATUS_LABEL = 'در انتظار تماس و تأیید';

	/** ثبت وضعیت سفارشی در ووکامرس. */
	/**
	 * Register status.
	 *
	 * @return void
	 */
	public static function register_status(): void {
		add_action(
			'init',
			static function (): void {
				if ( ! function_exists( 'register_post_status' ) ) {
					return;
				}
				// WooCommerce خودش وضعیت‌های wc-* را با register_post_status هسته
				// ثبت می‌کند؛ تابع wc_register_order_status وجود ندارد. label_count
				// مستقیم خروجی _n_noop است (نه آرایه تو‌در‌تو).
				register_post_status(
					'wc-' . self::STATUS_KEY,
					array(
						'label'                     => self::STATUS_LABEL,
						'public'                    => true,
						'exclude_from_search'       => false,
						'show_in_admin_all_list'    => true,
						'show_in_admin_status_list' => true,
						/* translators: %s: تعداد سفارش‌ها */
						'label_count'               => _n_noop( 'در انتظار تماس و تأیید (%s)', 'در انتظار تماس و تأیید (%s)', 'jaamstore' ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteral -- در فارسی صورت مفرد/جمع برچسب شمارشی یکی است.
					)
				);
			}
		);
		add_filter(
			'wc_order_statuses',
			static function ( array $statuses ): array {
				$statuses[ 'wc-' . self::STATUS_KEY ] = self::STATUS_LABEL;
				return $statuses;
			}
		);
	}

	/**
	 * صدور کد پیگیری برای سفارش‌های حالت آنلاین (فاز ۶ گام ۳).
	 *
	 * سفارش‌های مسیر استاندارد ووکامرس متای `_jaam_tracking_code` ندارند؛
	 * روی رویداد ثبت سفارش اگر خالی بود کد JM صادر می‌شود تا در صفحه
	 * order-received و پیگیری قابل استفاده باشد.
	 */
	/**
	 * Register tracking code hook.
	 *
	 * @return void
	 */
	public static function register_tracking_code_hook(): void {
		add_action(
			'woocommerce_checkout_order_processed',
			static function ( $order_id ): void {
				self::attach_tracking_code( (int) $order_id );
			},
			10,
			1
		);
	}

	/** اگر سفارش کد پیگیری نداشت، کد تازه بچسبان (خالصِ نداشتن: فقط وقتی خالی است). */
	/**
	 * Attach tracking code.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function attach_tracking_code( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}
		if ( '' !== (string) $order->get_meta( '_jaam_tracking_code' ) ) {
			return;
		}
		$order->update_meta_data( '_jaam_tracking_code', self::generate_code() );
		if ( method_exists( $order, 'save' ) ) {
			$order->save();
		}
	}

	/** نرمال‌سازی موبایل: ارقام لاتین بدون فاصله و خط تیره (عین normalizePhone رفرنس). */
	/**
	 * Normalize phone.
	 *
	 * @param mixed $raw Raw.
	 * @return string
	 */
	public static function normalize_phone( $raw ): string {
		$digits = Normalizer::latin_digits( trim( (string) $raw ) );
		return (string) preg_replace( '/[\s\-]/', '', $digits );
	}

	/**
	 * Is valid phone.
	 *
	 * @param string $phone Phone.
	 * @return bool
	 */
	public static function is_valid_phone( string $phone ): bool {
		return 1 === preg_match( '/^09\d{9}$/', $phone );
	}

	/** کد پیگیری یکتا به فرمول رفرنس: JM + هفت رقم پایانی زمان + چهار هگز. */
	/**
	 * Generate code.
	 *
	 * @return string
	 */
	public static function generate_code(): string {
		return 'JM' . substr( (string) time(), -7 ) . strtoupper( bin2hex( random_bytes( 2 ) ) );
	}

	/**
	 * اعتبارسنجی فیلدهای مشتری (خالص). پیام خطا یا null.
	 * ترتیب و متن‌ها عین api/orders رفرنس است.
	 */
	/**
	 * Validate fields.
	 *
	 * @param string $name Name.
	 * @param string $phone Phone.
	 * @param string $address Address.
	 * @return string|null
	 */
	public static function validate_fields( string $name, string $phone, string $address ): ?string {
		$name     = trim( $name );
		$address  = trim( $address );
		$name_len = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name );
		$addr_len = function_exists( 'mb_strlen' ) ? mb_strlen( $address, 'UTF-8' ) : strlen( $address );
		if ( $name_len < 3 || $name_len > 100 || ! self::is_valid_phone( $phone ) || $addr_len < 10 || $addr_len > 500 ) {
			return __( 'لطفاً نام، شماره موبایل، نشانی و سبد خرید را بررسی کنید.', 'jaamstore' );
		}
		return null;
	}

	/**
	 * تبدیل اقلام خام ارسالی کلاینت به اسنپ‌شات سفارش با بررسی زنده موجودی/قیمت.
	 *
	 * @param mixed $raw_items
	 * @return array{ok:bool,error:?string,items:array<int,array{id:int,name:string,price:float,quantity:int}>,total:float}
	 */
	/**
	 * Resolve items.
	 *
	 * @param mixed $raw_items Raw items.
	 * @return array<mixed>
	 */
	public static function resolve_items( $raw_items ): array {
		$fail = static function ( string $message ): array {
			return array(
				'ok'    => false,
				'error' => $message,
				'items' => array(),
				'total' => 0.0,
			);
		};

		if ( ! is_array( $raw_items ) || ! $raw_items || count( $raw_items ) > 50 ) {
			// سبد خالی در بررسی فیلدها با پیام عمومی رد می‌شود (عین رفرنس).
			if ( is_array( $raw_items ) && ! $raw_items ) {
				return array(
					'ok'    => true,
					'error' => null,
					'items' => array(),
					'total' => 0.0,
				);
			}
			return $fail( __( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', 'jaamstore' ) );
		}

		$items = array();
		$total = 0.0;
		foreach ( $raw_items as $entry ) {
			$id       = 0;
			$quantity = null;
			if ( is_array( $entry ) ) {
				if ( isset( $entry['id'] ) ) {
					$id = (int) $entry['id'];
				} elseif ( isset( $entry['product_id'] ) ) {
					$id = (int) $entry['product_id'];
				} elseif ( isset( $entry['product']['id'] ) ) {
					$id = (int) $entry['product']['id'];
				}
				if ( isset( $entry['quantity'] ) && is_numeric( $entry['quantity'] ) && (int) $entry['quantity'] == $entry['quantity'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- مقایسه عددی سست عمدی است: مقدار رشته‌ای عددی با cast مقایسه می‌شود.
					$quantity = (int) $entry['quantity'];
				}
			}
			$product = $id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			$dto     = $product ? ProductAdapter::to_dto( $product ) : null;
			if ( ! $dto || empty( $dto['can_order'] ) || null === $quantity || $quantity < 1 || $quantity > 20 ) {
				return $fail( __( 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.', 'jaamstore' ) );
			}
			$price   = (float) $dto['price'];
			$items[] = array(
				'id'       => $id,
				'name'     => (string) $dto['name'],
				'price'    => $price,
				'quantity' => $quantity,
			);
			$total  += $price * $quantity;
		}

		return array(
			'ok'    => true,
			'error' => null,
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * ساخت سفارش ووکامرسِ درخواستی.
	 *
	 * @param array<int,array{id:int,name:string,price:float,quantity:int}> $items
	 * @return int|\WP_Error شناسه سفارش یا خطا.
	 */
	/**
	 * Create order.
	 *
	 * @param string       $name Name.
	 * @param string       $phone Phone.
	 * @param string       $address Address.
	 * @param array<mixed> $items Items.
	 * @param float        $total Total.
	 * @param string       $code Code.
	 * @param int          $customer_id Customer id.
	 * @return \WP_Error|int
	 */
	public static function create_order( string $name, string $phone, string $address, array $items, float $total, string $code, int $customer_id = 0 ) {
		if ( ! function_exists( 'wc_create_order' ) ) {
			return new \WP_Error( 'jaam_order_unavailable', __( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.', 'jaamstore' ), array( 'status' => 500 ) );
		}

		$order = wc_create_order( array( 'customer_id' => $customer_id ) );
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error( 'jaam_order_create', __( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.', 'jaamstore' ), array( 'status' => 500 ) );
		}

		$name_parts = preg_split( '/\s+/u', trim( $name ) );
		if ( ! $name_parts ) {
			$name_parts = array( $name );
		}
		$last_name  = count( $name_parts ) > 1 ? (string) end( $name_parts ) : '';
		$first_name = trim( implode( ' ', array_slice( $name_parts, 0, count( $name_parts ) - ( '' !== $last_name ? 1 : 0 ) ) ) );
		if ( '' === $first_name ) {
			$first_name = $name;
		}

		$order->set_address(
			array(
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'address_1'  => $address,
				'phone'      => $phone,
				'country'    => 'IR',
			),
			'billing'
		);

		foreach ( $items as $item_data ) {
			$product = wc_get_product( (int) $item_data['id'] );
			if ( ! $product || ! class_exists( 'WC_Order_Item_Product' ) ) {
				continue;
			}
			$item = new \WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_quantity( (int) $item_data['quantity'] );
			$item->set_name( (string) $item_data['name'] );
			$order->add_item( $item );
		}

		$order->update_meta_data( '_jaam_tracking_code', $code );
		$order->update_meta_data( '_jaam_order_total', (string) (int) round( $total ) );
		$order->set_status( self::STATUS_KEY );
		$order->save();

		return (int) $order->get_id();
	}

	/**
	 * یافتن سفارش با کد پیگیری + موبایل (برای پیگیری مشتری).
	 *
	 * @return array{code:string,status:string,status_label:string,total:float,created_at:string}|null
	 */
	/**
	 * Find by code phone.
	 *
	 * @param string $code Code.
	 * @param string $phone Phone.
	 * @return array<mixed>|null
	 */
	public static function find_by_code_phone( string $code, string $phone ): ?array {
		$code  = strtoupper( trim( $code ) );
		$phone = self::normalize_phone( $phone );
		if ( '' === $code || ! self::is_valid_phone( $phone ) ) {
			return null;
		}

		$order = null;
		if ( function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders(
				array(
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- یافتن سفارش با کد رهگیری یکتا؛ مسیر اصلی ایندکس‌شدهٔ ووکامرس است.
						array(
							'key'   => '_jaam_tracking_code',
							'value' => $code,
						),
					),
					'limit'      => 10,
					'return'     => 'ids',
				)
			);
			foreach ( (array) $ids as $id ) {
				$candidate = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
				if ( $candidate && self::order_phone_matches( $candidate, $phone ) ) {
					$order = $candidate;
					break;
				}
			}
		}

		// پشتیبانی از شماره سفارش استاندارد ووکامرس هم (طبق پلن گام ۳).
		if ( null === $order && ctype_digit( $code ) && function_exists( 'wc_get_order' ) ) {
			$candidate = wc_get_order( (int) $code );
			if ( $candidate && self::order_phone_matches( $candidate, $phone ) ) {
				$order = $candidate;
			}
		}

		if ( null === $order ) {
			return null;
		}

		$status_key = (string) $order->get_status();
		$created    = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$total_meta = method_exists( $order, 'get_meta' ) ? $order->get_meta( '_jaam_order_total' ) : '';
		$total      = '' !== (string) $total_meta ? (float) $total_meta : ( method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0 );
		$meta_code  = (string) $order->get_meta( '_jaam_tracking_code' );

		return array(
			'code'         => $meta_code ? $meta_code : $code,
			'status'       => $status_key,
			'status_label' => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status_key ) : $status_key,
			'total'        => $total,
			'created_at'   => $created ? $created->format( 'c' ) : '',
		);
	}

	/**
	 * Order phone matches.
	 *
	 * @param mixed  $order Order.
	 * @param string $phone Phone.
	 * @return bool
	 */
	private static function order_phone_matches( $order, string $phone ): bool {
		$candidates = array();
		if ( method_exists( $order, 'get_billing_phone' ) ) {
			$candidates[] = (string) $order->get_billing_phone();
		}
		if ( method_exists( $order, 'get_meta' ) ) {
			$candidates[] = (string) $order->get_meta( '_jaam_mobile' );
		}
		if ( method_exists( $order, 'get_address' ) ) {
			$billing = $order->get_address( 'billing' );
			if ( is_array( $billing ) && isset( $billing['phone'] ) ) {
				$candidates[] = (string) $billing['phone'];
			}
		}
		foreach ( $candidates as $candidate ) {
			if ( '' !== $candidate && self::normalize_phone( $candidate ) === $phone ) {
				return true;
			}
		}
		return false;
	}
}
