// Vitest + coverage provider pin (00/06 §7): @vitest/coverage-v8 5.1.2,
// exact in package-lock.json. Thresholds are the governing 00/06 §7 values
// (lines 80 / branches 70; the derivative builder and the theme packager
// are sensitive modules at 90 lines / 80 branches — fix round 4 added
// main() unit tests so these thresholds are met, not lowered).
// Fix round 3: the denominator is never empty — coverage.all
// counts every file matching include (theme JS as it lands in phase 1,
// plus the versioned build/coverage scripts that already exist), and
// scripts/check-coverage.mjs fails the coverage job if a report ever
// measures an empty set again ("All files 0%" green is a gate failure,
// not a pass). Coverage runs in its own `coverage` CI job (00/06 §7)
// which blocks inside itself; required-check activation is owner G0.
//
// Phase-1 fix round 1 (QA audit: global threshold masked weak UI files):
// per-file line floors below are a ratchet set just under the audited
// values; raise them as coverage rises, never lower without a gate-
// record note. Fix round 3 (audit r3 QA): floors added for
// tinymce-table.js (was 0%, no floor), timings.js (100%, no floor),
// build-css-bundles.mjs (72.64%, no floor) and the new round-3 scripts,
// and modal/bars/toast floors raised toward measured values
// (modal 87.01 in the round-4 QA run; bars 82.45 / toast 94.69 round-3;
// tinymce-table 0% -> 100% once unit-tested). main.js is the
// one explicit exclusion: it is pure entry wiring (imports + init calls +
// window.jaamUi, no logic branches), covered behaviorally by the real-
// browser specs in tests/e2e (axe/keyboard load it as the shipped module)
// and by IntegrationWiringTest on the PHP side; counting it at 0% in the
// unit denominator only masked the ui modules. Any new theme JS file gets
// a per-file floor in the phase that lands it.
import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    include: ['tests/js/**/*.test.mjs'],
    // Flaky-timeout disposition (audit r4 QA finding 1, JS-P0-T58):
    // name = build-css main() subprocess test under coverage;
    // owner = phase-1 QA gate (agent B fix round 4);
    // disposition = FIXED by explicit budget, not retry/skip. The
    // subprocess-heavy tests (build-css main, packager, derivative
    // builder) measured 2312ms plain / 4005ms under v8 coverage on an
    // unloaded VM and timed out twice at the 5000ms Vitest default
    // under parallel audit load, which also suppressed the coverage
    // summary (&& chain). 30000ms is ~7.5x the measured coverage
    // time; CI step timeouts (10min) still bound a real hang, and no
    // retry is configured (a timeout stays a loud red).
    testTimeout: 30000,
    hookTimeout: 30000,
    coverage: {
      provider: 'v8',
      reporter: ['text', 'json-summary'],
      reportsDirectory: 'coverage/js',
      all: true,
      include: [
        'wp-content/themes/jaamstore/assets/js/**/*.js', // theme JS (phase 1+)
        'scripts/**/*.mjs', // versioned tooling that exists today
      ],
      exclude: [
        // Explicit exclusion with rationale in the header comment above:
        // pure entry wiring, browser-spec + PHP wiring-test covered.
        'wp-content/themes/jaamstore/assets/js/main.js',
      ],
      thresholds: {
        lines: 80,
        branches: 70,
        'scripts/build-image-derivatives.mjs': { lines: 90, branches: 80 },
        'scripts/package-theme.mjs': { lines: 90, branches: 80 },
        // Per-file ratchet floors (audited values in header comment).
        // Ratcheted r4 QA: measured 87.01, floor 85 (was 72).
        'wp-content/themes/jaamstore/assets/js/ui/modal.js': { lines: 85 },
        'wp-content/themes/jaamstore/assets/js/ui/bars.js': { lines: 75 },
        'wp-content/themes/jaamstore/assets/js/ui/toast.js': { lines: 88 },
        'wp-content/themes/jaamstore/assets/js/tinymce-table.js': { lines: 90 },
        // Phase-2 integration: measured 97.01 lines (fake-DOM
        // initPanel suite), floor 90. Fix round 1 (QA audit §3):
        // branch floor added — measured 67.8 branches, below the
        // governing 70, previously masked by the global average;
        // floor 65 ratchets just under the audited value.
        // Fix round 2 (QA audit r2: 66.53 branches, margin 1.53):
        // admin JS split into panel/shared/metabox and D added
        // edge + draft/tool/combobox DOM tests; panel measured
        // 96.03 lines / 70.23 branches (panel test set), floor
        // raised 65 -> 68. New split files get their own floors
        // (shared 99.15/97.8, metabox 88.25/62.43 measured) so
        // the global average cannot mask them; integration
        // re-measures on the final tree and ratchets again.
        // Fix-round-2 integration re-measure (full suite): panel
        // 96.82 lines / 71.89 branches (cloned-nested-repeater,
        // preset, color and lazy-tab5 DOM tests), shared
        // 99.15/97.8, metabox 87.55/61.83. Floors ratcheted just
        // under measured; panel branch floor now meets the
        // governing 70.
        // Fix round 5 (C, audit r5 QA margin 1.98): chunked-apply
        // confirm branch + toast pause/close + lazy-tab5 busy
        // tests; measured 95.13 lines / 72.82 branches full-suite.
        'wp-content/themes/jaamstore/assets/js/admin-panel.js': { lines: 93, branches: 72 },
        'wp-content/themes/jaamstore/assets/js/admin-shared.js': { lines: 95, branches: 95 },
        // Fix round 3 (QA audit r3: metabox branch 61.83, floor 61,
        // margin 0.83, under governing 70): D added fix-round3-d
        // branch tests (badge-raw clear, preview variants, preset/
        // media edges); measured on panel test set 95.42 lines /
        // 78.27 branches (incl. fix-round-3 repeater cap/counter code). Floor ratcheted to governing branch 70;
        // integration re-measures on the final tree.
        'wp-content/themes/jaamstore/assets/js/admin-metabox.js': { lines: 90, branches: 70 },
        // Fix round 4 C: lazy chunks split out of admin-panel.js
        // (price/picker/tools); measured full-suite price
        // 97.72/84.95, picker 98.87/81.63, tools 100/75.
        'wp-content/themes/jaamstore/assets/js/admin-price.js': { lines: 93, branches: 80 },
        'wp-content/themes/jaamstore/assets/js/admin-picker.js': { lines: 95, branches: 78 },
        'wp-content/themes/jaamstore/assets/js/admin-tools.js': { lines: 95, branches: 72 },
        // Fix round 5 (C): chunked-apply chunk; floor set after
        // its unit tests land (phase2-fix-round5-c), ratchet only.
        'wp-content/themes/jaamstore/assets/js/admin-apply.js': { lines: 90, branches: 75 },
        // Fix round 1 (QA audit §3): measured 71.05 lines with no
        // floor; floor 70 ratchets just under the audited value.
        // Phase-2 fix round 4 (QA thin margin 71.05/70): CLI
        // refactored to exported main() + edge tests; measured
        // 95 lines, floor raised 70 -> 90.
        'scripts/check-woo-template-versions.mjs': { lines: 90 },
        'wp-content/themes/jaamstore/assets/js/timings.js': { lines: 90 },
        'wp-content/themes/jaamstore/assets/js/timings-admin.js': { lines: 90 },
        'scripts/build-css-bundles.mjs': { lines: 80, branches: 65 },
        // Phase-5 integration E: per-file floors for the nine new
        // storefront modules, just under the E full-suite measure
        // (archive 94.09/71.1, daily 95.19/77.64, gallery
        // 93.33/57.89, hero 96.15/78.57, product-card 81.18/63.88,
        // reviews 90/58.06, sliders 64.81/42.85, sticky
        // 82.85/74.19, variation 83.41/67.21). Branch floors under
        // the governing 70 are ratchets, not waivers: raise as the
        // phase-5 audit adds branch tests, never lower.
        'wp-content/themes/jaamstore/assets/js/archive-filters.js': { lines: 92, branches: 69 },
        'wp-content/themes/jaamstore/assets/js/daily-price.js': { lines: 93, branches: 75 },
        'wp-content/themes/jaamstore/assets/js/gallery.js': { lines: 91, branches: 55 },
        'wp-content/themes/jaamstore/assets/js/hero-slider.js': { lines: 94, branches: 76 },
        'wp-content/themes/jaamstore/assets/js/product-card.js': { lines: 79, branches: 61 },
        'wp-content/themes/jaamstore/assets/js/reviews.js': { lines: 88, branches: 55 },
        'wp-content/themes/jaamstore/assets/js/sliders.js': { lines: 62, branches: 40 },
        'wp-content/themes/jaamstore/assets/js/sticky-buy.js': { lines: 80, branches: 72 },
        'wp-content/themes/jaamstore/assets/js/variation-picker.js': { lines: 81, branches: 65 },
        // Phase-6 integration E: floors for the new interactive
        // modules, just under the E full-suite measure (store
        // 58.36/51.7 before bindStoreDom tests, catalog-client
        // 79.66/68.05, compare 88.78/62.38, tray 96.25/72.34,
        // picker 92.19/73.04, compare-store 77.46/60.43, orders
        // 89.14/62.82). Ratchets, not waivers; raise, never lower.
        // Fix round 1 integration ratchet: store measured
        // 86.02/70.27 full-suite (floor was 55/49, audit item 19).
        // Fix round 2 item 9 ratchet to near actual (audit
        // round 2 QA): subset-measured lower bounds store
        // 91.08/72.37, catalog 79.66/68.05, compare
        // 95.08/71.42, tray 99.08/73.86, picker 97.23/81.21,
        // compare-store 100/91.39, orders 90.16/67.67;
        // archive-render (facet/chip/page render moved there
        // in fix round 2) 89.78/69.16 on its archive subset.
        // Floors sit just under those measures; raise, never
        // lower without a gate-record note.
        // Fix round 2 integration full-suite re-measure: all
        // above equal subset bounds except archive-render
        // 94.04/77.08, floor ratcheted 86/66 -> 92/75.
        // Fix round 4 re-ratchet (audit r4 QA): full-suite
        // measured store 91.08/72.37, compare 96.92/75.84,
        // tray 99.00/80.64, picker 97.23/81.21,
        // compare-store 100/91.39, orders 94.03/72.59;
        // floors ~2 points under, never lowered.
        'wp-content/themes/jaamstore/assets/js/store.js': { lines: 89, branches: 71 },
        'wp-content/themes/jaamstore/assets/js/catalog-client.js': { lines: 78, branches: 66 },
        'wp-content/themes/jaamstore/assets/js/compare.js': { lines: 95, branches: 74 },
        'wp-content/themes/jaamstore/assets/js/compare-tray.js': { lines: 97, branches: 78 },
        'wp-content/themes/jaamstore/assets/js/compare-picker.js': { lines: 95, branches: 79 },
        'wp-content/themes/jaamstore/assets/js/compare-store.js': { lines: 98, branches: 89 },
        'wp-content/themes/jaamstore/assets/js/orders.js': { lines: 92, branches: 70 },
        'wp-content/themes/jaamstore/assets/js/archive-render.js': { lines: 92, branches: 75 },
        'scripts/check-coverage.mjs': { lines: 80, branches: 65 },
        // Phase-2 fix round 4 (QA thin margin 75.75/75):
        // build-path + failure-path tests; measured 90.9
        // lines, floor raised 75 -> 85.
        'scripts/dev-setup.mjs': { lines: 85 },
        'scripts/sync-asset-version.mjs': { lines: 80 },
        'scripts/js-minify-measure.mjs': { lines: 80 },
      },
    },
  },
});
