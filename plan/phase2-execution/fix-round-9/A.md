# Phase 2 fix round 9 — A (core)

Base HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–8.
Read audit-round-9 synthesis + wp-woo + security + architect +
QA (+ merchant progress item). No commit/push, `refrence/`
untouched, owner items untouched. New logic landed mainly in
new `Pricing/RestSaleDates.php`; growth cap green with NO
baseline reset: PricingHooks 2296 (**+44**/50, was +46),
MetaCapGuard 3015 (+48, untouched), Panel 1819 (+29,
untouched) vs baseline 1790/2252/2967. Coverage denominator:
one new production file (`RestSaleDates.php`) — E recount
expected **82/89** (phpunit.xml comment + JS denominator lock
+ docs are E/C refresh, not edited here).

## 1. REST `_gmt` sale dates judged as effective bound

`RestSaleDates` (new class) owns the four keys Woo writes in
products + variations REST (`date_on_sale_from`,
`date_on_sale_from_gmt`, `date_on_sale_to`,
`date_on_sale_to_gmt`): `posted()` uses Woo `isset()`
semantics (null not written, `''` clears), `bound()` judges
`_gmt` over local over persisted. Both REST guards judge
dates on every path now (common dates check after
substitute/price branch, so first-pricing beside a persisted
window is judged too). Only-`_gmt` deep-sale activation,
`_gmt` beside an allowed +1% price change, local-shrink +
`_gmt`-expand override, `date_on_sale_to_gmt:''` clear,
variation only-`_gmt`, and batch-item shape all refuse 403
with the effective epoch in audit; `_gmt` shrink allowed +
audited. Crafted-type date values (array/object/bool in any
of the four keys, seller) refuse clean 403
`sale_date_invalid_type` audited instead of Woo batch
`strtotime(array)` fatal / silent keep.

Date-key enumeration (Woo 11.3.2 source): products REST also
writes `date_created`/`date_created_gmt` via
`rest_parse_date` (no sale-window effect, not judged);
variable/grouped products clear both bounds and ignore
posted keys (judging them is fail-closed); variations write
only the four sale keys; coupon `date_expires_gmt` never
reaches a setter (only `date_expires`, judged + final-meta
reviewed; its strtotime-vs-`set_date_prop` divergence is
safe-direction over-rejection, stored value re-judged
post-save).

## 2. REST date parse = exact `set_date_prop` mirror

`RestSaleDates::parseLocal()` mirrors `WC_Data::set_date_prop`
literally: empty/`0000-00-00 00:00:00` clears, numeric is
absolute epoch, strict `YYYY-MM-DDTHH:MM:SS(Z|±HH:MM)` keeps
its instant, everything else double-shifts through
`gmdate(strtotime-UTC)` wall read site-local. Probe table
(Tehran) locked in tests: strict `+03:30` → Jan 9 21:30Z;
space / fractional `.000` / `+0330` forms → Jan 9 18:00Z
(the stored epoch, judged as expansion); naive + date-only
site-local; numeric string exact epoch (old parse judged
clear); garbage → 1970-01-01 00:00 site-local epoch exactly
as Woo's chain stores. `parseGmt()`: falsy clears, string
`strtotime` under UTC + numeric setter, invalid/JSON-number
clears — all as Woo.

## 3. Rejection restore exact epochs, all surfaces

`RestSaleDates::queueExactRestore(id,row)` captures persisted
from/to epochs + `_price` at rejection; flush re-asserts
them (delete when null/`''`, transients cleared, deleted
product skipped) on late hooks
`woocommerce_process_product_meta` /
`woocommerce_product_bulk_and_quick_edit` /
`woocommerce_product_quick_edit_save` /
`woocommerce_save_product_variation` at 999 + `shutdown`
999 final guarantee. Wired: product form, quick-edit,
variation posted-values, variation object (object restore
extracted to `RestSaleDates::restoreVariationObject`, exact
site-local datetime setters + queue). Regression: midday
from/to (12:00 Tehran) rejected save, simulated Woo
truncation to day-start/23:59:59 + `_price` flip, flush →
meta hash-identical to before on all three surfaces.

