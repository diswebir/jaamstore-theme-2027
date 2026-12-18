# Phase 2 micro-fix round 13 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `aea1316`, large
uncommitted phase-2 tree. Doc-only partition: ledger
(`plan/phase2-execution/task-ledger.md`), G2 gate record
(`plan/gate-records/G2.md`) and BUILD-STATE annotation/main-paragraph
lines. No code/tests edited, no commit, no push, checker stored
output not refreshed (E does it last). A core ran in parallel;
nothing below claims A's fix results — it mirrors the r13 audit
facts and prices the work until E live proof spends it.
Inputs read: BUILD-STATE tail, `audit-round-13/{synthesis,pm,
security,wp-woo}.md`. Owner items were not faked: G2
session/signatures or G1-waiver carry-over, push order, T56 coupon
cap source, deferrals, T58 operator/data, actual coefficient,
ADR-026 and the JS-P0-T42/T43 records all stand exactly as before.

## R13 numbers, current everywhere touched

Audit r13 average **9.655** (77.24/8; architect 9.65, WP/Woo
9.52, UX/UI 9.87, SEO/perf 9.78, security 9.83 doc, QA 9.27,
merchant 9.68, PM 9.64), above 9.5 with proven defects remaining,
five personas voting commit-checkpoint (merchant/QA conditional),
WP/Woo, security and PM NO, seller NO, no commit. Blockers named
in every current-state mirror: classic-form type-clear combined-
field price poisoning (`product-type=variable&_regular_price=
100000` or `_sale_price`, grouped, cased, on 1000000/500000 judged/
audited clear-to-null, Woo writes the posted price, per-key purge
keeps the changed key, convert-back with no price keys or the same
price resurfaces a purchasable deep cut unjudged/unaudited with a
falsified audit); REST residue of the same family (allowed-band
price/sale dates kept beside type-clear under a clear audit); PM
doc mirrors (duplicate r12 E heartbeat, ledger session heading and
audit-r12 row); dead `recent()` always-zero counter and
`stuckBatches` zero-caller. Ledger stays **28 built / 33 partial /
1 open (T58)** of 62, task remaining **6.75**, actuals unrecorded
**0/62**; no task was promoted in rounds 6 to 13 and no actual was
invented. G2 red unsigned, accepted value **0%**, GW11/T56/T58/GW8
stand, no push.

## PM items closed

- **Duplicate r12 E heartbeat (BUILD-STATE)**: the 23:33 UTC
  "micro-fix r12 INTEGRATION E done" line is annotated in place as
  a duplicate record of the 23:32 UTC line above — same session,
  counted once, not a second integration (the r9/r10/r11 pattern).
  History kept, not deleted.
- **Ledger session table**: heading now reads "table to audit
  r12 and micro-fix r12 (A/B/C+E)". The audit-r12 row now carries
  all eight report mtimes plus synthesis, verified by `stat`
  (UTC, 2026-12-17): architect 22:57:23, merchant 22:57:24,
  ux-ui 22:57:34, seo-perf 22:57:51, pm 22:58:38, wp-woo
  22:58:39, security 23:00:24, qa 23:03:54, synthesis 23:04:13 —
  the PM range 22:57:23–23:03:54 confirmed exactly.
- **Mirrors advanced**: ledger title/current-state/accounting/
  gate-work/capacity/owner-request headings, G2 header, progress,
  every evidence-bullet tail (r8–r12 bullets now end at audit r13
  done + micro-fix r13 + audit r14 before any commit, with the new
  governing label), a new audit-r13 evidence bullet after the
  fix-r12 bullet, G2 items 9 (checker refresh now r13 E last) and
  12 (acceptance now audit r14, GW16 named), phase-3 entry, owner
  requests, and the BUILD-STATE main paragraph. Historical
  gate/load figures inside the r12 bullets are annotated as
  post-GW15 / pre-GW16 where they read as current.

## Priced item (GW16, micro-fix r13)

Recorded as a gate-work row, not a plan task, so the 62-task count
and task remaining do not move, but it is counted in total load,
deadline buckets and capacity:

