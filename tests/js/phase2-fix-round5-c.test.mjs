// Phase 2 fix round 5, agent C (perf/QA/tooling):
//  - chunked price-apply continuation loop (admin-apply.js):
//    progress, complete reload, claim_lost bounded wait,
//    honest failure with retryable form (seo-perf §1/QA §5).
//  - check:font wired into the required CI job with hash-pinned
//    tools; build-font.py single-source unicode-range (parsed
//    from fonts.css), upstream sha verified before derive, no
//    overwrite of the shipped font before the gate (audit r5 QA).
//  - visual matrix manifest: 70 states / 567 cells parsed from
//    the governing document, runnable subset explicit.
//  - metabox wp_enqueue_media capability gate (seo-perf §2).
import { describe, expect, it, vi } from 'vitest';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { createApplyTools } from '../../wp-content/themes/jaamstore/assets/js/admin-apply.js';
import { RUNNABLE, visualManifest } from '../e2e/visual-matrix-manifest.mjs';

const root = process.cwd();
const read = (p) => readFileSync(`${root}/${p}`, 'utf8');

function fakeForm() {
  const status = {
    textContent: '',
    setAttribute() {},
  };
  const button = { disabled: false };
  return {
    action: 'http://127.0.0.1:8080/wp-admin/admin-post.php',
    dataset: {},
    children: [],
    querySelector(sel) {
      if (sel === '[type="submit"]') return button;
      if (sel === '[data-jaam-apply-progress]') return this._status ?? null;
      return null;
    },
    appendChild(el) { this._status = el; this.children.push(el); },
    _button: button,
    _statusEl: status,
  };
}

function fakeWin(responses) {
  const calls = [];
  return {
    calls,
    FormData: class {
      constructor() { this.map = new Map(); }
      set(k, v) { this.map.set(k, v); }
    },
    fetch: async (url, opts) => {
      calls.push({ url, chunk: opts.body.map.get('jaam_apply_chunk') });
      const next = responses.shift();
      if (next instanceof Error) throw next;
      return {
        ok: next.ok,
        json: async () => ({ success: next.ok, data: next.data }),
      };
    },
    setTimeout: (fn) => { fn(); return 0; },
    location: { reload: vi.fn() },
  };
}

const fakeDoc = () => ({
  createElement: () => ({ textContent: '', setAttribute() {} }),
});

