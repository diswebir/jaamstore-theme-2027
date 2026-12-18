# Phase 2 micro-fix round 11 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-11/synthesis.md`,
`fix-round-11/{A,B,C}.md`.

## 1. A×B seam verify

No mismatch, no E code fix needed. Core queue payload
(`BulkPriceBatch::blockedQueueView`) supplies per batch
`conflict_count`, `conflicts_truncated`, and per shown conflict
`id/title/sku/new_regular/new_sale/new_stock_status` (title filled
from one bounded `rowsByIds`, sku key always present, filled or
empty); immediate rollback conflicts (`conflictRow`) supply
`id/sku/new_regular/new_sale/new_stock_status`. Theme
`PriceEditor` consumes exactly those keys first (aliases are only
defensive), so the duplicate theme SKU lookup stays closed for
queue rows (title+sku keys core-supplied) and >100-conflict
guidance is iterative on immediate + queue surfaces. Live proof
in §3 (125-conflict batch).

## 2. Full suites

- PHPUnit full (portable PHP 8.4.23): **OK (662 tests, 7525
  assertions)** default order, random seeds 42, 7, 123, 999,
  **2024, 555, 99, 2025**, 11, 1, 2, 3, 777, 1234, 9001, 31337
  and `--order-by=reverse`, all exit 0 (1 pre-existing PHPUnit
  deprecation notice on random order). A reported 662/7523; the
  landed tree measures 7525 assertions.
