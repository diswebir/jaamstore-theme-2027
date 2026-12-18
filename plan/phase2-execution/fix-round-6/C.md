# Phase 2 micro-fix round 6 — agent C (QA/docs)

2026-12-17. Basis: audit-round-6 synthesis (avg 9.556) + qa
(9.20) + pm (9.47) + seo-perf (9.64). No commit/push. G2 red
unsigned; no task promoted; remaining unchanged 6.75.

## 1. CI locks exact-match (QA §3 mutations 6-7, -0.02)

- `tests/js/phase2-fix-round5-c.test.mjs`: font CI lock is now
  exact-line — exactly one workflow line matching
  `^(run: )?npm run check:font$`, no `check:font-` anywhere,
  and `package.json` script exact
  `python3 scripts/build-font.py --check`.
- `tests/js/phase2-fix-round5-e.test.mjs`: same exact-line
  lock for `check:growth-cap` (QA: same substring weakness).
- Mutation proof (in place, restored byte-exact, diff clean):
  `check:font` -> `check:font-mut` red (1 failed/14);
  `check:growth-cap` -> `check:growth-cap-mut` red;
  deleting `V-A47` from RUNNABLE red (below). After restore
  both files green except the pre-existing panel-graph exact
  lock (section 6).

## 2. Visual RUNNABLE exact lock (QA §3 mutation 7)

Same test file: `RUNNABLE` deep-equals
`{V-A01: '/', V-A47: '/no-such-page-fixture/'}`; runnable
cells exactly 18 (9 widths each, widths list locked),
not-runnable exactly 549, every runnable path equals its
RUNNABLE route; Playwright list count locked as
1 manifest + 18 cells + 4 CLS cases parsed from the spec
= 23. Shrinking/growing evidence now requires editing the
lock in the same change.

## 3. T56 owner ask (PM #1, -0.05)

