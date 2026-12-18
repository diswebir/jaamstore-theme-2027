# Phase 2 audit round 2 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2 + fix round 1 (A/B/C/D/E).
Read: audit-round-1/architect + synthesis, fix-round-1/{A,B,C,D,E-integration},
task-ledger, G2; code re-probed in core Options/Pricing/Roles/Notifications/Meta
and theme `inc/Admin`. Live WP not used (no live claim made; E's 46/46 live
evidence is treated as reported). Verified by me: PHPUnit **256/256, 3273
assertions**; Vitest **14 files, 339/339** — both match E. Own probe script
(in-memory fakes + real classes) re-ran the round-1 defect scenarios.

## Score

**8.60/10 headline; 8.95/10 excluding owner-only deductions.**
Up from 7.50/7.85 in round 1 — fix round 1 genuinely closed the three proven
design defects (A1/A2/A6) and built T55/T57/audit. Still **below the 9.5 bar**:
the core/theme boundary defect (A3) was not attempted and in places grew, the
audit closed-list does not match its callers, several core interfaces are
wired to nothing, and transient batch/token states have no recovery path.

## Round-1 deduction closure (probe-verified)

- **A1 held-row dead end / non-atomic claim — mostly closed.** Atomic
  `claim()` in the store interface (`PriceBatchStore.php:28`,
  `WpdbPriceBatchStore.php:106`), `createHeldChild()` parent-linked
  (`BulkPriceBatch.php:82`), `heldRows()` now consumed by escalation
  (`HeldPriceEscalation.php:121`) and the child-apply form is rendered from the
  result transient (`PriceEditor.php:334-341`, E §2.1). Probe: seller apply
  applied row 1 / held row 2 → admin child applied row 2 → parent held list
  empty; a duplicate second child conflicted instead of double-writing.
  Residuals in B2 below.
- **A2 fail-open schema mismatch — closed as a safety defect.** Probe: stored
  `schema_version=99` → save refused `schema_version_incompatible`, raw kept;
  export likewise refused (`OptionsStore.php:134,190,275,303`,
  `ImportExport.php:54,81`). Residual: no migrator and no escape hatch (B3).
- **A3 boundary leak / capability truth ×3 — NOT closed.** See B1.
- **A4 T55/T57/audit unbuilt — built.** `MetaCapGuard` (595 lines, meta-cap +
  refund + app-password/XML-RPC/password-rate, registered core main),
  `ContactChangeGuard` 428 flow wired through Panel/JS and live-proven by E,
  `AuditLog` fail-closed intent rows. Residuals in B4.
- **A5 duplication — mostly closed.** One `Options/Grapheme` delegated to by
  MetaRegistry/OrderNotificationSettings/OptionsValidator/SubstituteProductGuard;
  notification defaults/caps single-sourced (`OrderNotificationSettings.php:18-34`,
  schema mirrors at `OptionsSchema.php:225-231`). Residual in B7.
- **A6 import-token lifecycle — closed.** Probe: replay with different
  user+file now refused, same-binding replay `already_applied`, terminal
  record retains no `values` (`ImportExport.php:144-182,206-211`); atomic
  claim + prune (`WpdbOptionsDb.php:166-196`).
- **A7 decoder nested truncation — closed.** Probe: 40-grapheme megamenu
  title (cap 28) kept, warning `{field:megamenu_groups.title,
  reason:truncated, before:40, after:28}` (`OptionsDecoder.php:108-187`);
  stored unknown keys now surface in save `unknown[]`
  (`OptionsStore.php:141-143`).
- **A8 dead code — partially closed.** `reset_all` has UI+endpoint
  (`Panel.php:42,802`), SKU report/draft handlers exist in core. Residual B5.
- **A9 persistence seams — mostly closed.** Versioned `SchemaSetup` DDL
  (activation/admin_init version check only), binary CAS
  (`WpdbOptionsDb.php:72`), cache invalidation + update hooks
  (`OptionsStore.php:389-400`), checked revision insert inside the transaction
  (`OptionsStore.php:368-380`). Residual B6.
- **A10 interaction architecture — mostly closed.** Depth-aware nested
  reindex (B §10, DOM tests), metabox JS behaviours, single-form tabs 5/6,
  single price markup. Residual B8.
- **A11 documentation drift — partially closed.** Coverage denominator synced
  75/82 (CI + phpunit comment). Residual B9.

## Non-owner deductions (−1.05)

