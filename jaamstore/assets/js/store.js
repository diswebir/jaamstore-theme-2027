/**
 * موتور State سمت کلاینت (فاز ۶ — پورت store-context رفرنس روی قراردادهای قالب).
 *
 * - بازیابی: اول localStorage (jaam-store-v1) به‌صورت خوش‌بینانه، سپس
 *   `GET /state` سرور جایگزین می‌کند اگر کاربر در این مدت چیزی را دست نزده باشد
 *   (در رفرنس local اولویت داشت؛ این‌جا سرور اولویت دارد تا انتخاب‌های کاربر
 *   لاگین‌شده بین دستگاه‌ها یکی بماند — توافق پلن گام ۱).
 * - ذخیره: debounce‏ ۱۸۰ms روی localStorage + `POST /state` با شناسه‌ها.
 * - دکمه‌های فاز ۵ (`[data-jaam-favorite/compare/add-to-cart]`) با delegation
 *   وصل می‌شوند؛ DTO محصول تنبل با `GET /products?ids=` (یا از DOM کارت) می‌آید.
 * - خروجی: بج‌ها با `JaamNav.setCounts`، رویداد `jaamstore:state` برای صفحات،
 *   Toast با `JaamUI.toast` (۲٫۲۵ ثانیه مثل رفرنس)، نوار شناور مقایسه.
 *
 * در دسترس سراسری: window.JaamStore.{ready,getState,toggleFavorite,...}
 */
