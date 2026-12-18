# Phase 2 audit round 21 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 20.
Read: audit-round-20/{architect,synthesis}, fix-round-20/{A,C,
E-integration}. Verified by me: code reads (file:line below),
pinned Woo/WP source parity check, targeted PHPUnit
`Phase2FixRound20ATest` **6/6, 497 assertions OK** (portable PHP
8.4.23), growth checker run by me green, denominator + file-size/
method recount by me, GW21/ledger mirrors read. Full suites
(PHPUnit 724/10599 default/reverse/seeds incl. 42424242, Vitest
527/527, coverage 94.09–94.13/79.25–79.29), live probes 120/120
seller+admin, checker judged as E's reported evidence (specific,
falsifiable, first-pass 88/120 harness-shape failure disclosed
with exact cause, restore verified). No code edited, nothing
committed/pushed, `refrence/` untouched. Only this report.

## Score

**9.66/10 headline; 9.96/10 excluding owner-only deductions.**
Round 20: 9.67/9.97. Delta **−0.01 / −0.01**. Non-owner −0.04
(was −0.03), all of it cap displacement (§3): RestDispatchGuard
grew another +124 lines uncapped to 1954 and is now the
3rd-largest production file; GW21 was honestly repriced
0.95 → 1.00, which prices the debt but does not control it, and
the entry program's real cost rose 2.05 → 2.10. The r20 proven
defect (non-canonical `_children`, WP seat), the batch-message
wording (merchant/UX −0.01) and the 41→42 method-count mirror
(PM doc) were never deducted in this seat, so closing them
returns nothing here — verified closed anyway (§1). Owner-only
−0.30 unchanged. Verdict: **YES — local incomplete checkpoint
only**, if synthesis average >9.5 and zero proven defects across
all seats. **Phase-2 complete / G2 pass: NO, always.** No push
without Reza's instruction.

## 1. R20 closure from the architecture seat (verified)

1. **Canonical children — both halves, right seams.**
   Normalize-at-plant: `normalizePersistedChildren`
   (`RestDispatchGuard.php:1591-1611`) is called first inside
   `applySyncedPrice` (`:1474-1496`), the one seam every
   unified-sync apply funnels through (record/shutdown-11/
   quick/bulk/child-event/variation-under-grouped via
   `applySyncHeal` `:1046`, conversion via `applyTypeClear`
   `:1120`), gated on final type grouped/variable — simple/
   unknown types never touched, missing row never created,
   canonical row not rewritten, zero audit. `canonicalChildren`
   (`:1517-1539`) is exact Woo parity, checked by me against
   pinned source: `set_children` is
   `array_filter(wp_parse_id_list((array) $children))`
   (grouped `:226-228`); `wp_parse_id_list` =
   `array_unique(array_map('absint', wp_parse_list(…)))` and
   `wp_parse_list` filters non-scalars — so scalar/float/
   leading-zero/padded/signed spellings absint to the displayed
   id, nested/zero drop, dedupe keeps first occurrence, order
   and keys preserved, a scalar is a one-child list never
   comma-split. No divergence for the rewrite to introduce:
   it persists exactly what Woo displays. `groupedChildIds`
   (`:1549-1563`) returns canonical ids of an existing row
   (empty row → `[]`, not object fallback), null only when no
   row exists, so the row proof reads displayed truth even if
   a write were refused. `update_post_meta` without prev_value
   overwrites every `_children` row for the key, so a crafted
   second row canonicalizes too; no `updated_postmeta`
   listener in core/theme/Woo re-enters on the rewrite
   (checked). Membership is never judged — draft/dead/self
   ids stand, only spelling canonicalizes; the rewrite alone
   is not a price-row change, so exact rows/lookup stand
   without a lookup rewrite.
2. **Reverse broaden — patterns nominate, verification is
   truth.** `parentsListingChild` (`:935-1015`): 10 LIKE
   patterns over meta_key-indexed `_children` (canonical
   `i:{id};`, negative int, numeric strings ending/starting
   with the id, float `d:{id};`/`d:{id}.%` ±, scalar
   meta_value starting/ending with the id), literal runs
   `esc_like`-escaped, only `%` is LIKE syntax, non-trashed
   product join, `LIMIT 250` unchanged. Every candidate is
   verified canonically (`in_array(childId, groupedChildIds,
   true)` + final type grouped/variable + not self + not
   trashed), so index-key, nested, longer-id (`49010`,
   `'14901'`), non-numeric-prefix, simple-parent and
   self-listing false positives queue nothing. This covers
   legacy/raw-planted rows where no sync ever applied; after
   the first resync the row is canonical and pattern 1
   suffices. Defence in depth in the correct order: plant-time
   normalization is the fix, broadened reverse is the legacy
   net — neither alone would have closed every shape.
   E live 1–4,7: scalar/float/leading-zero/padded create+
   update canonical persisted seller+admin, child trash/
   restore/draft/republish/force-delete exact, legacy
   DB-planted scalar/float/leading-zero reverse resync with
   row canonical afterwards, zero rejection audit.
