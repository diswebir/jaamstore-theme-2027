# Phase 2 fix round 11 — A (core)

Base HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–10
(B/C r11 work also in tree). Read audit-round-11 synthesis +
wp-woo + security + architect + seo-perf. No commit/push,
`refrence/` untouched, owner items untouched.

Growth cap green, NO baseline reset, no new production file
(coverage denominator stays 83/90): PricingHooks 2299
(**+47**/50, was +48 — net −1 this round), MetaCapGuard 3015
(**+48**/50, same-line `@i` edits only), Panel 1819 (+29,
untouched) vs baseline 2252/2967/1790
(`node scripts/check-growth-cap.mjs` exit 0). All new logic
landed in the uncapped dispatch classes
(`Pricing/RestDispatchGuard.php` 262→437,
`Pricing/RestSaleDates.php` 412→421,
`Roles/WooRequestParse.php` 379→382,
`Pricing/VariationBulkGuard.php` 485→488).

## 1. Woo Abilities API write surface → fail-closed

Enumerated from Woo 11.3.2 `Internal/Abilities/Domain/` +
`AbilitiesLoader::CORE_ABILITY_DEFINITION_CLASSES`: eight
`woocommerce/*` abilities, all `show_in_rest => true`,
executed by WP 7.2 on
`wp-abilities/v1/abilities/{name}/run` (ALLMETHODS, method
validated per annotation in the run controller):

- readonly: `products-query`, `orders-query`,
  `order-notes-query` (annotations readonly/idempotent);
- writes: `product-create`, `product-update`
  (destructive), `product-delete` (destructive/idempotent,
  DELETE), `order-update-status` (destructive),
  `order-add-note`.
- No coupon ability exists in 11.3.2; the refusal is
  default-closed, so a future `woocommerce/coupon-*` (or
  any other write) is refused until enumerated readonly.

`RestDispatchGuard::guard` (already wired on
`rest_pre_dispatch`) now refuses every non-admin run of a
`woocommerce/*` ability that is not in
`ABILITIES_READONLY`, before WP's permission callback or
the ability's setters run: audited (rate-limited) 403
`price_guard_rejected`, surface
`rest_ability_write_forbidden`, reason
`ability_woocommerce_{name}_write_forbidden`, details carry
`ability` (lowercased) + route as supplied. Known writes
are named in `ABILITIES_WRITE_KNOWN` for the enumeration
lock; unknown names refuse by the same branch. Casing
variants refuse too (namespace `wp-abilities/V1`, base
`ABILITIES`, name `WooCommerce/Product-Update`, `RUN`, dot
variant). HEAD/OPTIONS cannot execute an ability (WP
method validation) and are not refused; readonly GETs,
non-Woo abilities and admins pass untouched. Legitimate
seller paths remain wc/v3 + forms, fully judged.

## 2. Route casing — every dispatch regex `@i`

WordPress matches REST routes case-insensitively
(`class-wp-rest-server.php` `@i`) without lowercasing the
path. All inventoried dispatch sites now match `@i`
(security §3.1 list, complete): `RestDispatchGuard` (v1 +
crafted batch + abilities), `RestSaleDates`
(create-id), `WooRequestParse::restOrderIdViolation`
(orders id/batch/collection; the bare `#/(\d+)$#` id
extractor has no letters), `MetaCapGuard`
`isRefundRestRequest` (refunds, orders/refunds, preview,
orders/batch, orders), `stripCouponEcho` (single + batch)
and `restOrderPayloads` (single + batch) — the latter two
also fix coupon-echo registration, which flows through
`restOrderPayloads`. Audit `route` details keep the
supplied casing; captured family names are lowercased
before key/reason use. Regressions per family:
namespace-cased AND base-cased v1 PUT/create/batch/nested
variations/coupon/delete, crafted batch, create-id,
orders batch-create `id:[9]`, single body-id override,
refunds/preview/batch-refunded, coupon-echo strip
(single + batch, reflection-seeded strip state), order
payloads.

## 3. wc-analytics batch suffix

