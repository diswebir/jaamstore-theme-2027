# Fix Round 1 — Agent A (core security / pricing / roles)

Partition: `wp-content/plugins/jaamstore-core/src/{Pricing,Roles,Options,Meta,Notifications}` + core main file.
No commit, no push, `refrence/` untouched, no theme files edited by A.

## Evidence

- Baseline before A edits (2026-12-17): PHPUnit OK (213 tests, 2785 assertions).
- After A edits: **245 tests, 3130 assertions, 1 failure** — the sole failure is
  `Phase2PricingTest::testThemeTabsRenderTableCardsStickyAndReadonly`
  (expects `jaam-price-card` markup from theme `PriceEditor`, agent B's
  partition, actively being edited concurrently). Every A-owned test passes,
  including 19 new adversarial tests in `tests/php/Phase2FixRound1ATest.php`
  (125 assertions).
- `php -l` clean on core main + every file in the five A directories.
- Live WP/Woo hook-order proof, screenshots and axe remain integration/audit
  round 2 work; no gate-pass claim is made here.

## Audit deduction → fix

### Coupon guard (security S2, wp-woo #2)
- Pre-save guard at `woocommerce_process_shop_coupon_meta` priority 5
  validates POSTed final values and aborts (`wp_die` 403) before Woo
  (priority 10) writes anything over cap; post-save guard at priority 20
  re-checks final meta including the separate `free_shipping` flag,
  stamps `_jaam_seller_coupon=yes` + `_jaam_seller_coupon_at`, forces
  `individual_use=yes`, and neutralizes + drafts an over-cap coupon.
- Decision (`CouponCapGuard::validateSellerCoupon`): percent ≤30;
  fixed_cart needs minimum >0 and amount ≤30% of minimum;
  fixed_product/free_shipping (type or flag) forbidden; expiry ≤30 days
  from creation/first stamp; finite usage limit; per-user empty or
  positive ≤ usage limit. Rejection shape `coupon_cap_exceeded` +
  `details.reason=seller_cap` (REST pre-insert
  `woocommerce_rest_pre_insert_shop_coupon_object`); `save_post_shop_coupon`
  reconciliation stamps/caps any other seller path.
- Aggregate cap is prospective (`validateAggregateProspective` +
  `estimateDiscount`): the coupon being validated counts, and a seller
  coupon already in the cart caps a later admin coupon. Rechecked on
  `woocommerce_after_checkout_validation` and Store API
  `woocommerce_store_api_checkout_update_order_from_request`; rejection
  `coupon_invalid` + `details.reason=aggregate_cap` with the catalog
  Persian message via `woocommerce_coupon_error`.

### Single-price guard + history + held flow (S3, wp-woo #3/#8)
- Wired on `woocommerce_process_product_meta`,
  `woocommerce_save_product_variation`, `woocommerce_product_quick_edit_save`,
  `woocommerce_product_bulk_edit_save` (seller bulk-edit price change
  refused; guarded bulk editor is the path) and
  `woocommerce_rest_pre_insert_product_object`. >20% step, >20% cumulative
  drop vs 30-day baseline, zero/negative, sale ≥ regular, deep new sale
  (null→100 beside 10,000,000) reject for seller; 10–20% needs second
  confirmation + mandatory reason (fields below); admin unrestricted,
  audited.
- 30-day history (`PriceHistory` + `WpdbPriceHistoryStore`/
  `InMemoryPriceHistoryStore`): baseline = last price at/before 30 days
  ago per product/variation and price type; younger product = first
  recorded; migrated/no-history seeds current price; sale baseline falls
  back to regular baseline. Recorded from single, variation, quick, REST,
  bulk apply and rollback. Repository rows carry
  `baseline_regular/baseline_sale` from one batch query.
- Substitute guard (`SubstituteProductGuard`): canon normalization, token
  overlap ≥0.8, edit similarity ≥0.85, brand+model tokens, SKU prefix;
  name history recorded on `post_updated` with abandoned-name timestamp
  (180-day window).
