# Phase 2 audit round 4 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–3.
Read: audit-round-3/{synthesis,architect}, fix-round-3/{A,B,C,D,
E-integration}, task-ledger, G2, BUILD-STATE tail. Live WP not
activated by me; E's live matrix (paid-order 403s single+batch,
lazy tabs + unknown 422, draft checked-only/zero-selected 422,
held single-row reject, metabox caps, core-off degrade; DB backup
523,703B/65 tables restored, marker removed) judged as reported
evidence — it is specific, falsifiable and internally consistent,
and it covers exactly the surfaces unit tests cannot. Verified by
me: targeted PHPUnit fix-r3 files **46/46, 511 assertions OK**
(Phase2FixRound3A/B + FixRound3C/D, portable PHP 8.4.23); own
probe script (real core/theme classes) for cap derivation,
migration, draft seam, schema descriptions; ledger re-counted by
script: **62 rows, 26 built / 35 partial / 1 open, remaining sum
exactly 6.60** (+ GW 0.85 = 7.45).

## Score

**9.35/10 headline; 9.70/10 excluding owner-only deductions.**
Up from 9.10/9.45 in round 3 (+0.25 both). Fix round 3 closed
nearly every architect deduction I itemized — C1 theme derivation,
C2 recovery edges, C3 migration, C4 tools audit, C6 DDL, C7
descriptions/catalog, C8 ledger — which is why excl-owner now
clears 9.5. Headline does not: owner-only items are unchanged in
kind and none was closed by this round (−0.35, same as r3), and
the god-classes grew again with no split and no deferral ADR.
Non-owner deductions −0.30, owner-only −0.35 (itemized below).

## Round-3 deduction closure (probe/grep-verified)

- **C1 boundary/capability truth — closed in substance.**
  `Panel::tabSaveCapability/canSaveTab` delegate to
  `CapabilityMatrix` when core exists (`Panel.php:195-232`);
  probe: unknown tab cap = `manage_options`, admin
  `canSaveTab('nope')` = **false** (fail-closed even for admin),
  shop = `jaam_manage_storefront`, orders = `manage_options` —
  matrix, Panel and `CoreOptions::tabs()` (`CoreOptions.php:121-127`
  overwrites capability from matrix) now agree.
  `fallbackTabs()` caps are all `null`, labels/order only
  (`CoreOptions.php:140-151`, probe-verified). `viewCapabilities()`
  derives from matrix rows (`Panel.php:42-57`), PreviewDocument
  reuses it, logo-upload and held-apply gates call
  `allows/currentUserAllows`. Residual literals in D1.
- **C2 recovery edges — mostly closed.** Rollback window gates
  *starting* only; resuming `rolling_back` past day 7 proceeds,
  all-conflict resume stays `rolling_back`/lease-expired instead
  of sealing to `applied` (`BulkPriceBatch.php:474-520,556-572`).
  Resume re-claims atomically (`reclaim` conditional UPDATE on
  status+claimed_at, `WpdbPriceBatchStore.php:419-438`; loser gets
  `claim_lost`, never writes). Single held child is atomic:
  parent row `FOR UPDATE` + check + insert in one transaction
  (`WpdbPriceBatchStore.php:445+`, `BulkPriceBatch.php:151`).
  Import recovery seals only on landed proof — exact post-import
  revision token or values-equal with revision advanced; bare
  revision advance releases/invalidates honestly
  (`ImportExport.php:154-188,243-268`). Held queue cap is explicit
  in core (`heldQueueView` rows/total/shown/limit/truncated,
  `BulkPriceBatch.php:601-617`) and escalation names truncation
  (`HeldPriceEscalation.php:121-161`) — but the panel still
  discards it (D2).
