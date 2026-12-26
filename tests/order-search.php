<?php
/** Standalone regression coverage for theme-native CPT/HPOS order tracking-code search. */
declare(strict_types=1);

if ( ! function_exists( '__' ) ) {
	function __( string $text ): string {
		return $text;
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( mixed $value ): int {
		return abs( (int) $value );
	}
}

final class JaamTestWpdb {
	public string $postmeta = 'wp_postmeta';
	public string $posts    = 'wp_posts';
	/** @var array<int,string> */
	public array $calls = array();
	/** @var array<int,string> */
	public array $col_result = array();

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( string $query, mixed ...$args ): string {
		$index = 0;
		$sql   = (string) preg_replace_callback(
			'/%s/',
			static function () use ( &$index, $args ): string {
				$value = (string) ( $args[ $index++ ] ?? '' );
				return "'" . addslashes( $value ) . "'";
			},
			$query
		);
		$this->calls[] = $sql;
		return $sql;
	}

	/** @return array<int,string> */
	public function get_col( string $sql ): array {
		$this->calls[] = 'GET_COL:' . $sql;
		return $this->col_result;
	}
}

final class JaamTestOrdersQuery {
	/** @var array<string,string> */
	public array $tables;

	/** @param array<string,string> $tables */
	public function __construct( array $tables ) {
		$this->tables = $tables;
	}

	public function get_table_name( string $key ): string {
		return $this->tables[ $key ] ?? '';
	}
}

$GLOBALS['wpdb'] = new JaamTestWpdb();

require __DIR__ . '/../wp-content/themes/jaamstore/inc/Catalog/Normalizer.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Commerce/Orders.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Admin/MetaBoxes/OrderAdminColumns.php';

use JaamStore\Admin\MetaBoxes\OrderAdminColumns;
use JaamStore\Commerce\Orders;

$checks = 0;
$expect = static function ( bool $condition, string $message ) use ( &$checks ): void {
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};

$expect( OrderAdminColumns::normalize_term( '  jm۳۱۸۸۸abc٠٩  ' ) === 'JM31888ABC09', 'normalizes Persian/Arabic digits, spaces and case' );
$expect( OrderAdminColumns::search_fields( array( '_billing_email' ) ) === array( '_billing_email', Orders::META ), 'appends tracking meta key' );
$expect( OrderAdminColumns::search_fields( array( '_billing_email', Orders::META ) ) === array( '_billing_email', Orders::META ), 'does not duplicate tracking meta key' );
$expect( OrderAdminColumns::search_fields( 'invalid' ) === array( Orders::META ), 'guards against non-array filter input' );
$expect( OrderAdminColumns::admin_search_filters( null ) === array( 'jaam_tracking' => 'کد پیگیری جم استور' ), 'registers HPOS search filter safely' );

$valid_query = new JaamTestOrdersQuery(
	array(
		'orders' => 'wp_wc_orders',
		'meta'   => 'wp_wc_orders_meta',
	)
);
$expect( OrderAdminColumns::hpos_tracking_where( 'orig', 'JM123', 'order_id', $valid_query ) === 'orig', 'ignores unrelated HPOS search filters' );
$expect( OrderAdminColumns::hpos_tracking_where( 'orig', '   ', 'jaam_tracking', $valid_query ) === '1=0', 'empty HPOS tracking term fails closed' );
$hpos_where = OrderAdminColumns::hpos_tracking_where( '', '  jm۳۱۸۸۸  ', 'jaam_tracking', $valid_query );
$expect( str_contains( $hpos_where, '`wp_wc_orders`.id IN' ) && str_contains( $hpos_where, "meta_key = '_jaam_tracking'" ) && str_contains( $hpos_where, '%JM31888%' ), 'generates prepared HPOS tracking subquery with normalized digits' );

$bad_query = new JaamTestOrdersQuery(
	array(
		'orders' => 'wp_wc_orders; DROP TABLE x',
		'meta'   => 'wp_wc_orders_meta',
	)
);
$expect( OrderAdminColumns::hpos_tracking_where( '', 'JM123', 'jaam_tracking', $bad_query ) === '1=0', 'rejects invalid SQL table identifier' );

$fts_clauses = array( 'where' => "1=1 AND (wp_wc_orders.type = 'shop_order') AND (fts_addresses.order_id IS NOT NULL OR fts_items.order_id IS NOT NULL)" );
$patched     = OrderAdminColumns::hpos_fts_clauses(
	$fts_clauses,
	$valid_query,
	array(
		'search_filter' => 'all',
		's'             => 'jm۳۱۸۸۸',
	)
);
$expect( str_contains( (string) $patched['where'], '(fts_addresses.order_id IS NOT NULL OR `wp_wc_orders`.id IN' ), 'injects parenthesized tracking fallback when HPOS FTS bypasses meta keys' );
$expect( str_contains( (string) $patched['where'], 'OR fts_items.order_id IS NOT NULL)' ), 'preserves surrounding HPOS FTS OR clauses' );
$expect( OrderAdminColumns::hpos_fts_clauses( $fts_clauses, $valid_query, array( 'search_filter' => 'products', 's' => 'JM31888' ) ) === $fts_clauses, 'does not touch HPOS FTS query for unrelated filter' );
$no_fts = array( 'where' => '1=1 AND (wp_wc_orders.id IN (SELECT order_id FROM wp_wc_orders_meta))' );
$expect( OrderAdminColumns::hpos_fts_clauses( $no_fts, $valid_query, array( 'search_filter' => 'all', 's' => 'JM31888' ) ) === $no_fts, 'leaves non-FTS HPOS query untouched' );

$GLOBALS['wpdb']->calls      = array();
$GLOBALS['wpdb']->col_result = array( '31888' );
$expect( OrderAdminColumns::cpt_search_results( array( 10 ), 'JM۳۱۸۸۸', array( Orders::META ) ) === array( 10, 31888 ), 'CPT search merges Persian-digit tracking matches' );
$calls_after = count( $GLOBALS['wpdb']->calls );
$expect( OrderAdminColumns::cpt_search_results( array( 10 ), 'JM31888', array( Orders::META ) ) === array( 10 ), 'CPT search skips extra SQL for already-normalized term' );
$expect( count( $GLOBALS['wpdb']->calls ) === $calls_after, 'zero extra SQL executed for normalized CPT term' );
$expect( OrderAdminColumns::cpt_search_results( array( 10 ), 'JM۳۱۸۸۸', array( '_billing_email' ) ) === array( 10 ), 'CPT search respects removed tracking meta key' );

echo "{$checks} order search checks passed\n";