- Held rows complete: `BulkPriceBatch::createHeldChild()` (parent-linked
  child batch, `held_override`), admin handler `jaam_price_held_child`,
  `heldRowIsValid()` — applyHeld never writes zero/negative/sale≥regular/
  sale-without-regular/invalid stock. `heldRows()` view model carries
  `held_since/age_seconds/deadline/overdue`.
- `HeldPriceEscalation`: cron `jaam_held_price_escalation_check` at 9/17
  on working days (Sat–Thu, `jaam_working_day_holidays` filter), deadline
  end of next working day 17:00, persistent alert option
  `jaam_held_price_alert` + admin email + audit, overdue SKU-exemption
  requests surfaced, never auto-applies.
- Atomic batch claim (`preview→applying`, `applied→rolling_back`);
  rollback actor-bound (owner or admin), stock-status conflict checked,
  all-conflict rollback returns to `applied` (retryable); writer
  exceptions caught per row; parent held outcome synced after child apply.

### T55 meta-cap / refund / auth (`Roles/MetaCapGuard`, registered in core main)
- Product trash/untrash map to edit caps; permanent delete/empty trash
  `do_not_allow` with `pre_delete_post` backstop; coupon/order/attachment/
  page/post permanent delete denied for seller; category/attribute delete
  denied; `edit_term` maps to `edit_product_terms` (category metabox save
  fixed in `MetaSaver`).
- Comments scoped to product reviews (query/REST/counts/number);
  permanent comment delete denied + `pre_delete_comment` backstop.
- Pages: seller edits only FAQ/licenses templates; contact/terms/
  non-service/new page denied (meta-cap + page-creation guards + saver
  template guard); own article only; publish page denied.
- Refund gate on AJAX `wp_ajax_woocommerce_refund_line_items` (priority 0),
  REST create/delete refund and status-to-refunded via `rest_pre_dispatch`,
  admin order/bulk/manual status via `admin_init` priority 0; only
  `jaam_refund_orders` passes; 403 Persian message + audit attempt.
- App passwords off for seller (`wp_is_application_passwords_available_for_user`),
  existing revoked on role grant + audited; XML-RPC off site-wide
  (`xmlrpc_enabled`), pingback methods removed; password reset max
  3/hour per account and per IP with identical response.
- Role self-healing: drift (missing role, removed seller/admin caps,
  version) detected on `init` from the loaded registry and repaired;
  no DB write when already correct.

### T57 contact/external-link confirmation + audit fail-closed
- `Roles/AuditLog`: closed event list, masked recursive details
  (secret/token/password/recipient keys fully masked, phone/email
  partial), false on unknown event/no store/write failure; fail-closed
  callers abort (settings save/import/export, price batch/single/held,
  coupon save/cap rejection, contact/link change, role sync, sensitive
  field ignored).
- `Options/ContactChangeGuard`: changing an existing contact value or
  adding/changing an external https link returns 428 (interface below);
  confirmation HMAC-bound to before/after hash + user + revision token;
  confirmed change audited masked, admin dashboard+email alert unless
  actor is admin. First fill of an empty non-link contact value is
  audited without a dialog (onboarding/tests preserved).

### Options persistence / import / DDL / cache
- Schema-version mismatch or corrupt root → `blocked=true`; save/reset/
  import/export refuse (stored data never overwritten with defaults);
  rollback to a healthy revision remains the recovery path, rollback to a
  blocked revision refused.
- CAS uses `BINARY option_value = BINARY %s` (collation-proof).
- Commit invalidates memoized read + WP option cache
  (`jaamstore_options`/`alloptions`/`notoptions`) and fires
  `update_option_jaamstore_options`/`updated_option`.
- `Options/SchemaSetup` v2 owns DDL: activation or stored-version
  mismatch only (`admin_init` version check); `OptionsStore::make()` and
  pricing hooks run no DDL per request. Tables: option revisions, import
  tokens (with `status`), price batches/items, price history, product
  name history, audit log.
