# Phase 2 micro-fix round 9 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-9/synthesis.md`,
`fix-round-9/{A,B,C}.md`.

## 1. A×B seam verify + E fixes

Queue/abandon/cumulative contract verified against landed code
and live (below): `blockedQueueView(actorId,isAdmin,50)` rows
carry `batch_id/conflict_count/conflicts[{id,title,sku,…}]/
restored_count/total_rows/blocked_at/deadline/
retention_deadline`; theme renders names (≤100), blocked date
and deadline, retry form (`jaam_price_rollback`) and abandon
form (`jaam_price_rollback_abandon` + `batch_id` +
`jaam_abandon_reason` required maxlength 500); result kind
`rollback_abandon` with top-level `ok` + `result`; cumulative
`progress.restored_cumulative`/`restored_total`. The
missing-core alert is gone live (queue rendered from data).

Three mismatches found and fixed by E, each with regression:

1. **Abandon error wording (theme)**: core codes
   `actor_mismatch`, `claim_lost`, `batch_not_found` on kind
   `rollback_abandon` fell through to apply/preview Persian
   («پیش‌نمایش تازه بگیرید»). `resultErrorFa` is now
   abandon-kind-aware for all seven core abandon codes.
   Locked in `tests/php/Phase2FixRound9ETest.php` (exact core
   queue row + every abandon code + success shape).
2. **Strict offset minutes (core, live-found)**: WP
   `iso8601_timezone_to_offset('+03:30')` reads minutes as
   `(int) substr($tz,3,4)` = `(int) ':30'` = 0, so Woo stores
   `2027-01-10T13:00:00+03:30` at **1799575200** (10:00Z),
   30 minutes later than the named instant. A's mirror used
   correct math and judged 09:30Z — a `date_on_sale_to`
   extension of exactly 30 minutes would have passed.
   `RestSaleDates::offsetSeconds` now mirrors WP literally;
   A probe-table expectations updated (strict +03:30 stores
   gmmktime−3h). Live re-probe: to-extension naming the
   persisted bound in strict form refused 403 zero-change.
3. **Batch-create id envelope (core, live-found)**: Woo's
   products controller answered batch-create `id:[9]` with a
   200 envelope + `woocommerce_rest_product_exists` error
   item before the pre-insert filter — object 1 untouched,
   but neither 403 nor audited. New
   `RestSaleDates::guardRestCreateIds` on `rest_pre_dispatch`
   (registered in PricingHooks, +4 lines) refuses create
   items carrying any id, update items with non-scalar id,
   top-level id riding into creates, and single creates
   carrying an id, on products/coupons/variations, audited
   rate-limited. Live: products batch-create `id:[9]` now
   403 `price_guard_rejected`, object-1 hash unchanged.

Seed 999 exposed one test-isolation leak in the new E test
(cap globals); fixed by locking cap globals in
setUp/tearDown. No assertion weakened.

## 2. Full suites

- PHPUnit full (portable PHP 8.4.23): **OK (628 tests, 7081
  assertions)** default order and random seeds 42, 123, 999
  (1 pre-existing PHPUnit deprecation notice).
