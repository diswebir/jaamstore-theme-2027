# Phase 2 micro-fix round 17 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `aea1316`, large
uncommitted phase-2 tree. Doc-only partition (`plan/**`): ledger
(`plan/phase2-execution/task-ledger.md`), G2 gate record
(`plan/gate-records/G2.md`), BUILD-STATE main paragraph, and this
report. No code/tests edited, no commit, no push, checker stored
output not refreshed (E does it last). A core runs in parallel;
nothing below claims A's fix results — it mirrors the r17 audit
facts and prices the work until E live proof spends it.
Inputs read: `audit-round-17/{synthesis,pm,architect}.md`,
`fix-round-16/{C,E-integration}.md`. Owner items were not faked:
G2 session/signatures or G1-waiver carry-over, push order, T56
coupon cap source, deferrals, T58 operator/data, actual
coefficient, ADR-026 and the JS-P0-T42/T43 records all stand
exactly as before. The BUILD-STATE r17 heartbeat line (02:15 UTC,
orchestrator) was checked and **not** duplicated — exactly one
`audit r17 COMPLETE` heartbeat stands (`plan/BUILD-STATE.md:238`).

## R17 numbers, current everywhere touched

Audit r17 average **9.69125** (77.53/8; architect 9.64, WP/Woo
9.78, UX/UI 9.87, SEO/perf 9.80, security 9.89 doc, QA 9.26,
merchant 9.65, PM 9.64), above 9.5 with proven defects remaining,
four personas voting commit-checkpoint (QA conditional), architect,
WP/Woo, merchant and PM NO, seller money YES but filter/REST-price
integrity NO, no commit. Blockers named in every current-state
mirror: grouped/variable resync not bound on every named surface
(quick-edit and bulk-edit routine parent saves never heal/resync;
no-type REST save of a grouped/variable parent with non-empty rows
queues neither type-clear resync nor heal, so a draft/stale price
stands in the price filter and REST price; one unified
grouped/variable sync queue bound on form, REST, quick and bulk
whenever posted-or-persisted type is grouped/variable, applied via
the existing validated `applySyncedPrice`, retained-meta purge
staying the type-clear queue, regressions + live seller/admin);
PM doc defects (16 G2 evidence-bullet tails still saying micro-fix
r16 «در جریان» while GW19 is spent, and no fix-r16 evidence bullet
in G2); SEO perf costs (`emptyRowSyncNeeded` type read on every
allowed save incl. simple, legitimately-empty grouped/variable
parent rescanning all children on every routine save with no
negative memo, combined type-clear+heal scanning children twice;
explicit-simple fast reject, consume the heal queue when same-save
type-clear applied, cheap no-published-child probe before the full
scan); QA witness gaps (four green mutations: form
no-price-surface heal bind, persisted-type heal check, heal
final-type re-proof, post-save price-decision second-confirm;
distinct assertions required). Ledger stays **28 built / 33
partial / 1 open (T58)** of 62, task remaining **6.75**, actuals
unrecorded **0/62**; no task was promoted in rounds 6 to 17 and no
actual was invented. G2 red unsigned (20 items / 14 active),
accepted value **0%**, GW11/T56/T58/GW8 stand, no push.

## PM doc defects closed

- **16 G2 bullet tails verb-swapped** (`plan/gate-records/G2.md`
  lines 68–77 and 79–84): every tail that ended «اصلاح ریز دور ۱۶
  (A core/C اسناد + یکپارچه‌سازی E با شاهد زنده) در جریان و ممیزی
  تأییدی دور ۱۷ پیش از کامیت داخلی است» now reads micro-fix r16
  done (GW19 spent by E live proof), audit r17 done (9.69125, 4
  checkpoint votes, architect/WP-Woo/merchant/PM NO, seller money
  YES / filter-REST integrity NO), micro-fix r17 in progress and
  confirmation audit r18 before any commit, with the new governing
  label below. Machine recount after edits: the stale r16
  «در جریان» phrase occurs **0** times in G2, the ledger and
  BUILD-STATE, and «ممیزی تأییدی دور ۱۷ پیش از کامیت» occurs **0**
  times in all three; the only «در جریان» wording added is the
  legitimately in-progress micro-fix r17. A whole-`plan/` grep for
  stale r16 «در جریان» found no other current mirror (remaining
  hits are historical audit/fix reports and watchdog log entries).
