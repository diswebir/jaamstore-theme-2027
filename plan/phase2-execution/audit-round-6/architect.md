# Phase 2 audit round 6 — SOFTWARE ARCHITECT (strict)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–5.
Read: audit-round-5/{synthesis,architect},
fix-round-5/{A,B,C,D,E-integration}, task-ledger, G2,
BUILD-STATE tail. Verified by me: `node
scripts/check-growth-cap.mjs` green (1788/2180/2875, delta
+0); targeted PHPUnit fix-r5 A/C/E **24/24, 214 assertions
OK** (portable PHP 8.4.23); Vitest fix-r5-E **5/5**; own
probe script (real BulkPriceBatch/InMemory store) for slice
bound, recovery bound and rollback bound; grep/size checks
of every r5 architect deduction. Live WP not activated by
me; E's 13-probe live matrix judged as reported evidence
(specific, falsifiable, backup/restore protocol).
No code edited, nothing committed/pushed, `refrence/`
untouched.

## Score

**9.54/10 headline; 9.84/10 excluding owner-only
deductions.** Round 5: 9.47/9.75 (avg 9.445). Delta
**+0.07 headline, +0.09 excl-owner**. Non-owner deductions
−0.16, owner-only −0.30 (itemized below). Fix round 5
closed the held-approve eviction, the font gate, the
coupon-strip edges and the main-path sync-apply bound, and
GW9 gives the growth cap a machine governor at last. What
keeps this from the high 9.8s: the governor ratified a
+950-line MetaCapGuard breach in its birth round, rollback
and stuck-recovery still run unbounded synchronously
(probe-proven), and the phase-6 split prices predate the
classes tripling. Headline clears 9.5 for this persona;
the owner ceiling (G2 unanswered) is unchanged in kind.

## Round-5 deduction closure (verified)

