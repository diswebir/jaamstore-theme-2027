# Phase 2 audit round 20 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase-2 tree incl. fix round 19.
Read: audit-round-19/{architect,synthesis}, fix-round-19/{A,C,
E-integration}. Verified by me: code reads (file:line below),
targeted PHPUnit `Phase2FixRound19ATest` **8/8, 314 assertions OK**
(portable PHP 8.4.23), growth checker run by me green, denominator
+ file-size/method recount by me, GW21/GW23 ledger mirrors read.
Full suites (PHPUnit 718/10102 default/reverse/seeds incl.
42424242, Vitest 527/527, coverage 94.09–94.13/79.25–79.29), live
probes 70/70 seller+admin, checker judged as E's reported evidence
(specific, falsifiable, harness-shape failures and the one live
defect E found+fixed disclosed, restore verified). No code edited,
nothing committed/pushed, `refrence/` untouched. Only this report.

## Score

**9.67/10 headline; 9.97/10 excluding owner-only deductions.**
Round 19: 9.65/9.95. Delta **+0.02 / +0.02**. Non-owner −0.03
(was −0.05): the r19 queue-consume defect (−0.03) is closed at
exactly the prescribed seam (§1), returning its deduction; cap
displacement deepens −0.02 → −0.03 (RestDispatchGuard +387 lines
in one round, §3), honestly repriced in GW21 but not controlled.
Child trash/restore and seller force-delete were WP-seat
deductions, never deducted here (r19 architect called child-save
staleness an accepted residual), so closing them returns nothing
in this seat — they are verified closed anyway (§1). Owner-only
−0.30 unchanged. Verdict: **YES — local incomplete checkpoint
only**, if synthesis average >9.5 and zero proven defects across
all seats. **Phase-2 complete / G2 pass: NO, always.** No push
without Reza's instruction.

## 1. R19 closure from the architecture seat (verified)

1. **Queue rebind — right seam, obligation not entry.**
   `queueShutdownSync` (`RestDispatchGuard.php:720-738`) is now
   the single shutdown-11 registration seam (dedupe registry
   unchanged, one closure per parent per request); the closure
   calls `applyShutdownSync` (`:773-783`), which **re-binds the
   sync entry before apply** unless a type-clear purge was pending
   (the purge resyncs exact itself, one child scan). A later
   same-request parent save consuming the entry in its record
   hook, a type-clear consuming it, or a refused priced guard
   stale-clearing it can no longer neuter the resync after Woo's
   deferred raw sync at shutdown 10; `applySyncHeal` (`:1014`)
   still re-proves the final persisted type, so converted-to-
   simple/deleted parents drop with rows untouched, nothing
   resurrects. Quick/bulk `bindSyncQueue`
   (`PricingHooks.php:1686`) now registers through the same seam
   at explicit 11 (was default 10, after Woo only by registration
   order, same consume leak); quick/bulk/variation-bulk record
   closures also 10 → 11 (`PricingHooks.php:1884,1928`,
   `VariationBulkGuard.php:188`) — every guard shutdown
   sync/record is now strictly after Woo 10, before flush 999.
   Conversion variant closed too: `queueShutdownSyncOnConversion`
   (`:754-765`, called `PricingHooks.php:1688`) registers the
   resync when grouped/variable is posted over a different
   persisted type, so variable→grouped after a variation save
   re-proves exact at 11; same-type saves pay no extra scan.
   E live 1–3,7: bulk variation+parent one request, products/
   batch refused/routine parent, conversion seller+admin exact,
   zero rejection audit. Generic `/batch/v1` Woo subrequests are
   400 `rest_batch_not_allowed` (route opt-in absent) — the r19
   generic-batch shape is not HTTP-reachable; the consume itself
   is unit-locked (tests 1–2, mutation M1 re-bind removed red).
   Honest disclosure, accepted.
