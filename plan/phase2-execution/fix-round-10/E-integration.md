# Phase 2 micro-fix round 10 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-10/synthesis.md`,
`fix-round-10/{A,B,C}.md`.

## 1. A×B seam verify + E fix

Applied stock/amounts contract verified in code and live:
core queue rows (`BulkPriceBatch.php:1332`) and immediate
rollback conflicts (`conflictRow`, :992) both carry
`sku/new_regular/new_sale/new_stock_status` (+ expected
stock); theme `PriceEditor::conflictLinesHtml` consumes
exactly those keys first (aliases are only defensive),
renders name + SKU in `<bdi dir="ltr">`, applied regular/
sale in Persian digits, applied stock in Persian, in both
the immediate blocked result and the persistent queue.
Queue bound `BLOCKED_QUEUE_CAP=5` / `CONFLICT_LINE_CAP=100`
with announced remainder; deadline labelled Gregorian
date + time + site timezone. Live proof in §3 (queue
applied price+stock line, exact-fix retry, >5 cap).

One live-found seam defect fixed by E, with regression:
**type-clear retained price meta.** Seller REST
`type:variable` on a priced+dated simple product was
judged/audited (`rest_type_clear` + `rest_type_clear_dates`,
baseline seeded, reprice refused), and Woo cleared the
sale bounds — but retained `_regular_price=1000000`,
`_sale_price=500000`, `_price=1000000`, so REST GET still
showed `price=1000000`, purchasable, on the cleared
parent (A's probe expectation was prices/dates/`_price`
actually cleared). Changing back to simple was caught by
the existing post-save review (`rest_post_save`,
`new_sale_deep_discount`, meta reverted), so no deep sale
ever went live, but the retained meta contradicted the
audited clear. Fix: `RestDispatchGuard::queueTypeClear/
applyTypeClear` — queued on the allowed seller type-clear
(REST `guardProductRest` + form `guardSinglePrice`),
applied in the post-save record hook
(`recordSinglePrice`, reached from both surfaces), purging
`_regular_price/_sale_price/_price/_sale_price_dates_*`
and product transients. Admin type changes untouched.
Regression `tests/php/Phase2FixRound10ETest.php` (1 test,
8 assertions: unqueued no-op, queued purge, SKU kept,
idempotent). Live re-probe: fresh priced+dated product →
`type:variable` 200, audit +2, all price meta gone, GET
`price='' regular_price='' date_on_sale_from=null`,
reprice 100,000 refused 403 zero-change.
Growth: PricingHooks +41 → **+48**/50 (E wiring +7 lines,
no baseline reset).

Genuine-exemption probe note: first-pricing the fixture
`R10-GEN` was refused by the substitute guard (SKU-prefix
similar to `R10-TYPE`, baseline 1,000,000) — intended
substitute protection, not an exemption failure. A
dissimilar genuine product (`ZZQX Widget`) first-priced
at 100,000: 200, audit +0, as A claimed.

## 2. Full suites

- PHPUnit full (portable PHP 8.4.23): **OK (645 tests,
  7278 assertions)** default order, random seeds 42, 123,
  999, 7, 1, 13, 31337, 8, 12345, **2024, 555, 99, 2025**
  (the audit-r10 isolation seeds) and `--order-by=reverse`,
  all exit 0 (1 pre-existing PHPUnit deprecation notice on
  random order). Pre-E-fix tree was 644/7270; E test +1/+8.
- Vitest full: **523/523 tests, 30/30 files** (after E
  denominator recount). JS coverage gate green: lines
  **94.09%**, branches **79.25%**. PHP coverage: no
  xdebug/pcov locally — CI-only, zero measured (GW2).
- `check:css-bundles` 18 files no drift; `check:font`
  58976 bytes; `check:growth-cap` green (PricingHooks
  **+48**, MetaCapGuard +48, Panel +29 against baseline
  1790/2252/2967, cap +50, no reset); `check:version`
  1.0.0+94adc760; `check:woo-versions` green.
- Package: **132 entries, 34 derivatives, 41 required**,
  0 leaks, 1,243,080 bytes, sha256 `2b51f610…` (theme-only
  package; core E fix does not move it).
- `php -l`: 141 files (90 production + 51 tests/php)
  clean; `node --check`: 23 files (assets/js + scripts)
  clean.