(function () {
	'use strict';

	var cfg = window.JaamStoreCfg || {};
	var STORAGE_KEY = 'jaam-store-v1';
	var MAX_FAVORITES = 100;
	var MAX_COMPARE = 4;
	var MAX_QTY = 20;

	var state = { favorites: [], compare: [], cart: [] };
	var ready = false;
	var touched = false;
	var saveTimer = null;
	var dtoCache = {};
	var trayCollapsedKey = '';

	var resolveReady = null;
	var readyPromise = new Promise(function (resolve) { resolveReady = resolve; });

	var ICONS = {
		cart: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>',
		check: '<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		x: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>'
	};

	function fa(value) {
		return String(value).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[Number(d)]; });
	}

	// نرمال‌ساز کامل جستجو (پورت normalizeSearch رفرنس + افزوده‌های مستند فاز ۳
	// در PHP) تا فیلترهای سمت کلاینت (مجله/مقایسه) دقیقاً مثل جستجوی سرور باشند.
	var SEARCH_WORDS = [
		[/ای\s*فون/g, 'iphone'],
		[/گلکسی/g, 'galaxy'],
		[/ردمی/g, 'redmi'],
		[/مک\s*بوک/g, 'macbook'],
		[/ایر\s*پاد|air\s*pods?/g, 'airpod'],
		// اصطلاحات کوتاه فقط مستقل از واژه‌های فارسی جایگزین می‌شوند (هم‌گام با PHP، بند E ممیزی).
		[/(?<![\u0600-\u06FF])اپل(?![\u0600-\u06FF])/g, 'apple'],
		[/(?<![\u0600-\u06FF])پرو(?![\u0600-\u06FF])/g, 'pro'],
		[/(?<![\u0600-\u06FF])مکس(?![\u0600-\u06FF])/g, 'max'],
		[/(?<![\u0600-\u06FF])مینی(?![\u0600-\u06FF])/g, 'mini'],
		[/(?<![\u0600-\u06FF])اولترا(?![\u0600-\u06FF])/g, 'ultra'],
		[/پوکو/g, 'poco'],
		[/سامسونگ/g, 'samsung'],
		[/شیایومی|شیائومی|شیاومی/g, 'xiaomi'],
		[/واتچ|واچ/g, 'watch'],
		[/بادز/g, 'buds'],
		[/(?<![\u0600-\u06FF])(?:انر|هانر)(?![\u0600-\u06FF])/g, 'honor'],
		[/پاور\s*بانک/g, 'powerbank'],
		[/\bpower\s*bank/g, 'powerbank'],
		[/ای\s*(?=\d)/g, 'a'],
		[/اس\s*(?=\d)/g, 's'],
		[/(^|\s)ا\s*(?=\d)/g, '$1a'],
		[/ایکس\s*(?=\d)/g, 'x'],
		[/(?<![\u0600-\u06FF])نوت(?![\u0600-\u06FF])/g, 'note'],
		[/هندزفری/g, 'هدفون'],
		[/موتورولا/g, 'motorola'],
		[/(?<![\u0600-\u06FF])پلاس(?![\u0600-\u06FF])/g, 'plus'],
		[/(?<![\u0600-\u06FF])لایت(?![\u0600-\u06FF])/g, 'lite'],
		[/هواووی|هواوی/g, 'huawei'],
		[/(?<![\u0600-\u06FF])ایر(?![\u0600-\u06FF])/g, 'air']
	];

	function normalizeSearch(value) {
		var str = String(value || '');
		// decode تکه‌های percent-encoded معتبر (هم‌گام با PHP، بند E ممیزی) تا
		// تکه‌های %XX وارد ایندکس/جستجوی کلاینت نشوند؛ توالی نامعتبر دست‌نخورده می‌ماند.
		if (str.indexOf('%') !== -1) {
			str = str.replace(/(?:%[0-9A-Fa-f]{2})+/g, function (run) {
				try { return decodeURIComponent(run); } catch (e) { return run; }
			});
		}
		str = str
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
			.toLowerCase()
			.replace(/ي|ى/g, 'ی')
			.replace(/ك/g, 'ک')
			.replace(/آ/g, 'ا')
			.replace(/[ً-ٟـ]/g, '')
			.replace(/[-_+\u200c|.()،,\/]/g, ' ');
		for (var i = 0; i < SEARCH_WORDS.length; i++) {
			str = str.replace(SEARCH_WORDS[i][0], SEARCH_WORDS[i][1]);
		}
		return str
			.replace(/(iphone|samsung|galaxy|redmi|note|poco|pro|xiaomi|airpod)(?=[a-z0-9])/g, '$1 ')
			.replace(/([a-z])(\d)/g, '$1 $2')
			.replace(/(\d)([a-z])/g, '$1 $2')
			.replace(/\s+/g, ' ')
			.trim();
	}

	function validData(value) {
		return !!value && typeof value === 'object' &&
			Array.isArray(value.favorites) && Array.isArray(value.compare) && Array.isArray(value.cart);
	}

	function readLocal() {
		try {
			var parsed = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || 'null');
			return validData(parsed) ? parsed : null;
		} catch (e) {
			return null;
		}
	}

	function cartQty() {
		return state.cart.reduce(function (sum, item) { return sum + item.quantity; }, 0);
	}

	function snapshot() {
		return {
			favorites: state.favorites.slice(),
			compare: state.compare.slice(),
			cart: state.cart.map(function (item) { return { product: item.product, quantity: item.quantity }; })
		};
	}

	function notify(message) {
		if (window.JaamUI && typeof window.JaamUI.toast === 'function') {
			window.JaamUI.toast(message);
		}
	}

	function cacheFromState() {
		var all = state.favorites.concat(state.compare, state.cart.map(function (i) { return i.product; }));
		all.forEach(function (p) { if (p && p.id) dtoCache[p.id] = p; });
	}

	/* ---------------- بازیابی DTO تنبل ---------------- */
	function domFallbackProduct(id, sourceEl) {
		var card = sourceEl && sourceEl.closest ? sourceEl.closest('[data-jaam-product-id], .product-card, .daily-line, .cart-item') : null;
		if (!card) return null;
		var nameEl = card.querySelector('.card-data h3, .cart-description a, .daily-line strong, h3');
		var imgEl = card.querySelector('img');
		var priceEl = card.querySelector('.money b');
		var linkEl = card.querySelector('a.product-image, a.cart-thumb, .card-data');
		var price = 0;
		if (priceEl) {
			var latin = priceEl.textContent.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[^\d]/g, '');
			price = parseInt(latin, 10) || 0;
		}
		var canOrder = !!card.querySelector('[data-jaam-add-to-cart]');
		return {
			id: id,
			name: nameEl ? nameEl.textContent.trim() : '',
			short_name: nameEl ? nameEl.textContent.trim() : '',
			caption: '',
			price: price,
			regular_price: price,
			on_sale: false,
			image: imgEl ? imgEl.src : '',
			fallback_image: '',
			url: linkEl ? linkEl.href : (cfg.shopUrl || '/shop'),
			can_order: canOrder,
			in_stock: canOrder,
			colors: [],
			brand: ''
		};
	}

	function ensureProduct(id, sourceEl) {
		if (dtoCache[id]) return Promise.resolve(dtoCache[id]);
		var url = (cfg.productsUrl || '/wp-json/jaamstore/v1/products') + '?ids=' + encodeURIComponent(id);
		return window.fetch(url, { cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				var product = res && res.products && res.products[0];
				if (product) {
					dtoCache[product.id] = product;
					return product;
				}
				var fallback = domFallbackProduct(id, sourceEl);
				if (fallback) dtoCache[id] = fallback;
				return fallback;
			})
			.catch(function () {
				var fallback = domFallbackProduct(id, sourceEl);
				if (fallback) dtoCache[id] = fallback;
				return fallback;
			});
	}

	/* ---------------- همگام‌سازی نمایشی ---------------- */
	function syncButtons() {
		var favIds = {}, compIds = {}, cartMap = {};
		state.favorites.forEach(function (p) { favIds[p.id] = true; });
		state.compare.forEach(function (p) { compIds[p.id] = true; });
		state.cart.forEach(function (i) { cartMap[i.product.id] = i.quantity; });

		document.querySelectorAll('[data-jaam-favorite]').forEach(function (btn) {
			var on = !!favIds[btn.getAttribute('data-jaam-favorite')];
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			// برچسب داینامیک برای اسکرین‌ریدر (همگام با حالت دکمه).
			btn.setAttribute('aria-label', on ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها');
			var svg = btn.querySelector('svg');
			if (svg) svg.setAttribute('fill', on ? 'currentColor' : 'none');
		});

		document.querySelectorAll('[data-jaam-compare]').forEach(function (btn) {
			var on = !!compIds[btn.getAttribute('data-jaam-compare')];
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			btn.setAttribute('aria-label', on ? 'حذف از مقایسه' : 'افزودن به مقایسه');
		});

		document.querySelectorAll('[data-jaam-add-to-cart]').forEach(function (btn) {
			var id = btn.getAttribute('data-jaam-add-to-cart');
			var qty = cartMap[id];
			var wide = btn.classList.contains('yellow');
			if (qty) {
				btn.setAttribute('data-jaam-added', '1');
				btn.classList.add('added');
				btn.innerHTML = ICONS.check + (wide ? '<span>مشاهده سبد خرید (' + fa(qty) + ')</span>' : '');
				btn.setAttribute('aria-label', 'مشاهده سبد خرید');
				btn.setAttribute('title', 'مشاهده سبد خرید');
			} else {
				delete btn.dataset.jaamAdded;
				btn.classList.remove('added');
				btn.innerHTML = ICONS.cart + (wide ? '<span>افزودن به سبد خرید</span>' : '');
				btn.setAttribute('aria-label', 'افزودن به سبد خرید');
				btn.setAttribute('title', 'افزودن به سبد خرید');
			}
		});
	}

	function renderTray() {
		var tray = document.querySelector('[data-jaam-compare-tray]');
		var mini = document.querySelector('[data-jaam-tray-mini]');
		if (!tray && !mini) return;

		var key = state.compare.map(function (p) { return p.id; }).join('-');
		var hasItems = state.compare.length > 0;

		if (mini) {
			var countEl = mini.querySelector('[data-jaam-tray-mini-count]');
			if (countEl) countEl.textContent = fa(state.compare.length);
			mini.hidden = !(hasItems && trayCollapsedKey === key);
		}
		if (!tray) return;
		tray.hidden = !hasItems || trayCollapsedKey === key;
		if (!hasItems || trayCollapsedKey === key) return;

		var count = tray.querySelector('[data-jaam-tray-count]');
		if (count) count.textContent = fa(state.compare.length) + ' از ۴ محصول';

		var wrap = tray.querySelector('[data-jaam-tray-items]');
		if (!wrap) return;
		wrap.textContent = '';
		state.compare.forEach(function (p) {
			var item = document.createElement('div');

			var img = document.createElement('img');
			img.src = p.image || '';
			img.alt = '';
			img.loading = 'lazy';
			img.width = 54; img.height = 54;
			item.appendChild(img);

			var label = document.createElement('span');
			label.textContent = p.short_name || p.name || '';
			item.appendChild(label);

			var remove = document.createElement('button');
			remove.type = 'button';
			remove.setAttribute('data-jaam-tray-remove', String(p.id));
			remove.setAttribute('aria-label', 'حذف ' + (p.short_name || p.name || '') + ' از مقایسه');
			remove.innerHTML = ICONS.x;
			item.appendChild(remove);

			wrap.appendChild(item);
		});
	}

	function emit() {
		cacheFromState();
		if (window.JaamNav && typeof window.JaamNav.setCounts === 'function') {
			window.JaamNav.setCounts({
				wishlist: state.favorites.length,
				compare: state.compare.length,
				cart: cartQty()
			});
		}
		syncButtons();
		renderTray();
		document.dispatchEvent(new window.CustomEvent('jaamstore:state', { detail: snapshot() }));
	}

	/* ---------------- ذخیره ---------------- */
	function persist() {
		if (!ready || !touched) return;
		try {
			window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
		} catch (e) { /* storage may be unavailable */ }
		window.clearTimeout(saveTimer);
		saveTimer = window.setTimeout(function () {
			if (!cfg.stateUrl) return;
			window.fetch(cfg.stateUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'same-origin',
				body: JSON.stringify({
					favorites: state.favorites.map(function (p) { return p.id; }),
					compare: state.compare.map(function (p) { return p.id; }),
					cart: state.cart.map(function (i) { return { id: i.product.id, quantity: i.quantity }; })
				})
			}).catch(function () { /* سرور در دسترس نیست؛ localStorage کافی است */ });
		}, 180);
	}

	function change(transform) {
		touched = true;
		transform(state);
		persist();
		emit();
	}

	/* ---------------- اکشن‌ها ---------------- */
	function toggleFavorite(id, sourceEl) {
		var exists = state.favorites.some(function (p) { return p.id === id; });
		if (!exists && state.favorites.length >= MAX_FAVORITES) {
			notify('لیست علاقه‌مندی‌ها پر است');
			return;
		}
		ensureProduct(id, sourceEl).then(function (product) {
			if (!exists && !product) return;
			change(function (s) {
				s.favorites = exists
					? s.favorites.filter(function (p) { return p.id !== id; })
					: s.favorites.concat([product]);
			});
			notify(exists ? 'از علاقه‌مندی‌ها حذف شد' : 'به علاقه‌مندی‌ها اضافه شد');
		});
	}

	function toggleCompare(id, sourceEl) {
		var exists = state.compare.some(function (p) { return p.id === id; });
		if (!exists && state.compare.length >= MAX_COMPARE) {
			notify('حداکثر ۴ محصول قابل مقایسه است');
			return;
		}
		ensureProduct(id, sourceEl).then(function (product) {
			if (!exists && !product) return;
			change(function (s) {
				s.compare = exists
					? s.compare.filter(function (p) { return p.id !== id; })
					: s.compare.concat([product]);
			});
			notify(exists ? 'از مقایسه حذف شد' : 'به مقایسه اضافه شد');
		});
	}

	function syncWcCart(id, quantity) {
		if (!cfg.wcAjaxBase || !cfg.wcAddNonce) return;
		var body = new URLSearchParams({
			product_id: String(id),
			quantity: String(quantity),
			security: cfg.wcAddNonce
		});
		window.fetch(cfg.wcAjaxBase + 'add_to_cart', {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			credentials: 'same-origin',
			body: body.toString()
		}).catch(function () { /* بهترین تلاش؛ حالت درخواست وابسته به آن نیست */ });
	}

	function addCart(id, sourceEl) {
		ensureProduct(id, sourceEl).then(function (product) {
			if (!product || !product.can_order) {
				notify('برای این کالا موجودی را استعلام کنید');
				return;
			}
			if (!state.cart.some(function (i) { return i.product.id === id; })) {
				change(function (s) {
					s.cart.push({ product: product, quantity: 1 });
				});
			}
			notify('به سبد خرید اضافه شد');
			if (cfg.mode === 'online') syncWcCart(id, 1);
		});
	}

	function changeQuantity(id, amount) {
		change(function (s) {
			s.cart = s.cart.map(function (i) {
				return i.product.id === id
					? { product: i.product, quantity: Math.max(1, Math.min(MAX_QTY, i.quantity + amount)) }
					: i;
			});
		});
	}

	function removeCart(id) {
		change(function (s) {
			s.cart = s.cart.filter(function (i) { return i.product.id !== id; });
		});
		notify('از سبد خرید حذف شد');
	}

	function clearCart() {
		change(function (s) { s.cart = []; });
	}

	function clearCompare() {
		change(function (s) { s.compare = []; });
	}

	/* ---------------- روت delegation ---------------- */
	document.addEventListener('click', function (event) {
		var target = event.target;
		if (!target || typeof target.closest !== 'function') return;

		var trayRemove = target.closest('[data-jaam-tray-remove]');
		if (trayRemove) {
			toggleCompare(parseInt(trayRemove.getAttribute('data-jaam-tray-remove'), 10) || 0, trayRemove);
			return;
		}

		var trayClear = target.closest('[data-jaam-tray-clear]');
		if (trayClear) {
			clearCompare();
			return;
		}

		var trayCollapse = target.closest('[data-jaam-tray-collapse]');
		if (trayCollapse) {
			trayCollapsedKey = state.compare.map(function (p) { return p.id; }).join('-');
			renderTray();
			return;
		}

		var trayMini = target.closest('[data-jaam-tray-mini]');
		if (trayMini) {
			trayCollapsedKey = '';
			renderTray();
			return;
		}

		var fav = target.closest('[data-jaam-favorite]');
		if (fav) {
			event.preventDefault();
			toggleFavorite(parseInt(fav.getAttribute('data-jaam-favorite'), 10) || 0, fav);
			return;
		}

		var comp = target.closest('[data-jaam-compare]');
		if (comp) {
			event.preventDefault();
			toggleCompare(parseInt(comp.getAttribute('data-jaam-compare'), 10) || 0, comp);
			return;
		}

		var add = target.closest('[data-jaam-add-to-cart]');
		if (add) {
			event.preventDefault();
			if (add.getAttribute('data-jaam-added') === '1') {
				window.location.href = cfg.cartUrl || '/cart';
				return;
			}
			addCart(parseInt(add.getAttribute('data-jaam-add-to-cart'), 10) || 0, add);
		}
	});

	/* ---------------- راه‌اندازی ---------------- */
	var api = {
		ready: readyPromise,
		getState: snapshot,
		toggleFavorite: toggleFavorite,
		toggleCompare: toggleCompare,
		addCart: addCart,
		changeQuantity: changeQuantity,
		removeCart: removeCart,
		clearCart: clearCart,
		clearCompare: clearCompare,
		ensureProduct: ensureProduct,
		fa: fa,
		normalizeSearch: normalizeSearch
	};
	window.JaamStore = api;

	function finish() {
		ready = true;
		cacheFromState();
		emit();
		resolveReady(api);
	}

	(function restore() {
		var local = readLocal();
		if (local) {
			state = local;
			cacheFromState();
			syncButtons();
			renderTray();
		}
		if (!cfg.stateUrl) {
			finish();
			return;
		}
		window.fetch(cfg.stateUrl, { cache: 'no-store', credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!touched && res && validData(res.data)) {
					state = res.data;
				}
			})
			.catch(function () { /* localStorage fallback */ })
			.then(finish);
	})();
})();
