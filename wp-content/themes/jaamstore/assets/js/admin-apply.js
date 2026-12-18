import { toFaDigits as fa } from './admin-shared.js';

export function createApplyTools({ win, doc, announce }) {
  const applyChunked = async (form) => {
    if (!win.fetch) return 'unavailable';
    if (form.dataset?.jaamApplyRunning) return false;
    if (form.dataset) form.dataset.jaamApplyRunning = '1';
    const button = form.querySelector('[type="submit"]');
    const hadFocus = doc.activeElement === button || button?._jaamHadFocus;
    if (button) button.disabled = true;
    let status = form.querySelector('[data-jaam-apply-progress]');
    if (!status && doc.createElement) {
      status = doc.createElement('p');
      status.setAttribute('data-jaam-apply-progress', '');
      status.setAttribute('role', 'status');
      form.appendChild(status);
    }
    const setStatus = (t) => { if (status) status.textContent = t; };
    const fail = (t, terminal = false) => {
      if (form.dataset) delete form.dataset.jaamApplyRunning;
      if (button) button.disabled = terminal;
      setStatus(t);
      if (!terminal && hadFocus && (!doc.activeElement
        || doc.activeElement === doc.body)) button?.focus();
      return false;
    };
    setStatus('در حال اعمال…');
    const started = Date.now(); let waits = 0;
    for (let slice = 0; slice < 60; slice += 1) {
      let data = {}; let httpOk = false;
      try {
        const body = new win.FormData(form);
        body.set('jaam_apply_chunk', '1');
        const res = await win.fetch(form.action, {
          method: 'POST', body, redirect: 'manual',
        });
        httpOk = res.ok;
        const payload = await res.json().catch(() => ({}));
        data = payload.data ?? payload;
      } catch { data = {}; }
      if (httpOk && data.ok) {
        if (data.complete) {
          setStatus('اعمال تمام شد.');
          announce('اعمال تمام شد.');
          win.location?.reload?.();
          return true;
        }
        const done = Number(data.progress?.done ?? 0);
        const total = Number(data.progress?.total ?? 0);
        const pct = total ? Math.min(99, Math.round(done / total * 100)) : 0;
        const eta = done && total > done
          ? Math.max(1, Math.ceil((Date.now() - started) / 1000 / done * (total - done))) : 0;
        setStatus(`در حال اعمال… ${fa(done)} از ${fa(total)} ردیف (${fa(pct)}٪)`
          + `${eta ? `؛ حدود ${fa(eta < 90 ? eta : Math.ceil(eta / 60))} ${eta < 90 ? 'ثانیه' : 'دقیقه'} دیگر` : ''}؛ صفحه را نبندید.`);
        waits = 0;
      } else if (data.error === 'claim_lost' && waits < 5) {
        waits += 1; slice -= 1;
        setStatus('اعمال در جریان است؛ صبر کنید…');
        await new Promise((r) => win.setTimeout(r, 2000));
      } else if (data.error === 'token_expired') {
        return fail('مهلت ادامه گذشته است؛ اعمال‌شده‌ها می‌مانند و بقیه خودکار'
          + ' کامل می‌شود؛ پیش‌نمایش تازه بگیرید.', true);
      } else if (data.error === 'token_consumed') {
        return fail('این پیش‌نمایش قبلاً اعمال شده است؛ پیش‌نمایش تازه بگیرید.', true);
      } else if (data.error && data.error !== 'audit_failed' && data.error !== 'claim_lost') {
        return fail('اعمال با این دکمه ادامه پیدا نمی‌کند؛ پیش‌نمایش تازه بگیرید.', true);
      } else {
        return fail('اعمال کامل نشد؛ دوباره بزنید تا ادامه پیدا کند.');
      }
    }
    return fail('اعمال طول کشید؛ دوباره بزنید تا ادامه پیدا کند.');
  };
  return { applyChunked };
}
