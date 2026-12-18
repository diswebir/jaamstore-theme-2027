# Phase 2 micro-fix round 8 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-8/synthesis.md`,
`fix-round-8/{A,B,C}.md`.

## 1. A×B contract verify

No mismatch; no production code changed by E.

- Partial completion: core seals `rollback_blocked`, conflict
  rows reset to `applied` (retryable), result `ok=false`,
  `error=rollback_conflicts`, `complete=true`, restored rows
  preserved, `progress.remaining=0`; all-conflict keeps
  `error=all_conflicts`. Theme renders both in Persian with
  counts, bounded conflict product names (ids from core, titles
  from one bounded `rowsByIds` lookup in `render()`, product
  number fallback), fix-before-first-retry-slice guidance and
  the retry form. Raw codes never render.
- Retry form posts `action=jaam_price_rollback` + `batch_id` +
  `_wpnonce` — exactly `PricingHooks::handle_rollback`, which
  accepts `rollback_blocked` (manual retry, window-exempt) and
  `rolling_back` (resume).
- Audit-failed blocked seal: core returns `ok=false`,
  `error=audit_failed`, `complete=false`,
  `progress.remaining=0`, batch stays `rolling_back`
  lease-expired with conflict rows already retryable. Theme
  treats `audit_failed` + `remaining=0` + conflicts as the
  blocked surface (names + fix-first guidance + retry form),
  so nothing seals unaudited and nothing strands. The
  error sentence says press continue; the hint orders the
  price fix before that press. Coherent.

## 2. Full suites

One honest red first: PHPUnit random seed 123 failed 2 tests —
order-dependent test-isolation leaks, not production defects.
`Phase2FixRound3ATest` did not clear the audit rate-limit
transients (a prior test's coalescing key suppressed its audit
row) and `Phase2FixRound3BTest` did not lock the `jaam_a_caps`
global (a leaked `manage_options` made the readonly repeater
render editable). E fixed both isolations (fresh transient
window in setUp; all three cap globals locked in
setUp/tearDown and in the readonly test). No assertion weakened.

- PHPUnit full (portable PHP 8.4.23): **OK (598 tests, 6772
  assertions)** default order and random seeds 42, 7, 123,
  999, 2024, 555 (1 pre-existing PHPUnit deprecation notice).
