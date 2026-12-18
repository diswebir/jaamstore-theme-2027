# Phase 2 confirmation audit r8 — Security/AppSec

Date: 2026-12-17. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-7 A+B+C+E. Read: `audit-round-7/synthesis.md`,
`audit-round-7/security.md`, `fix-round-7/A.md`,
`fix-round-7/E-integration.md`, threat model
`plan/00-discovery-and-architecture/05-security-threat-model.md`
§2.1, the fix-r7 core code, and WooCommerce 11.3.2 + WordPress
source in `~/workspace/wordpress-test`. No code edited, nothing
committed/pushed; this file is the only output. Live WP was not
run by this auditor; E's live matrix was judged, and the new
attacks below were proven by source chain + the auditor's own
unit probes (`/tmp/sec-r8-probe.php`, `/tmp/sec-r8-probe2.php`,
`/tmp/sec-r8-probe3.php`).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.48 / 10**
  (deductions 0.52, §3). r7: 9.55; **delta −0.07**.
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.28 / 10** (r7: 9.35; delta −0.07).
- **Seller role safe on a real site: NO.**
- **Commit / phase-2 completion from security: NO.**

Why the score falls although fix-r7 closed every shape r7
named: it did — negative ids, day truncation, REST id-form,
audit-after-proof, lease heartbeat all verify (§2). But the
confirmation re-attack found the same parse-differential class
one level up, in the new shared parser itself:
**`WooRequestParse::nonce()` reads only the named field, while
WordPress `check_ajax_referer()` falls back to `_ajax_nonce`
then `_wpnonce` when that field is absent** (§3.1). Omitting
`security` and renaming the seller's own valid nonce to
`_wpnonce` makes every priority-0 guard return early while Woo
passes its nonce check and executes — variation bulk pricing,
download grant/revoke, and paid-item removal side effects are
unguarded again. A second identity-source divergence
(**REST body `id` overrides the route id Woo acts on, the guard
judges the route id**, §3.2) reopens the r7 REST meta/identity
fix. Until both are fixed and live-probed in the crafted
shapes, `jaam_shop_manager` must not be given to a real user,
and G2 stays red/unsigned. T56 is judged exactly as in r7
(known priced residual, §3.9), not double-counted.

Method lesson, third in the series (r6: enumerate surfaces
from Woo; r7: parse input exactly as Woo): **"exactly as Woo"
includes the nonce field-name fallback chain and the REST
parameter-source precedence — a guard that proves a different
request than the handler executes is not a guard.**

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23: **OK (524 tests, 6293
  assertions)** — re-run personally, matches E.
- Probe 1 (nonce fallback): guard nonce decision vs a faithful
  copy of WP `check_ajax_referer` fallback logic
  (`wp-includes/pluggable.php:1427-1442`). Result:
  `bulk _wpnonce rename: guard=return(no-guard) woo=PASS`;
  same for `_ajax_nonce`, order-item, grant-access,
  delete-order-note. `security=''` + `_wpnonce` correctly dies
  in both (fallback only when the field is *absent* — `isset`
  semantics), and the normal `security` shape passes both.
- Probe 2 (REST meta): `metaEntryGuarded({id:777,key:innocent,
  value:null}, paidMap)` = true, against the wrong (route/
  unpaid) order's map = false; negative meta id = false
  (Woo strict-matches meta_id, so negative adds a new row —
  safe), string meta id = true (guard stricter than Woo —
  safe).
- Probe 3 (sale dates, site tz Asia/Tehran, PHP default UTC as
  under WP): `2026-12-20 01:00 Asia/Tehran` from-bound —
  guard judges 2026-12-20 00:00 Tehran, Woo stores
  2026-12-19 00:00 Tehran (diff 24h, §3.3). Naive and
  offset forms diff 0.
- Type-juggling sweep by code + probe: `absint`/`intval` on
  `-42`, `42.9`, `4.2e1`, ` 42 `, `+42`, `042`, `42abc`,
  Persian/Arabic digits (→0 both sides), `0x2a` (→0),
  overflow (saturates both), arrays (`(int)` ≡ `intval`),
  `absintList` duplicates/zero/nested array, `text(array)=''`,
  nonce array → guard `''`, Woo `wp_verify_nonce(array)`
  never passes. No divergence found in these shapes; the
  divergences are field-name/source, not value parsing.
