# Phase 6 audit round 4 — QA seat (HEAD dc0a02b)

**Score: 9.4/10. Phase 6 complete: NO** — round-3 QA nits are closed in
probe code and live log; vote is NO on (a) the incomplete
`test:plan-consistency` evidence below and (b) explicit carries + G6
red, not on a proven product-code defect. No code/commit/push by this
seat; `refrence/` untouched. Targeted rerun by this seat: budget-graph
Vitest 3/3 green. A targeted plan-consistency subset attempt by this
seat exceeded 4 min for ≤4 tests and was stopped — itself confirming
the suite's cost; no result claimed from it.

Evidence accepted as reported, spot-verified against code/log:
PHPUnit 1203/1203, Vitest 715/715, live probe 39/39
(`fix-round-3/live-probe.txt`, RESULT 39/39, restore home=200/6).

## Round-3 QA nits — verified closed

1. **HPOS flipped asserted**: probe `tests/live/phase6-e-live-probe.py:843`
   requires `option_flipped == flipped`, read back from
   `woocommerce_custom_orders_table_enabled` in the same eval that
   counts posts/wc_orders rows + coupon (`:808-832`). Log:
   `hpos-both-storages from=yes to=no order=201 trace=200
   storage=1607:1:1:1:no`. A silently failed flip now fails. Residual:
   with sync on, `row_ok` (`:835-836`) still cannot discriminate
   authoritative storage — but the option assertion + order created
   after the flip + coupon count keyed on the option (`:825`) make the
   check substantive. Accepted.
2. **Email order-scoped**: claims queried `WHERE order_id = %d` for
   seller AND customer channels (`probe:523-540`), both must be `sent`,
   log `claim=1602:sent:sent`. Residual nits: `mail_log` recipient
   check is still a global substring over the accumulated
   `jaam_probe_mail` option (`probe:541-545`), and the order id is
   resolved by `billing_phone` limit 1 with no orderby (`probe:524-526`)
   — adequate under fixture isolation (unique probe mobile), not
   airtight. Not blocking.
3. **noindex meta parse**: `robots_noindex()` (`probe:53-66`) parses
   meta tags only, both quote styles, still gated on HTTP 200
   (`probe:571`). Integrator's first live run caught the single-quote
   blindness (38/39, all False) and fixed it — the probe demonstrably
   bites. Residual: the claimed "targeted asserts" for the parser are
   not durable in the repo (no test references `robots_noindex`
   outside the probe); regression protection is the live probe alone.
   Minor.
4. **Dotted mobile live**: `probe:463-478` — dotted form traces 200
   and `CouponUsageGuard::usageExceeded` with dotted mobile + fresh
   email returns exceeded; log `trace=200 coupon_exceeded=1`. Note
   honestly: live check calls the guard directly, it is not a full
   fresh-email order attempt; the blocking path is unit-covered
   (server.md item 6). Accepted.

## Budget graph (fix3 item 5) — real, one future-escape

`tests/js/phase6-fix2-client.test.mjs:730-746` walks static imports
(always) + dynamic imports (inside lazy/auto chunks), dedupes against
first load, charges incremental lazy graph per chunk and session;
margin ≥448 locked for archive/single/**wishlist** (`:780-782`);
mechanism proof picker graph ⊇ compare-store+catalog-client and
> file size, main static graph stops at dynamic boundary
(`:824-832`). Rerun by this seat: 3/3 green. Caps unchanged.

Nit (future-escape, same class as the arch-parser defect fixed
server-side in item 11): the graph regexes match **single-quoted**
specifiers only (`:737-738`) — a future double-quoted or backtick
`import "./x.js"` / `` import(`./x.js`) `` escapes the graph silently.
Current tree verified all-single-quote by this seat, so no present
undercount; route entry map is also hand-maintained (`:756-765`) and
can drift from Enqueue. Fix opportunistically: accept both quote
styles + a negative fixture.

## `test:plan-consistency` 11/109 — honest, still an evidence defect

Honesty: exemplary. Integration states NOT completed, 11/109 ok,
0 failures, projected ~45 min, "Not a PASS", and repeats it in
explicit carries (`fix-round-3/integration.md` suite + carries
sections). The plan-consistency **check itself** is green (0 fail,
1 visual-manifest warning). Nothing is dressed up.

But it remains a proven evidence gap, and it breaks the suite's own
standing rule: `tests/plan-consistency/test_plan_consistency.py:8-12`
requires every fix round to evidence the **full** negative suite —
"subset green is not evidence" — with command/duration/count recorded.
Fix round 3 touched exactly what these negative tests guard
(allowlist +10 lines in `plan-consistency.py`, rephrased historical
line, audit-report allowlisting), so 98 unrun mutation tests are
precisely where a broken anchor or a too-wide allowlist would hide.
CI runs the full suite (`.github/workflows/plan-consistency.yml:62-64`)
but no CI result is cited as evidence. Until the full 109 run green
(locally or cited CI), QA cannot call fix3 item 14 closed.

## Flake / coverage floor

- Named picker flake stays root-caused, not retried:
  condition-based `vi.waitFor` (`tests/js/phase6-coverage.test.mjs:889-891`),
  no retry configured, timeout stays loud red (`vitest.config.mjs:34-46`).
  One green 715/715 run is not statistical proof, but disposition is
  correct. No new flake named in fix3; integrator's 2 first-run
  failures were deterministic (stale count, fake-DB join, caps global)
  and each closed targeted — good failure hygiene.
- Coverage floor lag: fix3 raised actuals (orders 93.89/72.20, tray
  99.04/79.34, compare 96.75/75.14 — verified against
  `coverage/js/coverage-summary.json`, total 92.69/75.09 matches
  integration) but floors were not re-ratcheted (`vitest.config.mjs`
  orders 88/65, tray 96/71, compare 93/69). Gaps widened from
  round-3's 1.7–3.4 points to 3.8–8.3 — a regression of that size now
  hides green. Minor; ratchet at next integration.

## Carries (explicit, not PASS — agreed honest, block completion)

PHP coverage (no driver), visual diff T17/T31 + manifest warning,
CWV lab unmeasured, gate G6 red with 7 owner decisions (incl.
decision 7 Woo-JS order-route exemption, deadline G8/pre-launch) +
P0 inputs, Woo+jQuery cart/checkout JS (JS-P8-T19 phase 8),
`GET /state` cookieless guest, sitemap noindex + compare print
header (phase 8), flat core wiring + legacy cycles,
arbitrary-separator legacy mobile rows, email deliverability,
mode1 line_total summary + live Store hook check pre-launch,
`test:plan-consistency` incomplete (above).

## Verdict

No proven product-code defect from the QA seat; probe assertions are
now discriminating (HPOS option, order-scoped email claims, robots
meta parse, dotted-mobile identity) and the budget test measures the
chunk graph. Score held at 9.4 and vote NO until the full
plan-consistency negative suite is evidenced green and carries/G6
close.
