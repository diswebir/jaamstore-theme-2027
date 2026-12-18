// Phase-2 partials closure, agent A (code): T28/T40 debounced
// preview announcer (never speaks per keystroke) and T34 orb
// file-name derivation. Pure helpers from admin-metabox
// (kept out of admin-shared so the panel graph stays in budget).
import { describe, expect, it } from 'vitest';
import {
  createDebouncedAnnouncer, orbFileName,
} from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';

function fakeTimers() {
  const pending = new Map();
  let next = 1;
  return {
    setTimeout: (fn, ms) => { const id = next++; pending.set(id, { fn, ms }); return id; },
    clearTimeout: (id) => pending.delete(id),
    fireAll: () => { [...pending.values()].forEach(({ fn }) => fn()); pending.clear(); },
    get size() { return pending.size; },
  };
}

describe('createDebouncedAnnouncer (T28/T40)', () => {
  it('typing announces once on pause, with the latest summary', () => {
    const timers = fakeTimers();
    const said = [];
    const a = createDebouncedAnnouncer((m) => said.push(m), timers, 900);
    a.input('پیش‌نمایش: گ');
    a.input('پیش‌نمایش: گو');
    a.input('پیش‌نمایش: گوشی');
    expect(said).toEqual([]); // nothing per keystroke
    expect(timers.size).toBe(1); // re-armed, not stacked
    timers.fireAll();
    expect(said).toEqual(['پیش‌نمایش: گوشی']);
  });

  it('blur/change flush announces immediately and cancels pending', () => {
    const timers = fakeTimers();
    const said = [];
    const a = createDebouncedAnnouncer((m) => said.push(m), timers, 900);
    a.input('پیش‌نمایش: ناتمام');
    a.flush('پیش‌نمایش: کامل');
    expect(said).toEqual(['پیش‌نمایش: کامل']);
    timers.fireAll();
    expect(said).toEqual(['پیش‌نمایش: کامل']); // no duplicate
  });

  it('flush without message announces the pending summary once', () => {
    const timers = fakeTimers();
    const said = [];
    const a = createDebouncedAnnouncer((m) => said.push(m), timers, 900);
    a.flush();
    expect(said).toEqual([]);
    a.input('پیش‌نمایش: مقاله');
    a.flush();
    a.flush();
    expect(said).toEqual(['پیش‌نمایش: مقاله']);
  });
});

describe('orbFileName (T34)', () => {
  it('preset wins, else preview URL basename, query stripped', () => {
    expect(orbFileName('orange.webp', 'https://x.test/a/blue.webp'))
      .toBe('orange.webp');
    expect(orbFileName('', 'https://x.test/uploads/photo-1.webp?ver=3#x'))
      .toBe('photo-1.webp');
    expect(orbFileName('', '')).toBe('');
    expect(orbFileName(null, undefined)).toBe('');
  });
});
