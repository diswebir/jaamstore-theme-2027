# Phase 2 confirmation audit r13 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-12 A+B+C+E. Read: `plan/BUILD-STATE.md` tail,
`audit-round-12/synthesis.md`, `audit-round-12/security.md`
(my r12: 9.87 documentary / 9.67 combined, seller NO, commit NO,
type-**value** casing blocker), `fix-round-12/A.md`,
`fix-round-12/E-integration.md`, the fix-r12 core code
(`RestDispatchGuard::typeClears/normalizeType/applyTypeClear`,
`PricingHooks::guardSinglePrice/guardProductRest/priceDecision`,
`MetaCapGuard::guardRefundRest` + its three param consumers),
and WordPress 7.2 + WooCommerce 11.3.2 source in
`~/workspace/wordpress-test` (meta-box product save, product
data-store meta write + `_price` sync, REST prepare, product
factory classname, `sanitize_title`). No code edited, nothing
committed/pushed; this file is the only output. Live WP was not
run by this auditor; E's live matrix was judged, and the
re-attack shapes below were proven by source chain + the
auditor's own probe (`/tmp/sec-r13-probe.php`) against the
shipped guard classes.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.83 / 10**
  (deductions 0.17, §3). r12: 9.87; **delta −0.04**
  (+0.025 r12 §3.1 type-value casing returned as fixed, §2;
  −0.065 new §3.1 form type-clear price-poisoning chain).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.63 / 10** (r12: 9.67; delta −0.04).
- **Seller role safe on a real site: NO** — one proven shape
  (§3.1), and it is worse than r12's: the type-value casing
  hole is closed on every path, but a seller form save that
  converts type **and** posts changed parent prices in the
  same request (`product-type=VARIABLE&_regular_price=100&
  _sale_price=50` on a 1,000,000/500,000 product) is judged
  only as a clear-to-null, Woo writes the posted 100/50 into
  retained meta, the per-key purge keeps exactly those
  changed keys, and converting back to simple at the same
  100/50 passes with **zero** new audit rows and syncs
  `_price=50` — a purchasable 99.99% cut that was never
  judged against the 1,000,000 baseline. The audit trail
  actively misleads: it records a type-clear to null.
- **Commit / phase-2 checkpoint from security: NO** — proven
  fixable defect (§3.1). The fix is the same one E already
  applied to sale dates, extended to the two price fields
  (§5), but it must land with regressions + E live re-probe
  of the combined shape before any checkpoint. G2/T56 remain
  separate owner items (§4); no gate pass, no push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (674 tests, 8205 assertions)** — matches E exactly.
