# Phase 2 confirmation audit r10 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-9 A+B+C+E. Read: `audit-round-9/synthesis.md`,
`audit-round-9/security.md`, `fix-round-9/A.md`,
`fix-round-9/E-integration.md`, threat model
`plan/00-discovery-and-architecture/05-security-threat-model.md`
§2.1, the fix-r9 core code (`RestSaleDates`, `WooRequestParse`,
`PricingHooks`, `BulkPriceBatch::abandonBlocked`), and
WooCommerce 11.3.2 + WordPress source in
`~/workspace/wordpress-test` (`set_date_prop`,
`iso8601_timezone_to_offset`, products/variations/orders
controllers, `MetaDataUtil`, `batch_items`, `WC_Data`
meta handling). No code edited, nothing committed/pushed; this
file is the only output. Live WP was not run by this auditor;
E's live matrix was judged, and the re-attack shapes below were
proven by source chain + the auditor's own unit probe
(`/tmp/sec-r10-probe.php`).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.88 / 10**
  (deductions 0.12, §3). r9: 9.86; **delta +0.02** (+0.03
  non-scalar id returned, −0.01 new crafted-type reason cast,
  §3.2; the `_gmt`/date/overflow/abandon fixes close synthesis
  items other auditors owned and are credited as verified, not
  double-counted into this score).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.68 / 10** (r9: 9.66; delta +0.02).
- **Seller role safe on a real site: YES** — the one r9 shape
  (batch-create non-scalar `id` overwriting object 1) is fixed
  in code and live-proven 403 with object-1 hash unchanged on
  orders and products (E f1/f2), and the strict crafted-type
  re-attack (§1) found no new money/access divergence. The one
  new finding (§3.2) falsifies an audit reason string; it moves
  no money, grants no access, and does not change this verdict.
- **Commit / phase-2 checkpoint from security: YES** — as an
  explicitly incomplete checkpoint only (G2 red/unsigned,
  accepted 0%, T56 undecided, GW11 open; §4). No gate pass, no
  push. §3.2 should ride the next fix round, not block this
  checkpoint, on the same basis as the r7/r8 residuals already
  carried in the score.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (628 tests, 7081 assertions)** — matches E.
- Own probe against the shipped `WooRequestParse` +
  `RestSaleDates` (fake REST request for the dispatch guard):
  - Id types: create/update `id:[9]`, `id:{x:1}`, `id:[]`,
    `id:true`, `id:false` all → violation 1; `id:null` clean
    (Woo does not write it); `id:"0"` create clean / update
    route-mismatch violation 0; `id:-55` → 55; `id:"5.5e1"`
    and `id:55.9` judge 55 exactly as Woo `absint` does.
  - Orders: batch-create `id:[9]`, batch top-level `id:[9]`,
    batch-update `id:{x:1}`, single PUT `id:[9]` vs route 55
    all refused; batch `delete:[9]` passes the id guard and is
    cap-blocked downstream (seller `delete_product` is null in
    `CapabilityMatrix.php:89`; Woo batch delete forces
    `force=true` but still runs
    `delete_item_permissions_check`).
  - Dispatch guard `guardRestCreateIds`: products/coupons/
    variations batch-create any-id, batch-update non-scalar id,
    single create id, wc/v4 — all 403 `price_guard_rejected`.
    Pass-throughs verified safe by source chain: single PUT
    `id:[9]` (pre-insert `restIdRefusal` refuses, schema also
    blocks), batch-update `id:-55` (subrequest pre-insert
    judges route mismatch), top-level `id` with update-only
    batch (Woo copies query params into create subrequests
    only, `class-wc-rest-controller.php:228-261` re-read),
    `create` as string/assoc object (Woo iterates scalar
    items into `create_item`, no object-1 write; guard and Woo
    both see no create item carrying an id).
  - Dates: strict `+03:30` → 1799575200 (WP offset-minutes
    drop mirrored, E c2/c3 live); space/fractional/`+0330`
    forms → 1799573400, the double-shifted stored epoch (E c1
    live 403 ×3, audit bound = stored epoch); `_gmt` overrides
    local, `_gmt:null` keeps local (isset semantics),
    `_gmt:""` clears; bool/array in any of the four keys →
    `invalidField` refusal; numeric/`@epoch`/relative/garbage
    locals mirror `set_date_prop` literally (re-read
    `abstract-wc-data.php:974-1009` + `wc_string_to_timestamp`
    UTC pin). Residual divergences are safe-direction only:
    `1e9`/huge numeric locals judge an epoch Woo's `@…` parse
    rejects (old bound kept) — a `from` judged as expansion is
    refused, a `to` judged as shrink leaves the persisted
    bound standing; neither expands a window. `_gmt` float
    coerces to the same decimal string `strtotime` reads on
    both sides.
  - Amounts: 400-digit ±, array, bool, `1e30` →
    `overflow`/`invalid`, `decimal()` null (never INF),
    `priceInt()` ±`AMOUNT_INVALID` sentinel, audit marker
    truthful (E e1/e2 live: 403, hashes identical,
    `attempted_amount:"overflow"` / `new_regular:"overflow"`,
    no `new_regular:null`). `95e4` still judges 954.
  - Meta id-form crafted types: `id:-55`, `id:"55"`,
    `id:[9]`, `id:55.0` cannot rename a persisted row — Woo
    `MetaDataUtil` passes the id through untouched and
    `WC_Data::update_meta_data` matches with strict
    `array_keys(..., true)` against int ids, so only the exact
    int mid renames, and that is exactly what
    `sensitiveMetaKeys`/`metaEntryGuarded` resolve. Internal
    price/date meta is additionally excluded from the
    `meta_data` list Woo matches against. No divergence.
