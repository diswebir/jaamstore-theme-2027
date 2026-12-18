# Phase 2 confirmation audit r16 — Security/AppSec

Date: 2026-12-18. Basis: HEAD `aea1316`, uncommitted phase-2 tree
after fix-round-15 A+C+E. Read: `plan/BUILD-STATE.md` tail
(r15 audit avg 9.6975, 4 YES/4 NO, seller NO future-sale revert,
no commit; fix r15 A/C; integration E GW18 spent, PHPUnit
688/9167, live sale-window/all-stale/lookup matrix 20/20),
`audit-round-15/synthesis.md`, `audit-round-15/security.md`
(my r15: 9.88 documentary / 9.68 combined, seller YES on the
shapes then known, commit NO, all-stale defect §3.1),
`fix-round-15/A.md`, `fix-round-15/E-integration.md`, the
fix-r15 code (`RestDispatchGuard::revertPriceMeta/syncLookup/
applySyncedPrice`, `WooPriceRepository::priceSnapshot`,
`PricingHooks::guardProductRest/recordProductRest`), and
pinned WooCommerce 11.3.2 (`is_on_sale`,
`handle_updated_props`, grouped sync,
`get_data_for_lookup_table`). No code edited, nothing
committed/pushed; this file is the only output. Live WP was
not run by this auditor; E's live matrix was judged, and the
re-attack was proven by the auditor's own probe
(`/tmp/sec-r16-probe.php`, reusing the r15 unit harness:
guard → simulated Woo simple-fallback save per pinned
`handle_updated_props` → post-save record) against the
shipped code.

## Score and verdict

- **Documentary/executable (excl. owner items): 9.84 / 10**
  (deductions 0.16, §3). r15: 9.88; **delta −0.04**
  (+0.01 r15 §3.1 all-stale returned as fixed, §2; −0.05 new
  proven seller defect §3.1).
- **Owner G2 items, separate: −0.20** (unchanged, §4);
  **combined: 9.64 / 10** (r15: 9.68; delta −0.04).
- **Seller role safe on a real site: NO, explicitly.** The
  r15 future-sale activation is fixed when a price key moves,
  but the same activation is still reachable **dates-only**
  (or with an allowed-band price) under a padded/over-judged
  REST type: a seller can activate a future 50% sale early,
  resurrect an expired one, or clear the window entirely,
  purchasable at the sale price, under a misleading
  `rest_type_clear` audit with no rejection (§3.1, probe
  cases 1/2/3/6). Admin stands as trusted actor (case 5).
- **Commit / phase-2 checkpoint from security: NO** — one
  proven, fixable, seller-reachable money defect (§3.1). The
  standing rule (average >9.5 **and** no proven fixable
  defects) is not met. G2/T56 remain separate owner items
  (§4); no gate pass, no push either way.

## 1. Evidence run by this auditor

- PHPUnit full, portable PHP 8.4.23, re-run personally:
  **OK (688 tests, 9167 assertions)** — matches A/E exactly.
- Own probe, seller, product 1,000,000/500,000 (50% sale),
  padded type `" variable"` / `"variable."` / `" grouped"`
  (Woo REST factory falls back to simple; props not cleared):
  - **Dates-only, future window** (`date_on_sale_from_gmt`
    +30d → −1d): not refused; final meta `_price=500000`,
    window moved, audit only `rest_type_clear` +
    `rest_type_clear_dates` `price_single_changed`, **no
    rejection, no revert** (§3.1).
  - **Dates-only, expired window** (to −30d → +30d, type
    `"variable."`): same — sale resurrected, `_price=500000`.
  - **Allowed-band regular 950,000 + dates activate**:
    stands, `_price=500000` (47% effective cut unjudged).
  - **Dates cleared to null** (type `" grouped"`): window
    deleted, `_price=500000` unbounded.
  - **Controls**: identical dates-only move with **no type**
    refused pre-insert (`sale_date_effective_price_cut`);
    local-timezone (Asia/Tehran wall clock) bound likewise
    refused — `RestSaleDates`/site-tz judging is correct
    where it is actually consulted. Admin padded dates-only
    stands (trusted; audit label still says type-clear).
  - **Revert fallback boundaries** (snapshot without exact
    meta): from=to=now → sale active, lookup onsale 1;
    from=+1h / to=−1h / inverted window → regular, onsale 0.
    Exact pinned-Woo `is_on_sale('edit')` parity
    (`from <= now <= to`, sale < regular).
  - **All-stale/poison**: single-child grouped poison row
    `[100000]` beside legit child 1,000,000 resyncs
    `[1000000,1000000]`, lookup exact; zero+priced grouped
    poison resyncs `[900000,900000]` (zero child excluded,
    Woo `array_filter` parity). Empty stored rows beside a
    legit child stay empty (§3.2, judged non-blocking).
  - **Lookup zero/missing**: zero-sale + missing row via
    delegate → min/max `0/0`, onsale 0, row written;
    empty-rows + zero-sale + missing row via fallback →
    update null/null onsale 0 + insert created. Unsorted
    rows in the hand fallback would write min=first/
    max=last — but every guard write path leaves rows
    sorted and the delegate is Woo's own reset/end
    semantics, so no seller-reachable divergence.
