# Phase 2 audit round 10 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–9.
Read: audit-round-9/{synthesis,architect}, fix-round-9/{A,B,
E-integration}, task-ledger GW11/GW12 rows.
Verified by me: code reads with file:line below; targeted
PHPUnit `Phase2FixRound9*` **30/30, 299 assertions OK**
(portable PHP 8.4.23); own probe (real `BulkPriceBatch` +
store decorator) for abandon save-failure; growth checker
run by me, green (+48/+48/+29 vs 1790/2252/2967). Full
suites (PHPUnit 628/7081, Vitest 521), live 42/42, checker
green 245 docs / allowlist 66, denominator 82/89 judged as
E's reported evidence (specific, falsifiable, zero-change
hashes, two live-found defects fixed and re-probed). No
code edited, nothing committed/pushed, `refrence/`
untouched. Only this report written.

## Score

**9.60/10 headline; 9.90/10 excluding owner-only
deductions.** Round 9: 9.59/9.89. Delta **+0.01 headline,
+0.01 excl-owner**. Non-owner deductions −0.10, owner-only
−0.30 (unchanged). The r9 architect blocker — blocked-state
lifecycle, then unpriced — is genuinely closed end-to-end
(core + theme + live), GW12 spent 0.50, gate load
1.05→0.55, total 7.80→7.30. The delta is only +0.01
because closure was bought by growing the two uncapped
classes that own the lifecycle (`BulkPriceBatch`
1387→**1604**, +217; `PriceEditor` 1287→**1625**, +338)
while the capped god classes consumed +48/+48/+29 of
their allowance, and one new audit-truthfulness edge is
probe-proven below. Commit verdict: **YES — checkpoint
incomplete only** (label below). No blocking defect
remains; GW11 stays priced-acceptable, not the blocker.

## Round-9 architect blocker closure (verified in code)

1. **Persistent blocked queue — closed.** Store
   `blockedBatches(actorId,isAdmin,capped limit)`
   (`WpdbPriceBatchStore.php:565-649`): actor-scoped SQL
   unless admin, count + oldest-blocked-first batches +
   items in 3 queries, truncation meta. Service
   `blockedQueueView` (`BulkPriceBatch.php:1246-1333`)
   returns rows/total/shown/limit/truncated; each row
   carries cumulative restored count, conflict count,
   ≤100 conflicts (titles from one ≤500-id lookup, deleted
   product = empty title → number fallback), `blocked_at`,
   and `deadline = COALESCE(blocked_at, applied_at,
   created_at) + RETENTION` — the same basis prune uses,
   so the announced deadline is the real one, legacy rows
   included. Theme renders it from data in tab 5, held-
   queue pattern, visible `role="alert"` on missing/
   throwing core, never a false empty queue
   (`PriceEditor.php:148-174,1121-1250`); retry and
   abandon forms per batch. E live g3: transient deleted,
   fresh tab 5 lists batch + conflict name + deadline
   2026-12-18→2027-03-18, other seller sees nothing —
   consistent with code. My probe: other-seller queue
   total 0.
2. **Audited abandon/accept — closed, terminal.**
   `abandonBlocked` (`BulkPriceBatch.php:1350-1431`):
   reason required, actor-bound or admin, claim CAS
   `rollback_blocked→rolling_back` races retry exactly-one,
   audit `price_batch_rollback_abandoned` (registered
   `AuditLog.php:59`; restored/conflict counts, conflict
   ids ≤100 + truncation flag, reason ≤500 chars,
   blocked_at) before sealing; audit failure restores
   blocked untouched. Terminal: batch + conflict rows
   `rollback_abandoned`, restored rows stay `rolled_back`,
   queue empties, retry afterwards refused. Handler
   `handle_rollback_abandon` (`PricingHooks.php:568-574`)
   behind the same gate/nonce shape as retry. E live
   g6–g8: deleted-product batch abandoned with reason,
   terminal, audited, prices unchanged, retry refused.
3. **Retention clock honesty — closed.** Schema **v5**
   (`SchemaSetup.php:24-29,64`): `blocked_at` in the table
   body, derived column migration (single truth, no
   hand-kept map). Sealing blocked stamps the first
   instant; re-blocking keeps the earliest, deadline fixed
   (`BulkPriceBatch.php:1191-1196`). Prune runs from
   `COALESCE(blocked_at, applied_at, created_at)` in both
   stores (`WpdbPriceBatchStore.php:312-317`,
   `InMemoryPriceBatchStore.php:135-136,238`);
   `rollback_abandoned` joins prune statuses
   (`BulkPriceBatch.php:1597-1600`); held rows stay
   prune-exempt. Day-89-block/day-91-prune is dead.
   E live a: dropped column + v4 stamp → one load
   migrates to v5. GW12 spent in ledger (remaining 0,
   gate 0.55, load 7.30) matches the evidence.
4. **Rest of synthesis A/B — architect-sound.**
   `RestSaleDates` (new, 412 lines) owns the four REST
   date keys: `_gmt` judged as effective bound over local
   over persisted (`:92-107`), `parseLocal` literal
   `set_date_prop` mirror incl. WP's offset-minutes drop
   (`:134-179`, E live-found 30-minute extension now
   refused), exact-epoch rejection restore on late hooks
   + shutdown (`:337-412`), dispatch guard for batch-
   create id envelope (`:230-297`). Overflow fails closed
   with truthful audit marker, non-scalar id refused on
   create/update/batch, progress cumulative
   (`restored_cumulative`, slice 2 = 50/60 live g1).
   Ownership: core judges, theme renders; theme does not
   re-implement date/id logic. E's two live-found fixes
   (offset minutes, create-id envelope) are exactly what
   live probing is for, and both re-probed zero-change.

