/**
 * jaamstore — صفحات علاقه‌مندی/سبد/ثبت سفارش/پیگیری (فاز ۶).
 *
 * وابسته به `store.js` (`window.JaamStore`)؛ بدون JS این صفحات فقط
 * حالت خالی/پیشنهاد سرور را نشان می‌دهند (پایهٔ GET سرور دست‌نخورده).
 */
(function () {
	'use strict';

	function fa(value) {
		return String(value).replace(/[0-9]/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(d));
		});
	}

	function money(value) {
		return fa(
			String(Math.round(Number(value) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')
		);
	}

	function store() {
		return window.JaamStore;
	}

	function svg(path, size) {
		return (
			'<svg xmlns="http://www.w3.org/2000/svg" width="' +
			(size || 18) +
			'" height="' +
			(size || 18) +
			'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
			path +
			'</svg>'
		);
	}

	var ICONS = {
		heart:
			'<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
		trash:
			'<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
		plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
		minus: '<path d="M5 12h14"/>',
		arrowLeft: '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
		check: '<path d="M20 6 9 17l-5-5"/>',
		clipboard:
			'<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
		compare: '<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>',
	};

	/* ——————————————————— کارت سمت کلاینت ——————————————————— */

	function cardHtml(product) {
		var image = (product.image && product.image.url) || '';
		var price = Number(product.price) || 0;
		var regular = Number(product.regular) || 0;
		var onSale = product.on_sale && regular > price;
		var fav = store().state.favorites.some(function (p) {
			return p.id === product.id;
		});
		var cmp = store().state.compare.some(function (p) {
			return p.id === product.id;
		});

		var html = '<article class="product-card" data-product-host>';
		html += '<div class="card-visual"><a class="product-image" href="' + product.url + '">';
		html += '<img width="300" height="300" src="' + image + '" alt="" loading="lazy">';
		html += '</a></div>';
		html += '<a href="' + product.url + '" class="card-data"><h3>' + (product.short_name || product.name || '') + '</h3>';
		if (product.caption) html += '<p>' + product.caption + '</p>';
		html += '</a>';
		html += '<div class="product-bottom">';
		html +=
			'<button type="button" class="icon-button favorite-action" data-favorite data-product-id="' +
			product.id +
			'" aria-pressed="' +
			(fav ? 'true' : 'false') +
			'" aria-label="علاقه‌مندی">' +
			svg(ICONS.heart, 19) +
			'</button>';
		html +=
			'<button type="button" class="icon-button compare-action" data-compare data-product-id="' +
			product.id +
			'" aria-pressed="' +
			(cmp ? 'true' : 'false') +
			'" aria-label="مقایسه">' +
			svg(ICONS.compare, 19) +
			'</button>';
		if (onSale) html += '<del class="was-price">' + money(regular) + '</del>';
		if (price) html += '<span class="money"><b>' + money(price) + '</b> <small>تومان</small></span>';
		html += '</div>';
		html +=
			'<script type="application/json" class="product-json">' +
			JSON.stringify(product).replace(/</g, '\\u003c') +
			'</script>';
		html += '</article>';
		return html;
	}

	/* ——————————————————— علاقه‌مندی‌ها ——————————————————— */

	function renderWishlist(state) {
		var grid = document.querySelector('[data-wishlist-grid]');
		if (!grid) return;
		var favorites = (state.favorites || []).slice().reverse();
		var count = document.querySelector('[data-wishlist-count]');
		var empty = document.querySelector('[data-wishlist-empty]');
		var suggest = document.querySelector('[data-wishlist-suggest]');

		if (count) count.textContent = fa(favorites.length) + ' محصول';

		if (!favorites.length) {
			grid.hidden = true;
			grid.innerHTML = '';
			if (empty) empty.hidden = false;
			if (suggest) suggest.hidden = false;
			return;
		}

		grid.hidden = false;
		grid.innerHTML = favorites.map(cardHtml).join('');
		if (empty) empty.hidden = true;
		if (suggest) suggest.hidden = true;
	}

	/* ——————————————————— شمارنده‌های حساب کاربری ——————————————————— */

	function renderAccount(state) {
		document.querySelectorAll('[data-account-count]').forEach(function (node) {
			var kind = node.getAttribute('data-account-count');
			if (kind === 'cart') {
				var qty = (state.cart || []).reduce(function (sum, line) {
					return sum + line.quantity;
				}, 0);
				node.textContent = fa(qty) + ' کالا';
			} else if (kind === 'favorites') {
				node.textContent = fa((state.favorites || []).length) + ' محصول';
			} else if (kind === 'compare') {
				node.textContent = fa((state.compare || []).length) + ' محصول';
			}
		});
	}

	/* ——————————————————— سبد خرید ——————————————————— */

	function cartTotal(state) {
		return (state.cart || []).reduce(function (sum, line) {
			return sum + (Number(line.product.price) || 0) * line.quantity;
		}, 0);
	}

	function cartQty(state) {
		return (state.cart || []).reduce(function (sum, line) {
			return sum + line.quantity;
		}, 0);
	}

	function renderSummary(state) {
		var qty = document.querySelector('[data-cart-qty], [data-checkout-qty]');
		var total = document.querySelector('[data-cart-total], [data-checkout-total]');
		var preview = document.querySelector('[data-cart-preview], [data-checkout-preview]');
		if (qty) qty.textContent = fa(cartQty(state)) + ' عدد';
		if (total) total.innerHTML = '<b>' + money(cartTotal(state)) + '</b> <small>تومان</small>';
		if (preview) {
			preview.innerHTML = (state.cart || [])
				.map(function (line) {
					return (
						'<div class="order-preview">' +
						'<img src="' +
						((line.product.image && line.product.image.url) || '') +
						'" alt="" loading="lazy">' +
						'<div><b>' +
						(line.product.short_name || line.product.name || '') +
						'</b><p>' +
						fa(line.quantity) +
						' عدد ـ ' +
						(line.product.caption || '') +
						'</p></div></div>'
					);
				})
				.join('');
		}
	}

	function renderCart(state) {
		var box = document.querySelector('[data-cart-items]');
		if (!box) return;
		var layout = document.querySelector('[data-cart-layout]');
		var empty = document.querySelector('[data-cart-empty]');
		var suggest = document.querySelector('[data-cart-suggest]');
		var steps = document.querySelector('[data-order-steps]');
		var cart = state.cart || [];

		if (steps) steps.hidden = !cart.length;

		if (!cart.length) {
			if (layout) layout.hidden = true;
			if (empty) empty.hidden = false;
			if (suggest) suggest.hidden = false;
			renderSummary(state);
			return;
		}
		if (layout) layout.hidden = false;
		if (empty) empty.hidden = true;
		if (suggest) suggest.hidden = true;

		box.innerHTML = cart
			.map(function (line) {
				var p = line.product;
				var fav = state.favorites.some(function (x) {
					return x.id === p.id;
				});
				return (
					'<article class="cart-item" data-cart-line="' +
					p.id +
					'">' +
					'<a class="cart-thumb" href="' +
					p.url +
					'"><img src="' +
					((p.image && p.image.url) || '') +
					'" alt="" loading="lazy"></a>' +
					'<div class="cart-description"><a href="' +
					p.url +
					'">' +
					(p.short_name || p.name || '') +
					'</a><p>' +
					(p.caption || '') +
					'</p></div>' +
					'<div class="cart-actions">' +
					'<button type="button" class="icon-button favorite-action" data-favorite data-product-id="' +
					p.id +
					'" aria-pressed="' +
					(fav ? 'true' : 'false') +
					'" aria-label="علاقه‌مندی">' +
					svg(ICONS.heart, 19) +
					'</button>' +
					'<button type="button" class="icon-button delete-item" data-cart-remove="' +
					p.id +
					'" title="حذف از سبد" aria-label="حذف از سبد">' +
					svg(ICONS.trash, 19) +
					'</button></div>' +
					'<div class="quantity">' +
					'<button type="button" data-cart-qty="' +
					p.id +
					'" data-delta="1"' +
					(line.quantity >= 20 ? ' disabled' : '') +
					' aria-label="افزایش تعداد">' +
					svg(ICONS.plus, 17) +
					'</button>' +
					'<b>' +
					fa(line.quantity) +
					'</b>' +
					'<button type="button" data-cart-qty="' +
					p.id +
					'" data-delta="-1"' +
					(line.quantity <= 1 ? ' disabled' : '') +
					' aria-label="کاهش تعداد">' +
					svg(ICONS.minus, 17) +
					'</button></div>' +
					'<span class="money"><b>' +
					money((Number(p.price) || 0) * line.quantity) +
					'</b> <small>تومان</small></span>' +
					'</article>'
				);
			})
			.join('');

		renderSummary(state);
	}

	/* ——————————————————— ثبت سفارش ——————————————————— */

	function setStep(index) {
		var steps = document.querySelector('[data-order-steps]');
		if (!steps) return;
		steps.hidden = false;
		steps.setAttribute('data-step', String(index));
		Array.prototype.forEach.call(steps.children, function (li, i) {
			li.classList.toggle('complete', i <= index);
			if (i === index) li.setAttribute('aria-current', 'step');
			else li.removeAttribute('aria-current');
		});
	}

	function renderCheckout(state) {
		var page = document.querySelector('[data-checkout-page]');
		if (!page) return;
		var form = document.querySelector('[data-checkout-form]');
		var empty = document.querySelector('[data-checkout-empty]');
		var success = document.querySelector('[data-checkout-success]');
		if (success && !success.hidden) return; // بعد از موفقیت

		var hasCart = (state.cart || []).length > 0;
		if (form) form.hidden = !hasCart;
		if (empty) empty.hidden = hasCart;
		if (success && !hasCart && success.hidden === false) return;
		renderSummary(state);
		if (hasCart) setStep(1);
	}

	function normalizePhone(value) {
		return String(value)
			.replace(/[۰-۹]/g, function (d) {
				return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
			})
			.replace(/[٠-٩]/g, function (d) {
				return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d));
			})
			.replace(/[\s\-]/g, '');
	}

	function showOrderError(message) {
		var error = document.querySelector('[data-order-error]');
		if (!error) return;
		error.textContent = message;
		error.hidden = false;
	}

	function successBox(code, successText) {
		return (
			'<div class="success-box">' +
			'<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>' +
			'<h1>درخواست شما ثبت شد</h1>' +
			'<p>' +
			(successText || 'کد پیگیری را نگه دارید. این درخواست در انتظار تأیید قیمت و موجودی است و پرداختی انجام نشده است.') +
			'</p>' +
			'<div class="code-box"><span>کد پیگیری</span><strong dir="ltr">' +
			code +
			'</strong><button type="button" data-copy-code aria-label="کپی کد پیگیری">' +
			svg(ICONS.clipboard, 19) +
			'</button></div>' +
			'<a class="button dark" href="' +
			(window.JaamNav && JaamNav.urls && JaamNav.urls.tracing ? JaamNav.urls.tracing + '?code=' + encodeURIComponent(code) : '#') +
			'">پیگیری درخواست ' +
			svg(ICONS.arrowLeft, 18) +
			'</a></div>'
		);
	}

	function initCheckout() {
		var page = document.querySelector('[data-checkout-page]');
		var form = document.querySelector('[data-order-form]');
		if (!page || !form) return;

		var config = {};
		var script = page.querySelector('script.page-config');
		if (script) {
			try {
				config = JSON.parse(script.textContent);
			} catch (e) {
				config = {};
			}
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var api = store();
			if (!api) return;
			var cart = api.state.cart || [];
			if (!cart.length) {
				showOrderError('سبد خرید شما خالی است.');
				return;
			}

			var name = String(form.elements.name.value || '').trim();
			var phone = normalizePhone(form.elements.phone.value || '');
			var address = String(form.elements.address.value || '').trim();
			var gatewayInput = form.querySelector('input[name="gateway"]:checked');
			var gateway = gatewayInput ? gatewayInput.value : '';

			if (name.length < 3) {
				showOrderError('نام و نام خانوادگی را کامل وارد کنید.');
				form.elements.name.focus();
				return;
			}
			if (!/^09\d{9}$/.test(phone)) {
				showOrderError('شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.');
				form.elements.phone.focus();
				return;
			}
			if (address.length < 10) {
				showOrderError('نشانی تحویل را به صورت کامل بنویسید.');
				form.elements.address.focus();
				return;
			}

			var error = document.querySelector('[data-order-error]');
			if (error) error.hidden = true;
			var submit = document.querySelector('[data-order-submit]');
			if (submit) {
				submit.disabled = true;
				submit.dataset.busy = '1';
			}

			fetch('/wp-json/jaamstore/v1/orders', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					name: name,
					phone: phone,
					address: address,
					gateway: gateway,
					items: cart.map(function (line) {
						return { id: line.product.id, quantity: line.quantity };
					}),
				}),
			})
				.then(function (r) {
					return r.json().then(function (data) {
						return { ok: r.ok, data: data };
					});
				})
				.then(function (result) {
					if (submit) {
						submit.disabled = false;
						delete submit.dataset.busy;
					}
					if (!result.ok) {
						showOrderError(result.data && result.data.error ? result.data.error : 'ثبت درخواست انجام نشد. لطفاً دوباره تلاش کنید.');
						return;
					}
					if (result.data.payment_url) {
						// حالت آنلاین: ریدایرکت به درگاه (سبد تا بازگشت نگه داشته می‌شود).
						sessionStorage.setItem('jaam-pending-code', result.data.code || '');
						window.location.href = result.data.payment_url;
						return;
					}
					var success = document.querySelector('[data-checkout-success]');
					var formBox = document.querySelector('[data-checkout-form]');
					if (success) {
						success.innerHTML = successBox(result.data.code, config.success_text);
						success.hidden = false;
					}
					if (formBox) formBox.hidden = true;
					setStep(2);
					api.clearCart();
					window.scrollTo(0, 0);
				})
				.catch(function () {
					if (submit) {
						submit.disabled = false;
						delete submit.dataset.busy;
					}
					showOrderError('ثبت درخواست انجام نشد. لطفاً اتصال اینترنت را بررسی کنید.');
				});
		});
	}

	/* ——————————————————— پیگیری ——————————————————— */

	function initTracing() {
		var form = document.querySelector('[data-tracing-form]');
		if (!form) return;
		var error = document.querySelector('[data-tracing-error]');
		var result = document.querySelector('[data-tracing-result]');
		var submit = document.querySelector('[data-tracing-submit]');

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var code = String(form.elements.code.value || '').trim().toUpperCase();
			var phone = normalizePhone(form.elements.phone.value || '');
			if (error) error.hidden = true;
			if (result) result.hidden = true;

			if (!code || !/^09\d{9}$/.test(phone)) {
				if (error) {
					error.textContent = 'کد پیگیری و شماره موبایل ۱۱ رقمی را وارد کنید.';
					error.hidden = false;
				}
				return;
			}

			if (submit) submit.disabled = true;
			fetch('/wp-json/jaamstore/v1/orders?code=' + encodeURIComponent(code) + '&phone=' + encodeURIComponent(phone), {
				cache: 'no-store',
			})
				.then(function (r) {
					return r.json().then(function (data) {
						return { ok: r.ok, data: data };
					});
				})
				.then(function (out) {
					if (submit) submit.disabled = false;
					if (!out.ok) {
						if (error) {
							error.textContent = out.data && out.data.error ? out.data.error : 'درخواستی پیدا نشد.';
							error.hidden = false;
						}
						return;
					}
					var order = out.data.order || {};
					if (result) {
						result.innerHTML =
							'<strong>' +
							svg('<path d="M20 6 9 17l-5-5"/>', 20) +
							' ' +
							(order.status || '') +
							'</strong>' +
							'<p>کد درخواست: <bdi>' +
							(order.code || '') +
							'</bdi>' +
							(order.date_fa ? ' • ' + order.date_fa : '') +
							'</p>' +
							'<p>مبلغ تقریبی: ' +
							money(order.total) +
							' تومان</p>';
						result.hidden = false;
					}
				})
				.catch(function () {
					if (submit) submit.disabled = false;
					if (error) {
						error.textContent = 'اتصال برقرار نشد. دوباره تلاش کنید.';
						error.hidden = false;
					}
				});
		});
	}

	/* ——————————————————— کپی کد پیگیری ——————————————————— */

	function initCopy() {
		document.addEventListener('click', function (event) {
			var btn = event.target.closest && event.target.closest('[data-copy-code]');
			if (!btn) return;
			var box = btn.closest('.code-box');
			var strong = box && box.querySelector('strong');
			if (!strong) return;
			var text = strong.textContent;
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(
					function () {
						btn.innerHTML = svg(ICONS.check, 19);
					},
					function () {
						selectText(strong);
					}
				);
			} else {
				selectText(strong);
			}
		});
	}

	function selectText(node) {
		var range = document.createRange();
		range.selectNodeContents(node);
		var selection = window.getSelection();
		selection.removeAllRanges();
		selection.addRange(range);
	}

	/* ——————————————————— راه‌اندازی ——————————————————— */

	function render(state) {
		renderWishlist(state);
		renderAccount(state);
		renderCart(state);
		renderCheckout(state);
	}

	function bindCartEvents() {
		document.addEventListener('click', function (event) {
			var api = store();
			if (!api) return;
			var qtyBtn = event.target.closest && event.target.closest('[data-cart-qty]');
			if (qtyBtn) {
				var id = Number(qtyBtn.getAttribute('data-cart-qty')) || 0;
				var delta = Number(qtyBtn.getAttribute('data-delta')) || 0;
				api.changeQuantity(id, delta);
				return;
			}
			var removeBtn = event.target.closest && event.target.closest('[data-cart-remove]');
			if (removeBtn) {
				api.removeCart(Number(removeBtn.getAttribute('data-cart-remove')) || 0);
			}
		});
	}

	function boot() {
		var api = store();
		if (!api || typeof api.subscribe !== 'function') return;
		bindCartEvents();
		initCheckout();
		initTracing();
		initCopy();
		api.subscribe(render);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
