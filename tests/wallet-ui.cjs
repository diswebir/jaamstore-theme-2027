// JSDOM behavioral tests for wallet.js (pretty & plain permalinks, tabs, amount words, card copy) and wallet-admin.js.
const fs = require('node:fs');
const assert = require('node:assert/strict');
const { JSDOM } = require('jsdom');

const walletJs = fs.readFileSync('wp-content/themes/jaamstore/assets/js/wallet.js', 'utf8');
const walletAdminJs = fs.readFileSync('wp-content/themes/jaamstore/assets/js/wallet-admin.js', 'utf8');

function buildWalletHtml(apiBase, config = {}) {
  const cfg = JSON.stringify({ minTopup: 50000, maxTopup: 50000000, maxReceiptMb: 5, ...config });
  return `<!doctype html><html dir="rtl"><body>
    <div id="jaam-api" data-api="${apiBase}" data-nonce="test-nonce"></div>
    <div data-jaam-wallet data-config='${cfg}'>
      <button data-jw-tab="overview" aria-selected="true"></button>
      <button data-jw-tab="topup" aria-selected="false"></button>
      <button data-jw-tab="transfer" aria-selected="false"></button>
      <button data-jw-tab="history" aria-selected="false"></button>
      <div data-jw-pane="overview"></div>
      <div data-jw-pane="topup" hidden>
        <form data-jw-topup-form>
          <input id="jw-topup-amount" value="۵۰۰٬۰۰۰">
          <div data-jw-topup-words></div>
          <div data-jw-chips>
            <button type="button" data-jw-preset="500000"></button>
            <button type="button" data-jw-preset="1000000"></button>
          </div>
          <p data-jw-topup-error hidden></p>
          <button type="submit">پرداخت</button>
        </form>
      </div>
      <div data-jw-pane="transfer" hidden>
        <div data-jw-transfer-unlocked>
          <div data-jw-bank-grid>
            <div class="jw-bank-card is-selected" data-jw-dest="0" aria-checked="true">
              <button type="button" data-copy="6037991199512843">کپی</button>
            </div>
            <div class="jw-bank-card" data-jw-dest="1" aria-checked="false">
              <button type="button" data-copy="6104337700000000">کپی</button>
            </div>
          </div>
          <form data-jw-transfer-form>
            <input type="hidden" data-jw-dest-input value="0">
            <input id="jw-trf-amount" value="250000">
            <div data-jw-trf-words></div>
            <input id="jw-trf-ref" value="REF12345">
            <input id="jw-trf-date" value="1405/10/09 12:00">
            <input id="jw-trf-last4" value="2843">
            <input id="jw-receipt-input" type="file">
            <div data-jw-dropzone><div data-jw-dz-empty></div><div data-jw-dz-preview hidden><img data-jw-dz-img><strong data-jw-dz-name></strong><small data-jw-dz-size></small><button data-jw-dz-remove></button></div></div>
            <p data-jw-trf-error hidden></p>
            <button type="submit">ارسال</button>
          </form>
        </div>
        <div data-jw-transfer-locked hidden>
          <span data-jw-lk-title></span><span data-jw-lk-amount></span><span data-jw-lk-ref></span>
          <span data-jw-lk-dest></span><span data-jw-lk-date></span>
          <a data-jw-lk-receipt-link hidden><img data-jw-lk-receipt-img></a>
          <button type="button" data-jw-cancel-transfer data-id="77"></button>
        </div>
      </div>
      <div data-jw-pane="history" hidden>
        <button data-jw-filter="all" aria-pressed="true"></button>
        <button data-jw-filter="topup" aria-pressed="false"></button>
        <div data-jw-history-list></div>
        <span data-jw-history-count></span>
        <div data-jw-pager data-page="1" data-pages="1" hidden>
          <button data-jw-page-prev></button>
          <span data-jw-page-info></span>
          <button data-jw-page-next></button>
        </div>
      </div>
    </div>
  </body></html>`;
}

