import { execFileSync } from 'node:child_process';
import { mkdtempSync, renameSync, statSync, rmSync, readdirSync, mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join, resolve } from 'node:path';
import { createHash } from 'node:crypto';

const hash = createHash('md5').update('assets/js/admin-panel.js').digest('hex');
const translations = ['fa_IR.po', 'fa_IR.mo', `fa_IR-${hash}.json`, `jaamstore-fa_IR-${hash}.json`];
const root = fileURLToPath(new URL('../', import.meta.url));
const cwd = join(root, 'wp-content/themes');

const outIndex = process.argv.indexOf('--out');
let output = join(root, 'jaamstore.zip');
if (outIndex >= 0) {
  const outArg = process.argv[outIndex + 1];
  if (!outArg || outArg.startsWith('--')) {
    throw new Error('Missing output path for --out');
  }
  output = resolve(outArg);
}

function files(directory) {
  return readdirSync(join(cwd, directory), { withFileTypes: true }).flatMap(entry => {
    if (/^(\.|tests?$|tools$|node_modules$|vendor$|src$)|\.(map|log|bak|zip)$/i.test(entry.name)) return [];
    const name = join(directory, entry.name);
    if (entry.isDirectory()) return files(name);
    // Only shipped runtime files and license notices belong in the distribution.
    const runtime = /\.(php|css|js|pot|po|mo|woff2|webp|png|jpe?g|svg)$/i.test(entry.name);
    const license = /^LICENSE(?:-[a-z]+)?$/i.test(entry.name);
    return entry.isFile() && (runtime || license || (directory === join('jaamstore', 'languages') && translations.includes(entry.name))) ? [name.replaceAll('\\', '/')] : [];
  });
}

const entries = files('jaamstore').sort();
for (const required of ['style.css', 'index.php', 'functions.php', 'languages/jaamstore.pot', ...translations.map(file => `languages/${file}`)]) {
  const name = `jaamstore/${required}`;
  if (!entries.includes(name) || !statSync(join(cwd, name)).size) throw Error(`Missing theme file: ${required}`);
}

// Stage on the target filesystem so a failed build cannot replace the last good package.
mkdirSync(dirname(output), { recursive: true });
const stage = mkdtempSync(join(dirname(output), '.jaam-zip-'));
try {
  const archive = join(stage, 'jaamstore.zip');
  execFileSync('zip', ['-Xq9', archive, ...entries], { cwd });
  execFileSync('unzip', ['-tq', archive]);
  renameSync(archive, output);
} finally {
  rmSync(stage, { recursive: true, force: true });
}
console.log(output);
