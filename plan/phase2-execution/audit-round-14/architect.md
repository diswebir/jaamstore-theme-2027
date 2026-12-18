# Phase 2 audit round 14 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 13.
Read: BUILD-STATE tail, audit-round-13/{synthesis,architect},
fix-round-13/{A,C,E-integration}. Verified by me: code reads
(file:line below), targeted PHPUnit `Phase2FixRound13ATest`
**5/5, 457 assertions OK** (portable PHP 8.4.23), growth checker
run by me green, dead-code grep, denominator recount, pinned Woo
source for the child-sync hunt. Full suites (679/8662 seeds+reverse,
Vitest 527, cov 94.09/79.25), live probes, checker judged as E's
reported evidence (specific, falsifiable, zero-change restore).
No code edited, nothing committed/pushed, `refrence/` untouched.
Only this report.

## Score

**9.67/10 headline; 9.97/10 excluding owner-only deductions.**
Round 13: 9.65/9.95. Delta **+0.02 / +0.02**. Non-owner −0.03
(was −0.05), owner-only −0.30 (unchanged). Rise is small and
earned: the falsified-audit poisoning family is closed on both
surfaces and dead code finally shrank the batch stores, but the
fix displaced +124 lines into uncapped RestDispatchGuard and
introduced one proven semantic mismatch (below). Verdict:
**YES — local incomplete checkpoint only** (synthesis applies
the literal zero-proven-defect rule to the named defect).

## R13 closure from the architecture seat (verified)

1. **Form blanking seam — correct place, correct order.**
   `guardSinglePrice` judges type-clear as prices→null
   (`PricingHooks.php:1615-1628`), then on allowed only blanks
   posted `_regular_price`/`_sale_price` beside the sale dates
   (`:1634`) before Woo's priority-10 meta-box save reads
   `$_POST`; rejected path unsets `product-type` and restores
   persisted prices/dates (`:1635-1644`). Storage now matches
   the judged clear; per-key purge + baseline lock handle
   convert-back. Blanking over judging posted prices is the
   right semantics: a conversion parent carries no price.
2. **REST `clearTypeClearProps` placement — right owner,
   honest spelling gate.** Lives in `RestDispatchGuard.php:413-450`
   with the rest of type-clear ownership (normalize, queue,
   per-key purge), called same-line from `guardProductRest`
   (`PricingHooks.php:2037`) only on allowed type-clear.
   Spelling gate `strtolower(trim())` ∈ {variable,grouped}
   clears props only for spellings Woo REST converts;
   over-judged `variable.` stays audit-only, purge dropped by
   type proof, backstop untouched — asymmetry with the form
   (where `sanitize_title` really converts `variable.`) is
   deliberate and locked by test + E live 2b/2c.
3. **`pricedChildPrices`/`syncedPriceStands` — single source,
   shared by both callers.** Private helpers
   (`RestDispatchGuard.php:453-501`); `clearTypeClearProps`
   keeps a price prop only if it is a real child price
   (`:429-435`), `applyTypeClear` skips `_price` purge only
   when every stored row is a child price (`:375-380`), poison
   outside the set still purges. E's live-found already-synced
   defect is closed with regression + mutation evidence.
   One semantic flaw in the child set: see defect below.
4. **Dead code removal — done, verified by my grep.**
   `stuckBatches`/`function recent(`/`->recent(`: zero hits in
   production+tests except the absence locks in
   `Phase2FixRound13ATest` (`recentNames` is a different live
   method). Interface 148→133, WpdbPriceBatchStore 686→622,
   InMemory 265→252; `stuckBatchIds` recovery path intact in
   both stores + the one test decorator (only 3 implementers
   exist, all updated). Interface shrink is safe: internal
   contract, no external implementer.
5. **Growth + denominator — arithmetic honest, displacement
   visible.** Run by me: PricingHooks 2301 (**+49/50**),
   MetaCapGuard 3016 (**+49/50**), Panel 1819 (**+29/50**),
   baseline 2252/2967/1790, no reset/exemption. Denominator
   recount by me **83/90**, no new production file. But
   RestDispatchGuard grew **493→617 (+124 this round**: A +44
   clearTypeClearProps, E +80 child-price helpers) uncapped —
   the cap did not stop growth, it moved it.

## New proven defect (non-blocking from this seat)

