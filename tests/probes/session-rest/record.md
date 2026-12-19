# JS-P6-T33 probe record — session/nonce/email (builder C slice)

Source-verified on pinned WooCommerce 11.3.2; session/nonce
items are builder A's record, email items below are C's.

- `woocommerce_email_enabled_{id}` filter args
  `(enabled, object, email)`:
  `includes/emails/class-wc-email.php:869` — no transition
  args, so suppression reads persistent claim rows only.
- Status transition actions fire from
  `WC_Order::status_transition()` (`includes/class-wc-order.php:435`);
  dispatcher sits on `woocommerce_order_status_{to}` @5, before
  Woo email triggers @10 on the specific transition action.
- Deferred transactional emails: suppress rows are persistent
  (`sending`->`sent` conditional update), so a deferred trigger
  in an Action Scheduler request consumes the same row.
- NOT live-verified here: deferred on/off email counts,
  manual-resend + deferred dangling-suppress cleanup timing.
