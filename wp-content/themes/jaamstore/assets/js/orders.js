(() => {
  const store = () => window.JaamStore;
  const fa = value => (store() ? store().fa(value) : String(value));
  const icon = (name, size) => (store() ? store().icon(name, size) : '');
  const esc = value => (store() ? store().escapeHtml(value) : String(value));
  const money = amount => (store() ? store().money(amount) : '');

  const normalizePhone = value => (store() ? store().latin(value).replace(/[\s\-]/g, '') : String(value));
  const phonePattern = /^09\d{9}$/;
  const endpoint = path => (store() ? store().endpoint(path) : `/${path}`);
  const headers = () => (store() ? store().headers() : { 'Content-Type': 'application/json' });

  // ---------- cart rows + summary ----------
  const emptyCartHtml = () => `
    <div class="empty-state">
      <div class="empty-symbol">${icon('shopping-cart', 32)}</div>
      <h2>سبد خرید شما خالی است</h2>
      <p>برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.</p>
      <a class="button yellow" href="${esc(window.JaamRest?.shop || '/')}">مشاهده محصولات ${icon('arrow-left', 18)}</a>
    </div>`;

  function rowHtml(item) {
    const quantity = Math.max(1, Math.min(20, Number(item.quantity) || 1));
    return `
      <article class="cart-item" data-cart-item="${item.id}">
        <a class="cart-thumb" href="${esc(item.url || '#')}">
          <img src="${esc(item.image || '')}" data-jaam-fallback="${esc(item.fallback || '')}" alt="" width="120" height="126" loading="lazy">
        </a>
        <div class="cart-description">
          <a href="${esc(item.url || '#')}">${esc(item.name || `کالا ${item.id}`)}</a>
          <p>${esc(item.caption || '')}</p>
        </div>
        <div class="cart-actions">
          <button type="button" class="icon-button" data-store="favorites" data-id="${item.id}" aria-pressed="false" aria-label="افزودن به علاقه‌مندی‌ها" title="علاقه‌مندی">${icon('heart', 19)}</button>
          <button type="button" class="icon-button delete-item" data-cart-remove="${item.id}" title="حذف از سبد" aria-label="حذف از سبد">${icon('trash-2', 19)}</button>
        </div>
        <div class="quantity">
          <button type="button" data-qty="1" data-qty-id="${item.id}" aria-label="افزایش تعداد"${quantity >= 20 ? ' disabled' : ''}>${icon('plus', 17)}</button>
          <b data-qty-value>${fa(quantity)}</b>
          <button type="button" data-qty="-1" data-qty-id="${item.id}" aria-label="کاهش تعداد"${quantity <= 1 ? ' disabled' : ''}>${icon('minus', 17)}</button>
        </div>
        <span class="money"><b>${money((item.price || 0) * quantity)}</b></span>
      </article>`;
  }

  let cartSignature = null;
  let summarySignature = null;

  function renderCart(state) {
    const holder = document.querySelector('[data-cart-items]');
    if (!holder) return;
    const cart = Array.isArray(state.cart) ? state.cart : [];
    // A bare-id entry (offline, pre-phase-6 storage) must never wipe the
    // richer server-rendered rows — keep the DOM until real data arrives.
    if (cart.some(item => !item || !item.name)) return;
    const signature = cart.map(item => `${item.id}:${item.quantity || 1}`).join(',');
    if (signature === cartSignature) return;
    cartSignature = signature;
    const layout = holder.closest('.order-layout');
    if (!cart.length) {
      if (layout) layout.innerHTML = emptyCartHtml();
      else { holder.innerHTML = ''; holder.hidden = true; }
      return;
    }
    holder.hidden = false;
    holder.innerHTML = cart.map(rowHtml).join('');
    store()?.syncButtons();
  }

  function renderSummary(state) {
    const summary = document.querySelector('[data-summary]');
    if (!summary) return;
    const cart = Array.isArray(state.cart) ? state.cart : [];
    if (cart.some(item => !item || item.price === undefined || item.price === null)) return;
    const signature = JSON.stringify(cart.map(item => [item.id, item.quantity || 1, item.price]));
    if (signature === summarySignature) return;
    summarySignature = signature;
    const total = cart.reduce((sum, item) => sum + (item.price || 0) * (item.quantity || 1), 0);
    const count = cart.reduce((sum, item) => sum + (item.quantity || 1), 0);
    const counter = summary.querySelector('[data-summary-count]');
    if (counter) counter.textContent = `${fa(count)} عدد`;
    const totalNode = summary.querySelector('[data-summary-total]');
    if (totalNode) totalNode.innerHTML = money(total);
    const previews = summary.querySelector('[data-previews]');
    if (previews) {
      previews.innerHTML = cart.map(item => `
        <div class="order-preview" data-preview="${item.id}">
          <img src="${esc(item.image || '')}" data-jaam-fallback="${esc(item.fallback || '')}" alt="" width="46" height="46" loading="lazy">
          <div>
            <b>${esc(item.name || `کالا ${item.id}`)}</b>
            <p>${fa(item.quantity || 1)} عدد ـ ${esc(item.caption || '')}</p>
          </div>
        </div>`).join('');
    }
  }

  // ---------- success box ----------
  function successHtml(code) {
    return `
      <div class="success-box" data-success>
        ${icon('circle-check-big', 48)}
        <h1>درخواست شما ثبت شد</h1>
        <p>کد پیگیری را نگه دارید. این درخواست در انتظار تأیید قیمت و موجودی است و پرداختی انجام نشده است.</p>
        <div class="code-box">
          <span>کد پیگیری</span>
          <strong dir="ltr">${esc(code)}</strong>
          <button type="button" data-copy aria-label="کپی کد پیگیری">${icon('clipboard', 19)}</button>
        </div>
        <a class="button dark" href="${esc((window.JaamRest?.tracing || '') + '?code=' + encodeURIComponent(code))}">
          پیگیری درخواست ${icon('arrow-left', 18)}
        </a>
      </div>`;
  }

  function showSuccess(code) {
    const main = document.querySelector('main.order-page') || document.querySelector('main');
    if (main) {
      main.innerHTML = successHtml(code);
      window.scrollTo(0, 0);
    }
  }

  // ---------- checkout ----------
  function formError(form, message, field) {
    const slot = form.querySelector('[data-form-error]');
    if (slot) {
      slot.hidden = !message;
      slot.textContent = message || '';
    }
    if (field) form.querySelector(`[name="${field}"]`)?.focus();
    return false;
  }

  async function submitOrder(form) {
    const values = new FormData(form);
    const name = String(values.get('name') || '').trim();
    const phone = normalizePhone(String(values.get('phone') || ''));
    const address = String(values.get('address') || '').trim();
    if (name.length < 3) return formError(form, 'نام و نام خانوادگی را کامل وارد کنید.', 'name');
    if (!phonePattern.test(phone)) return formError(form, 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.', 'phone');
    if (address.length < 10) return formError(form, 'نشانی تحویل را به صورت کامل بنویسید.', 'address');
    const cart = (store()?.state?.cart || []).map(item => ({ id: Number(item.id), quantity: Number(item.quantity) || 1 }));
    if (!cart.length) return formError(form, 'سبد خرید شما خالی است.', null);

    const submit = form.querySelector('[data-order-submit]');
    const gateway = form.querySelector('[name="gateway"]:checked');
    const busy = submit?.dataset.busy === '1';
    if (busy) return false;
    if (submit) {
      submit.dataset.busy = '1';
      submit.disabled = true;
      submit.innerHTML = `در حال ثبت… ${icon('loader-circle', 18)}`;
      submit.querySelector('svg')?.classList.add('spin');
    }
    formError(form, '', null);
    try {
      const payload = { name, phone, address, items: cart };
      if (gateway) payload.gateway = gateway.value;
      const response = await fetch(endpoint('orders'), {
        method: 'POST',
        headers: headers(),
        body: JSON.stringify(payload),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        formError(form, data.message || 'ثبت درخواست انجام نشد. لطفاً دوباره تلاش کنید.', null);
        return false;
      }
      if (data.redirect) {
        window.location.href = data.redirect;
        return true;
      }
      store()?.clearCart();
      showSuccess(String(data.code || ''));
      return true;
    } catch {
      formError(form, 'ثبت درخواست انجام نشد. لطفاً اتصال اینترنت را بررسی کنید.', null);
      return false;
    } finally {
      if (submit && submit.isConnected) {
        submit.dataset.busy = '0';
        submit.disabled = false;
        submit.innerHTML = `ثبت درخواست سفارش ${icon('arrow-left', 19)}`;
      }
    }
  }

  // ---------- tracing ----------
  async function traceOrder(form) {
    const values = new FormData(form);
    const code = String(values.get('code') || '').trim();
    const phone = normalizePhone(String(values.get('phone') || ''));
    const result = document.querySelector('[data-trace-result]');
    if (!code || !phonePattern.test(phone)) {
      formError(form, 'کد پیگیری و شماره موبایل ۱۱ رقمی را وارد کنید.', null);
      if (result) result.hidden = true;
      return false;
    }
    const button = form.querySelector('[data-trace-submit]');
    if (button) {
      button.disabled = true;
      button.innerHTML = `در حال جستجو… ${icon('loader-circle', 18)}`;
      button.querySelector('svg')?.classList.add('spin');
    }
    formError(form, '', null);
    if (result) result.hidden = true;
    try {
      const params = new URLSearchParams({ code, phone });
      const response = await fetch(endpoint(`orders?${params}`), {
        cache: 'no-store',
        headers: headers(),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        formError(form, data.message || 'سفارشی با این مشخصات پیدا نشد.', null);
        return false;
      }
      if (result) {
        const created = Number(data.created) * 1000;
        const date = Number.isFinite(created) && created > 0
          ? new Date(created).toLocaleDateString('fa-IR')
          : '—';
        result.innerHTML = `
          <strong>${icon('badge-check', 20)} ${esc(data.label || data.status || '')}</strong>
          <p>کد درخواست: <bdi>${esc(data.code || '')}</bdi> • ${esc(date)}</p>
          <p>مبلغ تقریبی: ${money(data.total_toman || 0).replace(' <small>تومان</small>', '')} تومان</p>`;
        result.hidden = false;
      }
      return true;
    } catch {
      formError(form, 'اتصال برقرار نشد. دوباره تلاش کنید.', null);
      return false;
    } finally {
      if (button && button.isConnected) {
        button.disabled = false;
        button.innerHTML = `پیگیری درخواست ${icon('arrow-left', 18)}`;
      }
    }
  }

  // ---------- copy ----------
  async function copyCode(button) {
    const code = button.closest('.code-box')?.querySelector('strong')?.textContent || '';
    if (!code) return;
    try {
      await navigator.clipboard.writeText(code);
      button.innerHTML = icon('check', 19);
    } catch {
      const strong = button.closest('.code-box')?.querySelector('strong');
      if (strong && window.getSelection) {
        const range = document.createRange();
        range.selectNodeContents(strong);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
      }
    }
  }

  // ---------- events ----------
  document.addEventListener('click', event => {
    const qty = event.target.closest('[data-qty]');
    if (qty && !qty.disabled) {
      const id = Number(qty.dataset.qtyId || qty.closest('[data-cart-item]')?.dataset.cartItem);
      store()?.changeQuantity(id, Number(qty.dataset.qty));
      return;
    }
    const remove = event.target.closest('[data-cart-remove]');
    if (remove) {
      store()?.removeCart(Number(remove.dataset.cartRemove));
      return;
    }
    const copy = event.target.closest('[data-copy]');
    if (copy) {
      copyCode(copy);
    }
  });

  document.addEventListener('submit', event => {
    const order = event.target.closest('[data-order-form]');
    if (order) {
      event.preventDefault();
      submitOrder(order);
      return;
    }
    const trace = event.target.closest('[data-trace-form]');
    if (trace) {
      event.preventDefault();
      traceOrder(trace);
    }
  });

  function onState(state) {
    renderCart(state);
    renderSummary(state);
  }
  window.addEventListener('jaam:state', event => onState(event.detail || {}));
  onState(store()?.state || {});

  // The success link lands on /tracing?code=… — prefill and step forward.
  const traceForm = document.querySelector('[data-trace-form]');
  if (traceForm) {
    const fromUrl = new URLSearchParams(window.location.search).get('code');
    const field = traceForm.querySelector('[name="code"]');
    if (fromUrl && field && !field.value) {
      field.value = fromUrl;
      traceForm.querySelector('[name="phone"]')?.focus();
    }
  }
})();
