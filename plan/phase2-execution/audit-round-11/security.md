# Phase 2 confirmation audit r11 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-10 A+B+C+E. Read: `audit-round-10/synthesis.md`,
`audit-round-10/security.md`, `fix-round-10/A.md`,
`fix-round-10/E-integration.md`, threat model
`plan/00-discovery-and-architecture/05-security-threat-model.md`,
the fix-r10 core code (`RestDispatchGuard`, `PriceHistory`,
`PricingHooks` guard/record paths, `WooRequestParse::reasonText`,
`BulkPriceBatch::abandonBlocked`), every route-matching regex in
core/theme, and WordPress + WooCommerce 11.3.2 source in
`~/workspace/wordpress-test` (REST server dispatch/matching,
v1 products/coupons controllers + v1 permission enumeration,
product post-type registration). No code edited, nothing
committed/pushed; this file is the only output. Live WP was not
run by this auditor; E's live matrix was judged, and the
re-attack shapes below were proven by source chain + the
auditor's own unit probe (`/tmp/sec-r11-probe.php`) against the
shipped guard classes.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.82 / 10**
  (deductions 0.18, §3). r10: 9.88; **delta −0.06**
  (+0.01 r10 §3.2 reason casts returned, −0.065 new
  route-case bypass family §3.1, −0.005 reason-cast residue
  §3.2; the wc/v1/clear-baseline/crafted/abandon fixes close
  synthesis items and are credited as verified in §2, not
  double-counted — except that §3.1 re-opens the wc/v1 item
  through a shape neither A nor E probed).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.62 / 10** (r10: 9.68; delta −0.06).
- **Seller role safe on a real site: NO** — one proven shape
  (§3.1): WordPress matches REST routes case-insensitively,
  every dispatch-layer route regex in core is case-sensitive,
  so a seller write to `/wc/V1/products/{id}` (any casing of
  namespace or rest_base) skips the new fail-closed wc/v1
  refusal and lands in the unguarded v1 controller: arbitrary
  price/sale-date/nested-variation write, no judging, no
  audit, no history. The same casing skips the orders
  effective-id guard (batch-create `id:[9]` / body-id override
  on `/wc/v3/ORDERS/…`), the refund/paid-order dispatch
  pre-check, the crafted-batch 403, and the create-id 403.
  This is the r10 synthesis wc/v1 defect still reachable;
  E's a1–a9 live matrix probed only lowercase routes.
- **Commit / phase-2 checkpoint from security: NO** — proven
  fixable defect (§3.1), seller-blocking. Fix is small
  (case-insensitive route matching everywhere, §5) but must
  land with regressions + E live zero-change re-probe in the
  uppercase shapes before any checkpoint. G2/T56 remain
  separate owner items (§4); no gate pass, no push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (645 tests, 7278 assertions)** — matches E.