- E live matrix judged: valid and in the crafted shapes r9
  demanded — only-`_gmt` 403 (b1/b2/b4, variation b3 cap-blocked
  + unit-proven), date forms c1–c3 incl. the live-found WP
  offset-minutes defect fixed in E §1.2, midday rejection
  restore exact epochs d1/d2, overflow e1/e2, non-scalar id
  f1/f2 with object-1 hashes identical, blocked queue
  rediscovery after transient deletion + other-seller
  invisibility g3, abandon without reason refused g4, retry
  g5, deleted-product abandon terminal + audited g6/g7, retry
  after abandon refused g8, cumulative progress 50/60 g1.
  Hash zero-change, DB/symlinks restored, marker removed.
  The products batch-create 200-envelope blind spot E found
  and fixed with the `rest_pre_dispatch` guard is the right
  layer: refusal is now 403 + audited before Woo's
  `product_exists` envelope, for non-admins, rate-limited.

## 2. r9 / synthesis defects: verified fixed (credit, with file:line)

- **§3.1 non-scalar REST id (−0.03 returned)** —
  `WooRequestParse::restIdViolation` (`WooRequestParse.php:255-286`)
  refuses any present non-null array/object/bool `id` as
  effective id 1, create or update;
  `restOrderIdViolation` (`:308-362`) covers orders single/
  batch-create/batch top-level/batch-update;
  `RestSaleDates::guardRestCreateIds` (`RestSaleDates.php:230-289`,
  registered `PricingHooks.php:86-87`) refuses products/
  coupons/variations create-with-any-id and batch-update
  non-scalar id at `rest_pre_dispatch`, audited rate-limited,
  admin-exempt. E live f1/f2: orders batch-create `id:[9]` and
  `id:{x:1}` 403, products batch-create `id:[9]` 403
  `price_guard_rejected`, object-1 + fixture hashes identical.
  Probe §1 covers the remaining type/route shapes. **Closed —
  this flips the seller verdict.**
- **REST `_gmt` sale dates (synthesis A)** — `RestSaleDates`
  owns all four keys with Woo `isset()` semantics, `_gmt`
  judged as the effective bound over local over persisted
  (`RestSaleDates.php:57-105`), wired on product + variation
  REST on every path incl. beside an allowed price change
  (`PricingHooks.php:1998-2042, 2081-2120`); crafted-type date
  values refuse clean 403 `sale_date_invalid_type` audited
  instead of Woo batch `strtotime(array)` fatal. E live
  b1–b4. **Closed.**
- **REST date parse divergence (synthesis A)** —
  `parseLocal`/`parseGmt`/`offsetSeconds` are literal
  `set_date_prop` + `iso8601_timezone_to_offset` mirrors
  (`RestSaleDates.php:107-185`), incl. E's live-found
  offset-minutes drop. E live c1–c3. **Closed.**
- **Rejection restore exact epochs (synthesis A)** —
  `queueExactRestore`/`flushExactRestore`
  (`RestSaleDates.php:337-412`) re-assert persisted from/to
  epochs + `_price` on late hooks + shutdown 999, deleted
  product skipped, wired product form/quick-edit/variation
  (`PricingHooks.php:1596, 1727, 1771`). E live d1/d2: midday
  bounds 1799569800/1800433800 exact after rejected saves.
  **Closed.**
- **Overflow audit falsification (synthesis A)** —
  `decimal()` never INF, `amountState`/`amountMarker`/
  `priceInt` sentinel (`WooRequestParse.php:155-243`),
  variation-bulk set-shape refusal with `attempted_amount`
  marker (`VariationBulkGuard.php:420-427`), price/substitute
  decisions refuse the sentinel with `new_regular:'overflow'`
  (`PricingHooks.php:1326-1350, 1418-1450`). Coupon amount
  overflow still rejects (decimal null → 0 → cap reject,
  `CouponCapGuard.php:38-53`); coupon `minimum_amount`
  overflow judges 0 and Woo stores a huge minimum — coupon
  unusable, safe direction. E live e1/e2. **Closed.**
