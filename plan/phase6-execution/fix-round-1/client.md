# Phase 6 fix round 1 — client (items 1–7)

HEAD b9d7bd0, no commit/push, `refrence/` untouched, live WP not run
(integrator). Cap values unchanged everywhere.

## 1) JS budget honesty
- Idle auto-load removed. Store chunk auto-loads only on state routes
  (`main.js:118`, config `stateRoute`) and is charged to the route pool
  like static entries: `Enqueue.php:335` AUTO_CHUNKS + charge in
  `front()`. Stateless routes: no chunk, no GET /state.
- Lazy chunks hard-budgeted (`Enqueue.php` LAZY_JS_BUDGETS:
  header-search 4600, megamenu 1900, archive-render 2900,
  compare-tray 1900, compare-picker 2700) + fixed per-route session
  ceilings asserted in `tests/js/phase6-fix1-client.test.mjs`
  (home 28980, archive 33828, single 29028, daily 30928,
  compare 29680, orders 26980, content 23908). Every dynamic chunk in
  the front graph is either AUTO or budgeted (test-enforced).
- Measured first-load incl. Store (delivered minified gzip):
  home 17698/20480, archive 22050/22528, single 22418/22528,
  daily 19723/22528, compare 18308/20480 (picker now lazy),
  orders 18180/20480, content 8569/17408 (no Store).
- Tray slimmed (no compare-store/catalog-client imports,
  `compare-tray.js` 1760 gzip vs 3865 graph before); picker lazy on
  add intent / suggestions intersection (`compare.js:209`), removed
  from compare route entries. Tray shell only on tray routes
  (`ClientConfig.php:34` isTrayRoute, `footer.php` gate) — never
  cart/checkout/account/content/single/search/compare.
- 80px dead space only when tray visible:
  `navigation.css` `body:has(.compare-tray:not([hidden])) .footer`.
- Test: phase6-fix1-client budget block green (route sums, lazy
  budgets, dynamic inventory, stateless gate).

## 2) One REST client
- `orders.js` rewritten on `window.jaamStore` only: no fetch, no page
  nonce, no REST path. Cart via `updateCartItem`, wishlist via
  `toggleWishlist`/`addToCart`, quote/orders/trace/catalog via
  `store.api()` (`store.js:207`) — same nonce recovery (one
  GET /state, one retry, same Idempotency-Key) + badge sync via emit.
- State leaves Store only as frozen snapshot (`store.js:92`);
  `state`/`getState()`/subscribe all snapshot copies.
- Uniform shapes: toggles `{active,ids}` (wishlist=favorite=compare),
  clear `{ids}`, cart DTO, api data. Error shape one:
  `{code,messageFa,fields,details,status}`.
- Tests: api nonce recovery same-key, frozen snapshot, uniform
  shapes, orders source contract — green. Coverage harness boot()
  now runs orders over the real Store client (11/11).

## 3) Store races
- Per-slice seq (wishlist/compare/cart); stale load/cart/toggle/clear
  responses never overwrite newer state; load applies slice-by-slice
  guarded by seq + pending status, statuses always settle.
- Delta rollback (`store.js` toggle/clear): failed add removes only
  itself; failed remove restores at original index unless a clear
  landed meanwhile (`lastClearSeq`, no resurrection); clear failure
  after a newer toggle does not resurrect cleared ids.
- Double notify fixed: `compare-store.js` subscribeStore uses exactly
  one channel (subscribe XOR jaam:store event).
- Cart manual retry reuses the same Idempotency-Key; card-level
  second retry removed (`product-card.js`, phase5-b test updated).
- First intent queued: proxy in `main.js:95` queues every method
  until Store load lands, replayed in order; pointerdown/focusin/
  keydown/click on state controls start the chunk (keyboard included).
- Tests: audit 5 race scenarios as unit tests (delta, clear,
  stale load, stale cart, single notify) + same-key retry — green.

## 4) Compare
- Rebuild captures/restores filter+search values, group open state
  (by title), board scroll and focus (control identity + caret;
  fallback next remove/add/board) — `compare.js:92` captureUi/
  restoreUi. Mid-rebuild changes queue latest ids (`compare.js:173`),
  never dropped.
- Tray mobile: products visible (scroll-x), single remove 44×44,
  name fallback `محصول N` / `محصول حذف‌شده`, focus kept across
  re-render; clear empties → focus lands on a compare control.
- Picker: focus preserved across re-render (item/pager/retry),
  clear-search refocuses search, aria-busy owned by current request
  only, suggestion marked `انتخاب‌شده` + disabled + focus moves on.
  Same-category suggestions still blocked on catalog DTO having no
  category field (server-side; not in items 1–7 text) — carry.
