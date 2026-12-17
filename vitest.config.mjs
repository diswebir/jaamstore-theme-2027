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
        'wp-content/themes/jaamstore/assets/js/timings.js': { lines: 90 },
        'scripts/build-css-bundles.mjs': { lines: 80, branches: 65 },
        'scripts/check-coverage.mjs': { lines: 80, branches: 65 },
        'scripts/dev-setup.mjs': { lines: 75 },
        'scripts/sync-asset-version.mjs': { lines: 80 },
        'scripts/js-minify-measure.mjs': { lines: 80 },
      },
    },
  },
});
