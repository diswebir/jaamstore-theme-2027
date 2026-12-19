<?php
/**
 * هارنس وردپرس جعلی برای تست‌های یکپارچه (بدون نصب وردپرس واقعی).
 *
 * استاب‌های تکمیلی توابع وردپرس + موتور WP_Query جعلی روی فروشگاه داده‌ای
 * درون‌حافظه‌ای. تست‌ها روی همین هارنس مسیر واقعی قالب را تمرین می‌کنند:
 * فعال‌سازی (Bootstrap)، ساخت برگه‌های سیستمی، مسیریابی فارسی، ایندکس و
 * جستجو، پنل ۷ تب و Zero Gutenberg. همه کوئری‌های WP_Query ضبط می‌شوند تا
 * نبود posts_per_page=-1 در مسیر کاتالوگ قابل اثبات باشد.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

/* -------------------------------------------------------------------------
 * فروشگاه داده جعلی
 * ---------------------------------------------------------------------- */

$GLOBALS['jaam_fake_posts'] = $GLOBALS['jaam_fake_posts'] ?? [];
$GLOBALS['jaam_fake_post_terms'] = $GLOBALS['jaam_fake_post_terms'] ?? [];
$GLOBALS['jaam_fake_terms'] = $GLOBALS['jaam_fake_terms'] ?? [
	10 => [ 'term_id' => 10, 'slug' => 'mobile', 'name' => 'موبایل', 'parent' => 0 ],
	11 => [ 'term_id' => 11, 'slug' => 'apple-phone', 'name' => 'گوشی اپل', 'parent' => 10 ],
	12 => [ 'term_id' => 12, 'slug' => 'samsung-phone', 'name' => 'گوشی سامسونگ', 'parent' => 10 ],
	13 => [ 'term_id' => 13, 'slug' => 'watch', 'name' => 'ساعت هوشمند', 'parent' => 0 ],
	14 => [ 'term_id' => 14, 'slug' => 'handsf', 'name' => 'هندزفری', 'parent' => 0 ],
	15 => [ 'term_id' => 15, 'slug' => 'xiaomi-phone', 'name' => 'گوشی شیائومی', 'parent' => 10 ],
	16 => [ 'term_id' => 16, 'slug' => 'poco-phone', 'name' => 'گوشی پوکو', 'parent' => 15 ],
	17 => [ 'term_id' => 17, 'slug' => 'apple-macbook', 'name' => 'مک‌بوک', 'parent' => 0 ],
];
$GLOBALS['jaam_fake_pages'] = $GLOBALS['jaam_fake_pages'] ?? [];
$GLOBALS['jaam_fake_queries'] = $GLOBALS['jaam_fake_queries'] ?? [];
$GLOBALS['jaam_fake_hooks'] = $GLOBALS['jaam_fake_hooks'] ?? [ 'actions' => [], 'filters' => [] ];
$GLOBALS['jaam_fake_transients'] = $GLOBALS['jaam_fake_transients'] ?? [];
$GLOBALS['jaam_fake_next_page_id'] = $GLOBALS['jaam_fake_next_page_id'] ?? 9000;

/** ثبت محصول جعلی در فروشگاه داده (برای WP_Query و wc_get_product). */
function jaam_fake_add_post( int $id, string $type, string $status, string $slug, int $date_ts, array $term_ids = [] ): void {
	$GLOBALS['jaam_fake_posts'][ $id ] = [
		'ID' => $id,
		'post_type' => $type,
		'post_status' => $status,
		'post_name' => $slug,
		'post_date_ts' => $date_ts,
		'post_date' => gmdate( 'Y-m-d H:i:s', $date_ts ),
	];
	$GLOBALS['jaam_fake_post_terms'][ $id ] = $term_ids;
}

/** آی‌دی ترم به‌همراه همه زیردسته‌ها (include_children). */
function jaam_fake_term_ids_with_children( array $term_ids ): array {
	$all = [];
	$stack = array_map( 'intval', $term_ids );
	while ( $stack ) {
		$id = array_pop( $stack );
		if ( isset( $all[ $id ] ) ) {
			continue;
		}
		$all[ $id ] = true;
		foreach ( $GLOBALS['jaam_fake_terms'] as $term ) {
			if ( (int) $term['parent'] === $id ) {
				$stack[] = (int) $term['term_id'];
			}
		}
	}
	return array_keys( $all );
}

/** شئ ترم از روی رجیستری. */
function jaam_fake_term_object( array $term ) {
	$obj = new stdClass();
	$obj->term_id = (int) $term['term_id'];
	$obj->slug = (string) $term['slug'];
	$obj->name = (string) $term['name'];
	$obj->parent = (int) $term['parent'];
	// count/taxonomy هم مثل وردپرس واقعی روی آبجکت ترم هست (فاز ۴ برای «بدون محصول» لازم دارد).
	$obj->count = (int) ( $term['count'] ?? 0 );
	$obj->taxonomy = (string) ( $term['taxonomy'] ?? 'product_cat' );
	return $obj;
}

