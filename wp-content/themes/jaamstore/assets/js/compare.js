function compare() {
  const J = window.jaam,
    { node, button, fa, price, image, link } = J,
    root = document.querySelector('#comparison');
  if (!root) return;
  const picker = document.querySelector('#picker'),
    q = picker.querySelector('input'),
    category = picker.querySelector('select'),
    results = picker.querySelector('.picker-items'),
    end = picker.querySelector('.picker-end');
  let timer,
    controller,
    only = false,
    filter = '';
  async function load(page = 1) {
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;
    results.textContent = 'در حال جستجو…';
    end.replaceChildren();
    try {
      const response = await J.api(
        'catalog',
        null,
        { q: q.value, category: category.value, limit: 20, page },
        {},
        signal,
      );
      if (signal.aborted) return;
      results.textContent = response.products.length ? '' : 'محصولی پیدا نشد';
      for (const p of response.products) {
        const b = button(
          '',
          () => {
            if (!J.data.compare.some(item => item.id === p.id)) J.toggle('compare', p);
            picker.close();
          },
          'lookup-item',
        );
        b.disabled = J.data.compare.some((x) => x.id === p.id);
        b.append(image(p), node('span', p.title), node('small', price(p)));
        results.append(b);
      }
      page = response.page ?? page;
      if (page > 1) end.append(button('قبلی', () => load(page - 1)));
      end.append(node('span', `${fa(page)} از ${fa(response.pages)}`));
      if (page < response.pages) end.append(button('بعدی', () => load(page + 1)));
    } catch (e) {
      if (!signal.aborted) results.replaceChildren(button('تلاش دوباره', () => load(page)));
    }
  }
  q.oninput = () => {
    clearTimeout(timer);
    controller?.abort();
    timer = setTimeout(() => load(), 180);
  };
  category.onchange = () => {
    clearTimeout(timer);
    load();
  };
  picker.onclose = () => {
    clearTimeout(timer);
    controller?.abort();
  };
  const open = () => {
    picker.showModal();
    q.focus();
    load();
  };
  function draw() {
    const items = J.data.compare;
    root.replaceChildren();
    document.querySelector('[data-suggestions]').hidden = !!items.length;
    if (!items.length) {
      const start = node('div', '', 'compare-start');
      for (const label of ['اول', 'دوم']) {
        const b = button('انتخاب محصول ' + label, open);
        b.prepend(node('span', '+'));
        start.append(b);
      }
      root.append(start);
      return;
    }
    const controls = node('div', '', 'comparison-controls'),
      search = node('input'),
      check = node('input'),
      label = node('label', 'فقط تفاوت‌ها ');
    check.type = 'checkbox';
    check.setAttribute('role','switch');
    check.checked = only;
    label.prepend(check);
    search.placeholder = 'جستجو در مشخصات';
    search.setAttribute('aria-label', search.placeholder);
    search.value = filter;
    controls.append(search, label);
    if (items.length < 4) controls.append(button('افزودن محصول', open, 'button yellow'));
    controls.append(button('پاک کردن', () => J.setList('compare', [])));
    const board = node('section', '', 'comparison-board'),
      table = node('div', '', 'compare-table'),
      head = node('div', '', 'comp-line compare-intro');
    table.style.setProperty('--cols', items.length);
    head.append(node('strong', 'مقایسه محصولات', 'comparison-key'));
    const min = Math.min(...items.filter((p) => p.mode === 'buy' && p.price > 0).map((p) => p.price));
    const groups = new Map();
    const values = items.map((p) => {
      const card = node('div', '', 'compare-product');
      const remove = button('×', () => J.toggle('compare', p));
      remove.setAttribute('aria-label', `حذف ${p.title} از مقایسه`);
      card.append(
        remove,
        image(p),
        link(p),
        node('b', price(p)),
      );
      if (items.length > 1 && p.mode === 'buy' && p.price === min) card.append(node('small', 'کمترین قیمت'));
      head.append(card);
      const specs = {
        'اطلاعات کلی': {
          برند: p.brand,
          مدل: p.title,
          قیمت: price(p),
          ظرفیت: p.storage,
          رم: p.ram,
          ...p.specs?.['اطلاعات کلی'],
        },
      };
      for (const [name, rows] of Object.entries(p.specs || {}))
        if (name !== 'اطلاعات کلی') Object.defineProperty(specs, name, { value: rows, enumerable: true });
      for (const [group, rows] of Object.entries(specs)) {
        if (!groups.has(group)) groups.set(group, new Set());
        for (const key of Object.keys(rows)) groups.get(group).add(key);
      }
      return specs;
    });
    table.append(head);
    board.append(table);
    root.append(controls, board);
    const update = () => {
      only = check.checked;
      filter = search.value;
      table.replaceChildren(head);
      for (const [group, keys] of groups) {
        const rows = [];
        for (const key of keys) {
          const cells = values.map(v => {
            const value = Object.hasOwn(v, group) && Object.hasOwn(v[group], key) ? v[group][key] : null;
            return value == null || value === '' ? '—' : String(value);
          });
          if (!key.toLowerCase().includes(filter.trim().toLowerCase()) || (only && new Set(cells).size === 1))
            continue;
          const row = node('div', '', 'comp-line compare-spec');
          row.append(node('b', key, 'comparison-key'), ...cells.map((v) => node('div', v, 'compare-value')));
          rows.push(row);
        }
        if (rows.length) {
          const block=node('details','','compare-group'),title=node('summary');
          block.open=true;
          title.append(node('span',group));
          block.append(title,...rows);
          table.append(block);
        }
      }
    };
    search.oninput = check.onchange = update;
    update();
  }
  window.addEventListener('jaam:render', draw);
  draw();
}
if (window.jaam) compare();
else window.addEventListener('jaam:ready', compare, { once: true });