- Vitest full: **521/521 tests, 29/29 files**. JS coverage
  gate green: lines **94.09%**, branches **79.25%**. PHP
  coverage: no xdebug/pcov locally — CI-only, zero measured
  (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976
  bytes; `check:growth-cap` green (PricingHooks **+48**,
  MetaCapGuard +48, Panel +29 against baseline
  1790/2252/2967 — E's dispatch registration took
  PricingHooks +44→+48, inside cap 50, no baseline reset);
  `check:version` 1.0.0+94adc760; `check:woo-versions` green.
- Package: **132 entries, 34 derivatives, 41 required**, 0
  leaks, 1,240,959 bytes, sha256 `13cd72d4…`.
- `php -l`: 137 files (89 production + 48 tests/php) clean;
  `node --check`: 23 files (assets/js + scripts) clean.
- Playwright `--list` only: gate 65 tests/4 files, visual
  matrix 23 tests (not executed by E).
- Denominator machine recount: 89 production PHP files, 82
  in denominator, 7 named shells — **82/89** (A's new
  `Pricing/RestSaleDates.php`). Updated `phpunit.xml.dist`
  comment and the JS denominator lock; current docs synced
  to 82/89 (historical round bullets keep their own numbers).
- Graph unchanged from B: initial **16623** (headroom 309),
  picker 2195, apply 1498/1500, session **26545**/27282.

## 3. Live WP — strict protocol + crafted probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); DB backup `jaam-fix9-e-backup.sql` **531,181 bytes,
65 CREATE TABLE** verified before mutation; theme + core
symlinks switched to the clone; restart after the swap; home
**200** preflight. Inherited `_jaam_*` postmeta/usermeta (0/0)
and transients (2) deleted, 13 inherited `wp_jaam_*` tables
dropped, core re-activated clean (7 tables). Fixture: seller
`r9e_seller` (`jaam_shop_manager`, `edit_products` +
`edit_shop_orders` + `jaam_edit_prices` true,
`manage_options` false) + second seller, admin, deep-sale
product (1,000,000/500,000, window 2027-01-10 12:00 →
2027-01-20 12:00 Asia/Tehran, epochs 1799569800/1800433800),
variable product with two variations on the same window,
60 + 5 + 3 batch products at 1,000,000, one order. REST
auth: cookie + `rest-nonce`. Every refusal verified
zero-change by before/after hashes (post row + all postmeta
except edit lock/last), not status alone. Rate-limit
transients cleared before each refusal. Final run **42/42
probes pass** (two earlier runs exposed the REST-nonce,
read-once transient threading, and the two live defects
fixed in §1; a focused form run then proved the product-form
save path — see note).

| # | Probe (seller unless noted) | Result | Evidence |
|---|---|---|---|
| a | Schema v5: drop `blocked_at`, stamp version 4, one home load | column recreated, version stamp **5**, home 200 | information_schema + option |
| b1 | Only-`_gmt` deep sale `PUT /products/{id}` `date_on_sale_from_gmt` past | 403 `price_guard_rejected` | hash identical; audit `new_sale_date_from:1796083200`, `sale_date_effective_price_cut` |
| b2 | Only-`_gmt` beside allowed +1% regular price | 403 | hash identical (price not written either) |
| b3 | Variation only-`_gmt` | 403 `woocommerce_rest_cannot_edit` (Woo cap-blocks seller variation REST; guard is defence-in-depth, unit-proven) | variation hash identical |
| b4 | `date_on_sale_to_gmt:""` clear of bounded deep window | 403 | hash identical |
| c1 | Local date forms space / fractional `.000` / `+0330` naming 13:00+03:30, storing 06:00Z | 403 ×3 | hash identical ×3; audit bound `new_sale_date_from:1799560800` (stored epoch) ×3 |
| c2 | Strict `2027-01-10T13:00:00+03:30` (shrink) | 200, stored **1799575200** (Woo-literal, WP offset-minutes drop) | stored epoch exact |
| c3 | Strict `date_on_sale_to` naming persisted bound (stored +30min extension) | 403 after E offset fix | hash identical |
| d1 | Midday from/to, product-form deep-cut save (focused run) | 302 save, rejection audited `change_over_20_percent`, bounds **1799569800/1800433800** and sale 500000 exact | only `total_sales` 0→null + edit lock/last changed in full meta diff |
| d2 | Midday from/to, quick-edit deep-cut save | ajax 200, bounds/sale exact | full hash identical |
| e1 | Variation bulk set regular 400-digit | 403 `price_guard_rejected` | variations hash identical; audit `attempted_amount:"overflow"`, `variation_bulk_value_invalid` |
| e2 | REST regular_price 400-digit | 403 | hash identical; audit `new_regular:"overflow"` (not null), `amount_invalid` |
| f1 | Orders batch-create `id:[9]`, `id:{x:1}` | 403 `forbidden` ×2 | object 1 + fixture order hashes identical |
| f2 | Products batch-create `id:[9]` | 403 `price_guard_rejected` after E dispatch guard (was 200 product_exists envelope) | object 1 hash identical |
| g1 | 60-row apply +5% (3 slices), rollback slices | slice 2 summary «تا اینجا **۵۰ از ۶۰** … **۱۰** ردیف مانده»; slice 3 `rolled_back`, prices 1,000,000 | rendered tab-5 HTML + batch row |
| g2 | 5-row batch, diverge 1, rollback | seals `rollback_blocked`, `blocked_at` stamped, 4 rolled back + 1 conflict | batch/items rows |
| g3 | Result transient deleted (next-day), fresh tab 5 | queue lists batch, conflict name, «از ۲۰۲۶-۱۲-۱۸ مسدود شده است و تا **۲۰۲۷-۰۳-۱۸** … در این فهرست می‌ماند», retry + abandon forms; other seller sees nothing | rendered HTML |
| g4 | Abandon without reason | refused, still blocked, Persian reason sentence | batch row + HTML |
| g5 | Fix price, retry from queue | `rolled_back`, all 1,000,000 | prices exact |
| g6 | Deleted-product batch (1 deleted, 1 diverged, 1 restored) rollback | `rollback_blocked`, in queue with deadline | batch row + HTML |
| g7 | Abandon with reason | terminal `rollback_abandoned`, queue empties, Persian success, prices unchanged (diverged stays 1,100,000) | `price_batch_rollback_abandoned` audit row with reason + conflict ids |
| g8 | Retry after abandon | refused Persian «اعمال‌شده نیست یا قبلاً بازگردانده شده است» | rendered HTML |

After probes: DB restored from backup, theme symlink restored
to `jaamstore-theme`, core symlink removed, restart, home
**200**, **6 products**, fixture users gone, marker removed
(verified again after the focused form run: home 200, 6
products, marker removed).

## 4. Docs sync

- **GW12 0.50 spent/closed** — live (g2–g8) proves blocked
  rediscovery after the transient is gone, deadline shown
  from `blocked_at`, retry from the queue, audited abandon
  of a deleted-product batch sealing terminal, and
  retention honesty (deadline = blocked_at + 90d in the
  queue; prune COALESCE unit-proven in A). Ledger GW12 row
  remaining 0; gate base 1.05 → **0.55** (GW2–GW5 0.45 +
  GW11 0.10), total load 7.80 → **7.30** (7.55 with
  conditional GW6 reserve), G2S−2 bucket 5.55 → 5.05, theme
  owner load 2.00 → 1.75, core 0.75 → 0.50. Synced in
  ledger, G2 (header, buffer line, tasks line, item 12,
  phase-3 entry, new r9 evidence bullet) and BUILD-STATE
  (main paragraph + heartbeat).
- **GW11 0.10 stays open**: the price result and blocked
  queue still render only in the lazy tab-5 slot (fetched by
  AJAX in every probe above); no fix landed in r9 and no
  recorded acceptance exists.
- Ledger unchanged in count: **28 built / 33 partial / 1
  open (T58)**, remaining **6.75**, actuals 0/62; E promoted
  nothing. Denominator current **82/89** in ledger/G2/
  BUILD-STATE current lines. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r10; local
  commit only as an explicitly incomplete checkpoint with
  average above 9.5 AND no proven fixable defects (label:
  G2 red unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate work, GW11 0.10 open, T58 open, T56
  undecided, GW8 1.10 before phase-3 code, no push).

## 5. Checker

Two fingerprinted allowlist entries added (64 → **66**):
A.md/B.md blocked-queue-view cap-of-fifty lines tripped
the `limit-cap` pattern — the blocked-queue display cap in
the core contract, not a README §7 route limit; hashes
regenerated with `scripts/refresh-allowlist-hashes.py`.
Checker refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the
final run, green (0 failures, 1 warning — visual manifest
absent, owner JS-P0-T05), 245 plan docs / 253 grep docs,
ADR count 30, and stable on re-run.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap
source, GW11 lazy tab-5 limitation, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
