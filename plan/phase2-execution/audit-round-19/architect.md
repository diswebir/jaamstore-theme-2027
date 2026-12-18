# Phase 2 audit round 19 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 18.
Read: audit-round-18/{architect,synthesis}, fix-round-18/{A,C,
E-integration}. Verified by me: code reads (file:line below, incl.
pinned Woo in wordpress-test for deferred-sync semantics), targeted
PHPUnit `Phase2FixRound18ATest` **9/9, 238 assertions OK** (portable
PHP 8.4.23), growth checker run by me green, denominator + file-size
recount by me, GW21 ledger row read. Full suites (PHPUnit 710/9788
default/reverse/7 random seeds, Vitest 527/527, coverage floor
94.09/79.25 of mirrored range), live probes 1–11 seller+admin,
checker judged as E's reported evidence (specific, falsifiable,
harness-shape failures disclosed and re-probed, restore verified).
No code edited, nothing committed/pushed, `refrence/` untouched.
Only this report.

## Score

**9.65/10 headline; 9.95/10 excluding owner-only deductions.**
Round 18: 9.68/9.98. Delta **−0.03 / −0.03**. Non-owner −0.05
(was −0.02): cap displacement stays −0.02 (GW21 still adequate at
1443, §3, offset by PricingHooks headroom 7 → 3), plus −0.03 for
the new proven queue-consume defect in §2 — narrower than the r18
shapes (needs two saves in one request) but the same poison class,
seller+admin, zero audit. The three r18 defects are closed exactly
at the prescribed seam (§1); from this seat they were never deducted
(r18 architect voted YES), so closing them returns nothing here.
Owner-only −0.30 unchanged. Verdict: **NO — no commit yet**;
micro-fix r19 for §2 + confirmation audit, then local incomplete
checkpoint only if average >9.5 and zero proven defects across all
seats. **Phase-2 complete / G2 pass: NO, always.** No push without
Reza's instruction.

## 1. R18 closure from the architecture seat (verified)

1. **Create sync seam — right layer.** `bindRestCreateSync`
   (`RestDispatchGuard.php:448-465`) binds the unified queue for the
   final id inside `recordProductRest` (`PricingHooks.php:2214`),
   immediately before `recordSinglePrice` applies it — after the
   post-save review, so a review revert is re-proved exact too.
   The bind no longer depends on which guard branch ran (routine/
   priced, id-0 bind was the root condition), so single create,
   batch-create items and wc-analytics create inherit by
   construction, not per-surface patching. Canonical object type
   fast-rejects simple/external/variation with no taxonomy read;
   unknown type falls back to persisted-type `syncNeeded`;
   `applySyncHeal` still re-proves the persisted term, so a type
   Woo fell back from drops with rows untouched. Empty-validated
   purges/stays empty, zero audit, seller+admin. E live 1–4:
   create/batch/analytics/priced/`meta_data[_children]` exact
   rows/lookup/response 900000, empty-validated empty + response
   `''`, variable/form/simple create unchanged.
2. **Variation-under-grouped shutdown 11 — right ordering, one
   hole (§2).** `queueGroupedParentSync` (`:560-588`) on
   `woocommerce_after_product_object_save` + `...OnDelete`
   (`:599-607`) on `woocommerce_pre_delete_product` (check returned
   untouched, aborted delete queues nothing), wired at
   `PricingHooks.php:72`. Pinned Woo verified by me:
   `maybe_defer_product_sync` queues the parent on every child
   save/delete (`abstract-wc-product.php:1721-1726`), deferred raw
   sync runs shutdown priority 10 (`class-wc-post-data.php:43,114`),
   grouped `sync()` raw-writes min/max over all `_children` with no
   status check (`class-wc-product-grouped-data-store-cpt.php:72-109`).
   Priority 11 is strictly after that and before the exact-restore
   flush 999. One registration per parent per request
   (`pendingParentSyncShutdown`, `:513`), closure clears its own
   entry; child's own type unchecked (simple reparented under
   grouped queues the same resync — correct, Woo defers for any
   `parent_id`); variable parent queues nothing (Woo variable sync
   is validated-parity, one cached term read is the whole cost);
   parentless catalogue fast-rejects on the prop. E live 5–7:
   variation create/update/delete under grouped exact after
   shutdown seller+admin (seller REST update/delete 403 fail-closed
   disclosed, form-ajax path exact), variable control exact.
