# Phase 2 audit round 5 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–4 +
phase-1 closure F/G/H. Read: audit-round-4/{synthesis,architect},
fix-round-4/{A,B,C,D,E-integration}, phase1 closure-{e2e-fix-h,
e2e-svg-probes,font-decisions}, task-ledger, G2, BUILD-STATE
tail. Verified by me: targeted PHPUnit fix-r4 A/B/E **40/40,
347 assertions OK** (portable PHP 8.4.23); `build-font.py
--check` green (58976 B, cmap 364, wght 400–900, sha matches
record); own probe script (real BulkPriceBatch/CapabilityMatrix)
for held-approve conflict/writer-error outcomes and matrix
recount; grep/size verification of every r4 architect deduction.
Live WP not activated by me; E + closure G/H live matrices
judged as reported evidence (specific, falsifiable, DB
backup/restore protocol, marker discipline).

## Score

**9.47/10 headline; 9.75/10 excluding owner-only deductions.**
Up from 9.35/9.70 in round 4 (+0.12 headline, +0.05 excl).
Non-owner deductions −0.25, owner-only −0.28 (itemized below).
Fix round 4 + closure closed nearly every r4 architect item in
substance — but the god-classes breached ADR-027's own growth
cap in the very round that wrote it, and the new held-approve
path permanently evicts a conflicted row from the queue
(probe-proven). Headline stays below 9.5 on owner items no
agent round can close; excl-owner clears it.

## Round-4 deduction closure (verified)

- **D1 god-classes / ADR-027 — ADR written, cap already
  breached.** ADR-027 (accepted) names split seams, owners,
  costs (panel 1.0 pd before phase-3 entry; PricingHooks 1.5 +
  MetaCapGuard 1.0 pd before phase-6 entry) and a net-growth
  cap of 50 lines/round/class with "new concern = new class".
  Measured now: `Panel.php` 1446→**1742**/48 methods (+296),
  `PricingHooks.php` 1544→**1896**/75 (+352),
  `MetaCapGuard.php` 1106→**1925**/60 (+819) — fix round 4
  itself grew every class 6–16× past the cap ADR-027 set, with
  no enforcement test and no recorded waiver. The ADR is a
  plan, not a governor. Split cost (3.5 pd total) is also not
  in ledger remaining (7.05) or GW; G2 item 20 parks it as
  "not active pre-session". Judgment: ADR was enough to defer
  the split out of a security fix round; it is **not** enough
  now — panel seam split is owed before phase-3 entry (i.e.
  immediately after any phase-2 commit), and the cap needs a
  machine check or it will be breached again next round.
- **Cap literals — derived (E did the 3).** `guardAjax` names
  matrix actions at all 8 non-tab call sites
  (reset/system_pages/rollback/export/import); `PriceEditor`
  gate and tab-5 gate derive from `bulk_prices`;
  `currentCaps()` logo caps derive from the `upload_logo_svg`
  row. Remaining literals are core-absent degraded mirrors
  (`VIEW_CAPABILITIES`, tab matches, `BulkPriceEditor::
  CAPABILITY` fallback) — documented, fail-closed, but the
  ADR-027b mirror test against the matrix still does not
  exist (grep: no test asserts mirror = matrix rows).
- **Matrix caller map — recount verified 13+2+11+6+7=39.**
  Probe: `CapabilityMatrix::matrix()` = 39 actions;
  `tabActions()`/`tabViewActions()` as claimed. Direct
  production callers grep-verified (bulk_prices, edit_coupons,
  refund_order, upload_logo_svg, apply_held_prices,
  reset/export/import/rollback/system_pages via guardAjax,
  edit_storefront/edit_attribute_mapping/change_order_settings
  via tabActions). 17 of 39 rows are still mirror/future
  documentation with a phase-6 wire-or-test ruling — honest,
  not enforcement.
- **D2 held truncation — closed.** Panel consumes
  `heldQueueView()` and renders total/shown/remaining
  (`PriceEditor.php:103-131,553-584`); E live-probed 500/506
  with Persian truncation announcement. Reject is a
  conditional single-row update with audit after transition;
  cross-batch dedupe and preview-child row removal built;
  recovery hourly + throttled panel-load check. Residual:
  `heldQueueView()` exception is swallowed to an empty queue
  (`PriceEditor.php:107-109`) — a store failure reads as
  "nothing held", the same silent-surface class D2 was about.
