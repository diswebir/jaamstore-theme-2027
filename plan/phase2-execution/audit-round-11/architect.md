# Phase 2 audit round 11 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–10.
Read: audit-round-10/{synthesis,architect},
fix-round-10/{A,B,E-integration} (C skimmed for GW13
pricing). Verified by me: code reads with file:line below;
targeted PHPUnit `Phase2FixRound10*` **17/17, 188
assertions OK** (portable PHP 8.4.23); growth checker run
by me, green; own probe for the type-clear purge queue
and the wc/v1 route scope (below). Full suites (PHPUnit
645/7278, Vitest 523), denominator 83/90, live probes,
checker 258 docs / allowlist 66 judged as E's reported
evidence (specific, falsifiable, zero-change hashes, one
live-found defect fixed and re-probed). No code edited,
nothing committed/pushed, `refrence/` untouched. Only
this report written.

## Score

**9.60/10 headline; 9.90/10 excluding owner-only
deductions.** Round 10: 9.60/9.90. Delta **0.00 / 0.00**.
Non-owner deductions −0.10, owner-only −0.30 (unchanged).
GW13 is genuinely spent (gate 0.55, load 7.30) and my r10
abandon defect is closed — but the closure was again
bought by growing the uncapped classes and by adding a
new static purge queue with a proven leak edge (below),
so the architect score does not move. Commit verdict:
**YES — checkpoint incomplete only** (label below). No
checkpoint-blocking defect remains; GW11 stays
priced-acceptable, not the blocker.

## Round-10 synthesis closure (verified in code)

1. **wc/v1 fail-closed — closed, right seam.** New
   `Pricing/RestDispatchGuard.php` (262 lines) owns the
   `rest_pre_dispatch` surface instead of growing
   PricingHooks: non-admin writes on wc/v1 products/
   coupons refused with audited 403 before Woo prepares
   (`RestDispatchGuard.php:74-112`), reads and admin
   untouched, r9 create-id guard chained after. Refusing
   a legacy surface nobody here uses, rather than
   mirroring the whole decision stack onto it, is the
   correct architectural call; enumeration of the other
   v1 families is written in the class docblock. E live
   a1–a9 zero-change consistent with code.
2. **Clear → reprice own-baseline — closed.**
   `substituteDecision` delegates to `priceDecision` when
   the existing id has a priced own baseline
   (`PricingHooks.php:1285-1303`); `priceDecision` judges
   the cleared-state step against that baseline
   (`:1376-1400`); `PriceHistory::baselineFromEntries`
   is priced-entry aware, a leading null no longer reads
   as a null baseline (`PriceHistory.php:67-104`).
   Genuine no-history stays exempt. E live b1–b4.
3. **Type-clear judged/audited + purge — closed for the
   seller path.** `typeClears` (`RestDispatchGuard.php:
   175-191`) feeds both REST (`PricingHooks.php:1994`)
   and form (`:1593`) guards; rejection unsets
   `product-type`; E's live-found retained-meta defect
   is purged post-save via queue/apply
   (`RestDispatchGuard.php:204-228`, applied in
   `recordSinglePrice`, `PricingHooks.php:1647-1655`).
   E live c1–c2 re-probed clean. Leak edge below.
4. **Crafted batch types — closed.** Bool/array/object
   money/date refused pre-dispatch with exact field path,
   create/update/nested/top-level-create shapes
   (`RestDispatchGuard.php:98-168`). E live d1–d7.
5. **Queue payload + denominator — closed.** Conflict
   rows carry sku + applied regular/sale/stock in queue
   and immediate result (`BulkPriceBatch.php:986-1000,
   1332-1355`); denominators count applied-ever rows
   only (`:1135-1148,1318-1321`). Theme renders name +
   SKU in bdi + applied amounts/stock, deadline labelled
   Gregorian date+time+timezone, queue render bounded
   with announced remainder (`PriceEditor.php:45,
   1116-1212,1213-1260,1288-1360`). E live e1–e6.
6. **Abandon audit-after-seal — my r10 defect closed.**
   Seal first, audit after; save failure audits nothing,
   audit failure restores blocked, double failure stays
   sealed/terminal, never a duplicate event
   (`BulkPriceBatch.php:1440-1478`). Exactly the fix
   priced in r10.
7. **Reason helper + test isolation — closed.**
   `WooRequestParse::reasonText` (`WooRequestParse.php:
   98`) wired at abandon, second-confirm and audit
   sites; seed sweep incl. 2024/555/99/2025 green per
   A/E at 645/7278. GW13 spent in ledger (remaining 0,
   gate 0.55, load 7.30) matches the evidence.

## New proven defects (non-blocking, scored)

**1. Type-clear purge queue leaks across a failed save.**
`$pendingTypeClear` is a static set with no failure
clearing (`RestDispatchGuard.php:194-228`): queued in
the pre-insert guard, applied unconditionally by the
next `recordSinglePrice` for that id in the same request
(`PricingHooks.php:1647-1649`). If the type-clear save
fails after the guard (Woo validation error inside a
batch item — no insert hook fires), the queue entry
survives; a later item in the same batch that sets a
judged, audited price on the same id then has that price
purged by the stale entry. My probe (real
`RestDispatchGuard`, stub meta store):

```
before later save meta: {"_regular_price":"950000","_price":"950000","_sku":"X"}
after later save apply: {"_sku":"X"}
```

