// Bump the theme SemVer version from a single source of truth (style.css) and sync gettext + CHANGELOG.md.
// Usage: node tools/bump-version.mjs <patch|minor|major|X.Y.Z[-prerelease]>
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SEMVER = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/;

const root = fileURLToPath(new URL('../', import.meta.url));
const themeDir = join(root, 'wp-content/themes/jaamstore');
const target = process.argv[2];

if (!target) {
  console.error('Usage: node tools/bump-version.mjs <patch|minor|major|X.Y.Z[-prerelease]>');
  process.exit(1);
}

const stylePath = join(themeDir, 'style.css');
const styleText = readFileSync(stylePath, 'utf8');
const match = styleText.match(/^(\s*Version:\s*)([^\r\n]+)$/m);
if (!match) throw new Error('Version header not found in style.css');
const current = match[2].trim();
const parsed = current.match(SEMVER);
if (!parsed) throw new Error(`Current version "${current}" is not valid SemVer 2.0.0`);

let next;
const [, maj, min, pat, pre] = parsed;
if (target === 'major') next = `${Number(maj) + 1}.0.0`;
else if (target === 'minor') next = `${maj}.${Number(min) + 1}.0`;
else if (target === 'patch') next = pre ? `${maj}.${min}.${pat}` : `${maj}.${min}.${Number(pat) + 1}`;
else if (SEMVER.test(target)) next = target;
else {
  console.error(`Invalid target version or bump kind: "${target}"`);
  process.exit(1);
}

function findPython() {
  const bins = process.platform === 'win32' ? ['python', 'python3'] : ['python3', 'python'];
  for (const bin of bins) {
    try {
      execFileSync(bin, ['-c', 'import sys; assert sys.version_info >= (3, 10)'], { stdio: 'ignore' });
      return bin;
    } catch {
      // Try next candidate.
    }
  }
  throw new Error('Python 3.10+ (python3 or python) is required to regenerate gettext catalogs');
}

const python = findPython();
const poPath = join(themeDir, 'languages/fa_IR.po');
const potPath = join(themeDir, 'languages/jaamstore.pot');
const moPath = join(themeDir, 'languages/fa_IR.mo');
const changelogPath = join(root, 'CHANGELOG.md');

const poText = readFileSync(poPath, 'utf8');
if (!poText.includes('"Project-Id-Version: JaamStore ')) {
  throw new Error('Project-Id-Version header not found in fa_IR.po');
}
const changelogText = readFileSync(changelogPath, 'utf8');
const changelogNorm = changelogText.replace(/\r\n/g, '\n');
const escapedNext = next.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const hasNextSection = new RegExp(`^## \\[${escapedNext}\\]`, 'm').test(changelogNorm);
const unreleased = /^## \[Unreleased\]\n([\s\S]*?)(?=^## \[|$(?![\s\S]))/m;
if (!hasNextSection && !unreleased.test(changelogNorm)) {
  throw new Error('CHANGELOG.md is missing an "## [Unreleased]" section');
}

// Snapshot files before mutating so a failed catalog rebuild leaves the repo untouched.
const backups = [
  [stylePath, readFileSync(stylePath)],
  [poPath, readFileSync(poPath)],
  [potPath, readFileSync(potPath)],
  [moPath, readFileSync(moPath)],
  [changelogPath, readFileSync(changelogPath)],
];

try {
  // 1. Update style.css (Single Source of Truth).
  writeFileSync(stylePath, styleText.replace(/^(\s*Version:\s*)([^\r\n]+)$/m, `$1${next}`), 'utf8');

  // 2. Sync Project-Id-Version in fa_IR.po.
  writeFileSync(
    poPath,
    poText.replace(/"Project-Id-Version:\s*JaamStore\s+[^"\\]+\\n"/, `"Project-Id-Version: JaamStore ${next}\\n"`),
    'utf8',
  );

  // 3. Regenerate jaamstore.pot from style.css and recompile fa_IR.mo from fa_IR.po.
  execFileSync(python, [join(root, 'tools/theme-pot.py')], { cwd: root, stdio: 'inherit' });
  execFileSync(python, [join(root, 'tools/compile-mo.py')], { cwd: root, stdio: 'inherit' });

  // 4. Promote [Unreleased] in CHANGELOG.md when needed.
  if (!hasNextSection) {
    const today = new Date().toISOString().slice(0, 10);
    const updated = changelogNorm.replace(unreleased, (_, body) => {
      const trimmed = body.trim();
      const notes = trimmed || '### Changed\n- Summarize release changes here before tagging.';
      return `## [Unreleased]\n\n## [${next}] - ${today}\n\n${notes}\n\n`;
    });
    writeFileSync(changelogPath, updated, 'utf8');
  }
} catch (error) {
  for (const [file, content] of backups) {
    writeFileSync(file, content);
  }
  throw error;
}

console.log(`\nBumped JaamStore theme: ${current} -> ${next}`);
console.log('Next steps:');
console.log(`  1. Review CHANGELOG.md for [${next}]`);
console.log('  2. Copy updated style.css and languages/* to the live site if testing locally');
console.log(`  3. git add -- wp-content/themes/jaamstore/style.css wp-content/themes/jaamstore/languages CHANGELOG.md && git commit -m "Release v${next}"`);
console.log(`  4. git tag -a v${next} -m "JaamStore v${next}"`);
console.log('  5. git push origin main --follow-tags');