Crafted-batch (`RestDispatchGuard`) and create-id
(`RestSaleDates::guardRestCreateIds`) route matches are
now suffix-anchored `#/(products|coupons)
(/\d+/variations)?/batch$#i` /
`#/(products|coupons)(/\d+/variations)?(/batch)?$#i`
instead of `#/wc/v\d+/…#`: wc-analytics (v3 controllers
re-registered) crafted batch and batch/single create-id
refuse with the same clean audited 403, casing included.
Sibling bases (`products/categories`, `…/attributes`)
do not end in the suffix and are not matched. Accepted
fail-closed edge: a foreign route ending in
`/products|coupons|variations|batch` carrying a crafted
money/date or create-id is refused too.

## 4. VariationBulkGuard reasonText (third site)

`VariationBulkGuard::plan` audit `reason_text` now routes
through `WooRequestParse::reasonText` (security §3.2):
array/bool reason on an allowed <10% variation-bulk change
audits `reason_text: ""`, never the literal `"Array"` (+
warning); scalar reasons unslashed/trimmed as before.

## 5. Type-clear purge queue bound to its save; admin purge

`RestDispatchGuard::$pendingTypeClear` now stores a
snapshot of the retained price meta
(`_regular_price/_sale_price/_price`) at queue time, and
the queue is bound per save attempt
(`bindTypeClear(id, bool)`):

- Entering a judged product save (REST `guardProductRest`,
  form `guardSinglePrice`) first binds `false` — a new
  save attempt for the id supersedes any stale purge,
  including when that attempt is then rejected.
- An allowed type-clear binds `true` (queues + snapshot);
  a rejected type-clear binds `false`.
- `applyTypeClear` consumes the entry on every attempt
  and purges only if the product now really is
  variable/grouped (product_type term first — written
  during the save, unlike a cached product object —
  `wc_get_product()->get_type()` fallback, unknown type
  falls through to the snapshot check) AND the retained
  price meta still equals the snapshot exactly. A failed
  type-clear save (type stays simple) or a next batch
  item that sets a judged price (meta changed) drops the
  stale purge; it can never land on the audited price.
  `clearTypeClear()` is the explicit failure seam.
- Admin type-clears queue + purge too (both surfaces):
  retained meta is data integrity, not a price decision
  (architect §1). The old `!isAdmin()` queue gate is gone.

Residue, by design: if Woo's variable save syncs `_price`
to a variation minimum in the same save, the snapshot no
longer matches and nothing purges — `_price` is then a
legitimate variable price, but a retained
`_regular_price` may remain as stale meta (not
purchasable on a variable parent). E probe (f) below
measures this live; if it reproduces, the follow-up is a
per-key purge gated on the type check only.

## 6. wc/v1 pattern narrowed

`#/wc/v1/(products|coupons)(?:/(?:batch|\d+
(?:/variations(?:/\d+|/batch)?)?))?$#i` — collection, id,
batch and nested variations only. Seller-allowed as
enumerated (their own Woo caps still apply):
`products/categories[/{id}|/batch]`,
`products/attributes[/{id}]`,
`products/attributes/{id}/terms[/{id}|/batch]`,
`products/tags[/{id}]`, `products/shipping_classes[/{id}]`,
`products/{id}/reviews[/{id}]`, casing included.
Product/coupon writes (incl. nested variations) still
refuse audited; reads/admin untouched. Docblock
enumeration corrected to match (architect §2).

## 7. get_params only after route/method gate

`RestDispatchGuard::guard` reads route + method first;
abilities and wc/v1 refusals need no params; `get_params()`
is read only inside the POST batch branch that needs it,
and the delegated create-id guard already gated before
reading. Regression: a counting fake request proves zero
`get_params` reads on storefront/wp/v2/wc-v3-read/
readonly-ability/v1-sibling routes and on both refusals
(seo-perf §3).

## Tests

