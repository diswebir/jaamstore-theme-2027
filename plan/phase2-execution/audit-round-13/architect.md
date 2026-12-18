# Phase 2 audit round 13 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 12.
Read: BUILD-STATE tail, audit-round-12/{synthesis,architect},
fix-round-12/{A,B,C,E-integration}. Verified by me: code reads
(file:line below), targeted PHPUnit `Phase2FixRound12*`
**12/12, 680 assertions OK** (portable PHP 8.4.23), growth checker
run by me green, alias grep zero, denominator recount 90 production
PHP, pinned Woo REST controller read for the one hunt candidate.
Full suites (674/8205 seeds+reverse, Vitest 527, cov 94.13/79.29),
live probes, checker 284/allowlist 66 judged as E's reported
evidence (specific, falsifiable, zero-change restore). No code
edited, nothing committed/pushed, `refrence/` untouched. Only this
report.

## Score

**9.65/10 headline; 9.95/10 excluding owner-only deductions.**
Round 12: 9.62/9.92. Delta **+0.03 / +0.03**. Non-owner −0.05
(was −0.08), owner-only −0.30 (unchanged). Rise is earned, not
generous: my r12 proven defect is closed per-key, the dead alias
layer I flagged for four rounds is finally deleted (−76 lines, the
first net shrink of a large file in this sequence), and the queue
core is bounded by design. It is capped at +0.03 because both
capped god classes now sit at headroom 1 and the cap still covers
only 3 of the 5 largest files. Verdict: **YES — local incomplete
checkpoint only.**

## R12 closure from the architecture seat (verified)

1. **Per-key purge — my r12 defect closed, right shape.**
   Snapshot covers all five `TYPE_CLEAR_META` keys incl. sale
   dates (`RestDispatchGuard.php:271-274`); inside the type gate
   each key purges iff current == snapshot (`:352-378`),
   consume-on-attempt and bind-supersede unchanged. A `_price`
   sync now costs only `_price`; regular/sale/dates purge.
   Type gate drops the whole purge when the resolved type is not
   variable/grouped; unresolvable type (null) still purges
   per-key against the snapshot — bounded by the snapshot proof,
   acceptable, not a defect.
2. **E live-found sale-date blanking — correct seam, honest
   cost.** Woo re-writes posted form dates re-parsed, defeating
   the snapshot compare; `guardSinglePrice` blanks posted dates
   only on allowed type-clear, before Woo writes, after judging
   (`PricingHooks.php:1633-1634`), rejected path still restores
   persisted dates (`:1636-1644`). This is the form analogue of
   what Woo's REST controller does itself (pinned Woo blanks
   regular/sale/dates/price for variable/grouped before applying
   request dates — so REST type-clear + explicit
   `date_on_sale_*` cannot resurrect dates; my hunt candidate,
   disproven in Woo source, not a defect). Regression locked in
   `Phase2FixRound12ATest`; live re-probe seller+admin purged
   dates. Cost stated plainly: PricingHooks +47→**+49**.
3. **Type-value normalizer placement — single source, correct
   layer.** `normalizeType()` is private to `RestDispatchGuard`
   (`:403-432`), used by both `typeClears` (`:238-252`) and the
   purge type proof `productType()` (`:442,454`); both
   PricingHooks call sites (form `:1593`, REST `:1996`) delegate
   to `typeClears`, so no second compare exists to drift. Live
   WP always calls real `sanitize_title()` (exact form parity by
   construction); the unit fallback mirrors
   `sanitize_title_with_dashes` and is test-only surface.
   Accepted trade-off stands: REST `variable.` over-judged,
   purge dropped by type proof, audit-only, live-proven (E 1b).
4. **Queue aggregate design — bounded, seam preserved.**
   One `GROUP BY` aggregate (exact restored/conflict counts,
   `LIMIT n`) + per-batch shown-conflict query, needed columns
   only, `LIMIT 100`, skipped at zero conflicts
   (`WpdbPriceBatchStore.php:601-640`); `blockedQueueView`
   consumes aggregates with legacy fallback and fills titles via
   `titlesByIds` (≤500 ids, title-only, no history scan;
   `BulkPriceBatch.php:1275-1390`). Theme cap is 5 batches
   (`PriceEditor.php:45`), so 5×100=500 titles is exact on the
   real path; a hypothetical limit>5 caller gets empty titles
   past 500 — guidance-only, bounded by design, not a defect.
   Payload keys unchanged; alias-free theme consumed it live
   (E probe 3, 125+3 exact counts/titles/SKU/amounts, both seal).
