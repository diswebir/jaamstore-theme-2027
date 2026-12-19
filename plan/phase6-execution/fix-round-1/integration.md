# Phase 6 fix round 1 — integration (HEAD b9d7bd0 + client/server uncommitted)

No commit/push (orchestrator). `refrence/` untouched. JS caps unchanged.

## Full serial suite (final tree)
- PHPUnit: **1176/1176 OK, 18725 assertions**.
- Vitest + JS coverage: **693/693, 53 files**; coverage total lines 92.6 / branches 74.68, check-coverage green. Per-file: compare 98.75/72.1, tray 98.98/75, picker 98.22/83.52, compare-store 100/91.39, orders 94.54/66.29, store 88.5/72.58. One earlier full run had 1 unidentified failure under parallel load; immediate rerun 693/693 (flake, not reproduced).
- Checks green: architecture, css-bundles (18, no drift), version (1.0.0+c5f3b1ae, 25 graph files), **growth-cap** (RestBootstrap seam + OrderRoutes 298/298 + ClientConfig 102/102, delta 0 — client-time FAIL closed by server seam, verified here), plan-consistency (0 fail, 1 visual-manifest warning = not PASS), package (211 entries, 34 derivatives, 41 required, 0 leaks; built to /tmp).

## Defects found & closed by integrator (proven, targeted test each)
1. Picker never consumed server `category_slug`: template emits `data-category-slug` (template-compare.php, first board product), picker defaults to same-category until manual category change, suggestions same-category with unfiltered fallback (`compare-picker.js` boardCategorySlug/suggestionParams). Test: phase6-fix1-client +3 (24/24), lazy budget still green; version+manifest resynced.
2. Stale contracts encoding the fixed defects: guest badge always-rendered/hidden-at-0 (Phase4HeaderSearchTest), picker lazy not in route scripts (Phase5IntegrationTest), coverage denominator recount 256/291 (OrderRoutes+ClientConfig, fix-round4-b + phpunit.xml.dist), growth baseline count 120 (phase2-fix-round5-e; ClientConfig birth-capped 102, no baseline raised), js-manifest regenerated after version sync.
3. JS coverage floors red on rewritten client files (item 19): +10 behavioural tests in phase6-coverage (compare-store guards, compare queue/focus/lazy-picker, tray stale/focus, picker same-category/focus/cap, orders cart-discount/quote/key-rotation/trace-lock/wishlist-deleted). store.js floor ratcheted 55/49 → 84/68 (measured 86.02/70.27 full-suite).
4. **Coupon orders always drift-failed live** (cart_discount 1000 vs order_discount 0): coupon item alone gives discount_total 0 in calculate_totals; cart line subtotal/total now passed into add_product (`OrderCreator.php` publish loop). Source-contract assert in Phase6Fix1ServerTest; live order with coupon 201.
5. **Idempotency claim stranded on pre-link failure**: discardDraft nulled ownerToken without releasing unlinked claim → same-key replay 409 after terminal 422 (live-proven). Fallback plain release added (`OrderCreator.php` discardDraft); assertCouponUsage now excludes current order id. Test: Phase6Fix1ServerTest.

## Live probe (serial, marker, DB backup jaam-phase6-fix1-backup.sql, full restore)
**36/36 PASS** (`fix-round-1/live-probe.txt`), restore home 200 / 6 products, `_jaam_*` postmeta 0, marker removed.
- Concurrency real parallel: CAS wishlist toggle ×6 all 200; same-key cart/add ×6 one effect; same-key orders ×6 one row + reservation rows present; coupon lock 4 fresh sessions same guest mobile+one-time coupon → 1 win (201/422/422/429), guest count = 1.
- HPOS both storages: order+trace on HPOS (yes), sync drained, flipped to posts (no), order 201 + trace 200 there.
- Email end-to-end captured: seller recipient from panel option, mail log contains probe-seller, claim=sent. Customer email on order.
- Quote real zone: flat_rate method returned (methods=1).
- Sentinel 987654321 zero leak: catalog DTO (inquiry+variable), product + variable pages, compare, cart totals (total 1,050,000), inquiry variation cart-add 422.
- Invalid cookieless orders mint no session (1→1); guest badge rendered; noindex compare/wishlist/tracing/cart/checkout/my-account; trace no-nonce 403 + bad Origin 403 + fresh-/state-nonce recovery 200 (orders.js Store nonce path proven live).
- Probe note: order IP rate cap 5/h and mobile 3/h hit during bursts; probe clears jaam_rate_limits between phases (test env only).

## Explicit carries (not PASS)
- PHP coverage: no driver in portable PHP (no xdebug/pcov) — `test:coverage:php` = "No code coverage driver"; CI/owner.
- Visual diff T17/T31 + CWV lab: not measured (plan-consistency warning stands).
- Gate G6 red.

## Owner decisions open
From server.md: client price_changed deviation, tracking-code alphabet '-', two panel caps, official holiday list (panel/filter), AccountGuard dead code fate, form-token↔session binding. Plus audit deferrals above.