2. **Child trash/restore/delete + status transition — one funnel,
   correct layer.** `queueParentSyncOnChildEvent` (`:812`) on
   `wp_trash_post` + `before_delete_post`,
   `queueParentSyncOnUntrash` (`:839`) on `untrashed_post`, wired
   in `registerVariationParentSync` (`:658-677`) — every surface
   (REST delete bypassing the WC object, WP list/bulk trash, cron
   empty-trash, admin batch delete) funnels through these post
   events, so no per-surface patching. `parentsListingChild`
   (`:916-984`): one bounded reverse query over meta_key-indexed
   `_children`, serialized int+string spellings, `LIMIT 250`,
   every candidate verified in PHP (persisted list really contains
   the child, final type grouped/variable, not self, not trashed)
   — LIKE false positives and crafted `_children` on simple queue
   nothing. Parent trash queues no own sync; child event while
   parent trashed is skipped and parent restore queues its own
   sync, so the pair composes. E's live-found fourth shape is
   fixed in the same seam, not a new one:
   `queueParentSyncOnStatusTransition` (`:866-881`) on
   `transition_post_status` queues the same reverse sync (+ own
   sync for a restored grouped/variable parent) on a publish-ness
   change with no trash/untrash event — REST restore
   `PUT {status:publish}`, publish→draft/private unpublish,
   draft→publish republish; trash entry excluded (already queued),
   creation transitions never queue, publish→publish early-returns
   before any query. E live 4–5 seller+admin exact each step.
   Residual disclosed: >250 candidate `_children` rows could leave
   parents beyond the bound stale until next routine save; legit
   bundle counts are far below. Accepted, priced nowhere — watch
   item for the GW21 split, not a defect at real scale.
3. **Force refusal — dispatch layer, audited, trash preserved.**
   `guard` section 4 (`:173-230`): single
   `DELETE /(products|coupons)/{id}` (variations nested) with
   truthy force, and `POST …/batch` with a non-empty processed
   delete list, refused for every non-admin; suffix-anchored +
   case-insensitive so wc/v2, wc/v3, wc-analytics land here;
   wc/v1 + abilities already refused above. `forceFlag` (`:251`)
   mirrors `rest_sanitize_boolean` parity (`'false'`/`'0'` pass —
   `?force=false` is trashing); `batchDeleteCount` (`:267`) counts
   only items Woo would process (`delete:[0]`/empty pass). Existing
   refusal shape: 403, Persian trash-pointing message, rate-limited
   audit with reason/route/product_id/delete_count. Admin passes at
   guard entry. This sits correctly above MetaCapGuard's
   role-scoped `pre_delete_post` backstop (clean audited 403 vs
   Woo 500) and covers non-admins the backstop does not. E live 6:
   seller force/batch/variations/analytics refused, nothing
   deleted/created, trash+restore preserved, admin unaffected.
4. **Growth/denominator arithmetic honest.** Checker run by me
   green: PricingHooks 2299 (**+47/50**, headroom 3), MetaCapGuard
   3016 (**+49/50**, headroom 1), Panel 1819 (**+29/50**, headroom
   21), baseline 2252/2967/1790, no reset/exemption. Denominator
   recount by me **83/90** (src+inc+template-parts = 83 of 90
   production PHP, 7 named shells), no new production file.
   RestDispatchGuard **1830 lines uncapped** — see §3.

## 2. Hunt for new proven defects — none proven

- **Double-apply / double-query:** dedupe registry still one
  closure per parent; re-bind + apply is idempotent (exact rows
  write nothing); type-clear-pending path applies once. One
  inefficiency, not a defect: untrash fires both `untrashed_post`
  and `transition_post_status` (trash→publish), so the reverse
  `_children` query runs twice for one restore (registration
  deduped, query not). Bounded, admin/seller-restore frequency;
  fold into GW21 split cleanup.
- **Queue leak:** statics per-request, closure captures id by
  value and self-clears before apply; a sync queued by a failed
  save is either re-proved exact at 11 or dropped by final-type
  re-proof; cross-request leak impossible. Parent deleted after
  child event in one batch: type re-proof drops, no resurrection.
- **Status-transition edges:** trash→draft restore queues nothing
  (publish-ness unchanged; child excluded either way, parent rows
  already exact-excluding it; a grouped parent restored to draft
  re-proves on its later draft→publish transition). Direct
  `wp_update_post` to `trash` bypassing `wp_trash_post` would skip
  the queue — no seller/admin UI or REST surface does this (all
  funnel through `wp_trash_post`/WC object); trusted-code residual,
  same class as CSV import, not new. Scheduled/future/private are
  non-publish, matching the validated set.
- **Force edges:** force as array/object refuses (`(bool)` true,
  fail-closed); nested variation delete inside a products/batch
  update item is not a Woo-processed delete shape (variations
  batch covered); orders/customers force-delete is outside the
  r19 defect and the product/coupon matrix — not proven seller-
  reachable here, WP/security seats own that call.
