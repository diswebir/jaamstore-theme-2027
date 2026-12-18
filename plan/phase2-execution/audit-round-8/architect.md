# Phase 2 audit round 8 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–7.
Read: audit-round-7/{synthesis,architect}, fix-round-7/{A,B,C,
E-integration}, BUILD-STATE tail, task-ledger, G2.
Verified by me: code reads with file:line below; own probe
(real `BulkPriceBatch` + `InMemoryPriceBatchStore`, portable
PHP 8.4.23) for the E stranding caveat; targeted PHPUnit
fix-r7 A+E **14/14, 135 assertions OK**;
`node scripts/check-growth-cap.mjs` green (+0 vs
1790/2252/2967). Full suites (524/6293, Vitest 509/509),
live negative probes, checker 227/64 judged as E's reported
evidence (specific, falsifiable, hash-verified, probe-shape
errors disclosed). No code edited, nothing committed/pushed,
`refrence/` untouched. Only this report written.

## Score

**9.56/10 headline; 9.86/10 excluding owner-only
deductions.** Round 7: 9.55/9.85. Delta **+0.01 headline,
+0.01 excl-owner**. Non-owner deductions −0.14, owner-only
−0.30 (unchanged, itemized below). Fix round 7 genuinely
closed both r7 architect blockers (all-conflict termination,
recovery examined-work bound) plus the docs residuals, and
the schema widen is sound. The delta is still only +0.01
because (a) the E caveat is a real, probe-proven stranding
defect in the same rollback machinery, (b) the god classes
consumed 49/50 and 46/50 of their allowance for the second
consecutive round while the uncapped next tier absorbed
+86 lines, and (c) the four r7 silent-surface residuals
survived a third round unassigned. Commit verdict: **NO**
under the synthesis rule (avg >9.5 **and** no proven
fixable defects).

## Round-7 architect defect closure (verified in code)

1. **All-conflict chunked rollback termination — closed.**
   `BulkPriceBatch.php:1129-1148`: on completion with zero
   restored and conflicts present, conflict items reset to
   `applied`, batch seals terminal `rollback_blocked`,
   `claimed_at=null`, returns `all_conflicts/complete=true`
   regardless of resuming. Manual retry accepted at
   `:990` (`$retrying`), window-exempt at `:1002-1006`
   (window gates only fresh starts), actor binding still
   enforced `:997`. Recovery cannot pick it up:
   `WpdbPriceBatchStore::stuckBatchIds` (`:188-209`) and
   in-memory `isStuck` only match `applying`/`rolling_back`;
   retention prune includes `rollback_blocked`
   (`BulkPriceBatch.php:1340`), so the terminal state is
   reachable, retryable and prunable — no dead state.
   A's 60-row test + E's live cycle + my targeted run agree.
2. **Recovery examined-work budget — closed.**
   `recoverStuck()` (`BulkPriceBatch.php:1266-1326`):
   budget = `APPLY_CHUNK_ROWS` (25) decremented by
   `examined` (`:1316`), not writes; `examined` is counted
   per slice row judged in both `executeApply` (`:708,807`)
   and `rollback` (`:1050,1059`), including conflict rows.
   Preload bounded: `stuckBatchIds(lease, MAX+1=6)`
   (`:1278-1282`), at most `MAX_RECOVERY_BATCHES=5`
   attempted, one full batch loaded at a time (`:1290`).
   Rearm: `recovery_remaining` flagged on exact-budget
   exhaust with batches left (`:1317-1324`) and
   `PricingHooks::recoverStuckBatches` (`PricingHooks.php:
   134-155`) re-arms the 60 s cron on incomplete **or**
   `recovery_remaining`. Residual honesty: a full batch
   load is still up to `MAX_APPLY_ROWS=1000` item rows
   (`WpdbPriceBatchStore::get` `:335-375`), and up to 5
   such loads if each batch examines few rows — bounded
   (≤5×1000 item rows, one at a time), not 25; the r7
   defect (50 full batches, ~1250 examined product rows)
   is gone. Edge, speculative: if all 5 fetched batches
   vanish between id query and `get()`, outcomes is empty
   and `recovery_remaining` is never flagged (`:1321`
   requires non-empty outcomes) — hourly cron still covers
   it; not a blocker.
3. **Prefetch N+1 — closed.** Production rollback handler
   passes `rowsByIds` (`PricingHooks.php:551-556`, also
   apply `:394`, recovery `:139`); `rollback()` prefetches
   the slice once (`BulkPriceBatch.php:1035-1048`) with
   per-row fallback only on prefetch failure.
   `VariationBulkGuard` (`:130-160`): children bounded by
   cap+1 probe (`MAX_VARIATIONS=1000`, fail-closed over
   cap, no `posts_per_page=-1`), rows + 30-day baselines
   batch-prefetched via `rowsByIds`/`withBaselines`
   (`WooPriceRepository.php:145-200`), no per-variation
   `currentRow()`/`baseline()`. Fallback single lookups in
   `rowsByIds` only for ids outside the batch set (trashed
   parent etc.) — semantics-preserving, bounded by slice.
