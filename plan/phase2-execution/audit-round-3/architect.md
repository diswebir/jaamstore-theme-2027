# Phase 2 audit round 3 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–2.
Read: audit-round-2/architect, fix-round-2/{A,B,C,D,E-integration},
task-ledger, G2. Live WP not used (E's 32/32 live evidence treated as
reported, not re-claimed). Verified by me: PHPUnit **333/333, 4070
assertions**; Vitest **17 files, 397/397**; plan-consistency checker
**green, 0 failures, 1 warning** (156 docs at my run; stored output
already stale again — see C8). Own probe script (in-memory fakes +
real core/theme classes) re-ran the round-2 defect scenarios.

## Score

**9.10/10 headline; 9.45/10 excluding owner-only deductions.**
Up from 8.60/8.95 in round 2. Fix round 2 genuinely closed most of
B2–B6/B8: recovery leases, held queue, blocked-state escape, audit
catalog, wired sku/draft/tools/onboarding, DDL stamp-on-success.
Still **below the 9.5 bar** on both numbers: the one deduction fix
round 2 claimed but did not actually land in the theme is B1
(boundary/capability truth), the god-classes grew again, and the new
recovery machinery has its own unguarded edges (C2). Non-owner
deductions −0.55, owner-only −0.35 (itemized below).

## Round-2 deduction closure (probe-verified)

- **B1 boundary / capability truth ×3 — half closed.** Core side is
  real: `CapabilityMatrix::tabActions/tabSaveCapability/canSaveTab`
  (`CapabilityMatrix.php:150-182`), `allows()` now has production
  callers via `currentUserAllows()` — refund, bulk_prices ×2,
  apply_held_prices ×2, edit_coupons, upload_logo_svg,
  change_order_settings (grep-verified). But the matrix comment says
  "theme code must derive from it" and the theme does not:
  `Panel::tabSaveCapability` is still a hand-written `match`
  (`Panel.php:171-177`) and `CoreOptions::fallbackTabs` still carries
  its own caps (`CoreOptions.php:123-135`). Probe: matrix shop =
  `jaam_manage_storefront`, Panel shop agrees, fallback shop =
  `jaam_edit_prices`, fallback orders = `jaam_manage_orders` vs
  matrix/Panel orders-save = `manage_options`; **unknown tab:
  Panel fail-open `jaam_manage_storefront`, matrix fail-closed
  `manage_options`** (core save_tab is the backstop, so this is a
  truth defect, not a proven bypass). Only 6 of 39 matrix actions
  have a production caller; the rest of the panel still checks cap
  literals (`Panel.php:91-93,853`, `guardAjax`). Residual C1.
- **B2 stuck states / held queue — mostly closed.** Probe: child
  from `preview` parent → `parent_not_applied`; second active child
  → `held_child_exists`; stuck `applying` past lease resumes with
  same token, writes once, seals `applied`; `heldRows()` = 1 from
  the persistent queue (`BulkPriceBatch.php:466-481`,
  `WpdbPriceBatchStore::heldQueue:144`, panel view
  `PriceEditor.php:501+`, no `recent(50)`). Import stuck-`applying`
  reconciliation exists (`ImportExport.php:154-185`). Residuals C2.
- **B3 blocked dead end — escape closed, migration not.**
  `reset_all` is the audited escape hatch preserving corrupt raw as
  a revision (`OptionsStore.php:301-327`, event
  `settings_blocked_reset` in catalog, probe-verified); `reset_tab`
  stays blocked, correctly. T51's explicit tested migration is
  still unbuilt — decoder comments still promise "rollback/migration"
  (`OptionsDecoder.php:42,52`) with no migrator behind them. C3.
- **B4 audit catalog/completions — mostly closed.** Probe: all three
  silently-refused events plus `settings_blocked_reset`,
  `price_batch_recovered`, `substitute_product_rejected` are in
  `AuditLog::EVENTS`; source-scan test locks literals ⊆ EVENTS.
  Batch/coupon/logo/test-email/role completions are checked and
  fail-closed; contact audit moved inside the CAS transaction, alert
  after win (`OptionsStore.php:355-405`). Residuals C4.
- **B5 dead/wired-to-nothing — closed.** Duplicate
  `jaam_notifications_save` endpoint and `handleSave` are gone
  (grep: only comments/tests asserting absence). SKU report, draft
  autosave+recovery, tools, onboarding all have theme callers and
  core handlers now (`PriceEditor.php:172,223-228`,
  `admin-panel.js:933,974`, `Support/SystemTools.php`,
  `ShopManagerRole.php:171` onboarding filter). Residual C5.
- **B6 SchemaSetup — mostly closed.** Probe: all-DDL-fail →
  `createTables` returns false, no stamp; version 3, column
  migrations map, `information_schema` verification before stamping,
  `ensureIfNeeded` on `init`, `ensureWithSelfHeal` on `admin_init`
  (core main :449-456). Residual C6.
