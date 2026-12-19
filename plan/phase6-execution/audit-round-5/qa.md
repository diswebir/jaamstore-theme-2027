# Phase 6 audit round 5 — QA seat (HEAD 70b2759)

**Score: 9.5/10. Phase 6 complete: NO** — one proven test-infra defect
(budget/cycle regex, below; same future-escape class as round-4 defect
6) plus explicit carries/G6. No product-code defect proven by this
seat. No code/commit/push; `refrence/` untouched; meta suite NOT
repeated (per brief). Targeted rerun by this seat: fix4 budget +
jsImportSpecs Vitest 6 passed/22 skipped; synthetic regex probe below.

Evidence accepted as reported, spot-verified: PHPUnit 1204/1204,
Vitest 721/721 (55 files), live probe 40/40
(`fix-round-4/live-probe.txt`, RESULT 40/40, restore home=200/6,
mid-plus `trace=200 coupon_exceeded/forms=1:1`).

## Meta 109/109 — closed, honesty verified as far as auditable

- Suite really is 109 tests (`grep -c 'def test_'` = 109) and its own
  rule (`tests/plan-consistency/test_plan_consistency.py:8-12`) demands
  command/duration/count — integration records all three
  (`npm run test:plan-consistency`, 3515.904s, rc=0,
  2026-12-19T06:02:45Z–07:01:22Z; window = 3517s, consistent;
  commit c33933f at 07:09:53Z, after the run).
- First attempt disclosed, not hidden: 89+/109 ok, 0 fail, runtime
  restart wiped /tmp, rerun in full — explicitly "not a subset claim".
  Same honesty pattern for coverage first runs (718→719→721, each
  failure named deterministic and closed targeted) and probe first
  run 39/40 (trace 429) → 40/40. No dressed-up numbers found.
- Residual: no raw meta log artifact in repo — claim rests on the
  integration record (same as PHPUnit/Vitest counts). Acceptable;
  saving the log tail next round would make it independently
  auditable. Not blocking.

## Coverage floors re-ratcheted — verified

`vitest.config.mjs:159-171` vs `coverage/js/coverage-summary.json`
(total 92.72/75.16 matches integration): orders 94.03/72.59 floor
92/70, tray 99.00/80.64 floor 97/78, compare 96.92/75.84 floor 95/74,
store 91.08/72.37 floor 89/71, picker 97.23/81.21 floor 95/79,
compare-store 100/91.39 floor 98/89. Gaps now ~2 points (was
3.8–8.3 in round 4). Closed.

## Probe intents — nits closed, intent not weakened

- Mail order-scoped: `mail_before` counted before the order POST
  (`tests/live/phase6-e-live-probe.py:427-430`), log sliced from it
  (`:555-559`); claims still order_id-scoped, both channels `sent`.
- All three `limit=>1` oid lookups now `orderby date DESC`
  (`:564,811,855`).
- `robots_noindex` self-asserts durable in-repo (`:68-77`, both quote
  styles + meta-only negatives) and run at every probe start (`:250`).
- Trace-gate rate-row clear (`:676-678`): intent preserved — gate
  check still asserts no-nonce 403 / bad-Origin 403 / recovery 200;
  rate limiting is not its subject, and `clear_rate()` precedent
  exists (`:748-751`). Acceptable fixture isolation, disclosed.

## Budget all-three-quotes — mostly closed, one proven escape remains

Single/double/backtick now seen by budget graph
(`tests/js/phase6-fix2-client.test.mjs:732-738`) and cycle guard
(`scripts/check-architecture.mjs:109-114`), each with synthetic
fixture (`phase6-fix2-client.test.mjs:806-814`,
`phase6-fix2-server.test.mjs:91-99`); rerun green by this seat.

**Proven defect (test-infra, future-escape):** no-space import forms
still escape both regexes — verified by this seat with the exact
regexes: `import"./a.js"` → budget `[]`, arch `[]`;
`import{a}from"./b.js"` and `export*from"./d.js"` → budget `[]`
(arch catches via `from\s*`). All are valid JS; a future side-effect
import written that way is silently uncharged by the budget graph
and invisible to the cycle guard. Current tree has no such form
(checked), so no present undercount — exactly the round-4 defect-6
class, one spelling narrower. Fix: `\s+` → `(?=[\s{*'"`])`-style
lookahead in both regexes + extend the synthetic fixtures.

Route entry map still hand-maintained (round-4 nit, unchanged);
drift would surface as a budget-test failure only if a route's entry
changes silently — minor, carry.

## Flake

No retry configured (`vitest.config.mjs:34-46`, timeout stays loud
red); fix4 test diff adds no setTimeout/sleep/retry (checked diff
3146e91..c33933f; "retry" hits are the wishlist UI retry button).
First-run failures all deterministic and named. One green 721 run is
not statistical proof, disposition remains correct.

## Carries (explicit, not PASS — agreed honest, block completion)

PHP coverage (no driver), visual diff T17/T31 + manifest warning,
CWV unmeasured, G6 red + 7 owner decisions + P0, Woo+jQuery order
route (JS-P8-T19), `GET /state` cookieless, sitemap noindex +
compare print header, flat core wiring + legacy cycles, legacy
mobile rows beyond Woo forms, email deliverability, mode1
line_total + Store hook live check.

## Verdict

Round-4 QA items (meta 109/109, floor re-ratchet, probe nits) are
genuinely closed with honest first-attempt disclosure. Vote NO on
the proven no-space-import regex escape
(`phase6-fix2-client.test.mjs:734`, `check-architecture.mjs:112`)
and carries/G6; fix is a one-line regex change + fixture lines,
then this seat has no remaining objection beyond carries.
