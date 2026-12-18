# Phase 2 confirmation audit r21 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-20 A+C+E. Read: `audit-round-20/security.md`
(my r20: 9.89 documentary / 9.69 combined, seller YES, commit
YES), `audit-round-20/synthesis.md` (avg 9.7075, 6 YES / 2 NO,
no commit — WP non-canonical `_children` seller+admin plant:
scalar/float/leading-zero/padded `meta_data[_children]`
persisted verbatim, displayed/synced exact at plant, reverse
LIKE missed a later child trash/restore/delete/status, parent
stale low zero audit; RDG 1830/42 doc mirrors; batch-delete
message residual), `fix-round-20/A.md` (normalize persisted
`_children` canonical at the unified-sync seam + broaden
reverse query/verification, batch message, PHPUnit
724/10599, RDG 1830→1954/44), `fix-round-20/C.md` (doc
mirrors, GW24 0.50 priced), `fix-round-20/E-integration.md`
(live 120/120, GW24 spent, gate 0.55, load 7.30, GW21
repriced 0.95→1.00, entry 2.10). No code edited, nothing
committed/pushed; this file is the only output. Live WP was
not run by this auditor; E's live matrix was judged, and the
r20 defect plus adjacent spellings/surfaces were re-attacked
by the auditor's own probe (`/tmp/sec-r21-probe.php`, unit
harness over the real `RestDispatchGuard` seams with a
LIKE-faithful fake `$wpdb`): **193 pass / 0 fail** (§1).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.89 / 10**
  (deductions 0.11, §3). r20: 9.89; **delta ±0.00** (the r20
  synthesis defect is closed seller+admin on every plant
  spelling and child event probed, §1–§2, and the
  batch-message residual with it; but security had judged
  the raw-spelling shape a seller-unreachable residual and
  not separately deducted it in r20 — WP/Woo had — so its
  closure restores the overall seller/commit position
  without double credit, exactly as the r19 closures were
  treated in r20. No new seller plant, deletion or
  stale-parent shape was proven; the exotic legacy
  spellings that still miss the reverse patterns are the
  same disclosed admin/raw residual class, §3.4).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.69 / 10** (r20: 9.69; delta ±0.00).
- **Seller role safe on a real site: YES, explicitly.**
  `jaam_shop_manager` can no longer (a) plant a
  non-canonical `_children` spelling (scalar, float,
  leading-zero, padded, signed, fractional-string, or the
  exotic combined spellings probed) on a grouped parent
  through any seller surface and have a later child
  trash/restore/delete/status leave the parent's
  filter/sort/REST price stale — the unified sync rewrites
  the persisted row to the canonical int array of the
  displayed children at plant time, zero audit, and the
  broadened reverse lookup catches the enumerated legacy
  spellings even where no sync ever applied (§1A–§1B);
  (b) permanently delete any product/coupon/variation —
  single force-delete and batch delete remain refused
  audited 403 at dispatch on every route/spelling probed,
  trash/restore preserved, wp/v2 singular backstop-blocked
  (§1C); or (c) use the batch-delete refusal ambiguity —
  the message now states no item of the batch was done
  (§1C). Remaining stale-parent shapes are the accepted
  residuals only: child reprice alone (Woo parity, next
  routine parent save heals exact), exotic-spelling rows
  planted through admin/raw surfaces with no sync (next
  parent save normalizes), the disclosed LIMIT-250
  reverse-lookup bound, and §3 standing residuals.
