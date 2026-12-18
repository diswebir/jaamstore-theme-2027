# Phase 2 micro-fix round 20 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live), no theme/docs edits. Inputs read:
`audit-round-20/{synthesis,wp-woo,merchant}.md`,
`fix-round-19/A.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report. Standing facts unchanged by A: ledger
28/33/1, remaining 6.75, gate 0.55, load 7.30, GW11 0.10
open, G2 red unsigned. Caps green, no reset/exemption,
no new production file, denominator 83/90 unchanged.

## 1. Non-canonical `_children` (wp-woo §2, blocking)

Both halves of the audit fix direction landed — normalize
at plant time AND broaden the reverse lookup — so legacy /
raw-surface rows are covered even where no unified sync
ever applied.

### Normalize when the unified sync applies

- `canonicalChildren()` (`RestDispatchGuard.php`, new):
  child ids exactly as Woo displays them —
  `set_children()` is
  `array_filter(wp_parse_id_list((array) $children))`
  (pinned grouped `:226-230`), so scalar values are
  absint-ed (float integral/fractional, leading-zero,
  padded, signed, `"4301.0"` spellings all land on the
  id), non-scalars (nested arrays/objects) and zeros
  drop, duplicates dedupe keeping the first occurrence,
  order and keys preserved. A scalar `_children` is a
  one-child list, never comma/space-split ((array) cast
  runs first: `"4931,4932"` → `[4931]`). Bool `true` →
  `[1]`, `false`/empty/`'abc'`/`[0,'',false,null,[]]`
  → `[]`. Membership is never judged: draft, dead,
  variation and self ids stand as listed; only the
  spelling canonicalizes.
- `normalizePersistedChildren(id, type)` (new), called
  first in `applySyncedPrice` — the one seam every
  unified-sync apply funnels through (`applySyncHeal`
  record/shutdown-11/quick/bulk/child-event/variation-
  under-grouped, `applyTypeClear` conversion): when the
  final type is proven grouped/variable and a
  `_children` row exists, a non-canonical row is
  rewritten via `update_post_meta` to the canonical int
  array of the displayed children, zero audit (truth,
  not a price decision). Canonical rows are not
  rewritten, a missing row is never created (product-
  object fallback stands), a simple/unknown final type
  is never touched (crafted `_children` on a simple
  product stays inert; unknown-type type-clear path
  witness-locked). The rewrite alone is not a price-row
  change: exact rows/lookup stand without a lookup
  rewrite. `update_post_meta` without prev_value
  updates all rows for the key (pinned WP `meta.php`),
  so a crafted second `_children` row is overwritten
  canonical too; a canonical first row beside a crafted
  second row needs no write and reverse verification
  (first-row read, Woo parity) drops it.
- `groupedChildIds()` now returns the canonical ids of
  an existing row (scalar → one-child list, empty row →
  `[]`, not the object fallback) and null only when no
  row exists, so the row proof itself reads displayed
  truth even if a write were refused.
- Surfaces, seller+admin, all zero audit, rows/lookup/
  response price exact, later child trash exact:
  REST update `meta_data[_children]` in 10 spellings
  (scalar int/string/leading-zero/padded, float
  integral/fractional pair, leading-zero+padded pair,
  signed+`"4302.0"` pair, negative int, negative-float-
  string+trailing-space pair) × seller+admin, each
  followed by trashing the 900k child (only-child
  parents purge to empty, pair parents resync
  `["950000","950000"]` + lookup); REST create via the
  insert hook (draft 50k child listed, Woo raw rows
  `["50000","950000"]` → exact, membership preserved);
  classic form save (seller scalar, admin float);
  products-batch update item; admin priced update
  beside `meta_data`; quick-edit seller / bulk-edit
  admin title save on a legacy row (shutdown-11);
  variation save under a grouped parent with a legacy
  row; variable parent stale `_children` from a
  grouped conversion.

### Broaden reverse query + verification (legacy/raw)

- `parentsListingChild()`: 10 LIKE patterns over the
  meta_key-indexed `_children` rows (non-trashed
  product join, `LIMIT 250` unchanged): canonical
  `i:{id};`, negative `i:-{id};`, numeric strings
  ending/starting with the id (`:"%{id}";` /
  `:"{id}%";` — leading-zero, padded, signed,
  `"4301.0"`, trailing space), float `d:{id};` /
  `d:{id}.%` and negative-float pair, scalar
  meta_value starting/ending with the id (scalar
  `4301` / `"04301"` / `" 4301"` / `"4301.5"`
  persisted verbatim). Literal runs are
  `esc_like`-escaped; only the `%` wildcards are LIKE
  syntax. Patterns only nominate candidates.
- Verification is canonical: `in_array(childId,
  groupedChildIds(parent), true)` plus final type
  grouped/variable, not self, not trashed — index-key
  (`[4901 => 9999]`), nested (`[[4901]]`), longer-id
  (`49010`, `'49010'`, `'14901'`, scalar `14901` /
  `49010`), non-numeric-prefix (`'x4901'`), simple-
  parent, trashed-parent and self-listing false
  positives all queue nothing, meta/rows untouched,
  zero audit (10 cases + self).
- Legacy shapes planted WITHOUT the sync (14 spellings:
  scalar int/leading-zero/padded/fractional-string,
  float integral/fractional, negative int/float,
  leading-zero/padded/signed/`"4301.0"`/trailing-space/
  negative strings): child trash queues the parent,
  rows exact, row normalized by the sync, zero audit;
  SQL shape + 10 patterns asserted. Mirrors: admin
  scalar parent + child REST restore (trash→publish
  transition), seller leading-zero + publish→draft,
  admin float + permanent child delete (dead id
  membership stands canonical), seller padded +
  untrash restore with the same child in a second
  scalar parent (both queue/resync exact).
- Residual, disclosed: reverse patterns cover the
  enumerated absint spellings; combined exotic
  spellings (e.g. `" 4301.5"`, `"04301.0"`,
  `"4.301e3"` string, `[true]` for child 1) are closed
  by normalization on every create/update sync surface
  but a pre-existing row in such a spelling planted
  through a raw surface with no sync (admin wc/v1 /
  abilities / CSV — standing admin-raw residual) can
  still miss a later child event until a routine
  parent save normalizes it. The `LIMIT 250` candidate
  bound stands; broader patterns nominate more false
  positives into that bound (verification drops them),
  so a child listed by >250 candidate rows can still
  leave parents beyond the bound stale — legit bundle
  counts are far below this. Child reprice with no
  parent save remains the accepted Woo-parity staleness
  class (reverse lookup covers its later trash/restore/
  delete/status).

## 2. Batch-delete message (merchant §3, −0.01)

Seller batch-delete refusal now states the whole batch
was not processed, creates included: «حذف گروهی دائمی
برای فروشنده بسته است؛ آن‌ها را به زباله‌دان بفرستید تا
قابل برگشت باشند. هیچ‌کدام از آیتم‌های این دسته (ساخت،
به‌روزرسانی و حذف) انجام نشد.» Products/coupons/
variations/analytics batch shapes locked (403, reason,
one audit, message names ساخت/به‌روزرسانی/انجام نشد/
زباله‌دان); single force-delete message unchanged
(«چیزی حذف نشد», no whole-batch claim); create-only
batch and admin batch delete pass unaudited.

## 3. Regressions + mutations

New `tests/php/Phase2FixRound20ATest.php` (6 tests,
497 assertions): §1 update table seller+admin with
later trash, create/form/batch/priced/quick/bulk/
variation surfaces + variable-stale/simple/missing/
unknown-type/empty controls, order/dedupe/keys/
membership/comma-scalar/bool parity, 14 legacy
spellings + restore/status/delete/two-parent mirrors,
10 false positives + self, batch message. The fake
`$wpdb` simulates SQL LIKE faithfully over the stored
meta_value string (serialized array / scalar verbatim /
bool `1`/`''`), so pattern coverage is proven against
the real stored spellings, not fixture shortcuts.

Stub fix: `update_post_meta` in the r13–r19 A suites
cast every value to string, which would corrupt the
canonical array write (`"Array"` + warning) on a
targeted run of those suites (r19's string-spelled
`['4141']` parent now normalizes at shutdown); the
stub now preserves arrays, scalars still string-cast.
Full-suite stub winner (FixRound2D, value-preserving)
unchanged in behaviour.

Mutations, each run against the r20 suite, all red,
restored hash-identical (`8898ab64…`):
M1 normalize-write removed (4 failures), M2 absint →
(int) cast (2), M3 dedupe removed (1), M4 scalar not a
list (4), M5 negative-int pattern dropped (1),
M6 verification raw (int) cast (1), M7 type gate
removed (1, unknown-type witness), M8 whole-batch
message removed (1), M9 empty meta falls back to
object (1), M10 order sorted (1), M11 nested kept as
1 (2), M12 float pattern dropped (1).

## 4. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (1 existing file, **no new production
file**): `Pricing/RestDispatchGuard.php` 1830 → 1954
(**+124**, methods 42 → 44, uncapped — normalization +
canonical read + broadened reverse patterns; GW21
adequacy must be repriced by C/PM for this growth, not
silently absorbed). PricingHooks/MetaCapGuard/Panel
untouched. Tests: new `Phase2FixRound20ATest.php`
(6 tests, 497 assertions); `update_post_meta` stub
array-preserve in r13–r19 A suites (7 files, test-only).
Final hash: RestDispatchGuard `8898ab64…`.

Commands (`~/workspace/wordpress-test/runtime/php/php
vendor/bin/phpunit …`):

- Targeted r20 A: **OK (6 tests, 497 assertions)**.
- Targeted r13–r19 A (stub-fix check): r13 5/457,
  r14 5/332, r15 4/180, r16 6/158, r17 7/218,
  r18 9/238, r19 8/314, all OK.
- Full PHPUnit: **OK (724 tests, 10599 assertions)**
  default and `--order-by=reverse`; random seeds
  42424242 / 20261220 / 7770020 / 123456789 all same
  counts (1 pre-existing PHPUnit deprecation). Delta
  vs r20 baseline 718/10102 is +6 tests / +497
  assertions.
- Growth checker green, no reset/exemption:
  PricingHooks **+47/50** (2299, headroom 3),
  MetaCapGuard **+49/50** (3016, headroom 1),
  Panel **+29/50** (1819, headroom 21).
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells).
  `tests/php` 62 → 63 files.
- `php -l`: **153 files** (90 production + 63
  tests/php) clean.

## 5. Residual risks / for E live

E live must probe, seller+admin, exact rows/lookup/
response price + audit count + persisted `_children`
value each:

1. Grouped create and update with
   `meta_data[_children]` scalar `4301`-shape (only
   the published 900k child) → `_children` persisted
   canonical `[child]`, rows `["900000","900000"]`,
   zero audit; then trash that child (REST DELETE no
   force / WP list) → rows purge to empty, lookup
   null, zero audit. Restore → exact including it.
2. Same with `[4301.0]`, `[4301.5]`, `["04301"]`,
   `[" 4301"]`, `["+4301"]`, `["4301.0"]` spellings
   (pair with the 950k child) → canonical int array
   persisted, child trash/restore/force-delete
   (admin) / status publish↔draft → parent exact.
3. Legacy row planted directly in DB / via a raw
   surface (scalar, float, leading-zero) with NO
   parent save after → child trash still resyncs
   exact (broadened reverse) and the row is canonical
   afterwards.
4. Legit grouped parent order/dedupe unchanged in
   REST `grouped_products` and storefront order after
   a routine save; empty-children grouped parent stays
   empty; simple product with crafted `_children`
   meta untouched by saves and child events.
5. Seller products batch `{create:[…], delete:[id]}`
   → 403 Persian message stating no item of the batch
   (create/update/delete) was done, nothing created/
   deleted, one audit; admin batch unchanged.
6. RestDispatchGuard 1954 lines / 44 methods uncapped
   (+124 this round): GW8+GW21 split/cap repricing
   before phase 3 stands (C/PM). PricingHooks headroom
   3, MetaCapGuard 1. Reverse-lookup LIMIT 250 bound,
   exotic-spelling raw-plant residual (§1) and
   admin-only raw surfaces unchanged.
