# Phase 6 fix round 2 — integration (HEAD a89c0be + client 1–10 + server 11–21 uncommitted)

No commit/push (orchestrator). `refrence/` untouched. JS route/session
caps unchanged; Enqueue 1714 = baseline 1664 +50 exactly (cap not
raised, ClientConfig seam used). Post-merge `sync:version`
(→ `1.0.0+b470d13a`, 25 graph files) + `build:js` + `build:css` re-run.

## Full serial suite (final tree)
- PHPUnit: **1198/1198 OK, 18828 assertions** (first run 2 failures,
  both integrator-closed below, targeted green, then full re-run).
- Vitest + JS coverage: **711/711, 55 files**; coverage lines 92.4 /
  branches 74.62 / stmts 89.03, check-coverage green. Per-file
  (lines/branches): store 91.08/72.37, catalog-client 79.66/68.05,
  compare 95.08/71.42, tray 99.08/73.86, picker 97.23/81.21,
  compare-store 100/91.39, orders 90.16/67.67, archive-render
  94.04/77.08 (floor ratcheted 86/66 → 92/75 in vitest.config.mjs;
  other floors already just under full-suite actuals).
- Checks green: architecture (incl. PHP direction guard), css-bundles
  (no drift), version, growth-cap (161 capped files; JS birth caps
  re-ratcheted to landed client size store 757→760, picker 341→337,
  OrderGates 513→512), woo-versions, package (211 entries, 34
  derivatives, 41 required, 0 leaks), plan-consistency **0 fail**,
  1 visual-manifest warning (not PASS). The audit-round-2/seo-perf.md
  budget line was already allowlisted by the client; the one live
  failure was client.md per_page — a real defect, fixed in code
  (below), no new allowlist entry needed.
- PHP coverage: no driver in portable PHP (`test:coverage:php` =
  "No code coverage driver"); denominator recount done 256/291 →
  **257/292** (+Orders/OrderMeta; IdempotencyStore Api→Session count
  unchanged) in fix-round4-b + phpunit.xml.dist. Coverage itself carry.

## Defects found & closed by integrator (proven, targeted test each)
1. **Wishlist suggestion rail dead live**: `orders.js:573` fetched
   `/catalog` with page size 8, server contract is per_page 24|60 only
   (`Catalog/QueryParams.php` PER_PAGE) → 400, rail hidden. Fixed to
   `per_page=24` (existing slice(0,8) keeps 8 shown); regression
   assert in phase6-fix2-client rail test; client.md:95 corrected.
   This also cleared the plan-consistency per_page-cap failure.
2. **Audit closed-list false positive**: server batch gate wrote
   `AuditLog::record(\n 'refund_capability' === …)` which the
   Phase2FixRound2A scanner reads as an emitted event. Reformatted
   to `$auditEvent` first (`Orders/OrderGates.php:292`, same pattern
   as :238, −1 line, baseline ratcheted 513→512); scanner stays strict.
3. **Stale contracts encoding fixed defects**: FixRound4A modal in
   static graph/preload pool (item 8 made modal intent-lazy; test now
   expects graph without modal, toast as already-counted preload);
   growth baseline counts 120→161 and Catalog/Security/Migration
   subset 94→97 (phase2-fix-round5-e, +41 phase-6 birth caps).
4. **Named flake, root-caused**: `phase6-coverage.test.mjs` "add
   intent lazy-loads picker; cart guards" failed once in the full
   coverage run (rail text empty at :887; log /tmp/vitest-fix2.log
   during run, client saw the same test once). Cause: picker loads
   via dynamic `import()` (compare.js:219) which under v8 coverage
   load outlasts the test's fixed 6-tick flush. Fixed with bounded
   `vi.waitFor` on the rail condition (phase6-coverage:887); targeted
   green, full coverage re-run 711/711. The earlier JS-budget suspect
   did not fail (4190ms targeted, inside 30s timeout).

## Live probe (serial, marker /tmp/jaam-live-owner, DB backup jaam-phase6-fix2-backup.sql, full restore)
**38/38 PASS** (`fix-round-2/live-probe.txt`), restore home 200 /
6 products, marker removed. Strengthened assertions all live:
- CAS toggle ×6 all 200 with final wishlist state equal to before
  (before=True after=True); same-key cart claim one effect
  [409,409,409,200,200,200]; same-key orders one row +
  order-scoped reservation `order_reserved=1606:1`.
- Coupon lock 3 fresh sessions: [201,422,422], losers real
  `coupon_invalid` (losers_real=True), guest count=1.
- HPOS both storages: order+trace on HPOS (yes), flipped to posts
  (no), order 201 + trace 200, `storage=1607:1:1:1` (posts row +
  wc_orders row + coupon count in reverted storage).
- Email captured via pre_wp_mail (claim=sent): seller
  probe-seller@example.test AND customer recipient asserted.
- noindex only on 200 for compare/wishlist/tracing/cart/checkout/
  my-account; T20 live registration fresh=200 existing=200 uniform,
  no auth cookie; quote real zone methods=1; sentinel 987654321
  zero leak (catalog DTO, product/variable pages, cart total
  1,050,000, inquiry variation 422); guest /state no cookie set;
  invalid cookieless orders mint no session (1→1).
- **Woo JS orders-route report (§7, new probe check)**: cart and
  checkout identical script tags — WooCommerce JS **40,029 gzip**
  (blockUI, add-to-cart, js.cookie, woocommerce, country-select,
  address-i18n, cart, selectWoo, sourcebuster, order-attribution),
  jQuery + migrate **36,857 gzip**, theme script tags 11,880 gzip
  (module graph not in tags). Report-only per §7 orders row, but
  flagged: §7 first-load row says no jQuery/default Woo assets in
  front — whether the orders route is exempt beyond separate
  reporting is an explicit audit-3/owner question, not a PASS here.
- Multi-recipient merchant retry is not in the probe; covered by
  server behavioural tests (Phase6Fix2ServerTest), not live-claimed.

## Explicit carries (not PASS)
- `GET /state` for cookieless guest still paid (cache-variance proof
  needed, phase 8); Woo JS numbers above (decision pending);
  noindex pages in core sitemap + compare print header (phase 8).
- Flat `jaamstore-core.php` wiring (814 lines, phase-8 entry) and
  pre-phase-6 module cycles outside the guarded subgraph
  (Catalog↔Api/Security/Migration, Options↔Meta/Notifications/
  Support; guard expansion phase 8).
- Legacy order rows with arbitrary mobile separators invisible to
  coupon count until next save normalizes them (server item 12).
- PHP coverage (no driver, CI/owner), visual diff T17/T31 + manifest
  warning, CWV lab — not measured.
- Gate G6 red; six owner decisions in plan/gate-records/G6.md;
  P0 inputs T44–T47/T55/T56 carry there. Phase 6 NOT complete,
  phase 7 entry NO until audit round 3 > 9.5 with no proven defect.
