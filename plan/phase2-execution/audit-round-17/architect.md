# Phase 2 audit round 17 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 16.
Read: BUILD-STATE tail (audit r16 avg 9.71, 5 YES / 3 NO, seller NO
dates-only; micro-fix r16 A/C + E live, GW19 spent, gate 0.55, load
7.30), audit-round-16/{synthesis,architect} (architect 9.68/9.98,
YES incomplete checkpoint), fix-round-16/{A,E-integration}.
Verified by me: code reads (file:line below), targeted PHPUnit
`Phase2FixRound15ATest|Phase2FixRound16ATest` **10/10, 338
assertions OK** (portable PHP 8.4.23), growth checker run by me
green, denominator + file-size recount by me, GW8 ledger row read.
Full suites (694/9331 seeds+reverse, Vitest 527, cov
94.13/79.29 in mirrored range 94.09-94.13/79.25-79.29), live
32/32, checker judged as E's reported evidence (specific,
falsifiable, zero-change restore). No code edited, nothing
committed/pushed, `refrence/` untouched. Only this report.

## Score

**9.64/10 headline; 9.94/10 excluding owner-only deductions.**
Round 16: 9.68/9.98. Delta **−0.04 / −0.04**. Non-owner −0.06
(was −0.02): −0.03 new proven heal-surface defect (§2), −0.03
cap displacement now 1222 lines uncapped (§3, was −0.02 at 1001).
Owner-only −0.30 unchanged. Both r16 blockers are closed exactly
as prescribed and live-proven; the deduction is for the hole the
heal's own queue condition leaves on named save surfaces, and
for displacement accelerating (+221 lines this round, the
largest jump yet) into a class whose split is still unpriced.
Verdict: **NO — no local incomplete checkpoint from this seat**
until §2 is fixed; synthesis applies the literal
zero-proven-defect rule across all seats.

## 1. R16 closure from the architecture seat (verified)

1. **Post-save review — right seam, complete decision.** The
   review extracted to `RestDispatchGuard::reviewPostSaveRest`
   (`RestDispatchGuard.php:638-736`) triggers on price diff **or**
   sale-date diff vs the exact snapshot, re-judges the window
   with `PricingHooks::saleDateDecision(final regular, final
   sale, snapshot bounds, final bounds, false, confirmed)`
   (`:670-679`) — final prices, not the null type-clear bounds,
   same bands as the pre-insert no-type path (confirm-band
   stands only confirmed, shrink/delay passes, true conversion
   clears final prices to null and passes). Either decision
   rejecting/confirming reverts exact via `revertPriceMeta`
   (`:549-601`: regular, sale, both date strings verbatim,
   active `_price`, lookup) with **one** `rest_post_save`
   rejection carrying both reason sets, old/new dates and gap
   (`:689-735`). History baseline read/seeded only on a price
   diff (`:660-669`), exactly as before; admins never enter
   (`PricingHooks.php:2159`). Variation REST shares the review
   (`guardVariationRest` snapshots on price/dates,
   `PricingHooks.php:2110-2111`, same `recordProductRest`).
   E live 1a-1e: four padded shapes seller exact revert +
   lookup onsale 0 + one rejection, admin stands audit-only;
   2a/2b no-type + Tehran controls 403 pre-insert. The r16
   seller-NO defect is closed, not patched around.
2. **Exact-date lock.** Non-canonical persisted date meta
   restores verbatim (A test 3; mutations M3/M4 red), closing
   QA's M7 hole. `priceSnapshot` exact meta + `revertPriceMeta`
   verbatim strings is the correct layering.
3. **Empty-row heal — mechanism correct where bound.** Separate
   heal queue (`:306-313`, `bindSyncHeal` `:398-407`,
   `applySyncHeal` `:430-445`): consumed on every attempt,
   final type re-proved grouped/variable (padded REST fallback
   drops it), rows Woo wrote during the save re-proved not
   trusted (children-change draft row purged, A test 5 / M9
   red), empty validated stays empty with no lookup write, zero
   audit. `applySyncedPrice` (`:847-878`) dropped the
   empty-stored early exit: non-empty validated always writes
   exact, empty validated purges stored / leaves empty empty.
   Bound in form guard incl. routine early-return
   (`PricingHooks.php:1595-1605`, `:1639-1642`) and REST guard
   incl. title-only routine (`:2007-2020`, `:2053-2056`),
   applied in `recordSinglePrice` after `applyTypeClear`
   (`:1658-1661`). E live 3a-3c/4/5a/5b/6 seller+admin exact
   rows/lookup, zero audit. Draft-purge → publish → routine
   heal is proven on form and REST.
