# Phase 2 fix round 4 — integration E (2026-12-17)

Branch `muse-edite`, HEAD `aea1316`, uncommitted phase-2 tree.
No commit, no push. Audit r4 average 9.2375 < 9.5; fix r4
A/B/C/D landed before E. G2 stays red and unsigned; owner items
(signatures/names, T58, T24, axe/e2e CI, PHP coverage CI,
JS-P0-T42/T43 probes, session announcement + push decision)
stay open and were not faked.

## Coordination fixes

1. **Metabox aria contract (the 1 PHPUnit failure).** B's
   group-field contract is intentional: `aria-describedby`
   lives once on the image fieldset, never repeated on the
   media-pick button or gallery radios, and `aria-invalid`
   never sits on a button. The fieldset itself was missing
   `aria-invalid` on error; E added it in
   `inc/Admin/Metabox/Fields.php` and updated
   `FixRound2CTest` to the intentional contract with the
   reason recorded in the test.
2. **C-split Vitest contracts.** Already green at E start
   (451/451); E added 2 migration-dismiss JS tests, final
   453/453.
3. **D→A handoffs implemented.**
   - Notification catalog consumer: `OptionsValidator` now
     renders catalog Persian messages at the tab-6 save
     boundary (`invalid_email`, `unknown_placeholder`,
     `subject_length`, `body_length`, `too_many_recipients`,
     `secret_not_allowed_in_option`); secret-looking unknown
     keys on the orders tab are refused, not silently dropped.
     Machine code stays in `reason`, merchant text is Persian.
   - Migration-warning banner: structured warnings
     (`schema_migrated` from/to, `unknown_key` field) survive
     `CoreOptions::normalizeValues()`; panel shows a separate
     Persian migration banner (not the corrupt banner), names
     unknown keys, warns they are deleted on next save, links
     to tools export/rollback, and dismisses per user per
     exact migration (`_jaam_migration_banner_dismissed`,
     audited `migration_banner_dismissed`).
   - Cap-literal derivations: `guardAjax` non-tab endpoints
     name matrix actions (`reset_settings`,
     `system_pages_and_cache`, `rollback_revision`,
     `export_settings`, `import_settings`); logo caps,
     `canReset`, tab-5 bulk gate and `PriceEditor` render gate
     derive from `CapabilityMatrix` (`upload_logo_svg`,
     `reset_settings`, `bulk_prices`); literals remain only as
     core-absent degraded mirrors.
4. **Held single-row approve built** (core API + handler + UI,
   mirroring reject): `BulkPriceBatch::approveHeldRow()`
   reuses the held-child machinery with a single-row child —
   parent-applied check, atomic single-active-child guard,
   superseded check, validity/conflict revalidation, atomic
   claim, intent/completion audit, parent sync. Older
   duplicate held rows for the same product settle as rejected
   and are named in `also_settled_batches`. Handler
   `jaam_price_held_approve` gates on the bulk-prices nonce
   plus `apply_held_prices`; audit `price_held_approved`
   after the write lands. UI shows per-row approve only to
   `apply_held_prices` holders. The previously unreachable
   `held_reject` result message is now live (branch order fix).
5. **Lazy-tab HTTP 400 flake.** Reproduced deterministically:
   an unregistered AJAX action returns HTTP 400 with a 1-byte
   body `0`. E hit exactly this when web workers held stale
   opcache after the symlink swap (panel 404, lazy tabs
   400/1-byte); after restart, 48/48 lazy requests (6 tabs ×
   8) returned 200 with no 400. Root-cause class: stale
   opcache/worker or file swap during C's benchmark leaving
   some workers without the lazy action registered. The exact
   trigger in C's runs is unproven; bounded evidence only.
6. **Panel graph reconciliation.** B measured 15803, C 15574;
   the difference is exactly 229 = `timings-admin.js`, which
   B counted eager and C moved lazy. One truth at C
   completion: 15574 eager source gzip. E's migration-dismiss
   handler added 217; current eager graph (node zlib level 9):
   admin-panel 12663 + admin-shared 2481 + tinymce-table 647
   = **15791**. Ratchet gate cap−1500 = 16932, headroom
   1141 bytes; governing cap unchanged. Lazy chunks: price
   3285, picker 2022, tools 2354, timings 229; metabox 5952.
