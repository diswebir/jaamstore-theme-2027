/**
 * صفحات سفارش/علاقه‌مندی/حساب (فاز ۶ گام ۳ — orders.tsx رفرنس).
 *
 * رفتار مشترک همه صفحات orders: علاقه‌مندی، سبد (حالت درخواست)، تسویه
 * درخواستی و پیگیری. حالت آنلاین سبد/تسویه سمت سرور رندر می‌شود و این
 * فایل فقط کپی کد پیگیری را وصل می‌کند. همه مقادیر محصول با textContent
 * ساخته می‌شوند (ضد XSS) و کارت‌ها عین ساختار product-card.php هستند تا
 * استایل‌ها و delegation موتور store.js مستقیم روی آن‌ها کار کند.
 */
(function () {
	'use strict';

	var cfg = window.JaamStoreCfg || {};
	var ordersUrl = cfg.ordersUrl || '/wp-json/jaamstore/v1/orders';

	var ICONS = {
		heart: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
		swap: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>',
		cart: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>',
		arrowLeft: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>',
		trash: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>',
		plus: '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
		minus: '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/></svg>',
		check: '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		clipboard: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>'
	};

	function fa(value) {
		return window.JaamStore && window.JaamStore.fa ? window.JaamStore.fa(value) : String(value);
	}

	function formatPrice(amount) {
		var grouped = String(Math.round(Number(amount) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		return fa(grouped).replace(/,/g, '٬');
	}

	function latinDigits(value) {
		return String(value)
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });
	}

	function normalizePhone(value) {
		return latinDigits(value).replace(/[\s-]/g, '');
	}

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) node.className = className;
		if (text != null) node.textContent = text;
		return node;
	}

	function moneySpan(amount) {
		var wrap = el('span', 'money');
		wrap.appendChild(el('b', '', formatPrice(amount)));
		wrap.appendChild(document.createTextNode(' '));
		wrap.appendChild(el('small', '', 'تومان'));
		return wrap;
	}

	function productImage(p, size) {
		var img = document.createElement('img');
		img.src = p.image || '';
		img.alt = p.short_name || p.name || '';
		img.loading = 'lazy';
		img.width = size || 120;
		img.height = size || 120;
		if (p.fallback_image && p.fallback_image !== p.image) {
			img.addEventListener('error', function () {
				if (!img.src.endsWith(p.fallback_image)) img.src = p.fallback_image;
			});
		}
		return img;
	}

	/* کارت محصول — عین ساختار template-parts/catalog/product-card.php */
	function buildCard(p) {
		var card = el('article', 'product-card');
		card.setAttribute('data-jaam-product-id', String(p.id));

		var visual = el('div', 'card-visual');
		var link = el('a', 'product-image');
		link.href = p.url || '#';
		if (p.image) link.appendChild(productImage(p, 300));
		visual.appendChild(link);

		var actions = el('div', 'card-actions');
		var fav = el('button', 'icon-button favorite-action');
		fav.type = 'button';
		fav.setAttribute('data-jaam-favorite', String(p.id));
		fav.setAttribute('aria-pressed', 'false');
		fav.setAttribute('aria-label', 'افزودن به علاقه‌مندی‌ها');
		fav.innerHTML = ICONS.heart;
		actions.appendChild(fav);

		var comp = el('button', 'icon-button compare-action');
		comp.type = 'button';
		comp.setAttribute('data-jaam-compare', String(p.id));
		comp.setAttribute('aria-pressed', 'false');
		comp.setAttribute('aria-label', 'افزودن به مقایسه');
		comp.innerHTML = ICONS.swap;
		actions.appendChild(comp);
		visual.appendChild(actions);

		if (Array.isArray(p.colors) && p.colors.length) {
			var swatches = el('div', 'swatches');
			var shown = Math.min(4, p.colors.length);
			for (var i = 0; i < shown; i++) {
				var color = p.colors[i];
				var hex = Array.isArray(color) ? String(color[0] || '') : String(color || '');
				var cname = Array.isArray(color) ? String(color[1] || '') : '';
				if (!hex) continue;
				var dot = el('span', '');
				dot.style.backgroundColor = hex;
				dot.title = cname;
				swatches.appendChild(dot);
			}
			if (p.colors.length > 4) {
				var more = el('small', '', '+' + fa(p.colors.length - 4));
				more.dir = 'ltr';
				swatches.appendChild(more);
			}
			visual.appendChild(swatches);
		}
		card.appendChild(visual);

		var data = el('a', 'card-data');
		data.href = p.url || '#';
		data.title = p.name || '';
		data.appendChild(el('h3', '', p.short_name || p.name || ''));
		if (p.caption) data.appendChild(el('p', '', p.caption));
		card.appendChild(data);

		var bottom = el('div', 'product-bottom');
		if (p.can_order) {
			var add = el('button', 'icon-button add-button');
			add.type = 'button';
			add.setAttribute('data-jaam-add-to-cart', String(p.id));
			add.setAttribute('data-product-id', String(p.id));
			add.setAttribute('aria-label', 'افزودن به سبد خرید');
			add.setAttribute('title', 'افزودن به سبد خرید');
			add.innerHTML = ICONS.cart;
			bottom.appendChild(add);
			bottom.appendChild(moneySpan(p.price || 0));
		} else {
			var go = el('a', 'icon-button go-detail');
			go.href = p.url || '#';
			go.title = 'مشاهده مشخصات';
			go.setAttribute('aria-label', 'مشاهده مشخصات');
			go.innerHTML = ICONS.arrowLeft;
			bottom.appendChild(go);
			bottom.appendChild(el('span', 'inquiry', p.in_stock ? 'استعلام قیمت' : 'ناموجود'));
		}
		card.appendChild(bottom);
		return card;
	}

	function cartTotals(state) {
		var qty = 0;
		var total = 0;
		state.cart.forEach(function (item) {
			qty += item.quantity;
			total += (item.product.price || 0) * item.quantity;
		});
		return { qty: qty, total: total };
	}

	function syncSummary(state) {
		var totals = cartTotals(state);
		document.querySelectorAll('[data-jaam-summary-count]').forEach(function (node) {
			node.textContent = fa(totals.qty) + ' عدد';
		});
		document.querySelectorAll('[data-jaam-summary-total]').forEach(function (node) {
			node.textContent = formatPrice(totals.total);
		});
	}

	function renderSteps(step) {
		var ol = document.querySelector('[data-jaam-order-steps]');
		if (!ol) return;
		ol.setAttribute('data-step', String(step));
		ol.textContent = '';
		['سبد خرید', 'مشخصات تحویل', 'ثبت درخواست'].forEach(function (label, i) {
			var li = el('li', i <= step ? 'complete' : '');
			if (i === step) li.setAttribute('aria-current', 'step');
			var span = document.createElement('span');
			if (i < step) {
				span.innerHTML = ICONS.check;
			} else {
				span.textContent = fa(i + 1);
			}
			li.appendChild(span);
			li.appendChild(document.createTextNode(label));
			ol.appendChild(li);
		});
	}

	/* ---------------- علاقه‌مندی ---------------- */
	var wishlistGrid = document.querySelector('[data-jaam-wishlist-grid]');
	if (wishlistGrid) {
		var renderWishlist = function (state) {
			var waiting = document.querySelector('[data-jaam-wishlist-waiting]');
			var empty = document.querySelector('[data-jaam-wishlist-empty]');
			var count = document.querySelector('[data-jaam-wishlist-count]');
			if (waiting) waiting.hidden = true;
			wishlistGrid.textContent = '';
			state.favorites.slice().reverse().forEach(function (p) {
				wishlistGrid.appendChild(buildCard(p));
			});
			wishlistGrid.hidden = state.favorites.length === 0;
			if (empty) empty.hidden = state.favorites.length > 0;
			if (count) count.textContent = fa(state.favorites.length) + ' محصول';

			/* کارت‌های تازه ساخته‌شده‌اند و syncButtons موتور قبل از رویداد اجرا شده؛
			   وضعیت دکمه‌ها را همین‌جا با state جاری هم‌گام کن. */
			var inCompare = {};
			var inCart = {};
			state.compare.forEach(function (p) { inCompare[p.id] = true; });
			state.cart.forEach(function (i) { inCart[i.product.id] = i.quantity; });
			wishlistGrid.querySelectorAll('[data-jaam-favorite]').forEach(function (btn) {
				btn.setAttribute('aria-pressed', 'true');
				var svg = btn.querySelector('svg');
				if (svg) svg.setAttribute('fill', 'currentColor');
			});
			wishlistGrid.querySelectorAll('[data-jaam-compare]').forEach(function (btn) {
				var id = parseInt(btn.getAttribute('data-jaam-compare'), 10) || 0;
				btn.setAttribute('aria-pressed', inCompare[id] ? 'true' : 'false');
			});
			wishlistGrid.querySelectorAll('[data-jaam-add-to-cart]').forEach(function (btn) {
				var id = parseInt(btn.getAttribute('data-jaam-add-to-cart'), 10) || 0;
				if (inCart[id]) {
					btn.setAttribute('data-jaam-added', '1');
					btn.classList.add('added');
					btn.innerHTML = ICONS.check;
					btn.setAttribute('aria-label', 'مشاهده سبد خرید');
					btn.setAttribute('title', 'مشاهده سبد خرید');
				}
			});
		};
		document.addEventListener('jaamstore:state', function (e) { renderWishlist(e.detail || { favorites: [] }); });
		if (window.JaamStore.ready) {
			window.JaamStore.ready.then(function () { renderWishlist(window.JaamStore.getState()); });
		}
	}

	/* ---------------- حساب کاربری ---------------- */
	var accountCounts = document.querySelectorAll('[data-jaam-account-count]');
	if (accountCounts.length) {
		var renderAccount = function (state) {
			var totals = cartTotals(state);
			var values = {
				favorites: state.favorites.length,
				compare: state.compare.length,
				cartQty: totals.qty
			};
			accountCounts.forEach(function (node) {
				var key = node.getAttribute('data-jaam-account-count');
				if (key in values) node.textContent = fa(values[key]);
			});
		};
		document.addEventListener('jaamstore:state', function (e) { renderAccount(e.detail || { favorites: [], compare: [], cart: [] }); });
		if (window.JaamStore.ready) {
			window.JaamStore.ready.then(function () { renderAccount(window.JaamStore.getState()); });
		}
	}

	/* ---------------- سبد (حالت درخواست) ---------------- */
	var cartItemsHost = document.querySelector('[data-jaam-cart-items]');
	if (cartItemsHost) {
		var renderCart = function (state) {
			var waiting = document.querySelector('[data-jaam-cart-waiting]');
			var content = document.querySelector('[data-jaam-cart-content]');
			var empty = document.querySelector('[data-jaam-cart-empty]');
			var steps = document.querySelector('[data-jaam-cart-steps]');
			var cont = document.querySelector('[data-jaam-cart-continue]');
			var has = state.cart.length > 0;
			if (waiting) waiting.hidden = true;
			if (content) content.hidden = !has;
			if (empty) empty.hidden = has;
			if (steps) steps.hidden = !has;
			if (cont) cont.hidden = !has;

			cartItemsHost.textContent = '';
			state.cart.forEach(function (item) {
				var p = item.product;
				var row = el('article', 'cart-item');
				row.setAttribute('data-jaam-product-id', String(p.id));

				var thumb = el('a', 'cart-thumb');
				thumb.href = p.url || '#';
				thumb.appendChild(productImage(p, 120));
				row.appendChild(thumb);

				var desc = el('div', 'cart-description');
				var nameLink = el('a', '', p.short_name || p.name || '');
				nameLink.href = p.url || '#';
				desc.appendChild(nameLink);
				if (p.caption) desc.appendChild(el('p', '', p.caption));
				row.appendChild(desc);

				var actions = el('div', 'cart-actions');
				var fav = el('button', 'icon-button');
				fav.type = 'button';
				fav.setAttribute('data-jaam-favorite', String(p.id));
				fav.setAttribute('aria-pressed', 'false');
				fav.setAttribute('aria-label', 'افزودن به علاقه‌مندی‌ها');
				fav.innerHTML = ICONS.heart;
				actions.appendChild(fav);
				var del = el('button', 'icon-button delete-item');
				del.type = 'button';
				del.setAttribute('data-jaam-cart-remove', String(p.id));
				del.title = 'حذف از سبد';
				del.setAttribute('aria-label', 'حذف از سبد');
				del.innerHTML = ICONS.trash;
				actions.appendChild(del);
				row.appendChild(actions);

				var qty = el('div', 'quantity');
				var plus = el('button', '', ICONS.plus);
				plus.type = 'button';
				plus.innerHTML = ICONS.plus;
				plus.setAttribute('data-jaam-cart-inc', String(p.id));
				plus.setAttribute('aria-label', 'افزایش تعداد');
				plus.disabled = item.quantity >= 20;
				qty.appendChild(plus);
				qty.appendChild(el('b', '', fa(item.quantity)));
				var minus = el('button', '');
				minus.type = 'button';
				minus.innerHTML = ICONS.minus;
				minus.setAttribute('data-jaam-cart-dec', String(p.id));
				minus.setAttribute('aria-label', 'کاهش تعداد');
				minus.disabled = item.quantity <= 1;
				qty.appendChild(minus);
				row.appendChild(qty);

				row.appendChild(moneySpan((p.price || 0) * item.quantity));
				cartItemsHost.appendChild(row);
			});
			syncSummary(state);
		};

		cartItemsHost.addEventListener('click', function (event) {
			var inc = event.target.closest('[data-jaam-cart-inc]');
			var dec = event.target.closest('[data-jaam-cart-dec]');
			var rem = event.target.closest('[data-jaam-cart-remove]');
			if (inc) {
				window.JaamStore.changeQuantity(parseInt(inc.getAttribute('data-jaam-cart-inc'), 10) || 0, 1);
			} else if (dec) {
				window.JaamStore.changeQuantity(parseInt(dec.getAttribute('data-jaam-cart-dec'), 10) || 0, -1);
			} else if (rem) {
				window.JaamStore.removeCart(parseInt(rem.getAttribute('data-jaam-cart-remove'), 10) || 0);
			}
		});

		document.addEventListener('jaamstore:state', function (e) { renderCart(e.detail || { favorites: [], compare: [], cart: [] }); });
		if (window.JaamStore.ready) {
			window.JaamStore.ready.then(function () { renderCart(window.JaamStore.getState()); });
		}
	}

	/* ---------------- تسویه (حالت درخواست) ---------------- */
	var orderForm = document.querySelector('[data-jaam-order-form]');
	if (orderForm) {
		var successCode = '';
		var busy = false;

		var renderCheckout = function (state) {
			var waiting = document.querySelector('[data-jaam-checkout-waiting]');
			var main = document.querySelector('[data-jaam-checkout-main]');
			var empty = document.querySelector('[data-jaam-checkout-empty]');
			var success = document.querySelector('[data-jaam-checkout-success]');
			var stepsWrap = document.querySelector('[data-jaam-checkout-steps]');
			if (waiting) waiting.hidden = true;

			if (successCode) {
				if (success) success.hidden = false;
				if (main) main.hidden = true;
				if (empty) empty.hidden = true;
				if (stepsWrap) stepsWrap.hidden = false;
				renderSteps(2);
				return;
			}
			if (success) success.hidden = true;
			var has = state.cart.length > 0;
			if (empty) empty.hidden = has;
			if (main) main.hidden = !has;
			if (stepsWrap) stepsWrap.hidden = !has;
			if (has) renderSteps(1);

			var preview = document.querySelector('[data-jaam-summary-items]');
			if (preview) {
				preview.textContent = '';
				state.cart.forEach(function (item) {
					var p = item.product;
					var row = el('div', 'order-preview');
					row.appendChild(productImage(p, 80));
					var body = el('div', '');
					body.appendChild(el('b', '', p.short_name || p.name || ''));
					body.appendChild(el('p', '', fa(item.quantity) + ' عدد ـ ' + (p.caption || '')));
					row.appendChild(body);
					preview.appendChild(row);
				});
			}
			syncSummary(state);
		};

		var errorBox = document.querySelector('[data-jaam-checkout-error]');
		var submitBtn = document.querySelector('[data-jaam-checkout-submit]');
		var submitLabel = document.querySelector('[data-jaam-checkout-submit-label]');

		function showError(message, field) {
			if (errorBox) {
				errorBox.textContent = message;
				errorBox.hidden = false;
			}
			if (field) {
				var input = orderForm.querySelector('[name="' + field + '"]');
				if (input) input.focus();
			}
		}

		orderForm.addEventListener('submit', function (event) {
			event.preventDefault();
			if (busy || !window.JaamStore) return;
			var state = window.JaamStore.getState();
			var name = (orderForm.querySelector('[name="name"]').value || '').trim();
			var phone = normalizePhone(orderForm.querySelector('[name="phone"]').value || '');
			var address = (orderForm.querySelector('[name="address"]').value || '').trim();

			if (name.length < 3) return showError('نام و نام خانوادگی را کامل وارد کنید.', 'name');
			if (!/^09\d{9}$/.test(phone)) return showError('شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.', 'phone');
			if (address.length < 10) return showError('نشانی تحویل را به صورت کامل بنویسید.', 'address');

			busy = true;
			if (errorBox) errorBox.hidden = true;
			if (submitBtn) submitBtn.disabled = true;
			if (submitLabel) submitLabel.textContent = 'در حال ثبت…';

			window.fetch(ordersUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					name: name,
					phone: phone,
					address: address,
					items: state.cart.map(function (i) { return { id: i.product.id, quantity: i.quantity }; })
				})
			})
				.then(function (r) {
					return r.json().then(function (data) { return { ok: r.ok, data: data || {} }; });
				})
				.then(function (res) {
					if (!res.ok || !res.data.code) {
						showError(res.data.message || 'ثبت درخواست انجام نشد. لطفاً اتصال اینترنت را بررسی کنید.');
						return;
					}
					successCode = String(res.data.code);
					var codeEl = document.querySelector('[data-jaam-success-code]');
					if (codeEl) codeEl.textContent = successCode;
					var copyBtn = document.querySelector('[data-jaam-checkout-success] [data-jaam-copy-code]');
					if (copyBtn) copyBtn.setAttribute('data-jaam-copy-code', successCode);
					var trackLink = document.querySelector('[data-jaam-success-tracking]');
					if (trackLink) trackLink.href = trackLink.href.split('?')[0] + '?code=' + encodeURIComponent(successCode);
					window.JaamStore.clearCart();
					window.scrollTo(0, 0);
					renderCheckout(window.JaamStore.getState());
				})
				.catch(function () {
					showError('ثبت درخواست انجام نشد. لطفاً اتصال اینترنت را بررسی کنید.');
				})
				.finally(function () {
					busy = false;
					if (submitBtn) submitBtn.disabled = false;
					if (submitLabel) submitLabel.textContent = 'ثبت درخواست سفارش';
				});
		});

		document.addEventListener('jaamstore:state', function (e) { renderCheckout(e.detail || { favorites: [], compare: [], cart: [] }); });
		if (window.JaamStore.ready) {
			window.JaamStore.ready.then(function () { renderCheckout(window.JaamStore.getState()); });
		}
	}

	/* ---------------- پیگیری ---------------- */
	var trackingForm = document.querySelector('[data-jaam-tracking-form]');
	if (trackingForm) {
		var trackingBusy = false;
		var tError = document.querySelector('[data-jaam-tracking-error]');
		var tResult = document.querySelector('[data-jaam-tracking-result]');
		var tSubmit = document.querySelector('[data-jaam-tracking-submit]');
		var tLabel = document.querySelector('[data-jaam-tracking-submit-label]');

		function tShowError(message) {
			if (tError) {
				tError.textContent = message;
				tError.hidden = false;
			}
		}

		trackingForm.addEventListener('submit', function (event) {
			event.preventDefault();
			if (trackingBusy) return;
			if (tResult) tResult.hidden = true;
			if (tError) tError.hidden = true;

			var code = (trackingForm.querySelector('[data-jaam-tracking-code]').value || '').trim();
			var phone = normalizePhone(trackingForm.querySelector('[data-jaam-tracking-phone]').value || '');
			if (!code || !/^09\d{9}$/.test(phone)) {
				tShowError('کد پیگیری و شماره موبایل ۱۱ رقمی را وارد کنید.');
				return;
			}

			trackingBusy = true;
			if (tSubmit) tSubmit.disabled = true;
			if (tLabel) tLabel.textContent = 'در حال جستجو…';

			var params = new URLSearchParams({ code: latinDigits(code), phone: phone });
			window.fetch(ordersUrl + '?' + params.toString(), { cache: 'no-store' })
				.then(function (r) {
					return r.json().then(function (data) { return { ok: r.ok, data: data || {} }; });
				})
				.then(function (res) {
					if (!res.ok || !res.data.order) {
						tShowError(res.data.message || 'درخواستی با این مشخصات پیدا نشد.');
						return;
					}
					var order = res.data.order;
					if (tResult) {
						tResult.querySelector('[data-jaam-tracking-status]').textContent = order.status_label || order.status || '';
						tResult.querySelector('[data-jaam-tracking-result-code]').textContent = order.code || code;
						var dateText = '';
						if (order.created_at) {
							var d = new Date(order.created_at);
							if (!isNaN(d.getTime())) dateText = d.toLocaleDateString('fa-IR');
						}
						tResult.querySelector('[data-jaam-tracking-date]').textContent = dateText;
						tResult.querySelector('[data-jaam-tracking-total]').textContent = formatPrice(order.total || 0) + ' تومان';
						tResult.hidden = false;
					}
				})
				.catch(function () {
					tShowError('اتصال برقرار نشد. دوباره تلاش کنید.');
				})
				.finally(function () {
					trackingBusy = false;
					if (tSubmit) tSubmit.disabled = false;
					if (tLabel) tLabel.textContent = 'پیگیری درخواست';
				});
		});

		['[data-jaam-tracking-code]', '[data-jaam-tracking-phone]'].forEach(function (sel) {
			var input = trackingForm.querySelector(sel);
			if (input) {
				input.addEventListener('input', function () {
					if (tResult) tResult.hidden = true;
				});
			}
		});
	}

	/* ---------------- کپی کد پیگیری (هر دو حالت) ---------------- */
	document.addEventListener('click', function (event) {
		var btn = event.target.closest('[data-jaam-copy-code]');
		if (!btn) return;
		var code = btn.getAttribute('data-jaam-copy-code') || '';
		if (!code) {
			var strong = btn.closest('.code-box') ? btn.closest('.code-box').querySelector('strong') : null;
			code = strong ? strong.textContent.trim() : '';
		}
		if (!code) return;

		function done() {
			var original = btn.innerHTML;
			btn.innerHTML = ICONS.check;
			if (window.JaamUI && typeof window.JaamUI.toast === 'function') {
				window.JaamUI.toast('کد پیگیری کپی شد');
			}
			window.setTimeout(function () { btn.innerHTML = original; }, 2000);
		}

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(code).then(done).catch(function () {
				var strong = btn.closest('.code-box') ? btn.closest('.code-box').querySelector('strong') : null;
				if (strong && window.getSelection) {
					var range = document.createRange();
					range.selectNodeContents(strong);
					var sel = window.getSelection();
					sel.removeAllRanges();
					sel.addRange(range);
				}
				done();
			});
		} else {
			done();
		}
	});
})();