No cap bypass (baseline history still judges any later
reprice), seller-crafted, recoverable by re-entering the
price — but final state contradicts the audited allowed
change, the same audit-truthfulness class as r10's
abandon duplicate. Not checkpoint-blocking. Fix when
next touched: bind the queue entry to the save it was
queued for (clear on insert-hook absence / request-end
is not enough inside batch), with a failed-save-then-
reprice regression. Admin type changes also skip the
purge entirely (`PricingHooks.php:1641,2039` queue only
non-admin), so an admin REST type-clear retains the same
purchasable-parent meta E proved live for sellers;
admin-exempt is the house pattern, but retained meta is
data integrity, not a price decision — purge for every
actor or record why not.

**2. wc/v1 refusal is wider than its own enumeration.**
The route pattern `#/wc/v1/(products|coupons)(/.*)?$#`
also matches products/categories, /attributes, /tags,
/shipping_classes and /reviews (probe-verified, all
match), while the docblock and A report state those
families needed no refusal and the seller matrix grants
`edit_product_terms`. Fail-closed on a legacy surface,
v3 paths unaffected, message text ("price and coupon")
misdescribes a category refusal. Minor over-refusal,
not a money defect; narrow the pattern to product/
coupon ids, batch and nested variations, or amend the
docblock to claim the wider closure deliberately.

Speculative, not scored: theme still passes
`apply_held_prices` as the queue isAdmin flag while
abandon/retry use `manage_options` (r10 note, unchanged,
scopes still agree today); blocked-queue item load is
still unbounded per batch in the store, now bounded to
the theme's small batch cap × up to the apply-row cap
of items each — lazy tab 5 only, watch if batch sizes
grow. `RestDispatchGuard` also owns type-clear purge —
name understates scope, same cohesion note as
`RestSaleDates` in r10.

## Proven non-blocking (scored)

- **Growth displacement, fifth round.** Capped, run by
  me: PricingHooks 2300 (**+48**/50, headroom 2 lines),
  MetaCapGuard 3015 (+48/50, headroom 2), Panel 1819
  (+29/50) vs baseline 1790/2252/2967, still
  self-editable in-tree, no reset. Uncapped absorbed
  the round again: `PriceEditor` 1625→**1770** (+145),
  `BulkPriceBatch` 1604→**1651** (+47),
  `WooRequestParse` 362→379; new `RestDispatchGuard`
  262 is the one genuinely new seam and is why
  PricingHooks stayed flat. Cap covers 3 of the 6
  largest production files; the two classes that own
  the price lifecycle and its rendering remain
  unwatched. GW8 (1.10) gates phase 3, splits gate
  phase 6 — priced, not spent. Before phase 3: cap or
  explicitly exempt BulkPriceBatch/PriceEditor, or the
  gate is theatre. This sentence is now three rounds
  old.
- **Cohesion debt grew in the theme adapter.** B added
  three-alias defensive consumption per applied field
  (`PriceEditor.php:1137` ff.) plus the reflection/
  alias queue adapter r10 already flagged, for a core
  contract that has landed exactly and is live-verified.
  Dead tolerance should be deleted, not extended.
- **GW11 open (priced 0.10) + apply chunk 1498/1500**
  (headroom 2): unchanged, honestly carried in gate
  load 0.55 / total 7.30. Not blocking a labelled
  incomplete checkpoint; blocking G2 pass / phase-2
  complete.

## Non-owner deductions (−0.10)

- God classes at record size (3015/2300/1819,
  +48/+48/+29 fifth round, two at headroom 2), uncapped
  PriceEditor +145→1770 and BulkPriceBatch +47→1651,
  cap covers 3 of 6 largest files, baseline
  self-editable, alias tolerance extended (−0.08).
- Type-clear purge queue leak on failed save,
  probe-proven, recoverable, no cap bypass; wc/v1
  over-refusal wider than its enumeration (−0.01).
- GW11 open (priced) + apply chunk 2-byte headroom
  (−0.01).
- R10 abandon audit-before-seal (−0.01) removed —
  closed and verified; replaced by the purge-queue
  edge above, hence delta 0.00.

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r10. **G2 still red,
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
actuals or data faked in fix round 10. Excluded from
the excl-owner score; counted honestly in the headline.

## Commit verdict

**Commit phase 2 locally: YES — as a checkpoint only,
explicitly incomplete.** Headline 9.60 and excl-owner
9.90 clear 9.5 for this persona, GW13 is spent with
live evidence, GW11 is priced, and the two new proven
defects are recoverable/fail-closed with no cap bypass.
Checkpoint message/label must state: G2 red unsigned
pending Reza's answer, accepted 0%, ledger 28/33/1,
remaining 6.75+0.55 gate work incl. GW11 0.10 open,
GW13 spent by E live proof, T58 open, T56 undecided
(deadline G2S-4), GW8 1.10 before phase-3 code, CI/SR/
T24 evidence pending. **Phase-2 complete / G2 pass:
NO.** No push without Reza's instruction.

Blockers for phase-2 complete (not for the checkpoint):
G2 pass or Reza's recorded decision, GW11 fix or
recorded acceptance, T58, T56, GW8 before phase-3
code; purge-queue binding and wc/v1 pattern narrowing
priced into the next core micro-fix.