- **C3 T51 migration — built and tested.** `SCHEMA_VERSION = 2`
  (`OptionsSchema.php:22`); pure step chain
  `OptionsDecoder::migrateValues` (unknown/zero/newer/missing-step
  → null → blocked). Probe: v1 root with unknown key migrates
  unblocked, `migrated_from=1`, warnings
  `[unknown_key, schema_migrated]`, known value carried; v3 root
  blocked. Next commit stamps v2; older export files migrate
  through the same steps, caps checked before migration.
- **C4 audit — closed.** `system_tool_run` + `price_held_rejected`
  + `paid_order_reduction_rejected` in `AuditLog::EVENTS`;
  docblock rewritten into the three honest classes
  (intent/completion fail-closed, rejection checked-with-retry+
  alert, escalation/recovery checked); `recordChecked/
  recordRejection` wired at rejection/completion sites across
  PricingHooks/MetaCapGuard/HeldPriceEscalation; system tools
  re-check `system_pages_and_cache` inside core, intent
  fail-closed, completion failure returns explicit failure
  (`SystemTools.php:200-238`). `recoverStuck` audit failure
  surfaces as `audit_failed` (`BulkPriceBatch.php:650-660`).
  Residual actor-0 seam in D3.
- **C5 wired-but-thin — mostly closed.** Draft endpoint is now a
  direct JSON answer with truthful HTTP status and no result
  transient (`PricingHooks.php:352-398`); zero-selected autosave
  422 `draft_empty` never overwrites (E live-verified);
  per-variation second-confirm fields; onboarding attribute/SKU
  ticks no longer premature. `rebuild_index` still honestly
  cache-clear+count until phase 3 — acceptable, contract named.
- **C6 SchemaSetup — closed.** `expectedColumns()` parses column
  definitions from the CREATE bodies, `columnMigrations()` returns
  all of them (hand-kept map drift impossible);
  `ensureWithSelfHeal` recreates on dropped table **or column**;
  stamp verified by read-back, failed stamp returns false
  (`SchemaSetup.php:130-163,185-217,300-308`).
- **C7 duplication — closed.** Probe: 53 schema fields, **0 missing
  descriptions** (field + repeater subfield), **0 plain-list enum
  choices** (all `value => Persian label`). Theme hint/enum maps
  deleted by E; only type-level generic hint remains
  (`CoreOptions.php:243-260`). Meta error strings moved to
  `ErrorMessages` catalog (97 codes, plan table synced 108 domain
  rows); `MetaRegistry/MetaSaver` reference it. Notification codes
  exist in catalog but have no rendering consumer yet (D4).
- **C8 ledger/G2 drift — closed.** Remainder column re-synced to
  fix-r2 then fix-r3 reality (T01/T51/T17/T20/T21/T56/T61 rows
  name the fix round that closed them); remaining re-estimated
  11.45 → 7.15 → **6.60** with explicit scale, gate work GW1–GW5
  priced at **0.85**, capacity confrontation redone (session ≥7
  working days after announcement, QA bottleneck named, pre-start
  alternative named). Counts honestly unchanged 26/35/1 — no
  builder self-promotion. Checker stored output refreshed last,
  green, hash-stamped. Still open: path-deviation ADR (G2 item
  19) — D4.
- **Dual endpoints / stuck transients — closed.** No
  `jaam_notifications_save` handler (grep: only comments + tests
  asserting absence). Price-result transient is read+deleted
  before the capability return (`PriceEditor.php:60-74`), draft
  autosave creates none, logo transient read-once on full page
  only; remaining transients are TTL-bounded caches/results.

## Non-owner deductions (−0.30)

