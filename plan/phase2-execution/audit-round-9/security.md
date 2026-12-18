# Phase 2 confirmation audit r9 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-8 A+B+E. Read: `audit-round-8/synthesis.md`,
`audit-round-8/security.md`, `fix-round-8/A.md`, `fix-round-8/B.md`,
`fix-round-8/E-integration.md`, threat model
`plan/00-discovery-and-architecture/05-security-threat-model.md`
§2.1, the fix-r8 core/theme code, and WooCommerce 11.3.2 +
WordPress source in `~/workspace/wordpress-test`. No code edited,
nothing committed/pushed; this file is the only output. Live WP was
not run by this auditor; E's live matrix was judged, and the
re-attack shapes below were proven by source chain + the auditor's
own unit probe (`/tmp/sec-r9-probe.php`).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.86 / 10**
  (deductions 0.14, §3). r8: 9.48; **delta +0.38**.
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.66 / 10** (r8: 9.28; delta +0.38).
- **Seller role safe on a real site: NO** — narrowly, on one new
  proven shape (§3.1, batch-create array `id` overwriting object
  id 1). Every r8 seller blocker is closed and live-proven.
- **Commit / phase-2 completion from security: NO** until §3.1 is
  fixed and live-probed (one-line class fix; then seller flips YES
  on the evidence already in hand).

Fix-r8 did what r8 asked, in the crafted shapes, with live
zero-change hashes: renamed-nonce bulk/download/paid-item 403 ×8/×4/×2,
REST body-id 4 shapes + create + batch 403, `95e4` judged 954 on
three surfaces, exotic dates judged at the exact Woo-stored bound,
unauthenticated REST audit spam 5→1, enumeration names literal,
search-index gated fields server-excluded. The strict re-attack
(parse divergences one level further: present-empty/null/array
nonce, `check_admin_referer` vs `check_ajax_referer`, REST id
forms incl. batch/query/negative/duplicate, decimal formats, date
forms) found exactly one remaining divergence of the same class:
**`restIdViolation()` waves through a non-scalar `id`, while Woo's
`absint(array)` is 1** — a batch-create item carrying `"id":[x]`
saves over order/product/coupon **1** (§3.1). Target is fixed to
id 1 (not attacker-chosen), which is why this is −0.03 and not the
r8 −0.05/−0.30; but on an HPOS-from-birth site order 1 can be a
real paid order, the meta-id-form/name/tax_class payloads persist
past layer-2 exactly as in r8 §3.2, and the fix is trivial, so the
strict verdict stays NO until it lands. T56 judged exactly as
before (−0.02, §3.5); G2 owner items −0.20 separate (§4).

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (598 tests, 6772 assertions)** — matches E.
- Own probe (`/tmp/sec-r9-probe.php`) against the shipped
  `WooRequestParse` + `SaleDateClock`:
  - Nonce chain: `security` present wins; present-empty `''` does
    **not** fall back; present-null falls back (`isset` semantics);
    present-array → `''` (Woo `wp_verify_nonce(array)` casts to
    `"Array"`, never verifies — both die); `_ajax_nonce=''` shadows
    a valid `_wpnonce`; `_ajax_nonce=null` falls through to
    `_wpnonce`; mark-status variant (`fallback=false`):
    `_ajax_nonce`-only → `''`, `_wpnonce` read even with a stray
    `security` present. All identical to WP
    `check_ajax_referer`/`check_admin_referer`
    (`wp-includes/pluggable.php:1380-1442`, re-read).
  - REST id: `id:true`→violation 1, `id:55.9`→55,
    `id:"5.5e1"` vs route 55 → clean (PHP 8.4 `intval("5.5e1")`
    is 55 on both sides), `id:-55` vs route 10 → violation 55,
    batch create-with-id and duplicate create+update shapes
    refused. **But `id:[55]`, `id:{"x":1}`, `id:[]` and
    route-mismatch `id:[1]` all → null (no violation)**, while
    Woo `absint([55])===1`, `absint([])===0` (§3.1).
  - Decimal fallback mirror: `95e4`→954, `9.5E5`→9.55,
    `0xF4240`→4240, `950,000`→950000, `1.000.000`→1000,
    `-95e4`→−954, `9,5`→95, `1_000`→1000, `+950`→950,
    `--950`→0, `95-0`→95, `e4`→4, `...`/`inf`/`NaN`/Persian
    digits→null. Live `wc_format_decimal()` wins in production
    (`WooRequestParse.php:141-142`), so judge/store cannot diverge
    on string shapes; array/bool prices judge null=clear and Woo's
    setter path errors/clears, no stored-full-price shape found.
  - Dates: guard bound date equals Woo's
    `gmdate('Y-m-d', strtotime(wc_clean))` for naive, date-only,
    offset/Z, `Asia/Tehran`, `GMT+3`, `@epoch`, relative
    (`tomorrow`, `next Thursday`), overflow (`2027-02-30`→Mar 2),
    slash forms, and tag-wrapped input; invalid (`25:00`) → null
    both sides. Exact bound, no residual divergence found.