- Revision insert/prune checked; `json_encode` failure aborts instead of
  saving empty; stored unknown keys reported in save `unknown[]`; nested
  repeater over-cap strings truncated with `{field,reason:'truncated',
  before,after}` warning instead of dropping the item.
- Import token: user/file/expiry binding checked before `already_applied`;
  atomic `pending→applying` claim; terminal records strip `values` and
  `revision_token`; expired/old records pruned. CSV import checks
  `$_FILES` error + size before reading content.
- Reset/rollback enforce `manage_options` in WP (explicit context wins in
  unit seam); rollback revision token mandatory in WP.

### Pricing scale / edges
- `WooPriceRepository::rowsPage()` query-level pagination + filters, no
  `limit=-1` anywhere; `rows()` is bounded page scan (hard stop);
  `rowsByIds()` for grid preview; `currentRow()` single product lookup;
  variations preloaded in one query.
- `write()` verifies regular/sale/stock actually landed; manage_stock
  honesty (outofstock zeroes quantity, instock with zero quantity fails
  instead of inventing stock, onbackorder sets backorders); sale dates
  cleared with the discount (no orphan dates).
- `skuMap()` detects catalog duplicate SKUs (trim + case-insensitive) and
  excludes them; CSV import reports `duplicate_sku_in_catalog`.
- `PriceCsv`: `fgetcsv` stream parsing (quoted multiline SKU survives),
  huge prices rejected by digit length before cast, in-file duplicates
  normalized; canon formula escape unchanged (LF/VT/FF residual kept).
- Batch save transactional with multi-row item insert; `recent()` two
  queries; expired previews pruned; grid changes capped at
  `MAX_APPLY_ROWS`; `PriceDraft` bounded (1000 changes / 256KB, bool
  result); draft recovery + SKU report handlers wired
  (`jaam_price_draft_recover`, `jaam_price_sku_report`); no silent
  in-memory store fallback when `$wpdb` exists.

### SVG / image fields / logo path
- `Meta/AttachmentGate`: existence/type/MIME check on every phase-2 image
  field (options validator + meta image/images/badge `image_id`); SVG
  rejected except logo field (`allow_svg`), GIF/animated WebP rejected,
  non-image rejected. Unverifiable only when WP attachment APIs are
  absent (unit seam).
- Logo upload path (`Options/LogoUpload`, registered): interface below;
  nonce + `jaam_upload_logo_svg`, audit intent fail-closed,
  `SvgUploadGate::handle_logo_upload()`, attachment registered for the
  sanitized file, `logo_image` saved via `OptionsStore::save_tab`.

### Meta / notifications / stored-value cleanliness
- Grapheme single implementation (`Options/Grapheme`); MetaRegistry and
  OrderNotificationSettings delegate.
- `register_post_meta`/`register_term_meta` on `init` with sanitize +
  auth callbacks, `show_in_rest=false`, single.
- Meta write failures checked (read-back verify for WP's false-on-
  unchanged); field reported saved only on success; sensitive/guard
  ignored fields audited; unknown-key warning sanitized.
- Result transient key includes object type (`post`/`term`) + user + id.
- Trust badge/map/channel: whitespace/quote/backtick/backslash/control
  rejected, userinfo and nonstandard port rejected, SVG badge image
  rejected; contact channels strict https/tel/mailto; `limitedHtml`
  fallback hardened for single-quoted `javascript:`.
- URL validator: backslash/quote/angle/backtick/space/control, userinfo,
  invalid port rejected; social https bound to own domains
  (instagram.com; t.me/telegram.me/telegram.org; wa.me/whatsapp.com;
  eitaa.com; rubika.ir).
