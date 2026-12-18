# Phase 2 audit round 7 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–6.
Read: audit-round-6/{synthesis,architect},
fix-round-6/{A,B,C,E-integration}. Verified by me:
`node scripts/check-growth-cap.mjs` green (1790/2203/2921,
delta +0); PHPUnit fix-r6 A+E **22/22, 379 assertions OK**
(portable PHP 8.4.23); own probe script (real
BulkPriceBatch/InMemory store) for all-conflict rollback
termination and recovery examined-row budget; literal
cross-check of the §2.1 surface table against installed
WooCommerce 11.3.2 `WC_AJAX::add_ajax_events()`; grep/size
checks of every r6 architect deduction. Live WP not
activated by me; E's 8-group live matrix judged as reported
evidence (specific, falsifiable, hash-verified rejections,
backup/restore protocol, probe-shape errors disclosed).
No code edited, nothing committed/pushed, `refrence/`
untouched. Only this report written.

## Score

**9.55/10 headline; 9.85/10 excluding owner-only
deductions.** Round 6: 9.54/9.84 (avg 9.556). Delta
**+0.01 headline, +0.01 excl-owner**. Non-owner deductions
−0.15, owner-only −0.30 (itemized below). Fix round 6
closed the headline r6 defect (unbounded rollback/recovery
writes), the duplicate `errors` key, the stale split
prices and the panel-graph squeeze, and the chunk lease is
now genuinely exactly-one with an absolute token deadline.
It also introduced/left two proven defects in the same
machinery (below), which is why the delta is only +0.01
despite a strong round, and why my commit verdict is NO
under the synthesis rule (avg >9.5 **and** no proven
fixable defects).

## Round-6 deduction closure (verified)

- **Rollback/recovery bounded writes — closed for writes.**
  `rollback()` defaults `chunkLimit=25`, marks restored
  `rolled_back` / conflict `rollback_conflict` so slices
  resume without starvation, stays `rolling_back` idle
  (`claimed_at<0`) between slices, audits
  `price_batch_chunk phase=rollback`; A's test asserts
  200 rows / 8 calls / ≤25 writes / no duplicate writes,
  E live-probed 25→50→60 with the new Persian continue
  form rendered in the real panel (E's coordination fix —
  the core supported continuation, the panel did not; good
  catch). `recoverStuck()` carries a 25-write budget across
  batches and `PricingHooks::recoverStuckBatches` re-arms a
  60 s single cron event on incomplete outcomes; E
  live-probed a stuck 30-row batch writing exactly 25
  inline on panel load. C's r5 claim "no unsafe sync path"
  is now true for writes on apply, rollback and recovery.
  Two residuals in this machinery are proven below.
- **Chunk lease exactly-one + token expiry — closed.**
  Lease marker sign-encoded without DDL (`>0` running,
  `<0` idle since `-claimed_at`, null never/sealed);
  `sliceRunning()` + CAS on `claimed_at` in both stores
  (wpdb conditional UPDATE, in-memory exact match) means a
  concurrent continuation gets `claim_lost` and writes
  zero — A's re-entrant probe and E's two-session live
  probe (one 200 done-50, one 409, exactly 50 products
  changed) agree. Token deadline is absolute: set once at
  first claim `max(preview expiry, claim+900)`, never
  extended per slice; 30-day continuation is
  `token_expired` with zero writes and recovery drains in
  slices. Legacy positive `claimed_at` rows read as
  running until lease expiry — migration-safe. Duplicate
  `errors` key in the seal return is gone; `writes` is in
  every result shape I checked.
- **Growth baseline deltas — honest, inside cap, still
  ratifying.** Baseline moved at integration only, deltas
  recorded in the baseline note and E report: Panel
  1788→**1790** (+2), PricingHooks 2180→**2203** (+23),
  MetaCapGuard 2875→**2921** (+46), all ≤+50, checker
  green at +0 against the new baseline, exact-lock test
  updated. A's logic correctly landed in four new files
  (VariationBulkGuard 396, DownloadAccessGuard 299,
  SaleDateClock 119, OrderIdentityGuard 112) instead of
  the god classes — that is the gate working as designed.
  But MetaCapGuard consumed 46/50 of its allowance in the
  gate's second round and is the largest it has ever been;
  +50/round forever remains compliant, the baseline remains
  self-editable in-tree (visible, not prevented), and the
  next tier is still uncapped (Enqueue 1510, SvgUploadGate
  1333, BulkPriceBatch 1258, SvgSanitizer 1244).
