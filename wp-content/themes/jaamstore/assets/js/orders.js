function orders() {
  const J = window.jaam,
    { node, button, fa, image, link, toast } = J;
  const layout = document.querySelector('[data-order-page]'),
    inquiry = document.querySelector('#inquiry'),
    tracking = document.querySelector('#tracking');
  const iconSvg = {
    plus: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
    minus: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/></svg>',
    heart: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"/></svg>',
    trash: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
  };
  let busy = false;
  function variationBadge(product) {
    const colors = Array.isArray(product.colors) ? product.colors : [];
    const match = colors.length === 1 ? colors[0] : null;
    if (match && match.title) {
      const tag = node('span', '', 'cart-color-tag');
      if (/^#[0-9a-f]{3,8}$/i.test(match.color || '')) {
        const dot = node('i');
        dot.style.backgroundColor = match.color;
        tag.append(dot);
      }
      tag.append(document.createTextNode(String(match.title)));
      return tag;
    }
    const name = String(product.name || '');
    const title = String(product.title || '');
    if (title && name.startsWith(title) && name.length > title.length) {
      const rest = name.slice(title.length).replace(/^\s*[-–|]\s*/, '').trim();
      if (rest && rest.length <= 42) return node('span', rest, 'cart-color-tag');
    }
    return null;
  }
  function draw() {
    if (!layout) return;
    const cart = J.data.cart,
      items = layout.querySelector('.cart-items'),
      total = layout.querySelector('[data-total]'),
      summaryCount = layout.querySelector('[data-cart-summary-count]'),
      headCount = layout.querySelector('[data-cart-head-count]'),
      clearBtn = layout.querySelector('[data-clear-cart]');
    const empty = document.querySelector('[data-empty-cart]');
    if (items && empty) {
      empty.hidden = cart.length > 0;
      layout.hidden = !cart.length;
    }
    const unitCount = cart.reduce((acc, line) => acc + line.quantity, 0);
    if (summaryCount) {
      summaryCount.hidden = !unitCount;
      summaryCount.textContent = unitCount ? `${fa(unitCount)} کالا` : '';
    }
    if (headCount) {
      headCount.textContent = unitCount ? `کالاهای داخل سبد (${fa(unitCount)})` : 'کالاهای داخل سبد';
    }
    if (clearBtn) {
      clearBtn.hidden = !cart.length;
      clearBtn.disabled = busy;
      clearBtn.onclick = async () => {
        if (busy || !J.data.cart.length) return;
        busy = true;
        clearBtn.disabled = true;
        try {
          await J.sync({ cart: J.data.cart.map((x) => ({ key: x.key, quantity: 0 })) });
          if (!J.data.cart.length) toast('سبد خرید خالی شد');
        } finally {
          busy = false;
          draw();
        }
      };
    }
    items?.replaceChildren();
    total.replaceChildren();
    const listWrap = node('div', '', 'cost-line-list');
    let sum = 0,
      saved = 0,
      valid = !!cart.length;
    for (const line of cart) {
      const p = line.product,
        n = line.quantity,
        unit = Number(p.price) || 0,
        regular = Number(p.regular) || 0,
        buyable = p.mode === 'buy' && unit > 0,
        hasDisc = buyable && regular > unit;
      sum += unit * n;
      if (hasDisc) saved += (regular - unit) * n;
      if (p.mode !== 'buy' || n > 20) valid = false;
      const shortName = String(p.title || p.name || '').trim() || String(p.name || '');
      const row = node('div', '', 'cost-line');
      const rowLabel = node('span', `${shortName} × ${fa(n)}`);
      rowLabel.title = String(p.name || shortName);
      row.append(rowLabel, node('b', J.price({ ...p, price: unit * n })));
      listWrap.append(row);
      if (!items) continue;
      const card = node('article', '', 'cart-item'),
        thumb = node('div', '', 'cart-thumb'),
        description = node('div', '', 'cart-description'),
        meta = node('div', '', 'cart-meta'),
        controls = node('div', '', 'cart-actions'),
        quantity = node('div', '', 'quantity'),
        end = node('div', '', 'cart-end');
      const change = async (value) => {
        if (busy) return;
        busy = true;
        await J.sync({ cart: [{ key: line.key, quantity: value }] });
        busy = false;
        if (!value && !J.data.cart.some((x) => x.key === line.key)) toast('از سبد خرید حذف شد');
        else if (J.data.cart.some((x) => x.key === line.key && x.quantity === value)) toast('تعداد به‌روز شد');
      };
      const plus = button('', () => change(n + 1)),
        minus = button('', () => change(n - 1));
      plus.innerHTML = iconSvg.plus;
      minus.innerHTML = iconSvg.minus;
      plus.setAttribute('aria-label', `افزایش تعداد ${p.name}`);
      minus.setAttribute('aria-label', `کاهش تعداد ${p.name}`);
      plus.disabled = n >= 20;
      minus.disabled = n <= 1;
      quantity.append(plus, node('span', fa(n)), minus);
      const thumbLink = link(p);
      thumbLink.textContent = '';
      thumbLink.setAttribute('aria-label', String(p.name || shortName));
      thumbLink.append(image(p));
      thumb.append(thumbLink);
      const a = link(p);
      a.textContent = p.name;
      description.append(a);
      const badge = variationBadge(p);
      if (badge) meta.append(badge);
      if (hasDisc) {
        const pct = Math.round(((regular - unit) * 100) / regular);
        if (pct > 0) {
          const disc = node('span', `−${fa(pct)}٪`, 'cart-disc-tag');
          disc.dir = 'ltr';
          meta.append(disc);
        }
      }
      if (!buyable) {
        meta.append(node('span', J.price(p), `cart-status-tag is-${p.mode === 'inquiry' ? 'inquiry' : 'out'}`));
      }
      if (meta.childNodes.length) description.append(meta);
      const fav = J.data.favorites.some((x) => x.id === line.parent);
      const favBtn = button('', () => J.toggle('favorites', { ...p, id: line.parent }), 'cart-act is-fav');
      favBtn.innerHTML = iconSvg.heart;
      favBtn.setAttribute('aria-pressed', String(fav));
      favBtn.setAttribute('aria-label', fav ? 'حذف از علاقه‌مندی' : 'افزودن به علاقه‌مندی');
      favBtn.title = fav ? 'حذف از علاقه‌مندی' : 'افزودن به علاقه‌مندی';
      const delBtn = button('', () => change(0), 'cart-act is-del');
      delBtn.innerHTML = iconSvg.trash;
      delBtn.append(node('span', 'حذف'));
      delBtn.setAttribute('aria-label', `حذف ${p.name}`);
      controls.append(quantity, favBtn, delBtn);
      description.append(controls);
      if (buyable) {
        const linePrice = node('strong', '');
        linePrice.append(document.createTextNode(fa(unit * n)), ' ', node('small', 'تومان'));
        end.append(linePrice);
        if (hasDisc) {
          end.append(node('del', `${fa(regular * n)} تومان`));
        }
        end.append(node('small', n > 1 ? `${fa(n)} × ${fa(unit)}` : 'آماده ارسال', 'cart-unit-note'));
      } else {
        end.append(node('strong', J.price(p), 'cart-price-status'));
      }
      card.append(thumb, description, end);
      items.append(card);
    }
    if (cart.length) {
      total.append(listWrap);
      if (saved > 0) {
        const saveRow = node('div', '', 'cost-line is-save');
        saveRow.append(node('span', 'مجموع سود شما'), node('b', `${fa(saved)} تومان`));
        total.append(saveRow);
      }
      const totalBox = node('div', '', 'total-box');
      const totalVal = node('strong', '');
      totalVal.append(document.createTextNode(fa(sum)), ' ', node('small', 'تومان'));
      totalBox.append(node('span', 'مبلغ قابل پرداخت'), totalVal);
      total.append(totalBox);
    } else {
      total.append(node('strong', 'سبد خرید خالی است', 'total-empty'));
    }
    if (inquiry) {
      const submit = inquiry.querySelector('button[type="submit"], button');
      if (submit) submit.disabled = !valid || busy;
    } else {
      const next = layout.querySelector('[data-next]');
      if (next) next.hidden = !valid;
    }
  }
  window.addEventListener('jaam:render', draw);
  draw();
  const normalizeDigits = (raw) =>
    String(raw || '')
      .replace(/[۰-۹]/g, (c) => String(c.charCodeAt(0) - 1776))
      .replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632));
  const normalizeMobileNum = (raw) =>
    normalizeDigits(raw)
      .replace(/[\s()-]/g, '')
      .replace(/^(?:\+98|0098)/, '0');
  const isValidNationalCode = (raw) => {
    const code = normalizeDigits(raw).replace(/[\s-]+/g, '');
    if (!/^\d{10}$/.test(code) || /^(\d)\1{9}$/.test(code)) return false;
    let sum = 0;
    for (let i = 0; i < 9; i++) sum += Number(code[i]) * (10 - i);
    const rem = sum % 11;
    const check = Number(code[9]);
    return (rem < 2 && check === rem) || (rem >= 2 && check === 11 - rem);
  };
  const authTabs = document.querySelectorAll('[data-auth-tab]');
  if (authTabs.length) {
    authTabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const target = tab.dataset.authTab;
        authTabs.forEach((t) => t.setAttribute('aria-selected', String(t === tab)));
        document.querySelectorAll('[data-auth-panel]').forEach((panel) => {
          panel.hidden = panel.dataset.authPanel !== target;
        });
      });
    });
  }
  if (inquiry) {
    const errorEl = inquiry.querySelector('[data-form-error]');
    const showError = (msg) => {
      if (errorEl) {
        errorEl.textContent = msg;
        errorEl.hidden = !msg;
      }
      if (msg) toast(msg);
    };
    const countryEl = inquiry.elements.country;
    const stateWrap = inquiry.querySelector('[data-state-wrap]');
    let statesMap = {};
    try {
      statesMap = JSON.parse(inquiry.dataset.states || '{}') || {};
    } catch {
      statesMap = {};
    }
    if (countryEl && stateWrap) {
      countryEl.addEventListener('change', () => {
        const list = statesMap[countryEl.value];
        const prev = inquiry.elements.state ? inquiry.elements.state.value : '';
        if (list && typeof list === 'object' && Object.keys(list).length) {
          const sel = document.createElement('select');
          sel.required = true;
          sel.name = 'state';
          sel.setAttribute('autocomplete', 'address-level1');
          const blank = document.createElement('option');
          blank.value = '';
          blank.textContent = 'انتخاب استان…';
          sel.append(blank);
          for (const [k, v] of Object.entries(list)) {
            const opt = document.createElement('option');
            opt.value = k;
            opt.textContent = String(v);
            if (k === prev) opt.selected = true;
            sel.append(opt);
          }
          stateWrap.replaceChildren(sel);
        } else {
          const inp = document.createElement('input');
          inp.required = true;
          inp.type = 'text';
          inp.name = 'state';
          inp.maxLength = 100;
          inp.setAttribute('autocomplete', 'address-level1');
          inp.value = Object.keys(statesMap).length && Object.values(statesMap).some((m) => m && m[prev]) ? '' : prev;
          stateWrap.replaceChildren(inp);
        }
      });
    }
    inquiry.addEventListener('input', () => {
      if (errorEl && !errorEl.hidden) {
        errorEl.hidden = true;
        errorEl.textContent = '';
      }
    });
    inquiry.onsubmit = async (e) => {
      e.preventDefault();
      const submitBtn = inquiry.querySelector('button[type="submit"], button');
      if (busy || (submitBtn && submitBtn.disabled) || layout.hidden) return;
      const payload = Object.fromEntries(new FormData(inquiry));
      payload.first_name = String(payload.first_name || '').trim();
      payload.last_name = String(payload.last_name || '').trim();
      payload.national_code = normalizeDigits(payload.national_code).replace(/[\s-]+/g, '');
      payload.mobile = normalizeMobileNum(payload.mobile);
      payload.email = String(payload.email || '').trim();
      payload.country = String(payload.country || 'IR').trim().toUpperCase();
      payload.state = String(payload.state || '').trim();
      payload.city = String(payload.city || '').trim();
      payload.postcode = normalizeDigits(payload.postcode).replace(/[\s-]+/g, '');
      payload.address_1 = String(payload.address_1 || '').trim();
      payload.address_2 = String(payload.address_2 || '').trim();
      payload.company = String(payload.company || '').trim();
      payload.note = String(payload.note || '').trim();
      if (payload.first_name.length < 2 || payload.last_name.length < 2) {
        showError('نام و نام خانوادگی معتبر را وارد کنید.');
        return;
      }
      if (!isValidNationalCode(payload.national_code)) {
        showError('کد ملی ۱۰ رقمی معتبر وارد کنید.');
        return;
      }
      if (!/^09\d{9}$/.test(payload.mobile)) {
        showError('شماره موبایل ۱۱ رقمی معتبر وارد کنید.');
        return;
      }
      if (payload.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) {
        showError('آدرس ایمیل معتبر نیست.');
        return;
      }
      if (!payload.state || payload.city.length < 2) {
        showError('استان و شهر را به‌درستی وارد کنید.');
        return;
      }
      if (payload.country === 'IR' ? !/^\d{10}$/.test(payload.postcode) : !/^[A-Za-z0-9 ]{3,16}$/.test(payload.postcode)) {
        showError(payload.country === 'IR' ? 'کد پستی ۱۰ رقمی معتبر وارد کنید.' : 'کد پستی معتبر وارد کنید.');
        return;
      }
      if (payload.address_1.length < 8) {
        showError('نشانی کامل را وارد کنید.');
        return;
      }
      if (errorEl) {
        errorEl.hidden = true;
        errorEl.textContent = '';
      }
      busy = true;
      draw();
      try {
        const result = await J.api('orders', payload);
        layout.hidden = true;
        const success = document.querySelector('.success-box');
        success.hidden = false;
        success.querySelector('bdi').textContent = result.code;
        success.querySelector('button').onclick = async () => {
          const ok = await copyText(result.code);
          toast(ok ? 'کد کپی شد' : result.code);
        };
        const metaEl = success.querySelector('[data-success-meta]');
        if (metaEl) {
          metaEl.replaceChildren();
          const toFaDigits = (raw) => String(raw || '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
          const pushMeta = (label, val) => {
            if (!val) return;
            const item = node('div', '');
            const bdi = node('bdi', toFaDigits(val));
            bdi.dir = 'ltr';
            const dd = node('dd', '');
            dd.append(bdi);
            item.append(node('dt', label), dd);
            metaEl.append(item);
          };
          pushMeta('کد ملی خریدار', result.national_code || payload.national_code);
          pushMeta('شماره موبایل', result.mobile || payload.mobile);
          metaEl.hidden = !metaEl.childNodes.length;
        }
        for (const step of document.querySelectorAll('.order-steps li')) step.removeAttribute('aria-current');
        document.querySelector('.order-steps li:last-child').setAttribute('aria-current', 'step');
        await J.sync();
      } catch (err) {
        if (err?.name !== 'AbortError') showError(err.message);
      } finally {
        busy = false;
        draw();
      }
    };
  }
  let trackingRevision = 0;
  if (tracking) {
    const result = document.querySelector('.tracking-result');
    const submitBtn = tracking.querySelector('button[type="submit"], button');
    const submitHtml = submitBtn ? submitBtn.innerHTML : '';
    const normalizeMobile = (raw) =>
      String(raw || '')
        .replace(/[۰-۹]/g, (c) => String(c.charCodeAt(0) - 1776))
        .replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632))
        .replace(/[\s()-]/g, '')
        .replace(/^(?:\+98|0098)/, '0');
    const showMessage = (state, message) => {
      if (!result) return;
      result.hidden = false;
      result.dataset.state = state;
      result.setAttribute('role', state === 'error' ? 'alert' : 'status');
      result.textContent = message;
    };
    const clearResult = () => {
      if (!result) return;
      trackingRevision++;
      result.hidden = true;
      delete result.dataset.state;
      result.replaceChildren();
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = submitHtml;
      }
    };
    tracking.addEventListener('input', clearResult);
    tracking.onsubmit = async (e) => {
      e.preventDefault();
      const raw = Object.fromEntries(new FormData(tracking));
      const code = String(raw.code || '').trim();
      const mobile = normalizeMobile(raw.mobile);
      if (!code || !/^09\d{9}$/.test(mobile)) {
        showMessage('error', 'کد پیگیری و شماره موبایل ۱۱ رقمی معتبر را وارد کنید.');
        return;
      }
      const revision = ++trackingRevision;
      showMessage('loading', 'در حال بررسی…');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'در حال بررسی…';
      }
      try {
        const order = await J.api('orders', null, { code }, { 'X-Jaam-Mobile': mobile });
        if (revision !== trackingRevision) return;
        const date =
          order.date_jalali ||
          (order.date
            ? new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
                timeZone: 'Asia/Tehran',
                dateStyle: 'long',
              }).format(order.date * 1000)
            : '');
        const heading = node('strong', '');
        heading.innerHTML =
          '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76" /><path d="m16 9-5.5 5.5L8 12" /></svg>';
        heading.append(document.createTextNode(order.status || ''));

        const meta = node('dl', '', 'tracking-meta');
        const addRow = (label, value, ltr = false) => {
          const row = node('div', '', 'tracking-row');
          const dd = node('dd', '');
          if (ltr) {
            const bdi = node('bdi', value);
            bdi.dir = 'ltr';
            dd.append(bdi);
          } else {
            dd.textContent = value;
          }
          row.append(node('dt', label), dd);
          meta.append(row);
        };
        if (order.code) addRow('کد پیگیری', String(order.code), true);
        if (date) addRow('تاریخ ثبت', date);
        if (Number.isFinite(Number(order.total))) addRow('مبلغ سفارش', `${fa(order.total)} تومان`);
        if (order.postal_carrier) addRow('روش ارسال', String(order.postal_carrier));
        if (order.postal_code) {
          const row = node('div', '', 'tracking-row is-postal');
          const dd = node('dd', '', 'tracking-postal-value');
          const bdi = node('bdi', String(order.postal_code));
          bdi.dir = 'ltr';
          const copyBtn = node('button', 'کپی', 'jaam-postal-copy');
          copyBtn.type = 'button';
          copyBtn.dataset.copyCode = String(order.postal_code);
          dd.append(bdi, copyBtn);
          if (order.postal_url) {
            const trackLink = node('a', 'رهگیری', 'jaam-postal-track');
            trackLink.href = String(order.postal_url);
            trackLink.target = '_blank';
            trackLink.rel = 'noopener noreferrer';
            dd.append(trackLink);
          }
          row.append(node('dt', 'کد پیگیری پستی'), dd);
          meta.append(row);
        }

        result.hidden = false;
        result.dataset.state = 'success';
        result.setAttribute('role', 'status');
        result.replaceChildren(heading, meta);
      } catch (err) {
        if (revision === trackingRevision && err?.name !== 'AbortError') {
          showMessage('error', err?.message || 'ارتباط برقرار نشد. دوباره تلاش کنید.');
        }
      } finally {
        if (revision === trackingRevision && submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = submitHtml;
        }
      }
    };
  }
  async function copyText(text) {
    if (navigator.clipboard?.writeText) {
      try {
        await navigator.clipboard.writeText(text);
        return true;
      } catch {
        // Fallback for non-HTTPS or denied clipboard permission.
      }
    }
    const ta = document.createElement('textarea');
    ta.value = String(text);
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;inset-inline-start:-9999px;top:0;opacity:0;';
    document.body.append(ta);
    ta.select();
    let ok = false;
    try {
      ok = document.execCommand('copy');
    } catch {
      ok = false;
    }
    ta.remove();
    return ok;
  }
  document.addEventListener('click', async (event) => {
    const btn = event.target instanceof Element ? event.target.closest('[data-copy-code]') : null;
    if (!btn) return;
    const code = String(btn.dataset.copyCode || '').trim();
    if (!code) return;
    const ok = await copyText(code);
    toast(ok ? 'کد پیگیری کپی شد' : code);
  });
}
if (window.jaam) orders();
else window.addEventListener('jaam:ready', orders, { once: true });
