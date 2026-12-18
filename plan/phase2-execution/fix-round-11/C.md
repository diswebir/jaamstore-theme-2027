# Phase 2 micro-fix round 11 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `aea1316`, uncommitted
tree. Doc-only; no commit, no push, no code behaviour change. Inputs
read: `audit-round-11/{synthesis,pm,seo-perf}.md`. Owner items were
not faked: G2 session/signatures or G1-waiver carry-over, push order,
T56 coupon cap source, deferrals, T58 operator/data, actual
coefficient, ADR-026 and the JS-P0-T42/T43 records all stand exactly
as before.

## R11 numbers, current everywhere touched

Audit r11 average **9.62** (76.96/8; architect 9.60, WP/Woo 9.38,
UX/UI 9.86, SEO/perf 9.74, security 9.82 doc, QA 9.26, merchant
9.66, PM 9.64), above 9.5 with proven defects remaining, five
personas voting commit-checkpoint and WP/Woo, security and PM NO.
Ledger stays **28 built / 33 partial / 1 open (T58)** of 62, task
remaining **6.75**, actuals unrecorded **0/62**; no task was promoted
in rounds 6 to 11 and no actual was invented. Coverage denominator
**83/90** and growth baseline **1790/2252/2967** restated as current.

## Stale mirrors synced

- **Duplicate r10 E heartbeat (BUILD-STATE)**: the 22:18 UTC
  "micro-fix r10 INTEGRATION E done" line is annotated in place as a
  duplicate record of the 22:16 UTC line above — same session,
  counted once, not a second integration (the same annotation the r9
  duplicate already carried).
- **Session mtimes and calibration (ledger, BUILD-STATE, G2)**: fix
  r10 E-integration landing corrected from 22:16:43 (the directory
  mtime) to the file mtime **22:17:47 UTC**; the audit-r10 architect
  row now annotates first landing 21:40:15 and the checker-line
  reword in fix r10 C with file mtime **21:47:54 UTC**; the
  calibration span builders 14:00:17 to r10 E 22:17:47 recomputed as
  **8:17:30** wall clock, still explicitly not person-days and not
  an actual. The audit r11 row was added with exact report mtimes
  (UTC, 2026-12-17): merchant 22:19:33, ux-ui 22:19:37, pm 22:19:44,
  seo-perf 22:20:07, architect 22:20:10, security 22:21:21, wp-woo
  22:21:22, qa 22:24:41, synthesis 22:24:50. Table title now "to
  audit r11 and micro-fix r11 C".
- **G2 bullet tails and labels**: the audit-r8, audit-r9 and fix-r9
  bullets no longer say in the present tense that fix r10 and audit
  r11 are before any commit, and the commit labels inside the r8 and
  r9 bullets no longer read "remaining 6.75+0.55 gate work after
  GW12 was spent" without naming GW13; all tails now state fix r10
  and audit r11 are done and fix r11 plus confirmation r12 are before
  any commit, with the current label naming GW14 until E live proof
  and GW13/GW12 spent. The audit-r10 and fix-r10 bullet tails were
  likewise advanced, and a new audit-r11 evidence bullet sits after
  the fix-r10 bullet, naming the proven defects (unguarded Woo
  abilities on `wp-abilities/v1` — product update/create and
  order-status update; route-casing bypass of all dispatch regexes;
  wc-analytics batch regex suffix; non-scalar reason at a third site;
  type-clear purge queue leak on save failure and missing admin
  purge; over-broad wc/v1 route pattern; `get_params` before the
  route/method gate; over-cap conflict guidance; stale doc mirrors);
  historical bullets keep their own round's numbers.
- **Package bytes**: corrected from 1240080 to **1243080 bytes**
  everywhere it was mirrored — both BUILD-STATE r10 heartbeat lines,
  the G2 fix-r10 evidence bullet, and the fix-r10 E-integration
  report itself (same sha256, transcription error; the zip on disk
  is 1243080 bytes, +2121 against r9, not a decrease).
