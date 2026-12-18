# Phase 2 audit round 15 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 14.
Read: BUILD-STATE tail, audit-round-14/{synthesis,architect}
(9.67/9.97, YES incomplete checkpoint, proven private-child
defect), fix-round-14/{A,E-integration}. Verified by me: code
reads (file:line below), targeted PHPUnit `Phase2FixRound14ATest`
**5/5, 324 assertions OK** (portable PHP 8.4.23), growth checker
run by me green, denominator + file-size recount by me, pinned
Woo 11.3.2 source for the sync/lookup hunt. Full suites
(684/8986 seeds+reverse, Vitest 527, cov 94.09/79.25), live
probes, checker judged as E's reported evidence (specific,
falsifiable, zero-change restore). No code edited, nothing
committed/pushed, `refrence/` untouched. Only this report.

## Score

**9.68/10 headline; 9.98/10 excluding owner-only deductions.**
Round 14: 9.67/9.97. Delta **+0.01 / +0.01**. Non-owner −0.02
(was −0.03), owner-only −0.30 (unchanged). The rise is minimal
and earned: the r14 child-set defect family is genuinely closed
by one exact-rows proof, but the fix displaced +233 lines into
uncapped RestDispatchGuard in one round and hand-rolled a
partial copy of Woo's lookup writer with one proven semantic
divergence (below). Verdict: **YES — local incomplete
checkpoint only** (synthesis applies the literal
zero-proven-defect rule to the named defect).

## R14 closure from the architecture seat (verified)

1. **`syncedPriceRows()` — right abstraction, single source.**
   One private proof (`RestDispatchGuard.php:640-758`) replaces
   the r13 pair, shared by post-save `applySyncedPrice()`
   (`:464-501`) and REST `clearTypeClearProps()` (`:582`).
   Variable: `get_visible_children()` only, each id re-validated
   published `product_variation` of this parent, distinct rows
   numeric-sorted, `"0"` kept — mirrors pinned Woo `sync_price`
   (`class-wc-product-variable-data-store-cpt.php:933-961`).
   Grouped: exact `[min, max]`, validated published `product`,
   no own parent, self excluded — deliberately stricter than
   Woo's raw `_children` read
   (`class-wc-product-grouped-data-store-cpt.php:70-102`), and
   the draft/private exclusion is reasoned (display/filter price
   for an unviewable child), locked in tests, not accidental.
   Fail-closed when `get_visible_children()` is absent. The r14
   architect defect (private variation legitimising a row) is
   closed at the seam, not patched at callers.
2. **Resync semantics — correct three-way split.**
   `applySyncedPrice()`: exact rows stand; ≥1 current value with
   stale/duplicate/poisoned remainder resyncs to exact rows;
   no current value purges even against the snapshot; empty
   stays empty (no invented price). This removes the r14
   all-or-nothing stale-grouped purge without reopening the
   poison-stands hole. Persisted `_children` meta overrides a
   stale cached object (`groupedChildIds()`, `:508-519`);
   term-resolved type overrides stale object type. Sound.
3. **N+1 — bounded without slicing.** Dedupe + self/≤0 drop,
   `_prime_post_caches`/`update_postmeta_cache` in chunks of
   250, `array_flip` membership, early exits on empty rows /
   empty REST prop before any child scan. E live: 601 children,
   46 queries cold, exact rows. Correctness never trades
   against the cap: every child is read.
4. **Padded REST type — gate now equals Woo's converting set.**
   `strtolower` only, no `trim()` (`:572-575`); padded and
   over-judged spellings stand audit-only, purge dropped by the
   type proof, deep-cut backstop intact (E live 3a/3b). The
   form/REST asymmetry remains deliberate and documented.
5. **`syncLookup()` — right call sites, wrong layer (see debt).**
   E's live-found stale-lookup defect was real and the fix is
   placed correctly: `applyTypeClear()` on change (`:408`) and
   `PricingHooks::revertPriceMeta()` (`PricingHooks.php:2217`),
   rewriting min/max/onsale from final rows, empty rows clearing
   min/max, cache key/group matching Woo's
   (`lookup_table`/`object_{id}`). Live re-probe: every lookup
   exact or null. But see the proven divergence below.
