# Phase 2 confirmation audit r15 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-14 A+C+E. Read: `plan/BUILD-STATE.md` tail
(r14 audit avg 9.70625, seller YES money, no commit; fix r14 A/C;
integration E GW17 spent, PHPUnit 684/8986, live lookup seam fix),
`audit-round-14/synthesis.md`, `audit-round-14/security.md`
(my r14: 9.86 documentary / 9.66 combined, seller YES,
commit NO, child-set validation + stale grouped purge),
`fix-round-14/A.md`, `fix-round-14/E-integration.md`, the
fix-r14 core code (`RestDispatchGuard::syncedPriceRows/
applySyncedPrice/applyTypeClear/syncLookup/clearTypeClearProps`,
`PricingHooks::revertPriceMeta`), and pinned WooCommerce
11.3.2 source (grouped price html / visible children /
lookup table). No code edited, nothing committed/pushed; this
file is the only output. Live WP was not run by this auditor;
E's live matrix was judged, and the re-attack below was proven
by the auditor's own probe (`/tmp/sec-r15-probe.php`, multi-row
meta + fake `$wpdb` lookup recorder) against the shipped
`RestDispatchGuard`.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.88 / 10**
  (deductions 0.12, §3). r14: 9.86; **delta +0.02**
  (+0.02 r14 §3.1 child-set validation returned as fixed, §2;
  +0.005 of r14 §3.2 stale purge returned — one-stale resync
  fixed, all-stale/single-child wholesale purge remains, §3.1).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.68 / 10** (r14: 9.66; delta +0.02).
- **Seller role safe on a real site: YES, explicitly** — for
  money/purchasability **and** now for storefront price-display/
  filter integrity too: no shape re-attacked lets a seller (or
  admin) legitimise a cheap parent `_price` row or lookup
  min/max through a fake, draft, private, trash, pending, self,
  variation, wrong-parent or duplicate child, a private/hidden
  variation, a middle-child price, or a padded REST type (§1–§2).
  The one remaining proven defect is **availability, not
  integrity**: a grouped parent whose children were *all*
  repriced (the single-child grouped case included) loses all
  `_price` rows and its lookup min/max on the next routine
  parent save, with zero audit rows (§3.1). That harms the
  merchant, it does not let a seller plant or resurrect an
  unjudged price.
- **Commit / phase-2 checkpoint from security: NO** — one
  proven, fixable defect remains (§3.1), a narrowed residue of
  r14 §3.2 that fix-r14 A deliberately locked in
  (`Phase2FixRound14ATest.php:746`) rather than closed. The
  standing checkpoint rule (average >9.5 **and** no proven
  fixable defects) is not met until the resync no longer
  requires a surviving current row, with the lock flipped and
  E live re-probe. G2/T56 remain separate owner items (§4);
  no gate pass, no push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (684 tests, 8986 assertions)** — matches E exactly.
