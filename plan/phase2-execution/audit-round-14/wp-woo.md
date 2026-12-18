# Phase 2 confirmation audit r14 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after fix-round-13 A+C+E.
Read: `plan/BUILD-STATE.md` tail, `audit-round-13/synthesis.md`,
`audit-round-13/wp-woo.md` (my r13: 9.52, NO, form type-clear
price poisoning), `audit-round-13/security.md`,
`fix-round-13/A.md`, `fix-round-13/E-integration.md`.
Method: code review with file:line evidence against WooCommerce
11.3.2 / WordPress 7.2 source in `~/workspace/wordpress-test`
(read-only), own probe against the shipped guard class
(`/tmp/wpwoo-r14-probe.php`), own suite runs this session:
targeted `Phase2FixRound13ATest` **OK (5 tests, 457 assertions)**
and full PHPUnit **OK (679 tests, 8662 assertions)**, portable
PHP 8.4.23 — matching E. Live WP was not run by this auditor;
E's live matrix was judged. No code edited, nothing
committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.92 / 10** (r13: 9.52; **delta +0.40**). The r13
  poisoning shape (+0.40) and its REST residue (+0.02) are
  verified closed (§1); r13 residuals −0.065 stand (§3); one
  new proven integrity defect in the r13 fix itself (§2,
  −0.02): `clearTypeClearProps` trims the posted type, so
  whitespace-padded spellings Woo REST does **not** convert
  (`" variable"`, `"grouped "`, tab/newline variants) still
  get their price/date props cleared on a product that stays
  simple — exactly the outcome the r12 over-judged lock and
  A's own docblock say must not happen. No seller money gain
  (price wiped, baseline seeded, reprice judged), so the
  seller cut verdict is safe; it is a storage/audit
  divergence and a false claim in the fix report.
- **Commit local incomplete checkpoint: NO** — under the
  standing zero-proven-defect rule (r12 precedent: proven
  nonblocking defects blocked). The fix is one word (drop
  `trim()`), but it must land with a padded-spelling
  regression + E live batch probe before any checkpoint.
  G2 red/unsigned, T56, T58, GW11 remain owner items,
  separate (§4); no push either way.

## 1. r13 synthesis items — verified closed

- **Form blanking vs Woo save order.** Guard at
  `woocommerce_process_product_meta` priority 5, Woo meta-box
  save at 10, record/purge at 99 (`PricingHooks.php:53-54`).
  On an allowed type-clear the guard now blanks all four
  posted fields on one line (`PricingHooks.php:1634`):
  `$_POST['_regular_price'] = $_POST['_sale_price'] =
  $_POST['_sale_price_dates_from'] =
  $_POST['_sale_price_dates_to'] = ''`. Woo's meta-box
  `set_props` therefore writes empty price props, the data
  store deletes the meta, and the per-key purge
  (`RestDispatchGuard.php:352-399`) removes retained
  `_price`/dates — storage matches the judged clear-to-null
  audit. Rejection path intact: `!$ok` unsets
  `product-type` and restores persisted prices/dates
  (`PricingHooks.php:1635-1644`), so a refused clear neither
  converts nor blanks. Unit matrix seller+admin ×
  regular-only/sale-only/both × variable/grouped/cased/
  punctuated and E live 1 (6 cases, zero poisoned meta, not
  purchasable) judged valid. **Closed.**
- **REST clear props, converting spellings.**
  `guardProductRest` calls `clearTypeClearProps` on the
  `bindTypeClear` line only when `$typeClear && $ok`
  (`PricingHooks.php:2037`); the method
  (`RestDispatchGuard.php:413-451`) clears
  regular/sale/price props and both sale-date props,
  method-guarded, bool/non-scalar refused. For spellings
  Woo converts (exact case-variants of `variable`/`grouped`,
  §2), prepare has already zeroed the props on the
  variable/grouped object (products controller `:924-930`)
  and the per-key purge removes retained meta, so no
  allowed-band price or changed dates survive beside the
  clear audit. E live 2a (single PUT + batch, seller+admin,
  clear-only audit, no residue) judged valid. **Closed for
  converting spellings** — the padded-spelling gate is §2.