- Own probe against shipped `RestDispatchGuard` +
  `WooRequestParse` + `PriceHistory` (fake REST request,
  non-admin path):
  - wc/v1: PUT `/wc/v1/products/55`, `/wc/v1/coupons`,
    `/wc/v1/products/batch` → 403 `price_guard_rejected`;
    PUT `/wc/V1/products/55`, `/WC/v1/PRODUCTS/55`,
    `/wc/v1/Products/55`, `/wc/V1/coupons`,
    `/wc/v1/PRODUCTS/batch` → **pass-through (null)**.
  - Crafted batch: POST `/wc/v3/products/batch`
    `date_on_sale_from_gmt:[]` → 403; `/wc/v3/PRODUCTS/batch`
    and `/wc/V3/products/batch` → **pass-through**.
  - Create-id: POST `/wc/v3/products/batch` `create:[{id:[9]}]`
    → 403; `/wc/v3/PRODUCTS/batch` → **pass-through**
    (write still stopped by Woo's `product_exists` envelope /
    pre-insert, but neither clean 403 nor dispatch audit).
  - Orders id: `restOrderIdViolation('/wc/v3/orders/batch',
    create id:[9])` → violation; `'/wc/v3/ORDERS/batch'` →
    **null**; PUT `'/wc/v3/orders/55'` body `id:1` →
    violation; `'/wc/v3/ORDERS/55'` → **null**.
    (`/wc/V3/orders/batch` is still caught — the orders
    regexes anchor on the rest_base suffix only, so there
    the base casing is the bypass, not the namespace.)
  - WP core mirror: `preg_match('@^/wc/v1/products/(?P<id>[\d]+)$@i',
    '/wc/V1/PRODUCTS/55')` → 1, exactly the match
    `WP_REST_Server::match_request_to_handler` performs
    (`class-wp-rest-server.php:1388`, `@i` flag); the path
    is not lowercased before dispatch (`rest_api_loaded`
    only `untrailingslashit`s; `serve_request` builds the
    request from the path as supplied, and `?rest_route=`
    preserves casing verbatim). Method override
    (`_method`/header) is applied to the request before
    `rest_pre_dispatch`, so it does not add a shape; a
    lowercase `_method=put` fails WP's own handler match.
  - Reason helper: array/bool/null → `''`, scalar trimmed
    (`'  دلیل '` → `'دلیل'`), int → `'123'`.
  - Baseline vectors: young clear→reprice keeps
    1,000,000/500,000; leading-null history keeps priced
    baseline; sale-only baseline retained; genuine no-history
    → null/null. One wording correction to A §2: priced
    40d ago + cleared 1d ago still baselines at the priced
    state (price at the 30-day cutoff), it does **not**
    expire on the clear — expiry needs the clear itself to
    age past the cutoff. That is the safe direction and the
    correct cumulative definition; A's "priced only before
    the window and cleared since = expired" is imprecise
    prose, not a code defect.
- E live matrix judged: valid and complete for the lowercase
  shapes r10 demanded — wc/v1 PUT/dates/create/batch/nested/
  coupon/delete 403 zero-change audited, reads + admin +
  wc/v3 unaffected (a1–a9); clear→reprice two-request 403 vs
  own baseline, 950,000 allowed, genuine dissimilar first
  price exempt unaudited (b1–b4); type-clear judged/audited
  with E's retained-meta purge live-proven, reprice refused
  (c1–c2), back-to-simple post-save revert (c3); crafted
  batch types clean 403 with exact field paths incl. nested
  + top-level + bool (d1–d7); queue applied amounts/stock/
  SKU, cap announcement, rediscovery, exact-fix retry
  (e1–e5); abandon array-reason refused, scalar abandons
  once with truthful audit (e6). Hash zero-change, DB/
  symlinks restored, marker removed. The matrix's blind
  spot is route casing (§3.1) — no uppercase probe anywhere
  in A/E, and no regression test pins it.

## 2. r10 / synthesis defects: verified fixed (credit, with file:line)

- **wc/v1 products/coupons unguarded → fail-closed (synthesis
  A; GW13)** — `RestDispatchGuard::guard`
  (`RestDispatchGuard.php:68-105`, wired
  `PricingHooks.php:64-65` in place of the r9 registration)
  refuses every non-admin non-GET/HEAD/OPTIONS write on
  `/wc/v1/(products|coupons)(/.*)?$` with audited
  (rate-limited) 403 `price_guard_rejected`, surface
  `rest_v1_write_forbidden`, before Woo prepares; nested
  variations, batch, delete all under the prefix. Reads,
  wc/v2–v4, admin unaffected. A's v1 enumeration re-verified
  against Woo 11.3.2 Version1/: orders/order-refunds under
  MetaCapGuard's dispatch guard; attributes/reports/taxes/
  tax-classes/webhooks/shipping-classes behind
  `wc_rest_check_manager_permissions` (manage_woocommerce
  class, seller matrix does not grant it,
  `CapabilityMatrix.php:52-72`); customers/customer-downloads
  behind user-permission checks the seller fails;
  order-notes/reviews are order-management/moderation caps
  the seller holds by design. E live a1–a9. **Closed for
  lowercase routes; re-opened by casing, §3.1.**
