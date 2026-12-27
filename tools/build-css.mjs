// node tools/build-css.mjs — commit the output so installing the theme needs no Node runtime.
import {execFileSync} from 'node:child_process';
import {readFileSync, writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
const cwd = fileURLToPath(new URL('../wp-content/themes/jaamstore/assets/css/', import.meta.url));
const bundles = {base:['fonts','reset','navigation','globals'], catalog:['storefront','shop'],
  content:['content'], compare:['compare'], orders:['orders'], shell:['shell']};
for (const [name,files] of Object.entries(bundles)) {
  const input = files.map(file => readFileSync(`${cwd}${file}.css`, 'utf8')).join('\n');
  const css = execFileSync('npx',['--yes','esbuild@0.28.2','--loader=css','--minify','--charset=utf8'],{cwd,input});
  writeFileSync(`${cwd}${name}.min.css`,css);
  console.log(name,css.length);
}