3. **Response refresh — minimal, correct seam.**
   `refreshRestPrice` (`:487-504`) runs after `recordSinglePrice`
   (`PricingHooks.php:2216`) on the same object Woo prepares the
   response from, refreshing only the grouped/variable price prop
   from final stored rows (first row = validated min,
   empty-validated `''`). No `rest_prepare` filter taxing every
   read, no save follows so the prop change is response-only,
   simple/variation untouched. Covers create/update/batch/
   analytics by construction. E live 8–9: PUT/batch/analytics
   response price 900000 (not 50000), P4 variable title-only 900000,
   empty-validated `''`, stored/lookup/GET exact, zero audit.
   The r18 disclosed residual is closed, not reclassified.
4. **QA witnesses + growth arithmetic honest.** Four green
   mutations now have distinct assertions (tests 6–8, mutations
   M4–M7 red, plus M1/M2/M2b/M3/M8/M9/M10 red, restored
   hash-identical). Growth run by me: PricingHooks 2299
   (**+47/50**, headroom **3**), MetaCapGuard 3016 (**+49/50**,
   headroom 1, untouched), Panel 1819 (**+29/50**), baseline
   2252/2967/1790, no reset/exemption. Denominator recount by me
   **83/90** (src+inc+template-parts = 83, 7 named shells), no new
   production file. But RestDispatchGuard **1260 → 1443 (+183)** —
   see §3.

## 2. NEW proven defect — shutdown-11 registration outlives its queue entry

**Queue-consume leak (inverse leak): a grouped-parent record apply
in the same request consumes the sync entry the shutdown-11 closure
depends on, so Woo's deferred raw sync at shutdown 10 re-poisons
exact rows and nothing re-proves after it.**

Sequence, each step read in code:

1. Variation (or any `parent_id` child) save/delete under a grouped
   parent listing a draft/private 50k child beside published
   900k/950k: Woo defers the parent raw sync to shutdown 10;
   `queueGroupedParentSync` binds `pendingSyncHeal[parent]=true`
   and registers the priority-11 closure (`:572-588`). The closure
   body is only `applySyncHeal($parentId)` — and `applySyncHeal`
   (`:627-642`) **no-ops when the entry is absent**.
2. Later in the **same request**, a routine/priced form or REST save
   of the grouped parent (e.g. title-only PUT): guard binds sync,
   `recordSinglePrice` (`PricingHooks.php:1659-1662`) applies
   type-clear + sync in-request and **consumes the entry**
   (`applySyncHeal` unsets it; `applyTypeClear` `:693-` also unsets
   it). Rows/lookup exact at that moment, response price exact.
3. Shutdown 10: Woo `do_deferred_product_sync` raw-syncs the parent
   over all `_children` incl. the draft/private child → rows
   `["50000","950000"]`, lookup min 50000, zero audit.
4. Shutdown 11: closure fires, entry already consumed → no-op.
   Poison stands until the next routine parent save.

Reachable shapes (one HTTP request, seller+admin): generic
`/wc/v3/batch` [POST variation under grouped, PUT grouped parent]
(seller variation create is live-proven, E probe 5; parent PUT is
routine); `products/batch` create-variation item + update-parent
item (pinned `batch_items` processes create before update,
`class-wc-rest-controller.php:209-`); admin [PUT variation, PUT
parent]. Variant: variable→grouped conversion save after the
variation save (type-clear consumes the entry, same shutdown
outcome). Not covered by r18 tests (three variation saves → one
entry is locked; no parent-save-between shape) and not probed live
(E probes 5–6 end the request after the variation surface).

