# Fix Round 8 — Agent A (core)

HEAD `aea1316`, tree uncommitted, **no commit/push**. Owner items
untouched. Panel/B/C/E work not claimed here (Panel +29 is B's
concurrent change).

## Growth cap

`node scripts/check-growth-cap.mjs`:

- PricingHooks baseline 2252 → 2298 (**+46**/50)
- MetaCapGuard baseline 2967 → 3015 (**+48**/50)
- Panel baseline 1790 → 1819 (+29, B partition)

New logic lives in uncapped `WooRequestParse` (nonce chain,
decimal mirror, REST id violation) per "new helpers preferred".

## 1. Nonce-field fallback (security #1)

`WooRequestParse::nonce(array $request, string $field,
bool $fallback = true)` now mirrors WP exactly:

- `check_ajax_referer()` semantics: named field if `isset()`,
  else `_ajax_nonce`, else `_wpnonce`. Present-but-empty named
  field does **not** fall back; present-but-null does
  (`isset()` false). Array nonce → `''`, never verifies.
- `$fallback=false` mirrors `check_admin_referer()`
  (`_wpnonce` only). `mark_order_status` uses it, because Woo
  calls `check_admin_referer('woocommerce-mark-order-status')`;
  every other order-item action keeps the AJAX chain.
- Delete-meta (pure fallback in Woo) reproduced by calling
  with field `_ajax_nonce`.

Priority-0 guards covered (all route through this helper):
variation bulk, download grant, download revoke, refund,
order-item removal/edit, negative fee, delete-refund,
delete-note, order-meta add/delete, mark-order-status
(no-fallback variant).

Tests: exact chain unit test; renamed-field (`security`
absent + valid nonce in `_wpnonce` and in `_ajax_nonce`)
refusals for bulk deep sale cut, unpaid download grant,
cross-order revoke, paid item removal, refund, delete-refund,
negative fee, delete-note, order-meta; present-empty
`security` + valid `_wpnonce` stays unaudited (WP would fail
the nonce); invalid `_ajax_nonce` shadows valid `_wpnonce`;
mark-status `_ajax_nonce`-only unaudited, `_wpnonce` refused.

## 2. REST body-id override (security #2)

Ruling: **reject mismatch / create-with-id**, fail-closed,
rather than judge the effective id (a seller has no legitimate
reason to send a body id differing from the route, or any id
on create).

- `WooRequestParse::restIdViolation(params, creating, route)`
  and `restOrderIdViolation(route, method, params)`:
  body/query id ≠ route id → violation; any positive
  `absint` effective id on create → violation (negative ids
  count); orders batch create item with id, and batch
  top-level/query id when create items exist (Woo copies query
  params into batch-create subrequests), both refused.
- Orders: `MetaCapGuard::guardRefundRest()` runs the check
  after the refund detector/`canRefund()` gate, before the
  paid-payload loop, so even innocent payload shapes with a
  mismatched id are refused. Audit
  `paid_order_reduction_rejected`, rate-limited, constant
  object id 0, details carry reason + effective order id.
  Refund-cap/admin holders bypass via the existing gate.
  Batch update id now judged via `absint` (Woo prepare
  behavior), so `id:-55` is judged as paid order 55.
- Products/variations/coupons: `PricingHooks::restIdRefusal()`
  wired into `guardProductRest`/`guardVariationRest`
  (non-admin) and `guardCouponRest` (seller actor). Woo batch
  calls the pre-insert guard per item with `creating=true`,
  so batch create-with-id is covered by the same shape.
  Duplicate-product is not refused for its source id
  (`creating=false`, route has no numeric target id) —
  reasoned from Woo source, live-probe for E below.

Tests: PUT `/orders/{unpaid}` body `id={paid}` refused for
meta id-form, line `_reduced_stock`, line `name`, line
`tax_class`, innocent edit, negative body id; matching-id
innocent edit passes, matching-id guarded shape still
refused by the paid judge; POST create with paid id and with
`-paid` refused; batch create item id and batch query id
refused; batch update `-paid` meta id-form refused; product/
variation/coupon create-with-id and route/body mismatch
refused; clean product create carries no id-mismatch audit.

## 3. Scientific-notation price (wp-woo #1)