Ledger owner list and G2 owner list both gained item 8:
coupon-cap source with the three options verbatim —
(1) admin coupon template whose limit defines the seller
cap, (2) WooCommerce settings option set by admin,
(3) remove the 30% cap entirely with explicit risk
acceptance/audit-only — deadline **G2S-4** so implementation
+ test + live evidence (0.20 of T56's 0.25) fits by G2S-2;
consequence of no decision by G2S-4 named (session shift in
the allowed window, decided at that point). Until answered
`MAX_PERCENT = 30.0` stays temporary fail-closed, not the
final template rule. (B owns the rejection-message cap
number in code.)

## 4. T58 split named in capacity proof (PM #3, -0.04)

Ledger capacity section, G2S-2/G2S-1 rows, T58 task row and
G2 item 7 now name the split the proof relied on:
**0.25 preparation by G2S-2** (score-report skeleton,
timed-run checklist, dry run on arrived data; delivery) +
**0.75 last day G2S-1** (timed run with real operator +
final report). GW5 0.05 (operator reservation + data prep)
is separate and not deducted from T58. Delivery cumulative
to G2S-2 = GW5 0.05 + T22 0.10 + prep 0.25 = 0.40; last day
0.75; total 1.15. Named consequence if prep slips: last-day
delivery 1.0 vs capacity 0.8, 7-day plan infeasible ->
8 working days or named pre-announcement start, decided
G2S-4. Totals and QA bottleneck unchanged.

## 5. Actuals + stale mirrors (PM #2/#5)

- Session table: fix-round-5 row placeholder replaced with
  real report mtimes (D 18:13:56, A 18:17:12, B 18:19:38,
  C 18:51:26, E-integration 18:51:46 UTC); audit-round-6
  row added (reports 18:53:42-18:57:21, synthesis 18:57:35,
  avg 9.556); fix-round-6 row opened honestly (mtimes at
  landing, E completes). Calibration range updated
  14:00-18:57:35 (4h57 wall, still not duration/actual);
  actuals remain unrecorded for all 62, trigger threshold
  9.55 person-days unchanged.
- Ledger remaining scale synced: 0.10 step is 20 rows
  (T23/T36/T48 axe in, T56 out to 0.25 step T12/T13/T56);
  old "18 rows incl. T56, axe 0.25" text gone.
- G2: budget bullet no longer presents GW7 as open priced
  0.50 (spent in fix round 5, item 10); item 12 acceptance
  now audit r7/session, not stale r5; header last-day now
  includes template 0.35 (T13+T54) and delivery 0.75 split;
  phase-3 entry section restated for r6 (avg 9.556, micro-fix
  + confirmation r7 before local commit); session-table
  references now "to audit round 6" in both places.
- Phase-3 earliest start corrected (PM #4) in ledger entry
  program and G2: two working days after local commit **and**
  G2 disposition (pass or Reza's named decision), whichever
  is later — announcement by 2026-12-24 + session 7-10
  working days later can land weeks after commit.

## 6. Seam split estimates revalidated vs growth (PM #4)

Measured on this tree (E recounts at integration):
Panel.php 1788 lines/48 methods, PricingHooks.php 2180/75,
MetaCapGuard.php 2875/72 vs ADR-027 basis 1446/44, 1544/60,
1106/44 (line growth +24%/+41%/+160%).

- Panel seam 1.0 **confirmed**: extraction is
  onboardingHtml/onboardingItems/onboardingContext (~203
  lines) + ajaxSearchItems/searchItems/searchItemsUncached/
  normalizeFaQuery (~144 lines) = ~347 mechanical lines with
  existing DOM tests; GW8 capacity margin 0.50 (1.10 vs 1.6
  for 2 days) absorbs up to 50% overrun before a third day;
  beyond that phase-3 entry slips day-for-day.
- PricingHooks split 1.5 -> **2.0**, MetaCapGuard split
  1.0 -> **1.75** (pre-phase-6, same owners): moved volume
  and security-review/live-evidence surface scale with
  today's size, not the round-3 basis. Phase-6 entry
  capacity must close on 3.75 total, not 2.5. Recorded in
  ADR-027 r6 amendment (old 1.5/1.0 declared losing text),
  ledger GW8 row and G2 item 20.

## 7. Session JS cap fixed + chunk URL residual (seo-perf §4)

- README §7 gained a general-budget row: panel session JS
  (initial graph + every lazy chunk) **fixed cap 27282 gzip
  bytes** (source basis). Both budget tests
  (`fix-round2-a`, `fix-round2-b`) now assert the literal
  27282 instead of ratchet + sum-of-chunk-budgets, so a new
  chunk no longer auto-raises the ceiling; it fits inside
  27282 or §7 changes by ADR.
- Measured during r6 (after B's panel growth landed):
  session 26761 = initial 17508 + chunks
  3330/1949/2354/229/1391, i.e. 521 under the fixed cap.
  But initial 17508 is **576 over the cap-1500 ratchet
  (16932)** and the r5 exact lock 16808/124 in
  `phase2-fix-round5-e` is stale-red; both budget tests fail
  on the ratchet assert before the session assert. Closing
  that is B/E (split or honest re-ratchet with record), not
  loosening the session cap. Still 924 under governing
  §7 admin cap 18432.
- Chunk URL versioning **not done, exact residual** (in §7
  row + integration.md): dynamic imports
  `admin-price/picker/tools/apply.js` carry no `?ver=` and
  rely on static revalidation; a browser can mix fresh panel
  with stale chunk. Safe mechanism is extending
  `sync-asset-version` to the admin graph specifiers (same
  pattern as main.js), scheduled into GW8 panel seam split:
  panel initial margin is already past the ratchet this
  round, so adding version wiring before the split worsens
  the ratchet gate, and admin-panel.js is B's partition
  this round.

## 8. Stale dist zip + payload growth (QA -0.01, seo-perf §2)

- `dist/jaamstore-theme.zip` (fix-r5 C build, 1228068 B,
  not the final tree's 1228209 B) **deleted**; `dist/` is
  gitignored. Rebuild from final tree is E integration.
- Header/home payload growth explained in
  `plan/phase2-execution/integration.md` (r6 section): the
  +27%/+44% gzip comparison mixes bases — GW1 r4 C measured
  lazy-tab HTTP bodies on the 752 fixture (header 242801/
  gzip 19578, home 145449/9659) while r4 E measured the
  template-carrying lazy payload (281668/184316) and r5 C
  measured JSON payloads (285280/gzip 24862, 187326/13918;
  header HTML 207003 chars, 42 repeater items, 18 templates,
  59 svg, 140 inputs; home 26/11/59/107). Like-for-like raw
  growth vs r4 E is +3612 B (+1.3%) header, +3010 (+1.6%)
  home; gzip jump vs r4 C is the larger body (templates
  moved into lazy payload), not worse compression of the
  same body. Honest residual stands: megamenu repeater
  markup not slimmed (42/26 items, 59 svg), shared-row
  template slimming is B/GW8, weak-device DOM parse metric
  still absent.

## 9. Machine verification (own run)

Ledger recount: 62 unique rows x 12 cells; built 28 (16.0),
partial 33 (20.0), open 1 T58 (1.0), total 37.0; remaining
6.75 with distribution 28x0, 20x0.10, 5x0.05, 3x0.25
(T12/T13/T56), 4x0.50, 1x0.75, 1x1.0; no built row with
remaining >0, no partial/open with 0; actual unrecorded
62/62; by owner template 1.65, QA 3.05, core 0.50,
security 0.45, delivery 1.10; by deadline G2S-5 0.10,
G2S-4 0.20, G2S-2 4.30, G2S-1 2.15; critical 57
(28/28/1), deferrable 5 remaining 0.30; GW base
GW2-GW5 = 0.45, GW6 reserve 0.25, GW8 1.10, GW1/GW7/GW9
spent 0. All match ledger/G2 claims after edits.
Capacity arithmetic rechecked: delivery 0.40 to G2S-2
(0.05+0.10+0.25), 0.75 last day, QA cumulative 3.05 vs
4.0 margin 0.95 unchanged.

Tests run by C: `phase2-fix-round5-c` 14/14 and
`phase2-fix-round5-e` growth-cap lock green (panel exact
lock red from B growth, section 7); mutation reds in
section 1; `fix-round2-a/b` red only on initial ratchet
17508 > 16932 (session 26761 <= 27282 verified by direct
node gzip measurement). Full suites, live probes and
checker refresh are E, last.

## 10. Checker hits for E (no refresh by C)

C ran the checker once for hits and restored the stored
output byte-identical (sha256
`62e74ec89d3bb128a3f4c7a4f6759b02c3e7c67b3c9ef120f4f657dbf69e5495`
before and after; no refresh, no allowlist edit by C).
Result: **red, 6 failures, 1 warning**, scope 211 docs
(203 plan + 8 phase-0 execution) + 3 JSON, allowlist 58.
All 6 hits are audit-round-6 reports, none from C edits:

- `audit-round-6/qa.md:105` cell count 549 != 567
- `audit-round-6/qa.md:183` budget number outside README §7
- `audit-round-6/seo-perf.md:125` budget number outside §7
- `audit-round-6/ux-ui.md:44` cell count 549 != 567
- `audit-round-6/ux-ui.md:268` cell count 549 != 567
- `audit-round-6/wp-woo.md:327` cell count 549 != 567

Warning unchanged: visual manifest canon missing. E:
allowlist these 6 with fingerprints + refresh stored output
LAST after A/B/C reports land (GW4), and complete the
fix-round-6 session-table mtimes in the ledger.