7. **§7.1 35 rows vs 39 code actions.** Mapping note added to
   the phase-2 panel doc: 35 plan rows + 6 splits
   (`view_order_settings` +1; import/rollback/reset combined
   row → 3 actions, +2 net; `apply_held_prices` +1;
   `confirm_contact_change` +1; `edit_shop_settings` +1)
   − 2 rows with no separate code action (single-price
   editing inside JS-P2-T56, coupon cap inside
   `edit_coupons`) = 39.
8. **CapabilityMatrix caller recount** (after E derivations):
   13 direct production callers, 2 view-derived, 11
   native/meta-cap enforced with matrix as mirror, 6 admin
   endpoint-guard mirrors, 7 future-phase/no current surface;
   13+2+11+6+7 = 39. ADR-027 updated.
9. **Header/home payload.** Measured offline with schema
   defaults: header fields 168882 B (megamenu_groups 142616),
   home 94326 B, identity 10557, contact 10417, shop 45510,
   orders 13544. Shared studio/icon templates (~29417 B)
   now defer off the lazy initial HTML into the lazy tab
   payload that needs them; initial panel HTML carries
   neither template (live: 425205 B). Nested-repeater markup
   itself was not redesigned (risk); `wp_enqueue_media`
   deferral not implemented — identity tab is eager with
   image fields and the WP media stack cannot safely inject
   on first click. Both stay measured residuals.

## Live-found bug: REST coupon echo mutated the paid order

