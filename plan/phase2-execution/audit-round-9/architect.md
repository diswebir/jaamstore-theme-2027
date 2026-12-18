# Phase 2 audit round 9 — SOFTWARE ARCHITECT (strict, confirmation)

Base: HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–8.
Read: audit-round-8/{synthesis,architect}, fix-round-8/{A,B,
E-integration}, task-ledger/G2 GW rows.
Verified by me: code reads with file:line below; own probe
(real `BulkPriceBatch` + `InMemoryPriceBatchStore`, portable
PHP 8.4.23) for blocked-state lifecycle; targeted PHPUnit
fix-r8 A+B **74/74, 472 assertions OK**;
`node scripts/check-growth-cap.mjs` green (+46/+48/+29 vs
1790/2252/2967). Full suites (598/6772 seeds, Vitest 520/520),
live crafted probes, checker 240 judged as E's reported
evidence (specific, falsifiable, zero-change hashes, d2
caveat disclosed). No code edited, nothing committed/pushed,
`refrence/` untouched. Only this report written.

## Score

**9.59/10 headline; 9.89/10 excluding owner-only
deductions.** Round 8: 9.56/9.86. Delta **+0.03 headline,
+0.03 excl-owner**. Non-owner deductions −0.11, owner-only
−0.30 (unchanged). Fix round 8 genuinely closed both r8
architect blockers (chunked/partial stranding, four silent
surfaces) plus the unaudited blocked transition, and the
A×B contract is coherent. The delta is only +0.03 because
(a) the blocked state the fix manufactures is a long-lived
actionable state with only an ephemeral surface and no
terminal abandon path (probe-proven below, unpriced in the
ledger), and (b) the god classes consumed 46/48/29 of
their allowance for the third consecutive round while
uncapped `BulkPriceBatch` grew again. Commit verdict:
**NO** under the synthesis rule (avg >9.5 **and** no proven
fixable defects) — one blocker, exact fix below. GW11 is
priced-acceptable for a checkpoint, not the blocker.

## Round-8 architect defect closure (verified in code)

1. **Chunked/partial rollback stranding — closed.**
   `BulkPriceBatch.php:1135-1191`: completion
   (`remaining=0`) with any conflicts resets
   `rollback_conflict` items to `applied` (retryable,
   `:1149-1154`), restored rows stay `rolled_back`, seals
   `rollback_blocked` (`:1180-1182`, `claimed_at=null`),
   returns `ok=false`/`complete=true` with
   `error=rollback_conflicts` (partial) or `all_conflicts`
   (none restored, `:1184-1186`) and `conflict_count`.
   Retry accepted at `:994` (`$retrying`), window-exempt
   `:1003-1006`, actor binding `:998`, claim CAS
   `rollback_blocked→rolling_back` `:1008-1013` (wpdb
   conditional UPDATE `WpdbPriceBatchStore.php:115-136`).
   Recovery excludes blocked: `stuckBatchIds`
   (`WpdbPriceBatchStore.php:188-209`) matches only
   `applying`/`rolling_back`. Theme renders both codes in
   Persian with counts, bounded conflict names, retry form
   and fix-before-first-slice guidance
   (`PriceEditor.php:521-668`); incomplete slices warn
   finish-continue-first. E live 30-row cycle (slice1
   conflicts 25 → fix → blocked, 25 retryable → retry
   30/30), single-slice partial 7+3, clean rollback —
   consistent with code and A's regression tests.
2. **Unaudited blocked transition — closed, fail-closed.**
   `price_batch_rollback_blocked` audited before sealing
   (`BulkPriceBatch.php:1162-1179`, registered
   `AuditLog.php:59`) with restored/conflict counts and
   conflict ids. Audit failure leaves batch `rolling_back`
   lease-expired with conflict rows already retryable
   (`:1169-1179`): recovery/manual resume re-examines
   them, nothing seals unaudited or stranded; theme treats
   `audit_failed`+`remaining=0`+conflicts as the blocked
   surface (E §1). Correct shape.
3. **Four silent surfaces — closed.** Held-queue exception
   or missing core renders visible Persian `role="alert"`
   (`PriceEditor.php:115-127,932-939`), never empty queue.
   Migration dismiss persists-then-audits with read-back
   proof, honest 500 `dismiss_failed` unaudited on failure
   (`Panel.php:1593-1616`). Draft read-back strict `===`
   (`PricingHooks.php:579`). Settings search index excludes
   capability-gated fields server-side
   (`Panel.php:574-583`; key/label/description never ship
   to a seller lacking the cap — either ctx caps or live
   `canEdit` granting includes, neither excludes).