- **B7 duplication — not closed.** `ErrorMessages` still has zero
  references in `src/Meta/` and `src/Notifications/`; schema still
  has **0 `description` fields** (`grep -c` = 0), ~40 hints + enum
  labels still theme-side in `CoreOptions::fieldHint/enumLabels`.
  C (fix round 2) explicitly deferred this to A; A did not take it.
  C7.
- **B8 interaction/preview — mostly closed.** Preview renders/live-
  rebuilds main sections with Persian labels, draft UI exists, held
  queue view exists, nested-repeater clone fixed with DOM tests (E
  §2.1). Residual C5.
- **B9 documentation drift — partially closed, then re-staled.**
  D synced the round-1 remainders and G2 evidence honestly. But the
  ledger remainder column now describes the pre-fix-round-2 tree in
  at least 9 rows (C8), and no ADR records the plan-path deviation
  (G2 item 19 still open).

## Non-owner deductions (−0.55)

### C1. Boundary still leaks; capability truth still ×3; god-classes grew (−0.20)
Fix round 2 wired the matrix inside core but never made the theme
derive from it, so the three truths B1 named all still exist and
still disagree (probe above; fallback caps are not even read by
`Panel::renderHtml` — dead truth that will mislead the next editor).
Sizes since round 2: `Panel.php` 1034→**1259**, `PricingHooks.php`
897→**1442** (61 methods: batch handlers, coupon guard, single-price
guard, substitute guard, draft, SKU, maintenance cron),
`MetaCapGuard.php` 595→**736**, `CoreOptions.php` still 886 with
stringly class constants, `method_exists` probing and the
`setDoubleForTests` production test seam (`CoreOptions.php:53`).
No core `PanelService`/typed DTOs, no split of PricingHooks, and —
the cheaper option B1 offered — no ADR explicitly deferring the
boundary with the phase-6 cost named. Phase 6 (orders/refund) and
phase 3 (catalog/search) both build on exactly these seams.
Fix: theme derives tab caps from `CapabilityMatrix` (or core hands
the panel its tab/cap map in the context DTO); delete fallback caps
or make them view-only and named so; split PricingHooks by concern
(coupon / single-price / batch+handlers / maintenance); ADR if any
of this is consciously deferred past phase 3.

### C2. Recovery machinery has unguarded edges (−0.10)
Probe-proven: a batch stuck in `rolling_back` whose 7-day window
expires during the lease can **never** recover — `rollback()` checks
the window before resuming (`BulkPriceBatch.php:384-386`), so both
manual resume and `recoverStuck()` return
`rollback_window_expired` forever and the batch stays
`rolling_back` permanently (my probe: status unchanged after both).
Resume paths also do not re-claim: two actors (or cron
`recoverStuck` + manual resume) who both read `applying`+expired
lease both enter `executeApply` — idempotence saves the price
values, not the writer/history/audit duplication. `createHeldChild`
single-child is check-then-create with no atomic guard, so two
concurrent admins can both issue a child (the conflict check again
saves data, not workflow). `heldQueue` silently caps at 500
oldest-first — row 501+ falls out of panel and escalation exactly
like `recent(50)` did, just later, with no truncation signal.
Recovery latency: `recoverStuck` rides the escalation cron
(`twicedaily`, `HeldPriceEscalation.php:45`), so a 15-minute lease
can sit unrecovered ~12h unless the actor retries manually with a
token they may no longer have. Import recovery seals `applied` when
revision merely advanced past the bound revision
(`ImportExport.php:160-169`) — an unrelated settings save during
the stuck window makes a never-landed import report
`already_applied+recovered` success.
Fix: window check waived/extended on resume (or seal stuck
`rolling_back` to a terminal audited state); re-claim
(`applying→applying` with claimed_at CAS) on resume; atomic
single-child (unique active-child claim); held-queue truncation
count surfaced; import recovery verifies values/revision-token
match, not revision advance alone.

### C3. Still no schema migration (T51) (−0.05)
The escape hatch means a schema bump no longer bricks the panel,
but the only in-product path from an old/corrupt root is still
reset-to-defaults (losing every setting) or rollback. The first
real `SCHEMA_VERSION` bump in phases 3–8 will meet this. T51
remains partial in the ledger, honestly; architecturally the
migration stub/gate is still owed before any version bump ships.

### C4. Audit residuals: tools unaudited, docblock still overclaims (−0.05)
Tab-7 system tools (create pages / clear cache / rebuild index)
and permalink flush write state with **no audit event at all**
(`SystemTools.php` has no `AuditLog` reference; E §1.2 admits it,
catalog has no `system_tool_*` event — probe-verified).
`recoverStuck`'s `price_batch_recovered` audit return is unchecked
(`BulkPriceBatch.php:505-510`). Rejection/escalation audits remain
unchecked by design, which is defensible, but the `AuditLog`
docblock still says every fail-closed-set caller "MUST abort the
operation on false" (`AuditLog.php:18-21`) — as shipped that
sentence is false for rejections, escalation and recovery. Intent
rows are written outside the CAS transaction
(`OptionsStore.php:346-349`), so a losing save leaves an intent
with no completion — acceptable only if that semantics is stated.
Fix: add `system_tool_run` (or per-tool) events + checked record;
make the docblock state the actual three classes (intent /
completion-checked / rejection-best-effort).

