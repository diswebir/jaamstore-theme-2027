# Phase 6 fix round 2 — client (items 1–10)

HEAD a89c0be, no commit/push, `refrence/` untouched, no live WP run
(integrator). Targeted test after each fix; final targeted suite
`tests/js/phase6-fix2-client.test.mjs` **15/15 green**, plus updated
existing suites (below). Paths relative to `wp-content/themes/jaamstore/`
unless noted.

## Shared files with the parallel server builder (explicit, minimal)

- `inc/Setup/Enqueue.php` — mine: tray charge, lazy budgets, modal out of
  MODULE_PRELOAD, Store modulepreload, ASSET_VERSION resync
  (`1.0.0+9c8f3000`). **1714 lines = growth baseline 1664 + 50 exactly**:
  any further line from server/integrator trips growth-cap; seam for
  auto-chunk logic is `ClientConfig::autoChunks/storePreloadPath`.
  Integrator must re-run `npm run sync:version` + `build:js` +
  `build:css` after merging both sides.
- `vitest.config.mjs` (coverage floors, item 9), `plan/README.md` §7 +
  `plan/00-…/08-…md` ADR-033 + `plan/phase0-execution/plan-consistency.py`
  allowlist (item 8), growth baseline was server-edited (JS birth caps;
  note says integrator re-ratchets JS sizes — store.js is now 760 lines
  vs baseline 757, compare.js 346/346, orders.js 765/765, picker 337/341).
- Not touched by me: CheckoutContract/cart collaterals (server items
  17/18), BUILD-STATE, gate records. Known red not mine:
  `fix-round4-b` PHP coverage denominator 291→292 (server's new
  `Orders/OrderMeta.php`).

## 1) Picker double-init + suggestion rail — closed
Removed module-bottom auto-init in `assets/js/compare-picker.js`;
`initComparePicker` is idempotent per dialog (WeakMap handle, :59-65),
so one document click listener, one suggestions fetch, one toast.
`refreshSuggestions()` re-queries the rail node every call and binds
once per node; `assets/js/compare.js` rebuild calls it (plus
`syncCategorySelect`) whenever the fresh fragment has a rail, so
back-to-0 repopulates + rebinds the rail. Test: second init returns
same handle, 1 click listener, fresh rail node populated and clickable
exactly once.

## 2) Quote dead-end — closed
`assets/js/orders.js`: every quote exit restores submit via
`syncSubmit()` (empty province/city branch included, :286); submit is
aria-disabled, never disabled. `quotedKey` tracks the quoted
province|city|postcode; input (debounced 400ms) + change re-quote, and
submit with a stale key re-quotes instead of submitting on the previous
city's radios (:372). Test: clear city mid-quote → submit enabled,
stale quote answer does not resurrect old radios.

## 3) shipping_method RadioNodeList crash — closed
`fieldEl()` (orders.js:25) normalizes RadioNodeList to checked/first
radio (fallback shipping fieldset); the `data-error="shipping_method"`
span is created client-side if the contract markup lacks it, radios get
`aria-describedby` + `aria-invalid`, first invalid is DOM order, focus
lands on the radio. Test: field error renders, radio invalid + focused,
no throw, submit re-enabled. (Server contract file untouched.)

## 4) Store races — closed
`assets/js/store.js`:
- Double-clear joins the in-flight clear (`clearInFlight`, :390): one
  request, one rollback; both-error can no longer strand UI empty
  against a full server. Clear-failure-after-toggle no-resurrect
  semantics preserved (existing fix1 test green).
- `captureGuard()` (:158) captures seq **and pending-at-capture** per
  slice; a `load()` started during a toggle never overwrites its
  committed success. Same guard in nonce-recovery `api()` and toggle
  recovery.
- `refreshState()` (:230) waits out pending mutations then reads
  fresh — never joins a pre-mutation read.
- First intent: `assets/js/main.js` keeps ONE Store instance + ONE
  `bindStoreDom`; `ensureLoaded()` retries the same instance once,
  then holds the intent (`heldIntents`, :88) for the next `online`
  with a toast — never dropped, never blind-executed against unknown
  server state (a mutation that ran and failed is not replayed).
- `offline` is heard (`bindStoreDom` → `store.notifyOffline()`, :239)
  with an error toast; `online` does a fresh `refreshState()`.
Tests: double-clear 1 call ids [1,2] restored; load-during-toggle
keeps [7]; refresh waits then reads [9]; offline toast.

## 5) Focus via disabled — closed (aria-disabled pattern)
No `.disabled =` left in orders.js. Cart inc/dec/remove/wishlist-move,
wishlist remove/add/suggest, tray remove/clear, compare cart button,
picker suggestion, checkout submit, trace submit, Store fallback cart
button: all `aria-disabled` + handler guard; CSS canon in
`assets/css/globals.css` (`button[aria-disabled='true']` = disabled
look, focus retained). Form error without a field focuses the form
error; trace error focuses the error element. Tests: tray/orders
pending buttons not disabled + aria-disabled true.

## 6) Wishlist — closed
- Concurrent delete error re-renders from Store truth (grid + counter
  agree again); busy buttons re-marked aria-disabled on render.
- Cart→wishlist transfer uses `store.refreshState()` (fresh read,
  item 4), so a stale load cannot invert the toggle.
- Suggestion rail: `page-templates/template-wishlist.php` renders
  `[data-wishlist-suggestions]`; orders.js fills it from
  `/catalog?context=catalog&per_page=24&in_stock=1` when the list is
  empty (excludes current ids, inquiry shows «استعلام قیمت», never a
  number), add button toggles and re-renders, focus moves to the new
  grid. Test: concurrent deletes + rail appears with suggest button.

