# Phase 2 micro-fix round 6 — B (theme UX/merchant)

Scope: theme JS/CSS/PHP + DOM tests (+ the T56 coupon message
in core `PricingHooks`, assigned to B). No commit/push.
Audit: `audit-round-6/{synthesis,ux-ui,merchant}.md`
(avg 9.556). HEAD `aea1316`, uncommitted tree; A was editing
core concurrently (see Tests note).

## 1. Apply double-submit lock (UX §2, متوسط)

`admin-panel.js` confirm-submit handler:

- `_jaamSubmitting` lock is taken at handler entry, before the
  confirm dialog; every later submit event is
  `preventDefault`ed — a second click/Enter during confirm or
  chunk import can no longer fall through to a native post
  racing the chunked loop (the old `_jaamConfirmed` early
  return was exactly that hole).
- Price apply: submit button busy/disabled **before**
  `import('./admin-apply.js')`.
- Loop failure: `_jaamConfirmed` **and** `_jaamSubmitting`
  cleared, button re-enabled, focus returns to it — retry
  asks the confirm again, never applies silently.
- Declined confirm clears the lock. Chunk-load failure keeps
  the r5 plain-post fallback (one slice + continue form);
  `applyChunked` returning `'unavailable'` (no fetch) also
  falls back native instead of doing nothing.

## 2. Busy-disable focus record/restore (UX §2)

- `setBusy` records `_jaamHadFocus` **before** disabling
  (disabling the focused button drops focus to body, which
  is why the r4 `hadFocus` checks never fired) and restores
  focus on re-enable when focus was lost — covers tools
  chunk load/failure, lazy tab-5 stub, draft-apply stub,
  migration dismiss, apply button.
- Generic lazy tab: `hadFocus` captured before
  `btn.disabled = true`; success focuses heading/first
  control, failure re-enables + refocuses the load button.