`WooRequestParse::decimal()` mirrors `wc_format_decimal()`:
live Woo function wins when available (configured decimal
separator, locale, `wc_clean`); fallback strips everything
except `[0-9.-]`, collapses extra dots as Woo does, returns
null when no digits survive. `priceInt()` = decimal rounded
to integer toman. Persian/Arabic digits are **not** converted
(Woo strips them; converting would judge a stored-clear price
as a full price).

Judged-as-stored examples: `95e4`→954, `1e6`→16,
`9.5E5`→9.55, `0xF4240`→4240, `950,000`→950000 (separator
`.`), `1.000.000`→1000, `-95e4`→-954, Persian digits→null.

Price parses changed to the decimal mirror:

- PricingHooks: coupon pre-save POST amount/minimum, coupon
  final-meta read, coupon REST amount/minimum, product form
  `postedPrice()`, variation object regular/sale, variation
  posted regular/sale, quick-edit regular/sale, REST product
  regular/sale, REST variation regular/sale.
- VariationBulkGuard, action-specific Woo mirrors: `set`
  regular/sale via decimal (no digits = Woo clears, judged
  as clear); sale-from-regular via Woo `is_numeric`+(float)
  (`9e1%` = 90%; `1,000` invalid/no-op, refused fail-closed);
  increase/decrease percent via decimal on the part before
  `%` (`9e0%` = 90%); increase/decrease fixed via PHP
  arithmetic on the raw string (`95e4` adjusts 950000,
  `950,000` adjusts 950; no leading numeric part invalid
  instead of Woo TypeError shape). Non-finite invalid.
- CouponCapGuard `validateSellerCoupon()` amount/minimum via
  decimal (`3e1` percent = 31 > 30 cap; null → NAN → existing
  finite check rejects).
- WooPriceRepository persisted regular/sale reads and write
  verification via `priceInt()` (legacy raw meta `95e4`
  reads as stored 954).
- MetaCapGuard `normalizeMoneyValue()`: positive values judge
  the exact decimal reading; Persian/Arabic/fullwidth
  conversion retained only as a stricter negative check, so
  Persian-digit negative fees still refuse while a
  Persian-digit positive total is judged as Woo stores it
  (cleared), not as the full persisted total.

Intentionally unchanged own-semantics parses: Panel grid
`(int)` and CSV `(int)` write integer values themselves (no
judge/store divergence possible); Panel percent input is own
percent semantics, not a Woo setter; cart aggregates come
from Woo objects already stored; fee AJAX `floatval`
semantics remain separate in MetaCapGuard.

Tests: decimal/priceInt unit table; bulk set sale `95e4`
refused with audit `new_sale=954`, `1e6`/`9.5E5`/`0xF4240`
refused, comma `950,000` allowed as stored, adjust `9e0%`
and sale-from `9e1%` refused as 90%, fixed decrease
`950,000` judged as 950 adjustment (audit exact); product
form sale `95e4` refused + persisted restored + audit 954;
quick-edit same; REST product sale `95e4` refused; coupon
`3e1` rejected, `30` at cap allowed; money normalization
Persian positive/negative and `95e4`.

## 4. Sale-date exotic formats (wp-woo #3 + security #3)

`SaleDateClock::parseFormBound()` is now a literal Woo
mirror: integer input truncates by UTC date; string input
mirrors `wc_clean()` (strip tags, collapse whitespace), pins
PHP default timezone to UTC only during `strtotime()`
(restored in `finally`), computes
`gmdate('Y-m-d', strtotime($text))`, then parses that Y-m-d
site-locally with end-of-day handling. Covers naive
datetime, offset/Z, named timezone
(`2026-12-20 01:00 Asia/Tehran` → stored bound 2026-12-19),
`GMT+3`, `@epoch`, relative strings (`tomorrow`, `+2 days`).
Invalid string → null. Quick-edit behavior unchanged (only
`''`/`Y-m-d`; timed string leaves persisted bound). REST
`parse()` unchanged (Woo REST does not day-truncate).

Known unavoidable race: relative strings at a midnight
boundary between guard and Woo handler in the same request;
literal mirror chosen over refusing relative forms.

Tests: each exotic format vs Woo stored bound (from and
to/end-of-day), naive and date-only keep written date,
relative forms vs independently computed UTC formula, bulk
schedule deep-sale window expansion via named-tz/`GMT+3`/
`@epoch` refused.