- Playwright `--list` only: gate 65 tests/4 files, visual
  matrix 23 tests (not executed by E).
- Denominator machine recount: 90 production PHP files,
  83 in denominator, 7 named shells — **83/90** (A's new
  `Pricing/RestDispatchGuard.php`). Updated
  `phpunit.xml.dist` comment and the JS denominator lock
  (was red 89→90); current docs synced to 83/90
  (historical round bullets keep their own numbers).
- Graph unchanged from B: initial **16623** (headroom
  309), picker 2195, apply **1498**/1500 (headroom 2,
  named), session **26545**/27282.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); clean start, home **200**; DB backup
`jaam-fix10-e-backup.sql` **531,620 bytes, 65 CREATE
TABLE** verified before mutation; theme + core symlinks
switched to the clone; restart after the swap; home 200.
Inherited `_jaam_*` postmeta/usermeta (0/0) and transients
(2) deleted, 13 inherited `wp_jaam_*` tables dropped, core
re-activated clean (7 tables). Fixture: seller
`r10e_seller` (`jaam_shop_manager`, `edit_products` +
`edit_shop_orders` + `jaam_edit_prices` true,
`manage_options` false), admin, priced products
1,000,000/500,000 (v1 / clear / type+dated / variable with
2 variations), genuine unpriced, 20 queue products at
1,000,000, one coupon. REST auth: cookie + `rest-nonce`
(from the panel page). Every refusal verified zero-change
by before/after hashes (post row + all postmeta except
edit lock/last), not status alone; rate-limit transients
cleared before each refusal so every refusal audited.

| # | Probe (seller unless noted) | Result | Evidence |
|---|---|---|---|
| a1 | wc/v1 PUT product price | 403 `price_guard_rejected` | hash identical; audit +1 `rest_v1_write_forbidden`/`wc_v1_products_write_forbidden` |
| a2 | wc/v1 PUT sale dates only | 403 | hash identical; audit +1 |
| a3 | wc/v1 POST create priced | 403 | no product created (title search 0); audit +1 |
| a4 | wc/v1 POST products batch update | 403 | hash identical; audit +1 |
| a5 | wc/v1 PUT nested `variations[]` | 403 | variation hash identical; audit +1 |
| a6 | wc/v1 coupon POST / PUT / batch | 403 ×3 | coupon hash identical; audit +1 each, `wc_v1_coupons_write_forbidden`; no coupon created |
| a7 | wc/v1 DELETE product | 403 | hash identical; audit +1 |
| a8 | wc/v1 GET + wc/v3 GET read | 200 / 200 | price 1000000 read normally |
| a9 | admin wc/v1 PUT | 200 | admin unaffected |
| b1 | Clear both prices, request 1 (v3 PUT `''`/`''`) | 200 | meta prices empty; audit `price_single_changed` baseline 1000000/500000; history seed 1000000/500000 + null row |
| b2 | Reprice 100,000/90,000, request 2 | 403 zero-change | hash identical; audit `baseline_regular=1000000`, `change_over_20_percent` + `cumulative_drop_over_20_percent` |
| b3 | Reprice 950,000 | 200 | regular 950000 stored |
| b4 | Genuine dissimilar first price 100,000 | 200 | audit +0 (exempt, unaudited) |
| c1 | `type:variable` on priced+dated (no price keys) | 200, judged | audit +2 `rest_type_clear` + `rest_type_clear_dates` (bounds 1799569800/1800433800 → null); after E fix all price meta purged, GET price/regular empty |
| c2 | Reprice type-cleared id 100,000 | 403 zero-change | hash identical; baseline 1000000 in audit |
| c3 | Back to `type:simple` (pre-fix retained meta) | 200 but post-save review reverted | audit `rest_post_save` `new_sale_deep_discount`; meta cleared, no deep sale live |
| d1 | Crafted products batch `date_on_sale_from_gmt:[]` | 403, not 500 | hash identical; audit field `update.date_on_sale_from_gmt` |
| d2 | Crafted batch create `regular_price:{}` | 403 | nothing created; field `create.regular_price` |
| d3 | Crafted variations batch `sale_price:[]` | 403 `price_guard_rejected` (guard before Woo cap block) | variation hash identical; field `update.sale_price` |
| d4 | Crafted coupons batch `amount:{}` / `date_expires:[]` | 403 ×2 | coupon hash identical; fields exact |
| d5 | Crafted nested `variations[].sale_price:[]` | 403 | hash identical; field `update.variations.sale_price` |
| d6 | Crafted top-level `regular_price:[]` + create | 403 | nothing created; field `create.regular_price` |
| d7 | Crafted bool `regular_price:true` | 403 | hash identical; field `update.regular_price` |
| e1 | Bulk apply 1,050,000 + outofstock (2 rows), diverge 1 (1,100,000 + instock, admin), rollback | blocked, 1 restored + 1 conflict | immediate tab-5 line: name + SKU `R10-Q1` + applied ۱٬۰۵۰٬۰۰۰ تومان + applied stock ناموجود; deadline «از ۲۰۲۶-۱۲-۱۸ میلادی، ساعت ۰۱:۴۰ (منطقه زمانی Asia/Tehran) مسدود شده است» |
| e2 | Result transient consumed (next-day), fresh tab 5 | queue rediscovery | same applied amount/stock/SKU line, retry + abandon forms |
| e3 | Fix diverged row to applied exact (1,050,000 + outofstock), retry from queue | success | both rows back to 1,000,000 + instock exact |
| e4 | Seed 6 blocked batches | cap announced | 5 `<article class="jaam-blocked-batch">` + 5 abandon forms; «فقط ۵ دسته اول از ۶ دسته نشان داده شده و ۱ دسته دیگر در صف هست» |
| e5 | Resolve oldest shown (fix + retry) | next revealed | 5 shown, announcement gone |
| e6 | Abandon with array reason, then scalar reason | array refused (still 5 blocked); scalar abandons once | audit `price_batch_rollback_abandoned` with truthful reason + conflict ids; queue 5 → 4 |