Fix prescription (same seam, small): the shutdown-11 closure must
not depend on an entry an in-request record apply can consume —
re-bind before apply (`bindSyncHeal($parentId, true)` inside the
closure; `applySyncHeal`'s final-type re-proof still drops
converted-away/deleted parents with rows untouched), or keep a
separate parent-sync set consumed only at priority 11. Regression:
variation save → parent routine save → shutdown 10 raw → 11 exact,
seller+admin, plus conversion variant; live batch shape. Note
quick/bulk are safe by ordering (their shutdown closures register
during the request, after Woo's init-registered priority-10
callback, so they apply after the raw sync) — only the in-request
form/REST record apply consumes early.

## 3. Hunt for other new proven defects — none proven

- **Double-apply:** create bind + record apply once; guard id-0
  bind queued nothing; batch-create per-id entries; refresh is
  read-only prop write. Variation saves ×N → one registration, one
  child scan. Exact rows write nothing. Not a defect.
- **Queue leak (forward):** statics per-request, closures capture id
  by value, `pendingParentSyncShutdown` self-clears; a queued sync
  from a failed save is cleared by the next judged guard bind-false
  (except the §2 registration, which is the defect); cross-request
  leak impossible. Parent deleted after variation delete in one
  batch: `applySyncHeal` type re-proof drops (type null), no
  resurrection. Aborted delete by a later-priority filter after our
  priority-10 queue: harmless exact resync, zero audit.
- **Conversion shapes:** grouped→simple after variation save:
  bind-false clears entry, shutdown-11 no-ops, Woo deferred sync on
  a simple product has no `sync()` to raw-write — judged price
  stands. Grouped↔variable, padded spellings, conversion-away
  refused: unchanged from r18, re-proved at apply. Only the
  variable→grouped-after-variation-save variant joins §2.
- **Delete/trash/restore:** variation trash via object
  `delete(false)` fires `pre_delete` → queues → 11 exact;
  variation restore (`untrashed_post`, no object save, no Woo
  deferred sync) leaves parent rows exact-excluding-variation
  (variations are never validated grouped children) — no poison.
  Grouped simple-child trash/restore/reprice: `parent_id` 0, no
  Woo sync, rows stale until next parent save — the accepted
  child-save residual, unchanged. Parent trash/restore: rows stand
  exact. Reparenting a child away from grouped: validated set
  already excluded it, rows unchanged. Not defects.
- **Duplicate/import:** duplicate copies exact rows + `_children`
  as draft; every publish surface (form/REST/quick/bulk) binds
  sync. CSV import grouped create/update raw-syncs with no record
  hook — the accepted admin-only trusted-actor residual from r18
  wp-woo §4, unchanged by fix r18, not new. Import variation +
  parent update in one request does not consume the entry (no
  record hook), so shutdown 11 still resyncs exact.
- **Response refresh edges:** refused priced REST save never
  reaches the insert hook (error response, nothing to refresh);
  conversion-away object type is simple → untouched; padded type
  stays simple → judged price stands; priced variable create
  lookup 0.0000/0.0000 with empty rows disclosed by E (Woo lookup
  shape, no invented price). Not defects.

## 4. Proven non-blocking debt (scored −0.02, as r18)

- **Cap displacement deepens: RestDispatchGuard 1443 lines
  uncapped, +183 this round** (trajectory 493 → 617 → 850 → 1001 →
  1222 → 1260 → 1443), **32 methods** (+5 this round; GW21 ledger
  row still says 27 — stale count, doc nit for C), 7th-largest
  production file, still bidirectionally coupled with PricingHooks.
  The +183 landed here precisely because PricingHooks headroom was
  7 and is now **3** (MetaCapGuard 1): the cap is routing growth
  into the uncapped class, which is displacement, not control.
