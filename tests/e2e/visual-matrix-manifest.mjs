// Visual matrix manifest (fix round 5, audit r5 QA: 567-cell
// matrix unexecuted, no manifest). Single source: the governing
// matrix document plan/00/page-state-matrix.md is parsed here —
// 70 states (57 all-width x9 + 8 desktop x3 + 5 mobile x6 =
// 567 cells) — never hand-copied, so a matrix edit that changes
// the count turns the unit lock red.
//
// RUNNABLE is the honest builder-runnable subset on the current
// tree (phases 1-2 landed; most matrix states belong to phases
// 4-7 templates that do not exist yet). A state enters RUNNABLE
// only when its route renders and its anchor_selector is present
// on the test WP (proven by tests/e2e/visual-matrix.spec.mjs
// against JAAM_VISUAL_BASE_URL); every other state stays in the
// manifest with its owner phase as the reason. CI completes the
// matrix by growing RUNNABLE as each phase lands its templates —
// the spec already iterates all 567 cells and records
// not-runnable cells explicitly instead of skipping silently.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const MATRIX_DOC = join(root, 'plan/00/page-state-matrix.md');

/** Parse the 70 state rows of the governing matrix document. */
export function parseVisualMatrix(text = readFileSync(MATRIX_DOC, 'utf8')) {
  const states = [];
  for (const line of text.split('\n')) {
    const m = line.match(
      /^\| `(V-[ADM]\d+)` \| ([^|]+) \| ([^|]+) \| `[^`]+` \| `([^`]+)` \| ([\d, ]+) \| (\d+) \|/);
    if (!m) continue;
    const widths = m[5].split(',').map((w) => Number(w.trim()));
    states.push({
      id: m[1],
      page: m[2].trim(),
      state: m[3].trim(),
      anchor: m[4],
      widths,
      cells: Number(m[6]),
    });
  }
  return states;
}

/**
 * Builder-runnable subset on the current tree: state id -> route
 * to open on the test WP. Anchor presence is asserted by the
 * spec; a state whose anchor disappears turns the spec red.
 * Filled from the fix-round-5 live run (see
 * plan/phase2-execution/fix-round-5/C.md); states not listed are
 * phase 4-7 templates not yet built.
 */
// Live-probed fix round 5: only body (home) and .empty-state
// (404) anchors exist on the current tree; /shop/ renders 200
// but .listing-main is a phase-5 template, so V-A08 is NOT
// runnable yet (spec run: 9/9 anchor failures, recorded in C.md).
export const RUNNABLE = {
  'V-A01': '/',
  'V-A47': '/no-such-page-fixture/',
};

/** Full 567-cell manifest with runnable flags. */
export function visualManifest() {
  const states = parseVisualMatrix();
  const cells = [];
  for (const state of states) {
    for (const width of state.widths) {
      cells.push({
        id: state.id,
        page: state.page,
        state: state.state,
        anchor: state.anchor,
        width,
        runnable: Object.hasOwn(RUNNABLE, state.id),
        path: RUNNABLE[state.id] ?? null,
      });
    }
  }
  return { states, cells };
}