- **Conversion/delete composition:** grouped→simple after child
  event drops at re-proof, judged price stands; grandparent
  listing a trashed parent resyncs; variable parent + variation
  trash/restore queues nothing (Woo validated sync owns it);
  stale `_children` after grouped→variable still resyncs exact.
  Test isolation (seed 42424242) and QA witnesses closed per A/E,
  mutations red and restored hash-identical.

## 3. Proven non-blocking debt (scored −0.03, was −0.02)

- **Cap displacement deepens again: RestDispatchGuard 1830 lines
  uncapped, +387 this round** (trajectory 493 → 617 → 850 → 1001
  → 1222 → 1260 → 1443 → 1830), now the **4th-largest** production
  file, still bidirectionally coupled with PricingHooks (headroom
  3; MetaCapGuard 1). The growth landed here precisely because the
  capped neighbours have no room: the cap routes growth into the
  uncapped class. That is displacement, not control — but this
  round it was at least priced, not absorbed (below).
- **GW21 repriced 0.75 → 0.95: adequate at 1830, arithmetic
  coherent.** R19 condition was explicit — reprice if it grows
  materially before the split — and E honoured it instead of
  silently absorbing +27% lines: four seam extractions × core
  0.20 (dispatch refusal / type-clear+sync / review+revert+lookup
  / child-event+shutdown queue) + QA 0.10 + delivery/docs 0.05 =
  **0.95**; proportional check 0.75 × 1830/1443 = 0.95. Entry
  program **GW8 1.10 + GW21 0.95 = 2.05** person-days, out of
  gate/load, before phase-3 code, earliest phase-3 code commit +
  2 working days and G2 disposition whichever later (theme 1.10
  bottleneck, core 0.80, QA 0.10, delivery 0.05; per-owner 1.6 in
  2 days at 80% focus — fits). Condition stands, stronger: any
  further material RestDispatchGuard growth before the split
  reprices GW21 again; the split should also cap the class and
  name the other uncapped large files (PriceEditor 1891 /
  BulkPriceBatch 1661 / Enqueue 1510 — cap still covers only 3 of
  the 7 largest production files).
- **Method-count mirror off by one (doc nit for C):** mirrors say
  RestDispatchGuard 1830 lines / **41 methods**; my named-function
  recount is **42**. One-line correction owed in the mirrors/commit
  message; seam-based GW21 price unaffected. Not a code defect.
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
19; GW23 0.70 spent by E live proof, gate back to 0.55, load 7.30.

## Commit verdict

**Local commit: YES, incomplete checkpoint only** — headline 9.67 /
excl-owner 9.97 clear 9.5 for this persona, all three r19 defects
(queue-consume rebind, grouped child trash/restore/delete +
status-transition resync, seller force/batch delete refusal) are
closed exact live seller+admin, and my hunt found no new proven
defect; synthesis applies the literal zero-proven-defect rule
across all seats and the >9.5 average. **Phase-2 complete / G2
pass: NO, always.** No push without Reza's instruction.

When the commit is made, its message must state exactly:
- incomplete checkpoint, phase 2 NOT complete, G2 red unsigned
  pending Reza's decision, accepted value 0%;
- ledger 28 built / 33 partial / 1 open (T58), remaining 6.75pd
  + 0.55 gate work, load 7.30;
- GW22 spent by E live proof (REST/batch/wc-analytics grouped
  create sync, variation-under-grouped shutdown-11 resync,
  response-body price exact) and GW23 spent likewise (shutdown-11
  queue rebind incl. quick/bulk priority 11 and conversion
  variant, grouped child trash/restore/unpublish/republish/
  force/batch-delete parent resync incl. REST status-transition
  restore, seller force/batch/analytics delete refusal with
  trash/restore preserved and admin unaffected; exact
  rows/lookup/response, zero rejection audit on heal/resync,
  refusal-only audit, seller+admin, live 70/70; PHPUnit
  718/10102); GW11 0.10 open;
- T58 open, T56 undecided (deadline G2S-4), GW8 1.10 + GW21
  0.95 = 2.05 split before phase-3 code (PricingHooks +47/50
  headroom 3, MetaCapGuard +49/50 headroom 1, Panel +29/50;
  RestDispatchGuard 1830 lines / 41 methods per mirrors — 42 by
  recount, correct the mirror — uncapped, +387 in fix r19, GW21
  repriced 0.75 → 0.95 and adequate at current size, reprice if
  it grows materially before the split);
- CI/SR/T24/actuals evidence pending (actuals 0/62); no push.
