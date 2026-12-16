// Usage: node tests/responsive.cjs directory-of-rendered-html [chromium-path]
// Offline snapshots: block page scripts and external resources. JAAM_AXE=1 injects the local scanner only.
const { chromium } = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
(async () => {
  const dir = process.argv[2];
  const browser = await chromium.launch({ executablePath: process.argv[3], args: ['--disable-gpu'] });
  try {
    const page = await browser.newPage({ javaScriptEnabled: !!process.env.JAAM_AXE });
    const root = path.resolve('wp-content/themes/jaamstore/assets');
    await page.route('**/*', (route) => {
      const url = new URL(route.request().url());
      const asset = url.pathname.split('/themes/jaamstore/assets/')[1];
      if (asset && !asset.includes('..') && fs.existsSync(path.join(root, asset)))
        return route.fulfill({ path: path.join(root, asset) });
      return route.abort();
    });
    const files = fs.readdirSync(dir).filter((f) => f.endsWith('.html'));
    if (!files.length) throw Error('No rendered templates');
    const errors = [];
    for (const file of files) {
      const html = fs.readFileSync(path.join(dir, file), 'utf8');
      if (/jquery-core-js|wc-blocks-style-css|wp-block-library-css/.test(html))
        throw Error('Legacy dependency on ' + file);
      await page.setContent(
        html
          .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '')
          .replace(
            '<head>',
            `<head><meta http-equiv="Content-Security-Policy" content="script-src 'none'; frame-src 'none'">`,
          ),
      );
      if (process.env.JAAM_AXE) await page.evaluate(require('axe-core').source);
      for (const width of [375, 900, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const result = await page.evaluate(async () => {
          await document.fonts.ready;
          return [
            document.documentElement.scrollWidth,
            document.querySelectorAll('main#main').length,
            getComputedStyle(document.body).direction,
            document.styleSheets.length,
          ];
        });
        if (process.env.JAAM_AXE) {
          const issues = await page.evaluate(async () => {
            const report = await window.axe.run({
              runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
            });
            return report.violations.map((rule) => [rule.id, rule.nodes.map((n) => n.target.join(' '))]);
          });
          if (issues.length) errors.push([file, width, issues]);
        }
        if (result[0] > width + 1 || result[1] !== 1 || result[2] !== 'rtl' || !result[3])
          errors.push([file, width, result]);
      }
    }
    if (errors.length) throw Error(JSON.stringify(errors));
    console.log(`${files.length} templates × 3 widths OK: main, RTL, styles, no horizontal overflow`);
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