/* -------------------------------------------------------------------------
 * موتور WP_Query جعلی (زیرمجموعه مورد نیاز قالب)
 * ---------------------------------------------------------------------- */

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {

		/** @var int[] */
		public $posts = [];

		/** @var int */
		public $found_posts = 0;

		/** @var array */
		private $args;

		public function __construct( $args = [] ) {
			$this->args = is_array( $args ) ? $args : [];
			$GLOBALS['jaam_fake_queries'][] = $this->args;
			$this->run();
		}

		private function meta_value( int $id, string $key ) {
			$meta = $GLOBALS['jaam_test_meta'][ $id ] ?? [];
			return $meta[ $key ] ?? null;
		}

		private function clause_matches( int $id, array $clause ): bool {
			$key = (string) ( $clause['key'] ?? '' );
			$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );
			$value = $this->meta_value( $id, $key );

			if ( 'NOT EXISTS' === $compare ) {
				return null === $value;
			}
			if ( 'EXISTS' === $compare ) {
				return null !== $value;
			}
			if ( null === $value ) {
				return false;
			}
			$expected = $clause['value'] ?? '';
			switch ( $compare ) {
				case 'LIKE':
					return false !== strpos( (string) $value, (string) $expected );
				case '!=':
					return (string) $value !== (string) $expected;
				case '>=':
					return (float) $value >= (float) $expected;
				case '<=':
					return (float) $value <= (float) $expected;
				case '>':
					return (float) $value > (float) $expected;
				case '<':
					return (float) $value < (float) $expected;
				default:
					return (string) $value === (string) $expected;
			}
		}

		private function meta_query_matches( int $id, array $meta_query ): bool {
			foreach ( $meta_query as $key => $clause ) {
				if ( 'relation' === $key || ! is_array( $clause ) ) {
					continue;
				}
				if ( ! $this->clause_matches( $id, $clause ) ) {
					return false;
				}
			}
			return true;
		}

		private function tax_query_matches( int $id, array $tax_query ): bool {
			foreach ( $tax_query as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}
				$terms = (array) ( $clause['terms'] ?? [] );
				$field = (string) ( $clause['field'] ?? 'term_id' );
				$include_children = ! empty( $clause['include_children'] );

				if ( 'slug' === $field ) {
					$ids = [];
					foreach ( $GLOBALS['jaam_fake_terms'] as $term ) {
						if ( in_array( (string) $term['slug'], array_map( 'strval', $terms ), true ) ) {
							$ids[] = (int) $term['term_id'];
						}
					}
					$terms = $ids;
				}
				$terms = array_map( 'intval', $terms );
				if ( $include_children ) {
					$terms = jaam_fake_term_ids_with_children( $terms );
				}
				$product_terms = array_map( 'intval', (array) ( $GLOBALS['jaam_fake_post_terms'][ $id ] ?? [] ) );
				if ( ! array_intersect( $terms, $product_terms ) ) {
					return false;
				}
			}
			return true;
		}

		private function run(): void {
			$args = $this->args;
			$rows = array_values( (array) $GLOBALS['jaam_fake_posts'] );

			$post_type = $args['post_type'] ?? 'post';
			$post_types = is_array( $post_type ) ? $post_type : [ $post_type ];
			$status = $args['post_status'] ?? 'publish';

			$rows = array_filter(
				$rows,
				static function ( $post ) use ( $post_types, $status ) {
					return in_array( $post['post_type'], $post_types, true ) && $post['post_status'] === $status;
				}
			);

			if ( isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
				$rows = array_filter( $rows, fn( $post ) => $this->meta_query_matches( (int) $post['ID'], $args['meta_query'] ) );
			}

			// meta_key + orderby متا یعنی INNER JOIN روی متا (حذف بدون متا) — رفتار واقعی WP.
			if ( ! empty( $args['meta_key'] ) ) {
				$mk = (string) $args['meta_key'];
				$rows = array_filter( $rows, fn( $post ) => null !== $this->meta_value( (int) $post['ID'], $mk ) );
			}

			if ( isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ) {
				$rows = array_filter( $rows, fn( $post ) => $this->tax_query_matches( (int) $post['ID'], $args['tax_query'] ) );
			}

			if ( ! empty( $args['post__not_in'] ) && is_array( $args['post__not_in'] ) ) {
				$excluded = array_map( 'intval', $args['post__not_in'] );
				$rows = array_filter( $rows, static fn( $post ) => ! in_array( (int) $post['ID'], $excluded, true ) );
			}

			if ( ! empty( $args['post_name__in'] ) && is_array( $args['post_name__in'] ) ) {
				$names = array_map( 'strval', $args['post_name__in'] );
				$rows = array_filter( $rows, static fn( $post ) => in_array( (string) $post['post_name'], $names, true ) );
			}

			// فاز ۵: فهرست دستی ریل‌ها (post__in) — فیلتر + ترتیب پنل با orderby=post__in.
			if ( ! empty( $args['post__in'] ) && is_array( $args['post__in'] ) ) {
				$listed = array_map( 'intval', $args['post__in'] );
				$rows = array_filter( $rows, static fn( $post ) => in_array( (int) $post['ID'], $listed, true ) );
			}

			$rows = array_values( $rows );

			// مرتب‌سازی.
			$orderby = $args['orderby'] ?? 'date';
			$order = strtoupper( (string) ( $args['order'] ?? 'DESC' ) );
			if ( is_array( $orderby ) ) {
				$meta_key = (string) ( $args['meta_key'] ?? '' );
				$first = $orderby;
				reset( $first );
				$dir = strtoupper( (string) ( current( $first ) ?: 'DESC' ) );
				$numeric = false !== strpos( (string) key( $first ), 'num' );
				usort(
					$rows,
					function ( $a, $b ) use ( $meta_key, $dir, $numeric ) {
						$va = $this->meta_value( (int) $a['ID'], $meta_key );
						$vb = $this->meta_value( (int) $b['ID'], $meta_key );
						$cmp = $numeric ? ( (float) $va <=> (float) $vb ) : strcmp( (string) $va, (string) $vb );
						if ( 0 !== $cmp ) {
							return 'ASC' === $dir ? $cmp : -$cmp;
						}
						return (int) $b['post_date_ts'] <=> (int) $a['post_date_ts'];
					}
				);
			} elseif ( 'ID' === $orderby ) {
				usort( $rows, static fn( $a, $b ) => ( (int) $a['ID'] <=> (int) $b['ID'] ) * ( 'ASC' === $order ? 1 : -1 ) );
			} elseif ( 'post__in' === $orderby ) {
				$position = array_flip( array_map( 'intval', (array) ( $args['post__in'] ?? [] ) ) );
				usort( $rows, static fn( $a, $b ) => ( $position[ (int) $a['ID'] ] ?? PHP_INT_MAX ) <=> ( $position[ (int) $b['ID'] ] ?? PHP_INT_MAX ) );
			} else {
				// date پیش‌فرض نزولی.
				usort( $rows, static fn( $a, $b ) => ( (int) $b['post_date_ts'] <=> (int) $a['post_date_ts'] ) * ( 'ASC' === $order ? -1 : 1 ) );
			}

			$this->found_posts = count( $rows );

			$per_page = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 10;
			if ( $per_page < 0 ) {
				$ids = array_map( static fn( $post ) => (int) $post['ID'], $rows );
			} elseif ( isset( $args['offset'] ) ) {
				$ids = array_map( static fn( $post ) => (int) $post['ID'], array_slice( $rows, (int) $args['offset'], $per_page ) );
			} else {
				$paged = max( 1, (int) ( $args['paged'] ?? 1 ) );
				$ids = array_map( static fn( $post ) => (int) $post['ID'], array_slice( $rows, ( $paged - 1 ) * $per_page, $per_page ) );
			}
			$this->posts = $ids;
		}
	}
}

