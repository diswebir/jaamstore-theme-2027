// Playwright config (G0 tool lock, README §8 / 00/06 §1,§5).
// Chromium is the browser bundled with the locked Playwright version in
// package-lock.json (install: npx playwright install chromium).
// E2E/visual specs land with JS-P0-T49/T53; the 9 governed widths and the
// 567-cell matrix live in README §2.1 / 00/01 §4, not duplicated here.
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: 0, // 00/06 §1: no retry for assert; flaky tests gate, not rerun
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure', // uploaded with traces on CI failure
    deviceScaleFactor: 1, // README §2.1: DPR=1
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
});
