# Phase 2 confirmation audit r17 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-16 A+C+E. Read: `plan/BUILD-STATE.md` tail
(r16 audit avg 9.71, 5 YES/3 NO, seller NO dates-only, no
commit; fix r16 A/C; integration E GW19 spent, PHPUnit
694/9331, live padded dates-only + draft-publish heal matrix),
`audit-round-16/synthesis.md`, `audit-round-16/security.md`
(my r16: 9.84 documentary / 9.64 combined, seller NO,
commit NO, sole proven defect §3.1 padded dates-only
activation), `fix-round-16/A.md`, `fix-round-16/E-integration.md`,
the fix-r16 code (`RestDispatchGuard::reviewPostSaveRest/
emptyRowSyncNeeded/applySyncHeal/applySyncedPrice`,
`PricingHooks::guardProductRest/recordProductRest/
saleDateDecision`, `RestSaleDates::bound/parseLocal/parseGmt`).
No code edited, nothing committed/pushed; this file is the
only output. Live WP was not run by this auditor; E's live
matrix was judged, and the re-attack was proven by the
auditor's own probe (`/tmp/sec-r17-probe.php`, reusing the
r16 unit harness via reflection: guard → simulated Woo
simple-fallback save → post-save record) against the
shipped code: **61 pass / 1 probe-expectation error**
(§1, corrected — the code was right, fail-closed).

## Score and verdict

- **Documentary/executable (excl. owner items): 9.89 / 10**
  (deductions 0.11, §3). r16: 9.84; **delta +0.05**
  (r16 §3.1 dates-only activation returned as fixed, §2;
  no new proven defect found, §1).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.69 / 10** (r16: 9.64; delta +0.05).
- **Seller role safe on a real site: YES, explicitly.**
  The padded-type dates-only activation (future→past,
  expired→extend, empty-clear, allowed-band price + dates)
  now reverts exact seller-side with one `rest_post_save`
  rejection and lookup onsale 0, across every padded/
  over-judged spelling, timezone/bound spelling and
  confirm-band boundary re-attacked (§1); admin stands as
  trusted actor. Empty-row grouped/variable heal writes
  only exact validated child rows (draft/private/zero
  poison excluded) seller+admin, zero audit.
- **Commit / phase-2 checkpoint from security: YES** — as
  the explicitly-incomplete local checkpoint only (G2 red
  unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate, GW11 0.10 open, GW19 spent, T58 open,
  T56 undecided, GW8 split debt incl. RestDispatchGuard
  1222 lines, no push). No proven fixable defect remains
  in security scope; the standing rule (average >9.5
  **and** no proven fixable defects) is met from security.
  G2/T56 remain separate owner items (§4); no gate pass.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (694 tests, 9331 assertions)** — matches A/E exactly.
- Own probe, seller+admin, product 1,000,000/500,000
  (50% sale, future window), padded dates-only
  future→past across 11 spellings (`" variable"`,
  `"variable."`, `" grouped"`, `"\tgrouped\n"`,
  `"grouped "`, `" variable\t"`, `"variable.."`,
  `" grouped."`, `"-variable-"`, `"variable-"`,
  `".variable"`): seller exact revert every time
  (`_price` back to 1000000, dates exact, audit
  `rest_type_clear` + `rest_type_clear_dates` + one
  `rest_post_save`); admin stands audit-only every time.
  Non-judged spellings (`"variable_"`, `"var iable"`,
  `"variabl"`, `"grouped_"`, `"simple"`) are judged as
  the simple product Woo saves and refused **pre-insert**
  (`rest_sale_dates`) — no spelling rides between the
  two judgements.
- Timezone/bound variants, no-type pre-insert: local
  strict `+03:30`, space-separator Tehran wall clock,
  fractional seconds, `+0330`, invalid `_gmt` string
  (clears from), `0000-00-00 00:00:00` clear, numeric
  epoch local, relative `_gmt` "yesterday", empty `_gmt`
  clear, expired-window `to` extension via local
  `+03:30` — all refused. `_gmt` correctly wins over
  local in both directions (local past + `_gmt` future
  stands as the stored future bound; local future +
  `_gmt` past refused). Padded type + Tehran local bound
  dates-only reverts post-save (the backstop compares
  stored epochs, so bound spelling cannot evade it).
  The probe's one FAIL was my expectation, not the code:
  `_gmt: null` (isset-ignored) + naive local wall time
  one hour past the old bound is stored 3.5h earlier
  (Tehran double-shift), i.e. an expansion, and is
  refused fail-closed — correct.
- Confirm band, padded dates-only: gap 15% unconfirmed
  reverts, confirmed+reason stands; whitespace reason,
  array reason and array second-confirm all revert
  (no confirm spoofing). Gap exactly 20% is confirm-band
  (unconfirmed reverts, confirmed stands); gap 20.01%
  confirmed still reverts (reject band); gap 9.9% stands
  unconfirmed; gap exactly 10% unconfirmed reverts.
  Allowed-band price + dates (regular −15% to 850,000,
  sale 722,500, final gap 15%, activation): unconfirmed
  reverts exact incl. regular, confirmed+reason stands —
  the price and date decisions compose, neither waives
  the other.
