# Fix round 2 — Agent A (core security)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`.
Partition: core `wp-content/plugins/jaamstore-core/src/` (+ core main
registration in `jaamstore-core.php`, core tests, this report).
No theme files edited. No commit, no push.
Baseline before edits: PHPUnit OK 256 tests / 3273 assertions.
No new production PHP files under core `src` (coverage denominator
75/82 unchanged); all logic landed in existing files.

## Rulings (explicit)

1. **Negative money = refund.** Without `jaam_refund_orders` there is
   no refunded status on any REST shape (single, create, `orders/batch`
   create/update), no refund create/delete, and no negative
   `fee_lines`/`line_items`/`shipping_lines` total or subtotal.
   Positive fees remain ordinary order management. System actors
   (no logged-in user: gateway webhook/cron) pass the Woo-layer
   gates; any logged-in user without the refund cap is refused or
   reverted and audited.
2. **Sensitive `meta_data` from a non-admin is rejected outright**
   (not merged into the prop decision — Woo applies meta after props,
   so merging invites divergence). The legitimate seller path is the
   guarded props. `_jaam_brand_key` is exempt (feeds the substitute
   guard, sets no money). Nested `meta_data` (variations) is scanned
   recursively. A post-save final-meta review is the backstop.
3. **First fill is a change (T57).** Filling an empty contact value
   needs the same confirmation dialog, writes `contact_changed`,
   and the admin alert fires only after the CAS transaction wins,
   with masked values.
4. **Cheap non-similar new product stays allowed** per canon §7.1:
   a genuinely new product's initial price is exempt from percent
   comparison (zero-price and sale rules still apply). A similar
   product (token overlap ≥0.8, edit similarity ≥0.85, same
   brand_key+model tokens, or SKU prefix+model) existing in any
   status, or trashed/unpublished/renamed-away within 180 days,
   makes the creation a substitute inheriting the lowest cumulative
   baseline; duplicates inherit the source baseline; new variations
   are judged against parent/similar baselines. Only
   `manage_options` releases, audited.
5. **Retention defaults are mechanism, owner policy may shorten:**
   batches 90 days (held rows exempt), audit log 2 years, price
   history keeps a baseline anchor per product, abandoned names
   deleted after 180 days.

## Fixes by audit item

### REST orders/batch refund gate + negative fee_lines (security T1)
`Roles/MetaCapGuard.php`: `isRefundRestRequest()` now covers
`orders/batch` create/update items, single/create order payloads,
negative fee/line/shipping totals (`orderPayloadReducesMoney()`,
pure), nested `refunds`. Woo-layer backstops registered:
`guardCreateRefund` on `woocommerce_create_refund` (throws before
save — verified against WooCommerce 11.3.2 source: `wc_create_refund`
catches and returns WP_Error, no refund/payment/restock),
`guardStatusRefunded` on `woocommerce_order_status_changed`
(reverts with reentrancy guard; route gate is primary because status
is already persisted at that layer), `guardNegativeFeeAjax` on
`wp_ajax_woocommerce_add_order_fee` priority 0.
`canRefund()` goes through `CapabilityMatrix::currentUserAllows('refund_order')`.

### meta_data sensitive bypass, product/coupon + final-meta review (T2)
`Pricing/PricingHooks.php`: `sensitiveMetaKeys()` recursive scan;
product keys `_regular_price,_sale_price,_price,_sale_price_dates_*`
and `_jaam_*` (except `_jaam_brand_key`) rejected 403
`price_guard_rejected`; coupon keys (amount/type/free_shipping/
usage limits/expiry/min/max/individual_use/exclude_sale_items/
seller stamp) rejected 403 `coupon_cap_exceeded` +
`details.reason=seller_cap`. Rejections audited.
Coupon REST guard falls back to existing coupon getters for missing
params (merged final values judged, not empty defaults).
`reconcileCouponSave()` no longer early-returns on stamp+individual_use
— final meta is always re-judged for a seller actor, deduped per
request by coupon-id+meta fingerprint; REST post-save review hooked
on `woocommerce_rest_insert_shop_coupon_object`.
Product post-save review: pre-insert snapshot, on
`woocommerce_rest_insert_product_object` (and variation equivalent)
final price re-judged vs snapshot; violation reverts
`_regular_price/_sale_price/_price` and audits `price_single_rejected`
surface `rest_post_save`. Created products get a final
name/price substitute re-judgement (draft + price cleared on reject).
Generic `save_post_product` deliberately not hooked (would break
batch apply).

