# Phase 2 micro-fix round 12 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-12/synthesis.md`,
`fix-round-12/{A,B,C}.md`, `fix-round-11/E-integration.md`.

## 1. A×B×C seam verify + one live-found seam defect fixed

Code seam exact, no mismatch: core `blockedQueueView` always
supplies per batch `conflict_count`/`conflicts_truncated` and per
shown conflict `id/title/sku/new_regular/new_sale/new_stock_status`
(title/sku keys always present, empty when deleted/no SKU, from
aggregate counts + `titlesByIds`); alias-free theme `PriceEditor`
(1891 lines, −76) consumes exactly those keys. Mixed-queue
classification is exact against A counts: truncated iff
`conflict_count` > shown (or `conflicts_truncated`), complete iff
count > 0 at/under cap; intro clauses scope iterative wording to
truncated batches only (live §3, mixed 125+3 queue).

**Live-found seam defect (fixed by E, regression locked):** form
type-clear (`product-type=VARIABLE`/`variable.`/`GROUPED.`, seller
and admin) judged/audited and purged regular/sale/`_price`, parent
not purchasable — but sale dates survived. Woo re-writes the posted
`_sale_price_dates_from/to` re-parsed (midday epochs became
day-boundary epochs) during the conversion save, so the per-key
snapshot compare in `applyTypeClear` correctly kept the changed
keys; the audit nevertheless recorded the dates as cleared. A's
unit stub assumed Woo clears bounds on conversion; live Woo does
not when the classic form posts them. Fix in
`PricingHooks::guardSinglePrice`: on an allowed type-clear, blank
the posted sale dates before Woo writes (2 lines; PricingHooks
growth +47 → **+49/50**, headroom 1, same as MetaCapGuard).
Regression assertions added to `Phase2FixRound12ATest` form cases
(posted dates blanked on type-clear, 5 cases). Live re-probe after
web restart: seller `VARIABLE` and admin `variable.` form saves
purge price **and** dates, audit +2 each, not purchasable.

Variation conflict title eyeball (live): `titlesByIds` stored
`post_title` equals `get_name()` for the probed variations
(e.g. `R12 CLASSIC` = `R12 CLASSIC`); guidance text unchanged.

## 2. Full suites (final tree, after seam fix)

