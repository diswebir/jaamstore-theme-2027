# Phase 2 micro-fix round 12 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `aea1316`, large
uncommitted phase-2 tree. Doc-only partition: ledger
(`plan/phase2-execution/task-ledger.md`), G2 gate record
(`plan/gate-records/G2.md`) and BUILD-STATE annotation/main-paragraph
lines. No code/tests edited, no commit, no push, checker stored
output not refreshed (E does it last). A core and B theme ran in
parallel; nothing below claims their fix results — it mirrors the
r12 audit facts and prices the work until E live proof spends it.
Inputs read: BUILD-STATE tail, `audit-round-12/{synthesis,pm,
architect,seo-perf,security}.md`. Owner items were not faked: G2
session/signatures or G1-waiver carry-over, push order, T56 coupon
cap source, deferrals, T58 operator/data, actual coefficient,
ADR-026 and the JS-P0-T42/T43 records all stand exactly as before.

## R12 numbers, current everywhere touched

Audit r12 average **9.70125** (77.61/8; architect 9.62, WP/Woo
9.94, UX/UI 9.86, SEO/perf 9.75, security 9.87 doc, QA 9.26,
merchant 9.67, PM 9.64), above 9.5 with proven defects remaining,
six personas voting commit-checkpoint, security and PM NO, seller
NO. Blockers named in every current-state mirror: product type
VALUE casing/punctuation (`VARIABLE`, `variable.`, REST batch +
form, seller + admin) bypassing type-clear judging/audit/purge
with sale bounds cleared and a purchasable retained-price parent;
all-or-nothing type-purge snapshot; `MetaCapGuard::guardRefundRest`
`get_params` before the route/method gate on every REST; blocked-
queue core half unbounded (all items of 5 batches, worst 5000
rows, plus title lookup with unfiltered history scan per price-tab
open); mixed-queue >100/<=100 guidance overgeneralization; PM doc
mirrors/session table. Ledger stays **28 built / 33 partial / 1
open (T58)** of 62, task remaining **6.75**, actuals unrecorded
**0/62**; no task was promoted in rounds 6 to 12 and no actual was
invented. G2 red unsigned, accepted value **0%**, GW11/T56/T58/GW8
stand, no push. Denominator **83/90** and growth baseline
**1790/2252/2967** restated as current where the r12 bullet lands.

## PM items closed

- **Duplicate r11 E heartbeat (BUILD-STATE)**: the 22:56 UTC
  "micro-fix r11 INTEGRATION E done" line is annotated in place as
  a duplicate record of the 22:54 UTC line above — same session,
  counted once, not a second integration (the r9/r10 pattern).
  History not deleted.
- **Ledger session table**: the malformed fix-r10 row (2 cells) and
  audit-r11 row (6 cells, fix-r10 output glued under audit r11)
  are split back into two 4-cell rows with the fix-r10 output under
  its own name. Missing fix-r11 row added with mtimes verified by
  `stat` (UTC, 2026-12-17): C 22:27:15, B 22:28:50, A 22:31:51,
  E-integration 22:55:33. Fix-r10 E mtime annotated honestly:
  first landing 22:17:47, file mtime **22:25:53** after the
  package-bytes rewrite in fix-r11 C. Calibration span now ends at
  fix-r11 E: builders 14:00:17 to 22:55:33 = **8:55:16** wall
  clock, still explicitly not person-days and not an actual.
  Table title, BUILD-STATE main paragraph and both G2 session
  references updated to match.
- **G2 line 69 stale tail**: the fix-r8 bullet no longer says in
  the present tense that confirmation audit r9 is before any
  commit; its tail now advances through fix r9/audit r10/fix
  r10/audit r11/fix r11/audit r12 to micro-fix r12 + confirmation
  r13 before any commit, with the governing label naming GW15
  open until E live proof and GW14/GW13/GW12 spent — the same
  pattern as lines 68/70/71. Every other bullet tail (68, 70–75)
  was likewise advanced from "audit r12 before commit" to "audit
  r12 done, micro-fix r12 + audit r13 before commit" with the new
  label, historical gate/load figures inside those bullets
  annotated as that round's / pre-GW15 where they read as current,
  and a new audit-r12 evidence bullet sits after the fix-r11
  bullet naming all blockers above.

## Priced item (GW15, was unpriced in audit r12)

Recorded as a gate-work row, not a plan task, so the 62-task count
and task remaining do not move, but it is counted in total load,
deadline buckets and capacity:

- **GW15 micro-fix r12, 0.80, owners core 0.50 + theme 0.25 +
  delivery/docs 0.05, deadline G2S-2 and before any commit, open
  until E proves it live.** Ledger-scale pricing: core two
  "one fix+test+live session" steps — (1) type-value normalization
  with `sanitize_title` parity everywhere type is judged +
  per-key type-clear purge gated on the type check + batch/form
  seller+admin casing/space/punctuation regressions for
  grouped+variable; (2) MetaCapGuard route/method gate before
  `get_params` with counting test within the growth cap + queue
  aggregate counts and title-only bounded lookup with the payload
  seam unchanged + QA cheap locks (snapshot gate, coreSupplied
  lookup) and the optional scalar order-status guard. Theme one
  step: accurate per-batch/conditional mixed-queue guidance +
  mixed-queue test, dead alias tolerance removed if zero
  producers are confirmed else the producer documented, no JS
  graph growth. Delivery/docs 0.05: this doc sync (checker stored
  refresh stays GW4 0.05, not double-counted).
- **Queue aggregate vs GW8 allocation, no double count**: the
  queue aggregate/title-only work is priced here in GW15 and done
  pre-commit in micro-fix r12, not in GW8. GW8 stays **1.10**
  (panel split 1.0 + VIEW_CAPABILITIES mirror test 0.10, theme,
  before phase-3 code); the queue item was never inside that
  1.0+0.10 sum, so nothing is subtracted from GW8 and nothing is
  counted twice. Stated in the ledger GW8 and GW15 rows, the
  capacity section, G2 header/tasks/buffer/item 20 and
  BUILD-STATE.
- **GW11 lazy tab-5 result invisible without JS, 0.10, owner
  theme, deadline G2S-2, stays open exactly as priced in r8.**
  Not closed through audit r12 and not part of micro-fix r12; fix
  or recorded acceptance with witness still required.

Arithmetic, shown in ledger, G2 and BUILD-STATE: gate base before
the session was GW2-GW5 0.45 + GW11 0.10 = **0.55** with load
6.75 + 0.55 = **7.30**; with GW15 open it is 0.45 + 0.10 + 0.80 =
**1.35** and load 6.75 + 1.35 = **8.10** (8.35 with conditional
GW6 reserve 0.25; GW8 1.10 separate; after GW15 is spent by E
live proof, gate 0.55 and load 7.30 again). Deadline buckets:
G2S-5 0.15 + G2S-4 0.20 + G2S-2 5.85 (task 4.55 incl. T58
preparation slice 0.25, plus GW2/GW3/GW4 0.40, GW11 0.10, GW15
0.80) + G2S-1 1.90 = 8.10 (after GW15 is spent, G2S-2 5.05 and
total 7.30). Owners with gate work: theme 2.00, QA 3.45, core
1.00, security 0.45, delivery 1.20. QA bottleneck to G2S-2
unchanged at 3.05 against capacity 4.0 (headroom 0.95); GW15
sits on core/theme/delivery, not QA (cumulative to G2S-2: theme
1.65, core 1.00, delivery 0.45, all under 4.0; full GW6
consumption 3.30 and a second same-size red 3.55 still fit the
7-day plan).

## Commit label

A local commit is allowed only as an explicitly incomplete
checkpoint and only with average above 9.5 and no proven fixable
defects, labelled (in BUILD-STATE main paragraph, G2 header and
bullet tails 68–76, phase-3 entry, and the ledger current-state
block): G2 red unsigned, accepted value 0%, ledger 28/33/1,
remaining 6.75+1.35 gate work (GW15 0.80 until E live proof and
6.75+0.55 after it is spent; GW14, GW13 and GW12 spent by E live
proof), **GW11 0.10 open**, T58 open, T56 undecided, GW8 1.10
before phase-3 code, no push. Micro-fix r12 (A/B/C + E live) and
confirmation audit r13 are before any commit. The exception to
the "phase complete" rule for this checkpoint is recorded in
BUILD-STATE and G2; a checkpoint is not phase-2 completion and
not a G2 pass. Phase-3 entry still needs all three: average
above 9.5 plus local commit, GW8 done, and G2 pass or Reza's
explicit named decision recorded in G2.

Stale-mirror machine search after edits (ledger, G2, BUILD-STATE):
no "audit r12 before commit", no "audit r9 before commit", no
rounds-6-to-11, no current-after-audit-r11 headings remain;
historical r11 mentions (audit/fix evidence, spent GW14, session
rows) stay.

## Checker

Before edits: green, 0 failures, 1 warning, 280 plan docs / 288
grep docs, allowlist 66, run to stdout only. After edits: green, 0 failures, 1 warning, 281 plan docs / 289 grep
docs, allowlist 66, run to stdout only.
Stored output `plan/phase0-execution/plan-consistency-output.md`
was **not** refreshed (mtime 2026-12-17 22:55:54 UTC, unchanged);
integration E refreshes it last, after all micro-fix r12 reports
land.
