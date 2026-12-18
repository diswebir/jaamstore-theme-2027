# Phase 2 confirmation audit r18 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-17 A+C+E. Read: `audit-round-17/security.md`
(my r17: 9.89 documentary / 9.69 combined, seller YES, commit
YES incomplete checkpoint), `audit-round-17/synthesis.md`
(avg 9.69125, 4/4, sync queue not bound on every named surface
= P1/P4/quick/bulk, PM doc defects, perf costs, QA witnesses),
`fix-round-17/A.md` (unified sync queue form/REST/quick/bulk,
exact-restore parent skip ordering fix, PHPUnit 701/9550),
`fix-round-17/E-integration.md` (live 41/41, GW20 spent, gate
0.55, load 7.30, RestDispatchGuard 1260). No code edited,
nothing committed/pushed; this file is the only output. Live
WP was not run by this auditor; E's live matrix was judged,
and the sync queue was re-attacked as an attack surface by
the auditor's own probe (`/tmp/sec-r18-probe.php`, reusing
the r17 unit harness: guard → simulated Woo save → record/
shutdown/flush) against the shipped code: **18 pass / 4 fail**
— all 4 fails are one proven defect (§3.1, REST create);
the conversion-away retained shape was probed and judged
residue-only, not a seller defect (§1).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.79 / 10**
  (deductions 0.21, §3). r17: 9.89; **delta −0.10**
  (new proven defect §3.1: REST/batch/analytics **create**
  of a grouped parent never binds the sync queue — id 0 at
  pre-insert — so Woo's raw create sync plants a draft/
  private child's price in the published parent's `_price`
  rows + lookup, seller+admin, zero audit; every update
  surface re-attacked held, §1–§2).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.59 / 10** (r17: 9.69; delta −0.10).
- **Seller role safe on a real site: NO, explicitly.**
  `jaam_shop_manager` can publish a grouped parent via
  REST create (incl. batch create and the wc-analytics
  namespace, same controllers/hooks) with
  `grouped_products=[published 900k, draft/private 50k]`
  and the draft/private price stands as the parent's
  filter/sort/REST min price (rows `["50000","900000"]`,
  lookup min 50000) with zero audit until some later
  routine parent save happens to resync it. That is the
  exact P1 integrity defect r17 was ordered to close on
  every named surface, surviving on the create branch.
  It is filter/REST price integrity, not purchasable
  money (grouped parent and draft child are not buyable),
  which is why the deduction is 0.10 not more. Admin
  stands as trusted actor but has the identical create
  hole (truth defect, §3.1). All update surfaces held
  seller+admin (§1).
- **Commit / phase-2 checkpoint from security: NO** — a
  proven fixable defect remains in security scope, so the
  standing rule (average >9.5 **and** no proven fixable
  defects) is not met from security regardless of the
  average. When §3.1 is fixed and re-audited, commit only
  as the explicitly-incomplete local checkpoint (G2 red
  unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW20 spent, T58 open,
  T56 undecided, GW8 1.10 + GW21 0.75 incl.
  RestDispatchGuard 1260-line split debt, no push).
  G2/T56 remain separate owner items (§4); no gate pass.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (701 tests, 9550 assertions)** — matches A/E exactly.