- Enumeration recount: `WC_AJAX::add_ajax_events()` names are
  all literally in threat-model §2.1 except the
  `heartbeat_received` filter name (its two callbacks
  `order_refresh_lock`/`check_locked_orders` are named).
  Eight further `wp_ajax_woocommerce_*` registrations outside
  `add_ajax_events` are **not** literally named (§3.7); all
  are cap-blocked or own-usermeta dismissals, so this is a
  naming-completeness residual, not a money surface.
- E live matrix judged: valid and strong for the shapes it
  probes (negative bulk/order ids, timed/offset schedule,
  REST id-form/line/sku/name/tax_class, rollback terminal +
  retry, recovery bound, concurrent claim, schema migration;
  hash/diff zero-change, disclosed probe-shape corrections,
  DB/symlinks restored). Its limit is the r7 limit one level
  up: every probe uses the *normal field names and route id*.
  No probe omits `security`, renames the nonce field, or puts
  a different `id` in the REST body — and both crafted shapes
  are proven defects below. "Zero-change" claims therefore
  stand for the probed shapes only.

## 2. r7 defects: verified fixed (credit, with file:line)

- **§3.1a negative bulk `product_id`** — fixed in the named
  shape: `VariationBulkGuard.php:116` `absint`, action/data
  `wc_clean(wp_unslash)` (`:117-124`), empty id/action returns
  as Woo dies, children bounded `MAX_VARIATIONS=1000` cap+1
  probe (`:45,136-144`), rows/baselines prefetched
  `rowsByIds` (`:146`). E live: 403 ×3, hashes identical.
  **Reopened by §3.1 below via nonce-field rename.**
- **§3.1b schedule day-truncation** — fixed for naive/offset:
  `VariationBulkGuard.php:379` judges
  `SaleDateClock::parseFormBound`, array date refuses clean
  (`:361-368`); product/variation form bounds and quick-edit
  exact-Woo in `PricingHooks.php:1463-1479`. Residual
  named-timezone form §3.3.
- **§3.2 negative order-item ids** — fixed in named shape:
  `MetaCapGuard.php:1983` absint order_id, item/rate ids
  absint (`:1686,1787,1833`), mark-status GET +
  `_wpnonce`, `calc_line_taxes` `calc-totals` nonce
  (`:1972-1981`), save-items raw-key lookup. E live: 403 ×2
  zero-change. **Priority-0 layer reopened by §3.1** (layer-2
  hooks still catch most money writes; stock-restore + note
  side effects of `remove_order_item` do not wait for them).
- **§3.3 enumeration** — preview/batch/wp-v2/importer/unknown
  order actions now in threat-model §2.1 with guards:
  refund detector preview (`MetaCapGuard.php:515-518`),
  unknown order actions stripped + rate-limited audit
  (`DownloadAccessGuard.php:351-386`), importer/exporter
  cap-blocked (seller has no `import`/`export`). Residual
  naming §3.7.
- **§3.4 REST meta id-form / line meta / identity** — fixed
  in named shape: `OrderIdentityGuard.php:112-160`
  (posted key + id-resolved persisted key, unknown map
  fails closed), line-family internal keys incl.
  `_reduced_stock` (`:71-102`), sku (`:211-223`), name/
  tax_class identity (`:50-53,247-261`), paid + unpaid
  pre-check (`MetaCapGuard.php:1096-1100`), product/coupon
  sensitive id-form fresh-loaded (`PricingHooks.php:717-761,
  984,1936,2018`). E live: clean 403 ×5, hashes identical.
  **Reopened by §3.2 via body-id source.**
- **§3.5 lease/recovery** — heartbeat CAS
  `BulkPriceBatch.php:670-685` (renew ≥60s, strictly
  increasing claimed_at; store CAS on status+expected
  claimed_at, `WpdbPriceBatchStore.php:434-453`), recovery
  examined-budget + bounded IDs + ≤5 batches + rearm flag
  (`BulkPriceBatch.php:1266-1325`). Residual §3.6.