New `tests/php/Phase2FixRound11ATest.php`: **9 tests, 205
assertions** — abilities enumeration lock + all five known
writes + unknown coupon writes + casing + reads/admin;
v1 casing refusals + narrowed siblings allowed; crafted +
create-id casing/wc-analytics; orders id/refund/coupon-echo/
payload casing families; variation-bulk reason; type-clear
bound purge (success, failed-save→priced next item,
failed-save→dates-only next item, bind(false), explicit
clear), seller + admin type-clear purge through
`guardProductRest`/`recordProductRest`, rejected next save
clears stale purge; get_params gate counting.

One pre-existing isolation defect fixed:
`Phase2FixRound5ATest::setUp` now clears
`jaam_test_transients` — seed 2025 reshuffled r6
note-delete (same rate-limit key) before r5 and the
coalesce window ate r5's audit row. Exposed by the new
tests changing the random permutation, not by new code.

Full PHPUnit (portable PHP 8.4.23, tree incl. B r11):
**OK (662 tests, 7523 assertions)** default + reverse +
13 random seeds (2024/555/99/2025/11/1/2/3/42/777/1234/
9001/31337). Growth cap green (above). No JS touched by A;
denominator unchanged 83/90.

## E live probes (zero-change, hash + audit checked)

Seller cookie + rest-nonce unless stated; restore DB/
symlinks + remove markers after, checker LAST.

a. Abilities: POST
   `/wp-json/wp-abilities/v1/abilities/woocommerce/product-update/run`
   `{"input":{"id":<priced>,"regular_price":"10000"}}` →
   403 `price_guard_rejected`, product hash/price/history
   unchanged, audit `rest_ability_write_forbidden` +
   `ability=woocommerce/product-update`. Same for
   `product-create` (similar name/SKU, 90% cut — no new
   product), `order-update-status` → `refunded` (order
   unchanged), `order-add-note` (no note), DELETE
   `product-delete`. Cased variant
   `WooCommerce/Product-Update` + `wp-abilities/V1`
   spelling → same 403 (or WP 404 with zero change if WP
   rejects the name first — record which). GET
   `products-query`/`orders-query`/`order-notes-query`
   200; admin product-update run still executes.
b. Cased routes: PUT `/wp-json/wc/V1/products/{id}` price,
   `/wc/v1/PRODUCTS/{id}` dates, POST `/WC/V1/coupons`,
   POST `/wc/v1/PRODUCTS/batch` update → all 403 audited
   zero-change. POST `/wc/v3/ORDERS/batch` create
   `id:[9]`, PUT `/wc/v3/ORDERS/{id}` body `id:1`, POST
   `/wc/v3/orders/{id}/REFUNDS` → 403 zero-change.
   Lowercase spot-regression + admin/read unaffected.
c. wc-analytics: POST `/wp-json/wc-analytics/products/batch`
   update `date_on_sale_from_gmt:[]` → clean 403 (not
   500) audited; batch create `id:[9]` and single POST
   `/wc-analytics/products` `id:[9]` → 403 audited;
   clean analytics batch update still judged by the
   `_object` hooks as before.
d. wc/v1 siblings: seller PUT
   `/wc/v1/products/categories/{id}` (rename) and
   `/wc/v1/products/tags/{id}` succeed per Woo caps (no
   `rest_v1_write_forbidden` audit); product/coupon v1
   writes in (b) still refuse.
e. Type-clear leak: batch update
   `[{id:X,type:variable,<force a Woo validation error>},
   {id:X,regular_price:"950000"}]` on a 1,000,000 simple
   product — second item's judged price stands, meta not
   purged, audit truthful. Admin REST type-clear on a
   priced product → retained `_regular_price/_sale_price/
   _price` purged post-save (REST shows no parent price),
   same as seller.
f. Type-clear with nested priced variations in the same
   request: record whether `_regular_price` meta remains
   (snapshot/`_price`-sync residue in §5) and whether the
   parent is purchasable at the retained price.
g. Variation bulk <10% change with
   `jaam_price_change_reason[]=x`: succeeds, audit
   `reason_text` empty, no PHP warning in log.
