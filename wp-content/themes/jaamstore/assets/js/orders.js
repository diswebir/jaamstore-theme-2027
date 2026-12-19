/* Orders client (phase 6 doc 03): cart mutations, mode-1
 * checkout, tracing, wishlist. Server is truth for cart/totals;
 * nothing is computed or priced in the client. Pending locks
 * the item controls; errors keep the previous state and show
 * the Persian reason. */
(function () {
  'use strict';
  // REST base is server-rendered (rest_url), never assumed:
  // data-rest-base on the page root, else the header search
  // form's catalog URL, else the pretty-permalink default.
  var REST = (document.querySelector('[data-rest-base]')
    || {}).dataset?.restBase
    || (document.querySelector('[data-jaam-search]')
      ?.dataset.restUrl || '').replace(/\/catalog\/?$/, '')
    || '/wp-json/jaamstore/v1';
  var esc = function (v) {
    return String(v ?? '').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;',
        '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  var field = function (form, name) {
    return form.elements.namedItem(name);
  };
  var syncStore = function () {
    window.jaamStore?.load?.().catch(function () {});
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
  var request = function (path, options) {
    options = options || {};
    var headers = { 'Content-Type': 'application/json' };
    if (options.nonce) headers['X-WP-Nonce'] = options.nonce;
    if (options.idempotency) {
      headers['Idempotency-Key'] = options.idempotency;
    }
    return fetch(REST + path, {
      method: options.method || 'POST',
      headers: headers,
      credentials: 'same-origin',
      body: options.body ? JSON.stringify(options.body) : undefined
    }).then(function (res) {
      return res.json().catch(function () { return {}; })
        .then(function (json) {
          if (!res.ok) {
            var err = (json && json.error) || {};
            err.status = res.status;
            throw err;
          }
          return json.data;
        });
    });
  };
  var errorText = function (err) {
    if (!navigator.onLine) {
      return 'اتصال اینترنت قطع است؛ تغییری اعمال نشد.';
    }
    return (err && err.message_fa) ||
      'درخواست انجام نشد؛ دوباره تلاش کنید.';
  };

  /* ---------- Cart (T18) ---------- */
  var cartRoot = document.getElementById('jaam-cart');
  if (cartRoot) {
    var cartNonce = cartRoot.getAttribute('data-nonce');
    var pending = false;
    var applyCart = function (cart) {
      if (!cart) return;
      var byKey = {};
      (cart.items || []).forEach(function (item) {
        byKey[item.key] = item;
      });
      cartRoot.querySelectorAll('[data-cart-item]').forEach(
        function (row) {
          var item = byKey[row.getAttribute('data-cart-item')];
          if (!item) { row.remove(); return; }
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
      if (!cart.items || cart.items.length === 0) {
        window.location.reload();
      }
    };
    var mutate = function (row, body, after) {
      if (pending) return;
      pending = true;
      var controls = row.querySelectorAll('button');
      controls.forEach(function (b) { b.disabled = true; });
      var errorEl = row.querySelector('[data-cart-error]');
      if (errorEl) errorEl.textContent = '';
      request('/cart/update', {
        nonce: cartNonce, body: body
      }).then(function (cart) {
        applyCart(cart);
        if (after) after();
      }).catch(function (err) {
        if (errorEl) errorEl.textContent = errorText(err);
      }).finally(function () {
        pending = false;
        controls.forEach(function (b) { b.disabled = false; });
      });
    };
    cartRoot.querySelectorAll('[data-cart-item]').forEach(function (row) {
      var key = row.getAttribute('data-cart-item');
      var qty = function () {
        return parseInt(row.querySelector('[data-cart-qty]')
          .textContent.replace(/[۰-۹]/g, function (d) {
            return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
          }), 10) || 1;
      };
      var inc = row.querySelector('[data-cart-inc]');
      var dec = row.querySelector('[data-cart-dec]');
      var remove = row.querySelector('[data-cart-remove]');
      var wish = row.querySelector('[data-cart-wishlist]');
      if (inc) inc.addEventListener('click', function () {
        mutate(row, { cart_item_key: key, quantity: qty() + 1 });
      });
      if (dec) dec.addEventListener('click', function () {
        mutate(row, { cart_item_key: key, quantity: qty() - 1 });
      });
      if (remove) remove.addEventListener('click', function () {
        mutate(row, { cart_item_key: key, quantity: 0 });
      });
      if (wish) wish.addEventListener('click', function () {
        var productId = parseInt(
          wish.getAttribute('data-product-id'), 10);
        request('/state', { method: 'GET', nonce: cartNonce })
          .then(function (state) {
            if ((state.wishlist_ids || []).indexOf(productId) !== -1) {
              return null; // already wished: move = just leave cart
            }
            return request('/state/wishlist/toggle', {
              nonce: cartNonce, body: { product_id: productId }
            });
          }).then(function () {
          mutate(row, { cart_item_key: key, quantity: 0 });
        }).catch(function (err) {
          var errorEl = row.querySelector('[data-cart-error]');
          if (errorEl) errorEl.textContent = errorText(err);
        });
      });
    });
  }

  /* ---------- Mode-1 checkout (T22) ---------- */
  var form = document.getElementById('jaam-order-form');
  if (form) {
    var nonce = form.getAttribute('data-nonce');
    var submit = document.getElementById('jaam-order-submit');
    var shippingBox = document.getElementById('jaam-shipping-methods');
    var idempotencyKey = uuid();
    var quote = function () {
      var province = field(form, 'province').value;
      var city = field(form, 'city').value.trim();
      if (!province || !city) return;
      var state = shippingBox.querySelector('[data-shipping-state]');
      if (state) state.textContent = 'در حال محاسبه هزینه ارسال…';
      request('/shipping/quote', {
        nonce: nonce,
        body: {
          province: province, city: city,
          postcode: field(form, 'postcode').value.trim()
        }
      }).then(function (data) {
        shippingBox.querySelectorAll('label').forEach(function (l) {
          l.remove();
        });
        if (!data.methods || data.methods.length === 0) {
          if (state) {
            state.textContent =
              'هزینه ارسال پس از تماس مشخص می‌شود.';
          }
          return;
        }
        if (state) state.textContent = '';
        data.methods.forEach(function (method, index) {
          var label = document.createElement('label');
          var input = document.createElement('input');
          input.type = 'radio';
          input.name = 'shipping_method';
          input.value = method.id;
          input.checked = data.selected_method_id === method.id ||
            index === 0;
          label.appendChild(input);
          label.appendChild(document.createTextNode(
            ' ' + method.label + ' — ' +
            (method.cost_toman === null
              ? 'پس از تماس' : money(method.cost_toman))));
          shippingBox.appendChild(label);
        });
      }).catch(function (err) {
        if (state) state.textContent = errorText(err);
      });
    };
    ['province', 'city', 'postcode'].forEach(function (name) {
      field(form, name).addEventListener('change', quote);
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      form.querySelectorAll('[data-error]').forEach(function (el) {
        el.textContent = '';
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
      request('/orders', {
        nonce: nonce, body: body, idempotency: idempotencyKey
      }).then(function (data) {
        var box = document.getElementById('jaam-order-success');
        form.hidden = true;
        box.hidden = false;
        if (!data.code) {
          box.innerHTML = '<div class="success-box"><h2>' +
            (data.message_fa || 'سفارش قبلاً ثبت شده است.') +
            '</h2><p>چهار رقم آخر کد پیگیری: ' +
            fa(data.code_last4 || '') + '</p></div>';
          return;
        }
        box.innerHTML = '<div class="success-box">' +
          '<h2>درخواست سفارش ثبت شد</h2>' +
          '<p>فروشگاه برای تأیید و پرداخت با شما تماس می‌گیرد. ' +
          'کد پیگیری فقط همین یک بار نمایش داده می‌شود؛ آن را نگه دارید.</p>' +
          '<div class="code-box"><strong dir="ltr">' + data.code +
          '</strong><button type="button" data-copy-code>کپی کد</button></div>' +
          '<p>جمع سفارش: ' + money(data.totals.total_toman) + '</p>' +
          (data.totals.shipping_unknown
            ? '<p>هزینه ارسال پس از تماس مشخص می‌شود.</p>' : '') +
          '</div>';
        var copy = box.querySelector('[data-copy-code]');
        if (copy && navigator.clipboard) {
          copy.addEventListener('click', function () {
            navigator.clipboard.writeText(data.code);
            copy.textContent = 'کپی شد';
          });
        }
        box.scrollIntoView({ behavior: 'smooth' });
      }).catch(function (err) {
        submit.disabled = false;
        if (err && err.fields) {
          Object.keys(err.fields).forEach(function (field) {
            var el = form.querySelector(
              '[data-error="' + field + '"]');
            if (el) el.textContent = err.fields[field];
          });
        }
        var formError = form.querySelector('[data-error="form"]');
        if (formError) formError.textContent = errorText(err);
        /* A changed body is a new intent: fresh key on edit. */
        form.addEventListener('input', function once() {
          idempotencyKey = uuid();
          form.removeEventListener('input', once);
        });
      });
    });
  }

  /* ---------- Tracing (T25) ---------- */
  var traceForm = document.getElementById('jaam-trace-form');
  if (traceForm) {
    traceForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var errorEl = traceForm.querySelector('[data-trace-error]');
      var result = document.querySelector('[data-trace-result]');
      errorEl.textContent = '';
      result.hidden = true;
      request('/orders/trace', {
        body: {
          code: field(traceForm, 'code').value.trim(),
          mobile: field(traceForm, 'mobile').value.trim()
        }
      }).then(function (data) {
        var items = (data.items || []).map(function (item) {
          return '<li>' + esc(item.title) + ' × ' + fa(item.quantity) +
            ' — ' + money(item.line_total_toman) + '</li>';
        }).join('');
        result.innerHTML = '<strong>' + data.status_label + '</strong>' +
          '<p>تاریخ ثبت: ' + fa(data.created_at_jalali || '') + '</p>' +
          '<ul>' + items + '</ul>' +
          '<p>مبلغ سفارش: ' + money(data.totals.total_toman) + '</p>' +
          (data.totals.shipping_unknown
            ? '<p>هزینه ارسال پس از تماس مشخص می‌شود.</p>' : '');
        result.hidden = false;
      }).catch(function (err) {
        errorEl.textContent = errorText(err);
      });
    });
  }

  /* ---------- Wishlist (T19) ---------- */
  var wishlist = document.getElementById('jaam-wishlist');
  if (wishlist) {
    var wNonce = wishlist.getAttribute('data-nonce');
    var grid = wishlist.querySelector('[data-wishlist-grid]');
    var empty = wishlist.querySelector('[data-wishlist-empty]');
    var counter = document.querySelector('[data-wishlist-count]');
    var wError = wishlist.querySelector('[data-wishlist-error]');
    var render = function (ids, cards) {
      counter.textContent = fa(ids.length);
      empty.hidden = ids.length !== 0;
      grid.innerHTML = '';
      ids.forEach(function (id) {
        var card = cards[id];
        var article = document.createElement('article');
        article.className = 'cart-item';
        if (!card) {
          article.innerHTML = '<div class="cart-description">' +
            '<p>این محصول دیگر در دسترس نیست.</p></div>';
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
      grid.querySelectorAll('[data-wish-remove]').forEach(
        function (button) {
          button.addEventListener('click', function () {
            request('/state/wishlist/toggle', {
              nonce: wNonce,
              body: { product_id: parseInt(
                button.getAttribute('data-wish-remove'), 10) }
            }).then(function () { syncStore(); load(); })
              .catch(function (err) {
              wError.textContent = errorText(err);
            });
          });
        });
      grid.querySelectorAll('[data-wish-add]').forEach(
        function (button) {
          button.addEventListener('click', function () {
            request('/cart/add', {
              nonce: wNonce, idempotency: uuid(),
              body: {
                product_id: parseInt(
                  button.getAttribute('data-wish-add'), 10),
                quantity: 1
              }
            }).then(function () {
              button.textContent = 'به سبد اضافه شد';
              button.disabled = true;
              syncStore();
            }).catch(function (err) {
              wError.textContent = errorText(err);
            });
          });
        });
    };
    var load = function () {
      request('/state', { method: 'GET', nonce: wNonce })
        .then(function (state) {
          var ids = state.wishlist_ids || [];
          if (ids.length === 0) { render(ids, {}); return; }
          var cards = {};
          var chain = Promise.resolve();
          for (var i = 0; i < ids.length; i += 4) {
            (function (chunk) {
              chain = chain.then(function () {
                return request('/catalog?context=catalog&ids=' +
                  chunk.join(','), { method: 'GET' })
                  .then(function (data) {
                    (data.items || []).forEach(function (card) {
                      cards[card.id] = card;
                    });
                  });
              });
            })(ids.slice(i, i + 4));
          }
          return chain.then(function () { render(ids, cards); });
        }).catch(function (err) {
          wError.textContent = errorText(err);
        });
    };
    load();
  }
})();