- **§3.6 download proof** — grant only after loop/order/
  product_ids present, billing email, downloadable **with
  files**, refunded-order ruling
  (`DownloadAccessGuard.php:75-103,224-281`); revoke
  ownership incl. negative permission id judged before Woo
  deletes (`:285-335`). Residual false-success §3.6;
  **reopened by §3.1**.
- **Audit-after-nonce-proof + rate-limit (AJAX)** — refund,
  delete-refund, negative fee, delete-note, order-meta,
  bulk, download all prove nonce before any audit row and
  coalesce rejections (constant object id for refund/fee).
  Verified by reading each guard; E live zero-change incl.
  audit counts. REST exception §3.5.
- **Rollback terminal + retry authorization** — actor-bound
  or admin, checked before claim
  (`BulkPriceBatch.php:995-1002`), production handler gates
  `bulk_prices` cap + nonce and passes actor/admin
  (`PricingHooks.php:545-560`); `rollback_blocked` manual
  retry only, recovery never picks it up, retention prune
  includes it (`BulkPriceBatch.php:990,1138-1148,1340`).
  Window-exempt retry is pre-r7 `rolling_back` semantics,
  bounded by 90-day retention and by the conflict rule
  (current must equal batch new values); no new arbitrary-
  price path found. Audit gap §3.6.
- **Schema migration v4** — widen-only varchar MODIFY from
  constant definitions, narrower-only, idempotent, stamp
  only on full success + read-back
  (`SchemaSetup.php:23,319-352`); no user input reaches DDL
  identifiers (prefix is wp-config, columns parsed from the
  constant table bodies). Concurrent-ensure race degrades to
  a failed query + retry, no stamp. Judged safe.

## 3. Deductions (documentary/executable, total 0.52)

### 3.1 Nonce-field fallback bypass — every priority-0 AJAX guard (−0.30) — probe+source proven, seller verdict

`WooRequestParse::nonce()` (`WooRequestParse.php:93-97`)
reads only `$request[$field]`. Every guard built on it
returns early when that field is missing, on the stated
assumption "Woo dies on its own nonce check":
`VariationBulkGuard.php:91-104`,
`DownloadAccessGuard.php:54-57,220,285`,
`MetaCapGuard::ajaxNonceOk` (`:2459-2462`) and its callers
refund (`:1026`), order-item (`:1978`), negative fee
(`:2393`), delete-refund (`:2431`), delete-note (`:2468`),
order-meta (`:2700-2701`).

WordPress does not die. `check_ajax_referer($action,
'security')` (`wp-includes/pluggable.php:1434-1442`): if
`$_REQUEST['security']` is **not set**, it falls back to
`$_REQUEST['_ajax_nonce']`, then `$_REQUEST['_wpnonce']`,
and verifies *that* against the same action. The seller
legitimately holds each nonce value (it is printed on their
product/order screens as `security`); renaming the field is
the same crafted-request class as `product_id=-{id}`.

End-to-end, no layer-2 backstop:
- `woocommerce_bulk_edit_variations` without `security`,
  `_wpnonce=<bulk-edit-variations nonce>`,
  `bulk_action=variable_regular_price`, `data[value]=1`
  (or sale-from-regular 90%, schedule, `delete_all`, unknown
  extension action): guard returns, Woo nonce passes via
  fallback, `edit_product` passes, all variations written —
  no 20% cap, no second confirm, no sale-date guard, no
  audit, no price history. This is the r6/r7 named attack,
  reopened.
- `grant_access_to_download` / `revoke_access_to_download`
  likewise: grant any downloadable product on any
  unpaid/refunded order, revoke any permission by id, no
  audit.
- `remove_order_item` on a paid order: priority-0 skipped;
  Woo restores stock (`_reduced_stock` zeroed, item saved)
  and writes the "Deleted" note before the layer-2 delete
  hook throws — stock/document change persists, exactly the
  r7 §3.2 side-effect shape. Other order-item/refund/fee
  surfaces lose their clean 403 + audit; layer-2 hooks still
  block most money writes there (refund creation, negative
  fee, save-items, coupon apply, note delete via
  `pre_delete_comment`), which is why this is −0.30 and not
  more.

