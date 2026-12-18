# Fix round 11 — B (theme/UX micro-fix)

Scope: audit-round-11 synthesis B line + ux-ui §3
(>100-conflict guidance unexecutable) + seo-perf queue
coordination (aggregate/title-only/SKU-fill payload
consumption, duplicate SKU lookup). No commit/push.
HEAD `aea1316`, tree uncommitted. A was landing in
parallel (PricingHooks/RestDispatchGuard/etc. changing
during B), but the queue payload file
`BulkPriceBatch.php` had **not** changed yet when B
finished (mtime 21:51, pre-r11), so B consumes the
current contract plus defensive variants and names the
seam for E to re-verify against A's landed payload.

## Fixes (all `PriceEditor.php`, server-rendered only)

1. **>100 conflicts: iterative guidance, both surfaces**
   (ux-ui §3). When conflicts hide past
   `CONFLICT_LINE_CAP=100` (true total beyond the shown
   cap, or core flags `conflicts_truncated` without a
   usable count — `hasHiddenConflicts`), every guidance
   sentence switches from «fix all rows before the first
   retry slice» to: fix the **shown** rows to the applied
   price/stock beside each name, press retry, the next
   rows then appear in the same list, repeat until no
   conflict remains («اول همین ردیف‌های دیده‌شده را اصلاح
   و تلاش دوباره را بزنید؛ بقیه بعد از آن در همین فهرست
   دیده می‌شوند و همین کار را تکرار کنید تا تعارضی
   نماند»). Surfaces covered: queue intro (when any shown
   batch hides rows), per-batch conflict-list header +
   remainder line, immediate blocked result summary
   (all/partial/audit-failed variants), immediate
   fix-first hint above the retry button. Remainder count
   still announced («و ۲۵ محصول دیگر… که اینجا دیده
   نمی‌شود»); truncation-flag-without-count announces
   hidden rows with **no invented number**. At/under 100
   the fix-all-before-first-slice wording is unchanged
   (it is executable there), pinned by tests both ways.
2. **Defensive A-payload consumption** (synthesis B +
   seo-perf بند ۲ coordination): conflict list under
   `conflicts`/`conflict_rows`/`shown_conflicts`/
   `conflict_lines`/`conflict_ids`; counts from
   `conflict_count`/`total_conflicts`/`conflict_total`/…
   or nested `counts`/`progress`/`aggregate`/`totals`
   (aggregate-only payload still announces truthful
   totals, restored and remainder); per-row
   `product_id`, `product_sku`/`_sku`,
   `regular_after`/`sale_after`/`stock_after`,
   `applied_*_price`, and nested `applied`/`target`
   maps; queue-view total under
   `total_batches`/`queue_total`/… with truncation
   derived. Absent keys still omitted, never fabricated;
   apply-complete conflicts still never labelled applied.
3. **Duplicate SKU lookup closed** (seo-perf): a queue
   conflict whose title **and** sku keys core already
   supplied (either may be empty = core looked/filled,
   empty sku means no SKU or deleted) no longer
   re-enters the theme `rowsByIds` lookup just because
   sku is empty. If core ever omits either key, the
   theme lookup resumes and fills both (bounded as
   before: shown lines only, ≤500 ids, one lookup).
   Immediate-result title fill unchanged.
4. **Queue render bound unchanged**: 5 batches × 100
   lines max (500 lines, 10 forms), remainder announced,
   oldest first — re-pinned at 7 batches × 125 conflicts.

## Graph/budget (gzip, level 9) — no JS changed by B

- Panel initial graph: **16623** unchanged, headroom
  **309** under 16932.
- Apply chunk: **1498** / 1500 unchanged (headroom **2**).
- Picker 2195/2250; session total **26545** / 27282.
- Growth cap green (PricingHooks +46/50 at B finish —
  A in flight, MetaCapGuard +48, Panel +29; B untouched).

## Tests

- New `tests/php/Phase2FixRound11BTest.php` (**8 tests,
  42 assertions**): queue 125 → 100 lines + iterative
  intro/header/remainder + no all-rows wording; queue
  ≤100 keeps fix-all-first; immediate aggregate style
  (100 shown, count 250) → iterative summary/hint,
  remainder ۱۵۰, retry button; immediate ≤100 keeps
  fix-all-first; truncation flag without count →
  iterative, no invented remainder number; defensive
  aggregate/alias payload (`shown_conflicts`, nested
  `counts`, `product_id`/`product_sku`, `*_after`,
  nested `applied`) renders name/SKU/amounts/stock +
  aggregate remainder; cap 7×125 → 5 articles/500
  lines/5 abandon forms + announcement; lookup
  coordination pinned in source.
- New `tests/js/phase2-fix-round11-b.test.mjs`
  (**2 tests**): exact graph numbers above + iterative
  guidance present in theme PHP.
- **PHPUnit full: 653 tests, 7320 assertions, OK**
  (portable PHP 8.4.23; includes concurrent A/C work
  present at run time).
- **Vitest full: 31/31 files passed.**
- `php -l` clean on `PriceEditor.php` + new test.

## Notes for E/audit r12

- Seam to verify live once A's queue changes land:
  whatever aggregate/title-only/SKU-fill shape A ships,
  queue + immediate lines must still show name/SKU/
  applied amounts/stock, totals/remainder must match
  core counts, and a >100-conflict batch must read
  iterative on both surfaces. Live probe: block a
  batch with >100 conflicts → queue and immediate
  result say fix-shown/retry/repeat (never fix-all
  first); fix the shown 100, retry → next rows surface
  in the same list; repeat to seal. Also confirm core
  keeps supplying title+sku keys per queue conflict
  (filled or empty) so the theme duplicate lookup
  stays closed; if A omits a key, theme lookup resumes
  by design.
- Apply chunk headroom still 2 bytes: named, not
  hidden. GW11 (lazy tab 5) untouched, still priced.
  No commit/push by B.
