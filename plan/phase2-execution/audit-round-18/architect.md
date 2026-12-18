# Phase 2 audit round 18 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 17.
Read: audit-round-17/{architect,synthesis}, fix-round-17/{A,C,
E-integration}. Verified by me: code reads (file:line below),
targeted PHPUnit `Phase2FixRound17ATest` **7/7, 218 assertions OK**
(portable PHP 8.4.23), growth checker run by me green, denominator
+ file-size recount by me, GW21 ledger row read. Full suites
(PHPUnit 701/9550 default/reverse/7 random seeds, Vitest 527/527,
coverage 94.13/79.29 ceiling of mirrored range), live 41/41 real
HTTP, checker judged as E's reported evidence (specific,
falsifiable, zero-change restore, harness-shape failures disclosed
and corrected). No code edited, nothing committed/pushed,
`refrence/` untouched. Only this report.

## Score

**9.68/10 headline; 9.98/10 excluding owner-only deductions.**
Round 17: 9.64/9.94. Delta **+0.04 / +0.04**. Non-owner −0.02
(was −0.06): the §2 sync-surface defect deduction (−0.03) is
fully returned — closed exactly at the prescribed seam and
live-proven on every named surface; cap displacement improves
−0.03 → −0.02 because the split is now priced (GW21) and the
price still fits the class at its new size (§3), partly offset
by PricingHooks headroom collapsing 32 → 7. Owner-only −0.30
unchanged. Verdict: **YES — local incomplete checkpoint only**
from this seat, if synthesis finds average >9.5 and zero proven
defects across all seats. **Phase-2 complete / G2 pass: NO,
always.** No push without Reza's instruction.

## 1. R17 closure from the architecture seat (verified)

1. **One queue, every named surface — the prescribed seam.**
   The r16 heal queue widened into the single grouped/variable
   sync queue (`$pendingSyncHeal`, `RestDispatchGuard.php:304`;
   docblock states the widening and the separation).
   `syncNeeded(id, postedType)` (`:384-397`): posted type
   normalizing to grouped/variable **or** persisted type already
   one — regardless of empty/stale/poisoned `_price` rows, and
   regardless of a posted type key. Explicit non-parent posted
   type fast-rejects with no taxonomy read (SEO guard, measured
   by term-read counter in A). `bindSyncQueue`
   (`PricingHooks.php:1677-1691`) binds with the same stale rule
   as `bindTypeClear` (entry bind-false in form/REST guards
   supersedes a stale entry; quick/bulk bind at guard entry).
   Bound: form routine no-price-surface (`:1602`) and priced
   branch even on price rejection (`:1641` — other fields save,
   rows re-prove); REST routine incl. no-type `grouped_products`
   and title-only (`:2046`) and priced branch when allowed
   (`:2081`; refused REST saves nothing, entry bind-false
   stands — asymmetry vs form/quick is correct, because there
   the rest of the save lands); quick-edit at guard entry
   (`:1840`, title/status, price-keys and price-refused alike);
   bulk-edit at guard entry (`:1894`, non-price, seller
   price-refused and admin price alike, each product binding
   its own queue/shutdown). Quick/bulk apply via a shutdown
   record (queues only, no history insert); form/REST apply in
   `recordSinglePrice` (`:1658-1661`) after `applyTypeClear`.
   Correctness no longer depends on surface or posted keys —
   the r17 defect's root condition is gone, not patched per
   surface.
2. **Validated apply, retained purge separate.** `applySyncHeal`
   (`RestDispatchGuard.php:444-458`) consumes the entry on every
   attempt, re-proves final type grouped/variable (padded REST
   fallback / rejected conversion drops with rows untouched),
   and writes only via the existing `applySyncedPrice`
   (`:870-896`): exact rows stand with no write, non-empty
   validated always resync exact, empty validated purges stored
   poison/stale and leaves empty empty with no lookup write and
   no invented price; lookup/transients follow only on change
   (`afterPriceRowsChanged`). Child validation unchanged
   (published `product` no-parent grouped / published
   `product_variation` of this parent variable, chunk-primed
   250, meta primed only for validated children — the r17
   meta-prime narrowing measured `[250,52]` post / `[2]` meta).
   Retained-meta purge stays on the type-clear queue alone;
   `applyTypeClear` (`:510-552`) consumes the sync entry in the
   same record moment (identical scan, no double scan; when its
   type gate drops, the sync apply would drop on its own
   final-type re-proof with the same final state). Zero audit
   on heal/resync, seller+admin parity — filter/REST price
   truth, not a price decision. E live 1–12: P1 no-type
   `grouped_products=[900k,950k,draft50k]` exact
   `["900000","950000"]` lookup 900000/950000 zero audit
   seller+admin; P4 variable stale title-only exact; grouped
   stale title-only exact; draft-purge → publish → quick-edit
   title heal exact; bulk non-price stale + bulk variable
   empty heal; bulk/quick price-refused heal with refusal as
   only audit; child reprice resync on form/REST/quick/bulk;
   empty-validated stays empty on quick/bulk/REST; simple
   routine queues nothing; padded dates-only / form heal /
   type-clear regressions unchanged. Both r17 shapes (quick/
   bulk never heal; no-type REST stale stands) are closed live.