## 4. Overflow amounts fail-closed, audit truthful

`WooRequestParse::decimal()` never returns INF (400-digit →
null). New `amountState()` separates `clear` (no digits,
Woo stores `''`) from `overflow` (non-finite / >9e18
magnitude, Woo stores the absurd string) and `invalid`
(bool/array/object). `priceInt()` returns ±`AMOUNT_INVALID`
sentinel for overflow/invalid; price + substitute decisions
refuse it for sellers with audit `new_regular:'overflow'`,
reasons `['amount_invalid']` (admin pass audited with the
same truthful marker). Variation bulk set-shape: overflow /
non-scalar is `variation_bulk_value_invalid` with
`attempted_amount` marker in audit, never judged/audited as
clear `new_regular=null`; genuine no-digit clear still
judges clear. Other bulk shapes cap magnitude and computed
results (adjust/sale-from overflow invalid). Coupon amount
overflow already rejected (decimal null → 0 → cap reject);
order-money paths already refuse non-finite/null amounts.

## 5. REST non-scalar id refused

`restIdViolation()`: any present non-null array/object/bool
`id` is a violation (effective id 1, as Woo `absint()`s it),
create or update, single or batch — covering products,
variations, coupons (PricingHooks) and orders.
`restOrderIdViolation()` also refuses non-scalar batch
top-level id (rides into create items) and batch-update item
id. Locked: `id:[9]`, `id:{x:1}`, `true/false/[]` on
create/update/batch; orders batch-create/top-level/update +
single create; product/coupon/variation batch-create through
the guards. Null id stays allowed (Woo does not write it).

## 6. Blocked lifecycle core

- Schema **v5**: `jaam_price_batches.blocked_at` (derived
  column migration, `init` ensure runs before handlers).
  Sealing `rollback_blocked` stamps the first blocked
  instant; re-blocking on retry keeps the earliest, so the
  announced deadline is fixed.
- Retention clock honesty: prune runs from
  `COALESCE(blocked_at, applied_at, created_at)` in both
  stores (legacy NULL falls back, deadline exposed on that
  basis); `rollback_abandoned` joins prune statuses.
  Regression: applied day 0, blocked day 6, prune at
  applied+91d deletes nothing inside blocked+90d deadline.
- Persistent queue: store `blockedBatches(actorId,isAdmin,
  limit)` (wpdb actor-scoped SQL + count + items in 2
  queries; in-memory mirror), service
  `blockedQueueView(actorId,isAdmin,limit=50)` — B contract
  exact: rows/total/shown/limit/truncated; row carries
  batch_id, actor_id, source, created/applied/blocked_at,
  `deadline` + `retention_deadline`, age, total_rows,
  restored_count/total (cumulative), conflict_count,
  conflicts[{id,title,sku,expected/new prices}] bounded 100
  per batch (titles from one ≤500-id lookup, deleted =
  empty title), conflict_ids bounded, conflicts_truncated.
  Other seller sees nothing; admin sees all.
- Audited abandon: `BulkPriceBatch::abandonBlocked(batchId,
  actorId, isAdmin, reason)` + handler
  `admin_post_jaam_price_rollback_abandon`, nonce action
  `jaam_price_rollback_abandon`, `bulk_prices` gate as retry,
  fields `batch_id` + `jaam_abandon_reason` (required,
  `abandon_reason_required`), actor-bound
  (`actor_mismatch`, admin any), claim CAS
  blocked→rolling_back (races retry exactly-one), audit
  `price_batch_rollback_abandoned` (new closed-list event;
  restored/conflict counts, conflict ids ≤100 + truncation
  flag, reason ≤500 chars, blocked_at) before sealing;
  audit failure restores blocked untouched. Terminal:
  batch + conflict rows `rollback_abandoned`, restored rows
  stay `rolled_back`, queue empties, retry afterwards
  `batch_not_applied`. Deleted-product diverged batch
  terminable (regression). Result transient kind
  `rollback_abandon` with top-level `ok` + `result` (B shape).