- Own probe, seller+admin unless stated, grouped/variable
  parents with published 900k/950k children and draft/
  private/trash/pending/self/variation/non-product/
  wrong-parent 10k–50k poison children:
  - **REST create grouped (FAIL, §3.1)**: routine branch
    (`type=grouped`, no price keys) and priced branch
    (`regular_price` posted, first-pricing) both leave
    `pendingSyncHealIds()=[]` at pre-insert (id 0:
    `syncNeeded(0,…)` false, `bindSyncHeal(0,…)` no-op);
    simulated Woo create (raw sync rows
    `["50000","900000"]`) + `recordProductRest(creating)`
    leaves rows `["50000","900000"]`, audit `[]` —
    seller and admin. Pinned Woo grouped data store
    confirms the live shape: create →
    `update_post_meta(force)` → `handle_updated_props` →
    `update_prices_from_children` over raw `_children`
    with no status check, lookup written from those rows.
    Form create contrast passes: the auto-draft id exists,
    queue binds `[id]`, record heals exact
    `["900000","900000"]`.
  - **Update surfaces all held**: REST no-type
    `grouped_products` incl. private child (batch-update
    item shape), `meta_data[_children]` plant incl. draft
    child (Woo applies meta, raw syncs, record resyncs
    exact `["900000","950000"]`, zero audit),
    `meta_data[_price]` plant refused pre-insert 403,
    poison child shapes (self/variation/non-product/
    trash/pending) and wrong-parent variation excluded
    exact on routine no-type REST.
  - **Dispatch surfaces**: seller abilities
    `product-update`/`product-create` run, wc/v1 product
    PUT, `/WC/V1/PRODUCTS/batch`, wc/v1 variations batch
    all refused audited 403 at dispatch — no sync-queue
    bypass there. wc-analytics batch passes dispatch to
    the same v3 item guard (correct: update items bind
    and resync; **create items inherit §3.1**).
  - **Price-refused saves still syncing — no leak**:
    quick-edit deep cut refused on grouped parent with
    poison rows pre-planted → shutdown sync exact
    `["900000","950000"]`, retained sale dates exact
    after the priority-999 exact-restore flush (ordering
    fix holds: flush does not clobber multi-row `_price`,
    dates restore exact), refusal the only audit. Bulk
    price-refused seller on variable parent with private
    cheap variation → rows `["900000"]`, refusal only.
    Form type-clear beside a same-save children change
    adding a draft cheap child → retained meta purged,
    rows exact, draft price never stands. Sync writes
    only validated child truth; a refused price is never
    what sync writes, because sync never reads posted
    prices — it re-derives from published children.
  - **Conversion + sync**: simple→grouped form judged
    clear, queue bound, final-type re-proof drops/stands
    correctly with rows/meta exact; grouped→simple REST
    allowed-band price stands single-row exact with
    audit. Grouped→simple no-keys with retained meta
    resurfaces the retained price unjudged — probed for
    a seller plant path and **not** a seller defect:
    quick-edit planting retained 1M/500k on a grouped
    parent is refused (`new_sale_deep_discount`, first-
    sale judging), REST no-type priced plant is refused
    by the substitute guard; only allowed-band/admin/
    pre-purge residue can resurface, as judged since r13.
    Not deducted, not new.
  - **Stale/poison queue rows**: a sync entry left by a
    failed save is superseded by the next judged guard
    for that id (explicit-simple form save clears it);
    a guardless landing writes only exact validated rows
    — the accepted r16/r17 stale rule holds and cannot
    be weaponised to plant a price.
  - **CSV**: the seller-reachable CSV is the panel price
    CSV (`bulk_prices`/`jaam_edit_prices` gated, preview/
    apply batch writer); it writes regular/sale props
    through the judged batch path and has no children/
    `_price`-row surface — no draft-child plant shape
    found there. Woo's own product importer needs
    `manage_woocommerce`, absent from the closed seller
    matrix. Child repriced via batch/CSV leaves the
    parent stale until the next routine parent save —
    the merchant-accepted Woo-parity residual, unchanged.
- E live matrix judged: valid for every shape r17
  demanded (P1/P4/quick/bulk/stale-reprice seller+admin
  exact rows/lookup zero audit, refusal-only audit on
  price-refused quick/bulk incl. exact-restore ordering,
  empty-validated stays empty, simple queues nothing,
  padded dates-only/form-heal/type-clear regressions,
  restored home 200, 6 products, marker removed).
  Disclosed residuals accepted: P1 PUT response body
  carries the pre-sync object price while stored rows/
  lookup/GET are exact (response-body staleness, not a
  stored-price plant; not deducted). E did not probe
  REST **create** of a grouped parent — the gap §3.1
  lives in; 41/41 stands for what it covered.

## 2. r17 defects: verified fixed (credit, with evidence)

