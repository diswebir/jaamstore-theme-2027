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
  const buttons = [];
  let pending;
  for (const select of selects) {
    const group = document.createElement('div');
    group.className = 'color-options';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', select.labels?.[0]?.textContent || select.name);
    let colors = [];
    if (select.name === palette?.dataset.key) {
      try {
        const entries = JSON.parse(palette.dataset.colors);
        if (Array.isArray(entries)) colors = entries.filter(entry => typeof entry?.title === 'string');
      } catch { /* Color decoration is optional; keep the native choices usable. */ }
    }
    for (const option of select.options) {
      if (!option.value) continue;
      const button = document.createElement('button');
      button.type = 'button';
      const pill = document.createElement('span');
      pill.textContent = option.text;
      const color = colors.find((c) => c.title === option.text);
      if (color) {
        const swatch = document.createElement('i');
        swatch.style.backgroundColor = color.color;
        pill.prepend(swatch);
      }
      button.append(pill);
      button.onclick = () => {
        select.value = option.value;
        update();
      };
      group.append(button);
      buttons.push({ select, button, option });
    }
    select.after(group);
    select.hidden = true;
  }
  async function update() {
    pending?.abort();
    const controller = (pending = new AbortController());
    const matches = (v, except) =>
      selects.every(
        (s) => s === except || !s.value || !v.attributes[s.name] || v.attributes[s.name] === s.value,
      );
    for (const { button, option, select } of buttons) {
      button.setAttribute('aria-pressed', String(select.value === option.value));
      button.disabled =
        option.disabled ||
        (!!variants &&
          !variants.some(
            (v) =>
              v.variation_is_active &&
              matches(v, select) &&
              (!v.attributes[select.name] || v.attributes[select.name] === option.value),
          ));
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
    if (reset) reset.style.visibility = selects.some((s) => s.value) ? 'visible' : 'hidden';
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