### C5. Wired-but-thin seams (−0.03)
Tools are wired but `rebuild_index` is honestly cache-clear+count
until phase 3 (fine, if phase 3 inherits the hook contract);
`SystemTools` handlers check no capability themselves — the panel
gate is the only guard, and matrix action
`system_pages_and_cache` has zero callers. Variation second-confirm
fields repeat top-level names so the last pair wins (B's own note);
draft autosave leaves a `draft_saved` result transient for the next
panel load. Each small; together they are the seam-quality tax
phase 3/5 will pay if not named in the phase-3 entry contract.

### C6. SchemaSetup residuals (−0.02)
Self-heal recreates dropped **tables** but not dropped **columns**
(only the two mapped migrations are re-checked, and only when
`createTables` runs); `update_option` stamp result is unchecked
(`SchemaSetup.php:240-242`), so a failed stamp write still returns
true and re-runs DDL every `init` (safe, noisy). Column-migration
map covers only `status`/`claimed_at` — any other column added to
an existing table in a future version needs a map entry or it
silently never lands; nothing tests map-vs-table-definition drift.

### C7. Residual duplication (−0.05)
Unchanged from B7: meta/notification error strings outside the
`ErrorMessages` catalog; schema carries no descriptions/choice
labels, so ~40 hints and enum labels are theme presentation truth.
Phase 4/5 front rendering and any REST/app consumer will need the
same strings and will either duplicate them again or reach into
theme code. The plumbing already prefers schema description
(`CoreOptions.php:361-364`) — only the content move is owed.

### C8. Ledger/G2 drift re-staled by fix round 2 (−0.05)
The ledger was synced to fix round 1, then fix round 2 landed and
nobody re-synced the remainder column (E §6 admits counts/remaining
unchanged, but the remainders now assert falsehoods): T01 "no
auto-count test" (C added it), T10/T15 clone/reindex remainders
(B+E closed), T17 "manual slug, inverted tab-5 cap" (selects +
matrix landed), T20 "tools not wired in core" (SystemTools live),
T21 "`allows()` has no production caller" (wired), T53 "no held
queue view" (built), T61 "no UI autosave/recovery" (built), T62
"panel image field has no gallery" (built). Remaining sum 11.45 is
a pre-fix-round-2 estimate presented without re-estimate. Stored
checker output is stale again at my run (154→156 docs as
audit-round-3 reports land — partly inherent, but the "stored =
stdout" claim needs the integration step to re-run it after audit
reports land, not before). No path-deviation ADR (G2 item 19).
A G2 session reading this ledger overstates remaining work by
roughly the whole fix round 2.

## Owner-only deductions (−0.35, separated)

Unchanged in kind from round 2: G2 session/signatures and date
announcement (due 2026-12-24), T24 real-data integration run, T58
timed merchant run, admin-evidence screenshots + axe (pinned
Chromium absent, e2e CI run pending), PHP coverage CI-only, probes
JS-P0-T42/T43, real SKU/price-row counts, T61/T34/T35/T40/T62
deferral/acceptance decisions, retention-policy and
substitute-scan policy sign-offs. G2 correctly stays red; no gate
pass is claimed anywhere. None of these is fixable by another
agent round — but they also do not excuse C1/C2/C8, which are.

## Commit verdict

**Do not commit as phase-2 complete.** 9.10 < 9.5 headline and
9.45 < 9.5 excluding owner items; the excl-owner gap is now small
and specific, not structural everywhere. The tree is a sound
checkpoint if the owner explicitly wants one labelled incomplete
(G2 red, ledger 26 built / 35 partial / 1 open), but phase 3 must
not start until at least C1's theme-derivation and C2's
rollback-window/re-claim edges are closed, because phase 3 inherits
both seams. Fix round 3, architect order:

1. Theme derives tab capability from `CapabilityMatrix`; delete or
   rename fallback caps; unknown tab fail-closed in Panel (C1).
2. Rollback resume past window, resume re-claim, atomic
   single-child, held-queue truncation signal, import recovery
   value verification (C2).
3. `system_tool_*` audit events + honest AuditLog contract (C4);
   ledger remainder re-sync to fix-round-2 reality + remaining
   re-estimate + path-deviation ADR (C8).
4. Split PricingHooks by concern or ADR deferring it with phase-6
   cost named; schema descriptions/labels + meta errors into
   catalog (C1/C7); T51 migration gate before any schema bump (C3).

No code was edited, nothing committed/pushed, `refrence/` untouched.
