# Phase 6 fix round 3 — client (items 1–5, HEAD 3d82fad)

No commit/push/live test; `refrence/` untouched. Server items 6–14 ran
in parallel. Shared files touched by client, explicit:
`inc/Setup/ClientConfig.php` + `tests/php/Phase6Fix1ClientTest.php`
(item 4), `tests/js/phase6-fix1-client.test.mjs` (3 source-string
guards renamed with the locals below). No other overlap observed.

## Fixes

1. **Tray focus/busy** (`assets/js/compare-tray.js`): remove/clear
   unified into one pending path. While pending, every tray button
   gets `aria-disabled` (`mark(true)`, toggle click also guarded),
   and a mid-pending re-render recreates remove buttons already
   aria-disabled (`draw` checks `busy`) — second remove is visibly
   disabled, not silently swallowed. When the tray empties (clear
   OR last single remove) focus lands on
   `[data-jaam-compare],[data-jaam-card-action="compare"]`, never body.
2. **Wishlist rail stale** (`assets/js/orders.js`): `render([])`
   resets completed rail adds (`[aria-pressed=true]` → pressed
   false, busy cleared, label «افزودن به علاقه‌مندی‌ها») synchronously
   when the list returns to empty; a pending add keeps its lock.
   Add-from-rail → delete → re-add works without reload.
3. **Shared `?ids=` board** (`assets/js/compare.js`): removing a
   shared-only product records `sharedTouched` before the rebuild;
   the first loaded Store snapshot then keeps the board as the
   visitor left it instead of rebuilding to the visitor's list.
   Later Store changes sync normally (tested).
4. **Tray on search** (`inc/Setup/ClientConfig.php`): `isTrayRoute`
   returns false for route `search` before the archive-context
   check, so the footer shell and the tray budget charge both stop.
   Pair test `(search, archive)` + `autoChunks` excludes/includes
   tray for search/shop (`Phase6Fix1ClientTest`).
5. **Budget graph test** (`tests/js/phase6-fix2-client.test.mjs`):
   first load = static entry graphs + auto Store/tray chunk graphs;
   session and per-lazy-chunk budgets use the deduped lazy graph
   (static + dynamic imports inside the lazy chunk) relative to
   first load — a future import in any lazy chunk is charged, deps
   already loaded are not double-counted. Mechanism asserted:
   picker graph contains compare-store/catalog-client and exceeds
   its file size; main static graph stops at the dynamic boundary.
   Margin lock ≥448 now covers archive, single **and wishlist**.

## Budget (caps unchanged)

Fixes cost gzip; offset by shorter local names in tray/orders
(minifier does not mangle identifiers; public names, property names
and strings unchanged — e.g. `options.restBase`, `get collapsed()`).
Measured minified gzip vs HEAD: compare-tray 1816→1827 (+11,
budget 1900), orders 5907→5903 (−4), compare 3172→3193 (+21).
Wishlist first-load margin 457→~450 (lock 448 holds), archive
496→~485. No route/session/lazy cap raised.

## Tests (targeted, red first)

New: tray busy/focus, `?ids=` pre-load remove, wishlist rail
re-add (in `phase6-fix2-client.test.mjs`), `(search,archive)` pair
(PHP). All 3 JS + 1 PHP failed before the fix, pass after.

- `phase6-fix2-client` 18/18 (incl. budget graph + wishlist margin)
- `phase6-fix1-client` + `phase6-coverage` + `phase6-compare` +
  fix2 together: 72/72
- PHPUnit `Phase6Fix1ClientTest`: OK (4 tests, 39 assertions)
  via portable PHP (`~/workspace/wordpress-test/runtime/php/php`)
- `node --check` on the three edited JS files: clean

## For the integrator

- Serial full suite + live probe still to run (not run here).
- Asset-version/manifest resync after JS edits; growth-cap
  re-ratchet: compare-tray 191→195, orders 765→777, compare
  346→352, ClientConfig 102→135 lines (all within baseline+50).
- Carry unchanged: visual diff/CWV/PHP coverage/G6 etc. — not PASS.