4. **Growth + denominator — arithmetic honest.** Run by me:
   PricingHooks 2270 (**+18/50**, headroom 32), MetaCapGuard
   3016 (**+49/50**, headroom 1, untouched), Panel 1819
   (**+29/50**), baseline 2252/2967/1790, no reset/exemption.
   Denominator recount by me **83/90** (src+inc+template-parts
   = 83, 7 named shells), no new production file. But see §3:
   RestDispatchGuard **1001 → 1222 (+221)**.

## 2. NEW proven defect — heal/resync queue condition leaves named save surfaces unhealed

The resync truth now lives behind **two queues with disjoint
conditions**: the type-clear purge queue (bound only when a
posted type normalizes to grouped/variable **and** retained
price meta exists, `typeClears` `:238-269`) and the heal queue
(bound only when stored `_price` rows are **empty**,
`emptyRowSyncNeeded` `:373-388`), and the heal is bound on only
two of the named save surfaces in `PricingHooks`' own inventory
("single-price guard on product meta/variation/quick/bulk/REST",
`PricingHooks.php:11-16`, hooks `:54-71`). Two routine shapes
therefore never resync, with the same merchant harm r16 fixed
(display price ≠ filter/sort/REST price, no message, no audit):

- **Quick/bulk edit never heals.** `guardBulkQuickEditPrice`
  (`:1811-1822`) binds neither queue.
  `guardQuickEditValues` returns true before any record
  registration when no price keys are posted (`:1824-1832` —
  the title/status quick edit), and registers only a shutdown
  `recordSinglePrice` when price keys are present (`:1855-1859`)
  — which applies a queue nothing bound. `guardBulkEditValues`
  likewise: seller non-price bulk returns true with no record
  (`:1870-1891`), admin price bulk registers shutdown record
  (`:1897-1901`) with no heal bind. Shape: grouped parent
  purged empty (draft-only child), child published, seller
  quick-edits the parent title/status — the everyday routine
  save — parent stays out of price filter/sort with empty REST
  price; repeating quick/bulk saves never heals. Only opening
  the full form or a REST update heals, and nothing tells the
  seller that.
- **No-type REST routine save does not resync stale non-empty
  rows.** Grouped parent rows `[900000,900000]`, child repriced
  to 1,000,000 (child save does not sync the grouped parent —
  pinned Woo grouped sync runs only on children-prop change,
  established r15/r16), then REST title-only parent update:
  `typeClear` false (no posted type), routine branch binds heal
  only if rows are empty (`PricingHooks.php:2012-2021`,
  `emptyRowSyncNeeded` requires `[] === priceRows`), review
  sees no price/date diff, `recordSinglePrice` applies neither
  queue. Rows/lookup stay 900000 while the product page shows
  1,000,000. The asymmetry is internal: the same REST
  title-only save **does** heal empty rows (E live 3c) and the
  same stale rows **do** resync on a form save (posted
  `product-type=grouped` makes `typeClears` true via non-empty
  `_price`). Correctness currently depends on which surface and
  which posted keys the save happened to carry — the queue
  condition, not the data truth, decides.

Fix seam (one, architectural): bind **one** grouped/variable
sync queue on every named save surface (form, REST, quick,
bulk) whenever posted-or-persisted type is grouped/variable —
regardless of empty/stale rows or posted type key — applied
post-save through the existing `applySyncedPrice` validated
resync (exact rows stand, empty validated purges/stays empty,
zero audit); retained-meta purge stays on the type-clear
queue. Child scan stays chunk-primed (250) and grouped/
variable-only, as A priced it. Regressions: draft-purge →
publish → quick-edit title heal and bulk heal, seller+admin;
child reprice → REST title-only resync exact rows/lookup zero
audit; empty-validated stays empty on the new surfaces; live
probe seller+admin. Until then this is a proven, fixable,
non-owner defect: **checkpoint NO from this seat**, −0.03.