### B1. Ownership boundary still leaks; capability truth still in three places (−0.25)
Fix round 1 did not attempt A3 and the adapter layer grew: `Panel.php` is now
1034 lines (all AJAX endpoints, onboarding derivation
`Panel.php:596-720`, export timestamp), `CoreOptions.php` grew 703→886 lines
(stringly class constants, `method_exists` probing, normalize-everything,
`setDoubleForTests` production test seam at `CoreOptions.php:37-101`).
`CapabilityMatrix::allows()` still has **zero production callers** (tests
only); tab→capability still lives in `Panel::tabSaveCapability`
(`Panel.php:153-160`), `CoreOptions::fallbackTabs` (`CoreOptions.php:123-141`)
and the matrix — and they disagree: fallback says shop =
`jaam_edit_prices`, Panel save says `jaam_manage_storefront`. Search query
shape moving to core `Support/ProductSearch` is the one real boundary win.
New god-classes from the fix round (`PricingHooks.php` 897,
`MetaCapGuard.php` 595) repeat the pattern inside core. Phase 6 (orders/
refund) will build on exactly this seam; deferring it compounds.
Fix: core `PanelService`/handlers with typed DTOs, theme renders; route every
cap check through the matrix or delete `allows()` and admit the matrix is
data; split PricingHooks by concern (coupon/single/batch/handlers).

### B2. Batch state machine has no recovery and no persistent held queue (−0.15)
Claim transitions exist but transient states are terminal if the process
dies: probe — batch claimed `preview→applying` then crash → retry returns
`token_consumed`, status stuck `applying` forever (`BulkPriceBatch.php:176`,
same shape `rolling_back` :302 and import `applying`
`ImportExport.php:161-165`, where the stuck token also retains sensitive
`values` until prune). No reaper/timeout/repair path for any of the three.
`createHeldChild()` does not check parent status — probe: child issued from a
still-`preview` (never applied) parent, so an admin can apply anomalous rows
before the seller batch itself applies; duplicate children are issuable
(conflict check saves the data, not the workflow). There is still no
persistent "قیمت در انتظار تصمیم" queue view: the child form renders only
from the result transient (`PriceEditor.php:334`), so next-working-day
decision depends on the escalation email/alert option, and `heldRows()`
scans only `recent(50)` (`BulkPriceBatch.php:357`) — older held rows silently
fall out of escalation. Ledger T53 partial is honest; architecturally the
canon flow is completable only on the happy path.

### B3. Blocked state is safe but a dead end; still no migration (−0.10)
Writes/export/import correctly refuse on mismatch/corrupt root, but
`reset_tab`/`reset_all` are also blocked (`OptionsStore.php:275,303`), so a
corrupt root with no healthy revision has **no in-product recovery at all** —
only direct DB surgery. T51's explicit tested migration remains unbuilt
(ledger partial). Fix: manage_options reset-to-defaults as audited escape
hatch from blocked state (revision row preserves the corrupt raw first), plus
the migration stub/gate T51 names.

### B4. Audit closed list does not match its callers; completions unchecked (−0.15)
Probe: `AuditLog::record()` silently refuses three events production code
actually emits — `sensitive_field_ignored`
(`NotificationHooks.php:99`), `test_email_confirmed` (:171),
`role_caps_synced` (`ShopManagerRole.php:205`; list has `role_synced`) —
writer never called, return values ignored at those sites, so the §7.1 audit
trail has silent holes exactly where fix round 1 claimed fail-closed.
Completion rows are likewise unchecked (`price_batch_applied`/
`rolled_back` `BulkPriceBatch.php:242,341`, `coupon_saved`
`PricingHooks.php:413`, held escalation) — intent-fail-closed is defensible,
but then the docblock claim "every caller MUST abort on false"
(`AuditLog.php:18-21`) is false as shipped. Contact audit+alert still fires
before the CAS transaction (`OptionsStore.php:353-356`), so a losing
concurrent save can alert on a change that never landed (A admitted this).
T55 also remains partial: no live evidence for comment/media/coupon surfaces
or substitute-product creation (ledger T55/T56, E §6.3).

### B5. Dead-but-live and wired-to-nothing interfaces (−0.15)
The duplicate notification save path survives as a live endpoint with no UI:
`admin_post_jaam_notifications_save` → `handleSave`
(`NotificationHooks.php:20,82-124`) still writes recipients/template outside
the single schema form B built — a second write path to the same option,
reachable by any nonce holder, bypassing the panel's 428/contact flow shape.
Conversely, core handlers `jaam_price_sku_report`, `jaam_price_draft`,
`jaam_price_draft_recover` (`PricingHooks.php:304,288,296`) have **no theme
caller at all** (grep: zero hits in theme), the tools slot
`jaam_panel_tools_extra` (`Panel.php:503`) has no core registrant
(system-pages/cache/index still slots, T20), and the onboarding context
filter (`Panel.php:707`) has no registrant, so `sku_health`/`test_order`
stay `null` forever (`Panel.php:676-678`) despite SkuGovernance now existing.
Each is individually small; together they are the A8 pattern repeating —
interfaces declared, workflow not completable.