6. **Growth + denominator — arithmetic honest, displacement
   worse.** Run by me: PricingHooks 2300 (**+48/50**, headroom
   2; E's same-line `syncLookup` call bought back one line),
   MetaCapGuard 3016 (**+49/50**, headroom 1), Panel 1819
   (**+29/50**), baseline 2252/2967/1790, no reset/exemption.
   Denominator recount by me **83/90** (src+inc+template-parts
   = 83, 7 named shells), no new production file. But
   RestDispatchGuard grew **617 → 850 (+233 this round**: A
   +190, E +43) uncapped — 493 → 850 in two rounds. The cap
   did not stop growth; it moved it, again, faster.

## New proven defect (non-blocking from this seat)

**`syncLookup()` hand-rolls Woo's lookup writer and diverges
on a zero sale price; it is also update-only where Woo
replaces.** Pinned Woo computes
`onsale => $sale_price && $price === $sale_price`
(`class-wc-product-data-store-cpt.php:2619`), where
`wc_format_decimal('0')` is `'0'`, falsy in PHP — a zero sale
price is never "on sale" in the lookup. Our copy
(`RestDispatchGuard.php:447-450`) tests `'' !== (string) $sale
&& $sale === $rows[0]`, so sale `'0'` beside row `'0'` writes
`onsale = 1` where Woo writes `0`. Reachable through
`revertPriceMeta()` with a snapshot sale price of 0 (writes
`_sale_price '0'`, `_price '0'`, then `syncLookup`), i.e. the
lookup then advertises an on-sale state Woo's own writer would
never produce, until the next Woo save rewrites it. Same
hand-rolled copy is update-only (`$wpdb->update`, `:443`): a
missing lookup row is never created, while Woo's
`update_lookup_table` uses `$wpdb->replace`
(`class-wc-data-store-wp.php:660-681`) — and pinned Woo already
exposes the exact public seam, `refresh_product_lookup_table()`
(`class-wc-product-data-store-cpt.php:1009-1011`, since 10.8),
which recomputes every column (incl. future/COGS columns our
3-column copy leaves stale) and sets the cache. Contrived
reachability (zero sale price, or a lookup row missing despite
the just-run Woo save), hence non-blocking from this seat, but
the duplication is provably not Woo-equivalent. Fix is one
seam: delegate to the product data store's
`refresh_product_lookup_table()` when callable, keep the
hand-rolled path only as a no-Woo fallback; regression with
sale `'0'`/row `'0'` asserting `onsale = 0`.

Hunted and cleared: unsorted rows into `syncLookup` min/max
(post-apply rows are exact-sorted, resynced, purged or empty;
revert writes a single row — first/last mirrors Woo
`reset()`/`end()` at `:2617-2618`); decimal-format onsale
(`'500000.00'` vs `'500000'` diverges in Woo identically, since
`wc_format_decimal` without `$dp` preserves the string);
grouped variable/grouped child contributing only `rows[0]`
(mirrors Woo `get_price('edit')` first-row semantics);
duplicate `_price` rows on a visible variation legitimising
parent rows (Woo's DISTINCT sync does the same); type-null
apply purging rows (product unresolvable — fail-closed,
harmless); routine grouped parent save without a type key
leaving stale rows (native Woo behaviour, not introduced here).

## Proven non-blocking debt (scored −0.02)

- **Cap displacement is now the architecture.** RestDispatchGuard
  at 850 lines, 19 methods, owns dispatch guarding, abilities/v1
  refusal, crafted-batch refusal, type normalization, purge
  queue, per-key purge, props clearing, child-price proof,
  resync writes and a direct-`$wpdb` lookup writer — the name
  describes perhaps the first third. It is the 10th-largest
  production file and the fastest-growing, and no cap, baseline
  or split price covers it. Same-line packing persists
  (`PricingHooks.php:2037`, 178 chars, two statements).
- **Uncapped large files.** PriceEditor 1891, BulkPriceBatch
  1661, Enqueue 1510, SvgUploadGate 1333, RestDispatchGuard 850
  — the cap covers 3 of the 10 largest production files.
  PricingHooks/MetaCapGuard sit at headroom 2/1: the next core
  fix round cannot land in either without same-line packing,
  displacement, or a baseline reset. GW8 1.10 (panel split 1.0
  + VIEW_CAPABILITIES mirror 0.10, before phase-3 code; ledger
  row verified) does not cover capping/splitting
  RestDispatchGuard, PriceEditor or BulkPriceBatch;
  PricingHooks/MetaCapGuard splits are priced separately before
  phase 6 (2.0/1.75). GW8 must not be read as "growth
  governed", and a RestDispatchGuard split/cap needs its own
  priced line before phase 3, not after it crosses 1000.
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
0/62. Nothing owner-side faked in fix round 14; GW17 0.55
spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: YES — explicitly incomplete checkpoint only.**
Headline 9.68 / excl-owner 9.98 clear 9.5 for this persona;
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
- GW17 spent by E live proof (validated visible/published
  child-set purge/resync seller+admin, stale grouped routine
  resync with exact display + lookup and zero audit, padded
  REST props standing audit-only with deep backstop reverting
  meta + lookup, large-N bounded queries, poison/duplicate
  purge/resync); GW11 0.10 open;
- known defect carried: `syncLookup()` hand-rolled lookup
  writer diverges from Woo on zero sale price (`onsale=1` vs
  Woo `0`) and is update-only where Woo replaces — delegate to
  `refresh_product_lookup_table()` — unless fixed before commit;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 split
  before phase-3 code (PricingHooks +48/50, MetaCapGuard
  +49/50, Panel +29/50; RestDispatchGuard 850 uncapped, +233
  this round, split/cap unpriced);
- CI/SR/T24/actuals evidence pending; no push.
