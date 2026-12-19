/* Orders client (phase 6 doc 03; fix round 1 items 2/5):
 * cart mutations, mode-1 checkout, tracing, wishlist — ALL
 * through the one Store (window.jaamStore): its REST client
 * owns nonce recovery, idempotency and badge sync, so this
 * file has no fetch, no page nonce and no hard-coded REST
 * path. Server is truth for cart/totals; nothing is computed
 * or priced in the client. Pending locks the controls;
 * errors keep the previous state and show the Persian
 * reason with aria wiring + focus. */
(function () {
  'use strict';
  var store = window.jaamStore;
  var esc = function (v) {
    return String(v ?? '').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;',
        '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  var field = function (form, name) {
    return form.elements.namedItem(name);
  };
  // Radio groups come back as RadioNodeList (no
  // setAttribute/focus contract): normalize to the checked
  // or first radio so error wiring never crashes (item 3).
  var fieldEl = function (form, name) {
    var el = field(form, name);
    if (el && typeof el.setAttribute !== 'function') {
      el = form.querySelector(
        'input[name="' + name + '"]:checked')
        || form.querySelector('input[name="' + name + '"]')
        || document.getElementById('jaam-shipping-methods');
    }
    return el;
  };
  var fa = function (n) {
    return String(n).replace(/\d/g, function (d) {
      return '۰۱۲۳۴۵۶۷۸۹'[d];
    });
  };
  var money = function (toman) {
    return fa(Number(toman || 0).toLocaleString('en-US')
      .replace(/,/g, '٬')) + ' تومان';
  };
  var uuid = function () {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,
      function (c) {
        var r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
      });
  };
  var errorText = function (err) {
    if (!navigator.onLine) {
      return 'اتصال اینترنت قطع است؛ تغییری اعمال نشد.';
    }
    return (err && err.messageFa) ||
      'درخواست انجام نشد؛ دوباره تلاش کنید.';
  };
  if (!store) return; // main.js owns the Store; nothing to wire.
  // Pending pattern (fix round 2 item 5): aria-disabled +
  // handler guard, never disabled — disabling the focused
  // button drops focus to body and kills focus recovery.
  var setBusy = function (el, on) {
    if (!el) return;
    if (on) el.setAttribute('aria-disabled', 'true');
    else el.removeAttribute('aria-disabled');
  };
  var isBusy = function (el) {
    return el && el.getAttribute('aria-disabled') === 'true';
  };

  /* ---------- Cart (T18) ---------- */
  var cartRoot = document.getElementById('jaam-cart');
  if (cartRoot) {
    var pending = false;
    var setPending = function (value) {
      pending = value;
      cartRoot.querySelectorAll('[data-cart-item] button')
        .forEach(function (b) { setBusy(b, value); });
      if (!value) refreshQtyButtons();
    };
    var refreshQtyButtons = function () {
      cartRoot.querySelectorAll('[data-cart-item]').forEach(
        function (row) {
          var qty = parseQty(row);
          var dec = row.querySelector('[data-cart-dec]');
          var inc = row.querySelector('[data-cart-inc]');
          setBusy(dec, qty <= 1);
          setBusy(inc, qty >= 20);
        });
    };
    var parseQty = function (row) {
      return parseInt(row.querySelector('[data-cart-qty]')
        .textContent.replace(/[۰-۹]/g, function (d) {
          return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
        }), 10) || 1;
    };
    var applyCart = function (cart) {
      if (!cart) return;
      var byKey = {};
      (cart.items || []).forEach(function (item) {
        byKey[item.key] = item;
      });
      var focusedRow = document.activeElement
        && document.activeElement.closest
        ? document.activeElement.closest('[data-cart-item]') : null;
      var removedFocused = false;
      cartRoot.querySelectorAll('[data-cart-item]').forEach(
        function (row) {
          var item = byKey[row.getAttribute('data-cart-item')];
          if (!item) {
            if (row === focusedRow) removedFocused = true;
            row.remove();
            return;
          }
          row.querySelector('[data-cart-qty]').textContent =
            fa(item.quantity);
          var line = row.querySelector('[data-cart-line]');
          if (line && item.line_total_toman !== null) {
            line.textContent = money(item.line_total_toman);
          }
        });
      var subtotal = cartRoot.querySelector('[data-cart-subtotal]');
      var total = cartRoot.querySelector('[data-cart-total]');
      if (subtotal) subtotal.textContent = money(cart.subtotal_toman);
      if (total) total.textContent = money(cart.total_toman);
      var discount = cartRoot.querySelector('[data-cart-discount]');
      if (cart.discount_toman > 0) {
        if (!discount && total) {
          var wrap = document.createElement('div');
          wrap.className = 'cost-line';
          wrap.innerHTML = '<span>تخفیف کوپن</span>'
            + '<b data-cart-discount></b>';
          total.closest('.cost-line').before(wrap);
          discount = wrap.querySelector('[data-cart-discount]');
        }
        if (discount) {
          discount.textContent = money(cart.discount_toman);
          discount.closest('.cost-line').hidden = false;
        }
      } else if (discount) {
        discount.closest('.cost-line').hidden = true;
      }
      refreshQtyButtons();
      if (!cart.items || cart.items.length === 0) {
        var itemsBox = cartRoot.querySelector('.cart-items');
        if (itemsBox && !itemsBox.querySelector('[data-cart-empty]')) {
          itemsBox.innerHTML = '<p data-cart-empty tabindex="-1">'
            + 'سبد خرید شما خالی است.</p>';
        }
        var checkoutLink = cartRoot.querySelector(
          '.summary-box a.button');
        if (checkoutLink) {
          checkoutLink.setAttribute('aria-disabled', 'true');
          checkoutLink.removeAttribute('href');
        }
        var emptyEl = cartRoot.querySelector('[data-cart-empty]');
        if (emptyEl) emptyEl.focus();
      } else if (removedFocused) {
        var next = cartRoot.querySelector(
          '[data-cart-item] [data-cart-remove]')
          || cartRoot.querySelector('.summary-box a.button');
        if (next) next.focus();
      }
    };
    var mutate = function (row, quantity) {
      if (pending) return Promise.resolve();
      setPending(true);
      var errorEl = row.querySelector('[data-cart-error]');
      if (errorEl) errorEl.textContent = '';
      return store.updateCartItem(
        row.getAttribute('data-cart-item'), quantity)
        .then(applyCart)
        .catch(function (err) {
          if (errorEl) errorEl.textContent = errorText(err);
        })
        .finally(function () { setPending(false); });
    };
    cartRoot.querySelectorAll('[data-cart-item]').forEach(function (row) {
      var inc = row.querySelector('[data-cart-inc]');
      var dec = row.querySelector('[data-cart-dec]');
      var remove = row.querySelector('[data-cart-remove]');
      var wish = row.querySelector('[data-cart-wishlist]');
      if (inc) inc.addEventListener('click', function () {
        if (parseQty(row) < 20) mutate(row, parseQty(row) + 1);
      });
      if (dec) dec.addEventListener('click', function () {
        if (parseQty(row) > 1) mutate(row, parseQty(row) - 1);
      });
      if (remove) remove.addEventListener('click', function () {
        mutate(row, 0);
      });
      if (wish) wish.addEventListener('click', function () {
        if (pending) return;
        var productId = parseInt(
          wish.getAttribute('data-product-id'), 10);
        setPending(true);
        var errorEl = row.querySelector('[data-cart-error]');
        // Fresh re-read, never the joined initial load
        // (item 6): a stale wishlist would invert the
        // toggle and drop the product from both places.
        (store.refreshState ? store.refreshState() : store.load())
          .then(function (state) {
            var ids = (state && state.wishlist
              && state.wishlist.ids) || [];
            if (ids.indexOf(productId) !== -1) return null;
            return store.toggleWishlist(productId);
          })
          .then(function () {
            setPending(false);
            return mutate(row, 0);
          })
          .catch(function (err) {
            setPending(false);
            if (errorEl) errorEl.textContent = errorText(err);
          });
      });
    });
    refreshQtyButtons();
  }

  /* ---------- Mode-1 checkout (T22) ---------- */
  var form = document.getElementById('jaam-order-form');
  if (form) {
    var submit = document.getElementById('jaam-order-submit');
    var shippingBox = document.getElementById('jaam-shipping-methods');
    var idempotencyKey = uuid();
    var submitAttempted = false;
    // Field-error wiring (the contract markup carries only
    // data-error spans): ids + aria-describedby up front,
    // aria-invalid + focus on the first error at submit.
    form.querySelectorAll('[data-error]').forEach(function (el) {
      var name = el.getAttribute('data-error');
      if (name === 'form') return;
      el.id = 'jaam-error-' + name;
      var input = fieldEl(form, name);
      if (input && input.setAttribute) {
        if (!input.id) input.id = 'jaam-field-' + name;
        input.setAttribute('aria-describedby', el.id);
      }
    });
    // shipping_method field error needs a home (item 3):
    // create the span if the contract markup lacks one.
    if (shippingBox
        && !form.querySelector('[data-error="shipping_method"]')) {
      var shipError = document.createElement('span');
      shipError.className = 'form-error';
      shipError.setAttribute('data-error', 'shipping_method');
      shipError.id = 'jaam-error-shipping_method';
      shippingBox.appendChild(shipError);
    }
    var shippingState = shippingBox
      ? shippingBox.querySelector('[data-shipping-state]') : null;
    if (shippingState) {
      shippingState.setAttribute('aria-live', 'polite');
    }
    var quoteSeq = 0;
    var quoteController = null;
    var quotePending = false;
    var submitting = false;
    var quotedKey = null;
    var quoteKey = function () {
      return [field(form, 'province').value,
        field(form, 'city').value.trim(),
        field(form, 'postcode').value.trim()].join('|');
    };
    var syncSubmit = function () {
      setBusy(submit, quotePending || submitting);
    };
    var quote = function () {
      var province = field(form, 'province').value;
      var city = field(form, 'city').value.trim();
      var mySeq = ++quoteSeq;
      if (quoteController) quoteController.abort();
      quoteController = window.AbortController
        ? new AbortController() : null;
      // Stale rates are invalidated immediately: old radios
      // leave the DOM and submit waits for the fresh quote.
      shippingBox.querySelectorAll('label').forEach(function (l) {
        l.remove();
      });
      if (!province || !city) {
        // Every exit restores submit (item 2): clearing
        // the city mid-quote must not dead-end checkout.
        quotePending = false;
        quotedKey = quoteKey();
        syncSubmit();
        if (shippingState) {
          shippingState.textContent =
            'پس از انتخاب استان و شهر، هزینه ارسال محاسبه می‌شود.';
        }
        return;
      }
      quotePending = true;
      syncSubmit();
      if (shippingState) {
        shippingState.textContent = 'در حال محاسبه هزینه ارسال…';
      }
      store.api('/shipping/quote', {
        method: 'POST',
        signal: quoteController ? quoteController.signal : undefined,
        body: {
          province: province, city: city,
          postcode: field(form, 'postcode').value.trim()
        }
      }).then(function (data) {
        if (mySeq !== quoteSeq) return; // stale quote never wins
        quotePending = false;
        quotedKey = quoteKey();
        syncSubmit();
        if (!data.methods || data.methods.length === 0) {
          if (shippingState) {
            shippingState.textContent =
              'هزینه ارسال پس از تماس مشخص می‌شود.';
          }
          return;
        }
        if (shippingState) shippingState.textContent = '';
        data.methods.forEach(function (method, index) {
          var label = document.createElement('label');
          var input = document.createElement('input');
          input.type = 'radio';
          input.name = 'shipping_method';
          input.value = method.id;
          input.checked = data.selected_method_id === method.id ||
            index === 0;
          input.setAttribute('aria-describedby',
            'jaam-error-shipping_method');
          label.appendChild(input);
          label.appendChild(document.createTextNode(
            ' ' + method.label + ' — ' +
            (method.cost_toman === null
              ? 'پس از تماس' : money(method.cost_toman))));
          shippingBox.appendChild(label);
        });
      }).catch(function (err) {
        if (mySeq !== quoteSeq || (err && err.name === 'AbortError')) {
          return;
        }
        quotePending = false;
        quotedKey = quoteKey();
        syncSubmit();
        if (shippingState) shippingState.textContent = errorText(err);
      });
    };
    var quoteTimer = null;
    ['province', 'city', 'postcode'].forEach(function (name) {
      field(form, name).addEventListener('change', quote);
      // Typing (no blur yet) also invalidates stale rates
      // (item 2): Enter in the city field must not submit
      // with the previous city's radios.
      field(form, name).addEventListener('input', function () {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(quote, 400);
      });
    });
    form.addEventListener('input', function (event) {
      // A changed body is a new intent: fresh idempotency key
      // (also for edits made while a submit is in flight).
      if (submitAttempted) idempotencyKey = uuid();
      var input = event.target;
      if (input && input.name) {
        input.removeAttribute('aria-invalid');
        var el = form.querySelector(
          '[data-error="' + input.name + '"]');
        if (el) el.textContent = '';
      }
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submitting || quotePending) return;
      if (quotedKey !== null && quotedKey !== quoteKey()) {
        quote(); // stale rates: re-quote, never submit on them
        return;
      }
      submitAttempted = true;
      submitting = true;
      syncSubmit();
      form.querySelectorAll('[data-error]').forEach(function (el) {
        el.textContent = '';
      });
      form.querySelectorAll('[aria-invalid]').forEach(function (el) {
        el.removeAttribute('aria-invalid');
      });
      var chosen = form.querySelector(
        'input[name="shipping_method"]:checked');
      var body = {
        name: field(form, 'name').value.trim(),
        mobile: field(form, 'mobile').value.trim(),
        province: field(form, 'province').value,
        city: field(form, 'city').value.trim(),
        postcode: field(form, 'postcode').value.trim(),
        address: field(form, 'address').value.trim(),
        note: field(form, 'note').value.trim(),
        email: field(form, 'email').value.trim(),
        coupon: field(form, 'coupon').value.trim(),
        shipping_method: chosen ? chosen.value : '',
        terms_accepted: field(form, 'terms_accepted')
          ? field(form, 'terms_accepted').checked : true,
        honeypot: field(form, 'honeypot').value,
        form_token: field(form, 'form_token').value
      };
      store.api('/orders', {
        method: 'POST', body: body, key: idempotencyKey
      }).then(function (data) {
        submitting = false;
        syncSubmit();
        var box = document.getElementById('jaam-order-success');
        form.hidden = true;
        box.hidden = false;
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        box.setAttribute('tabindex', '-1');
        if (!data.code) {
          box.innerHTML = '<div class="success-box"><h2>' +
            esc(data.message_fa || 'سفارش قبلاً ثبت شده است.') +
            '</h2><p>چهار رقم آخر کد پیگیری: ' +
            fa(data.code_last4 || '') + '</p></div>';
          box.focus();
          return;
        }
        box.innerHTML = '<div class="success-box">' +
          '<h2>درخواست سفارش ثبت شد</h2>' +
          '<p>فروشگاه برای تأیید و پرداخت با شما تماس می‌گیرد. ' +
          'کد پیگیری فقط همین یک بار نمایش داده می‌شود؛ آن را نگه دارید.</p>' +
          '<div class="code-box"><strong dir="ltr">' + esc(data.code) +
          '</strong><button type="button" data-copy-code>کپی کد</button></div>' +
          '<p>جمع سفارش: ' + money(data.totals.total_toman) + '</p>' +
          (data.totals.shipping_unknown
            ? '<p>هزینه ارسال پس از تماس مشخص می‌شود.</p>' : '') +
          '</div>';
        var copy = box.querySelector('[data-copy-code]');
        if (copy) {
          copy.addEventListener('click', function () {
            var done = function () { copy.textContent = 'کپی شد'; };
            var fallback = function () {
              var codeEl = box.querySelector('.code-box strong');
              if (codeEl && window.getSelection) {
                var range = document.createRange();
                range.selectNodeContents(codeEl);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
              }
              copy.textContent = 'کد انتخاب شد؛ دستی کپی کنید';
            };
            if (navigator.clipboard
              && navigator.clipboard.writeText) {
              navigator.clipboard.writeText(data.code)
                .then(done).catch(fallback);
            } else {
              fallback();
            }
          });
        }
        box.focus();
        box.scrollIntoView({ behavior: 'smooth' });
      }).catch(function (err) {
        submitting = false;
        syncSubmit();
        var firstInvalid = null;
        if (err && err.fields) {
          Object.keys(err.fields).forEach(function (name) {
            var el = form.querySelector(
              '[data-error="' + name + '"]');
            if (el) el.textContent = err.fields[name];
            var input = fieldEl(form, name);
            if (input && input.setAttribute) {
              input.setAttribute('aria-invalid', 'true');
              if (name === 'shipping_method') {
                form.querySelectorAll(
                  'input[name="shipping_method"]').forEach(
                  function (radio) {
                    radio.setAttribute('aria-invalid', 'true');
                  });
              }
            }
          });
          // First invalid in DOM order, not server key order.
          firstInvalid = form.querySelector('[aria-invalid="true"]')
            || shippingBox;
        }
        var formError = form.querySelector('[data-error="form"]');
        if (formError) formError.textContent = errorText(err);
        if (firstInvalid && firstInvalid.focus) {
          if (firstInvalid === shippingBox) {
            shippingBox.setAttribute('tabindex', '-1');
          }
          firstInvalid.focus();
        } else if (formError) {
          // No field error: focus lands on the message,
          // never silently back on body (item 5).
          formError.setAttribute('tabindex', '-1');
          formError.focus();
        }
      });
    });
  }

  /* ---------- Tracing (T25) ---------- */
  var traceForm = document.getElementById('jaam-trace-form');
  if (traceForm) {
    var traceSeq = 0;
    var tracePending = false;
    traceForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (tracePending) return;
      var mySeq = ++traceSeq;
      tracePending = true;
      var submitBtn = traceForm.querySelector('[type="submit"]');
      setBusy(submitBtn, true);
      var errorEl = traceForm.querySelector('[data-trace-error]');
      var result = document.querySelector('[data-trace-result]');
      errorEl.textContent = '';
      result.hidden = true;
      result.setAttribute('aria-live', 'polite');
      result.setAttribute('tabindex', '-1');
      store.api('/orders/trace', {
        method: 'POST',
        // Trace carries the Store nonce; nonce_expired
        // recovers once like every other endpoint.
        body: {
          code: field(traceForm, 'code').value.trim(),
          mobile: field(traceForm, 'mobile').value.trim()
        }
      }).then(function (data) {
        if (mySeq !== traceSeq) return;
        var items = (data.items || []).map(function (item) {
          return '<li>' + esc(item.title) + ' × ' + fa(item.quantity) +
            ' — ' + money(item.line_total_toman) + '</li>';
        }).join('');
        result.innerHTML = '<strong>' + esc(data.status_label)
          + '</strong>' +
          '<p>تاریخ ثبت: ' + fa(data.created_at_jalali || '') + '</p>' +
          '<ul>' + items + '</ul>' +
          '<p>مبلغ سفارش: ' + money(data.totals.total_toman) + '</p>' +
          (data.totals.shipping_unknown
            ? '<p>هزینه ارسال پس از تماس مشخص می‌شود.</p>' : '');
        result.hidden = false;
        result.focus();
      }).catch(function (err) {
        if (mySeq !== traceSeq) return;
        errorEl.textContent = errorText(err);
        errorEl.setAttribute('tabindex', '-1');
        errorEl.focus();
      }).finally(function () {
        if (mySeq === traceSeq) {
          tracePending = false;
          setBusy(submitBtn, false);
        }
      });
    });
  }

  /* ---------- Wishlist (T19) ---------- */
  var wishlist = document.getElementById('jaam-wishlist');
  if (wishlist) {
    var grid = wishlist.querySelector('[data-wishlist-grid]');
    var empty = wishlist.querySelector('[data-wishlist-empty]');
    var counter = document.querySelector('[data-wishlist-count]');
    var wError = wishlist.querySelector('[data-wishlist-error]');
    var cardsCache = {};
    var busy = new Set(); // per-product pending: no double toggle
    if (counter) counter.textContent = '…'; // never a lying 0
    grid.setAttribute('aria-busy', 'true');

    var rail = wishlist.querySelector('[data-wishlist-suggestions]');
    var railGrid = wishlist.querySelector('[data-wishlist-suggestion-grid]');
    var railLoaded = false;
    var loadRail = function () {
      if (!rail || railLoaded) return;
      railLoaded = true;
      store.api('/catalog?context=catalog&per_page=24&in_stock=1',
        { method: 'GET' })
        .then(function (data) {
          var current = (store.getState
            ? store.getState().wishlist.ids : []) || [];
          var items = (data.items || []).filter(function (item) {
            return current.indexOf(item.id) === -1;
          }).slice(0, 8);
          if (!items.length) { rail.hidden = true; return; }
          (railGrid || rail).innerHTML = items.map(function (item) {
            var price = item.price && !item.price.is_inquiry
              ? money(item.price.price_toman) : 'استعلام قیمت';
            return '<article class="wishlist-card">'
              + '<div class="cart-description">'
              + '<a href="' + esc(item.url) + '">'
              + esc(item.title) + '</a><p>' + price + '</p>'
              + '<div class="cart-actions">'
              + '<button type="button" data-wish-suggest="'
              + item.id + '" aria-pressed="false">'
              + 'افزودن به علاقه‌مندی‌ها</button>'
              + '</div></div></article>';
          }).join('');
          rail.hidden = false;
        })
        .catch(function () { rail.hidden = true; railLoaded = false; });
    };
    var render = function (ids) {
      counter.textContent = fa(ids.length);
      empty.hidden = ids.length !== 0;
      if (rail) {
        rail.hidden = ids.length !== 0;
        if (ids.length === 0) loadRail();
      }
      var focusId = document.activeElement
        && document.activeElement.dataset
        ? document.activeElement.dataset.wishRemove : null;
      grid.innerHTML = '';
      ids.forEach(function (id) {
        var card = cardsCache[id];
        var article = document.createElement('article');
        article.className = 'wishlist-card';
        if (!card) {
          // Deleted product: still removable, never stuck.
          article.innerHTML = '<div class="cart-description">' +
            '<p>این محصول دیگر در دسترس نیست.</p>' +
            '<div class="cart-actions">' +
            '<button type="button" class="delete-item" ' +
            'data-wish-remove="' + id + '">حذف</button>' +
            '</div></div>';
        } else {
          var price = card.price && !card.price.is_inquiry
            ? money(card.price.price_toman) : 'استعلام قیمت';
          article.innerHTML = '<div class="cart-description">' +
            '<a href="' + esc(card.url) + '">' + esc(card.title) + '</a>' +
            '<p>' + price + '</p>' +
            '<div class="cart-actions">' +
            (card.type !== 'simple' || !card.purchasable || card.price.is_inquiry
              ? '<a class="button" href="' + esc(card.url) +
                '">مشاهده محصول</a>'
              : '<button type="button" data-wish-add="' + id +
                '">افزودن به سبد</button>') +
            '<button type="button" class="delete-item" ' +
            'data-wish-remove="' + id + '">حذف</button>' +
            '</div></div>';
        }
        grid.appendChild(article);
      });
      grid.removeAttribute('aria-busy');
      busy.forEach(function (id) {
        grid.querySelectorAll(
          '[data-wish-remove="' + id + '"],[data-wish-add="'
          + id + '"]').forEach(function (b) { setBusy(b, true); });
      });
      if (focusId) {
        var target = grid.querySelector(
          '[data-wish-remove="' + focusId + '"]')
          || grid.querySelector('[data-wish-remove]')
          || document.querySelector('h1');
        if (target) {
          if (target.tagName === 'H1') {
            target.setAttribute('tabindex', '-1');
          }
          target.focus();
        }
      }
    };

    var fetchCards = function (ids) {
      var missing = ids.filter(function (id) {
        return !(id in cardsCache);
      });
      var chunks = [];
      for (var i = 0; i < missing.length; i += 4) {
        chunks.push(missing.slice(i, i + 4));
      }
      // Parallel 4-id chunks (catalog ids contract), not serial.
      return Promise.all(chunks.map(function (chunk) {
        return store.api('/catalog?context=catalog&ids='
          + encodeURIComponent(chunk.join(',')), { method: 'GET' })
          .then(function (data) {
            (data.items || []).forEach(function (card) {
              cardsCache[card.id] = card;
            });
          });
      }));
    };

    var load = function () {
      wError.textContent = '';
      return store.load()
        .then(function (state) {
          var ids = (state && state.wishlist
            && state.wishlist.ids) || [];
          return fetchCards(ids).then(function () { render(ids); });
        })
        .catch(function (err) {
          grid.removeAttribute('aria-busy');
          wError.innerHTML = esc(errorText(err))
            + ' <button type="button" data-wish-retry>'
            + 'تلاش دوباره</button>';
          var retry = wError.querySelector('[data-wish-retry]');
          if (retry) retry.addEventListener('click', load);
        });
    };

    grid.addEventListener('click', function (event) {
      var removeBtn = event.target.closest
        ? event.target.closest('[data-wish-remove]') : null;
      var addBtn = event.target.closest
        ? event.target.closest('[data-wish-add]') : null;
      if (removeBtn) {
        var removeId = parseInt(
          removeBtn.getAttribute('data-wish-remove'), 10);
        if (busy.has(removeId)) return;
        busy.add(removeId);
        setBusy(removeBtn, true);
        store.toggleWishlist(removeId)
          .then(function (result) { render(result.ids); })
          .catch(function (err) {
            wError.textContent = errorText(err);
            // Re-render from Store truth (item 6): a
            // concurrent delete that succeeded already
            // re-rendered without this product; the failed
            // one's rollback must reappear in grid+counter.
            var ids = store.getState
              ? store.getState().wishlist.ids : null;
            if (ids) render(ids);
            else setBusy(removeBtn, false);
          })
          .finally(function () { busy.delete(removeId); });
      } else if (addBtn) {
        var addId = parseInt(
          addBtn.getAttribute('data-wish-add'), 10);
        if (busy.has(addId)) return;
        busy.add(addId);
        setBusy(addBtn, true);
        store.addToCart({ productId: addId, quantity: 1 })
          .then(function () {
            addBtn.textContent = 'به سبد اضافه شد';
          })
          .catch(function (err) {
            wError.textContent = errorText(err);
            setBusy(addBtn, false);
          })
          .finally(function () { busy.delete(addId); });
      }
    });
    if (rail) {
      rail.addEventListener('click', function (event) {
        var btn = event.target.closest
          ? event.target.closest('[data-wish-suggest]') : null;
        if (!btn || isBusy(btn)) return;
        var id = parseInt(btn.getAttribute('data-wish-suggest'), 10);
        setBusy(btn, true);
        store.toggleWishlist(id)
          .then(function (result) {
            btn.setAttribute('aria-pressed', 'true');
            btn.textContent = 'به علاقه‌مندی‌ها اضافه شد';
            fetchCards(result.ids).then(function () {
              render(result.ids);
              var next = grid.querySelector('[data-wish-remove]');
              if (next) next.focus();
            });
          })
          .catch(function (err) {
            wError.textContent = errorText(err);
            setBusy(btn, false);
          });
      });
    }
    load();
  }
})();
