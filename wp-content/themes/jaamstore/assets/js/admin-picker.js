/* Picker combobox — lazy chunk (r7). */
import { toFaDigits } from './admin-shared.js';

export function createItemSearch({ doc, win, post }) {
  let pickerSeq = 0;
  const enhanceItemSearch = (input) => {
    if (input.readOnly || input.disabled
      || input.hasAttribute?.('readonly')) return;
    if (input.dataset?.jaamPicker) return;
    if (input.dataset) input.dataset.jaamPicker = '1';
    const listId = `jaam-item-results-${++pickerSeq}`;
    const type = input.getAttribute('data-jaam-item-search');
    const mk = (tag, cls, attrs = {}) => {
      const el = doc.createElement(tag);
      el.className = cls;
      Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
      return el;
    };
    const wrap = mk('span', 'jaam-item-search');
    const search = mk('input', 'jaam-touch', {
      type: 'search', role: 'combobox', 'aria-expanded': 'false',
      'aria-controls': listId, 'aria-autocomplete': 'list',
    });
    search.placeholder = type === 'category' ? 'جستجوی دسته…' : 'جستجوی محصول…';
    const label = input.closest('[data-jaam-field]')
      ?.querySelector('label,legend')?.textContent?.trim();
    search.setAttribute('aria-label',
      label ? `${search.placeholder} برای ${label}` : search.placeholder);
    const results = mk('ul', 'jaam-search-results', { role: 'listbox' });
    results.id = listId;
    results.hidden = true;
    const note = mk('p', 'jaam-hint', { role: 'status', 'aria-live': 'polite' });
    note.hidden = true;
    const clearBtn = mk('button', 'button jaam-touch', { type: 'button' });
    clearBtn.textContent = 'پاک‌کردن انتخاب';
    const showCurrent = (title) => {
      const has = Boolean(String(input.value ?? '').trim());
      clearBtn.hidden = !has;
      if (has) {
        note.textContent = `انتخاب فعلی: ${title
          || input.getAttribute('data-jaam-current-title')
          || `شناسه ${toFaDigits(input.value)}`}`;
        note.hidden = false;
      } else note.hidden = true;
    };
    clearBtn.addEventListener('click', () => {
      input.value = '';
      input.removeAttribute?.('data-jaam-current-title');
      search.value = '';
      input.dispatchEvent(new win.Event('input', { bubbles: true }));
      input.dispatchEvent(new win.Event('change', { bubbles: true }));
      clearBtn.hidden = true;
      note.textContent = 'انتخاب پاک شد.';
      note.hidden = false;
      search.focus?.();
    });
    showCurrent();
    input.after(wrap);
    wrap.append(search, results, note, clearBtn);
    let timer = null;
    let items = [];
    let active = -1;
    let searching = false;
    const close = () => {
      results.hidden = true;
      search.setAttribute('aria-expanded', 'false');
      search.removeAttribute('aria-activedescendant');
      active = -1;
    };
    const setActive = (i) => {
      active = i;
      [...results.children].forEach((li, j) => li.setAttribute(
        'aria-selected', j === active ? 'true' : 'false'));
      if (active >= 0) search.setAttribute('aria-activedescendant', `${listId}-${active}`);
      else search.removeAttribute('aria-activedescendant');
    };
    const pick = (item) => {
      if (!item || searching || !items.includes(item)) return;
      input.value = item.id;
      input.dispatchEvent(new win.Event('input', { bubbles: true }));
      input.dispatchEvent(new win.Event('change', { bubbles: true }));
      search.value = item.title;
      input.setAttribute?.('data-jaam-current-title', item.title);
      showCurrent(item.title);
      close();
    };
    search.addEventListener('focusout', (event) => {
      if (event.relatedTarget && wrap.contains?.(event.relatedTarget)) return;
      close();
    });
    search.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') event.preventDefault();
      if (event.key === 'Escape') { close(); return; }
      if (event.key === 'ArrowDown' && results.hidden
        && items.length && !searching) {
        event.preventDefault();
        results.hidden = false;
        search.setAttribute('aria-expanded', 'true');
        setActive(active >= 0 ? active : 0);
        return;
      }
      if (!items.length || results.hidden) return;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        setActive(event.key === 'ArrowDown'
          ? Math.min(items.length - 1, active + 1) : Math.max(0, active - 1));
      } else if (event.key === 'Enter' && active >= 0) {
        event.preventDefault();
        pick(items[active]);
      }
    });
    const searchCache = new Map();
    let searchSeq = 0;
    search.addEventListener('input', () => {
      searchSeq += 1;
      win.clearTimeout(timer);
      const query = search.value.trim().slice(0, 64);
      if (query.length < 2) {
        searching = false;
        search.removeAttribute('aria-busy');
        items = []; close();
        if (query) {
          note.textContent = 'دست‌کم دو حرف بنویسید.';
          note.hidden = false;
        } else showCurrent();
        return;
      }
      searching = true;
      search.setAttribute('aria-busy', 'true');
      close();
      note.textContent = 'در حال جستجو…';
      note.hidden = false;
      timer = win.setTimeout(async () => {
        const seq = searchSeq;
        const key = `${type}:${query}`;
        const result = searchCache.get(key)
          ?? await post('jaam_panel_search_items', { q: query, type });
        if (seq !== searchSeq) return;
        searching = false;
        search.removeAttribute('aria-busy');
        if (result.ok) searchCache.set(key, result);
        results.innerHTML = '';
        items = result.ok ? (result.data?.items ?? []) : [];
        if (!items.length) {
          note.textContent = result.ok
            ? 'موردی پیدا نشد؛ انتخاب قبلی سر جایش ماند.'
            : 'جستجو انجام نشد؛ انتخاب قبلی سر جایش ماند.';
          note.hidden = false;
          close();
          return;
        }
        note.textContent = `${toFaDigits(items.length)} مورد پیدا شد.`;
        note.hidden = false;
        items.forEach((item, i) => {
          const li = mk('li', 'jaam-touch jaam-search-option',
            { role: 'option', 'aria-selected': 'false' });
          li.id = `${listId}-${i}`;
          li.textContent = item.title;
          li.addEventListener('mousedown', (e) => e.preventDefault());
          li.addEventListener('click', () => pick(item));
          results.appendChild(li);
        });
        results.hidden = false;
        search.setAttribute('aria-expanded', 'true');
        setActive(0);
      }, 300);
    });
  };
  return enhanceItemSearch;
}
