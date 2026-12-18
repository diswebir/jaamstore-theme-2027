# Fix round 12 — B (theme)

Scope: audit-round-12 synthesis B line only — mixed-queue
intro guidance (ux-ui §2) + dead alias tolerance removal
(architect) + consume A payload unchanged, no JS growth.
Partition honoured: only
`wp-content/themes/jaamstore/inc/Admin/PriceEditor.php`
(1967 → 1891 lines, −76) + theme tests. No core plugin,
docs, BUILD-STATE or checker output edited. No live WP
(E), no commit, no push. HEAD `aea1316`, tree uncommitted.
A landed in parallel during B (queue aggregate counts);
seam re-verified at B finish (below).

## 1. Mixed-queue intro guidance — accurate per batch kind

`blockedQueueHtml` intro previously switched on `anyHidden`
and promised «ردیف‌های بعدی … تکرار کنید» for
«همین ردیف‌های دیده‌شده **هر دسته**», overgeneralizing to a
≤100 batch in the same queue that has no hidden rows.
Now shown batches are classified hidden (truncated past
the 100-line cap, incl. `conflicts_truncated` flag) vs
complete (≤100, conflict count > 0), and the intro is
built from scoped clauses:

- Any truncated batch: «در دسته‌هایی که تعارضشان از
  ردیف‌های دیده‌شده بیشتر است، اول قیمت و وضعیت موجودی
  همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده دسته
  (کنار نام هر محصول) برگردانید و تلاش دوباره همان دسته
  را بزنید؛ ردیف‌های بعدی **همان دسته** بعد از آن در همین
  فهرست دیده می‌شوند و همین کار را برای **همان دسته**
  تکرار کنید تا تعارضی نماند.»
- Mixed queue additionally: «در بقیه دسته‌های
  نشان‌داده‌شده همه ردیف‌های تعارض همین‌جا دیده می‌شوند
  و **ردیف پنهانی ندارند**؛ اول قیمت و وضعیت موجودی همه
  ردیف‌های تعارض آن‌ها را … برگردانید و اصلاح را پیش از
  نخستین برش تلاش دوباره کامل کنید؛ بعد تلاش دوباره
  همان دسته را بزنید.»
- All-complete queue: the r11 fix-all-first sentence
  verbatim, no iterative promise. All-truncated: scoped
  iterative clause only, no complete clause.
- All other r11 surfaces unchanged and re-pinned by the
  r11 suite: per-batch header/remainder (iterative only
  on the truncated batch, plain «هر ردیف» header on the
  complete batch), immediate summaries (all/partial/
  audit-failed), pre-button hint. Button text unchanged,
  short/single-line («تلاش دوباره بازگردانی دسته»).

## 2. Dead alias tolerance — zero producers, removed

Grep of the whole core plugin (`wp-content/plugins/
jaamstore-core/src/`, re-run at B finish after A's
parallel landing) found **zero producers** of every alias
spelling B had tolerated, so the tolerance was removed,
not documented-and-kept:

- Conflict list keys `conflict_rows`/`shown_conflicts`/
  `conflict_lines` → only `conflicts` (+ real sibling
  `conflict_ids` ids-only fallback, kept: core emits it).
- Per-row `product_id`/`name`/`product_title`/
  `product_sku`/`_sku` → only `id`/`title`/`sku`.
- Applied values `applied_regular`/`applied_sale`/
  `applied_stock_status`/`*_price_after`/`regular_after`/
  `sale_after`/`stock_after` and nested
  `applied`/`target`/`applied_values` maps → only
  `new_regular`/`new_sale`/`new_stock_status`.
  (`regular_after`/`sale_after` exist only as DB columns
  in `WpdbPriceBatchStore`, always mapped to `new_*`
  before the payload; never a payload key.)
- Count aliases `conflicts_count`/`total_conflicts`/
  `conflict_total`/`conflicts_total`/`total_batches`/
  `queue_total`/`batches_total`/`total_count`/`rows_total`
  and nested `counts`/`aggregate`/`totals` maps → real
  keys only (`conflict_count`, `total`, `restored_count`/
  `restored_total`, `total_rows`, nested `progress` —
  the one nested map core emits).
