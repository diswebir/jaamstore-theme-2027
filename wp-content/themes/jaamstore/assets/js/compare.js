function compare() {
  const J = window.jaam,
    { node, button, fa, price, image, link } = J,
    root = document.querySelector('#comparison');
  if (!root) return;
  const picker = document.querySelector('#picker'),
    q = picker.querySelector('input'),
    category = picker.querySelector('select'),
    results = picker.querySelector('.picker-items'),
    end = picker.querySelector('.picker-end'),
    suggestions = document.querySelector('[data-suggestions]');
  let timer,
    controller,
    stickyCleanup,
    only = false,
    filter = '';

  const normalize = (value) => {
    const letters = { ي: 'ی', ى: 'ی', ك: 'ک', آ: 'ا' };
    return String(value ?? '')
      .replace(/[A-Z]/g, (ch) => ch.toLowerCase())
      .replace(/[۰-۹٠-٩]/g, (ch) => String(ch.charCodeAt(0) & 15))
      .replace(/[يىكآ]/g, (ch) => letters[ch])
      .replace(/[\u200c\u064b-\u065fـ]/gu, '')
      .replace(/\s+/g, ' ')
      .trim();
  };

  const icon = (paths, size = 18) => {
    const wrap = node('span', '', 'comp-icon');
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
    return wrap;
  };

  const ICONS = {
    compare: '<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>',
    search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
    plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
    trash: '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
    chevronDown: '<path d="m6 9 6 6 6-6"/>',
    swipe: '<path d="m9 7-5 5 5 5"/><path d="m15 7 5 5-5 5"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    close: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
  };

  function loadingCard(title, subtitle) {
    const box = node('div', '', 'compare-loading');
    box.setAttribute('role', 'status');
    const spinner = node('div', '', 'compare-spinner');
    spinner.setAttribute('aria-hidden', 'true');
    spinner.append(node('span'), icon(ICONS.compare, 22));
    box.append(spinner, node('strong', title));
    if (subtitle) box.append(node('small', subtitle));
    return box;
  }

  async function load(page = 1) {
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;
    results.replaceChildren(loadingCard('در حال جستجوی محصولات…', ''));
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
      results.replaceChildren();
      if (!response.products.length) {
        results.append(node('p', 'محصولی پیدا نشد', 'lookup-state'));
      } else {
        for (const p of response.products) {
          const isAdded = J.data.compare.some((x) => x.id === p.id);
          const b = button(
            '',
            () => {
              if (!J.data.compare.some((item) => item.id === p.id)) J.toggle('compare', p);
              picker.close();
            },
            'lookup-item',
          );
          b.disabled = isAdded;
          const meta = node('div', '', 'lookup-text');
          meta.append(node('b', p.title));
          if (p.caption) meta.append(node('small', p.caption));
          const pr = node('span', price(p), 'lookup-price');
          b.append(image(p), meta, pr, icon(isAdded ? ICONS.check : ICONS.plus, 18));
          results.append(b);
        }
      }
      page = response.page ?? page;
      const pages = response.pages ?? 1;
      const pager = node('div', '', 'picker-pager');
      if (page > 1) pager.append(button('قبلی', () => load(page - 1)));
      pager.append(node('span', `${fa(page)} از ${fa(pages)}`));
      if (page < pages) pager.append(button('بعدی', () => load(page + 1)));
      end.append(node('span', `${fa(J.data.compare.length)} از ۴ محصول`), pager);
    } catch (e) {
      if (!signal.aborted) {
        const retry = button('تلاش دوباره', () => load(page), 'button outline');
        const box = node('div', '', 'lookup-state');
        box.append(retry);
        results.replaceChildren(box);
      }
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

  function clearSticky() {
    stickyCleanup?.();
    stickyCleanup = null;
  }

  function draw() {
    clearSticky();
    const items = J.data.compare;
    if (J.loading && !J.hydrated && !items.length) {
      if (suggestions) suggestions.hidden = true;
      root.replaceChildren(
        loadingCard(
          'در حال آماده‌سازی مقایسه هوشمند…',
          'لطفاً چند لحظه صبر کنید تا مشخصات محصولات بررسی شود.',
        ),
      );
      return;
    }
    root.replaceChildren();
    if (suggestions) suggestions.hidden = items.length >= 2;
    if (!items.length) {
      const start = node('div', '', 'compare-start');
      for (const label of ['اول', 'دوم']) {
        const b = button('', open);
        const plus = node('span', '+');
        b.append(plus, node('strong', 'انتخاب محصول ' + label), node('small', 'جستجو و افزودن'));
        start.append(b);
      }
      const badge = node('div', '', 'compare-vs');
      badge.append(icon(ICONS.compare, 22));
      start.append(badge);
      root.append(start);
      return;
    }

    const controls = node('div', '', 'comparison-controls');
    const searchWrap = node('label', '', 'input-search');
    const search = node('input');
    search.type = 'search';
    search.placeholder = 'جستجو در مشخصات';
    search.setAttribute('aria-label', search.placeholder);
    search.value = filter;
    searchWrap.append(icon(ICONS.search, 18), search);

    const check = node('input');
    check.type = 'checkbox';
    check.setAttribute('role', 'switch');
    check.checked = only && items.length > 1;
    check.disabled = items.length < 2;
    const label = node('label', '', 'toggle-line');
    label.append(check, node('span', 'فقط تفاوت‌ها'));

    const actions = node('div', '', 'comp-buttons');
    if (items.length < 4) {
      const addBtn = button('افزودن محصول', open, 'button yellow');
      addBtn.prepend(icon(ICONS.plus, 17));
      actions.append(addBtn);
    }
    const clearBtn = button('پاک کردن همه', () => J.setList('compare', []), 'text-action');
    clearBtn.prepend(icon(ICONS.trash, 16));
    actions.append(clearBtn);

    controls.append(searchWrap, label, actions);

    const board = node('section', '', 'comparison-board');
    board.setAttribute('aria-label', 'جدول مقایسه محصولات');
    const table = node('div', '', `compare-table cols-${items.length}`);
    table.style.setProperty('--cols', items.length);

    // Full product cards scroll away naturally; only the slim sticky bar stays pinned.
    const head = node('div', '', 'comp-line compare-intro');
    const headKey = node('div', '', 'comparison-key');
    const countMeta = node('span', '', 'compare-count');
    headKey.append(icon(ICONS.compare, 20), node('strong', `مقایسه ${fa(items.length)} محصول`), countMeta);
    head.append(headKey);

    const sticky = node('div', '', 'comp-line compare-sticky-bar');
    sticky.setAttribute('aria-hidden', 'true');
    sticky.inert = true;
    const stickyKey = node('div', '', 'comparison-key');
    stickyKey.append(node('span', 'محصولات در حال مقایسه'));
    sticky.append(stickyKey);

    const buyPrices = items.filter((p) => p.mode === 'buy' && p.price > 0).map((p) => p.price);
    const min = buyPrices.length ? Math.min(...buyPrices) : Infinity;
    const hasHigherPrice = buyPrices.some((amount) => amount > min);
    const groups = new Map();

    const generalKeys = new Set(['برند', 'مدل', 'قیمت', 'ظرفیت', 'رم']);
    const dupMap = {
      'حافظه داخلی': 'ظرفیت',
      ram: 'رم',
      'حافظه رم': 'رم',
    };

    const values = items.map((p) => {
      const card = node('div', '', 'compare-product');
      const remove = button('×', () => J.toggle('compare', p), 'icon-button');
      remove.setAttribute('aria-label', `حذف ${p.title} از مقایسه`);
      const imgWrap = node('div', '', 'compare-thumb');
      imgWrap.append(image(p));
      const titleLink = link(p);
      titleLink.className = 'compare-title';
      const priceEl = node('b', price(p), 'compare-price');
      card.append(remove, imgWrap, titleLink, priceEl);
      if (items.length > 1 && p.mode === 'buy' && p.price === min && hasHigherPrice) {
        card.append(node('small', 'کمترین قیمت'));
      }
      head.append(card);

      // Compact sticky mini-card (no image!)
      const mini = node('div', '', 'compare-mini');
      const miniInfo = node('div', '', 'compare-mini-info');
      const miniLink = link(p);
      const miniPrice = node('span', price(p), 'compare-mini-price');
      miniInfo.append(miniLink, miniPrice);
      const miniRemove = button('×', () => J.toggle('compare', p), 'compare-mini-remove');
      miniRemove.setAttribute('aria-label', `حذف ${p.title} از مقایسه`);
      miniRemove.setAttribute('tabindex', '-1');
      mini.append(miniInfo, miniRemove);
      sticky.append(mini);

      const general = {
        برند: p.brand,
        مدل: p.title,
        قیمت: price(p),
        ظرفیت: p.storage,
        رم: p.ram,
        ...(p.specs && Object.hasOwn(p.specs, 'اطلاعات کلی') ? p.specs['اطلاعات کلی'] : {}),
      };
      const specs = { 'اطلاعات کلی': general };
      for (const [name, rows] of Object.entries(p.specs || {})) {
        if (name === 'اطلاعات کلی' || !rows || typeof rows !== 'object') continue;
        Object.defineProperty(specs, name, { value: rows, enumerable: true });
      }
      for (const [group, rows] of Object.entries(specs)) {
        if (!groups.has(group)) groups.set(group, new Set());
        for (const key of Object.keys(rows)) groups.get(group).add(key);
      }
      return specs;
    });

    const isRedundant = (group, key) => {
      if (group === 'اطلاعات کلی') return false;
      const mapped = dupMap[normalize(key)];
      if (!mapped || !generalKeys.has(mapped)) return false;
      return values.every((v) => {
        const gVal = Object.hasOwn(v['اطلاعات کلی'], mapped) ? v['اطلاعات کلی'][mapped] : '';
        const sVal = Object.hasOwn(v, group) && Object.hasOwn(v[group], key) ? v[group][key] : '';
        const nG = normalize(gVal);
        const nS = normalize(sVal);
        return (!nG && !nS) || nG === nS;
      });
    };

    const body = node('div', '', 'compare-body');
    table.append(head, sticky, body);
    board.append(table);

    if (items.length > 2) {
      const hint = node('p', '', 'swipe-help');
      hint.append(icon(ICONS.swipe, 16), node('span', 'برای مشاهده سایر محصولات، جدول را به طرفین بکشید.'));
      root.append(controls, hint, board);
    } else {
      root.append(controls, board);
    }

    if (J.loading && !J.hydrated) {
      const banner = node('div', '', 'compare-sync-banner');
      banner.append(node('span', '', 'compare-mini-spinner'), node('span', 'در حال به‌روزرسانی مشخصات…'));
      board.before(banner);
    }

    const syncSticky = () => {
      if (typeof head.getBoundingClientRect !== 'function' || typeof board.getBoundingClientRect !== 'function') {
        return;
      }
      const headRect = head.getBoundingClientRect();
      const boardRect = board.getBoundingClientRect();
      const show = headRect.height > 0 && headRect.bottom < Math.max(boardRect.top, 0) + 40;
      sticky.classList.toggle('is-visible', show);
      sticky.setAttribute('aria-hidden', String(!show));
      sticky.inert = !show;
    };
    board.addEventListener('scroll', syncSticky, { passive: true });
    window.addEventListener('scroll', syncSticky, { passive: true });
    stickyCleanup = () => {
      board.removeEventListener('scroll', syncSticky);
      window.removeEventListener('scroll', syncSticky);
    };

    const update = () => {
      only = check.checked;
      filter = search.value;
      const needle = normalize(filter);
      body.replaceChildren();
      let totalRows = 0;
      let diffRows = 0;
      for (const [group, keys] of groups) {
        const rows = [];
        for (const key of keys) {
          if (isRedundant(group, key)) continue;
          const cells = values.map((v) => {
            const value = Object.hasOwn(v, group) && Object.hasOwn(v[group], key) ? v[group][key] : null;
            return value == null || value === '' ? '—' : String(value);
          });
          const hasDiff = items.length > 1 && new Set(cells.map(normalize)).size > 1;
          const matchesQuery =
            !needle ||
            normalize(key).includes(needle) ||
            normalize(group).includes(needle) ||
            cells.some((c) => normalize(c).includes(needle));
          if (!matchesQuery || (only && !hasDiff)) continue;
          totalRows++;
          if (hasDiff) diffRows++;
          const row = node('div', '', `comp-line compare-spec${hasDiff ? ' show-diff' : ''}`);
          const kCell = node('div', '', 'comparison-key');
          kCell.append(node('span', key));
          row.append(
            kCell,
            ...cells.map((val) => {
              const cell = node('div', '', 'compare-value');
              const bdi = node('bdi', val);
              cell.append(bdi);
              return cell;
            }),
          );
          rows.push(row);
        }
        if (rows.length) {
          const block = node('details', '', 'compare-group');
          block.open = true;
          const title = node('summary');
          const sumInner = node('span');
          sumInner.append(node('b', group), node('em', fa(rows.length)), icon(ICONS.chevronDown, 17));
          title.append(sumInner);
          block.append(title, ...rows);
          body.append(block);
        }
      }
      countMeta.textContent =
        items.length > 1
          ? `${fa(totalRows)} ویژگی · ${fa(diffRows)} تفاوت`
          : `${fa(totalRows)} ویژگی`;
      if (!totalRows) {
        const empty = node('div', '', 'lookup-state compare-empty-filter');
        empty.append(
          node('span', 'ویژگی مطابق این فیلتر پیدا نشد.'),
          button(
            'حذف فیلترها',
            () => {
              search.value = '';
              check.checked = false;
              update();
            },
            'text-action',
          ),
        );
        body.append(empty);
      }
      syncSticky();
    };
    search.oninput = check.onchange = update;
    update();
  }

  window.addEventListener('jaam:render', draw);
  window.addEventListener('jaam:hydrated', draw);
  draw();
}
if (window.jaam) compare();
else window.addEventListener('jaam:ready', compare, { once: true });