## New proven defect (non-blocking, scored)

**Abandon audit precedes seal; save failure falsifies it.**
My probe (store decorator throwing once on the
`rollback_abandoned` save, real `BulkPriceBatch`):

```
r1 error=abandon_save_failed status=rollback_blocked
   events=price_batch_rollback_abandoned
r2 ok=1 status=rollback_abandoned
   events=price_batch_rollback_abandoned,price_batch_rollback_abandoned
```

Mechanism: audit at `BulkPriceBatch.php:1402-1414`, seal
save at `:1415-1422`; on save failure `restoreBlocked`
returns the batch to blocked, but the audit row already
claims abandonment, and the successful retry writes a
second identical event. State and prices are unharmed and
the batch stays actionable — recoverable, not stranded —
so this is **not checkpoint-blocking**; it is the same
audit-before-save pattern as the blocked/rolled-back
seals (`:1162-1197`, save unguarded there), now with a
caught path that makes the duplicate reachable. Fix when
next touched: audit after seal, or mark the event
attempted/failed on restore, with a save-failure
regression. Price it into the next core micro-fix; do not
hold the checkpoint for a DB-failure-only duplicate audit
row.

Speculative, not scored: theme passes `apply_held_prices`
as the queue's isAdmin flag (`PriceEditor.php:147-163`)
while abandon/retry use `manage_options`
(`PricingHooks.php:223-226`) — today the matrix row is
admin-only (`CapabilityMatrix.php:111`), so scopes agree;
if that cap is ever granted to a seller, they would see
all blocked batches but get `actor_mismatch` on others'
forms. Align the flag name/source before any such grant.
Blocked-queue item load is unbounded per batch (50
batches × all items, `WpdbPriceBatchStore.php:605-613`)
where held queue caps at 500 rows — lazy tab-5 only,
watch if batch sizes grow.

## Proven non-blocking (scored)

- **Growth displacement, fourth round, worse.** Capped:
  PricingHooks 2300 (+48/50), MetaCapGuard 3015 (+48/50),
  Panel 1819 (+29/50) vs baseline 1790/2252/2967, still
  self-editable in-tree. Uncapped next tier absorbed the
  round: `BulkPriceBatch` +217→1604, `PriceEditor`
  +338→1625 (now 3rd/4th largest production files),
  `WooRequestParse` 269→362, new `RestSaleDates` 412.
  Cap covers 3 of the 8 largest files; the lifecycle fix
  landed in the two classes the cap does not watch. GW8
  (1.10) gates phase 3, splits gate phase 6 — priced, not
  spent. Before phase 3: cap or explicitly exempt
  BulkPriceBatch/PriceEditor, or the gate is theatre.
- **Cohesion debt in the new seams.** `RestSaleDates`
  also owns the REST create-id dispatch guard and
  variation-object restore (`:230-336`) — name understates
  scope. Theme blocked-queue adapter keeps reflection +
  alias tolerance for a contract that has now landed
  exactly (`PriceEditor.php:250-295`); dead tolerance
  should be deleted, not kept as insurance.
- **GW11 open (priced 0.10) + apply chunk 1498/1500**
  (headroom 2): unchanged, honestly carried in gate load
  0.55 / total 7.30. Not blocking a labelled incomplete
  checkpoint; blocking G2 pass / phase-2 complete.

## Non-owner deductions (−0.10)

- God classes at record size (3015/2300/1819, +48/+48/+29
  fourth round), uncapped BulkPriceBatch +217→1604 and
  PriceEditor +338→1625, cap covers 3 of 8 largest files,
  baseline self-editable (−0.08; was −0.07).
- Abandon audit-before-seal duplicate on save failure,
  probe-proven, recoverable (−0.01).
- GW11 open (priced) + apply chunk 2-byte headroom
  (−0.01).
- R9 blocked lifecycle (−0.03) removed — closed and
  verified end-to-end.

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r9. **G2 still red,
unsigned, accepted value 0%** (ledger 28 built / 33
partial / 1 open T58, remaining 6.75pd + 0.55 gate):
extension of Reza's G1 "no meeting, no signatures" to
G2 session/signatures/announce-by-2026-12-24 unanswered.
T56 coupon-cap source undecided (deadline G2S-4). Plus
T58 timed merchant run, T24 real seller data, real
screen-reader pass, CI evidence only after a push (GW6
reserve), JS-P0-T42/T43 probes, T34/T35/T40/T61/T62
deferrals, retention/substitute-scan sign-offs, actuals
coefficient (0/62 recorded). No signatures, dates,
actuals or data faked in fix round 9. Excluded from the
excl-owner score; counted honestly in the headline.

## Commit verdict

**Commit phase 2 locally: YES — as a checkpoint only,
explicitly incomplete.** Headline 9.60 and excl-owner
9.90 clear 9.5 for this persona, the r9 blocker is closed
with live evidence, GW12 is spent, GW11 is priced, and
the one new proven defect is recoverable and
DB-failure-only. Checkpoint message/label must state:
G2 red unsigned pending Reza's answer, accepted 0%,
ledger 28/33/1, remaining 6.75+0.55 gate work incl.
GW11 0.10 open, T58 open, T56 undecided (deadline
G2S-4), GW8 1.10 before phase-3 code, CI/SR/T24 evidence
pending. **Phase-2 complete / G2 pass: NO.** No push
without Reza's instruction.
