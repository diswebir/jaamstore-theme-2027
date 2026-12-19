#!/usr/bin/env node
// Deterministic route CSS bundles (fix round 1, agent B; plan 01/02 §6.2,
// README §7 caps). The delivered front/admin CSS is ONE concatenated,
// conservatively minified bundle per route — never the six separate
// module files — so the gzip budget test measures the exact file the
// browser receives (JS-P1-T23 "actual route output").
//
// Font rule: @font-face must never point at an absent file (404 on every
// page). Both variants are always built:
//   bundle-<route>.css        includes fonts.css (font file present)
//   bundle-<route>-nofont.css excludes fonts.css (font file absent)
// Enqueue.php picks the variant by is_readable(font) at runtime, so
// delivering the owner font file needs no rebuild. The editor bundle
// follows the same rule (no @import of fonts.css when absent).
//
// Deterministic: fixed route/module order, no timestamps; bundle-manifest.json
// carries sha256 + raw/gzip sizes only. Re-running on unchanged input
// produces byte-identical output (asserted in tests).
// Usage: node scripts/build-css-bundles.mjs [--check]
//   --check  rebuild in memory and fail if committed bundles drift.
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, posix } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
export const CSS_DIR = 'wp-content/themes/jaamstore/assets/css';
export const BUNDLE_DIR = `${CSS_DIR}/bundles`;
export const FONT_REL = 'wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2';

/** Base modules on every front route, cascade order (01/02 §6.2). */
export const BASE_MODULES = ['fonts', 'tokens', 'reset', 'globals', 'navigation'];
/** Route -> page module (null = base only). Search is a shop route
 *  (README §7 search row = shop caps; css/js inventories agree). */
export const ROUTES = {
  // product-card rides home/shop bundles (phase 5 E); single/
  // daily CSS is context-conditional in Enqueue::routeStyles.
  home: ['storefront', 'product-card'],
  shop: ['shop', 'product-card'],
  search: ['shop', 'product-card'],
  compare: ['compare'],
  content: ['content'],
  orders: ['orders'],
  base: [],
};
/** Admin panel: fonts + tokens + admin-panel (admin-panel consumes
 *  tokens; 01/02 §6.2 corrected in fix round 1). */
export const ADMIN_MODULES = ['fonts', 'tokens', 'admin-panel'];
/** Editor: fonts + tokens + editor body rules (editor-style.css minus
 *  its @imports, which the bundle inlines conditionally). */
export const EDITOR_MODULES = ['fonts', 'tokens', 'editor-style'];

/** README §7 CSS caps, 1024 reading. Search row = shop row. */
export const CSS_CAPS = {
  home: 19 * 1024, shop: 17 * 1024, search: 17 * 1024,
  compare: 15 * 1024, content: 15 * 1024, orders: 15 * 1024,
  base: 15 * 1024, admin: 10 * 1024,
};
/** README §7 JS caps (theme JS gzip), 1024 reading. */
export const JS_CAPS = {
  home: 20 * 1024, shop: 22 * 1024, search: 22 * 1024,
  compare: 20 * 1024, content: 17 * 1024, orders: 20 * 1024,
  base: 17 * 1024, admin: 18 * 1024,
};
/** Internal allocations (css-inventory, ADR-026): asserted in tests. */
export const ALLOCATIONS = { fonts: 320, tokens: 2600, card: 1024, reset: 1792 };

export function modulesForRoute(route, { fontPresent = true } = {}) {
  const page = ROUTES[route];
  if (page === undefined) throw new Error(`unknown route: ${route}`);
  const mods = [...BASE_MODULES, ...page];
  return fontPresent ? mods : mods.filter((m) => m !== 'fonts');
}
export function modulesForAdmin({ fontPresent = true } = {}) {
  return fontPresent ? [...ADMIN_MODULES] : ADMIN_MODULES.filter((m) => m !== 'fonts');
}
export function modulesForEditor({ fontPresent = true } = {}) {
  return fontPresent ? [...EDITOR_MODULES] : EDITOR_MODULES.filter((m) => m !== 'fonts');
}
export function bundleFileName(name, fontPresent) {
  return `bundle-${name}${fontPresent ? '' : '-nofont'}.css`;
}

/**
 * Conservative minifier: strips comments and collapsible whitespace
 * without touching strings, url(), calc() operator spacing, media-query
 * `and (` spacing, or descendant combinators. Safe for this codebase's
 * CSS (no `content` strings containing comment/brace sequences — the
 * string-aware scanner below protects quoted text regardless).
 */
