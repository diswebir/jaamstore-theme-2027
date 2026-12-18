<?php
/**
 * ارائه‌دهنده آرشیو فروشگاه (فاز ۵ — پلن 03).
 *
 * منطق خالص نمایش آرشیو روی خروجی نرمال‌شده `CollectionQuery::normalize_params`:
 * چیپ‌های فیلتر فعال با URL حذف، آیتم‌های صفحه‌بندی فارسی، برچسب ظرفیت‌ها.
 * قالب `archive-product.php` فقط همین داده را رندر می‌کند (قابل تست بودن).
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

/**
 * Archive presenter.
 */
final class ArchivePresenter {

	/**
	 * گزینه‌های مرتب‌سازی (کلیدهای CollectionQuery).
	 *
	 * @return array<string,string>
	 */
	/**
	 * Sort options.
	 *
	 * @return array<mixed>
	 */
	public static function sort_options(): array {
		return array(
			'default'   => __( 'پیش‌فرض', 'jaamstore' ),
			'new'       => __( 'جدیدترین', 'jaamstore' ),
			'cheap'     => __( 'ارزان‌ترین', 'jaamstore' ),
			'expensive' => __( 'گران‌ترین', 'jaamstore' ),
		);
	}

	/** برچسب ظرفیت حافظه: مقدار 1024 (و معادل رفرنس «1») یعنی یک ترابایت. */
	/**
	 * Storage label.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function storage_label( string $value ): string {
		$value = trim( $value );
		if ( '1024' === $value || '1' === $value ) {
			return __( '۱ ترابایت', 'jaamstore' );
		}
		if ( '' === $value ) {
			return '';
		}
		return Normalizer::fa( $value ) . ' ' . __( 'گیگابایت', 'jaamstore' );
	}

	/** برچسب رم (گیگابایت با ارقام فارسی). */
	/**
	 * Ram label.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function ram_label( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		return Normalizer::fa( $value ) . ' ' . __( 'گیگابایت', 'jaamstore' );
	}

	/** آیا با این وضعیت دست‌کم یک فیلتر فعال است؟ (مبنای حالت خالی دوحالته رفرنس). */
	/**
	 * Has active filters.
	 *
	 * @param array<mixed> $state State.
	 * @return bool
	 */
	public static function has_active_filters( array $state ): bool {
		return array() !== self::chips( $state, '' );
	}

	/** شمار فیلترهای فعال برای دکمه فیلتر موبایل (هر گروه یک فیلتر). */
	/**
	 * Active filter count.
	 *
	 * @param array<mixed> $state State.
	 * @return int
	 */
	public static function active_filter_count( array $state ): int {
		return count( self::chips( $state, '' ) );
	}