/* -------------------------------------------------------------------------
 * محصول ووکامرس جعلی (هم‌قرارداد با WC_Product، فرم آرایه‌ای ویژگی‌ها)
 * ---------------------------------------------------------------------- */

if ( ! class_exists( 'JaamFakeWCProduct' ) ) {
	class JaamFakeWCProduct {

		/** @var array<string,mixed> */
		private $data;

		public function __construct( array $data = [] ) {
			$this->data = array_merge(
				[
					'id' => 1,
					'name' => 'محصول نمونه',
					'slug' => 'sample',
					'sku' => 'SKU1',
					'type' => 'simple',
					'price' => '100000',
					'regular_price' => '100000',
					'sale_price' => '',
					'in_stock' => true,
					'stock_status' => 'instock',
					'attributes' => [],
					'category_ids' => [],
					'children' => [],
					'variations' => [],
					'parent_id' => 0,
					'on_sale' => false,
					'featured' => false,
					'image_id' => 0,
				],
				$data
			);
		}

		public function get_id() { return $this->data['id']; }
		public function get_name() { return $this->data['name']; }
		public function get_title() { return $this->data['name']; }
		public function get_slug() { return $this->data['slug']; }
		public function get_sku() { return $this->data['sku']; }
		public function get_permalink() { return 'https://example.test/product/' . $this->data['id']; }
		public function get_category_ids() { return $this->data['category_ids']; }
		public function get_attributes() { return $this->data['attributes']; }
		public function is_type( $type ) { return $this->data['type'] === $type; }
		public function get_price() { return $this->data['price']; }
		public function get_regular_price() { return $this->data['regular_price']; }
		public function get_sale_price() { return $this->data['sale_price']; }
		public function is_in_stock() { return $this->data['in_stock']; }
		public function get_stock_status() { return $this->data['stock_status']; }
		public function is_on_sale() { return $this->data['on_sale']; }
		public function is_featured() { return $this->data['featured']; }
		public function get_image_id() { return $this->data['image_id']; }
		public function get_parent_id() { return $this->data['parent_id']; }
		public function get_children() { return $this->data['children']; }
		public function get_available_variations() { return $this->data['variations']; }
	}
}