export function minifyCss(css) {
  let out = '';
  let i = 0;
  while (i < css.length) {
    const ch = css[i];
    if (ch === '"' || ch === "'") { // string: copy verbatim
      let j = i + 1;
      while (j < css.length && css[j] !== ch) { if (css[j] === '\\') j++; j++; }
      out += css.slice(i, j + 1);
      i = j + 1;
    } else if (ch === '/' && css[i + 1] === '*') { // comment: drop
      const end = css.indexOf('*/', i + 2);
      i = end === -1 ? css.length : end + 2;
      out += ' ';
    } else {
      out += ch;
      i++;
    }
  }
  // Collapse whitespace outside strings only: park quoted strings
  // behind placeholders, minify, then restore them byte-for-byte.
  const strings = [];
  out = out.replace(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/g, (m) => {
    strings.push(m);
    return `\u0000${strings.length - 1}\u0000`;
  });
  out = out.replace(/\s+/g, ' ');
  out = out.replace(/ ?([{};,>~]) ?/g, '$1');
  out = out.replace(/: /g, ':'); // declaration + media feature colon
  out = out.replace(/;}/g, '}');
  out = out.replace(/\u0000(\d+)\u0000/g, (_, i) => strings[Number(i)]);
  return out.trim() + '\n';
}

/**
 * Rebase relative asset references from a source module's directory to
 * the bundle's directory (audit r2 SEO §3, audit r3 SEO §2). fonts.css
 * lives in assets/css/ and points at ../fonts/...; copied verbatim into
 * assets/css/bundles/ that resolved to the nonexistent
 * assets/css/fonts/... — so the font-present variant 404'd and the
 * guarded preload was wasted.
 *
 * Every relative reference form CSS allows is rebased, case-insensitively
 * (CSS function/at-rule names are ASCII case-insensitive):
 *   url(../x)  URL("../x")  url('../x')     (quoted ")" inside is kept)
 *   image-set("../x" 1x, url(../y) 2x)     (bare-string and url() forms,
 *                                            incl. -webkit-image-set)
 *   image("../x") / cross-fade("../x" 50%, "../y")  (bare-string forms)
 *   @import "../x.css";  @IMPORT '../x.css' (string form; the url() form
 *                                            is rebased by the url() arm)
 *   @import"../x.css" and the comment-separated form (no-space)
 * A type("image/webp") string inside image-set is a MIME type, never a
 * reference: it is copied byte-for-byte (audit r4 SEO §2 — the old
 * scanner rebased it to type("../image/webp")).
 * Untouched, byte-for-byte: absolute/protocol/data:/fragment URLs,
 * url(var(--x)) and any other functional reference (var()/env()/attr()
 * resolve at use time — rebasing them corrupts the declaration, audit
 * r3), and anything inside comments or ordinary strings (content text
 * that merely mentions url(...) is not a reference).
 * Query/fragment suffixes are preserved.
 */
