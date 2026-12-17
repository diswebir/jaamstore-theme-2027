#!/usr/bin/env node
// Coverage gate (00/06 §7, fix round 3): thresholds are meaningless on an
// empty denominator, so this checker FAILS when the measured set is empty
// instead of letting "All files 0%" pass green. Governing thresholds:
// lines >= 80 and branches >= 70 (sensitive modules >= 90 lines, enforced
// per-glob in vitest.config.mjs / by the phase-1 PHP suite config).
// Phase 1 has landed (production JS/PHP denominators are non-empty), so
// the stale "until phase 1" exception is closed: the `coverage` CI job
// blocks inside itself on every run, and adding it to the branch-
// protection required checks is the owner G0 activation step (wiring in
// .github/workflows/plan-consistency.yml, activation outside the repo).
// Audit r3 QA: a PHP report with conditionals=0 is a broken/empty branch
// denominator and FAILS here — it used to pass silently.
// Usage:
//   node scripts/check-coverage.mjs --js coverage/js/coverage-summary.json
//   node scripts/check-coverage.mjs --php coverage/php/clover.xml
// Both flags may be given; every given report must pass.
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

export const THRESHOLDS = { lines: 80, branches: 70 };

export function evaluateJsSummary(summary) {
  const total = summary?.total;
  if (!total) return ['JS coverage summary has no total (empty denominator)'];
  const failures = [];
  for (const metric of ['lines', 'branches']) {
    const m = total[metric];
    if (!m || !m.total) {
      failures.push(`JS coverage ${metric}: denominator is empty (0 measured)`);
    } else if (m.pct < THRESHOLDS[metric]) {
      failures.push(`JS coverage ${metric}: ${m.pct}% < ${THRESHOLDS[metric]}%`);
    }
  }
  return failures;
}

export function evaluatePhpClover(cloverXml) {
  // Clover project metrics: <metrics ... statements="N" coveredstatements="M"
  // conditionals="N" coveredconditionals="M" .../> on the <project> element.
  const project = cloverXml.match(/<project[^>]*>[\s\S]*?<metrics([^>]*)\/>/);
  if (!project) return ['PHP coverage clover has no project metrics (empty denominator)'];
  const attr = (name) => {
    const m = project[1].match(new RegExp(`${name}="(\\d+)"`));
    return m ? Number(m[1]) : 0;
  };
  const failures = [];
  const statements = attr('statements');
  const covered = attr('coveredstatements');
  if (!statements) {
    failures.push('PHP coverage lines: denominator is empty (0 measured statements)');
  } else if ((covered / statements) * 100 < THRESHOLDS.lines) {
    failures.push(`PHP coverage lines: ${((covered / statements) * 100).toFixed(1)}% < ${THRESHOLDS.lines}%`);
  }
  const conditionals = attr('conditionals');
  const coveredConditionals = attr('coveredconditionals');
  if (!conditionals) {
    failures.push('PHP coverage branches: denominator is empty (0 measured conditionals)');
  } else if ((coveredConditionals / conditionals) * 100 < THRESHOLDS.branches) {
    failures.push(`PHP coverage branches: ${((coveredConditionals / conditionals) * 100).toFixed(1)}% < ${THRESHOLDS.branches}%`);
  }
  return failures;
}

export function parseArgs(argv) {
  const out = {};
  for (let i = 0; i < argv.length; i += 1) {
    if (argv[i] === '--js') out.js = argv[i + 1];
    if (argv[i] === '--php') out.php = argv[i + 1];
  }
  return out;
}

export async function main(argv = process.argv.slice(2), {
  readFileImpl = readFile,
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  const { js, php } = parseArgs(argv);
  if (!js && !php) {
    errorLog('FAIL usage: check-coverage.mjs --js <summary.json> [--php <clover.xml>]');
    return 1;
  }
  try {
    const failures = [];
    if (js) failures.push(...evaluateJsSummary(JSON.parse(await readFileImpl(js, 'utf8'))));
    if (php) failures.push(...evaluatePhpClover(await readFileImpl(php, 'utf8')));
    if (failures.length) {
      for (const f of failures) errorLog(`FAIL ${f}`);
      return 1;
    }
  } catch (e) {
    errorLog(`FAIL ${e.message}`);
    return 1;
  }
  log('coverage gate: denominator non-empty and thresholds met');
  return 0;
}

/* v8 ignore next 3 -- CLI entry guard; main() itself is unit-tested */
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  process.exitCode = await main();
}