/* -------------------------------------------------------------------------
 * استاب‌های تکمیلی توابع وردپرس (با گارد function_exists)
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['jaam_fake_hooks']['actions'][ $hook ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['jaam_fake_hooks']['filters'][ $hook ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'remove_action' ) ) {
	function remove_action( $hook, $callback, $priority = 10 ) { return true; }
}
if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter( $hook, $callback, $priority = 10 ) { return true; }
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( '_e' ) ) {
	function _e( $text, $domain = 'default' ) { echo $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) { echo esc_html__( $text, $domain ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) { echo esc_attr__( $text, $domain ); }
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $echo = true ) {
		$result = ( $checked == $current ) ? ' checked="checked"' : '';
		if ( $echo ) { echo $result; }
		return $result;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $echo = true ) {
		$result = ( $selected == $current ) ? ' selected="selected"' : '';
		if ( $echo ) { echo $result; }
		return $result;
	}
}
if ( ! function_exists( 'is_admin' ) ) {
	// پیش‌فرض false (رفتار قبلی هارنس)؛ تست‌ها با $GLOBALS['jaam_fake_is_admin'] کنترلش می‌کنند.
	function is_admin() { return ! empty( $GLOBALS['jaam_fake_is_admin'] ); } // phpcs:ignore
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) { // phpcs:ignore -- پرچم تست برای مسیر رد دسترسی.
		return $GLOBALS['jaam_fake_current_user_can'] ?? true;
	}
}
if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '' ) { throw new RuntimeException( 'wp_die: ' . (string) $message ); }
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) { return 'https://example.test' . ( $path ? '/' . ltrim( (string) $path, '/' ) : '' ); }
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post ) {
		if ( is_object( $post ) && isset( $post->post_name ) ) {
			return 'https://example.test/' . $post->post_name;
		}
		$id = (int) $post;
		if ( isset( $GLOBALS['jaam_fake_posts'][ $id ] ) ) {
			return 'https://example.test/' . $GLOBALS['jaam_fake_posts'][ $id ]['post_name'];
		}
		foreach ( $GLOBALS['jaam_fake_pages'] as $page ) {
			if ( (int) $page['ID'] === $id ) {
				return 'https://example.test/' . $page['post_name'];
			}
		}
		return 'https://example.test/?p=' . $id;
	}
}
if ( ! function_exists( 'get_page_by_path' ) ) {
	function get_page_by_path( $path ) {
		foreach ( $GLOBALS['jaam_fake_pages'] as $page ) {
			if ( $page['post_name'] === (string) $path ) {
				$obj = new stdClass();
				$obj->ID = (int) $page['ID'];
				$obj->post_name = (string) $page['post_name'];
				$obj->post_title = (string) $page['post_title'];
				return $obj;
			}
		}
		return null;
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $data, $wp_error = false ) {
		$id = (int) $GLOBALS['jaam_fake_next_page_id']++;
		$slug = (string) ( $data['post_name'] ?? '' );
		$GLOBALS['jaam_fake_pages'][ $slug ] = [
			'ID' => $id,
			'post_name' => $slug,
			'post_title' => (string) ( $data['post_title'] ?? '' ),
		];
		$GLOBALS['jaam_fake_posts'][ $id ] = [
			'ID' => $id,
			'post_type' => (string) ( $data['post_type'] ?? 'page' ),
			'post_status' => (string) ( $data['post_status'] ?? 'publish' ),
			'post_name' => $slug,
			'post_date_ts' => time(),
		];
		return $id;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return false; }
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = [] ) { return []; }
}
if ( ! function_exists( 'update_post_meta_cache' ) ) {
	function update_post_meta_cache( $ids ) { return true; }
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) { return $GLOBALS['jaam_fake_transients'][ $key ] ?? false; }
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $ttl = 0 ) { $GLOBALS['jaam_fake_transients'][ $key ] = $value; return true; }
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) { unset( $GLOBALS['jaam_fake_transients'][ $key ] ); return true; }
}
if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = [] ) {
		$out = [];
		foreach ( $GLOBALS['jaam_fake_terms'] as $term ) {
			$out[] = jaam_fake_term_object( $term );
		}
		return $out;
	}
}
if ( ! function_exists( 'get_term' ) ) {
	function get_term( $term, $taxonomy = '' ) {
		$id = is_object( $term ) ? (int) $term->term_id : (int) $term;
		return isset( $GLOBALS['jaam_fake_terms'][ $id ] ) ? jaam_fake_term_object( $GLOBALS['jaam_fake_terms'][ $id ] ) : false;
	}
}
if ( ! function_exists( 'get_term_by' ) ) {
	function get_term_by( $field, $value, $taxonomy = '' ) {
		foreach ( $GLOBALS['jaam_fake_terms'] as $term ) {
			if ( 'id' === $field && (int) $term['term_id'] === (int) $value ) {
				return jaam_fake_term_object( $term );
			}
			if ( 'slug' === $field && (string) $term['slug'] === (string) $value ) {
				return jaam_fake_term_object( $term );
			}
		}
		return false;
	}
}
if ( ! function_exists( 'get_taxonomy' ) ) {
	function get_taxonomy( $taxonomy ) { return false; }
}
if ( ! function_exists( 'get_the_terms' ) ) {
	function get_the_terms( $post_id, $taxonomy ) {
		$ids = $GLOBALS['jaam_fake_post_terms'][ (int) $post_id ] ?? [];
		if ( ! $ids ) {
			return false;
		}
		$out = [];
		foreach ( (array) $ids as $tid ) {
			$row = $GLOBALS['jaam_fake_terms'][ (int) $tid ] ?? null;
			if ( ! $row ) {
				continue;
			}
			$obj = new stdClass();
			$obj->term_id = (int) $row['term_id'];
			$obj->name = (string) $row['name'];
			$obj->slug = (string) $row['slug'];
			$obj->taxonomy = (string) $taxonomy;
			$out[] = $obj;
		}
		return $out ?: false;
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = null ) { return ''; }
}
if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
	function get_post_thumbnail_id( $post = null ) { return 0; }
}
if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( $id ) { return ''; }
}
if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	function get_woocommerce_currency() { return 'IRT'; }
}
if ( ! function_exists( 'load_theme_textdomain' ) ) {
	function load_theme_textdomain( $domain, $path = false ) { return true; }
}
if ( ! function_exists( 'add_theme_support' ) ) {
	function add_theme_support( $feature, $args = null ) { return true; }
}
if ( ! function_exists( 'register_nav_menus' ) ) {
	function register_nav_menus( $locations = [] ) { return true; }
}
if ( ! function_exists( 'add_image_size' ) ) {
	function add_image_size( $name, $w = 0, $h = 0, $crop = false ) { return true; }
}
if ( ! function_exists( 'add_editor_style' ) ) {
	function add_editor_style( $stylesheet = false ) { return true; }
}
if ( ! function_exists( 'register_sidebar' ) ) {
	function register_sidebar( $args = [] ) { return 1; }
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) { return $GLOBALS['jaam_fake_bloginfo'][ $show ] ?? 'example.test'; }
}
// بافت جاری برای تست‌های عنوان سند (ThemeSetup::title_parts) — ممیزی ۲۰۲۶.
if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID() { return (int) ( $GLOBALS['jaam_fake_current_id'] ?? 0 ); }
}
if ( ! function_exists( 'is_product' ) ) {
	function is_product() { return ! empty( $GLOBALS['jaam_fake_is_product'] ); }
}
if ( ! function_exists( 'is_404' ) ) {
	function is_404() { return ! empty( $GLOBALS['jaam_fake_is_404'] ); }
}
if ( ! function_exists( 'is_front_page' ) ) {
	function is_front_page() { return ! empty( $GLOBALS['jaam_fake_is_front_page'] ); }
}
if ( ! function_exists( 'is_home' ) ) {
	function is_home() { return ! empty( $GLOBALS['jaam_fake_is_home'] ); }
}
if ( ! function_exists( 'wp_get_theme' ) ) {
	function wp_get_theme() {
		return new class {
			public function exists() { return true; }
			public function get( $field ) { return '1.0.0'; }
		};
	}
}
if ( ! function_exists( 'get_template_directory' ) ) {
	function get_template_directory() { return dirname( __DIR__, 2 ); }
}
if ( ! function_exists( 'get_stylesheet_uri' ) ) {
	function get_stylesheet_uri() { return 'https://example.test/wp-content/themes/jaamstore/style.css'; }
}
if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle, $src = '', $deps = [], $ver = false ) {
		$GLOBALS['jaam_fake_enqueued_styles'][ $handle ] = [ $src, $deps, $ver ];
		return true;
	}
}
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
		$GLOBALS['jaam_fake_enqueued_scripts'][ $handle ] = [ $src, $deps, $ver ];
		return true;
	}
}
if ( ! function_exists( 'wp_dequeue_style' ) ) {
	function wp_dequeue_style( $handle ) {
		$GLOBALS['jaam_fake_dequeued_styles'][] = $handle;
		return true;
	}
}
if ( ! function_exists( 'wp_style_add_data' ) ) {
	function wp_style_add_data( $handle, $key, $value ) { return true; }
}
if ( ! function_exists( 'wp_localize_script' ) ) {
	function wp_localize_script( $handle, $name, $data ) { return true; }
}
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action ) { return 'fake-nonce'; }
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) { // phpcs:ignore -- استاب تست.
		return '<input type="hidden" name="' . $name . '" value="fake-nonce">';
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); } // phpcs:ignore -- استاب تست: رفتار WP برای کامپوننت مسیر کافی است.
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) { return json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); } // phpcs:ignore -- استاب تست.
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action ) { return 'fake-nonce' === (string) $nonce; }
}
if ( ! class_exists( 'JaamFakeJsonResponse' ) ) {
	/** جایگزین wp_die در wp_send_json_*: پاسخ را برای assert در تست حمل می‌کند. */
	class JaamFakeJsonResponse extends RuntimeException {
		/** @param mixed $data */
		public function __construct( public bool $success, public $data, public int $status ) {
			parent::__construct( 'wp_send_json_' . ( $success ? 'success' : 'error' ) );
		}
	}
}
if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null, $status = 200 ) {
		throw new JaamFakeJsonResponse( true, $data, is_int( $status ) ? $status : 200 );
	}
}
if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status = 200 ) {
		throw new JaamFakeJsonResponse( false, $data, is_int( $status ) ? $status : 403 );
	}
}
if ( ! function_exists( 'add_rewrite_rule' ) ) {
	function add_rewrite_rule( $regex, $query, $priority = 'bottom' ) {
		$GLOBALS['jaam_fake_rewrite_rules'][ (string) $regex ] = [
			'query'    => (string) $query,
			'priority' => (string) $priority,
		];
		return true;
	}
}
if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules( $hard = true ) {
		$GLOBALS['jaam_fake_flush_count'] = ( $GLOBALS['jaam_fake_flush_count'] ?? 0 ) + 1;
		return true;
	}
}
if ( ! function_exists( 'dbDelta' ) ) {
	function dbDelta( $queries = '', $execute = true ) {
		$GLOBALS['jaam_fake_dbdelta'][] = is_array( $queries ) ? implode( "\n", $queries ) : (string) $queries;
		// جدول جعلی ساخته‌شده فرض می‌شود تا مسیرهای نصب/خودترمیم تست‌پذیر باشند.
		$GLOBALS['jaam_fake_table_exists'] = true;
		return [];
	}
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type = 'mysql' ) {
		return 'timestamp' === $type ? time() : gmdate( 'Y-m-d H:i:s' );
	}
}
if ( ! function_exists( 'wp_count_posts' ) ) {
	function wp_count_posts( $post_type = 'post' ) {
		$counts = new stdClass();
		foreach ( (array) ( $GLOBALS['jaam_fake_posts'] ?? [] ) as $post ) {
			if ( ( $post['post_type'] ?? '' ) === (string) $post_type ) {
				$status            = (string) ( $post['post_status'] ?? 'publish' );
				$counts->$status   = ( $counts->$status ?? 0 ) + 1;
			}
		}
		if ( ! isset( $counts->publish ) ) {
			$counts->publish = 0;
		}
		return $counts;
	}
}
if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action = -1 ) {
		$nonce = $_REQUEST['_ajax_nonce'] ?? $_POST['_ajax_nonce'] ?? '';
		// مثل WP واقعی: nonce نامعتبر پاسخ را متوقف می‌کند.
		if ( ! wp_verify_nonce( (string) $nonce, (string) $action ) ) {
			throw new JaamFakeJsonResponse( false, [ 'message' => 'invalid nonce' ], 403 );
		}
		return true;
	}
}
if ( ! function_exists( 'wp_enqueue_media' ) ) {
	function wp_enqueue_media() { return true; }
}
if ( ! function_exists( 'get_current_screen' ) ) {
	function get_current_screen() { return null; }
}
if ( ! function_exists( 'add_menu_page' ) ) {
	function add_menu_page( $a, $b, $c, $d, $e = null, $f = null ) { return true; }
}
if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( $a, $b, $c, $d, $e = null ) { return true; }
}
if ( ! function_exists( '__return_false' ) ) {
	function __return_false() { return false; }
}
if ( ! function_exists( '__return_true' ) ) {
	function __return_true() { return true; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) { return $value; }
}

