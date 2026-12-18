# GW21-A — RestDispatchGuard seam split + growth cap (+ singular force-delete)

Builder A, phase-3 entry, base HEAD `33dc6d6` (phase-2 incomplete
checkpoint; tree at start: only BUILD-STATE heartbeat edit, not
reverted). Scope per ledger GW21 row 190 + entry programme lines
259–270 and ADR-027(a): split `RestDispatchGuard` (1954 lines /
44 methods, uncapped) into natural seams at 1.00 person-days,
growth-cap every resulting class, update autoload/coverage
denominator, prove behaviour unchanged. No commit/push.
`refrence/` untouched. Theme Panel (GW8, builder B parallel)
untouched by A; ledger/G2/BUILD-STATE docs untouched (builder C /
integrator later).

## Seam shape

| Seam | Class | Owns |
|---|---|---|
| Dispatch refusal | `RestDispatchGuard` | `guard` (abilities/v1/force/batch/crafted refusal), `forceFlag`, `batchDeleteCount`, `craftedBatchField`, `craftedField`, `refuse`, ability/key constants + delegating facades (below) |
| Type-clear + heal sync | `TypeClearSync` | `typeClears`, purge/heal queues + state (`pendingTypeClear`, `pendingSyncHeal`, `TYPE_CLEAR_META`), `bind/queue/clear/pending*`, `syncNeeded`, `bindRestCreateSync`, `applySyncHeal`, `applyTypeClear`, `clearTypeClearProps`, `priceMeta` |
| Post-save check + revert + lookup | `PostSavePriceReview` | `reviewPostSaveRest`, `revertPriceMeta`, `syncLookup`, `refreshLookupViaWoo`, `afterPriceRowsChanged`, `refreshRestPrice` |
| Child sync | `GroupedChildSync` | hook registration, variation-under-grouped + child trash/restore/delete/status queues, shutdown-11 registration + state (`pendingParentSyncShutdown`), reverse `_children` lookup |
| Validated-row proof (shared) | `ParentPriceSync` | `apply` (was `applySyncedPrice`), `expectedRows` (was `syncedPriceRows`), `storedRows` (was `priceRows`), `groupedChildIds`, canonical/normalize `_children` |
| Type-slug resolution (shared) | `ProductTypeSlug` | `normalize` (was `normalizeType`), `persisted` (was `productType`) |

Dependency direction is acyclic between seams:
`GroupedChildSync → TypeClearSync → {ParentPriceSync,
ProductTypeSlug, PostSavePriceReview}`; `PostSavePriceReview →
{ParentPriceSync, ProductTypeSlug}` plus the pre-existing
`PricingHooks::saleDateDecision` / `CouponCapGuard` calls, which
moved with `reviewPostSaveRest` unchanged. `PricingHooks` now
calls the seam classes directly (22 call sites + 1 docblock
mention, line count unchanged 2299, growth delta stays +47);
only `[RestDispatchGuard::class, 'guard']` dispatch registration
stays on the guard class.

Compatibility facade: `RestDispatchGuard` keeps 24 one-line
delegating public methods with the exact pre-split signatures, so
existing callers/tests and the pending-id diagnostics keep reading
the same queue state (state lives in the seam classes only; the
GW21 suite proves facade↔seam shared state). New code calls the
seam classes directly. Hook callbacks now register as
`[GroupedChildSync::class, …]` at the same tags/priorities/arg
counts; the two wiring assertions (fix-round 18A/19A) and three
state-reset reflection helpers (18A/19A/20A) were updated to the
seam class at equal assertion strength — the only existing-test
edits.

## Files / lines / methods before → after

| File (`wp-content/plugins/jaamstore-core/src/Pricing/`) | Before | After | Methods |
|---|---|---|---|
| `RestDispatchGuard.php` | 1954 | 515 | 44 → 30 (6 implementation + 24 facades) |
| `TypeClearSync.php` | — (new) | 450 | 13 |
| `GroupedChildSync.php` | — (new) | 439 | 11 |
| `PostSavePriceReview.php` | — (new) | 375 | 6 |
| `ParentPriceSync.php` | — (new) | 338 | 6 |
| `ProductTypeSlug.php` | — (new) | 84 | 2 |
| Total | 1954 | 2201 (+247) | 44 implementation methods preserved (6+13+6+11+6+2) |

The +247 is five class headers/docblocks, the 24 facades and the
split notes; the largest file is now 515 lines. Moved bodies are
verbatim: a script diffed every pre-split method body against
`git show HEAD:…/RestDispatchGuard.php` — all 44 match after only
seam-boundary renames (`self::productType(` →
`ProductTypeSlug::persisted(`, etc.), two comment mentions of the
renamed helpers, and the one intentional behaviour change below.

## Singular force-delete widening (disclosed residual, taken)

