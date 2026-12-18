# Phase 2 micro-fix round 7 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md`, `audit-round-7/synthesis.md`,
`fix-round-7/{A,B,C}.md`, `task-ledger.md`, `gate-records/G2.md`.

## 1. A×B reconcile: all_conflicts retry vs rollback_blocked

B's retry form posts `action=jaam_price_rollback` + `batch_id` —
exactly the handler A made accept the terminal `rollback_blocked`
status (manual retry, window-exempt). No code mismatch; the seam
is now locked end-to-end:

- New `tests/php/Phase2FixRound7ETest.php` (3 tests): builds a
  real batch, diverges every row, rollback → `all_conflicts` +
  stored `rollback_blocked`; renders B's PriceEditor HTML,
  extracts the retry form's posted `batch_id` from the markup,
  retries with conflicts persisting → `all_conflicts` again,
  zero writes, zero price change, still terminal, Persian retry
  form re-rendered, raw code absent; resolves conflicts,
  advances the clock 8 days (past the 7-day window), retries →
  `rolled_back`, prices restored. Partial-conflict item status
  round-trips as the exact 17-char `rollback_conflict`.
- Live (below): same cycle in real WP — chunked rollback slices
  25 → terminal, Persian «تلاش دوباره بازگردانی دسته» +
  «بازگردانده‌شده: ۰، تعارض: ۳۰» in the real tab-5 slot, retry
  with conflicts persisting = Persian + zero-change, retry
  after fixing prices = `rolled_back`, «بازگردانده‌شده: ۳۰»,
  all 30 prices restored.