- **Sync resync not bound on update surfaces (r17
  synthesis #1)** — unified queue bound form/REST
  (routine incl. no-type `grouped_products`/title-only,
  priced-allowed), quick and bulk in every branch
  (title/status, non-price, price-refused) with shutdown
  record, final type re-proved at apply, validated
  `applySyncedPrice` only, retained-meta purge stays on
  the type-clear queue. Probe §1 (meta_data plant, batch
  update, poison shapes, refused quick/bulk, stale
  queue) + E live 1–12. **Closed for updates**; the
  create branch is §3.1, a distinct unbound branch of
  the same seam, not a regression of these.
- **Ordering flush clobber (fix-r17 A §1)** —
  `queueExactRestore` leaves grouped/variable `_price`
  to the sync queue (`price=null` sentinel, persisted-
  type proof), dates restore exact at flush 999 after
  the shutdown sync. Probe quick-refused shape + E live
  probe 7. **Closed seller+admin.**
- **Perf guards / QA witnesses (r17 synthesis #3/#4)** —
  explicit-simple fast reject, consume-on-type-clear,
  meta-prime-validated-only, four witness mutations red
  per A; suite re-run green personally. No security
  regression from the fast reject: explicit-simple is
  the conversion-away shape probed in §1 (residue-only).
  **Closed.**

## 3. Deductions (documentary/executable, total 0.21)

### 3.1 NEW: REST create grouped parent plants draft/private child price (−0.10)

`guardProductRest` binds the sync queue against the
pre-insert id, which is 0 on create: `syncNeeded(0,…)`
returns false and `bindSyncHeal(0,…)` queues nothing, in
both the routine branch (`PricingHooks.php:2046`) and
the priced-allowed branch (`:2081`). `recordProductRest`
then applies queues for the real new id, where nothing
is pending. Woo's grouped create raw-syncs `_children`
with no status check, so a seller (or admin) publishing
a grouped parent with a draft/private cheap child
plants that price in `_price` rows + lookup min, zero
audit, standing until a later routine parent save
resyncs it. Same for batch create items and the
wc-analytics namespace (same controllers/hooks).
Variable create does not share it (Woo syncs visible
children only); form create does not share it (auto-
draft id binds). Probe §1: seller+admin, routine+priced,
rows `["50000","900000"]` stand, audit `[]`.
Fix seam: in `recordProductRest`, when creating (or
whenever no queue entry exists for the final id), bind
+ apply the sync for the final id if its persisted type
is grouped/variable — or queue a pending-create flag in
the guard consumed by record — seller+admin, zero audit,
exact validated rows/lookup, empty-validated stays
empty; regressions for REST create, batch create item
and analytics create shapes, plus E live seller+admin
create probes. Until then seller safe is NO (§Score).

### 3.2 Unchanged lease/download residuals (−0.01)

As r9–r17: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.3 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.4 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r17, not double-counted.

Total: 0.10 + 0.01 + 0.08 + 0.02 = **0.21**.
Documentary **9.79** (r17 9.89, **−0.10**: create-branch
sync gap; r17 update-surface defect closed, no credit
double-counted — r17 security had already scored seller
YES on the update evidence, so the create hole is a
straight deduction from that position).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r17: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.4, not again here). Combined **9.59**
(r17 9.69, −0.10). GW20's live proof stands for update
surfaces; §3.1 is a code defect, not an owner item, and
it blocks the checkpoint on its own — owner items
additionally block any gate-pass claim, which nobody
makes.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: NO** from
  security, explicitly — solely for §3.1: REST/batch/
  analytics **create** of a grouped parent plants a
  draft/private child's price as the published parent's
  filter/REST min price, zero audit. Every update
  surface (form/REST/batch/quick/bulk/meta_data),
  dispatch surface (abilities/wc-v1 refused, analytics
  item-guarded), price-refused sync, conversion, stale-
  queue and ordering shape re-attacked held seller+admin.
- **Commit checkpoint: NO** from security — micro-fix
  r18 required for §3.1 (bind/apply sync on create in
  `recordProductRest` or pending-create flag; regressions
  + live seller/admin create, batch-create and analytics
  shapes), then confirmation audit r19. After that,
  local explicitly-incomplete checkpoint only (G2 red
  unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW20 spent, T58 open,
  T56 undecided, GW8 1.10 + GW21 0.75 incl.
  RestDispatchGuard 1260-line split/cap debt before
  phase-3 code, no push).
- Probe-matrix lesson, tenth round running: the unified
  queue was bound on every named **update** surface and
  the matrix still missed the trigger-absent variant —
  create, where the id the queue keys on does not exist
  yet at guard time. Every queue keyed by entity id
  needs a create-branch shape (id 0 → real id) in the
  matrix from now on, beside the spelling-variant and
  trigger-absent shapes that caught r16/r17.
