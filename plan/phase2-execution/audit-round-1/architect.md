# Phase 2 audit round 1 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2. Scope read: plan `02/01–03`,
builder A/B/C/D, integration, task-ledger (built 29 / partial 29 / open 4 of 62),
G2, BUILD-STATE tail; code in core Options/Meta/Pricing/Notifications/Roles and
theme `inc/Admin`. Live WP not used: marker `/tmp/jaam-live-owner` was held
(`phase2-integration-b …14:17:29Z`) at audit start, so no live claim is made here;
integration's live evidence is treated as reported, not re-verified.

## Score

**7.50/10 headline; 7.85/10 excluding owner-only deductions.**
Far below the 9.5 bar. The core/theme split is directionally right and the
options CAS/revision spine is genuinely well built, but three proven design
defects (held-row dead end, fail-open schema-mismatch overwrite, non-atomic
batch claim), two unbuilt security mechanisms (T55/T57), and a thick
duplication/adapter layer keep this from being architecture-complete.

Verified by me: full PHPUnit **213/213, 2785 assertions** (matches integration);
Phase2 filter 67/67. Own probes (in-memory `OptionsDb` fake + real classes)
reproduced defects A1–A3 below.

## What is sound (no deduction)

- Options spine: typed schema (53 fields/7 tabs), grapheme caps, reject-overflow,
  conditional-UPDATE CAS inside a transaction with revision insert + prune to 5
  (`OptionsStore.php:204-228`, `WpdbOptionsDb.php:72-91`); revision number inside
  the raw envelope makes every write byte-different, so MySQL changed-rows
  semantics cannot false-conflict an identical save. Live 409/rollback reported.
- Import dry-run diff + hashed, bound, 15-min token (`ImportExport.php:72-145`)
  and notifications re-routed through `save_tab('orders')` instead of a second
  option write (`OrderNotificationSettings.php:161-189`) — integration fixed the
  worst dual-source-of-truth risk.
- Meta registry/saver in core, forms in theme; sensitive-field ignore+`warnings[]`
  consistent across options/meta/notifications. PSR-4 one-type-per-file regression
  test after the live fatal (`integration.md` §1.5) is the right lock.

## Non-owner deductions (−2.15)

### A1. Held-row lifecycle is a dead end; batch apply is not atomically claimed (−0.35)
`BulkPriceBatch::apply()` consumes the token and flips status to `applied`
(`BulkPriceBatch.php:125-140`); held rows stay `held` inside an applied batch.
The documented separate admin apply (new `batch_id`, parent link — class doc
`BulkPriceBatch.php:8-11`, plan tab 5) has no caller: `createPreview(...,
$parentBatchId)` is never invoked with a parent, `heldRows()` (`:186`) has zero
production callers, and `applyHeld` only works during the original preview apply
(`PricingHooks.php:119-127`). Probe: seller apply applied row 1, held row 2;
admin re-apply → `token_consumed`, row 2 never written. So the canon flow
"rest applies, admin decides held rows by next working day" cannot complete.
Separately, apply/rollback do read-status → write rows → save-at-end with no
claim transition in the `PriceBatchStore` interface (`PriceBatchStore.php:16-22`):
two concurrent applies both pass the `preview` check, and a crash mid-apply
leaves prices written with the batch still `preview` and the token reusable.
Fix: atomic `claim(batch_id, from, to)` in the store (conditional UPDATE),
held-row child-batch creation + admin queue UI wired to `heldRows()`.

### A2. Schema-mismatch / corrupt root fails open on write; no migration (−0.30)
Decoder returns defaults + warning on version mismatch
(`OptionsDecoder.php:53-62`) and corrupt root (`:38-45`), but `save_tab` then
commits those defaults over the stored data. Probe: stored
`schema_version=99, brand_name=OLD-DATA, revision=7` → panel values show default,
save succeeds, raw becomes `schema_version=1, revision=8` with all other fields
defaulted. The old raw survives only as one of 5 revision rows. Plan §3/T51
requires explicit tested migration; ledger marks T51 partial, but the dangerous
part is not the missing migrator, it is that writes are not blocked while
`corrupted`/mismatched. Fix: store refuses save/reset/import-apply (409/422
`schema_version_incompatible`) until migration/rollback; export must not silently
export defaults under the stored revision number (`ImportExport.php:47-61`).