**`pricedChildPrices` uses all children; Woo syncs visible
children only.** `get_children()` on a variable product returns
publish+private variations (pinned Woo
`class-wc-product-variable-data-store-cpt.php:204-209`:
all = PUBLISH+PRIVATE, visible = PUBLISH, further excluding
out-of-stock when hide-OOS is on), while `sync_price` writes
parent `_price` rows from `get_visible_children()` only
(`:937`). Our helper (`RestDispatchGuard.php:460-472`) reads
`get_children()` with no status/visibility filter, so a parent
`_price` row equal to a **private** (or hidden-OOS) variation's
price — a row Woo sync would never write — is treated as
legitimate synced price and stands through the purge, and the
REST price prop is likewise kept. Chain: residue `_price`
matching a private variation price survives a judged
clear-to-null (parent purchasable at a price no visible
variation offers, audit says cleared), and convert-back to
simple with no price keys resurfaces it unjudged. Contrived
(requires a private priced variation + residue row; seller
cannot plant the row through the now-blanked form or
meta-blocked REST), hence non-blocking from this seat, but the
abstraction is provably wrong vs Woo semantics. Fix is one
seam: variable → `get_visible_children()` when available,
grouped → `get_children('edit')` (Woo grouped sync uses edit
children, `class-wc-product-grouped-data-store-cpt.php:76`, so
grouped already matches); regression with a private-child
price row purging while visible-child rows stand.

Hunted and cleared: admin `meta_data` beside type-clear
(seller blocked by sensitive-meta ruling; admin meta channel
is accepted-trusted by design, not a new defect); retained-
only `_regular_price` on an already-variable parent with no
`_price`/dates (unreachable via seller paths post-r13
blanking+purge; legacy residue unproven, not claimed);
subset/duplicate synced rows standing (purchasable, Woo-
consistent); unbounded child count in `pricedChildPrices`
(N `get_post_meta`, called twice per REST type-clear —
perf debt, meta cache normally primed, not proven harm).

## Proven non-blocking debt (scored −0.03)

- **Cap displacement + god classes at the wall.** Both capped
  giants at headroom 1; r13's real growth landed in uncapped
  RestDispatchGuard 617, which now owns dispatch guarding,
  type normalization, purge queue, props clearing and
  child-price proof — name understates scope, eighth round.
  Same-line packing to dodge the line cap is now visible
  style debt (`PricingHooks.php:1634` 153 chars, `:2037`
  178 chars, two statements one line). Checker proves
  arithmetic, not discipline; baseline is self-editable JSON.
- **Uncapped large files.** PriceEditor 1891, BulkPriceBatch
  1661, Enqueue 1510, SvgUploadGate 1333 — cap covers 3 of
  the 5 largest production files. GW8 1.10 (panel split 1.0 +
  VIEW_CAPABILITIES mirror 0.10, before phase-3 code) does
  not cover capping/exempting PriceEditor/BulkPriceBatch/
  RestDispatchGuard; PricingHooks/MetaCapGuard splits are
  priced separately before phase 6 (2.0/1.75). GW8 must not
  be read as "growth governed".
- **GW11 open (0.10) + apply chunk 1498/1500** (headroom 2):
  unchanged, honestly in gate 0.55 / load 7.30. Blocks G2
  pass / phase-2 complete, not a labelled checkpoint.
- Observed for PM seat: ledger current-state paragraph still
  contains a "GW16 open until E" clause beside its spent
  parenthetical — stale-mirror wording, not scored here.

## Owner-only deductions (−0.30, unchanged, separate)

Not code defects, excluded from excl-owner score, counted in
headline: **G2 red, unsigned, accepted 0%** (ledger 28/33/1,
remaining 6.75 + 0.55 gate); T56 coupon-cap source undecided
(deadline G2S-4); T58 timed merchant run open; GW11 acceptance
or fix; GW8 before phase 3; CI evidence only after a push
(unrun, GW6 reserve); T24 real seller data, real screen-reader
pass, JS-P0-T42/T43, T34/T35/T40/T61/T62 deferrals, actuals
0/62. Nothing owner-side faked in fix round 13; GW16 0.55
spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: YES — explicitly incomplete checkpoint only.**
Headline 9.67 / excl-owner 9.97 clear 9.5 for this persona;
the one new proven defect is non-blocking from this seat
(contrived reachability, one-seam fix) — synthesis decides
under the literal zero-proven-defect rule whether it is
priced/accepted or micro-fixed first. **Phase-2 complete /
G2 pass: NO, always.** No push without Reza's instruction.

Commit message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work;
- GW16 spent by E live proof (form combined type+price
  blanking seller+admin, REST residue props cleared,
  priced-children synced `_price` stands, dead
  recent/stuckBatches removed); GW11 0.10 open;
- known defect carried: pricedChildPrices all-children vs
  Woo visible-children sync (private-variation price row can
  stand through purge) unless fixed before commit;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 split
  before phase-3 code (PricingHooks/MetaCapGuard at +49/50,
  headroom 1 each; RestDispatchGuard 617 uncapped);
- CI/SR/T24/actuals evidence pending; no push.