4. **Crafted-shape mirrors — sound architecture.** New
   logic landed in core `Roles/WooRequestParse.php`
   (269 lines): nonce fallback chain mirroring
   `check_ajax_referer`/`check_admin_referer` (`:104`),
   `decimal()`/`priceInt()` `wc_format_decimal` mirror
   (`:135,165`), REST id-violation judges (`:186,227`).
   `SaleDateClock::parseFormBound` (`:135`) is a literal
   Woo truncation mirror. Theme does not reference
   `WooRequestParse`; B's theme work stayed presentation
   (result rendering, bounded `rowsByIds` name lookup).
   Ownership clean: core judges, theme renders. E live
   zero-change probes (renamed nonce ×8 surfaces, REST
   body-id, `95e4`→954, exotic dates, audit coalescing)
   match the code shapes. Residual for wp-woo/synthesis,
   not architect-scored: E's d2 disclosure — rejection
   restore posts persisted sale-date bound as `Y-m-d`, so
   a midday bound set outside the form truncates to
   day-start even on a rejected save; any Woo form save
   truncates likewise, but rejection-zero-change is the
   team's own standard elsewhere.

## New proven defect: blocked-state lifecycle (blocking)

The r8 fix manufactures a durable, window-exempt,
action-required state (`rollback_blocked`, retryable until
retention prune) but gives it neither a persistent surface
nor a terminal exit. My probe (2 rows, product 2 deleted
after apply, real `BulkPriceBatch`):

```
retry1 ok=false err=rollback_conflicts restored=1 conflicts=1 status=rollback_blocked
retry2 ok=false err=rollback_conflicts restored=1 conflicts=1 status=rollback_blocked
retry3 ok=false err=rollback_conflicts restored=1 conflicts=1 status=rollback_blocked
abandon methods: []
store blocked-list: ["recent"]   (unused by any production UI)
day89 err=rollback_conflicts status=rollback_blocked
day91 deleted=1 batch=NULL
```

Mechanism, three parts:

- **No rediscovery surface.** The only retry form lives in
  the read-once result transient (600 s,
  `PricingHooks.php:258-263`; deleted on render,
  `PriceEditor.php:78-82`) inside the lazy tab-5 slot.
  No store query lists blocked batches for the panel
  (`recent()` exists in the store interface, called by no
  production code); the held queue got a persistent
  decision surface for exactly this reason
  (`heldQueueView`, `PriceEditor.php:115-127`), blocked
  batches did not. Merchant fixes prices next day, or
  closes the tab, or the transient expires before tab 5
  loads: batch_id is unrecoverable through the UI, the
  conflict rows stay at the applied price, and the state
  is indistinguishable from the r8 stranding from the
  merchant's seat — merely better labelled for 10 minutes.