4. **ADR-030 schema v4 migration — sound.**
   `SchemaSetup.php:19-25` VERSION 4; both batch/item
   `status` defined `varchar(32)` (`:55,74`).
   `createTables` widen loop (`:330-356`): compares live
   `SHOW COLUMNS` type against every varchar definition,
   `MODIFY COLUMN` only when narrower, failure returns
   false with no version stamp so next ensure retries;
   stamp read-back verified (`:371-379`). Idempotent:
   already-wide columns untouched (E live-proved second
   ensure no-op, exact 17-char `rollback_conflict`
   round-trip). Downgrade-safe: old v3 code on a v4 DB
   sees version drift, runs its createTables, and its
   widen loop never shrinks 32→16. Real-install safety:
   two small status columns, MODIFY preserves data,
   widening only. Minor, speculative: self-heal
   (`:228-280`) checks column presence, not width, so a
   manually re-narrowed column under a v4 stamp would not
   heal; and a `$wpdb` reporting no parseable `Type`
   skips widening yet still stamps — real wpdb always
   reports Type. Neither is a proven install defect.
5. **Docs residuals — closed.** Threat model §2.1 names
   `send_order_details`/`send_order_details_admin`
   literally (05:57) plus unknown-action row (05:71);
   README §7 session row carries E's final 26497/16623
   (README:137). Denominator 81/88 and baseline
   1790/2252/2967 consistent in G2 header/item 9/item 20.
6. **Lease heartbeat CAS — correct.** `renewClaim()`
   (`BulkPriceBatch.php:670-686`): renews by CAS on
   `(batch_id,status,claimed_at)` via store `reclaim`
   (wpdb conditional UPDATE `WpdbPriceBatchStore.php:
   434-453`; in-memory exact match `:149-161`) when the
   claim is ≥60 s old, called before each row and before
   persisting in apply (`:799,863`) and rollback
   (`:1052,1105`). Claim lost aborts without saving;
   already-written rows are idempotent for the winner
   (apply: already-at-new counts applied; rollback:
   already-at-expected counts restored). A live slice
   therefore never ages past the 900 s lease; the one
   documented overlap (single writer call hanging >900 s)
   writes the same value to the same row. Ownership is
   clean: `WooRequestParse` (113 lines) lives in core
   `Roles/`, theme does not reference it; B's theme work
   stayed presentation.

## E caveat judged: chunked-retry stranding — PROVEN DEFECT

E disclosed it honestly; it is not acceptable documented
order, because the order is documented only in E's report,
not in the merchant UI. My probe (30 rows, all diverged
after apply):

```
slice1 ok=true complete=false conflicts=25 restored=0 status=rolling_back
(merchant fixes prices back to applied value, presses continue)
slice2 ok=true complete=true  conflicts=25 restored=5 status=rolled_back
rows NOT restored: 25/30; retry after seal: batch_not_applied
```

Mechanism: pending = item status `applied` only
(`BulkPriceBatch.php:1020-1030`); `rollback_conflict`
rows are counted, never re-examined. Completion with any
restored row seals `rolled_back` (`:1149-1168`) — the
all-conflict reset (`:1129`) never fires, the 25 marked
conflicts strand at the applied price, `ok=true`, and no
retry path exists (`batch_not_applied` thereafter). The
continue form's hint (`PriceEditor.php:554-560`) says only
"X restored, Y remain, press to continue" — no warning
that fixing prices before completing strands the marked
rows, while the `all_conflicts` hint (`:550-551`)
actively teaches "check prices, then retry", i.e. the
exact order that strands when applied one slice early.
A merchant who sees "conflicts: 25" after slice 1 and
fixes prices before continuing is behaving naturally and
loses the rollback for 25 rows silently. Fixable, local
to `BulkPriceBatch` + `PriceEditor`: either (a) completion
with conflicts remaining seals `rollback_blocked` (conflict
items reset to `applied`, restored rows preserved) with a
partial-conflict retry form — retry then processes only
the conflict rows; or (b) one bounded recheck pass over
marked conflicts before sealing. (a) is the cleaner state
machine (blocked = conflicts remain, regardless of
restored count) but needs an abandon/accept answer for
permanently diverged rows (retention prune already covers
`rollback_blocked`); either shape needs the probe scenario
as a regression test (>25 rows, fix mid-retry, all rows
restored or retryable — never sealed-stranded).

## New / remaining defects

**Proven (blocking):**

