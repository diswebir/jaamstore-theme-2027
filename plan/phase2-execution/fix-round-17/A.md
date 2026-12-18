# Phase 2 micro-fix round 17 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read:
`audit-round-17/{synthesis,architect,wp-woo,merchant,seo-perf,qa}.md`,
`fix-round-16/A.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report (theme/docs/ledger/G2/BUILD-STATE/checker
untouched; C docs in parallel). Standing facts unchanged by A:
ledger 28/33/1, remaining 6.75, gate 0.55, load 7.30, GW11 0.10
open, G2 red unsigned.

## 1. Unified grouped/variable sync queue, every named surface

Seam design: the r16 empty-row heal queue is widened into the
ONE grouped/variable sync queue. Retained-meta purge stays on
the type-clear queue alone; the sync queue writes only exact
validated child rows + lookup via the existing
`applySyncedPrice`, purges no retained meta, audits nothing,
never invents a price, and empty-validated stays empty.

- `RestDispatchGuard::syncNeeded(id, postedType)`
  (`RestDispatchGuard.php:384`, replaces `emptyRowSyncNeeded`):
  true when the posted type normalizes to grouped/variable OR
  the persisted type already is one — regardless of empty,
  stale or poisoned stored `_price` rows. The final type is
  re-proved at apply (`applySyncHeal`, `:444`), so a padded
  spelling Woo fell back from drops with rows untouched.
- `PricingHooks::bindSyncQueue(id, postedType, shutdown)`
  (`PricingHooks.php:1677`): binds the queue with the same
  stale rule as `bindTypeClear` (entry bind-false in form/REST
  guards supersedes a stale entry; quick/bulk bind at guard
  entry). Form and REST apply in their record hooks
  (`recordSinglePrice` `:1658` after `applyTypeClear`;
  `recordProductRest` via `recordSinglePrice`). Quick/bulk
  have no post-save record hook, so a needed sync registers a
  shutdown record applying both queues — queues only, no
  history insert; simple products never queue and register
  nothing.
- Form (`guardSinglePrice` `:1590`): routine no-price-surface
  branch binds (`:1602`); priced branch binds (`:1641`) even
  when the price decision rejects (other fields still save,
  record runs, rows re-prove from children — quick/bulk
  parity; a rejected conversion drops on final-type re-proof).
- REST (`guardProductRest` `:1999`): routine branch binds
  (`:2046`) incl. no-type `grouped_products` and title-only
  saves of a persisted parent; priced branch binds when the
  save is allowed (`:2081`; a refused REST save saves nothing,
  entry bind-false stands).
- Quick-edit (`guardQuickEditValues` `:1837`) and bulk-edit
  (`guardBulkEditValues` `:1891`) bind sync + shutdown record
  at guard entry (`:1840`, `:1894`), i.e. in EVERY branch:
  title/status quick edit (no price keys), quick price-keys,
  quick price-refused (prices restored, other fields save),
  bulk non-price, bulk price-refused seller (keys stripped,
  other fields apply; each product in the bulk request binds
  its own queue/shutdown), bulk price admin. Stale type-clear
  purge is superseded at entry (quick/bulk cannot type-clear).
  Direct-caller entry points (`guardQuickEditPrice`/
  `guardBulkEditPrice`) share the same private guards.
- Seller (`jaam_shop_manager` caps) + admin parity throughout:
  heal/resync is filter/REST price truth, not a price decision
  — zero audit, exact validated rows/lookup, both actors.

Regressions (`Phase2FixRound17ATest` tests 1–3, 7):

- **WP P1**: seller AND admin `PUT grouped_products=
  [900k,950k,draft50k]` with NO type; Woo raw sync rows
  `["50000","950000"]` simulated → final rows
  `["900000","950000"]`, lookup min 900000/max 950000 onsale 0,
  audit `[]` (heal semantics, draft price never stands).
  Type-posted control (P2) exact rows/lookup, zero audit on
  null bounds, single apply scan (see §2).
- **WP P4**: variable stale rows `["50000","950000"]`,
  title-only REST no-type, seller+admin → exact
  `["900000","950000"]` + lookup, zero audit. Architect
  shape: grouped child repriced to 1M, REST title-only →
  `["950000","1000000"]`. Poison rows no-type → exact.
  Empty-validated no-type → stays empty, no lookup write.
  Exact rows → stand, no lookup rewrite.
- **Quick/bulk**: draft-purge → publish child → quick-edit
  parent title heals exact rows/lookup zero audit seller+admin
  (purge step itself truthful: rows gone, lookup null);
  bulk non-price stale resync seller+admin exact; bulk
  variable empty heal; bulk price-refused seller heals exact
  with the refusal as the only audit; bulk price admin
  resyncs exact; quick price-keys stale resync zero audit;
  quick price-refused resyncs exact, refusal only audit;
  simple quick/bulk queue nothing, register no shutdown,
  zero audit.
- Form/REST existing behaviour no-regress: routine form stale
  grouped resync exact seller+admin (single scan); r16 suite
  (padded dates-only exact revert, empty-row heal, poison,
  empty-validated, exact date strings) green unchanged.

### Ordering defect found and fixed in-seam

`RestSaleDates::queueExactRestore` captured `_price` as a
single string and `flushExactRestore` (priority 999) re-asserted
it after the sync apply — for a grouped/variable parent that
clobbers the exact multi-row validated rows with the captured
first (stale/poison) row on a price-refused quick/form save.
Fix (`RestSaleDates.php:355`, `:396`, `:435`): grouped/variable
parents (persisted type proof, term first, product-object
fallback) restore sale dates exact but leave `_price` to the
sync queue (`price=null` sentinel); simple/variation capture
unchanged (array-safe first-row read). Locked by quick-refused
+ form conversion-away-refused shapes (flush after sync leaves
rows/`_price` exact, dates exact); mutation M10 red.

## 2. SEO perf guards (same seam)

- **Explicit-simple fast reject**: `syncNeeded` returns false
  for an explicitly posted non-parent type (`simple`,
  `external`, …) with NO `productType()` taxonomy read, and
  true for posted grouped/variable also with no read; only a
  missing/empty posted type pays the persisted-type read P1/P4
  require. Measured by term-read counter (stub counter added to
  the six `get_the_terms` test stubs, r11–r16 A + r17):
  `syncNeeded(grouped,'simple')`, `(simple,'simple')`,
  `(simple,'external')`, `(simple,'grouped')` → 0 reads;
  form explicit-simple routine guard → 0 reads; REST
  explicit-simple routine → 0 reads; no-type grouped → ≥1 read.
  Quick/bulk post no type, so each product pays one cached
  term read to prove persisted type — unavoidable for the
  bind, and simple products then register nothing.
- **Consume/skip double scan**: `applyTypeClear` (`:510`)
  consumes the sync entry in the same record moment (it runs
  the identical validated scan + `applySyncedPrice`); when its
  type gate drops the purge, the sync apply would drop on its
  own final-type re-proof with the same final state. Measured:
  combined type-clear+sync prime chunks post `[2]` / meta
  `[2]` once, second apply rescans nothing; P2 control post
  `[2,3]` = clearTypeClearProps guard scan + one apply scan
  (an unconsumed queue would add a second `[3]`).
- **Cheap no-published-child probe: not implemented, with
  measured reason.** Variable legitimately-empty already exits
  before priming (visible children empty → no ids → no scan).
  Grouped children are related only by the serialized
  `_children` meta, so a probe must either chunk an `IN (...)`
  list at 250 — the same query count as the post-cache prime
  it would replace (300 draft children: prime `[250,50]`) —
  or use one unbounded IN list (1001+ placeholders, worse at
  scale), via direct posts SQL bypassing WP cache/filters.
  No query-count win, new SQL seam risk. Instead the scan
  itself got cheaper: `syncedPriceRows` (`:1077`) primes post
  caches chunked 250, filters to validated children, and
  primes meta ONLY for those. Measured: 300 draft + 2 published
  grouped children → post prime `[250,52]`, meta prime `[2]`
  (was `[250,52]`); 300 draft-only → post `[250,50]`, meta
  prime `[]`, rows stay empty, no lookup write. Validation
  unchanged; child scans remain bounded/chunked 250, never
  sliced, no `posts_per_page=-1` (grep: only a comment in
  VariationBulkGuard).
- Cost honestly stated: every routine save of a grouped/
  variable parent now scans its children once (chunk-primed)
  to prove rows exact — the architect-prescribed price of
  surface-independent truth. Exact rows write nothing.

## 3. QA witness gaps (distinct assertions, mutations red)

`Phase2FixRound17ATest` test 4–5; each mutation below was run
against the r17 suite, turned red, and restored hash-identical:

- **Form no-price-surface heal bind**: `$_POST` with NO
  price/date keys at all; pending-queue assertion + exact heal
  seller, stale admin variant. M1 (bind removed) red, 1 failure.
- **Persisted-type heal check**: `syncNeeded(id,null/'')` true
  on persisted grouped (stale rows), false on persisted simple,
  false on explicit simple; form with no `product-type` key
  heals via persisted type alone. M2 (persisted check removed)
  red, 5 failures.
- **Heal final-type re-proof**: queued sync, final term simple,
  legit children/`_children`, stored exact rows — rows
  untouched, no lookup write, entry consumed (without the
  re-proof `applySyncedPrice(simple)` purges rows to empty).
  M3 red, 1 failure.
- **Post-save price-decision second-confirm**: 15% cut beside
  padded `" variable"` (pre-insert null bounds allow) —
  seller unconfirmed exact revert + one `rest_post_save`
  rejection carrying `second_confirm_required`, lookup exact;
  confirmed stands; admin stands audit-only. M4 (price
  decision forced confirmed) red, 1 failure.
- Further mutations, all red: M5 quick bind removed (1),
  M5b bulk bind removed (1), M6 REST routine bind removed (2),
  M7 explicit-simple fast reject removed (3), M8
  consume-on-type-clear removed (3), M9 meta-prime-all-children
  (2), M10 exact-restore parent skip removed (2). Restored
  green; production hashes identical pre/post
  (`8e5c3fd0…` PricingHooks, `478c55c4…` RestDispatchGuard,
  `7a8d99b6…` RestSaleDates).

## 4. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (3 existing files, **no new production file**):
`Pricing/PricingHooks.php` 2270 → 2295,
`Pricing/RestDispatchGuard.php` 1222 → 1260 (uncapped; unified
sync seam landed here — GW8/phase-3 split debt deepens by +38,
flagged, not priced by A),
`Pricing/RestSaleDates.php` → 471 lines (exact-restore parent
skip). Tests: new `tests/php/Phase2FixRound17ATest.php`
(7 tests, 218 assertions); r14 prime lock flipped (+1 assertion:
meta prime `[]` for unvalidated children, post prime chunked
asserted); term-read counter added to r11–r16 A
`get_the_terms` stubs.

Commands (portable PHP, as prior rounds):
`~/workspace/wordpress-test/runtime/php/php vendor/bin/phpunit …`

- Targeted r17 A: **OK (7 tests, 218 assertions)**.
- Targeted r10–r17 A: **OK (52 tests, 2303 assertions)**.
- Full PHPUnit: **OK (701 tests, 9550 assertions)** default
  and `--order-by=reverse`; random seed 20261218 same counts
  (1 pre-existing PHPUnit deprecation). Delta vs r16 baseline
  694/9331 is +7 tests / +219 assertions.
- Growth checker green, no reset/exemption: PricingHooks
  **+43/50** (2295, headroom 7), MetaCapGuard **+49/50**
  (3016, untouched, headroom 1), Panel **+29/50** (1819,
  untouched).
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells; no new
  production file). `tests/php` 59 → 60 files.
- `php -l`: **150 files** (90 production + 60 tests/php) clean.

## 5. Residual risks / for E live

- E live must probe, seller+admin: P1 no-type
  `grouped_products=[900k,950k,draft50k]` → rows
  `["900000","950000"]`, lookup min 900000, zero audit;
  P4 variable stale title-only no-type → exact; grouped stale
  REST title-only; draft-purge → publish → quick-edit title
  heal exact rows/lookup zero audit; bulk non-price stale
  resync; bulk price-refused heal; quick price-refused resync
  (exact-restore flush must not clobber rows); empty-validated
  stays empty on quick/bulk/REST no-type; form/REST heal +
  type-clear + dates-only revert unchanged.
- Shutdown ordering in live WP: sync shutdown (default
  priority) vs exact-restore flush 999 — dates restore after
  sync, `_price` untouched for parents by the §1 fix; E should
  confirm on the quick-refused shape.
- RestDispatchGuard 1260 lines uncapped (+38 this round) and
  PricingHooks headroom now 7: split/cap pricing before phase 3
  stands (GW8 amendment, C/PM). MetaCapGuard headroom 1
  unchanged.
- A sync queued by a save that then fails with no record hook
  is cleared by the next judged guard for that id; a guardless
  record landing it writes only exact validated rows — same
  accepted stale rule as r16, now also bound on quick/bulk
  where the shutdown record always lands it post-save.
- Child-publish/child-reprice still does not sync the grouped
  parent by itself (Woo parity, merchant-accepted residual);
  the next routine parent save on ANY named surface now
  resyncs exact.