- **Clear→reprice own-baseline bypass (synthesis A)** —
  `substituteDecision` delegates to `priceDecision` when the
  existing id has a priced own baseline
  (`PricingHooks.php:1295-1300`); `priceDecision` judges the
  step vs baseline in the cleared state, quick-edit included
  (`:1393-1398`); `PriceHistory::baselineFromEntries` is
  priced-entry aware (`PriceHistory.php:66-96`, probe §1).
  Sale-only clear seeds; genuine no-history stays exempt.
  E live b1–b4. **Closed** (all surfaces hook-based, so
  route casing does not reach this one on wc/v2–v4; the
  v1-casing write in §3.1 bypasses judging entirely, which
  is counted there, not here).
- **Type-change clearing judged/audited (synthesis A)** —
  `RestDispatchGuard::typeClears` (`RestDispatchGuard.php:158-175`)
  on REST `type` + form `product-type`, judged as explicit
  clear of prices + sale bounds + `_price`-only rows,
  surfaces `rest_type_clear(_dates)` /
  `product_meta_type_clear(_dates)`; form rejection unsets
  `product-type` (`PricingHooks.php:1633-1635`); E's
  retained-meta purge `queueTypeClear`/`applyTypeClear`
  (`RestDispatchGuard.php:183-211`) runs in the post-save
  record hook from both surfaces, admin untouched.
  Re-attacked: type-clear + deep price keys in the same REST
  request judges the clear, then post-save review
  (`recordProductRest`, `:2147-2170`) sees final ≠ snapshot
  and reverts before the purge; form equivalent purges the
  posted price. Already-variable parent clears nothing.
  E live c1–c3. **Closed.**
- **Crafted batch non-scalar money/date → clean 403
  (synthesis A)** — `craftedBatchField`
  (`RestDispatchGuard.php:115-155`): products/variations/
  coupons, create + update, nested `variations[]`, top-level
  keys Woo copies into creates; bool/array/object refused,
  null legal, exact field path audited. E live d1–d7.
  **Closed for lowercase routes; casing re-opens to the
  500-unaudited shape, §3.1.** Non-money/date crafted keys
  (e.g. `stock_quantity:[]`, `type:[]`, coupon
  `discount_type:[]`) can still fatal a batch subrequest —
  own-request 500, items already applied in that batch were
  individually judged legal; robustness only, no deduction,
  same class as prior rounds.
- **Queue payload + mixed denominator (synthesis A/B)** —
  conflict rows carry applied `new_regular`/`new_sale`/`sku`/
  `new_stock_status` (+ expected stock) in queue and
  immediate result; `total_rows`/`progress.total` count
  applied-ever rows only. Display/integrity, no new seller
  surface; E live e1–e5. **Closed.**
- **Abandon audit-after-seal (synthesis A)** —
  `abandonBlocked` (`BulkPriceBatch.php:1386-1482`) seals
  first, audits after; seal-save failure audits nothing and
  restores blocked (retry = exactly one event); audit
  failure after seal restores blocked (failed audit wrote
  no row, retry = exactly one); double failure stays sealed
  terminal reported `audit_failed`, never a duplicate.
  Residual accepted by design: a process death between seal
  and audit leaves a sealed, unaudited abandonment that
  retry cannot re-audit (`batch_not_blocked`) — the
  synthesis explicitly chose this ordering; no deduction.
  **Closed.**
- **Reason helper (r10 security §3.2, −0.01 returned)** —
  `WooRequestParse::reasonText` (`WooRequestParse.php:96-104`):
  array/object/bool/null → `''`, scalar unslashed+trimmed;
  wired at abandon handler (`PricingHooks.php:549`),
  `confirmedWithReason` incl. scalar-only confirm flag
  (`:1366-1370`), both `reason_text` audit sites
  (`:1318,1410`), variation confirm source (`:1356,1362`).
  Probe §1; E live e6 (array abandon refused, scalar truthful)
  + A regression (REST 15% cut array reason 403, scalar 200).
  **Closed**, one residue §3.2.
