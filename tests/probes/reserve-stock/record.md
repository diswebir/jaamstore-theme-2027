# JS-P6-T32 probe record — reserve/status/analytics (builder C)

Source-verified on pinned WooCommerce 11.3.2 (wordpress-test tree);
live concurrency/clock items remain integration evidence, not
claimed here.

- `wc_reserve_stock_for_order($order)` /
  `wc_release_stock_for_order($order)`:
  `includes/wc-stock-functions.php:457,488`. Release hooks:
  cancelled/failed/completed/processing/on-hold @11 (same file).
- Per-order hold minutes filter exists:
  `woocommerce_order_hold_stock_minutes($minutes,$order)` in
  `src/Checkout/Helpers/ReserveStock.php:136`; the global
  `woocommerce_hold_stock_minutes` option is only the input
  default (`wc-stock-functions.php:473`), so core filters per
  Jaam mode-1 order and never writes the global option.
- Reserved-stock counting filter
  `woocommerce_reserved_stock_order_statuses` referenced at
  `wc-stock-functions.php:428`; core adds `wc-jaam-awaiting`.
- Shortage throws `ReserveStockException` (ReserveStock.php
  reserve loop); OrderCreator aborts publication on it.
- NOT live-verified here: atomic check+insert under parallel
  requests, checkout-draft counting, analytics exclusion,
  lock-duration under load. Integration must run these.