### A3. Ownership boundary leaks; capability truth in three places (−0.30)
Plan §3: domain logic in core, theme renders only; T03/T12 name core
`Admin/AjaxHandlers.php`. Reality: all seven panel AJAX endpoints, product/
category search queries, onboarding state derivation and export timestamp writes
live in theme `Panel.php:34-40,496-587,637-845`. Transport in theme is defensible;
search/onboarding domain rules are not. Tab→capability mapping is duplicated in
`Panel::tabSaveCapability` (`Panel.php:141-146`), `CoreOptions::fallbackTabs`
(`CoreOptions.php:123-141`) and core `CapabilityMatrix::matrix()`
(`CapabilityMatrix.php:72-112`) — and `CapabilityMatrix::allows()` has **zero
production callers** (tests only), so the "single matrix" is documentation, not
the mechanism. `CoreOptions.php` is a 703-line stringly-typed defensive adapter
(class-name constants, `method_exists` probing, normalize-everything,
`setDoubleForTests` test seam shipped in production, `CoreOptions.php:37-101`)
because core exposes arrays, not a typed contract the theme can depend on.
Fix: core handlers or a core `PanelService` with typed DTOs; theme calls it;
delete fallback/normalize layers; route every cap check through the matrix.

### A4. T55/T57 and audit fail-closed unbuilt (−0.30)
Ledger open: T55 (meta-cap trash/comment/media/coupon + refund gate), T57
(contact/external-link change confirmation), T58, T62. Without T55 the closed
native-cap list (`CapabilityMatrix.php:33-55`) is only half a mechanism:
`moderate_comments`/`edit_others_pages` etc. are granted while the meta-cap
filters that scope them do not exist. Audit of settings/import/role/coupon
events and fail-closed-on-audit-failure (plan §7.1) is absent (builder A open
item 3, integration §4.6). These are architecture, not polish: later phases
(orders/refund in phase 6) build on exactly these seams.

### A5. Duplication of primitives and validation (−0.20)
Grapheme length/truncate implemented three times in PHP
(`OptionsValidator.php:20-36`, `MetaRegistry.php:83-110`,
`OrderNotificationSettings.php:91-96` — the last with a different `mb_strlen`
fallback, so caps disagree when intl is absent) plus JS `Intl.Segmenter`.
Notification subject/body/recipients are validated twice with two default sets
(schema defaults `''`, `OptionsSchema.php:222-223`, vs settings defaults,
`OrderNotificationSettings.php:24-34`) and two placeholder/cap definitions.
Meta error strings live in `MetaRegistry`/`MetaSaver.php:90-99`, outside the
single `ErrorMessages` catalog the plan mandates (doc 02 §3; builder C admits).
Fix: one `Support\Grapheme`, schema as sole notification definition, catalog codes.

### A6. Import-token lifecycle defects (−0.15)
Probe: after a successful apply, replaying the token with a **different user and
different file** returns `ok + already_applied` — the applied check
(`ImportExport.php:123-128`) runs before user/file/expiry binding. No data
changes, but the token becomes an unauthenticated oracle and violates the stated
binding. Token records store the full imported values (incl. sensitive
recipients/templates) in `jaam_import_tokens.payload` forever: no prune on
expiry/apply anywhere (`WpdbOptionsDb.php:146-172`). Fix: binding checks first,
then idempotent replay; delete/expire token rows, store values only until apply.

### A7. Decoder nested-repeater semantics (−0.10)
Over-cap text inside a repeater item drops the whole item with generic
`bad_item_dropped`, no before/after lengths — probe: megamenu group with
40-grapheme title (cap 28) vanished, sibling kept, warning carried no lengths
(`OptionsDecoder.php:98-126`). Plan §3.1/§3.2 requires explicit truncation
warning with field + before/after for every forced cut; top-level strings do
this (`:84-95`), nested items do not. Unknown stored keys are warned on read
but silently dropped on next save (save `unknown[]` only reports input keys).

