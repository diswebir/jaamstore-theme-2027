# Architect audit — phase-3 entry (GW8 + GW21 + GW11)

Base HEAD `33dc6d6`, entry tree uncommitted. Read: ledger GW8 row 177,
GW11 row 180, GW21 row 190, entry programme lines 259–272, ADR-027(a)(b),
`GW8-B.md`, `GW21-A.md`, `E-integration.md`. No live WP by this auditor;
no edits except this report.

## Score: 9.4/10 — entry-complete: YES

GW8 (1.10) and GW21 (1.00) are done as priced; GW11's fix is real but its
0.10 correctly stays open (residual below) and was never an entry
condition. Entry-complete ≠ phase-3 start: G2 disposition + commit +
2 working days still gate phase-3 code, exactly as E states.

## Independently verified

- **Verbatim seams (own brace-matched body diff vs `git show HEAD:`)**,
  whitespace-normalised, seam-boundary renames/prefixes folded:
  RestDispatchGuard 42/44 bodies identical; the 2 exceptions are the
  disclosed singular widening in `guard`
  (`products` → `products?`, comment updated) and one comment token
  (`ParentPriceSync::apply`). `pendingTypeClearIds`/`pendingSyncHealIds`
  are verbatim in `TypeClearSync`; the facade copies are one-line
  delegates. Panel: all 7 moved bodies
  (onboarding ×3, search ×4 incl. `searchItemsUncached`) identical.
  Method inventory: guard 44 → 6 impl + 24 facades + 14 seam impl
  (13+6+11+6+2, 5 renamed helpers, none lost); Panel 49 → 47 + 5
  wrappers over 7 seam methods, none lost.
- **Behaviour**: entry suites re-run by me: PHPUnit filter
  `Phase3EntryGw8Test|Phase3EntryGw21Test` **8 tests / 166 assertions
  OK** (portable PHP 8.4.23). `PricingHooks` diff is pure call-site
  re-pointing (22 sites, line count unchanged 2299, delta stays +47);
  only `[RestDispatchGuard::class,'guard']` registration remains.
  Mirror test derives expected caps from the real
  `CapabilityMatrix::matrix()` rows, exact list+order — not a
  both-sides-hardcoded lock. GW11: `hasPendingResult()` is a pure
  extraction of the old `shouldRenderEagerly` transient check
  (peek, `draft_saved` excluded); notice renders before the tablist,
  transient unconsumed. Residual honest: detail still needs JS,
  600s expiry stands — GW11 0.10 open is correct, not a defect here.
- **Dependency graph** (own grep): seams acyclic among themselves —
  `GroupedChildSync → TypeClearSync → {ParentPriceSync, ProductTypeSlug,
  PostSavePriceReview}`, `PostSavePriceReview → {ParentPriceSync,
  ProductTypeSlug, PricingHooks, CouponCapGuard}`,
  `ParentPriceSync → ProductTypeSlug → ∅`. The
  `PricingHooks ↔ PostSavePriceReview` cycle is the pre-existing
  `PricingHooks ↔ RestDispatchGuard` knot, narrowed not created.
  State lives only in seam classes (`TypeClearSync` queues,
  `GroupedChildSync::$pendingParentSyncShutdown`); guard holds none.
- **Caps**: `node scripts/check-growth-cap.mjs` green, 9 rows —
  PricingHooks +47 (headroom 3), MetaCapGuard +49 (headroom 1),
  Panel 1550 +0, six GW21 files +0 at split size. Mutation probe in a
  /tmp copy: +51 lines on `TypeClearSync` → checker exits 1 with the
  ADR-027 message. Cap mechanism works where applied.
- **Denominator**: own recount — 90 files under core `src/` + theme
  `inc/` + `template-parts/`, 97 production PHP total, 7 named shells;
  `phpunit.xml.dist` comment and `fix-round4-b` lock both say 90/97 and
  the lock enumerates shells exhaustively. Correct.

## Deductions / regrowth paths (−0.6)

1. **GW8 seams uncapped (−0.25)** — the one real asymmetry. GW21 capped
   all six resulting classes; GW8 capped only Panel.
   `PanelOnboarding` (207) and `PanelSearch` (168) are absent from
   `growth-cap-baseline.json`. Mutation probe (/tmp copy): +500 lines
   on `PanelOnboarding` and +500 on `PriceEditor` (1900 lines, 37
   methods, also uncapped — now the largest theme class) → checker
   exits 0. The split's children can regrow into the next god-class
   silently; ADR-027's "new concern, new class" has no machine teeth
   there. Fix is two baseline rows (207/168) + the JS lock map —
   cheap, should land before/with the entry commit. `PriceEditor`,
   `BulkPriceBatch` (1661) and `Enqueue` (1510) uncapped is
   pre-existing scope, noted not charged beyond this.
2. **Facade debt, no sunset (−0.20)** — 24 guard facades + 5 Panel
   wrappers. Production use is already ~zero (guard: only the `guard`
   registration; Panel wrappers: no prod callers), but 261 test
   references to `RestDispatchGuard::…` and 37 to Panel wrappers keep
   them alive indefinitely, and the GW21 suite locks facade↔seam
   parity, i.e. tests now defend the debt. Capped at 515 so it cannot
   grow, but no migration price or deadline is recorded anywhere.
   Price it or explicitly accept it as permanent API.
3. **Panel still god-adjacent (−0.10)** — 1550 lines / 47 methods
   after the split (render + AJAX + enqueue + tools + onboarding/
   search wrappers); eager `require_once` of both siblings and a
   `Panel ↔ PanelSearch` reference cycle (`Panel::NONCE_ACTION/
   jsonError/canView/currentCaps`, two widened to public `@internal`)
   are pragmatic but mean the seam is not independently loadable.
   ADR-027 priced exactly these two seams, so this is residual risk,
   not scope failure.
4. **Widened surface / identity break (−0.05)** — formerly private
   helpers now public (`ParentPriceSync::apply/storedRows/
   expectedRows/groupedChildIds`, `ProductTypeSlug::*`,
   `PanelOnboarding::onboardingHtml`); hook callbacks re-registered
   under `GroupedChildSync` (external `remove_action` by old identity
   silently stops matching — disclosed in GW21-A). Also the cap is a
   per-round ratchet: baselines reset at integration, so +50/round
   forever is legal until the phase-6 splits; with headroom 3/1,
   PricingHooks/MetaCapGuard's next touch forces split or written
   exemption — that forcing function is the design working, keep it.

## Verdict

Entry work is complete and honestly reported: verbatim moves proven,
one disclosed behaviour widening (singular force-delete) tested and
live-proven by E, caps and denominator machine-true, GW11 residual
not papered over. The uncapped GW8 seam files are the only item I
would fix before the entry commit; the rest is priced-or-accepted
debt for the phase-3/6 programmes, not entry blockers.
