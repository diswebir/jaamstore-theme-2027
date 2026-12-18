# GW8-B — Panel seam split + VIEW_CAPABILITIES mirror (+GW11 notice)

Builder B, phase-3 entry, base HEAD `33dc6d6` (phase-2 incomplete
checkpoint; tree at start: only BUILD-STATE heartbeat edit).
Scope per ledger GW8 row 177 + entry programme lines 259–270 and
ADR-027(a)(b): split theme `Panel.php` seam
(`PanelOnboarding` + `PanelSearch`, 1.0) + mirror test
`VIEW_CAPABILITIES` equals capability-matrix rows (0.10) = 1.10.
No commit/push. `refrence/` untouched. Core `RestDispatchGuard`
(GW21, builder A parallel) untouched by B. Ledger/G2 docs untouched.

## Lines before/after

| File | Before | After | Delta |
|---|---|---|---|
| `wp-content/themes/jaamstore/inc/Admin/Panel.php` | 1819 | 1550 | −269 |
| `wp-content/themes/jaamstore/inc/Admin/PanelOnboarding.php` | — (new) | 207 | +207 |
| `wp-content/themes/jaamstore/inc/Admin/PanelSearch.php` | — (new) | 168 | +168 |
| `wp-content/themes/jaamstore/inc/Admin/PriceEditor.php` (GW11) | 1891 | 1900 | +9 |
| `tests/php/Phase3EntryGw8Test.php` | — (new) | 4 tests / 36 assertions | — |

Moved bodies are verbatim from `Panel.php@33dc6d6` except exactly
5 intended lines: `onboardingHtml` private→public, and in
`PanelSearch::ajaxSearchItems` the four `self::` references to
Panel-owned truth became `Panel::NONCE_ACTION`, `Panel::jsonError`
(×2), `Panel::canView(Panel::currentCaps())`. Verified by script
against `git show HEAD:…/Panel.php` (onboardingItems/Context
150/150 lines verbatim; onboardingHtml 40/41; search 149/153).

Seam shape (behaviour-preserving):

- `PanelOnboarding`: `onboardingItems`, `onboardingContext`,
  `onboardingHtml` (ADR-027 names). Panel internal calls rewired
  directly; `Panel::onboardingItems/onboardingContext` remain as
  delegating wrappers (public API + existing tests unchanged).
- `PanelSearch`: `ajaxSearchItems`, `searchItems`,
  `searchItemsUncached`, `normalizeFaQuery`. Registered AJAX
  callback stays `[Panel::class, 'ajaxSearchItems']`;
  `Panel::ajaxSearchItems/searchItems/normalizeFaQuery` are
  delegating wrappers.
- `Panel::currentCaps()` and `Panel::jsonError()` widened
  private→public `@internal` so the search seam shares the one
  nonce/capability/JSON-error truth instead of duplicating it.
- `Panel.php` `require_once`s both siblings after the namespace:
  production PSR-4 autoloading resolves them anyway, and 22 unit
  suites require `Panel.php` directly without the autoloader.
  Cost: two small files load whenever Panel loads (admin,
  core-dependent service only).

## Mirror test (GW8 0.10)

`tests/php/Phase3EntryGw8Test::testViewCapabilitiesMirrorCapabilityMatrixRows`:
`Panel::VIEW_CAPABILITIES` must equal, exact list and order,
`['manage_options']` + seller caps of matrix rows
`view_dashboard`, `bulk_prices`, `view_order_settings`; each row
must grant a non-empty seller cap; derived
`Panel::viewCapabilities()` equals the same list; `canView`
accepts each cap and rejects `edit_posts`/empty. Mutation proof:
changing the const's `jaam_edit_prices` → `jaam_edit_prices_mut`
turned the test red (1 failure), restored green.
Same file locks seam delegation identity
(Panel wrappers ≡ seam classes) and the GW11 behaviour below.

## Growth baseline + coverage denominator