### D1. God-classes grew again; no split, no deferral ADR; residual cap literals (−0.12)
Sizes since r3: `Panel.php` 1259→**1446** (44 methods),
`PricingHooks.php` 1442→**1544** (64 methods: batch handlers,
coupon guard, single-price guard, substitute, draft, SKU,
maintenance), `MetaCapGuard.php` 736→**1106**. `CoreOptions.php`
886→817 (hint/enum deletion) is the only shrink. Fix round 3 was
the third consecutive round to add to these classes without the
split or the ADR-with-phase-6-cost that C1 offered as the cheaper
option. Phase 3 (catalog/search) builds on Panel/PriceEditor
seams and phase 6 (orders/refund) on PricingHooks/MetaCapGuard —
the cost is now being deferred into exactly the phases that pay
it. Residual boundary literals: degraded-mode fallbacks
(`Panel::VIEW_CAPABILITIES`, tab match `Panel.php:36-40,202-205`
— documented and fail-closed, but a second truth that can drift),
`guardAjax` hardcodes `manage_options` for non-tab endpoints
(`Panel.php:986-989`), `BulkPriceEditor::CAPABILITY =
'jaam_edit_prices'` is a core-side literal duplicating the matrix
`bulk_prices` row (PriceEditor gates on it, `PriceEditor.php:76-79`),
`currentCaps()` hardcodes `jaam_upload_logo_svg`. Only 8 of 39
matrix actions have a production `allows/currentUserAllows`
caller (grep-verified); the rest of the matrix is still
documentation, not enforcement.
Fix: split PricingHooks by concern (coupon / single-price /
batch+handlers / maintenance) or ADR deferring it with phase-6
cost named, before phase 6 entry; derive degraded fallbacks from
one named mirror test against the matrix; gate PriceEditor via
`currentUserAllows('bulk_prices')`.

### D2. Recovery residuals: panel discards held truncation; reject/save races; cron latency (−0.07)
The panel still calls `heldRows()` (`PriceEditor.php:93`), which
throws away total/truncated — row 501+ still falls out of the
*panel* silently; only escalation names it. C2's fix is
half-wired at the exact surface the merchant decides on.
`rejectHeldRow` audits **before** a whole-batch `save()`
(`BulkPriceBatch.php:210-231`): if save throws/fails the audit
says rejected while the row stays held, and a concurrent child
apply / second reject / `syncParentHeld` whole-batch save can
lost-update the rejection (and vice versa). Same whole-batch
overwrite pattern in `syncParentHeld` (`:457-472`). Apply writes
its intent audit before claim/reclaim, so a `claim_lost` loser
leaves a duplicate intent row. Recovery latency unchanged:
`recoverStuck` rides the `twicedaily` escalation cron
(`HeldPriceEscalation.php:45`, `PricingHooks.php:78,102-105`), so
a 15-minute lease can sit ~12h unrecovered.
Fix: panel consumes `heldQueueView` and renders «نمایش ۵۰۰ از N»;
reject becomes a conditional item update (or audit after save
with checked result); intent audit after successful claim;
hourly recovery hook or recovery check on panel load.

### D3. New fix-r3 seams with honesty/boundary gaps (−0.06)
- **Draft save seam is void**: `PriceDraft::autosave` returns true
  unconditionally after calling the save closure
  (`PriceDraft.php:38-50`); production closure ignores
  `update_user_meta`'s return (`PricingHooks.php:333-342`).
  Probe: a save closure that persists nothing still yields
  `autosave() === true` → HTTP 200 `saved:true`. The round's
  headline honesty fix still claims success on a failed DB write.
- **SystemTools actor-0 bypass**: `auditedRun` runs the tool
  uncapped and unaudited when no user is logged in
  (`SystemTools.php:206-211`) — documented as a unit seam, but it
  is production code: any future cron/CLI caller inherits a
  silent unaudited path. Same pattern class as OptionsStore's
  non-WP trusted caller.
- **Lazy-tab boundary is correct but wasteful**: `ajaxTabPanel`
  nonce + canView + unknown-tab 422 fail-closed, same
  `tabSectionHtml` as eager, sensitive fields hidden by
  FieldRenderer, tools gated to admin — boundary holds. But
  `panelContext(false)` still computes all values, revisions and
  onboarding for every single-tab fetch (`Panel.php:282-323`),
  and the settings search index ships label/key/description of
  sensitive fields to any panel viewer with only a `hidden` flag
  (`Panel.php:383-397`) — client-side hiding of server-sent data.
