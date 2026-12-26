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
  const sku = config.sku && product?.querySelector('[data-current-sku]');
  const baseSku = sku?.textContent;
  const images = config.gallery && product ? [...product.querySelectorAll('img[data-current]')].map(img => ({img,src:img.getAttribute('src'),alt:img.alt})) : [];
  function details(v) {
    if (sku) sku.textContent = v?.sku || baseSku;
    const src = v?.image?.full_src || v?.image?.src;
    for (const base of images) {
      base.img.src = src || base.src;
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
  let allLabeledInTable = selects.length > 0;
  let pending;
  for (const select of selects) {
    const {kind,label} = spec(select);
    const colors = selectColorMaps.get(select) || [];
    const inBuyBoxTable = Boolean(select.closest('.buy-box table.variations'));
    const rowLabel = select.closest('tr')?.querySelector('th.label');
    if (!rowLabel) allLabeledInTable = false;
    const hasAnySwatch = kind !== 'label' && kind !== 'select' && [...select.options].some(option => {
      if (!option.value) return false;
      const item = sample(select, option.value);
      const color = item.color || colors.find(c => c.title === option.text)?.color;
      return Boolean((item.image && (!kind || kind === 'image' || kind === 'auto')) || (color && kind !== 'image'));
    });
    if (kind === 'select' || (inBuyBoxTable && (!kind || kind === 'auto') && !hasAnySwatch)) {
      select.classList.add('jaam-compact-select');
      for (const option of select.options) {
        if (!option.value) continue;
        const item = sample(select,option.value);
        if (item.caption) option.text = item.caption;
        if (item.hint) option.title = item.hint;
        buttons.push({select,option,button:option,disabled:option.disabled,baseTip:''});
      }
      continue;
    }
    const group = document.createElement('div');
    group.dataset.shape = config.shape || 'round';
    group.dataset.size = config.size || 'medium';
    group.className = 'color-options';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', label || select.labels?.[0]?.textContent || select.name);
    let valueBadge = null;
    if (inBuyBoxTable && rowLabel && hasAnySwatch) {
      valueBadge = document.createElement('span');
      valueBadge.className = 'jaam-selected-value';
      valueBadge.setAttribute('aria-live', 'polite');
      rowLabel.append(valueBadge);
      selectedLabels.push({ select, el: valueBadge });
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
      if (item.image && (!kind || kind === 'image' || kind === 'auto')) {
        const img = document.createElement('img');
        img.src = item.image; img.alt = ''; img.loading = 'lazy';
        img.onerror = () => {
          img.remove();
          button.classList.remove('is-swatch-only');
          labelText.classList.remove('screen-reader-text');
          delete button.dataset.tip;
          button.title = baseTip;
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
      } else {
        button.title = item.hint || option.text;
      }
      button.append(pill);
      button.onclick = () => {
        select.value = config.clear && select.value === option.value ? '' : option.value;
        select.dispatchEvent(new Event('change',{bubbles:true}));
      };
      group.append(button);
      buttons.push({ select, button, option, disabled:option.disabled, baseTip, isSwatchOnly });
    }
    if (!group.childElementCount) continue;
    if (hasSwatchButton) group.classList.add('has-swatches');
    select.after(group);
    select.hidden = true;
  }
  if (choices && allLabeledInTable && selectedLabels.length) choices.classList.add('is-redundant');
  async function update() {
    pending?.abort();
    const controller = (pending = new AbortController());
    const matches = (v, except) =>
      selects.every(
        (s) => s === except || !s.value || !v.attributes[s.name] || v.attributes[s.name] === s.value,
      );
    details(null);
    if (choices) {
      choices.textContent = selects.filter(s => s.value).map(s => {
        const item = sample(s,s.value);
        return [spec(s).label,item.caption || s.selectedOptions[0]?.text,item.hint].filter(Boolean).join(' · ');
      }).join(' / ');
      choices.hidden = !choices.textContent || choices.classList.contains('is-redundant');
    }
    for (const { select, el } of selectedLabels) {
      if (!select.value) {
        el.replaceChildren();
        el.hidden = true;
        continue;
      }
      const item = sample(select, select.value);
      const val = document.createElement('bdi');
      val.textContent = item.caption || select.selectedOptions[0]?.text || '';
      el.replaceChildren(': ', val);
      if (item.hint) el.append(` · ${item.hint}`);
      el.hidden = false;
    }
    for (const { button, option, select, disabled, baseTip, isSwatchOnly } of buttons) {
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
      if (isSwatchOnly) {
        const tip = button.disabled ? `${baseTip} — ناموجود` : baseTip;
        button.dataset.tip = tip;
        button.setAttribute('aria-label', tip);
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
    const reset = form.querySelector('.reset_variations');
    if (reset) {
      const hasValue = selects.some((s) => s.value);
      reset.hidden = !hasValue;
      reset.style.visibility = hasValue ? 'visible' : 'hidden';
    }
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
      id.value = v.variation_id;
      status.innerHTML = (v.variation_description || '') + (v.availability_html || '');
      if (price && v.price_html) price.innerHTML = v.price_html;
      if (quantity) {
        quantity.min = v.min_qty || 1;
        quantity.max = v.max_qty || '';
        quantity.value = Math.max(+quantity.min, Math.min(+quantity.value, +quantity.max || Infinity));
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
    if (quantity) Object.assign(quantity, initialQuantity);
    update();
  });
  update();
}
