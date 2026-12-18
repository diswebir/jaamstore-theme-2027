# Phase 2 confirmation audit r19 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-18 A+C+E. Read: `audit-round-18/security.md`
(my r18: 9.79 documentary / 9.59 combined, seller NO, commit NO
— REST/batch/analytics create of a grouped parent never bound
the sync queue), `audit-round-18/synthesis.md` (avg 9.68375,
create sync + variation-under-grouped + response body + PM doc
+ QA witnesses), `fix-round-18/A.md` (`bindRestCreateSync` in
`recordProductRest`, variation-under-grouped shutdown-11
resync, `refreshRestPrice`, PHPUnit 710/9788),
`fix-round-18/E-integration.md` (live 11 probe groups, GW22
spent, gate 0.55, load 7.30, RestDispatchGuard 1443). No code
edited, nothing committed/pushed; this file is the only
output. Live WP was not run by this auditor; E's live matrix
was judged, and every seller plant shape named for r19 was
re-attacked by the auditor's own probe
(`/tmp/sec-r19-probe.php`, reusing the r18 unit harness:
guard → simulated Woo save/raw sync → record/shutdown):
**53 pass / 0 fail** (§1).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.89 / 10**
  (deductions 0.11, §3). r18: 9.79; **delta +0.10** (the
  §3.1 create-branch defect is closed on every create shape
  probed seller+admin — single routine/priced, batch item,
  wc-analytics item, `meta_data[_children]`, empty-validated,
  variable — with exact rows/lookup/response price and zero
  audit, §1–§2; the variation-under-grouped and response-body
  defects from the r18 synthesis are likewise closed with no
  security regression, and no new seller plant shape was
  proven among delete/trash/duplicate/import/abilities/wc-v1).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.69 / 10** (r18: 9.59; delta +0.10).
- **Seller role safe on a real site: YES, explicitly.**
  `jaam_shop_manager` can no longer plant a draft/private
  child's price as a published grouped parent's filter/sort/
  REST min price on any parent-side surface: create (single/
  batch/analytics, routine/priced/`meta_data`), update
  (form/REST/batch/analytics/quick/bulk/`meta_data`), and the
  variation-under-grouped deferred-sync re-poisoning all end
  in exact validated rows + lookup + response price, zero
  audit on heal, refusal-only audit on refused shapes (§1).
  The remaining ways a parent min can be stale are the
  accepted child-side Woo-parity residual (child reprice/
  unpublish/trash alone does not resync the parent; the next
  routine parent save on any named surface heals exact —
  probed, §1F) and admin-only raw surfaces (wc/v1, abilities,
  Woo CSV importer, duplicate — all cap-closed to the seller,
  §1D–E), neither of which is a seller plant under the
  standing rulings. Admin, the trusted actor, has the same
  create/update/variation holes closed (§1, admin shapes).
- **Commit / phase-2 checkpoint from security: YES, as the
  explicitly-incomplete local checkpoint only** — no proven
  fixable defect remains in security scope, so the standing
  rule (average >9.5 **and** no proven fixable defects) is
  met from security subject to the r19 average. Label: G2
  red unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW22 spent, T58 open, T56
  undecided, GW8 1.10 + GW21 0.75 incl. RestDispatchGuard
  1443-line split/cap debt (PricingHooks headroom 3) before
  phase-3 code, no push. G2/T56 remain separate owner items
  (§4); no gate pass.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (710 tests, 9788 assertions)** — matches A/E exactly.
