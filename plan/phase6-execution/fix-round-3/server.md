# Phase 6 fix round 3 — server (items 6–14, audit round 3)

HEAD 3d82fad (audit synthesis) on cc7faea. No commit/push/live
test by builder; `refrence/` untouched. Client items 1–5 in
parallel. Shared files: `scripts/growth-cap-baseline.json`
(sizes re-verify at integration), `plan/BUILD-STATE.md`,
`plan/gate-records/G6.md`, `tests/live/phase6-e-live-probe.py`
(probe OUTPUT/BACKUP paths still fix-round-2 names — integrator
sets fix-round-3 paths before running).

## Closed, targeted test each
6. Mobile identity: `OrderInput::normalizeMobile` strips every
   Woo-allowed separator (whitespace incl. tab, `. / _ # - ()`;
   pinned `WC_Validation::is_phone_format`), `mobileForms`
   covers the same separators for legacy rows.
   `testWooSeparatorMobilesNormalizeAndCount`: dotted/slashed/
   underscored/tab/hash/+98-dotted normalize; legacy dotted row
   counted; dotted repeat + fresh email blocked (mode-2 guard);
   write-path canonicalizes; trace both-sides normalized.
   Probe adds dotted trace 200 + coupon identity check.
7. Scope-transfer race: DELETE joins target on key+owner_token,
   only copied rows deleted. `testTransferRaceCompletedRowNotDeleted`
   completes the live row between copy and delete (fake callback):
   row survives, next transfer moves it, replay works.
8. Sweep tri-state: `couponStep` returns ok/exceeded/transient;
   coupon-lock timeout, coupon/reservation exceptions leave the
   complete draft + record for the next sweep; definitive cap
   still discards. `testSweepTransientKeepsDraftExceededDeletes`
   (lock-fail, reserve-throws, exceeded).
9. Gate wc/v4: orders/batch regex v[1234]; standalone
   `/wc/v4/refunds[/id]` POST/DELETE needs `jaam_refund_orders`.
   `testV4OrdersAndRefundsGate` + batch v4 in
   `testBatchGateAllVersions`; fix1 string contract updated.
10. form-pay: Woo item filters (visible/name/class/
    quantity_html), `wc_display_item_meta` between meta
    start/end, no-available-methods message filter.
    `testFormPayItemFiltersAndMeta` renders the template.
11. Arch parser: use-namespace, grouped use, string class names
    (single/escaped backslashes) all produce edges.
    Parser-level negative fixture test in
    `tests/js/phase6-fix2-server.test.mjs` (4 forms, cycle
    detected); real tree `check-architecture` clean.
12. Growth-cap: archive-render.js 355 and main.js 283 capped at
    current size delta 0, plus phase-6-touched toast 284,
    modal 291, megamenu 210, WooCompat 278. No baseline raised.
    `check-growth-cap` green at builder time.
13. Probe: HPOS asserts flipped option value; email claims
    order-scoped (seller+customer rows for this order id);
    noindex parses robots meta tag; dotted-mobile check (item 6).
    `py_compile` ok; live run is the integrator's.
14. Docs: plan-consistency re-run GREEN (0 fail, 1 visual
    manifest warning, 108 allowlist entries) — historical
    page-size line rephrased in fix-round-2/integration.md,
    audit-round-3 report lines allowlisted with reason+line
    hash (refresh script, +10 lines only). BUILD-STATE fix2
    line carries cc7faea committed+pushed, fix3 server line
    appended. G6: audit-3 evidence fresh, open item is audit 4,
    decision 7 (Woo JS order-route exemption) with options,
    recommendation (limited exemption + phase-8 prune
    JS-P8-T19), current default, deadline G8/pre-launch, not
    blocking phase 7. G6 stays RED, no fake pass/signature.

## Targeted evidence (builder)
- `Phase6Fix2ServerTest` 24/24 (117 assertions; +5 new tests).
- `Phase6CTest` 19/19; `testStatusGateAndAnalytics` green.
- `tests/js/phase6-fix2-server.test.mjs` 4/4.
- `check-architecture` clean; `check-growth-cap` green;
  plan-consistency green 0 fail / 1 warning (before this file;
  integrator re-runs after client lands).
- Known isolation error, pre-existing, not from fix3:
  `Phase6Fix1ServerTest::testCompareHeaderCategorySlug` alone
  misses Catalog classes other suites load first (full suite
  was green at cc7faea); integrator full suite decides.

## Carry explicit, not PASS
PHP coverage, visual diff/CWV, G6 red + 7 owner decisions +
P0 inputs, Woo+jQuery order-route JS (decision 7, phase 8),
GET /state cookieless guest, sitemap noindex + compare print
header, flat core wiring + legacy cycles, arbitrary-separator
legacy mobile rows beyond Woo forms, email deliverability,
mode1 line_total summary + live Store hook check pre-launch.
Next: integrator serial full suite + probe, commit+push,
audit round 4.