### Audit closed list + fail-closed completions + masking (T3/B4)
`Roles/AuditLog.php`: EVENTS completed with `sensitive_field_ignored`,
`test_email_confirmed`, `role_caps_synced` (previously silently
refused) plus new `settings_blocked_reset`, `price_batch_recovered`,
`substitute_product_rejected`. A unit test scans `src/` for
`record('…')`/`'event' => '…'` literals and asserts the set ⊆ EVENTS.
`maskValue()` masks embedded emails and ≥10-digit phone sequences
(incl. Persian/Arabic digits) in free text.
Fail-closed completions: batch apply/rollback completion audit runs
before sealing (failure → stays in transient state, lease expired,
recovery re-seals idempotently); coupon `coupon_saved` audit failure
→ neutralize + draft + notice; contact/sensitive-ignored audit rows
inside the CAS transaction, alert after win; logo upload completion
audit checked (`audit_failed`, not success); test-email confirm
writes the onboarding tick only if `test_email_confirmed` audit
succeeds; `role_caps_synced` failure deletes the granted-caps stamp
so next init retries sync+audit; held-price escalation surfaces audit
failure in the alert; `MetaSaver` sensitive-ignored audit failure is
an explicit error (value still never saved). Rejection audits: the
rejection stands regardless of audit outcome (money fail-closed).
Contact alert is `manage_options`-only with masked values; held-price
alert goes through matrix `bulk_prices` (seller no longer sees full
contact numbers).

### Logo SVG selection through sanitizer gate (T4)
`Meta/AttachmentGate.php::logoSvgAllowed()`: an existing SVG is
selectable as logo only via `SvgUploadGate::authorize_selection`
for the current own logo by a cap holder, or with the
`_jaam_logo_sanitized=yes` stamp (written by `Options/LogoUpload.php`
on the registered attachment) + cap + attached file still passing
`SvgSanitizer::sanitize()` with `removed===[]`. `allow_svg=true`
alone no longer admits an unsanitized SVG; DB mime is not trusted.

### T57 first-fill dialog/event + alert after CAS (T5)
`Options/ContactChangeGuard.php`: first fill included in `changes()`
with `first_fill=true`; `audit()` honours the injected writer
(previously ignored), `alert()` masks before/after.
`Options/OptionsStore.php::commit()`: audit rows inside the CAS
transaction, alert only after the win — a losing concurrent save
cannot false-alert.

### Substitute/cheap product creation guard wired (T6)
`Pricing/SubstituteProductGuard.php::creationDecision()` (pure):
180-day window, historical names, lowest similar baseline, reuses
`CouponCapGuard::singlePriceDecision`. Wired in `PricingHooks`:
REST create/first-pricing, classic first-pricing
(`guardSinglePrice` when old regular+sale both null), new variation
(classic + REST), duplicate hook `woocommerce_product_duplicate`
seeds inherited baseline + name history + audit. Candidates from
`WooPriceRepository::rows()` with baselines + name-history
`recentNames(now-180d)`. Reject/confirm-needed audits
`substitute_product_rejected`; admin release audited.

### Coupon NaN
`Pricing/CouponCapGuard.php`: NaN/INF fail closed in
`validateSellerCoupon` (amount, minimum, expiry, limits) and
`validateAggregate`; `estimateDiscount` returns INF on non-finite.

### CAS same-value
`Options/WpdbOptionsDb.php`: same-value CAS verifies the BINARY row
and returns an idempotent win (MySQL 0-changed-rows is not a loss);
import claim same-value verifies status. In-memory batch store claim
is likewise idempotent.

### Stuck transient recovery (architect B2)
Batch: `CLAIM_LEASE=900`; `apply()`/`rollback()` resume stuck
`applying`/`rolling_back` after lease with the same token (expiry
waived on resume, actor still bound); `executeApply()` idempotent
(already-applied / current==new counts applied, never rewritten);
stuck token no longer retains sensitive values after seal;
`recoverStuck()` re-seals via maintenance cron and audits
`price_batch_recovered`. Import: `CLAIM_LEASE=300`; stuck `applying`
— lease held → conflict; revision advanced past bound revision →
seal `applied` stripped, `already_applied+recovered`; token expired
→ invalidate stripped; otherwise conditional claim
`applying→pending` and retry. `claimed_at` stamped on claim,
stripped on finish.

### Held child only from applied parent + persistent held queue
`Pricing/BulkPriceBatch.php::createHeldChild()` requires parent
`applied` (`parent_not_applied`) and a single active child
(`held_child_exists` + existing batch_id). `heldRows()` is fed by
the persistent `heldQueue()` store query (held items of applied
batches, oldest first, limit 500) with age/deadline/overdue — no
more `recent(50)` scan, no transient-only child form data.

### pruneExpiredPreviews caller + retention (seo-perf #6)
`createPreview()` prunes expired previews; maintenance handler on
`HeldPriceEscalation::HOOK` runs stuck recovery, `pruneRetention()`
(batches, held exempt), history `pruneOlderThan(now-400d, now-180d)`
(baseline anchor kept), `AuditLog::pruneOlderThan(now-2y)`.

