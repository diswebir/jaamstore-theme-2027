// Phase 2 fix round 8 (B): apply-loop terminal errors
// (token_expired/token_consumed and other named server errors)
// never say «press again to continue» — they name the fresh
// preview path and keep the button disabled. Only audit_failed,
// claim_lost and network failures stay press-again retryable.
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { createApplyTools } from '../../wp-content/themes/jaamstore/assets/js/admin-apply.js';

function fakeForm() {
  const button = { disabled: false, focus: vi.fn() };
  const form = {
    action: 'http://127.0.0.1:8080/wp-admin/admin-post.php',
    dataset: {},
    querySelector(sel) {
      if (sel === '[type="submit"]') return button;
      if (sel === '[data-jaam-apply-progress]') return this._status ?? null;
      return null;
    },
    appendChild(el) { this._status = el; },
    _button: button,
  };
  return form;
}

function fakeWin(responses) {
  return {
    FormData: class { set() {} },
    fetch: async () => {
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

async function run(responses) {
  const form = fakeForm();
  const tools = createApplyTools({
    win: fakeWin(responses), doc: fakeDoc(), announce: vi.fn(),
  });
  const result = await tools.applyChunked(form);
  return { form, result, status: form._status.textContent };
}

describe('fix round 8 B: apply terminal error guidance', () => {
  it('token_expired names recovery + fresh preview, button stays disabled', async () => {
    const { form, result, status } = await run([
      { ok: false, data: { ok: false, error: 'token_expired' } },
    ]);
    expect(result).toBe(false);
    expect(status).toContain('مهلت ادامه گذشته است');
    expect(status).toContain('خودکار کامل می‌شود');
    expect(status).toContain('پیش‌نمایش تازه بگیرید');
    expect(status).not.toContain('دوباره بزنید');
    expect(form._button.disabled).toBe(true);
  });

  it('token_consumed names fresh preview, never press-again', async () => {
    const { form, status } = await run([
      { ok: false, data: { ok: false, error: 'token_consumed' } },
    ]);
    expect(status).toContain('قبلاً اعمال شده است');
    expect(status).toContain('پیش‌نمایش تازه بگیرید');
    expect(status).not.toContain('دوباره بزنید');
    expect(form._button.disabled).toBe(true);
  });

  it.each(['token_invalid', 'batch_not_found', 'actor_mismatch',
    'too_many_rows', 'forbidden'])(
    '%s is terminal for this token, not press-again', async (error) => {
      const { form, status } = await run([
        { ok: false, data: { ok: false, error } },
      ]);
      expect(status).toContain('با این دکمه ادامه پیدا نمی‌کند');
      expect(status).toContain('پیش‌نمایش تازه بگیرید');
      expect(status).not.toContain('دوباره بزنید');
      expect(form._button.disabled).toBe(true);
    });

  it('audit_failed stays press-again retryable with button enabled', async () => {
    const { form, status } = await run([
      { ok: false, data: { ok: false, error: 'audit_failed' } },
    ]);
    expect(status).toContain('دوباره بزنید تا ادامه پیدا کند');
    expect(form._button.disabled).toBe(false);
  });

  it('claim_lost after bounded waits stays press-again retryable', async () => {
    const lost = { ok: false, data: { ok: false, error: 'claim_lost' } };
    const { form, status } = await run([lost, lost, lost, lost, lost, lost]);
    expect(status).toContain('دوباره بزنید تا ادامه پیدا کند');
    expect(form._button.disabled).toBe(false);
  });

  it('network failure stays press-again retryable', async () => {
    const { form, status } = await run([new Error('offline')]);
    expect(status).toContain('دوباره بزنید تا ادامه پیدا کند');
    expect(form._button.disabled).toBe(false);
  });

  it('graph budgets hold: initial exact, picker and apply inside caps', () => {
    const js = 'wp-content/themes/jaamstore/assets/js';
    const gzip = (f) => gzipSync(readFileSync(`${js}/${f}`), { level: 9 }).length;
    const initial = gzip('admin-panel.js') + gzip('admin-shared.js')
      + gzip('tinymce-table.js');
    expect(initial).toBe(16857);
    expect(16932 - initial).toBe(75);
    expect(gzip('admin-picker.js')).toBe(2195);
    expect(gzip('admin-picker.js')).toBeLessThanOrEqual(2250);
    expect(gzip('admin-apply.js')).toBe(1498);
    expect(gzip('admin-apply.js')).toBeLessThanOrEqual(1500);
    const session = initial + gzip('admin-price.js') + gzip('admin-picker.js')
      + gzip('admin-tools.js') + gzip('timings-admin.js')
      + gzip('admin-apply.js');
    expect(session).toBe(27147); // phase-3 fix round 2 integration: health fragment swap, trimmed under prior exact
    expect(session).toBeLessThanOrEqual(27282);
  });
});