function rebaseOne(url, fromDir, toDir) {
  const trimmed = url.trim();
  if (!trimmed || /^(?:[a-z][a-z0-9+.-]*:|\/\/|\/|#)/i.test(trimmed)) return null;
  if (/^[a-z-]+\(/i.test(trimmed)) return null; // var(--x), env(...), ...
  const suffixAt = trimmed.search(/[?#]/);
  const pathPart = suffixAt === -1 ? trimmed : trimmed.slice(0, suffixAt);
  const suffix = suffixAt === -1 ? '' : trimmed.slice(suffixAt);
  if (!pathPart) return null;
  const resolved = posix.normalize(posix.join(fromDir, pathPart));
  let rebased = posix.relative(toDir, resolved);
  if (!rebased.startsWith('.')) rebased = `./${rebased}`;
  return rebased + suffix;
}

export function rebaseCssUrls(css, fromDir, toDir) {
  let out = '';
  let i = 0;
  const n = css.length;
  // Index just past the quoted string starting at j (css[j] is the quote).
  const stringEnd = (j) => {
    const quote = css[j];
    let k = j + 1;
    while (k < n && css[k] !== quote) { if (css[k] === '\\') k++; k++; }
    return Math.min(k + 1, n);
  };
  // Parse a url(...) starting at j (the "u"); returns {end, text} with the
  // reference rebased, or null when j is not a well-formed url( token.
  const parseUrl = (j) => {
    let k = j + 4; // past url(
    while (k < n && /\s/.test(css[k])) k++;
    let quote = '';
    let raw = '';
    if (css[k] === '"' || css[k] === "'") {
      quote = css[k];
      const end = stringEnd(k);
      raw = css.slice(k + 1, end - 1);
      k = end;
      while (k < n && /\s/.test(css[k])) k++;
    } else {
      // Unquoted: read to the matching close paren, honouring nested
      // parens so url(var(--x)) is read whole (and left untouched).
      let depth = 1;
      const start = k;
      while (k < n && depth > 0) {
        if (css[k] === '(') depth++;
        else if (css[k] === ')') { depth--; if (depth === 0) break; }
        k++;
      }
      raw = css.slice(start, k);
    }
    if (css[k] !== ')') return null;
    const rebased = rebaseOne(raw, fromDir, toDir);
    if (rebased === null) return { end: k + 1, text: css.slice(j, k + 1) };
    return { end: k + 1, text: `url(${quote}${rebased}${quote})` };
  };
  while (i < n) {
    const ch = css[i];
    if (ch === '/' && css[i + 1] === '*') { // comment: verbatim
      const end = css.indexOf('*/', i + 2);
      const stop = end === -1 ? n : end + 2;
      out += css.slice(i, stop); i = stop; continue;
    }
    if (ch === '"' || ch === "'") { // ordinary string: verbatim
      const stop = stringEnd(i);
      out += css.slice(i, stop); i = stop; continue;
    }
    const rest = css.slice(i, i + 32);
    // @import string form, incl. no-space and comment-separated forms
    // (audit r4 SEO §2): @import"../x.css" and @import/*c*/"../x.css"
    // are valid CSS the old \s+ requirement missed. The separator is
    // preserved byte-for-byte; the url() form falls to the url arm.
    let m = rest.match(/^@import((?:\s|\/\*[\s\S]*?\*\/)*)(["'])/i);
    if (m) {
      const qAt = i + m[0].length - 1;
      const stop = stringEnd(qAt);
      const raw = css.slice(qAt + 1, stop - 1);
      const rebased = rebaseOne(raw, fromDir, toDir);
      out += rebased === null
        ? css.slice(i, stop)
        : `@import${m[1]}${m[2]}${rebased}${m[2]}`;
      i = stop; continue;
    }
    // Bare-string image references: image-set(...) candidates,
    // image("...") and cross-fade("..." ...) (audit r4 SEO §2).
    // Strings inside a nested type(...) are MIME types, not
    // references, and are copied verbatim; url() arms rebase as usual.
    m = rest.match(/^(-webkit-)?(image-set|cross-fade|image)\(/i);
    if (m && !/[\w-]/.test(css[i - 1] || '')) {
      out += m[0]; i += m[0].length;
      let depth = 1;
      while (i < n && depth > 0) {
        const c = css[i];
        if (c === '/' && css[i + 1] === '*') {
          const end = css.indexOf('*/', i + 2);
          const stop = end === -1 ? n : end + 2;
          out += css.slice(i, stop); i = stop; continue;
        }
        const typeMatch = css.slice(i, i + 8).match(/^type\s*\(/i);
        if (typeMatch && !/[\w-]/.test(css[i - 1] || '')) {
          // Copy type(...) verbatim, balanced, strings untouched.
          let d = 0;
          let j = i;
          while (j < n) {
            if (css[j] === '"' || css[j] === "'") { j = stringEnd(j); continue; }
            if (css[j] === '(') d++;
            else if (css[j] === ')') { d--; if (d === 0) { j++; break; } }
            j++;
          }
          out += css.slice(i, j); i = j; continue;
        }
        if (c === '"' || c === "'") {
          const stop = stringEnd(i);
          const raw = css.slice(i + 1, stop - 1);
          const rebased = rebaseOne(raw, fromDir, toDir);
          out += rebased === null ? css.slice(i, stop) : `${c}${rebased}${c}`;
          i = stop; continue;
        }
        if (/^url\(/i.test(css.slice(i, i + 4))) {
          const parsed = parseUrl(i);
          if (parsed) { out += parsed.text; i = parsed.end; continue; }
        }
        if (c === '(') depth++;
        else if (c === ')') depth--;
        out += c; i++;
      }
      continue;
    }
    if (/^url\(/i.test(rest) && !/[\w-]/.test(css[i - 1] || '')) {
      const parsed = parseUrl(i);
      if (parsed) { out += parsed.text; i = parsed.end; continue; }
    }
    out += ch; i++;
  }
  return out;
}

/** Strip @import lines (editor-style imports are inlined by bundling). */
export function stripImports(css) {
  return css.replace(/@import[^;]+;\s*/g, '');
}

export function buildBundle(modules, readModule) {
  const parts = modules.map((m) => {
    const css = readModule(m);
    const inlined = m === 'editor-style' ? stripImports(css) : css;
    // Modules live in CSS_DIR; the bundle lives one level deeper.
    return rebaseCssUrls(inlined, CSS_DIR, BUNDLE_DIR);
  });
  return minifyCss(parts.join('\n'));
}

export const gzipSize = (text) => gzipSync(Buffer.from(text), { level: 9 }).length;
export const sha256 = (text) => createHash('sha256').update(text).digest('hex');

/**
 * Reproducible allocation evidence (fix round 1): every number is
 * recomputed from source by this exact method — no hand-copied sizes.
 * - coreTokens: tokens.css with every `--c-*` declaration line removed
 *   (regex ^\s*--c-[\w-]+:[^;]+;\n), gzip level 9.
 * - minifiedTokens: minifyCss(tokens.css), gzip level 9.
 * - card: globals.css slice from the "/* Product card" marker comment
 *   to the "/* Accessibility" marker comment (exclusive), gzip level 9.
 */
export function allocationEvidence(readModule) {
  const tokens = readModule('tokens');
  const globals = readModule('globals');
  const cardStart = globals.indexOf('/* Product card');
  const cardEnd = globals.indexOf('/* Accessibility');
  if (cardStart === -1 || cardEnd === -1 || cardEnd <= cardStart) {
    throw new Error('card section markers missing in globals.css');
  }
  return {
    fonts: gzipSize(readModule('fonts')),
    tokens: gzipSize(tokens),
    reset: gzipSize(readModule('reset')),
    card: gzipSize(globals.slice(cardStart, cardEnd)),
    coreTokens: gzipSize(tokens.replace(/^\s*--c-[\w-]+:[^;]+;\n/gm, '')),
    minifiedTokens: gzipSize(minifyCss(tokens)),
  };
}

export function buildAll(readModule) {
  const files = new Map(); // fileName -> css text
  const manifest = { bundles: {} };
  const add = (name, modules, fontPresent) => {
    const css = buildBundle(modules, readModule);
    const file = bundleFileName(name, fontPresent);
    files.set(file, css);
    manifest.bundles[file] = {
      route: name, font: fontPresent, modules,
      bytes: Buffer.byteLength(css), gzip: gzipSize(css), sha256: sha256(css),
    };
  };
  for (const route of Object.keys(ROUTES)) {
    add(route, modulesForRoute(route, { fontPresent: true }), true);
    add(route, modulesForRoute(route, { fontPresent: false }), false);
  }
  add('admin', modulesForAdmin({ fontPresent: true }), true);
  add('admin', modulesForAdmin({ fontPresent: false }), false);
  add('editor', modulesForEditor({ fontPresent: true }), true);
  add('editor', modulesForEditor({ fontPresent: false }), false);
  manifest.allocations = allocationEvidence(readModule);
  return { files, manifest };
}

export function main(argv = process.argv.slice(2), {
  rootDir = root,
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  const check = argv.includes('--check');
  const readModule = (m) => readFileSync(join(rootDir, CSS_DIR, `${m}.css`), 'utf8');
  const { files, manifest } = buildAll(readModule);
  const outDir = join(rootDir, BUNDLE_DIR);
  const manifestText = JSON.stringify(manifest, null, 2) + '\n';
  let drift = 0;
  if (!check) mkdirSync(outDir, { recursive: true });
  for (const [file, css] of files) {
    const path = join(outDir, file);
    if (check) {
      if (!existsSync(path) || readFileSync(path, 'utf8') !== css) {
        errorLog(`drift: ${BUNDLE_DIR}/${file} (run npm run build:css)`);
        drift++;
      }
    } else {
      writeFileSync(path, css);
    }
  }
  const manifestPath = join(outDir, 'bundle-manifest.json');
  if (check) {
    if (!existsSync(manifestPath) || readFileSync(manifestPath, 'utf8') !== manifestText) {
      errorLog(`drift: ${BUNDLE_DIR}/bundle-manifest.json (run npm run build:css)`);
      drift++;
    }
    // A stale file (e.g. the pre-rename manifest.json) is drift too:
    // the bundles dir must contain exactly the built set.
    if (existsSync(outDir)) {
      const expected = new Set([...files.keys(), 'bundle-manifest.json']);
      for (const name of readdirSync(outDir)) {
        if (!expected.has(name)) {
          errorLog(`drift: stale ${BUNDLE_DIR}/${name} (remove it)`);
          drift++;
        }
      }
    }
    if (drift) return 1;
    log(`css bundles: ${files.size} files, no drift`);
  } else {
    writeFileSync(manifestPath, manifestText);
    for (const [file, info] of Object.entries(manifest.bundles)) {
      log(`${file}  raw=${info.bytes}  gzip=${info.gzip}`);
    }
    log(`allocations ${JSON.stringify(manifest.allocations)}`);
  }
  return 0;
}

/* v8 ignore next 3 -- CLI entry guard; main() itself is unit-tested */
if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  process.exitCode = main();
}
