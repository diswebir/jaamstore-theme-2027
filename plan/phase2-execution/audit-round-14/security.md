# Phase 2 confirmation audit r14 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-13 A+C+E. Read: `plan/BUILD-STATE.md` tail
(r13 audit avg 9.655, seller NO, no commit; fix r13 A/C;
integration E GW16 spent, PHPUnit 679/8662),
`audit-round-13/synthesis.md`, `audit-round-13/security.md`
(my r13: 9.83 documentary / 9.63 combined, seller NO,
commit NO, form type-clear price-poisoning blocker),
`fix-round-13/A.md`, `fix-round-13/E-integration.md`, the
fix-r13 core code (`PricingHooks::guardSinglePrice/
guardProductRest/recordProductRest/priceDecision`,
`RestDispatchGuard::typeClears/bindTypeClear/applyTypeClear/
clearTypeClearProps/pricedChildPrices/syncedPriceStands`),
and WordPress 7.2 + WooCommerce 11.3.2 source in
`~/workspace/wordpress-test` (meta-box product save, product/
grouped/variable data stores, REST prepare + `MetaDataUtil`,
`WC_Data::update_meta_data` internal keys, `edit_post`
meta handling, grouped/variable purchasability + lookup
table). No code edited, nothing committed/pushed; this file
is the only output. Live WP was not run by this auditor;
E's live matrix was judged, and the re-attack shapes below
were proven by source chain + the auditor's own probe
(`/tmp/sec-r14-probe.php`, multi-row-aware `get_post_meta`)
against the shipped guard classes.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.86 / 10**
  (deductions 0.145, §3). r13: 9.83; **delta +0.03**
  (+0.065 r13 §3.1 form price-poisoning returned as fixed,
  §2; −0.02 new §3.1 synced-child stand child-set
  validation gap; −0.015 new §3.2 stale grouped rows purged
  on routine save).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.66 / 10** (r13: 9.63; delta +0.03).
- **Seller role safe on a real site: YES for money /
  purchasability, explicitly** — no shape found in this
  re-attack lets a seller (or admin) plant an unjudged
  price and resurrect it purchasable: combined
  type+price/date/stock/meta form and REST saves are
  blanked/cleared/refused exactly as audited, convert-back
  with no keys resurfaces nothing, convert-back at the
  poisoned price is judged against the baseline lock
  (seller rejected, admin audited), and a synced `_price`
  row outside the child set still purges (§1–§2). The one
  seller-abusable residue is **storefront price-display /
  filter integrity**, not a purchasable cut: a fake, draft,
  private or self child in the child set legitimises a
  cheap parent `_price` row that stands under a
  clear-to-null audit (§3.1). Grouped parents are never
  purchasable (`WC_Product_Grouped::is_purchasable` false);
  a variable parent's purchasable flag still requires a
  real variation at checkout, and convert-back to
  simple/external re-syncs `_price` from the purged
  regular price (product-type updated-prop), so the cheap
  row cannot become a buyable price.
- **Commit / phase-2 checkpoint from security: NO** — two
  new proven, fixable defects (§3.1, §3.2), both introduced
  by the r13 E synced-child seam fix, neither money-loss.
  The standing checkpoint rule (average >9.5 **and** no
  proven fixable defects) is not met until the child set
  is validated and stale grouped rows resync instead of
  purging, with regressions + E live re-probe. This is a
  narrower NO than r13's: the seller money blocker is
  closed. G2/T56 remain separate owner items (§4); no gate
  pass, no push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (679 tests, 8662 assertions)** — matches E exactly.