Fix: mirror the fallback chain exactly in
`WooRequestParse::nonce()` (field if `isset`, else
`_ajax_nonce`, else `_wpnonce`; delete-meta's no-arg
`check_ajax_referer` is the pure fallback chain), or prove
the nonce by calling `check_ajax_referer($action, $field,
false)` itself. Regression + live probes: bulk set-price/
sale/schedule, download grant/revoke, remove paid item —
each with `security` omitted and the valid nonce in
`_wpnonce` and in `_ajax_nonce` — 403, zero change incl.
stock/notes/audit. **Until that probe passes, seller = NO.**

### 3.2 REST effective-id source: body `id` overrides route id (−0.05) — source proven

`MetaCapGuard::restOrderPayloads` (`:1319-1338`) judges the
**route** id for single update and only the **update**
bucket for batch. Woo acts on the **effective** id:
`prepare_object_for_database` reads
`absint($request['id'])` (orders controller `:111`), and
WP REST parameter precedence is JSON > POST > GET > URL
(`class-wp-rest-request.php:426-486`), so a body `id` wins
over the route id. `update_item` likewise loads
`get_object((int)$request['id'])`.

- `PUT /wc/v3/orders/{unpaid}` with body
  `{"id":{paid}, "meta_data":[{"id":<mid of _jaam_ row>,
  "key":"innocent","value":null}]}`: guard judges the
  unpaid order (mid unknown in its map → not guarded, probe
  2), Woo renames/deletes the paid order's `_jaam_` row.
  Same shape: nested line `_reduced_stock`, line
  `name`/`tax_class` swap (layer-2 identity explicitly
  excludes name/tax_class, `OrderIdentityGuard.php:276-283`)
  persist on the paid order with no clean 403.
- `POST /wc/v3/orders` and `POST /wc/v3/orders/batch`
  `create:[{"id":{paid}, …}]`: guard has no payload for
  create at all (`restOrderPayloads` returns `[]` / update
  only); Woo prepares `new WC_Order({paid})` and saves over
  the paid order. Money-total cuts still hit layer-2;
  meta id-form / line-meta / name / tax_class do not.
- Negative batch/body id is **not** a bypass (Woo
  `update_item` loads `(int)-id`, invalid-id 400 before
  save) — checked, no deduction for that shape. Product/
  coupon/variation pre-insert guards judge the prepared
  object's own id, so body-id override is judged correctly
  there — checked.

Fix: judge the effective id (`params['id']` when present,
else route id) for single, batch update **and** create; or
reject any payload whose body id differs from the route id
and any create carrying an existing order id. Live probes:
all three shapes with meta id-form + line meta + name swap,
403, paid-order hash unchanged.

### 3.3 Sale-date named-timezone truncation divergence (−0.02) — probe proven

`SaleDateClock::parseFormBound` (`:135-159`) special-cases
offset/Z to the UTC date but takes the site-local date for
every other form. Woo truncates with
`date('Y-m-d …', strtotime($text))` under PHP-default UTC
for **all** forms, then the setter reads that date
site-local. A from-bound naming a timezone ahead of UTC —
`2026-12-20 01:00 Asia/Tehran` — is judged by the guard as
2026-12-20 00:00 Tehran but stored by Woo as 2026-12-19
00:00 Tehran: a 24h deep-sale expansion the guard calls a
shrink (probe 3). Relative strings (`tomorrow`, `+1 day`)
near Tehran midnight diverge the same way. Naive and
offset/Z forms are exact (diff 0, E live). Fix: mirror Woo
literally — `gmdate('Y-m-d', strtotime($text))` under UTC
for the truncated date — or refuse non-naive/non-offset
forms for a seller. Live probe the named-tz from-bound.

### 3.5 REST rejection audit before proof, un-rate-limited (−0.02)