## 5. Rollback stranding (convergent)

`BulkPriceBatch` completion with **any** conflicts (not only
all-conflict) now:

- Resets `rollback_conflict` items to `applied` (retryable;
  manual retry re-examines exactly those rows), restored rows
  stay `rolled_back`.
- Seals batch `rollback_blocked`, never `rolled_back`;
  clears `claimed_at`.
- Result `ok=false`, `complete=true`, `conflicts` +
  `conflict_count`; error `all_conflicts` when nothing
  restored (existing UI/tests preserved),
  **`rollback_conflicts`** when partially restored — B UI
  integration must render this code (never raw).
- Audits `price_batch_rollback_blocked` (new, added to
  `AuditLog::EVENTS`) with batch id, restored count, conflict
  count, conflict ids. If that audit fails: batch stays
  `rolling_back`, `claimed_at` lease-expired, conflict rows
  already retryable, result `ok=false`,
  `error='audit_failed'`, `complete=false` — nothing seals
  unaudited or stranded.
- Incomplete slices report `conflict_count` and
  `progress['conflicts']`.
- `rollback_blocked` manual retry stays allowed and
  window-exempt; recovery does not pick up blocked batches
  (stuck = applying/rolling_back only); retention prune
  already includes `rollback_blocked`.
- Clean rollback unchanged: `ok=true`, `rolled_back`,
  `conflict_count=0`.

`Phase2FixRound7ETest::testPartialConflictItemStatusRoundTripsExactly`
updated to the new contract (it asserted the old stranded
`ok=true` behavior); schema-width lock for the 17-char item
status remains in its migration test (in-flight slices still
store `rollback_conflict` rows).

Tests: 30-row sequence (all diverge → slice 1 conflicts 25
incomplete → fix prices → continue restores 5, blocked,
25 retryable, audited → recovery excludes → manual retry
restores 30/30, live prices original); single-slice partial
conflict (3/10) blocked + retry; all-conflict unchanged +
retention prune of blocked; clean rollback unchanged.

## 6. Draft strict / REST audit rate-limit / enumeration

- Draft read-back `PricingHooks` now
  `get_user_meta(...) === $value` (was loose `==`).
- REST rejection audits rate-limited pre-auth:
  refund rejection, paid-order reduction, id-mismatch, and
  order-meta AJAX rejection all use rate-limited recording
  with constant object id 0 (details retain real ids), so
  unauthenticated/varying-id spam coalesces to one row per
  window. Tests: 5 unauthenticated refund POSTs → 1 row;
  paid-reduction with varying order ids → 1 row; id-mismatch
  spam → 1 row.
- Threat model §2.1 now literally names `heartbeat_received`
  (+ `order_refresh_lock`, `check_locked_orders`) and the
  eight registrations: `do_ajax_product_import`,
  `do_ajax_product_export` (seller lacks import/export),
  `hide_notice`, `check_refund_fix_needed`
  (`manage_woocommerce`), `add_dismissed_marketplace_suggestion`,
  `dismiss_product_usage_notice`,
  `remind_later_product_usage_notice`,
  `json_inbox_notifications_search` (own-user-meta/inbox;
  not a money surface). Verified against Woo source.

## 7. QA locks

- `get_posts()` stubs in `Phase2FixRound7ATest` and
  `Phase2SearchTest` are `post_parent`-sensitive (positive
  parent → `[11]`, negative/zero → `[]`); r7 bulk
  negative-product test handler returns `[11]` only for
  `post_parent === 100` and asserts the captured first call.
- `FixRound1CTest::setUp()` locks both `jaam_c_test_user_id`
  and `jaam_b_user_id` to 7 (whichever `get_current_user_id()`
  stub loads first prefers the latter); tearDown resets.
- Same leak class fixed in `FixRound2CTest::setUp()` (locks
  user 0; its result-transient key is per-user) — seed 42
  exposed it after the FixRound1C fix.

Mutation evidence: temporarily changing
`VariationBulkGuard` product-id parse
`WooRequestParse::absint` → `intval` turned
`testBulkNegativeProductIdJudgedNotWavedThrough` red
(1 failure, "negative product_id bulk cut must refuse");
mutation reverted exactly, suite green again.