- E live matrix judged: valid for every shape r15 demanded
  (future/expired/in-window padded deep cut seller+admin
  exact revert incl. dates, single-child + all-children
  grouped reprice routine-save resync zero-audit, zero-sale
  onsale 0, missing lookup recreated, poison resync,
  restored home 200, 6 products). Its blind spot: every
  padded probe carried a **deep price key**, which is what
  triggers the post-save backstop; no probe moved **dates
  alone** or with an allowed-band price (§3.1).

## 2. r15 defects: verified fixed (credit, with evidence)

- **All-stale / single-child grouped purge (r15 §3.1,
  −0.01 returned)** — `applySyncedPrice()` dropped the
  `$hasCurrent` gate; non-empty validated rows always
  resync exact, purge only when validated rows are empty.
  Probe §1 (poison single-child, zero+priced) + E live
  2a/2b/5 seller+admin. **Closed.**
- **Sale-window revert when prices move (synthesis seller
  NO)** — exact `_price` + sale-date meta snapshot
  (`priceSnapshot`) restored verbatim by
  `revertPriceMeta`; fallback is Woo `is_on_sale` parity
  (probe boundaries §1). E live 1a–1d/3: future/expired
  never activate, in-window stands, dates + lookup exact,
  onsale 0 outside window. **Closed on the price-moving
  path** — the dates-only residue is §3.1, a different
  trigger, not a reopening of the revert itself.
- **syncLookup zero-sale / missing row (architect)** —
  delegates to Woo `refresh_product_lookup_table()` with
  lookup cache deleted first; empty-row/no-Woo fallback is
  Woo-parity onsale with update-or-insert. Probe §1 +
  E live 3/4. **Closed seller+admin.**
- **QA revert-path lookup lock** — r15 test 1 asserts the
  lookup write per revert case; mutation M1 red. Suite
  re-run green personally. **Closed.**

## 3. Deductions (documentary/executable, total 0.16)

### 3.1 NEW: padded-type dates-only sale activation (−0.05) — proven, seller money

`guardProductRest` judges a padded/over-judged type
(`" variable"`, `"variable."`, `" grouped"`, …) as a
type-clear: `$newRegular/$newSale` are forced null and
`saleDatesAllowed` is called with null bounds
(`PricingHooks.php:2031-2035`), so `saleDateDecision`
passes trivially (null regular/sale ⇒ allow). Woo REST
does not convert those spellings — the product stays
simple, `clearTypeClearProps` correctly does not clear
props, and Woo writes the posted sale dates, setting
`_price` to the sale price when the moved window now
contains now (pinned `handle_updated_props`). The
post-save backstop `recordProductRest` re-judges **only
when regular or sale changed** vs the snapshot
(`PricingHooks.php:2143-2147`); it never compares
`sale_date_from/to`, although `currentRow` carries them.
So dates-only (probe 1/2/6) or allowed-band-price +
dates (probe 3) activations stand: a seller activates a
future 50% sale early, resurrects an expired one, or
clears the window, purchasable immediately, audited as a
`rest_type_clear` "changed" pair with no rejection —
while the identical move without the padded type is
refused (probe 4/7 controls). This is the r15
future-sale defect with the price key removed; the fix
round repaired the revert but not the trigger set. Hence
−0.05, seller-blocking, blocks the checkpoint.