- **GW16 micro-fix r13, 0.55, owners core 0.50 + delivery/docs
  0.05, deadline G2S-2 and before any commit, open until E proves
  it live.** Ledger-scale pricing: core two "one fix+test+live
  session" steps — (1) blank posted `_regular_price`/`_sale_price`
  beside the sale dates on an allowed form type-clear (same line,
  PricingHooks growth +49/50, no growth) or judge the posted
  prices; regressions seller+admin × variable/grouped/cased ×
  regular-only/sale-only/both, convert-back both spellings judged,
  audit truthful, baseline lock engaged; (2) REST residue (clear
  price/date props on the REST object or judge them) plus dead
  `recent()`/`stuckBatches` removal if grep confirms zero callers,
  else document the caller, with REST type+price/dates regressions.
  Delivery/docs 0.05: this doc sync (checker stored refresh stays
  GW4 0.05, not double-counted).
- **Dead-code vs GW8 allocation, no double count**: the dead
  `recent()`/`stuckBatches` removal is priced here in GW16 and
  done pre-commit in micro-fix r13, not in GW8. GW8 stays **1.10**
  (panel split 1.0 + VIEW_CAPABILITIES mirror test 0.10, theme,
  before phase-3 code); the dead-code item was never inside that
  1.0+0.10 sum, so nothing is subtracted from GW8 and nothing is
  counted twice. Stated in the ledger GW16 row and capacity
  section.
- **GW11 lazy tab-5 result invisible without JS, 0.10, owner
  theme, deadline G2S-2, stays open exactly as priced in r8.**
  Not closed through audit r13 and not part of micro-fix r13; fix
  or recorded acceptance with witness still required.

Arithmetic, shown in ledger, G2 and BUILD-STATE: gate base before
the session was GW2-GW5 0.45 + GW11 0.10 = **0.55** with load
6.75 + 0.55 = **7.30**; with GW16 open it is 0.45 + 0.10 + 0.55 =
**1.10** and load 6.75 + 1.10 = **7.85** (8.10 with conditional
GW6 reserve 0.25; GW8 1.10 separate; after GW16 is spent by E
live proof, gate 0.55 and load 7.30 again). Deadline buckets:
G2S-5 0.15 + G2S-4 0.20 + G2S-2 5.60 (task 4.55 incl. T58
preparation slice 0.25, plus GW2/GW3/GW4 0.40, GW11 0.10, GW16
0.55) + G2S-1 1.90 = 7.85 (after GW16 is spent, G2S-2 5.05 and
total 7.30). Owners with gate work: theme 1.75, QA 3.45, core
1.00, security 0.45, delivery 1.20. QA bottleneck to G2S-2
unchanged at 3.05 against capacity 4.0 (headroom 0.95); GW16
sits on core/delivery, not QA (cumulative to G2S-2: theme 1.40,
core 1.00, delivery 0.45, all under 4.0).

## Commit label

A local commit is allowed only as an explicitly incomplete
checkpoint and only with average above 9.5 and no proven fixable
defects, labelled (in BUILD-STATE main paragraph, G2 header and
bullet tails, phase-3 entry, and the ledger current-state block):
G2 red unsigned, accepted value 0%, ledger 28/33/1, remaining
6.75+1.10 gate work (GW16 0.55 until E live proof and 6.75+0.55
after it is spent; GW15, GW14, GW13 and GW12 spent by E live
proof), **GW11 0.10 open**, T58 open, T56 undecided, GW8 1.10
before phase-3 code, no push. Micro-fix r13 (A/C + E live) and
confirmation audit r14 are before any commit. The exception to
the "phase complete" rule for this checkpoint is recorded in
BUILD-STATE and G2; a checkpoint is not phase-2 completion and
not a G2 pass. Phase-3 entry still needs all three: average
above 9.5 plus local commit, GW8 done, and G2 pass or Reza's
explicit named decision recorded in G2.

Stale-mirror machine search after edits (ledger, G2, BUILD-STATE):
no "audit r13 before commit", no rounds-6-to-12, no
current-after-audit-r12 headings, no session-table-to-r11 heading,
no `remaining 6.75+0.55` label remain; historical r12 mentions
(audit/fix evidence, spent GW15, session rows, the 23:32/23:33
heartbeat lines themselves) stay.

## Checker

Before edits: green, 0 failures, 1 warning, 293 plan docs / 301
scanned docs, allowlist 66, run to stdout only. After edits:
green, 0 failures, 1 warning, 294 plan docs / 302
scanned docs, allowlist 66, run to stdout only. Stored output
`plan/phase0-execution/plan-consistency-output.md` was **not**
refreshed (mtime 2026-12-17 23:32:53 UTC, unchanged);
integration E refreshes it last, after all micro-fix r13 reports
land.