## Exact tests

Portable PHP `~/workspace/wordpress-test/runtime/php/php`:

- `--filter Phase2FixRound8ATest` → **OK (16 tests, 216 assertions)**
- Full suite default order → **OK (598 tests, 6772 assertions)**
- `--order-by=random --random-order-seed=42` → OK (598 tests,
  6772 assertions; 1 pre-existing PHPUnit deprecation notice)
- `--order-by=random --random-order-seed=7` → OK (598 tests,
  6772 assertions; same deprecation notice)
- Mutation run above: red as required, then reverted.
- `node scripts/check-growth-cap.mjs` → all three within cap
  (deltas above).

Note: during the run, B's concurrent
`Phase2FixRound8BTest` initially leaked caps/user into
Options/SVG suites (4 failures when combined, green alone
and green in final full run) — B/E own that file; A did not
touch it. Final full/random runs above include B's file and
are green. JS/Vitest not run by A (PHP/docs/tests only);
plan-consistency checker refresh is E's.

## Live-probe list for E (zero-change / hash based)

For every refusal: prices, dates, stock, notes, meta and
audit rows unchanged except the single expected rejection
audit; hash before/after.

1. Nonce fallback: variation bulk set/sale/schedule/delete/
   unknown with `security` omitted and valid seller nonce in
   `_wpnonce`, then in `_ajax_nonce` — judged/refused same as
   named field. Download grant (unpaid) and cross-order
   revoke renamed both ways. Paid order item removal renamed
   (stock + notes unchanged). Refund, delete-refund, negative
   fee, delete-note, order-meta add/delete renamed.
   Mark-order-status: `_ajax_nonce`-only must NOT be judged
   by the guard (Woo `check_admin_referer` fails it);
   `_wpnonce` with refunded status refused.
   Present-empty `security` + valid `_wpnonce` fails in Woo
   and stays unaudited.
2. REST id override: PUT `/orders/{unpaid}` body
   `id={paid}` with meta id-form, line `_reduced_stock`,
   line `name`, line `tax_class` — all 403, paid order hash
   unchanged. POST `/orders` create with existing paid id
   and with negative id refused. Orders batch create item
   with paid id; batch query/top-level id with create items.
   Batch update `id:-{paid}` guarded shape refused.
   Product/variation/coupon create-with-id (single + batch)
   and route/body mismatch refused; duplicate product still
   works; clean creates still work.
3. Price parsing: `95e4`, `1e6`, `9.5E5`, `0xF4240`,
   `950,000` on product form, quick edit, variation bulk
   set/adjust-percent/adjust-fixed/sale-from, REST product,
   REST variation, coupon percent `3e1` — judged as Woo
   stores (audit shows stored value, e.g. 954).
4. Sale dates: `@epoch`, `2026-12-20 01:00 Asia/Tehran`,
   `GMT+3`, offset, naive, date-only, relative (`tomorrow`)
   via bulk schedule and product form — judged bound equals
   Woo stored bound (UTC-date truncation).
5. Rollback: 30-row diverged slice-1 conflict → fix prices →
   continue → `rollback_blocked`, non-ok, conflict count 25,
   retryable rows → manual retry restores 30/30. Single-slice
   partial conflict same. All-conflict and clean rollback
   unchanged. Blocked transition audit row present; recovery
   does not pick up blocked; retention prunes blocked.
   B UI renders `rollback_conflicts` in Persian, raw code
   never shown.
6. Audit spam: unauthenticated REST refund and paid-reduction
   repeats (varying order ids) coalesce to one audit row per
   window.

## Remaining risks / unverified by A

- Batch create-with-id for products/coupons/variations relies
  on Woo calling the pre-insert guard per item with correct
  `creating` flag — unit-tested at that shape, live probe #2
  must confirm.
- Duplicate-product source-id reasoning from Woo source only.
- Relative sale-date midnight race (above).
- `PricingHooks::restIdRefusal()` returns the violation int
  if `WP_Error` class is absent (impossible in production
  WordPress; unit fallback only).
- Order REST create-with-id refusal applies when the actor
  cannot refund; refund-cap/admin path is existing behavior.
  Product/variation id refusal is non-admin only; coupon is
  seller-actor only.
- Coupon cap value/source untouched (T56 owner decision).
