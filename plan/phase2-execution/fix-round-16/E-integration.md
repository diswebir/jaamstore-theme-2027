# Phase 2 micro-fix round 16 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-16/{synthesis,security,
merchant,qa,pm}.md`, `fix-round-16/{A,C}.md`,
`fix-round-15/E-integration.md` (live protocol).

## 1. A×C seam verify

Code seam exact as A landed: padded dates-only REST sale activation
re-judged on the post-save date diff
(`RestDispatchGuard::reviewPostSaveRest`, exact revert incl. both
date strings + lookup, one `rest_post_save` rejection), empty-row
grouped/variable heal queue (form + REST routine saves, validated
rows + lookup, empty validated stays empty, zero audit), exact
non-canonical sale-date string restore lock. C doc mirrors match the
r16 audit facts (avg 9.71, 5 YES / 3 NO, seller NO dates-only),
coverage range 94.09-94.13 / 79.25-79.29, and GW19 pricing
(gate 1.15 / load 7.90 open until this live proof). **No seam defect
found live; no code changed by E.** Harness shapes corrected during
live passes, disclosed: padded types go through the REST **batch**
endpoint (single PUT 400s on the type enum before the guard, as in
r14/r15 E); the null-clear shape is empty-string GMT bounds (JSON
null is `isset`-ignored by Woo and clears nothing — hash unchanged,
no activation); REST heal is proven after a form purge (routine
REST title-only does not purge non-empty draft rows; the heal queue
is the empty-row path A built); the empty-validated grouped parent
carries a dissimilar title so the substitute-product guard does not
add its own `product_meta_create` audit to the heal measurement.

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (694 tests, 9331
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, all exit 0, 1 pre-existing PHPUnit
  deprecation on random. Exact A baseline, no delta.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%** this run, gate green — the
  ceiling of the mirrored range **94.09-94.13 / 79.25-79.29**
  (QA r16 five runs; one timing line in `admin-metabox.js`).
  PHP coverage CI-only (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+18**, MetaCapGuard
  **+49** (headroom 1), Panel **+29** (baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 149 files (90 production + 59 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1222 lines (uncapped;
  GW8 split debt deepened by displacement, flagged by A).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none stale),
home **200** preflight; DB backup `jaam-fix16-e-backup.sql`
**533,424 bytes, 65 CREATE TABLE** verified before mutation;
theme + core symlinks switched to the clone; restart; home 200.
Inherited `_jaam_*` postmeta/usermeta 0/0, transients cleaned,
13 inherited `wp_jaam_*` tables dropped, core re-activated clean
(7 tables). Fixture: seller `r16e_seller` (`jaam_shop_manager`,
`edit_products` + `edit_shop_orders` + `jaam_edit_prices`,
`manage_options` false), admin, priced+dated products
1,000,000/500,000 per probe (future +30/+31d, expired −31/−30d
sale windows planted), grouped/variable parents with draft,
published and private children. REST auth cookie + `rest-nonce`
(admin-ajax GET); padded shapes via REST batch update; routine
saves via the classic product edit form (edit 200, post 302, full
form fields as a browser submits them). Before/after hashes (type +
regular/sale/`_price` rows + sale dates + lookup), audit rows and
lookup min/max/onsale checked per probe; rate-limit transients
cleared before refusals. Final pass **32/32 checks PASS**
(including protocol/setup checks).

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1a | Padded batch dates-only future→past `" variable"`, seller | exact revert, sale not activated | hash unchanged, active `_price` 1000000, lookup 1000000/1000000 **onsale 0**, audit `rest_type_clear` + `rest_type_clear_dates` + one `rest_post_save` rejection `sale_date_effective_price_cut` |
| 1b | Padded batch dates-only expired→extend `"variable."`, seller | exact revert | hash unchanged, lookup 1000000/1000000 **onsale 0**, same audit triple |
| 1c | Padded batch empty-clear `" grouped"` (empty-string GMT bounds), seller | exact revert, window kept | hash unchanged, dates exact, lookup **onsale 0**, same audit triple |
| 1d | Padded batch allowed-regular 950000 + dates activate, seller | exact revert incl. regular | hash unchanged (regular back to 1000000), lookup **onsale 0**, same audit triple |
| 1e | Same four shapes, admin | stands audited clear-only | sale active `_price` 500000, lookup 500000/500000 onsale 1, no rejection; allowed-regular stands at 950000; empty-clear deletes both date meta |
| 2a | No-type GMT future→past, seller | refused pre-insert | HTTP 403 `price_guard_rejected`, hash unchanged, audit `rest_sale_dates` `sale_date_effective_price_cut` |
| 2b | Asia/Tehran local-bound future→past, seller | refused pre-insert | HTTP 403, hash unchanged, same audit |
| 3a | Draft-only grouped (child 900000), routine form save, seller+admin | truthful purge | rows [900000,900000] → empty, lookup null/null onsale 0, zero audit |
| 3b | Publish child, routine form save, seller+admin | heal exact | rows [900000,900000], lookup 900000/900000 onsale 0, zero audit |
| 3c | Draft children 900/950k form purge → publish → routine REST title-only, seller+admin | heal exact | rows [900000,950000], lookup 900000/950000 onsale 0, zero audit |
| 4 | Variable empty rows, published variations 900/950k, routine form, seller+admin | heal exact | rows [900000,950000], lookup exact, zero audit |
| 5a | Empty-validated grouped draft-only, routine form, seller | stays empty | no `_price` rows, lookup null/null onsale 0, zero audit, no invented price |
| 5b | Empty-validated variable private-only, routine REST, admin | stays empty | no rows, lookup null, zero audit |
| 6 | Conversion poison: grouped retained 1000000/500000 + future dates + poison row [50000], legit children 900/950k, routine form, seller+admin | resync unchanged | rows [900000,950000], retained regular/sale purged, lookup 900000/950000 onsale 0, type-clear audit pair |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 13 inherited tables back
(65 tables), marker removed — all verified.

## 4. Docs sync

- **GW19 0.60 spent/closed** — live (1–6) proves the padded
  dates-only exact revert seller+admin (future, expired,
  empty-clear and allowed-regular shapes; lookup onsale 0; one
  rejection; admin stands), no-type and Tehran controls refused
  pre-insert, draft grouped purge → publish → routine form and
  REST heal seller+admin with exact rows/lookup and zero audit,
  variable empty heal, empty-validated stays empty, and conversion
  poison resync unchanged. Ledger GW19 row remaining 0; gate base
  1.15 → **0.55** (GW2–GW5 0.45 + GW11 0.10), total load
  7.90 → **7.30** (7.55 with conditional GW6 reserve),
  G2S−2 bucket 5.65 → 5.05, owners core 1.00 → 0.50,
  QA 3.50 → 3.45, delivery 1.20 → 1.15, QA bottleneck
  3.10/0.90 → 3.05/0.95 (GW6 full 3.30, second red 3.55).
  Synced in ledger, G2 and BUILD-STATE (main paragraph + heartbeat
  + session rows through audit/fix r16, calibration head at this
  report, explicitly not a work duration); package bytes 1244605,
  session 26545, graph 16623, apply 1498, coverage range
  94.09-94.13/79.25-79.29 in current mirrors.
- **GW11 0.10 stays open**: no fix in r16, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–16. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r17; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW19 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), docs/allowlist/tree hash as reported in the
stored output, stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8 split (incl. RestDispatchGuard
1222-line split/cap debt), merchant data, push/CI, PHP coverage
measurement, Playwright execution, actuals. No gate pass claimed.
