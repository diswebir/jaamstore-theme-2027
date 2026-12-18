# Fix round 2 — B: theme panel / JS

Scope: `inc/Admin` panel files (`Panel`, `FieldRenderer`, `CoreOptions`,
`PriceEditor`, `Metaboxes`) + admin JS/CSS. No commit, no push.
No gate-pass claim; evidence below is test output only.

Partition exceptions (disclosed): `inc/Setup/PreviewDocument.php`
(preview live sections were assigned to B), `scripts/package-theme.mjs`
(required entries for the new JS files), budget accounting in
`tests/js/fix-round2-a.test.mjs`, and three intentional-contract test
updates (`FixRound1CTest` metabox handle, `Phase2PanelTest`
aria-current removal + attr empty=auto).

Concurrent work integrated, not overwritten: lazy tab 5
(`tab5_lazy`/`ajaxTab5Extra`/`shouldRenderEagerly`, agent C/D) — B added
the JS loader (shop activation + manual retry button, `initPrice()`
rebind after injection; confirm-submit and draft-apply are delegated).

## Fixed

- **JS split + budget**: `admin-panel.js` (panel entry),
  `admin-metabox.js` (metabox entry), `admin-shared.js` (helpers +
  confirm dialog). Source gzip (sum of per-file gzip -9, the budget
  test metric): panel graph (panel 12,560 + shared 2,502 + timings 787
  + tinymce-table 660) = **16,509** vs cap 18,432 (1,923 headroom;
  was ~150). Metabox graph = **6,615**. Budget test now asserts each
  graph ≤ cap − 1,500. Admin CSS bundle gzip 5,636 (cap 10,240),
  bundles rebuilt, `--check` no drift.
- **Nested repeater**: chrome (counter/add/empty/template/items/tools/
  legend) is direct-child scoped (`directChild`/`directItems`); one
  delegated root handler for add/remove/up/down/collapse/drag, so
  cloned nested repeaters work. Cloned media/color controls work via
  root delegation (panel) and document delegation (metabox); new
  attachment always resets alt (no stale alt).
- **Stale price transient**: `PriceEditor::render()` deletes
  `jaam_price_result_{user}` after read; logo result transient likewise
  read-once in `Panel::renderPage()`.
- **Trust badge empty ≠ clear** (theme guard): metabox JS injects an
  explicit clear checkbox; empty textarea without the tick is removed
  from submission so the stored badge survives unrelated saves.
  **Coordinate C/core**: `Metabox/Service.php` + core saver should make
  empty raw badge mean "no change" server-side with a named explicit
  clear field (same pattern may apply to the map iframe). JS guard is
  not a substitute.
- **Metabox reindex**: own-row aria-labels and direct legend renumber
  in Persian digits, up/down disabled at ends, moves/add/remove
  announced in a polite live region (previews stay aria-hidden).
- **Confirm dialog**: shared `createConfirm` builds `.jaam-confirm`
  styled outside `.jaam-panel` (CSS added), focus trap/return, named
  OK action, fail-closed; no `window.alert`/`window.confirm` in
  panel/metabox JS (missing media uses the dialog).
- **Tabs/hash**: ArrowUp/ArrowDown for the vertical desktop tablist
  (Left/Right kept), Home/End; `aria-current` removed (aria-selected
  only); dirty-rejected hash change restores the active tab hash.
- **Combobox keyboard**: product/category picker is a real combobox
  (aria-controls, aria-activedescendant, aria-expanded,
  aria-autocomplete, option aria-selected, arrows/Enter/Escape, no
  nested button); settings-search options likewise button-free.
- **Onboarding**: checklist renders once (tools tab); top summary is
  count + link. `attr_*` all-empty = auto-detect counts as reviewed,
  partial map stays open, all-set reviewed; hints say so. Theme reads
  proposed core stamps `jaam_sku_health_ok` / `jaam_test_order_done`
  when present, else stays null (unchecked) — **coordinate A/core**
  to stamp them and seller-security state, or fill
  `jaam_panel_onboarding_context`. No core consumer of `attr_*` found
  yet: empty=auto is currently the presentation contract; the
  phase-3 consumer must honor it.
- **Attribute/icon pickers**: `attr_slug`/`filter_slug`/`attr_*`/`slug`
  and `icon` fields render selects (Woo attributes via
  `wc_get_attribute_taxonomies()`, icons via `Icons::all_choices()`
  with Persian labels); empty option carries the semantics; unknown
  stored value preserved as a selected option. Hints updated.