- **Test isolation seeds 2024/555/99/2025 (synthesis A)** —
  full suite + 13-seed sweep + reverse green per A/E,
  re-run personally at default order (645/7278). **Closed.**

## 3. Deductions (documentary/executable, total 0.18)

### 3.1 NEW: route casing bypasses every dispatch-layer guard (−0.065) — proven, seller-blocking

WordPress matches REST routes **case-insensitively**
(`class-wp-rest-server.php:1388`:
`preg_match('@^' . $route . '$@i', $path)`) and does not
lowercase the path before `rest_pre_dispatch`. Every
route regex in core is case-**sensitive** (full inventory
grepped: `RestDispatchGuard.php:90,98`;
`RestSaleDates.php:242`; `WooRequestParse.php:329,336,370`;
`MetaCapGuard.php:511,514,518,521,531,1208,1228,1366,1369`).
Probe §1 proves pass-through; source chain proves landing:

- **wc/v1 product write (the money shape).** Seller
  (`edit_products`, granted) PUT
  `/wp-json/wc/V1/products/{id}` — or `?rest_route=/wc/v1/PRODUCTS/{id}`,
  cookie + rest-nonce as in E's matrix — with
  `regular_price:10000` (or sale dates, nested
  `variations[]`, batch, create, delete): dispatch guard
  misses on casing, WP matches the v1 controller
  (namespace `wc/v1`, rest_base `products`,
  `class-wc-rest-products-v1-controller.php:37,44,81-105`),
  permission check passes, `prepare_object_for_database`
  fires `woocommerce_rest_pre_insert_product` **without**
  `_object` (`:743`) so no PricingHooks judging, and
  `save_product`/`set_product_meta` writes the price.
  No cap decision, no audit row, no price-history record
  (history recording hangs on `woocommerce_rest_insert_product_object`,
  `PricingHooks.php:66-67`, also v2+ only), no baseline
  seed. A 99% cut goes live purchasable. There is no
  `save_post_product` backstop (grepped: none). This is
  exactly the r10 synthesis defect, reachable by casing
  alone; GW13's "spent/closed" live proof covers only the
  lowercase spelling.
- **wc/v1 coupon write** same casing skip; money is
  backstopped post-save (`save_post_shop_coupon` →
  `reconcileCouponSave` → `guardCouponSave`,
  `PricingHooks.php:42,1081-1087`: over-cap amount zeroed,
  drafted, audited; seller stamp forced), so coupon impact
  is a same-request window + loss of the clean pre-write
  403, not a live over-cap coupon. Counted inside this
  family, not separately.
- **Orders effective-id + refund/paid dispatch layer.**
  `/wc/v3/ORDERS/batch` create `id:[9]`, PUT
  `/wc/v3/ORDERS/55` body `id:1`, `/wc/v3/orders/55/REFUNDS`
  POST, status-`refunded`/negative-fee payloads on
  `/ORDERS/…`: `restOrderIdViolation`,
  `isRefundRestRequest`, `restOrderPayloads` all miss on
  base casing (probe §1). Woo-layer backstops still bound
  the worst money shapes (create-refund throw, paid-order
  total-drop gate, status-revert), but the r8/r9 ruling —
  create-with-id and body-id override refused outright,
  audited, zero-change — is gone: batch-create `id:[9]`
  reaches Woo prepare and absints onto order 1, and a
  body-id override retargets an update at another order
  whose identity/status/billing the paid-total gate does
  not protect. Coupon-echo strip (`MetaCapGuard.php:1208,1228`)
  also misses, reviving the r4 shape (Woo removes coupon,
  total rises, re-apply throws after mutation) on cased
  routes.
- **Crafted batch + create-id dispatch 403s** miss on
  namespace or base casing (`/wc/V3/products/batch`,
  `/wc/v3/PRODUCTS/batch`): crafted date/money returns to
  500-unaudited; create-with-id returns to the 200-envelope
  refusal. Integrity/audit-contract loss, no new money.

