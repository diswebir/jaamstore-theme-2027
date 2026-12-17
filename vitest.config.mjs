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
// not a pass). Coverage runs in its own non-required job until phase 1
// (00/06 §7); the required plan-consistency job carries no coverage step.
import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    include: ['tests/js/**/*.test.mjs'],
    coverage: {
      provider: 'v8',
      reporter: ['text', 'json-summary'],
      reportsDirectory: 'coverage/js',
      all: true,
      include: [
        'wp-content/themes/jaamstore/assets/js/**/*.js', // theme JS (phase 1+)
        'scripts/**/*.mjs', // versioned tooling that exists today
      ],
      thresholds: {
        lines: 80,
        branches: 70,
        'scripts/build-image-derivatives.mjs': { lines: 90, branches: 80 },
        'scripts/package-theme.mjs': { lines: 90, branches: 80 },
      },
    },
  },
});