- **Preview live main sections + Persian names**: PreviewDocument
  renders megamenu columns/links, all hero slides, and home sections
  with Persian labels (never raw keys); inline script live-rebuilds
  brand, search placeholder, megamenu groups/columns/links, every
  hero slide, and section order/enabled from unsaved fields
  (textContent only, origin + nonce checked). `entriesToObject()` now
  returns real arrays for repeater indices (contract change, test
  updated). Panel preview scope copy updated to match.
- **Held queue panel view with age**: persistent «قیمت در انتظار
  تصمیم» section from `PricingHooks::batchService()->heldRows()`
  (defensive try/catch): title, current → proposed price, percent,
  age (Persian minutes/hours/days), overdue state; admin gets the
  per-batch `jaam_price_held_child` decision form, seller sees the
  queue without the action. Core limitation noted: `heldRows()`
  scans only `recent(50)` batches (A/core territory).
- **Logo upload form**: identity tab sibling multipart form posting
  `jaam_logo_upload` with nonce, `revision_token`, `jaam_logo` file
  input, confirm-submit; capability-gated with an honest hint;
  result notice from the read-once transient.
- **Draft autosave trigger + recovery UI (T61)**: price form carries
  `data-jaam-draft-nonce`/`data-jaam-draft-url` + live status; JS
  debounces (`ADMIN_PRICE_AUTOSAVE_DEBOUNCE_MS` from timings.js) and
  posts the grid to `jaam_price_draft` with manual redirect, stating
  real prices did not change. Recovery form posts
  `jaam_price_draft_recover`; result renders saved age + row count +
  apply button that fills grid inputs and selects rows (delegated,
  works after lazy load); expired/absent draft stated explicitly.
  Note: core draft handler sets a result transient even for autosave
  fetches; next panel load renders `draft_saved` honestly —
  coordinate A/core if autosave should skip the transient.
- **SKU report UI**: form posts `jaam_price_sku_report`; result
  renders total, missing/duplicate/invalid counts, fix list (capped
  at 100 with a truncation note) with Persian issue labels.
- **Tools slots UI**: system-pages / clear-cache / rebuild-index
  buttons with confirm dialog posting AJAX `jaam_panel_tool`;
  endpoint is nonce + `manage_options` guarded, whitelists tool
  names, fires `jaam_panel_tool_{tool}` filter for core, and returns
  an honest 503 «وصل نشده» until core registers a handler — never
  fake success. Existing `jaam_panel_tools_extra` slot kept.
  **Coordinate A/core**: hook names are proposed, not agreed
  (D's JS fixture used `flush_cache`; B's UI/whitelist uses
  `clear_cache` — pick one name in integration).
- **Single-price confirm fields**: `jaam_price_second_confirm` +
  `jaam_price_change_reason` rendered on product pricing, variation,
  quick-edit and bulk-edit surfaces with Persian explanation.
  Limitation: variation rows repeat top-level names, core reads
  top-level POST so the last submitted pair wins — core coordination
  if per-variation reasons are required.
- **44px targets**: price row/select-all checkboxes wrapped in
  `.jaam-check` labels (44px hit area), filter `summary` 44px,
  confirm buttons, search options, price-confirm labels; metabox/
  notification input borders moved to `--gray` for contrast.
- **Percent placeholder**: Latin `e.g. 5 or -5` (number inputs reject
  Persian digits) + hint that percent applies only to selected rows.
- **Price result a11y**: live region wraps only the summary
  (`data-jaam-price-result`, tabindex -1); JS activates the shop tab
  and focuses it; forms stay outside `role=status`.

## Tests (evidence)

- `npx vitest run` — **17 files, 393/393 passed** (includes new
  `tests/js/fix-round2-b.test.mjs`, 10 tests; updated
  phase2-panel/dom + fix-round1-c + fix-round2-a budget accounting).
- `php vendor/bin/phpunit` (portable PHP 8.4.23) — **323 tests,
  4,008 assertions, OK** (includes new
  `tests/php/Phase2FixRound2BTest.php`, 9 tests / 58 assertions).
- `node scripts/build-css-bundles.mjs --check` — 18 files, no drift.
- `php -l` clean on Panel, PriceEditor, FieldRenderer, CoreOptions,
  Metaboxes, PreviewDocument.

Not done / not claimed: live WordPress/browser verification (no
browser in this subagent), coverage thresholds for the new JS files
(integration/D), package required-entry length assertions if any
outside the suite run above.
