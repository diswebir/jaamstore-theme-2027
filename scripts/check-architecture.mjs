// Architecture grep gate (00/02 §2/§4, ADR-031, phase-3 fix
// round 1 integration). The governing tree promised this CI
// grep; it did not exist, so the phase-3 module deviation and
// the out-of-place REST registration stayed silent. Rules:
//  1. register_rest_route only in src/Api/RestBootstrap.php.
//  2. Theme (inc/, template-parts/, page-templates/) never
//     touches catalog index tables or Catalog classes; the
//     documented option/filter health contract is the seam.
//  3. Core src/ top-level modules are the governing-tree set
//     (00/02 §3: Session/Orders homes land in phase 6); a new
//     module needs an ADR + tree update in the same PR.
//  4. The four service page templates exist in
//     page-templates/ with Template Name headers (T47: the
//     classic #page_template dropdown renders only then).
//  5. Client JS import graph is acyclic (phase-6 fix round
//     1 item 7): a cycle in assets/js means module direction
//     is broken even when the browser happens to tolerate it.
//  6. PHP module direction for the phase-6 modules (fix
//     round 2 item 19): Session/Api/Orders/Notifications
//     subgraph is acyclic and the three proven back-edges
//     (Session->Api, Orders->Notifications, Orders->Api)
//     never return. Legacy cycles elsewhere in src/ are
//     recorded debt (see fix-round-2/server.md), not
//     silently blessed: this rule only gates the subgraph
//     phase 6 owns, and widening it is phase-8 work.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join, posix, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');

function walk(dir, out = []) {
  if (!existsSync(dir)) return out;
  for (const e of readdirSync(dir, { withFileTypes: true })) {
    const abs = join(dir, e.name);
    if (e.isDirectory()) walk(abs, out);
    else if (e.name.endsWith('.php')) out.push(abs);
  }
  return out;
}


// PHP module edges from every dependency form (fix3 #11):
// use JaamStoreCore\<Module>\Class, namespace import
// use JaamStoreCore\<Module>; (no trailing separator),
// grouped use JaamStoreCore\{<Module>\Class, ...}, fully
// qualified references, and string class names with single
// or escaped double backslashes ('JaamStoreCore\\\\Api\\\\X'
// as written in PHP source). Comments stripped.
export function phpModuleEdges(coreSrc) {
  const edges = new Map();
  const dirs = readdirSync(coreSrc, { withFileTypes: true })
    .filter((e) => e.isDirectory()).map((e) => e.name);
  // PHP class/namespace names are case-insensitive (fix4 #5):
  // canonicalize the module segment against the real dirs.
  const canon = new Map(dirs.map((d) => [d.toLowerCase(), d]));
  for (const mod of dirs) {
    edges.set(mod, new Set());
    for (const file of walk(join(coreSrc, mod))) {
      const text = readFileSync(file, 'utf8')
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/^\s*\/\/.*$/gm, '');
      const add = (dep) => {
        const c = dep && canon.get(dep.toLowerCase());
        if (c && c !== mod) edges.get(mod).add(c);
      };
      for (const m of text.matchAll(
        /JaamStoreCore\\{1,2}([A-Za-z]+)(?:\\{1,2}|[;,\s)'"])/gi)) {
        add(m[1]);
      }
      for (const m of text.matchAll(
        /\buse\s+(?:function\s+|const\s+)?JaamStoreCore\\\{([^}]+)\}/gi)) {
        for (const entry of m[1].split(',')) {
          const dep = entry.trim()
            .replace(/^(?:function|const)\s+/i, '')
            .match(/^([A-Za-z]+)(?:\\|\s|$)/);
          if (dep) add(dep[1]);
        }
      }
    }
  }
  return edges;
}

// Cycles within the given module subset (DFS, path reported).
export function moduleCycles(edges, subset) {
  const cycles = [];
  const visiting = new Set();
  const visited = new Set();
  const dfs = (node, path) => {
    if (visited.has(node)) return;
    if (visiting.has(node)) {
      cycles.push([...path, node]);
      return;
    }
    visiting.add(node);
    for (const dep of edges.get(node) || []) {
      if (subset.includes(dep)) dfs(dep, [...path, node]);
    }
    visiting.delete(node);
    visited.add(node);
  };
  for (const node of subset) dfs(node, []);
  return cycles;
}