5. **Dead alias removal — done, verified.** PriceEditor
   1967→**1891 (−76)**; my grep for
   `conflict_rows|shown_conflicts|product_sku|regular_after|
   conflict_lines|applied_regular|conflicts_count` over
   PriceEditor + BulkPriceBatch: **zero hits**. Canonical seam
   only (`conflicts`, `id/title/sku/new_*`, `conflict_count`,
   `conflicts_truncated`, real `progress` map). Internal
   contract, live-verified; deleting was right.
6. **Growth caps + denominator — honest, nearly exhausted.**
   Run by me: PricingHooks 2301 (**+49/50**), MetaCapGuard 3016
   (**+49/50**), Panel 1819 (**+29/50**), baseline
   2252/2967/1790, no reset, no exemption. Denominator **83/90**
   unchanged, no new production file. GW15 0.80 spent by E live
   proof; gate 0.55, load 7.30, ledger 28/33/1, remaining 6.75.

## New proven defects

**None found from the architecture seat.** Hunted and cleared:
REST type-clear with explicit sale dates (Woo blanks first,
above); unresolvable-type purge (snapshot-bounded); queue title
cap vs batch limit (exact at theme cap 5); normalizer fallback
divergence (live path is real `sanitize_title`); aggregate
`SUM` nulls (group row exists only with items; casts applied).

## Proven non-blocking debt (scored −0.05)

- **God classes at the cap wall.** MetaCapGuard 3016 and
  PricingHooks 2301 both have **1 line** of growth headroom;
  the next core touch in either needs same-line edits or the
  GW8 split. Baseline remains self-editable JSON; the checker
  proves arithmetic, not discipline. (−0.03 with below)
- **Uncapped large files, seventh round.** PriceEditor 1891
  (shrunk, still larger than capped Panel 1819),
  BulkPriceBatch 1661 (+10), RestDispatchGuard 493 (+56 this
  round — cohesive, but it now owns dispatch guarding, type
  normalization and type-purge; name understates scope),
  WpdbPriceBatchStore 686. Cap covers 3 of the 5 largest
  production files. GW8 (1.10) gates phase 3: cap or explicitly
  exempt PriceEditor/BulkPriceBatch before phase-3 code, or
  the gate is theatre. Alias deletion proves shrink is possible
  when ordered; it took four rounds of ordering.
- **GW11 open (priced 0.10) + apply chunk 1498/1500**
  (headroom 2): unchanged, honestly carried in gate 0.55 /
  load 7.30. Blocks G2 pass / phase-2 complete, not a labelled
  incomplete checkpoint. (−0.01)
- Residual unit-fallback surface in `normalizeType` (~30 lines
  mirroring WP core for tests) — justified, but it is a second
  implementation of a WP function that must track core; live
  parity does not depend on it. (−0.01)

## Owner-only deductions (−0.30, unchanged, separate)

Not code defects, excluded from excl-owner score, counted in
headline: **G2 red, unsigned, accepted 0%** (ledger 28/33/1,
remaining 6.75 + 0.55 gate); T56 coupon-cap source undecided
(deadline G2S-4); T58 timed merchant run open; GW11 acceptance
or fix; GW8 before phase 3; CI evidence only after a push
(unrun, GW6 reserve); T24 real seller data, real screen-reader
pass, JS-P0-T42/T43, T34/T35/T40/T61/T62 deferrals, actuals
0/62. Nothing owner-side faked in fix round 12.

## Commit verdict

**Local commit: YES — explicitly incomplete checkpoint only.**
Headline 9.65 / excl-owner 9.95 clear 9.5 for this persona, no
new proven defect from this seat, GW15 spent with live evidence,
GW11 priced. **Phase-2 complete / G2 pass: NO, always.** No push
without Reza's instruction.

Commit message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work;
- GW15 spent by E live proof (cased/punctuated type values
  judged/audited/purged seller+admin, per-key purge, queue
  aggregate, mixed-queue guidance); GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 split
  before phase-3 code (PricingHooks/MetaCapGuard at +49/50,
  headroom 1 each);
- CI/SR/T24/actuals evidence pending; no push.