`guardRefundRest` runs at `rest_pre_dispatch`, before Woo's
permission check and before any REST nonce/cap proof, and
`rejectRefund('rest')` / paid-reduction rejection use
`recordRejection`, not the rate-limited variant
(`MetaCapGuard.php:615-625,1060-1072,1138-1144`). An
unauthenticated client can POST `/wc/v3/orders/{id}/refunds`
(or a paid-reduction payload) repeatedly and write one audit
row per request — audit-table spam/DoS, the exact failure
the AJAX rate-limit was built to prevent. No money moves.
Fix: rate-limit REST rejections with a constant object id
(as AJAX refund does), and/or only audit after an
authenticated order-editing actor is proven.

### 3.6 Lease/download/rollback residuals (−0.02 total)

- Lease heartbeat bounds overlap to one hanging writer call
  (documented, `BulkPriceBatch.php:661-669`), and the
  unconditional `save()` REPLACE can still overwrite a
  CAS winner if the renew→save window itself hangs past
  the lease. Theoretical, manager/system. (−0.005)
- Download grant success audit still precedes Woo's actual
  insert: granting a product whose files already have
  permissions inserts nothing in Woo but writes
  `download_access_granted`. False-success row, no money.
  (−0.005)
- All-conflict rollback terminal transition writes **no
  audit row** (`BulkPriceBatch.php:1124-1148`): a ≤25-row
  all-conflict rollback silently moves `applied →
  rollback_blocked` and manufactures the window-exempt
  retry right; the eventual retry success is audited, the
  exemption-creating step is not. (−0.01)

### 3.7 Enumeration naming residual (−0.01)

Threat-model §2.1 still does not literally name
`do_ajax_product_import`, `do_ajax_product_export`,
`hide_notice`, `check_refund_fix_needed`,
`add_dismissed_marketplace_suggestion`,
`dismiss_product_usage_notice`,
`remind_later_product_usage_notice`,
`json_inbox_notifications_search`, or `heartbeat_received`.
Verified in Woo source: import/export need
`import`/`export`, hide-notice/refund-fix need
`manage_woocommerce`, the dismissals write only the actor's
own user-meta. No seller money surface; deduction is for
the "75/75 literal" claim not surviving a full
`wp_ajax_woocommerce_*` registration sweep. Name them with
their cap verdicts and this closes.

### 3.8 Unchanged residuals from r7 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.9 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`
(`CouponCapGuard.php:15`), fail-closed, message names the
cap; source remains the owner's decision. Judged exactly
as r7, not double-counted as new, does not change the
seller verdict.

Total: 0.30 + 0.05 + 0.02 + 0.02 + 0.02 + 0.01 + 0.08 +
0.02 = **0.52**. Documentary **9.48**.

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r7: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.9, not again here).

## 5. Minimum fix before seller role / commit

1. **Nonce fallback mirror** (§3.1): `WooRequestParse::nonce`
   implements WP's exact chain (or guards call
   `check_ajax_referer(..., false)`), regression tests for
   omitted-field + `_wpnonce`/`_ajax_nonce` on bulk,
   download grant/revoke, order-item, refund, fee,
   delete-refund/note, order-meta. Live seller probes in
   those shapes, zero-change by hash incl. stock/notes/
   audit. (Returns 0.30; alone flips the seller verdict if
   live-proven.)
2. **REST effective id** (§3.2): judge body-id-or-route-id
   for single/batch-create/batch-update, or reject id
   mismatch + create-with-existing-id. Live probes meta
   id-form / line meta / name swap in all three shapes.
   (Returns 0.05.)
3. Sale-date truncation literal mirror or refuse named-tz/
   relative forms (§3.3), live probe. (Returns 0.02.)

Items 1+2+3 with live zero-change probes put documentary at
≈9.85 and flip seller to YES (G2/T56 owner items still
separate; no gate pass claimed). Until then: **seller NO,
commit NO**, `jaam_shop_manager` not for a real site, G2
red/unsigned. The probe matrix must henceforth include, for
every guarded surface, the crafted field-name and
parameter-source shapes — omitted nonce field, renamed
nonce field, body-vs-route id, create-with-id — not only
crafted values.
