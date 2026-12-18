# Phase 2 micro-fix round 15 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-15/{synthesis,wp-woo,
security,merchant,architect,qa,pm}.md`, `fix-round-15/{A,C}.md`,
`fix-round-14/E-integration.md` (live protocol).

## 1. A×C seam verify

Code seam exact as A landed: exact `_price`+sale-date snapshot
revert (`priceSnapshot` + `RestDispatchGuard::revertPriceMeta`,
PricingHooks growth +48 → **+20**), all-stale grouped/variable
resync (no `hasCurrent` gate; non-empty validated rows always
resync exact), `syncLookup` delegating to Woo
`refresh_product_lookup_table()` with the lookup cache deleted
first (zero-sale onsale parity, replace creates a missing row),
empty-row/no-Woo hand-write fallback, revert-path lookup unit
lock. C doc mirrors match the r15 audit facts and GW18 pricing
(gate 1.15 / load 7.90 open until this live proof). **No seam
defect found live; no code changed by E.** (First live pass
asserted lookup decimals without Woo's `.0000` storage format —
harness shape only, corrected and re-probed clean below; every
meta/date/audit value was already exact on that pass.)

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (688 tests, 9167
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, all exit 0, 1 pre-existing PHPUnit
  deprecation on random. Exact A baseline, no delta.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%**, gate green. Disclosed
  variance: E's first coverage run read 94.09/79.25 and the
  immediate re-run 94.13/79.29, gate green both times — the
  mirror figure 94.13/79.29 is the QA-r15 double-run value and
  was reproduced here, but the measurement is not perfectly
  deterministic. PHP coverage CI-only (no xdebug/pcov locally,
  GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+20**, MetaCapGuard
  **+49** (headroom 1), Panel **+29** (baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 148 files (90 production + 58 tests/php) clean;
  `node --check`: 23 files (scripts + theme JS) clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1001 lines (uncapped;
  GW8 split still due).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none stale),
home **200** preflight; DB backup `jaam-fix15-e-backup.sql`
**532,823 bytes, 65 CREATE TABLE** verified before mutation;
theme + core symlinks switched to the clone; restart; home 200.
Inherited `_jaam_*` postmeta/usermeta 0/0, transients cleaned,
13 inherited `wp_jaam_*` tables dropped, core re-activated clean
(7 tables). Fixture: seller `r15e_seller` (`jaam_shop_manager`,
`edit_products` + `edit_shop_orders` + `jaam_edit_prices`,
`manage_options` false), admin, priced+dated products
1,000,000/500,000 per probe (future +30/+31d, expired −31/−30d,
in-window −1/+1d sale windows planted), grouped parents with
repriced children and stale/poison `_price` rows planted.
REST auth cookie + `rest-nonce` (admin-ajax GET); grouped routine
saves via the classic product edit form (edit 200, post 302,
both nonces present). Before/after hashes (type + regular/sale/
`_price` rows + sale dates + lookup), audit rows and lookup
min/max/onsale checked per probe; rate-limit transients cleared
before refusals. Final pass **20/20 checks PASS**.

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1a | Padded REST batch `" variable"` deep 100000/50000 + changed dates, seller, future-window sale | exact revert, sale not activated | regular/sale/`_price`/dates exact pre-save (hash unchanged), active `_price` 1000000, lookup 1000000/1000000 **onsale 0**, audit `rest_type_clear` + `rest_type_clear_dates` + one `rest_post_save` `price_single_rejected` |
| 1b | Same, seller, expired-window sale | exact revert | hash unchanged, active `_price` 1000000, lookup 1000000/1000000 **onsale 0**, same audit triple |
| 1c | Same, seller, in-window sale | exact revert, sale stands | hash unchanged, active `_price` 500000, lookup 500000/500000 onsale 1, same audit triple |
| 1d | Padded deep, admin, future + expired windows | stands audited clear-only | regular/sale 100000/50000 stand, active `_price` 100000 (outside window), dates unchanged exact, lookup 100000/100000 **onsale 0**, audit clear-only pair, no rejection |
| 2a | Single-child grouped, child repriced 900000→1000000, stale rows [900000,900000], routine form save seller+admin | resync exact, zero audit | rows [1000000,1000000], lookup 1000000/1000000 onsale 0, audit rows 0 both actors |
| 2b | All-children grouped, children repriced 900/950k→1000000/1100000, stale rows, routine form save seller+admin | resync exact, zero audit | rows [1000000,1100000], lookup exact, audit rows 0 both actors |
| 3 | Zero-sale product (regular 1000000, sale 0, in-window), padded deep seller | exact revert, Woo onsale parity | `_price` '0' exact, lookup 0/0 **onsale 0**, audit triple with one rejection |
| 4 | Missing lookup row (deleted before probe), padded deep seller, in-window sale | row recreated by delegate | lookup absent → 500000/500000 onsale 1, meta exact revert, audit triple |
| 5 | Poison rows [100000,100000] beside legit grouped children 900/950k, routine form save seller+admin | resync exact, poison never stands | rows [900000,950000], lookup 900000/950000 onsale 0, audit rows 0 both actors |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 13 inherited tables back,
marker removed — all verified.

## 4. Docs sync

- **GW18 0.60 spent/closed** — live (1–5) proves the sale-window
  exact revert seller+admin (future and expired scheduled sales
  never activate early, in-window sale stands, dates and lookup
  exact, onsale 0 outside the window), single-child and
  all-children grouped reprice routine-save resync with exact
  lookup and zero audit, zero-sale lookup onsale 0, missing
  lookup row recreated, and poison rows resynced exact beside
  legit children. Ledger GW18 row remaining 0; gate base
  1.15 → **0.55** (GW2–GW5 0.45 + GW11 0.10), total load
  7.90 → **7.30** (7.55 with conditional GW6 reserve),
  G2S−2 bucket 5.65 → 5.05, owners core 1.00 → 0.50,
  QA 3.50 → 3.45, delivery 1.20 → 1.15. Synced in ledger, G2 and
  BUILD-STATE (main paragraph + heartbeat + session rows through
  audit/fix r15, calibration head at this report, explicitly not
  a work duration); package bytes 1244605, session 26545, graph
  16623, apply 1498, coverage 94.13/79.29 in current mirrors.
- **GW11 0.10 stays open**: no fix in r15, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–15. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r16; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW18 spent by E live proof, T58 open, T56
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
1001-line split/cap debt), merchant data, push/CI, PHP coverage
measurement, Playwright execution, actuals. A parent already
purged by the r14 all-stale bug with no retained meta is still
not healed by a routine save alone (A residual, for audit r16).
No gate pass claimed.