- Own probe against shipped `PricingHooks` +
  `RestDispatchGuard` (seller/admin caps, multi-row meta):
  - **Form combined** seller `VARIABLE`, admin `grouped`,
    seller `variable.` on 1,000,000/500,000+dated, posting
    changed `_regular_price=100000&_sale_price=50000`,
    changed sale dates, `_stock=99&_manage_stock=yes&
    _stock_status=instock`, plus inert `_price=50000`,
    `_children`, `grouped_products=[999]` and
    `meta_input[_price/_regular_price]`: guard allows,
    all four price/date fields blanked to `''`, stock
    fields untouched (Woo writes stock only), audit exact
    2 rows (`product_meta_type_clear` + `_dates`, new
    null/null); Woo conversion save + purge leaves meta
    exactly `{_sku, _stock_status}`. Convert-back
    stock-only (no price keys): allowed, **0 new audit
    rows**, nothing to resurface. Convert-back same
    poisoned 100,000/50,000: seller **rejected**
    (`product_meta_create` surface, posted prices restored
    to blank), admin allowed and audited — baseline lock
    engaged both spellings.
  - **REST combined** seller+admin `type=variable` +
    allowed-band 950,000/475,000 + changed dates +
    `stock_quantity/manage_stock/stock_status` +
    `meta_data[_children, _stock_status]`: prepared props
    all cleared (`''`/`null`), audit clear-only 2 rows
    (`rest_type_clear` + `_dates`). Seller
    `type=GROUPED` + deep 100,000/50,000 + `meta_data`
    price keys (`_regular_price`, `_price`,
    `_sale_price_dates_to`): **403 `WP_Error`**
    (`rest_meta_data`), nothing saved. Admin same shape:
    props cleared, clear-only audit — prepare routes
    internal meta keys to prop setters
    (`WC_Data::update_meta_data` + data-store internal
    list), so `clearTypeClearProps` clears the
    meta_data-planted values too; no admin audit
    falsification. Seller over-judged `type=variable.` +
    deep cut + stock: props untouched, audit-only clear,
    post-save backstop unchanged (E live 2b/2c).
  - **Synced-child stand matrix** (already-variable/
    grouped parent, retained regular/sale/dates, multi-row
    `_price`): legit rows `[900000,950000]` with matching
    children stand, residue purged; poison `[50000]`
    outside child set purges; **poison inside the child
    set stands** (`[50000,900000]` with a 50,000 child);
    grouped fake/draft cheap child min=max `[50000,50000]`
    stands; **self-child grouped** (child id = parent id,
    `_price=50000`) stands; private-variation price equal
    to the old sale price (500,000) legitimises the
    retained row; duplicate rows ×3 for one child stand
    (row count never checked); format mismatch
    `900000.00` vs child `900000` purges (safe direction);
    empty row purges. `clearTypeClearProps`: grouped
    price prop equal to a cheap child price is **kept**
    (`50000` stands, regular/sale cleared); poison price
    prop outside the set is cleared.
  - **Routine parent save**: already-variable parent,
    form save posting `product-type=variable` + blank
    prices + stock: `typeClears` true via `_price` alone,
    zero audit rows (null→null), purge queued, synced
    rows stand, meta intact. Same routine save on a
    **grouped parent whose child was repriced since sync**
    (rows `[900000,950000]`, children now
    `[1000000,950000]`): zero audit rows, purge queued,
    **all `_price` rows deleted**, meta left `{_sku}`
    (§3.2).
- E live matrix judged: valid for every shape r13 demanded
  (form combined regular/sale/both/grouped/cased
  seller+admin judged/audited clear, zero poisoned meta,
  not purchasable; convert-back no-keys nothing,
  same-poison seller rejected/admin audited; REST
  allowed-band+dates props cleared, `variable.`
  over-judged audit-only, deep-cut backstop reverted;
  priced-children synced `_price` stands form+REST after
  the seam fix; dead `recent`/`stuckBatches` absent,
  recovery intact; restored home 200, 6 products). Its
  blind spots are the child set itself: every
  priced-children probe used real, published, correctly
  priced children, and no probe repriced a grouped child
  and then routine-saved the parent (§3).

## 2. r13 defects: verified fixed (credit, with evidence)

- **Form type-clear combined-field price poisoning
  (r13 §3.1, −0.065 returned)** — `guardSinglePrice`
  blanks posted `_regular_price`/`_sale_price` beside the
  sale dates on an allowed type-clear
  (`PricingHooks.php:1634`, same line, growth +49/50), so
  storage matches the judged clear: Woo's meta-box
  `set_props` receives `''` and deletes the price meta,
  the per-key purge removes retained `_price`/dates, and
  convert-back meets a null row judged against the
  baseline lock seeded at the clear. Probe §1 (seller+
  admin, variable/grouped/cased/punctuated, regular/sale/
  both, changed dates and stock beside) + E live 1/1b/1c.
  Combined-field neighbours checked and inert: posted
  `_price`/`_children` are not in the meta-box `set_props`
  list (only `grouped_products[]` feeds `children`, and
  only for grouped); `meta_input` is stripped by
  `edit_post` (`wp-admin/includes/post.php:250`) and
  custom-fields `meta[]` cannot write protected
  underscore keys; stock fields (`_stock`,
  `_manage_stock`, `_stock_status`, `_backorders`) write
  stock only and cannot resurrect a purged price —
  convert-back stock-only adds no audit row and no price.
  **Closed on every path, seller and admin.**
