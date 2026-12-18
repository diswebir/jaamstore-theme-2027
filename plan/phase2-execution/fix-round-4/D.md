# Fix round 4 — D (docs / PM / architect), phase 2

Date: 2026-12-17. Base: HEAD `aea1316` + uncommitted phase-2
tree. Partition: plan docs, ledger, G2, BUILD-STATE, ADRs only;
no code touched (read for evidence only), no commit/push.
Inputs: `audit-round-4/{synthesis,architect,pm}.md` (avg
9.2375 < 9.5; architect 9.35, PM 9.33), `task-ledger.md`,
`plan/gate-records/G2.md`, `plan/BUILD-STATE.md`.

## 1. Ledger (`plan/phase2-execution/task-ledger.md`)

- **T01 + T51 promoted to built** citing the r4 PM verdict
  («ارتقای هر دو به ساخته‌شده موجه است… اعمالش در
  یکپارچه‌سازی نهایی با ثبت همین حکم مجاز است») and the r4
  architect probe (49 §3.2 rows, `SCHEMA_VERSION = 2`,
  `OptionsDecoder::migrateValues()`). Counts: **28 built
  (16.0) / 33 partial (20.0) / 1 open T58 (1.0)**, critical
  57 = 28/28/1, deferrable 5 all partial.
- **Remaining**: promotion alone 6.60 → **6.50**; honest
  repricing of the implementation residuals PM named brings
  the final sum to **7.05**: T12 0.10→0.25 (variation-SKU
  search is ProductSearch implementation + test + live, not
  evidence), T13 0.10→0.25 (unsaved-data preview is
  implementation + two-viewport screenshots), T37
  0.50→0.75 (0.50 real-WP role test + 0.25 seller
  category-meta capability fix + test; previously both hid
  in one 0.50). The 18 remaining 0.10 rows are now defined
  as evidence-only (harness exists, no new implementation;
  a red check draws on GW6/repricing at discovery, never
  assumed zero). Scale examples updated (T01/T21/T51 no
  longer the 0.25 examples).
- **Status bar made uniform**: built = named code/test/live
  evidence and no implementation or task-required evidence
  remainder; **gate acceptance is priced for nobody**
  (built remaining 0, acceptance at the G2 session for all);
  browser/screenshot evidence is a partial remainder only
  where the task's own acceptance requires it (axe
  T23/T36/T48, T54, T13). Thin rows completed with named
  evidence, none downgraded: T16 (schema 8 sections +
  `testAllSevenTabsRenderFromSchemaPlusFallback` +
  `testPreviewDocumentContract`), T30 (registry +
  HTML-reject + product render tests), T33 (registry +
  category render + term-cap guard + live short-label save),
  T39 (registry + reading-time validation + featured/TOC
  warnings + live save), T45 (`testMapIframeWhitelist` +
  contact render), T46 (saver guards + corrupt decoder +
  FAQ caps tests).
- **Actuals interim calibration**: session table completed
  (fix-r3 E mtime 16:13:06 UTC; audit-r4 reports
  16:15:23–16:21:40, synthesis 16:22:00). Calibration note
  states plainly why no ratio can be computed: mtime is
  report landing, sessions are parallel/multi-task, agent
  wall-clock ≠ person-days, coefficient unsigned — inventing
  one would be a fake number. Buffer/25% trigger: formula
  README §11, accepted value 0, threshold named
  (**9.55 person-days actual** = 25% of 38.21); computable
  only after coefficient signature or human actuals (owner
  delivery, draft on the table by G2S−4, deadline G2S−2).
  Status until then: «نامحاسبه با آستانه معلوم», not zero.
- **Machine verification** (script over the 62 ledger rows,
  run by D): 62 unique rows; 28/33/1; estimates
  16.0/20.0/1.0 = 37.0; remaining sum **7.05**; no built
  row with remaining > 0; no partial/open row with
  remaining 0; 18 rows at 0.10; remaining by owner template
  1.65, QA 3.50, core 0.50, security 0.30, delivery 1.10;
  by deadline G2S−5 0.10, G2S−4 0.20, G2S−2 4.15, G2S−1
  2.60 (tasks only); actual «ثبت‌نشده» on all 62.

## 2. Stale mirrors

- G2 checker sentences rewritten past-tense: fix-r2 green +
  stale-from-r3 closed by fix-r3 refresh; the 153 scope
  number marked historical, not current; stored output
  re-stales as r4 reports land and refresh is integration
  E's last job (GW4). T61 «ارتقا حکم ممیزی دور ۳» removed.
- G2 active items **12 and 14** clarified as needing no
  pre-session action (12 = audit-r5/session acceptance,
  owner security, deadline G2 session; 14 = phase-3 index,
  owner core, deadline phase-3 entry) and removed from the
  active count. Item 19 struck (ADR-028, below); new item
  20 records ADR-027 residuals (not active pre-session).
  G2 now **20 items, 13 active**.
