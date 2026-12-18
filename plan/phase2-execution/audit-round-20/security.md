# Phase 2 confirmation audit r20 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-19 A+C+E. Read: `audit-round-19/security.md`
(my r19: 9.89 documentary / 9.69 combined, seller YES on the
shapes I probed, commit YES), `audit-round-19/synthesis.md`
(avg 9.69, 4 YES / 4 NO, seller NO overall — queue-consume
leak, grouped-child trash/restore/delete never resyncing the
parent, seller permanent force/batch delete, test isolation,
PM/QA items), `fix-round-19/A.md` (shutdown-11 re-bind +
conversion registration + quick/bulk priority 11, child-event
reverse-`_children` resync, dispatch force/batch refusal,
seed 42424242 green, PHPUnit 718/10092),
`fix-round-19/E-integration.md` (live 70/70, REST-restore
status-transition seam found live and fixed, GW23 spent,
gate 0.55, load 7.30, RestDispatchGuard 1830/41, GW21
repriced 0.95, PHPUnit 718/10102), `fix-round-19/C.md`
(GW23 pricing/doc mirrors). No code edited, nothing
committed/pushed; this file is the only output. Live WP was
not run by this auditor; E's live matrix was judged, and
every r19-synthesis seller shape was re-attacked by the
auditor's own probe (`/tmp/sec-r20-probe.php`, unit harness:
dispatch guard → child/status events → simulated Woo
shutdown-10 raw sync → shutdown-11 resync): **227 pass /
0 fail** (§1).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.89 / 10**
  (deductions 0.11, §3). r19: 9.89; **delta ±0.00** (the
  three r19-synthesis defects — consume leak, child
  trash/status, force/batch delete — are closed on every
  shape probed seller+admin with exact rows/lookup, zero
  audit on heal/resync and refusal-only audit on refused
  shapes, §1–§2; but security had not separately deducted
  them in r19 — architect/QA/WP-Woo had — so their closure
  restores the seller verdict without double credit, exactly
  as the r18 variation/response closures were treated in
  r19. No new seller plant shape was proven).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.69 / 10** (r19: 9.69; delta ±0.00).
- **Seller role safe on a real site: YES, explicitly.**
  `jaam_shop_manager` can no longer (a) permanently delete
  any product/coupon/variation — single force-delete and
  batch delete are refused audited 403 at dispatch on every
  Woo route spelling probed, trash/restore preserved, and
  the one non-Woo route (`wp/v2/product/{id}`, singular)
  is blocked + audited by the `pre_delete_post` backstop
  (§1A); (b) leave a grouped parent's filter/sort/REST min
  stale by trashing, unpublishing, restoring, republishing
  or (admin) force/batch-deleting a grouped child — every
  child event queues the shutdown-11 reverse-`_children`
  resync to exact validated rows + lookup, zero audit
  (§1B); or (c) re-poison exact parent rows through the
  queue-consume leak — the shutdown-11 registration
  re-binds before apply, so a later same-request parent
  save consuming/stale-clearing/type-clearing the entry no
  longer neuters the resync after Woo's shutdown-10 raw
  sync (§1C). This closes the r19 synthesis seller-NO.
  Remaining stale-parent shapes are the accepted residuals
  only: child reprice alone (Woo parity, next routine
  parent save heals exact — probed), admin-only raw
  surfaces, the disclosed LIMIT-250 reverse-lookup bound,
  and §3 standing residuals.