- **REST residue beside type-clear (wp-woo r13 §2.2)** —
  `clearTypeClearProps` (`RestDispatchGuard.php:413-451`)
  clears regular/sale/price/date props for spellings Woo
  REST converts; over-judged `variable.` stays audit-only
  with the purge dropped and the deep-cut backstop
  intact. Seller sensitive `meta_data` price keys beside
  a type-clear are refused outright before the clear;
  admin `meta_data` price keys route to the same prop
  setters in prepare and are cleared by the same call, so
  the clear audit is truthful for admin too. Stock props
  and non-sensitive `meta_data` (`_children`,
  `_stock_status`) beside the clear write stock/children
  only; `save_meta_data` runs before prop writes in the
  data-store update, so a `meta_data[_children]`
  divergence loses to a changed `children` prop, and an
  unchanged-children divergence cannot sync a price
  (grouped sync fires only on the `children` updated
  prop). Probe §1 + E live 2a–2c. **Closed.**
- **Convert-back + audit truth** — no-keys convert-back
  resurfaces nothing (form and REST; Woo product-type
  updated-prop re-syncs `_price` from the empty regular
  price for simple/external), same-poison convert-back is
  judged vs baseline (seller rejected with posted prices
  restored blank, admin allowed+audited), exactly one
  extra audit row either way, and the type-clear audit
  records old prices, new null/null and the locked
  baseline. The only audit/storage divergence left is the
  synced `_price` row standing under a clear-to-null
  audit — by design for real priced children (E seam
  ruling), untruthful only when the child set is fake
  (§3.1). **Closed for money; see §3.1 for display.**
- **Dead `recent()`/`stuckBatches()`** — absent from
  interface and both stores, `stuckBatchIds()` recovery
  intact (A grep + E live 4; suite green §1). **Closed.**

## 3. Deductions (documentary/executable, total 0.145)

### 3.1 NEW: synced-child stand validates no child — fake/draft/private/self child legitimises a cheap parent `_price` (−0.02) — proven, display/filter integrity, not purchasable

`pricedChildPrices()` (`RestDispatchGuard.php:453-470`)
collects the first `_price` row of every id
`get_children()` returns, with no check of post type,
status, visibility, parent relation or purchasability;
`syncedPriceStands()` (`:477-502`) then keeps every parent
`_price` row that appears in that set, and
`clearTypeClearProps()` (`:427-435`) keeps a REST price
prop that appears in it. The child sets Woo itself syncs
from are narrower in one direction and wider in the
other, and both gaps are seller-reachable:

1. **Grouped, any-status fake child.** Woo grouped sync
   (`update_prices_from_children`) takes
   `get_children('edit')` — the raw `_children` ids — and
   syncs min/max `get_price('edit')` from any product
   object, draft/private/trash included; the meta-box
   `prepare_children()` and REST `grouped_products` accept
   crafted ids with only `intval` filtering. A seller
   converting a 1,000,000 product to grouped with
   `grouped_products=[draftCheapId]` (a draft 50,000
   product, a variation of another product, or the parent
   itself) gets Woo-synced `_price` rows `[50000,50000]`
   that the stand rule keeps under a clear-to-null audit
   (probe §1). The grouped price *html* filters to
   viewable children, but `_price` meta, the REST `price`
   field and `wc_product_meta_lookup.min_price/max_price`
   (first/last `_price` row) all carry 50,000: the parent
   sorts and price-filters as a 50,000 product while its
   real children are 900,000+. The child need not be
   purchasable, visible, or even a product.
2. **Variable, private variation.** `get_children()`
   returns publish+private variations; Woo variable sync
   uses visible (publish) children only. A private
   variation priced at the old sale price (or any cheap
   value a retained row already carries) legitimises that
   row through a type-clear/routine save (probe §1),
   although Woo sync would never produce it and the
   variation is not buyable.
3. **Row-shape laxity.** Duplicate rows and rows beyond
   the child count stand unchecked (probe §1); harmless
   alone, same missing validation.

Impact is bounded and stated plainly: grouped parents are
never purchasable, variable checkout still requires a
real published variation at its own judged price, and
convert-back re-syncs `_price` from the purged regular
price — **no unjudged purchasable cut**, hence −0.02 (the
r12 type-value class), not r13's −0.065. But a seller can
make an expensive parent display, sort and filter at a
fake child's price under an audit that records a clear to
null; that is a proven storefront-integrity defect from
the r13 E seam fix, and it blocks the checkpoint under
the no-proven-defects rule.

