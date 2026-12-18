# Phase 2 micro-fix round 14 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read: `plan/BUILD-STATE.md`
tail, `audit-round-14/{synthesis,security,wp-woo,seo-perf,
architect}.md`, `fix-round-13/{A,E-integration}.md`, pinned
WooCommerce 11.3.2 data-store source in
`~/workspace/wordpress-test`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited
(theme/docs/BUILD-STATE/checker untouched; C docs in parallel).

All four synthesis A items land in one file,
`RestDispatchGuard.php` (617 → 807 lines, uncapped; the
growth-capped files are untouched, §5). The r13 E helpers
`pricedChildPrices()` / `syncedPriceStands()` are replaced by
one exact-rows proof, `syncedPriceRows()`, shared by the
post-save purge (`applySyncedPrice`) and the REST props clear.

## 1. Child-set validation (security §3.1 / architect)

`syncedPriceRows()` computes the exact parent `_price` rows
Woo's child sync writes, from validated children only,
mirroring the pinned data stores:

- **Variable**: `sync_price()` reads DISTINCT `_price` meta
  values of `get_visible_children()` only (published
  variations, minus out-of-stock when hide-OOS is on), sorted
  numeric, empty skipped, `"0"` kept. Every visible id is
  re-validated as a published `product_variation` whose
  `post_parent` is this parent, so a private/hidden,
  wrong-parent, non-variation, fake or self id injected
  through the `woocommerce_get_children` filter cannot
  legitimise a retained row. No `get_visible_children()`
  method → no legitimate rows (fail closed).
- **Grouped**: `update_prices_from_children()` writes exactly
  `[min, max]` of the child prices (single priced child writes
  the price twice; `""` and `"0"` are `array_filter`-ed out) —
  a middle-child price is not a synced row. Woo reads the raw
  `_children` ids with no status check, which is exactly how a
  fake/self/variation/non-product or draft/private cheap child
  legitimised a cheap parent row. The validated set is
  published `product` posts with no parent of their own,
  excluding the parent itself.
- **Draft/private grouped decision (locked in tests)**:
  pinned Woo sync includes draft/private/trash children, but
  the grouped storefront display only shows viewable
  (published) children, so a draft/private row is a
  display/filter/lookup price for a child nobody can view or
  buy. Draft/private/trash/pending children are therefore
  excluded even though Woo's sync includes them; their cheap
  rows purge (only-child) or resync away (beside real
  children). Legit published children keep exact `[min, max]`
  rows standing.
- **Duplicate rows**: standing requires the exact row
  sequence (variable distinct sorted; grouped `[min, max]`).
  Duplicates, wrong order and stale remainders no longer
  stand unchecked — they resync (§2) or purge.
- Post-save grouped child ids come from persisted `_children`
  meta when the meta row exists (a cached product object can
  carry the pre-save children prop; removed children purge);
  the term-resolved type overrides a stale cached object type.
  The REST price prop is kept only when it is one of the exact
  validated rows (draft/middle/private prop cleared, legit
  min/visible prop kept).

Regressions (`Phase2FixRound14ATest` tests 1–2): variable
legit exact stand, private not-visible purge, published
hide-OOS hidden purge (locks `get_visible_children`
specifically), injected private visible id purge,
wrong-parent/non-variation/page/fake/self purge, duplicate
resync, stale/order resync, `"0"` + multi-row DISTINCT stand,
REST prop both ways; grouped legit min/max stand,
middle-only purge, fake/self/variation (both parents)/
wrong-parent/page cheap purge, draft/private/trash/pending
cheap purge, draft-cheap + real resync to real min/max,
duplicate/single-child/zero shapes, `_children` meta
override both ways, REST prop draft/middle/min.

## 2. Stale grouped purge → resync (security §3.2)