- **Priced-children synced `_price` stands vs poison purge
  (E live-found).** `applyTypeClear` skips the `_price` key
  only when `syncedPriceStands` (`RestDispatchGuard.php:
  477-503`) proves every non-empty stored `_price` row is a
  real priced-child price (`pricedChildPrices`, `:453-470`,
  child `_price` meta strings). String-strict compare is
  exact against Woo's sync: variable `sync_price` copies
  child `meta_value` verbatim into parent rows
  (`class-wc-product-variable-data-store-cpt.php:941-967`),
  grouped `update_prices_from_children` stores min/max of
  child `get_price('edit')` strings
  (`class-wc-product-grouped-data-store-cpt.php:70-99`), so
  no format-normalization gap. A poisoned row outside the
  child set fails the all-rows proof and purges; regular/
  sale/dates purge per-key regardless. The `set_price`
  keep-check in `clearTypeClearProps` (`:436-442`) is
  harmless defence-in-depth (`_price` is not in the data
  store's `meta_key_to_props`, `:750-803`, and
  `handle_updated_props` skips the sync for
  variable/grouped, `:909-910`; the purge proof is what
  actually preserves the rows). E live 3a/3b (grouped sync
  stands, already-synced parent form+REST rows stand,
  regular/sale/dates purged, purchasable) judged valid.
  **Closed.**
- **Convert-back baseline lock.** After a blanked clear the
  row is null; convert-back with no price keys resurfaces
  nothing and adds no audit row (E live 1b), and
  convert-back posting the same poisoned price is judged
  against the seeded 1,000,000 baseline — seller rejected
  `price_single_rejected`, admin allowed and audited
  `price_single_changed` (E live 1c, unit matrix both
  spellings). The r13 step-2 early-return hole
  (`PricingHooks.php:1596-1600`) now has nothing retained
  to resurface. **Closed.**
- **Deep-cut backstop.** Over-judged `type=variable.` +
  deep price: props untouched by the spelling gate, Woo
  falls back to simple and writes the cut,
  `recordProductRest` (`PricingHooks.php:2132-2189`)
  re-judges final meta vs snapshot, reverts to
  1,000,000/500,000/500,000, one `rest_post_save` rejection
  row (unit lock + E live 2c). True type-clear + deep price
  clears clean with no backstop row. **Closed.**
- **Dead `recent()` / `stuckBatches()`.** Own grep over
  `wp-content/` + `tests/`: no `function recent(`,
  `->recent(`, or `stuckBatches` outside the new absence
  locks (`recentNames` is a different live method);
  `stuckBatchIds()` recovery path intact (E live 4
  reflection + `stuckBatchIds(now,10) === []`). **Closed.**

## 2. NEW proven defect: padded REST type spelling clears props on a product that stays simple (−0.02, integrity)

`clearTypeClearProps` gates on
`strtolower(trim((string) $postedType))`
(`RestDispatchGuard.php:419-422`). Woo REST does not trim:
prepare resolves the type only via
`WC_Product_Factory::get_classname_from_product_type`
(`'WC_Product_' . implode('_', array_map('ucfirst',
explode('-', $type)))`, factory `:123-125`), and
`ProductRequestPreparationTrait` falls back to the stored
type when `class_exists` fails. The converting set is
exactly the case-variants of the bare word; any padding
makes a non-existent class name. Own probe (shipped class +
Woo classname rule):

```
type="variable"    woo_converts=YES typeClears=YES props_cleared=YES
type="VARIABLE"    woo_converts=YES typeClears=YES props_cleared=YES
type=" variable"   woo_converts=no  typeClears=YES props_cleared=YES
type="variable "   woo_converts=no  typeClears=YES props_cleared=YES
type="\tvariable"  woo_converts=no  typeClears=YES props_cleared=YES
type="variable\n"  woo_converts=no  typeClears=YES props_cleared=YES
type="grouped "    woo_converts=no  typeClears=YES props_cleared=YES
type="variable."   woo_converts=no  typeClears=YES props_cleared=no
```

