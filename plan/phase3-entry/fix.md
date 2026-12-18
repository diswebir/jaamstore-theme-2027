# Phase-3 entry audit fix — integrator report

Base HEAD `33dc6d6`, entry tree uncommitted. Audit average
9.40 (architect 9.4, security 9.6, QA 9.3, PM 9.3;
`audit/synthesis.md`). No commit/push/live; `refrence/`
untouched. All proven defects fixed:

## 1. Growth caps (architect/QA asymmetry)
- Baseline rows added: `PanelOnboarding.php` 207,
  `PanelSearch.php` 168 (split size), and `PriceEditor.php`
  1900 — capped too, same baseline mechanism, no scope creep
  beyond the row (its split is not priced here; growth >+50
  now needs ADR-027 exemption/split). JS lock map updated
  (`phase2-fix-round5-e`), rows 9 → 12.
- Probe (scratch copy): +500 lines on each of the three →
  checker exits 1 with the ADR-027 FAIL line each time.
  Real tree: `check-growth-cap.mjs` green, 12 rows
  (PricingHooks +47/headroom 3, MetaCapGuard +49/headroom 1,
  ten rows +0).

## 2. GW11 wiring test (QA surviving mutant)
- `Phase3EntryGw8Test::testPanelContextWiresPendingFlag`
  (reflection on private `panelContext`): flag true only for
  full-page + shop-viewable caps (manage_options,
  jaam_edit_prices) + non-draft transient; false for partial
  page, orders-only caps, no caps, `draft_saved`, no
  transient; peek through the wiring does not consume.
- Mutant witness: `&& PriceEditor::hasPendingResult()` →
  `&& false` in Panel.php → new test RED (1 failure);
  restored → entry suites 9 tests / 174 assertions green.

## 3. PM documentary defects
- GW11 residual moved out of GW10 row (ledger 179) into
  GW11 row (180) with notice-done/residual state; 0.10
  justified in-row (pay path still needs server-side detail
  render + expiry behaviour + regression + live evidence;
  accept path still needs recorded owner decision; 0.10 is
  the ledger's minimum witness/acceptance step — neither
  path closes for less). Deadline basis: decision by
  G2S−4, closure by G2S−2.
- Owner item (9) GW11 accept-vs-pay added to ledger owner
  list and G2 mirror, residual in one line, priced choice,
  deadline G2S−4 (closure G2S−2); GW11 stays in gate 0.55 /
  load 7.30 until decided. Arithmetic unchanged: ledger
  28/33/1, remaining 6.75, gate 0.55, load 7.30.
- Stale mirrors fixed: ledger title + §37 checkpoint-next →
  checkpoint `33dc6d6` committed / entry done / entry tree
  uncommitted; §37 denominator 83/90 → 90/97 and baseline
  1790/2252/2967 → 12 capped rows (Panel 1550 …); GW2 row
  and G2 item 9 denominator 90/97 (GW2 = first CI coverage
  on 90/97); gate-work intro future tense → entry done;
  capacity headings GW8/GW21 done; G2 condition opening
  restated (not only appended), G2 header tail "بدون کامیت"
  → checkpoint committed / entry tree uncommitted;
  BUILD-STATE mid-line checkpoint-next + tail updated;
  session table heading + entry A/B/E row (GW8-B 05:15:55,
  GW21-A 05:16:20, E 05:32:49 UTC) + entry-audit row.
  Historical round narratives keep their dated facts.
- G2 condition (1) clarified: checkpoint commit `33dc6d6`
  alone does not start the clock; the separate entry-tree
  commit does — 2 working days from the later of entry-tree
  commit and G2 disposition.

## 4. Facade sunset + CI label
- Dead facades removed: `RestDispatchGuard::queueShutdownSync`
  and `::queueShutdownSyncOnConversion` (zero production/test
  callers, grepped; production calls `GroupedChildSync::`
  directly). RestDispatchGuard 515 → 505 lines / 28 methods;
  baseline ratcheted 515 → 505.
- Sunset priced in ledger GW21 row + GW21-A addendum:
  remaining 22 guard facades + 5 Panel wrappers (~261 + 37
  test references, production ~zero); full migration/deletion
  **0.25 person-days** (core 0.10, template 0.05, QA 0.10),
  triggered by phase-6 split programme or first facade-
  signature change, whichever first; not in current
  remaining/gate/load; cap prevents regrowth meanwhile.
- CI coverage step label 76/83 → 90/97
  (`.github/workflows/plan-consistency.yml:327`).

## Verification (this fix)
- PHPUnit full: **OK 733 tests / 10837 assertions**
  (732 + new GW11 wiring test; portable PHP 8.4.23).
- Vitest coverage full run: exit 0, coverage gate green,
  lines 94.09 / branches 79.25 (no JS behaviour change;
  only the growth-lock assertion updated).
- Growth checker: green, 12 rows; +500 probes fail (above).
- Plan-consistency checker: stored output refreshed LAST
  after this report and synthesis landed (exact stdout).

## Not closed / unchanged
G2 red/unsigned, accepted value zero; phase-3 code still
needs G2 disposition + entry-tree commit + 2 working days
after the later. GW11 0.10 open pending owner item (9).
T58, T56, push/CI (GW2 PHP coverage), actuals 0/62,
ADR-026, T42/T43, deferrals — all exactly as listed.
Commit of the entry tree only on Reza's word.