- **BUILD-STATE main phase-2 paragraph, G2 header / tasks section /
  buffer section / items 9 and 12 / phase-3 entry / owner-request
  heading, ledger title / current-state block / accounting /
  gate-work section / capacity section / owner-request heading**: r11
  average 9.62 with all eight scores, micro-fix r11 plus confirmation
  r12, GW14 arithmetic below, session-table references to audit r11,
  and no-promotion rounds corrected to **6 to 11**.

## Priced item (was unpriced in audit r11)

Recorded as a gate-work row, not a plan task, so the 62-task count
and task remaining do not move, but it is counted in total load,
deadline buckets and capacity:

- **GW14 abilities guard and route-casing, 0.50, owner core,
  deadline G2S-2 and before any commit until E proves it live.**
  Woo write abilities on `wp-abilities/v1` (product update/create,
  order-status update) are unguarded and unaudited for the seller,
  and the dispatch regexes are case-sensitive so a differently-cased
  spelling of the same routes escapes the guards. Price is two
  ledger-scale steps of "one fix+test+live session" on one owner:
  fail-closed audited seller refusal across the enumerated Woo write
  abilities surface; and case-insensitive matching in all dispatch
  regexes (RestDispatchGuard, RestSaleDates, WooRequestParse,
  MetaCapGuard) with namespace and base-route regressions. Being
  fixed in micro-fix r11 A. **Not claimed fixed**: remaining stays
  0.50 until integration E proves live that abilities
  product-update/create/order-status and cased wc/v1, orders and
  crafted routes are refused zero-change and audited.
- **GW11 lazy tab-5 result invisible without JS, 0.10, owner theme,
  deadline G2S-2, stays open exactly as priced in r8.** Not fixed in
  r8, r9, r10 or r11 and no explicit recorded acceptance; fix or
  recorded acceptance with witness still required.

Arithmetic, shown in ledger, G2 and BUILD-STATE: gate base before the
session is GW2-GW5 0.45 + GW11 0.10 + GW14 0.50 = **1.05** (GW10,
GW12 and GW13 spent; subtotal without GW14 is 0.55); total load
6.75 + 1.05 = **7.80** (8.05 with conditional GW6 reserve 0.25; GW8
1.10 separate; after GW14 is spent by E live proof, gate 0.55 and
load 7.30). Deadline buckets: G2S-5 0.15 + G2S-4 0.20 + G2S-2 5.55
(task 4.55 incl. T58 preparation slice 0.25, plus GW2/GW3/GW4 0.40,
GW11 0.10, GW14 0.50) + G2S-1 1.90 = 7.80 (after GW14 is spent,
G2S-2 5.05 and total 7.30). Owners with gate work: theme 1.75, QA
3.45, core 1.00, security 0.45, delivery 1.15. QA bottleneck to
G2S-2 unchanged at 3.05 against capacity 4.0 (headroom 0.95); GW11
sits on theme and GW14 on core (cumulative to G2S-2: theme 1.40,
core 1.00, both under 4.0).

## Commit label

A local commit is allowed only as an explicitly incomplete checkpoint
and only with average above 9.5 and no proven fixable defects,
labelled (in BUILD-STATE, G2 header/r8/r9/r10/r11 bullets/phase-3
entry and the ledger current-state block): G2 red unsigned, accepted
value 0%, ledger 28/33/1, remaining 6.75+1.05 gate work (GW14 0.50
core until E live proof and 6.75+0.55 after it is spent; GW13 and
GW12 spent by E live proof), **GW11 0.10 open**, T58 open, T56
undecided, GW8 1.10 before phase-3 code, no push. The exception to
the "phase complete" rule for this checkpoint is recorded in
BUILD-STATE and G2; a checkpoint is not phase-2 completion and not a
G2 pass. Phase-3 entry still needs all three: average above 9.5 plus
local commit, GW8 done, and G2 pass or Reza's explicit named
decision recorded in G2.

## Checker

Before edits: green, 0 failures, 1 warning, 267 plan docs / 275 grep
docs, allowlist 66, run to stdout only. After edits: green, 0 failures, 1 warning, 268 plan docs / 276 grep
docs, allowlist 66, run to stdout only.
Stored output `plan/phase0-execution/plan-consistency-output.md` was
**not** refreshed (mtime 2026-12-17 22:18:06 UTC, unchanged);
integration E refreshes it last, after all micro-fix r11 reports
land.