### B6. SchemaSetup stamps success on failure; column migration incomplete (−0.10)
`createTables()` ignores every `query()` result and unconditionally stamps
`jaam_core_schema_version=2` (`SchemaSetup.php:141-156`): one failed DDL
(permission, charset, partial deploy) permanently skips setup and every
fail-closed audit/settings write then fails against missing tables with no
self-heal. `CREATE TABLE IF NOT EXISTS` also never adds new columns to
existing tables — only the import-token `status` column has an ALTER
(:144-153); a v1 `jaam_price_batches` missing later columns stays broken.
Ensure runs only on `admin_init` (core main :436-438), so REST/front
surfaces after an update meet missing tables before any admin visit.
Fix: check results, stamp version only on full success, per-version column
migrations, ensure on `init` behind the same cheap version read.

### B7. Residual duplication (−0.05)
Meta error strings still live outside the single `ErrorMessages` catalog
(no `ErrorMessages` reference anywhere in `src/Meta/` or
`src/Notifications/`). Enum labels and ~40 field hints are theme-side
presentation truth in `CoreOptions` because the schema carries no
description/choice labels (B interface note 1) — schema should own them
before phase 4/5 front rendering needs the same strings.

### B8. Partial interaction/preview architecture (−0.05)
Tools tab mechanisms (system pages/cache/index) are slots (B5); preview
document applies only a labelled subset of unsaved fields (B §9, T13
partial); T61 draft autosave has backend only. Ledger partials are honest;
the seams are placed, mechanisms behind several are not.

### B9. Documentation drift in ledger/G2 (−0.05)
Counts were reconciled but the ledger remainder column still lists round-1
defects as open in ~15 rows that fix round 1 closed (T04 revision-insert,
T05 binary CAS, T06 token binding, T07/T08/T09 panel behaviours, T10/T15
reindex, T18 nested form, T19 dual form, T21 app-passwords, T33 media
picker, T42 add-question, T51 "save not blocked", T52 duplicate SKU, T56
guards, T60 typed code), and G2 open items 12/13 (audit, reindex) describe
work now in code. No ADR records plan-path deviations (A11 residual; G2
item 17). A ledger that overstates remaining work misleads the G2 session
as surely as one that understates it.

## Owner-only deductions (−0.35, separated)

Unchanged from round 1: G2 session/signatures and date announcement
(due 2026-12-24), T24 real-data integration run, T58 timed merchant run,
admin-evidence screenshots + axe (pinned Chromium absent, e2e CI run
pending), probes JS-P0-T42/T43, real SKU/price-row counts, T61/T34/T35/T40/
T62 deferral decisions. G2 correctly stays red; no gate pass is claimed.

## Commit verdict

**Do not commit as phase-2 complete.** 8.60 < 9.5 threshold; committing now
would repeat the arena-branch pattern this plan exists to avoid. The tree is
a sound checkpoint if the owner explicitly wants one labelled incomplete
(G2 red, ledger 26 built / 35 partial / 1 open), but phase 3 must not start
on B1/B4/B5 seams. Fix round 2, architect order:

1. Audit catalog ↔ callers reconciliation + checked completions or honest
   intent-only contract (B4); delete or gate the duplicate notification
   save endpoint (B5).
2. Stuck-state reaper for `applying`/`rolling_back`/import-`applying`,
   parent-status guard + single-child rule in `createHeldChild`, persistent
   held queue view fed by `heldRows()` without the recent(50) blind spot (B2).
3. Blocked-state audited reset escape hatch + T51 migration gate (B3);
   SchemaSetup result checking + column migrations (B6).
4. Boundary: core panel service/typed DTOs, single capability mechanism
   actually called, split PricingHooks (B1) — or an ADR explicitly deferring
   it with the phase-6 cost named.
5. Wire or delete sku/draft/tools/onboarding interfaces (B5); schema-owned
   labels/hints + meta errors into catalog (B7); ledger/G2 remainder sync +
   path-deviation ADR (B9).

No code was edited, nothing committed/pushed, `refrence/` untouched.
