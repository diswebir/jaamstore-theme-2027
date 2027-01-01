(() => {
  'use strict';

  const cfg = window.JaamSmsAdmin;
  const app = document.getElementById('jaam-sms-app');
  if (!cfg || !app) return;

  const state = JSON.parse(JSON.stringify(cfg.settings || {}));
  let apiKeyAction = '';
  let activePatternKey = 'otp_login';

  const toastEl = document.getElementById('jsms-toast');
  let toastTimer = null;
  function toast(message, tone = 'ok') {
    toastEl.textContent = message;
    toastEl.className = 'jsms-toast ' + (tone === 'err' ? 'is-err' : 'is-ok');
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastEl.hidden = true; }, 3400);
  }

  async function api(op, fields = {}) {
    const fd = new FormData();
    fd.append('action', 'jaam_sms_admin');
    fd.append('nonce', cfg.nonce);
    fd.append('op', op);
    Object.entries(fields).forEach(([k, v]) => fd.append(k, String(v)));
    const resp = await fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd });
    const text = await resp.text();
    let data = null;
    try { data = JSON.parse(text); } catch { throw new Error('پاسخ غیرمنتظره از سرور دریافت شد (HTTP ' + resp.status + ').'); }
    if (!resp.ok || !data || !data.success) {
      throw new Error((data && data.data && data.data.message) || 'خطا در ارتباط با سرور.');
    }
    return data.data;
  }

  function draftGatewayFields() {
    const out = {
      base_url: (document.getElementById('jsms-base-url') || {}).value || '',
      from_number: (document.getElementById('jsms-from-number') || {}).value || '',
      provider: (state.gateway && state.gateway.provider) || 'ippanel_edge',
    };
    const keyInp = document.getElementById('jsms-api-key');
    if (keyInp && keyInp.value.trim()) out.api_key = keyInp.value.trim();
    return out;
  }

  const smartVarMap = (name) => {
    const n = String(name || '').toLowerCase();
    if (/otp|code|token|verify/.test(n)) return 'otp_code';
    if (/ttl|expire|time/.test(n)) return 'otp_ttl_seconds';
    if (/track|post|parcel/.test(n)) return 'postal_code';
    if (/carrier|ship/.test(n)) return 'postal_carrier';
    if (/order_id/.test(n)) return 'order_id';
    if (/order|ref/.test(n)) return 'order_code';
    if (/total|price/.test(n)) return 'order_total';
    if (/balance|wallet/.test(n)) return 'balance_after';
    if (/amount|sum/.test(n)) return 'amount';
    if (/product|item/.test(n)) return 'product_title';
    if (/stock|qty/.test(n)) return 'stock_qty';
    if (/status|state/.test(n)) return 'order_status';
    if (/note|reason|comment/.test(n)) return 'note';
    if (/brand|site|shop/.test(n)) return 'brand_name';
    if (/full/.test(n)) return 'full_name';
    if (/name|user|customer/.test(n)) return 'first_name';
    return 'otp_code';
  };

  function markDirty() {
    const note = document.getElementById('jsms-savebar-note');
    if (note) note.textContent = 'تغییرات ذخیره نشده وجود دارد — دکمه «ذخیره تغییرات» را بزنید.';
  }

  // Tab navigation
  app.querySelectorAll('[data-jsms-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.jsmsTab;
      app.querySelectorAll('[data-jsms-tab]').forEach((b) => b.setAttribute('aria-selected', String(b === btn)));
      app.querySelectorAll('[data-jsms-panel]').forEach((p) => { p.hidden = p.dataset.jsmsPanel !== target; });
    });
  });

  // Generic section field binding (input + change for instant Ctrl+S accuracy)
  const syncField = (el) => {
    if (!el.matches('[data-sec][data-key]')) return;
    const sec = el.dataset.sec;
    const key = el.dataset.key;
    state[sec] = state[sec] || {};
    if (el.type === 'checkbox') {
      state[sec][key] = el.checked;
      const wrap = el.closest('.jsms-toggle');
      if (wrap) wrap.classList.toggle('is-checked', el.checked);
    } else if (el.type === 'number') {
      state[sec][key] = Number(el.value || 0);
    } else {
      state[sec][key] = el.value;
    }
    if (sec === 'gateway' && key === 'from_number') {
      const pf = document.getElementById('jsms-preview-from');
      if (pf) pf.textContent = el.value || '+983000505';
    }
    markDirty();
  };
  app.addEventListener('input', (e) => { if (e.target.type !== 'checkbox') syncField(e.target); });
  app.addEventListener('change', (e) => {
    const el = e.target;
    syncField(el);
    if (el.matches('[data-pat-flag][data-pat-key]')) {
      const pk = el.dataset.patKey;
      if (state.patterns && state.patterns[pk]) {
        state.patterns[pk][el.dataset.patFlag] = el.checked;
        markDirty();
      }
    }
    if (el.matches('[data-pat-code]')) {
      const pk = el.dataset.patCode;
      if (state.patterns && state.patterns[pk]) {
        state.patterns[pk].code = el.value.trim();
        if (pk === activePatternKey) document.getElementById('jsms-pat-code').value = el.value.trim();
        markDirty();
      }
    }
  });

  // Provider selection cards
  app.querySelectorAll('.jsms-provider').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.gateway.provider = btn.dataset.provider;
      app.querySelectorAll('.jsms-provider').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
      const foot = document.getElementById('jsms-foot-gw');
      if (foot) foot.textContent = btn.dataset.provider === 'webhook' ? 'وب‌هوک سفارشی' : 'IPPanel Edge v1';
      markDirty();
    });
  });

  // OTP Form Style selector cards (Style 5: island, Style 3: titanium)
  app.querySelectorAll('[data-form-style]').forEach((card) => {
    card.addEventListener('click', () => {
      state.auth = state.auth || {};
      state.auth.form_style = card.dataset.formStyle;
      app.querySelectorAll('[data-form-style]').forEach((c) => c.setAttribute('aria-checked', String(c === card)));
      markDirty();
    });
  });

  // Password reveal
  app.querySelectorAll('[data-toggle-pass]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePass);
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'مخفی' : 'نمایش';
    });
  });

  const clearKeyBtn = document.getElementById('jsms-btn-clear-key');
  const apiKeyInp = document.getElementById('jsms-api-key');
  if (apiKeyInp) {
    apiKeyInp.addEventListener('input', () => {
      if (apiKeyInp.value.trim()) apiKeyAction = '';
    });
  }
  if (clearKeyBtn) {
    clearKeyBtn.addEventListener('click', () => {
      apiKeyAction = 'clear';
      document.getElementById('jsms-api-key').value = '';
      toast('کلید API پس از ذخیره حذف می‌شود.');
      markDirty();
    });
  }

  // Patterns editor
  const patSelect = document.getElementById('jsms-pat-select');
  const patMode = document.getElementById('jsms-pat-mode');
  const patCode = document.getElementById('jsms-pat-code');
  const patBody = document.getElementById('jsms-pat-body');
  const varsBody = document.getElementById('jsms-vars-body');
  const srcTemplate = document.getElementById('jsms-sources-template');
  const previewEl = document.getElementById('jsms-sms-preview');
  const partsEl = document.getElementById('jsms-preview-parts');

  const samplePool = {
    otp_code: () => document.getElementById('jsms-test-sample').value || '48291',
    otp_ttl_seconds: () => String((state.otp && state.otp.ttl_seconds) || 120),
    first_name: () => 'محمد',
    full_name: () => 'محمد کریمی',
    order_code: () => 'JM482910',
    order_id: () => '482910',
    order_total: () => '45,900,000',
    order_status: () => 'در حال پردازش',
    postal_code: () => '49102938471029384',
    postal_carrier: () => 'پست پیشتاز',
    amount: () => '2,500,000',
    balance_after: () => '8,900,000',
    product_title: () => 'Galaxy S26 Ultra',
    stock_qty: () => '2',
    note: () => 'سفارش بسته‌بندی شد',
    brand_name: () => cfg.brandName || 'جم استور',
    site_url: () => window.location.origin,
  };

  function renderPreview() {
    const p = state.patterns[activePatternKey];
    if (!p) return;
    let text = patBody.value || '';
    const map = Object.assign({}, p.vars || {});
    const fallbacks = {
      code: 'otp_code', ttl: 'otp_ttl_seconds', name: 'first_name', order: 'order_code',
      total: 'order_total', tracking: 'postal_code', carrier: 'postal_carrier', amount: 'amount',
      balance: 'balance_after', brand: 'brand_name', product: 'product_title', stock: 'stock_qty',
      status: 'order_status', note: 'note',
    };
    Object.keys(fallbacks).forEach((k) => { if (!map[k]) map[k] = fallbacks[k]; });
    Object.entries(map).forEach(([tok, src]) => {
      const fn = samplePool[src];
      text = text.replaceAll('%' + tok + '%', () => (fn ? fn() : src));
    });
    previewEl.textContent = text;
    const len = text.length;
    const parts = Math.max(1, Math.ceil(len / 70));
    partsEl.textContent = `${len} کاراکتر · ${parts} بخش`;
  }

  function renderVarsRows() {
    const p = state.patterns[activePatternKey];
    const vars = (p && p.vars) || {};
    varsBody.innerHTML = '';
    Object.entries(vars).forEach(([token, source]) => {
      const tr = document.createElement('tr');
      const tdTok = document.createElement('td');
      const inp = document.createElement('input');
      inp.type = 'text';
      inp.className = 'jsms-input mono jsms-input-sm';
      inp.value = token;
      tdTok.appendChild(inp);

      const tdSrc = document.createElement('td');
      const sel = document.createElement('select');
      sel.className = 'jsms-select jsms-input-sm';
      sel.innerHTML = srcTemplate.innerHTML;
      sel.value = source;
      tdSrc.appendChild(sel);

      const tdAct = document.createElement('td');
      const del = document.createElement('button');
      del.type = 'button';
      del.className = 'jsms-btn jsms-btn-sm jsms-btn-danger';
      del.textContent = 'حذف';
      tdAct.appendChild(del);

      const syncVars = () => {
        const next = {};
        varsBody.querySelectorAll('tr').forEach((row) => {
          const k = row.querySelector('input').value.replace(/[^a-zA-Z0-9_]/g, '').trim();
          const v = row.querySelector('select').value;
          if (k) next[k] = v;
        });
        state.patterns[activePatternKey].vars = next;
        renderPreview();
        markDirty();
      };
      inp.addEventListener('input', syncVars);
      sel.addEventListener('change', syncVars);
      del.addEventListener('click', () => { tr.remove(); syncVars(); });

      tr.append(tdTok, tdSrc, tdAct);
      varsBody.appendChild(tr);
    });
  }

  function loadPattern(key) {
    activePatternKey = key;
    const p = state.patterns[key];
    if (!p) return;
    patMode.value = p.mode || 'pattern';
    patCode.value = p.code || '';
    patBody.value = p.body || '';
    renderVarsRows();
    renderPreview();
  }

  patSelect.addEventListener('change', () => loadPattern(patSelect.value));
  patMode.addEventListener('change', () => { state.patterns[activePatternKey].mode = patMode.value; markDirty(); });
  patCode.addEventListener('input', () => {
    const val = patCode.value.trim();
    state.patterns[activePatternKey].code = val;
    const rowInp = app.querySelector(`[data-pat-code="${activePatternKey}"]`);
    if (rowInp) rowInp.value = val;
    markDirty();
  });
  patBody.addEventListener('input', () => { state.patterns[activePatternKey].body = patBody.value; renderPreview(); markDirty(); });
  document.getElementById('jsms-test-sample').addEventListener('input', renderPreview);

  document.getElementById('jsms-var-chips').addEventListener('click', (e) => {
    const chip = e.target.closest('[data-insert]');
    if (!chip) return;
    patBody.value += (patBody.value.endsWith(' ') || patBody.value.endsWith('\n') || !patBody.value ? '' : ' ') + chip.dataset.insert;
    state.patterns[activePatternKey].body = patBody.value;
    renderPreview();
    markDirty();
  });

  document.getElementById('jsms-btn-add-var').addEventListener('click', () => {
    const p = state.patterns[activePatternKey];
    p.vars = p.vars || {};
    let idx = Object.keys(p.vars).length + 1;
    while (p.vars['var' + idx]) idx++;
    p.vars['var' + idx] = 'otp_code';
    renderVarsRows();
    markDirty();
  });

  // Save settings
  document.getElementById('jsms-btn-save').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const payload = JSON.parse(JSON.stringify(state));
      const newKey = document.getElementById('jsms-api-key').value.trim();
      if (newKey) payload.api_key = newKey;
      if (apiKeyAction === 'clear') payload.api_key_action = 'clear';
      const res = await api('save', { payload: JSON.stringify(payload) });
      Object.assign(state, res.settings);
      document.getElementById('jsms-api-key').value = '';
      apiKeyAction = '';
      document.getElementById('jsms-kpi-auth').textContent = res.loginReady ? 'فقط پیامک OTP' : 'ایمیل و گذرواژه';
      const pill = document.getElementById('jsms-auth-pill');
      pill.textContent = res.loginReady ? '● ورود پیامکی فعال است' : '○ حالت پیش‌فرض ایمیل';
      pill.classList.toggle('is-off', !res.loginReady);
      document.getElementById('jsms-dot-auth').classList.toggle('is-warn', !res.loginReady);
      const alertBox = document.getElementById('jsms-alert');
      if (alertBox) alertBox.hidden = !(state.auth && state.auth.enabled && !res.loginReady);
      const keyNote = document.getElementById('jsms-api-key-note');
      if (keyNote) keyNote.textContent = res.hasApiKey ? 'کلید API به‌صورت امن ذخیره شده است.' : 'هنوز کلید API ثبت نشده است.';
      const clr = document.getElementById('jsms-btn-clear-key');
      if (clr) clr.hidden = !res.hasApiKey;
      const keyInp = document.getElementById('jsms-api-key');
      if (keyInp) keyInp.placeholder = res.hasApiKey ? '•••••••• (ذخیره شده — برای تعویض وارد کنید)' : 'توکن یا API Key پنل IPPanel';
      document.getElementById('jsms-savebar-note').textContent = 'همه تغییرات ذخیره شدند.';
      toast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Reset settings
  document.getElementById('jsms-btn-reset').addEventListener('click', async () => {
    if (!window.confirm('تنظیمات پنل پیامک به مقادیر پیش‌فرض بازنشانی شوند؟ (کلید API حفظ می‌شود)')) return;
    try {
      const res = await api('reset');
      Object.assign(state, res.settings);
      toast(res.message);
      setTimeout(() => window.location.reload(), 600);
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  // Test connection & credit (supports unsaved draft URL / token)
  document.getElementById('jsms-btn-test-conn').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await api('test_connection', draftGatewayFields());
      if (typeof res.credit_rial === 'number') {
        const gift = typeof res.gift_rial === 'number' && res.gift_rial > 0 ? ` (+${res.gift_rial.toLocaleString('fa-IR')} هدیه)` : '';
        document.getElementById('jsms-kpi-credit').textContent = res.credit_rial.toLocaleString('fa-IR') + ' ریال' + gift;
      }
      document.getElementById('jsms-dot-gw').classList.remove('is-warn');
      let msg = res.message + (res.user ? ' · حساب: ' + res.user : '');
      let tone = 'ok';
      if (res.send_block || res.document_block) {
        tone = 'err';
        msg += ' — هشدار: ارسال یا مدارک حساب شما در IPPanel مسدود است!';
      }
      toast(msg, tone);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Login for token
  document.getElementById('jsms-btn-login-token').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await api('login_token', Object.assign(draftGatewayFields(), {
        username: document.getElementById('jsms-login-user').value.trim(),
        password: document.getElementById('jsms-login-pass').value,
      }));
      document.getElementById('jsms-login-pass').value = '';
      apiKeyAction = '';
      const keyNote = document.getElementById('jsms-api-key-note');
      if (keyNote) keyNote.textContent = 'کلید API به‌صورت امن ذخیره شده است.';
      const clr = document.getElementById('jsms-btn-clear-key');
      if (clr) clr.hidden = false;
      toast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Fetch sender numbers
  document.getElementById('jsms-btn-fetch-numbers').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await api('fetch_numbers', draftGatewayFields());
      const list = document.getElementById('jsms-numbers-list');
      list.innerHTML = '';
      (res.numbers || []).forEach((item) => {
        const opt = document.createElement('option');
        opt.value = item.number;
        opt.label = item.alias || item.number;
        list.appendChild(opt);
      });
      toast(`${(res.numbers || []).length} خط ارسال از IPPanel Edge دریافت شد.`);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Fetch remote patterns (paginated across all pages)
  document.getElementById('jsms-btn-fetch-patterns').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await api('fetch_patterns', draftGatewayFields());
      const wrap = document.getElementById('jsms-remote-patterns');
      wrap.innerHTML = '';
      (res.patterns || []).forEach((item) => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'jsms-rpat';
        card.innerHTML = `<strong></strong><p></p>`;
        card.querySelector('strong').textContent = `${item.code} (${item.status_fa || item.status})`;
        card.querySelector('p').textContent = item.message;
        card.addEventListener('click', () => {
          patCode.value = item.code;
          patBody.value = item.message || patBody.value;
          state.patterns[activePatternKey].code = item.code;
          state.patterns[activePatternKey].body = patBody.value;
          const rowInp = app.querySelector(`[data-pat-code="${activePatternKey}"]`);
          if (rowInp) rowInp.value = item.code;
          if (Array.isArray(item.variables) && item.variables.length) {
            const nextVars = {};
            item.variables.forEach((v) => {
              if (v && v.name) {
                nextVars[v.name] = (state.patterns[activePatternKey].vars && state.patterns[activePatternKey].vars[v.name]) || smartVarMap(v.name);
              }
            });
            state.patterns[activePatternKey].vars = nextVars;
            renderVarsRows();
          }
          renderPreview();
          markDirty();
          toast('کد پترن و متغیرها به‌صورت هوشمند روی رویداد فعال اعمال شدند.');
        });
        wrap.appendChild(card);
      });
      wrap.hidden = !(res.patterns || []).length;
      toast(`${(res.patterns || []).length} پترن از IPPanel Edge دریافت شد. روی هر پترن کلیک کنید تا اعمال شود.`);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Send live test SMS (supports unsaved draft gateway/pattern/vars!)
  document.getElementById('jsms-btn-send-test').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const p = state.patterns[activePatternKey] || {};
      const res = await api('send_test', Object.assign(draftGatewayFields(), {
        phone: document.getElementById('jsms-test-phone').value.trim(),
        event: activePatternKey,
        sample: document.getElementById('jsms-test-sample').value.trim(),
        pattern_code: patCode.value.trim(),
        pattern_mode: patMode.value,
        pattern_body: patBody.value,
        pattern_vars: JSON.stringify(p.vars || {}),
      }));
      toast(res.message);
      refreshLogs();
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Poll DLR
  document.getElementById('jsms-btn-poll-dlr').addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    btn.disabled = true;
    try {
      const res = await api('poll_dlr');
      toast(res.message);
      refreshLogs();
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Rotate DLR secret
  document.getElementById('jsms-btn-rotate-dlr').addEventListener('click', async () => {
    try {
      const res = await api('rotate_dlr_secret');
      document.getElementById('jsms-dlr-secret').value = res.dlrSecret;
      toast(res.message);
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  // Logs filter
  let logsSeq = 0;
  async function refreshLogs() {
    const seq = ++logsSeq;
    try {
      const res = await api('logs', {
        status: document.getElementById('jsms-log-status').value,
        q: document.getElementById('jsms-log-search').value.trim(),
      });
      if (seq !== logsSeq) return;
      const tbody = document.getElementById('jsms-logs-body');
      tbody.innerHTML = '';
      if (!res.logs || !res.logs.length) {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td colspan="6" class="jsms-empty">موردی یافت نشد.</td>';
        tbody.appendChild(tr);
        return;
      }
      res.logs.forEach((l) => {
        const tr = document.createElement('tr');
        const cls = (l.status === 'delivered' || l.status === 'sent') ? 'ok' : (l.status === 'queued' ? 'wait' : 'err');
        const cells = [
          { text: l.recipient_masked, cls: 'ltr' },
          { text: l.event },
          { text: l.channel, cls: 'mono' },
          { text: l.status, pill: cls },
          { text: l.outbox_id || l.status_code, cls: 'mono' },
          { text: l.time_label, cls: 'tabular' },
        ];
        cells.forEach((c) => {
          const td = document.createElement('td');
          if (c.cls) td.className = c.cls;
          if (c.pill) {
            const sp = document.createElement('span');
            sp.className = 'jsms-status ' + c.pill;
            sp.textContent = c.text;
            if (l.error_message) sp.title = l.error_message;
            td.appendChild(sp);
            if (l.error_message) {
              const sm = document.createElement('small');
              sm.className = 'jsms-log-err';
              sm.textContent = l.error_message;
              td.appendChild(sm);
            }
          } else {
            td.textContent = c.text;
          }
          tr.appendChild(td);
        });
        tbody.appendChild(tr);
      });
    } catch (err) {
      toast(err.message, 'err');
    }
  }
  document.getElementById('jsms-btn-filter-logs').addEventListener('click', refreshLogs);
  document.getElementById('jsms-log-status').addEventListener('change', refreshLogs);
  document.getElementById('jsms-log-search').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); refreshLogs(); }
  });

  // Export / Import JSON
  document.getElementById('jsms-btn-export').addEventListener('click', async () => {
    try {
      const data = await api('export');
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const a = document.createElement('a');
      const objUrl = URL.createObjectURL(blob);
      a.href = objUrl;
      a.download = 'jaam-sms-settings.json';
      a.click();
      setTimeout(() => URL.revokeObjectURL(objUrl), 1000);
      toast('فایل پشتیبان JSON دانلود شد.');
    } catch (err) {
      toast(err.message, 'err');
    }
  });
  document.getElementById('jsms-file-import').addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    try {
      const text = await file.text();
      const res = await api('import', { payload: text });
      toast(res.message);
      setTimeout(() => window.location.reload(), 600);
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      e.target.value = '';
    }
  });

  loadPattern(activePatternKey);
})();