Batch table at end: `rolled_back` 2, `rollback_blocked`
4, `rollback_abandoned` 1. After probes: DB restored from
backup, theme symlink restored to `jaamstore-theme`, core
symlink removed, restart, home **200**, **6 products**,
only user `reza`, 13 inherited tables back, marker
removed.

## 4. Docs sync

- **GW13 0.50 spent/closed** — live (a1–a9, b1–b4, c1–c2)
  proves seller wc/v1 product/coupon writes (PUT, sale
  dates, create, batch, nested variations, coupon
  create/update/batch, delete) refused zero-change and
  audited, reads and admin unaffected, clear→reprice
  across two requests judged against the own baseline
  (100,000/90,000 refused, 950,000 allowed), type-change
  clearing judged/audited with retained meta purged, and
  the genuine no-history exemption. Ledger GW13 row
  remaining 0; gate base 1.05 → **0.55** (GW2–GW5 0.45 +
  GW11 0.10), total load 7.80 → **7.30** (7.55 with
  conditional GW6 reserve), G2S−2 bucket 5.55 → 5.05,
  core owner load 1.00 → 0.50. Synced in ledger, G2
  (header, buffer/tasks lines, item 12, phase-3 entry,
  new r10 evidence bullet) and BUILD-STATE (main
  paragraph + heartbeat).
- **GW11 0.10 stays open**: the price result and blocked
  queue still render only in the lazy tab-5 slot (fetched
  by AJAX in every probe above); no fix landed in r10 and
  no recorded acceptance exists.
- Ledger unchanged in count: **28 built / 33 partial / 1
  open (T58)**, remaining **6.75**, actuals 0/62; E
  promoted nothing, no promotion in rounds 6–10.
  Denominator current **83/90** in ledger/G2/BUILD-STATE
  current lines. G2 still **red, unsigned**, accepted
  value zero. Next: confirmation audit r11; local commit
  only as an explicitly incomplete checkpoint with average
  above 9.5 AND no proven fixable defects (label: G2 red
  unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate work, GW11 0.10 open, GW13 spent by E
  live proof, T58 open, T56 undecided, GW8 1.10 before
  phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the
final run, green (0 failures, 1 warning — visual manifest
absent, owner JS-P0-T05), 258 plan docs / 266 grep docs,
allowlist **66** (unchanged; no r10 line tripped a
pattern), ADR count 30, and stable on re-run.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap
source, GW11 lazy tab-5 limitation, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
