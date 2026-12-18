# Phase 2 audit round 16 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 15.
Read: BUILD-STATE tail, audit-round-15/{synthesis,architect}
(9.68/9.98, YES incomplete checkpoint, proven `syncLookup`
zero-sale/update-only defect), fix-round-15/{A,E-integration}.
Verified by me: code reads (file:line below), targeted PHPUnit
`Phase2FixRound14ATest|Phase2FixRound15ATest` **9/9, 505
assertions OK** (portable PHP 8.4.23), growth checker run by me
green, denominator + file-size recount by me, pinned Woo 11.3.2
source for the lookup/grouped-sync hunt. Full suites (688/9167
seeds+reverse, Vitest 527, cov 94.13/79.29), live probes, checker
judged as E's reported evidence (specific, falsifiable,
zero-change restore). No code edited, nothing committed/pushed,
`refrence/` untouched. Only this report.

## Score

**9.68/10 headline; 9.98/10 excluding owner-only deductions.**
Round 15: 9.68/9.98. Delta **0.00 / 0.00**. Non-owner −0.02
(unchanged), owner-only −0.30 (unchanged). Flat is the honest
net: the r15 architect defect is closed exactly at the seam I
prescribed and the capped file bought back real headroom, but
the fix displaced another +151 lines into the uncapped guard,
which has now crossed 1000 lines with its split still unpriced.
Verdict: **YES — local incomplete checkpoint only** (synthesis
applies the literal zero-proven-defect rule across all seats).

## R15 closure from the architecture seat (verified)

1. **`syncLookup()` delegation — the prescribed seam, landed
   correctly.** Non-empty `_price` rows delegate to Woo's own
   `refresh_product_lookup_table()` via
   `\WC_Data_Store::load('product')` + `has_callable` guard
   (`RestDispatchGuard.php:592-617`), the guard Woo itself uses;
   pinned seam verified (`class-wc-product-data-store-cpt.php:
   1009-1011`). Zero sale now writes `onsale=0` (Woo
   `$sale_price && $price === $sale_price`, `:2619`,
   `wc_format_decimal('0')` falsy), a missing lookup row is
   created by Woo's `$wpdb->replace`, and every lookup column
   refreshes — the r15 proven divergence is closed, not
   patched around. Cache deleted **before** delegating
   (`:535-538`), correctly defeating Woo's cache-equals-data
   skip that would leave a missing/divergent row unrepaired
   behind a truthful cache; E live probe 4 (missing row
   recreated, onsale exact) and probe 3 (zero-sale onsale 0)
   confirm on real Woo, not only A's fake-store unit model.
2. **Hand-write fallback — bounded and parity-shaped.** It
   survives only for empty `_price` rows (where Woo's
   `get_data_for_lookup_table` yields min/max `false` from
   reset/end of no rows, vs the null/null r14 live proved
   correct for filter/sort) and for no-callable/throwing Woo
   store (`catch (\Throwable)` → fallback, `:614-616`).
   Onsale is now Woo-parity (`wc_format_decimal` compare,
   falsy sale, `:562-567`) and missing-row insert is
   existence-checked (`:576-590`). This is a defensible
   hybrid: Woo owns the writer wherever Woo's semantics are
   the truth; the copy remains only where Woo's semantics
   are provably wrong for this store.
3. **Exact revert — right layer, exact where it matters.**
   `WooPriceRepository::priceSnapshot()` (`:315-338`) adds the
   exact persisted `_price` + both sale-date meta strings to
   `currentRow()`; both REST guards snapshot through it
   (`PricingHooks.php:1977,2091`). `RestDispatchGuard::
   revertPriceMeta()` (`:441-493`) restores regular/sale,
   dates and active `_price` verbatim — future/expired
   scheduled sale no longer activates early, changed dates
   in the refused request revert too, exact string format
   preserved. Snapshots without exact meta (created-product
   null snapshot) fall back to `is_on_sale('edit')` parity
   (sale < regular and `from <= now <= to`, `:457-461`).
   E live 1a–1d: hash unchanged, lookup onsale 0 outside the
   window seller+admin, in-window sale stands. The move out
   of capped PricingHooks is architecturally coherent —
   revert is dispatch-guard work — even though it feeds the
   displacement debt below.
4. **All-stale resync — gate removal is the correct
   simplification.** `applySyncedPrice()` (`:623-651`) drops
   `$hasCurrent`: non-empty validated rows always resync
   exact (single-child, all-children repriced, poison alike —
   poison is replaced by exact rows, never stands); purge
   only when validated rows are empty; empty stored rows
   still early-exit before any child scan (no invented
   price). E live 2a/2b/5 seller+admin, zero audit. One
   three-way split became a two-way truth: exact validated
   rows are the storage, full stop.
5. **Growth + denominator — arithmetic honest, displacement
   crossed the line I drew.** Run by me: PricingHooks 2272
   (**+20/50**, headroom 30 — revert move bought back 28),
   MetaCapGuard 3016 (**+49/50**, headroom 1, untouched),
   Panel 1819 (**+29/50**), baseline 2252/2967/1790, no
   reset/exemption. Denominator recount by me **83/90**
   (src+inc+template-parts = 83, 7 named shells), no new
   production file. But RestDispatchGuard grew **850 → 1001
   (+151 this round)**, trajectory 493 → 617 → 850 → 1001
   across rounds 13–16 — past the 1000-line mark I named in
   r15 as the point by which a split/cap must be priced.

