# Phase 2 fix round 5 — B (theme UX/merchant)

Scope: panel/metabox JS/CSS/PHP + DOM tests only. No commit/push.
Audit: `audit-round-5/{synthesis,ux-ui,merchant}.md` (avg 9.445).
Coordination: C landed during this run — core
`BulkPriceEditor::APPLY_CHUNK_ROWS = 25` +
`APPLY_CHUNK_EST_SECONDS = 10` and the chunked-apply loop
(`admin-apply.js` split). B's apply-wait text reads those
constants, so UI text == mechanism exactly (see §6).

## 1. Held approve/reject/queue/diff — sale price never blind

`inc/Admin/PriceEditor.php`:

- Diff preview and held queue cells now carry BOTH prices:
  «عادی: X / فروش ویژه: Y» for current and proposed, and both
  percents. Sale absence is stated («فروش ویژه: ندارد»), never
  a blank the admin must guess at.
- Hold reason column (queue) / status suffix (diff) in plain
  Persian from `reasons[]`: `new_sale_deep_discount` →
  «تخفیف قیمت فروش ویژه خیلی عمیق است», plus
  change/cumulative >20%, zero/negative, sale≥regular,
  invalid stock, row-not-found; unknown codes collapse to
  «تغییر ناهنجار است» — raw codes never reach the merchant.
  `sale_removed` stated too.
- Approve confirm names regular + sale sentence
  («قیمت فروش ویژه تازه … می‌شود» / «از … به … می‌رسد (٪)» /
  «عوض نمی‌شود» / «حذف می‌شود») + hold reason; reject confirm
  names the proposed regular + sale being refused.
- SKU visible in the product cell (`dir=ltr`) and in
  approve/reject `aria-label`s («… گوشی تست (SKU: SKU-7)»;
  no-SKU rows fall back to «شناسه محصول N»), so same-named
  variations are distinguishable.
- Per-batch child buttons are distinct: «بررسی دسته ۱ (۱ ردیف،
  قدیمی‌ترین انتظار ۱ ساعت)» — ordinal + row count + oldest
  wait, same text in aria-label; confirm carries the count.
- Persian decimal percent everywhere via `faPercent()`:
  «۱۲٫۵٪» (٫ separator), never «۱۲.۵٪».

## 2. Lazy chunks — loading states, guards, retry

`assets/js/admin-panel.js` (+ `admin-price.js` draft tail):

- Tools chunk: controls (`data-jaam-tools-control`, added to
  rollback/export/import/reset/flush/tool buttons in
  `Panel.php`) go busy/disabled + `aria-busy` with an
  «در حال بارگذاری ابزارها…» announce during import; failure
  re-enables and any tool click re-triggers the load
  (Persian retry toast+announce). No dead clicks, no
  permanently dead buttons after a failed chunk.
- Export form cannot native-submit past its warning confirm:
  an eager submit guard `preventDefault`s until the tools
  chunk lands, then `requestSubmit()`s into the chunk's
  confirm handler.
- Price chunk: lazy-tab5 load button busy/disabled + status
  + announce from the first click (before the chunk arrives);
  failure re-enables with Persian retry text. Draft-apply
  double-click guard: first click disables + `aria-busy`
  immediately; chunk failure re-enables; partial seating
  re-enables in `applyDraft`, full seating removes the holder.
- Picker chunk: raw id input carries `aria-busy` while the
  chunk loads; failure announces Persian retry («روی کادر
  دوباره بزنید») and focusin re-triggers.
- Picker (`admin-picker.js`): «در حال جستجو…» state from the
  keystroke, stale list closes immediately and stale options
  are not clickable (`searching` + `items.includes` guard),
  blur/focusout closes (option `mousedown` keeps focus so
  click still picks), ArrowDown reopens a closed list with
  results, shortening the query invalidates in-flight search.

## 3. Migration banner

`inc/Admin/Panel.php` + `admin-panel.js` + CSS:

- Plain Persian, no jargon: «بعضی تنظیم‌های نسخه قبلی دیگر
  استفاده نمی‌شوند؛ اگر تنظیمات را ذخیره کنید، آن‌ها برای
  همیشه پاک می‌شوند و برنمی‌گردند.» («کلیدهای ناشناخته» gone.)
- Raw old-setting names only in folded `<details>`, capped at
  10, each `<code dir="ltr">` (CSS `unicode-bidi: isolate`),
  remainder counted («و ۳ مورد دیگر»).
- Export instruction only for roles who can export
  (`Panel::canExport()` from the matrix `export_settings`
  row, degraded `manage_options` mirror): exporters get the
  backup instruction + link; everyone else gets «پیش از ذخیره
  با مدیر کل هماهنگ کنید تا اول نسخه پشتیبان بگیرد.»
- Dismiss: confirm first when unknown keys exist (message
  rendered server-side in `data-jaam-migration-confirm`),
  button busy/disabled during the POST, focus returns to the
  settings search (heading/tab-link fallback) on success and
  back to the button on decline/failure — never to body.
- Attribute creation direct link (`FieldRenderer.php`): the
  empty-attribute state links straight to
  `edit.php?post_type=product&page=product_attributes`
  («ساخت ویژگی در ووکامرس»).

## 4. Focal picker (panel + metabox)

