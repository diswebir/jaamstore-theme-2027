# Phase 2 confirmation audit r12 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-11 A+B+C+E. Read: `audit-round-11/synthesis.md`,
`audit-round-11/security.md`, `fix-round-11/A.md`,
`fix-round-11/E-integration.md`, threat model
`plan/00-discovery-and-architecture/05-security-threat-model.md`,
the fix-r11 core code (every route-matching regex in core/theme,
`RestDispatchGuard` abilities/v1/crafted/type-clear paths,
`RestSaleDates::guardRestCreateIds`, `WooRequestParse`,
`MetaCapGuard` refund/id/coupon-echo detectors,
`VariationBulkGuard` reason site), and WordPress 7.2 +
WooCommerce 11.3.2 source in `~/workspace/wordpress-test`
(REST dispatch/matching/namespace loading, abilities run
controller + registry, Woo + core ability enumeration, v1/v2/v3/
v4/analytics controller lists, batch subrequest construction,
product-type resolution in REST and the meta-box form). No code
edited, nothing committed/pushed; this file is the only output.
Live WP was not run by this auditor; E's live matrix was judged,
and the re-attack shapes below were proven by source chain +
the auditor's own unit probe (`/tmp/sec-r12-probe.php`) against
the shipped guard classes.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.87 / 10**
  (deductions 0.13, §3). r11: 9.82; **delta +0.05**
  (+0.065 r11 §3.1 route-casing family returned, +0.005 r11
  §3.2 reason residue returned, −0.025 new type-**value**
  casing family §3.1; the abilities/analytics/narrowed-v1/
  type-clear-binding/get_params fixes are credited as verified
  in §2, not double-counted).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.67 / 10** (r11: 9.62; delta +0.05).