- E live matrix judged: valid and strong, and this time in the
  crafted shapes r8 demanded (renamed nonce fields, body-vs-route
  id, create-with-id, batch, `95e4`, exotic dates, unauth spam
  5→1, hash zero-change incl. stock/notes/permissions, DB/symlinks
  restored, disclosed d2 restore note). Its one blind spot is the
  shape in §3.1: every REST probe used a **scalar** id. The
  product-form restore note (midday persisted bound truncated to
  day-start on a rejected save) is Woo's own form truncation on
  any save, not a seller gain; judged acceptable, no deduction.

## 2. r8 defects: verified fixed (credit, with file:line)

- **§3.1 nonce-field fallback (−0.30 returned)** —
  `WooRequestParse::nonce()` (`WooRequestParse.php:93-109`)
  mirrors WP exactly: named field if `isset`, else `_ajax_nonce`,
  else `_wpnonce`; `fallback=false` mirrors `check_admin_referer`
  for `mark_order_status` (`MetaCapGuard.php:2024`, Woo
  `class-wc-ajax.php:735` verified); delete-meta pure chain via
  field `_ajax_nonce` (`MetaCapGuard.php:2747`), add-meta named
  field with fallback (`:2748`). All priority-0 callers route
  through it: bulk (`VariationBulkGuard.php:93`), download
  grant/revoke (`DownloadAccessGuard.php:56`), refund/order-item/
  fee/delete-refund/delete-note/order-meta
  (`MetaCapGuard.php:1035,2024,2439,2477,2505-2515,2747-2748`).
  E live: bulk 403 ×8, download 403 ×4, paid-item removal 403 ×2,
  hashes identical incl. stock/notes. Present-empty/null/array
  and referer-variant shapes probe-verified (§1). **Closed.**
- **§3.2 REST body-id override (−0.05, mostly returned)** —
  fail-closed reject-mismatch/create-with-id in
  `WooRequestParse::restIdViolation/restOrderIdViolation`
  (`WooRequestParse.php:174-249`), wired pre-payload-loop with
  rate-limited audit (`MetaCapGuard.php:1090-1112`), batch-update
  judged by `absint` (`restOrderPayloads`, `:1364-1382` — so
  batch-update `id:-55` and even `id:[x]` judge order 55/1
  correctly), products/variations/coupons via
  `PricingHooks::restIdRefusal` (`PricingHooks.php:778-802`).
  E live: PUT body-id meta/line-meta/name/tax_class 403 ×4,
  create/batch-create/top-level-id 403 ×3, hashes identical.
  Negative, duplicate (create+update, double-update judged per
  payload before Woo runs), query-id (top-level batch check +
  Woo query-copy into create subrequests,
  `class-wc-rest-controller.php:228-261` re-read) shapes all
  refused or judged. **Residual: non-scalar id, §3.1.**
- **§3.3 sale-date named-tz truncation (−0.02 returned)** —
  `SaleDateClock::parseFormBound` is now the literal Woo mirror
  (wc_clean shape, UTC-pinned `strtotime`, `gmdate('Y-m-d')`,
  site-local reparse; `SaleDateClock.php:146-181`). E live:
  `@epoch`/`GMT+3`/`Asia/Tehran` 403 ×3 at audit bound
  1799440200 = Woo-stored bound; product form same. Relative-form
  midnight race between guard and handler in one request is
  documented and unavoidable in a mirror; no deduction.
  **Closed.**
- **§3.5 REST rejection audit pre-auth spam (−0.02 returned)** —
  refund, paid-reduction, id-mismatch and order-meta rejections
  now rate-limited with constant object id 0
  (`MetaCapGuard.php:615-625,1095,1166,2710,2782`). E live:
  unauthenticated refund POST ×5 → audit delta **1**. **Closed.**
- **§3.6 rollback blocked-transition audit (−0.01 of 0.02
  returned)** — any-conflict completion seals `rollback_blocked`,
  conflict rows retryable, `price_batch_rollback_blocked` audit;
  audit failure leaves batch `rolling_back` lease-expired,
  nothing seals unaudited (A §5, E live e1–e5: 30-row and
  single-slice partial, retry restores 30/30 and 10/10).
  Lease-overlap and download false-success residuals remain
  (§3.3).
- **§3.7 enumeration naming (−0.01 returned)** — threat-model
  §2.1 now literally names `heartbeat_received` (+callbacks) and
  all eight outside-`add_ajax_events` registrations with cap
  verdicts (threat model lines 61-64). **Closed.**
- **Search-index gated fields (B/architect)** — server-side
  exclusion in `Panel.php:575-596`: a field whose capability the
  viewer lacks (ctx caps and live `canEdit` both checked) ships
  no key/label/description; included entries `hidden:false`.
  Either-granting inclusion is coherent in production (both read
  the same actor). **Closed.**