1. Chunked-retry stranding (above, probe-proven).
2. R7 silent-surface residuals, third round, still
   unassigned by synthesis and unfixed: held-queue view
   exception swallowed to empty queue
   (`PriceEditor.php:110-122`, catch → `$heldRows=[]`; a
   store failure reads as "nothing held"); migration
   dismiss ignores `update_user_meta` result
   (`Panel.php:1577-1579`) and can audit a dismissal that
   never persisted; draft read-back loose `==`
   (`PricingHooks.php:578`); settings search index ships
   capability-gated fields' key/label/description to any
   panel viewer behind a client-side `hidden` flag
   (`Panel.php:569-588`; values not shipped). Each is
   small and fixable; collectively they are exactly the
   "proven fixable defects" the commit rule names, and
   r7 already asked for a named partition. Waiving them
   is a synthesis decision to record explicitly, not a
   confirmation pass pretending they closed.

**Proven (non-blocking, scored):**

3. Growth gate displacement: PricingHooks +49/50 and
   MetaCapGuard +46/50 for the second consecutive round
   (baseline 1790/2252/2967, checker green at +0 — the
   gate ratifies, it does not prevent), and uncapped
   `BulkPriceBatch` grew 1258→**1344** (+86) in one round,
   now fourth-largest production file. Next tier still
   uncapped: Enqueue 1510, BulkPriceBatch 1344,
   SvgUploadGate 1333, SvgSanitizer 1244. Baseline remains
   self-editable in-tree (visible, not prevented). GW8
   (1.10) still gates phase 3; PricingHooks/MetaCapGuard
   split (2.0/1.75) gates phase 6 — correctly priced,
   not spent.
4. `rollback_blocked` transition is unaudited: the
   all-conflict seal (`BulkPriceBatch.php:1141-1148`)
   writes no audit event (chunk slices and
   `price_batch_rolled_back` do; recovery adds
   `price_batch_recovered`). A manual all-conflict attempt
   in one slice leaves no audit row. Minor; fold into the
   stranding fix (audit the blocked transition, fail-closed
   shape decided there).

**Speculative (not scored as defects):** recovery
empty-outcomes rearm edge and schema self-heal width
blindness (above); JS headroom recovered but thin
(initial 16623, headroom 309; picker 2195/2250, apply
1450/1500 — next feature trims or splits; chunk URL
versioning still a named GW8 residual).

## Non-owner deductions (−0.14)

- God classes at record size (2967/2252/1790), gate
  ratified +46/+49 second round running, uncapped
  BulkPriceBatch +86 to 1344, baseline self-editable,
  mirror test still owed inside GW8 (−0.06; was −0.05).
- Chunked-retry stranding, probe-proven, silent seal
  `ok=true` with no retry path (−0.04).
- Silent-surface residuals ×4, third round (−0.03).
- Thin JS chunk headroom; unaudited blocked transition
  (−0.01).
- R7 all-conflict (−0.03), recovery budget (−0.02) and
  docs (−0.01) deductions removed — closed and verified.

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r7. **G2 still red,
unsigned, accepted value 0%** (ledger 28 built / 33
partial / 1 open T58, remaining 6.75pd): Reza's "no
meeting, no signatures" was for G1; extension to the G2
session/signatures/announce-by-2026-12-24 is unanswered
and must not be assumed. T56 coupon-cap source undecided
(deadline G2S-4; interim hardcoded cap honestly named in
the rejection message, still contradicting Reza's
recorded decision until he names the source). Plus T58
timed merchant run, T24 real seller data, real
screen-reader pass, CI evidence only after a push
(first-red reserve GW6), JS-P0-T42/T43 probes,
T34/T35/T40/T61/T62 deferrals, retention/substitute-scan
sign-offs, actuals coefficient (62/62 unrecorded). No
signatures, dates, actuals or data faked in fix round 7.
These are not code defects and are excluded from the
excl-owner score; they are counted honestly in the
headline.

## Commit verdict

**Commit phase 2 locally: NO — not yet, under the
synthesis rule.** Headline 9.56 and excl-owner 9.86 clear
9.5 for this persona, but proven fixable defects remain:

1. **Chunked-retry stranding** — fix in `BulkPriceBatch`
   (+ `PriceEditor` retry form if shape (a)) with the
   >25-row fix-mid-retry regression test; audit the
   blocked transition in the same change.
2. **Four silent-surface residuals** — assign to a named
   partition and fix, or record an explicit synthesis
   waiver with owner/deadline; do not let them survive a
   fourth round by omission.

After that micro-fix and a confirmation pass, commit as a
**checkpoint only** — message/label stating incomplete:
G2 red unsigned pending Reza's answer, T58 open, T56
source undecided (deadline G2S-4), CI/SR/T24 evidence
pending, accepted 0%. **Phase-2 complete / G2 pass: NO.**
Before phase 3: GW8 extract + mirror test + chunk URL
versioning as priced; growth-gate hardening (cap
BulkPriceBatch/next tier or record why not). No push
without Reza's instruction.
