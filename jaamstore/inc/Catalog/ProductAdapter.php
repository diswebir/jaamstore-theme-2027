<?php
/**
 * تبدیل WC_Product به DTO استاندارد قالب + ایندکس خودکار هنگام ذخیره.
 *
 * پلن فاز ۳ گام ۱: محصولات ساده و متغیر، منطق canOrder (موجود+قیمت‌دار ← قابل
 * خرید؛ موجود بدون قیمت یا اجبار استعلامی متاباکس ← استعلام قیمت؛ ناموجود)،
 * fallback تصویر از متای دسته و نگاشت متاها روی هوک ذخیره محصول:
 * _jaam_brand، _jaam_storage، _jaam_ram، _jaam_can_order، _jaam_search_index
 * (+ _jaam_price و _jaam_in_stock و _jaam_has_image برای موتور کوئری).
 *
 * قیمت DTO همیشه تومان است: اگر ارز فروشگاه ریال (IRR) باشد تقسیم بر ۱۰ می‌شود.
 *
 * @package JaamStore
 * @subpackage Catalog
 */

declare( strict_types=1 );

namespace JaamStore\Catalog;

/**
 * Product adapter.
 */
class ProductAdapter {

	/** نسخه طرح ایندکس متا؛ با تغییر کلیدها/ساختار بالا می‌رود و backfill خودکار اجرا می‌شود. */
	private const INDEX_VERSION = 2;

	/**
	 * ایندکس‌شده‌های همین درخواست (dedupe هوک‌ها: چند هوک ذخیره ← یک اجرا).
	 *
	 * @var array<int,array<mixed>>
	 */
	private static $indexed_in_request = array();

	/**
	 * آیا backfill ایندکس در همین درخواست در حال اجراست؟ (جلوگیری از تکرار)
	 *
	 * @var bool
	 */
	private static $backfill_running = false;