- Vitest full: **520/520 tests, 28/28 files**.
- JS coverage gate green: lines **94.13%**, branches
  **79.29%**. PHP coverage: no xdebug/pcov locally — CI-only,
  zero measured, as recorded (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976
  bytes; `check:growth-cap` green (PricingHooks +46,
  MetaCapGuard +48, Panel +29 against baseline
  1790/2252/2967); `check:version` 1.0.0+94adc760 matches;
  `check:woo-versions` green.
- Package: **132 entries, 34 derivatives, 41 required**,
  0 leaks, 1,236,872 bytes.
- `php -l`: 133 files (wp-content + tests/php; +2 new r8 test
  files) clean; `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual
  matrix 23 tests (not executed by E).
- Denominator recount: 88 production PHP files under
  `wp-content/`, no new production file in r8, denominator
  stays **81/88** everywhere. Graph unchanged from B:
  initial **16623** (headroom 309), picker 2195, apply
  1498/1500, session **26545**/27282; README §7 session row
  refreshed to the r8 measurement (chunks
  3447/2195/2553/1498/229, 737 under).

## 3. Live WP — strict protocol + crafted-shape probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); DB backup `jaam-fix8-e-backup.sql` **530,309 bytes,
65 CREATE TABLE** verified before mutation; theme + core
symlinks switched to the clone; restart after the swap; home
**200** preflight. Inherited `_jaam_*` postmeta/usermeta and
transients deleted, 13 inherited `wp_jaam_*` tables dropped,
core re-activated clean (7 tables). Fixture: seller
`r8e_seller` (`jaam_shop_manager`, `edit_shop_orders` and
`edit_products` and `jaam_edit_prices` true,
`jaam_refund_orders` and `manage_options` false), admin,
customer, variable product with two 1,000,000 variations on a
500,000 scheduled sale (2027-01-10 12:00 → 2027-01-20
23:59:59 Asia/Tehran), downloadable product with a paid-order
permission, main product ×2 in a paid/completed order (total
10,000,000, seller-note meta row) and ×1 in an unpaid order,
30 + 10 + 5 batch products at 1,000,000. Every refusal
verified zero-change by before/after hashes (price/date/stock
meta, order row, items, itemmeta, order meta, notes,
permissions), not status alone. Rate-limit transients cleared
before each refusal so each audit row is attributable.

| # | Probe (seller unless noted) | Result | Evidence |
|---|---|---|---|
| a1 | Bulk set-price-1 / sale-90% / schedule-expand / delete_all, `security` absent, valid seller nonce in `_wpnonce`, then in `_ajax_nonce` (8 calls) | 403 `price_guard_rejected` ×8 | variation meta hash identical ×8 |
| a2 | Download grant on unpaid order; revoke paid permission naming unpaid order; both nonce fields (4 calls) | 403 `download_grant_unpaid_order` / `download_revoke_not_owned` | permissions + order hashes identical |
| a3 | Paid order item removal, both nonce fields | 403 `forbidden` | items/itemmeta/stock/order/notes identical |
| b1 | REST `PUT /orders/{unpaid}` body `id={paid}`: meta id-form, line `_reduced_stock`, line `name`, line `tax_class` | 403 ×4 (`_reduced_stock` refused by the refund detector first, the rest by the id-mismatch gate) | paid + unpaid order hashes identical |
| b2 | REST `POST /orders` create with existing paid id; batch create item with id; batch top-level id + create | 403 ×3 | order hashes identical, nothing created |
| c1 | Bulk set sale `95e4`; product form sale `95e4`; quick-edit sale `95e4` | bulk 403; form/quick-edit save with persisted price restored (1,000,000/900,000) | hashes identical; audit `new_sale:954` on all three surfaces |
| c2 | Bulk set sale `540,000` | 200, stored 540000 on both variations (judged as stored; judged as 540 would refuse), admin-restored | hash back to original |
| d1 | Bulk schedule `date_from` = `@1799496000`, `2027-01-10 02:00 GMT+3`, `2027-01-10 01:00 Asia/Tehran` | 403 ×3 | audit bound `new_sale_date_from:1799440200` (2027-01-09 00:00 Asia/Tehran, the Woo-stored bound) ×3; hash identical |
| d2 | Product form `_sale_price_dates_from` = `2027-01-10 01:00 Asia/Tehran` | rejected, persisted window restored | audit bound 1799440200; hash identical with a day-boundary persisted window (see note) |
| e1 | 30-row batch +5% apply (2 slices); diverge all to 1,100,000; rollback slice 1 | conflicts 25, remaining 5, incomplete; tab-5 continue form + finish-continue-first order warning in Persian | progress exact |
| e2 | Fix all prices back to applied 1,050,000; rollback continue | seals `rollback_blocked`, `ok=false`, `rollback_conflicts`, restored 5, conflicts 25, items 25 retryable + 5 rolled back, `price_batch_rollback_blocked` audit row; tab-5 Persian retry form (`jaam_price_rollback` + batch_id) + conflict product names + fix-before-first-slice guidance, no raw code | batch row + rendered HTML |
| e3 | Retry rollback | `rolled_back`, restored 30/30, all prices 1,000,000 | prices exact |
| e4 | Single-slice partial: 10-row apply, diverge 3, rollback | `rollback_blocked`, restored 7, conflicts 3, Persian retry form; fix 3, retry restores 10/10 | prices exact |
| e5 | Clean 5-row rollback | `rolled_back`, ok, prices restored | — |
| f1 | CSV import with unknown SKU row | Persian row error naming the SKU, no raw `unknown_sku` in tab-5 HTML | rendered HTML |
| f2 | Held-child duplicate (admin, applied parent with 1 held row, child created twice) | second is flat `held_child_exists`; tab-5 Persian «دسته فرزند تازه ساخته نشد», no raw code, no success sentence | result transient + HTML |
| g | Unauthenticated REST refund POST ×5 on paid order | 403 ×5, audit rows delta **1** (coalesced) | audit count before/after |

Note on d2, disclosed: the first product-form run used a
midday persisted bound (2027-01-10 12:00, set by object, not
by a form). The guard judged the exotic bound exactly
(1799440200) and rejected, but the rejection restore posts
the persisted date as `Y-m-d`, so Woo stored the day-start
bound — the same truncation any Woo product-form save applies
to a midday bound, rejected or not. Re-probed with the
form-stored day-boundary window: zero-change. Audit r9 to
judge whether the restore should preserve a non-day-boundary
instant.

After probes: DB restored from backup, theme symlink restored
to `jaamstore-theme`, core symlink removed, restart, home
**200**, **6 products**, fixture users gone, marker removed.

## 4. Docs sync

- **GW10 0.25 spent/closed** — live (e) proves the 30-row
  sequence, single-slice partial and successful retry.
  Ledger GW10 row remaining 0; gate base 0.80 → **0.55**
  (GW2–GW5 0.45 + GW11 0.10), total load 7.55 → **7.30**
  (7.55 with conditional GW6 reserve), G2S−2 bucket
  5.30 → 5.05, core owner load 0.75 → 0.50. Synced in
  ledger, G2 (header, buffer line, item 12, phase-3 entry,
  new r8 evidence bullet) and BUILD-STATE (main paragraph +
  heartbeat).
- **GW11 0.10 stays open**: the price result still renders
  only in the lazy tab-5 slot (fetched by AJAX in every probe
  above); no fix landed in r8 and no recorded acceptance
  exists, so E does not close it on witness alone.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; E promoted
  nothing. G2 still **red, unsigned**, accepted value zero.
  Next: confirmation audit r9; local commit only as an
  explicitly incomplete checkpoint with average above 9.5
  AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate
  work, T58 open, T56 undecided, GW8 1.10 before phase-3
  code, no push).

## 5. Checker

Fingerprinted allowlist unchanged (64 entries; no new entry
needed — E's doc edits touched no allowlisted line).
Checker **green, 0 failures, 1 warning** (visual manifest
absent, owner JS-P0-T05), 240 documents (232 plan + 8
phase-0 reports), zero unauthorized hits, ADR count 30
(001–030); stored `plan-consistency-output.md` refreshed
last, after all doc edits, and stable on re-run.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap
source, GW11 lazy tab-5 limitation, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