- **Fix-r16 evidence bullet added** (`plan/gate-records/G2.md:85`,
  after the audit-r16 bullet at line 84, before the e2e bullet),
  numbers copied exactly from `fix-round-16/E-integration.md`:
  PHPUnit **694 tests, 9331 assertions** (default, reverse and
  random seeds 42/2024/555/99/2025/31337 green), Vitest **527/527
  in 32 files** with JS coverage range **94.09-94.13 /
  79.25-79.29** (E's run was the range ceiling), Playwright
  `--list` gate 65 tests/4 files and visual matrix 23 (not run),
  package **132 entries / 34 derivatives / 41 required**, 0 leaks,
  **1,244,605 bytes**, sha256 `d7bfa15f…`, denominator **83/90**,
  growth PricingHooks **+18**, MetaCapGuard **+49**, Panel **+29**
  inside cap 50, `RestDispatchGuard` **1222 lines uncapped**
  (GW8 split debt), graph initial **16623** (headroom 309), apply
  **1498/1500**, session **26545/27282**, live **32/32**
  (padded dates-only exact revert all four shapes seller+admin
  with lookup onsale 0 and one rejection and admin standing,
  no-type and Tehran controls 403 pre-insert, draft-purge →
  publish → routine form and REST heal, variable heal,
  empty-validated stays empty, conversion poison, exact
  rows/lookup and zero audit on heal), **GW19 0.60 spent** by E
  live proof. PHPUnit 694/9331 and RestDispatchGuard 1222 now also
  stand in the ledger current-state block
  (`plan/phase2-execution/task-ledger.md:37`).
- **Audit-r17 evidence bullet added** (`plan/gate-records/G2.md:86`)
  following the prior-round pattern, with the r17 scores/votes,
  blockers, GW20/GW21 pricing and governing label.
- **Mirrors advanced**: ledger title (line 1), current-state block
  (line 37), accounting (line 103), gate-work heading/intro
  (lines 150–167), capacity section (lines 200–281 incl. G2S−2
  table row, T58 slice, GW6 reserve branch and phase-3 entry
  program), session heading/table/calibration (lines 293–377) and
  owner-request heading (line 378); G2 header (lines 9, 15–19),
  progress (line 54), evidence bullets and tails (lines 68–86),
  buffer (line 96), items 9/12/20 (lines 108, 111, 119), phase-3
  entry (lines 121–137) and owner requests (line 139); BUILD-STATE
  main paragraph (line 14: audit/fix chain, gate arithmetic, QA
  bottleneck/GW6 branch, session/calibration segment, item-12
  priced-rounds list, phase-3 entry). All to audit r17 done /
  micro-fix r17 in progress / audit r18 before commit. Item 9:
  checker stored refresh at the end of fix-r16 E recorded done
  (332 plan docs, 02:06:27 UTC) and the next refresh is the last
  step of fix-r17 E after all r17 reports land (GW4). Item 12:
  acceptance remainder is now audit r18 after micro-fix r17 /
  session and CI evidence, GW20 named open and GW19 spent.
- **Session/calibration mirrors**: ledger session table gained the
  audit-r17 row (line 347; ux-ui 02:08:12, seo-perf 02:08:25,
  architect 02:08:37, merchant 02:08:38, security 02:09:20, pm
  02:09:37, wp-woo 02:10:14, qa 02:14:30, synthesis 02:14:45 UTC
  2026-12-18, exact report mtimes) and its title now runs through
  audit r17 and micro-fix r16 (A/C+E); G2 progress/buffer and the
  BUILD-STATE main paragraph advanced likewise (BUILD-STATE mtime
  list now also carries fix-r16 C 01:24:00 / A 01:30:12 /
  E-integration 02:05:13 and audit r17 ux-ui 02:08:12 to synthesis
  02:14:45 UTC). Calibration range head advanced to audit-r17
  synthesis **02:14:45 UTC** in ledger, G2 and BUILD-STATE, each
  mirror stating the range **is not a work duration** and no
  duration or actual coefficient is derived from it.

## Priced items (GW20 micro-fix r17, GW21 RestDispatchGuard split)

Recorded as gate-work rows, not plan tasks, so the 62-task count
and task remaining do not move:

- **GW20 micro-fix r17, 0.65, owners core 0.50 + QA 0.10 +
  delivery/docs 0.05, deadline G2S-2 and before any commit, open
  until E proves it live** (ledger row line 190). Ledger-scale
  pricing following GW14 0.50 / GW15 0.80 / GW16 0.55 / GW17 0.55 /
  GW18 0.60 / GW19 0.60: core two "one fix+test+live session"
  steps — (1) unified grouped/variable sync queue bound on every
  named surface (form, REST, quick, bulk) whenever
  posted-or-persisted type is grouped/variable, applied via the
  existing validated `applySyncedPrice`, retained-meta purge
  staying the type-clear queue, regressions per surface
  seller+admin; (2) SEO perf guards (explicit-simple fast reject,
  consume heal queue when same-save type-clear applied, cheap
  no-published-child probe before full scan). QA 0.10 (raised from
  the 0.05 of GW18/GW19): the four distinct witness assertions for
  the green mutations plus live-probe witness. Delivery/docs 0.05:
  this doc sync (checker stored refresh stays GW4 0.05, not
  double-counted). Counted in total load, deadline buckets and
  capacity until E spends it on live proof (P1/P4/quick/bulk/stale,
  seller+admin).
- **GW21 RestDispatchGuard split/cap, 0.75, owners core 0.60 +
  QA 0.10 + delivery/docs 0.05, deadline before phase-3 code,
  after the phase-2 internal commit** (ledger row line 191).
  Architect r17 requires the split/cap priced into phase-3 entry
  at the current **1222 lines** (27 methods, uncapped, +221 this
  round, bidirectional coupling with `PricingHooks`), not inside
  GW8 1.10. GW21 is the GW8 sibling line (next free GW number;
  GW20 is the r17 fix): core 0.60 = three natural-seam extractions
  at 0.20 each (dispatch refusal / type-clear+heal sync /
  review+revert+lookup) with growth cap and baseline, QA 0.10
  full-suite and live regression witness, delivery/docs 0.05
  mirrors. **Convention stated explicitly**: GW8 1.10 is *not* in
  the pre-session gate work, the session load, the deadline
  buckets or the session capacity — it is priced separately in the
  phase-3 entry program (ledger gate intro and capacity section,
  G2 header/progress/buffer). GW21 follows that same convention:
  it does **not** enter gate/load/buckets/owners session mirrors;
  it enters only the phase-3 entry total. Entry work is now
  GW8 1.10 + GW21 0.75 = **1.85 person-days**; per-owner entry
  capacity in 2 working days after commit and G2 disposition
  (whichever later) is 1.6 at 80% focus with owners in parallel
  (theme 1.10 bottleneck, headroom 0.50; core 0.60, QA 0.10,
  delivery 0.05), so earliest phase-3 code stays commit + 2
  working days and G2 disposition, whichever later — not the
  commit day. Reflected in ledger entry program, G2 item 20 and
  phase-3 entry, BUILD-STATE main paragraph and every governing
  label.
- **GW11 lazy tab-5 result invisible without JS, 0.10, owner
  theme, deadline G2S-2, stays open exactly as priced in r8.**
  Not closed through audit r17 and not part of micro-fix r17; fix
  or recorded acceptance with witness still required.

Arithmetic, shown in ledger, G2 and BUILD-STATE: gate base before
the session was GW2-GW5 0.45 + GW11 0.10 = **0.55** with load
6.75 + 0.55 = **7.30**; with GW20 open it is 0.45 + 0.10 + 0.65 =
**1.20** and load 6.75 + 1.20 = **7.95** (8.20 with conditional
GW6 reserve 0.25; GW8 1.10 + GW21 0.75 separate; after GW20 is
spent by E live proof, gate 0.55 and load 7.30 again, 7.55 with
reserve). Deadline buckets: G2S-5 0.15 + G2S-4 0.20 + G2S-2 5.70
(task 4.55 incl. T58 preparation slice 0.25, plus GW2/GW3/GW4
0.40, GW11 0.10, GW20 0.65) + G2S-1 1.90 = 7.95 (after GW20 is
spent, G2S-2 5.05 and total 7.30). Owners with gate work and GW20
open: theme 1.75, QA 3.55, core 1.00, security 0.45, delivery
1.20 (after spent: QA 3.45, core 0.50, delivery 1.15). QA
bottleneck to G2S-2 is 3.15 with GW20 open (3.05 + QA slice 0.10)
against capacity 4.0, headroom 0.85, and **3.05 / 0.95** after
GW20 is spent; full GW6 consumption then takes QA to **3.40**
open / **3.30** spent and a second same-size red to **3.65** /
**3.55**, both inside the 7-day plan (cumulative to G2S-2 theme
1.40, core 1.00 open / 0.50 spent, delivery 0.45 open / 0.40
spent, security 0.45, all under 4.0). GW table rows GW1–GW21 are
contiguous, no blank line inside (recounted by machine: 21 rows,
lines 171–191, GW20 remaining 0.65, GW21 remaining 0.75).

## Commit label

A local commit is allowed only as an explicitly incomplete
checkpoint and only with average above 9.5 and no proven fixable
defects, labelled (in BUILD-STATE main paragraph, G2 header and
bullet tails, phase-3 entry, and the ledger current-state block):
G2 red unsigned, accepted value 0%, ledger 28/33/1, remaining
6.75+1.20 gate work (GW20 0.65 until E live proof and 6.75+0.55
after it is spent; GW19, GW18, GW17, GW16, GW15, GW14, GW13 and
GW12 spent by E live proof), **GW11 0.10 open**, T58 open, T56
undecided, GW8 1.10 + GW21 0.75 before phase-3 code, no push.
Micro-fix r17 (A/C + E live) and confirmation audit r18 are before
any commit. The exception to the "phase complete" rule for this
checkpoint is recorded in BUILD-STATE and G2; a checkpoint is not
phase-2 completion and not a G2 pass. Phase-3 entry still needs
all three: average above 9.5 plus local commit, GW8 and GW21
done, and G2 pass or Reza's explicit named decision recorded in
G2.

Stale-mirror machine search after edits (ledger, G2, BUILD-STATE):
no stale r16 «در جریان» tail, no «ممیزی تأییدی دور ۱۷ پیش از
کامیت», no governing `remaining 6.75+0.55` label (it survives only
as the explicit after-GW20-is-spent figure inside the new label),
no current-after-audit-r16 headings, no session title headed at
audit/fix r16, no item-9 checker refresh still owed by fix-r16 E,
no item-12 acceptance remainder at audit r17; historical mentions
(audit/fix evidence bodies incl. «دورهای ۶ تا ۱۶» inside the
fix-r12/audit-r15/audit-r16 G2 bullets, spent GW19 figures
labelled as pre-spend history, session rows, heartbeat lines)
stay.

## Checker

Before edits: green, 0 failures, 1 warning, 341 plan docs / 349
scanned docs, allowlist 66, run to stdout only
(`python3 plan/phase0-execution/plan-consistency.py`). After
edits: green, 0 failures, 1 warning, 342 plan docs / 350
scanned docs, allowlist 66, run to stdout only (the +1 doc is this
report; A's report had not landed when it ran). Stored output
`plan/phase0-execution/plan-consistency-output.md` was **not**
refreshed (mtime 2026-12-18 02:06:28 UTC, unchanged);
integration E refreshes it last, after all micro-fix r17 reports
land.