if ( ! function_exists( 'wc_get_order' ) ) {
	/** سفارش جعلی از فروشگاه `$GLOBALS['jaam_fake_orders']` (فاز ۶). */
	function wc_get_order( $order_id ) { // phpcs:ignore
		return $GLOBALS['jaam_fake_orders'][ (int) $order_id ] ?? false;
	}
}

/* -------------------------------------------------------------------------
 * استاب‌های وضعیت سفارش (محور ۱ آماده‌سازی تولید) و دیسپچ دستی هوک‌ها.
 * apply_filters هارنس همچنان هویت است (رفتار قبلی تست‌ها حفظ می‌شود)؛
 * تست‌های تازه با jaam_fake_do_action / jaam_fake_apply_filters صریحاً
 * کال‌بک‌های ثبت‌شده را اجرا می‌کنند.
 * ---------------------------------------------------------------------- */

/** اجرای دستی کال‌بک‌های action ثبت‌شده در هارنس (به ترتیب ثبت). */
function jaam_fake_do_action( string $hook, ...$args ): void {
	foreach ( $GLOBALS['jaam_fake_hooks']['actions'][ $hook ] ?? [] as $callback ) {
		$callback( ...$args );
	}
}

/** اجرای دستی کال‌بک‌های filter ثبت‌شده در هارنس (به ترتیب ثبت). */
function jaam_fake_apply_filters( string $hook, $value, ...$args ) {
	foreach ( $GLOBALS['jaam_fake_hooks']['filters'][ $hook ] ?? [] as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}

if ( ! function_exists( '_n_noop' ) ) {
	/** عین شکل خروجی هسته: آرایهٔ بدون ترجمه با کلیدهای singular/plural/context/domain. */
	function _n_noop( $singular, $plural, $domain = 'default' ) { // phpcs:ignore
		return [ 'singular' => $singular, 'plural' => $plural, 'context' => '', 'domain' => $domain ];
	}
}

if ( ! function_exists( 'register_post_status' ) ) {
	/**
	 * ثبت وضعیت پست در فروشگاه هارنس؛ خروجی آبجکت‌مانند WP_Post_Status.
	 *
	 * @param string $status
	 * @param array  $args
	 * @return object
	 */
	function register_post_status( $status, $args = [] ) { // phpcs:ignore
		$merged = array_merge(
			[
				'label'                     => $status,
				'label_count'               => '',
				'public'                    => false,
				'exclude_from_search'       => null,
				'show_in_admin_all_list'    => null,
				'show_in_admin_status_list' => null,
			],
			is_array( $args ) ? $args : []
		);
		$GLOBALS['jaam_fake_post_statuses'][ $status ] = $merged;
		$obj = new stdClass();
		foreach ( $merged as $key => $value ) {
			$obj->$key = $value;
		}
		$obj->name = $status;
		return $obj;
	}
}

if ( ! function_exists( 'get_post_stati' ) ) {
	/**
	 * وضعیت‌های ثبت‌شدهٔ هارنس با فیلتر روی آرگومان‌ها (public و ...).
	 *
	 * @param array  $args
	 * @param string $output names|objects
	 * @return array
	 */
	function get_post_stati( $args = [], $output = 'names' ) { // phpcs:ignore
		$matched = [];
		foreach ( $GLOBALS['jaam_fake_post_statuses'] ?? [] as $name => $props ) {
			$ok = true;
			foreach ( (array) $args as $key => $value ) {
				if ( ( $props[ $key ] ?? null ) !== $value ) {
					$ok = false;
					break;
				}
			}
			if ( ! $ok ) {
				continue;
			}
			if ( 'objects' === $output ) {
				$obj = new stdClass();
				foreach ( $props as $k => $v ) {
					$obj->$k = $v;
				}
				$obj->name = $name;
				$matched[ $name ] = $obj;
			} else {
				$matched[] = $name;
			}
		}
		return $matched;
	}
}

if ( ! function_exists( 'wc_get_order_statuses' ) ) {
	/**
	 * وضعیت‌های پیش‌فرض ووکامرس + فیلتر wc_order_statuses (دیسپچ دستی هارنس).
	 *
	 * @return array<string,string>
	 */
	function wc_get_order_statuses() { // phpcs:ignore
		$statuses = [
			'wc-pending'    => 'Pending payment',
			'wc-processing' => 'Processing',
			'wc-on-hold'    => 'On hold',
			'wc-completed'  => 'Completed',
			'wc-cancelled'  => 'Cancelled',
			'wc-refunded'   => 'Refunded',
			'wc-failed'     => 'Failed',
		];
		return jaam_fake_apply_filters( 'wc_order_statuses', $statuses );
	}
}

if ( ! function_exists( 'wp_dequeue_script' ) ) {
	/** ثبت هندل‌های dequeue شده برای assertion تست‌های هرس فرانت. */
	function wp_dequeue_script( $handle ) { // phpcs:ignore
		$GLOBALS['jaam_fake_dequeued_scripts'][] = $handle;
		return true;
	}
}

if ( ! function_exists( 'is_shop' ) ) {
	function is_shop() { return ! empty( $GLOBALS['jaam_fake_is_shop'] ); } // phpcs:ignore
}
if ( ! function_exists( 'is_product_category' ) ) {
	function is_product_category() { return ! empty( $GLOBALS['jaam_fake_is_product_category'] ); } // phpcs:ignore
}
if ( ! function_exists( 'is_product_tag' ) ) {
	function is_product_tag() { return ! empty( $GLOBALS['jaam_fake_is_product_tag'] ); } // phpcs:ignore
}
if ( ! function_exists( 'is_cart' ) ) {
	function is_cart() { return ! empty( $GLOBALS['jaam_fake_is_cart'] ); } // phpcs:ignore
}
if ( ! function_exists( 'is_checkout' ) ) {
	function is_checkout() { return ! empty( $GLOBALS['jaam_fake_is_checkout'] ); } // phpcs:ignore
}
if ( ! function_exists( 'is_account_page' ) ) {
	function is_account_page() { return ! empty( $GLOBALS['jaam_fake_is_account_page'] ); } // phpcs:ignore
}
if ( ! function_exists( 'get_post' ) ) {
	/** پست جعلی از فروشگاه پست‌های هارنس. */
	function get_post( $post ) { // phpcs:ignore
		$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;
		if ( ! isset( $GLOBALS['jaam_fake_posts'][ $id ] ) ) {
			return null;
		}
		$row = $GLOBALS['jaam_fake_posts'][ $id ];
		$obj = new stdClass();
		$obj->ID = (int) $row['ID'];
		$obj->post_type = (string) $row['post_type'];
		$obj->post_status = (string) $row['post_status'];
		$obj->post_name = (string) $row['post_name'];
		$obj->post_date = (string) ( $row['post_date'] ?? gmdate( 'Y-m-d H:i:s', (int) ( $row['post_date_ts'] ?? 0 ) ) );
		$obj->post_excerpt = '';
		$obj->post_content = '';
		return $obj;
	}
}

/** تصفير همه فروشگاه‌های جعلی بین تست‌ها. */
function jaam_fake_reset_state(): void {
	$GLOBALS['jaam_fake_posts'] = [];
	$GLOBALS['jaam_fake_post_terms'] = [];
	$GLOBALS['jaam_fake_terms'] = [];
	$GLOBALS['jaam_fake_pages'] = [];
	$GLOBALS['jaam_fake_queries'] = [];
	$GLOBALS['jaam_fake_hooks'] = [ 'actions' => [], 'filters' => [] ];
	$GLOBALS['jaam_fake_transients'] = [];
	$GLOBALS['jaam_fake_enqueued_styles'] = [];
	$GLOBALS['jaam_fake_enqueued_scripts'] = [];
	$GLOBALS['jaam_fake_dequeued_styles'] = [];
	$GLOBALS['jaam_test_meta'] = [];
	$GLOBALS['jaam_test_term_meta'] = [];
	$GLOBALS['jaam_test_products'] = [];
	$GLOBALS['jaam_test_options'] = [];
	$GLOBALS['jaam_fake_orders'] = [];
	$GLOBALS['jaam_fake_next_page_id'] = 9000;
	$GLOBALS['jaam_fake_dbdelta'] = [];
	$GLOBALS['jaam_fake_table_exists'] = false;
	$GLOBALS['jaam_fake_flush_count'] = 0;
	$GLOBALS['jaam_fake_rewrite_rules'] = [];
	unset( $GLOBALS['wpdb'] );
	$GLOBALS['jaam_fake_bloginfo'] = [];
	$GLOBALS['jaam_fake_current_id'] = 0;
	$GLOBALS['jaam_fake_is_product'] = false;
	$GLOBALS['jaam_fake_is_404'] = false;
	$GLOBALS['jaam_fake_is_front_page'] = false;
	$GLOBALS['jaam_fake_is_home'] = false;
	$GLOBALS['jaam_fake_post_statuses'] = [];
	$GLOBALS['jaam_fake_dequeued_scripts'] = [];
	$GLOBALS['jaam_fake_is_admin'] = false;
	$GLOBALS['jaam_fake_is_shop'] = false;
	$GLOBALS['jaam_fake_is_product_category'] = false;
	$GLOBALS['jaam_fake_is_product_tag'] = false;
	$GLOBALS['jaam_fake_is_cart'] = false;
	$GLOBALS['jaam_fake_is_checkout'] = false;
	$GLOBALS['jaam_fake_is_account_page'] = false;
	// memo درون‌پردازه‌ای کش فرانت (فاز ۸) هم باید بین تست‌ها پاک شود.
	if ( class_exists( '\\JaamStore\\Setup\\FrontCache' ) ) {
		\JaamStore\Setup\FrontCache::flush_all();
	}
}