## 7. Progress restored cumulative

Core already seeded restored from earlier `rolled_back`
rows; now explicit `progress.restored_cumulative` +
`restored_total` aliases from row states, locked by
regression: 60-row batch slices read 25 → **50** (remaining
10) → 60; blocked completion summary carries cumulative
total restored. B theme takes the cumulative key.

## Tests

New `tests/php/Phase2FixRound9ATest.php` 15 tests / 177
assertions (probe table, only-_gmt product/variation/batch,
beside-price, to-clear, divergent forms, exact restore ×3
surfaces hash-identical, overflow bulk/REST/form, non-scalar
id families, progress slice-2=50, blocked queue/abandon/
retention/audit-failure, bounded+legacy queue, schema v5).
Two existing locks updated to the new contract (not
weakened): FixRound3C prune SQL status list + COALESCE
clock; Phase2FixRound8A blocked retention now from
`blocked_at`. Full PHPUnit **623 tests / 7020 assertions OK**
(includes B's r9 tests), random seed 123 OK, growth cap
green (+44/+48/+29), php -l clean on all touched files.

## Live probe list for E (seller, zero-change hashes)

1. Schema: pre-v5 DB (no `blocked_at`) → one init/admin
   load migrates to v5, column exists, version stamp 5;
   batch save/queue/prune work after migration.
2. Only-`_gmt`: deep sale future window, `PUT
   /products/{id}` `{"date_on_sale_from_gmt":"<past>"}` →
   403, product hash identical, audit effective epoch.
   Same beside allowed price change; same on variation;
   same inside products batch update item. `_gmt` shrink
   allowed + audited. `date_on_sale_to_gmt:""` clear of a
   bounded deep window → 403 hash identical.
3. Date forms (Tehran): local space / fractional / `+0330`
   forms naming an instant after persisted bound but
   storing 3.5h earlier → 403, hash identical, audit bound
   = stored epoch; strict `T…+03:30` same instant allowed.
4. Midday rejection restore: admin/REST sets midday from+to,
   seller product-form + quick-edit + variation saves that
   reject (deep cut / window expansion) → before/after hash
   identical incl. `_sale_price_dates_from/to` exact epochs
   and `_price` (not day-start/23:59:59).
5. Overflow: variation bulk set regular 400-digit → 403,
   variations hash identical, audit attempted_amount=
   overflow (no `new_regular:null` changed row); REST
   regular_price 400-digit → 403 hash identical audit
   `new_regular:'overflow'`.
6. Non-scalar id: orders batch-create `id:[9]` and
   `id:{"x":1}` (meta id-form on order 1) → 403, order 1
   hash identical; products batch-create `id:[9]` → 403,
   product 1 hash identical; coupons/variations batch-create
   non-scalar id → 403. Clean create still works.
7. Blocked lifecycle: diverge 1 of N (incl. deleted
   product), rollback → blocked; next-day/fresh panel load
   (transient gone) tab 5 queue lists batch with conflict
   names/count, restored total, blocked date + deadline;
   retry form works; abandon with reason → terminal,
   queue empties, `price_batch_rollback_abandoned` audit
   row with reason + conflict ids, prices unchanged;
   abandon without reason / other seller → refused,
   batch still blocked.
8. Progress: 60-row rollback slices 25/25/10 — slice 2
   summary reads 50 of 60 restored, 10 remaining; multi-
   slice blocked summary restored = cumulative total.
9. Suites + growth + denominator recount 82/89 + checker
   refresh LAST (E/C), then audit r10. Commit checkpoint
   only avg >9.5 + no proven defects; G2/T56 owner stand,
   no push.
