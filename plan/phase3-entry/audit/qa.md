# Phase-3 entry audit — QA (strict)

Auditor: QA persona. Tree: HEAD `33dc6d6` + uncommitted GW8-B +
GW21-A + E-integration. Method: all runs in a scratch copy
(`/tmp/qa-entry`, `node_modules` symlinked, portable PHP 8.4.23);
repo untouched except this report. Inputs: `GW8-B.md`,
`GW21-A.md`, `E-integration.md`, ledger GW8/GW11/GW21 rows.

## Score: 9.3/10 — YES (entry work done; conditions below)

YES = GW8 1.10 + GW21 1.00 are spent/closed on reproduced
evidence. This is **not** a phase-3 code start: G2 disposition +
commit + 2 working days still gate it, G2 red/unsigned, GW11
0.10 residual still open — all as E states. Score is below 9.5
for one proven surviving mutant (GW11 wiring, §3) plus the
unmeasured PHP coverage (GW2, disclosed) — no production defect
found.

## 1. Independently reproduced counts (all exact vs E)

| Claim (E) | QA run | Result |
|---|---|---|
| PHPUnit 732 / 10829 | default, `--order-by=reverse`, `--order-by=random --random-order-seed=42424242` | OK 732/10829 all three (1 pre-existing seed-flag deprecation) |
| Vitest 527/527, 32 files | `npm run test:coverage:js` (`JAAM_PHP`=portable PHP; scratch path breaks the harness's repo-relative portable lookup — env artifact, not a tree defect) | 527 passed, 32/32 files, exit 0 |
| JS coverage 94.09 / 79.25 | same run, `coverage-summary.json` total | lines 94.09 (2998/3186), branches 79.25 (2071/2613), statements 91.17, functions 90.35; gate green |
| Growth 9 rows | `node scripts/check-growth-cap.mjs` | PricingHooks 2252→2299 +47 (headroom 3), MetaCapGuard 2967→3016 +49 (headroom 1), Panel 1550 +0, RestDispatchGuard 515 +0, TypeClearSync 450 +0, PostSavePriceReview 375 +0, GroupedChildSync 439 +0, ParentPriceSync 338 +0, ProductTypeSlug 84 +0; exit 0 |
| Denominator 90/97 | machine recount `src/`+`inc/`+`template-parts/` vs all `wp-content/**/*.php` | 90 of 97; excluded exactly the 7 named shells (core bootstrap, functions, index, woo-classic, archive-product, single-product, sidebar-shop) |
| Package 134/34/41, 1,247,621 B, sha `627d90d0…` | `node scripts/package-theme.mjs` + zip recount | 134 entries, 34 derivatives, 41 required, 0 assets-src, 0 originals, 1,247,621 bytes, sha256 `627d90d0fb2b25d9…`; PanelOnboarding + PanelSearch inside |
| `php -l` 162, `node --check` 23 | full sweep | 162 (97 production + 65 tests/php) clean; 23 (14 theme JS + 9 scripts) clean |
| Graph 16623 / picker 2195 / apply 1498 / session 26545 | exact pins inside green Vitest (`phase2-fix-round8-b`…`12-b`) | hold exactly; no JS touched by entry |
| Checker green, stored = exact stdout | `plan-consistency.py` in scratch | green 0 failures / 1 warning (visual manifest, owner JS-P0-T05), allowlist 66, 393/401 docs, 546 files, hash `eb0bc037…`; stored output byte-exact except timestamp **on the pre-audit tree**. With parallel `audit/*.md` reports landing, counts/hash drift (+1 doc each) — integrator must refresh stored output LAST after audit synthesis, as usual |
| Line/method splits | `wc -l` + method grep vs `git show HEAD:` | Panel 1819→1550, PanelOnboarding 207, PanelSearch 168, PriceEditor 1891→1900; RestDispatchGuard 1954→515 (30 methods = 6 impl + 24 facades), TypeClearSync 450/13, GroupedChildSync 439/11, PostSavePriceReview 375/6, ParentPriceSync 338/6, ProductTypeSlug 84/2; 44 implementation methods preserved |
| New suites 4+4 tests | `--filter Phase3EntryGw8Test\|Phase3EntryGw21Test` | OK 8 tests / 166 assertions (36 + 130, as claimed) |

PHP coverage: not measurable locally (portable PHP has no
pcov/xdebug), CI-only under GW2 — disclosed by E, still open.
Note: CI coverage step name still says "denominator 76/83"
(`.github/workflows/plan-consistency.yml:327`, stale since fix
round 6; the step only asserts count > 0 and the real
denominator comes from `phpunit.xml.dist` source dirs, so this
is label drift, not a gate hole — fix the label when GW2 runs).

## 2. Mutation witnesses (scratch only, all restored green)

| # | Mutation | Target test | Result |
|---|---|---|---|
| M1 | `Panel::VIEW_CAPABILITIES` `jaam_edit_prices`→`jaam_edit_prices_mut` (Panel.php:44) | mirror | RED, 1 failure (Gw8Test:71) |
| M1b | matrix `bulk_prices` seller cap→`_mut` (CapabilityMatrix.php:78) | mirror | RED, 1 failure — mirror is derived from matrix rows, not hard-coded on both sides |
| M2 | facade `RestDispatchGuard::queueTypeClear` body→no-op | facade↔seam shared state | RED, 1 failure (Gw21Test:205) |
| M3 | singular widening reverted `products?`→`products` (RestDispatchGuard.php:204) | singular force-delete matrix | RED, 1 failure (Gw21Test:347, null instead of WP_Error) |
| M4 | `PriceEditor::hasPendingResult` consumes transient (`delete_transient` after peek) | GW11 peek | RED, 1 failure (Gw8Test:152 — second peek via `shouldRenderEagerly` already empty) |
| M4b | `draft_saved` exclusion broken (`'draft_saved_mut'`) | GW11 peek | RED, 1 failure (Gw8Test:149) |

Restored: Gw8+Gw21 8/166 green; scratch `git diff --stat`
identical to repo entry diff (17 files), proving clean restore.

Singular matrix as written covers refused force
`true/'true'/1/'yes'`, uppercase route, leading-zero id — each
asserting code 403, reason `product_force_delete_forbidden`,
Persian trash message, exactly one audit row with surface +
product_id — plus trash shapes (absent/false/'false'/'0'),
plural trash, and admin pass, all unaudited. That is a strong
matrix; the one-char widening is genuinely locked (M3).

## 3. Defect / gap found

**Surviving mutant — GW11 `panelContext` wiring is unit-untested.**
Severing the wiring in scratch
(`Panel.php:453` `&& PriceEditor::hasPendingResult()` →
`&& false`) leaves **the full 732/10829 suite green**. The Gw8
suite tests `renderHtml` with a hand-fed `price_result_pending`
flag and `hasPendingResult` in isolation, but nothing locks
`panelContext` (private, Panel.php:374) computing
`fullPage && canViewTab('shop', $caps) && peek`. Only E's live
probe 3 catches a regression there, once. Production code is
correct today (live-proven, byte offsets in E §2); this is a
regression-guard hole on the headline GW11 fix, not a live bug.
Fix (cheap, before/at entry commit): one reflection-based test
asserting `panelContext` sets `price_result_pending` true only
for full-page + shop-viewable caps + non-draft transient, and
false for partial page / non-shop caps / `draft_saved`.

Minor, disclosed-class debt (no score beyond the above):
- 2 of 24 facades (`queueShutdownSync`,
  `queueShutdownSyncOnConversion`) have zero callers in
  production or tests — dead compat surface; production calls
  only `[RestDispatchGuard::class, 'guard']`. A already
  disclosed facades as future-removal debt.
- PanelOnboarding (207) / PanelSearch (168) are not
  growth-capped, unlike all six GW21 files. GW8's ledger scope
  did not require capping them, so this is asymmetry, not a
  breach — cap them at next baseline touch for uniformity.
- PricingHooks headroom 3 / MetaCapGuard headroom 1: any
  phase-3/4 touch to those files trips the cap; splits gate
  phase 6 (disclosed). Entry itself added +0 to both.
- GW11 residual stands exactly as E states: notice visible
  no-JS before tablist, transient not consumed, but detail
  needs shop-tab JS and 600s expiry remains — 0.10 stays open
  pending owner acceptance or full no-JS rendering. QA agrees
  it must not be closed on this evidence.

## 4. Conditions to close QA

1. Add the `panelContext` wiring test (§3) — kills the
   surviving mutant; re-run Gw8 + full PHPUnit.
2. Refresh stored checker output last, after all audit reports
   land (counts/hash will include `audit/*.md`).
3. Fix CI coverage step label 76/83 → 90/97 when GW2 first runs;
   PHP coverage itself remains GW2/CI evidence, not entry.
4. No phase-3 code until G2 disposition + commit + 2 working
   days; GW11 0.10, T58, T56 unchanged.

No other QA defect. Every number E claimed reproduced exactly;
every targeted mutation except the §3 wiring severance died.