Fix: `recordProductRest` must also trigger when final
`sale_date_from/to` differ from the snapshot, re-judging
with `saleDateDecision(final regular, final sale,
snapshot bounds, final bounds, …)` and reverting via the
existing exact `revertPriceMeta` on reject/confirm
(audit `rest_post_save`, reason
`sale_date_effective_price_cut`). Defence in depth:
pre-insert, when the posted type is not a Woo-converting
spelling, judge prices/dates as the simple product Woo
will actually save instead of as a clear. Unit locks:
seller padded dates-only future→past, expired→extend,
null-clear, and allowed-regular+dates all revert exact
(meta + dates + lookup onsale 0, one rejection); admin
stands; no-type control unchanged. E live re-probe the
same four shapes seller+admin.

### 3.2 Empty `_price` rows not healed — judged, not deducted

A grouped/variable parent with empty stored rows and
legit priced children is not resynced by a routine save
(probe 10b; A/E flagged for r16). Not a defect in the
tree to be committed: the r14 all-stale purge that could
empty rows was never deployed (phase 2 uncommitted, no
production parent carries its state), no seller path
empties rows beside legit children (empty validated rows
purge truthfully), and Woo itself resyncs grouped rows
when `children` changes. Availability note for phase 3,
not a checkpoint blocker.

### 3.3 Unchanged lease/download residuals (−0.01)

As r9–r15: lease heartbeat bounds overlap to one hanging
writer call and the unconditional `save()` REPLACE window
(−0.005, theoretical, manager/system); download-grant
success audit precedes Woo's insert, false-success row
when permissions already exist (−0.005, no money).

### 3.4 Unchanged residuals from r7/r8 (−0.08)

Contact channel spaced-label/host breadth + bilingual
fallback (−0.04), held dedupe 500 + approve-audit ordering
(−0.01), logo/SVG MIME theory (−0.01), audit-failure alert
race (−0.01), dismiss false-success + secret-regex gaps
(−0.01). None re-litigated; none seller-blocking alone.

### 3.5 Coupon cap T56 still a code constant (−0.02, unchanged)

`CouponCapGuard::MAX_PERCENT = 30.0`, fail-closed, message
names the cap; source remains the owner's decision. Judged
exactly as r7–r15, not double-counted.

Total: 0.05 + 0.01 + 0.08 + 0.02 = **0.16**.
Documentary **9.84** (r15 9.88, **−0.04**: all-stale
+0.01 returned, new dates-only activation −0.05).

## 4. Owner G2 items (separate, total 0.20)

Unchanged from r5–r15: G2 decision session/signatures not
held/recorded (−0.08); T42/T43 input probes have no owner
security record (−0.05); T61 written deferral + admin
evidence + CI/PHP-coverage links (−0.07). G2 remains red
and unsigned; T56 source decision also awaits the owner
(counted in §3.5, not again here). Combined **9.64**
(r15 9.68, −0.04). GW18's live proof stands for the
shapes it probed; §3.1 is a fixable code residue, not an
owner item, and is not deducted again here — but the
checkpoint cannot be taken until it is fixed and
live-proven.

## 5. Verdicts and what remains

- **Seller `jaam_shop_manager` on a real site: NO** from
  security, explicitly — solely for §3.1: padded-type
  dates-only (or allowed-price + dates) activation/
  extension/clearing of a deep scheduled sale, purchasable
  at the sale price under a type-clear audit. Everything
  else re-attacked holds seller+admin: exact sale-window
  revert on price moves (future/expired/in-window/zero,
  timezone-correct judging, boundary parity), all-stale/
  poison resync exact, lookup zero/missing parity.
- **Commit checkpoint: NO** from security — one proven
  fixable defect (§3.1), precisely located. After the fix
  round + audit r17 confirmation, the
  explicitly-incomplete checkpoint basis stands (G2 red
  unsigned, accepted 0%, ledger 28/33/1, GW11 0.10 open,
  GW18 spent, T58 open, T56 undecided, no push).
- Fix round required (security scope): (1)
  `recordProductRest` date-diff trigger +
  `saleDateDecision` re-judge + exact revert, ideally
  with the pre-insert non-converting-spelling judging;
  unit locks for the four probe shapes; (2) E live
  re-probe: padded dates-only future/expired/null-clear
  and allowed-regular+dates, seller revert exact +
  lookup onsale 0 + one rejection, admin stands.
- Probe-matrix lesson, eighth round running: the residue
  moved from the revert's **values** to its **trigger** —
  r15 proved the backstop restores the window when a
  price key moves, but nobody probed moving the window
  with no price key at all. The matrix keeps a
  trigger-absent variant (dates-only, allowed-band-only)
  for every backstop keyed on a field diff.
