import { execFileSync } from 'node:child_process';
import { mkdtempSync, renameSync, statSync, rmSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

const root = fileURLToPath(new URL('../', import.meta.url));
const cwd = join(root, 'wp-content/themes');
const output = join(root, 'jaamstore.zip');
function files(directory) {
  return readdirSync(join(cwd, directory), { withFileTypes: true }).flatMap(entry => {
    if (/^(\.|tests?$|tools$|node_modules$|vendor$|src$)|\.(map|log|bak|zip)$/i.test(entry.name)) return [];
    const name = join(directory, entry.name);
    if (entry.isDirectory()) return files(name);
    // Only shipped runtime files and license notices belong in the distribution.
    const runtime = /\.(php|css|js|pot|po|mo|woff2|webp|png|jpe?g|svg)$/i.test(entry.name);
    const license = /^LICENSE(?:-[a-z]+)?$/i.test(entry.name);
    return entry.isFile() && (runtime || license) ? [name] : [];
  });
}
const entries = files('jaamstore').sort();
for (const required of ['style.css', 'index.php', 'functions.php', 'languages/jaamstore.pot']) {
  const name = join('jaamstore', required);
  if (!entries.includes(name) || !statSync(join(cwd, name)).size) throw Error(`Missing theme file: ${required}`);
}
// Stage on the same filesystem so a failed build cannot replace the last good package.
const stage = mkdtempSync(join(root, '.jaam-zip-'));
try {
  const archive = join(stage, 'jaamstore.zip');
  execFileSync('zip', ['-Xq9', archive, ...entries], { cwd });
  execFileSync('unzip', ['-tq', archive]);
  renameSync(archive, output);
} finally {
  rmSync(stage, { recursive: true, force: true });
}
console.log(output);