- Vitest full: **525/525 tests, 31/31 files**. JS coverage gate
  green: lines **94.09%**, branches **79.25%**. PHP coverage: no
  xdebug/pcov locally — CI-only, zero measured (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976
  bytes; `check:growth-cap` green (PricingHooks **+47**,
  MetaCapGuard +48, Panel +29 against baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package: **132 entries, 34 derivatives, 41 required**, 0
  leaks, **1,245,358 bytes**, sha256 `ffdcfd11…` (moved from
  r10's 1,243,080 by B's theme PriceEditor change; historical
  r10 mirrors keep their own number).
- `php -l`: 143 files (90 production + 53 tests/php) clean;
  `node --check`: 23 files (assets/js + scripts) clean.
- Playwright `--list` only: gate 65 tests/4 files, visual
  matrix 23 tests (not executed by E).
- Denominator machine recount: 90 production PHP files, 83 in
  denominator, 7 named shells — **83/90** unchanged (no new
  production file in r11).
- Graph unchanged from B: initial **16623** (headroom 309),
  picker 2195, apply **1498**/1500 (headroom 2, named),
  session **26545**/27282.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); clean restart, home **200**; DB backup
`jaam-fix11-e-backup.sql` **531,620 bytes, 65 CREATE TABLE**
verified before mutation; theme + core symlinks switched to
the clone; restart after the swap; home 200. Inherited
`_jaam_*` postmeta/usermeta (0/0) and transients (2) deleted,
13 inherited `wp_jaam_*` tables dropped, core re-activated
clean (7 tables). Fixture: seller `r11e_seller`
(`jaam_shop_manager`, `edit_products` + `edit_shop_orders` +
`jaam_edit_prices` true, `manage_options` false), admin,
priced products 1,000,000/500,000 (main / seller type-clear /
admin type-clear / nested / leak 1,000,000), 125 queue
products at 1,000,000, variable with 2 variations, one coupon,
category, tag, one processing order. REST auth: cookie +
`rest-nonce`. Every refusal verified zero-change by
before/after hashes (post row + all postmeta except edit
lock/last), not status alone; rate-limit transients cleared
before each refusal so every refusal audited.

| # | Probe (seller unless noted) | Result | Evidence |
|---|---|---|---|
| a1 | ability `product-update` price 10,000 | 403 `price_guard_rejected` | hash identical; audit +1 `rest_ability_write_forbidden`, `ability=woocommerce/product-update` |
| a2 | ability `product-create` similar name/SKU | 403 | nothing created (title search 0→0); audit +1 |
| a3 | ability `order-update-status` → refunded | 403 | order hash identical; audit +1 |
| a4 | ability `order-add-note` | 403 | order hash identical, no note; audit +1 |
| a5 | ability `product-delete` (DELETE) | 403 | hash identical; audit +1 |
| a6 | ability cased `WooCommerce/Product-Update`; `wp-abilities/V1/ABILITIES/…/RUN` | 403 ×2 | hash identical; audit +1 each (guard fires, not WP 404) |
| a7 | readonly abilities: `products-query` seller; `orders-query`/`order-notes-query` admin | 200 | seller orders/notes-query refused by Woo's own permission callback (`rest_ability_cannot_execute`, not the price guard) — seller role lacks that Woo cap; guard passes readonly through |
| a8 | admin ability `product-update` (name, same) | 200 | admin executes; price fields in ability schema are not seller-reachable |
| b1 | cased `wc/V1` PUT price; `wc/v1/PRODUCTS` PUT dates; `WC/V1/coupons` POST; `wc/v1/PRODUCTS/batch` | 403 ×4 audited | hashes identical; no coupon created |
| b2 | cased `wc/v3/ORDERS/batch` create `id:[9]`; `ORDERS/{id}` body `id:1` (same-status and refunded); `orders/{id}/REFUNDS` | 403 `forbidden` ×4 audited | order hash identical; audit `rest_create_with_id` / `rest_id_mismatch` / `refund_attempt_rejected` — byte-identical outcome to lowercase spellings probed alongside (casing parity) |
| b3 | cased crafted `PRODUCTS/batch` `date_on_sale_from_gmt:[]`; cased create-id `PRODUCTS` `id:[9]` | 403 ×2, not 500 | hash identical / nothing created; audit +1 each |
| b4 | lowercase `wc/v1` PUT spot; seller v1 GET; admin v1 PUT | 403; 200; 200 | reads/admin unaffected |
| c1 | `wc-analytics/products/batch` crafted `date_on_sale_from_gmt:[]`; batch create `id:[9]`; single create `id:[9]`; cased `PRODUCTS/BATCH` crafted | 403 ×4 audited, not 500 | hash identical / nothing created; audit field `update.date_on_sale_from_gmt`, `rest_create_with_id` |
| d1 | seller `wc/v1/products/categories/{id}` rename; `products/tags/{id}` rename | 200 / 200 | narrowed v1 siblings allowed per Woo caps; no `rest_v1_write_forbidden` audit |
| e1 | seller REST `type:variable` on priced+dated | 200 judged | audit +2 type-clear + dates; retained `_regular_price/_sale_price/_price` purged; GET price/regular empty, not purchasable |
| e2 | admin REST `type:variable` on priced+dated | 200 | retained price meta purged post-save, same as seller; GET empty, not purchasable |
| e3 | leak: batch `[{type:variable, sku:duplicate}, {regular_price:950000}]` on 1,000,000 simple | item 1 Woo `product_invalid_sku` error; item 2 judged 950,000 stands | meta `_regular_price=950000` not purged, type stays simple, audit truthful — stale purge never lands |
| f1 | nested: seller PUT `type:variable` + attributes + priced `variations[]` same request | 200 variable, variations **not created** by Woo REST update (`variations: []`) | parent price meta purged, GET price empty, not purchasable — A's `_price`-sync residue does **not** reproduce on this shape |
| f2 | nested at create: seller POST variable + parent price + priced variations | 403 `price_guard_rejected` | substitute/baseline judging refuses; nothing created |
| g1 | variation bulk regular 950,000 (<10%) with `jaam_price_change_reason[]=x` | 200, both variations 950,000 | audit ×2 `variation_bulk_variable_regular_price`, `reason_text: ""`, never `"Array"`, no PHP warning in log |
| h1 | 125-product bulk apply 1,050,000 + outofstock (5 slices), diverge all 1,100,000 + instock (admin), rollback 5 slices | sealed `rollback_blocked`, 125 conflicts | immediate tab-5: 100 lines + «۲۵ محصول دیگر» remainder + iterative fix-shown/retry/repeat wording, applied amount ۱٬۰۵۰٬۰۰۰ + SKU lines; persistent queue same iterative guidance + remainder, 1 blocked article |
| h2 | fix shown 100 to applied exact, retry slices | shown 100 restored to 1,000,000 + instock; re-blocked with remaining 25 | queue then shows Q101–Q125, no remainder line, no repeat wording |
| h3 | fix remaining 25 to applied exact, retry | sealed `rolled_back` | q1/q100/q101/q125 all 1,000,000 + instock exact |

Note on h1 mechanics: after the apply-result transient was
consumed, no rollback form is rendered for a merely-applied
batch; the rollback nonce was obtained from a small 2-product
blocked batch (created, blocked, fixed, sealed `rolled_back`)
and reused for the 125 batch — same seller, same nonce action.

After probes: DB restored from backup, theme symlink restored
to `jaamstore-theme`, core symlink removed, restart, home
**200**, **6 products**, only user `reza`, 13 inherited tables
back, marker removed.

## 4. Docs sync

- **GW14 0.50 spent/closed** — live (a1–a8, b1–b4, c1) proves
  seller Woo write abilities (product-update/create/delete,
  order-update-status, order-add-note, casing variants)
  refused zero-change and audited fail-closed, readonly/admin
  unaffected, and cased wc/v1, orders, crafted and create-id
  routes plus wc-analytics crafted/create-id refused
  zero-change and audited with lowercase parity. Ledger GW14
  row remaining 0; gate base 1.05 → **0.55** (GW2–GW5 0.45 +
  GW11 0.10), total load 7.80 → **7.30** (7.55 with
  conditional GW6 reserve), G2S−2 bucket 5.55 → 5.05, core
  owner load 1.00 → 0.50. Synced in ledger, G2 and
  BUILD-STATE (main paragraph + heartbeat).
- **GW11 0.10 stays open**: the price result and blocked
  queue still render only in the lazy tab-5 slot (fetched by
  AJAX in every probe above); no fix landed in r11 and no
  recorded acceptance exists.
- Ledger unchanged in count: **28 built / 33 partial / 1
  open (T58)**, remaining **6.75**, actuals 0/62; E promoted
  nothing, no promotion in rounds 6–11. Denominator current
  **83/90**. G2 still **red, unsigned**, accepted value zero.
  Next: confirmation audit r12; local commit only as an
  explicitly incomplete checkpoint with average above 9.5 AND
  no proven fixable defects (label: G2 red unsigned, accepted
  0%, ledger 28/33/1, remaining 6.75+0.55 gate work, GW11
  0.10 open, GW14 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), 271 plan docs / 279 grep docs, allowlist
**66** (unchanged; one first-run budget-pattern trip on the
new G2 evidence bullet was reworded out, numbers stay in this
report), ADR count 30, and stable on re-run.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap
source, GW11 lazy tab-5 limitation, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
