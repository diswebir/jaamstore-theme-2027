# Phase-3 entry fix — confirmation audit (QA + architect)

Confirmation auditor for the QA/architect items in `../fix.md`
(audit average 9.40; QA 9.3, architect 9.4). Base HEAD `33dc6d6`,
entry tree uncommitted. Method: real-tree read-only runs +
scratch copy (`/tmp/confirm-qa-arch`, portable PHP 8.4.23) for
probes/mutant. No edits except this report.

## Score: 9.6/10 — entry-commit: YES

YES = the QA/architect proven defects are fixed on reproduced
evidence and the entry tree is fit to commit on Reza's word.
Not a phase-3 code start: G2 disposition + entry-tree commit +
2 working days after the later still gate it; G2 red/unsigned;
GW11 0.10 still open pending owner item (9). One mechanical
step remains for the integrator: refresh the stored checker
output LAST after the confirm reports land (§5) — this report
itself drifts its counts/hash.

## 1. Growth caps 12 + probe — PASS

- Real tree `node scripts/check-growth-cap.mjs`: exit 0, 12 rows
  exactly as fix claims — PricingHooks +47 (headroom 3),
  MetaCapGuard +49 (headroom 1), ten rows +0, including the three
  new rows PanelOnboarding 207, PanelSearch 168, PriceEditor
  1900 and RestDispatchGuard ratcheted 515 → 505.
- Scratch probe, +500 lines on each new row **separately**:
  checker exits 1 each time with the ADR-027 FAIL line
  (707 = 207+500, 668 = 168+500, 2400 = 1900+500). Restored:
  exit 0. The architect/QA asymmetry is closed with machine
  teeth, PriceEditor included.
- JS lock map updated and green: `phase2-fix-round5-e` asserts
  the 12-row map incl. 207/168/1900/505 (run with
  `fix-round4-b`: 2 files, 31 tests passed).

## 2. GW11 wiring mutant — KILLED

- `Phase3EntryGw8Test::testPanelContextWiresPendingFlag`
  (reflection on private `panelContext`) asserts the full matrix
  fix claims: true only full-page + shop-viewable caps
  (`manage_options`, `jaam_edit_prices`) + non-draft transient;
  false for partial page, orders-only caps, no caps,
  `draft_saved`, no transient; peek through the wiring does not
  consume the transient.
- Mutant re-run by me in scratch:
  `&& PriceEditor::hasPendingResult()` → `&& false` in
  Panel.php → Gw8 suite RED, exactly 1 failure
  (`testPanelContextWiresPendingFlag`, "full page + shop-viewable
  + pending result", Gw8Test:173). The previously surviving
  mutant now dies. Entry suites green unmutated:
  9 tests / 174 assertions.

## 3. Dead facades gone, no caller — PASS

- `RestDispatchGuard::queueShutdownSync` and
  `::queueShutdownSyncOnConversion`: zero hits tree-wide
  (production + tests). The names survive only on
  `GroupedChildSync` (definition + `self::` calls; production
  call sites `PricingHooks.php:1686/1688` call the seam
  directly, as fix states).
- RestDispatchGuard now 505 lines / 28 methods = 6 implementation
  + 22 facades (counted by me), matching the priced sunset
  (GW21-A addendum + ledger: 22 guard facades + 5 Panel wrappers,
  0.25 person-days, phase-6/first-signature-change trigger).
  Production `RestDispatchGuard::` use is only the `guard`
  registration; 261 test references remain, as disclosed.

## 4. Full counts spot — PASS

- PHPUnit full, real tree: **OK 733 tests / 10837 assertions**
  (732 + new wiring test), exit 0 — exact vs fix.
- Denominator recount by me: 90 files under core `src/` + theme
  `inc/` + `template-parts/`, 97 production PHP total — 90/97
  holds; CI coverage step label now reads "denominator 90/97"
  (`.github/workflows/plan-consistency.yml:327`), stale 76/83
  gone.
- Vitest full/coverage not re-run by me (spot only, §1 lock
  suites green); fix's 94.09/79.25 claim is unchanged-JS and was
  already reproduced by QA pre-fix. PHP coverage remains
  CI-only under GW2, disclosed.

## 5. Checker stored output — EXACT (pre-confirm-report tree)

- Fresh `python3 plan/phase0-execution/plan-consistency.py`:
  exit 0, green, 0 failures / 1 warning (visual manifest, owner
  JS-P0-T05), 552 files, 407 docs, allowlist 66, tree hash
  `cc90c0a9…`.
- Diff vs stored `plan/phase0-execution/plan-consistency-output.md`:
  **only the run timestamp differs** (05:45:46Z stored vs fresh);
  hash and every count identical. Fix's "refreshed LAST, exact
  stdout" claim holds.
- Caveat: this confirm report (and any sibling confirm reports)
  lands after that refresh, so counts/hash will drift by the
  added audit docs. Integrator must refresh the stored output
  once more after all confirm reports land, before/at the entry
  commit. Mechanical, not a fix defect.

## Residual (accepted, not entry blockers)

Panel 1550/47 god-adjacent with `Panel ↔ PanelSearch` cycle,
widened public seam surface + hook-identity change (disclosed,
fail-safe), PricingHooks/MetaCapGuard headroom 3/1 (forcing
function by design), 22+5 facades priced not removed, GW11 0.10
open, PHP coverage GW2/CI. None re-opens QA/architect.

## Verdict

All five confirmation items pass on independent reproduction.
Entry tree is fit to commit on Reza's word, after the
integrator's final stored-checker refresh (§5). Phase-3 code
still waits on G2 disposition + commit + 2 working days.