- **D3 draft seam — closed.** Save closure contract is bool;
  `autosave()` returns the real persistence result, false/
  throw = `saved:false`; production closure proves by
  read-back (`PricingHooks.php:496-508`). Residuals: read-back
  uses loose `==` (type-juggled equality can pass a mutated
  draft), and the migration-dismiss endpoint repeats the old
  seam shape — `update_user_meta` result ignored, audit can
  succeed over a dismissal that never persisted
  (`Panel.php:1529-1541`).
- **SystemTools actor-0 — closed.** In a WP process, actor 0
  is refused and audited (`no_actor`); actor-less run exists
  only with no WP at all (`SystemTools.php:206-238`).
  Missing core classes fail closed. Correct shape.
- **Lazy context — scoped.** Unknown/unauthorized tab denied
  before context build; revisions/onboarding only for
  tools/full page; fields/values filtered to the requested
  tab; per-tab view cap derived from matrix (`canViewTab`,
  shop also via bulk_prices). Residuals: `values()`/`fields()`
  still decode the full schema/values map per lazy fetch
  (one option read; acceptable), and the settings search
  index still ships sensitive fields' key/label/description
  to any panel viewer with only a client-side `hidden` flag
  (`Panel.php:524-541`) — values are not shipped.
- **D4 docs/catalog — closed in substance.** ADR-028 closes
  G2 item 19 with a complete path mapping and `00/02 §3`
  synced. Notification codes render through
  `ErrorMessages::message()` at the tab-6 boundary
  (`OptionsValidator.php:159-186`), secret-looking keys
  refused not dropped. Migration banner is separate from the
  corrupt banner, names unknown keys, warns of deletion on
  next save, dismisses per user per exact migration, audited;
  E live-verified. Residuals: subfield descriptions still
  keyed by bare name (shared generic hints); G2 evidence
  section is stale against closure G/H — it still says
  Playwright list-only/Chromium absent/admin screenshots not
  taken and package 38 required, after H ran 66/66 e2e and F
  made it 40 required. Ledger 28/33/1, remaining 7.05 + GW
  0.85 + GW6 0.25, T01/T51 promotion justified and recorded;
  capacity/push/calendar/merchant-data honesty in D is real.

## New defects probed in fix-r4 / E / closure code

- **Held approve evicts conflicted/errored rows permanently
  (probe-proven).** `approveHeldRow` on a row whose current
  price moved returns `held_conflict`, but `syncParentHeld`
  writes the child outcome onto the parent: parent item
  status becomes `conflict`, held-queue total drops to 0, and
  both retry-approve and reject then fail
  `held_row_not_found`. Writer failure is worse: error
  mislabelled `held_row_invalid`, parent status `error`, row
  gone from the queue. The merchant's one decision surface
  silently loses the row with no retry path — the exact
  silent-drop class rounds 3–4 kept closing elsewhere. E's
  tests assert the error codes but never the parent-row
  outcome. Fix: conflict/error/invalid outcomes must leave
  the parent row `held` (only `applied` settles it), or
  re-queue with the conflict named; writer failure gets its
  own error code; test asserts queue total after conflict.
- **Coupon-echo strip — sound core, sharp edges.** Live-found
  bug and fix are real and re-probed (200, total/usage
  unchanged). Edges: echoing a *subset* of existing coupons
  strips the whole param, so an intended removal of the
  other coupon silently no-ops (response shows truth, but no
  signal); changed discount in echo ignored (documented);
  `$couponEchoStrips` static state has no cleanup if dispatch
  never reaches `stripCouponEcho`, so a second internal REST
  dispatch in the same request could strip a later payload
  for the same order instead of 403-ing it. Narrow, but the
  strip is request-global mutable state in a security gate.
