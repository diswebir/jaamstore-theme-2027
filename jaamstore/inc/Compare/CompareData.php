<?php
/**
 * ساخت داده جدول مقایسه (فاز ۶ گام ۲ — ComparisonBoard رفرنس).
 *
 * گروه‌بندی سمت سرور و قابل تست: گروه «اطلاعات کلی» + گروه‌های مشخصات تب ۵
 * (اجتماع کلیدهای همه محصولات) + «سایر مشخصات». هر سطر فلگ `differs` دارد
 * (مقایسه روی مقدار نرمال‌شده) و ارزان‌ترین کالای قابل سفارش هم مشخص می‌شود.
 * منطق گروه‌بندی عین `productGroups` رفرنس است.
 *
 * @package JaamStore
 * @subpackage Compare
 */

namespace JaamStore\Compare;

use JaamStore\Catalog\Normalizer;

/**
 * Compare data.
 */
final class CompareData {

	/** نام گروه ابتدایی جدول. */
	public const GENERAL_GROUP = 'اطلاعات کلی';

	/** کلیدهای گروه ابتدایی به ترتیب رفرنس. */
	private const GENERAL_KEYS = array( 'برند', 'قیمت ثبت‌شده', 'مدل و ظرفیت' );

	/**
	 * ساخت برد مقایسه از DTO محصولات.
	 *
	 * @param array<int,array<string,mixed>>                $dtos
	 * @param array<int,array{name?:string,keys?:string[]}> $spec_groups تنظیمات گروه‌های تب ۵.
	 * @return array{products:array<int,array<string,mixed>>,groups:array<int,array{name:string,rows:array<int,array{key:string,values:string[],differs:bool}>}>,min_price_id:int}
	 */
	/**
	 * Build.
	 *
	 * @param array<mixed> $dtos Dtos.
	 * @param array<mixed> $spec_groups Spec groups.
	 * @return array<mixed>
	 */
	public static function build( array $dtos, array $spec_groups ): array {
		$products = array();
		foreach ( $dtos as $dto ) {
			if ( ! is_array( $dto ) ) {
				continue;
			}
			$products[] = array(
				'id'             => (int) ( $dto['id'] ?? 0 ),
				'name'           => (string) ( $dto['name'] ?? '' ),
				'short_name'     => (string) ( $dto['short_name'] ?? ( $dto['name'] ?? '' ) ),
				'caption'        => (string) ( $dto['caption'] ?? '' ),
				'brand'          => (string) ( $dto['brand'] ?? '' ),
				'price'          => (float) ( $dto['price'] ?? 0 ),
				'price_label'    => (string) ( $dto['price_label'] ?? '' ),
				'image'          => (string) ( $dto['image'] ?? '' ),
				'fallback_image' => (string) ( $dto['fallback_image'] ?? '' ),
				'url'            => (string) ( $dto['url'] ?? '' ),
				'can_order'      => ! empty( $dto['can_order'] ),
				'in_stock'       => ! empty( $dto['in_stock'] ),
			);
		}

		// ارزان‌ترین کالای قابل سفارش (نشان «کمترین قیمت» فقط اگر کالای گران‌تری هم باشد).
		$min_price_id     = 0;
		$orderable_prices = array();
		foreach ( $products as $product ) {
			if ( $product['can_order'] ) {
				$orderable_prices[] = $product['price'];
			}
		}
		if ( $orderable_prices ) {
			$min        = min( $orderable_prices );
			$has_higher = false;
			foreach ( $orderable_prices as $price ) {
				if ( $price > $min ) {
					$has_higher = true;
					break;
				}
			}
			if ( $has_higher ) {
				foreach ( $products as $product ) {
					if ( $product['can_order'] && $product['price'] === $min ) {
						$min_price_id = $product['id'];
						break;
					}
				}
			}
		}

		$groups = array();
		if ( $products ) {
			$groups[] = array(
				'name' => self::GENERAL_GROUP,
				'rows' => self::rows_for_keys( self::GENERAL_KEYS, $products, $dtos ),
			);
			foreach ( self::spec_groups_union( $dtos, $spec_groups ) as $group ) {
				$groups[] = array(
					'name' => $group['name'],
					'rows' => self::rows_for_keys( $group['keys'], $products, $dtos ),
				);
			}
		}

		return array(
			'products'     => $products,
			'groups'       => $groups,
			'min_price_id' => $min_price_id,
		);
	}

