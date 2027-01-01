(() => {
  'use strict';

  const cards = document.querySelectorAll('[data-jaam-otp]');
  if (!cards.length) return;

  const faMap = { '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9' };
  const toEn = (s) => String(s || '').replace(/[۰-۹٠-٩]/g, (d) => faMap[d] || d);
  const toFa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
  const RING_C = 56.5;

  // Pointer-tracking specular rim glow for Obsidian Titanium cards
  document.querySelectorAll('[data-otp-spotlight]').forEach((shell) => {
    if (!shell.classList.contains('is-titanium')) return;
    shell.addEventListener('pointermove', (e) => {
      const r = shell.getBoundingClientRect();
      shell.style.setProperty('--mx', (((e.clientX - r.left) / r.width) * 100).toFixed(1) + '%');
      shell.style.setProperty('--my', (((e.clientY - r.top) / r.height) * 100).toFixed(1) + '%');
    });
  });

  cards.forEach((card) => {
    const shell = card.closest('.jaam-otp-shell') || card;
    const sendUrl = card.dataset.sendUrl;
    const verifyUrl = card.dataset.verifyUrl;
    const profileUrl = card.dataset.profileUrl;
    const redirectTo = card.dataset.redirect || window.location.href;
    const otpLen = Math.max(4, Math.min(8, Number(card.dataset.length || 5)));
    const defaultCooldown = Number(card.dataset.cooldown || 60);
    const normalizeFa = card.dataset.faDigits === '1';
    const autoSubmit = card.dataset.autoSubmit === '1';
    const allowWebOtp = card.dataset.webotp === '1';
    const allowVoice = card.dataset.voice === '1';

    const island = card.querySelector('[data-otp-island]');
    const islandText = card.querySelector('[data-otp-island-text]');
    const islandBadge = card.querySelector('[data-otp-island-badge]');

    let currentPhone = '';
    let restNonce = '';
    let timer = null;
    let totalCooldown = defaultCooldown;
    let inFlight = false;
    let otpAbort = null;

    const setIsland = (mode, text, badge = '') => {
      if (!island) return;
      island.setAttribute('data-island-state', mode);
      if (islandText) islandText.textContent = text;
      if (islandBadge) {
        islandBadge.textContent = badge;
        islandBadge.hidden = !badge;
      }
    };

    const shake = () => {
      shell.classList.remove('is-shaking');
      void shell.offsetWidth;
      shell.classList.add('is-shaking');
    };

    const showStep = (name) => {
      card.querySelectorAll('[data-otp-step]').forEach((el) => { el.hidden = el.dataset.otpStep !== name; });
    };
    const showError = (stepName, msg) => {
      const box = card.querySelector(`[data-otp-step="${stepName}"] [data-otp-error]`);
      if (box) {
        box.textContent = msg || '';
        box.hidden = !msg;
      }
      if (msg) {
        shake();
        setIsland('error', msg);
      }
    };

    const setBtnLoading = (form, loading) => {
      const btn = form.querySelector('[data-otp-submit]');
      if (!btn) return;
      btn.disabled = loading;
      const sp = btn.querySelector('.jo-spinner');
      if (sp) sp.hidden = !loading;
    };

    const resendBtn = card.querySelector('[data-otp-resend]');
    const resendLabel = card.querySelector('[data-otp-resend-label]');
    const arcEl = card.querySelector('[data-otp-arc]');
    const voiceBtn = card.querySelector('[data-otp-voice]');

    const updateRing = (left, total) => {
      if (!arcEl) return;
      const ratio = total > 0 ? Math.max(0, Math.min(1, left / total)) : 0;
      arcEl.setAttribute('stroke-dashoffset', (RING_C - (RING_C * ratio)).toFixed(1));
    };

    const startCountdown = (seconds) => {
      totalCooldown = Math.max(1, Number(seconds || defaultCooldown));
      let left = totalCooldown;
      clearInterval(timer);
      const tick = () => {
        if (left <= 0) {
          clearInterval(timer);
          resendBtn.disabled = false;
          if (resendLabel) resendLabel.textContent = 'ارسال مجدد کد';
          updateRing(0, totalCooldown);
          if (voiceBtn && allowVoice) voiceBtn.hidden = false;
          return;
        }
        resendBtn.disabled = true;
        if (resendLabel) resendLabel.textContent = `ارسال مجدد (${toFa(left)})`;
        updateRing(left, totalCooldown);
        left -= 1;
      };
      tick();
      timer = setInterval(tick, 1000);
    };

    const phoneForm = card.querySelector('[data-otp-form="phone"]');
    const codeForm = card.querySelector('[data-otp-form="code"]');
    const profileForm = card.querySelector('[data-otp-form="profile"]');
    const hiddenCode = codeForm.querySelector('input[name="code"]');
    const cells = [...codeForm.querySelectorAll('[data-otp-cell]')];

    const syncHiddenCode = () => {
      const value = cells.map((c) => toEn(c.value).replace(/\D+/g, '').slice(-1)).join('');
      hiddenCode.value = value;
      return value;
    };

    const fillCode = (raw, animate = true) => {
      const digits = (normalizeFa ? toEn(raw) : raw).replace(/\D+/g, '').slice(0, otpLen);
      cells.forEach((cell, idx) => {
        const ch = digits[idx] || '';
        cell.value = ch;
        cell.classList.toggle('filled', !!ch);
        if (animate && ch) {
          cell.classList.remove('is-popping');
          void cell.offsetWidth;
          cell.classList.add('is-popping');
        }
      });
      return syncHiddenCode();
    };

    const listenWebOtp = () => {
      if (!allowWebOtp || !('OTPCredential' in window) || !navigator.credentials || typeof AbortController === 'undefined') return;
      if (otpAbort) otpAbort.abort();
      otpAbort = new AbortController();
      navigator.credentials.get({ otp: { transport: ['sms'] }, signal: otpAbort.signal })
        .then((cred) => {
          if (cred && cred.code) {
            const code = fillCode(cred.code, true);
            setIsland('sent', 'کد خودکار دریافت شد', code);
            if (autoSubmit && code.length === otpLen) submitCode();
          }
        })
        .catch(() => {});
    };

    let reqAbort = null;
    const postJson = async (url, payload, nonce = '', signal = undefined) => {
      const headers = { 'Content-Type': 'application/json', 'X-Jaam-Otp': '1' };
      if (nonce) headers['X-WP-Nonce'] = nonce;
      const resp = await fetch(url, { method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify(payload), signal });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        const err = new Error(data.message || 'خطایی رخ داد.');
        err.payload = data;
        throw err;
      }
      return data;
    };

    const finishSuccess = (redirect) => {
      if (otpAbort) otpAbort.abort();
      clearInterval(timer);
      setIsland('success', 'احراز هویت با موفقیت انجام شد', '✓');
      showStep('done');
      setTimeout(() => { window.location.assign(redirect || redirectTo); }, 680);
    };

    const requestOtp = async (voice = false) => {
      if (inFlight) return;
      inFlight = true;
      if (reqAbort) reqAbort.abort();
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      reqAbort = ctrl;
      showError('phone', '');
      showError('code', '');
      const rawPhone = phoneForm.querySelector('input[name="phone"]').value;
      const hp = phoneForm.querySelector('input[name="website"]').value;
      const phone = normalizeFa ? toEn(rawPhone) : rawPhone;
      setBtnLoading(phoneForm, true);
      const prevResend = resendBtn.disabled;
      resendBtn.disabled = true;
      if (voiceBtn) voiceBtn.disabled = true;
      setIsland('sending', voice ? 'در حال برقراری تماس صوتی…' : 'در حال ارسال کد تایید…');

      try {
        const res = await postJson(sendUrl, { phone, website: hp, voice }, '', ctrl?.signal);
        if (ctrl?.signal.aborted) return;
        currentPhone = phone.replace(/[\s\-()._]+/g, '');
        const masked = res.phone_masked || currentPhone;
        card.querySelector('[data-otp-phone-label]').textContent = masked;
        showStep('code');
        fillCode('', false);
        if (cells[0]) cells[0].focus();
        startCountdown(res.cooldown || defaultCooldown);
        setIsland('sent', voice ? 'تماس صوتی برقرار شد' : `کد به ${masked} ارسال شد`, `${toFa(otpLen)} رقم`);
        if (!voice) listenWebOtp();
      } catch (err) {
        if (err?.name === 'AbortError') return;
        if (err.payload && err.payload.cooldown) startCountdown(err.payload.cooldown);
        else resendBtn.disabled = prevResend;
        showError(voice ? 'code' : 'phone', err.message);
      } finally {
        if (reqAbort === ctrl) reqAbort = null;
        inFlight = false;
        setBtnLoading(phoneForm, false);
        if (voiceBtn) voiceBtn.disabled = false;
      }
    };

    const submitCode = async () => {
      if (inFlight) return;
      const code = syncHiddenCode();
      showError('code', '');
      if (code.length < otpLen) {
        showError('code', 'لطفاً کد تایید را کامل وارد کنید.');
        return;
      }
      inFlight = true;
      if (reqAbort) reqAbort.abort();
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      reqAbort = ctrl;
      setBtnLoading(codeForm, true);
      setIsland('sending', 'در حال بررسی کد تایید…');
      try {
        const res = await postJson(verifyUrl, { phone: currentPhone, code, redirect: redirectTo }, '', ctrl?.signal);
        if (ctrl?.signal.aborted) return;
        clearInterval(timer);
        if (otpAbort) otpAbort.abort();
        if (res.needs_profile) {
          restNonce = res.nonce || '';
          setIsland('idle', 'تکمیل مشخصات حساب');
          showStep('profile');
          return;
        }
        finishSuccess(res.redirect || redirectTo);
      } catch (err) {
        if (err?.name === 'AbortError') return;
        showError('code', err.message);
        cells.forEach((c) => { c.value = ''; c.classList.remove('filled'); });
        hiddenCode.value = '';
        if (cells[0]) cells[0].focus();
      } finally {
        if (reqAbort === ctrl) reqAbort = null;
        inFlight = false;
        setBtnLoading(codeForm, false);
      }
    };

    phoneForm.addEventListener('submit', (e) => {
      e.preventDefault();
      requestOtp(false);
    });
    resendBtn.addEventListener('click', () => requestOtp(false));
    if (voiceBtn) voiceBtn.addEventListener('click', () => requestOtp(true));
    card.querySelector('[data-otp-edit-phone]').addEventListener('click', () => {
      if (reqAbort) { reqAbort.abort(); reqAbort = null; }
      if (otpAbort) otpAbort.abort();
      clearInterval(timer);
      inFlight = false;
      setBtnLoading(phoneForm, false);
      setBtnLoading(codeForm, false);
      setIsland('idle', 'ورود امن و سریع');
      showStep('phone');
    });

    codeForm.addEventListener('submit', (e) => {
      e.preventDefault();
      submitCode();
    });

    cells.forEach((cell, idx) => {
      cell.addEventListener('input', () => {
        const raw = normalizeFa ? toEn(cell.value) : cell.value;
        const digits = raw.replace(/\D+/g, '');
        if (digits.length > 1) {
          const full = fillCode(digits, true);
          const next = cells[Math.min(full.length, otpLen - 1)];
          if (next) next.focus();
          if (autoSubmit && full.length === otpLen) submitCode();
          return;
        }
        cell.value = digits;
        cell.classList.toggle('filled', !!digits);
        if (digits) {
          cell.classList.remove('is-popping');
          void cell.offsetWidth;
          cell.classList.add('is-popping');
          if (cells[idx + 1]) cells[idx + 1].focus();
        }
        const full = syncHiddenCode();
        if (autoSubmit && full.length === otpLen) submitCode();
      });

      cell.addEventListener('keydown', (e) => {
        if (e.key === 'Backspace' && !cell.value && cells[idx - 1]) {
          cells[idx - 1].focus();
          cells[idx - 1].value = '';
          cells[idx - 1].classList.remove('filled');
          syncHiddenCode();
        } else if (e.key === 'ArrowLeft' && cells[idx - 1]) {
          cells[idx - 1].focus();
        } else if (e.key === 'ArrowRight' && cells[idx + 1]) {
          cells[idx + 1].focus();
        }
      });

      cell.addEventListener('paste', (e) => {
        const txt = (e.clipboardData && e.clipboardData.getData('text')) || '';
        const digits = (normalizeFa ? toEn(txt) : txt).replace(/\D+/g, '').slice(0, otpLen);
        if (!digits) return;
        e.preventDefault();
        const full = fillCode(digits, true);
        const next = cells[Math.min(full.length, otpLen - 1)];
        if (next) next.focus();
        if (autoSubmit && full.length === otpLen) submitCode();
      });
    });

    profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (inFlight) return;
      inFlight = true;
      showError('profile', '');
      setBtnLoading(profileForm, true);
      setIsland('sending', 'در حال ذخیره مشخصات…');
      try {
        const res = await postJson(
          profileUrl,
          {
            first_name: profileForm.querySelector('input[name="first_name"]').value.trim(),
            last_name: profileForm.querySelector('input[name="last_name"]').value.trim(),
            national_code: toEn(profileForm.querySelector('input[name="national_code"]').value),
            redirect: redirectTo,
          },
          restNonce
        );
        finishSuccess(res.redirect || redirectTo);
      } catch (err) {
        showError('profile', err.message);
      } finally {
        inFlight = false;
        setBtnLoading(profileForm, false);
      }
    });
  });
})();