- **Scientific-notation price (synthesis A)** — `decimal()`/
  `priceInt()` mirror `wc_format_decimal` with the live function
  winning (`WooRequestParse.php:130-165`); E live `95e4` judged
  954 bulk/form/quick-edit, `540,000` stored-and-judged 540000.
  Probe table §1. **Closed.**

## 3. Deductions (documentary/executable, total 0.14)

### 3.1 NEW: REST batch-create non-scalar `id` overwrites object 1 (−0.03) — probe+source proven, seller verdict

`WooRequestParse::restIdViolation()` (`WooRequestParse.php:177-179`)
returns null when `id` is not scalar. Woo does not:
`prepare_object_for_database` reads `absint($request['id'])`
(orders controller `:113`), and `absint([anything-non-empty])`
is **1** (`abs(intval(array))`; probe §1). Single create/update
are saved by WP schema validation (`id` arg type integer,
`has_valid_params` before the handler), but Woo's own
`batch_items` calls `create_item` on subrequests directly with
**no schema validation of nested item fields**
(`class-wc-rest-controller.php:228-261`; batch route args are the
item-schema args, which do not describe `create[]` contents).

End-to-end: seller `POST /wc/v3/orders/batch` with
`{"create":[{"id":[9],"meta_data":[{"id":<mid of a _jaam_ row on
order 1>,"key":"innocent","value":null}], …}]}` — guard sees a
non-scalar create id, no violation; Woo prepares
`new WC_Order(1)` and saves over order 1. Meta id-form rename/
delete, line `_reduced_stock`, line `name`/`tax_class` swap
persist past layer-2 exactly as r8 §3.2 (money-total cuts still
hit layer-2). Same helper, same shape: products/variations/
coupons batch-create `"id":[x]` overwrites product/variation/
coupon 1 (price/amount still judged against object 1 by the
pre-insert guard, so the gain there is identity/meta/status, not
an unjudged price). Batch **update** is not affected (judged via
`absint`, §2); top-level batch query `?id[]=` is schema-blocked.

Why only −0.03: the target is fixed to id 1, not attacker-chosen;
on a migrated store order/product 1 may not exist as that type.
Why still seller NO: on an HPOS-from-birth store order 1 is a
real, possibly paid order; this is the identical
judge-a-different-object class that flipped r7 and r8, and the
fix is one line — treat any non-scalar `id` as a violation
(effective id `absint` of it, i.e. 1 for non-empty, or refuse
non-scalar outright) in `restIdViolation`, covering orders and
the PricingHooks surfaces at once. Regression + live probe:
batch-create `id:[9]` and `id:{"x":1}` for orders (meta id-form)
and products — 403, object-1 hash unchanged. **Until that probe
passes, seller = NO, commit = NO.**

### 3.3 Unchanged lease/download residuals (−0.01)

Lease heartbeat bounds overlap to one hanging writer call and the
unconditional `save()` REPLACE window (−0.005, theoretical,
manager/system); download-grant success audit still precedes
Woo's insert, false-success row when permissions already exist
(−0.005, no money). As r8 §3.6 minus the rollback-audit item,
which r8-fix closed.

### 3.4 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual fallback
(−0.04), held dedupe 500 + approve-audit ordering (−0.01),
logo/SVG MIME theory (−0.01), audit-failure alert race (−0.01),
dismiss false-success + secret-regex gaps (−0.01). None
re-litigated; none seller-blocking alone.

### 3.5 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message names
the cap; source remains the owner's decision. Judged exactly as
r7/r8, not double-counted, does not change the seller verdict.

Total: 0.03 + 0.01 + 0.08 + 0.02 = **0.14**. Documentary **9.86**
(r8 9.48, **+0.38**: nonce +0.30, REST +0.02 net, dates +0.02,
REST-audit +0.02, rollback-audit +0.01, enumeration +0.01).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r8: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin evidence +
CI/PHP-coverage links (−0.07). G2 remains red and unsigned; T56
source decision also awaits the owner (counted in §3.5, not
again here). Combined **9.66** (r8 9.28, +0.38).

## 5. Minimum fix before seller role / commit

1. **Non-scalar REST id** (§3.1): refuse any non-scalar `id` in
   `WooRequestParse::restIdViolation` (orders single/batch and
   PricingHooks product/variation/coupon inherit it), regression
   tests for `id:[9]`/`id:{"x":1}` create + batch-create, live
   seller probes 403 with object-1 hash unchanged. (Returns
   0.03; documentary ≈9.89, combined ≈9.69, and flips seller to
   **YES** on the r8-fix live evidence already in hand — G2/T56
   owner items still separate, no gate pass claimed.)

Nothing else blocks the seller role from security. The probe
matrix must henceforth include, for every guarded surface,
crafted **types** as well as crafted field-names, parameter
sources and values — array/object/bool/null in id, nonce, price
and date fields — since `absint(array)=1` is exactly the kind of
parse Woo performs and a scalar-only guard does not. Until item
1 lands and is live-probed: **seller NO, commit NO**,
`jaam_shop_manager` not for a real site, G2 red/unsigned.
