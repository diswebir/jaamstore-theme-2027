/* Bulk price editor tools (phase 2, tab 5) — lazy chunk.
 * Fix round 4 (seo-perf §10): split out of admin-panel.js and
 * loaded with dynamic import() only when the shop tab / price
 * form / draft-apply is first needed, so the panel's initial
 * JS graph fits the §7 cap with the cap-1500 ratchet restored.
 * Behaviour is the pre-split code verbatim; panel services
 * (root/win/doc, activateTab, showToast, announce, post) are
 * injected by createPriceTools(). The chunk has its own
 * budget line in the budget tests; session total is reported
 * there and in integration.md, never hidden. */
import { toFaDigits } from './admin-shared.js';
import { ADMIN_PRICE_AUTOSAVE_DEBOUNCE_MS } from './timings-admin.js';

export function createPriceTools({ root, win, doc, activateTab, showToast, announce, post }) {
  function initPrice() {
  const priceForm = root.querySelector('[data-jaam-price-form]');
  if (priceForm?.dataset.jaamPriceInit) return;
  if (priceForm?.dataset) priceForm.dataset.jaamPriceInit = '1';
  if (priceForm) {
    const boxes = () => [...priceForm.querySelectorAll('[data-jaam-price-select]')];
    const count = priceForm.querySelector('[data-jaam-price-selected-count]');
    const selectAll = priceForm.querySelector('[data-jaam-price-select-all]');
    const refreshCount = () => {
      const selected = boxes().filter((box) => box.checked).length;
      if (count) {
        count.textContent = `${toFaDigits(selected)} ردیف انتخاب شده`;
      }
      if (selectAll) {
        selectAll.checked = selected > 0 && selected === boxes().length;
        selectAll.indeterminate = selected > 0 && selected < boxes().length;
      }
    };
    selectAll?.addEventListener('change', () => {
      boxes().forEach((box) => { box.checked = selectAll.checked; });
      refreshCount();
    });
    priceForm.addEventListener('change', refreshCount);
    refreshCount();
    const draftStatus = root.querySelector('[data-jaam-price-draft-status]');
    const draftNonce = priceForm.getAttribute('data-jaam-draft-nonce') ?? '';
    const draftUrl = priceForm.getAttribute('data-jaam-draft-url') ?? '';
    const rowInputs = () => [...priceForm.querySelectorAll(
      '[name^="jaam_regular["],[name^="jaam_sale["],[name^="jaam_stock["]')];
    rowInputs().forEach((el) => { if (el.dataset) el.dataset.jaamInitial = el.value; });
    const editedUnchecked = () => {
      const checked = new Set(boxes().filter((b) => b.checked).map((b) => b.value));
      const edited = new Set();
      rowInputs().forEach((el) => {
        if (el.value !== (el.dataset?.jaamInitial ?? '')) {
          edited.add(/\[(\d+)\]/.exec(el.name)?.[1]);
        }
      });
      return [...edited].filter((id) => id && !checked.has(id)).length;
    };
    let draftTimer = null;
    let draftSaving = false;
    let draftPending = false;
    const autosaveDraft = async () => {
      // No overlapping autosaves (T61): queue one rerun instead.
      if (draftSaving) { draftPending = true; return; }
      draftSaving = true;
      try {
        await autosaveDraftOnce();
      } finally {
        draftSaving = false;
        if (draftPending) { draftPending = false; queueDraft(); }
      }
    };
    const autosaveDraftOnce = async () => {
      if (!draftNonce || !draftUrl || !win.fetch || !draftStatus) return;
      const selected = boxes().filter((b) => b.checked).length;
      const unchecked = editedUnchecked();
      const warn = unchecked
        ? ` ${toFaDigits(unchecked)} ردیف ویرایش‌شده انتخاب نشده و در پیش‌نویس نیست؛ تیکشان را بزنید.`
        : '';
      if (!selected) {
        // Never overwrite a stored draft with an empty one.
        draftStatus.textContent = unchecked
          ? `پیش‌نویس ذخیره نشد: هیچ ردیفی انتخاب نشده است.${warn}`
          : '';
        return;
      }
      const body = new win.FormData(priceForm);
      body.set('action', 'jaam_price_draft');
      body.set('_wpnonce', draftNonce);
      body.set('jaam_draft_autosave', '1');
      try {
        const response = await win.fetch(draftUrl, {
          method: 'POST', body, credentials: 'same-origin', redirect: 'manual',
        });
        let payload = {};
        try { payload = await response.json(); } catch { payload = {}; }
        // Honest success: HTTP ok AND server says saved.
        if (response.ok && payload.success !== false
          && payload.data?.saved !== false) {
          draftStatus.textContent = `پیش‌نویس ${toFaDigits(selected)} ردیف انتخاب‌شده ذخیره شد؛ قیمت واقعی عوض نشده.${warn}`;
        } else {
          draftStatus.textContent = 'ذخیره خودکار پیش‌نویس انجام نشد؛ پیش‌نویس قبلی سر جایش ماند.'
            + warn;
        }
      } catch {
        draftStatus.textContent = 'ذخیره خودکار پیش‌نویس انجام نشد؛ اتصال را بررسی کنید.' + warn;
      }
    };
    const queueDraft = () => {
      win.clearTimeout(draftTimer);
      draftTimer = win.setTimeout(autosaveDraft, ADMIN_PRICE_AUTOSAVE_DEBOUNCE_MS);
    };
    priceForm.addEventListener('input', queueDraft);
    priceForm.addEventListener('change', queueDraft);
  }
  const priceResult = root.querySelector('[data-jaam-price-result]');
  if (priceResult && !priceResult.dataset?.jaamResultSeen) {
    if (priceResult.dataset) priceResult.dataset.jaamResultSeen = '1';
    if (priceResult.getAttribute('data-jaam-price-result-kind') !== 'draft_saved') {
      activateTab('shop');
      priceResult.focus?.();
    }
  }
  }
  const applyDraft = (apply) => {
    const holder = apply.closest('[data-jaam-price-draft]');
    if (!holder || holder.dataset?.jaamDraftDone) return;
    let changes = {};
    try { changes = JSON.parse(holder.getAttribute('data-jaam-price-draft') ?? '{}'); }
    catch { changes = {}; }
    const entries = Object.entries(changes);
    let appliedRows = 0;
    let percent = null;
    const percentPairs = new Set();
    entries.forEach(([id, change]) => {
      let touched = false;
      const set = (name, value) => {
        const input = root.querySelector(`[name="${name}[${id}]"]`);
        if (input && value !== null && value !== undefined) {
          input.value = value;
          input.dispatchEvent(new win.Event('input', { bubbles: true }));
          touched = true;
        }
      };
      set('jaam_regular', change.regular_price);
      set('jaam_sale', change.sale_price);
      set('jaam_stock', change.stock_status);
      // Percent draft (fix round 3): restore the percent inputs
      // too, not only absolute prices.
      if (change.percent_regular !== undefined
        || change.percent_sale !== undefined) {
        percent = change;
        percentPairs.add(`${change.percent_regular ?? ''}/${change.percent_sale ?? ''}`);
      }
      const box = root.querySelector(`[data-jaam-price-select][value="${id}"]`);
      if (box) {
        box.checked = true;
        box.dispatchEvent(new win.Event('change', { bubbles: true }));
        touched = true;
      }
      if (touched) appliedRows += 1;
    });
    if (percent) {
      const setPercent = (name, value) => {
        const input = root.querySelector(`[name="${name}"]`);
        if (input && value !== null && value !== undefined) {
          input.value = value;
          input.dispatchEvent(new win.Event('input', { bubbles: true }));
        }
      };
      setPercent('jaam_percent_regular', percent.percent_regular);
      setPercent('jaam_percent_sale', percent.percent_sale);
    }
    const missing = entries.length - appliedRows;
    if (percentPairs.size > 1) {
      // Last-wins percent must not be silent (fix round 4).
      showToast('پیش‌نویس چند درصد متفاوت داشت؛ فقط درصد آخرین ردیف در کادر درصد نشست. پیش‌نمایش را بررسی کنید.');
    }
    showToast(appliedRows
      ? `پیش‌نویس روی ${toFaDigits(appliedRows)} از ${toFaDigits(entries.length)} ردیف نشست`
        + (missing ? `؛ ${toFaDigits(missing)} ردیف در این صفحه نیست، فیلتر را عوض و دوباره بزنید` : '')
        + '؛ پیش‌نمایش تفاوت را بزنید تا اعمال شود.'
      : 'ردیف‌های پیش‌نویس در این صفحه نیستند؛ فیلتر را عوض و دوباره بزنید.');
    // Partial/none seated: keep the button for a retry —
    // clear the panel stub's busy/disabled guard (r5).
    if (!missing && entries.length) {
      if (holder.dataset) holder.dataset.jaamDraftDone = '1';
      const hadFocus = doc.activeElement === apply
        || Boolean(apply._jaamHadFocus);
      holder.remove?.();
      // Focus never drops to body with the holder (r6).
      if (hadFocus) {
        (root.querySelector('[data-jaam-price-form] input, '
          + '[data-jaam-price-form] button')
          ?? root.querySelector('[data-jaam-price-draft-status]'))?.focus();
      }
    } else {
      apply.disabled = false;
      apply.removeAttribute('aria-busy');
      if (apply._jaamHadFocus) { apply._jaamHadFocus = false; apply.focus(); }
    }
  };
  let lazyTab5Loading = false;
  const loadLazyTab5 = async () => {
    const slot = root.querySelector('[data-jaam-lazy-tab5]');
    if (!slot || lazyTab5Loading) return;
    lazyTab5Loading = true;
    const btn = slot.querySelector('[data-jaam-lazy-tab5-load]');
    const status = slot.querySelector('[role="status"]');
    const hadFocus = slot.contains?.(doc.activeElement)
      || Boolean(btn?._jaamHadFocus);
    if (btn) btn.disabled = true;
    if (status) status.textContent = 'در حال بارگذاری ویرایشگر قیمت…';
    slot.setAttribute('aria-busy', 'true');
    const result = await post('jaam_panel_tab5_extra', {});
    lazyTab5Loading = false;
    if (result.ok && typeof result.data?.html === 'string') {
      slot.outerHTML = result.data.html;
      initPrice();
      announce('ویرایشگر گروهی قیمت بارگذاری شد.');
      if (hadFocus) {
        root.querySelector('[data-jaam-price-form] input, [data-jaam-price-form] button')
          ?.focus();
      }
    } else {
      slot.removeAttribute('aria-busy');
      if (btn) { btn.disabled = false; if (hadFocus) btn.focus(); }
      if (status) status.textContent = 'ویرایشگر قیمت بارگذاری نشد؛ دوباره تلاش کنید.';
      showToast(result.data?.message
        ?? 'ویرایشگر قیمت بارگذاری نشد؛ دکمه بارگذاری را دوباره بزنید.');
    }
  };
  return { initPrice, applyDraft, loadLazyTab5 };

}