	/**
	 * اجتماع گروه‌های مشخصات روی همه محصولات (عین productGroups رفرنس):
	 * کلیدهای هر گروه به آن‌هایی محدود می‌شود که در اجتماع باشند؛ بقیه در
	 * «سایر مشخصات»؛ گروه خالی حذف می‌شود.
	 *
	 * @param array<int,array<string,mixed>>                $dtos
	 * @param array<int,array{name?:string,keys?:string[]}> $spec_groups
	 * @return array<int,array{name:string,keys:string[]}>
	 */
	/**
	 * Spec groups union.
	 *
	 * @param array<mixed> $dtos Dtos.
	 * @param array<mixed> $spec_groups Spec groups.
	 * @return array<mixed>
	 */
	public static function spec_groups_union( array $dtos, array $spec_groups ): array {
		$union = array();
		foreach ( $dtos as $dto ) {
			$specs = isset( $dto['specs'] ) && is_array( $dto['specs'] ) ? $dto['specs'] : array();
			foreach ( array_keys( $specs ) as $key ) {
				$union[ (string) $key ] = true;
			}
		}
		$union_keys = array_keys( $union );

		$known = array();
		foreach ( $spec_groups as $group ) {
			if ( is_array( $group ) && isset( $group['keys'] ) && is_array( $group['keys'] ) ) {
				foreach ( $group['keys'] as $key ) {
					$known[ (string) $key ] = true;
				}
			}
		}

		$out = array();
		foreach ( $spec_groups as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$name = isset( $group['name'] ) ? (string) $group['name'] : '';
			$keys = isset( $group['keys'] ) && is_array( $group['keys'] ) ? array_values( array_intersect( array_map( 'strval', $group['keys'] ), $union_keys ) ) : array();
			if ( '' !== $name && $keys ) {
				$out[] = array(
					'name' => $name,
					'keys' => $keys,
				);
			}
		}

		$extra = array();
		foreach ( $union_keys as $key ) {
			if ( ! isset( $known[ $key ] ) ) {
				$extra[] = $key;
			}
		}
		if ( $extra ) {
			$out[] = array(
				'name' => 'سایر مشخصات',
				'keys' => $extra,
			);
		}

		return $out;
	}

	/**
	 * سطرهای یک گروه: مقدار هر محصول + فلگ تفاوت.
	 *
	 * @param string[]                       $keys
	 * @param array<int,array<string,mixed>> $products خلاصه‌های آماده‌شده.
	 * @param array<int,array<string,mixed>> $dtos DTOهای کامل (برای specs).
	 * @return array<int,array{key:string,values:string[],differs:bool}>
	 */
	/**
	 * Rows for keys.
	 *
	 * @param array<mixed> $keys Keys.
	 * @param array<mixed> $products Products.
	 * @param array<mixed> $dtos Dtos.
	 * @return array<mixed>
	 */
	private static function rows_for_keys( array $keys, array $products, array $dtos ): array {
		$rows = array();
		foreach ( $keys as $key ) {
			$values = array();
			foreach ( $products as $index => $product ) {
				$values[] = self::value_for( $key, $product, $dtos[ $index ] ?? array() );
			}
			$normalized = array();
			foreach ( $values as $value ) {
				$normalized[ Normalizer::normalize_search( $value ) ] = true;
			}
			$rows[] = array(
				'key'     => $key,
				'values'  => $values,
				'differs' => count( $normalized ) > 1,
			);
		}
		return $rows;
	}

	/** مقدار خانه جدول برای یک محصول/کلید (عین `value` رفرنس + فال‌بک «—»). */
	/**
	 * Value for.
	 *
	 * @param string       $key Key.
	 * @param array<mixed> $product Product.
	 * @param array<mixed> $dto Dto.
	 * @return string
	 */
	private static function value_for( string $key, array $product, array $dto ): string {
		switch ( $key ) {
			case 'برند':
				return '' !== $product['brand'] ? Normalizer::fa( $product['brand'] ) : '—';
			case 'قیمت ثبت‌شده':
				$label = '' !== $product['price_label'] ? $product['price_label'] : self::fallback_price_label( $product );
				return Normalizer::fa( $label );
			case 'مدل و ظرفیت':
				return '' !== $product['caption'] ? Normalizer::fa( $product['caption'] ) : '—';
			default:
				$specs = isset( $dto['specs'] ) && is_array( $dto['specs'] ) ? $dto['specs'] : array();
				$value = isset( $specs[ $key ] ) ? trim( (string) $specs[ $key ] ) : '';
				return '' !== $value ? Normalizer::fa( $value ) : '—';
		}
	}

	/**
	 * Fallback price label.
	 *
	 * @param array<mixed> $product Product.
	 * @return string
	 */
	private static function fallback_price_label( array $product ): string {
		if ( $product['can_order'] ) {
			return Normalizer::format_price( $product['price'] ) . ' تومان';
		}
		return $product['in_stock'] ? 'استعلام قیمت' : 'ناموجود';
	}
}
