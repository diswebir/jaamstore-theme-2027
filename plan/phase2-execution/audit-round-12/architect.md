# Phase 2 audit round 12 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–11.
Read: audit-round-11/{synthesis,architect},
fix-round-11/{A,B,E-integration}. Verified by me: code reads
with file:line below; targeted PHPUnit `Phase2FixRound11*`
**17/17, 247 assertions OK** (portable PHP 8.4.23); growth
checker run by me, green; own probe for the type-purge
snapshot (below); core-ability enumeration checked against
the pinned WP install. Full suites (PHPUnit 662/7525,
Vitest 525), denominator 83/90, live probes a–h, checker
271 docs / allowlist 66 judged as E's reported evidence
(specific, falsifiable, zero-change hashes, casing parity
probed both spellings). No code edited, nothing
committed/pushed, `refrence/` untouched. Only this report.

## Score

**9.62/10 headline; 9.92/10 excluding owner-only
deductions.** Round 11: 9.60/9.90. Delta **+0.02 / +0.02**.
Non-owner deductions −0.08 (was −0.10), owner-only −0.30
(unchanged). Both r11 architect defects are genuinely
closed and GW14 is spent with live proof — that earns the
rise. It is small because the closure was again bought by
growing the uncapped classes, one of them with defensive
code for payload shapes core provably never emits (below).
Commit verdict: **YES — checkpoint incomplete only**.
GW11 stays priced-acceptable, not the blocker.

## Round-11 synthesis closure (verified in code)

1. **Abilities write surface — closed, right seam.**
   `RestDispatchGuard::guard` refuses every non-admin
   `woocommerce/*` ability run not in `ABILITIES_READONLY`
   (3 readonly) before WP's permission callback, audited
   403, unknown/future Woo writes closed by default
   (`RestDispatchGuard.php:82-95,128-144`); casing/dot
   variants refuse by the same `@i` match; HEAD/OPTIONS,
   readonly, admins untouched. Enumeration lock in tests.
   I checked the pinned WP core abilities
   (`core/content-query`, `core/settings-get`,
   `core/users-query`): all readonly, so namespace-scoped
   fail-closed is adequate today; a future third-party
   plugin ability writing products under its own namespace
   would pass this guard — speculative, noted, not scored.
   E live a1–a8 zero-change consistent with code.
2. **Route casing — closed.** Every inventoried dispatch
   regex is `@i` (RestDispatchGuard, RestSaleDates,
   WooRequestParse, MetaCapGuard all carry `#i` route
   patterns; A §2 list), captured families lowercased
   before key/reason use, audit route keeps supplied
   casing. E live b1–b3 casing parity vs lowercase.
3. **wc-analytics suffix — closed.** Crafted-batch and
   create-id matches are suffix-anchored
   (`RestDispatchGuard.php:158-159`,
   `RestSaleDates.php:251`), sibling bases unmatched,
   foreign-route over-refusal accepted and documented.
   E live c1.
4. **VariationBulkGuard reasonText — closed**
   (`VariationBulkGuard.php:319`). E live g1.
5. **Type-purge bound + admin purge — my r11 defect
   closed.** Queue stores a price-meta snapshot; every
   judged save binds first (`PricingHooks.php:1595,1995`
   bind-false on entry, `:1632,2035` bind result), apply
   consumes unconditionally and purges only on
   variable/grouped type + exact snapshot match
   (`RestDispatchGuard.php:286-375`); admin type-clears
   queue too. E live e1–e3 (leak batch: judged 950,000
   stands). Residue below.
6. **wc/v1 narrowed — my r11 defect closed.** Pattern
   covers collection/id/batch/nested variations only
   (`RestDispatchGuard.php:147-149`); categories/tags/
   attributes/terms/shipping/reviews seller-allowed,
   docblock enumeration now matches code. E live d1.
7. **get_params after gate — closed.** Route+method read
   first; params read only inside the POST batch branch
   (`RestDispatchGuard.php:158-164`), counting-fake
   regression in A's tests.
8. **B guidance + queue seam — closed functionally.**
   >100-conflict iterative wording both surfaces, queue
   bound re-pinned, duplicate SKU lookup closed; E live
   h1–h3 (125 conflicts, fix-shown → next 25 surface →
   seal) is exactly the executable loop ux-ui asked for.
   Cost of B's defensive half: below.
9. **GW14 spent — arithmetic honest.** Gate 1.05→0.55,
   load 7.80→7.30, GW11 0.10 open, denominator 83/90
   (no new production file), checker 271/allowlist 66.
   Ledger 28/33/1, remaining 6.75, G2 red unsigned.

## New proven defect (non-blocking, scored)

**Type-purge snapshot is all-or-nothing: a `_price` sync
during the type-clear save defeats the entire purge.**
`applyTypeClear` purges only if all three snapshotted
keys still match exactly (`RestDispatchGuard.php:355-357`).
A named this residue and E's REST shape (f1) did not
reproduce it, but the unit behaviour is proven by my
probe (real class, stub meta store, type=variable,
`_price` synced 900000→500000 between queue and apply):

```
after apply: {"_regular_price":"1000000","_sale_price":"900000",
 "_price":"500000","_sale_price_dates_from":"1",
 "_sale_price_dates_to":"2"}
```

