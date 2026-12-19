# JS-P6-T34 probe record — coupon/fee/shipping/gates (builder C)

Source-verified on pinned WooCommerce 11.3.2.

- `wc_update_coupon_usage_counts($order_id)`:
  `includes/wc-order-functions.php:1031`; recorded flag makes
  the increment exactly-once; cancelled transition returns it.
- REST coupon pre-insert guard:
  `woocommerce_rest_pre_insert_{post_type}_object`
  (`includes/rest-api/Controllers/Version2/class-wc-rest-coupons-v2-controller.php:363`),
  i.e. `woocommerce_rest_pre_insert_shop_coupon_object`;
  returning WP_Error rejects with zero change.
- Store API: `woocommerce_store_api_checkout_order_processed`
  fires in `src/StoreApi/Routes/V1/Checkout.php:709` after the
  pending transition; lock release point for the coupon lock.
- Classic cart coupon validity/message filters:
  `woocommerce_coupon_is_valid` (bool) +
  `woocommerce_coupon_error` (message) — aggregate reason is
  recorded per request and mapped to the catalog message.
- NOT live-verified here: cross-surface coupon race with cap 1,
  guest per-user counting on HPOS+compat fixtures, discount
  drift after calculate_totals, admin search/bulk hooks live.