- **Seller role safe on a real site: NO** — one proven shape
  (§3.1), narrower than r11's: the dispatch-route casing hole
  is closed, but the product `type` **value** is still compared
  case-sensitively by `RestDispatchGuard::typeClears` while
  Woo resolves it case-insensitively (REST batch: PHP class
  names + Woo's lowercasing autoloader; form: `sanitize_title`).
  A seller batch update `{"id":X,"type":"VARIABLE"}` (or form
  `product-type=VARIABLE`) converts a priced+dated simple
  product to variable/grouped with **no type-clear judging, no
  audit, no baseline seed, sale bounds cleared, and no
  retained-meta purge** — leaving the purchasable retained-price
  parent that r10/r11 explicitly ruled a defect. No direct
  price cut: retained meta + history keep the next reprice
  judged against the old baseline, which is why this deducts
  −0.025 and not r11's −0.065. It is still a seller-reachable
  forbidden state, so the verdict stays NO.
- **Commit / phase-2 checkpoint from security: NO** — proven
  fixable defect (§3.1). Fix is one normalization in
  `typeClears` (§5) but must land with regressions + E live
  re-probe in the cased-value shapes before any checkpoint.
  G2/T56 remain separate owner items (§4); no gate pass, no
  push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (662 tests, 7525 assertions)** — matches E exactly.
- Own probe against shipped `RestDispatchGuard` +
  `WooRequestParse` + `MetaCapGuard` (fake REST request,
  non-admin path):
  - Abilities: POST `woocommerce/product-update/run`, fully
    cased `WP-ABILITIES/V1/ABILITIES/WooCommerce/Product-Update/RUN`,
    trailing-slash and trailing-newline `/run`, unknown
    `woocommerce/coupon-create/run`, `products-query/extra/run`,
    underscore and dot name variants, DELETE `product-delete`
    → all 403 `price_guard_rejected`, zero `get_params` reads.
    Readonly `products-query` (any casing) and
    `core/settings-get` pass; HEAD/OPTIONS on a write ability
    pass the guard (WP cannot execute them, §2).
  - wc/v1: `wc/V1/products/55`, `WC/v1/PRODUCTS/batch`, nested
    `variations/66`, `variations/batch`, `coupons/9` DELETE,
    trailing-newline route, `//wc/v1/products/55` → 403.
    Narrowed siblings `products/categories/9`,
    `products/55/reviews/9`, `products/attributes/9/terms/batch`
    pass (their own Woo caps apply). Trailing-slash,
    double-slash-inside and `%2F`-encoded spellings pass the
    guard **and** miss the WP handler on the identical
    `get_route()` string (§2, encoding invariant).
  - Crafted/create-id: `wc-analytics/products/batch` crafted
    date, fully cased `WC-ANALYTICS/PRODUCTS/BATCH` crafted
    price, analytics coupons `amount:true`, analytics
    variations-batch `sale_price:{}` → clean 403; null price
    passes; analytics single/batch create `id:[9]` and cased
    `wc/v3/PRODUCTS` create `id:9` → 403;
    `products/categories/batch` is not suffix-matched.
  - Orders: `restOrderIdViolation('/wc/v3/ORDERS/batch',
    create id:[9])` and `('/wc-analytics/ORDERS/55', id:1)`
    → violations; `isRefundRestRequest` true for cased
    `REFUNDS` and analytics batch `status:REFUNDED`;
    `status:["refunded"]` → false + PHP array-to-string
    warning at `MetaCapGuard.php:540` (own-request robustness
    class, §3.2 note, no deduction).
  - Type value: `typeClears('variable', priced row)` → true;
    `'VARIABLE'`, `'Variable'`, `'vArIaBlE'`, `'GROUPED'`,
    `' variable'`, `'variable '`, `'variable.'` → **false**
    (§3.1). Woo classname chain reproduced:
    `VARIABLE` → `WC_Product_VARIABLE`, and PHP class-name
    lookup is case-insensitive.
- E live matrix judged: valid and complete for the shapes r11
  demanded — abilities write refusal incl. casing + readonly/
  admin (a1–a8), cased wc/v1 + orders + crafted/create-id with
  lowercase parity (b1–b4), wc-analytics crafted/create-id
  (c1), narrowed v1 siblings allowed (d1), type-clear bound
  purge seller+admin, leak shape, nested shape (e1–f2),
  variation-bulk array reason (g1), queue iteration (h1–h3).
  Hash zero-change, DB/symlinks restored, marker removed,
  checker last. The matrix's blind spot is the same dimension
  one level down: it cased **routes**, never the `type`
  **value** (§3.1).

## 2. r11 / synthesis defects: verified fixed (credit, with evidence)

- **Route casing bypass (r11 §3.1, −0.065 returned)** — every
  dispatch regex now `@i`, full inventory re-grepped:
  `RestDispatchGuard.php:131,148,160` (abilities, v1, crafted),
  `RestSaleDates.php:251` (create-id),
  `WooRequestParse.php:332,339,373` (orders id/batch/collection;
  `:291` bare id extractor has no letters),
  `MetaCapGuard.php:511,514,518,521,531,1208,1228,1366,1369`
  (refunds, preview, batch, orders, coupon-echo, payloads).
  No other route-spelled regex exists in core/theme. Captured
  family/ability names are lowercased before key/reason use;
  audit `route` keeps supplied casing. Probe §1 + E live
  b1–b3 (casing parity with lowercase, hashes identical).
  **Closed.**
- **Encoding invariant (re-attack, no new hole)** — guard and
  WP handler match the **same** `get_route()` string.
  `rest_api_loaded` `untrailingslashit`s the route before
  dispatch, so trailing-slash shapes never reach either
  matcher in that spelling; `%2F`/double-encoding is decoded
  by the query layer before both, or stays literal and misses
  both; `//` inside the path and unicode/backslash slashes
  miss the handler regex exactly where they miss the guard;
  trailing newline matches `$` in both (guard refuses first);
  cased namespaces make `wc_rest_should_load_namespace` load
  every namespace (case-sensitive known-namespace check fails
  open to loading), so cased routes really dispatch — and are
  now refused. Method casing is normalized by
  `WP_REST_Request::set_method` (`strtoupper`) before
  `rest_pre_dispatch`, including `_method`/header override;
  a method with trailing space misses the handler and, on the
  fail-closed families, is refused anyway. Param **names**
  are case-sensitive on both sides (PHP array keys), JSON
  `\uXXXX` escapes and duplicate keys resolve identically in
  the one merged params array guard and Woo share. **Closed.**
- **Woo Abilities write surface fail-closed (synthesis A)** —
  enumeration re-verified personally: Woo 11.3.2
  `AbilitiesLoader::CORE_ABILITY_DEFINITION_CLASSES` is
  exactly the eight `woocommerce/*` abilities A lists (3
  readonly, 5 writes, no coupon ability); WP core registers
  six `core/*` abilities, all readonly
  (content/settings/users-query, get-site/user/environment-info).
  `RestDispatchGuard.php:128-143` refuses every non-admin,
  non-HEAD/OPTIONS run of a `woocommerce/*` ability not in
  `ABILITIES_READONLY`, unknown/future names included, before
  WP's permission callback; the guard's name charset
  (`[a-z0-9\-_/.]`, `@i`, lowercased capture) is a superset of
  the run controller's route capture (`[a-zA-Z0-9\-\/]+?`), so
  no spelling reaches `wp_get_ability` that the guard cannot
  see, and a readonly-spoof prefix
  (`products-query/extra/run`) refuses as unknown. HEAD/OPTIONS
  exemption is sound: ALLMETHODS excludes both, HEAD falls
  back to the GET handler, and `validate_request_method`
  then 405s every annotation class. E live a1–a8. **Closed**
  for the pinned WP+Woo surface; a future third-party
  non-`woocommerce/*` write ability would rely on its own
  permission callback, as any plugin surface does — noted,
  not deducted.
- **wc-analytics crafted/create-id (synthesis A)** — suffix-
  anchored `@i` matches (`RestDispatchGuard.php:160`,
  `RestSaleDates.php:251`) cover analytics products/coupons/
  variations batch + single create, casing included; sibling
  bases do not suffix-match. Orders suffix regexes likewise
  cover `wc-analytics/orders…` (analytics Orders extends the
  v3 controller). Clean analytics writes still judge via the
  `_object` hooks. Probe §1 + E live c1. **Closed.**
- **VariationBulkGuard reason (r11 §3.2, −0.005 returned)** —
  `VariationBulkGuard.php:319` routes through
  `WooRequestParse::reasonText`; E live g1 (`reason_text:""`,
  no warning). **Closed.**
- **Type-clear purge binding + admin purge (synthesis A)** —
  snapshot-bound queue, `bindTypeClear` supersede on every
  judged save, consume-on-attempt, type-term + exact-meta
  proof before purge (`RestDispatchGuard.php:252-404`);
  admin queues/purges on both surfaces. E live e1–f2 incl.
  the leak shape and the `_price`-sync residue not
  reproducing. **Closed for the lowercase `type` value;
  re-opened by value casing, §3.1.**
- **wc/v1 narrowed (synthesis A)** — pattern
  `RestDispatchGuard.php:148-150` covers collection/id/batch/
  nested variations only; categories/attributes/terms/tags/
  shipping_classes/reviews stay seller-allowed under their
  own Woo caps (E live d1), orders/order-refunds under
  MetaCapGuard's suffix detectors, the rest
  manage_woocommerce-class. **Closed.**
- **get_params after route/method gate (synthesis A)** —
  route+method read first; abilities/v1 refusals read zero
  params (probe §1); params read only inside the POST batch
  branch and the delegated create-id guard. **Closed.**

## 3. Deductions (documentary/executable, total 0.13)

### 3.1 NEW: product `type` value casing evades type-clear judging/audit/purge (−0.025) — proven, seller-blocking

`RestDispatchGuard::typeClears` (`RestDispatchGuard.php:238-249`)
compares the posted type with strict
`in_array((string) $type, ['variable', 'grouped'], true)`.
Woo resolves the same value case-insensitively on both
surfaces that feed it:

- **REST batch** (`wc/v2|v3`, `wc-analytics` products batch,
  update item `{"id":X,"type":"VARIABLE"}`): batch subrequests
  are built and dispatched to `update_item` with **no schema
  validation** (`class-wc-rest-controller.php:278-283`), so the
  item schema's `type` enum never sees the cased value — the
  single-update shape is enum-blocked, the batch shape is not,
  exactly as with crafted types in r10. Prepare resolves the
  class via `WC_Product_Factory::get_classname_from_product_type`
  → `WC_Product_VARIABLE`; Woo's autoloader lowercases the
  class name before mapping it to a file
  (`class-wc-autoloader.php:70`) and PHP class lookup is
  case-insensitive, so `class_exists` passes and a real
  `WC_Product_Variable` is constructed and saved. In
  `PricingHooks::guardProductRest` (`:1994`) `typeClears`
  returns false, no price/date keys are posted, and the guard
  early-returns after `bindTypeClear($id, false)` — no
  judging, no audit, no purge queued. Post-save review
  compares final vs snapshot regular/sale price; retained
  meta makes them equal, so no revert and no audit there
  either, and history records the still-priced row.
- **Admin form** (`product-type=VARIABLE`, also `Variable`,
  ` variable`, `variable.`): Woo's meta-box save runs
  `sanitize_title(wp_unslash($_POST['product-type']))`
  (`class-wc-meta-box-product-data.php:336`), which lowercases
  and strips punctuation to `variable`/`grouped`;
  `guardSinglePrice` (`PricingHooks.php:1593`) fed the raw
  value to the same strict comparison. With unchanged posted
  prices the decision allows, and again no type-clear audit
  and no purge — admin included, undoing r11's admin-purge
  integrity fix in this spelling.

Resulting state is precisely the r10/r11 defect: product
converted to variable/grouped, sale bounds cleared unjudged,
retained `_regular_price/_sale_price/_price` meta unpurged,
parent purchasable at the retained price (r10 E live), no
audit row, no baseline seed from a judged clear. Bounded
above by two facts, hence −0.025 not −0.065: retained meta
and the priced history row survive, so the next reprice
(incl. back-to-simple with a cut) is still judged against
the old baseline — this is not r11's direct 99% cut; and
lowercase type-clear is itself an allowed, audited outcome,
so casing evades the audit/purge/dates ruling rather than
unlocking a forbidden price. Other exact-value guards were
re-attacked and hold: order `status` is lowercased in the
guard and exact in Woo (cased → pending, safe direction);
coupon `discount_type` cased/alias is rejected fail-closed
by the cap guard and throws in Woo's setter; product
`status`/`catalog_visibility`/`tax_status` setters are
strict-enum with safe defaults; meta_data keys are
case-sensitive on both sides.

Fix (one site): normalize inside `typeClears` the way Woo
does — `sanitize_title` parity when available
(`function_exists('sanitize_title') ? sanitize_title((string) $type)
: strtolower(trim((string) $type))`) — covering REST casing
and form punctuation/space variants in one comparison.
Accepted trade-off: a REST-batch `type:"variable."` (which
Woo's classname resolution would fall back from) would be
judged as a clear and purge-bound; `applyTypeClear`'s type
proof drops the purge when the type stays simple, so the
over-judging is audit-only on an already-invalid value.
Regressions: `typeClears` casing/space/punctuation variants;
batch `VARIABLE`/`GROUPED` and form `VARIABLE` type-clear
judged+audited+purged for seller **and** admin; E live
re-probe of e1/e2 in cased-value spelling (parent price meta
purged, not purchasable, audit present), lowercase spot-check.

### 3.2 Types residue, no deduction

Non-scalar `status` in an orders payload still reaches
`(string)` casts (`MetaCapGuard.php:540`, probe §1 warning)
and Woo's `set_status` — own-request 500/warning class,
same as the non-money/date crafted keys accepted in r11
§2; items already applied in that batch were individually
judged legal. Route through a scalar check with the §3.1
fix round if free; not a blocker.

### 3.3 Unchanged lease/download residuals (−0.01)

As r9–r11: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row when
permissions already exist (−0.005, no money).

### 3.4 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.5 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r11, not double-counted, does not change the
seller verdict (which §3.1 decides on its own).

Total: 0.025 + 0.01 + 0.08 + 0.02 = **0.13**.
Documentary **9.87** (r11 9.82, **+0.05**: route casing
+0.065, reason residue +0.005, type-value casing −0.025).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r11: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.5, not again here). Combined **9.67**
(r11 9.62, +0.05). GW14's live proof stands for the route-
casing/abilities shapes it probed; §3.1 is a new fixable
defect, not an owner item, and is not deducted again here —
but the checkpoint it was priced toward cannot be taken
until §3.1 is fixed and live-proven.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: NO** from
  security — solely on §3.1. Every route-casing, encoding,
  namespace and type shape r7–r11 demanded is now closed and
  live-proven, but the `type` **value** casing re-opens the
  type-clear ruling (unjudged, unaudited, unpurged conversion
  leaving a purchasable retained-price parent). One-site
  normalization fix; verdict flips back on fix + cased-value
  live proof, with no other seller blocker outstanding.
- **Commit checkpoint: NO** from security — proven fixable
  defect (§3.1). After the fix round + audit r13
  confirmation, the explicitly-incomplete checkpoint basis
  stands (G2 red unsigned, accepted 0%, ledger 28/33/1,
  GW11 0.10 open, T58 open, T56 undecided, no push).
- Fix round required (security scope): (1) `typeClears`
  value normalization with `sanitize_title` parity (§3.1);
  regressions for batch + form, seller + admin, casing/
  space/punctuation variants; (2) E live re-probe: batch
  `type:VARIABLE` and form `product-type=VARIABLE` on a
  priced+dated product → judged, audited, retained meta
  purged, parent not purchasable; lowercase spot-regression;
  (3) optional scalar guard on order `status` cast (§3.2).
- Probe-matrix lesson, fourth round running: each residue
  has been a dimension the guard normalised one way and
  WP/Woo read another — field names, sources, values, types,
  namespaces, history, route casing, now **value casing**.
  The matrix keeps a casing variant for every enum-like
  value a guard compares, not only for routes.
