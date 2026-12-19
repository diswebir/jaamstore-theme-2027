# Phase 6 fix round 4 — integration (HEAD 3146e91 + fix4 uncommitted)

No commit/push (orchestrator writes the post-push status line —
pattern break for the BUILD-STATE/G6 staleness of rounds 2–4,
recorded in G6). `refrence/` untouched. JS route/session/lazy
caps unchanged; wishlist margin lock intact (budget test green).
`sync:version` -> 1.0.0+8c5a9042 (25 graph files), `build:js`
manifest refreshed, `build:css` re-run.

## Items (audit round 4 synthesis 1–9)
1. Mid-plus mobile: `+` stripped like every Woo separator in
   normalizeMobile (98/0098 folding unchanged); mobileForms adds
   `+` separator groupings + `+09…`/`09…+`/`++98…`/`+98+…`/
   `0098+…` legacy forms. PHP test (normalize/forms/count/
   usageExceeded fresh-email/write-canonical/trace equality/
   guestIdentities) + live probe mid-plus trace+coupon check
   (`coupon_exceeded/forms=1:1`).
2. Tray focus: rescue inside render() before hiding, only when
   focus is still inside the tray (optimistic emit, external
   auth-loss emptying, clear/last-remove all covered; a user who
   tabbed away during pending keeps focus — no post-settle
   steal). Target: compare trigger, else h1, else [id=main]
   (wishlist page has no trigger). Test: wishlist-shaped
   fixture, external empty, tab-away.
3. Wishlist rail: getCards catch renders Store truth
   (counter/grid), revives the rail button, error + retry via
   load(); next/retry focus only if focus never left the rail.
   Test: catalog failure after toggle, retry recovers card.
4. Shared ?ids= add-before-load: pre-load picker adds recorded
   on unloaded emits; first loaded snapshot rebuilds
   shared+added (still in Store list, capped at 4) instead of
   equality return. Test: settle-before-load order.
5. PHP direction parser case-insensitive + module canonicalized
   against real dirs (use/grouped/string/USE forms). Fixture
   test with lowercase/upper forms + cycle detection.
6. JS budget graph + cycle guard accept single/double/backtick
   quotes (importRes in budget test, jsImportSpecs exported
   from check-architecture). Synthetic fixture tests both.
7. Growth caps: all 22 remaining phase-6 product files capped
   delta=0 (189 total, Woo overrides included, no exemption);
   fix4 growth re-ratcheted exact (orders 777->797, compare
   352->369, CouponUsageGuard 690->696, OrderInput 175->178;
   tray 195->193, main 283->279, store 760->758 DOWN;
   Enqueue baseline NOT raised). Budget offset golf in
   main/store/navigation (queued-method loop, FA_DIGITS string,
   uuid/deepFreeze/emit) so caps and the wishlist margin lock
   hold with no cap raised.
8. test:plan-consistency FULL serial run: **109/109 OK**
   (`npm run test:plan-consistency`, 3515.904s, rc=0,
   2026-12-19T06:02:45Z–07:01:22Z; first attempt reached
   89+/109 ok 0 fail before a runtime restart wiped /tmp —
   rerun in full, not a subset claim). JS coverage floors
   re-ratcheted ~2pts under measured (orders 92/70, tray
   97/78, compare 95/74, store 89/71, picker 95/79,
   compare-store 98/89). Probe nits: mail log sliced from
   pre-order snapshot (order-scoped), oid lookups orderby
   date DESC, robots_noindex parser self-asserts run at every
   probe start.
9. Docs: BUILD-STATE fix3 line now dc0a02b committed+pushed;
   G6 synced to audit4 (9.4625, 3146e91 on dc0a02b), evidence
   1203/715/39, fix3 client/integration reports listed, open
   item = audit5 after fix4, post-push line owned by
   orchestrator (explicit). plan-consistency allowlist +
   hashes for audit-round-4 budget lines (pm/seo-perf/wp-woo).

## Full serial suite (final tree)
- PHPUnit: **1204/1204 OK, 18893 assertions**.
- Vitest + JS coverage: **721/721, 55 files**; coverage lines
  92.72 / branches 75.16, check-coverage green. Per-file:
  tray 99.00/80.64, compare 96.92/75.84, orders 94.03/72.59,
  store 91.08/72.37. (First coverage run 718/721: growth-count
  contract, tray fetch ids-encoding + [id=main] selector;
  second 719/721: Catalog cap count, JS manifest drift; each
  closed targeted, then full re-run green.)
- Checks green: architecture, growth-cap (189 files),
  css-bundles (18, no drift), version (1.0.0+8c5a9042),
  woo-versions, font, package (211 entries, 34 derivatives,
  41 required, 0 leaks), plan-consistency 0 fail, 1
  visual-manifest warning (not PASS).
- Live probe serial (marker /tmp/jaam-live-owner, removed):
  **40/40**, restore home=200 products=6
  (`fix-round-4/live-probe.txt`). First run 39/40: trace-gate
  recovery 429 — dotted+mid-plus traces consumed the trace
  rate budget; probe now clears rate rows before the gate
  check (fixture isolation, same as clear_rate later), rerun
  40/40. Sentinel zero on all measured surfaces.
- PHP coverage: no driver in portable PHP (carry, unchanged).

## Carry explicit (not PASS)
PHP coverage, visual diff T17/T31 + manifest warning, CWV,
G6 red + 7 owner decisions + P0, Woo+jQuery order route
(JS-P8-T19), GET /state cookieless, sitemap noindex + compare
print header, flat core wiring + legacy cycles, legacy mobile
rows beyond Woo forms, email deliverability, mode1 line_total
+ Store hook live check. Phase 6 NOT complete, phase 7 entry
NO until audit round 5 >9.5 with no proven defects.
