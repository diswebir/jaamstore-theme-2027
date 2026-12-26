// Validate SemVer consistency across theme metadata, gettext catalogs, changelog, and optional Git tag.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SEMVER = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/;

const root = fileURLToPath(new URL('../', import.meta.url));
const themeDir = join(root, 'wp-content/themes/jaamstore');

function fail(message) {
  console.error(`ERROR: ${message}`);
  process.exit(1);
}

function readHeader(file, pattern, label) {
  const content = readFileSync(file, 'utf8');
  const match = content.match(pattern);
  if (!match) fail(`Missing ${label} in ${file}`);
  return match[1].trim();
}

const args = process.argv.slice(2);
const flagValue = (name) => {
  const index = args.indexOf(name);
  if (index < 0) return null;
  const value = args[index + 1];
  if (value === undefined || value === '' || value.startsWith('--')) {
    fail(`Missing value for flag ${name}`);
  }
  return value;
};

const styleVersion = readHeader(join(themeDir, 'style.css'), /^\s*Version:\s*(.+?)\s*$/m, 'Version header');
if (!SEMVER.test(styleVersion)) {
  fail(`style.css Version "${styleVersion}" is not valid SemVer 2.0.0`);
}

const potVersion = readHeader(
  join(themeDir, 'languages/jaamstore.pot'),
  /"Project-Id-Version:\s*JaamStore\s+([^"\\]+)\\n"/,
  'Project-Id-Version',
);
if (potVersion !== styleVersion) {
  fail(`jaamstore.pot Project-Id-Version (${potVersion}) != style.css Version (${styleVersion})`);
}

const poVersion = readHeader(
  join(themeDir, 'languages/fa_IR.po'),
  /"Project-Id-Version:\s*JaamStore\s+([^"\\]+)\\n"/,
  'Project-Id-Version',
);
if (poVersion !== styleVersion) {
  fail(`fa_IR.po Project-Id-Version (${poVersion}) != style.css Version (${styleVersion})`);
}

const pluginVersion = readHeader(
  join(root, 'wp-content/plugins/jaamstore-orders/jaamstore-orders.php'),
  /^\s*\*\s*Version:\s*(.+?)\s*$/m,
  'plugin Version header',
);
if (!SEMVER.test(pluginVersion)) {
  fail(`jaamstore-orders.php Version "${pluginVersion}" is not valid SemVer 2.0.0`);
}

const tagArg = flagValue('--tag');
if (tagArg !== null) {
  const tag = tagArg.replace(/^refs\/tags\//, '');
  const expected = `v${styleVersion}`;
  if (tag !== expected) {
    fail(`Git tag "${tag}" does not match theme version "${expected}"`);
  }
}

const changelog = readFileSync(join(root, 'CHANGELOG.md'), 'utf8').replace(/\r\n/g, '\n');
const escaped = styleVersion.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const sectionRegex = new RegExp(`^## \\[${escaped}\\] - (\\d{4}-\\d{2}-\\d{2})[ \\t]*\\n([\\s\\S]*?)(?=^## \\[|$(?![\\s\\S]))`, 'm');
const notesMatch = changelog.match(sectionRegex);
if (!notesMatch || !notesMatch[2].trim()) {
  fail(`CHANGELOG.md is missing a non-empty "## [${styleVersion}] - YYYY-MM-DD" section`);
}
const [year, month, day] = notesMatch[1].split('-').map(Number);
const parsedDate = new Date(Date.UTC(year, month - 1, day));
if (
  parsedDate.getUTCFullYear() !== year ||
  parsedDate.getUTCMonth() + 1 !== month ||
  parsedDate.getUTCDate() !== day
) {
  fail(`CHANGELOG.md date "${notesMatch[1]}" for [${styleVersion}] is not a valid calendar date`);
}
const notes = notesMatch[2].trim();

if (args.includes('--print')) {
  console.log(styleVersion);
} else if (args.includes('--print-plugin')) {
  console.log(pluginVersion);
} else if (args.includes('--notes')) {
  console.log(notes);
} else if (args.includes('--prerelease')) {
  const parsed = styleVersion.match(SEMVER);
  console.log(parsed[4] ? 'true' : 'false');
} else {
  console.log(
    `Version OK: theme=${styleVersion} plugin=${pluginVersion}` +
      (tagArg !== null ? ` tag=${tagArg.replace(/^refs\/tags\//, '')}` : ''),
  );
}