Caveat (pre-existing chunked semantics, for audit r8): a retry
is chunked at 25 rows. If the merchant retries unfixed, slice 1
marks 25 rows `rollback_conflict`; fixing prices and pressing
continue then restores only the remaining rows and seals
`rolled_back` with the marked conflicts stranded — the reset to
retryable happens only when a rollback completes all-conflict
(`rollback_blocked`). Completing the retry to terminal before
fixing prices (the form's stated order) restores everything,
proven live. Also the result renders in the lazy tab-5 slot
(JS restores the shop tab); a bare no-JS panel load does not
show it until tab 5 loads — pre-existing lazy design.

## 2. Item status varchar(16) — widen (ADR-030)

Decision: **widen, not rename**. `rollback_conflict` (17 chars)
was truncated on save into `jaam_price_batch_items.status
varchar(16)` (strict SQL: insert error), so a resumed
partial-conflict rollback lost its conflicts;
`rollback_blocked` is exactly 16. Both batch/item `status`
columns are now `varchar(32)`, schema `VERSION` 3 → 4, and
`SchemaSetup::createTables` issues `MODIFY COLUMN` only when
the live type is narrower than the definition (idempotent;
already-wide columns untouched; stamp only on full success).
Status names unchanged, old stored values remain valid.
ADR-030 recorded in `00/08`.

Proof: unit fake-DB test (exactly the two status MODIFYs,
second run none, version stamped); live DB: old-shape
varchar(16) tables + version 3 → `ensureIfNeeded()` →
varchar(32)/varchar(32), version 4, inserted
`rollback_blocked`/`rollback_conflict` read back exactly,
second ensure a no-op. Live partial-conflict slices also
stored 25 × `rollback_conflict` rows verbatim.

## 3. Denominator recount + README §7

Machine recount of production PHP under `wp-content/`:
**81 denominator / 88 total**, 7 named shells unchanged
(A added `Roles/WooRequestParse.php`). Updated every current
row: `tests/js/fix-round4-b.test.mjs` lock, `phpunit.xml.dist`
mirror, ledger GW2, G2 header + item 9. Historical round
bullets keep their round's number.

Graph measured by E (gzip level 9): initial
13475+2501+647 = **16623**, headroom **309** under the
cap−1500 ratchet (16932); picker **2195**/2250, apply
**1450**/1500, price 3447, tools 2553, timings-admin 229;
session **26497**/27282 (785 under). README §7 session row
refreshed (was 26392/16459, chunks 3447/2234/2553/1470/229,
890 under, headroom 473).

Growth baseline updated at integration with recorded deltas:
Panel 1790 (+0), PricingHooks 2203 → **2252** (+49),
MetaCapGuard 2921 → **2967** (+46), all within the +50 cap;
`scripts/growth-cap-baseline.json` + Vitest lock + ledger
GW8/GW9 + G2 item 20 synced.

## 4. Full suites

- PHPUnit full (portable PHP 8.4.23): **OK (524 tests, 6293
  assertions)** — A 521 + E 3.
- Vitest full: **509/509 tests, 27/27 files** (B's sole
  denominator-race failure fixed by the 81/88 recount).
- JS coverage gate: green, lines **94.12%**, branches
  **79.22%**. PHP coverage: no xdebug/pcov locally — CI-only,
  zero measured, as recorded (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976
  bytes; `check:growth-cap` green (+0 vs new baseline);
  `check:version` 1.0.0+94adc760 matches; `check:woo-versions`
  green.
- Package: **132 entries, 34 derivatives, 41 required**,
  0 leaks, 1,232,245 bytes.
- `php -l`: 131 files (wp-content + tests/php) clean;
  `node --check`: 23 files (assets JS + scripts) clean.
- Playwright `--list` only: gate 65 tests/4 files, visual
  matrix 23 tests (not executed by E).

## 5. Live WP — strict protocol + negative probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); DB backup `jaam-fix7-e-backup.sql` **529,780 bytes,
65 CREATE TABLE** verified before mutation; theme + core
symlinks switched to the clone; web restarted after the swap;
home **200** preflight. Inherited `_jaam_*` postmeta/usermeta
deleted and 13 inherited `wp_jaam_*` tables dropped (incl.
other-branch catalog/capacities/offers/sessions/tokens).
Fixture: seller `r7e_seller` (`jaam_shop_manager`,
`edit_shop_orders=true`, `jaam_refund_orders=false`,
`manage_options=false`), customer, variable product with two
1,000,000 variations on a 500,000 scheduled sale
(2027-01-10 12:00 → 2027-01-20 23:59:59 Asia/Tehran), main
product SKU `R7E-MAIN` ×2 in a paid/completed order (total
10,000,000, `_jaam_seller_note` meta row), 60 batch products
at 1,000,000. Every rejection verified zero-change by
before/after hashes (variation price/date meta, order row,
items, itemmeta, order meta, stock, notes, price history,
batch prices), not status alone.

Probe-shape corrections, disclosed (first runs are not counted
as passes): session nonces minted via the helper need the
logged-in cookie URL-decoded or every nonce is session-invalid
(the first run's 403s were nonce failures, re-probed with
valid nonces — guard codes `price_guard_rejected`/`forbidden`
then named in responses); rollback/apply are 25-row chunked,
so retry-to-terminal takes two calls for 30 rows; the price
result renders in the lazy tab-5 AJAX slot, fetched the same
way r6 E did.

| # | Probe (seller unless noted) | Result | Zero-change evidence |
|---|---|---|---|
| 1 | Bulk `product_id=-{variable}` regular=1 / sale 90% / timed schedule | 403 `price_guard_rejected` ×3 | variation meta + history hashes identical |
| 2 | Bulk schedule `date_from='2027-01-10 18:00'` (truncates to day start = deep-sale expansion); offset `2027-01-10T01:00+03:30`; array-shaped date | 403 ×3, no PHP warning | variation meta hash identical |
| 3 | `remove_order_item` `order_id=-{paid}`; `mark_order_status` refunded `order_id=-{paid}` | 403 ×2 | items/itemmeta/stock/order/notes identical |
| 4 | REST paid order: meta id-form rename of `_jaam_seller_note` row; line meta `_reduced_stock`; sku swap; name swap; tax_class swap | 403 `forbidden` clean ×5, no Fatal/Warning | order/items/itemmeta/order-meta hashes identical |
| 5 | Batch 30 +5% apply; diverge all; rollback | applied 30×1,050,000; slices → terminal `rollback_blocked`, `claimed_at` null, items reset `applied` | — |
| 5b | Panel tab-5 render; recovery call; manual retry unfixed; fix prices; manual retry | Persian retry form + «بازگردانده‌شده: ۰، تعارض: ۳۰», no raw code; recovery changed 0 rows, no re-audit; retry Persian zero-change; retry after fix `rolled_back`, 30×1,000,000 restored | batch-price hash identical across unfixed retry |
| 6 | Recovery: stuck applying batch, 30 conflict rows | one call examined/marked exactly 25 rows, 0 price writes, batch left applying-idle | ≤25 examined bound |
| 7 | Concurrent apply continuations (2 seller sessions, barrier start) | exactly one executed: **200** (done 50) vs **409 `claim_lost`** | 50 products at 1,050,000, no duplicate slice |
| 8 | Served `admin-panel.js` | carries continue-submit lock hook | — |
| 9 | Schema migration on old varchar(16) tables | varchar(32)/varchar(32), v3→v4, exact round-trip, idempotent | §2 |

After probes: DB restored from backup, theme symlink restored
to `jaamstore-theme`, core symlink removed, web restarted,
home **200**, **6 products**, only WooCommerce active, marker
removed.

## 6. Docs sync + checker

Ledger unchanged in count: **28 built / 33 partial / 1 open
(T58)**, remaining **6.75** (C's machine recount this round;
E promoted nothing). G2: header + item 9 + item 20 current,
fix-round-7 evidence bullet added; G2 still **red, unsigned**,
accepted value zero. BUILD-STATE heartbeat appended: phase 2
micro-fix r7 integrated, next = confirmation audit r8, local
commit only if avg > 9.5 AND no proven fixable defects.
README §7 numbers refreshed (§3). ADR-030 added.

Checker: **green, 0 failures, 1 warning** (visual manifest
absent, owner JS-P0-T05), 227 documents (219 plan + 8 phase-0
reports), allowlist 64, zero unauthorized hits, ADR count
30 (001–030); stored `plan-consistency-output.md` refreshed
last, after all doc edits, and stable on re-run.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap
source, merchant data, push/CI, PHP coverage measurement,
Playwright execution, actuals. Chunked-retry stranding
caveat (§1) is for audit r8 to judge. No gate pass claimed.
