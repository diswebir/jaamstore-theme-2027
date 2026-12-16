/**
 * navigation.js — رفتار پوسته هدر/مگامنو/دراور (فاز ۴).
 *
 * - جستجوی زنده هدر: debounce ‏180ms با AbortController روی
 *   GET /wp-json/jaamstore/v1/catalog و حالت‌های loading/error/empty؛
 *   میانبر «/» و ناوبری کیبورد در پنل.
 * - مگامنوی دسکتاپ: تایمرهای hover ‏165/115/140/220ms، قفل با کلیک، بستن با
 *   اسکرول/Escape/کلیک بیرون و ناوبری کیبورد بین ریل و محتوا.
 * - آکاردئون دراور موبایل و به‌روزرسانی بج‌های شمارنده (JaamNav.setCounts /
 *   رویداد jaamstore:counts)؛ مخزن زنده فاز ۶ روی همین قرارداد سوار می‌شود.
 *
 * کانفیگ از window.jaamNav می‌آید (Enqueue.php): restUrl, shopUrl, i18n.
 */
(function () {
  'use strict';

  var cfg = window.jaamNav || {};
  var restUrl = cfg.restUrl || '/wp-json/jaamstore/v1/catalog';
  var shopUrl = cfg.shopUrl || '/shop';
  var i18n = cfg.i18n || {};
  var TEXT = {
    loading: i18n.loading || 'در حال جستجو…',
    retry: i18n.retry || 'تلاش دوباره',
    empty: i18n.empty || 'نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.',
    allResults: i18n.allResults || 'مشاهده همه نتایج',
    clear: i18n.clear || 'پاک کردن جستجو',
    closeSearch: i18n.closeSearch || 'بستن جستجو',
  };

  function faDigits(value) {
    return String(value).replace(/[0-9]/g, function (d) {
      return '۰۱۲۳۴۵۶۷۸۹'[Number(d)];
    });
  }

  var ICONS = {
    loader: '<path d="M21 12a9 9 0 1 1-6.219-8.56" />',
    refresh: '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" /> <path d="M3 3v5h5" /> <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" /> <path d="M16 16h5v5" />',
    search: '<path d="m21 21-4.34-4.34" /> <circle cx="11" cy="11" r="8" />',
    chevronLeft: '<path d="m15 18-6-6 6-6" />',
  };

  function icon(name, size, extraClass) {
    return (
      '<svg class="' + (extraClass || '') + '" width="' + size + '" height="' + size +
      '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
      'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>'
    );
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }

  /* ---------------- شمارنده‌های زنده (بج‌های هدر/نوار پایین/مقایسه) ---------------- */

  function setCounts(counts) {
    if (!counts) return;
    ['wishlist', 'cart', 'compare'].forEach(function (key) {
      if (!(key in counts)) return;
      var n = Math.max(0, parseInt(counts[key], 10) || 0);
      document.querySelectorAll('[data-jaam-count="' + key + '"]').forEach(function (badge) {
        badge.textContent = faDigits(n);
        badge.hidden = n === 0 && !badge.hasAttribute('data-jaam-count-always');
      });
    });
  }
  document.addEventListener('jaamstore:counts', function (event) {
    setCounts(event.detail || {});
  });
  window.JaamNav = { setCounts: setCounts };

  /* ---------------- بستن/بازکردن مگامنو (اشتراکی با جستجو) ---------------- */

  var megaNav = document.querySelector('[data-mega-nav]');
  var megaShade = document.querySelector('[data-mega-shade]');
  var megaContainer = megaNav ? megaNav.querySelector('[data-mega-container]') : null;
  var megaTriggers = megaNav ? Array.prototype.slice.call(megaNav.querySelectorAll('[data-mega-trigger]')) : [];
  var railButtons = megaNav ? Array.prototype.slice.call(megaNav.querySelectorAll('[data-mega-section]')) : [];
  var megaPanels = megaNav ? Array.prototype.slice.call(megaNav.querySelectorAll('[data-mega-panel]')) : [];

  var mega = {
    trigger: '',
    section: railButtons.length ? railButtons[0].getAttribute('data-mega-section') : '',
    locked: false,
    pending: null,
    lastButton: null,
  };

  function megaCancel() {
    if (mega.pending) window.clearTimeout(mega.pending);
    mega.pending = null;
  }

  function megaActivate(sectionId) {
    mega.section = sectionId;
    railButtons.forEach(function (btn) {
      var active = btn.getAttribute('data-mega-section') === sectionId;
      btn.classList.toggle('chosen', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    megaPanels.forEach(function (panel) {
      panel.hidden = panel.getAttribute('data-mega-panel') !== sectionId;
    });
  }

  function megaReveal(id, button, pin) {
    if (!megaContainer) return;
    megaCancel();
    if (button) mega.lastButton = button;
    mega.locked = pin;
    mega.trigger = id;
    megaContainer.hidden = false;
    if (megaShade) megaShade.hidden = false;
    megaTriggers.forEach(function (btn) {
      btn.setAttribute('aria-expanded', btn.getAttribute('data-mega-trigger') === id ? 'true' : 'false');
    });
    megaActivate(id === 'all' ? (railButtons.length ? railButtons[0].getAttribute('data-mega-section') : '') : id);
    if (document.activeElement && document.activeElement.closest('.header-search')) {
      document.activeElement.blur();
    }
  }

  function megaClose() {
    megaCancel();
    mega.locked = false;
    mega.trigger = '';
    if (megaContainer) megaContainer.hidden = true;
    if (megaShade) megaShade.hidden = true;
    megaTriggers.forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
  }

  /* ---------------- جستجوی زنده هدر ---------------- */

  var searchRoot = document.querySelector('[data-jaam-search]');
  if (searchRoot) {
    var form = searchRoot.querySelector('form.search-field');
    var input = searchRoot.querySelector('#jaam-search-input');
    var panel = searchRoot.querySelector('#search-results');
    var suggestionsBlock = searchRoot.querySelector('[data-search-block="suggestions"]');
    var resultsBlock = searchRoot.querySelector('[data-search-block="results"]');
    var catsWrap = searchRoot.querySelector('[data-search-cats]');
    var stateWrap = searchRoot.querySelector('[data-search-state]');
    var itemsWrap = searchRoot.querySelector('[data-search-items]');
    var allLink = searchRoot.querySelector('[data-search-all]');
    var allText = searchRoot.querySelector('[data-search-all-text]');
    var kbd = searchRoot.querySelector('[data-search-kbd]');
    var clearBtn = searchRoot.querySelector('[data-search-clear]');

    var searchOpen = false;
    var debounceTimer = null;
    var controller = null;
    var sequence = 0;
    var renderedQuery = null;

    function currentQuery() {
      return input ? input.value.trim() : '';
    }

    function syncToggle() {
      if (clearBtn) {
        clearBtn.hidden = !searchOpen;
        clearBtn.setAttribute('aria-label', currentQuery() ? TEXT.clear : TEXT.closeSearch);
      }
      if (kbd) kbd.hidden = searchOpen;
    }

    function showBlock() {
      var hasQuery = !!currentQuery();
      if (suggestionsBlock) suggestionsBlock.hidden = hasQuery;
      if (resultsBlock) resultsBlock.hidden = !hasQuery;
    }

    function setOpen(value) {
      searchOpen = value;
      searchRoot.classList.toggle('is-open', value);
      if (panel) panel.hidden = !value;
      if (input) input.setAttribute('aria-expanded', value ? 'true' : 'false');
      if (value) showBlock();
      syncToggle();
    }

    function clearResults() {
      if (catsWrap) catsWrap.innerHTML = '';
      if (stateWrap) stateWrap.innerHTML = '';
      if (itemsWrap) itemsWrap.innerHTML = '';
    }

    function renderLoading() {
      clearResults();
      if (!stateWrap) return;
      var p = el('p', 'lookup-state');
      p.setAttribute('role', 'status');
      p.innerHTML = icon('loader', 18, 'spin');
      p.appendChild(el('span', '', TEXT.loading));
      stateWrap.appendChild(p);
      if (allText) allText.textContent = TEXT.allResults;
    }

    function renderError() {
      clearResults();
      if (!stateWrap) return;
      var btn = el('button', 'lookup-state');
      btn.type = 'button';
      btn.innerHTML = icon('refresh', 18);
      btn.appendChild(el('span', '', TEXT.retry));
      btn.addEventListener('click', function () {
        runLookup(currentQuery());
      });
      stateWrap.appendChild(btn);
    }

    function categoryPill(category) {
      var a = el('a', '');
      a.href = category.url || shopUrl;
      a.appendChild(el('span', '', category.name || ''));
      var iconSpan = el('span', '');
      iconSpan.innerHTML = icon('chevronLeft', 15);
      a.appendChild(iconSpan);
      return a;
    }

    function productItem(product) {
      var a = el('a', 'lookup-item');
      a.href = product.url || shopUrl;
      if (product.image) {
        var img = el('img', '');
        img.src = product.image;
        img.alt = '';
        img.width = 54;
        img.height = 54;
        a.appendChild(img);
      }
      var text = el('span', 'lookup-text');
      text.appendChild(el('b', '', product.short_name || ''));
      if (product.caption) text.appendChild(el('small', '', product.caption));
      a.appendChild(text);
      if (product.price_label) a.appendChild(el('span', 'lookup-price', product.price_label));
      return a;
    }

    function renderResults(data, q) {
      clearResults();
      var categories = Array.isArray(data.categories) ? data.categories : [];
      var products = Array.isArray(data.products) ? data.products : [];
      var total = typeof data.total === 'number' ? data.total : products.length;

      if (catsWrap) {
        categories.slice(0, 3).forEach(function (category) {
          catsWrap.appendChild(categoryPill(category));
        });
      }
      if (itemsWrap) {
        products.slice(0, 5).forEach(function (product) {
          itemsWrap.appendChild(productItem(product));
        });
      }
      if (allLink) allLink.href = shopUrl + '?q=' + encodeURIComponent(q);
      if (allText) allText.textContent = TEXT.allResults + ' (' + faDigits(total) + ')';
      if (!total) renderEmptyStateOnly();
    }

    // در حالت خالی، کپسول‌های دسته (اگر بودند) می‌مانند و فقط پیام نتیجه نمایش داده می‌شود.
    function renderEmptyStateOnly() {
      if (!stateWrap) return;
      stateWrap.innerHTML = '';
      var box = el('div', 'lookup-state');
      box.innerHTML = icon('search', 17);
      box.appendChild(el('span', '', TEXT.empty));
      stateWrap.appendChild(box);
    }

    function runLookup(q) {
      if (!q) return;
      var mySequence = ++sequence;
      if (controller) controller.abort();
      controller = ('AbortController' in window) ? new AbortController() : null;
      renderedQuery = q;
      renderLoading();
      var url = restUrl + '?q=' + encodeURIComponent(q) + '&limit=5';
      fetch(url, {
        signal: controller ? controller.signal : undefined,
        headers: { Accept: 'application/json' },
      })
        .then(function (response) {
          if (!response.ok) throw new Error('lookup failed');
          return response.json();
        })
        .then(function (data) {
          if (mySequence !== sequence) return;
          renderResults(data || {}, q);
        })
        .catch(function (error) {
          if (mySequence !== sequence) return;
          if (error && error.name === 'AbortError') return;
          renderedQuery = null;
          renderError();
        });
    }

    function scheduleLookup(q) {
      if (debounceTimer) window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(function () {
        runLookup(q);
      }, 180);
    }

    function abortPending() {
      sequence++;
      if (debounceTimer) window.clearTimeout(debounceTimer);
      if (controller) controller.abort();
      controller = null;
      renderedQuery = null;
    }

    if (input) {
      input.addEventListener('input', function () {
        setOpen(true);
        showBlock();
        syncToggle();
        var q = currentQuery();
        if (!q) {
          abortPending();
          clearResults();
          return;
        }
        scheduleLookup(q);
      });
      input.addEventListener('focus', function () {
        megaClose();
        setOpen(true);
        var q = currentQuery();
        if (q && renderedQuery !== q) runLookup(q);
      });
      input.addEventListener('click', function () {
        setOpen(true);
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        if (input && input.value) {
          input.value = '';
          abortPending();
          clearResults();
          showBlock();
          syncToggle();
          input.focus();
        } else {
          setOpen(false);
          if (input) input.blur();
        }
      });
    }

    if (form) {
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        var q = currentQuery();
        setOpen(false);
        window.location.href = shopUrl + (q ? '?q=' + encodeURIComponent(q) : '');
      });
    }

    if (panel) {
      panel.addEventListener('click', function (event) {
        if (event.target.closest('a')) setOpen(false);
      });
    }

    searchRoot.addEventListener('keydown', function (event) {
      if (!searchOpen || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) return;
      var targets = [input].concat(
        Array.prototype.slice.call(panel ? panel.querySelectorAll('a') : []).filter(function (a) {
          return a.getClientRects().length > 0;
        })
      ).filter(Boolean);
      if (!targets.length) return;
      var from = targets.indexOf(document.activeElement);
      event.preventDefault();
      var step = event.key === 'ArrowDown' ? 1 : -1;
      var next = targets[(from + step + targets.length) % targets.length];
      if (next) next.focus();
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === '/' && !event.metaKey && !event.ctrlKey && !event.altKey) {
        if (document.querySelector('dialog[open]')) return;
        var target = event.target;
        if (target && target.closest && target.closest('input, textarea, select, [contenteditable]')) return;
        event.preventDefault();
        if (input) input.focus();
      }
      if (event.key === 'Escape' && searchOpen) {
        setOpen(false);
        if (input) input.blur();
      }
    });

    var closeFromOutside = function (event) {
      if (searchOpen && !searchRoot.contains(event.target)) setOpen(false);
    };
    document.addEventListener('pointerdown', closeFromOutside);
    document.addEventListener('focusin', closeFromOutside);
  }

  /* ---------------- مگامنوی دسکتاپ ---------------- */

  if (megaNav && megaContainer) {
    megaTriggers.forEach(function (btn) {
      var id = btn.getAttribute('data-mega-trigger');
      btn.addEventListener('pointerenter', function (event) {
        megaCancel();
        if (event.pointerType !== 'mouse' || id === mega.trigger) return;
        if (document.activeElement && document.activeElement.closest('.header-search')) return;
        var delay = mega.trigger ? 115 : 165;
        mega.pending = window.setTimeout(function () {
          megaReveal(id, btn, false);
        }, delay);
      });
      btn.addEventListener('pointerleave', megaCancel);
      btn.addEventListener('click', function () {
        if (mega.locked && mega.trigger === id) {
          megaClose();
          return;
        }
        megaReveal(id, btn, true);
      });
      btn.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          megaReveal(id, btn, true);
          window.requestAnimationFrame(function () {
            var chosen = megaNav.querySelector('.mega-rail .chosen');
            if (chosen) chosen.focus();
          });
        }
      });
    });

    megaNav.addEventListener('pointerenter', megaCancel);
    megaNav.addEventListener('pointerleave', function (event) {
      megaCancel();
      if (event.pointerType === 'mouse' && !mega.locked) {
        mega.pending = window.setTimeout(megaClose, 220);
      }
    });

    megaNav.querySelectorAll('[data-mega-hover]').forEach(function (link) {
      link.addEventListener('pointerenter', function () {
        if (!mega.locked) megaClose();
      });
    });

    megaNav.addEventListener('click', function (event) {
      if (event.target.closest('a')) megaClose();
    });

    railButtons.forEach(function (btn) {
      var id = btn.getAttribute('data-mega-section');
      btn.addEventListener('pointerenter', function (event) {
        megaCancel();
        if (event.pointerType === 'mouse') {
          mega.pending = window.setTimeout(function () {
            megaActivate(id);
          }, 140);
        }
      });
      btn.addEventListener('pointerleave', megaCancel);
      btn.addEventListener('click', function () {
        megaCancel();
        mega.locked = true;
        megaActivate(id);
      });
      btn.addEventListener('keydown', function (event) {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        var sibling = event.key === 'ArrowDown' ? btn.nextElementSibling : btn.previousElementSibling;
        if (sibling && sibling.tagName === 'BUTTON') {
          event.preventDefault();
          sibling.focus();
          sibling.click();
        }
      });
    });

    megaNav.querySelectorAll('[data-mega-close]').forEach(function (btn) {
      btn.addEventListener('click', megaClose);
    });

    if (megaShade) megaShade.addEventListener('click', megaClose);

    megaContainer.addEventListener('keydown', function (event) {
      var target = event.target;
      if (!target.closest) return;
      if (event.key === 'ArrowLeft' && target.closest('.mega-rail')) {
        event.preventDefault();
        var headingLink = megaContainer.querySelector('.mega-heading a');
        if (headingLink) headingLink.focus();
      } else if (event.key === 'ArrowRight' && target.closest('.mega-content')) {
        event.preventDefault();
        var chosen = megaContainer.querySelector('.mega-rail .chosen');
        if (chosen) chosen.focus();
      }
    });

    var closeWhenOutside = function (event) {
      if (mega.trigger && !megaNav.contains(event.target)) megaClose();
    };
    document.addEventListener('pointerdown', closeWhenOutside);
    document.addEventListener('focusin', closeWhenOutside);

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && mega.trigger) {
        megaClose();
        if (mega.lastButton) mega.lastButton.focus();
      }
    });

    window.addEventListener('resize', function () {
      if (window.innerWidth < 960) {
        megaClose();
      } else {
        var drawer = document.getElementById('jaam-drawer');
        if (drawer && drawer.open && window.JaamUI) window.JaamUI.close(drawer);
      }
    });

    window.addEventListener(
      'scroll',
      function () {
        if (!mega.trigger) return;
        if (megaNav.getBoundingClientRect().bottom < 16 && !megaNav.querySelector('.mega-menu:focus-within')) {
          megaClose();
        }
      },
      { passive: true }
    );
  }

  /* ---------------- آکاردئون دراور موبایل ---------------- */

  document.querySelectorAll('[data-drawer-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var group = btn.closest('.drawer-group');
      if (!group) return;
      var child = group.querySelector('.drawer-child');
      if (!child) return;
      var willOpen = child.hidden;
      document.querySelectorAll('[data-drawer-toggle]').forEach(function (other) {
        other.setAttribute('aria-expanded', 'false');
        var otherGroup = other.closest('.drawer-group');
        var otherChild = otherGroup ? otherGroup.querySelector('.drawer-child') : null;
        if (otherChild) otherChild.hidden = true;
      });
      if (willOpen) {
        child.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  });
})();
