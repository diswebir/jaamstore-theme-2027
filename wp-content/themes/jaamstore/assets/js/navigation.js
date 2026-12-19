// Masthead behavior: live search combobox, mega menu, mobile drawer, back-to-top.
(() => {
  'use strict';

  const icon = (name, size = 18) => {
    const body = window.JaamIcons?.bodies?.[name];
    if (!body) return '';
    return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
  };
  const fa = value => String(value).replace(/[0-9]/g, digit => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);

  // ---------- mega menu ----------
  const nav = document.querySelector('[data-mega-nav]');
  if (nav) {
    const container = nav.querySelector('[data-mega-container]');
    const shade = document.querySelector('[data-mega-shade]');
    const mega = nav.querySelector('[data-mega-menu]');
    const triggers = Array.from(nav.querySelectorAll('[data-mega-trigger]'));
    const railTriggers = Array.from(nav.querySelectorAll('[data-mega-rail-trigger]'));
    const sections = Array.from(nav.querySelectorAll('[data-mega-section]'));
    let triggerId = '';
    let sectionId = sections[0] ? sections[0].dataset.megaSection : '';
    let locked = false;
    let pending;
    let lastButton = null;

    const cancel = () => clearTimeout(pending);
    const searchFocused = () => !!(document.activeElement && document.activeElement.closest && document.activeElement.closest('.header-search'));

    function paint() {
      const open = !!triggerId;
      if (container) container.hidden = !open;
      if (shade) shade.hidden = !open;
      triggers.forEach(button => button.setAttribute('aria-expanded', String(button.dataset.megaTrigger === triggerId)));
      sections.forEach(section => { section.hidden = section.dataset.megaSection !== sectionId; });
      railTriggers.forEach(button => {
        const on = button.dataset.megaRailTrigger === sectionId;
        button.classList.toggle('chosen', on);
        button.setAttribute('aria-pressed', String(on));
      });
    }
    function close() {
      cancel();
      locked = false;
      triggerId = '';
      paint();
    }
    function reveal(id, button, pin) {
      cancel();
      if (button) lastButton = button;
      locked = pin;
      triggerId = id;
      if (id !== 'all' && sections.some(section => section.dataset.megaSection === id)) {
        sectionId = id;
      }
      if (searchFocused()) document.activeElement.blur();
      paint();
    }
    function setSection(id) {
      if (!sections.some(section => section.dataset.megaSection === id)) return;
      sectionId = id;
      paint();
    }

    triggers.forEach(button => {
      const id = button.dataset.megaTrigger;
      button.addEventListener('pointerenter', event => {
        cancel();
        if (event.pointerType !== 'mouse' || id === triggerId || searchFocused()) return;
        pending = setTimeout(() => reveal(id, button, false), triggerId ? 115 : 165);
      });
      button.addEventListener('pointerleave', cancel);
      button.addEventListener('click', () => {
        if (locked && triggerId === id) {
          close();
          return;
        }
        reveal(id, button, true);
      });
      button.addEventListener('keydown', event => {
        if (event.key !== 'ArrowDown' && event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        reveal(id, button, true);
        requestAnimationFrame(() => {
          const chosen = nav.querySelector('.mega-rail .chosen');
          if (chosen) chosen.focus();
        });
      });
    });

    railTriggers.forEach(button => {
      const id = button.dataset.megaRailTrigger;
      button.addEventListener('pointerenter', event => {
        cancel();
        if (event.pointerType === 'mouse') pending = setTimeout(() => setSection(id), 140);
      });
      button.addEventListener('pointerleave', cancel);
      button.addEventListener('click', () => {
        cancel();
        locked = true;
        setSection(id);
      });
      button.addEventListener('keydown', event => {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        const next = event.key === 'ArrowDown' ? button.nextElementSibling : button.previousElementSibling;
        if (next instanceof HTMLButtonElement) {
          event.preventDefault();
          next.focus();
          next.click();
        }
      });
    });

    nav.addEventListener('pointerenter', cancel);
    nav.addEventListener('pointerleave', event => {
      if (event.pointerType === 'mouse' && !locked) pending = setTimeout(close, 220);
    });
    nav.addEventListener('click', event => {
      if (event.target.closest('a')) close();
    });
    if (container) container.addEventListener('pointerenter', cancel);
    nav.querySelectorAll('[data-mega-close]').forEach(button => button.addEventListener('click', close));

    if (mega) {
      mega.addEventListener('keydown', event => {
        const target = event.target;
        if (event.key === 'ArrowLeft' && target.closest('.mega-rail')) {
          event.preventDefault();
          const heading = mega.querySelector('.mega-heading a');
          if (heading) heading.focus();
        } else if (event.key === 'ArrowRight' && target.closest('.mega-content')) {
          event.preventDefault();
          const chosen = mega.querySelector('.mega-rail .chosen');
          if (chosen) chosen.focus();
        }
      });
    }

    document.addEventListener('pointerdown', event => {
      if (!nav.contains(event.target)) close();
    });
    document.addEventListener('focusin', event => {
      if (!nav.contains(event.target)) close();
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && triggerId) {
        close();
        if (lastButton) lastButton.focus();
      }
    });
    window.addEventListener('resize', () => {
      if (window.innerWidth < 960) close();
    });
    window.addEventListener('scroll', () => {
      if (triggerId && nav.getBoundingClientRect().bottom < 16
        && !(mega && mega.contains(document.activeElement))) close();
    }, { passive: true });
    paint();
  }

  // ---------- live search ----------
  const bar = document.querySelector('[data-search-bar]');
  if (bar) {
    const form = bar.querySelector('[data-search-form]');
    const input = bar.querySelector('[data-search-input]');
    const panel = bar.querySelector('[data-search-panel]');
    const slash = bar.querySelector('[data-search-slash]');
    const clear = bar.querySelector('[data-search-clear]');
    const emptyBlock = bar.querySelector('[data-search-empty]');
    const resultsBlock = bar.querySelector('[data-search-results]');
    const catsBox = bar.querySelector('[data-search-cats]');
    const itemsBox = bar.querySelector('[data-search-items]');
    const allLink = bar.querySelector('[data-search-all]');
    const totalSpan = bar.querySelector('[data-search-total]');
    const loading = bar.querySelector('[data-search-loading]');
    const none = bar.querySelector('[data-search-none]');
    const retry = bar.querySelector('[data-search-retry]');
    const shop = (form && form.dataset.shop) || '/';
    const catalog = ((window.JaamRest && window.JaamRest.url) || '/wp-json/jaamstore/v1') + '/catalog';
    let open = false;
    let timer;
    let controller;
    let seq = 0;

    function setOpen(next) {
      open = next;
      bar.classList.toggle('is-open', open);
      if (panel) panel.hidden = !open;
      if (input) input.setAttribute('aria-expanded', String(open));
      if (slash) slash.hidden = open;
      if (clear) {
        clear.hidden = !open;
        clear.setAttribute('aria-label', input && input.value.trim() ? 'پاک کردن جستجو' : 'بستن جستجو');
      }
      if (open) {
        if (emptyBlock) emptyBlock.hidden = !!input.value.trim();
        if (resultsBlock) resultsBlock.hidden = !input.value.trim();
      } else if (emptyBlock && resultsBlock) {
        emptyBlock.hidden = false;
        resultsBlock.hidden = true;
      }
    }

    function renderItems(json) {
      if (catsBox) {
        catsBox.innerHTML = '';
        (Array.isArray(json.categories) ? json.categories : []).slice(0, 3).forEach(category => {
          const link = document.createElement('a');
          link.href = category.url || shop;
          link.append(document.createTextNode(category.name || ''), icon('chevron-left', 15));
          catsBox.append(link);
        });
      }
      if (itemsBox) {
        itemsBox.innerHTML = '';
        (Array.isArray(json.items) ? json.items : []).forEach(product => {
          const link = document.createElement('a');
          link.className = 'lookup-item';
          link.href = product.url || shop;
          const image = document.createElement('img');
          image.src = product.image || '';
          image.alt = '';
          image.width = 54;
          image.height = 54;
          const text = document.createElement('span');
          text.className = 'lookup-text';
          const title = document.createElement('b');
          title.textContent = product.name || '';
          const caption = document.createElement('small');
          caption.textContent = product.caption || product.brand || '';
          text.append(title, caption);
          const price = document.createElement('span');
          price.className = 'lookup-price';
          price.textContent = product.canOrder
            ? `${Number(product.price_toman).toLocaleString('fa-IR')} تومان`
            : (product.inStock ? 'استعلام قیمت' : 'ناموجود');
          link.append(image, text, price);
          itemsBox.append(link);
        });
      }
      const total = Number(json.total || 0);
      if (none) none.hidden = total > 0;
      if (allLink) {
        allLink.hidden = false;
        allLink.href = `${shop}?q=${encodeURIComponent((input.value || '').trim())}`;
        if (totalSpan) totalSpan.textContent = total ? `(${fa(total)})` : '';
      }
    }

    function run() {
      const query = (input.value || '').trim();
      if (!query) return;
      if (controller) controller.abort();
      controller = new AbortController();
      const mine = ++seq;
      if (loading) loading.hidden = false;
      if (none) none.hidden = true;
      if (retry) retry.hidden = true;
      if (emptyBlock) emptyBlock.hidden = true;
      if (resultsBlock) resultsBlock.hidden = false;
      fetch(`${catalog}?q=${encodeURIComponent(query)}&per_page=6&page=1`, { signal: controller.signal })
        .then(response => {
          if (!response.ok) throw new Error('lookup failed');
          return response.json();
        })
        .then(json => {
          if (mine !== seq) return;
          if (loading) loading.hidden = true;
          renderItems(json);
        })
        .catch(error => {
          if (error && error.name === 'AbortError') return;
          if (mine !== seq) return;
          if (loading) loading.hidden = true;
          if (none) none.hidden = true;
          if (retry) retry.hidden = false;
          if (allLink) allLink.hidden = true;
        });
    }

    function schedule(delay) {
      clearTimeout(timer);
      timer = setTimeout(run, delay);
    }

    if (input) {
      input.addEventListener('input', () => {
        if (!open) setOpen(true);
        else if (clear) clear.setAttribute('aria-label', input.value.trim() ? 'پاک کردن جستجو' : 'بستن جستجو');
        const query = input.value.trim();
        if (!query) {
          clearTimeout(timer);
          if (controller) controller.abort();
          if (loading) loading.hidden = true;
          if (none) none.hidden = true;
          if (retry) retry.hidden = true;
          if (emptyBlock) emptyBlock.hidden = false;
          if (resultsBlock) resultsBlock.hidden = true;
          return;
        }
        schedule(180);
      });
      input.addEventListener('focus', () => { if (!open) setOpen(true); });
      input.addEventListener('click', () => { if (!open) setOpen(true); });
    }
    if (form) {
      form.addEventListener('submit', event => {
        event.preventDefault();
        const query = (input.value || '').trim();
        setOpen(false);
        input.blur();
        window.location.href = query ? `${shop}?q=${encodeURIComponent(query)}` : shop;
      });
    }
    if (clear) {
      clear.addEventListener('click', () => {
        if (input.value) {
          input.value = '';
          input.dispatchEvent(new Event('input'));
          input.focus();
        } else {
          setOpen(false);
          input.blur();
        }
      });
    }
    if (retry) retry.addEventListener('click', () => schedule(0));
    if (panel) {
      panel.addEventListener('click', event => {
        if (event.target.closest('a')) setOpen(false);
      });
      bar.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
          if (input.value) {
            input.value = '';
            input.dispatchEvent(new Event('input'));
          } else {
            setOpen(false);
            input.blur();
          }
          return;
        }
        if (!open || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) return;
        event.preventDefault();
        // Skip anchors inside hidden blocks (suggestions vs. results swap).
        const targets = [input, ...Array.from(panel.querySelectorAll('a'))
          .filter(anchor => !anchor.closest('[hidden]'))];
        const from = targets.indexOf(document.activeElement);
        const step = event.key === 'ArrowDown' ? 1 : -1;
        const next = targets[(from + step + targets.length) % targets.length];
        if (next) next.focus();
      });
    }
    document.addEventListener('pointerdown', event => {
      if (open && !bar.contains(event.target)) setOpen(false);
    });
    document.addEventListener('focusin', event => {
      if (open && !bar.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', event => {
      if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
      const target = event.target;
      if (target instanceof HTMLElement
        && (target.matches('input, textarea, select') || target.isContentEditable)) return;
      if (document.querySelector('dialog.modal[open]')) return;
      event.preventDefault();
      if (input) input.focus();
      setOpen(true);
    });
  }

  // ---------- mobile drawer ----------
  const drawer = document.querySelector('[data-drawer]');
  if (drawer) {
    const resetGroups = () => {
      drawer.querySelectorAll('[data-drawer-group]').forEach(button => button.setAttribute('aria-expanded', 'false'));
      drawer.querySelectorAll('[data-drawer-child]').forEach(child => { child.hidden = true; });
    };
    document.querySelectorAll('[data-drawer-open]').forEach(button => {
      button.addEventListener('click', () => {
        if (!drawer.showModal || drawer.open) return;
        resetGroups();
        drawer.showModal();
      });
    });
    drawer.querySelectorAll('[data-drawer-group]').forEach(button => {
      button.addEventListener('click', () => {
        const id = button.dataset.drawerGroup;
        const child = drawer.querySelector(`[data-drawer-child="${id}"]`);
        const willOpen = button.getAttribute('aria-expanded') !== 'true';
        resetGroups();
        if (willOpen && child) {
          button.setAttribute('aria-expanded', 'true');
          child.hidden = false;
        }
      });
    });
  }

  // ---------- back to top ----------
  document.querySelectorAll('[data-back-top]').forEach(button => {
    button.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  });
})();