- **Split re-pricing — closed.** C revalidated against
  current sizes: GW8 panel seam 1.0 confirmed (~347
  mechanical lines, 0.50 capacity margin absorbs 50%
  overrun), PricingHooks split 1.5→**2.0**, MetaCapGuard
  1.0→**1.75**, recorded in ADR-027 amendment, ledger GW8
  row and G2 item 20 with old numbers declared losing
  text. Phase-6 entry must now close on 3.75, not 2.5.
  GW8 (1.10 incl. mirror test) remains a phase-3 entry
  condition, correctly not spent.
- **Surface enumeration — substantively closed.** Threat
  model §2.1 enumerates seller surfaces from Woo 11.3.2
  source (WC_AJAX events, REST wc/v1–v4 families,
  bulk/quick edit, order actions) with guard + audit
  columns; cap-blocked surfaces recorded as cap-blocked,
  not omitted. My literal cross-check of all 75 AJAX event
  names: every money/access surface is present; 13 names
  appear only in shorthand (`apply/remove_coupon`,
  `add_order_item/fee/shipping/tax`,
  `json_search_products(_and_variations)`,
  `shipping_zone_add/remove_method`, …) and `add_to_cart`
  is covered only via the customer-surface row's
  `add/remove_from_cart` shorthand, so A's "every AJAX
  name is in the table" is true in substance, false
  literally. Order actions `send_order_details` /
  `send_order_details_admin` (seller-triggerable customer
  email, operational, no money) are not named — only
  `regenerate_download_permissions` is. The two money
  surfaces the enumeration found (top-level wc/v3+v4
  refunds, download grant/revoke) were closed same-round
  with live zero-change evidence. This is the right
  mechanism; it needs literal names to stay grep-auditable
  on Woo upgrades.
- **Panel graph headroom — recovered.** 16,459 gzip,
  headroom **473** (was 124) under the 16,932 ratchet,
  after B trimmed comments rather than splitting; session
  total 26,392 vs C's new fixed cap 27,282 (a new chunk no
  longer auto-raises the ceiling — correct). Picker/tools/
  apply headroom 16–47 B is thin and named. Chunk URL
  versioning remains a named GW8 residual, honestly
  deferred with mechanism stated.

## New / remaining defects probed (proven)

1. **All-conflict chunked rollback never terminates
   (probe-proven).** 60 applied rows, all diverged:
   slice 1–2 `ok, complete=false` (25 conflicts each),
   slice 3 `all_conflicts, complete=true` — but because
   the batch was *resuming*, it stays `rolling_back` with
   an expired lease and items reset to `applied`. Slice 4
   re-examines the same rows as a fresh incomplete slice;
   recovery does the same. The batch cycles forever:
   never seals `rolled_back`, never returns to `applied`,
   the merchant's continue form loops, and every
   hourly/admin-load recovery re-audits
   `price_batch_recovered` for a batch that cannot
   progress. The single-slice all-conflict path correctly
   returns to `applied` (retryable); the multi-slice path
   — the exact shape fix round 6 created — has no terminal
   state. Fix: on final all-conflict, return to `applied`
   regardless of resuming (items already reset), or seal
   a named terminal status; add a >25-row all-conflict
   termination test.
2. **Recovery budget bounds writes, not examined work
   (probe-proven).** `recoverStuck()` decrements its
   25-row budget by `writes` only. Four stuck batches of
   conflict rows: one call examined **96 rows** (96
   `currentRow` reads), wrote 0, budget untouched. With
   `stuckBatches` LIMIT 50, one panel-load recovery can
   examine up to ~1,250 rows (plus loading 50 batches'
   full item lists) — bounded writes, unbounded reads,
   contradicting A's "total budget 25 rows per call".
   Related: if the budget is exhausted exactly by a
   *completing* batch, remaining stuck batches produce no
   incomplete outcome, so `recoverStuckBatches` does not
   re-arm the 60 s cron and they wait for the hourly/
   throttled path. Fix: decrement by rows examined
   (slice size), and re-arm when outcomes hit the budget
   or stuck batches remain.