describe('fix round 5 C: chunked apply loop', () => {
  it('loops slices with progress until complete, then reloads', async () => {
    const win = fakeWin([
      { ok: true, data: { ok: true, complete: false, progress: { done: 25, total: 60 } } },
      { ok: true, data: { ok: true, complete: false, progress: { done: 50, total: 60 } } },
      { ok: true, data: { ok: true, complete: true, progress: { done: 60, total: 60 } } },
    ]);
    const form = fakeForm();
    const tools = createApplyTools({
      win, doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools.applyChunked(form)).resolves.toBe(true);
    expect(win.calls).toHaveLength(3);
    expect(win.calls.every((c) => c.chunk === '1')).toBe(true);
    expect(win.location.reload).toHaveBeenCalledOnce();
    expect(form._status.textContent).toContain('تمام شد');
  });

  it('claim_lost waits bounded times then continues', async () => {
    const win = fakeWin([
      { ok: false, data: { ok: false, error: 'claim_lost' } },
      { ok: true, data: { ok: true, complete: true, progress: { done: 5, total: 5 } } },
    ]);
    const tools = createApplyTools({
      win, doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools.applyChunked(fakeForm())).resolves.toBe(true);
    expect(win.calls).toHaveLength(2);
  });

  it('failure is honest and the form stays retryable', async () => {
    const win = fakeWin([new Error('offline')]);
    const form = fakeForm();
    const toast = vi.fn();
    const tools = createApplyTools({
      win, doc: fakeDoc(), showToast: toast, announce: vi.fn(),
    });
    await expect(tools.applyChunked(form)).resolves.toBe(false);
    expect(form._button.disabled).toBe(false);
    expect(form.dataset.jaamApplyRunning).toBeUndefined();
    expect(form._status.textContent).toContain('کامل نشد');
    expect(toast).not.toHaveBeenCalled(); // r6: no duplicate status+toast
    expect(win.location.reload).not.toHaveBeenCalled();
  });

  it('no fetch is unavailable (native fallback); running is false (r6)', async () => {
    const tools = createApplyTools({
      win: { FormData: class {}, setTimeout: (fn) => fn() },
      doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools.applyChunked(fakeForm())).resolves.toBe('unavailable');
    const win = fakeWin([]);
    const running = fakeForm();
    running.dataset.jaamApplyRunning = '1';
    const tools2 = createApplyTools({
      win, doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools2.applyChunked(running)).resolves.toBe(false);
    expect(win.calls).toHaveLength(0);
  });

  it('claim_lost exhausts bounded waits and fails honestly', async () => {
    const lost = { ok: false, data: { ok: false, error: 'claim_lost' } };
    const win = fakeWin([lost, lost, lost, lost, lost, lost, lost]);
    const form = fakeForm();
    const tools = createApplyTools({
      win, doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools.applyChunked(form)).resolves.toBe(false);
    expect(win.calls).toHaveLength(6); // initial + 5 waits, then fail
    expect(form._button.disabled).toBe(false);
  });

  it('existing progress element is reused; missing progress counts as 0', async () => {
    const win = fakeWin([
      { ok: true, data: { ok: true, complete: false } },
      { ok: true, data: { ok: true, complete: true } },
    ]);
    const form = fakeForm();
    form._status = { textContent: '', setAttribute() {} };
    const tools = createApplyTools({
      win, doc: fakeDoc(), showToast: vi.fn(), announce: vi.fn(),
    });
    await expect(tools.applyChunked(form)).resolves.toBe(true);
    expect(form.children).toHaveLength(0); // nothing appended
  });

  it('panel confirm routes price apply to the apply chunk', () => {
    const panel = read('wp-content/themes/jaamstore/assets/js/admin-panel.js');
    expect(panel).toContain("import('./admin-apply.js')");
    expect(panel).toContain('jaam_price_apply');
    // Plain-post fallback remains for a failed chunk load.
    expect(panel).toContain('form.submit()');
  });
});

describe('fix round 5 C: font gate in CI + build safety', () => {
  it('required job installs hash-pinned font tools and runs check:font', () => {
    const workflow = read('.github/workflows/plan-consistency.yml');
    // Exact-line lock (audit r6 QA mutation: renaming the step to
    // check:font-mut stayed green under a substring lock). The run
    // line must be exactly this command, exactly once; any suffix
    // or rename turns this red.
    const runLines = workflow.split('\n').map((l) => l.trim());
    expect(runLines.filter((l) => /^(run: )?npm run check:font$/.test(l)))
      .toHaveLength(1);
    expect(workflow).not.toMatch(/check:font-/);
    const pkg = JSON.parse(read('package.json'));
    expect(pkg.scripts['check:font'])
      .toBe('python3 scripts/build-font.py --check');
    expect(workflow).toContain('--require-hashes');
    expect(workflow).toContain('scripts/font-requirements.txt');
    expect(workflow.indexOf('npm run check:font'))
      .toBeGreaterThan(workflow.indexOf('npm ci'));
    const req = read('scripts/font-requirements.txt');
    expect(req).toContain('fonttools==4.46.0');
    expect(req).toContain('brotli==1.1.0');
    expect(req.match(/--hash=sha256:[0-9a-f]{64}/g)).toHaveLength(2);
  });

  it('unicode-range single source is fonts.css, not a script copy', () => {
    const script = read('scripts/build-font.py');
    expect(script).toContain('fonts.css');
    expect(script).toContain('def unicode_ranges');
    // The old hardcoded range table must not come back.
    expect(script).not.toContain('(0x0600, 0x06FF)');
    expect(script).not.toContain('UNICODE_RANGES = [');
  });

  it('derive verifies upstream sha and never overwrites before check', () => {
    const script = read('scripts/build-font.py');
    expect(script).toContain('recorded_sha(readme, "upstream")');
    expect(script).toContain('mkstemp');
    expect(script).toContain('os.replace(tmp, dest)');
    expect(script.indexOf('upstream sha256'))
      .toBeLessThan(script.indexOf('derive(source, tmp)'));
  });

  it('wrong upstream is refused and the shipped font is untouched', () => {
    const fontPath = `${root}/wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2`;
    const before = createHash('sha256').update(readFileSync(fontPath)).digest('hex');
    const run = spawnSync('python3',
      ['scripts/build-font.py', '--source', fontPath],
      { cwd: root, encoding: 'utf8' });
    expect(run.status).toBe(1);
    expect(run.stderr).toContain('upstream sha256');
    const after = createHash('sha256').update(readFileSync(fontPath)).digest('hex');
    expect(after).toBe(before);
  });
});

describe('fix round 5 C: visual matrix manifest', () => {
  it('parses 70 states / 567 cells from the governing document', () => {
    const { states, cells } = visualManifest();
    expect(states).toHaveLength(70);
    expect(cells).toHaveLength(567);
    expect(states.filter((s) => s.cells === 9)).toHaveLength(57);
    expect(states.filter((s) => s.cells === 3)).toHaveLength(8);
    expect(states.filter((s) => s.cells === 6)).toHaveLength(5);
    for (const state of states) {
      expect(state.widths).toHaveLength(state.cells);
      expect(state.anchor.length).toBeGreaterThan(0);
    }
  });

  it('runnable subset is exact-locked: ids, routes, 18 cells, 23 tests', () => {
    // Exact lock (audit r6 QA mutation: deleting V-A47 from
    // RUNNABLE stayed green and --list silently fell 23 -> 14).
    // Shrinking or growing the evidence set must be a deliberate
    // edit of this lock in the same change.
    expect(RUNNABLE).toEqual({
      'V-A01': '/',
      'V-A47': '/no-such-page-fixture/',
    });
    const { cells } = visualManifest();
    const runnable = cells.filter((c) => c.runnable);
    expect(runnable).toHaveLength(18);
    expect(cells.filter((c) => !c.runnable)).toHaveLength(549);
    const widths = [1440, 1160, 960, 959, 730, 650, 390, 364, 320];
    for (const id of ['V-A01', 'V-A47']) {
      expect(runnable.filter((c) => c.id === id).map((c) => c.width))
        .toEqual(widths);
    }
    for (const cell of runnable) expect(cell.path).toBe(RUNNABLE[cell.id]);
    const spec = read('tests/e2e/visual-matrix.spec.mjs');
    expect(spec).toContain('pixelmatch');
    expect(spec).toContain('layout-shift');
    // Playwright --list count: 1 manifest test + 18 runnable cells
    // + 4 font-CLS tests = 23. The CLS cases are parsed from the
    // spec so deleting one also turns this red.
    const clsCases = spec.match(/\['\/(?:shop\/)?', (?:1440|390)\]/g) ?? [];
    expect(clsCases).toHaveLength(4);
    expect(1 + runnable.length + clsCases.length).toBe(23);
  });
});

describe('fix round 5 C: media stack capability gate', () => {
  it('metabox media enqueues only for upload-capable users', () => {
    const metaboxes = read('wp-content/themes/jaamstore/inc/Admin/Metaboxes.php');
    expect(metaboxes).toContain("current_user_can('upload_files')");
    expect(metaboxes).toContain('$canUseMedia && function_exists');
  });
});