- **Font subset build — good artifact, weak gate.**
  Shipped file verified (58976 B = 45% of locked 128KB cap,
  cmap 364, mandatory glyphs, OFL, one request, live preload
  probed). But `check:font` is **not in CI** (package.json
  only; workflow runs version/woo/css-bundles, not font) —
  same class as r4's css-bundles gap. `UNICODE_RANGES` in
  `build-font.py` is a hand copy of fonts.css with no
  parse/assert against it (matches today, drifts silently).
  `derive()` overwrites the shipped file in place and only
  then checks sha against the README record — a rebuild under
  a different fontTools destroys the good artifact before
  failing; source upstream sha (recorded in README) is never
  verified, and the upstream file is not archived in-tree, so
  reproducibility rests on an external zip. Check asserts
  mandatory glyphs only, not the claimed GSUB/GPOS parity.
- **Synchronous bulk apply bound.** GW1 measured 50 rows ≈
  19–22 s / 3417 queries; `MAX_APPLY_ROWS=1000` extrapolates
  to ~400 s, past typical `max_execution_time`. E/C recorded
  it honestly; it still ships as a correctness cap that is
  not a safe synchronous bound. Chunked/async apply or a
  lowered sync cap is owed before routine reliance.

## Non-owner deductions (−0.25)

- D1 residual: growth cap breached 6–16× in its birth round,
  no enforcement, split cost unpriced in ledger, mirror test
  missing (−0.08).
- D2/D3 residuals: held-view exception → silent empty queue;
  draft loose-`==` read-back; migration-dismiss ignored
  write result; search index sensitive metadata to any panel
  viewer (−0.04).
- D4/docs residual: G2 evidence stale vs closure F/G/H;
  bare-name subfield descriptions (−0.02).
- Held-approve conflict/error queue eviction, probe-proven
  (−0.05).
- Coupon-strip edges (−0.01), font gate not in CI + derive
  in-place/unverified source (−0.03), sync apply bound
  (−0.02).

## Owner-only deductions (−0.28, down from −0.35)

Closed since r4 by Reza/closure, credited: G1 meeting/
signatures decided by Reza (never forged, signatures left
blank), seller-ledger rows 1/2/5/6/12/14 + proformas closed
by decision, font delivered and shipped, e2e/axe/keyboard
actually run 66/66 live, admin screenshots taken.
Still open, honestly recorded, none faked: **G2 session/
signatures** — Reza's "no meeting, no signature" decision
was for G1; F explicitly warns extension to G2 must not be
assumed, and G2 still requires announcement by 2026-12-24
(with push decision), session 7–10 working days after, named
signatories. I do not assume the extension: until Reza says
it covers G2 or the session is announced, this stays an
owner deduction and G2 stays red. Plus T58 timed merchant
run (the one open task), T24 real-data integration, real
screen-reader pass, CI evidence (e2e/axe/PHP coverage —
local Chromium run is not CI; first-red reserve GW6),
JS-P0-T42/T43 probes, T34/T35/T40/T61/T62 deferral
decisions, retention/substitute-scan sign-offs, actuals
coefficient. Accepted value remains 0%.

## Commit verdict

**Commit as a checkpoint: YES, if the 8-persona average
clears 9.5. Commit as phase-2 complete / G2 pass: NO.**
Excl-owner 9.75 says the code/architecture is past the bar;
headline 9.47 is below it only on owner items. Conditions:

1. Commit message/label states incomplete: G2 red unsigned,
   T58 open, CI/SR/T24 evidence pending, accepted 0%.
2. Before phase 3 builds on the panel seam: panel split per
   ADR-027 (1.0 pd, priced into the ledger), held-approve
   conflict re-queue fix, growth-cap machine check.
3. Before phase 6 entry: PricingHooks/MetaCapGuard split per
   ADR-027; mirror categories get caller or mirror test.
4. Cheap, do with the commit round: `check:font` into CI,
   G2 evidence sync to closure F/G/H, held-view failure
   surfaced instead of empty queue.

To reach max efficiency from here, in order: (1) held-approve
re-queue + parent-outcome tests; (2) panel split + cap
enforcement + split costs into ledger remaining; (3) font CI
gate + derive-to-temp with source-sha verify; (4) chunked
apply or lowered sync cap. Owner ceiling remains until Reza
rules on G2 session/signatures and T58/T24 data lands.

No code was edited, nothing committed/pushed, `refrence/`
untouched.