3. **Ordering defect found and fixed in-seam — correct layer.**
   `RestSaleDates::queueExactRestore` captured `_price` as one
   string and `flushExactRestore` (999) would re-assert the
   captured first (stale/poison) row over the exact multi-row
   validated rows on a price-refused form/quick save.
   `queueExactRestore` (`RestSaleDates.php:355-388`) now leaves
   `_price` to the sync queue for grouped/variable parents
   (persisted term proof, product-object fallback;
   `price=null` sentinel, `:396-441` flush restores dates exact
   only); simple/variation capture unchanged. Shutdown order
   verified by reading: sync closure (default priority) before
   flush 999; on quick/bulk the flush also fires at the
   bulk/quick hook 999 before shutdown sync, but with the
   sentinel it cannot clobber rows either way, and sync never
   touches dates. E live 7 (quick-refused, dates exact, rows
   exact) and A mutation M10 red lock it. This was a real
   defect the unified queue would have exposed on every
   refused parent save; catching it inside the seam is exactly
   right.
4. **Growth + denominator — arithmetic honest.** Run by me:
   PricingHooks 2295 (**+43/50**, headroom **7**), MetaCapGuard
   3016 (**+49/50**, headroom 1, untouched), Panel 1819
   (**+29/50**), baseline 2252/2967/1790, no reset/exemption.
   Denominator recount by me **83/90** (src+inc+template-parts
   = 83, 7 named shells), no new production file. But see §3:
   RestDispatchGuard **1222 → 1260 (+38)**.

## 2. Hunt for NEW proven defects in the sync seam — none proven

- **Double-apply:** quick price-keys allowed and bulk admin
  register both the sync shutdown closure (guard entry) and a
  `recordSinglePrice` shutdown closure; FIFO at default
  priority, first consumes both queues, second is a queue
  no-op (history only). Form/REST apply once in the record
  hook. Combined type-clear+sync consumes the sync entry
  inside `applyTypeClear` — one scan, one write set, one
  lookup sync. Exact rows write nothing, so even a repeated
  apply could not duplicate rows. Not a defect.
- **Queue leak across requests/products:** static per-request
  map keyed by id; closures capture id by value; bulk binds
  per product at guard entry (seller price-refused bulk binds
  before the stripped-keys branch, so later products in the
  same request each bind their own queue — read at
  `PricingHooks.php:1891-1955`). A sync queued by a save that
  then fails is cleared by the next judged guard for that id
  (entry bind-false); a guardless record landing it writes
  only exact validated rows; quick/bulk shutdown always lands
  it post-save. Cross-request leak impossible (no persistence).
  Accepted stale rule, unchanged from r16/r17. Not a defect.
- **Conversion shapes:** simple→grouped/variable queues via
  posted type, type-clear purge (when retained meta exists)
  consumes sync and resyncs validated, otherwise sync applies
  alone; grouped↔variable likewise with final-type rows;
  grouped/variable→simple fast-rejects (posted simple, no
  read) and binds false — no resync owed, apply would drop on
  final-type re-proof; padded REST spellings Woo falls back
  from queue then drop at apply with rows untouched, while
  the post-save review still reverts exact (review runs before
  `recordSinglePrice` in `recordProductRest`, and a true
  parent's sync then resyncs exact over the reverted single
  `_price` meta — order correct); empty/null/non-scalar posted
  type falls back to persisted-type read, which is the P1/P4
  requirement. Conversion-away-refused form shape locked by A
  (flush leaves rows/dates exact). Not a defect.
- **Variation surfaces:** variation form/REST saves bind no
  parent sync. A variation price change goes through Woo's own
  variable sync (visible children only — the same validated
  set); a title-only variation save leaving stale parent rows
  is the child-save residual already accepted (child
  publish/reprice does not sync the parent by itself, Woo
  parity; the next routine parent save on any named surface
  now resyncs exact). Recorded as residual, not a new proven
  defect — it is outside the r17 prescribed parent-surface
  seam and unchanged by fix round 17.