Why prior rounds missed it: every probe matrix (r7–r10,
A + E) spelled routes lowercase, and hook-based guards
(pre-insert object, save_post, Woo-layer) are casing-immune,
so only the dispatch-regex layer — added r8/r9, extended
r10 — carries the hole. Threat model §1.1 already names
"native WP/Woo surface behaviour on the pinned version" as
the residual-risk driver; this is that row landing.

Fix (one shape, all sites): match routes case-insensitively
at every dispatch entry — `i` flag on all regexes listed
above, or `strtolower($route)` once per guard before
matching (audit `route` detail may keep the original).
Regressions: uppercase namespace **and** base variants for
v1 PUT/create/batch/nested/coupon/delete, crafted batch,
create-id, orders batch-create/single-override/refunds;
E live zero-change re-probe of a1/a4/a6 + orders id shapes
in cased spelling, hashes + audit checked. −0.065
(v1 products −0.04, orders id/refund/paid layer −0.02,
crafted/create-id/coupon-403 −0.005). Flips seller to NO
and commit to NO until fixed + live-proven.

### 3.2 Reason-cast residue in variation bulk (−0.005)

`VariationBulkGuard.php:316-317` still builds audit
`reason_text` with `trim((string) ($confirmSource['jaam_price_change_reason'] ?? ''))`
— the third site A §6 missed ("both reason_text audit
sites"). `confirmedWithReason` now correctly refuses an
array reason for the 10–20% band, but an otherwise-allowed
variation-bulk change (<10%) carrying
`jaam_price_change_reason[]=x` audits `reason_text:"Array"`
(+ PHP warning). Audit-truthfulness only, no money/access;
route through `WooRequestParse::reasonText` with the §3.1
fix round. r10 §3.2's −0.01 is returned and this −0.005
carried, net +0.005 on the reason family.

### 3.3 Unchanged lease/download residuals (−0.01)

As r9/r10: lease heartbeat bounds overlap to one hanging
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
exactly as r7–r10, not double-counted, does not change the
seller verdict (which §3.1 decides on its own).

Total: 0.065 + 0.005 + 0.01 + 0.08 + 0.02 = **0.18**.
Documentary **9.82** (r10 9.88, **−0.06**: reason +0.01,
route casing −0.065, reason residue −0.005).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r10: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.5, not again here). Combined **9.62**
(r10 9.68, −0.06). GW13 should be re-opened by synthesis
until §3.1 is fixed and live-proven in cased spelling —
that is a fixable-defect consequence, not an owner item,
and is not deducted again here.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: NO** from
  security — solely on §3.1. Every lowercase shape r7–r10
  demanded is now closed and live-proven (field names,
  parameter sources, values, types, namespaces, history),
  but route **casing** re-opens the wc/v1 unguarded write
  and the orders effective-id ruling. One-character-class
  fix; verdict flips back on fix + cased live proof, with
  no other seller blocker outstanding.
- **Commit checkpoint: NO** from security — proven fixable
  defect (§3.1) plus the §3.2 residue riding the same round.
  After the fix round + audit r12 confirmation, the
  explicitly-incomplete checkpoint basis from r10 stands
  (G2 red unsigned, accepted 0%, ledger 28/33/1, GW11 0.10
  open, T58 open, T56 undecided, no push).
- Fix round required (security scope): (1) case-insensitive
  route matching at **all** dispatch regex sites inventoried
  in §3.1 — not only `RestDispatchGuard`, or the orders
  half survives; regressions for namespace-cased and
  base-cased spellings of every guarded route family;
  (2) `VariationBulkGuard` reason via `reasonText`;
  (3) E live zero-change cased probes: v1 PUT price/dates/
  create/batch/nested/coupon, orders batch-create `id:[9]`
  + single body-id override on cased routes, crafted batch
  cased — all clean 403, hashes identical, audit present;
  lowercase matrix spot-regression + admin/read unaffected.
- Probe-matrix lesson, third round running: each residue
  has been a dimension the guard normalised one way and
  WP/Woo read another — field names, sources, values,
  types, namespaces, history, now **casing**. The matrix
  keeps a casing variant for every route-spelled guard.
