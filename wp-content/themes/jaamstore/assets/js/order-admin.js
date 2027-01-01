(function () {
  'use strict';

  const MONTHS = [
    '',
    'فروردین',
    'اردیبهشت',
    'خرداد',
    'تیر',
    'مرداد',
    'شهریور',
    'مهر',
    'آبان',
    'آذر',
    'دی',
    'بهمن',
    'اسفند',
  ];
  const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه', 'شنبه'];
  const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

  function toLatin(str) {
    return String(str || '')
      .replace(/[۰-۹]/g, (c) => String(c.charCodeAt(0) - 1776))
      .replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632));
  }

  function toFa(str) {
    return String(str || '').replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
  }

  function pad2(n) {
    return String(n).padStart(2, '0');
  }

  function intdiv(a, b) {
    return Math.trunc(a / b);
  }

  function toJalali(gy, gm, gd) {
    const gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    const gy2 = gm > 2 ? gy + 1 : gy;
    let days =
      355666 +
      365 * gy +
      intdiv(gy2 + 3, 4) -
      intdiv(gy2 + 99, 100) +
      intdiv(gy2 + 399, 400) +
      gd +
      gdm[gm - 1];
    let jy = -1595 + 33 * intdiv(days, 12053);
    days %= 12053;
    jy += 4 * intdiv(days, 1461);
    days %= 1461;
    if (days > 365) {
      jy += intdiv(days - 1, 365);
      days = (days - 1) % 365;
    }
    let jm, jd;
    if (days < 186) {
      jm = 1 + intdiv(days, 31);
      jd = 1 + (days % 31);
    } else {
      jm = 7 + intdiv(days - 186, 30);
      jd = 1 + ((days - 186) % 30);
    }
    return [jy, jm, jd];
  }

  function toGregorian(jy, jm, jd) {
    const jYear = jy + 1595;
    let days =
      -355668 +
      365 * jYear +
      intdiv(jYear, 33) * 8 +
      intdiv((jYear % 33) + 3, 4) +
      jd +
      (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
    let gy = 400 * intdiv(days, 146097);
    days %= 146097;
    if (days > 36524) {
      gy += 100 * intdiv(--days, 36524);
      days %= 36524;
      if (days >= 365) days++;
    }
    gy += 4 * intdiv(days, 1461);
    days %= 1461;
    if (days > 365) {
      gy += intdiv(days - 1, 365);
      days = (days - 1) % 365;
    }
    let gd = days + 1;
    const isLeap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
    const sal = [0, 31, isLeap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gm = 1;
    while (gm <= 12 && gd > sal[gm]) {
      gd -= sal[gm];
      gm++;
    }
    return [gy, gm, gd];
  }

  function isLeapJalali(jy) {
    const [gy, gm, gd] = toGregorian(jy, 12, 30);
    const [ry, rm, rd] = toJalali(gy, gm, gd);
    return ry === jy && rm === 12 && rd === 30;
  }

  function validJalali(jy, jm, jd) {
    if (jy < 1200 || jy > 1600 || jm < 1 || jm > 12 || jd < 1) return false;
    const maxDay = jm <= 6 ? 31 : jm <= 11 ? 30 : isLeapJalali(jy) ? 30 : 29;
    return jd <= maxDay;
  }

  function formatHumanJalali(gy, gm, gd) {
    const [jy, jm, jd] = toJalali(gy, gm, gd);
    const wd = new Date(Date.UTC(gy, gm - 1, gd)).getUTCDay();
    return `${WEEKDAYS[wd]} ${toFa(jd)} ${MONTHS[jm]} ${toFa(jy)}`;
  }

  function initOrderDateField() {
    const hidden = document.querySelector('input[name="order_date"]');
    if (!hidden || hidden.dataset.jaamJalaliReady === '1') return;
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(hidden.value || '').trim());
    if (!match) return;

    hidden.dataset.jaamJalaliReady = '1';
    hidden.classList.add('jaam-hidden-gregorian-date');
    hidden.setAttribute('tabindex', '-1');
    hidden.setAttribute('aria-hidden', 'true');
    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.datepicker) {
      try {
        window.jQuery(hidden).datepicker('destroy');
      } catch {
        // Ignore when datepicker is not initialized on this element.
      }
    }

    const gy = Number(match[1]);
    const gm = Number(match[2]);
    const gd = Number(match[3]);
    const [jy, jm, jd] = toJalali(gy, gm, gd);

    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'jaam-jalali-order-date';
    input.dir = 'ltr';
    input.maxLength = 10;
    input.autocomplete = 'off';
    input.placeholder = '1405/01/01';
    input.value = `${jy}/${pad2(jm)}/${pad2(jd)}`;
    input.setAttribute('aria-label', 'تاریخ ثبت سفارش (شمسی)');

    const human = document.createElement('span');
    human.className = 'jaam-jalali-order-human';
    human.textContent = formatHumanJalali(gy, gm, gd);

    const error = document.createElement('span');
    error.className = 'jaam-jalali-order-error';
    error.hidden = true;
    error.textContent = 'تاریخ شمسی معتبر نیست (مثال: 1405/10/06)';

    hidden.insertAdjacentElement('afterend', error);
    hidden.insertAdjacentElement('afterend', human);
    hidden.insertAdjacentElement('afterend', input);

    const label = hidden.closest('.form-field')?.querySelector('label[for="order_date"]');
    if (label && !label.textContent.includes('شمسی')) {
      label.textContent = `${label.textContent.trim()} (شمسی)`;
      input.id = 'jaam_order_date_jalali';
      label.setAttribute('for', input.id);
    }

    let valid = true;
    const syncFromJalali = () => {
      const raw = toLatin(input.value).trim();
      const m = /^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})$/.exec(raw);
      if (!m) {
        valid = false;
        input.classList.add('is-invalid');
        error.hidden = false;
        human.textContent = '';
        return;
      }
      const y = Number(m[1]);
      const mo = Number(m[2]);
      const d = Number(m[3]);
      if (!validJalali(y, mo, d)) {
        valid = false;
        input.classList.add('is-invalid');
        error.hidden = false;
        human.textContent = '';
        return;
      }
      const [ngy, ngm, ngd] = toGregorian(y, mo, d);
      hidden.value = `${String(ngy).padStart(4, '0')}-${pad2(ngm)}-${pad2(ngd)}`;
      valid = true;
      input.classList.remove('is-invalid');
      error.hidden = true;
      human.textContent = formatHumanJalali(ngy, ngm, ngd);
    };

    input.addEventListener('input', syncFromJalali);
    input.addEventListener('change', syncFromJalali);

    const form = hidden.closest('form');
    if (form) {
      form.addEventListener('submit', (e) => {
        syncFromJalali();
        if (!valid) {
          e.preventDefault();
          input.focus();
        }
      });
    }
  }

  function convertNoteTooltips(root) {
    const scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('#woocommerce-order-notes abbr.exact-date[title]').forEach((abbr) => {
      const raw = String(abbr.getAttribute('title') || '').trim();
      const m = /^(\d{4})-(\d{2})-(\d{2})(?:\s+(\d{2}):(\d{2})(?::\d{2})?)?$/.exec(raw);
      if (!m) return;
      const [jy, jm, jd] = toJalali(Number(m[1]), Number(m[2]), Number(m[3]));
      const time = m[4] && m[5] ? ` ساعت ${toFa(m[4])}:${toFa(m[5])}` : '';
      abbr.setAttribute('title', `${toFa(jy)}/${toFa(pad2(jm))}/${toFa(pad2(jd))}${time}`);
    });
  }

  function convertMonthDropdown() {
    document.querySelectorAll('select[name="m"] option').forEach((option) => {
      const val = String(option.value || '').trim();
      const m = /^(\d{4})(\d{2})$/.exec(val);
      if (!m) return;
      const gy = Number(m[1]);
      const gm = Number(m[2]);
      if (gm < 1 || gm > 12) return;
      const lastDay = new Date(Date.UTC(gy, gm, 0)).getUTCDate();
      const [jy1, jm1] = toJalali(gy, gm, 1);
      const [jy2, jm2] = toJalali(gy, gm, lastDay);
      if (jy1 === jy2 && jm1 === jm2) {
        option.textContent = `${MONTHS[jm1]} ${toFa(jy1)}`;
      } else if (jy1 === jy2) {
        option.textContent = `${MONTHS[jm1]} / ${MONTHS[jm2]} ${toFa(jy1)}`;
      } else {
        option.textContent = `${MONTHS[jm1]} ${toFa(jy1)} / ${MONTHS[jm2]} ${toFa(jy2)}`;
      }
    });
  }

  function initCopyButtons() {
    const copyTimers = new WeakMap();
    const copyText = async (text) => {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        try {
          await navigator.clipboard.writeText(text);
          return true;
        } catch {
          // Fallback below for non-HTTPS admin pages.
        }
      }
      const ta = document.createElement('textarea');
      ta.value = String(text);
      ta.setAttribute('readonly', '');
      ta.style.cssText = 'position:fixed;inset-inline-start:-9999px;top:0;opacity:0;';
      document.body.appendChild(ta);
      ta.select();
      let ok = false;
      try {
        ok = document.execCommand('copy');
      } catch {
        ok = false;
      }
      ta.remove();
      return ok;
    };
    document.addEventListener('click', async (event) => {
      const target = event.target instanceof Element ? event.target.closest('[data-jaam-copy]') : null;
      if (!target) return;
      const code = String(target.getAttribute('data-jaam-copy') || '').trim();
      if (!code) return;
      if (typeof target.dataset.origLabel !== 'string') {
        target.dataset.origLabel = target.textContent || '';
      }
      const original = target.dataset.origLabel;
      const prevTimer = copyTimers.get(target);
      if (prevTimer) clearTimeout(prevTimer);
      const ok = await copyText(code);
      target.textContent = ok ? 'کپی شد' : code;
      copyTimers.set(
        target,
        setTimeout(() => {
          target.textContent = original;
          copyTimers.delete(target);
        }, 1600),
      );
    });
  }

  function boot() {
    initOrderDateField();
    convertNoteTooltips(document);
    convertMonthDropdown();
    initCopyButtons();

    const notesBox = document.querySelector('#woocommerce-order-notes');
    if (notesBox && typeof MutationObserver !== 'undefined') {
      const observer = new MutationObserver(() => convertNoteTooltips(notesBox));
      observer.observe(notesBox, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
})();