- Own probe against shipped `RestDispatchGuard`
  (`queueTypeClear` + `applyTypeClear`, `clearTypeClearProps`,
  `syncLookup`; parent 1,000,000/500,000 retained regular/sale,
  real children/variations 900,000/950,000):
  - **Grouped child-set**: legit exact `[900000,950000]` stands,
    lookup 900000/950000. Fake id 999, draft, self, variation
    and duplicate+poison cheap rows beside real children all
    **resync to `[900000,950000]`**, lookup exact. Private
    cheap only-child purges to `[]`, lookup null/null.
    Middle-child-only row (`925000` of 900/925/950) purges to
    `[]` + lookup null (§3.1 gate, safe direction).
    Zero-price child excluded (`[900000,900000]` stands);
    `0.00` free child stands as min — mirrors Woo
    `array_filter` and is a truthful free-child price.
  - **Variable child-set**: legit exact stands. Private
    variation retained row, private/wrong-parent/self/fake ids
    injected into the visible list, and duplicate rows all
    resync/purge to the validated visible rows only, lookup
    exact. A variation carrying multi-row `_price`
    (`[50000,900000]`) legitimises 50,000 — but that is exactly
    Woo `sync_price()` DISTINCT semantics, and no seller path
    plants multi-row variation `_price` (variation save writes
    single; sensitive `meta_data` is refused), so it is not a
    seller-reachable defect.
  - **Catalog-hidden grouped child** (published, cheap):
    rows `[50000,950000]` stand. Checked against pinned Woo
    before calling this a defect: grouped price html and the
    grouped add-to-cart list filter children by `is_viewable()`
    (published) only — catalog visibility and post password do
    not remove a child from the grouped display
    (`wc_products_array_filter_visible_grouped`,
    `WC_Product_Grouped::get_price_html`). The cheap row is
    therefore truthful to what the grouped page shows and
    sells; **not a defect**, and excluding it would diverge
    from Woo display.
  - **Stale resync**: one grouped child repriced
    900,000→1,000,000, routine save resyncs
    `[900000,950000]`→`[950000,1000000]`, lookup exact.
    **All children repriced** (900/950→1,000/1,100) or
    **single-child grouped repriced** (900→1,000): rows purge
    to `[]`, lookup null/null (§3.1). Poison-only rows beside
    legit children likewise purge instead of resyncing.
  - **Padded REST type**: `" variable"`, `"variable "`,
    tab/newline, `" VARIABLE "`, `"variable."` — props, price
    and dates all stand untouched (audit-only); bare `VARIABLE`
    and `grouped` clear props to `''`/null. Exactly Woo's
    factory converting set.
  - **Lookup**: every resync/purge above wrote lookup min/max
    from the final rows (exact or null/null, never the cheap
    row). Two format edges in `syncLookup` itself, neither
    seller-reachable at judged integer prices: sale
    `500000.00` vs row `500000` records `onsale=0` where Woo's
    `wc_format_decimal` comparison records 1; unsorted rows
    would record min=first/max=last — but every guard write
    path (exact stand, resync, revert single-row) leaves rows
    sorted, mirroring Woo `get_data_for_lookup_table`
    reset/end semantics.
- E live matrix judged: valid for every shape r14 demanded
  (grouped draft-cheap + private-variation conversion
  seller+admin purge/resync with exact display + lookup after
  the E `syncLookup` seam fix, legit rows standing, grouped
  child reprice + routine save resync zero-audit, padded REST
  allowed props standing audit-only with deep seller backstop
  reverting meta + lookup, large-N 601 children 46 queries
  exact, poison/duplicate purge/resync, restored home 200,
  6 products). Its blind spot is the same as A's lock: the
  stale probe repriced **one of two** children, so one current
  row survived and resync fired; no probe repriced every child
  or used a single-child grouped parent (§3.1).

## 2. r14 defects: verified fixed (credit, with evidence)

- **Synced-child stand child-set validation (r14 §3.1,
  −0.02 returned)** — `syncedPriceRows()`
  (`RestDispatchGuard.php`, 850 lines) now proves the exact
  rows Woo sync writes from validated children only: variable
  = DISTINCT `_price` of `get_visible_children()` re-validated
  as published `product_variation` of this parent; grouped =
  exactly `[min,max]` of published, parentless `product`
  children excluding self. Fake/draft/private/trash/pending/
  self/variation/wrong-parent/page children, private/hidden
  variations and duplicate rows no longer legitimise a cheap
  row (probe §1 + E live 1a–1f, seller+admin). The REST price
  prop is kept only when it is an exact validated row.
  **Closed on every path, seller and admin** — the r14
  display/filter exception to the seller YES is gone.
- **Lookup min/max poison (E live-found seam)** — Woo wrote
  lookup from pre-purge rows and no pinned-Woo listener follows
  `woocommerce_updated_product_price`; `syncLookup()` now
  rewrites min/max/onsale from final stored rows on every
  guard change (`applyTypeClear`, `revertPriceMeta` same-line,
  PricingHooks growth +48). Probe §1: no resync/purge/revert
  shape leaves a cheap lookup. **Closed.**
- **REST padded type (wp-woo r14 §2)** — `clearTypeClearProps`
  gate is `strtolower` only, trim dropped; padded spellings
  stand audit-only with props/storage intact and the deep-cut
  backstop reverting meta + lookup (probe §1 + E live 3a/3b,
  seller+admin). **Closed.**