- Table semantics: `template-compare.php` role=table/row/
  columnheader/rowheader/cell, cell aria-label = product + spec +
  value; mobile remove button 44px (`compare.css`).

## 5) Orders UI
- Wishlist: per-product busy lock (double-click cannot toggle back),
  deleted product renders with remove button, `.wishlist-grid`/
  `.wishlist-card` CSS in `orders.css`, counter starts `…` (no
  lying 0), error + retry, catalog chunks parallel, focus after
  remove. Inquiry price still never shows a number.
- Cart: global pending lock disables all rows, dec disabled at qty 1
  (server + client), discount line created/updated/hidden, row
  removal focus → next remove/checkout, empty cart in place (no
  reload), move-to-wishlist locked + badge-synced via Store.
- Quote: seq + AbortController, stale radios removed immediately,
  submit disabled while quote pending, shipping state aria-live.
- Field errors: runtime ids + aria-describedby, aria-invalid,
  focus first invalid, cleared on input; idempotency key rotates on
  any edit after submit attempt (incl. in-flight).
- Success: role=status + aria-live + tabindex=-1 + focus; copy
  writes first, confirms after, clipboard failure selects the code.
- Trace: submit lock + seq, result aria-live + focus,
  `status_label` escaped.
- Tests: source contracts in phase6-fix1-client + coverage orders
  suite over real Store — green.

## 6) SEO
- `scripts/sync-asset-version.mjs` rewrites/asserts `?ver=` in EVERY
  graph file (was main.js only); sync tolerates stale graph vers,
  --check/packager stay strict. Missing `?ver=` added to
  archive-render/hero-slider/megamenu/sticky-buy imports. Current
  version 1.0.0+a32cfb3e, check:version green, all 15 specifiers equal.
- `ClientConfig.php:83` robots(): compare/wishlist/tracing/cart/
  checkout/account → noindex,follow (wp_robots filter in
  Enqueue::register). Compare canonical = bare permalink
  (`template-compare.php`), so ?ids= is never indexable.
- Guest wishlist (and cart) badge always rendered, hidden at 0
  (`header-actions.php`); Store fills it after GET /state.
- CWV lab measurement: not done (deferral, integrator/phase 8).

## 7) Client architecture
- `/wp-json/` hardcode removed from all JS (main/store/orders);
  restBase/loginUrl/stateRoute/trayRoute server-injected as
  `window.jaamConfig` (`ClientConfig.php:57`, inline before main
  module in Enqueue::front). Missing restBase = explicit
  construction error in createStore, never a guess. Page nonces
  removed from wishlist/cart templates.
- Client import graph acyclic; guard added
  `scripts/check-architecture.mjs:82` (rule 5, DFS cycle detection)
  — `npm run check:architecture` clean. PHP module cycles
  (Session↔Api, Orders↔Notifications) are server-builder scope.
- Enqueue growth seam: gates/config/robots extracted to
  `inc/Setup/ClientConfig.php` (102 lines, birth cap for integrator
  baseline); Enqueue 1713 vs baseline 1664 (+49, inside +50).
  Growth baseline NOT edited (integration-owned); new/grown client
  files for baseline: ClientConfig 102, store.js 660, orders.js 602.

## Shared files touched (declare)
- Theme PHP (client-adjacent, not plugin server files):
  `inc/Setup/Enqueue.php`, new `inc/Setup/ClientConfig.php`,
  `footer.php`, `header-actions.php`, compare/wishlist/tracing
  templates, `woocommerce/cart/cart.php`, `style.css` (version sync).
- Scripts: `sync-asset-version.mjs`, `check-architecture.mjs`
  (server builder may also add PHP direction rules there).
- Generated: CSS bundles + js-manifest + ?ver= sync across graph.
- Existing tests updated where they encoded the defect:
  phase6-integration (snapshot identity), phase6-coverage (orders
  harness on real Store), phase5-b (card second retry).

## Targeted test results
- `phase6-fix1-client` 21/21; phase6 a/compare/coverage/integration
  + fix1 = 51/51.
- fix-round2-a + fix-round3-c + fix-round4-b = 134/134 (budget,
  version sync, minifier).
- phase5-b/d, phase4-shell-nav, fix-round1-b = 81/81 after fix.
- PHP `Phase6Fix1ClientTest` 4/4 (36 assertions).
- check:architecture clean; check:css-bundles no drift;
  check:version green; check:growth-cap: only server
  RestBootstrap FAIL remains (not client).
- Full suite + live WP: integrator (serial), not run here.