### A8. Dead / unwired production code (−0.15)
`SkuGovernance` (T59): test-only, no production caller; onboarding SKU item is
hard `null` (`Panel.php:513,556`). `heldRows()` unwired (A1).
`OptionsStore::reset_all()` (`:184`) has no UI/endpoint. `PricingHooks::batch()`
falls back to `InMemoryPriceBatchStore` when `$wpdb` is absent
(`PricingHooks.php:39-45`) — silent ephemeral state in production instead of
fail-closed. Invented caps/defaults (megamenu group titles not reference-checked,
sub-caps without §3.2 rows; builder A items 2/6, builder C decisions) are
recorded honestly but remain unratified schema truth.

### A9. Persistence-layer seams (−0.15)
`OptionsStore::make()` runs two `CREATE TABLE IF NOT EXISTS` on every
construction — i.e. on reads, incl. front preview (`OptionsStore.php:47-52`,
`PreviewDocument.php:104`) — while pricing tables are created only on
`admin_init` for `manage_options` (`PricingHooks.php:28-37`), so a seller-first
price apply can hit missing tables. No schema-version/migration mechanism for
any custom table. Direct `$wpdb` option writes bypass the WP object cache
(no `wp_cache_delete`/alloptions invalidation in `WpdbOptionsDb.php:72-91`), so
any future `get_option('jaamstore_options')` reader serves stale data. CAS
equality `option_value = %s` is collation-dependent, not binary-exact.
`insert_revision`/`prune_revisions` results are unchecked inside the commit
transaction (`OptionsStore.php:213-222`): a failed revision insert still
commits the option write, breaking "revision before every save".

### A10. Partial interaction architecture (−0.10)
Nested repeater reindex rewrites the first numeric bracket, corrupting megamenu
column moves (builder B item 6; integration §4.4). Metabox row move/remove/add,
dirty state and live previews have buttons but no JS behaviour (builder C open
1; T32/T35/T47 partial). Tools tab system-pages/cache/index are action slots
only (T20 partial); preview document exists but front sections are phase 4/5
(T13 partial). Ledger's 29 partials are honest; architecturally the seams
(slots/filters) are placed, the mechanisms behind several are not.

### A11. Documentation drift (−0.05)
Integration claims PHP coverage denominator 60/67 (`integration.md:16`) while
`phpunit.xml.dist:7` and the enforcing test say 61/68. Plan file paths
(`OptionsRepository.php`, core `AjaxHandlers.php`, `inc/Admin/MetaBoxes/*`,
`src/Media/TrustBadgeExtractor.php`) do not match shipped paths and no ADR
records the deviation. Builder B numbers are stale (integration §4.11 admits).

## Owner-only deductions (−0.35, separated)

G2 session/signatures, T24 real-data integration run, T58 timed merchant run,
admin-evidence screenshots + axe (pinned Chromium absent), probes JS-P0-T42/T43,
real SKU/price-row counts and T61 deferral decision in the merchant ledger
(`G2.md`, integration §4.12). None of these is fixable by code alone; G2
correctly stays red and no gate pass is claimed — that honesty is credited.

## Required to approach 9.5 (architect order)

1. Atomic batch claim + held-row child batch/admin queue (A1); block writes on
   schema mismatch/corrupt root + migration stub gate (A2).
2. Build T55 meta-cap/refund gate and T57 contact-change guard; audit log with
   fail-closed writes (A4).
3. Move panel AJAX/search/onboarding rules behind a core service; single
   capability mechanism actually called; shrink `CoreOptions` to a typed client (A3).
4. One grapheme/validation/catalog implementation; import-token binding-first
   replay + token pruning (A5/A6); nested decoder truncation warnings (A7).
5. Wire or delete dead code (A8); versioned table setup on activation, cache
   invalidation, binary CAS compare, checked revision insert (A9).
6. Nested-repeater reindex + metabox JS behaviours (A10); sync denominator and
   path deviations via ADR (A11).

No code was edited, nothing committed/pushed, `refrence/` untouched.