The single-delete dispatch pattern widened `products` →
`products?`, so seller `DELETE /wp/v2/product/{id}?force=true`
(the r20/r21 security residual) now gets the same clean audited
403 `product_force_delete_forbidden` at dispatch instead of the
`pre_delete_post` backstop's generic error. It rode naturally:
one pattern character, family/reason/audit derivation already
singular-safe (`rtrim('product','s')`). Trash (no force /
`force=false`/`'0'`) still passes, admin still passes at guard
entry, case-variant route refused — all locked in the GW21 suite.
Suffix-anchoring means any namespace ending `/product/{id}` is
treated the same, exactly the pre-existing arbitrary-namespace
tradeoff for `products`/`coupons`.

## Growth cap / autoload / denominator

- `scripts/growth-cap-baseline.json`: all six files capped at
  split size (515/450/375/439/338/84, delta 0), merged with
  builder B's GW8 Panel entry (1550) already in the tree; note
  field records both. `scripts/check-growth-cap.mjs` header
  updated; checker green, 9 rows (PricingHooks +47, MetaCapGuard
  +49, Panel +0, six GW21 files +0). JS lock
  `tests/js/phase2-fix-round5-e.test.mjs` updated to the exact
  9-file map.
- Autoload: no list to update — the plugin's generic PSR-4
  autoloader (`JaamStoreCore\ → src/`) resolves the new classes
  by convention; proven in a fresh PHP process with the same
  autoloader logic (all six `autoloaded`, no explicit requires)
  and locked by reflection path assertions in the GW21 suite.
  `Phase2AutoloadTest` (one class per file = basename) green.
- Coverage denominator: +5 core files merged with B's +2 theme
  files → **90/97** in `phpunit.xml.dist` comment and
  `tests/js/fix-round4-b.test.mjs` (both green). Integrator
  recounts the final tree as usual.

## Tests

- Baseline at HEAD before the split: PHPUnit **724 tests /
  10599 assertions** OK.
- After split, before any test edit: only the 23 errors from the
  three state-reset helpers reflecting on the moved
  `pendingParentSyncShutdown` property (plus the 2 wiring
  assertions behind them); fixed by the equal-strength seam-class
  updates above. No assertion weakened, none deleted.
- New `tests/php/Phase3EntryGw21Test.php`: 4 tests / 130
  assertions (facade↔seam shared queue state + proof parity,
  hook wiring tags/priorities/args on the seam class, PSR-4 path
  + growth-cap entries for all six files, singular force-delete
  matrix seller/admin/trash).
- Full PHPUnit on the combined GW8+GW21 tree: **732 tests /
  10829 assertions** OK (724 baseline + 4 GW8-B + 4 GW21-A;
  assertions 10599 + 100 + 130), also green `--order-by=reverse`
  and `--order-by=random --random-order-seed=42424242` (the one
  PHPUnit deprecation notice is the seed flag itself, pre-existing
  tooling). JS locks: `fix-round4-b` + `phase2-fix-round5-e`
  31/31 green. `php -l` clean on all six files;
  `node scripts/check-growth-cap.mjs` green.

## Risks / integrator notes

- No live-WP run by A (unit + verbatim proof only); integrator E
  should live-probe at least: singular force-delete 403 seller /
  trash pass / admin pass, grouped child trash resync, type-clear
  purge, REST grouped create heal — the surfaces whose code moved.
- Hook callback identity changed (`RestDispatchGuard` →
  `GroupedChildSync`); nothing in the tree removes those actions
  by identity (grepped), but any external `remove_action` naming
  the old class would silently stop matching.
- Facades keep `RestDispatchGuard` at 30 methods; if a future
  audit wants them gone, callers/tests must migrate first — the
  growth cap now prevents silent regrowth either way.
- Shared-file merges with B already done in-tree (growth
  baseline, denominator, JS locks); C/integrator still owns
  ledger GW21 row, G2 entry-program text, BUILD-STATE and the
  plan-consistency stored-output refresh (checker last).
- `ParentPriceSync`/`ProductTypeSlug` helpers that were private
  are now public as internal seam API; they are not a seller
  surface, but new callers should treat them as pricing-internal.

## Addendum — entry-audit fix (2026-12-18)

Facade sunset, priced (architect −0.20 / QA dead-facade note):
the two zero-caller facades `queueShutdownSync` and
`queueShutdownSyncOnConversion` were removed (grep: no
production or test callers; production calls
`GroupedChildSync::` directly), RestDispatchGuard 515 → 505
lines / 28 methods, growth baseline ratcheted to 505.
Remaining debt: 22 guard facades + 5 Panel wrappers, kept
alive by ~261 test references to `RestDispatchGuard::…` and
37 to the Panel wrappers; production use is ~zero (only the
`guard` registration). Full migration + facade deletion is
priced at **0.25 person-days** (core 0.10, template 0.05,
QA 0.10 full suites + live smoke), triggered by the phase-6
split programme or the first change that must touch a facade
signature, whichever comes first. It is not in the current
remaining/gate/load (6.75 + 0.55 = 7.30); it prices into
phase 6. Until then the growth cap prevents regrowth and
new code calls the seam classes directly.