## 7) Toast / badge / tray / compare misc — closed
- Toast (`assets/js/ui/toast.js:65,132,183`): success under an error
  queues and shows when the error closes (manual or timer) — never
  swallowed; a focused action button is never hidden under focus
  (focus handed to close first). Existing ui-primitives test updated
  to the queued contract.
- Guest badge accessible name: `bindStoreDom` derives base + unit word
  from the server-rendered aria-label once and rewrites it with the
  live count («علاقه‌مندی‌ها، ۲ کالا») for header + mobile bar.
- Tray mobile product name visible truncated (`navigation.css`, both
  mobile breakpoints; was `display:none`); «محصول حذف‌شده» only for ids
  the catalog actually answered about (`catalogKnownIds`,
  compare-tray.js:37,125) — a fresh id reads «محصول N» until answered.
- Shared `?ids=` deterministic (compare.js:310): the server-rendered
  shared board stands until the visitor acts; initial Store load
  (whenever it lands, loaded-gated) never rebuilds it away. Removing
  a shared-board product not in the visitor list drops it from this
  board only. Without `?ids=`, Store syncs only once loaded.
- `<details role="rowgroup">` → plain `<details>` disclosure
  (template-compare.php); board edge-fade mask removed (dimmed real
  content when not scrollable).
- Picker retry focus survives re-render (compare-picker.js:179,206);
  category select shows the board category actually queried
  (`syncCategorySelect`, :170), «همه دسته‌ها» only when truly all.
Carry (explicit, not in item 7 list): print repeated board header —
div board cannot repeat like thead; `position:fixed` would overlap.
Owner: phase 8 print pass.

## 8) JS budget — closed, route caps unchanged
- Tray auto-loads on tray routes ⇒ **charged to the route cap**
  (`ClientConfig::autoChunks`, Enqueue `TRAY_CHUNK`); megamenu and
  modal are **truly intent-lazy** (main.js: hover/focus/click/key on
  the trigger/opener loads them, first intent replayed — hover
  re-enters, click locks open, Enter/Space/ArrowDown opens to first
  link, modal click queues open). Desktop alone loads neither.
  Archive facet/chip/page rendering moved from archive first load into
  the lazy `archive-render` chunk (loaded on first filter request).
- Measured minified gzip first load (static graph + auto Store + auto
  tray): archive **22030/22528 (margin 498)**, single **21629/22528
  (margin 899)**, home 18722/20480, daily 20731/22528, compare
  17980/20480, orders 18205/20480, wishlist 20021/20480, content
  7209/17408. Safe margin ≥448 locked in the budget test for
  archive/single (was 424/54).
- Session ceilings are fixed numbers in README §7 + ADR-033
  (home 28980, archive 34816, single 30464, daily 30928, compare
  29680, orders 26980, wishlist 28880, content 23908), not a formula;
  lazy chunk budgets in `Enqueue::LAZY_JS_BUDGETS` (search 4600,
  megamenu 1900, archive-render 4100, tray 1900, picker 3000,
  modal 2400 — archive-render/picker caps grew for code moved/added,
  route caps did not). plan-consistency green (0 fail, 1 visual
  manifest warning carry).

## 9) JS coverage floors — ratcheted near actual
`vitest.config.mjs`: store 88/70, catalog-client 78/66, compare 93/69,
compare-tray 96/71, compare-picker 94/78, compare-store 97/88,
orders 88/65, archive-render 86/66 (new floor). Basis: subset-measured
lower bounds (store 91.08/72.37, compare 95.08/71.42, picker
97.23/81.21, tray 99.08/73.86, compare-store 100/91.39, orders
90.16/67.67, catalog 79.66/68.05, archive-render 89.78/69.16);
full-suite union can only be higher. Integrator re-measures full
coverage and ratchets again if higher.

## 10) Non-blocking recorded — partial close + explicit carry
- **Closed cheap:** Store `modulepreload` on state routes only
  (Enqueue.php:1027 via `ClientConfig::storePreloadPath`), identical
  versioned URL, charged once to the same pool — no extra request.
- **Carry:** `GET /state` for cookieless guest. A cookie-hint in
  jaamConfig would be baked into cached HTML; page-cache variance by
  session cookie is unproven, so skipping the read risks stale
  badges/pressed state for returning guests. Needs cache-variance
  proof (phase 8 / integrator live probe), not a client guess.
- **Carry:** WooCommerce JS on orders route reported separately (§7) —
  needs live WP measurement, integrator probe.
- **Carry:** noindex pages in core sitemap — phase 8 (per task).

## Tests run (targeted, no live WP)
- `phase6-fix2-client` 15/15 (new, items 1–10 behaviour + budget).
- Updated existing: `phase6-fix1-client`, `phase6-coverage`,
  `phase6-integration`, `ui-primitives`, `phase4-fix1` — 64/64.
- `fix-round1-b` + `fix-round4-b`: 86/87 (only server denominator).
- PHP: `Phase6Fix2ClientTest` + `Phase6Fix1ClientTest` 7/7.
- `check:architecture` clean, `check:growth-cap` green,
  `check:version` green, `check:css-bundles` no drift,
  `plan-consistency` green (1 warning).
- One transient failure seen once under `--coverage` subset load
  (`phase6-coverage` picker lazy-load), green on re-run and alone;
  named here for the integrator flake ledger (item 20).