3. **R6 silent-surface residuals still open, unchanged:**
   held-queue view exception swallowed to an empty queue
   (PriceEditor.php catch → `$heldRows=[]`; a store
   failure reads as "nothing held"); migration-dismiss
   still ignores the `update_user_meta` result
   (Panel.php:1577-1578) and can audit a dismissal that
   never persisted; draft read-back still loose `==`
   (PricingHooks.php:576); settings search index still
   ships sensitive fields' key/label/description to any
   panel viewer behind a client-side `hidden` flag
   (Panel.php search-index block; values not shipped).
   None grew; none was claimed fixed; they keep surviving
   rounds because no partition owns them.
4. **Docs residuals:** README §7 session row still carries
   C's mid-round measurement (26,761 / initial 17,508)
   superseded by B's trim and E's final 26,392 / 16,459 —
   the governing budget table now disagrees with the
   integration report; §2.1 shorthand names and unnamed
   order-email actions (above).

## Non-owner deductions (−0.15)

- God classes at record size (2921/2203/1790), growth
  gate ratified +46/+23/+2 instead of preventing,
  baseline self-editable, next tier uncapped, mirror test
  still owed inside GW8 (−0.05; was −0.07, re-pricing and
  new-file discipline credited).
- All-conflict chunked rollback non-terminating,
  probe-proven (−0.03).
- Recovery examined-row budget leak + missing re-arm on
  exact-budget completion, probe-proven (−0.02).
- Silent-surface residuals: held-view swallow,
  migration-dismiss unchecked write, loose-`==` draft
  read-back, search-index sensitive metadata (−0.03).
- Docs: §2.1 shorthand/unnamed order actions, README §7
  stale session measurement (−0.01).
- Thin JS chunk headroom 16–47 B; next feature trims or
  splits (−0.01).

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r6. **G2 still red,
unsigned, accepted value 0%**: Reza's "no meeting, no
signatures" was for G1; extension to the G2 session,
signatures and announce-by-2026-12-24 is unanswered and
must not be assumed. T56 coupon-cap source still
undecided (now with G2S-4 deadline and the three options
in ledger/G2, and B's rejection message names the interim
30% cap — honest, but `MAX_PERCENT=30.0` hardcoded still
contradicts Reza's recorded decision until he names the
source). Plus T58 timed merchant run (split now named:
0.25 prep by G2S-2 + 0.75 last day), T24 real seller
data, real screen-reader pass, CI evidence only after a
push (first-red reserve GW6), JS-P0-T42/T43 probes,
T34/T35/T40/T61/T62 deferrals, retention/substitute-scan
sign-offs, actuals coefficient (62/62 unrecorded). No
signatures, dates, actuals or data faked in fix round 6.

## Commit verdict

**Commit: NO — not yet, under the synthesis rule.**
Headline 9.55 and excl-owner 9.85 clear 9.5 for this
persona, but two proven, fixable defects remain in the
batch machinery (items 1–2 above), and the r6 synthesis
condition was avg >9.5 **and** no proven defects before
the local commit. Both fixes are small and local to
`BulkPriceBatch`/`PricingHooks`:

1. Terminal state for multi-slice all-conflict rollback
   (return to `applied` or seal named status) + >25-row
   all-conflict termination test.
2. Recovery budget decremented by rows examined, re-arm
   when budget/stuck remainder exists + conflict-heavy
   writes-and-reads-per-call test.
3. Same micro-round, cheap: literal AJAX/order-action
   names in §2.1, README §7 session measurement sync, and
   finally assign the four silent-surface residuals to a
   named partition so they stop surviving rounds.

After that micro-fix and a confirmation pass, commit as a
**checkpoint only** — message/label stating incomplete:
G2 red unsigned pending Reza's answer, T58 open, T56
source undecided (deadline G2S-4), CI/SR/T24 evidence
pending, accepted 0%. **Phase-2 complete / G2 pass: NO.**
Before phase 3: GW8 extract + mirror test + chunk URL
versioning as priced; growth-gate hardening (cap next
tier or record why not; baseline raises >+50 require the
ADR exemption text, grep-checkable). No push without
Reza's instruction.
