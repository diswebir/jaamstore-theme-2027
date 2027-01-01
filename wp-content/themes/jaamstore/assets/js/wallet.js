const root = document.querySelector('[data-jaam-wallet]');
const apiCfg = document.querySelector('#jaam-api')?.dataset;

if (root && apiCfg) {
  let cfg = {};
  try { cfg = JSON.parse(root.dataset.config || '{}') || {}; } catch { cfg = {}; }
  const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  const ONES = [
    '',
    'یک',
    'دو',
    'سه',
    'چهار',
    'پنج',
    'شش',
    'هفت',
    'هشت',
    'نه',
    'ده',
    'یازده',
    'دوازده',
    'سیزده',
    'چهارده',
    'پانزده',
    'شانزده',
    'هفده',
    'هجده',
    'نوزده',
  ];
  const TENS = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
  const HUNDREDS = [
    '',
    'یکصد',
    'دویست',
    'سیصد',
    'چهارصد',
    'پانصد',
    'ششصد',
    'هفتصد',
    'هشتصد',
    'نهصد',
  ];
  const SCALES = ['', 'هزار', 'میلیون', 'میلیارد', 'تریلیون'];

  const toFa = (v) => String(v).replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
  const toLatinDigits = (v) =>
    String(v)
      .replace(/[۰-۹]/g, (c) => String(c.charCodeAt(0) - 0x06f0))
      .replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 0x0660))
      .replace(/[^\d]/g, '');
  const fmtMoney = (n) => toFa(Number(n || 0).toLocaleString('en-US').replace(/,/g, '٬'));
  const notify = (detail) =>
    document.dispatchEvent(new CustomEvent('jaam:toast', { detail }));

  function chunkToFa(n) {
    const parts = [];
    const h = Math.floor(n / 100);
    const rem = n % 100;
    if (h) parts.push(HUNDREDS[h]);
    if (rem > 0 && rem < 20) parts.push(ONES[rem]);
    else if (rem >= 20) {
      parts.push(TENS[Math.floor(rem / 10)]);
      if (rem % 10) parts.push(ONES[rem % 10]);
    }
    return parts.join(' و ');
  }

  function amountWords(val) {
    let n = Math.floor(Number(val) || 0);
    if (n <= 0) return '';
    const groups = [];
    let scale = 0;
    while (n > 0 && scale < SCALES.length) {
      const chunk = n % 1000;
      if (chunk > 0) {
        const text = chunkToFa(chunk);
        groups.unshift(SCALES[scale] ? `${text} ${SCALES[scale]}` : text);
      }
      n = Math.floor(n / 1000);
      scale += 1;
    }
    return `${groups.join(' و ')} تومان`;
  }

  function apiUrl(path, params = {}) {
    const base = String(apiCfg.api || '').replace(/\/+$/, '');
    const clean = String(path || '').replace(/^\/+/, '');
    const url = new URL(`${base}/${clean}`, location.href);
    Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, String(v)));
    return url;
  }

  async function req(path, options = {}, params = {}) {
    const res = await fetch(apiUrl(path, params), {
      credentials: 'same-origin',
      cache: 'no-store',
      ...options,
      headers: {
        'X-WP-Nonce': apiCfg.nonce,
        ...(options.headers || {}),
      },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.message || 'خطا در برقراری ارتباط با سرور.');
    }
    return data;
  }

  // Tabs
  function setTab(tab) {
    root.querySelectorAll('[data-jw-tab]').forEach((btn) => {
      btn.setAttribute('aria-selected', String(btn.dataset.jwTab === tab));
    });
    root.querySelectorAll('[data-jw-pane]').forEach((pane) => {
      pane.hidden = pane.dataset.jwPane !== tab;
    });
  }
  root.querySelectorAll('[data-jw-tab]').forEach((btn) => {
    btn.addEventListener('click', () => setTab(btn.dataset.jwTab));
  });
  root.querySelectorAll('[data-jw-go]').forEach((btn) => {
    btn.addEventListener('click', () => setTab(btn.dataset.jwGo));
  });
  const initTab = new URLSearchParams(location.search).get('tab');
  if (initTab && ['overview', 'topup', 'transfer', 'history'].includes(initTab)) {
    setTab(initTab);
  }

  // Amount inputs with live Persian words
  function bindAmount(input, wordsEl, chipWrap) {
    if (!input) return () => 0;
    const min = Number(cfg.minTopup || 50000);
    const max = Number(cfg.maxTopup || 50000000);
    const sync = (raw) => {
      const digits = toLatinDigits(raw);
      const num = Number(digits || 0);
      input.value = digits ? fmtMoney(num) : '';
      if (wordsEl) {
        if (num > 0 && num < min) {
          wordsEl.classList.add('is-error');
          wordsEl.textContent = `حداقل مبلغ مجاز ${fmtMoney(min)} تومان است.`;
        } else if (num > max) {
          wordsEl.classList.add('is-error');
          wordsEl.textContent = `حداکثر مبلغ مجاز ${fmtMoney(max)} تومان است.`;
        } else {
          wordsEl.classList.remove('is-error');
          wordsEl.textContent = num > 0 ? amountWords(num) : '';
        }
      }
      if (chipWrap) {
        chipWrap.querySelectorAll('[data-jw-preset]').forEach((c) => {
          c.classList.toggle('is-active', Number(c.dataset.jwPreset) === num);
        });
      }
    };
    sync(input.value);
    input.addEventListener('input', () => sync(input.value));
    if (chipWrap) {
      chipWrap.querySelectorAll('[data-jw-preset]').forEach((chip) => {
        chip.addEventListener('click', () => sync(chip.dataset.jwPreset));
      });
    }
    return () => Number(toLatinDigits(input.value) || 0);
  }

  function showErr(el, msg) {
    if (!el) return;
    el.textContent = msg || '';
    el.hidden = !msg;
  }

  // Online top-up form
  const topupForm = root.querySelector('[data-jw-topup-form]');
  if (topupForm) {
    const getAmt = bindAmount(
      topupForm.querySelector('#jw-topup-amount'),
      topupForm.querySelector('[data-jw-topup-words]'),
      topupForm.querySelector('[data-jw-chips]'),
    );
    const errEl = topupForm.querySelector('[data-jw-topup-error]');
    const submitBtn = topupForm.querySelector('button[type="submit"]');
    window.addEventListener('pageshow', () => {
      if (submitBtn) submitBtn.disabled = false;
    });
    topupForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      showErr(errEl, '');
      const amount = getAmt();
      if (amount < Number(cfg.minTopup || 50000) || amount > Number(cfg.maxTopup || 50000000)) {
        showErr(errEl, `مبلغ شارژ باید بین ${fmtMoney(cfg.minTopup)} تا ${fmtMoney(cfg.maxTopup)} تومان باشد.`);
        return;
      }
      if (submitBtn) submitBtn.disabled = true;
      try {
        const res = await req('wallet/topup', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ amount }),
        });
        let target = '';
        if (res.pay_url) {
          const parsed = new URL(String(res.pay_url), location.href);
          if (['http:', 'https:'].includes(parsed.protocol)) {
            target = parsed.href;
          }
        }
        if (target) {
          location.href = target;
        } else {
          showErr(errEl, 'لینک انتقال به درگاه پرداخت دریافت نشد.');
          if (submitBtn) submitBtn.disabled = false;
        }
      } catch (err) {
        showErr(errEl, err.message);
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }

  // Transfer lock UI toggle
  function applyPending(transfer) {
    const locked = Boolean(transfer && transfer.id);
    const unlockedEl = root.querySelector('[data-jw-transfer-unlocked]');
    const lockedEl = root.querySelector('[data-jw-transfer-locked]');
    const bannerEl = root.querySelector('[data-jw-pending-banner]');
    const dotEl = root.querySelector('[data-jw-lock-dot]');
    if (unlockedEl) unlockedEl.hidden = locked;
    if (lockedEl) lockedEl.hidden = !locked;
    if (bannerEl) bannerEl.hidden = !locked;
    if (dotEl) dotEl.hidden = !locked;
    if (!locked) return;
    const setText = (sel, txt) => {
      const el = root.querySelector(sel);
      if (el) el.textContent = txt || '';
    };
    setText('[data-jw-lk-title]', `درخواست حواله شماره #${transfer.code || `TRF-${transfer.id}`}`);
    setText('[data-jw-lk-amount]', transfer.amount_formatted || '');
    setText('[data-jw-lk-ref]', toFa(transfer.reference_no || ''));
    setText('[data-jw-lk-dest]', transfer.dest_label || '');
    setText('[data-jw-lk-date]', transfer.paid_at_jalali || '');
    setText(
      '[data-jw-banner-text]',
      `${transfer.amount_formatted || ''} • کد پیگیری ${toFa(transfer.reference_no || '')}`,
    );
    const cancelBtn = root.querySelector('[data-jw-cancel-transfer]');
    if (cancelBtn) cancelBtn.dataset.id = String(transfer.id);
    const imgLink = root.querySelector('[data-jw-lk-receipt-link]');
    const imgEl = root.querySelector('[data-jw-lk-receipt-img]');
    if (imgLink && imgEl && transfer.receipt_url) {
      imgLink.href = transfer.receipt_url;
      imgEl.src = transfer.receipt_url;
      imgLink.hidden = false;
    }
  }

  // Destination bank card selector
  const bankGrid = root.querySelector('[data-jw-bank-grid]');
  const destInput = root.querySelector('[data-jw-dest-input]');
  let resetBankCard = () => {};
  if (bankGrid && destInput) {
    const cards = [...bankGrid.querySelectorAll('[data-jw-dest]')];
    const choose = (card) => {
      if (!card) return;
      destInput.value = card.dataset.jwDest;
      cards.forEach((c) => {
        const active = c === card;
        c.classList.toggle('is-selected', active);
        c.setAttribute('aria-checked', String(active));
      });
    };
    resetBankCard = () => choose(cards[0]);
    cards.forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('[data-copy]')) return;
        choose(card);
      });
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          choose(card);
        }
      });
    });
  }

  // Card-to-card transfer form & receipt dropzone
  const trfForm = root.querySelector('[data-jw-transfer-form]');
  if (trfForm) {
    const getTrfAmt = bindAmount(
      trfForm.querySelector('#jw-trf-amount'),
      trfForm.querySelector('[data-jw-trf-words]'),
      null,
    );
    const dz = trfForm.querySelector('[data-jw-dropzone]');
    const fileInput = trfForm.querySelector('#jw-receipt-input');
    const dzEmpty = trfForm.querySelector('[data-jw-dz-empty]');
    const dzPrev = trfForm.querySelector('[data-jw-dz-preview]');
    const dzImg = trfForm.querySelector('[data-jw-dz-img]');
    const dzName = trfForm.querySelector('[data-jw-dz-name]');
    const dzSize = trfForm.querySelector('[data-jw-dz-size]');
    const dzRemove = trfForm.querySelector('[data-jw-dz-remove]');
    const errEl = trfForm.querySelector('[data-jw-trf-error]');
    const submitBtn = trfForm.querySelector('button[type="submit"]');
    let pickedFile = null;

    const clearPicked = () => {
      pickedFile = null;
      if (fileInput) fileInput.value = '';
      if (dzImg) dzImg.removeAttribute('src');
      if (dzEmpty) dzEmpty.hidden = false;
      if (dzPrev) dzPrev.hidden = true;
    };

    const previewFile = (file) => {
      showErr(errEl, '');
      if (!file) {
        clearPicked();
        return;
      }
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        clearPicked();
        showErr(errEl, 'فقط تصاویر JPG، PNG یا WEBP مجاز هستند.');
        return;
      }
      const maxBytes = Number(cfg.maxReceiptMb || 5) * 1024 * 1024;
      if (file.size > maxBytes) {
        clearPicked();
        showErr(errEl, `حداکثر حجم مجاز رسید ${fmtMoney(cfg.maxReceiptMb || 5)} مگابایت است.`);
        return;
      }
      pickedFile = file;
      const reader = new FileReader();
      reader.onload = () => {
        if (pickedFile !== file) return;
        if (dzImg) dzImg.src = String(reader.result || '');
        if (dzName) dzName.textContent = file.name;
        if (dzSize) dzSize.textContent = `${toFa(Math.max(1, Math.round(file.size / 1024)))} کیلوبایت • آماده ارسال`;
        if (dzEmpty) dzEmpty.hidden = true;
        if (dzPrev) dzPrev.hidden = false;
      };
      reader.onerror = () => {
        if (pickedFile !== file) return;
        clearPicked();
        showErr(errEl, 'خواندن تصویر رسید ناموفق بود.');
      };
      reader.readAsDataURL(file);
    };

    if (fileInput) {
      fileInput.addEventListener('change', () => previewFile(fileInput.files?.[0] || null));
    }
    if (dz) {
      dz.addEventListener('dragover', (e) => {
        e.preventDefault();
        dz.classList.add('is-drag');
      });
      dz.addEventListener('dragleave', () => dz.classList.remove('is-drag'));
      dz.addEventListener('drop', (e) => {
        e.preventDefault();
        dz.classList.remove('is-drag');
        if (e.dataTransfer?.files?.[0]) previewFile(e.dataTransfer.files[0]);
      });
    }
    if (dzRemove) {
      dzRemove.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        clearPicked();
      });
    }

    trfForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      showErr(errEl, '');
      const amount = getTrfAmt();
      const refNo = trfForm.querySelector('#jw-trf-ref')?.value.trim() || '';
      const paidAt = trfForm.querySelector('#jw-trf-date')?.value.trim() || '';
      const last4 = trfForm.querySelector('#jw-trf-last4')?.value.trim() || '';
      if (amount < Number(cfg.minTopup || 50000) || amount > Number(cfg.maxTopup || 50000000)) {
        showErr(errEl, `مبلغ حواله باید بین ${fmtMoney(cfg.minTopup)} تا ${fmtMoney(cfg.maxTopup)} تومان باشد.`);
        return;
      }
      if (refNo.length < 4) {
        showErr(errEl, 'لطفاً شماره پیگیری بانکی معتبر (حداقل ۴ کاراکتر) وارد کنید.');
        return;
      }
      if (!pickedFile) {
        showErr(errEl, 'لطفاً تصویر رسید واریز را انتخاب کنید.');
        return;
      }
      const fd = new FormData();
      fd.append('dest_index', destInput?.value || '0');
      fd.append('amount', String(amount));
      fd.append('reference_no', refNo);
      fd.append('paid_at', paidAt);
      fd.append('sender_card_last4', last4);
      fd.append('receipt', pickedFile);
      submitBtn.disabled = true;
      try {
        const res = await req('wallet/transfer', { method: 'POST', body: fd });
        applyPending(res.transfer);
        notify('درخواست حواله ثبت شد و در انتظار بررسی تیم مالی است.');
        trfForm.reset();
        resetBankCard();
        const trfWords = trfForm.querySelector('[data-jw-trf-words]');
        if (trfWords) {
          trfWords.textContent = '';
          trfWords.classList.remove('is-error');
        }
        clearPicked();
      } catch (err) {
        showErr(errEl, err.message);
      } finally {
        submitBtn.disabled = false;
      }
    });
  }

  // Cancel pending transfer
  const cancelBtn = root.querySelector('[data-jw-cancel-transfer]');
  if (cancelBtn) {
    cancelBtn.addEventListener('click', async () => {
      const id = Number(cancelBtn.dataset.id || 0);
      if (!id) return;
      cancelBtn.disabled = true;
      try {
        await req('wallet/transfer/cancel', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id }),
        });
        applyPending(null);
        notify('درخواست حواله لغو شد؛ اکنون می‌توانید درخواست جدید ثبت کنید.');
      } catch (err) {
        notify(err.message);
      } finally {
        cancelBtn.disabled = false;
      }
    });
  }

  // History filtering & pagination
  const historyList = root.querySelector('[data-jw-history-list]');
  const historyCount = root.querySelector('[data-jw-history-count]');
  const pager = root.querySelector('[data-jw-pager]');
  const pageInfo = root.querySelector('[data-jw-page-info]');
  const prevBtn = root.querySelector('[data-jw-page-prev]');
  const nextBtn = root.querySelector('[data-jw-page-next]');
  let currentFilter = 'all';
  let currentPage = Number(pager?.dataset.page || 1);

  function renderTxRow(tx) {
    const isCredit = tx.direction === 'credit';
    const row = document.createElement('div');
    row.className = 'jw-tx-row';

    const ico = document.createElement('div');
    ico.className = `jw-tx-ico ${isCredit ? 'is-credit' : 'is-debit'}`;
    ico.setAttribute('aria-hidden', 'true');
    ico.textContent = isCredit ? '+' : '−';

    const title = document.createElement('div');
    title.className = 'jw-tx-title';
    const strong = document.createElement('strong');
    strong.textContent = tx.note || tx.kind_label;
    const small = document.createElement('small');
    const tag = document.createElement('span');
    tag.className = 'jw-tx-tag';
    tag.textContent = tx.kind_label;
    small.append(tag);
    if (tx.order_url) {
      const a = document.createElement('a');
      a.className = 'jw-order-link tnum';
      a.href = tx.order_url;
      a.textContent = `سفارش #${toFa(tx.ref_id)}`;
      small.append(a);
    }
    title.append(strong, small);

    const date = document.createElement('div');
    date.className = 'jw-tx-date tnum';
    date.textContent = tx.created_jalali || '';

    const after = document.createElement('div');
    after.className = 'jw-tx-after tnum';
    after.textContent = 'مانده: ';
    const b = document.createElement('b');
    b.textContent = fmtMoney(tx.balance_after);
    after.append(b);

    const amount = document.createElement('div');
    amount.className = `jw-tx-amount ${isCredit ? 'is-credit' : 'is-debit'} tnum`;
    amount.textContent = `${isCredit ? '+' : '−'}${fmtMoney(tx.amount)} تومان`;

    row.append(ico, title, date, after, amount);
    return row;
  }

  let historySeq = 0;
  async function loadHistory(filter, page) {
    if (!historyList) return;
    const seq = ++historySeq;
    currentFilter = filter;
    currentPage = page;
    historyList.setAttribute('aria-busy', 'true');
    try {
      const res = await req('wallet', { method: 'GET' }, { filter, page });
      if (seq !== historySeq) return;
      const hist = res.history || { items: [], total: 0, page: 1, pages: 1 };
      historyList.replaceChildren();
      if (!hist.items.length) {
        const empty = document.createElement('p');
        empty.className = 'jw-empty';
        empty.textContent = 'تراکنشی یافت نشد.';
        historyList.append(empty);
      } else {
        hist.items.forEach((tx) => historyList.append(renderTxRow(tx)));
      }
      if (historyCount) historyCount.textContent = `${toFa(hist.total)} تراکنش`;
      if (pager) {
        pager.hidden = hist.pages <= 1;
        pager.dataset.page = String(hist.page);
        pager.dataset.pages = String(hist.pages);
      }
      if (pageInfo) pageInfo.textContent = `${toFa(hist.page)} از ${toFa(hist.pages)}`;
      if (prevBtn) prevBtn.disabled = hist.page <= 1;
      if (nextBtn) nextBtn.disabled = hist.page >= hist.pages;
    } catch (err) {
      if (seq === historySeq) notify(err.message);
    } finally {
      if (seq === historySeq) historyList.removeAttribute('aria-busy');
    }
  }

  root.querySelectorAll('[data-jw-filter]').forEach((pill) => {
    pill.addEventListener('click', () => {
      root.querySelectorAll('[data-jw-filter]').forEach((p) => p.setAttribute('aria-pressed', 'false'));
      pill.setAttribute('aria-pressed', 'true');
      loadHistory(pill.dataset.jwFilter, 1);
    });
  });
  if (prevBtn) prevBtn.addEventListener('click', () => loadHistory(currentFilter, Math.max(1, currentPage - 1)));
  if (nextBtn) nextBtn.addEventListener('click', () => loadHistory(currentFilter, currentPage + 1));
}
