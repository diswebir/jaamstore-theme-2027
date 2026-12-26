const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');
const tick = () => new Promise(resolve => setImmediate(resolve));
const source = fs.readFileSync('wp-content/themes/jaamstore/assets/js/session.js', 'utf8');
const { window: w } = new JSDOM('<div id="jaam-api" data-user="1" data-api="/api/"></div>', {
  url: 'https://store.test/', runScripts: 'outside-only',
});
const snapshot = ids => ({ favorites: ids.map(id => ({ id })), compare: [], cart: [] });
const response = ids => ({ ok: true, json: async () => snapshot(ids) });
const writes = [];
let reads = 0, resolveRecovery;
w.fetch = async (_, options) => {
  if (options.body) {
    const { favorites } = JSON.parse(options.body);
    writes.push(favorites);
    if (writes.length === 2) throw Error('offline');
    return response(favorites);
  }
  if (++reads === 1) throw Error('initial outage');
  if (reads === 2) return response([1]);
  return new Promise(resolve => { resolveRecovery = resolve; });
};
(async () => {
  w.eval(source);
  await tick();
  const J = w.jaam;
  J.toggle('favorites', { id: 2 });
  await tick();
  assert.deepEqual(writes, [[1, 2]], 'retry hydration before replacing an account list');
  J.toggle('favorites', { id: 3 });
  await tick();
  J.toggle('favorites', { id: 4 });
  const seen = [];
  w.addEventListener('jaam:render', () => seen.push(J.data.favorites.length));
  resolveRecovery(response([1]));
  await tick();
  assert.deepEqual(seen, [4], 'late recovery must not overwrite a newer edit');
  const key = 'jaam-store-v1';
  for (const newValue of [JSON.stringify(snapshot([2,2])), JSON.stringify({...snapshot([]),compare:snapshot([1,2,3,4,5]).favorites}), 'null', '{}', '{"favorites":[null],"compare":[],"cart":[]}']) {
    w.localStorage.setItem(key, newValue);
    w.dispatchEvent(new w.StorageEvent('storage', { key, newValue }));
    assert.equal(J.data.favorites.length, 4, 'invalid storage event ignored');
  }
  let refreshes = 0;
  w.addEventListener('jaam:store', () => refreshes++);
  const newValue = JSON.stringify(snapshot([5]));
  w.localStorage.setItem(key, newValue);
  w.dispatchEvent(new w.StorageEvent('storage', { key, newValue }));
  assert.equal(refreshes, 1, 'notify cards after accepting a valid cross-tab update');
  assert.equal(J.data.favorites[0].id, 5);
  assert.equal(J.link({ title: 'x', url: 'http://[' }).hasAttribute('href'), false);
  const { window: guest } = new JSDOM('<div id="jaam-api" data-user="0" data-api="/api/"></div>', {
    url: 'https://store.test/', runScripts: 'outside-only',
  });
  guest.localStorage.setItem(key, JSON.stringify({ compare: [null, {}, ...snapshot([1,1,2,3,4,5]).favorites] }));
  let migrated;
  guest.fetch = async (_, options) => { migrated = JSON.parse(options.body); return response([]); };
  guest.eval(source);
  await tick();
  assert.deepEqual(migrated, { compare: [1,2,3,4] });
  guest.close();
  const {window: slow} = new JSDOM('<div id="jaam-api" data-user="1" data-api="/api/"></div>', {
    url:'https://store.test/', runScripts:'outside-only',
  });
  let calls = 0;
  slow.fetch = async (_, options) => {
    if (++calls === 1) throw Error('offline');
    return response(options.body ? JSON.parse(options.body).favorites : [1]);
  };
  slow.eval(source);
  slow.jaam.toggle('favorites', {id:2});
  await tick();
  assert.equal(calls, 3);
  assert.deepEqual(Array.from(slow.jaam.data.favorites, p => p.id), [1,2]);
  slow.close();
  // Navigation-aborted GET and POST must not toast raw browser NetworkError messages.
  const { window: nav } = new JSDOM('<div id="jaam-api" data-user="1" data-api="/api/"></div><a id="next" href="/faq/">FAQ</a><a id="hash" href="#">Top</a>', {
    url: 'https://store.test/', runScripts: 'outside-only',
  });
  const toasts = [];
  nav.document.addEventListener('jaam:toast', e => toasts.push(e.detail));
  let navCalls = 0, abortWrite, failWrite = false, midBody = false;
  nav.fetch = async (_, options) => {
    navCalls++;
    if (options.body) {
      if (abortWrite) return new Promise((_, reject) => { abortWrite = reject; });
      if (failWrite) throw new nav.TypeError('NetworkError when attempting to fetch resource.');
      return response(JSON.parse(options.body).favorites);
    }
    if (midBody) return { ok: true, json: async () => { throw new nav.TypeError('NetworkError when attempting to fetch resource.'); } };
    if (navCalls === 1) throw new nav.TypeError('NetworkError when attempting to fetch resource.');
    return response([1]);
  };
  nav.eval(source);
  nav.addEventListener('click', e => e.preventDefault());
  await tick();
  assert.deepEqual(toasts, [], 'initial background NetworkError must stay silent');
  midBody = true;
  await nav.jaam.sync();
  assert.deepEqual(toasts, [], 'mid-body TypeError on background GET must stay silent');
  midBody = false;
  nav.jaam.toggle('favorites', { id: 2 });
  await tick();
  assert.deepEqual(toasts, ['علاقه‌مندی‌ها · اضافه شد']);
  toasts.length = 0;
  // Offline write while staying on page shows a Persian message instead of raw English NetworkError.
  failWrite = true;
  const callsBeforeOffline = navCalls;
  nav.jaam.toggle('favorites', { id: 3 });
  await tick();
  assert.deepEqual(toasts, ['علاقه‌مندی‌ها · اضافه شد', 'ارتباط برقرار نشد']);
  assert.equal(navCalls, callsBeforeOffline + 2, 'recovery GET runs while user remains on page');
  failWrite = false;
  toasts.length = 0;
  // Hash link click does not suppress subsequent write error toast.
  nav.document.getElementById('hash').click();
  failWrite = true;
  nav.jaam.toggle('favorites', { id: 4 });
  await tick();
  assert.equal(toasts[1], 'ارتباط برقرار نشد');
  failWrite = false;
  toasts.length = 0;
  // Navigating via internal link suppresses aborted POST error toast and recovery GET.
  abortWrite = true;
  const callsBeforeNav = navCalls;
  nav.jaam.toggle('favorites', { id: 5 });
  await tick();
  nav.document.getElementById('next').click();
  abortWrite(new nav.TypeError('NetworkError when attempting to fetch resource.'));
  abortWrite = null;
  await tick();
  assert.deepEqual(toasts, ['علاقه‌مندی‌ها · اضافه شد'], 'no error toast after navigating away');
  assert.equal(navCalls, callsBeforeNav + 1, 'no recovery GET after navigating away');
  // Returning via bfcache resets unloading state and re-syncs cleanly.
  toasts.length = 0;
  nav.dispatchEvent(new nav.PageTransitionEvent('pageshow', { persisted: true }));
  await tick();
  failWrite = true;
  nav.jaam.toggle('favorites', { id: 6 });
  await tick();
  assert.equal(toasts[1], 'ارتباط برقرار نشد');
  // Navigating via pagehide suppresses aborted write error toast too.
  toasts.length = 0;
  failWrite = false;
  abortWrite = true;
  nav.jaam.toggle('favorites', { id: 7 });
  await tick();
  nav.dispatchEvent(new nav.PageTransitionEvent('pagehide', { persisted: true }));
  abortWrite(new nav.TypeError('NetworkError when attempting to fetch resource.'));
  abortWrite = null;
  await tick();
  assert.deepEqual(toasts, ['علاقه‌مندی‌ها · اضافه شد'], 'no error toast after pagehide');
  nav.close();
  console.log('Session hydration, delayed recovery, malformed storage and links OK');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => w.close());