- **No abandon/accept transition.** A permanently diverged
  row (deleted product: `current=null` → conflict,
  `BulkPriceBatch.php:1076-1083`; or a price the merchant
  deliberately keeps) can never seal `rolled_back` and
  there is no accept/abandon endpoint — retry loops
  forever. R8 architect named this ("needs an
  abandon/accept answer"); fix round 8 neither built it
  nor priced it (no GW row; GW10 closed as spent).
- **Retention clock runs from apply, silently.** Prune
  deletes blocked batches 90 days after
  `COALESCE(applied_at, created_at)`
  (`BulkPriceBatch.php:1378-1384`,
  `WpdbPriceBatchStore.php:298-317`); there is no
  `blocked_at` column (`SchemaSetup.php:50-62`), so a
  batch blocked on day 89 is pruned on day 91 with no
  warning surface, while the window-exempt retry right
  the audit manufactures (`:1155-1161` comment) implies
  the opposite. Held rows are prune-exempt; blocked rows
  are not, and nothing announces the deadline.

Fixable, bounded, same pattern as held queue: (a)
persistent blocked-queue view (store query by status +
actor/admin scope, bounded, truncation announced) with
retry form + conflict names, rendered in tab 5 from data
not transient; (b) audited abandon/accept transition
(actor-or-admin, seals a terminal status, conflict rows
named in audit) for permanently diverged rows; (c)
retention from a recorded blocked-at instant (or explicit
prune-exemption/deadline shown in the queue) — schema
widen precedent (ADR-030) makes a nullable column cheap.
Regression: blocked batch rediscoverable after transient
expiry; deleted-product batch abandonable and terminal;
prune never deletes a blocked batch inside its announced
deadline. Alternatively synthesis may price it as a GW
row with owner/deadline and record explicit acceptance
for the checkpoint — but today it is unpriced and
unassigned, which is exactly what the commit rule names.

## GW11 judged: priced-acceptable for checkpoint

Lazy tab-5 result invisible without JS until tab load:
real limitation, but priced 0.10, owner theme, deadline
G2S−2, counted in gate load 0.55 / total 7.30 (ledger
GW11 row, G2 item 12), and E honestly refused to close it
on witness alone. That is the priced-debt mechanism
working as designed (same class as GW8 1.10 gating phase
3). **Not blocking a labelled incomplete checkpoint;
blocking G2 pass / phase-2 complete** until fixed or
explicitly accepted with evidence. Note it compounds the
blocked-lifecycle defect above (the 600 s transient is
also the blocked retry surface) — fixing the persistent
queue removes that compound, GW11 itself stays priced.

## Proven non-blocking (scored)

- **Growth displacement, third round.** PricingHooks
  +46/50 (2298), MetaCapGuard +48/50 (3015), Panel +29/50
  (1819); baseline `scripts/growth-cap-baseline.json`
  still the r7 ratification (1790/2252/2967), self-editable
  in-tree — the gate records, it does not prevent, and
  each integration re-baselines near-cap consumption as
  the new normal. Uncapped next tier grew again:
  `BulkPriceBatch` 1344→**1387** (+43, fifth-largest
  production file), `PriceEditor` 1287, Enqueue 1510,
  SvgUploadGate 1333, SvgSanitizer 1244. `WooRequestParse`
  113→269 is correct extraction, but it too is uncapped;
  the cap now covers 3 of the 8 largest files. GW8 (1.10)
  gates phase 3, PricingHooks/MetaCapGuard split
  (2.0/1.75) gates phase 6 — priced, not spent. Before
  phase 3: cap or explicitly exempt the next tier.
- **Thin chunk headroom.** Apply chunk 1498/1500 (headroom 2),
  picker 2195/2250, initial 16623 headroom 309. Next
  apply-loop feature trims or splits; named in B/E, not
  hidden.

Speculative, not scored: search-index either-grants
inclusion if ctx caps and live `canEdit` ever diverge
(stale ctx could ship a gated label); recovery
empty-outcomes rearm edge and schema self-heal width
blindness (r8, unchanged); relative sale-date midnight
race (A-disclosed, literal mirror chosen).

## Non-owner deductions (−0.11)

- God classes at record size (3015/2298/1819), gate
  ratified +46/+48/+29 third round running, uncapped
  BulkPriceBatch +43 to 1387, cap covers 3 of 8 largest
  files, baseline self-editable (−0.07; was −0.06).
- Blocked-state lifecycle: no persistent queue, no
  abandon, retention from applied_at silent prune,
  probe-proven, unpriced (−0.03).
- GW11 open (priced) + apply chunk 2-byte headroom
  (−0.01).
- R8 stranding (−0.04), silent surfaces (−0.03) and
  unaudited transition (in −0.01) removed — closed and
  verified.

## Owner-only deductions (−0.30, unchanged)

Nothing owner-side closed since r8. **G2 still red,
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
actuals or data faked in fix round 8. Excluded from the
excl-owner score; counted honestly in the headline.

## Commit verdict

**Commit phase 2 locally: NO — not yet, under the
synthesis rule.** Headline 9.59 and excl-owner 9.89 clear
9.5 for this persona, GW11 is priced-acceptable, but one
proven fixable defect is unpriced and unassigned:

1. **Blocked-state lifecycle** — persistent blocked queue
   (rediscovery after transient expiry), audited
   abandon/accept for permanently diverged rows, and
   retention clock/deadline honesty (blocked-at or
   announced deadline), with the three regressions above;
   or a synthesis-recorded GW pricing with owner/deadline
   plus explicit checkpoint acceptance.

After that micro-fix (or recorded pricing) and a
confirmation pass, commit as a **checkpoint only** —
message/label stating incomplete: G2 red unsigned pending
Reza's answer, accepted 0%, ledger 28/33/1, remaining
6.75+0.55 gate work incl. GW11, T58 open, T56 undecided
(deadline G2S-4), GW8 1.10 before phase-3 code, CI/SR/T24
evidence pending. **Phase-2 complete / G2 pass: NO.**
No push without Reza's instruction.
