# Phase 6 fix round 3 — integration (HEAD 3d82fad + client 1–5 + server 6–14 uncommitted)

No commit/push (orchestrator). `refrence/` untouched. JS
route/session/lazy caps unchanged. Post-merge `sync:version`
(→ `1.0.0+1d7844d3`, 25 graph files) + `build:js` + `build:css`
re-run; probe OUTPUT/BACKUP moved to fix-round-3 names
(`jaam-phase6-fix3-backup.sql`).

## Growth-cap re-ratchet (shared baseline verified)
Client growth ratcheted to landed size: compare-tray 191→195,
orders 765→777, compare 346→352, ClientConfig 102→135. Server
new hub caps verified exact, delta 0: archive-render 355,
main 283, toast 284, modal 291, megamenu 210, WooCompat 278.
167 capped files total; no JS budget cap raised.

## Full serial suite (final tree)
- PHPUnit: **1203/1203 OK, 18874 assertions**. First full run
  had 2 failures (integrator-closed below, targeted green,
  then full re-run green). The pre-existing isolation error in
  `Phase6Fix1ServerTest::testCompareHeaderCategorySlug` did
  not occur in the full suite.
- Vitest + JS coverage: **715/715, 55 files**; coverage lines
  92.69 / branches 75.09 / stmts 89.35 / funcs 86.65,
  check-coverage green. Per-file (lines/branches): tray
  99.04/79.34, compare 96.75/75.14, orders 93.89/72.20.
- Checks green: architecture, css-bundles (18 files, no
  drift), version (1.0.0+1d7844d3), growth-cap (167 files),
  woo-versions, font, package (211 entries, 34 derivatives,
  41 required, 0 leaks), plan-consistency **0 fail**, 1
  visual-manifest warning (not PASS).
- `test:plan-consistency` NOT completed: stopped by the
  integrator after 11/109 tests ok, 0 failures (each test
  re-runs full consistency on a temp root; projected ~45 min,
  not lean). Not a PASS; the plan-consistency check itself
  is green above.
- PHP coverage: no driver in portable PHP (carry, unchanged).

## Defects found & closed by integrator (proven, targeted each)
1. **Stale growth-count contract**: server item 12 added 6 hub
   caps (161→167) but `phase2-fix-round5-e` still asserted
   161. Updated to 167 with provenance comment; targeted 5/5.
2. **Phase6A fake DB blind to JOIN delete**: fix3 #7 changed
   transfer delete to `DELETE g ... INNER JOIN`; the older
   Phase6A fake only matched `DELETE FROM ...`, so the guest
   row survived transfer in that fake (full-suite failure,
   product SQL correct). Fake now mirrors the join semantics
   (copied key+owner only, settled only), same as the fix2
   server fake. Targeted green.
3. **v4 gate test caps global**: full-suite load order makes
   FixRound1A's `current_user_can` stub (reads `jaam_a_caps`)
   win; the new v4 test set only `jaam_c_test_caps`, so the
   refund-capable case still errored. Test now sets both
   globals (existing pattern at the batch-gate test).
   Targeted green.
4. **Probe robots parser single-quote blind**: first live run
   38/39, `state-pages-noindex` all False. WP core emits
   `<meta name='robots' content='noindex, follow' />` with
   single quotes (robots-template.php:49); the new meta parser
   accepted only double quotes. Parser now accepts both,
   still meta-tag-only (substring in body does not pass,
   targeted asserts). Probe re-run 39/39.

## Live probe (serial, marker /tmp/jaam-live-owner, backup jaam-phase6-fix3-backup.sql, full restore)
**39/39 PASS** (`fix-round-3/live-probe.txt`), restore home
200 / 6 products, marker removed. Fresh/strengthened checks
all live:
- Dotted mobile: trace 200 + mode-2 coupon identity
  (`coupon_exceeded=1`) with the dotted form.
- HPOS flipped option asserted: `storage=1607:1:1:1:no`
  (posts row + wc_orders row + coupon count + option=no),
  order 201 + trace 200 on flipped storage.
- Email order-scoped: seller + customer recipients captured,
  claim `1602:sent:sent` for this order.
- noindex by robots-meta parse: compare/wishlist/tracing/
  cart/checkout/my-account all True on 200.
- Sentinel 987654321 zero leak (catalog DTO, product/variable
  pages, cart total 1,050,000, inquiry variation 422);
  concurrency: CAS toggle ×6 final state preserved, coupon
  lock [201,422,422] losers real, same-key orders one row +
  `order_reserved=1606:1`; shipping quote methods=1; T20
  registration uniform 200/200; Woo JS orders route reported
  (woo 40,029 + jQuery 36,857 gzip, decision 7, not PASS).

## Explicit carries (not PASS)
- PHP coverage (no driver, CI/owner), visual diff T17/T31 +
  manifest warning, CWV lab — not measured.
- Gate G6 red; seven owner decisions (incl. decision 7 Woo JS
  order-route exemption, deadline G8/pre-launch) + P0 inputs
  in plan/gate-records/G6.md. Woo+jQuery cart/checkout JS
  (JS-P8-T19 phase 8; exemption never generalized).
- `GET /state` cookieless guest paid; sitemap noindex +
  compare print header (phase 8); flat core wiring + legacy
  full-graph cycles; arbitrary-separator legacy mobile rows
  beyond Woo forms; email deliverability at launch; mode1
  line_total raw summary + live Store API hook check mode2
  pre-launch.
- `test:plan-consistency` incomplete (above), not PASS.
- Phase 6 NOT complete, phase 7 entry NO until audit round 4
  > 9.5 with no proven defect. Next: commit+push (orchestrator),
  audit round 4.