Fix: validate the child set in `pricedChildPrices()` —
for variable, visible/published variations of this parent
only (mirror Woo sync); for grouped, published, viewable
products excluding the parent itself and variations —
and require the standing rows to be a subset with no
duplicates beyond the child set. Regressions: grouped
draft/private/self/variation child cheap rows purge;
variable private-variation row purges; legit published
children still stand form+REST. E live re-probe of the
grouped fake-child conversion seller+admin.

### 3.2 NEW: stale grouped `_price` rows purged wholesale on a routine parent save (−0.015) — proven, availability

Woo never resyncs a grouped parent when a child is
repriced (grouped sync fires only on the parent's
`children` updated prop; no child-save hook calls it), so
grouped `_price` rows routinely go stale: child
900,000→1,000,000 leaves parent rows `[900000,950000]`
against child prices `[1000000,950000]`. Because
`typeClears()` is true for any grouped/variable parent
with a non-empty `_price`, **every routine form/REST save
of that parent** (title, stock, anything posting the
type) queues the purge with zero audit rows; Woo does not
resync (children unchanged), `syncedPriceStands()` fails
on the one stale row, the per-key compare matches the
snapshot, and `delete_post_meta` removes **all** `_price`
rows (probe §1). The parent loses its display price,
REST price and lookup min/max until someone changes its
children or forces a sync — a merchant-visible regression
triggered by an innocent edit, seller or admin, with no
audit row explaining the disappearance. Variable parents
are mostly protected because variation saves resync, but
the same wholesale purge applies to any partially stale
row set. Hence −0.015.

Fix: when the purge would delete `_price` rows on a
parent that still has priced (validated, §3.1) children,
resync from the children instead of purging — or stand
the rows that are still real child prices and purge only
the stale remainder. Regressions: routine grouped save
after child reprice keeps/resyncs `[950000,1000000]`;
poison-only rows still purge. E live: reprice grouped
child, routine-save parent, price display/lookup intact.

### 3.3 Unchanged lease/download residuals (−0.01)

As r9–r13: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.4 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.5 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r13, not double-counted, does not change
the seller verdict.

Total: 0.02 + 0.015 + 0.01 + 0.08 + 0.02 = **0.145**.
Documentary **9.86** (r13 9.83, **+0.03**: form
price-poisoning +0.065, synced-child validation −0.02,
stale grouped purge −0.015).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r13: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.5, not again here). Combined **9.66**
(r13 9.63, +0.03). GW16's live proof stands for the
combined type+price shapes it probed; §3.1/§3.2 are new
fixable defects from the seam fix that proof introduced,
not owner items, and are not deducted again here — but
the checkpoint cannot be taken until they are fixed and
live-proven.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES**
  from security for money/purchasability, explicitly —
  the r13 form price-poisoning blocker and the REST
  residue are closed on every combined-field shape
  re-attacked (price/date/stock/meta, form+REST,
  seller+admin, convert-back both spellings, audit
  truthful), and no synced-row shape resurrects a buyable
  unjudged price. The named exception is display/filter
  integrity: a fake/draft/private/self grouped child (or
  private variation) can make the parent carry a cheap
  `_price`/lookup price under a clear audit (§3.1) until
  the child set is validated.
- **Commit checkpoint: NO** from security — two proven
  fixable defects (§3.1, §3.2), both small and both from
  the r13 E seam fix. After the fix round + audit r15
  confirmation, the explicitly-incomplete checkpoint
  basis stands (G2 red unsigned, accepted 0%, ledger
  28/33/1, GW11 0.10 open, GW16 spent, T58 open, T56
  undecided, no push).
- Fix round required (security scope): (1) validate the
  child set in `pricedChildPrices()` (variable: visible
  published variations of the parent; grouped: published
  viewable products, not self, not variations) + row
  subset/no-duplicate check; regressions fake/draft/
  private/self child purge, legit children stand;
  (2) stale grouped rows resync (or partial stand) on
  routine parent save instead of wholesale purge;
  regression child-reprice + routine save keeps price;
  (3) E live re-probe: grouped conversion with draft
  cheap child seller+admin → cheap rows purged, audit
  clear only; grouped child reprice + routine parent
  save → display/lookup price intact.
- Probe-matrix lesson, sixth round running: the residue
  moved from field combination to **set membership** —
  r13 E proved rows that are child prices stand, but
  nobody probed what may enter the child set (fake,
  draft, private, self) or what happens when the set
  drifts after sync (stale grouped rows). The matrix
  keeps a hostile-set-member and a stale-set variant for
  every stand/allowlist rule.