- Price chunk `loadLazyTab5`: same record (incl. the panel
  stub's `_jaamHadFocus`); failure refocuses, success focuses
  first price control.
- Draft seating: full seating removes the holder and moves
  focus to the price form (status fallback); partial/none
  re-enables and refocuses the apply button.
- Toast close never returns focus to a disabled/removed
  element (tab-link fallback).

## 3. Picker (UX §2)

`admin-picker.js` + `FieldRenderer.php` + panel stub:

- Sequence increments **on the input event**, before the
  debounce timer: an in-flight answer for a superseded query
  can never reopen the stale list or clear `searching`.
- Enter in the search box always `preventDefault` — never
  submits the settings form, searching or not.
- No editable picker on readonly/disabled id fields, at all
  three layers: `FieldRenderer` emits no
  `data-jaam-item-search` when readonly, the panel stub and
  the chunk both refuse to enhance.
- Current selection is named («انتخاب فعلی: گوشی تست» —
  server renders `data-jaam-current-title` from
  `get_the_title`/`get_term`, id fallback «شناسه ۷») with a
  «پاک‌کردن انتخاب» button that clears the hidden id,
  dispatches input/change (dirty), and refocuses search.
  Picking updates the named selection.

## 4. Money / percent / batch / wait (UX §2, merchant)

`PriceEditor.php`:

- `money()`: Persian thousands separator «٬»
  (۱٬۰۰۰٬۰۰۰, never ۱,۰۰۰,۰۰۰), U+2212 minus.
- `faPercent()`: ۲۰٪ not ۲۰٫۰٪; −۱۲٫۵٪ with U+2212;
  −0.04 → ۰٪; NaN/INF → «—».
- Diff + held-queue headers and `data-label`s carry the
  unit: «قیمت فعلی (تومان)» / «قیمت پیشنهادی (تومان)».
- Batch buttons keep the ordinal but add a **stable short
  code** from the batch id («بررسی دسته ۱ (کد xyz123، …)»,
  also in the confirm): after batch ۱ settles, batch ۲
  renumbers but its code — the verbal/ticket reference —
  does not change.
- `applyWaitText(0)` → «در این پیش‌نمایش ردیفی برای اعمال
  نیست.» (no more «اعمال ۰ ردیف حدود ۱ ثانیه»).

## 5. Apply progress, announcer, banner, focal, import

- `admin-apply.js`: progress text carries percent + ETA
  from the measured rate («۲۵ از ۱۰۰ ردیف (۲۵٪) انجام شد؛
  حدود ۳۰ ثانیه دیگر؛ این صفحه را نبندید», ETA floored at
  ۱ ثانیه); failure is status-only (duplicate toast
  removed), button re-enabled and refocused.
- Announcer (panel + metabox): sequence token — a newer
  message cancels the pending 50ms identical-restore, so
  stale text never overwrites it.
- Migration banner: `role="status"` removed from the
  container holding button/link (`Panel.php`); dismiss
  success focuses the panel heading, not the settings
  search (no jump + label announcement over «پیام بسته شد»).
- Focal (panel + metabox): marker resyncs from axis values
  whenever the image (re)shows — clear (axes reset ۵۰/۵۰)
  then a new image/preset no longer resurrects the old
  spot; invalid axis («abc») never moves the marker;
  numeric edit announces on `change`, out-of-range
  announces «عدد نقطه کانونی باید بین ۰ تا ۱۰۰ باشد.»
  (marker clamped).
- Import dry-run (`admin-tools.js`): button busy/disabled +
  `aria-busy` + single-flight guard while the file is read
  and previewed; read/post failure is a Persian toast, not
  silence; focus restored, then diff focus as before.
- CSS: picker clear-button spacing; bundles rebuilt,
  `check:css-bundles` clean (18 files, no drift),
  bundle-admin 6,279 gzip ≤ 10,240 cap.

## 6. T56 coupon rejection names the cap (merchant §5)

`PricingHooks::couponCapMessage()` derives the cap from
`CouponCapGuard::MAX_PERCENT` / `MAX_EXPIRY_DAYS` and names
it in Persian digits on **every** seller rejection surface
(pre-save `wp_die`, post-save draft transient, both REST
`WP_Error`s):

> این کوپن با حساب شما ذخیره نمی‌شود، چون از سقف مجاز
> گذشته یا شرطش کامل نیست؛ سقف تخفیف حساب شما ۳۰٪ است
> (مبلغ ثابت هم حداکثر ۳۰٪ حداقل خرید) و تاریخ انقضا
> حداکثر ۳۰ روز و سقف مصرف لازم است. همین‌ها را اصلاح
> کنید یا با مدیر فروشگاه هماهنگ کنید.

The seller can now fix the coupon without asking the admin.
The cap mechanism itself stays the owner's T56 decision —
when it lands, the message follows the constants.

## Budget (graph measure, gzip level 9, per file)

Panel additions first measured +700 over the ratchet;
trimmed full-line comments in `admin-panel.js`/`admin-picker.js`
(rationale lives in the fix reports) instead of splitting.

| graph | gzip | budget | headroom |
|---|---|---|---|
| panel initial (panel+shared+tinymce) | **16,459** | cap−1500 = 16,932 | **473** (was 124) |
| admin-price.js | 3,447 | 3,600 | 153 |
| admin-picker.js | 2,234 | 2,250 | 16 |
| admin-tools.js | 2,553 | 2,600 | 47 |
| admin-apply.js | 1,470 | 1,500 | 30 |
| timings-admin.js | 229 | 400 | 171 |
| metabox graph | 9,004 | 16,932 | 7,928 |
| session total (initial + lazy) | 26,392 | — | — |
| bundle-admin.css | 6,279 | 10,240 | 3,961 |

Picker/tools/apply headroom is thin (16–47B): the next
feature there needs a trim or a budget-line decision, not
silent growth.

## Tests

- New `tests/js/phase2-fix-round6-b.test.mjs` (13 tests,
  green): double-submit during confirm/import = one loop,
  no native post, stray submit after completion blocked;
  failure clears confirmed + focus + retry re-confirms;
  progress ۲۵٪ + ETA; failure focus; picker stale-reply
  race, Enter preventDefault, current+clear, readonly;
  lazy-tab focus restore after body-drop; announcer stale
  restore; focal resync/invalid/clamp announce; draft
  full/partial seating focus; import dry-run busy
  single-flight; source contracts.
- New `tests/php/Phase2FixRound6BTest.php` (5 tests,
  green): money ٬ / percent / تومان / stable batch code
  (incl. renumber case), `applyWaitText(0)`, banner role,
  picker readonly + current title, coupon message names
  ۳۰٪/۳۰ روز derived from constants + all surfaces wired.
- Updated stale assertions B's changes intentionally
  supersede: r5-B PHP (Latin comma/minus/batch label),
  r5-B JS migration focus search→heading, r5-C JS apply
  toast-once→none + no-fetch false→`'unavailable'`,
  r5-E exact graph 16,808/124 → 16,459/473.
- **Full Vitest: 498/499 passed, 25/26 files.** Sole
  failure is NOT B: `fix-round4-b` PHP coverage denominator
  (83 expected, 85 found) — A added core files
  (`VariationBulkGuard.php`, `SaleDateClock.php`, …) during
  this run; denominator recount is C/E integration-last per
  synthesis.
- PHP subset (r6-B + r5-B + Panel + Pricing): **50 tests,
  501 assertions, OK.** `php -l` clean on all touched PHP.

## Files changed (B)

- `assets/js/admin-panel.js` (lock, busy focus, announcer,
  focal, picker readonly skip, migration focus, comment trim)
- `assets/js/admin-picker.js`, `admin-apply.js`,
  `admin-price.js`, `admin-tools.js`, `admin-metabox.js`
- `assets/css/admin-panel.css` (+ rebuilt `bundles/*`)
- `inc/Admin/PriceEditor.php`, `inc/Admin/Panel.php`,
  `inc/Admin/FieldRenderer.php`
- `wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php`
  (coupon cap message only)
- `tests/js/phase2-fix-round6-b.test.mjs`,
  `tests/php/Phase2FixRound6BTest.php` (new);
  r5-B/r5-C/r5-E assertion updates above

No commit, no push.
