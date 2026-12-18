# Fix round 3 — Agent A (core security)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`.
Partition: core plugin (`wp-content/plugins/jaamstore-core/`),
own tests, the plan error-table rows the catalog sync test
requires. Theme files untouched. **No commit, no push.**

Baseline before edits: PHPUnit 336 tests / 4083 assertions OK.
After: own adversarial file `tests/php/Phase2FixRound3ATest.php`
**23 tests / 312 assertions OK**; full suite **379 tests /
4811 assertions, 1 failure** — `FixRound4ATest::
testUnifiedJsBudgetPoolAndTransientWriteOnChange` (theme JS
budget pool: parallel agent added `assets/js/timings-admin.js`,
that test's expected list does not include it yet). Not an
Agent A file; left for its owner/integration.

No live-WP probing was done this round. The paid-order gate is
verified against WooCommerce source in `~/workspace/
wordpress-test` (hook order, save semantics) plus unit tests;
audit round 4 should re-probe the named attacks live.

## Rulings

- Paid = persisted `date_paid` set OR status
  `processing`/`completed`. Clearing `date_paid` on a paid
  order is itself a refused reduction (laundering guard).
- Effective after-total = `min(total prop, item-computed
  total)`; computed total excludes coupon lines (discounts
  live in line totals). No items → computed is null (manual
  orders judged on total prop only). Tolerance 0.01.
- System actors (no logged-in user: gateway/cron) pass the
  Woo-layer gate; the gate binds human actors without
  `jaam_refund_orders`.
- Audit classes made honest: intent/completion fail-closed,
  rejection stands regardless but audit result is checked
  (retry once, persistent admin alert, `audit_failed` flag),
  escalation/recovery checked and surfaced.
- Schema v1→v2: descriptions/enum labels move into core;
  values shape unchanged, so the migration step carries known
  fields, fills defaults, drops unknown keys with warning.
- Contact channels: label-implied network binds to its real
  domains (exact host or subdomain, no userinfo); generic
  branch labels keep clean https/tel/mailto (field is already
  manage-options guarded).
- Substitute: model-number veto — iPhone 16 vs 17 is a
  different product, not a substitute (capacity tokens
  256/512 excluded from model numbers).

## Fixes by audit item

### Paid-order money reduction (security §3, headline)

`src/Roles/MetaCapGuard.php`

- `normalizeMoneyValue()`: comma/space/NBSP/narrow-NBSP/
  Arabic thousands separators, Persian/Arabic digits, Arabic
  decimal separator, Unicode minus. REST negative-money
  detector and admin negative-fee AJAX now judge the value
  Woo will see — `"-9,000,000"` / `"-9 000 000"` no longer
  slip past `is_numeric()`.
- Woo-layer backstop: `woocommerce_before_order_object_save`
  (priority 0) → `guardPaidOrderSave()`. Fires before the
  data-store update and before `save_items()` (verified in
  Woo source), so throwing persists no total, items or coupon
  lines on any surface (REST, admin AJAX, bulk, code). The
  persisted order is fresh-constructed from the same class,
  bypassing the Woo orders cache that could return the
  already-mutated instance and make before == after.
- REST pre-check gives the named attacks a clean 403
  (`details.reason = paid_order_reduction`, audited
  `paid_order_reduction_rejected`): line-total cut, quantity
  0 / quantity cut, shipping cut, new `coupon_lines` code on
  a paid order, direct total cut, `date_paid` clear — single
  and `orders/batch`. Unpaid orders pass untouched; refund-cap
  users pass; additions/increases and coupon removal pass.

Residuals: direct order-item object saves / item-meta writes
bypassing order save are not covered; admin AJAX may show
in-memory reduced values until reload (DB unchanged, audit
recorded); `apply_coupon()` on non-REST surfaces can still
increment coupon usage count before the gate blocks
persistence (REST coupon-on-paid is pre-blocked).

### Audit checked / rejection / tools (security §3, architect)

`src/Roles/AuditLog.php`, `src/Pricing/PricingHooks.php`,
`src/Pricing/HeldPriceEscalation.php`, `src/Roles/
MetaCapGuard.php`, `src/Support/SystemTools.php`

- New events `paid_order_reduction_rejected`,
  `system_tool_run`; docblock rewritten into the three honest
  classes above.
- `recordChecked()` (retry once → persistent
  `jaam_audit_failure_alert` option + `error_log`) and
  `recordRejection()`; rejection sites (coupon cap/aggregate,
  price single, substitute, refund attempt, product trash)
  and unchecked completions (bulk-edit price change,
  duplicate baseline, held escalation, app-password
  revocation, batch wiring) switched over. Audit-failure
  alert surfaces in `MetaCapGuard::adminAlerts()` for
  `manage_options`.
- System tools (`runSystemPages`, `runClearCache`,
  `runRebuildIndex`) wrap in `auditedRun()`: cap re-checked
  inside core (`system_pages_and_cache`), forbidden run
  audits rejection, intent audit fail-closed, completion
  audit checked — a tool that ran but could not audit its
  completion returns explicit failure, never clean success.
  Actor 0 / missing WP classes runs directly (unit seam; the
  live panel caller is always logged in, no cron caller).
- Fault-injection tests: writer dies → rejection still 403
  with `audit_failed` + alert option; flaky writer retry
  lands with no alert; tool intent failure blocks the run;
  batch completion-audit failure stays `applying`, recovery
  seals idempotently with `price_batch_recovered`.

### Legacy current-logo SVG re-sanitize

`src/Meta/AttachmentGate.php` — every existing-SVG logo
selection now requires cap + attached file re-sanitizes
byte-clean (`removed === []`) + provenance (current own logo
via `SvgUploadGate::authorize_selection()` or the
`_jaam_logo_sanitized=yes` stamp). A legacy dirty SVG already
sitting as current logo, a tampered stamped logo, and a
missing/unreadable file all fail closed.

### Contact-channel domain binding

`src/Meta/MetaRegistry.php::channelDomainAllowed()` —
Instagram/Telegram/WhatsApp/Eitaa/Rubika/Bale/Soroush/
Aparat/YouTube/LinkedIn/map labels bind to their real
domains; phone labels → `tel:`, email labels → `mailto:`;
lookalike suffixes (`instagram.com.evil.example`) and URL
userinfo rejected everywhere; English needles match whole
words only (`tel` inside `hotel` is not a phone label).

### Substitute bilingual brand/model mapping

`src/Pricing/SubstituteProductGuard.php` — canonical
bilingual tokens: آیفون→iphone, سامسونگ→samsung,
گلکسی→galaxy, شیائومی→xiaomi, مکبوک→macbook, پرو→pro,
مکس→max, پرومکس→pro max, اولترا→ultra; English/Persian
number words → digits (seventeen/هفده→17); shop filler
dropped (گوشی، مدل، ظرفیت، گیگابایت, phone, capacity, GB);
CamelCase glued forms split and re-joined (`iPhone`→iphone,
`SecR3iPhone17ProMax256` matches). All similarity routes
judge canonical tokens/brand/model. Audit examples
(«آیفون 17 پرو مکس 256» vs `iPhone 17 Pro Max 256`, long
Persian shop title, number-word title) now match; iPhone 16
vs 17 does not (model-number veto above).

### Batch recovery / atomicity / held queue (architect C2/C3)

`src/Pricing/PriceBatchStore.php`, `InMemoryPriceBatchStore`,
`WpdbPriceBatchStore`, `BulkPriceBatch`, `HeldPriceEscalation`

- Interface: `reclaim(batchId, status, expectedClaimedAt,
  newClaimedAt)`, `insertHeldChildIfNoneActive(child)`,
  `heldQueueMeta(limit)`. Wpdb: reclaim is one conditional
  UPDATE; held-child insert locks the parent row `FOR UPDATE`
  and checks+inserts in one transaction.
- Rollback: the 7-day window gates *starting* a rollback
  only; resuming an already-claimed `rolling_back` past the
  window is allowed (was permanently stuck). Resume reclaims
  atomically — loser gets `claim_lost` and never writes
  prices (fault-injection tested). Resumed all-conflict
  rollback stays `rolling_back` with expired lease instead of
  sealing back to `applied` past the window; fresh
  all-conflict still returns to `applied` retryable.
- Apply resume and `recoverStuck()` reclaim atomically;
  recovery audit failure surfaces as `audit_failed`.
- Held queue cap explicit: `heldQueueView()` returns
  rows/total/shown/limit/truncated (500 cap); escalation
  names truncation in the alert and audit details
  (`held_total`, `held_truncated`).

### Import recovery only on landed proof (architect C4)

`src/Options/ImportExport.php`, `OptionsStore::refresh()` —
stuck `applying` recovery refreshes the store memo, then
seals `already_applied` only on landed proof: exact expected
post-import revision token (deterministic commit encoding at
bound revision + 1) or current values exactly equal imported
values with revision advanced past bound. A bare revision
advance from an unrelated save no longer seals; without proof
the claim releases to pending (unexpired) and retry conflicts
honestly, or the expired token invalidates. Blocked state /
empty imported values never count as landed.

### T51 schema migration v1→v2, tested

`src/Options/OptionsSchema.php` (version 1→2),
`OptionsDecoder::migrateValues()` (pure step chain; unknown/
zero/newer/missing-step → null), `ImportExport`,
`OptionsValidator`. Known older root migrates and reads
unblocked (`migrated_from`, `schema_migrated` warning, not
corruption); next commit stamps v2; revision token still
covers the raw stored value. Older export files migrate
through the same steps; unknown/newer/non-integer versions
reject the whole import. Caps/depth/key checks run before
migration so dropping unknown keys cannot hide an oversized
document.

### SchemaSetup dropped-column self-heal (architect C6)

`src/Options/SchemaSetup.php` — `expectedColumns()` parses
column names/definitions from the `tables()` CREATE bodies;
`columnMigrations()` returns all of them (hand-kept map drift
impossible; historical `status`/`claimed_at` covered).
`ensureWithSelfHeal()` does one `information_schema.columns`
query and recreates on any dropped table or column (falls
back to table-existence when only `get_col` exists).
`createTables()` ALTERs in every missing column; a dropped
AUTO_INCREMENT id re-adds column + primary key in one ALTER;
the version stamp is verified by read-back (`update_option`
returns false for unchanged values too), failed stamp
returns false so the next ensure retries.

### Schema descriptions / enum labels in core (architect C7)

`src/Options/OptionsSchema.php` — every top-level field and
repeater subfield carries a Persian `description` (exact
theme hint strings copied where they existed, missing ones
composed in the same merchant style, type fallbacks so none
is hint-less). Enum choices are `value => Persian label` for
megamenu mode, promo style, home section key, home rail
mode, order mode; validator accepts associative choices and
plain-list fixtures. Theme `CoreOptions::normalizeField()`
already consumes associative choices, so no theme edit was
needed — but the theme hint/enum fallback maps still exist
and are now redundant fallback; removing them is the theme
owner's call, core is the source of truth.

### Meta errors into catalog

`src/Support/ErrorMessages.php` (parameterized
`message(code, params)` with `{label}`/`{max}`/`{row}`),
`src/Meta/MetaRegistry.php`, `src/Meta/MetaSaver.php` — all
inline meta error/warning strings moved to `meta_*` catalog
templates with exact Persian output preserved; notification
codes added (`secret_not_allowed_in_option`, `invalid_email`,
`too_many_recipients`, `subject_length`, `body_length`,
`unknown_placeholder` incl. the `unknown_placeholder:*`
family). Catalog is now 97 codes; 71 missing rows inserted
into plan 08/02 §1.7 so the two-way catalog/table sync test
passes. Plan prose still says "37 domain codes" in places —
counts not recounted, integration/docs to reconcile.

## Files changed (Agent A)

Core: `Roles/MetaCapGuard.php`, `Roles/AuditLog.php`,
`Pricing/PricingHooks.php`, `Pricing/HeldPriceEscalation.php`,
`Pricing/SubstituteProductGuard.php`,
`Pricing/PriceBatchStore.php`,
`Pricing/InMemoryPriceBatchStore.php`,
`Pricing/WpdbPriceBatchStore.php`, `Pricing/BulkPriceBatch.php`,
`Support/SystemTools.php`, `Support/ErrorMessages.php`,
`Meta/AttachmentGate.php`, `Meta/MetaRegistry.php`,
`Meta/MetaSaver.php`, `Options/ImportExport.php`,
`Options/OptionsStore.php`, `Options/OptionsSchema.php`,
`Options/OptionsDecoder.php`, `Options/OptionsValidator.php`,
`Options/SchemaSetup.php` (all under
`wp-content/plugins/jaamstore-core/src/`).

Tests/docs: `tests/php/Phase2FixRound3ATest.php` (new, 23
tests), `tests/php/FixRound2ETest.php` setup/teardown adapted
to the audited-tools contract,
`plan/08-phase-8-optimization-security-and-qa/
02-performance-security-and-qa-checklist.md` error-table rows,
this report.

## Open / for audit round 4

1. Live-probe the named paid-order attacks (REST + admin
   AJAX + batch) on the test WP; unit + Woo-source evidence
   only this round.
2. Direct order-item saves bypassing order save (residual
   above) — decide if item-level hooks are in scope.
3. Theme hint/enum fallback maps now redundant; plan prose
   error-code counts stale.
4. Full-suite 1 failure is the parallel theme JS budget test
   (`timings-admin.js`), not core.