	/** ثبت هوک‌های ایندکس‌سازی هنگام ذخیره محصول در پیشخوان کلاسیک. */
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		// بک‌فیل خودکار پس از ارتقا: هر درخواست حداکثر یک بچ ۳۰تایی تا کامل‌شدن.
		if ( function_exists( 'add_action' ) ) {
			add_action( 'init', array( __CLASS__, 'maybe_backfill' ) );
		}
		add_action( 'save_post_product', array( __CLASS__, 'handle_save_post' ), 20, 2 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'index_product_by_id' ) );
		if ( function_exists( 'add_action' ) ) {
			add_action( 'woocommerce_new_product', array( __CLASS__, 'index_product_by_id' ) );
			// تغییر قیمت/موجودی/رنگ یک متغیر، ایندکس والد را هم تازه می‌کند.
			add_action( 'save_post_product_variation', array( __CLASS__, 'handle_save_post' ), 20, 2 );
			add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'index_product_by_id' ), 10, 2 );
			// حذف ردیف تایپ‌دار هنگام زباله/حذف محصول.
			add_action( 'wp_trash_post', array( CatalogIndex::class, 'delete_product_by_id' ) );
			add_action( 'before_delete_post', array( CatalogIndex::class, 'delete_product_by_id' ) );
		}
	}

	/**
	 * Handle save post.
	 *
	 * @param mixed $post_id Post id.
	 * @return void
	 */
	public static function handle_save_post( $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		self::index_product_by_id( (int) $post_id );
	}

	/** پاک‌کردن memo درون‌درخواستی (برای بک‌فیل خودترمیم ایندکس تایپ‌دار). */
	/**
	 * Clear request memo.
	 *
	 * @return void
	 */
	public static function clear_request_memo(): void {
		self::$indexed_in_request = array();
	}

	/** ایندکس یک محصول با شناسه؛ DTO را برمی‌گرداند یا null اگر محصول یافت نشد. */
	/**
	 * Index product by id.
	 *
	 * @param mixed $id Value.
	 * @return array<mixed>|null
	 */
	public static function index_product_by_id( $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return null;
		}
		// متغیر ذخیره شده است؟ ایندکس روی محصول والد نوشته می‌شود (قیمت/موجودی/رنگ والد از متغیرها می‌آید).
		$parent_id = (int) self::call_method( $product, 'get_parent_id', 0 );
		if ( $parent_id > 0 ) {
			$parent = wc_get_product( $parent_id );
			if ( ! $parent ) {
				return null;
			}
			$id      = $parent_id;
			$product = $parent;
		}
		// dedupe چند هوک ذخیره در یک درخواست: محصولِ حل‌شده (والد) یک بار ایندکس می‌شود.
		if ( isset( self::$indexed_in_request[ $id ] ) ) {
			return self::$indexed_in_request[ $id ];
		}
		$dto = self::to_dto( $product );
		self::write_index_meta( $id, $dto );
		self::$indexed_in_request[ $id ] = $dto;
		// کش کاتالوگ با نسخه ایندکس کار می‌کند؛ ذخیره محصول آن را بالا می‌برد (throttle داخلی).
		CollectionQuery::bump_cache_version();
		return $dto;
	}

	/** اندازه بچ بازسازی/بک‌فیل (قابل ادامه با cursor صفحه). */
	private const REBUILD_BATCH_SIZE = 30;

	/**
	 * یک بچ بازسازی ایندکس (صفحه $paged با اندازه $batch_size) — بدون واکشی نامحدود.
	 * پیشرفت در آپشن jaamstore_rebuild_progress نگه داشته می‌شود تا اجرا در
	 * چند درخواست ادامه پیدا کند؛ پایان کار نسخه ایندکس را ثبت و کش را تازه می‌کند.
	 *
	 * @return array{indexed:int,paged:int,done:bool,total:int}
	 */
	/**
	 * Rebuild batch.
	 *
	 * @param int $paged Paged.
	 * @param int $batch_size Batch size.
	 * @return array<mixed>
	 */
	public static function rebuild_batch( int $paged = 1, int $batch_size = self::REBUILD_BATCH_SIZE ): array {
		$paged      = max( 1, $paged );
		$batch_size = max( 1, $batch_size );

		if ( ! class_exists( 'WP_Query' ) || ! function_exists( 'wc_get_product' ) ) {
			return array(
				'indexed' => 0,
				'paged'   => $paged,
				'done'    => true,
				'total'   => 0,
			);
		}

		$query = new \WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => $batch_size,
				'paged'                  => $paged,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$ids   = (array) $query->posts;

		$count = 0;
		foreach ( $ids as $product_id ) {
			if ( self::index_product_by_id( (int) $product_id ) ) {
				++$count;
			}
		}

		$done       = count( $ids ) < $batch_size;
		$next_paged = $paged + 1;

		$progress            = self::rebuild_progress();
		$progress['indexed'] = (int) ( $progress['indexed'] ?? 0 ) + $count;
		$progress['paged']   = $next_paged;
		$total               = (int) $progress['indexed'];
		if ( $done ) {
			$progress = array(
				'paged'   => 1,
				'indexed' => 0,
			);
			if ( function_exists( 'update_option' ) ) {
				update_option( 'jaamstore_index_version', self::INDEX_VERSION, false );
			}
			CollectionQuery::bump_cache_version( true );
		}
		self::save_rebuild_progress( $progress );

		return array(
			'indexed' => $count,
			'paged'   => $next_paged,
			'done'    => $done,
			'total'   => $total,
		);
	}

	/** پیشرفت بازسازی ذخیره‌شده (cursor صفحه + شمارش)؛ خالی یعنی از ابتدا. */
	/**
	 * Rebuild progress.
	 *
	 * @return array<mixed>
	 */
	private static function rebuild_progress(): array {
		$progress = function_exists( 'get_option' ) ? get_option( 'jaamstore_rebuild_progress', array() ) : array();
		if ( ! is_array( $progress ) ) {
			return array(
				'paged'   => 1,
				'indexed' => 0,
			);
		}
		return array(
			'paged'   => max( 1, (int) ( $progress['paged'] ?? 1 ) ),
			'indexed' => max( 0, (int) ( $progress['indexed'] ?? 0 ) ),
		);
	}

	/**
	 * Save rebuild progress.
	 *
	 * @param array<mixed> $progress Progress.
	 * @return void
	 */
	private static function save_rebuild_progress( array $progress ): void {
		if ( function_exists( 'update_option' ) ) {
			// autoload=false: پیشرفت بازسازی نباید در هر بارگذاری آپشن‌ها بیاید.
			update_option( 'jaamstore_rebuild_progress', $progress, false );
		}
	}

	/**
	 * بک‌فیل خودکار پس از ارتقا: اگر نسخه ایندکس ذخیره‌شده عقب‌تر از طرح فعلی بود،
	 * هر درخواست حداکثر یک بچ پردازش می‌کند تا فروشگاه بدون ایندکس دیده نشود
	 * (محصول تازه از هوک ذخیره پوشش داده می‌شود؛ این فقط داده‌های قدیمی است).
	 */
	/**
	 * Maybe backfill.
	 *
	 * @return void
	 */
	public static function maybe_backfill(): void {
		if ( self::$backfill_running || ! function_exists( 'get_option' ) ) {
			return;
		}
		$installed = (int) get_option( 'jaamstore_index_version', 0 );
		if ( $installed >= self::INDEX_VERSION ) {
			return;
		}
		self::$backfill_running = true;
		try {
			$progress = self::rebuild_progress();
			self::rebuild_batch( $progress['paged'] );
		} finally {
			self::$backfill_running = false;
		}
	}

	/** بازسازی ایندکس همه محصولات (ابزار تب ۷ پنل). خروجی: تعداد ایندکس‌شده‌ها. */
	/**
	 * Rebuild all index.
	 *
	 * @param int $limit Limit.
	 * @return int
	 */
	public static function rebuild_all_index( int $limit = 0 ): int {
		$progress = self::rebuild_progress();
		$paged    = $progress['paged'];
		$total    = 0;

		do {
			$batch_size = self::REBUILD_BATCH_SIZE;
			if ( $limit > 0 ) {
				$remaining = $limit - $total;
				if ( $remaining <= 0 ) {
					break;
				}
				$batch_size = min( $batch_size, $remaining );
			}
			$result = self::rebuild_batch( $paged, $batch_size );
			$total += (int) $result['indexed'];
			$paged  = (int) $result['paged'];
		} while ( ! $result['done'] );

		return $total;
	}

	/**
	 * Write index meta.
	 *
	 * @param int          $id Value.
	 * @param array<mixed> $dto Dto.
	 * @return void
	 */
	private static function write_index_meta( int $id, array $dto ): void {
		if ( ! function_exists( 'update_post_meta' ) ) {
			return;
		}
		update_post_meta( $id, '_jaam_brand', (string) $dto['brand'] );
		update_post_meta( $id, '_jaam_storage', (string) $dto['storage'] );
		update_post_meta( $id, '_jaam_ram', (string) $dto['ram'] );
		update_post_meta( $id, '_jaam_can_order', $dto['can_order'] ? '1' : '0' );
		update_post_meta( $id, '_jaam_in_stock', $dto['in_stock'] ? '1' : '0' );
		update_post_meta( $id, '_jaam_has_image', $dto['image_is_original'] ? '1' : '0' );
		// کالاهای ویژه/تخفیف‌دار برای ریل‌های صفحه اصلی (فاز ۵).
		update_post_meta( $id, '_jaam_featured', ! empty( $dto['featured'] ) ? '1' : '0' );
		update_post_meta( $id, '_jaam_on_sale', ! empty( $dto['on_sale'] ) ? '1' : '0' );
		update_post_meta( $id, '_jaam_price', (string) (float) $dto['price'] );
		update_post_meta( $id, '_jaam_search_index', (string) $dto['search_index'] );
		// ایندکس تایپ‌دار (بند B): همان DTO در جدول اختصاصی هم upsert می‌شود؛
		// مسیر جستجو/فست از این جدول می‌خواند. dedupe در index_product_by_id است.
		CatalogIndex::upsert_product( $id, $dto );
	}

	/**
	 * Meta.
	 *
	 * @param int    $id Value.
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function meta( int $id, string $key ) {
		if ( $id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return '';
		}
		$value = get_post_meta( $id, $key, true );
		return null === $value ? '' : $value;
	}

	/**
	 * Call method.
	 *
	 * @param mixed  $target Object whose method is called.
	 * @param string $method Method.
	 * @param mixed  $default_value Default value.
	 * @return mixed
	 */
	private static function call_method( $target, string $method, $default_value = null ) {
		if ( is_object( $target ) && method_exists( $target, $method ) ) {
			return $target->$method();
		}
		return $default_value;
	}

	/** تبدیل مبلغ واحد فروشگاه به تومان بر اساس کد ارز. */
	/**
	 * To toman.
	 *
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @return float
	 */
	public static function to_toman( float $amount, string $currency ): float {
		if ( 'IRR' === strtoupper( $currency ) ) {
			return $amount / 10;
		}
		return $amount;
	}

	/**
	 * Term for id.
	 *
	 * @param int $term_id Term id.
	 * @return \WP_Term|null
	 */
	private static function term_for_id( int $term_id ) {
		if ( $term_id <= 0 ) {
			return null;
		}
		if ( function_exists( 'get_term' ) ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term;
			}
		}
		if ( function_exists( 'get_term_by' ) ) {
			$term = get_term_by( 'id', $term_id, 'product_cat' );
			if ( $term ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Term meta.
	 *
	 * @param int    $term_id Term id.
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function term_meta( int $term_id, string $key ) {
		if ( $term_id <= 0 || ! function_exists( 'get_term_meta' ) ) {
			return '';
		}
		$value = get_term_meta( $term_id, $key, true );
		return null === $value ? '' : $value;
	}

	/** تصویر پیش‌فرض محصول بدون عکس: متای دسته ← نگاشت اسلاگ رفرنس ← آرت دسته ← midnight. */
	/**
	 * Fallback image url.
	 *
	 * @param string $category_slug Category slug.
	 * @param int    $term_id Term id.
	 * @return string
	 */
	public static function fallback_image_url( string $category_slug, int $term_id = 0 ): string {
		if ( $term_id > 0 ) {
			$fallback = trim( (string) self::term_meta( $term_id, '_jaam_fallback_img' ) );
			if ( '' !== $fallback && function_exists( 'jaam_resolve_image' ) ) {
				$url = jaam_resolve_image( $fallback );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}

		$map = array(
			'handsf'        => 'store:buds',
			'watch'         => 'fallback:product-watch.png',
			'apple-macbook' => 'store:sky',
			'kabl'          => 'store:plug',
			'apple-phone'   => 'fallback:product-iphone.png',
			'xiaomi-phone'  => 'fallback:product-xiaomi.png',
			'speaker'       => 'store:tower',
			'samsung-phone' => 'fallback:product-samsung.png',
		);
		if ( isset( $map[ $category_slug ] ) && function_exists( 'jaam_resolve_image' ) ) {
			return jaam_resolve_image( $map[ $category_slug ] );
		}

		if ( $term_id > 0 ) {
			$art = trim( (string) self::term_meta( $term_id, '_jaam_cat_art' ) );
			if ( '' !== $art && function_exists( 'jaam_resolve_image' ) ) {
				$url = jaam_resolve_image( $art );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}

		return function_exists( 'jaam_studio_url' ) ? jaam_studio_url( 'midnight' ) : '';
	}

	/** نرمال‌سازی ویژگی‌های WC_Product به لیست یکدست AttributeMapper. */
	/**
	 * Build attributes.
	 *
	 * @param mixed $product Product.
	 * @return array<mixed>
	 */
	public static function build_attributes( $product ): array {
		$raw_attributes = self::call_method( $product, 'get_attributes', array() );
		if ( ! is_array( $raw_attributes ) ) {
			$raw_attributes = array();
		}

		$attributes = array();
		foreach ( $raw_attributes as $key => $attribute ) {
			if ( is_array( $attribute ) ) {
				$name     = isset( $attribute['name'] ) ? (string) $attribute['name'] : (string) $key;
				$taxonomy = isset( $attribute['taxonomy'] ) ? (string) $attribute['taxonomy'] : '';
				$terms    = isset( $attribute['terms'] ) && is_array( $attribute['terms'] )
					? $attribute['terms']
					: ( isset( $attribute['value'] ) ? array( $attribute['value'] ) : array() );
			} elseif ( is_object( $attribute ) ) {
				$name        = (string) self::call_method( $attribute, 'get_name', is_numeric( $key ) ? '' : (string) $key );
				$taxonomy    = (string) self::call_method( $attribute, 'get_taxonomy', '' );
				$is_taxonomy = (bool) self::call_method( $attribute, 'is_taxonomy', '' !== $taxonomy );
				$terms       = array();
				if ( $is_taxonomy ) {
					$terms = (array) self::call_method( $attribute, 'get_terms', array() );
				}
				if ( ! $terms && method_exists( $attribute, 'get_options' ) ) {
					$terms = (array) $attribute->get_options();
				}
				if ( ! $terms && ! $is_taxonomy ) {
					$terms = (array) self::call_method( $attribute, 'get_terms', array() );
				}
				if ( '' === $taxonomy && $is_taxonomy && '' !== $name && false === strpos( $name, 'pa_' ) ) {
					$taxonomy = 'pa_' . $name;
				}
			} elseif ( is_string( $attribute ) ) {
				$name     = (string) $key;
				$taxonomy = '';
				$terms    = array( $attribute );
			} else {
				continue;
			}

			$term_names = array();
			foreach ( (array) $terms as $term ) {
				if ( is_object( $term ) && isset( $term->name ) ) {
					$term_names[] = (string) $term->name;
				} elseif ( is_numeric( $term ) && function_exists( 'get_term_by' ) ) {
					// شناسه ترم با تاکسونومی خود ویژگی حل می‌شود (نه همیشه product_cat)؛ تاکسونومی ناموجود یعنی fallback رشته‌ای.
					$resolved     = get_term_by( 'id', (int) $term, '' !== $taxonomy ? $taxonomy : 'product_cat' );
					$term_names[] = $resolved && isset( $resolved->name ) ? (string) $resolved->name : (string) $term;
				} elseif ( is_scalar( $term ) && '' !== trim( (string) $term ) ) {
					$term_names[] = (string) $term;
				}
			}

			// ویژگی تاکسونومی ووکامرس نام خامش همان تاکسونومی (pa_*) است؛ برچسب نمایشی واقعی
			// (مثل «رنگ») از شیء تاکسونومی خوانده می‌شود تا در جدول مشخصات خام دیده نشود.
			if ( '' !== $taxonomy && $name === $taxonomy && function_exists( 'get_taxonomy' ) ) {
				$taxonomy_object = get_taxonomy( $taxonomy );
				if ( $taxonomy_object && ! empty( $taxonomy_object->label ) ) {
					$name = (string) $taxonomy_object->label;
				}
			}

			$attributes[] = array(
				'name'     => $name,
				'taxonomy' => $taxonomy,
				'terms'    => $term_names,
			);
		}

		// برندهای ووکامرس (تاکسونومی product_brand در ویژگی‌های محصول نمی‌آید).
		$has_brand = null !== AttributeMapper::find_attribute( $attributes, '', array( 'برند', 'شرکت سازنده', 'brand', 'product_brand' ) );
		if ( ! $has_brand && method_exists( $product, 'get_id' ) && function_exists( 'get_the_terms' ) ) {
			$brand_terms = get_the_terms( $product->get_id(), 'product_brand' );
			if ( is_array( $brand_terms ) && $brand_terms ) {
				$names = array();
				foreach ( $brand_terms as $brand_term ) {
					$names[] = (string) $brand_term->name;
				}
				$attributes[] = array(
					'name'     => 'برند',
					'taxonomy' => 'product_brand',
					'terms'    => $names,
				);
			}
		}

		return $attributes;
	}

	/** رنگ‌های متغیر محصول متغیر (از attributes هر Variation). */
	/**
	 * Variation color names.
	 *
	 * @param mixed        $product Product.
	 * @param array<mixed> $map Map.
	 * @return array<mixed>
	 */
	private static function variation_color_names( $product, array $map ): array {
		$names      = array();
		$variations = self::call_method( $product, 'get_available_variations', array() );
		if ( ! is_array( $variations ) ) {
			return $names;
		}
		$configured_color = isset( $map['color'] ) ? (string) $map['color'] : '';
		foreach ( $variations as $variation ) {
			if ( ! is_array( $variation ) || ! isset( $variation['attributes'] ) || ! is_array( $variation['attributes'] ) ) {
				continue;
			}
			foreach ( $variation['attributes'] as $attr_key => $attr_value ) {
				$value = trim( (string) $attr_value );
				if ( '' === $value ) {
					continue;
				}
				$attr_key_str = (string) $attr_key;
				$bare_key     = 0 === strpos( $attr_key_str, 'attribute_' ) ? substr( $attr_key_str, strlen( 'attribute_' ) ) : $attr_key_str;
				$is_color_key = ( false !== strpos( $bare_key, 'color' ) )
					|| ( '' !== $configured_color && (
						$bare_key === $configured_color
						|| Normalizer::normalize_label( $bare_key ) === Normalizer::normalize_label( $configured_color )
					) );
				if ( ! $is_color_key ) {
					continue;
				}
				// مقدار variation معمولاً اسلاگ ترم است؛ نام نمایشی را از ترم می‌گیریم اگر ممکن باشد.
				if ( function_exists( 'get_term_by' ) && 0 === strpos( $attr_key_str, 'attribute_' ) ) {
					$taxonomy = $bare_key;
					$term     = get_term_by( 'slug', $value, $taxonomy );
					if ( $term && isset( $term->name ) ) {
						$value = (string) $term->name;
					}
				}
				$names[] = $value;
			}
		}
		return $names;
	}

	/**
	 * کمترین قیمت متغیر «موجود» (پلن فاز ۳ گام ۱)؛ اگر هیچ متغیری موجود نبود،
	 * کمترین قیمت همه متغیرها برمی‌گردد تا DTO همچنان عدد معنادار داشته باشد.
	 */
	/**
	 * Price variation min.
	 *
	 * @param mixed $product Product.
	 * @return float
	 */
	private static function price_variation_min( $product ): float {
		$in_stock_prices = array();
		$all_prices      = array();
		$children        = self::call_method( $product, 'get_children', array() );
		if ( ! is_array( $children ) || ! $children ) {
			// در نبود شناسه فرزند، از Variationهای در دسترس ووکامرس می‌خوانیم.
			$variations = self::call_method( $product, 'get_available_variations', array() );
			if ( is_array( $variations ) ) {
				foreach ( $variations as $variation ) {
					if ( is_array( $variation ) && isset( $variation['display_price'] ) && (float) $variation['display_price'] > 0 ) {
						$all_prices[] = (float) $variation['display_price'];
						if ( ! empty( $variation['is_in_stock'] ) ) {
							$in_stock_prices[] = (float) $variation['display_price'];
						}
					}
				}
			}
		} else {
			foreach ( $children as $child_id ) {
				if ( ! function_exists( 'wc_get_product' ) ) {
					break;
				}
				$child = wc_get_product( (int) $child_id );
				if ( $child ) {
					$child_price = (float) self::call_method( $child, 'get_price', 0 );
					if ( $child_price > 0 ) {
						$all_prices[] = $child_price;
						if ( (bool) self::call_method( $child, 'is_in_stock', false ) ) {
							$in_stock_prices[] = $child_price;
						}
					}
				}
			}
		}
		if ( $in_stock_prices ) {
			return min( $in_stock_prices );
		}
		return $all_prices ? min( $all_prices ) : 0.0;
	}

	/**
	 * Compute caption.
	 *
	 * @param array<mixed> $parts Parts.
	 * @return string
	 */
	private static function compute_caption( array $parts ): string {
		$storage = (string) $parts['storage'];
		$ram     = (string) $parts['ram'];

		// ساعت هوشمند با اندازه قاب (عین ترتیب رفرنس: ابتدا اندازه قاب).
		$size = '';
		if ( preg_match( '/(\d+)\s*mm/i', $parts['name'], $m ) && ( false !== strpos( $parts['category_slug'], 'watch' ) || false !== strpos( $parts['name'], 'ساعت' ) ) ) {
			$size = $m[1];
		}
		if ( '' !== $size ) {
			return 'اندازه قاب ' . Normalizer::fa( $size ) . ' میلی‌متر';
		}
		if ( false !== strpos( $parts['primary_category_name'], 'اسپیکر' ) ) {
			return 'قابل حمل و شارژی';
		}
		if ( '' !== $storage || '' !== $ram ) {
			$bits = array();
			if ( '' !== $storage ) {
				$bits[] = ( '1024' === $storage || '1' === $storage ) ? '۱ ترابایت' : Normalizer::fa( $storage ) . ' گیگابایت';
			}
			if ( '' !== $ram ) {
				$bits[] = 'رم ' . Normalizer::fa( $ram ) . ' گیگابایت';
			}
			return implode( '  |  ', $bits );
		}
		return '' !== $parts['primary_category_name'] ? $parts['primary_category_name'] : $parts['brand'];
	}

	/**
	 * تبدیل هر محصول شبه‌ووکامرسی (WC_Product یا شیء هم‌قرارداد در تست‌ها) به DTO.
	 *
	 * @param object $product محصول ووکامرس
	 * @param array<mixed>  $options 'attribute_map'، 'spec_groups'، 'currency' (برای تست/override)
	 */
	/**
	 * To dto.
	 *
	 * @param mixed        $product Product.
	 * @param array<mixed> $options Options.
	 * @return array<mixed>
	 */
	public static function to_dto( $product, array $options = array() ): array {
		$id   = (int) self::call_method( $product, 'get_id', 0 );
		$name = (string) self::call_method( $product, 'get_name', (string) self::call_method( $product, 'get_title', '' ) );
		$slug = (string) self::call_method( $product, 'get_slug', '' );
		$sku  = (string) self::call_method( $product, 'get_sku', '' );

		$permalink = '';
		if ( method_exists( $product, 'get_permalink' ) ) {
			$permalink = (string) $product->get_permalink();
		} elseif ( function_exists( 'get_permalink' ) && $id > 0 ) {
			$permalink = (string) get_permalink( $id );
		}

		// دسته‌ها.
		$category_ids = array();
		if ( method_exists( $product, 'get_category_ids' ) ) {
			$category_ids = array_map( 'intval', (array) $product->get_category_ids() );
		}
		$category_slugs  = array();
		$category_names  = array();
		$primary_term_id = 0;
		foreach ( $category_ids as $term_id ) {
			$term = self::term_for_id( $term_id );
			if ( $term ) {
				if ( 0 === $primary_term_id ) {
					$primary_term_id = (int) $term->term_id;
				}
				$category_slugs[] = (string) $term->slug;
				$category_names[] = (string) $term->name;
			}
		}
		$primary_slug = $category_slugs ? $category_slugs[0] : '';
		$primary_name = $category_names ? $category_names[0] : '';

		// تنظیمات نگاشت (تب ۵ پنل).
		$map                = isset( $options['attribute_map'] ) && is_array( $options['attribute_map'] )
			? $options['attribute_map']
			: ( function_exists( 'jaam_option' ) ? (array) jaam_option( 'shop', 'attribute_map', array() ) : array() );
		$spec_groups_config = isset( $options['spec_groups'] ) ? $options['spec_groups'] : null;
		if ( null === $spec_groups_config && function_exists( 'jaam_option' ) ) {
			$spec_groups_config = jaam_option( 'shop', 'spec_groups', null );
		}

		$attributes = self::build_attributes( $product );

		// مشخصات نمایشی + ترجمه برچسب‌ها (ابعاد اینچی ← اندازه نمایشگر، عین رفرنس).
		$specs = array();
		foreach ( $attributes as $attribute ) {
			$label = AttributeMapper::translate_label( (string) $attribute['name'] );
			$value = AttributeMapper::attribute_value( $attribute );
			if ( '' === $value ) {
				continue;
			}
			if ( 'ابعاد' === $label && false !== strpos( $value, 'اینچ' ) ) {
				$label = 'اندازه نمایشگر';
			}
			if ( ! isset( $specs[ $label ] ) ) {
				$specs[ $label ] = $value;
			}
		}

		// مشخصات سریع متاباکس (ترکیب با ویژگی‌های ووکامرس؛ ویژگی موجود اولویت دارد).
		$custom_specs = self::meta( $id, '_jaam_custom_specs' );
		$custom_specs = is_array( $custom_specs ) ? $custom_specs : array();
		foreach ( $custom_specs as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key   = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
			$value = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';
			if ( '' === $key || '' === $value || isset( $specs[ $key ] ) ) {
				continue;
			}
			$specs[ $key ] = $value;
		}

		// برند/حافظه/رم استاندارد.
		$brand = AttributeMapper::resolve_brand( $attributes, $category_names, $name, $map );
		if ( isset( $specs['شرکت سازنده'] ) ) {
			$specs['شرکت سازنده'] = $brand;
		}
		$storage_attr = AttributeMapper::find_attribute( $attributes, isset( $map['storage'] ) ? (string) $map['storage'] : '', array( 'حافظه داخلی', 'حافظه', 'ظرفیت', 'storage' ) );
		$ram_attr     = AttributeMapper::find_attribute( $attributes, isset( $map['ram'] ) ? (string) $map['ram'] : '', array( 'حافظه رم', 'رم', 'ram' ) );
		$storage      = AttributeMapper::extract_storage( $specs, $name, AttributeMapper::attribute_value( $storage_attr ) );
		$ram          = AttributeMapper::extract_ram( $specs, $name, AttributeMapper::attribute_value( $ram_attr ) );

		// قیمت و موجودی (تومان).
		$currency = isset( $options['currency'] ) ? (string) $options['currency'] : '';
		if ( '' === $currency && function_exists( 'get_woocommerce_currency' ) ) {
			$currency = (string) get_woocommerce_currency();
		}
		$is_variable = method_exists( $product, 'is_type' ) && $product->is_type( 'variable' );
		$raw_price   = (float) self::call_method( $product, 'get_price', 0 );
		if ( $is_variable ) {
			$variation_min = self::price_variation_min( $product );
			if ( 0 < $variation_min ) {
				$raw_price = $variation_min;
			}
		}
		$price         = self::to_toman( $raw_price, $currency );
		$regular_price = self::to_toman( (float) self::call_method( $product, 'get_regular_price', 0 ), $currency );
		$sale_price    = self::to_toman( (float) self::call_method( $product, 'get_sale_price', 0 ), $currency );

		$stock_status = (string) self::call_method( $product, 'get_stock_status', 'instock' );
		$in_stock     = (bool) self::call_method( $product, 'is_in_stock', 'instock' === $stock_status );

		// حالت استعلامی متاباکس.
		$price_mode    = trim( (string) self::meta( $id, '_jaam_price_mode' ) );
		$force_inquiry = ( 'force_inquiry' === $price_mode );
		$can_order     = ! $force_inquiry && $in_stock && 0 < $price;

		// تصویر شاخص + fallback دسته.
		$image_id = (int) self::call_method( $product, 'get_image_id', 0 );
		if ( 0 === $image_id && function_exists( 'get_post_thumbnail_id' ) ) {
			$image_id = (int) get_post_thumbnail_id( $id );
		}
		$image_url = '';
		if ( $image_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			foreach ( array( 'jaam-product-card', 'woocommerce_thumbnail', 'medium', 'full' ) as $size ) {
				$url = wp_get_attachment_image_url( $image_id, $size );
				if ( $url ) {
					$image_url = (string) $url;
					break;
				}
			}
		}
		$fallback_image    = self::fallback_image_url( $primary_slug, $primary_term_id );
		$image_is_original = '' !== $image_url;
		if ( ! $image_is_original ) {
			$image_url = $fallback_image;
		}

		// رنگ‌ها: ویژگی رنگ ← متغیرها ← متاباکس (ادغام یکتا بر اساس hex).
		$color_attr  = AttributeMapper::find_attribute( $attributes, isset( $map['color'] ) ? (string) $map['color'] : '', array( 'رنگ', 'رنگ بندی', 'رنگ‌بندی', 'color', 'colour' ) );
		$color_names = array();
		if ( null !== $color_attr && isset( $color_attr['terms'] ) && is_array( $color_attr['terms'] ) ) {
			$color_names = $color_attr['terms'];
		}
		if ( $is_variable ) {
			$color_names = array_merge( $color_names, self::variation_color_names( $product, $map ) );
		}
		$meta_colors = self::meta( $id, '_jaam_colors' );
		$meta_colors = is_array( $meta_colors ) ? $meta_colors : array();
		$colors      = AttributeMapper::merge_colors( $color_names, $meta_colors );

		// نام کوتاه/زیرعنوان/گارانتی/اقلام همراه از متاباکس یا خودکار.
		$short_name_meta = trim( (string) self::meta( $id, '_jaam_short_name' ) );
		$short_name      = '' !== $short_name_meta ? $short_name_meta : Normalizer::short_name( $name, $primary_slug );

		$caption_meta      = trim( (string) self::meta( $id, '_jaam_caption' ) );
		$brand_for_caption = $brand;
		$caption           = '' !== $caption_meta ? $caption_meta : self::compute_caption(
			array(
				'name'                  => $name,
				'storage'               => $storage,
				'ram'                   => $ram,
				'category_slug'         => $primary_slug,
				'primary_category_name' => $primary_name,
				'brand'                 => $brand_for_caption,
			)
		);

		$groups = AttributeMapper::group_specs( $specs, is_array( $spec_groups_config ) ? $spec_groups_config : null );
		$groups = self::apply_custom_spec_groups( $groups, $custom_specs, $specs );

		// قرارداد ایندکس (سند فاز ۰ بخش ۴.۴): عنوان + نام کوتاه/کپشن + برند + نامک و SKU
		// + نام و نامک دسته‌ها + نام و مقادیر ویژگی‌ها + مقادیر مشخصات سریع متاباکس.
		$attribute_search_terms = array();
		foreach ( $attributes as $attribute ) {
			$attribute_search_terms[] = (string) $attribute['name'];
			foreach ( (array) $attribute['terms'] as $term_value ) {
				$attribute_search_terms[] = (string) $term_value;
			}
		}
		$search_text = implode(
			' ',
			array_merge(
				array( $name, $short_name, $caption, $brand, $slug, $sku ),
				$category_names,
				$category_slugs,
				$attribute_search_terms,
				array_values( array_map( 'strval', $specs ) )
			)
		);

		return array(
			'id'                  => $id,
			'slug'                => $slug,
			'name'                => $name,
			'short_name'          => $short_name,
			'caption'             => $caption,
			'brand'               => $brand,
			'category'            => $primary_slug,
			'category_slugs'      => $category_slugs,
			'category_names'      => $category_names,
			'primary_category_id' => $primary_term_id,
			'price'               => $price,
			'price_toman'         => $price,
			'regular_price'       => $regular_price,
			'sale_price'          => $sale_price,
			'on_sale'             => ( $sale_price > 0 && $regular_price > $sale_price ) || (bool) self::call_method( $product, 'is_on_sale', false ),
			'currency'            => $currency,
			'image'               => $image_url,
			'fallback_image'      => $fallback_image,
			'image_is_original'   => $image_is_original,
			'in_stock'            => $in_stock,
			'force_inquiry'       => $force_inquiry,
			'can_order'           => $can_order,
			'price_label'         => Normalizer::price_label( $can_order, $in_stock, $price ),
			'colors'              => $colors,
			'storage'             => $storage,
			'ram'                 => $ram,
			'specs'               => $specs,
			'attributes'          => $attributes,
			'groups'              => $groups,
			'details'             => Normalizer::details_summary( $specs, $storage, $ram ),
			'warranty'            => trim( (string) self::meta( $id, '_jaam_warranty' ) ),
			'in_box'              => trim( (string) self::meta( $id, '_jaam_in_box' ) ),
			'sku'                 => $sku,
			'url'                 => $permalink,
			'featured'            => (bool) self::call_method( $product, 'is_featured', false ),
			'search_index'        => Normalizer::normalize_search( $search_text ),
		);
	}

	/**
	 * محصولات مشابه از روی نامزدهای هم‌خانواده (عین relatedProducts رفرنس):
	 * حذف خود محصول و محصولات بدون تصویر اصلی، حذف تکراری بر اساس تصویر،
	 * مرتب‌سازی «هم‌دسته ← قابل‌سفارش ← هم‌برند» و سقف ۸.
	 * محدوده خانواده (دسته مادر) را فراخواننده با کوئری تعیین می‌کند.
	 *
	 * @param array<int,array<string,mixed>> $candidates DTOهای نامزد
	 * @param array<string,mixed>            $current    DTO محصول جاری
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Related from.
	 *
	 * @param array<mixed> $candidates Candidates.
	 * @param array<mixed> $current Current.
	 * @return array<mixed>
	 */
	public static function related_from( array $candidates, array $current ): array {
		$self_id    = (int) ( $current['id'] ?? 0 );
		$self_cat   = (string) ( $current['category'] ?? '' );
		$self_brand = trim( (string) ( $current['brand'] ?? '' ) );

		$pool = array();
		foreach ( $candidates as $dto ) {
			if ( ! is_array( $dto ) || (int) ( $dto['id'] ?? 0 ) === $self_id ) {
				continue;
			}
			if ( empty( $dto['image_is_original'] ) ) {
				continue;
			}
			// موقعیت اصلی برای مرتب‌سازی پایدار (عین ثبات Array.sort در JS رفرنس).
			$dto['_jaam_related_pos'] = count( $pool );
			$pool[]                   = $dto;
		}

		usort(
			$pool,
			static function ( array $a, array $b ) use ( $self_cat, $self_brand ): int {
				$same_cat = ( (string) ( $a['category'] ?? '' ) === $self_cat ? 1 : 0 ) <=> ( (string) ( $b['category'] ?? '' ) === $self_cat ? 1 : 0 );
				if ( 0 !== $same_cat ) {
					return -$same_cat;
				}
				$can_a = ! empty( $a['can_order'] ) ? 1 : 0;
				$can_b = ! empty( $b['can_order'] ) ? 1 : 0;
				if ( $can_a !== $can_b ) {
					return $can_b <=> $can_a;
				}
				if ( '' !== $self_brand ) {
					$brand_a = ( trim( (string) ( $a['brand'] ?? '' ) ) === $self_brand ) ? 1 : 0;
					$brand_b = ( trim( (string) ( $b['brand'] ?? '' ) ) === $self_brand ) ? 1 : 0;
					if ( $brand_a !== $brand_b ) {
						return $brand_b <=> $brand_a;
					}
				}
				// تساوی کامل ← ترتیب ورودی (مرتب‌سازی پایدار JS).
				return (int) $a['_jaam_related_pos'] <=> (int) $b['_jaam_related_pos'];
			}
		);

		$out         = array();
		$seen_images = array();
		foreach ( $pool as $dto ) {
			$image = trim( (string) ( $dto['image'] ?? '' ) );
			if ( '' !== $image ) {
				if ( isset( $seen_images[ $image ] ) ) {
					continue;
				}
				$seen_images[ $image ] = true;
			}
			unset( $dto['_jaam_related_pos'] );
			$out[] = $dto;
			if ( count( $out ) >= 8 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * گروه‌های دستی مشخصات سریع متاباکس روی گروه‌بندی خودکار سوار می‌شوند:
	 * کلید مشخصات سریع اگر گروهش در خروجی نیست، در همان گروه (پیش از «سایر»)
	 * قرار می‌گیرد تا گروه‌بندی دستی مدیر حفظ شود.
	 */
	/**
	 * Apply custom spec groups.
	 *
	 * @param array<mixed> $groups Groups.
	 * @param array<mixed> $custom_specs Custom specs.
	 * @param array<mixed> $specs Specs.
	 * @return array<mixed>
	 */
	private static function apply_custom_spec_groups( array $groups, array $custom_specs, array $specs ): array {
		$grouped = array();
		foreach ( $groups as $group ) {
			foreach ( $group['keys'] as $key ) {
				$grouped[ $key ] = $group['name'];
			}
		}

		foreach ( $custom_specs as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key        = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
			$group_name = isset( $row['group'] ) ? trim( (string) $row['group'] ) : '';
			if ( '' === $key || '' === $group_name || ! isset( $specs[ $key ] ) ) {
				continue;
			}
			if ( isset( $grouped[ $key ] ) && $grouped[ $key ] === $group_name ) {
				continue;
			}
			// کلید را از گروه فعلی برمی‌داریم و به گروه دستی می‌بریم.
			foreach ( $groups as $index => $group ) {
				$pos = array_search( $key, $group['keys'], true );
				if ( false !== $pos ) {
					array_splice( $groups[ $index ]['keys'], $pos, 1 );
				}
			}
			$placed = false;
			foreach ( $groups as $index => $group ) {
				if ( $group['name'] === $group_name ) {
					$groups[ $index ]['keys'][] = $key;
					$placed                     = true;
					break;
				}
			}
			if ( ! $placed ) {
				// گروه جدید درست پیش از «سایر مشخصات» (یا در انتها) درج می‌شود.
				$insert_at = count( $groups );
				foreach ( $groups as $index => $group ) {
					if ( 'سایر مشخصات' === $group['name'] ) {
						$insert_at = $index;
						break;
					}
				}
				array_splice(
					$groups,
					$insert_at,
					0,
					array(
						array(
							'name' => $group_name,
							'keys' => array( $key ),
						),
					)
				);
			}
			$grouped[ $key ] = $group_name;
		}

		// گروه‌های خالی‌شده حذف می‌شوند.
		return array_values(
			array_filter(
				$groups,
				static function ( array $group ): bool {
					return ! empty( $group['keys'] );
				}
			)
		);
	}
}