- Truncation aliases `truncated_conflicts`/
  `conflictsTruncated` → only `conflicts_truncated`.
- Deadline aliases `prune_deadline`/`expires_at`/
  `delete_after` → `deadline`/`retention_deadline`
  (both real producers, kept; likewise real
  `blocked_at`/`blocked_since`).
- `cumulative_restored` + top-level restored aliases →
  `progress.restored_cumulative`/`restored_total`/
  `restored` (real producers).
- Queue adapter reflection/alias methods
  (`rollbackBlockedQueueView`/`blockedBatches`/
  `listBlockedBatches`, `batches`/`items` rows, parameter
  spelling sniffing) → direct
  `blockedQueueView(actorId, isAdmin, BLOCKED_QUEUE_CAP)`
  contract; missing/throwing query still the visible
  alert, never an empty queue.
- `conflictKeyOf` deleted; title/SKU lookup coordination
  unchanged in behaviour (`title`+`sku` keys supplied by
  core ⇒ no duplicate theme lookup, empty sku included).

A payload seam consumed unchanged, re-verified against
A's landed aggregate queue at B finish:
`blockedQueueView` rows still carry `batch_id`,
`conflict_count`, `conflicts_truncated`, `conflicts[]`
with `id/title/sku/new_regular/new_sale/
new_stock_status` always supplied (BulkPriceBatch
queue row + `conflictRow`), plus real
`restored_count/restored_total/total_rows/progress/
blocked_since/deadline/retention_deadline/conflict_ids`.
Theme needed no change for A's aggregate counts.

Tests adjusted: r11B defensive-alias test →
`testCanonicalCorePayload` (exact seam, remainder ۱۲۸
from `conflict_count`); r11B intro assertion updated to
the scoped wording; r10B `testDefensiveAliasesAndAbsentKeys`
→ `testCanonicalKeysAndAbsentKeys` (canonical keys,
absent-key/no-fabrication behaviour preserved).

## 3. Graph — PHP-only, untouched, exact-lock proof

No JS file edited (sha256 of admin-apply/admin-panel/
admin-price identical before/after B). Exact locks green
in both r11 and new r12 JS tests: initial graph **16623**
gzip, headroom **309**; apply chunk **1498/1500**,
headroom **2**; picker 2195/2250; session **26545/27282**.
Growth-cap checker green (exit 0; capped files are
A/Panel territory, B untouched).

## Tests (exact)

- New `tests/php/Phase2FixRound12BTest.php`: **4 tests,
  61 assertions OK** — mixed queue (125-truncated +
  3-complete) exact intro clauses + per-article header/
  remainder assertions (truncated iterative + «۲۵ محصول
  دیگر», complete batch contains none of
  ردیف‌های بعدی/تکرار کنید/دیده نمی‌شود/فقط همین ردیف‌ها),
  all-truncated intro, all-complete intro, dead-alias
  source lock (27 dead spellings absent, canonical seam
  present).
- `Phase2FixRound11BTest`: **8 tests, 42 assertions OK**
  (all r11 surfaces preserved).
- Targeted PHP (all FixRound*B + Panel + Pricing):
  **224 tests, 1753 assertions OK** (portable PHP 8.4.23).
- New `tests/js/phase2-fix-round12-b.test.mjs`: 2 tests
  (exact graph + scoped wording/dead aliases absent).
- **Full Vitest: 32/32 files, 527/527 tests passed**
  (525 + 2 new).
- `php -l` clean on PriceEditor + new/adjusted tests.

## Residuals / for E + audit r13

- Live mixed-queue probe for E: one >100-conflict blocked
  batch + one ≤100 blocked batch in the same queue —
  intro must scope «ردیف‌های بعدی/تکرار» to the truncated
  batch and state the small batch has no hidden rows;
  small batch header plain, retry seals it without new
  rows appearing; big batch iterative loop still surfaces
  next rows to seal. Also confirm A's aggregate queue
  renders identical counts/titles/SKU/applied amounts
  with the alias-free theme (canonical seam only).
- Apply-chunk headroom still 2 bytes; GW11 untouched,
  still priced. No commit/push by B.
