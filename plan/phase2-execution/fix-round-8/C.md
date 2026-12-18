# Phase 2 micro-fix round 8 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `aea1316`, uncommitted
tree. Doc-only; no commit, no push, no code behaviour change (checker
output scope sentences only). Inputs read:
`audit-round-8/{synthesis,pm,qa}.md`. Owner items were not faked:
G2 session/signatures or G1-waiver carry-over, push order, T56 coupon
cap source, deferrals, T58 operator/data, actual coefficient, ADR-026
and the JS-P0-T42/T43 records all stand exactly as before.

## R8 numbers, current everywhere touched

Audit r8 average **9.5575** (76.46/8; architect 9.56, WP/Woo 9.52,
UX/UI 9.82, SEO/perf 9.73, security 9.48 doc, QA 9.15, merchant 9.63,
PM 9.57), above 9.5 with proven defects remaining, only SEO voting
commit-checkpoint and seven NO. Coverage denominator **81/88** and
growth baseline **1790/2252/2967** restated as current in BUILD-STATE,
G2 and the ledger. Ledger stays **28 built / 33 partial / 1 open
(T58)** of 62, task remaining **6.75**, actuals unrecorded **0/62**;
no task was promoted and no actual was invented.

## Stale mirrors synced

- **BUILD-STATE main phase-2 paragraph**: fix r7 "in progress" and
  audit r8 "ahead" replaced with fix r7 done (live negative probes
  zero-change, 81/88, 1790/2252/2967, schema v4/ADR-030), audit r8
  result with all eight scores, micro-fix r8 A/B/C plus integration E
  and confirmation audit r9 before any local commit, and the
  checkpoint-incomplete commit rule (below). Session-table reference
  and active-item count updated to match.
- **G2 header and phase-3 entry section**: r6 average / r7 pending
  replaced with r8 average 9.5575 and scores, micro-fix r8 plus
  confirmation r9, and the checkpoint-incomplete rule. G2 item 12
  acceptance moved from audit r7 to audit r9 after micro-fix r8, and
  item 12 is now active (20 items, 14 active: 20 minus 4 done minus
  items 14/20 with no pre-session action). Item 9 now names the final
  checker stored-output refresh as integration E's last step in
  micro-fix r8. A new audit-r8 evidence bullet sits after the fix-r7
  bullet; historical bullets keep their own round's numbers.
- **Ledger header and session table**: title now micro-fix r8 C, with
  a current-state blockquote (r8 numbers, priced items, arithmetic).
  Session rows added with exact report mtimes (UTC, 2026-12-17):
  fix r7 C 19:35:41, B 19:37:24, A 19:44:08, E-integration 20:03:23;
  audit r8 merchant 20:05:21, pm 20:05:37, seo-perf 20:05:43,
  architect 20:06:11, ux-ui 20:06:29, qa 20:07:39, wp-woo 20:07:44,
  security 20:09:27, synthesis 20:09:40. Calibration span updated to
  builders 14:00:17 to r8 synthesis 20:09:40 = 6h 9m 23s wall clock,
  still explicitly not person-days and not an actual.
- **Checker scope sentence**: the stored-output scope and hash-scope
  sentences in `plan-consistency.py` now match the corrected
  docstring and the code (`grep_files` = plan docs plus top-level
  phase-0 reports): phase-1/2 audit/fix reports are inside grep and
  hash scope; only `reviews/`, phase-0 audit/fix subfolders and the
  generated output are outside. The stored output itself was **not**
  refreshed; that remains integration E's last step.

## ADR-030 / schema v4 acceptance line

Added to G2 items 12 and 20 and to the ledger (current-state block
and accounting): both batch-table status columns widened
varchar(16) to varchar(32), migration idempotent, proven live on an
old varchar(16) table with exact `rollback_conflict` /
`rollback_blocked` round-trip; no remaining, acceptance at the G2
session only.

## Priced items (were unpriced in audit r8)

Recorded as gate-work rows, not plan tasks, so the 62-task count and
task remaining do not move, but they are counted in total load and
capacity:

- **GW10 rollback stranding, 0.25, owner core, deadline G2S-2 and
  before any commit until E proves it live.** Chunked/partial
  rollback completion with conflicts seals `rolled_back` and strands
  conflict rows with no retry form or next step. Being fixed in
  micro-fix r8 A (core: seal `rollback_blocked`, conflict rows
  retryable, non-ok result, audit the blocked transition) and B
  (theme: Persian retry form with product names and guidance). Price
  is the ledger scale step "one fix+test+live session". **Not claimed
  fixed**: remaining stays 0.25 until integration E proves the
  30-row sequence, single-slice partial conflict and successful retry
  after fixing prices, live.
- **GW11 lazy tab-5 result invisible without JS, 0.10, owner theme,
  deadline G2S-2.** The price result renders in the lazy tab-5 slot
  and is not shown without JS until tab 5 loads. Fix or explicit
  recorded acceptance of the limitation with witness, in micro-fix
  r8 B/E; open until E witness or recorded acceptance.

Arithmetic, shown in ledger, G2 and BUILD-STATE: gate base before the
session was 0.45 (GW2-GW5); 0.45 + 0.25 + 0.10 = **0.80**; total load
6.75 + 0.80 = **7.55** (7.80 with conditional GW6 reserve 0.25; GW8
1.10 separate). Deadline buckets: G2S-5 0.15 + G2S-4 0.20 + G2S-2
5.30 (was 4.95, +0.35) + G2S-1 1.90 = 7.55. Owners with gate work:
theme 1.75, QA 3.45, core 0.75, security 0.45, delivery 1.15. QA
bottleneck to G2S-2 unchanged at 3.05 against capacity 4.0 (headroom
0.95); GW10/GW11 sit on core/theme (cumulative to G2S-2: core 0.75,
theme 1.40, both under 4.0).

## Commit rule recorded

A local commit is allowed only as an explicitly incomplete checkpoint
and only with average above 9.5 and no proven fixable defects, labelled
with G2 red unsigned, accepted value 0%, ledger 28/33/1, remaining
6.75+0.80 gate work, T58 open, T56 undecided, GW8 1.10 before phase-3
code, no push. The exception to the "phase complete" rule for this
checkpoint is recorded in BUILD-STATE and G2; a checkpoint is not
phase-2 completion and not a G2 pass. Phase-3 entry still needs all
three: average above 9.5 plus local commit, GW8 done, and G2 pass or
Reza's explicit named decision recorded in G2.

## Checker

Before edits: green, 0 failures, 1 warning, run to stdout only.
After edits: green, 0 failures, 1 warning, 229 plan docs / 237 grep
docs, run to stdout only, with the corrected scope sentence in the
output. Stored output
`plan/phase0-execution/plan-consistency-output.md` was not refreshed
(mtime 2026-12-17 20:03:39 UTC, unchanged); integration E refreshes
it last, after all micro-fix r8 reports land.