- Own probe (53/0), seller+admin unless stated, grouped
  parents with published 900k/950k children and draft/private
  50k poison children, Woo raw sync simulated as
  `["50000","900000"]` rows + response price `50000`:
  - **Create (r18 §3.1 shapes)**: single routine, single
    priced (`regular_price` posted), batch-create item,
    wc-analytics create item (dispatch passes both batch
    routes to the per-item guard for the seller), and
    `meta_data[_children]` create all end rows
    `["900000","900000"]`, lookup 900000/900000 onsale 0,
    response price `900000`, queue consumed, zero audit —
    seller and admin. `meta_data[_price]` create: seller
    refused pre-insert 403 audited; admin create heals exact
    rows/response. Empty-validated grouped create (draft
    child only) purges to rows `[]`, lookup null/null,
    response `''`, zero audit; priced variable create purges
    the planted row to empty, response `''` — seller+admin.
  - **Update `meta_data`/batch/analytics**: `meta_data
    [_children]` plant incl. draft child and batch/analytics
    update-item `grouped_products` incl. draft child both
    resync exact `["900000","950000"]` with response price
    `900000` (not the pre-sync `50000`), zero audit,
    seller+admin; seller `meta_data[_price]` update refused
    403 audited, rows untouched.
  - **Variation under grouped parent**: save, force-delete
    and trash (object delete — pinned `WC_Data::delete()`
    fires `woocommerce_pre_delete_product` for both) each
    queue exactly one shutdown entry at **priority 11**;
    after Woo's deferred raw sync (10) re-poisons rows to
    `["50000","950000"]`, the priority-11 resync lands exact
    `["900000","950000"]` + lookup min 900000, zero audit —
    seller and admin. Aborted delete (non-null check) queues
    and registers nothing; variation under a variable parent
    queues nothing (no double scan, Woo distinct-row parity).
    E live concurs: variation create seller+admin exact after
    shutdown, admin REST update/delete exact, seller REST
    update/delete 403 fail-closed (singular caps the seller
    lacks) with parent exact, seller form-ajax save/remove
    exact — and the queue seam probed here heals even if a
    seller batch-delete item ever landed.
  - **Dispatch surfaces (seller)**: abilities
    `product-create`/`product-update`/`product-delete` and an
    unknown `coupon-create` ability, upper-case ability
    spelling, wc/v1 product POST/PUT/DELETE, wc/v1 batch,
    wc/v1 nested variations POST/DELETE/batch and wc/v1
    coupons batch — all refused audited 403 at dispatch.
    Readonly `products-query` passes; wc/v3 + wc-analytics
    product/variation batch pass to the per-item guard/caps
    (correct: those items are judged/healed, §1 create/
    update/variation shapes).
  - **Duplicate / import (seller reachability)**: the closed
    seller cap matrix (`CapabilityMatrix::seller_caps()`)
    holds neither `manage_woocommerce` (pinned Woo duplicate
    action capability) nor `import` (pinned Woo importer
    requires `edit_products` + `import`) nor `manage_options`
    (settings import) — duplicate and Woo/settings import are
    cap-closed to the seller, admin-trusted residuals only.
    The seller-reachable panel price CSV has no children
    surface: a `grouped_products` column is a `bad_header`
    refusal with zero changes; a normal price row goes
    through the judged batch path. Defence in depth probed:
    an admin duplicate landing draft with poisoned copied
    rows `["50000","900000"]` and a draft child listed, then
    published by the **seller** via routine REST, heals exact
    `["900000","900000"]` + response `900000`, zero audit —
    the publish save binds the sync like every parent save.
  - **Delete/trash of parent/child**: trashing the grouped
    parent removes it from filter/REST (seller trash is
    `edit_products`-mapped and `product_trashed`-audited,
    permanent delete denied); no plant shape there. Child-
    side shapes probed as INFO and judged the accepted
    residual, not a defect: unpublishing the cheap published
    child alone leaves parent rows `["50000","900000"]`
    standing with nothing queued (exactly the child-reprice
    Woo-parity stale state merchant-accepted since r17/r18,
    wp-woo r18 §4 "child publish/reprice alone"), and the
    next routine parent save heals exact `["900000",
    "900000"]`. No parent-side save actively writes the
    invalid row in this shape, unlike every defect closed
    r14–r18; not deducted, consistent with prior rounds.
- E live matrix judged: valid for every shape the r18
  synthesis demanded (create/batch/analytics priced +
  `meta_data[_children]` + empty-validated, variation-under-
  grouped create/update/delete/form + variable control,
  PUT/batch/analytics response body 900000, P4/quick/bulk
  spot, refused-shape refusal-only audit, restored home 200,
  6 products, marker removed), seller+admin, exact rows/
  lookup/response, zero audit on heal. Disclosed harness
  corrections (seller variation REST 403 fail-closed, form
  second-confirm, refused-priced stale rows by design) are
  consistent with the probe seams above; no live-found code
  defect, and none found by this auditor either.