- **Options cache CAS**: write-through is post-commit only and
  stale cache can only lose CAS (409), never overwrite — sound.
  But `invalidateOptionCache` read-modify-writes
  `notoptions`/`alloptions` non-atomically
  (`OptionsStore.php:425-440`), and `raw_option()` via
  `get_option` now passes through `pre_option_/option_` filters,
  so a filter can make the CAS expected value never match
  (fail-closed, but a new false-conflict surface on shared hosts).
- **ROW_CAP / prunes**: ROW_CAP=200 slices child ids before the
  include query and reports truncated/omitted — sound; full
  `rows()` scan stays uncapped by design (CSV/SKU), bounded only
  by MAX_PAGES. Prune chunks are bounded with status/held
  re-checked in the DELETE — sound; a chunk whose rows all claim
  between select and delete re-selects the same ids for the
  remaining chunks (bounded waste, no correctness loss).

### D4. Documentation/catalog residuals (−0.05)
Path-deviation ADR still unwritten (G2 item 19, owner core,
G2S−2) — fourth round carrying it. Notification error codes were
added to the catalog but nothing in `src/Notifications/` renders
through `ErrorMessages` (grep: codes emitted as bare strings by
`OrderNotificationSettings`, catalog is a parallel truth until a
consumer exists). Schema-migration warning (`schema_migrated`,
dropped unknown keys) is logged but never surfaced to the
merchant before the next save permanently drops those keys.
Descriptions are keyed by bare subfield name
(`OptionsSchema.php:263-355`), so `label/title/url/image`
subfields share one generic hint across repeaters — single-sourced
but not per-field truth. Stored checker output will re-stale as
audit-round-4 reports land (inherent; integration must re-run it
last, as E did).

## Owner-only deductions (−0.35, separated, unchanged from r3)

G2 session/signatures and date announcement (due 2026-12-24,
session ≥7 working days after), T58 timed merchant run (the one
open task), T24 real-data integration, axe/keyboard/screen-reader
+ admin screenshots (pinned Chromium absent, e2e 66 tests listed
not run), PHP coverage CI-only (denominator 76/83), probes
JS-P0-T42/T43, real SKU/price-row counts, T34/T35/T40/T43/T61/T62
deferral/acceptance decisions, retention-policy and
substitute-scan policy sign-offs. G2 correctly stays red; no gate
pass is claimed anywhere. None of these is fixable by another
agent round, and none is treated as done in this score.

## Commit verdict

**Commit as a checkpoint: YES, if the 8-persona average clears
9.5. Commit as phase-2 complete / G2 pass: NO.** My headline
9.35 is below 9.5 only because of owner items no agent round can
close; excl-owner 9.70 says the code/architecture is past the
bar. The tree is a sound, honestly-labelled checkpoint (G2 red,
ledger 26/35/1, remaining 6.60+0.85). Conditions:

1. Commit message/label must state incomplete: G2 red unsigned,
   T58 open, axe/T24/CI evidence pending. Phase 3 must not be
   declared started on a "phase 2 done" claim.
2. Before phase 3 builds on the panel seam: panel held-truncation
   signal (D2) and draft save-result seam (D3) — both small,
   both merchant-truth surfaces.
3. Before phase 6 entry: PricingHooks/MetaCapGuard split or ADR
   with cost named (D1); path-deviation ADR (D4) by G2S−2 as
   already owned in G2.

To reach max efficiency from here, in order: (1) D2 panel
truncation + reject conditional update; (2) D3 draft seam returns
the meta-write result, SystemTools actor-0 path removed or
explicitly capability-gated; (3) D1 split/ADR; (4) D4 ADR +
notification catalog consumer + migration warning surfaced.
Owner items remain the headline ceiling until Reza/merchant act.

No code was edited, nothing committed/pushed, `refrence/` untouched.