3. **Batch message.** Seller batch-delete refusal
   (`:200-221`) now states no item of the batch (create,
   update, delete) was done, in Persian, same 403/audit shape;
   single force-delete message unchanged, no whole-batch claim
   where it would be false. E live 5–6: create+delete batch
   refused whole, nothing created/deleted, one audit; admin
   batch and admin force-delete unaffected/exact.
4. **Doc mirror + arithmetic honest.** Method count 42
   corrected in current mirrors at r20 size; current mirrors
   now read **1954 lines / 44 methods** (recount by me: 1954,
   44 named methods), GW21 1.00, entry 2.10, PHPUnit 724/10599
   (ledger/G2/BUILD-STATE each carry the current figures;
   historical bullets keep 1830/42). Growth checker run by me
   green: PricingHooks 2299 (**+47/50**, headroom 3),
   MetaCapGuard 3016 (**+49/50**, headroom 1), Panel 1819
   (**+29/50**, headroom 21), baseline 2252/2967/1790, no
   reset/exemption. Denominator recount by me **83/90**
   (src+inc+template-parts = 83 of 90 production PHP, 7 named
   shells), no new production file.

## 2. Hunt for new proven defects — none proven

- **Normalization side effects:** rewrite fires only on a
  proven grouped/variable final type inside an apply that
  already re-proves rows; converted-to-simple parents drop
  before it (type gate), unknown-type type-clear returns
  canonical ids for the row proof without writing (witness-
  locked). Variable parent's stale `_children` canonicalizes
  but stays inert (children derive from post_parent; reverse
  verification still requires the canonical list to contain
  the child, same as before). Non-sequential keys persist
  serialized as-is; reverse pattern `i:{id};` still matches
  and Woo display order is unchanged. Empty canonical writes
  `a:0:{}`-shape, no invented membership.
- **Exotic-spelling residual (disclosed, accepted):** combined
  spellings (`" 4301.5"`, `"04301.0"`, `[true]` for child 1)
  are closed by normalization on every create/update sync
  surface; only a pre-existing row in such a spelling planted
  through a raw surface with no sync (admin wc/v1/abilities/
  CSV — standing admin-raw residual) can miss a later child
  event until a routine parent save. Same trust class as
  before, narrower than r20. Not seller-reachable as a plant
  surface.
- **LIMIT 250 crowding:** broader patterns nominate more
  false positives into the unchanged bound (e.g. `"14901"`
  strings, scalar values ending with the id), and verification
  drops them only after nomination. But the crowding attack
  already existed with canonical listings — a seller planting
  >250 parents listing the child crowds the bound either way —
  so broadening widens the false-positive pool without
  creating a new class. Legit bundle counts are far below.
  Accepted, priced nowhere; the GW21 split should revisit
  ordering/pagination if grouped counts ever grow.
- **Query cost:** 10 leading-`%` LIKEs over `_children` rows
  per child trash/restore/delete/status event, and untrash
  still runs the reverse query twice (`untrashed_post` +
  `transition_post_status`, r20 note, registration deduped,
  query not). Bounded by grouped-parent count, seller/admin
  event frequency, not storefront. Inefficiency, not defect;
  fold the dedupe into GW21.
- **Composition:** child event → parent resync → normalize
  write cannot resurrect a deleted/converted parent (final-
  type re-proof precedes apply); two parents listing one
  child both queue (dedupe is per parent); grandparent/
  conversion shapes unchanged from r20 verification. Test
  stub array-preserve fix is test-only and behaviour-neutral
  for the full-suite winner. Mutations M1–M12 red, restored
  hash-identical per A.

## 3. Proven non-blocking debt (scored −0.04, was −0.03)