`applySyncedPrice()` judges stored rows against the exact
validated rows: exact rows stand; rows with **at least one
current synced value** but a stale/duplicated/poisoned
remainder are deleted and re-added as the exact current rows
(`add_post_meta` per row, `woocommerce_updated_product_price`
fired and product transients cleared, mirroring Woo's sync);
rows with **no current value** (retained poison, or rows Woo
synced from invalid children during this save) purge even
though they differ from the queued snapshot — the snapshot
gate alone legitimised exactly those cheap rows. Empty rows
stay empty; no price is invented for an unsynced parent.
Regular/sale/dates keep the r12 per-key snapshot purge.

So a grouped child reprice (900,000 → 1,000,000) plus a
routine parent save (zero audit rows) resyncs
`[900000, 950000]` → `[950000, 1000000]` instead of deleting
the display price wholesale. Poison-only rows still purge;
all-stale rows (no current value) are indistinguishable from
poison and purge on the same line — both locked in test 3,
with the down-reprice resync and the zero-audit assertion.

## 3. N+1 (seo-perf)

Child ids are deduped (self/≤0 dropped) and post + meta
caches primed in chunks of 250 (`_prime_post_caches(chunk,
false, false)` + `update_postmeta_cache(chunk)`), so the
per-child `get_post`/`get_post_meta` validation reads are
cache hits: ⌈N/250⌉ bulk primes, never a sliced child set.
Membership is `array_flip` set lookup. Early exits: empty
REST price prop and empty stored `_price` rows both return
before any child scan/prime. Large-N counter lock (test 4):
grouped 1001 children with the max on the last child (exact
rows stand only if every child is read), prime chunks
`[250,250,250,250,1]` for both primers; variable 601 visible
variations `[250,250,101]`; 300 duplicate ids prime once;
both early exits prime zero chunks.

## 4. REST padded type (wp-woo §2)

`clearTypeClearProps()` gate dropped `trim()`:
`strtolower((string) $postedType)` is exactly Woo's factory
classname converting set. Padded spellings (`" variable"`,
`"variable "`, tab/newline variants, `" VARIABLE "`) and
over-judged `"variable."` now stand audit-only like the r12
lock: props untouched, purge dropped by the type proof.
Regressions (test 5): direct gate cased-clears/padded-stands;
batch seller+admin padded type beside allowed-band
950,000/475,000 + changed dates — props stand exact, audit
`rest_type_clear` + `_dates` only, Woo simple save writes the
allowed edit, record leaves storage standing with no extra
audit row; deep padded seller cut (100,000/50,000) stands
through the guard, Woo writes it, post-save backstop reverts
to 1,000,000/500,000/500,000 with one `rest_post_save`
rejection row. The r13 REST matrix case that expected a
padded spelling to clear was corrected to a converting
spelling (padded matrix now lives in the r14 test); the form
path still converts padded types via `sanitize_title`
(r12 form case unchanged).

## 5. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (1 existing file, **no new production file**):
`wp-content/plugins/jaamstore-core/src/Pricing/RestDispatchGuard.php`
(617 → 807 lines; uncapped — architect displacement note
stands, GW8/phase-6 split still due).

Tests: new `tests/php/Phase2FixRound14ATest.php` (5 tests,
322 assertions; counting prime stubs + `add_post_meta`/
`metadata_exists` stubs, guarded); `Phase2FixRound12ATest`
and `Phase2FixRound13ATest` fixtures now seed the real
validated children Woo synced from (visible variations /
published grouped products, exact grouped `[min, max]` rows)
and the r13 padded case corrected per §4.

- Targeted r12+r13+r14 A: **OK (18 tests, 1398 assertions)**.
- Full PHPUnit: **OK (684 tests, 8984 assertions)** default
  and `--order-by=reverse`; random seed 42 same counts
  (1 pre-existing PHPUnit deprecation). Delta vs r13 E
  baseline 679/8662 is +5 tests / +322 assertions (the new
  file; fixture updates assertion-neutral in net).
- Growth checker green, **unchanged**: PricingHooks **+49/50**
  (2301), MetaCapGuard **+49/50** (3016), Panel **+29/50**
  (1819). No reset, no exemption.
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells; no new
  production file). `tests/php` 56 → 57 files.
- `php -l`: **147 files** (90 production + 57 tests/php) clean.
- Mutations (backup/restore, hash-verified identical
  `7a258399…`): `trim()` reintroduced → red (1 failure);
  publish-status check disabled → red (2); visible→all
  children → red (1, the hide-OOS lock); resync disabled →
  red (3); prime chunk 250→100000 → red (1). Restored green
  5/322.

## 6. Residual risks / for E live

- E live must probe, seller+admin: grouped conversion with a
  draft cheap child (cheap rows purged, or resynced to real
  min/max beside real children; lookup min/max truthful),
  private-variation conversion (retained row purged, legit
  visible rows stand), grouped child reprice + routine parent
  save (display/REST/lookup price resynced, not deleted),
  padded REST batch `" variable"` allowed-band + deep
  (props/storage stand, audit-only, deep backstop reverts),
  and a large-N priced-children parent save (query count
  chunked, exact rows stand).
- Resync writes `_price` meta + fires
  `woocommerce_updated_product_price` + clears transients;
  E should confirm `wc_product_meta_lookup` min/max follows
  the resynced rows live (Woo's own sync updates the lookup
  inside its data store; no listener for the action exists in
  pinned Woo).
- Variable conversion with priced variations: legit synced
  rows stand only if the post-save product object is the
  variable class with visible children readable; E's
  priced-children conversion probe covers this. Poison-only
  conversion rows purge as before (parent not purchasable
  until variation save syncs — normal Woo flow).
- PricingHooks and MetaCapGuard remain at +49/50 (headroom
  1); RestDispatchGuard at 807 lines is uncapped. GW8 split
  still due before phase-3 code.
