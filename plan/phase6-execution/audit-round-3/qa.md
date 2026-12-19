# Phase 6 audit round 3 — QA seat (HEAD cc7faea)

**Score: 9.6/10. Phase 6 complete: NO** — code/evidence defects from round 2
(QA 8.8) are closed; vote is NO only on explicit carries + G6 red (below),
not on a proven code defect. No code/commit/push by this seat; `refrence/`
untouched. Full suite not repeated (lean rule); targeted reruns by this seat:
merchant-retry PHPUnit 2/2 OK, wishlist-rail Vitest 2/2 green.

## Round-2 QA defects — verified closed in code, not just claimed
1. **CAS final state**: probe `tests/live/phase6-e-live-probe.py:634-640`
   asserts all statuses ∈ {200,409}, ≥1 success, and final wishlist ==
   before XOR (successes odd) — parity-checked. Log: 6×200, before=after=True.
2. **Reservation order-scoped**: probe `:723-737` counts `wc_reserved_stock`
   `WHERE order_id = <this order> AND product_id`, asserts `==1` + rows==1.
   Log: `order_reserved=1606:1`.
3. **HPOS flipped storage**: probe `:764-793` flips authoritative storage,
   order 201 + trace 200 there, posts row + wc_orders row + coupon count in
   reverted storage asserted. Log: `storage=1607:1:1:1`. Caveat below.
4. **Customer email**: probe `:498-502` asserts seller AND customer address
   in `pre_wp_mail` capture + claim=sent; wording honestly "capture, not
   SMTP delivery" (`:495-497` comment, integration.md).
5. **noindex 200-only**: probe `:524-528` requires `st == 200 and "noindex"`;
   302 no longer passes. All six pages True in log.
6. **Coupon loser real rejection**: probe `:686-700` requires exactly
   2 losers, each 422 with `error.code == "coupon_invalid"`, wins==1,
   guest count==1. Log: `[201,422,422] losers_real=True` — no 429 masking.
7. **T20 live**: probe `:829-834` fresh vs existing registration same
   status, uniform message in both, no `wordpress_logged_in` cookie either
   way. Log: fresh=200 existing=200.
8. **JS floors ratcheted near actual**: `vitest.config.mjs:157-164` vs
   on-disk `coverage/js/coverage-summary.json` (verified by this seat,
   total 92.4/74.62 matches integration): gaps now 1.7–3.4 points
   (store 88/70 vs 91.08/72.37; compare-store 97/88 vs 100/91.39; picker
   94/78 vs 97.23/81.21; tray 96/71 vs 99.08/73.86; orders 88/65 vs
   90.16/67.67; archive-render 92/75 vs 94.04/77.08) — was 12–25.
9. **Behavioural over string tests**: multi-recipient retry is a real
   behavioural test (`tests/php/Phase6Fix2ServerTest.php:762-813`:
   sent recipient gets no second copy, failed recipient retried to sent,
   all-failed never false-sent, empty recipients not vacuous-sent);
   mode2-code/note at `:917-953`. Rerun by this seat: 2/2 OK.
   Retry is unit-only, not in probe — integration.md states this
   explicitly, no live claim made. Accepted: scheduler timing (60/300s)
   is not exercised, only claim semantics.
10. **Flake named + root-caused**: `phase6-coverage` picker lazy-load —
    dynamic `import()` outlasting fixed 6-tick flush under v8 coverage;
    fixed with bounded `vi.waitFor` on the rail condition
    (`tests/js/phase6-coverage.test.mjs:889-891`, timeout 10s). Not a
    timeout raise on the whole test; condition-based. Closed.
11. **Wishlist rail per_page**: integrator-found live defect (rail fetched
    `per_page=8`, server allows 24|60 → 400, rail dead) fixed to
    `per_page=24` (`orders.js:573`, slice(0,8) keeps 8 shown), regression
    assert `tests/js/phase6-fix2-client.test.mjs:508-509`. Rerun green.

## Minor evidence nits (not blocking, fix opportunistically)
- HPOS check does not assert the option actually flipped, and with sync
  enabled both rows exist regardless (`1607:1:1:1`), so `row_ok`
  (`probe:786-787`) cannot discriminate authoritative storage; a silently
  failed flip would still pass. Coupon count via the flipped flag is the
  substantive part and is real. One-line fix: assert
  `get_option(...) == flipped` in the storage probe.
- Email claim query takes latest `seller_email` claim
  (`probe:491-494`), not scoped to this order id; mail-log check is
  substring. Adequate given fixture isolation, not airtight.
- noindex is substring presence in HTML (`probe:527`), not meta-tag parse.

## Carries (explicit, not PASS — agreed honest, block completion vote)
PHP coverage (no driver; denominator 257/292 recounted), visual diff
T17/T31 + manifest warning, CWV lab unmeasured, gate G6 red
(`plan/gate-records/G6.md`, no fake pass/signature), owner decisions +
P0 inputs T44–T47/T55/T56 carried there, Woo-JS orders-route numbers
reported (40,029 gzip) pending §7 decision, `GET /state` cookieless-guest
paid, noindex-in-sitemap (phase 8).

## Verdict
Claimed PHPUnit 1198/1198, Vitest 711/711, probe 38/38 accepted as
reported (coverage summary + targeted reruns spot-verified by this seat;
probe log assertions match probe code). From QA seat: no proven code
defect remains; phase completion still NO until carries/G6 close.