- Ledger scale examples and E session-row mtime fixed
  (above). BUILD-STATE phase-2 summary updated from fix-r1
  numbers (remaining 11.45, 26/35/1) through audit r2/r3/r4
  to the fix-r4 D numbers (28/33/1, remaining 7.05, GW
  0.85 + GW6 0.25, G2 20 items/13 active); duplicate
  heartbeat lines 16:13/16:14 kept as history with the
  16:14 line explicitly marked duplicate of the same
  integration event.

## 3. Capacity (ledger + G2, same text)

- **Push dependency named**: GW2/GW3 run only after push;
  push only on Reza's order; owner for obtaining the order
  and executing = delivery; **the session announcement must
  include the push decision** — push done by announcement
  day or no announcement; latest push G2S−5 so first CI +
  triage finish by G2S−4. Later push moves the session
  inside the 7–10 working-day window or activates the named
  pre-start; compressing GW2/GW3 into G2S−2 without reserve
  is forbidden.
- **Working-day calendar defined**: Saturday–Thursday,
  Friday + Iranian public holidays are not working days;
  holiday list for the announcement→session window recorded
  in G2 at announcement. Announcing Thu 2026-12-24 makes
  Sat 2026-12-26 the first working day after announcement.
  Session ≥7 and ≤10 working days after announcement —
  unchanged; announcement by 2026-12-24 — unchanged, owner
  item.
- **Merchant-data delivery deadline**: real merchant data
  for T24/T58 by **G2S−4** (owner delivery; operator
  reservation GW5 by G2S−5); missing data escalates same
  day and moves the session, never synthetic data.
- **First-red-CI contingency priced**: new **GW6 = 0.25 QA**,
  conditional reserve outside the GW1–GW5 base 0.85 (with
  reserve gate work = 1.10); consumption decided G2S−4,
  spent by G2S−2. Capacity recomputed: task+base-gate load
  7.90 (template 1.65, QA 4.30, core 0.50, security 0.30,
  delivery 1.15); by deadline G2S−5 0.15, G2S−4 0.20,
  G2S−2 4.95, G2S−1 2.60. Cumulative QA to G2S−2 = 3.80
  vs capacity 4.0 (margin 0.20); if GW6 is fully consumed
  before G2S−2, QA = 4.05 > 4.0 and the named consequence
  is session at 8 working days (still inside 7–10) or QA
  pre-start, decided at G2S−4 when the first CI result is
  known. Last day: QA 0.50, template 0.35, delivery 0.75
  vs 0.8 each.

## 4. Architect docs (`plan/00-discovery-and-architecture/08-…`, `02-…`)

- **ADR-027 (accepted)** — god-class split/deferral with
  cost and deadlines: Panel 1446/44, PricingHooks 1544/60,
  MetaCapGuard 1106/44 at fix-r3 end; no mechanical split
  mid-fix-round-4 while A/B/C edit the same files, but
  deferral is bounded — panel seam (`PanelOnboarding` +
  `PanelSearch`, template, 1.0 pd) **before phase-3 entry**;
  PricingHooks → `BatchHandlers`/`CouponGuardHooks`/
  `SinglePriceGuardHooks` (core + security review, 1.5 pd)
  and MetaCapGuard → `PaidOrderGuard`/`RefundGuard`/core
  decide (security, 1.0 pd) **before phase-6 entry**; net
  growth cap 50 lines/round/class until split, new concern
  = new class.
- **Residual cap literals inventory + ruling** (ADR-027b):
  degraded `VIEW_CAPABILITIES` + tab match = allowed mirror
  only with a mirror test vs matrix (template, before
  phase 3); `guardAjax` `manage_options` literal → derive
  from the endpoint's matrix action;
  `BulkPriceEditor::CAPABILITY`/`PriceEditor` gate →
  `currentUserAllows('bulk_prices')`; `currentCaps()`
  `jaam_upload_logo_svg` literal → matrix row; sensitive-field
  `manage_options` in CoreOptions/FieldRenderer = named
  §7.1 exception, stays. The three code items are handed
  to A (below), deadline fix-r4 or G2S−2 at latest.