## New proven defects

**None blocking, none new from this seat.** Hunted and cleared:

- **Purged-parent no-heal (A/E residual).** A parent whose
  `_price` rows are empty and regular/sale/dates null does
  not queue a type-clear (`typeClears()` needs retained
  meta, `RestDispatchGuard.php:238-267`), so our resync
  never runs on a routine save. Cleared as a defect: pinned
  Woo's grouped data store calls
  `update_prices_from_children()` on every update
  (`class-wc-product-grouped-data-store-cpt.php:52`), which
  rewrites `_price` rows from children and refreshes the
  lookup natively — Woo itself heals the empty state on the
  routine save; our early-exit only declines to invent a
  price before Woo syncs. The r14-bug-purged state also
  never shipped (phase-2 tree is uncommitted), so no store
  data carries it.
- **Empty-rows + missing-lookup partial insert.** The
  hand-write insert (`:576-590`) creates a row with only
  product_id/min/max/onsale; other columns take schema
  defaults (sku `''`, stock_status `instock`, tax_status
  `taxable` — pinned `class-wc-install.php:2067-2082`),
  where Woo's replace would fill them from the product.
  Not a proven defect in practice: reaching it needs the
  lookup row missing *at our post-save point*, but Woo's
  own save/sync already ran `update_lookup_table` (replace)
  before `applyTypeClear`, so the row exists; it takes a
  second abnormal deletion between Woo's write and ours.
  Recorded as debt below with its one-seam fix, not scored
  as a defect.
- **Revert exactness limits.** Regular/sale restore through
  `(int)` casts (`:463-466`) while `_price`/dates restore
  verbatim — a stored `500000.00` regular reverts as
  `500000`. Cleared: integer Toman pricing is the system
  design (`priceInt` judging, `currentRow` int rows), the
  purchasable `_price` is exact, and E's hash checks passed
  on the planted shapes. Multi-row `_price` snapshot reads
  single (`get_post_meta(..., true)`) — cleared: the revert
  trigger (`PricingHooks.php:2148-2161`) requires
  regular/sale to have changed, which a variable/grouped
  parent's null regular/sale cannot do via the padded-type
  path; variations are single-row.
- **Delegate failure modes.** Throwing store → parity
  fallback (unit-locked, A test 4); cache-delete before
  delegate cannot lose data (cache is derived); unsorted
  rows into min/max — post-apply rows are exact-sorted,
  resynced, purged or empty, revert writes one row.
- **Snapshot cost.** `priceSnapshot` runs on every REST
  product guard call incl. no-price requests
  (`PricingHooks.php:1977` before the early return) — three
  extra meta reads on a cached post; bounded, not a defect.

## Proven non-blocking debt (scored −0.02)

- **Cap displacement is now a 1001-line uncapped class.**
  RestDispatchGuard, 21 methods, 9th-largest production
  file, owns dispatch guarding, abilities/v1 refusal,
  crafted-batch refusal, type normalization, purge queue,
  per-key purge, props clearing, child-price proof, resync
  writes, price revert and the lookup writer — the name
  describes perhaps the first quarter. The cap did not stop
  growth; it moved it, three rounds running, and the
  receiving file is now larger than Panel's split target
  was when GW8 was priced. **GW8 1.10 (panel split 1.0 +
  VIEW_CAPABILITIES mirror 0.10, ledger row verified) does
  not cover capping/splitting RestDispatchGuard** — nor
  PriceEditor 1891 / BulkPriceBatch 1661 / Enqueue 1510 /
  SvgUploadGate 1333; the cap covers 3 of the 10 largest
  production files. A RestDispatchGuard split/cap line must
  be priced into the phase-3 entry work (GW8 amendment or
  sibling row) before phase-3 code, at its current size,
  not discovered mid-phase-3. PricingHooks headroom is
  restored (30) but MetaCapGuard still sits at headroom 1:
  the next core fix touching it cannot land without
  packing, displacement, or a baseline reset.
- **Empty-row lookup insert defaults** (above): fix seam is
  delegate-then-null-min/max, or insert from Woo's
  `get_data_for_lookup_table` shape; price it with the
  RestDispatchGuard split, do not micro-fix alone.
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
0/62. Nothing owner-side faked in fix round 15; GW18 0.60
spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: YES — explicitly incomplete checkpoint only.**
Headline 9.68 / excl-owner 9.98 clear 9.5 for this persona;
the r15 proven defect is closed at the prescribed seam, the
sale-window revert and all-stale resync are exact live, and
no new proven defect was found from this seat — synthesis
decides under the literal zero-proven-defect rule across all
eight seats. **Phase-2 complete / G2 pass: NO, always.** No
push without Reza's instruction.

Commit message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work;
- GW18 spent by E live proof (future+expired scheduled-sale
  exact revert seller+admin, in-window sale stands, dates +
  lookup exact onsale 0 outside window; single-child and
  all-children grouped reprice routine-save resync exact
  lookup zero audit; zero-sale lookup onsale 0; missing
  lookup row recreated via Woo delegate; poison resync
  exact); GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 split
  before phase-3 code (PricingHooks +20/50, MetaCapGuard
  +49/50, Panel +29/50; RestDispatchGuard 1001 lines uncapped,
  +151 this round, split/cap still unpriced — must be priced
  into phase-3 entry work);
- CI/SR/T24/actuals evidence pending; no push.