## 2. r18 defects: verified fixed (credit, with evidence)

- **REST create grouped parent sync (r18 security §3.1,
  synthesis #1)** — `bindRestCreateSync`
  (`RestDispatchGuard.php:448`) binds the unified sync for
  the final id in `recordProductRest`
  (`PricingHooks.php:2214`) before queues apply, independent
  of which guard branch ran; canonical re-read type with
  persisted-type re-proof at apply, empty-validated purges
  to empty, zero audit. Probe §1 create shapes (8 route/
  branch/actor shapes + `meta_data` + empty/variable) + E
  live 1–4. **Closed seller+admin; +0.10 returned.**
- **Variation save/delete under grouped parent (synthesis
  #2)** — `queueGroupedParentSync` on
  `woocommerce_after_product_object_save` +
  `queueGroupedParentSyncOnDelete` on
  `woocommerce_pre_delete_product`, one shutdown-11
  registration per parent, after Woo deferred raw sync (10),
  before exact-restore flush (999); variable parent and
  parentless products fast-reject. Probe §1 variation
  shapes (save/delete/trash/aborted/variable) + E live 5–7.
  **Closed seller+admin** (seller REST variation write stays
  cap-denied fail-closed; form path exact).
- **PUT/batch/analytics response-body price (synthesis
  #3)** — `refreshRestPrice` (`RestDispatchGuard.php:487`)
  refreshes the grouped/variable object's price prop from
  final stored rows in the insert hook, covering single/
  batch/analytics create+update; simple/variation untouched,
  no `rest_prepare` read tax. Probe §1 response price
  `900000`/`''` on every create/update shape + E live 8–9.
  **Closed; stored/lookup/GET/response now agree.**
- **QA witness gaps (synthesis #5)** — four distinct
  assertions with red mutations per A; suite re-run green
  personally (710/9788). No security regression from the
  witnessed binds. **Closed.**

## 3. Deductions (documentary/executable, total 0.11)

### 3.1 Unchanged lease/download residuals (−0.01)

As r9–r18: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.2 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.3 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r18, not double-counted.

Total: 0.01 + 0.08 + 0.02 = **0.11**.
Documentary **9.89** (r18 9.79, **+0.10**: create-branch
sync defect closed; variation/response closures restore
synthesis defects security had not separately deducted, so
no double credit).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r18: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.3, not again here). Combined **9.69**
(r18 9.59, +0.10). GW22's live proof stands; owner items
block any gate-pass claim, which nobody makes, but no
longer block the explicitly-incomplete checkpoint from
security.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security, explicitly — create/batch/analytics/`meta_data`
  grouped-parent plants, update-surface plants,
  variation-under-grouped deferred re-poisoning, and
  response-body staleness are all closed seller+admin with
  exact rows/lookup/response and zero/refusal-only audit;
  abilities/wc-v1 writes refused at dispatch; duplicate and
  Woo/settings import cap-closed to the seller; panel CSV
  has no children surface. Accepted residuals only:
  child-side reprice/unpublish/trash stale parent until the
  next routine parent save (Woo parity, merchant-accepted),
  admin-only raw surfaces, §3 standing residuals.
- **Commit checkpoint: YES** from security — local,
  explicitly incomplete only (G2 red unsigned, accepted 0%,
  ledger 28/33/1, remaining 6.75+0.55 gate, GW11 0.10 open,
  GW22 spent, T58 open, T56 undecided, GW8 1.10 + GW21 0.75
  incl. RestDispatchGuard 1443-line split/cap debt and
  PricingHooks headroom 3 before phase-3 code, no push),
  subject to the r19 average clearing 9.5 with no other
  persona's proven defect standing.
- Probe-matrix lesson, eleventh round: the create-branch
  shape (id 0 → real id) and the deferred-sync shape
  (shutdown ordering 10 → 11 → 999) are now in the matrix
  beside spelling-variant and trigger-absent shapes; both
  held on first re-attack, including the adjacent
  delete/trash/duplicate/import surfaces the fix did not
  name.