async function flush() {
  await new Promise((r) => setTimeout(r, 10));
}

async function testFrontend(url, apiBase, expectedPrefix, expectPlain) {
  const calls = [];
  const dom = new JSDOM(buildWalletHtml(apiBase), { runScripts: 'outside-only', url });
  const w = dom.window;
  w.fetch = async (reqUrl, opts) => {
    calls.push({ url: String(reqUrl), method: opts?.method || 'GET', body: opts?.body });
    return {
      ok: true,
      json: async () => ({
        history: { items: [], total: 0, page: 1, pages: 1 },
      }),
    };
  };
  w.eval(walletJs);

  // ?tab=topup deep-link activation.
  if (url.includes('tab=topup')) {
    assert.equal(w.document.querySelector('[data-jw-tab="topup"]').getAttribute('aria-selected'), 'true', 'deep link selects topup tab');
    assert.equal(w.document.querySelector('[data-jw-pane="topup"]').hidden, false, 'deep link shows topup pane');
  }

  // Preset chip updates Persian words & min/max error.
  w.document.querySelector('[data-jw-preset="1000000"]').click();
  assert.match(w.document.querySelector('[data-jw-topup-words]').textContent, /یک میلیون تومان/, 'preset updates live Persian words');
  const amtInput = w.document.querySelector('#jw-topup-amount');
  amtInput.value = '1000';
  amtInput.dispatchEvent(new w.Event('input'));
  assert.equal(w.document.querySelector('[data-jw-topup-words]').classList.contains('is-error'), true, 'below-min shows error state');

  // Valid top-up POST URL must have NO double slash.
  w.document.querySelector('[data-jw-preset="1000000"]').click();
  w.document.querySelector('[data-jw-topup-form]').dispatchEvent(new w.Event('submit', { cancelable: true }));
  await flush();
  assert.equal(calls.length, 1);
  assert.equal(calls[0].url, `${expectedPrefix}wallet/topup`, `topup URL exact match for ${apiBase}`);
  assert.ok(!calls[0].url.replace(/^https?:\/\//, '').includes('//'), 'no double slash in topup URL');

  // History GET URL preserves plain rest_route or pretty path cleanly.
  w.document.querySelector('[data-jw-filter="topup"]').click();
  await flush();
  assert.equal(calls.length, 2);
  if (expectPlain) {
    const parsed = new URL(calls[1].url);
    assert.equal(parsed.searchParams.get('rest_route'), '/jaamstore/v1/wallet', 'plain permalink preserves rest_route');
    assert.equal(parsed.searchParams.get('filter'), 'topup', 'plain permalink preserves filter');
    assert.equal(parsed.searchParams.get('page'), '1', 'plain permalink preserves page');
  } else {
    assert.equal(calls[1].url, `${expectedPrefix}wallet?filter=topup&page=1`, 'pretty permalink history URL exact match');
  }

  // Cancel POST URL check.
  w.document.querySelector('[data-jw-cancel-transfer]').click();
  await flush();
  assert.equal(calls.length, 3);
  assert.equal(calls[2].url, `${expectedPrefix}wallet/transfer/cancel`, `cancel URL exact match for ${apiBase}`);

  // Clicking [data-copy] inside bank card 2 MUST NOT switch dest_index!
  const cards = [...w.document.querySelectorAll('[data-jw-dest]')];
  cards[1].querySelector('[data-copy]').click();
  assert.equal(w.document.querySelector('[data-jw-dest-input]').value, '0', 'copy button inside bank card does not switch selection');
  cards[1].click();
  assert.equal(w.document.querySelector('[data-jw-dest-input]').value, '1', 'clicking bank card switches selection');
  assert.equal(cards[1].classList.contains('is-selected'), true, 'card 2 visually selected');

  w.close();
}

function testAdmin() {
  const dom = new JSDOM(`<!doctype html><html dir="rtl"><body>
    <button data-wa-approve="12" data-amount="500000"></button>
    <button data-wa-reject="12"></button>
    <button data-wa-adjust="45" data-user-label="علی"></button>
    <dialog id="jaam-wa-approve-dialog" class="jaam-wa-dialog"><form><input id="jaam-wa-approve-id"><input id="jaam-wa-approve-amount"><textarea id="jaam-wa-approve-note">stale</textarea><button type="submit">تأیید</button></form></dialog>
    <dialog id="jaam-wa-reject-dialog" class="jaam-wa-dialog"><form><input id="jaam-wa-reject-id"><textarea id="jaam-wa-reject-reason">stale</textarea><button type="submit">رد</button></form></dialog>
    <dialog id="jaam-wa-adjust-dialog" class="jaam-wa-dialog"><form><input id="jaam-wa-adjust-uid"><p id="jaam-wa-adjust-user"></p><select id="jaam-wa-adjust-dir"><option value="credit">c</option><option value="debit">d</option></select><input id="jaam-wa-adjust-amount" value="999"><textarea id="jaam-wa-adjust-note">stale</textarea><input type="hidden" id="jaam-wa-adjust-idem" value=""><button type="submit">ثبت</button></form></dialog>
  </body></html>`, { runScripts: 'outside-only', url: 'https://example.test/wp-admin/' });
  const w = dom.window;
  w.HTMLDialogElement.prototype.showModal = function () { this.open = true; };
  w.HTMLDialogElement.prototype.close = function () { this.open = false; };
  w.eval(walletAdminJs);

  w.document.querySelector('[data-wa-approve]').click();
  assert.equal(w.document.querySelector('#jaam-wa-approve-note').value, '', 'approve modal clears stale note');

  w.document.querySelector('[data-wa-reject]').click();
  assert.equal(w.document.querySelector('#jaam-wa-reject-reason').value, '', 'reject modal clears stale reason');

  const adjBtn = w.document.querySelector('[data-wa-adjust]');
  w.document.querySelector('#jaam-wa-adjust-dir').value = 'debit';
  adjBtn.click();
  const tok1 = w.document.querySelector('#jaam-wa-adjust-idem').value;
  assert.ok(tok1.length >= 12, 'adjust modal generates idem_token');
  assert.equal(w.document.querySelector('#jaam-wa-adjust-amount').value, '', 'adjust modal clears stale amount');
  assert.equal(w.document.querySelector('#jaam-wa-adjust-note').value, '', 'adjust modal clears stale note');
  assert.equal(w.document.querySelector('#jaam-wa-adjust-dir').value, 'credit', 'adjust modal resets direction');

  adjBtn.click();
  const tok2 = w.document.querySelector('#jaam-wa-adjust-idem').value;
  assert.notEqual(tok1, tok2, 'adjust modal generates fresh idem_token on each open');

  const submitBtn = w.document.querySelector('#jaam-wa-adjust-dialog button[type="submit"]');
  w.document.querySelector('#jaam-wa-adjust-dialog form').dispatchEvent(new w.Event('submit', { cancelable: true, bubbles: true }));
  assert.equal(submitBtn.disabled, true, 'dialog submit button disabled to prevent double-click');
  w.dispatchEvent(new w.Event('pageshow'));
  assert.equal(submitBtn.disabled, false, 'dialog submit button re-enabled on bfcache pageshow');

  w.close();
}

(async () => {
  await testFrontend('https://example.test/my_account/wallet/?tab=topup', 'https://example.test/wp-json/jaamstore/v1/', 'https://example.test/wp-json/jaamstore/v1/', false);
  await testFrontend('https://example.test/?page_id=9&wallet&tab=topup', 'https://example.test/?rest_route=/jaamstore/v1/', 'https://example.test/?rest_route=/jaamstore/v1/', true);
  testAdmin();
  console.log('wallet UI checks passed (pretty + plain permalinks, tabs, amount words, copy, admin modals)');
})().catch((err) => {
  console.error(err);
  process.exit(1);
});
