// Phase 3 fix D: catalog-health polling in the tools tab.
import { describe, expect, it, vi } from 'vitest';
import { createTools } from '../../wp-content/themes/jaamstore/assets/js/admin-tools.js';

describe('catalog health polling', () => {
  it('polls while running, updates progress, stops on finish', async () => {
    vi.useFakeTimers();
    const progress = { textContent: 'ایندکس کاتالوگ: ۱ از ۶ محصول' };
    const bar = { value: 16 };
    const health = {
      dataset: { jaamHealthRunning: '1' },
      isConnected: true,
      querySelector: (sel) => (sel.includes('progress') ? progress : bar),
    };
    const scope = {
      dataset: {},
      querySelector: (sel) => (sel.includes('catalog-health') ? health : null),
      querySelectorAll: () => [],
    };
    const answers = [
      { ok: true, data: { running: true, percent: 50, progress_text: 'ایندکس کاتالوگ: ۳ از ۶ محصول' } },
      { ok: true, data: { running: false, percent: 100, progress_text: 'ایندکس کاتالوگ: ۶ از ۶ محصول — بازسازی تمام شده است.' } },
    ];
    const post = vi.fn(async () => answers.shift());
    const initTools = createTools({
      doc: {}, strings: {}, confirmPost: async () => {},
      confirmDestructive: async () => true, post,
      showToast: () => {}, revisionToken: () => '',
    });
    initTools(scope);
    await vi.advanceTimersByTimeAsync(5000);
    expect(post).toHaveBeenCalledWith('jaam_panel_catalog_health', {});
    expect(progress.textContent).toContain('۳ از ۶');
    expect(bar.value).toBe(50);
    await vi.advanceTimersByTimeAsync(5000);
    expect(progress.textContent).toContain('تمام شده');
    expect(health.dataset.jaamHealthRunning).toBe('0');
    await vi.advanceTimersByTimeAsync(20000);
    expect(post).toHaveBeenCalledTimes(2);
    vi.useRealTimers();
  });

  it('does not poll when the backfill is not running', async () => {
    vi.useFakeTimers();
    const health = {
      dataset: { jaamHealthRunning: '0' }, isConnected: true,
      querySelector: () => null,
    };
    const scope = {
      dataset: {},
      querySelector: (sel) => (sel.includes('catalog-health') ? health : null),
      querySelectorAll: () => [],
    };
    const post = vi.fn(async () => ({ ok: true, data: {} }));
    createTools({
      doc: {}, strings: {}, confirmPost: async () => {},
      confirmDestructive: async () => true, post,
      showToast: () => {}, revisionToken: () => '',
    })(scope);
    await vi.advanceTimersByTimeAsync(20000);
    expect(post).not.toHaveBeenCalled();
    vi.useRealTimers();
  });
});
