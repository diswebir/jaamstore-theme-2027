// Isolate the builder from both the real theme tree and the current release archive.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const root = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'jaam-package-'));
const theme = path.join(root, 'wp-content/themes/jaamstore');
const builder = path.join(root, 'tools/build-zip.mjs');
const output = path.join(root, 'jaamstore.zip');
try {
  fs.mkdirSync(path.dirname(builder), { recursive: true });
  fs.copyFileSync('tools/build-zip.mjs', builder);
  for (const file of ['style.css','index.php','functions.php','languages/jaamstore.pot','assets/LICENSE-lucide',
    'tests/demo.php','cache.sql','editor.php~','notes.txt','demo.js.map','.cache/debug.php']) {
    fs.mkdirSync(path.dirname(path.join(theme,file)), { recursive: true });
    fs.writeFileSync(path.join(theme,file),file);
  }
  const build = () => execFileSync(process.execPath, [builder], { stdio:'pipe' });
  build();
  const archive = fs.readFileSync(output);
  const files = execFileSync('unzip', ['-Z1',output], { encoding:'utf8' }).trim().split('\n');
  assert.equal(files.length,5);
  assert.ok(files.includes('jaamstore/assets/LICENSE-lucide'));
  fs.truncateSync(path.join(theme,'index.php'));
  assert.throws(build, /Missing theme file/);
  assert.deepEqual(fs.readFileSync(output),archive);
  fs.unlinkSync(path.join(theme,'index.php'));
  assert.throws(build, /Missing theme file/);
  assert.deepEqual(fs.readFileSync(output),archive);
  console.log('Package filtering, required files and preservation of the previous archive OK');
} finally {
  fs.rmSync(root, { recursive:true, force:true });
}