### DDL stamp only on success + self-heal (B6)
`Options/SchemaSetup.php`: VERSION=3, `claimed_at` column,
`columnMigrations()` map, every query result checked, all tables
verified via `information_schema`, version stamped only on full
success. `ensureWithSelfHeal()` recreates DROPped tables behind a
matching stamp. Core main registers cheap `ensureIfNeeded` on `init`
and `ensureWithSelfHeal` on `admin_init` (partition note: this is
the one edit outside `src/`, in the core-owned main file).

### Onboarding context fillers in core (merchant §3 / B5)
`Roles/ShopManagerRole.php` registers `jaam_panel_onboarding_context`
and fills `seller_user` (seller exists + app-passwords off for
seller + XML-RPC disabled + not administrator), `test_order`
(order in processing/completed/on-hold), `sku_health`
(`SkuGovernance::report` launch_ready && total>0, transient-cached
1h; SKU report handler also refreshes the cache). Pure
`onboardingFromData()` keeps unobservable = null, never a fake tick.

### Duplicate notification endpoint removed (B3)
`Notifications/NotificationHooks.php`: `jaam_notifications_save`
endpoint and `handleSave()` removed; panel tab save is the only
writer. `handleTest` cap via matrix `change_order_settings`;
`handleConfirm` audit-first fail-closed.

### CapabilityMatrix single truth + allows() wired (B1)
`Roles/CapabilityMatrix.php`: `tabActions()`/`tabSaveCapability()`/
`canSaveTab()` derive tab→capability from the matrix (shop =
`edit_attribute_mapping`, resolving the old fallback-vs-panel
disagreement); `currentUserAllows()` gathers matrix-named caps and
calls `allows()`. Wired callers: refund gate, bulk-price gate
(`bulk_prices`), held-child apply (`apply_held_prices`), coupon
actor (`edit_coupons`), logo upload (`upload_logo_svg`), notification
test (`change_order_settings`), admin alerts. `allows()` fixed so a
named `jaam_*` admin cap (`jaam_refund_orders`) grants its holder
directly. `isAdmin()` retained only for price-decision admin
semantics.

### Blocked-state recovery path (B3)
`Options/OptionsStore.php::reset_all()` is the audited escape hatch:
`manage_options` + current CAS token, corrupt raw preserved verbatim
as a revision row, event `settings_blocked_reset`. `reset_tab`
stays blocked. Seller → 403, stale token → 409.

## Tests

New `tests/php/Phase2FixRound2ATest.php` — 22 tests, 146 assertions,
all green: orders/batch refund + negative fee detection, Woo-layer
refund throw/revert + system-actor pass, recursive sensitive-meta
scan, product/coupon meta_data bypass rejection, coupon final-meta
neutralize+draft, audit closed-list source scan, free-text masking
(EN + Persian digits), logo SVG unstamped rejected / stamped-clean
allowed / stamped-dirty rejected, T57 first-fill 428 + event,
substitute decision (similar reject, admin release, genuinely-new
exempt, zero rejected, >180d abandoned unbound), coupon NaN/INF,
CAS same-value, held child parent_not_applied/duplicate + persistent
queue, stuck applying/rolling_back recovery, recoverStuck +
retention prune, history prune with baseline anchor, import stuck
applying recovery + idempotent repeat, DDL failure no stamp +
self-heal, onboarding truthful fillers, matrix tab truth + allows,
blocked reset recovery (403/409/success/corrupt preserved).

Existing tests updated for the new contracts:
`FixRound1CTest` (notification endpoint gone; confirm audit writer
seam), `Phase2FixRound1ATest` (unstamped SVG rejected),
`Phase2OptionsTest` (first-fill confirmation in reset test).

Full suite is a moving target while other partitions land (313 →
323 tests during this session). Latest run: **323 tests, 3997
assertions, 1 error + 2 failures — all in the theme partition**
(`Phase2FixRound2BTest`: theme `PriceEditor.php` `wp_json_encode`,
onboarding checklist render count, preview sections). Earlier
theme-partition failures (enqueue handle, `aria-current`,
attribute_map semantics) cleared as those agents landed. Core
suites are green, including the 22 new adversarial tests.
`php -l` clean on every core file. One defensive core tweak from
the run: `WpdbOptionsDb` constructor no longer warns on an unset
`$GLOBALS['wpdb']` in unit seams.

## Residual risks / integration notes

- Live-WP re-probe of the two proven bypasses (product/coupon
  `meta_data`, `orders/batch` refund + negative fee) still needed in
  audit round 3; unit tests do not claim live proof.
- Status-revert backstop fires after Woo may already have sent
  status emails; the route/admin gates are the primary refusal.
- Retention defaults are mechanism defaults; owner policy may
  shorten them.
- Substitute candidate gathering scans the catalog on creation /
  first-pricing only; acceptable at phase-2 scale, revisit if the
  catalog grows large.
- G2 gate remains red/unsigned; nothing here claims gate pass or
  phase completion.
