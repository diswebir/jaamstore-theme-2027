# Phase 2 micro-fix round 16 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read: `plan/BUILD-STATE.md`
tail, `audit-round-16/{synthesis,security,merchant,qa,wp-woo}.md`,
`fix-round-15/{A,E-integration}.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report (theme/docs/BUILD-STATE/checker untouched;
C docs in parallel).

## 1. Padded dates-only sale activation (security §3.1, seller NO)

`guardProductRest` judges a padded/over-judged type
(`" variable"`, `"variable."`, `" grouped"`) as a type-clear
with null bounds, Woo does not convert those spellings and
writes the posted sale dates on the simple product, and
`recordProductRest` re-judged only when regular/sale changed
vs the snapshot. Dates-only (or allowed-band price + dates)
activated a future 50% sale early, resurrected an expired
one, or cleared the window, purchasable at the sale price
under a `rest_type_clear` audit with no rejection, while the
identical no-type move refused pre-insert.

Chosen arm of the synthesis "pre-insert and/or record":
**record date-diff exact revert** (security's primary fix and
its §5 live shape: seller revert exact + lookup onsale 0 +
one rejection, admin stands). Pre-insert type-clear judging/
audit/queue semantics are preserved, so every r12–r15
padded lock (audit-only over-judge, purge dropped by type
proof, props stand, deep-cut backstop) stands unchanged
except the one r14 lock that was itself this defect (§4).

- `RestDispatchGuard::reviewPostSaveRest()` (new; the
  post-save review extracted from capped PricingHooks under
  ADR-027, like `revertPriceMeta` in r15): triggers on a
  price diff **or a sale-date diff** vs the snapshot. Price
  diff keeps the exact prior decision (history baseline read
  and seeded only then). Date diff re-judges with
  `PricingHooks::saleDateDecision(final regular, final sale,
  snapshot bounds, final bounds, false, confirmedWithReason)`
  — final prices, not the null type-clear bounds, and the
  same bands as the pre-insert no-type path, so a
  confirm-band (10–20%) move with second confirm + reason
  stands, an unconfirmed one reverts, and a shrink/delay
  passes. Either decision rejecting/confirming reverts exact
  via `revertPriceMeta` (regular, sale, both date strings,
  active `_price`, lookup) with **one** `rest_post_save`
  rejection carrying both reason sets plus old/new dates and
  gap. A true conversion clears final prices to null, which
  `saleDateDecision` passes; admins never enter the review.
  The variation REST record path shares the same review.
- Regressions (`Phase2FixRound16ATest` test 1, seller+admin,
  regular 1,000,000 / sale 500,000): future→past
  (`" variable"`), expired→extend (`"variable."`), null-clear
  (`" grouped"`), allowed-regular 950,000 + dates — seller
  exact revert (regular/sale/`_price`/dates, lookup
  1000000/1000000 onsale 0, audit clear pair + one
  `rest_post_save` rejection with
  `sale_date_effective_price_cut`); admin stands audit-only,
  window/price as Woo wrote them.
- Controls (test 2): no-type GMT future→past and Asia/Tehran
  local-bound future→past still refuse pre-insert
  (`rest_sale_dates`, meta untouched); confirm-band 15%
  padded dates-only reverts unconfirmed
  (`second_confirm_required`) and stands confirmed; delayed
  from-bound (shrink) stands with no rejection.

## 2. Empty-row grouped heal (merchant §4)

A grouped parent whose only child was draft had its rows
purged truthfully by a routine save; publishing the child
does not sync the parent in Woo (grouped sync runs only
when the children prop changes), and with no retained price
meta `typeClears()` was false, so no queue ever closed and
`applySyncedPrice` early-exited on empty rows — product page
showed the child price, price filter/sort and REST price
stayed empty, no message, routine saves never healed.

- `RestDispatchGuard::emptyRowSyncNeeded(id, postedType)`:
  posted type normalizes to grouped/variable **or** persisted
  type already is one, and stored `_price` rows are empty.
- Heal queue `bindSyncHeal/pendingSyncHealIds/applySyncHeal`,
  separate from the type-clear purge queue (heal purges
  nothing, audits nothing), bound with the same stale rule
  in both guards: cleared at guard entry, queued only on an
  allowed save — including the routine early-return paths
  (form title edit, REST title-only with no type/price/date
  keys, persisted grouped/variable). Applied in
  `recordSinglePrice` after `applyTypeClear`, consumed on
  every attempt, final type re-proved grouped/variable (a
  padded REST spelling Woo fell back from drops the heal).
- `applySyncedPrice` dropped the empty-stored-rows early
  exit: non-empty validated rows always write exact (heal),
  empty validated rows purge stored rows and leave empty
  stored rows empty (no invented price, no lookup write).
  Rows Woo wrote during the same save are re-proved, not
  trusted: a children-list change makes Woo's raw grouped
  sync write a draft child's row into the empty parent,
  which the heal purges to empty validated + lookup null.
  Lookup/transients follow via the shared
  `afterPriceRowsChanged` (also used by `applyTypeClear`).
- Regressions (tests 4–6): draft-only grouped purge
  (rows gone, lookup null) → publish child → routine form
  save exact rows `['900000','900000']` + lookup exact +
  zero audit, seller and admin; REST title-only routine heal
  `['900000','950000']` zero audit; variable empty heal
  distinct visible rows seller+admin zero audit; empty
  validated (grouped draft-only, variable private-only)
  stays empty with no lookup write and zero audit;
  children-change draft row written by Woo sync purged by
  the heal; simple final type drops the heal; conversion
  poison beside legit children still resyncs exact validated
  with retained meta purged (unchanged); empty rows +
  retained meta on the type-clear queue purges retained and
  heals validated rows.

## 3. Exact sale-date string restore lock (QA §4, mutation M7)

Distinct lock (test 3): non-canonical persisted date meta
(leading-zero from `'0'.epoch`, decimal to `epoch.'.00'`,
active `_price '1000000.00'`) restores verbatim after a
padded dates-only revert. The numeric fallback writes
canonical epoch strings, so ignoring the exact meta in
`revertPriceMeta` or removing the date keys from
`priceSnapshot` (QA M7, previously green on the whole suite)
now turns red (mutations M3/M4 below).

## 4. Flipped locks (r14)

- Padded allowed-band price + changed dates: the to-bound
  extended the window at a 50% final gap — exactly the §1
  defect. Seller expectation flipped to exact snapshot
  revert + one `rest_post_save` rejection
  (`sale_date_effective_price_cut`); admin stands audit-only
  as before. Props-stand and guard audit assertions unchanged.
- Empty stored rows: no longer early-exit/no-scan; the
  validated scan is chunk-primed (`[250,250,250,250,1]` for
  1001 fake children) and empty validated rows stay empty.
  Empty price-prop early exit in `clearTypeClearProps`
  unchanged.

## 5. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (2 existing files, **no new production file**):
`Pricing/RestDispatchGuard.php` 1001 → 1222 lines (uncapped;
post-save review + heal queue landed here, PricingHooks split
seam — GW8/phase-3 split debt deepens, flagged),
`Pricing/PricingHooks.php` 2272 → 2270 (review extraction
offset the guard heal bindings).

Tests: new `tests/php/Phase2FixRound16ATest.php`
(6 tests, 158 assertions); r14 flips (+6 assertions net).

- Targeted r12–r16 A: **OK (28 tests, 1745 assertions)**;
  r14+r16 A **OK (11 tests, 489 assertions)**.
- Full PHPUnit: **OK (694 tests, 9331 assertions)** default
  and `--order-by=reverse`; random seeds 42/2024/555/99/
  2025/31337 same counts (1 pre-existing PHPUnit
  deprecation). Delta vs r15 E baseline 688/9167 is
  +6 tests / +164 assertions.
- Growth checker green: PricingHooks **+18/50** (2270, was
  +20), MetaCapGuard **+49/50** (3016, untouched), Panel
  **+29/50** (1819, untouched). No reset, no exemption.
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells; no new
  production file). `tests/php` 58 → 59 files.
- `php -l`: **149 files** (90 production + 59 tests/php) clean.
- Mutations (backup/restore, hash-verified identical
  `75dc5595…` guard / `9d044c06…` hooks / `c557dfa3…` repo,
  targeted r14+r16 A, baseline 11/489): M1 date-diff trigger
  disabled → red (3 failures); M2 date decision on null
  type-clear bounds → red (4); M3 exact date meta ignored in
  revert → red (1, the §3 lock); M4 snapshot date meta
  removed (QA M7) → red (1); M5 heal apply disabled → red
  (2); M6 empty-row early exit restored → red (4); M7 heal
  lookup sync disabled → red (2); M8 form heal queue not
  bound → red (2); M9 heal trusts Woo-written rows
  (non-empty drop) → red (1, children-change draft row).
  Restored green 11/489.

## 6. Residual risks / for E live

- E live must probe, seller+admin: padded dates-only
  future→past, expired→extend, null-clear and
  allowed-regular+dates (seller exact revert incl. dates +
  lookup onsale 0 + one rejection, admin stands audit-only);
  no-type and Tehran local-bound controls refuse pre-insert;
  draft-only grouped purge → publish child → routine parent
  form save (exact rows/lookup, zero audit) seller+admin,
  plus REST title-only routine heal and variable empty heal;
  empty validated stays empty; conversion poison resync
  unchanged.
- The heal child scan runs only on a queued grouped/variable
  save with empty pre-save rows (chunk-primed validated
  read); a legitimately childless/draft-only parent rescans
  its children on each routine save — bounded by the same
  250-chunk priming as the stale resync, never sliced.
- RestDispatchGuard at 1222 lines uncapped (architect debt
  deepened by displacement from capped PricingHooks, whose
  growth fell to +18); split/cap pricing before phase 3
  stands. MetaCapGuard headroom 1 unchanged.
- A heal queued by a save that then fails with no record
  hook is cleared by the next judged guard for that id; if a
  guardless record (quick/bulk shutdown) lands it first, it
  writes only exact validated rows for a final
  grouped/variable parent — truthful filter price, no purge,
  no audit — judged acceptable, unlike a stale purge.