- Read-only/disabled axis inputs are never mutated by a tap
  on the preview (announced «این تصویر فقط خواندنی است…»),
  in both `admin-panel.js` and `admin-metabox.js`.
- Preset preview + marker: server renders preset URL +
  marker at focal coords (verified in tests for panel and
  metabox); JS `setImageState`/`syncImageWrap` show marker +
  controls when a preset is chosen.
- Announce carries coordinates: «نقطه کانونی تنظیم شد: افقی
  ۳۰، عمودی ۷۰.»
- RTL anchor explained in the hint: «عدد افقی: ۰ یعنی لبه چپ
  تصویر و ۱۰۰ یعنی لبه راست (برخلاف جهت خواندن فارسی)؛ عدد
  عمودی: ۰ یعنی بالا و ۱۰۰ یعنی پایین.»
- Empty axis: marker stays put, never jumps to 0.
- No image: hint + axis inputs hidden
  (`data-jaam-focal-controls[hidden]`, server-rendered and
  JS-toggled; inputs still submit their values).

## 5. Toast + announcer

- Toast pause no longer re-arms under the other modality:
  hover and focus tracked separately; `mouseleave` with
  keyboard focus inside (and vice versa) does not restart
  the 8s clock.
- Close returns focus to where the user was when the toast
  appeared; active tab link only as fallback.
- Announcer re-reads identical messages: clear, then restore
  on a 50ms tick (panel + metabox live regions).

## 6. Apply wait warning + safe bound (matches C exactly)

`PriceEditor::applyWaitText($rows)`, shown as a visible note
above the apply form AND inside the apply confirm:

> اعمال ۵۰ ردیف حدود ۲۰ ثانیه طول می‌کشد؛ تا پایان، این
> پنجره را نبندید و دکمه اعمال را دوباره نزنید. قیمت‌ها در
> دسته‌های ۲۵ ردیفی اعمال می‌شوند تا صفحه گیر نکند.

- Estimate derived from core's measured constants
  (`APPLY_CHUNK_EST_SECONDS / APPLY_CHUNK_ROWS` = 10s/25 =
  0.4s/row, the GW1 rate); ≥90s renders as minutes.
- Bound text derived from `APPLY_CHUNK_ROWS` (25) — if C's
  constant changes, the merchant text changes with it; a
  cap-style constant would render the cap wording instead,
  and the no-constant fallback is honest advice (≤100 rows),
  never a claimed mechanism. Nothing hardcodes 25 in text
  logic (the test asserts the rendered ۲۵ against the landed
  constant).

## Budget

Panel initial graph (panel+shared+tinymce-table, gzip):
**16,808 ≤ cap−1500 = 16,932** (headroom 124). Lazy chunks:
price 3,330 (≤3,600), picker 1,949 (≤2,250), tools 2,354
(≤2,600); `admin-apply.js` 1,391 is C's new chunk (its
budget line is C's). CSS bundles rebuilt, `check:css-bundles`
clean (18 files, no drift).

## Tests

- New `tests/php/Phase2FixRound5BTest.php` (4 tests, 45
  assertions, green): held sale/reason/SKU/decimal/distinct
  batch buttons; diff sale + apply-wait (20s/25-row text in
  note + confirm); migration plain/capped/ltr/export-role;
  attribute link + focal controls/preset/RTL anchor.
- New `tests/js/phase2-fix-round5-b.test.mjs` (9 tests,
  green): toast no-rearm-under-focus + focus return,
  announcer identical re-read, focal coordinates/empty-axis/
  readonly, migration confirm/busy/focus + declined-confirm,
  picker DOM searching/stale-click/blur/ArrowDown-reopen,
  lazy-chunk source contracts.
- Full Vitest: **478/479 passed, 23/24 files**. The one
  failure is NOT B: `fix-round4-b` package-entries count
  (41 vs 40) — C added `assets/js/admin-apply.js` to
  `REQUIRED_PACKAGE_ENTRIES`; that count/budget update is
  C's. (B's own regressions found by the full run —
  metabox announce timer guard, tools scope selector —
  were fixed and re-verified.)
- PHP: B's round-5 test green standalone. Pre-existing/
  parallel noise not touched: `Phase2FixRound4BTest`
  preview-banner assertion (PreviewDocument imgBase) and
  subset-load-order errors when several Phase2 PHP files run
  in one process — integration (E) to confirm on the full
  suite.

## Files changed (B)

- `wp-content/themes/jaamstore/inc/Admin/PriceEditor.php`
- `wp-content/themes/jaamstore/inc/Admin/Panel.php`
  (banner, `canExport`, `data-jaam-tools-control`, h1 tabindex)
- `wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php`
  (attribute link, focal controls/hint)
- `wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php`
  (focal controls/hint)
- `wp-content/themes/jaamstore/assets/js/admin-panel.js`
- `wp-content/themes/jaamstore/assets/js/admin-picker.js`
- `wp-content/themes/jaamstore/assets/js/admin-price.js`
  (draft-apply busy clear only; chunked apply is C's)
- `wp-content/themes/jaamstore/assets/js/admin-metabox.js`
- `wp-content/themes/jaamstore/assets/css/admin-panel.css`
  (+ rebuilt `assets/css/bundles/*`)
- `tests/js/phase2-fix-round5-b.test.mjs`,
  `tests/php/Phase2FixRound5BTest.php`

No commit, no push.