- **Commit / phase-2 checkpoint from security: YES, as the
  explicitly-incomplete local checkpoint only** — no proven
  fixable defect remains in security scope, so the standing
  rule (average >9.5 **and** no proven fixable defects) is
  met from security subject to the r21 average. Label: G2
  red unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW24 spent, T58 open,
  T56 undecided, GW8 1.10 + GW21 1.00 incl.
  RestDispatchGuard 1954-line/44-method split/cap debt
  (PricingHooks headroom 3, MetaCapGuard headroom 1) before
  phase-3 code, no push. G2/T56 remain separate owner
  items (§4); no gate pass.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (724 tests, 10599 assertions)** — matches A/E
  exactly (r20 baseline 718/10102 + A's 6/497).
- Own probe (193/0), seller+admin where the seam is
  actor-dependent:

  - **A. Canonicalization + normalize-at-plant**:
    `canonicalChildren` probed on 25 shapes — canonical
    int/string pairs, leading-zero/padded, float
    integral/fractional, `"4301.0"`/`+4302`, negative
    int/float-string, scalar int/leading-zero/`" 4301.5"`/
    `"04301.0"`/tab-newline-padded/`"4301abc"`,
    `"4.301e3"` → 4301 (PHP `intval` parses exponent
    notation, so Woo's `absint` display parity holds —
    my initial expectation of 4 was wrong and corrected),
    `"0x10cf"` → dropped, `true` → `[1]`, `false`/empty/
    `'abc'` → `[]`, duplicates dedupe first-occurrence,
    keys/order preserved (`[2=>4301,5=>4302]`, nested and
    null/zero entries dropped with keys standing),
    comma-scalar `"4301,4302"` → `[4301]` (never split),
    `INF` dropped. `normalizePersistedChildren`:
    grouped `" 4301.5"` and `"04301.0"` and scalar
    `"4301"`, variable `[4301.0,'04302']` all rewritten
    persisted-canonical with the canonical ids returned;
    simple type returns the canonical read but leaves the
    row untouched (crafted `_children` on simple stays
    inert); missing row returns null and is never created.
    The exotic combined spellings are therefore closed at
    plant time on every surface that funnels through the
    unified sync, not only the enumerated ones.
  - **B. Reverse lookup + child events (legacy rows, no
    sync applied)**: 18 legacy spellings hit and queue
    exactly the parent — canonical, string, leading-zero,
    padded, float integral/fractional, negative int/string,
    signed, `"4301.0"`, trailing-space, scalar int/
    leading-zero/padded/fractional/signed/negative, and
    keyed `[2=>4301]` — each re-probed through
    `queueParentSyncOnChildEvent` (child trash) landing
    the parent in the shutdown-11 queue, plus
    publish→draft status transition queuing, draft→draft
    and creation transitions queuing nothing, and a
    non-product child event queuing nothing. False
    positives all queue nothing: longer ids (`43010`,
    `'43010'`, `'14301'`, scalar `14301`/`43010`),
    index-key `[4301=>9999]`, nested `[[4301]]`,
    `'x4301'`, simple parent, trashed parent,
    self-listing. Exotic legacy misses re-proven as INFO
    and judged residual (§3.4): `[" 4301.5",…]`,
    `["04301.0",…]`, `["4.301e3",…]`, scalar `" 4301.5"`,
    `[true]` for child 1 — canonical includes the child
    but no LIKE pattern nominates the row; conversely
    `[" 04301",…]`, `["\t4301",…]`, `["+04301",…]` do hit
    (string-ending pattern), wider than A's disclosure.
    Seller-reachability of the misses was checked against
    the pinned WP/Woo sources: every seller plant surface
    (REST create/update/batch/analytics `meta_data`,
    classic form, quick/bulk) funnels through the unified
    sync that now normalizes (A unit + E live), and the
    non-sync meta surfaces are protected-meta closed —
    `wp_ajax_add_meta`/`add_meta` and `wp_ajax_delete_meta`
    refuse protected keys, `edit_post` strips `meta_input`
    and protected-checks `meta`/`deletemeta` (pinned
    `wp-admin/includes/{ajax-actions,post}.php`). A miss
    therefore needs a pre-existing row planted by an
    admin/importer/raw surface with no parent save since —
    the standing admin-raw residual, healed by the next
    routine parent save — not a seller plant.
  - **C. Force/batch delete (regression + message)**:
    single `DELETE ?force` refused audited 403 seller /
    passes admin / trash (`force=false`) passes seller on
    wc/v3, wc/v2, wc-analytics, upper-case route, coupons,
    nested variations (v3/analytics), arbitrary-namespace
    suffix and leading-zero id; 12 truthy force spellings
    refused, 8 falsy pass (sanitize parity unchanged).
    Batch delete refused seller / passes admin on 14
    delete-item shapes incl. `[{id:[101]}]` and associative
    `{x:101}`, on products/coupons/nested-variations/
    analytics/upper-case batch routes, with the refusal
    message stating no batch item (create/update/delete)
    was done; no-op shapes `[]`, `[0]`, `['0']`, `[null]`,
    `[{id:0}]`, `[false]` pass unaudited, as do the two
    shapes Woo itself no-ops (pinned `batch_items`:
    `[[101]]` sets query params with no `id`, delete
    permission check fails per-item; delete-as-string
    `"101"` iterates nothing) — dispatch pass there is
    parity, not a deletion path. `DELETE
    /wp/v2/product/{id}?force=true` still passes dispatch
    to the `pre_delete_post` backstop (blocked + audited,
    generic WP error shape), unchanged from r20 §3.4.
    Audit capture: exactly 39 rows for the 39 refused
    shapes with rate-limit transients cleared between
    shapes, zero on passes — one refusal audit each, no
    audit on heal/trash.
- E live matrix judged: valid for every shape the r20
  synthesis demanded (grouped create/update scalar,
  leading-zero+float, padded spellings canonical persisted
  with exact rows/lookup/response price; child
  trash/restore/draft/republish/force-delete resync;
  legacy DB-planted scalar/float/leading-zero reverse
  resync with the row canonical afterwards; seller batch
  create+delete whole-batch refusal with nothing
  processed and the new message; force/quick/P1 spots),
  seller+admin, zero rejection audit on heal/resync,
  refusal-only audit on refused shapes, 120/120 final
  pass after a disclosed harness-shape first pass
  (88/120, row-semantics assertion only, lookup and
  `_children` already exact), restored home 200, 6
  products, marker removed. GW21 repricing arithmetic
  (0.95 × 1954/1830 = 1.014 → 1.00, entry 2.10, still
  four seams, out of gate/load) is sound; the +124-line
  growth is inside the existing children-sync seam, no
  new surface.

## 2. r20 defects: verified fixed (credit, with evidence)

- **Non-canonical `_children` plant (synthesis blocker)** —
  both halves landed: `canonicalChildren` +
  `normalizePersistedChildren` (`RestDispatchGuard.php:
  1517,1591`) called first in `applySyncedPrice` (`:1474`),
  the one seam every unified-sync apply funnels through,
  rewriting a non-canonical row canonical for proven
  grouped/variable final types only, zero audit, missing
  row never created, simple/unknown untouched;
  `groupedChildIds` (`:1549`) canonical read; and
  `parentsListingChild` (`:935`) broadened to 10 LIKE
  patterns with canonical verification (type, not-self,
  not-trashed), LIMIT 250 unchanged. Probe §1A–§1B
  (25 canonical shapes, normalize grouped/variable/
  simple/missing, 18 legacy hits × child-event queue,
  8 false positives + gates) + A unit locks (6/497,
  12 mutations red) + E live 1–4,6–7. **Closed
  seller+admin** (exotic legacy raw-plant residual §3.4).
- **Batch-delete message (merchant/UX −0.01)** — refusal
  now states the whole batch (create/update/delete) was
  not processed; single force-delete message unchanged.
  Probe §1C message assertion + E live 5. **Closed.**
- **Doc mirrors (PM NO)** — RDG 1954/44 and PHPUnit
  724/10599 in current mirrors, historical 1830/42 kept
  historical, GW24 spent (gate 0.55, load 7.30), GW21
  repriced 1.00 (entry 2.10). Judged from C/E; no security
  mirror is stale. **Closed.**

## 3. Deductions (documentary/executable, total 0.11)

### 3.1 Unchanged lease/download residuals (−0.01)

As r9–r20: lease heartbeat bounds overlap to one hanging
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
exactly as r7–r20, not double-counted.

### 3.4 r21 residuals judged, not deducted

Exotic legacy `_children` spellings (`" 4301.5"`,
`"04301.0"`, `"4.301e3"`, `[true]`/child 1) miss the
reverse LIKE patterns — re-proven §1B — but are
seller-unreachable as a plant: normalization closes every
spelling at plant time on all seller sync surfaces and
protected-meta surfaces are closed (pinned WP sources
checked); only an admin/importer raw write with no
subsequent parent save leaves such a row, healed by the
next routine parent save, the same admin-trusted residual
class as r20. Reverse-lookup LIMIT 250 bound (broader
patterns nominate more false positives into it;
verification drops them; legit bundle counts far below).
`wp/v2/product/{id}` force-delete reaches the
`pre_delete_post` backstop (blocked + audited, generic
error shape; widening dispatch to the singular base can
ride the GW21 split). Child reprice alone stale until
next parent save (merchant-accepted Woo parity since
r17). None is a seller plant or deletion path; none
blocks the checkpoint.

Total: 0.01 + 0.08 + 0.02 = **0.11**.
Documentary **9.89** (r20 9.89, **±0.00**: r20-synthesis
defect and message residual closed seller+admin, but
security had not separately deducted them, so no double
credit — the closure returns the overall position, not
score).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r20: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.3, not again here). Combined **9.69**
(r20 9.69, ±0.00). GW24's live proof stands; owner items
block any gate-pass claim, which nobody makes, but do not
block the explicitly-incomplete checkpoint from security.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security, explicitly — non-canonical `_children` plants
  normalize canonical at plant time on every seller
  surface and enumerated legacy spellings resync exact on
  child trash/restore/delete/status, permanent
  force/batch delete refused audited on every Woo route
  (trash/restore preserved, wp/v2 singular
  backstop-blocked + audited), all seller+admin with
  exact rows/lookup and zero/refusal-only audit. Accepted
  residuals only: child-side reprice stale until next
  parent save (Woo parity), admin-only raw
  surfaces/exotic legacy spellings, LIMIT-250 bound, §3
  standing residuals.
- **Commit checkpoint: YES** from security — local,
  explicitly incomplete only (G2 red unsigned, accepted
  0%, ledger 28/33/1, remaining 6.75+0.55 gate, GW11 0.10
  open, GW24 spent, T58 open, T56 undecided, GW8 1.10 +
  GW21 1.00 incl. RestDispatchGuard 1954-line/44-method
  split/cap debt and PricingHooks headroom 3 /
  MetaCapGuard headroom 1 before phase-3 code, no push),
  subject to the r21 average clearing 9.5 with no other
  persona's proven defect standing.
- Probe-matrix lesson, thirteenth round: the r20 miss was
  spelling enumeration at the persistence layer (verbatim
  meta vs canonical read) — normalization at the sync
  seam closes the class rather than the list, which is
  why the exotic combined spellings the reverse patterns
  still miss are not seller-reachable; the matrix now
  carries canonicalization-parity shapes (exponent,
  comma-scalar, keyed/nested/bool) beside the
  spelling-variant, surface-enumeration and
  deferred-sync shapes, and all held on first re-attack.