	/**
	 * چیپ‌های فیلتر فعال: هر کدام ['key','label','url'] — url همان صفحه بدون آن فیلتر.
	 *
	 * @param array<mixed>  $state خروجی normalize_params (+ کلید q خام).
	 * @param string $base  نشانی صفحه جاری (بدون کوئری)؛ خالی یعنی فقط برچسب (url خالی).
	 * @param array<mixed>  $extra پارامترهای نمایشی حفظ‌شدنی (مثل view) که در URL حذف نمی‌شوند.
	 * @return array<mixed>
	 */
	/**
	 * Chips.
	 *
	 * @param array<mixed> $state State.
	 * @param string       $base Base.
	 * @param array<mixed> $extra Extra.
	 * @return array<mixed>
	 */
	public static function chips( array $state, string $base = '', array $extra = array() ): array {
		$chips = array();

		$make_url = static function ( array $remove ) use ( $state, $base, $extra ): string {
			if ( '' === $base ) {
				return '';
			}
			$params = array();
			$q      = isset( $state['q'] ) ? (string) $state['q'] : '';
			if ( '' !== $q && ! in_array( 'q', $remove, true ) ) {
				$params['q'] = $q;
			}
			foreach ( array( 'category', 'brand', 'storage', 'ram' ) as $key ) {
				if ( ! empty( $state[ $key ] ) && ! in_array( $key, $remove, true ) ) {
					$params[ $key ] = (string) $state[ $key ];
				}
			}
			if ( ! empty( $state['min'] ) && ! in_array( 'min', $remove, true ) ) {
				$params['min'] = self::money_param( (float) $state['min'] );
			}
			if ( ! empty( $state['max'] ) && ! in_array( 'max', $remove, true ) ) {
				$params['max'] = self::money_param( (float) $state['max'] );
			}
			if ( ! empty( $state['available'] ) && ! in_array( 'available', $remove, true ) ) {
				$params['available'] = '1';
			}
			if ( ! empty( $state['sort'] ) && 'default' !== $state['sort'] && ! in_array( 'sort', $remove, true ) ) {
				$params['sort'] = (string) $state['sort'];
			}
			foreach ( $extra as $key => $value ) {
				if ( '' !== (string) $value ) {
					$params[ $key ] = (string) $value;
				}
			}
			// بازگشت به صفحه اول بعد از تغییر فیلتر (عین رفتار رفرنس).
			return $params ? $base . '?' . http_build_query( $params ) : $base;
		};

		// ترتیب و برچسب‌ها عین چیپ‌های رفرنس: جستجو، برند، موجود، رم، حافظه، از/تا قیمت.
		if ( ! empty( $state['q'] ) ) {
			$chips[] = array(
				'key'   => 'q',
				'label' => sprintf(
					/* translators: %s عبارت جستجو */
					__( 'جستجو: %s', 'jaamstore' ),
					(string) $state['q']
				),
				'url'   => $make_url( array( 'q' ) ),
			);
		}
		if ( ! empty( $state['brand'] ) ) {
			$chips[] = array(
				'key'   => 'brand',
				'label' => (string) $state['brand'],
				'url'   => $make_url( array( 'brand' ) ),
			);
		}
		if ( ! empty( $state['available'] ) ) {
			$chips[] = array(
				'key'   => 'available',
				'label' => __( 'موجود', 'jaamstore' ),
				'url'   => $make_url( array( 'available' ) ),
			);
		}
		if ( ! empty( $state['ram'] ) ) {
			$chips[] = array(
				'key'   => 'ram',
				'label' => sprintf(
					/* translators: %s ظرفیت رم */
					__( 'رم %s', 'jaamstore' ),
					self::ram_label( (string) $state['ram'] )
				),
				'url'   => $make_url( array( 'ram' ) ),
			);
		}
		if ( ! empty( $state['storage'] ) ) {
			$chips[] = array(
				'key'   => 'storage',
				'label' => sprintf(
					/* translators: %s ظرفیت حافظه */
					__( 'حافظه %s', 'jaamstore' ),
					self::storage_label( (string) $state['storage'] )
				),
				'url'   => $make_url( array( 'storage' ) ),
			);
		}
		$min = isset( $state['min'] ) ? (float) $state['min'] : 0.0;
		$max = isset( $state['max'] ) ? (float) $state['max'] : 0.0;
		if ( $min > 0 ) {
			$chips[] = array(
				'key'   => 'min',
				'label' => sprintf(
					/* translators: %s حداقل قیمت */
					__( 'از %s تومان', 'jaamstore' ),
					Normalizer::format_price( $min )
				),
				'url'   => $make_url( array( 'min' ) ),
			);
		}
		if ( $max > 0 ) {
			$chips[] = array(
				'key'   => 'max',
				'label' => sprintf(
					/* translators: %s حداکثر قیمت */
					__( 'تا %s تومان', 'jaamstore' ),
					Normalizer::format_price( $max )
				),
				'url'   => $make_url( array( 'max' ) ),
			);
		}

		return $chips;
	}

	/**
	 * آیتم‌های صفحه‌بندی به سبک رفرنس: شماره‌ها (int) و «…» (رشته) — پنجره
	 * اول/آخر/صفحه جاری ±۱؛ قالب اعداد را فارسی و جاری را برجسته رندر می‌کند.
	 *
	 * @return array<int,int|string>
	 */
	/**
	 * Pager items.
	 *
	 * @param int $page Page.
	 * @param int $pages Pages.
	 * @return array<mixed>
	 */
	public static function pager_items( int $page, int $pages ): array {
		$pages = max( 1, $pages );
		$page  = max( 1, min( $pages, $page ) );
		if ( $pages <= 7 ) {
			return range( 1, $pages );
		}
		$want = array( 1, 2, $page - 1, $page, $page + 1, $pages - 1, $pages );
		$nums = array();
		foreach ( $want as $n ) {
			if ( $n >= 1 && $n <= $pages ) {
				$nums[ $n ] = true;
			}
		}
		$nums = array_keys( $nums );
		sort( $nums, SORT_NUMERIC );

		$out  = array();
		$prev = 0;
		foreach ( $nums as $n ) {
			if ( $prev && $n - $prev > 1 ) {
				$out[] = '…';
			}
			$out[] = $n;
			$prev  = $n;
		}
		return $out;
	}

	/** پارامتر پول برای URL: عدد صحیح بدون اعشار اضافی. */
	/**
	 * Money param.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function money_param( float $value ): string {
		return (string) (int) round( $value );
	}
}
