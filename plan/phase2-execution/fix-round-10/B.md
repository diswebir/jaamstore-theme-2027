# Fix round 10 — B (theme/UX micro-fix)

Scope: audit-round-10 synthesis B line + ux-ui §۳ (applied
amount/stock/SKU missing, Gregorian deadline minor, abandon
input minor) + merchant §۲الف (applied target) + seo-perf
بند ۲ queue render payload (theme half). No commit/push.
HEAD `aea1316`, tree uncommitted. Core A had **not landed**
in this tree when B ran (`BulkPriceBatch.php` unchanged
since r9; queue conflicts carry `new_regular`/`new_sale`/
`sku` but no `new_stock_status` yet, immediate rollback
conflicts still `{id, reason}`), so B consumes the A
contract defensively and names the seam for E.

## Fixes

1. **Conflict line = name + SKU + applied target**
   (`PriceEditor.php`, `conflictLinesHtml` replacing the
   comma name list): each conflict renders as a list line
   — product name (number fallback for deleted), SKU in
   `(کد کالا: <bdi dir="ltr">…</bdi>)` so same-named
   variations are told apart, «قیمت اعمال‌شده دسته: عادی
   ۵۰۰٬۰۰۰ تومان، فروش ویژه ۴۵۰٬۰۰۰ تومان» (Persian
   digits + «٬» separator via existing `money()`; present-
   but-null regular/sale reads «ندارد»), and «وضعیت
   موجودی اعمال‌شده: موجود/ناموجود/پیش‌فروش». Shown in
   **both** the persistent blocked queue and the immediate
   blocked rollback result. Defensive consumption:
   `new_regular`/`applied_regular`/`regular_price_after`,
   `new_sale`/`applied_sale`/`sale_price_after`,
   `new_stock_status`/`applied_stock_status`/
   `stock_status_after`; absent keys are omitted, never
   fabricated; unknown stock codes never print raw.
   Apply-complete conflicts (never applied) show name+SKU
   only — no false «applied» amount. Guidance now says
   price **and stock** back to the applied value beside
   each product name (queue intro, fix-first hint,
   `all_conflicts`/`rollback_conflicts`/`audit_failed`
   sentences, mid-rollback continue hint), so a stock-only
   divergence is executable, not a price-only dead end.
2. **Deadline labelled honest instant** (`dateTimeFa`):
   no Jalali helper exists in theme/core (searched), so
   blocked-at and deadline render «۲۰۲۷-۰۳-۱۰ میلادی،
   ساعت ۱۳:۳۰ (منطقه زمانی <bdi dir="ltr">Asia/Tehran</bdi>)»
   — Gregorian labelled, exact time, site timezone
   (`wp_timezone()`, `timezone_string` fallback, UTC
   last), and «پیش از آن لحظه تعیین تکلیفش کنید» (the
   deadline is `blocked_at + 90d`, an instant, not
   end-of-day; no longer reads as a Jalali date).
3. **Abandon reason input panel styling**
   (`admin-panel.css` + bundle rebuild): price-editor
   `input[type='text']` joins the panel input selectors
   (44px, border, radius, padding, tokens); abandon form
   gets `jaam-abandon-form`/`jaam-abandon-reason` hooks —
   block label, full-width (max 560px) reason input,
   full-width button on mobile; blocked queue/batch and
   conflict list get panel borders/spacing. Bundles
   rebuilt (`npm run build:css`); `check:css-bundles` =
   **18 files, no drift**. Admin bundle gzip 6386
   (nofont 6235), under the 10 KB cap.
4. **Queue render payload bound** (seo-perf بند ۲, theme
   half): `BLOCKED_QUEUE_CAP = 5` batches /
   `CONFLICT_LINE_CAP = 100` detailed lines each — at
   most 500 conflict lines and 10 retry/abandon forms per
   tab open (was 50 batches × 100 names + 100 forms).
   The queue query now requests only 5 batches (core
   `total` still counts the whole queue), `html()` caps
   again however many rows a caller passes, and the
   remainder is announced with Persian counts («فقط ۵
   دسته اول از ۱۲ دسته… ۷ دسته دیگر») — oldest first, so
   resolving shown batches reveals the rest; per-batch
   line remainder announced as before. Title/SKU lookup
   only for lines that render (immediate result first
   100 + first 5 queue batches, ≤500 ids, one
   `rowsByIds`), fills SKU as well as title, and queue
   conflicts whose title key core already supplied empty
   (deleted product, core already looked) are **not**
   looked up a second time. Core-side aggregate count /
   title-only query remains A's/GW8's half.

## Graph/budget (gzip, level 9) — no JS changed

- Panel initial graph (panel+shared+tinymce-table):
  **16623** unchanged, headroom **309** under 16932.
- Apply chunk: **1498** / 1500 unchanged (headroom **2**).
- Picker 2195/2250, price 3447, tools 2553, timings 229.
- Session total: **26545** / 27282 unchanged.
- Growth cap green: Panel +29/50 (B untouched),
  PricingHooks +48, MetaCapGuard +48.

## Tests

- New `tests/php/Phase2FixRound10BTest.php` (**8 tests**):
  queue line (name/SKU bdi/applied regular+sale/stock,
  deleted fallback + sale «ندارد»), immediate blocked
  line + stock guidance, defensive aliases + absent keys
  (nothing fabricated, unknown stock not raw),
  apply-complete never labelled applied, deadline
  Asia/Tehran labelled Gregorian date+time+timezone,
  queue bound 12 batches → 5 articles/5 abandon forms +
  announcement, 125 conflicts → 100 lines + remainder,
  abandon styling in CSS source + admin bundle.
- `Phase2FixRound9BTest` / `Phase2FixRound8BTest`:
  assertions updated to the r10 contract (labelled
  deadline instant, price+stock guidance wording).
- New `tests/js/phase2-fix-round10-b.test.mjs`
  (**2 tests**): exact graph numbers above + abandon
  styling in source and bundle.
- **PHPUnit full: 636 tests, 7128 assertions, OK.**
- **Vitest full: 523/523 passed, 30/30 files.**
- `php -l` clean on `PriceEditor.php` (portable PHP
  8.4.23); CSS bundles drift 0.

## Notes for E/audit r11

- Seam to verify live against A's landed code: queue
  conflicts carry `new_stock_status` (and immediate
  blocked conflicts carry `sku`/`new_regular`/`new_sale`/
  `new_stock_status` or an alias above) — until then the
  queue shows applied amounts from r9 payload and stock
  appears the moment A lands, with no theme change;
  immediate result likewise. Live probe: block a batch
  (price+stock diverged), delete the result transient,
  reopen tab 5 next day → queue line shows the exact
  applied regular/sale/stock to restore; fix to those
  values → retry succeeds; stock-only divergence also
  fixable from the line alone.
- Queue bound live probe: seed >5 blocked batches →
  only 5 render with the announcement, resolving one
  reveals the next; deadline shows labelled Gregorian
  date+time in site timezone.
- Apply chunk headroom is still 2 bytes: named, not
  hidden. GW11 (lazy tab 5) untouched, still priced.
