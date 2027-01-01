// Standalone regression checks for Frontend JS defects tracked in newbugs.md.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const theme = path.join(__dirname, '../wp-content/themes/jaamstore');
const read = (rel) => fs.readFileSync(path.join(theme, rel), 'utf8');

let checks = 0;
const expect = (cond, msg) => {
  checks++;
  assert.ok(cond, `FAIL: ${msg}`);
};

// High #28: sms-admin.js resets apiKeyAction on new input / login_token, and SmsPage prioritizes non-empty api_key over clear.
const smsAdminJs = read('assets/js/sms-admin.js');
const smsPagePhp = read('inc/Sms/Admin/SmsPage.php');
expect(
  smsAdminJs.includes("apiKeyAction = ''") && /jsms-api-key['"]\)[\s\S]{0,220}apiKeyAction = ''/.test(smsAdminJs),
  'H28: sms-admin.js clears apiKeyAction on #jsms-api-key input'
);
expect(
  smsAdminJs.includes("api('login_token'") && smsPagePhp.indexOf("if ( '' !== $new_token )") < smsPagePhp.indexOf("elseif ( 'clear' === $api_key_action )"),
  'H28: SmsPage prioritizes non-empty api_key over stale api_key_action=clear'
);

// High #29: variations.js clears/restores srcset and sizes when switching variation images.
const varJs = read('assets/js/variations.js');
expect(
  varJs.includes("removeAttribute('srcset')") && varJs.includes("setAttribute('srcset'") && varJs.includes("removeAttribute('sizes')"),
  'H29: variations.js removes/restores srcset and sizes on variation image switch'
);

// High #30: store.js null-guards dialog, panel, mount target, and [low, high] price inputs inside [data-catalog].
const storeJs = read('assets/js/store.js');
expect(
  storeJs.includes('if (dialog?.open) dialog.close();') && storeJs.includes('[low, high].filter(Boolean)'),
  'H30: store.js guards optional catalog dialog/panel/price inputs against TypeError'
);

// High #31: session.js reverts optimistic state on failed write when state restore fails.
const sessionJs = read('assets/js/session.js');
expect(
  sessionJs.includes('function sync(body, rollback)') && sessionJs.includes('publish(rollback)'),
  'H31: session.js rolls back optimistic list mutations when POST sync and restore fail'
);

// High #32: wallet.js loadHistory and sms-admin.js refreshLogs discard stale out-of-order responses.
const walletJs = read('assets/js/wallet.js');
expect(
  walletJs.includes('let historySeq = 0;') && walletJs.includes('if (seq !== historySeq) return;') && walletJs.includes("setAttribute('aria-busy'"),
  'H32: wallet.js guards loadHistory against stale out-of-order responses and sets aria-busy'
);
expect(
  smsAdminJs.includes('let logsSeq = 0;') && smsAdminJs.includes('if (seq !== logsSeq) return;'),
  'H32: sms-admin.js guards refreshLogs against stale out-of-order responses'
);

// High #33: sms-auth.js enforces otpLen length before submit and aborts in-flight requests on edit-phone.
const smsAuthJs = read('assets/js/sms-auth.js');
expect(
  smsAuthJs.includes('if (code.length < otpLen)') && smsAuthJs.includes('reqAbort') && smsAuthJs.includes("err?.name === 'AbortError'"),
  'H33: sms-auth.js validates code.length < otpLen and aborts in-flight requests on edit-phone'
);

// Medium #26: wallet.js guards JSON.parse, checks pay_url protocol / re-enables submit, and guards FileReader onload/onerror.
expect(
  walletJs.includes('try { cfg = JSON.parse(') && walletJs.includes("['http:', 'https:'].includes(") && walletJs.includes('if (pickedFile !== file) return;') && walletJs.includes('reader.onerror'),
  'M26: wallet.js guards config JSON.parse, validates pay_url protocol & re-enables submit, and prevents stale FileReader preview'
);

// Medium #27: session.js avoids leaking raw SyntaxError on non-JSON error responses and drops click-based markLeaving().
expect(
  sessionJs.includes('if (!response.ok) throw Error(data?.message') && sessionJs.includes("beforeunload', markLeaving") && !sessionJs.includes("window.addEventListener('click', (e) => {"),
  'M27: session.js handles non-JSON responses gracefully and moves markLeaving off link click handler'
);

// Medium #28: orders.js & order-admin.js fall back to textarea copy on non-HTTPS and preserve original label across double clicks.
const ordersJs = read('assets/js/orders.js');
const orderAdminJs = read('assets/js/order-admin.js');
expect(
  ordersJs.includes('async function copyText(') && ordersJs.includes("execCommand('copy')") && orderAdminJs.includes('dataset.origLabel') && orderAdminJs.includes('copyTimers'),
  'M28: orders.js has non-HTTPS clipboard fallback and order-admin.js preserves original button label on rapid clicks'
);

// Medium #29: navigation.js & store.js guard URL parsing, rail indices, ArrowDown trigger, and cache owner without leaking guest state.
const navJs = read('assets/js/navigation.js');
expect(
  navJs.includes('try {') && navJs.includes('rail[i]?.classList') && navJs.includes('rail[Number(t.dataset.group)]?.focus()') && navJs.includes('else if (down && triggers.includes(t))') && navJs.includes('user && owner !== user') && storeJs.includes('user && owner !== user'),
  'M29: navigation.js guards new URL/rail indices/ArrowDown and both navigation.js & store.js check user && owner !== user'
);

// Medium #30: attribute-groups.js flushes syncTimer before save() and uses single-pass fmt(); admin-panel.js disables sortable while searching.
const agJs = read('assets/js/attribute-groups.js');
const apJs = read('assets/js/admin-panel.js');
expect(
  agJs.includes('if (syncTimer) {') && agJs.includes('syncAttrOrderFromDom();') && agJs.includes('.replace(/%(\\d+)\\$[ds]|%[ds]/g,') && apJs.includes("sortable('destroy')"),
  'M30: attribute-groups.js flushes pending drag sync & uses single-pass fmt(), admin-panel.js disables sortable during search'
);

// Medium #31: compare.js toggles sticky.inert & adds miniRemove aria-label; variations.js dispatches change on qty update/reset.
const cmpJs = read('assets/js/compare.js');
expect(
  cmpJs.includes('sticky.inert =') && cmpJs.includes("miniRemove.setAttribute('aria-label'") && varJs.includes("new Event('change', { bubbles: true })"),
  'M31: compare.js manages sticky.inert & miniRemove aria-label, variations.js dispatches change on quantity change'
);

// Low #4 (JS polish): sms-admin defer revokeObjectURL & replacer fn, journal.js null-guard & delete paged, main.js dialog[open] copy, session.js guard p.image, admin-panel CSS.escape.
const journalJs = read('assets/js/journal.js');
const mainJs = read('assets/js/main.js');
expect(
  smsAdminJs.includes('setTimeout(() => URL.revokeObjectURL(') && smsAdminJs.includes("() => (fn ? fn() : src)") && journalJs.includes("url.searchParams.delete('paged')") && journalJs.includes("const b = document.querySelector('.type-size b');") && mainJs.includes("target.closest('dialog[open]')") && sessionJs.includes('if (p.image) img.src = p.image;') && apJs.includes('CSS.escape(id)'),
  'L4: JS edge-case guards in sms-admin, journal, main, session, and admin-panel'
);

console.log(`${checks} frontend regression checks passed`);