- **Commit / phase-2 checkpoint from security: YES, as the
  explicitly-incomplete local checkpoint only** — no proven
  fixable defect remains in security scope, so the standing
  rule (average >9.5 **and** no proven fixable defects) is
  met from security subject to the r20 average. Label: G2
  red unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW23 spent, T58 open,
  T56 undecided, GW8 1.10 + GW21 0.95 incl.
  RestDispatchGuard 1830-line/41-method split/cap debt
  (PricingHooks headroom 3) before phase-3 code, no push.
  G2/T56 remain separate owner items (§4); no gate pass.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (718 tests, 10102 assertions)** — matches E exactly
  (A 718/10092 + E's 10 status-transition assertions).
- Own probe (227/0), seller+admin unless stated, grouped
  parents with published 900k/950k children and a draft 50k
  poison child listed, Woo raw sync simulated as
  `["50000","950000"]` rows + lookup min 50000:

  - **A. Force/batch delete, all routes (seller refused
    audited 403, admin passes)**: single `DELETE ?force`
    on wc/v1, wc/v2, wc/v3, wc/v4-spelling, wc-analytics,
    upper-case route, coupons (v2/v3/analytics), nested
    variations (v3/analytics), leading-zero id, and an
    arbitrary-namespace suffix spelling (suffix-anchored
    guard) — all refused, one audit each, seller; admin
    all pass. Force spellings `true/1/'1'/'true'/'TRUE'/
    'yes'/'on'/' false'/'false '/['x']/2/-1/'0.0'` refused
    (`rest_sanitize_boolean` parity: only `'false'`/`'0'`
    strings are false); trash spellings
    `false/0/'0'/'false'/'FALSE'/''/null/[]` pass unaudited
    (trash/restore preserved). `_method`-override DELETE
    shape refused (WP sets the method before dispatch).
    Abilities `product-delete`/`product-create`/
    `coupon-delete`/unknown write refused audited;
    readonly `products-query` passes. Batch delete on
    v1/v2/v3/analytics/upper-case products, coupons and
    nested-variations batch routes refused audited seller,
    admin passes; delete-item shapes `[101]`, `['101']`,
    `['101abc']`, `[101.9]`, `[{id:101}]`, `[{id:'101'}]`,
    `[{id:101,force:false}]` (Woo forces it anyway),
    associative `{id:101}`, `[0,101]`, `[-101]`, `[true]`,
    `[null,101]` all refused; no-op shapes `[]`, `[0]`,
    `['0']`, `[null]`, `[{id:0}]`, `[false]` pass
    unaudited. Batch create+delete refused whole (create
    items not created, per E live); batch update-to-trash
    passes dispatch (it is trash; child-event hooks
    resync, §1B). Non-Woo route: `DELETE
    /wp/v2/product/{id}?force=true` (product CPT is
    `show_in_rest`, singular base) passes the dispatch
    guard — probed as INFO — but `MetaCapGuard::
    preDeletePost` blocks the seller (`false` returned,
    `product_trash_rejected` audited, product stands;
    WP then answers its generic cannot-delete error, not
    the clean Persian 403) and meta-cap denies permanent
    delete of a trashed product and any coupon delete.
    Deletion safety holds on every route; the wp/v2 shape
    is the same accepted backstop shape A disclosed for
    Woo routes pre-fix, not a seller deletion path (§3.4).
  - **B. Child trash/status/delete plant (seller+admin)**:
    grouped child trash, permanent delete
    (`before_delete_post`), and publish→draft/private/
    pending/future transitions each queue exactly one
    shutdown-11 resync landing rows `["950000","950000"]`
    + lookup min 950000, zero audit; draft/private/
    pending/future→publish and trash→publish restore
    (untrash + REST status-PUT transition seam) land
    `["900000","950000"]` + lookup 900000, zero audit.
    Draft child draft→draft queues nothing and rows stand
    exact (50k never plants); child reprice alone
    (publish→publish) queues nothing — the accepted
    child-side Woo-parity residual — and the next routine
    parent save heals exact. Parent trashed: child event
    queues nothing, parent REST restore (trash→publish)
    and untrash-to-draft each own-sync exact. Grouped
    parent trashing resyncs a grandparent listing it.
    String-spelled `_children` in two parents: both exact,
    only-child parent purges to `[]` + lookup null.
    Crafted `_children` on a simple product, an
    index-position LIKE false positive (child 201 vs
    listed 1201), and a non-product child event queue
    nothing (non-product: no query at all). Raw
    `_children` spellings `[201.0,202]`, `['0201','202']`,
    `[' 201','202']` miss the reverse LIKE — probed as
    INFO: seller-unreachable, because Woo's
    `set_children` (`wp_parse_id_list`) normalizes every
    seller write (`grouped_products`, `meta_data
    [_children]`, form) to int ids and protected-meta
    surfaces are closed; only an admin/importer raw-meta
    write could persist such a spelling, an admin-trusted
    residual healed by the next parent save (§3.4).
  - **C. Queue-consume leak (seller+admin)**: variation
    save under grouped parent queues shutdown-11; then
    (i) routine parent save applies/consumes the entry
    (consumption asserted), (ii) refused save stale-clears
    it, (iii) type-clear apply consumes it, (iv) child
    event re-queues (deduped to the same registration)
    then parent save consumes — in every case after Woo's
    simulated shutdown-10 raw re-poison the shutdown-11
    closure re-binds and lands exact `["900000","950000"]`
    + lookup 900000, zero audit. Grouped→simple conversion
    and same-request parent deletion drop with rows
    untouched, nothing resurrects. Variable→grouped
    conversion registers the resync and lands exact;
    same-type grouped save queues no extra scan. Many
    events dedupe to one registration. Quick/bulk and
    variation-bulk record closures verified in source at
    explicit priority 11 (`PricingHooks.php:1882,1926`,
    `VariationBulkGuard.php:184`; `bindSyncQueue`
    registers through `queueShutdownSync`,
    `PricingHooks.php:1680`), after Woo 10, before the
    exact-restore flush 999 (`RestSaleDates.php:385`).
- E live matrix judged: valid for every shape the r19
  synthesis demanded (consume shapes reachable over HTTP —
  bulk variation+parent, products/batch refused/routine
  parent, conversion; child trash/REST-restore/unpublish/
  republish/force/batch-delete resync; seller
  force/batch/analytics/variations delete refusal with
  trash/restore preserved and admin unaffected; quick/bulk
  and create/P1 spot), seller+admin, exact rows/lookup,
  zero rejection audit on heal/resync, refusal-only audit
  on refused shapes, 70/70 final pass, restored home 200,
  6 products, marker removed. Disclosed harness shapes
  (generic `/batch/v1` Woo subrequests 400
  `rest_batch_not_allowed` — Woo routes do not opt in, so
  that consume shape is unit-locked only; products/batch
  variation items fail-closed per-item; seller conversion
  variation-delete backstop audits) are consistent with
  the probe seams above. E's live-found REST-restore
  defect (status PUT trash→publish fired no
  `untrashed_post`) was fixed in the same seam
  (`queueParentSyncOnStatusTransition`,
  `RestDispatchGuard.php:866`, wired
  `registerVariationParentSync:658` via
  `PricingHooks.php:72`) and is re-probed exact above for
  every publish-ness transition, not only restore.

## 2. r19 defects: verified fixed (credit, with evidence)

- **Queue-consume leak (synthesis #1)** —
  `queueShutdownSync` (`RestDispatchGuard.php:720`) is the
  one shutdown-11 registration seam; `applyShutdownSync`
  (`:773`) re-binds before apply (type-clear purge pending
  resyncs itself, one scan), final-type re-proof drops
  converted/deleted parents; conversion registration
  (`queueShutdownSyncOnConversion:754`); quick/bulk +
  variation-bulk closures at explicit 11. Probe §1C (4
  consume shapes × seller+admin + conversion/drop/dedupe)
  + E live 1–3,7. **Closed seller+admin.**
- **Grouped child trash/restore/delete (synthesis #2)** —
  `queueParentSyncOnChildEvent` (`:812`) on
  `wp_trash_post` + `before_delete_post`,
  `queueParentSyncOnUntrash` (`:839`, incl. restored-parent
  own sync), `queueParentSyncOnStatusTransition` (`:866`,
  E live seam: publish-ness change, trash entry excluded,
  creation transitions never queue); bounded verified
  reverse lookup `parentsListingChild` (`:916`, int +
  string spellings, LIMIT 250, PHP verification, trashed
  parents skipped). Probe §1B (trash/delete/4 unpublish/
  5 restore shapes × seller+admin + grandparent/two-parent/
  purge/false-positive controls) + E live 4–5.
  **Closed seller+admin** (LIMIT-250 bound disclosed
  residual, §3.4).
- **Seller permanent force/batch delete (synthesis #3)** —
  dispatch refusal in `guard` (`:173`, `forceFlag:251`
  sanitize parity, `batchDeleteCount:267` processed-items
  only), suffix-anchored + case-insensitive, coupons and
  nested variations included, audited 403 Persian,
  trash/restore preserved, admin unaffected;
  `pre_delete_post` backstop retained. Probe §1A (13 force
  routes + 12 truthy/8 falsy spellings + 9 batch routes +
  13 delete-item shapes, seller+admin, audit counts) +
  E live 6. **Closed seller+admin.**
- **Test isolation + QA witnesses (synthesis #4, #6)** —
  seed 42424242 green in A and E; suite re-run green
  personally (718/10102). No security regression from the
  witnessed binds. **Closed.**

## 3. Deductions (documentary/executable, total 0.11)

### 3.1 Unchanged lease/download residuals (−0.01)

As r9–r19: lease heartbeat bounds overlap to one hanging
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
exactly as r7–r19, not double-counted.

### 3.4 r20 residuals judged, not deducted

`wp/v2/product/{id}` force-delete reaches the
`pre_delete_post` backstop (blocked + audited, generic WP
error shape instead of the clean Persian 403); raw
`_children` float/leading-zero/padded spellings miss the
reverse LIKE (seller-unreachable — Woo setter normalizes,
protected meta closed; admin/importer raw write only,
next parent save heals); reverse-lookup LIMIT 250 bound
(A-disclosed; legit bundle counts far below); child
reprice alone stale until next parent save (merchant-
accepted Woo parity since r17). None is a seller plant or
deletion path; widening the dispatch refusal to the
singular wp/v2 base is a clean-shape improvement that can
ride the GW21 split, not a checkpoint blocker.

Total: 0.01 + 0.08 + 0.02 = **0.11**.
Documentary **9.89** (r19 9.89, **±0.00**: r19-synthesis
defects closed seller+admin, but security had not
separately deducted them, so no double credit — the
closure returns the seller verdict, not score).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r19: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.3, not again here). Combined **9.69**
(r19 9.69, ±0.00). GW23's live proof stands; owner items
block any gate-pass claim, which nobody makes, but do not
block the explicitly-incomplete checkpoint from security.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security, explicitly — permanent force/batch delete
  refused audited on every Woo route (trash/restore
  preserved, wp/v2 singular backstop-blocked + audited),
  grouped-child trash/unpublish/restore/republish/delete
  resyncs the parent exact at shutdown 11, and the
  queue-consume leak is closed by re-bind at fire, all
  seller+admin with exact rows/lookup and zero/refusal-only
  audit. Accepted residuals only: child-side reprice stale
  until next parent save (Woo parity), admin-only raw
  surfaces/spellings, LIMIT-250 bound, §3 standing
  residuals.
- **Commit checkpoint: YES** from security — local,
  explicitly incomplete only (G2 red unsigned, accepted 0%,
  ledger 28/33/1, remaining 6.75+0.55 gate, GW11 0.10 open,
  GW23 spent, T58 open, T56 undecided, GW8 1.10 + GW21 0.95
  incl. RestDispatchGuard 1830-line/41-method split/cap
  debt and PricingHooks headroom 3 before phase-3 code, no
  push), subject to the r20 average clearing 9.5 with no
  other persona's proven defect standing.
- Probe-matrix lesson, twelfth round: the r19 miss was
  surface enumeration (REST force flag invisible to
  meta-cap, child post-events with no hook, consumable
  queue entry) — all three shapes are now in the matrix
  beside spelling-variant, create-branch and
  deferred-sync shapes, and all held on first re-attack,
  including adjacent routes the fix did not name
  (wc/v4 spelling, arbitrary namespace, wp/v2 singular,
  associative/float/string batch items, future/pending
  status transitions, grandparent listing).