- `scripts/growth-cap-baseline.json`: Panel baseline 1790 → **1550**
  (delta recorded in the note: −269 vs the 1819 tree, −240 vs the
  fix-round-7 baseline). PricingHooks 2252 / MetaCapGuard 2967
  unchanged by B (current 2299/+47, 3016/+49, within +50 cap).
  `node scripts/check-growth-cap.mjs` green, Panel delta +0.
  Builder A (GW21, parallel) appended its RestDispatchGuard-split
  baselines to the same file/note on top — merged cleanly.
- Coverage denominator: B's two new theme files moved it
  83/90 → 85/92 (`phpunit.xml.dist` comment +
  `tests/js/fix-round4-b.test.mjs` lock updated); A's five new
  core files then moved it to **90/97** in the same files.
  Integrator recounts the final merged tree.
- `tests/js/phase2-fix-round5-e.test.mjs` baseline lock updated
  to Panel 1550.

## JS graph / bundles — unchanged

No JS file touched. Exact pins asserted green in
`phase2-fix-round5-e` + `phase2-fix-round8-b` and the full
Vitest run: initial graph **16623** gzip (cap−1500 = 16932,
headroom **309**), `admin-picker.js` **2195/2250**,
`admin-apply.js` **1498/1500**. Theme package gains the two new
PHP files (expected 132 → 134 entries; package-theme suite green,
entry count is integrator evidence).

Chunk URLs: dynamic imports in `admin-panel.js`
(`./admin-tools.js`, `./admin-apply.js`, `./admin-price.js`,
`./admin-picker.js`) are still unversioned relative URLs.
Versioning them is **not** in GW8 scope per the ledger (GW8 =
panel split 1.0 + mirror test 0.10 only) and would change the
pinned 16623 graph; noted here for the integrator/owner, not done.
The enqueued entry script itself is versioned by max filemtime
across the graph incl. lazy chunks (`Panel::enqueue`).

## GW11 (0.10) — done separately, cheap theme fix

Problem: a pending price result lives in the lazy shop tab;
without JS the tab never loads, the result is invisible, and the
600s transient expires unseen. Fix (PHP only, no JS/bundle cost):

- `PriceEditor::hasPendingResult()`: peek-only check (non-draft
  `jaam_price_result_<user>` transient present);
  `shouldRenderEagerly()` reuses it, behaviour unchanged.
- `Panel::panelContext` (full page only, shop-viewable users):
  `price_result_pending` flag from the peek — transient **not**
  consumed, so `PriceEditor::render()` stays the read-once
  consumer inside the shop tab.
- `Panel::renderHtml`: persisted notice
  (`data-jaam-price-result-pending`, `role="status"`) rendered
  before the tablist, outside every lazy/hidden tab — visible on
  a plain load with or without JS, on every load until the
  result is seen; Persian text + link to `#jaam-tab-shop`
  (hashchange activates the tab when JS runs).
- Locked by `Phase3EntryGw8Test`: notice present/absent, before
  `role="tablist"`; peek does not consume; `draft_saved` never
  counts. Residual limit, stated honestly: without JS the user
  sees that a result is waiting but still cannot open the shop
  tab to read its details before the 600s transient expires —
  full no-JS result rendering was not cheap/safe inside GW8.
  Ledger/G2 disposition of GW11 remains the integrator's/owner's.

## Tests run (this tree, A parallel changes included where noted)

- Baseline before edits: `Phase2PanelTest|Phase2SearchTest`
  31 tests / 307 assertions OK; growth-cap green (+29 Panel).
- After: same filter 31/307 OK; theme subset (Panel, Search,
  GW8, FixRound2B–12B, FixRound2C) **201 tests / 1747 assertions OK**.
- Full PHPUnit: **728 tests / 10699 assertions OK**
  (724 at checkpoint + 4 GW8).
- Full Vitest: **527 tests / 32 files OK** (incl. growth-cap,
  denominator 90/97 after A, bundle pins, package-theme).
- `php -l` clean on Panel, PanelOnboarding, PanelSearch,
  PriceEditor, Phase3EntryGw8Test (PHP 8.4.23 portable runtime).
- Not run by B: live WP/Woo probe, e2e/axe, coverage — integrator
  evidence step. No commit, no push.