// Relative JS import specifiers, every quote style (fix4 #6:
// double-quote/backtick imports escaped the cycle guard).
export function jsImportSpecs(text) {
  const clean = text.replace(/\/\*[\s\S]*?\*\//g, '');
  const re = /(?:from\s*|import\s*\(\s*|import\s+)['"`](\.[^'"`)\s]+)['"`]/g;
  return [...clean.matchAll(re)].map((m) => m[1]);
}

export function checkArchitecture(baseDir = root) {
  const failures = [];
  const rel = (abs) => abs.slice(baseDir.length + 1);
  const coreSrc = join(baseDir, 'wp-content/plugins/jaamstore-core/src');
  const theme = join(baseDir, 'wp-content/themes/jaamstore');

  for (const file of walk(join(baseDir, 'wp-content'))) {
    const text = readFileSync(file, 'utf8');
    if (text.includes('register_rest_route(')
      && !file.endsWith('src/Api/RestBootstrap.php')) {
      failures.push(`${rel(file)}: register_rest_route outside `
        + 'src/Api/RestBootstrap.php (00/02 §4)');
    }
  }

  for (const dir of ['inc', 'template-parts', 'page-templates']) {
    for (const file of walk(join(theme, dir))) {
      const text = readFileSync(file, 'utf8');
      for (const banned of ['jaam_catalog_index', 'jaam_catalog_tokens',
        'jaam_catalog_facets', 'CatalogWiring', 'QueryCollection',
        'CacheCatalog', 'IndexService']) {
        if (text.includes(banned)) {
          failures.push(`${rel(file)}: theme references ${banned}; `
            + 'catalog domain stays in core (00/02 §2)');
        }
      }
    }
  }

  const modules = readdirSync(coreSrc, { withFileTypes: true })
    .filter((e) => e.isDirectory()).map((e) => e.name).sort();
  const canon = ['Api', 'Catalog', 'Media', 'Meta', 'Migration',
    'Notifications', 'Options', 'Orders', 'Pricing', 'Roles',
    'Security', 'Session', 'Support'];
  if (JSON.stringify(modules) !== JSON.stringify(canon)) {
    failures.push(`core src modules ${modules.join(',')} != governing-tree `
      + `canon ${canon.join(',')}; new module needs ADR + 00/02 §3 update`);
  }

  for (const name of ['template-faq.php', 'template-terms.php',
    'template-licenses.php', 'template-contact.php']) {
    const file = join(theme, 'page-templates', name);
    if (!existsSync(file)
      || !readFileSync(file, 'utf8').includes('Template Name:')) {
      failures.push(`page-templates/${name} missing or without `
        + 'Template Name header (T47)');
    }
  }
  // Rule 5: JS import cycles (static + dynamic relative
  // specifiers, query stripped, comments ignored).
  const jsRoot = join(theme, 'assets/js');
  const jsFiles = [];
  const walkJs = (dir) => {
    if (!existsSync(dir)) return;
    for (const e of readdirSync(dir, { withFileTypes: true })) {
      const abs = join(dir, e.name);
      if (e.isDirectory()) walkJs(abs);
      else if (e.name.endsWith('.js')) jsFiles.push(abs);
    }
  };
  walkJs(jsRoot);
  const edges = new Map();
  for (const abs of jsFiles) {
    const relPath = relative(theme, abs).split(sep).join('/');
    const deps = [];
    for (const raw of jsImportSpecs(readFileSync(abs, 'utf8'))) {
      const spec = raw.split(/[?#]/)[0];
      if (!spec.endsWith('.js')) continue;
      deps.push(posix.normalize(
        posix.join(posix.dirname(relPath), spec)));
    }
    edges.set(relPath, deps);
  }
  const visiting = new Set();
  const visited = new Set();
  const dfs = (node, path) => {
    if (visited.has(node)) return;
    if (visiting.has(node)) {
      failures.push(`JS import cycle: ${[...path, node].join(' -> ')}`);
      return;
    }
    visiting.add(node);
    for (const dep of edges.get(node) || []) {
      if (edges.has(dep)) dfs(dep, [...path, node]);
    }
    visiting.delete(node);
    visited.add(node);
  };
  for (const node of edges.keys()) dfs(node, []);

  // Rule 6: PHP direction, phase-6 module subgraph.
  const phpEdges = phpModuleEdges(coreSrc);
  const forbidden = [['Session', 'Api'], ['Orders', 'Notifications'],
    ['Orders', 'Api']];
  for (const [from, to] of forbidden) {
    if (phpEdges.get(from)?.has(to)) {
      failures.push(`PHP module back-edge ${from} -> ${to} `
        + '(phase6 fix2 #19: direction is Session <- Api/Orders, '
        + 'Orders <- Notifications)');
    }
  }
  const phase6 = ['Session', 'Api', 'Orders', 'Notifications'];
  for (const cycle of moduleCycles(phpEdges, phase6)) {
    failures.push(`PHP module cycle: ${cycle.join(' -> ')}`);
  }

  return failures;
}

export function main() {
  const failures = checkArchitecture();
  for (const f of failures) console.error(`FAIL ${f}`);
  if (!failures.length) console.log('architecture grep: clean');
  return failures.length ? 1 : 0;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  process.exit(main());
}
