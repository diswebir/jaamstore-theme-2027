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
  const source = 'assets/js/admin-panel.js';
  const hash = require('node:crypto').createHash('md5').update(source).digest('hex');
  const json = `fa_IR-${hash}.json`;
  const languages = ['fa_IR.po','fa_IR.mo',json,'jaamstore-'+json];
  const realTheme = 'wp-content/themes/jaamstore';
  for (const file of languages) fs.copyFileSync(path.join(realTheme,'languages',file),path.join(theme,'languages',file));
  fs.writeFileSync(path.join(theme,'languages','private.json'),'{}');
  const build = () => execFileSync(process.execPath, [builder], { stdio:'pipe' });
  build();
  const archive = fs.readFileSync(output);
  const files = execFileSync('unzip', ['-Z1',output], { encoding:'utf8' }).trim().split('\n');
  assert.equal(files.length,5+languages.length);
  for (const file of languages) assert.ok(files.includes('jaamstore/languages/'+file));
  const read = file => execFileSync('unzip',['-p',output,'jaamstore/languages/'+file],{encoding:'utf8'});
  assert.equal(read(json),read('jaamstore-'+json));
  const catalog = JSON.parse(read(json));
  assert.equal(catalog.source,source);
  const strings = catalog.locale_data.messages;
  assert.equal(strings[''].lang,'fa_IR');
  const js = fs.readFileSync(path.join(realTheme,source),'utf8');
  const ids = new Set([...js.matchAll(/__\(\s*['"]([^'"]+)['"]\s*,\s*['"]jaamstore['"]\s*\)/g)].map(m=>m[1]));
  assert.ok(ids.size>=26);
  assert.equal(Object.keys(strings).length,ids.size+1);
  for (const id of ids) assert.ok(Array.isArray(strings[id]) && strings[id][0]?.trim(), id);
  console.log(`${ids.size} admin messages verified inside ZIP`);
  assert.ok(files.includes('jaamstore/assets/LICENSE-lucide'));
  fs.truncateSync(path.join(theme,'index.php'));
  assert.throws(build, /Missing theme file/);
  assert.deepEqual(fs.readFileSync(output),archive);
  fs.unlinkSync(path.join(theme,'index.php'));
  assert.throws(build, /Missing theme file/);
  assert.deepEqual(fs.readFileSync(output),archive);
  console.log('Package filtering, required files and preservation of the previous archive OK');

  // Verify the optional companion plugin package builder with the same isolation guarantees.
  const pluginDir = path.join(root, 'wp-content/plugins/jaamstore-orders');
  const pluginBuilder = path.join(root, 'tools/build-plugin-zip.mjs');
  const pluginOutput = path.join(root, 'jaamstore-orders.zip');
  fs.copyFileSync('tools/build-plugin-zip.mjs', pluginBuilder);
  for (const file of ['jaamstore-orders.php','LICENSE','tests/demo.php','notes.txt','demo.js.map','.cache/debug.php']) {
    fs.mkdirSync(path.dirname(path.join(pluginDir, file)), { recursive: true });
    fs.writeFileSync(path.join(pluginDir, file), file);
  }
  const buildPlugin = () => execFileSync(process.execPath, [pluginBuilder, '--out', pluginOutput], { stdio:'pipe' });
  buildPlugin();
  const pluginArchive = fs.readFileSync(pluginOutput);
  const pluginFiles = execFileSync('unzip', ['-Z1', pluginOutput], { encoding:'utf8' }).trim().split('\n');
  assert.deepEqual(pluginFiles, ['jaamstore-orders/LICENSE', 'jaamstore-orders/jaamstore-orders.php']);
  fs.truncateSync(path.join(pluginDir, 'jaamstore-orders.php'));
  assert.throws(buildPlugin, /Missing plugin file/);
  assert.deepEqual(fs.readFileSync(pluginOutput), pluginArchive);
  fs.unlinkSync(path.join(pluginDir, 'jaamstore-orders.php'));
  assert.throws(buildPlugin, /Missing plugin file/);
  assert.deepEqual(fs.readFileSync(pluginOutput), pluginArchive);
  console.log('Plugin package filtering, required files and preservation of the previous archive OK');
} finally {
  fs.rmSync(root, { recursive:true, force:true });
}