Hunted and cleared (not defects): review date-diff compares
bound instants via `currentRow` ints, so a same-instant
reformat does not spuriously re-judge; expansion definition in
`saleDateDecision` (`PricingHooks.php:1476-1482`) catches
future→past, expired→extend and null-clear, passes shrink/
delay and null final prices (true conversion); confirm-band
dates-only stands only with second confirm + reason (A test 2);
heal queued by a save that then fails is cleared by the next
judged guard for that id, and a guardless record landing it
writes only exact validated rows (A residual, accepted — but
note §2's fix must keep the same stale rule on quick/bulk);
empty-validated heal writes no lookup, leaving the purge-time
null lookup standing (E 5a/5b exact); snapshot cost on routine
REST (three cached meta reads) bounded. Admin snapshots are
not unset in `recordProductRest` (`:2159-2163` unsets only
non-admin) — static per-request, actor cannot change
mid-request, no reachable stale review; recorded as hygiene
for the split, not scored.

## 3. Proven non-blocking debt (scored −0.03)

- **Cap displacement accelerated: RestDispatchGuard 1222 lines
  uncapped, +221 this round** (trajectory 493 → 617 → 850 →
  1001 → 1222 across rounds 13-17), 27 methods, 9th-largest
  production file. It now also owns the post-save review and
  the heal queue on top of dispatch guarding, abilities/v1 and
  crafted-batch refusal, type normalization, purge queue,
  per-key purge, props clearing, child-price proof, resync
  writes, price revert and the lookup writer — and calls back
  into `PricingHooks::saleDateDecision` (`:673`) while
  PricingHooks calls it 22 times: the extraction created a
  bidirectional coupling between the capped class and its
  uncapped overflow. PricingHooks headroom improved to 32
  precisely because 221 lines moved out. **GW8 1.10 (panel
  split 1.0 + VIEW_CAPABILITIES mirror 0.10, ledger row
  verified by me) does not cover capping/splitting
  RestDispatchGuard** — nor PriceEditor 1891 / BulkPriceBatch
  1661 / Enqueue 1510 / SvgUploadGate 1333 / SvgSanitizer
  1244; the cap covers 3 of the 10 largest production files.
  A RestDispatchGuard split/cap line (natural seams:
  dispatch refusal / type-clear+heal sync / review+revert+
  lookup) must be priced into phase-3 entry work (GW8
  amendment or sibling row) at its current size before
  phase-3 code. §2's fix should land in the sync seam, not
  grow the class further without that pricing. MetaCapGuard
  still sits at headroom 1: the next core fix touching it
  cannot land without packing, displacement, or a baseline
  reset.
- **GW11 open (0.10) + apply chunk 1498/1500** (headroom 2):
  unchanged, honestly in gate 0.55 / load 7.30. Blocks G2
  pass / phase-2 complete, not a labelled checkpoint.

## Owner-only deductions (−0.30, unchanged, separate)

Not code defects, excluded from excl-owner score, counted in
headline: **G2 red, unsigned, accepted 0%** (ledger 28/33/1,
remaining 6.75 + 0.55 gate); T56 coupon-cap source undecided
(deadline G2S-4); T58 timed merchant run open; GW11 acceptance
or fix; GW8 before phase 3; CI evidence only after a push
(unrun, GW6 reserve); T24 real seller data, real screen-reader
pass, JS-P0-T42/T43, T34/T35/T40/T61/T62 deferrals, actuals
0/62. Nothing owner-side faked in fix round 16; GW19 0.60
spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: NO.** Headline 9.64 / excl-owner 9.94 clear
9.5 for this persona and both r16 blockers are closed exact
live, but §2 is a new proven fixable defect on named save
surfaces (quick/bulk heal absent; no-type REST stale resync
absent), so the literal zero-proven-defect rule fails from
this seat. Fix §2 at the one-seam queue unification above,
with regressions + live probe, then re-audit. **Phase-2
complete / G2 pass: NO, always.** No push without Reza's
instruction.

When a commit is eventually made, its message must state
exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work;
- GW19 spent by E live proof (padded dates-only future/
  expired/empty-clear/allowed-regular seller exact revert
  incl. dates + lookup onsale 0 + one rejection, admin stands
  audit-only; no-type/Tehran controls 403 pre-insert; draft
  grouped purge → publish → routine form + REST heal
  seller+admin exact rows/lookup zero audit; variable heal;
  empty-validated stays empty; conversion poison resync);
  GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 split
  before phase-3 code (PricingHooks +18/50, MetaCapGuard
  +49/50, Panel +29/50; RestDispatchGuard 1222 lines uncapped,
  +221 this round, split/cap still unpriced — must be priced
  into phase-3 entry work);
- CI/SR/T24/actuals evidence pending; no push.