So a seller (or admin) REST **batch** item
`{id, type:" variable"}` on a priced+dated simple product —
batch has no schema enum; single PUT is enum-refused —
is judged/audited as `rest_type_clear` (normalizeType
sanitize_title parity), Woo falls back to the simple object
and prepare's else-branch sets the posted/stored prices
(controller `:931-956`), then the guard clears
regular/sale/price/date props, and the save deletes the
price meta and syncs `_price` to empty
(`handle_updated_props`, data store `:909-938`). The purge
is correctly dropped by the type proof (product is simple),
but the props are already gone: type unchanged, price and
sale window wiped, audit claiming a type-clear that never
happened. This is precisely what A's docblock promises
cannot occur ("clearing props there would clear prices on
a product that stays simple", `RestDispatchGuard.php:
409-412`) and what the r12 lock requires for over-judged
spellings (audit-only, storage stands, as `variable.`
correctly behaves, E live 2b). A's claim "only spellings
Woo REST itself converts (case-insensitive
variable/grouped, optional padding)" is false for padding;
neither the unit matrix (cased/punctuated, no padded REST
case) nor E live (2b `variable.` only) probed it.

Harm bounds: no cut gain — the price is wiped, not lowered,
the baseline is seeded by the clear decision, and any
reprice is judged against it; a seller could already clear
a price through judged paths. It is a proven
storage/audit divergence plus silent destruction of a
legitimate allowed-band edit posted beside the padded type
(`regular_price:950000` is wiped, not applied or refused).
Deduction −0.02, same class as the r13 REST residue.

Fix direction (not applied here): drop `trim()` from the
gate — `strtolower((string) $postedType)` is exactly Woo's
converting set. Regressions: batch seller+admin
`type:" variable"` / `"grouped "` / tab variant, with and
without allowed-band price+dates → props stand, purge
dropped, audit-only like `variable.`, deep-cut variant
still reverted by the backstop; E live padded batch probe.

## 3. Remaining write-surface enumeration + unchanged residuals

Re-enumerated from the WP/Woo seat; no other unguarded
seller write surface found beyond §2: wc/v1 fail-closed,
wc/v2+v3+analytics `_object` judging, wc/v4 behind its
flag, wc-admin, wc/store/v1 cart/checkout coupon guard,
wp/v2/product (price meta not REST-registered,
product_type taxonomy not REST-exposed), wp-abilities/v1
fail-closed for non-admin writes, XML-RPC off; classic
form (§1), quick/bulk edit (no type surface), variation
bulk/quick judged, order/refund guards, coupon cap guard,
CSV importer cap-blocked for sellers, duplicate baseline
seeded, held/queue actor-bound. Admin-only note: REST
`meta_data` price keys beside a true type-clear can still
retain a changed key under the clear audit for admins
(sellers are refused sensitive keys,
`PricingHooks.php:1982-1995`); admin can cut directly, so
integrity-only, counted in residuals.

Unchanged r13 residuals (−0.065): abilities guard
fail-closes only the `woocommerce/*` prefix −0.01; REST
identity fee/shipping/tax not judged −0.01; ledger/G2 33
partial, actuals unrecorded, G2 red unsigned −0.02; held
queue 500 dedupe cap −0.01; large classes at frozen
baselines, PricingHooks/MetaCapGuard +49/50 headroom 1,
GW8 split debt −0.01; slug without shortcode check,
owner-accepted −0.005.

Deduction table: §2 padded-spelling divergence −0.02, §3
residuals −0.065 → **9.92/10** (r13 9.52, delta +0.40:
poisoning +0.40 and residue +0.02 returned, §2 −0.02 new).

## 4. Owner items (separate, not code defects)

G2 red and unsigned (session/signatures), T56 coupon-cap
source, T58 operator/real data, GW11 lazy tab-5
limitation, GW8 split before phase-3 code, merchant/seller
data, push/CI, PHP coverage measurement. None of these is
the blocker; §2 is.

## Result

Every r13 synthesis item is verified closed against Woo's
save order (form prices+dates blanked beside the judged
clear, REST props cleared for converting spellings,
priced-children synced `_price` standing per-key while
poison outside the child set purges, convert-back judged
against the baseline lock, deep-cut backstop intact, dead
methods gone), and suites are green (679/8662 own run).
But the r13 fix's own spelling gate over-clears:
whitespace-padded REST type spellings Woo does not convert
still wipe price/date props on a product that stays
simple, under a type-clear audit — proven by probe +
source chain, contradicting the fix report's parity claim.
**Score 9.92/10 (delta +0.40 vs r13). Commit checkpoint:
NO** until the `trim()` is dropped with a padded-spelling
regression and E live batch re-probe. No push; G2 stays
red and unsigned.