- Notifications single source: `OrderNotificationSettings` owns defaults,
  placeholders, `MAX_RECIPIENTS=10`; schema mirrors it (filled subject/
  body defaults, recipient cap 10). Test email: token in confirm URL +
  typed-code input fallback; successful confirm writes
  `jaam_test_email_confirmed_at`; POST unslashed; result transient
  consumable via `NotificationHooks::takeResult()`; `back()` falls back
  to admin URL, never blank 200.

### Lifecycle (core main file, PHP 7.4-safe)
- Activation: multisite guard first, then SchemaSetup tables + role
  ensure + held escalation schedule.
- Deactivation hook: core-granted caps stripped (manual kept/reported),
  escalation unscheduled, data kept.
- Uninstall hook: jaam options, tables, `jaam_` transients, `_jaam_`
  user/post/term meta, caps removed; seller role removed only with no
  users (else demoted to read).
- After guards: `MetaCapGuard`, `HeldPriceEscalation`, `LogoUpload`
  registered; SchemaSetup version check on `admin_init`. SVG deny gate
  still registers first, unchanged.

## Interfaces for B/C (theme)

1. **Contact confirmation (428 flow):** `OptionsStore::save_tab()` may
   return `ok:false, status:428, code:'contact_confirmation_required',
   changes:[{field,label,before,after,domain}], confirmation_token`
   (before/after masked for phone/email). Show dialog with before→after
   + domain, resubmit same values with
   `$context['contact_confirmation'] = confirmation_token`.
2. **Logo upload:** multipart POST `admin-post.php`,
   `action=jaam_logo_upload`, file field `jaam_logo`, `_wpnonce` for
   `jaam_logo_upload`, `revision_token`. Result transient
   `jaam_logo_result_{userId}`. Each upload creates a new attachment
   record (known simplification).
3. **Price confirmation fields:** single-product/variation/quick-edit
   forms should send `jaam_price_second_confirm=1` +
   `jaam_price_change_reason` (non-empty) after showing old→new + percent
   for 10–20% changes; without them the save aborts with a Persian 403.
4. **Held queue:** `BulkPriceBatch::heldRows()` rows include item fields +
   `batch_id, held_since, age_seconds, deadline, overdue`. Admin creates
   child via POST `action=jaam_price_held_child` (`batch_id`, nonce
   `jaam_price_held_child`), then applies child with `jaam_apply_held=1`
   (core re-checks manage_options). Result transient
   `jaam_price_result_{userId}` kind `held_child`.
5. **Repository pagination:** use
   `WooPriceRepository::rowsPage($page,$perPage,['category_id','search',
   'stock_status'])` → `{rows,total,page,pages}`; `rowsByIds($ids)` for
   selected-row preview. `rows()` remains only as bounded full scan
   (CSV/SKU). PriceEditor should move to `rowsPage`.
6. **Reset/rollback:** core enforces manage_options; rollback must send
   the current revision token (mandatory in WP).
7. **Meta result transient:** `MetaService::takeResult($id,'post'|'term')`.
8. **Notifications:** one form only; defaults/caps from
   `OrderNotificationSettings` (10 recipients); result via
   `NotificationHooks::takeResult($userId)`.
9. **SKU/onboarding:** POST `action=jaam_price_sku_report` (nonce
   `jaam_price_sku_report`) → result kind `sku_report` with
   `SkuGovernance::report()` counts/fix list/`launch_ready`; draft
   recovery `action=jaam_price_draft_recover`.

## Honest remaining gaps

- Live WP/Woo proof of hook order, refund surfaces, meta-cap behavior,
  cron and logo upload is integration/audit-round-2 work (unit + pure
  decision tests only here).
- Substitute-guard duplicate/new-variation enforcement at product
  creation and admin release UI are not fully wired into a creation
  hook; similarity + name history + baseline inheritance primitives are
  in place and tested.
- Contact alert/audit intent fires before the CAS transaction; a losing
  concurrent save may have alerted. Acceptable fail-visible behavior,
  noted for audit round 2.
- New production files enter the PHP coverage denominator; JS denominator
  updates belong to D/integration.
- Owner/G2 items unchanged. No gate-pass claim.
