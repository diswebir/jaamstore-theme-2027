#!/usr/bin/env node
// JS minification (audit r3 SEO §3): the release packager minifies every
// shipped assets/js/**/*.js with the conservative minifier below, so the
// delivered graph no longer spends ~4.2KB gzip (measured by this script,
// `npm run measure:js-minify`) on comments/indentation that phases 4-6
// route entries need. No new dependency: no minifier exists in the tool
// lock (no terser/esbuild/swc in package-lock.json) and adding one is a
// G0 tool-lock change, so this is a comment-strip + whitespace-collapse
// transform only — no identifier mangling, no dead-code removal.
//
// Safety contract (audit r4 architect #2 / SEO #2 — the round-3 scanner
// corrupted valid JS silently, and the corruption only appeared in the
// release package): the scanner is token-aware.
//   - Regex vs division is decided by the previous TOKEN (keywords such
//     as return/typeof/case allow a regex; identifiers, numbers,
//     strings, templates, regexes, `)`, `]`, `++`, `--` force division),
//     so `return /a  b/` keeps its inner spaces and `a / /re/` keeps
//     the division instead of eating the line as a comment.
//   - Template literals are copied byte-for-byte with nesting-aware
//     scanning (`x ${`y /*z*/`} w` survives; the inner comment is
//     template text, not a comment).
//   - A separator is kept wherever merging would change tokens
//     (`a + +b`, `a - -b`, word/word, `/` + `/`, number + `.`), and a
//     newline is kept wherever ASI could matter (`let a=1` / `let b=2`
//     without semicolons, `return\n42`, `a++\nlet`, `a\n++b`).
//   - The packager additionally parse-gates every minified file with
//     `node --check` (module grammar, script fallback) via
//     minifyJsChecked()/assertJsParses() and fails the build loudly
//     instead of shipping corrupt JS. Semantic guard cases for all of
//     the above live in tests/js/fix-round4-b.test.mjs and are
//     EVALUATED, not just string-matched.
// Dev/e2e keep running the readable source graph; the package test
// imports the minified bytes so shipped JS is executed, not merely
// produced.
import { execFileSync } from 'node:child_process';
import { readFile, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';
import { JS_CAPS } from './build-css-bundles.mjs';
import { deriveJsGraph, THEME_ROOT } from './sync-asset-version.mjs';

const REGEX_ALLOWED_KEYWORDS = new Set([
  'return', 'typeof', 'case', 'delete', 'void', 'in', 'instanceof',
  'new', 'do', 'else', 'yield', 'await', 'throw',
]);
const MULTI_OPS = [
  '>>>=', '...', '===', '!==', '**=', '<<=', '>>=', '&&=', '||=', '??=',
  '>>>', '=>', '++', '--', '**', '<<', '>>', '<=', '>=', '==', '!=',
  '&&', '||', '??', '?.', '+=', '-=', '*=', '/=', '%=', '&=', '|=', '^=',
];

function isWordStart(ch) {
  return /[A-Za-z_$]/.test(ch) || ch.charCodeAt(0) >= 0x80;
}
function isWordChar(ch) {
  return /[\w$]/.test(ch) || ch.charCodeAt(0) >= 0x80;
}

// Index just past the quoted string starting at i.
function stringEnd(src, i) {
  const quote = src[i];
  let j = i + 1;
  while (j < src.length && src[j] !== quote) {
    if (src[j] === '\\') j++;
    j++;
  }
  return Math.min(j + 1, src.length);
}

// Index just past the regex literal starting at i (src[i] === '/').
function regexEnd(src, i) {
  let j = i + 1;
  let inClass = false;
  while (j < src.length) {
    const c = src[j];
    if (c === '\\') { j += 2; continue; }
    if (c === '[') inClass = true;
    else if (c === ']') inClass = false;
    else if (c === '/' && !inClass) break;
    else if (c === '\n') break; // unterminated: parse gate will fail loudly
    j++;
  }
  j++; // closing slash
  while (j < src.length && /[a-z]/i.test(src[j])) j++; // flags
  return j;
}

// Index just past the template literal starting at i (src[i] === '`'),
// nesting-aware: ${ ... } expressions may contain strings, comments,
// regexes and nested templates, none of which end the outer literal.
function templateEnd(src, i) {
  let j = i + 1;
  while (j < src.length) {
    const c = src[j];
    if (c === '\\') { j += 2; continue; }
    if (c === '`') return j + 1;
    if (c === '$' && src[j + 1] === '{') {
      j = expressionEnd(src, j + 2);
      continue;
    }
    j++;
  }
  return j;
}

// Index just past the `}` matching a `${` whose expression starts at i.
function expressionEnd(src, i) {
  let depth = 1;
  let j = i;
  let prev = ''; // previous significant char/word, for regex detection
  while (j < src.length && depth > 0) {
    const c = src[j];
    const next = src[j + 1] || '';
    if (c === '/' && next === '/') {
      while (j < src.length && src[j] !== '\n') j++;
      continue;
    }
    if (c === '/' && next === '*') {
      const end = src.indexOf('*/', j + 2);
      j = end === -1 ? src.length : end + 2;
      continue;
    }
    if (c === '"' || c === "'") { j = stringEnd(src, j); prev = c; continue; }
    if (c === '`') { j = templateEnd(src, j); prev = '`'; continue; }
    if (c === '/' && regexAllowedAfter(prev)) { j = regexEnd(src, j); prev = '/'; continue; }
    if (c === '{') depth++;
    else if (c === '}') { depth--; if (depth === 0) return j + 1; }
    if (!/\s/.test(c)) {
      if (isWordStart(c)) {
        let k = j;
        while (k < src.length && isWordChar(src[k])) k++;
        prev = src.slice(j, k);
        j = k;
        continue;
      }
      prev = c;
    }
    j++;
  }
  return j;
}

function regexAllowedAfter(prev) {
  if (!prev) return true;
  if (REGEX_ALLOWED_KEYWORDS.has(prev)) return true;
  // After a value (identifier/number/string/template/regex/`)`/`]`/
  // `++`/`--`) a slash is division. `}` is treated as a value end
  // (object literal); a regex statement right after a block is the
  // one ambiguous case — the packager parse gate fails loudly if
  // that ever mis-scans into invalid output.
  if (/^[\w$]+$/.test(prev)) return false;
  return ![')', ']', '}', '++', '--', '"', "'", '`', '/'].includes(prev);
}

export function minifyJs(source) {
  const src = String(source);
  const n = src.length;
  let out = '';
  let i = 0;
  let prev = null; // { text, kind } of last emitted token
  let sepSpace = false; // whitespace/comment seen since prev token
  let sepNewline = false;

  const emit = (text, kind) => {
    if (prev && (sepSpace || sepNewline)) {
      const before = prev.text.at(-1);
      const after = text[0];
      // ASI: keep the newline when the previous token can end a
      // statement and the next could start/continue one ambiguously.
      const prevEnds = ['word', 'number', 'string', 'template', 'regex']
        .includes(prev.kind) || [')', ']', '}', '++', '--'].includes(prev.text);
      const nextStarts = ['word', 'number', 'string', 'template', 'regex']
        .includes(kind) || ['(', '[', '`', '+', '-', '/', '++', '--'].includes(text)
        || after === '(' || after === '[';
      const prevContinues = ['(', '[', '{', ',', ';', ':', '?', '=>', '.',
        '?.', '&&', '||', '??'].includes(prev.text)
        || (prev.kind === 'op' && !['++', '--', ')', ']', '}'].includes(prev.text));
      const nextContinues = [')', ']', '}', ',', ';', ':', '.', '?.']
        .includes(text) || (kind === 'op' && !['++', '--', '(', '['].includes(text)
          && after !== '+' && after !== '-' && after !== '/');
      if (sepNewline && prevEnds && nextStarts && !prevContinues && !nextContinues) {
        out += '\n';
      } else if (
        (isWordChar(before) && isWordChar(after))
        || (before === '+' && after === '+')
        || (before === '-' && after === '-')
        || (before === '/' && (after === '/' || after === '*'))
        || (before === '<' && after === '!')
        || (/\d/.test(before) && after === '.')
        || ('+-*/%<>=!&|?'.includes(before) && '+-*/%<>=!&|?'.includes(after))
      ) {
        out += ' ';
      }
    }
    out += text;
    prev = { text, kind };
    sepSpace = false;
    sepNewline = false;
  };

  // Hashbang: keep verbatim (never shipped today, cheap to be safe).
  if (src.startsWith('#!')) {
    const nl = src.indexOf('\n');
    const line = nl === -1 ? src : src.slice(0, nl);
    out += line + '\n';
    i = nl === -1 ? n : nl + 1;
    prev = { text: ';', kind: 'op' };
  }

  while (i < n) {
    const ch = src[i];
    const next = src[i + 1] || '';
    if (/\s/.test(ch)) {
      if (ch === '\n') sepNewline = true;
      sepSpace = true;
      i++;
      continue;
    }
    if (ch === '/' && next === '/') {
      while (i < n && src[i] !== '\n') i++;
      sepSpace = true;
      continue;
    }
    if (ch === '/' && next === '*') {
      const end = src.indexOf('*/', i + 2);
      const stop = end === -1 ? n : end + 2;
      if (src.slice(i, stop).includes('\n')) sepNewline = true;
      sepSpace = true;
      i = stop;
      continue;
    }
    if (ch === '"' || ch === "'") {
      const end = stringEnd(src, i);
      emit(src.slice(i, end), 'string');
      i = end;
      continue;
    }
    if (ch === '`') {
      const end = templateEnd(src, i);
      emit(src.slice(i, end), 'template');
      i = end;
      continue;
    }
    if (ch === '/' && regexAllowedAfter(prev?.text || '')) {
      const end = regexEnd(src, i);
      emit(src.slice(i, end), 'regex');
      i = end;
      continue;
    }
    if (isWordStart(ch)) {
      let j = i;
      while (j < n && isWordChar(src[j])) j++;
      emit(src.slice(i, j), 'word');
      i = j;
      continue;
    }
    if (/[0-9]/.test(ch) || (ch === '.' && /[0-9]/.test(next))) {
      let j = i;
      // Consume a numeric literal incl. hex/binary/exponent/separators
      // and a trailing member-access dot only when it is `1..x` form.
      while (j < n && /[\w]/.test(src[j])) j++;
      if (src[j] === '.' && src[j + 1] === '.') j++;
      else if (src[j] === '.' && /[0-9]/.test(src[j + 1] || '')) {
        j++;
        while (j < n && /[\w]/.test(src[j])) j++;
      }
      emit(src.slice(i, j), 'number');
      i = j;
      continue;
    }
    const op = MULTI_OPS.find((o) => src.startsWith(o, i)
      && !(o === '?.' && /[0-9]/.test(src[i + 2] || '')));
    if (op) {
      emit(op, 'op');
      i += op.length;
      continue;
    }
    emit(ch, 'op');
    i++;
  }
  return out.trim() + '\n';
}

/**
 * Parse gate (audit r4 architect #2): minified output must parse
 * before it may ship. Uses the pinned Node's own parser via
 * `node --check` on stdin — module grammar first (front graph),
 * script grammar as fallback (tinymce-table.js). Throws with the
 * file label when neither grammar accepts the bytes.
 */
export function assertJsParses(code, label = 'minified JS') {
  const attempts = [
    ['--input-type=module', '--check', '-'],
    ['--check', '-'],
  ];
  let lastError = null;
  for (const args of attempts) {
    try {
      execFileSync(process.execPath, args, { input: code, stdio: 'pipe' });
      return true;
    } catch (e) {
      lastError = e;
    }
  }
  const detail = String(lastError?.stderr || lastError?.message || '')
    .split('\n').slice(0, 4).join('\n');
  throw new Error(`minified JS does not parse (${label}); refusing to ship:\n${detail}`);
}

export function minifyJsChecked(source, label = 'minified JS') {
  const minified = minifyJs(source);
  assertJsParses(minified, label);
  return minified;
}

export const gzipSize = (text) => gzipSync(Buffer.from(text), { level: 9 }).length;

export async function measureGraph({ themeRoot = THEME_ROOT } = {}) {
  const graph = await deriveJsGraph(themeRoot);
  const rows = [];
  let rawGzip = 0;
  let minGzip = 0;
  for (const rel of graph) {
    const source = await readFile(join(themeRoot, rel), 'utf8');
    const minified = minifyJsChecked(source, rel);
    const row = {
      path: rel,
      rawBytes: Buffer.byteLength(source),
      rawGzip: gzipSize(source),
      minBytes: Buffer.byteLength(minified),
      minGzip: gzipSize(minified),
    };
    rows.push(row);
    rawGzip += row.rawGzip;
    minGzip += row.minGzip;
  }
  const tightestCap = Math.min(...Object.values(JS_CAPS));
  return { rows, rawGzip, minGzip, saving: rawGzip - minGzip, tightestCap };
}

/**
 * Delivered-size manifest (ADR-032): Enqueue charges the JS budget
 * pool by delivered (minified) bytes, so the recorded gzip per
 * graph file is the minified gzip, trusted only while the source
 * file's byte size + sha256 still match (same rule as the CSS
 * bundle manifest). In the release package the JS on disk is
 * already minified, the source hash no longer matches, and
 * Enqueue falls back to gzipping the delivered file itself.
 */
export async function writeJsManifest({ themeRoot = THEME_ROOT } = {}) {
  const { rows } = await measureGraph({ themeRoot });
  const files = {};
  for (const r of rows) {
    const source = await readFile(join(themeRoot, r.path), 'utf8');
    files[r.path] = {
      bytes: r.rawBytes,
      sha256: createHash('sha256').update(source).digest('hex'),
      gzip: r.minGzip,
    };
  }
  const manifest = { files };
  await writeFile(join(themeRoot, 'assets/js/js-manifest.json'),
    JSON.stringify(manifest, null, 2) + '\n');
  return manifest;
}

export async function main(argv = process.argv.slice(2), {
  log = (line) => console.log(line),
} = {}) {
  const { rows, rawGzip, minGzip, saving, tightestCap } = await measureGraph();
  await writeJsManifest();
  log('assets/js/js-manifest.json written (delivered gzip per graph file)');
  for (const r of rows) {
    log(`${r.path} raw=${r.rawBytes} gzip=${r.rawGzip} min=${r.minBytes} minGzip=${r.minGzip}`);
  }
  log(`front JS graph gzip raw=${rawGzip} minified=${minGzip} saving=${saving} `
    + `tightest §7 cap=${tightestCap} headroom raw=${tightestCap - rawGzip}`);
  return 0;
}

/* v8 ignore next 3 -- CLI entry guard; main() itself is unit-tested */
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  process.exitCode = await main();
}