- **Bulk multi-product:** per-id queue + per-id shutdown
  closure; a bulk request mixing grouped/variable/simple binds
  only the parents; admin bulk price change to a child plus
  its grouped parent in one request syncs the parent at
  shutdown from final child prices (better than interleaved);
  seller refused bulk strips price keys once and still binds
  every product. E live bulk seller+admin exact. Not a defect.
- **Disclosed residual, not blocking:** P1 PUT response body
  still carries the pre-sync object price `50000` while stored
  rows/lookup are exact and a subsequent GET returns `900000`
  (E §1, disclosed). Stored/filter/GET truth is exact; the
  immediate response object is stale. Same class as quick-edit
  row HTML before shutdown. Worth a phase-3-entry note
  (object-cache/prop refresh in the record hook), not a
  checkpoint blocker and not scored beyond §3.

## 3. Proven non-blocking debt (scored −0.02)

- **Cap displacement, now priced: RestDispatchGuard 1260 lines
  uncapped, +38 this round** (trajectory 493 → 617 → 850 →
  1001 → 1222 → 1260), 27 methods, 8th-largest production
  file, still bidirectionally coupled with PricingHooks
  (`saleDateDecision` callback vs 22 call sites). **GW21 0.75
  split pricing remains adequate at the new size:** priced by
  C at 1222 as three natural-seam extractions at 0.20 each
  (dispatch refusal / type-clear+sync / review+revert+lookup)
  + QA 0.10 + delivery/docs 0.05; +38 lines (+3%) widened the
  existing sync seam, added no method and no fourth seam, so
  the 0.20-per-seam unit still fits — the sync seam extraction
  now also carries `syncNeeded`/`bindSyncHeal`/`applySyncHeal`,
  which is the same seam, not new scope. Ledger row verified
  by me (GW21, 1260 lines, sibling of GW8, not inside GW8
  1.10). **GW8+GW21 = 1.85 entry program** (GW8 panel split
  1.0 + VIEW_CAPABILITIES mirror 0.10; GW21 0.75), out of
  gate/load by the stated convention, before phase-3 code,
  earliest phase-3 code commit + 2 working days and G2
  disposition whichever later (theme 1.10 bottleneck, core
  0.60 parallel) — arithmetic coherent. What keeps the
  deduction at −0.02 rather than zero: the class is still
  uncapped until GW21 lands, PricingHooks headroom is now 7
  (the +43 bought the seam honestly, but the next core fix
  touching PricingHooks or MetaCapGuard at headroom 1 cannot
  land without packing, displacement, or a baseline reset),
  and the cap still covers only 3 of the 10 largest production
  files (PriceEditor 1891 / BulkPriceBatch 1661 / Enqueue
  1510 / SvgUploadGate 1333 / SvgSanitizer 1244 remain
  uncapped and unpriced — phase-3 entry should at least name
  them).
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
17; GW20 0.65 spent by E live proof, gate back to 0.55, load
7.30.

## Commit verdict

**Local commit: YES, incomplete checkpoint only.** Headline
9.68 / excl-owner 9.98 clear 9.5 for this persona, the r17
sync-surface defect is closed exact live on form/REST/quick/
bulk seller+admin, the ordering defect was caught and fixed
in-seam, and my hunt found no new proven defect in the unified
queue (double-apply, leak, conversion, variation, bulk
multi-product all cleared above; P1 response-body stale price
and child-save residual disclosed, non-blocking). Synthesis
still applies the literal zero-proven-defect rule across all
seats. **Phase-2 complete / G2 pass: NO, always.** No push
without Reza's instruction.

When the commit is made, its message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work, load 7.30;
- GW20 spent by E live proof (unified grouped/variable sync
  queue on form/REST/quick/bulk: P1 no-type grouped_products
  draft price never stands, P4 variable stale title-only,
  grouped stale title-only, draft-purge → publish → quick-edit
  heal, bulk non-price/variable-empty heal, bulk/quick
  price-refused heal with refusal-only audit, child-reprice
  resync every surface, empty-validated stays empty, simple
  queues nothing, padded dates-only/form-heal/type-clear
  regressions unchanged; exact rows/lookup, zero audit on
  heal/resync, seller+admin, live 41/41 real HTTP; PHPUnit
  701/9550); GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 + GW21
  0.75 = 1.85 split before phase-3 code (PricingHooks +43/50
  headroom 7, MetaCapGuard +49/50 headroom 1, Panel +29/50;
  RestDispatchGuard 1260 lines uncapped, +38 this round, GW21
  split priced at current size);
- CI/SR/T24/actuals evidence pending (actuals 0/62); no push.