- **GW21 0.75 adequacy at 1443: adequate, no slack.** Priced at
  1222 as three seam extractions at core 0.20 each (dispatch
  refusal / type-clear+sync / review+revert+lookup) + QA 0.10 +
  delivery/docs 0.05. Since pricing: +221 lines (+18%), +5 methods
  — but all five (create-bind, response-refresh, variation-parent
  register/queue/delete) belong to the existing type-clear+sync
  seam, no fourth seam appeared, and the §2 fix is a few lines in
  the same closure. The 0.20-per-seam unit still fits; QA 0.10 must
  now witness 710 tests + the batch-sequence live shape, which is
  the tightest slice. **GW8+GW21 = 1.85 entry program** (GW8 panel
  split 1.0 + VIEW_CAPABILITIES mirror 0.10; GW21 0.75), out of
  gate/load, before phase-3 code, earliest phase-3 code commit +
  2 working days and G2 disposition whichever later (theme 1.10
  bottleneck, core 0.60 parallel) — arithmetic coherent. Condition:
  if another fix round grows RestDispatchGuard materially before
  the split, GW21 must be repriced, not silently absorbed. Cap
  still covers only 3 of the 7 largest production files
  (PriceEditor 1891 / BulkPriceBatch 1661 / Enqueue 1510 remain
  uncapped and unpriced — phase-3 entry should at least name them).
- **GW11 open (0.10) + apply chunk 1498/1500** (headroom 2):
  unchanged, honestly in gate 0.55 / load 7.30. Blocks G2 pass /
  phase-2 complete, not a labelled checkpoint.

## Owner-only deductions (−0.30, unchanged, separate)

Not code defects, excluded from excl-owner score, counted in
headline: **G2 red, unsigned, accepted 0%** (ledger 28/33/1,
remaining 6.75 + 0.55 gate, load 7.30); T58 timed merchant run
open; T56 coupon-cap source undecided (deadline G2S-4); GW11
acceptance or fix; GW8+GW21 before phase 3; CI evidence only
after a push (unrun, GW6 reserve); T24 real seller data, real
screen-reader pass, JS-P0-T42/T43, T34/T35/T40/T61/T62
deferrals, actuals 0/62. Nothing owner-side faked in fix round
18; GW22 0.70 spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: NO, not yet.** Headline 9.65 / excl-owner 9.95
clear 9.5 for this persona and all three r18 defects (create sync,
variation-under-grouped shutdown 11, response-body refresh) are
closed exact live seller+admin — but §2 is a new proven defect in
the same seam (shutdown-11 closure depends on a queue entry an
in-request parent record apply consumes; batch variation+parent
shape re-poisons rows/lookup at shutdown 10 with zero audit).
Micro-fix r19 (re-bind in the shutdown-11 closure or separate
parent-sync set + regression + live batch shape, GW23-priced by C)
and confirmation audit r20 first; synthesis applies the literal
zero-proven-defect rule across all seats. **Phase-2 complete / G2
pass: NO, always.** No push without Reza's instruction.

When the commit is eventually made, its message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work, load 7.30;
- GW22 spent by E live proof (REST/batch/wc-analytics grouped
  create sync incl. priced and `meta_data[_children]` shapes,
  empty-validated stays empty, variation-under-grouped shutdown-11
  resync after Woo deferred raw sync, PUT/batch/analytics
  response-body price exact, QA witness assertions; exact
  rows/lookup/response, zero audit on heal/resync, seller+admin,
  live probes 1–11; PHPUnit 710/9788) and GW23 spent likewise
  (shutdown-11 queue-consume fix, batch variation+parent shape);
  GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 + GW21
  0.75 = 1.85 split before phase-3 code (PricingHooks +47/50
  headroom 3, MetaCapGuard +49/50 headroom 1, Panel +29/50;
  RestDispatchGuard 1443 lines uncapped, +183 in fix r18, GW21
  split priced and adequate at current size, reprice if it grows
  materially before the split);
- CI/SR/T24/actuals evidence pending (actuals 0/62); no push.