- **Stale grouped purge, one-stale case (r14 §3.2, +0.005 of
  −0.015 returned)** — rows with at least one current synced
  value resync to exact current rows instead of wholesale
  purge (probe §1 + E live 2, zero audit). The all-stale
  remainder is §3.1.

## 3. Deductions (documentary/executable, total 0.12)

### 3.1 RESIDUAL: all-stale / single-child grouped rows still purged wholesale on routine save (−0.01) — proven, availability

`applySyncedPrice()` resyncs only when at least one stored
row is still a current synced value (`$hasCurrent`,
`RestDispatchGuard.php:483-491`); otherwise it deletes all
`_price` rows even when validated priced children exist.
Woo never resyncs a grouped parent on child reprice, so the
all-stale state is routine, not crafted: reprice the only
child of a single-child grouped product (900,000→1,000,000),
or every child of a multi-child grouped product, then
routine-save the parent (title/stock, zero audit rows) and
the parent loses its display price, REST price and lookup
min/max (probe §1: rows `[]`, lookup null/null) until someone
changes its children. Worse, the empty-rows early exit means
later routine saves never heal it. The same gate purges
middle-child-only and poison-only rows beside legit children
instead of resyncing to the truthful exact rows. A locked
this in as "all-stale rows are indistinguishable from poison"
(`Phase2FixRound14ATest.php:746`) — but the distinction does
not matter: resyncing to the **validated** exact rows is
truthful whether the stored rows were stale, poisoned or
synced from invalid children, which is precisely why the
one-current-row case already resyncs. Hence −0.01 (the
unreturned remainder of r14 §3.2's −0.015), availability
only, no seller gain — but proven and fixable, so it blocks
the checkpoint under the no-proven-defects rule.

Fix: when validated expected rows are non-empty, always
delete + re-add the exact rows (drop the `$hasCurrent`
gate); purge only when expected is empty. Flip the r14
all-stale/poison-only locks to resync assertions; add
single-child grouped reprice + routine save regression.
E live re-probe: single-child grouped child reprice +
routine parent save seller+admin → rows/lookup resynced
exact, zero audit; poison-only beside legit children →
resync, lookup truthful.

### 3.2 Unchanged lease/download residuals (−0.01)

As r9–r14: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.3 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.4 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r14, not double-counted, does not change
the seller verdict.

Total: 0.01 + 0.01 + 0.08 + 0.02 = **0.12**.
Documentary **9.88** (r14 9.86, **+0.02**: child-set
validation +0.02, stale purge +0.005 returned / −0.01
all-stale residue kept).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r14: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.4, not again here). Combined **9.68**
(r14 9.66, +0.02). GW17's live proof stands for the shapes
it probed; §3.1 is a fixable code residue, not an owner
item, and is not deducted again here — but the checkpoint
cannot be taken until it is fixed and live-proven.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security, explicitly and without the r14 display/filter
  exception — fake/draft/private/self/duplicate child sets,
  private variations, lookup min/max poison and padded REST
  types are all closed seller+admin (probe §1, E live 1–5),
  and no shape resurrects a buyable or displayable unjudged
  price. The named residue is merchant availability only:
  all-stale/single-child grouped parents lose their price
  rows + lookup on a routine save (§3.1).
- **Commit checkpoint: NO** from security — one proven
  fixable defect (§3.1), small and precisely located. After
  the fix round + audit r16 confirmation, the
  explicitly-incomplete checkpoint basis stands (G2 red
  unsigned, accepted 0%, ledger 28/33/1, GW11 0.10 open,
  GW17 spent, T58 open, T56 undecided, no push).
- Fix round required (security scope): (1) drop the
  `$hasCurrent` gate in `applySyncedPrice()` — non-empty
  validated rows always resync exact, purge only when
  expected empty; flip r14 all-stale/poison-only locks,
  add single-child grouped regression; (2) E live re-probe:
  single-child grouped reprice + routine save seller+admin
  → display/REST/lookup exact, zero audit.
- Probe-matrix lesson, seventh round running: the residue
  moved from set membership to **set exhaustion** — r14 E
  proved resync when one current row survives, but nobody
  probed the state where *no* row survives (all children
  repriced, single-child parent). The matrix keeps an
  all-members-changed variant for every partial-resync rule.