- **CapabilityMatrix 39-action caller map** (ADR-027c,
  snapshot at D; E recounts after A/B/C land): 9 direct
  production callers (`edit_storefront`,
  `edit_attribute_mapping` via `tabActions`, `bulk_prices`,
  `edit_coupons`, `refund_order`, `upload_logo_svg`,
  `change_order_settings`, `system_pages_and_cache`,
  `apply_held_prices` — architect r4 counted 8; the tree at
  D time also has `bulk_prices`/`edit_coupons` callers in
  PricingHooks), 2 view-derived (`view_dashboard`,
  `view_order_settings`), 11 enforced by native cap/meta-cap
  with matrix as mirror, 10 admin-only endpoint-guard
  mirrors, 7 future-phase with no surface yet (named).
  Ruling: mirror categories get a direct caller or a mirror
  test by phase-6 entry; future actions wire-or-delete at
  owning-phase entry; no new action without caller + test.
  Note for E: plan-consistency counts **35** action rows in
  the plan §7.1 table vs **39** actions in code — reconcile
  which four are code-only at integration.
- **ADR-028 (accepted)** — path-deviation, **closes G2 item
  19**: shipped paths are canon; plan names mapped
  (`OptionsRepository/MetaDecoder` → OptionsStore/Decoder/…,
  `src/Admin/AjaxHandlers` → domain handlers + Panel AJAX,
  `OptionsPage` → Panel/CoreOptions/…, `MetaBoxes/*` →
  Metaboxes + Metabox/*, `src/Media/TrustBadgeExtractor/
  ImageUploadProcessor` → `src/Meta/…` + AttachmentGate/
  LogoUpload, `MerchantNotifications` → Notifications/*,
  plus AuditLog/Pricing/Support additions). Tree `00/02 §3`
  updated to shipped paths in the same change, including
  the task→file mapping sentence (T19/T11/T44/T57/T60).
- **Notification catalog codes** (ADR-027d): decision is
  consumer, not removal — six codes
  (`secret_not_allowed_in_option`, `invalid_email`,
  `too_many_recipients`, `subject_length`, `body_length`,
  `unknown_placeholder`) rendered via
  `ErrorMessages::message()` at the tab-6 save boundary;
  raw code never reaches the merchant (generic
  `validation_failed` until wired). Owner core, G2S−2.
- **Migration warning surfaced to merchant** (ADR-027e):
  spec — banner separate from the corrupt banner at panel
  top, «تنظیمات از نسخه X به Y مهاجرت کرد؛ کلیدهای
  ناشناخته (…) در ذخیره بعدی برای همیشه حذف می‌شوند» +
  export/rollback link to tools tab, persistent until the
  first post-migration save; `CoreOptions::normalizeValues`
  must pass structured warnings (reason/field/from/to), not
  just field names (today `unknown_key` lands in the corrupt
  list and `schema_migrated` `*` reads as «کل تنظیمات»).
  Owner template+core, before phase-3 entry.

### Handed to A (code, not done by D)

1. Notification-code consumer at tab-6 save boundary
   (ADR-027d, G2S−2).
2. Migration-warning banner + structured warnings through
   CoreOptions (ADR-027e; G2S−2 if taken in fix-r4, else
   before phase-3 entry).
3. Cap-literal derivations: `guardAjax` matrix action,
   `PriceEditor` via `currentUserAllows('bulk_prices')`,
   `currentCaps()` logo cap from matrix (ADR-027b).

## 5. G2 sync (`plan/gate-records/G2.md`)

r4 scores/verdicts recorded in the header (avg 9.2375,
per-persona), still **RED, unsigned**; counts/remaining/GW
synced to the ledger (28/33/1, 7.05 + 0.85 + GW6 0.25);
owner items unchanged in substance (signatures/names, T58,
T24, axe/e2e CI, PHP coverage CI, probes JS-P0-T42/T43,
deferral decisions T61/T62 G2S−5 and T34/T35/T40 G2S−4,
session announcement by 2026-12-24 now including the push
decision); phase-3 entry conditions restated unmet in a new
G2 section (avg < 9.5, G2 red unsigned, accepted 0%, T58
open, 28 critical partial, uncommitted, unpushed; entry
only after avg > 9.5 + local commit or Reza's explicit
named decision recorded in G2).

## Checker (for integration E — not refreshed by D)

Ran `plan-consistency.py` once (read-only): **9 failures,
1 warning**, all 9 are r4-report «budget» hits for E's
fingerprinted allowlist, none from D's docs:
`audit-round-4/qa.md:186,219`, `seo-perf.md:23,25,200,201,
249,260`, `wp-woo.md:249`. ADR line now reads 28 ADRs
(001–028), open zero. Stored checker output untouched —
refresh LAST at integration per GW4.

## Files changed by D

- `plan/phase2-execution/task-ledger.md`
- `plan/gate-records/G2.md`
- `plan/BUILD-STATE.md` (phase-2 summary + duplicate
  heartbeat marking only)
- `plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md` (ADR-027, ADR-028)
- `plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md` (§3 tree + mapping sentence)
- `plan/phase2-execution/fix-round-4/D.md` (this report)

No code edited, nothing committed/pushed, `refrence/`
untouched.
