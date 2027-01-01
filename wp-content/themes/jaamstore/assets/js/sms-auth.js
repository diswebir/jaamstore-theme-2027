(() => {
  'use strict';

  const cards = document.querySelectorAll('[data-jaam-otp]');
  if (!cards.length) return;

  const faDigits = { '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9' };
  const toEn = (s) => String(s || '').replace(/[۰-۹٠-٩]/g, (d) => faDigits[d] || d);
  const toFa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);

  cards.forEach((card) => {
    const sendUrl = card.dataset.sendUrl;
    const verifyUrl = card.dataset.verifyUrl;
    const profileUrl = card.dataset.profileUrl;
    const redirectTo = card.dataset.redirect || window.location.href;
    const otpLen = Number(card.dataset.length || 5);
    const defaultCooldown = Number(card.dataset.cooldown || 60);
    const normalizeFa = card.dataset.faDigits === '1';
    const autoSubmit = card.dataset.autoSubmit === '1';
    const allowVoice = card.dataset.voice === '1';

    let currentPhone = '';
    let restNonce = '';
    let timer = null;

    const showStep = (name) => {
      card.querySelectorAll('[data-otp-step]').forEach((el) => { el.hidden = el.dataset.otpStep !== name; });
    };
    const showError = (stepName, msg) => {
      const box = card.querySelector(`[data-otp-step="${stepName}"] [data-otp-error]`);
      if (!box) return;
      box.textContent = msg || '';
      box.hidden = !msg;
    };

    const resendBtn = card.querySelector('[data-otp-resend]');
    const voiceBtn = card.querySelector('[data-otp-voice]');

    const startCountdown = (seconds) => {
      let left = Math.max(1, Number(seconds || defaultCooldown));
      clearInterval(timer);
      const tick = () => {
        if (left <= 0) {
          clearInterval(timer);
          resendBtn.disabled = false;
          resendBtn.textContent = 'ارسال مجدد کد';
          if (voiceBtn && allowVoice) voiceBtn.hidden = false;
          return;
        }
        resendBtn.disabled = true;
        resendBtn.textContent = `ارسال مجدد (${toFa(left)} ثانیه)`;
        left -= 1;
      };
      tick();
      timer = setInterval(tick, 1000);
    };

    const phoneForm = card.querySelector('[data-otp-form="phone"]');
    const codeForm = card.querySelector('[data-otp-form="code"]');
    const profileForm = card.querySelector('[data-otp-form="profile"]');
    const codeInput = codeForm.querySelector('input[name="code"]');

    const postJson = async (url, payload, nonce = '') => {
      const headers = { 'Content-Type': 'application/json' };
      if (nonce) headers['X-WP-Nonce'] = nonce;
      const resp = await fetch(url, { method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify(payload) });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        const err = new Error(data.message || 'خطایی رخ داد.');
        err.payload = data;
        throw err;
      }
      return data;
    };

    const requestOtp = async (voice = false) => {
      showError('phone', '');
      showError('code', '');
      const rawPhone = phoneForm.querySelector('input[name="phone"]').value;
      const hp = phoneForm.querySelector('input[name="website"]').value;
      const phone = normalizeFa ? toEn(rawPhone) : rawPhone;
      const btn = phoneForm.querySelector('button[type="submit"]');
      btn.disabled = true;
      try {
        const res = await postJson(sendUrl, { phone, website: hp, voice });
        currentPhone = phone.replace(/\D+/g, '');
        card.querySelector('[data-otp-phone-label]').textContent = res.phone_masked || currentPhone;
        showStep('code');
        codeInput.value = '';
        codeInput.focus();
        startCountdown(res.cooldown || defaultCooldown);
      } catch (err) {
        if (err.payload && err.payload.cooldown) startCountdown(err.payload.cooldown);
        showError(voice ? 'code' : 'phone', err.message);
      } finally {
        btn.disabled = false;
      }
    };

    phoneForm.addEventListener('submit', (e) => {
      e.preventDefault();
      requestOtp(false);
    });

    resendBtn.addEventListener('click', () => requestOtp(false));
    if (voiceBtn) voiceBtn.addEventListener('click', () => requestOtp(true));
    card.querySelector('[data-otp-edit-phone]').addEventListener('click', () => {
      clearInterval(timer);
      showStep('phone');
    });

    const submitCode = async () => {
      showError('code', '');
      const code = (normalizeFa ? toEn(codeInput.value) : codeInput.value).replace(/\D+/g, '');
      if (code.length < 4) {
        showError('code', 'لطفاً کد تایید را کامل وارد کنید.');
        return;
      }
      const btn = codeForm.querySelector('button[type="submit"]');
      btn.disabled = true;
      try {
        const res = await postJson(verifyUrl, { phone: currentPhone, code, redirect: redirectTo });
        clearInterval(timer);
        if (res.needs_profile) {
          restNonce = res.nonce || '';
          showStep('profile');
          return;
        }
        window.location.assign(res.redirect || redirectTo);
      } catch (err) {
        showError('code', err.message);
      } finally {
        btn.disabled = false;
      }
    };

    codeForm.addEventListener('submit', (e) => {
      e.preventDefault();
      submitCode();
    });

    codeInput.addEventListener('input', () => {
      const clean = (normalizeFa ? toEn(codeInput.value) : codeInput.value).replace(/\D+/g, '').slice(0, otpLen);
      if (codeInput.value !== clean) codeInput.value = clean;
      if (autoSubmit && clean.length === otpLen) {
        submitCode();
      }
    });

    profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      showError('profile', '');
      const btn = profileForm.querySelector('button[type="submit"]');
      btn.disabled = true;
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
        window.location.assign(res.redirect || redirectTo);
      } catch (err) {
        showError('profile', err.message);
      } finally {
        btn.disabled = false;
      }
    });
  });
})();