- **Cap displacement deepens a third round: RestDispatchGuard
  1954 lines / 44 methods uncapped, +124 this round**
  (trajectory 493 → 617 → 850 → 1001 → 1222 → 1260 → 1443 →
  1830 → 1954), now the **3rd-largest** production file
  (MetaCapGuard 3016, PricingHooks 2299, then this, ahead of
  PriceEditor 1891), still bidirectionally coupled with
  PricingHooks (headroom 3; MetaCapGuard 1). The fix landed
  here precisely because the capped neighbours have no room:
  the cap still routes growth into the uncapped class, and
  the cap still covers only 3 of the 7 largest production
  files (PriceEditor 1891 / BulkPriceBatch 1661 / Enqueue
  1510 also uncapped). Growth rate slowed (+387 → +124) and
  both new methods sit inside the existing children-sync
  seam — still four natural seams, no fifth — which is why
  this deepens by only −0.01, not more.
- **GW21 repriced 0.95 → 1.00: adequate at 1954, arithmetic
  coherent, condition honoured again.** R20 condition was
  explicit — reprice on further material growth — and E
  honoured it instead of absorbing +6.8% lines: proportional
  0.95 × 1954/1830 = 1.014, rounded to the 0.05 grain =
  core 0.85 + QA 0.10 + delivery/docs 0.05 = **1.00**; entry
  program **GW8 1.10 + GW21 1.00 = 2.10** person-days, out of
  gate/load, before phase-3 code, earliest phase-3 code
  commit + 2 working days and G2 disposition whichever later
  (theme 1.10 bottleneck, core 0.85, QA 0.10, delivery 0.05;
  per-owner 1.6 in 2 days at 80% focus — fits). Condition
  stands, stronger each round it is used: repricing is not a
  substitute for the split, and a fourth material growth
  before the split reprices GW21 again. The split must cap
  the class and name the other uncapped large files.
- **GW11 open (0.10) + apply chunk 1498/1500** (headroom 2):
  unchanged, honestly in gate 0.55 / load 7.30. Blocks G2
  pass / phase-2 complete, not a labelled checkpoint.

## Owner-only deductions (−0.30, unchanged, separate)

Not code defects, excluded from excl-owner score, counted in
headline: **G2 red, unsigned, accepted 0%** (ledger 28/33/1,
remaining 6.75 + 0.55 gate, load 7.30); T58 timed merchant run
open; T56 coupon-cap source undecided (deadline G2S-4); GW11
acceptance or fix; GW8+GW21 before phase 3; CI evidence only
after a push (unrun, GW6 reserve); T24 real seller data, real
screen-reader pass, JS-P0-T42/T43, T34/T35/T40/T61/T62
deferrals, actuals 0/62. Nothing owner-side faked in fix round
20; GW24 0.50 spent by E live proof, gate back to 0.55,
load 7.30.

## Commit verdict

**Local commit: YES, incomplete checkpoint only** — headline
9.66 / excl-owner 9.96 clear 9.5 for this persona, the r20
proven defect (non-canonical `_children` scalar/float/
leading-zero/padded plant → later child event stale parent)
is closed by both halves (plant-time canonical normalization
at the unified-sync seam + broadened reverse query with
canonical verification) exact live seller+admin, the batch-
delete message states the whole batch was not processed, and
my hunt found no new proven defect; synthesis applies the
literal zero-proven-defect rule across all seats and the >9.5
average. **Phase-2 complete / G2 pass: NO, always.** No push
without Reza's instruction.

When the commit is made, its message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining
  6.75pd + 0.55 gate work, load 7.30;
- GW24 spent by E live proof (non-canonical `_children`
  scalar/float/leading-zero/padded create+update canonical
  persisted, child trash/restore/delete/status parent exact,
  legacy DB-planted reverse resync with row canonical
  afterwards, seller batch create+delete whole-batch Persian
  refusal with nothing processed; exact rows/lookup/response,
  zero rejection audit on heal/resync, refusal-only audit,
  seller+admin, live 120/120; PHPUnit 724/10599); GW11 0.10
  open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 + GW21
  1.00 = 2.10 split before phase-3 code (PricingHooks +47/50
  headroom 3, MetaCapGuard +49/50 headroom 1, Panel +29/50;
  RestDispatchGuard 1954 lines / 44 methods uncapped, +124 in
  fix r20, GW21 repriced 0.95 → 1.00 and adequate at current
  size, reprice if it grows materially before the split);
- CI/SR/T24/actuals evidence pending (actuals 0/62); no push.