Nothing purges — not even `_regular_price`/`_sale_price`/
sale dates, which no sync legitimately rewrites on a
variable parent. The classic-editor form path (convert to
variable + add priced variations in one save, Woo syncs
parent `_price`) is the plausible live shape; E did not
probe it. Severity low: variable parent is not purchasable
at the retained price, no cap bypass, stale meta only —
but it is the same data-integrity class the purge exists
to close, and per-key purge gated on the type check (A's
own named follow-up) is the correct shape. Not
checkpoint-blocking; price it into the next core touch
with a form-path live probe. I flag the tension with the
synthesis "no proven fixable defects" commit rule
explicitly: this is proven at unit level, pre-disclosed
by A, unreproduced live on REST shapes — if the panel
applies the rule literally, this alone defers the commit;
my architect judgement is it does not block a labelled
incomplete checkpoint.

## Proven non-blocking (scored)

- **Growth displacement, sixth round — worse.** Capped,
  run by me: PricingHooks 2299 (**+47**/50), MetaCapGuard
  3015 (+48/50), Panel 1819 (+29/50), baseline still
  self-editable, no reset. Uncapped absorbed everything:
  `RestDispatchGuard` 262→**437** (+175; cohesive dispatch
  guard, though it still also owns type-purge — name
  understates scope), `PriceEditor` 1770→**1967** (+197
  in one round, now the 3rd-largest production file,
  larger than capped Panel), BulkPriceBatch 1651.
  Cap covers 3 of the 5 largest files; the two classes
  owning price lifecycle rendering/queue remain unwatched.
  GW8 (1.10) gates phase 3. Before phase 3: cap or
  explicitly exempt PriceEditor/BulkPriceBatch/
  RestDispatchGuard, or the gate is theatre. Four rounds
  old now.
- **Dead defensive tolerance extended again.** B added
  alias consumption (`conflict_rows`/`shown_conflicts`/
  `conflict_lines`/`product_sku`/`regular_after`/nested
  aggregate maps — 9 grep sites in PriceEditor) for
  payload shapes core never emits: grep of the whole core
  plugin finds zero producers of those keys, and E §1
  confirms core supplies exactly `id/title/sku/new_*`.
  Part of PriceEditor's +197 is real guidance; the alias
  layer is speculative code that must be maintained and
  tested forever, added after r10/r11 both said delete,
  not extend. Delete it when PriceEditor is next touched;
  the contract is internal and live-verified.
- **GW11 open (priced 0.10) + apply chunk 1498/1500**
  (headroom 2): unchanged, honestly carried in gate
  0.55 / load 7.30. Blocking G2 pass / phase-2 complete,
  not a labelled incomplete checkpoint.

## Non-owner deductions (−0.08)

- God classes at record size (3015/2299/1967/1819/1651,
  capped +47/+48/+29 sixth round), uncapped +175/+197
  this round, cap covers 3 of 5 largest, baseline
  self-editable, dead alias layer extended (−0.06).
- Type-purge all-or-nothing snapshot, probe-proven,
  stale-meta only, form shape unprobed live (−0.01).
- GW11 open (priced) + apply chunk 2-byte headroom
  (−0.01).
- R11 purge-leak + wc/v1 over-refusal (−0.01) and part
  of the growth deduction removed — closed and verified;
  hence delta +0.02 despite displacement worsening.

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r11. **G2 still red,
unsigned, accepted value 0%** (ledger 28 built / 33
partial / 1 open T58, remaining 6.75pd + 0.55 gate):
extension of Reza's G1 "no meeting, no signatures" to
G2 session/signatures/announce-by-2026-12-24 unanswered.
T56 coupon-cap source undecided (deadline G2S-4). Plus
T58 timed merchant run, T24 real seller data, real
screen-reader pass, CI evidence only after a push (GW6
reserve), JS-P0-T42/T43 probes, T34/T35/T40/T61/T62
deferrals, retention/substitute-scan sign-offs, actuals
coefficient (0/62 recorded). No signatures, dates,
actuals or data faked in fix round 11. Excluded from the
excl-owner score; counted honestly in the headline.

## Commit verdict

**Commit phase 2 locally: YES — as a checkpoint only,
explicitly incomplete.** Headline 9.62 and excl-owner
9.92 clear 9.5 for this persona, GW14 is spent with live
evidence, GW11 is priced, both r11 architect defects are
closed, and the one new proven defect is stale-meta-only
with no purchasability or cap bypass. Checkpoint
message/label must state: G2 red unsigned pending Reza's
answer, accepted 0%, ledger 28/33/1, remaining 6.75+0.55
gate work incl. GW11 0.10 open, GW14 spent by E live
proof, T58 open, T56 undecided (deadline G2S-4), GW8
1.10 before phase-3 code, CI/SR/T24 evidence pending.
**Phase-2 complete / G2 pass: NO.** No push without
Reza's instruction.

Blockers for phase-2 complete (not for the checkpoint):
G2 pass or Reza's recorded decision, GW11 fix or
recorded acceptance, T58, T56, GW8 before phase-3 code;
per-key type-purge + form-path probe and PriceEditor
alias deletion priced into the next core/theme touch.