- PHPUnit full (portable PHP 8.4.23): **OK (674 tests, 8205
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337 (also 7/123/999 green pre-fix at
  8195), all exit 0, 1 pre-existing PHPUnit deprecation on random.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%**, gate green. PHP coverage
  CI-only (no xdebug/pcov locally, GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+49**, MetaCapGuard
  **+49** (headroom 1), Panel **+29** (baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (moved from
  r11's 1,245,358 by B's PriceEditor −76 lines; historical r11
  mirrors keep their own number, current mirrors carry 1244605).
- `php -l`: 145 files (90 production + 55 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src 54 + inc 20 + template-parts 9
  = 83 of 90 production PHP, 7 named shells — **83/90** unchanged,
  no new production file.
- Graph exact locks green: initial **16623** (headroom 309),
  apply **1498/1500** (headroom 2), picker 2195, session
  **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none stale),
home **200** preflight; DB backup `jaam-fix12-e-backup.sql`
**532,149 bytes, 65 CREATE TABLE** verified before mutation;
theme + core symlinks switched to the clone; restart; home 200.
Inherited `_jaam_*` postmeta/usermeta 0/0, transients 2 deleted,
13 inherited `wp_jaam_*` tables dropped, core re-activated clean
(7 tables). Fixture: seller `r12e_seller` (`jaam_shop_manager`,
`edit_products` + `edit_shop_orders` + `jaam_edit_prices`,
`manage_options` false), admin, priced+dated products
1,000,000/500,000 per probe, classic-conversion products with
priced variations, 125+3 queue products at 1,000,000, one
processing order. REST auth cookie + `rest-nonce`. Before/after
hashes (post row + postmeta except edit lock/last) and audit rows
checked per probe; rate-limit transients cleared before refusals.

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1a | REST batch `type=VARIABLE` seller; admin; `type=GROUPED` seller (priced+dated) | 200 judged | audit +2 each (`rest_type_clear` + `rest_type_clear_dates`); retained regular/sale/`_price`/dates purged; GET price/regular empty, not purchasable, type variable/grouped |
| 1b | REST batch `type=variable.` seller | 200 over-judged | audit +2 `rest_type_clear*`; Woo falls back to simple, purge dropped by type proof, price 1,000,000/500,000 + dates stand exactly as A locked |
| 1c | Form `product-type=VARIABLE` seller+admin, `variable.` seller+admin, `GROUPED.` seller | 302 judged | audit +2 each (`product_meta_type_clear` + dates); regular/sale/`_price` purged, not purchasable; **sale dates initially survived** (seam defect §1) — after fix, re-probe seller `VARIABLE` + admin `variable.` purge dates too |
| 2a | Classic conversion `VARIABLE` with priced variations posted in same save (simple 1,000,000/500,000 + dates, variations 900,000/950,000) | 302 variable | audit +2; regular/sale/dates purged per-key; parent `_price` also purged/empty, not purchasable — Woo `_price` sync during the conversion save did **not** reproduce live in this shape (unit per-key lock covers the sync shape; already-variable parent with synced `_price` rows 900,000/950,000 kept them while dates purged) |
| 2b | Failed-save leak: batch `[{type:VARIABLE, sku:duplicate}, {regular_price:950000}]` | item 1 Woo `product_invalid_sku`; item 2 judged | 950,000 stands unpurged, type simple, SKU unchanged |
| 3 | Mixed blocked queue: 125-conflict batch + 3-conflict batch (apply 1,050,000/outofstock, diverge 1,100,000/instock, rollback both) | both `rollback_blocked`, 2 articles | intro scopes «ردیف‌های بعدی همان دسته…تکرار کنید» to truncated batch and states the rest «ردیف پنهانی ندارند»; big article ۱۲۵ conflicts, 100 lines, «۲۵ محصول دیگر», title/SKU/applied ۱٬۰۵۰٬۰۰۰ exact; small article ۳ conflicts, 3 lines, no iterative/remainder wording; small fixed to applied → seals `rolled_back`, no new rows, restored 1,000,000/instock exact; big fix shown 100 → Q101–Q125 surface, no remainder; fix 25 → seals `rolled_back`, q1/q100/q101/q125 restored exact |
| 4 | Seller refund REST `POST orders/{id}/refunds`; unrelated routes | 403 `forbidden` | order hash identical, audit +1 `refund_attempt_rejected`; seller product GET 200, anon store GET 200, admin order/product GET 200, admin product PUT 200, seller clean order PUT same-status 200 (seller orders-list GET 403 `woocommerce_rest_cannot_view` is Woo's own cap, as in r11) |

Note on queue mechanics: after both applies the result transient
held only the small batch and was consumed, so no rollback form
rendered for either applied batch; a tiny 2-product blocked batch
supplied the rollback nonce (same seller/action, r11 pattern),
was sealed `rolled_back` before the mixed-queue capture, leaving
exactly the 125+3 articles.

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 13 inherited tables back,
marker removed — all verified.

## 4. Docs sync

- **GW15 0.80 spent/closed** — live (1a–1c, 2a–2b, 3, 4) proves
  cased/punctuated type values in REST batch and form, seller and
  admin, are judged/audited with retained price meta and sale
  dates purged and parent not purchasable (REST `variable.`
  over-judged, purge dropped, as locked), classic per-key purge,
  failed-save 950,000 stands, mixed-queue aggregate counts/titles/
  SKU/applied amounts and scoped guidance exact with both batches
  sealing `rolled_back` restored exact, and seller refund refusal
  preserved with unrelated REST/admin unaffected. Ledger GW15 row
  remaining 0; gate base 1.35 → **0.55** (GW2–GW5 0.45 + GW11
  0.10), total load 8.10 → **7.30** (7.55 with conditional GW6
  reserve), G2S−2 bucket 5.85 → 5.05, owners theme 2.00 → 1.75,
  core 1.00 → 0.50, delivery 1.20 → 1.15. Synced in ledger, G2
  and BUILD-STATE (main paragraph + heartbeat); package bytes
  1244605 in current mirrors.
- **GW11 0.10 stays open**: price result and blocked queue still
  render only in the lazy tab-5 slot (AJAX-fetched in every probe
  above); no fix in r12, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–12. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r13; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW15 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), docs/allowlist/tree hash as reported in the
stored output, stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8 split, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
