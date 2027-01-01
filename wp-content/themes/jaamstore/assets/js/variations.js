// Keep the native Woo form fields and server validation, including wildcard attributes.
for (const form of document.querySelectorAll('.variations_form')) {
  const selects = [...form.querySelectorAll('select[name^="attribute_"]')];
  let variants;
  try { variants = JSON.parse(form.dataset.product_variations || 'false'); }
  catch { variants = false; }
  const validVariant = v => Number.isSafeInteger(v?.variation_id) && v.variation_id > 0 &&
    v.attributes && typeof v.attributes === 'object' && !Array.isArray(v.attributes) &&
    Object.values(v.attributes).every(value => typeof value === 'string');
  if (Array.isArray(variants)) variants = variants.filter(validVariant);
  else variants = false;
  const summary = form.closest('.summary');
  const price = summary?.querySelector('.price');
  const original = price?.innerHTML;
  const palette = summary?.querySelector('.jaam-color-data');
  const submit = form.querySelector('.single_add_to_cart_button');
  const id = form.querySelector('[name=variation_id]');
  const quantity = form.querySelector('[name=quantity]');
  const status = form.querySelector('.single_variation');
  if (!submit || !id || !status || !selects.length) continue;
  const initialQuantity = quantity && { min: quantity.min, max: quantity.max, value: quantity.value };
  let config = {};
  try { config = JSON.parse(palette?.dataset.config || '{}') || {}; } catch { /* Plain controls remain available. */ }
  const product = form.closest('.detail-layout');
  const slot = config.layout === 'middle' ? product?.querySelector('[data-variant-slot]') : null;
  const sku = config.sku && product?.querySelector('[data-current-sku]');
  const baseSku = sku?.textContent;
  const stockPill = product?.querySelector('[data-bb-stock-pill]');
  const stockBar = product?.querySelector('[data-bb-stock-bar]');
  const discBadge = product?.querySelector('[data-bb-disc]');
  const priceLabel = product?.querySelector('[data-bb-price-label]');
  const initialStock = stockPill && { cls: stockPill.className, text: stockPill.querySelector('span')?.textContent || stockPill.textContent };
  const initialBar = stockBar && { hidden: stockBar.hidden, cls: stockBar.className, width: stockBar.querySelector('i')?.style.width || '' };
  const initialDisc = discBadge && { hidden: discBadge.hidden, text: discBadge.textContent };
  const initialPriceLabel = priceLabel?.textContent;
  const faNum = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
  const restoreMeta = () => {
    if (stockPill && initialStock) {
      stockPill.className = initialStock.cls;
      const t = stockPill.querySelector('span');
      if (t) t.textContent = initialStock.text;
    }
    if (stockBar && initialBar) {
      stockBar.hidden = initialBar.hidden;
      stockBar.className = initialBar.cls;
      const bar = stockBar.querySelector('i');
      if (bar) bar.style.width = initialBar.width;
    }
    if (discBadge && initialDisc) {
      discBadge.hidden = initialDisc.hidden;
      discBadge.textContent = initialDisc.text;
    }
    if (priceLabel && initialPriceLabel != null) priceLabel.textContent = initialPriceLabel;
  };
  const applyVariantMeta = (v) => {
    if (stockPill && v.jaam_stock_tone && v.jaam_stock_label) {
      stockPill.className = `bb-stock-pill is-${v.jaam_stock_tone}`;
      const t = stockPill.querySelector('span');
      if (t) t.textContent = v.jaam_stock_label;
    }
    if (stockBar) {
      const bar = stockBar.querySelector('i');
      if (v.jaam_stock_tone === 'ok' || v.jaam_stock_tone === 'low') {
        stockBar.hidden = false;
        stockBar.className = `bb-stock-bar is-${v.jaam_stock_tone}`;
        const pct = typeof v.jaam_stock_qty === 'number' && v.jaam_stock_qty > 0
          ? Math.min(100, Math.max(14, Math.round((v.jaam_stock_qty / 8) * 100)))
          : 100;
        if (bar) bar.style.width = `${pct}%`;
      } else {
        stockBar.hidden = true;
      }
    }
    if (discBadge) {
      if (v.jaam_discount > 0 && v.jaam_stock_tone !== 'out' && v.jaam_stock_tone !== 'inq') {
        discBadge.hidden = false;
        discBadge.textContent = `−${faNum(v.jaam_discount)}٪`;
      } else {
        discBadge.hidden = true;
      }
    }
    if (priceLabel) {
      priceLabel.textContent = v.jaam_stock_tone === 'out' || v.jaam_stock_tone === 'inq' ? 'وضعیت موجودی' : 'قیمت روز';
    }
  };
  const isModernBuyBox = config.layout === 'dark' || config.layout === 'split';
  const isLightColor = (hex) => {
    const m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(hex || '').trim());
    if (!m) return false;
    const raw = m[1].length === 3 ? m[1].replace(/(.)/g, '$1$1') : m[1];
    const r = parseInt(raw.slice(0, 2), 16);
    const g = parseInt(raw.slice(2, 4), 16);
    const b = parseInt(raw.slice(4, 6), 16);
    return (0.299 * r + 0.587 * g + 0.114 * b) > 168;
  };
  const makeCheckSvg = () => {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'jaam-swatch-check');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', '14');
    svg.setAttribute('height', '14');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.8');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', 'M20 6 9 17l-5-5');
    svg.append(path);
    return svg;
  };
  const makeResetIcon = () => {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', '12');
    svg.setAttribute('height', '12');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.1');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    for (const d of ['M18 6 6 18', 'm6 6 12 12']) {
      const path = document.createElementNS(ns, 'path');
      path.setAttribute('d', d);
      svg.append(path);
    }
    return svg;
  };
  const images = config.gallery && product ? [...product.querySelectorAll('img[data-current]')].map(img => ({img,src:img.getAttribute('src'),srcset:img.getAttribute('srcset'),sizes:img.getAttribute('sizes'),alt:img.alt})) : [];
  function details(v) {
    if (sku) sku.textContent = v?.sku || baseSku;
    const src = v?.image?.full_src || v?.image?.src;
    for (const base of images) {
      base.img.src = src || base.src;
      if (src) {
        base.img.removeAttribute('srcset');
        base.img.removeAttribute('sizes');
      } else {
        if (base.srcset) base.img.setAttribute('srcset', base.srcset);
        else base.img.removeAttribute('srcset');
        if (base.sizes) base.img.setAttribute('sizes', base.sizes);
        else base.img.removeAttribute('sizes');
      }
      base.img.alt = v?.image?.alt || base.alt;
    }
    if (images.length) product.querySelectorAll('[data-photo]').forEach(b => b.setAttribute('aria-pressed',String(b.dataset.photo === (src || images[0].src))));
  }
  const spec = select => config.attributes?.[select.name] || {};
  const sample = (select,value) => spec(select).options?.[value] || {};
  const choices = config.summary ? document.createElement('div') : null;
  if (choices) { choices.className = 'jaam-choices'; choices.setAttribute('aria-live','polite'); status.before(choices); }
  const buttons = [];
  const selectedLabels = [];
  const mirrorSelects = [];
  const selectColorMaps = new Map();
  for (const select of selects) {
    let colors = [];
    if (select.name === palette?.dataset.key || select.name === `attribute_${palette?.dataset.key}`) {
      try {
        const entries = JSON.parse(palette.dataset.colors);
        if (Array.isArray(entries)) colors = entries.filter(entry => typeof entry?.title === 'string');
      } catch { /* Color decoration is optional; keep the native choices usable. */ }
    }
    selectColorMaps.set(select, colors);
  }
  const reset = form.querySelector('.reset_variations');
  if (reset && isModernBuyBox) {
    const firstHeader = form.querySelector('table.variations tr th.label');
    if (firstHeader) {
      const resetText = reset.textContent?.trim() || 'پاک کردن انتخاب';
      reset.classList.add('jaam-inline-clear');
      reset.setAttribute('aria-label', resetText);
      reset.title = resetText;
      const sr = document.createElement('span');
      sr.className = 'screen-reader-text';
      sr.textContent = resetText;
      reset.replaceChildren(makeResetIcon(), sr);
      firstHeader.append(reset);
    }
  }
  let panel = null;
  let panelReset = null;
  if (slot) {
    panel = document.createElement('div');
    panel.className = 'jaam-picker-panel';
    if (reset) {
      panelReset = document.createElement('button');
      panelReset.type = 'button';
      panelReset.className = 'jaam-picker-reset';
      panelReset.textContent = reset.textContent?.trim() || 'پاک کردن انتخاب';
      panelReset.hidden = true;
      panelReset.addEventListener('click', () => {
        for (const s of selects) s.value = '';
        if (quantity) {
          Object.assign(quantity, initialQuantity);
          quantity.dispatchEvent(new Event('change', { bubbles: true }));
        }
        update();
      });
    }
  }
  let allLabeledInTable = selects.length > 0;
  let pending;
  for (let idx = 0; idx < selects.length; idx++) {
    const select = selects[idx];
    if (panel && ![...select.options].some(option => option.value)) continue;
    const {kind,label} = spec(select);
    const colors = selectColorMaps.get(select) || [];
    const inBuyBoxTable = !panel && Boolean(select.closest('.buy-box table.variations'));
    const rowLabel = select.closest('tr')?.querySelector('th.label');
    const rawLabel = label || rowLabel?.textContent?.trim() || select.labels?.[0]?.textContent?.trim() || select.name;
    const displayLabel = rawLabel.replace(/[:：]\s*$/, '').trim() || rawLabel;
    if (!panel && !rowLabel) allLabeledInTable = false;
    const hasAnySwatch = kind !== 'label' && kind !== 'select' && [...select.options].some(option => {
      if (!option.value) return false;
      const item = sample(select, option.value);
      const color = item.color || colors.find(c => c.title === option.text)?.color;
      return Boolean((item.image && (!kind || kind === 'image' || kind === 'auto')) || (color && kind !== 'image'));
    });
    let panelGroup = null;
    let panelValueBadge = null;
    if (panel) {
      panelGroup = document.createElement('div');
      panelGroup.className = 'jaam-picker-group';
      const head = document.createElement('div');
      head.className = 'jaam-picker-head';
      const titleWrap = document.createElement('div');
      titleWrap.className = 'jaam-picker-title';
      const labelEl = document.createElement(kind === 'select' ? 'label' : 'span');
      labelEl.className = 'jaam-picker-label';
      labelEl.textContent = displayLabel;
      panelValueBadge = document.createElement('span');
      panelValueBadge.className = 'jaam-selected-value';
      panelValueBadge.setAttribute('aria-live', 'polite');
      titleWrap.append(labelEl, panelValueBadge);
      head.append(titleWrap);
      panelGroup.append(head);
      panel.append(panelGroup);
      selectedLabels.push({ select, el: panelValueBadge });
    }
    const nonEmptyCount = [...select.options].filter((option) => option.value).length;
    if (kind === 'select' || (inBuyBoxTable && (!kind || kind === 'auto') && !hasAnySwatch && (!isModernBuyBox || nonEmptyCount > 6))) {
      select.classList.add('jaam-compact-select');
      for (const option of select.options) {
        if (!option.value) continue;
        const item = sample(select,option.value);
        if (item.caption) option.text = item.caption;
        if (item.hint) option.title = item.hint;
        buttons.push({select,option,button:option,disabled:option.disabled,baseTip:''});
      }
      if (panelGroup) {
        const mirror = select.cloneNode(true);
        mirror.id = `jaam-mirror-${select.name}-${idx}`;
        mirror.removeAttribute('name');
        mirror.removeAttribute('required');
        mirror.removeAttribute('aria-required');
        mirror.removeAttribute('data-attribute_name');
        mirror.hidden = false;
        mirror.className = 'jaam-compact-select';
        const lbl = panelGroup.querySelector('label.jaam-picker-label');
        if (lbl) lbl.htmlFor = mirror.id;
        mirror.addEventListener('change', () => {
          select.value = mirror.value;
          select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        panelGroup.append(mirror);
        mirrorSelects.push({ select, mirror });
      }
      continue;
    }
    const group = document.createElement('div');
    group.dataset.shape = config.shape || 'round';
    group.dataset.size = config.size || 'medium';
    group.className = 'color-options';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', displayLabel);
    let valueBadge = null;
    if (inBuyBoxTable && rowLabel && (hasAnySwatch || isModernBuyBox)) {
      valueBadge = document.createElement('span');
      valueBadge.className = hasAnySwatch && isModernBuyBox ? 'jaam-selected-value jaam-swatch-pill' : 'jaam-selected-value';
      valueBadge.setAttribute('aria-live', 'polite');
      const inlineReset = rowLabel.querySelector('.jaam-inline-clear');
      if (inlineReset) inlineReset.before(valueBadge);
      else rowLabel.append(valueBadge);
      selectedLabels.push({ select, el: valueBadge, isColorPill: hasAnySwatch && isModernBuyBox });
    }
    let hasSwatchButton = false;
    for (const option of select.options) {
      if (!option.value) continue;
      const button = document.createElement('button');
      button.type = 'button';
      const pill = document.createElement('span');
      const item = sample(select,option.value);
      const text = item.caption || option.text;
      const baseTip = [text, item.hint].filter(Boolean).join(' — ');
      const labelText = document.createElement('bdi');
      labelText.textContent = text;
      pill.append(labelText);
      button.setAttribute('aria-label', baseTip);
      const color = item.color || colors.find(c => c.title === option.text)?.color;
      let isSwatchOnly = false;
      let tipEl = null;
      if (item.image && (!kind || kind === 'image' || kind === 'auto')) {
        const img = document.createElement('img');
        img.src = item.image; img.alt = ''; img.loading = 'lazy';
        img.onerror = () => {
          img.remove();
          pill.querySelector('.jaam-swatch-check')?.remove();
          tipEl?.remove();
          tipEl = null;
          button.classList.remove('is-swatch-only');
          labelText.classList.remove('screen-reader-text');
          delete button.dataset.tip;
          button.title = button.disabled ? `${baseTip} — ناموجود` : baseTip;
        };
        pill.prepend(img);
        isSwatchOnly = true;
      } else if (color && kind !== 'label' && kind !== 'image') {
        const swatch = document.createElement('i');
        swatch.style.backgroundColor = color;
        if (item.second) swatch.style.backgroundImage = `linear-gradient(135deg,${color} 50%,${item.second} 50%)`;
        pill.prepend(swatch);
        isSwatchOnly = true;
      }
      if (isSwatchOnly) {
        hasSwatchButton = true;
        button.classList.add('is-swatch-only');
        labelText.classList.add('screen-reader-text');
        button.dataset.tip = baseTip;
        if (inBuyBoxTable) {
          const check = makeCheckSvg();
          check.style.color = color ? (isLightColor(color) ? '#18191d' : '#ffffff') : '#ffffff';
          if (!color) check.classList.add('on-image');
          pill.append(check);
          tipEl = document.createElement('span');
          tipEl.className = 'jaam-swatch-tip';
          tipEl.setAttribute('aria-hidden', 'true');
          tipEl.textContent = baseTip;
        }
      } else {
        button.title = item.hint || option.text;
      }
      button.append(pill);
      if (tipEl) button.append(tipEl);
      button.onclick = () => {
        select.value = config.clear && select.value === option.value ? '' : option.value;
        select.dispatchEvent(new Event('change',{bubbles:true}));
      };
      group.append(button);
      buttons.push({ select, button, option, disabled:option.disabled, baseTip, isSwatchOnly, getTipEl: () => tipEl });
    }
    if (!group.childElementCount) {
      panelGroup?.remove();
      continue;
    }
    if (hasSwatchButton) group.classList.add('has-swatches');
    else if (panelGroup || isModernBuyBox) group.classList.add('is-chips');
    if (panelGroup) {
      panelGroup.append(group);
    } else {
      select.after(group);
    }
    select.hidden = true;
  }
  if (panel && panel.childElementCount > 0) {
    slot.replaceChildren(panel);
    slot.hidden = false;
    form.classList.add('is-middle-layout');
    form.querySelector('table.variations')?.classList.add('is-mirrored');
    if (reset) reset.hidden = true;
    if (panelReset) panel.querySelector('.jaam-picker-head')?.append(panelReset);
  } else if (panel) {
    panel = null;
    panelReset = null;
  }
  if (choices && (panel || (allLabeledInTable && selectedLabels.length))) choices.classList.add('is-redundant');
  async function update() {
    pending?.abort();
    const controller = (pending = new AbortController());
    const matches = (v, except) =>
      selects.every(
        (s) => s === except || !s.value || !v.attributes[s.name] || v.attributes[s.name] === s.value,
      );
    details(null);
    restoreMeta();
    if (choices) {
      choices.textContent = selects.filter(s => s.value).map(s => {
        const item = sample(s,s.value);
        return [spec(s).label,item.caption || s.selectedOptions[0]?.text,item.hint].filter(Boolean).join(' · ');
      }).join(' / ');
      choices.hidden = !choices.textContent || choices.classList.contains('is-redundant');
    }
    for (const { select, el, isColorPill } of selectedLabels) {
      if (!select.value) {
        el.replaceChildren();
        el.hidden = true;
        continue;
      }
      const item = sample(select, select.value);
      const optText = select.selectedOptions[0]?.text || '';
      const val = document.createElement('bdi');
      val.textContent = item.caption || optText;
      if (isColorPill) {
        const colors = selectColorMaps.get(select) || [];
        const hex = item.color || colors.find((c) => c.title === optText)?.color;
        if (hex) {
          const dot = document.createElement('i');
          dot.className = 'jaam-pill-dot';
          dot.style.backgroundColor = hex;
          if (item.second) dot.style.backgroundImage = `linear-gradient(135deg,${hex} 50%,${item.second} 50%)`;
          el.replaceChildren(dot, val);
        } else {
          el.replaceChildren(val);
        }
      } else {
        el.replaceChildren(': ', val);
      }
      if (item.hint) el.append(` · ${item.hint}`);
      el.hidden = false;
    }
    for (const { button, option, select, disabled, baseTip, isSwatchOnly, getTipEl } of buttons) {
      if (button !== option) button.setAttribute('aria-pressed', String(select.value === option.value));
      button.disabled =
        disabled ||
        (!!variants &&
          !variants.some(
            (v) =>
              v.variation_is_active &&
              (!['hide','disable'].includes(config.stock) || (v.is_in_stock && v.is_purchasable && v.variation_is_visible)) &&
              matches(v, select) &&
              (!v.attributes[select.name] || v.attributes[select.name] === option.value),
          ));
      button.hidden = config.stock === 'hide' && button.disabled && select.value !== option.value;
      if (isSwatchOnly && button.classList.contains('is-swatch-only')) {
        const isOut =
          button.disabled ||
          (!!variants &&
            !variants.some(
              (v) =>
                v.variation_is_active &&
                v.is_in_stock &&
                v.is_purchasable &&
                matches(v, select) &&
                (!v.attributes[select.name] || v.attributes[select.name] === option.value),
            ));
        const tip = button.disabled ? `${baseTip} — ناموجود` : baseTip;
        button.dataset.tip = tip;
        button.setAttribute('aria-label', tip);
        const tipNode = getTipEl?.();
        if (tipNode) {
          const textNode = document.createElement('bdi');
          textNode.textContent = baseTip;
          const badge = document.createElement('span');
          badge.className = isOut ? 'jaam-tip-sub is-oos' : 'jaam-tip-sub';
          badge.textContent = isOut ? 'ناموجود' : 'موجود';
          tipNode.replaceChildren(textNode, badge);
        }
      }
    }
    for (const { select, mirror } of mirrorSelects) {
      mirror.value = select.value;
      for (let i = 0; i < mirror.options.length; i++) {
        const orig = select.options[i];
        if (!orig) continue;
        mirror.options[i].disabled = orig.disabled;
        mirror.options[i].hidden = orig.hidden;
      }
    }
    submit.disabled = true;
    submit.classList.add('disabled');
    id.value = '0';
    if (quantity) {
      quantity.min = initialQuantity.min;
      quantity.max = initialQuantity.max;
    }
    status.textContent = '';
    status.setAttribute('aria-live', 'polite');
    if (price) price.innerHTML = original;
    const hasValue = selects.some((s) => s.value);
    if (reset) {
      reset.hidden = Boolean(panel) || !hasValue;
      reset.style.visibility = !panel && hasValue ? 'visible' : 'hidden';
    }
    if (panelReset) panelReset.hidden = !hasValue;
    if (selects.some((s) => !s.value)) return;
    try {
      let v;
      if (variants) v = variants.find(row => row.variation_is_active && matches(row));
      else {
        const body = new FormData(form);
        body.delete('add-to-cart');
        const response = await fetch(form.closest('[data-variation-api]').dataset.variationApi, {
          method: 'POST',
          body,
          signal: controller.signal,
        });
        if (!response.ok) throw Error();
        v = await response.json();
      }
      if (controller.signal.aborted) return;
      if (!validVariant(v) || !v.variation_is_active || !matches(v)) {
        status.textContent = 'این انتخاب موجود نیست';
        return;
      }
      details(v);
      applyVariantMeta(v);
      id.value = v.variation_id;
      status.innerHTML = (v.variation_description || '') + (v.availability_html || '');
      if (price && v.price_html) price.innerHTML = v.price_html;
      if (quantity) {
        quantity.min = v.min_qty || 1;
        quantity.max = Math.min(20, Number(v.max_qty) > 0 ? Number(v.max_qty) : 20);
        quantity.value = Math.max(+quantity.min, Math.min(+quantity.value, +quantity.max || Infinity));
        quantity.dispatchEvent(new Event('change', { bubbles: true }));
      }
      submit.disabled = !(v.is_purchasable && v.is_in_stock && v.variation_is_visible);
      submit.classList.toggle('disabled', submit.disabled);
    } catch {
      if (!controller.signal.aborted) status.textContent = 'انتخاب را دوباره بررسی کنید';
    }
  }
  form.addEventListener('change', (e) => {
    if (selects.includes(e.target)) update();
  });
  form.querySelector('.reset_variations')?.addEventListener('click', (e) => {
    e.preventDefault();
    for (const s of selects) s.value = '';
    if (quantity) {
      Object.assign(quantity, initialQuantity);
      quantity.dispatchEvent(new Event('change', { bubbles: true }));
    }
    update();
  });
  update();
}
