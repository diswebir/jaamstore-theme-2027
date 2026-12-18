// ADR-027 growth-cap gate (GW9, phase-2 fix round 5 E;
// GW21 entry added RestDispatchGuard + its five seam
// classes): every file in growth-cap-baseline.json may
// not grow more than maxNetGrowthLines (50) net lines
// over the recorded
// baseline. The cap was broken silently in its birth round
// because nothing measured it; this script + the required CI
// step + the Vitest lock make the next breach loud. Baseline
// updates only at round integration, delta recorded in that
// round's integration report (see growth-cap-baseline.json).
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');

export function countLines(text) {
  if (text === '') return 0;
  const lines = text.split('\n').length;
  return text.endsWith('\n') ? lines - 1 : lines;
}

export function checkGrowthCap(baseDir = root) {
  const baseline = JSON.parse(readFileSync(
    join(baseDir, 'scripts/growth-cap-baseline.json'), 'utf8'));
  const cap = baseline.maxNetGrowthLines;
  const rows = [];
  const failures = [];
  for (const [file, base] of Object.entries(baseline.files)) {
    const current = countLines(readFileSync(join(baseDir, file), 'utf8'));
    const delta = current - base;
    rows.push({ file, base, current, delta });
    if (delta > cap) {
      failures.push(
        `${file}: ${current} lines = baseline ${base} +${delta}, `
        + `over the ADR-027 growth cap (+${cap}); split a seam or `
        + 'record a written ADR-027 exemption before growing it');
    }
  }
  return { rows, failures, cap };
}

export function main() {
  const { rows, failures, cap } = checkGrowthCap();
  for (const r of rows) {
    console.log(
      `growth-cap ${r.file}: baseline ${r.base}, current ${r.current}, `
      + `delta ${r.delta >= 0 ? '+' : ''}${r.delta} (cap +${cap})`);
  }
  for (const f of failures) console.error(`FAIL ${f}`);
  return failures.length ? 1 : 0;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  process.exit(main());
}