- **Blocked lifecycle + audited abandon (synthesis A/B)** —
  schema v5 `blocked_at`, retention from
  `COALESCE(blocked_at, applied_at, created_at)`, persistent
  actor-scoped queue (other seller sees nothing, admin all),
  `abandonBlocked` (`BulkPriceBatch.php:1350-1445`):
  reason required, actor-bound (`actor_mismatch`, admin any),
  claim CAS blocked→rolling_back racing retry exactly-one,
  audit `price_batch_rollback_abandoned` (closed-list event,
  `AuditLog.php:59`; conflict ids ≤100 + truncation flag,
  reason ≤500 chars) **before** sealing, audit failure
  restores blocked untouched, terminal
  `rollback_abandoned`, retry afterwards refused. Handler
  `handle_rollback_abandon` (`PricingHooks.php:568-574`) sits
  behind `gate()` (`:242-255`): `bulk_prices` capability +
  dedicated nonce `jaam_price_rollback_abandon`, same gate as
  retry; reason is stored only in audit, never rendered
  (no stored-XSS surface). E live g2–g8. **Closed** (one
  crafted-type residue, §3.2).
- **Progress cumulative (synthesis A/B)** — slice-2 reads
  50/60 live (E g1); display-only, no security surface.
  **Closed.**

## 3. Deductions (documentary/executable, total 0.12)

### 3.1 r9 §3.1 non-scalar id — returned in full (+0.03)

See §2. No residue found in the re-attack.

### 3.2 NEW: crafted-type reason casts falsify the audit reason (−0.01) — source-proven, non-blocking

`(string)` casts on unvalidated input turn an array into the
literal `"Array"` (plus a PHP warning), and two reason gates
accept it as a written reason:

- Abandon: `handle_rollback_abandon`
  (`PricingHooks.php:571`) casts
  `$_POST['jaam_abandon_reason']` with `(string) self::unslash(...)`;
  `jaam_abandon_reason[]=x` passes the required-reason check
  in `abandonBlocked` and audits `reason_text:"Array"`. The
  abandon itself is still actor-bound, nonce+cap gated, CAS-
  claimed and audited with batch/conflict ids — what is lost
  is only the substance of the reason.
- Second-confirm: REST price decisions pass `$params` as the
  confirm source; `confirmedWithReason`/`priceDecision`
  (`PricingHooks.php:1320-1345`) cast
  `jaam_price_change_reason` the same way, so an array reason
  satisfies the 10–20% second-confirm and audits
  `reason_text:"Array"`. (The variation form path already
  guards with `is_scalar`, `variationConfirmSource`.) The
  change itself remains inside the seller cap; the audit
  reason is bogus.

Same cast class elsewhere is fail-closed (nonce, batch_id,
token, discount_type, meta key all become `"Array"` and are
refused/not-found). Fix is one helper: non-scalar reason →
`''` at both sites, regression for array reason on abandon +
REST confirm. −0.01, audit-truthfulness only; does not block
seller YES or the checkpoint, must not survive another round
unremarked.

### 3.3 Unchanged lease/download residuals (−0.01)

As r9 §3.3: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant success
audit precedes Woo's insert, false-success row when
permissions already exist (−0.005, no money).

### 3.4 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual fallback
(−0.04), held dedupe 500 + approve-audit ordering (−0.01),
logo/SVG MIME theory (−0.01), audit-failure alert race
(−0.01), dismiss false-success + secret-regex gaps (−0.01).
None re-litigated; none seller-blocking alone.

### 3.5 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r9, not double-counted, does not change the
seller verdict.

Total: 0.01 + 0.01 + 0.08 + 0.02 = **0.12**. Documentary
**9.88** (r9 9.86, **+0.02**: non-scalar id +0.03, reason
casts −0.01).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r9: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin evidence
+ CI/PHP-coverage links (−0.07). G2 remains red and unsigned;
T56 source decision also awaits the owner (counted in §3.5,
not again here). Combined **9.68** (r9 9.66, +0.02).

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security — every r7–r9 seller blocker is closed and
  live-proven in crafted shapes (field names, parameter
  sources, values, and now types), and this round's strict
  re-attack across all guards (REST id/date/price/meta types,
  batch create/update/delete/top-level, dispatch routes,
  overflow on bulk/REST/coupon, abandon actor/nonce/CAS/audit
  ordering, exact-restore hooks) found no new money or access
  divergence. G2/T56 owner items remain separate and no gate
  pass is claimed; the role decision still sits with the
  owner record, not with a code defect.
- **Commit checkpoint: YES** from security, explicitly
  incomplete (G2 red unsigned, accepted 0%, ledger 28/33/1,
  GW11 0.10 open, T58 open, T56 undecided, no push — per E
  §4 label).
- Next fix round, non-blocking: §3.2 array-reason casts
  (abandon + REST second-confirm) → non-scalar reason is
  empty, with regressions. The probe matrix keeps crafted
  **types** for every guarded field — id, nonce, price, date,
  meta id, and now reason — since each round's residue has
  been a type the guard cast one way and Woo (or the audit)
  read another.