Seller `PUT /wc/v3/orders/{id}` echoing the order's own
`coupon_lines` plus a customer note first returned 500 and
persisted total 10000000 → 12000000 with the coupon item
removed. Cause chain: Woo REST `calculate_coupons()` removes
every coupon then re-applies; the applied-coupon guard threw
after the mutation. First fix (strip `coupon_lines` at
`rest_pre_dispatch`) was defeated twice by WordPress itself:
`WP_REST_Request::sanitize_params()` restores the schema
default `[]` (Woo reads that as remove-all), and
`get_param()` falls back to the endpoint arg default even
after `offsetUnset`. Final fix in `MetaCapGuard`: echo-only
payloads are recorded at pre-dispatch and stripped again at
`rest_dispatch_request` (concrete route from the request —
the filter's `$route` is the registered pattern), unsetting
both the param and the endpoint arg default; batch update
rows are stripped by index. Same-code re-apply also passes
`guardAppliedCoupon` as a second layer. Regression test in
`Phase2FixRound4ETest`; live re-probe: 200, note saved,
total/items/discount/coupon usage unchanged.

## Verification (final tree, exact numbers)

- PHPUnit full: **434 tests, 5327 assertions, OK**
  (PHP 8.4.23 portable).
- Vitest full: **22 files, 453/453 tests**. Coverage gate
  green: lines 94.44, branches 78.63, statements 91.44,
  functions 90.74.
- CSS bundles: 18 files, no drift.
- Asset version: `1.0.0+94adc760` matches JS graph content.
- Woo template versions green: archive-product 8.6.0,
  single-product 1.6.4.
- Package: **131 entries, 34 derivatives, 38 required
  runtime entries, 0 assets-src, 0 served_original=false
  originals**, 1273094 B, sha256
  `59d9dca339a83d2e084a4d82449e34c61d7c5fd0534d7ef004fcd6c2609a750a`.
- PHP lint: 116 files, 0 failures. Node check: 50 files,
  0 failures.
- Playwright list only (not run, Chromium absent):
  66 tests in 5 files.
- PHP coverage denominator recount: **76/83** (7 named
  shells excluded); `phpunit.xml.dist` comment updated to
  the fix-r4 E recount.

## Live WordPress matrix (strict protocol)

Marker `/tmp/jaam-live-owner` taken atomically
(`fix-r4-E 2026-12-17T17:06:03Z`, no stale marker), DB
backup `jaam-phase2-fix4-e-backup.sql` 525122 B / 65 tables
verified before mutation, jaam options/user-meta cleaned,
clone theme + core symlinked and activated. At the end the
DB was restored from that backup, theme symlink restored to
`~/workspace/jaamstore-theme`, core symlink removed, server
restarted, homepage 200, 6 products, only WooCommerce
active, marker removed.

Probe results (seller = `jaam_shop_manager`, no refund cap):

- Panel admin 200, 7 tabs (identity, contact, header, home,
  shop, orders, tools); initial HTML 425205 B with neither
  studio nor icon template; header lazy payload 281668 B
  carries the templates; home lazy 184316 B; unknown tab
  422; lazy tabs 48/48 × 200, no 400 flake.
- Seller panel 200, seller orders tab 200; storefront-only
  user orders tab 403 with cap message (tools tab 200,
  onboarding view).
- Paid order (completed + date_paid, total 10000000, line/
  shipping/fee/coupon items) seller attacks all 403:
  remove line item, save line-total cut, quantity 0, add
  fee `-90%`, add fee `-9000000e0`, add new coupon,
  calc_line_taxes with cut items. REST shipping cut 403,
  REST scientific fee 403. Zero DB change verified after:
  total 10000000, 4 items, stock 48, order notes 3, coupon
  usage 0/0; only the legitimate customer note changed.
- REST coupon echo + note: 200 after the live-found fix
  above, coupons/total/discount/usage unchanged.
- Legacy order (completed, date_paid null in HPOS): REST
  status downgrade to pending 403; mark-order-status
  pending with a valid nonce 403 with Persian message;
  status/total unchanged.
- Unpaid order positive fee via AJAX: 200 (normal management
  still works; total 12050000 with the added fee).
- Draft autosave: percent `1e999` → 422
  `draft_percent_invalid`; normal percent → 200 saved.
- Held queue: dedupe shows one decision row for a product
  held by two batches; admin single-row approve applied
  only that row (price 1000000 → 500000), older duplicate
  settled rejected, other held row stayed queued, audit
  `price_held_approved` written; seller sees no approve
  form and seller approve POST 403; admin reject of the
  remaining row settled it with `price_held_rejected`
  audit. Truncation: 506 raw held rows → view capped at
  500, truncated=true, panel announces in Persian that only
  the first 500 of 506 rows are shown.
- Migration: stored schema v1 + unknown keys → panel banner
  «تنظیمات از نسخه ۱ به ۲ مهاجرت کرد» naming the unknown
  keys, no corrupt banner; dismiss AJAX 200, banner gone on
  reload, audit `migration_banner_dismissed` written.
- Notification save boundary: invalid recipient, unknown
  placeholder and secret-looking key each 422 with Persian
  catalog field messages.
- Price guard: seller REST product price cut −80% → 403
  `price_guard_rejected`, price and name unchanged, no
  death page.
- Degrade: core deactivated → homepage 200, wp-admin 200,
  panel menu absent (direct URL 404), no fatal; reactivated
  → homepage 200.
- Not probed live: uninstall (unit-covered; not run against
  the shared test DB), direct order-meta deletion surfaces
  (A explicitly did not claim them closed).

Main probe script: 27/27 checks pass; held probe: 10/10.

## Docs sync

- Ledger unchanged by E evidence: **28 built / 33 partial /
  1 open (T58)**, remaining **7.05 + GW 0.85**, conditional
  GW6 0.25. Held approve / migration banner / notification
  consumer / cap derivations close ADR-027 sub-items but do
  not honestly promote a ledger task or change remaining.
- G2: still **red, unsigned, 20 items / 13 active**; fix-r4
  E evidence appended, owner items unchanged.
- `integration.md` §8 records fix-r4 E numbers (GW1 from C,
  graph 15791, package 131/34/38/0).
- BUILD-STATE heartbeat: fix-r4 A–D line already present
  (16:58 UTC); E line appended.
- Checker: fingerprinted full-line-sha256 allowlist entries
  added for the 9 audit-r4 report hits plus any fix-r4
  report hits (no blanket allowlist); stored output
  refreshed last, exact stdout, GREEN 0 failures, stable
  rerun hash (numbers in the stored output itself).

## Honest remainders for audit r5

- Synchronous bulk apply bound: 50 rows ≈ 19–22 s / 3417
  queries (C GW1); the 1000-row cap extrapolates to ~400 s.
  Chunked/async apply is needed before routine reliance.
- Axe/e2e and PHP coverage CI not run locally (Chromium
  absent, no coverage driver); first CI run can still go
  red there (GW2/GW3/GW6).
- Owner items: signatures/names, T58 timed run, T24 real
  seller data, JS-P0-T42/T43 probes, session announcement
  by 2026-12-24 with push decision. G2 red/unsigned.
- `wp_enqueue_media` deferral and header/home
  nested-repeater payload remain measured residuals.
- God-class split deferral per ADR-027 (panel seam before
  phase 3; PricingHooks/MetaCapGuard before phase 6).
- Lazy 400 flake: unregistered-action signature reproduced
  and stale-opcache class identified; exact trigger in C's
  benchmark runs unproven.
- Uninstall and direct order-meta deletion not live-probed
  (see matrix note).
