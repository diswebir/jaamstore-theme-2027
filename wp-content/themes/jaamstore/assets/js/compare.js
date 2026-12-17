(() => {
  const store = () => window.JaamStore;
  const page = document.querySelector('.comparison-page');
  if (!page) return;

  const fa = value => (store() ? store().fa(value) : String(value));
  const icon = (name, size) => (store() ? store().icon(name, size) : '');
  const esc = value => (store() ? store().escapeHtml(value) : String(value));
  const normalizeSearch = value => (store() ? store().normalizeSearch(value) : String(value));
  const money = amount => (store() ? store().money(amount) : '');

  let diffOnly = false;
  let specSearch = '';
  const openGroups = new Set();
  const picker = { q: '', category: '', page: 1, total: 0, pages: 0, loading: false, timer: 0, seq: 0, items: new Map() };

  const numberFormat = typeof Intl !== 'undefined' && Intl.NumberFormat
    ? new Intl.NumberFormat('fa-IR') : null;
  const formatNumber = value => (numberFormat ? numberFormat.format(Number(value) || 0) : fa(Number(value || 0)));

  const priceLabel = product => {
    if (product.canOrder) return `${formatNumber(product.price)} تومان`;
    return product.inStock ? 'استعلام قیمت' : 'ناموجود';
  };

  // ---------- board ----------
  function mergeGroups(products) {
    const order = [];
    const byName = new Map();
    const specKeys = new Set();
    products.forEach(product => {
      Object.keys(product.specs || {}).forEach(key => specKeys.add(key));
    });
    products.forEach(product => {
      (Array.isArray(product.groups) ? product.groups : []).forEach(group => {
        const name = String(group && group.name ? group.name : '');
        if (!name) return;
        if (!byName.has(name)) {
          byName.set(name, []);
          order.push(name);
        }
        (Array.isArray(group.keys) ? group.keys : []).forEach(key => {
          if (specKeys.has(key) && !byName.get(name).includes(key)) byName.get(name).push(key);
        });
      });
    });
    const extra = [];
    specKeys.forEach(key => {
      let grouped = false;
      byName.forEach(keys => { if (keys.includes(key)) grouped = true; });
      if (!grouped) extra.push(key);
    });
    const groups = order.map(name => ({ name, keys: byName.get(name) })).filter(group => group.keys.length);
    if (extra.length) groups.push({ name: 'سایر مشخصات', keys: extra });
    return groups;
  }

  function cellValue(product, key) {
    if (key === 'برند') return product.brand || '—';
    if (key === 'قیمت ثبت‌شده') return priceLabel(product);
    if (key === 'مدل و ظرفیت') return product.caption || '—';
    const specs = product.specs || {};
    return fa(specs[key] || '—');
  }

  function boardHtml(products) {
    const general = { name: 'اطلاعات کلی', keys: ['برند', 'قیمت ثبت‌شده', 'مدل و ظرفیت'] };
    const labels = [general, ...mergeGroups(products)];
    const differs = key => new Set(products.map(product => normalizeSearch(cellValue(product, key)))).size > 1;
    const search = normalizeSearch(specSearch);
    const filtered = labels
      .map(group => ({
        ...group,
        keys: group.keys.filter(key =>
          (!diffOnly || products.length < 2 || differs(key))
          && normalizeSearch(`${group.name} ${key}`).includes(search)),
      }))
      .filter(group => group.keys.length);
    const orderable = products.filter(product => product.canOrder);
    const minPrice = orderable.length ? Math.min(...orderable.map(product => product.price)) : Infinity;
    const onlyDiff = diffOnly && products.length > 1;
    const featureCount = filtered.reduce((sum, group) => sum + group.keys.length, 0);

    const intro = `
      <div class="compare-intro comp-line">
        <div class="comparison-key">
          ${icon('arrow-right-left', 20)}
          <strong>مقایسه ${fa(products.length)} محصول</strong>
          <small>${fa(featureCount)} ویژگی</small>
        </div>
        ${products.map(product => `
          <div class="compare-product">
            <button type="button" class="icon-button" data-compare-remove="${product.id}" aria-label="حذف ${esc(product.name || '')} از مقایسه">${icon('x', 17)}</button>
            <a href="${esc(product.url || '#')}">
              <img src="${esc(product.image || '')}" data-jaam-fallback="${esc(product.fallback || '')}" alt="" width="92" height="92" loading="lazy">
              <strong>${esc(product.name || `کالا ${product.id}`)}</strong>
              <small>${esc(priceLabel(product))}</small>
            </a>
          </div>`).join('')}
      </div>`;

    const rows = filtered.map(group => `
      <details class="compare-group" open>
        <summary><span>${esc(group.name)}${icon('chevron-down', 18)}</span></summary>
        ${group.keys.map(key => `
          <div class="compare-spec comp-line${onlyDiff ? ' show-diff' : ''}">
            <div class="comparison-key"><span>${esc(key)}</span></div>
            ${products.map(product => {
              const badge = key === 'قیمت ثبت‌شده'
                && product.price === minPrice
                && products.some(other => other.canOrder && other.price > product.price);
              return `<div class="compare-value"><bdi>${esc(cellValue(product, key))}</bdi>${badge ? '<small>کمترین قیمت</small>' : ''}</div>`;
            }).join('')}
          </div>`).join('')}
      </details>`).join('');

    const empty = filtered.length ? '' : `
      <p class="lookup-state">
        ویژگی مطابق این فیلتر پیدا نشد.
        <button type="button" class="text-action" data-clear-filters>حذف فیلترها</button>
      </p>`;

    return `
      <div class="comparison-controls">
        <label class="toggle-line">
          <span>فقط تفاوت‌ها</span>
          <input type="checkbox" role="switch" data-diff-switch${onlyDiff ? ' checked' : ''}${products.length < 2 ? ' disabled' : ''}>
        </label>
        <label class="input-search">
          ${icon('search', 18)}
          <input type="search" data-spec-search placeholder="جستجو در مشخصات" aria-label="جستجو در مشخصات" value="${esc(specSearch)}">
        </label>
      </div>
      ${products.length > 2 ? `<p class="swipe-help">${icon('chevrons-left-right', 18)} برای مشاهده سایر محصولات، جدول را به طرفین بکشید.</p>` : ''}
      <div class="comparison-board" tabindex="0" aria-label="جدول مقایسه محصولات">
        <div class="compare-table cols-${products.length}" style="--cols:${products.length}">
          ${intro}
          ${rows}
        </div>
        ${empty}
      </div>
      <p class="catalog-note">خط تیره نشان می‌دهد که اطلاعات این ویژگی ثبت نشده است. قیمت‌ها آرشیوی‌اند و نیاز به استعلام دارند.</p>`;
  }

  function startHtml() {
    return `
      <section class="compare-start">
        <button type="button" data-picker>
          <span>${icon('plus', 24)}</span>
          <strong>انتخاب محصول اول</strong>
          <small>جستجو و افزودن</small>
        </button>
        <div>${icon('arrow-right-left', 24)}</div>
        <button type="button" data-picker>
          <span>${icon('plus', 24)}</span>
          <strong>انتخاب محصول دوم</strong>
          <small>جستجو و افزودن</small>
        </button>
      </section>`;
  }

  // ---------- page render ----------
  function render(raw) {
    const state = (raw && typeof raw === 'object') ? raw : (store()?.state || { compare: [] });
    const products = Array.isArray(state.compare) ? state.compare : [];
    const count = products.length;

    const actions = document.querySelector('[data-comp-actions]');
    if (actions) actions.hidden = count < 1;
    const add = document.querySelector('[data-add-compare]');
    if (add) add.hidden = count >= 4;

    const body = document.querySelector('[data-compare-body]');
    if (body) {
      body.innerHTML = count > 0 ? boardHtml(products) : startHtml();
      // Rebuilds reset <details>; restore which groups the reader had folded.
      body.querySelectorAll('details.compare-group').forEach(details => {
        const name = details.querySelector('summary span')?.textContent?.trim() || '';
        if (name && openGroups.has(name)) details.open = false;
      });
      if (specSearch) {
        const input = body.querySelector('[data-spec-search]');
        if (input) {
          input.focus();
          input.setSelectionRange(input.value.length, input.value.length);
        }
      }
    }

    const rail = document.querySelector('[data-compare-rail]');
    if (rail) {
      rail.hidden = count >= 2;
      const compared = new Set(products.map(product => Number(product.id)));
      rail.querySelectorAll('.product-card[data-product]').forEach(card => {
        let id = 0;
        try { id = Number(JSON.parse(card.dataset.product).id); } catch { id = 0; }
        card.hidden = compared.has(id);
      });
    }

    const counter = document.querySelector('[data-picker-count]');
    if (counter) counter.textContent = `${fa(count)} از ۴ محصول`;
  }

  // ---------- picker ----------
  const dialog = () => document.getElementById('jaam-picker');

  function openPicker() {
    const box = dialog();
    if (!box) return;
    picker.q = '';
    picker.category = '';
    picker.page = 1;
    const search = box.querySelector('[data-picker-search]');
    const category = box.querySelector('[data-picker-category]');
    if (search) search.value = '';
    if (category) category.value = '';
    if (!box.open) box.showModal();
    search?.focus();
    runSearch(0);
  }

  function pickerState(kind) {
    const holder = dialog()?.querySelector('[data-picker-items]');
    if (!holder) return;
    if (kind === 'loading') {
      holder.innerHTML = `<p class="lookup-state" role="status">${icon('loader-circle', 18)} در حال جستجو…</p>`;
    } else if (kind === 'error') {
      holder.innerHTML = `<button type="button" class="lookup-state" data-picker-retry>${icon('refresh-ccw', 18)} تلاش دوباره</button>`;
    } else {
      holder.innerHTML = `<div class="lookup-state">${icon('search', 17)} نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.</div>`;
    }
  }

  function pickerEnd() {
    const box = dialog();
    if (!box) return;
    const counter = box.querySelector('[data-picker-count]');
    if (counter) counter.textContent = `${fa(store()?.state?.compare?.length || 0)} از ۴ محصول`;
    const pages = box.querySelector('[data-picker-pages]');
    if (pages) pages.hidden = picker.total <= 20;
    const label = box.querySelector('[data-picker-page]');
    if (label) label.textContent = `${fa(picker.page)} از ${fa(Math.max(1, picker.pages))}`;
    const prev = box.querySelector('[data-picker-prev]');
    const next = box.querySelector('[data-picker-next]');
    if (prev) prev.disabled = picker.page <= 1 || picker.loading;
    if (next) next.disabled = picker.page * 20 >= picker.total || picker.loading;
  }

  function pickerItems(items) {
    const holder = dialog()?.querySelector('[data-picker-items]');
    if (!holder) return;
    const selected = new Set((store()?.state?.compare || []).map(product => Number(product.id)));
    picker.items = new Map(items.map(product => [Number(product.id), product]));
    holder.innerHTML = items.map(product => {
      const isSelected = selected.has(Number(product.id));
      return `
        <button type="button" class="lookup-item" data-pick="${product.id}"${isSelected ? ' disabled' : ''}>
          <img src="${esc(product.image || '')}" data-jaam-fallback="${esc(product.fallback || '')}" alt="" width="54" height="54" loading="lazy">
          <span class="lookup-text">
            <b>${esc(product.name || `کالا ${product.id}`)}</b>
            <small>${esc(product.caption || '')}</small>
          </span>
          <span class="lookup-price">${esc(priceLabel(product))}</span>
          ${isSelected ? icon('check', 20) : icon('plus', 20)}
        </button>`;
    }).join('');
  }

  function runSearch(delay = 180) {
    const box = dialog();
    if (!box) return;
    clearTimeout(picker.timer);
    const seq = ++picker.seq;
    picker.loading = true;
    pickerEnd();
    picker.timer = setTimeout(async () => {
      const params = new URLSearchParams({
        q: picker.q.trim(),
        category: picker.category,
        page: String(picker.page),
        per_page: '20',
      });
      try {
        const response = await fetch(store().endpoint(`catalog?${params}`), {
          headers: store().headers(),
        });
        if (!response.ok) throw new Error('lookup failed');
        const data = await response.json();
        if (seq !== picker.seq) return;
        picker.loading = false;
        picker.total = Number(data.total) || 0;
        picker.pages = Number(data.pages) || 0;
        if (!picker.total) pickerState('empty');
        else pickerItems(Array.isArray(data.items) ? data.items : []);
        pickerEnd();
      } catch {
        if (seq !== picker.seq) return;
        picker.loading = false;
        pickerState('error');
        pickerEnd();
      }
    }, delay);
  }

  // ---------- events ----------
  document.addEventListener('click', event => {
    if (event.target.closest('[data-picker]')) {
      openPicker();
      return;
    }
    if (event.target.closest('[data-compare-clear]')) {
      store()?.clearCompare();
      return;
    }
    const remove = event.target.closest('[data-compare-remove]');
    if (remove) {
      const id = Number(remove.dataset.compareRemove);
      const product = (store()?.state?.compare || []).find(item => Number(item.id) === id);
      if (product) store().toggleCompare(product);
      return;
    }
    if (event.target.closest('[data-clear-filters]')) {
      diffOnly = false;
      specSearch = '';
      render();
      return;
    }
    const pick = event.target.closest('[data-pick]');
    if (pick && !pick.disabled) {
      const product = picker.items.get(Number(pick.dataset.pick));
      if (product) {
        store().toggleCompare(product);
        dialog()?.close();
      }
      return;
    }
    if (event.target.closest('[data-picker-retry]')) {
      runSearch(0);
      return;
    }
    if (event.target.closest('[data-picker-prev]')) {
      if (picker.page > 1) {
        picker.page -= 1;
        runSearch(0);
      }
      return;
    }
    if (event.target.closest('[data-picker-next]')) {
      if (picker.page * 20 < picker.total) {
        picker.page += 1;
        runSearch(0);
      }
    }
  });

  document.addEventListener('input', event => {
    if (event.target.matches('[data-picker-search]')) {
      picker.q = event.target.value;
      picker.page = 1;
      runSearch(picker.q ? 180 : 20);
      return;
    }
    if (event.target.matches('[data-spec-search]')) {
      specSearch = event.target.value;
      render();
    }
  });

  document.addEventListener('change', event => {
    if (event.target.matches('[data-picker-category]')) {
      picker.category = event.target.value;
      picker.page = 1;
      runSearch(0);
      return;
    }
    if (event.target.matches('[data-diff-switch]')) {
      diffOnly = event.target.checked;
      render();
    }
  });

  document.addEventListener('toggle', event => {
    const details = event.target;
    if (!(details instanceof HTMLDetailsElement) || !details.classList.contains('compare-group')) return;
    const name = details.querySelector('summary span')?.textContent?.trim() || '';
    if (!name) return;
    if (details.open) openGroups.delete(name);
    else openGroups.add(name);
  }, true);

  window.addEventListener('jaam:state', event => render(event.detail));
  render(store()?.state);
})();
