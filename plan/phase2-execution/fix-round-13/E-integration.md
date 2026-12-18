# Phase 2 micro-fix round 13 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-13/{synthesis,security,
wp-woo,pm}.md`, `fix-round-13/{A,C}.md`,
`fix-round-12/E-integration.md` (live protocol).

## 1. A×C seam verify + one live-found seam defect fixed

Code seam exact: form guard blanks posted
`_regular_price`/`_sale_price` beside the sale dates on an allowed
type-clear (`PricingHooks.php:1634`, same line, growth +49/50
unchanged); REST `clearTypeClearProps` clears price/date props only
for spellings Woo REST converts; dead `recent()`/`stuckBatches()`
absent from interface and both stores (grep: only the new absence
locks), `stuckBatchIds()` recovery path intact. C doc mirrors match
the r13 audit facts and GW16 pricing (gate 1.10 / load 7.85 open
until this live proof).

**Live-found seam defect (fixed by E, regression locked):**
priced-children parent whose `_price` was already synced from its
children (rows 900000/950000) beside retained
regular/sale/dates: the per-key purge compared the first `_price`
row to its snapshot, they matched, and `delete_post_meta` removed
all synced rows — parent not purchasable despite priced children
(form and REST; REST `set_price('')` in `clearTypeClearProps`
deleted the rows on save as well). Fix in `RestDispatchGuard`:
`pricedChildPrices()` / `syncedPriceStands()` — `_price` rows that
are all real priced-child prices stand per-key while
regular/sale/dates purge; a poisoned `_price` outside the child
set still purges; the REST price prop is kept only when it is a
real child price. Regression
`testSyncedChildPriceStandsPoisonPurges` in
`Phase2FixRound13ATest` (synced stands, poison purges, props both
ways); mutation (synced check disabled) red 1 failure,
hash-verified restore green. Live re-probe after restart: REST and
form both keep rows 900000/950000, regular/sale/dates purged,
parent purchasable.

## 2. Full suites (final tree, after seam fix)

- PHPUnit full (portable PHP 8.4.23): **OK (679 tests, 8662
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, all exit 0, 1 pre-existing PHPUnit
  deprecation on random. (A baseline 678/8642; E regression
  +1 test / +20 assertions.)
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.09%**, branches **79.25%**, gate green. PHP coverage
  CI-only (no xdebug/pcov locally, GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+49**, MetaCapGuard
  **+49** (headroom 1), Panel **+29** (baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged from
  r12; r13 core changes are not in the theme zip).
- `php -l`: 146 files (90 production + 56 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file.
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none stale),
home **200** preflight; DB backup `jaam-fix13-e-backup.sql`
**532,222 bytes, 65 CREATE TABLE** verified before mutation;
theme + core symlinks switched to the clone; restart; home 200.
Inherited `_jaam_*` postmeta/usermeta 0/0, transients cleaned,
13 inherited `wp_jaam_*` tables dropped, core re-activated clean
(7 tables). Fixture: seller `r13e_seller` (`jaam_shop_manager`,
`edit_products` + `edit_shop_orders` + `jaam_edit_prices`,
`manage_options` false), admin, priced+dated products
1,000,000/500,000 per probe (sale dates planted), priced-children
parents (variations/grouped children 900,000/950,000). REST auth
cookie + `rest-nonce` (admin-ajax). Before/after hashes (post +
postmeta except edit lock/last + type terms) and audit rows
checked per probe; rate-limit transients cleared before refusals.

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | Form combined `product-type=variable/VARIABLE/grouped/GROUPED/Variable` with `_regular_price=100000` and/or `_sale_price=50000` + changed sale dates, seller+admin (6 cases: regular-only/sale-only/both) | 200 judged clear | audit exact +2 each (`product_meta_type_clear` + `_dates`, new null/null, baseline 1,000,000); zero poisoned meta — regular/sale/`_price`/dates all absent, only sku + Woo defaults; parent not purchasable |
| 1b | Convert-back no price keys (seller variable/grouped, admin GROUPED) | nothing resurfaces | type simple, price meta absent/`_price=''`, not purchasable, zero new audit rows |
| 1c | Convert-back same poisoned 100000/50000 (seller VARIABLE; admin variable/Variable) | baseline lock engaged | seller rejected: `price_single_rejected` (surface `product_meta_create`, baseline 1,000,000), meta still empty, not purchasable; admin allowed and audited `price_single_changed` with baseline 1,000,000 — audit truthful both ways |
| 2a | REST type-clear + allowed-band price+dates: single PUT seller variable (950000/475000+dates), admin grouped (950000+dates); batch seller `VARIABLE`, admin `GROUPED` | 200 props cleared | audit clear-only +2 (`rest_type_clear` + `_dates`, new null/null, baseline 1,000,000); regular/sale/`_price`/dates absent, no residue, not purchasable. (Single PUT `VARIABLE`/`variable.` is Woo enum 400 — those spellings are batch-only, as in r12.) |
| 2b | REST batch `type=variable.` + allowed-band 950000 seller | over-judged audit-only | audit +2 `rest_type_clear*`; Woo falls back to simple, purge dropped by type proof, 950,000/500,000 + dates stand exactly as locked |
| 2c | Deep-cut backstop: batch `variable.` + 100000/50000 seller; single PUT `variable` + deep 100000/50000+dates seller | backstop intact; true clear clean | batch: meta reverted to 1,000,000/500,000/500,000 snapshot, one `rest_post_save` `price_single_rejected` row; true type-clear: props cleared, zero residue, clear audit only |
| 3a | Priced-children conversion: form variable (variations 900/950k attached) + poisoned prices/dates; REST variable + allowed price/dates; grouped form with `grouped_products[]` priced children | per-key purge exact | regular/sale/dates purged in all three; grouped Woo syncs `_price` rows 900000/950000 during save and they stand; variable conversion `_price` snapshot 500,000 (not a child price) purged, parent not purchasable until variation save syncs (normal Woo flow) |
| 3b | Already-synced priced-children parent (rows 900000/950000 + retained regular/sale/dates), REST and form type-clear | **defect found, fixed, re-probed** | before fix: synced rows purged, parent not purchasable; after fix + restart: rows stand, regular/sale/dates purged, parent purchasable, audit dates-clear row (row regular/sale props already null on a variable parent) |
| 4 | Dead `recent`/`stuckBatches` absence, queue/recovery spot-check | no runtime break | reflection: both absent on interface + wpdb store; `stuckBatchIds(now,10)` returns `[]` clean; seller+admin product list 200 |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 13 inherited tables back,
marker removed — all verified.

## 4. Docs sync

- **GW16 0.55 spent/closed** — live (1–4) proves the combined
  form type+price shape seller+admin judged/audited clear-to-null
  with zero poisoned meta and convert-back judged against the
  baseline lock (seller rejected, admin audited), REST residue
  cleared with clear-only audit, `variable.` over-judged
  audit-only with the deep-cut backstop reverting to snapshot,
  priced-children synced `_price` standing per-key (after the E
  seam fix), and dead `recent`/`stuckBatches` absence with the
  recovery path intact. Ledger GW16 row remaining 0; gate base
  1.10 → **0.55** (GW2–GW5 0.45 + GW11 0.10), total load
  7.85 → **7.30** (7.55 with conditional GW6 reserve), G2S−2
  bucket 5.60 → 5.05, owners core 1.00 → 0.50, delivery
  1.20 → 1.15. Synced in ledger, G2 and BUILD-STATE (main
  paragraph + heartbeat + session rows); package bytes 1244605
  in current mirrors.
- **GW11 0.10 stays open**: no fix in r13, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–13. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r14; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW16 spent by E live proof, T58 open, T56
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
