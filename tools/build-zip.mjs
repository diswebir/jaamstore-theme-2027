import { execFileSync } from 'node:child_process';
import { rmSync, readdirSync } from 'node:fs';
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
    return entry.isFile() ? [name] : [];
  });
}
rmSync(output, { force: true });
execFileSync('zip', ['-Xq9', output, ...files('jaamstore').sort()], { cwd });
execFileSync('unzip', ['-tq', output]);
console.log(output);