- **GW9 growth-cap gate — implemented, honest limits.**
  Baseline `scripts/growth-cap-baseline.json` =
  Panel **1788** / PricingHooks **2180** / MetaCapGuard
  **2875**, `maxNetGrowthLines=50`; checker fails >+50
  naming file/current/baseline/delta; `check:growth-cap`
  in package.json and as a step in the required CI job;
  Vitest locks the exact baseline values, the +151-fails /
  +150-passes negative case, and CI presence/order. I ran
  the checker and the test file: green. This is a real
  governor for the next breach — with three structural
  limits, stated plainly: (1) it ratified this round's
  growth instead of preventing it (deltas vs D's baseline
  +46/+284/**+950**; MetaCapGuard is 2875 lines/73
  functions, PricingHooks 2180/80, Panel 1788/49 — the
  classes the ADR was written to shrink are the largest
  they have ever been); (2) the baseline lives in the same
  tree it polices, so raising it is a two-file edit
  (baseline + exact-lock test) — visible in review, not
  machine-prevented, and the ADR's "exemption with reason/
  owner/deadline" has no checker behind it; (3) only the
  three named files are capped — the next tier
  (Enqueue 1510, SvgUploadGate 1333, SvgSanitizer 1244,
  BulkPriceBatch 1131) can grow silently, and +50/round
  forever is compliant by construction.
- **GW8 panel split — priced, correctly gated.** Ledger
  GW8 = 1.10 pd (PanelOnboarding+PanelSearch extract 1.0
  + VIEW_CAPABILITIES mirror test 0.10), owner template,
  condition of phase-3 entry alongside avg>9.5, internal
  commit, and G2 pass or Reza's named decision; G2 item 20
  and BUILD-STATE say the same; earliest phase-3 code is
  2 working days after commit, not commit day. The seams
  are real (onboarding ≈220 lines, search ≈143) and 1.0 pd
  is credible for a mechanical extract with existing DOM
  tests — but it leaves Panel ≈1425 lines, still a god
  class, and the mirror test still does not exist until
  GW8 runs. Worse: the phase-6 split prices are stale.
  MetaCapGuard 1.0 pd was priced at 1106 lines; it is now
  2875. PricingHooks 1.5 pd was priced at 1544; now 2180.
  Those two numbers must be re-priced before anyone plans
  phase 6 on them.
- **Held conflict retry — closed.** `syncParentHeld` now
  settles a parent row only on `applied`; conflict /
  writer-error / invalid leave it `held` in the queue.
  `approveHeldRow` labels honestly (`held_conflict` /
  `held_writer_error` / `held_row_invalid`, `retryable:
  true`, `errors[]` in the result), E added the two
  missing Persian branches in PriceEditor, and A's test
  asserts the parent-row outcome and queue total after
  conflict, retry-approve success, and reject after writer
  error — the exact assertions r5 found missing. E
  live-probed conflict → row queued → retry applied.
  My targeted run includes it: green.
- **Catalog sync — closed.** `05-security-threat-model.md`
  §7 now carries `price_batch_chunk` (intent once at first
  claim, completion only at seal), `order_note_deleted`,
  `order_meta_changed`, `order_meta_rejected`; all four
  are in `AuditLog::EVENTS` (closed list) with production
  callers grep-verified, and the phase-2 panel doc points
  at the governing catalog instead of keeping a second
  one. E's live-found order-meta falsification (wrong
  `post_id` read + `order_meta_changed` audited for an add
  Woo then refused) was fixed at the contract with a
  regression — good catch, correctly not papered over.
- **Chunked apply architecture — main path sound.**
  Single-source constants (`APPLY_CHUNK_ROWS=25`,
  `APPLY_CHUNK_EST_SECONDS=10`, `MAX_APPLY_ROWS=1000` as
  correctness bound only); B's wait text derives from the
  same constants, so UI == mechanism. Lease/idempotency
  preserved: atomic preview→applying claim, CAS re-claim
  on `claimed_at` with strictly-increasing timestamp (the
  same-second MySQL 0-changed-rows trap is handled and
  commented), token consumed only at seal and extended
  per slice, intent once, `price_batch_chunk` after the
  CAS so the loser writes no audit row, completion audit
  fail-closed. Prefetch normalizes the list-shaped
  `rowsByIds` by `row['id']` (live-caught bug, fixture
  locked to the real shape), duplicates fall back to
  sequential reads. No-JS path executes one slice and
  renders a continue form. Live: 50 rows/2 slices,
  200/8, prefetch halved sync-50 queries 3417→1668.
  My probe confirms slice 1 of 200 writes exactly 25.
- **T56 residual pricing — honest, correctly not faked.**
  `CouponCapGuard::MAX_PERCENT = 30.0` is still hardcoded
  (grep-verified, three use sites) against Reza's recorded
  decision that limits are read from WooCommerce coupons.
  E's refusal to invent a mechanism is right: Woo has no
  global seller-percent setting, reading the ceiling from
  the seller's own coupon is circular, and deriving it
  from the largest admin coupon lets a 90% campaign
  silently raise the seller ceiling. Ledger T56 stays
  partial at 0.25 pd with the decomposition named
  (0.05 owner source decision + 0.10 implementation +
  0.05 tests + 0.05 live evidence) and the three owner
  options stated. This is a priced residual with an owner
  question attached, not a silent hardcode — but until
  Reza names the source, shipped code contradicts a
  recorded owner decision, and I count that below.
- **Font gate / coupon strip — closed.** `check:font` is
  in the required CI job with hash-pinned tools;
  unicode-range is parsed from fonts.css (single source);
  derive verifies upstream sha before touching anything,
  derives to temp, gate-checks, then atomic `os.replace`.
  Coupon echo: exact-set-only strip, subset/superset/
  duplicate/changed-discount get an honest 403, strip
  record bound to the request object and cleared on
  `rest_post_dispatch`, batch echo unit-tested.

## New / remaining defects probed

- **Rollback and stuck-recovery are still unbounded
  synchronous paths (probe-proven).** C's claim "no
  request is larger than one slice / the unsafe sync path
  no longer exists" is true only for `handle_apply`.
  `recoverStuck()` calls `executeApply(..., null)` — no
  chunk limit — and loops over **all** stuck batches; it
  runs hourly, on twicedaily maintenance, and on panel /
  price-editor admin loads (5-minute transient throttle).
  `rollback()` likewise walks every applied item in one
  request, with per-row `currentRow` (no prefetch). My
  probe, 200-row batch: slice 1 wrote 25; after lease
  expiry one `recoverStuck()` call wrote the remaining
  **175**; one `rollback()` call wrote **200**. At the
  measured rate a 1000-row recovery or rollback is a
  ~200–400 s request — on an admin page load in the
  recovery case. The chunking architecture exists; these
  two callers were not brought under it. Fix: pass
  `APPLY_CHUNK_ROWS` (or a recovery-specific bound) into
  recovery slices and re-arm instead of finishing inline,
  chunk rollback the same way (its resume/idempotency
  shape already supports it), and add a writes-per-call
  assertion to the C test file. This is the one proven
  defect I would micro-fix before calling the apply
  architecture done; it does not block a checkpoint
  commit, because the merchant-facing apply path is
  bounded and recovery only fires on already-stuck
  batches.
- **Merge sloppiness in the seal return.** `executeApply`'s
  success array carries `'errors' => $errors` twice
  (BulkPriceBatch.php, seal return). Harmless in PHP,
  second wins, values identical — but it is the fingerprint
  of A/C parallel edits merged without a read-through, in
  the most safety-critical function in the phase.
- **R5 residuals still open, unchanged:** held-queue view
  exception still swallowed to an empty queue
  (PriceEditor.php:121-124 — a store failure reads as
  "nothing held"); migration-dismiss still ignores the
  `update_user_meta` result and can audit a dismissal that
  never persisted (Panel.php:1575-1578); draft read-back
  still loose `==` (PricingHooks.php:562); settings search
  index still ships sensitive fields' key/label/description
  to any panel viewer behind a client-side `hidden` flag
  (Panel.php:567-585; values are not shipped). None grew;
  none was claimed fixed. They are cheap and keep
  surviving rounds because no partition owns them.
- **Panel graph headroom 124 bytes** under the cap−1500
  ratchet (16,808/16,932, test-locked). B spent 1,017 of
  the 1,141 r5 headroom in one round. The ratchet held —
  that is the system working — but the next panel feature
  must split or trim, and GW8's extract is the natural
  place to buy headroom back.

## Non-owner deductions (−0.16)

- D1 residual: god classes at record size, growth gate
  ratified +950 instead of preventing it, baseline
  self-editable, next tier uncapped, phase-6 split prices
  stale (MetaCapGuard 1.0 pd @1106 → now 2875), mirror
  test still owed inside GW8 (−0.07).
- Chunked-apply residual: rollback + recoverStuck
  unbounded synchronous, probe-proven 175/200 writes per
  call; C's "no unsafe sync path" claim overstates
  (−0.03).
- R5 silent-surface residuals: held-view swallow,
  migration-dismiss unchecked write, loose-`==` draft
  read-back, search-index sensitive metadata (−0.03).
- Docs residual: ADR-027 amendment still carries the
  intermediate D baseline beside the final one; bare-name
  subfield descriptions (−0.01).
- Panel graph headroom 124 B; next feature splits or
  trims (−0.01).
- Duplicate `errors` key in seal return — merge
  read-through gap in the critical path (−0.01).

## Owner-only deductions (−0.30, was −0.28)

Nothing owner-side closed since r5, and one item was
added, so I count it honestly rather than holding the r5
number: **the G2 question is still unanswered.** Reza's
"no meeting, no signatures" decision was for G1; whether
it extends to the G2 session, signatures and
announce-by-2026-12-24 has not been answered, extension
must not be assumed, and until Reza rules, G2 stays red,
unsigned, accepted value 0%, deadlines standing. Plus:
T58 timed merchant run (the one open task), T24 real
seller data, real screen-reader pass, CI evidence (PHP
coverage + e2e/axe on the CI path exist only after a
push; first-red reserve GW6), JS-P0-T42/T43 probes,
T34/T35/T40/T61/T62 deferral decisions, retention/
substitute-scan sign-offs, actuals coefficient — and now
the T56 coupon-cap source decision (admin coupon
template / Woo settings option / remove cap with risk
acceptance), without which shipped code contradicts
Reza's own recorded decision. No signatures, dates,
actuals or data were faked anywhere in fix round 5;
that honesty is why this stays an owner deduction and
not a larger non-owner one.

## Commit verdict

**Commit as a checkpoint: YES, if the 8-persona average
clears 9.5. Commit as phase-2 complete / G2 pass: NO.**
Excl-owner 9.84 and headline 9.54 both clear the bar for
this persona; the architecture is past checkpoint quality
with its debts priced and gated rather than hidden.
Conditions:

1. Commit message/label states incomplete: G2 red
   unsigned pending Reza's answer, T58 open, T56 source
   undecided, CI/SR/T24 evidence pending, accepted 0%.
2. Micro-fix with or immediately after the commit round:
   bound `recoverStuck` and `rollback` to slice-sized
   writes per call with a writes-per-call test; delete
   the duplicate `errors` key. Cheap, proven, and it
   makes C's claim true.
3. Before phase 3 builds on the panel seam: GW8 as
   priced (extract + mirror test), and re-price the
   phase-6 PricingHooks/MetaCapGuard splits at current
   sizes in the same ledger pass.
4. Growth gate hardening when GW8 runs: cap the next
   tier (Enqueue/SvgUploadGate/BulkPriceBatch) or record
   why not; baseline raises above +50 require the ADR
   exemption text to exist — checkable by grep in the
   same Vitest file.

To reach max efficiency from here, in order: (1) bound
recovery/rollback; (2) GW8 extract + mirror test +
split re-pricing; (3) clear the four silent-surface
residuals in one small partition so they stop surviving
rounds; (4) T56 implementation the moment Reza names the
source. The owner ceiling remains until Reza rules on
G2 and T58/T24 data lands.
