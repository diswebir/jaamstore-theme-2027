# Phase 2 micro-fix round 13 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read: `plan/BUILD-STATE.md`
tail, `audit-round-13/{synthesis,security,wp-woo,seo-perf}.md`,
`fix-round-12/{A,E-integration}.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited
(theme/docs/BUILD-STATE/checker untouched; C docs in parallel).

## 1. Form type-clear combined-field price poisoning (security §3.1 / wp-woo §2)

`guardSinglePrice` judged a type-clear as prices→null but left
the posted `_regular_price`/`_sale_price` in `$_POST`; Woo's
meta-box save wrote the changed posted price on conversion, the
per-key purge kept exactly that changed key, and convert-back
(no price keys, or the same poisoned price) resurfaced a
purchasable deep cut unjudged/unaudited under a clear-to-null
audit.

Fix (the sound option, audit stays truthful): on an allowed
type-clear the guard now blanks the posted prices beside the
sale dates it already blanked — same line
(`PricingHooks.php:1634` area), zero growth:

```php
if ($typeClear && $ok) $_POST['_regular_price'] = $_POST['_sale_price']
    = $_POST['_sale_price_dates_from'] = $_POST['_sale_price_dates_to'] = '';
```

Storage now matches the judged clear: Woo deletes the price
meta, the per-key purge removes the retained `_price`/dates,
and convert-back meets a null row whose reprice is judged
against the baseline lock (own-history baseline seeded at the
clear). Judging the posted prices instead was rejected: a
conversion parent carries no price by ruling, so blanking is
the semantics the audit already records.

Regressions (`Phase2FixRound13ATest`, form matrix 8 cases):
seller+admin × regular-only / sale-only / both ×
variable/grouped/cased/punctuated (`VARIABLE`, `GROUPED.`,
`variable.`, `Grouped`) on 1,000,000/500,000 + dated, changed
posted prices 100,000/50,000 beside changed dates. Per case:
guard allows, all four posted fields blanked, audit exact
2 rows (`product_meta_type_clear` + `_dates`,
`price_single_changed`, old 1,000,000/500,000, new null/null,
baseline 1,000,000/500,000), Woo conversion save + purge leaves
meta exactly `{_sku}` (not purchasable); convert-back with no
price keys resurfaces nothing and adds no audit row;
convert-back posting the same poisoned 100,000/50,000 is
judged against baseline 1,000,000/500,000 — seller rejected
(`price_single_rejected`, posted prices restored to blank),
admin allowed and audited (`price_single_changed`) — exactly
one extra audit row either way, meta still `{_sku}`.

## 2. REST residue beside type-clear (wp-woo §2.2)

An allowed-band posted price (e.g. 950,000) and/or changed
sale dates beside `type=variable/grouped` were written by
prepare, kept by the per-key purge, and audited as a clear to
null. Fix: on an allowed REST type-clear, clear the
price/date props on the prepared product object before Woo
saves — new `RestDispatchGuard::clearTypeClearProps()`
(`set_regular_price('')`, `set_sale_price('')`,
`set_price('')`, `set_date_on_sale_from/to(null)`, each
method-guarded), called from `guardProductRest` on the
existing `bindTypeClear` line (zero PricingHooks growth).
Only spellings Woo REST itself converts (case-insensitive
`variable`/`grouped`, optional padding) clear props: an
over-judged spelling Woo falls back from (`variable.`) stays
audit-only with the purge dropped by the type proof (r12
lock) — clearing props there would clear prices on a product
that stays simple. The post-save deep-cut backstop
(`recordProductRest`) is untouched.

Regressions (REST matrix 8 cases): seller+admin ×
regular-only (allowed-band 950,000) / sale-only (475,000 and
deep 50,000) / both (allowed-band and deep 100,000/50,000) ×
variable/grouped/cased/padded, changed sale dates beside
every case, posted values pre-set on a distinct prepared
object (prepare already ran; `currentRow` reads the persisted
object). Per case: props all cleared (`''`/`null`), audit
exact 2 rows (`rest_type_clear` + `_dates`, new null/null,
baseline locked), conversion save + record leaves meta
exactly `{_sku}` with no backstop row for a true clear;
convert-back no-price-keys resurfaces nothing, unaudited;
convert-back same poisoned price judged vs baseline —
seller 403 `WP_Error` + `price_single_rejected`, admin
allowed + `price_single_changed`, one exact extra row.
Over-judged lock: seller `type=variable.` +
`regular_price=100000` — props untouched, audit
`rest_type_clear(+_dates)`, Woo simple save writes the deep
cut, backstop reverts meta to the 1,000,000/500,000/500,000
snapshot with exactly one `rest_post_save` rejection row —
deep-cut backstop not regressed.

## 3. Dead `recent()` / `stuckBatches()` (seo-perf)

Caller grep over `wp-content/` + `tests/` (php/js/e2e):
`recent()` and `stuckBatches()` had **zero production
callers** — only the interface declarations, the two store
implementations, `InMemoryPriceBatchStore::stuckBatchIds()`
calling its own `stuckBatches()` internally, and the
`JaamR10aFlakyStore` test decorator. Removed:

- `PriceBatchStore`: `recent()` + `stuckBatches()`
  declarations/docs (148 → 133 lines); stale `recent(N)`
  comment references reworded to newest-N (also one in
  `BulkPriceBatch`, comment-only).
- `WpdbPriceBatchStore`: `recent()` (52 lines, the
  always-zero `$counts` counters) + `stuckBatches()`
  (686 → 622 lines).
- `InMemoryPriceBatchStore`: `recent()` + `stuckBatches()`,
  stuck logic inlined into `stuckBatchIds()` with identical
  status/lease/order/limit semantics (265 → 252 lines).
- `Phase2FixRound10ATest` decorator: both passthroughs
  removed.

`stuckBatchIds()` (the live recovery path) is unchanged in
both stores. Regression locks absence on interface + both
stores via reflection and pins in-memory stuck-id semantics
(status gate, lease gate, order, limit slice, limit 0).

## 4. Files changed (A partition only)

Production (6 existing, **no new production file**):

- `wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php`
  (form blanking same-line; REST clear call same-line;
  2301 → 2301 lines)
- `wp-content/plugins/jaamstore-core/src/Pricing/RestDispatchGuard.php`
  (`clearTypeClearProps`; 493 → 537 lines)
- `wp-content/plugins/jaamstore-core/src/Pricing/PriceBatchStore.php`
  (−15 lines), `InMemoryPriceBatchStore.php` (−13),
  `WpdbPriceBatchStore.php` (−64), `BulkPriceBatch.php`
  (comment reword only)

Tests: new `tests/php/Phase2FixRound13ATest.php`
(4 tests, 437 assertions); `Phase2FixRound10ATest.php`
decorator adjusted (−2 lines).

## 5. Evidence (exact numbers, portable PHP 8.4.23)

- Targeted: `Phase2FixRound13ATest` **OK (4 tests, 437
  assertions)**; with r10+r12 A suites **OK (20 tests, 1190
  assertions)**.
- Full PHPUnit: **OK (678 tests, 8642 assertions)** default
  and `--order-by=reverse`; random seed 42 same counts
  (1 pre-existing PHPUnit deprecation). Delta vs r12 E
  baseline 674/8205 is exactly +4 tests / +437 assertions
  (the new file; decorator removal assertion-neutral).
- Growth checker green, **no growth**: PricingHooks
  **+49/50** (2301, unchanged), MetaCapGuard +49/50 (3016),
  Panel +29/50 (1819). No reset, no exemption.
- `php -l`: all 8 changed files clean.
- Denominator: **83/90 unchanged** (`find wp-content -name
  '*.php'` = 90; src+inc+template-parts = 83, 7 named
  shells; no new production file). `tests/php` 55 → 56 files.
- Dead-code grep after removal: no `stuckBatches` /
  `->recent(` / `function recent(` in production or tests
  (only the new test's absence locks and `recentNames`,
  a different live method).
- Mutations (backup/restore, hash-verified identical):
  form blanking reverted to dates-only → red (1 failure);
  REST clear call removed → red; spelling gate widened to
  `normalizeType` (clears props on `variable.`) → red.
  Restored green 4/437.

## 6. Residual risks / for E live

- E live must probe the combined shapes both steps,
  seller+admin: form `product-type=variable&_regular_price=
  100000` (and sale-only/both/grouped/cased) → posted prices
  blanked, retained meta purged/empty, parent not
  purchasable, audit shows the clear only; convert-back
  no-price-keys resurfaces nothing, same-price convert-back
  judged/rejected for seller (baseline lock), audited for
  admin. REST type+allowed-band price/dates → props cleared,
  no residue beside the clear audit; REST deep-cut beside
  type and over-judged `variable.` backstop spot-check.
- Grouped/variable parents with priced children: clearing
  `set_price('')` precedes Woo's child-price sync during
  save, so a synced `_price` should still stand per-key —
  E should eyeball a priced-children conversion live.
- PricingHooks and MetaCapGuard remain at +49/50 (headroom
  1); GW8 split still due before phase-3 code. The dead-code
  removal shrinks the batch stores but does not move either
  capped file.