- Heal/poison, seller+admin, routine form save: grouped
  empty rows beside draft cheap child (10,000), published
  legit child (900,000) and published zero child heals
  exact `['900000','900000']`, zero audit; variable empty
  rows beside private cheap variation (10,000, in the
  visible list) and published legit variation heals exact
  `['900000']`, zero audit. Draft/private/zero poison
  never legitimises a row.
- `saleDateDecision` edges direct: expansion still in
  the future at deep gap rejects; unbounded active sale
  narrowed to a window allows; shrink allows;
  sale ≥ regular (no real sale) allows. Two pre-existing
  over-blocks, judged policy not defect and identical on
  the no-type path: expanding a still-future window and
  clearing `from` on an already-expired window both
  reject at deep gap although nothing activates yet —
  fail-closed, seller can shrink/delay or use confirm
  band/admin; not deducted, not new in r16.
- E live matrix judged: valid for every shape r16
  demanded (padded batch dates-only future/expired/
  empty-clear/allowed-regular seller exact revert +
  lookup onsale 0 + one rejection, admin stands, no-type
  and Tehran controls 403 pre-insert, draft grouped
  purge → publish → routine form and REST heal
  seller+admin exact rows/lookup zero audit, variable
  heal, empty-validated stays empty, conversion poison
  resync, restored home 200, 6 products, marker removed).
  Harness corrections disclosed by E (batch endpoint,
  empty-string clear, REST heal after form purge) match
  the pinned-Woo semantics the unit harness simulates.

## 2. r16 defect: verified fixed (credit, with evidence)

- **Padded-type dates-only sale activation (r16 §3.1,
  −0.05 returned)** — `reviewPostSaveRest()` triggers on
  a price diff **or a sale-date diff** vs the snapshot
  and re-judges the window expansion with
  `saleDateDecision(final regular, final sale, snapshot
  bounds, final bounds, confirmed)`, reverting exact via
  `revertPriceMeta` (regular, sale, both date strings,
  active `_price`, lookup) with one `rest_post_save`
  rejection carrying both reason sets. Probe §1 (11
  spellings × seller+admin, timezone variants, confirm
  boundaries, price+dates composition) + E live 1a–1e/2a/2b.
  The chosen arm (record date-diff, pre-insert type-clear
  judging preserved) leaves every r12–r15 padded lock
  standing; the one flipped r14 lock was itself this
  defect. **Closed.**
- **Empty-row grouped/variable heal (merchant §4, r16
  synthesis)** — heal queue bound with the stale rule in
  both guards, final type re-proved at apply (padded
  fallback drops it), rows Woo wrote in the same save
  re-proved, empty validated stays empty with no lookup
  write, zero audit. Probe §1 poison variants + E live
  3a–3c/4/5a/5b/6. **Closed seller+admin.** The r16
  security §3.2 availability note is thereby also closed.
- **Exact sale-date string restore lock (QA M7)** —
  non-canonical persisted date/`_price` strings restore
  verbatim; mutations M3/M4 red per A. Suite re-run
  green personally. **Closed.**

## 3. Deductions (documentary/executable, total 0.11)

### 3.1 Unchanged lease/download residuals (−0.01)

As r9–r16: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.2 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.3 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r16, not double-counted.

Total: 0.01 + 0.08 + 0.02 = **0.11**.
Documentary **9.89** (r16 9.84, **+0.05**: dates-only
activation returned, no new proven defect).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r16: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.3, not again here). Combined **9.69**
(r16 9.64, +0.05). GW19's live proof stands; nothing in
§1–§2 is an owner item, and no owner item blocks the
explicitly-incomplete checkpoint — it blocks any gate
pass claim, which nobody makes.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: YES** from
  security, explicitly — padded dates-only activation is
  closed across spellings, timezones and confirm-band
  boundaries; heal/poison writes only validated truth;
  everything else re-attacked in r15–r17 holds
  seller+admin (exact sale-window revert, all-stale/
  poison resync, lookup zero/missing parity, empty-row
  heal).
- **Commit checkpoint: YES** from security — local,
  explicitly incomplete (G2 red unsigned, accepted 0%,
  ledger 28/33/1, remaining 6.75+0.55 gate, GW11 0.10
  open, GW19 spent, T58 open, T56 undecided, GW8 1.10
  incl. RestDispatchGuard 1222-line split/cap debt
  before phase-3 code, no push). No fix round required
  in security scope.
- Probe-matrix lesson, ninth round running: the r16 fix
  closed the trigger-absent variant (dates with no price
  key) by keying the backstop on the stored-epoch diff,
  which is spelling- and timezone-proof by construction.
  The matrix keeps trigger-absent and spelling-variant
  shapes for every backstop; this round they all held.