- Own probe against shipped `RestDispatchGuard` +
  `PricingHooks` + `MetaCapGuard` (fake request/product,
  seller caps, counting `get_params`):
  - Type values vs priced+dated row: `VARIABLE`, `vArIaBlE`,
    ` variable `, tab-suffixed, `variable.`, `variable!`,
    `-variable-`, `GROUPED.`, accented `variàble`, entity
    `variable&#46;`, tagged `<b>variable</b>`, NUL-suffixed,
    `variable/`, `/variable`, `variable\` → all judged
    type-clear; `variable%2e`, `var iable`, `variable_`,
    `variable-foo`, `variables`, `external`, `SIMPLE`, `''`,
    `[]`, `['variable']`, `true`, `123`, `1.5`, `null` → not
    judged (and none converts in Woo, §2). Fallback
    normalizer also folds ZWJ/fullwidth spellings the live
    `sanitize_title` would not — unit-environment only,
    over-judging direction, no live impact (§2).
  - Abilities/v1/crafted casing: write abilities incl. fully
    cased route, unknown `coupon-create`, readonly-spoof
    prefix, DELETE `product-delete` → 403, zero param reads;
    readonly `products-query` and HEAD on a write ability
    pass; `wc/V1/products/55`, `WC/v1/PRODUCTS/batch` → 403;
    narrowed `products/categories/9` passes; cased
    `wc-analytics/PRODUCTS/batch` crafted price → 403.
  - Refund gate: store cart GET, product PUT, orders GET →
    pass, zero reads; cased `ORDERS/55/REFUNDS` POST and
    analytics orders-batch `status:REFUNDED` → 403 refusal
    intact; `status:["refunded"]` → pass, no Array-cast
    warning (r12 §3.2 residue closed); clean seller order
    PUT passes; admin (with `jaam_refund_orders`) refunds
    POST → pass, zero reads.
  - **Poison chain (§3.1) reproduced end to end at guard
    level:** seller `guardSinglePrice` with
    `product-type=VARIABLE&_regular_price=100&_sale_price=50`
    → allow, audit `product_meta_type_clear` +
    `product_meta_type_clear_dates`, `$_POST` dates blanked
    but **prices left at 100/50**; after the Woo form write
    (source-proven, §3.1) and `recordSinglePrice`, meta is
    `{_regular_price:100, _sale_price:50, _sku}` — `_price`
    and dates purged, poisoned prices kept per-key;
    back-to-simple `product-type=simple&_regular_price=100&
    _sale_price=50` → allow, **0 new audit rows**. Admin
    `grouped.` variant identical (dates-as-array also
    blanked correctly). REST combined
    `type:VARIABLE,regular_price:100,sale_price:50` → judged
    clear, meta ends `{_sku}` only (Woo prepare clears the
    props, §2) — REST is not poisonable this way.
- E live matrix judged: valid for every shape r12 demanded
  (batch `VARIABLE`/`GROUPED` + form `VARIABLE`/`variable.`/
  `GROUPED.` seller+admin judged/audited/purged/not
  purchasable, REST `variable.` over-judged with purge
  dropped, classic per-key purge, failed-save 950,000
  stands, mixed queue, refund 403). Its blind spot is the
  **combination**: every form type-clear probe posted the
  *unchanged* prices, so the per-key snapshot compare purged
  them; no probe changed the posted parent price in the
  conversion save (§3.1).

## 2. r12 defects: verified fixed (credit, with evidence)

- **Type-value casing/punctuation (r12 §3.1, −0.025
  returned)** — `normalizeType`
  (`RestDispatchGuard.php:403-433`) calls the real
  `sanitize_title` live, the identical function+filter chain
  Woo's meta-box save runs on `product-type`
  (`class-wc-meta-box-product-data.php:336`), so form parity
  is exact by construction for every casing/punctuation/
  space/unicode/entity/encoding spelling: whatever converts
  in Woo is judged, whatever is judged converts. REST batch
  acceptance is a strict subset: Woo resolves the type only
  via `WC_Product_Factory::get_classname_from_product_type`
  (`'WC_Product_' . implode('_', array_map('ucfirst',
  explode('-', $type)))`), which constructs a real
  variable/grouped object only for the exact ASCII word in
  some casing — and every such spelling normalizes to
  `variable`/`grouped` in the guard. All other spellings
  (`variable.`, ` variable`, accented, ZWJ, slash) are
  over-judged/audited with the purge dropped by the type
  proof, and a posted cut price beside them is caught by
  the post-save final-meta review (`recordProductRest`)
  for sellers. Single REST update stays schema-enum-blocked
  for cased values. Non-scalar type (`[]`, `true`) judges
  false and converts nowhere (form `sanitize_title(array)`
  and batch `explode('-', array)` are own-request 500s, the
  accepted robustness class). `productType()` purge proof
  uses the same normalizer. Probe §1 + E live 1a–1c.
  **Closed on every path, seller and admin.**
- **Per-key purge + sale-date blanking (architect/E r12)** —
  snapshot covers all five keys, purge is per-key inside
  the type gate, consume-on-attempt and bind-supersede
  intact (`RestDispatchGuard.php:352-386`); E's live-found
  date re-write is blanked before Woo writes
  (`PricingHooks.php:1634`), including array-shaped posted
  dates (probe §1). Classic `_price`-sync and failed-save
  shapes hold (E live 2a–2b). **Closed as specified — but
  the per-key keep-changed-key rule is exactly what §3.1
  abuses through the form's unblanked price fields.**
- **`guardRefundRest` get_params reorder (seo r12)** — gate
  regex (`MetaCapGuard.php:1065-1067`) is a true superset
  of every route its three consumers match
  (`isRefundRestRequest` refunds/orders/batch/preview,
  `WooRequestParse::restOrderIdViolation`
  orders/id/batch/collection, `restOrderPayloads`
  orders/id/batch), method-gated to writes, refund-capable
  users return before any param read. Refusal behaviour
  unchanged: cased/analytics/batch refund shapes still 403
  audited, clean seller edits pass, unrelated/anonymous/
  admin traffic reads zero params (probe §1, E live 4).
  Non-scalar `status` no longer casts (r12 §3.2 closed).
  **Closed.**
- **Abilities/casing regressions** — none found; probe §1
  re-attacked the r11/r12 families (abilities fail-closed
  incl. unknown/spoof/casing, wc/v1 narrowed, analytics
  crafted suffix, encoding invariant unchanged since r12
  §2). Meta-key casing re-checked: `_REGULAR_PRICE`-style
  `meta_data` keys stay inert orphans (WP meta cache and
  Woo prop reads key exact-case in PHP, whatever the DB
  collation matches), so the exact-match sensitive-key
  guard loses nothing. **Closed.**

## 3. Deductions (documentary/executable, total 0.17)

### 3.1 NEW: form type-clear + changed posted prices poison retained meta → unjudged 99.99% cut (−0.065) — proven, seller-blocking

`guardSinglePrice` judges a type-clear as prices→null and
ignores the posted price values
(`PricingHooks.php:1615-1616`: `$typeClear ? null :
postedPrice(...)`), then blanks only the posted sale
**dates** before Woo writes (`:1634`, E's r12 fix). The
posted `_regular_price`/`_sale_price` are left in `$_POST`,
and Woo's meta-box save writes them even for a
variable/grouped conversion: `set_props` takes
`regular_price`/`sale_price` from `$_POST` unconditionally
(`class-wc-meta-box-product-data.php:396-397`), the data
store writes changed price meta for any product type
(`class-wc-product-data-store-cpt.php:754-757` prop map,
no type exemption), and only the `_price` sync is skipped
for variable/grouped (`handle_updated_props`,
`$price_is_synced`). So on a 1,000,000/500,000 product the
seller form save `product-type=VARIABLE&_regular_price=100&
_sale_price=50` (any converting spelling, `variable.`
included; admin identical):

1. Guard allows, audits `product_meta_type_clear` (+dates)
   as a clear to null — the 100/50 values appear in no
   audit row and are judged against nothing.
2. Woo converts to variable and writes
   `_regular_price=100`, `_sale_price=50`; dates blanked by
   the guard are deleted; `_price` stays at the snapshot
   500,000 until the purge.
3. `applyTypeClear` purges per-key: `_price` and dates
   match the snapshot and purge, but the changed
   regular/sale keys **stand** by the r12 per-key rule —
   the rule's premise ("a key a later judged item changed")
   is false here; this key was changed by the *same*
   unjudged-as-priced save. Parent is not purchasable yet
   (no `_price`), which is why E's unchanged-price probes
   saw a clean purge.
4. Back to simple (`product-type=simple&_regular_price=100&
   _sale_price=50`, form or REST batch): `currentRow` reads
   the poisoned 100/50, `priceDecision` early-returns on
   old==new (`PricingHooks.php:1385`) **before** any
   baseline lookup, so the 30-day history baseline
   (1,000,000, seeded at step 1) is never consulted; zero
   new audit rows (probe §1). Woo's simple save syncs
   `_price` to the sale price via the `product_type`
   updated-prop (`class-wc-product-data-store-cpt.php:927-
   934`): purchasable at **50**.

Variants all work: regular-only or sale-only poisoning,
grouped, cased/punctuated type spellings, and stored-form
tricks (`1e6`-style values whose Woo-stored form differs
from the snapshot). REST batch/single cannot poison this
way — Woo prepare explicitly clears price/date props for
variable/grouped (`class-wc-rest-products-controller.php:
925-931`) and seller `meta_data` price keys are refused —
so this is form-only, but the form is the seller's primary
surface. This is a direct forbidden price cut, hence
−0.065 (r11 route-casing class), not r12's −0.025.

Fix (one line, zero growth): blank the posted prices on an
allowed type-clear exactly as E blanked the dates —
extend `PricingHooks.php:1634` to also assign
`$_POST['_regular_price'] = $_POST['_sale_price'] = ''`
(same line; PricingHooks is at +49/50). Woo then deletes
the price meta, the per-key keep of `''` is harmless, the
legitimate unchanged-price form is unaffected (parent
prices clear on conversion by ruling), and the
back-to-simple reprice meets a null row and is judged
against baseline/substitute rules. Regressions: form
seller+admin × variable/grouped × changed regular-only/
sale-only/both → meta purged/empty, not purchasable,
back-to-simple at the poisoned value judged/rejected;
REST combined shape locked as already-safe. E live
re-probe of the combined form shape seller+admin.

### 3.2 Unchanged lease/download residuals (−0.01)

As r9–r12: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row when
permissions already exist (−0.005, no money).

### 3.3 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.4 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r12, not double-counted, does not change the
seller verdict (which §3.1 decides on its own).

Total: 0.065 + 0.01 + 0.08 + 0.02 = **0.17** (r12 rounding
carried). Documentary **9.83** (r12 9.87, **−0.04**:
type-value casing +0.025, form price-poisoning −0.065).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r12: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.4, not again here). Combined **9.63**
(r12 9.67, −0.04). GW15's live proof stands for the
cased/punctuated type-value shapes it probed; §3.1 is a new
fixable defect, not an owner item, and is not deducted
again here — but the checkpoint cannot be taken until
§3.1 is fixed and live-proven.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: NO** from
  security — solely on §3.1. Every route-casing, encoding,
  namespace, abilities and type-**value** shape r7–r12
  demanded is now closed and live-proven, the refund gate
  reorder preserved refusal exactly, but the form
  conversion save still lets a seller plant an unjudged
  price in retained meta and resurrect it purchasable.
  One-line blanking fix; verdict flips back on fix +
  combined-shape live proof, with no other seller blocker
  outstanding.
- **Commit checkpoint: NO** from security — proven fixable
  defect (§3.1). After the fix round + audit r14
  confirmation, the explicitly-incomplete checkpoint basis
  stands (G2 red unsigned, accepted 0%, ledger 28/33/1,
  GW11 0.10 open, T58 open, T56 undecided, no push).
- Fix round required (security scope): (1) blank posted
  `_regular_price`/`_sale_price` on allowed form type-clear
  (`PricingHooks.php:1634`, same line as dates);
  regressions seller+admin, variable+grouped, changed
  regular/sale/both, back-to-simple judged; (2) E live
  re-probe: form `product-type=VARIABLE&_regular_price=100&
  _sale_price=50` seller+admin → price meta purged/empty,
  not purchasable, back-to-simple at 100/50 refused/judged
  against baseline, audit shows the clear only.
- Probe-matrix lesson, fifth round running: each residue
  has been a dimension the guard normalised one way and
  WP/Woo read another — now **field combination**: every
  field was probed alone (type changed, prices unchanged;
  prices changed, type unchanged; dates changed beside
  type), never type+price changed in one save. The matrix
  keeps a combined-fields variant for every multi-field
  save a guard partially blanks or partially judges.
