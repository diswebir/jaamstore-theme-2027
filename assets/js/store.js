/**
 * jaamstore — هستهٔ State سمت کلاینت (فاز ۶).
 *
 * دو لایه: `localStorage` (بلافاصله) + `POST/GET /jaamstore/v1/state`
 * (با debounce ۱۸۰ms)؛ توست‌های فارسی ۲.۲۵ ثانیه، بج‌های سراسری از طریق
 * `JaamNav.setCounts` و وضعیت دکمه‌های کارت‌ها با `aria-pressed`.
 * رویداد سراسری: `jaam:state` روی `document`.
 */
(function () {
	'use strict';

	var STORAGE_KEY = 'jaam-store-v1';
	var MAX_FAVORITES = 100;
	var MAX_COMPARE = 4;
	var MAX_QTY = 20;

	var empty = { favorites: [], compare: [], cart: [] };
	var state = clone(empty);
	var ready = false;
	var touched = false;
	var saveTimer = null;

	function clone(value) {
		return JSON.parse(JSON.stringify(value));
	}

	function fa(value) {
		return String(value).replace(/[0-9]/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(d));
		});
	}

	function valid(value) {
		return (
			!!value &&
			typeof value === 'object' &&
			Array.isArray(value.favorites) &&
			Array.isArray(value.compare) &&
			Array.isArray(value.cart)
		);
	}

	function toast(message) {
		if (window.JaamStore && typeof window.JaamStore.toast === 'function') {
			window.JaamStore.toast(message);
		}
	}

	/* —————————————————————— بازیابی و ذخیره —————————————————————— */

	function restore() {
		var local = null;
		try {
			var cached = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
			if (valid(cached)) local = cached;
		} catch (e) {
			/* مرورگر ممکن است storage را مسدود کرده باشد. */
		}
		if (local) state = local;
		renderAll();

		var timer = setTimeout(function () {
			if (request && request.abort) request.abort();
		}, 3500);
		var request = null;
		try {
			request = fetch('/wp-json/jaamstore/v1/state', { cache: 'no-store' });
		} catch (e) {
			request = null;
		}
		if (!request || typeof request.then !== 'function') {
			clearTimeout(timer);
			finishReady();
			return;
		}
		request
			.then(function (r) {
				return r.ok ? r.json() : null;
			})
			.then(function (body) {
				clearTimeout(timer);
				if (!touched && body && valid(body.data)) state = body.data;
				finishReady();
				renderAll();
			})
			.catch(function () {
				clearTimeout(timer);
				finishReady();
			});
	}

	function finishReady() {
		ready = true;
		window.JaamStore = window.JaamStore || {};
		window.JaamStore.ready = true;
	}

	function persist() {
		try {
			localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
		} catch (e) {
			/* بی‌صدا */
		}
		if (saveTimer) clearTimeout(saveTimer);
		saveTimer = setTimeout(function () {
			var payload = {
				favorites: state.favorites.map(function (p) {
					return p.id;
				}),
				compare: state.compare.map(function (p) {
					return p.id;
				}),
				cart: state.cart.map(function (line) {
					return { id: line.product.id, quantity: line.quantity };
				}),
			};
			try {
				fetch('/wp-json/jaamstore/v1/state', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify(payload),
				});
			} catch (e) {
				/* بی‌صدا — کش محلی معتبر می‌ماند */
			}
		}, 180);
	}

	/* —————————————————————— عملیات —————————————————————— */

	function change(transform, message) {
		touched = true;
		state = transform(state);
		persist();
		renderAll();
		if (message) toast(message);
	}

	function inList(list, id) {
		return list.some(function (p) {
			return p.id === id;
		});
	}

	function canOrder(product) {
		return !!product && product.status === 'buy';
	}

	function toggleFavorite(product) {
		if (!product || !product.id) return;
		var exists = inList(state.favorites, product.id);
		if (!exists && state.favorites.length >= MAX_FAVORITES) {
			toast('لیست علاقه‌مندی‌ها پر است');
			return;
		}
		change(
			function (old) {
				return Object.assign({}, old, {
					favorites: exists
						? old.favorites.filter(function (p) {
								return p.id !== product.id;
						  })
						: old.favorites.concat([product]),
				});
			},
			exists ? 'از علاقه‌مندی‌ها حذف شد' : 'به علاقه‌مندی‌ها اضافه شد'
		);
	}

	function toggleCompare(product) {
		if (!product || !product.id) return;
		var exists = inList(state.compare, product.id);
		if (!exists && state.compare.length >= MAX_COMPARE) {
			toast('حداکثر ۴ محصول قابل مقایسه است');
			return;
		}
		change(
			function (old) {
				return Object.assign({}, old, {
					compare: exists
						? old.compare.filter(function (p) {
								return p.id !== product.id;
						  })
						: old.compare.concat([product]),
				});
			},
			exists ? 'از مقایسه حذف شد' : 'به مقایسه اضافه شد'
		);
	}

	function addCart(product) {
		if (!product || !product.id) return;
		if (!canOrder(product)) {
			toast('برای این کالا موجودی را استعلام کنید');
			return;
		}
		var exists = state.cart.some(function (line) {
			return line.product.id === product.id;
		});
		if (exists) {
			toast('این کالا در سبد شما هست');
			return;
		}
		change(
			function (old) {
				return Object.assign({}, old, {
					cart: old.cart.concat([{ product: product, quantity: 1 }]),
				});
			},
			'به سبد خرید اضافه شد'
		);
	}

	function changeQuantity(id, amount) {
		change(function (old) {
			return Object.assign({}, old, {
				cart: old.cart.map(function (line) {
					if (line.product.id !== id) return line;
					var qty = Math.max(1, Math.min(MAX_QTY, line.quantity + amount));
					return { product: line.product, quantity: qty };
				}),
			});
		});
	}

	function removeCart(id) {
		change(
			function (old) {
				return Object.assign({}, old, {
					cart: old.cart.filter(function (line) {
						return line.product.id !== id;
					}),
				});
			},
			'از سبد خرید حذف شد'
		);
	}

	function clearCart() {
		change(function (old) {
			return Object.assign({}, old, { cart: [] });
		});
	}

	function clearCompare() {
		change(function (old) {
			return Object.assign({}, old, { compare: [] });
		});
	}

	function clearFavorites() {
		change(function (old) {
			return Object.assign({}, old, { favorites: [] });
		});
	}

	/* —————————————————————— رندر و رویدادها —————————————————————— */

	function cartCount() {
		return state.cart.reduce(function (sum, line) {
			return sum + line.quantity;
		}, 0);
	}

	function emit() {
		window.JaamStore = window.JaamStore || {};
		window.JaamStore.state = state;
		if (window.JaamNav && typeof window.JaamNav.setCounts === 'function') {
			window.JaamNav.setCounts({
				favorites: state.favorites.length,
				compare: state.compare.length,
				cart: cartCount(),
			});
		}
		document.dispatchEvent(new CustomEvent('jaam:state', { detail: state }));
		syncButtons();
	}

	function syncButtons() {
		['favorite', 'compare'].forEach(function (kind) {
			var list = 'favorite' === kind ? state.favorites : state.compare;
			document.querySelectorAll('[data-' + kind + '][data-product-id]').forEach(function (btn) {
				var id = Number(btn.getAttribute('data-product-id')) || 0;
				btn.setAttribute('aria-pressed', inList(list, id) ? 'true' : 'false');
			});
		});
	}

	function renderAll() {
		emit();
	}

	/* —————————————————————— قرارداد عمومی —————————————————————— */

	window.JaamStore = window.JaamStore || {};
	Object.assign(window.JaamStore, {
		state: state,
		isReady: function () {
			return ready;
		},
		subscribe: function (listener) {
			document.addEventListener('jaam:state', function (event) {
				listener(event.detail);
			});
			listener(state);
			return function () {};
		},
		setState: function (next) {
			// فقط برای همگام‌سازی داخلی ماژول‌ها.
			state = next;
			renderAll();
		},
		toggleFavorite: toggleFavorite,
		toggleCompare: toggleCompare,
		addCart: addCart,
		changeQuantity: changeQuantity,
		removeCart: removeCart,
		clearCart: clearCart,
		clearCompare: clearCompare,
		clearFavorites: clearFavorites,
		canOrder: canOrder,
		cartCount: cartCount,
		fa: fa,
	});

	function boot() {
		// دکمه‌های علاقه/مقایسه روی کارت‌ها (بدون رفرش).
		document.addEventListener('click', function (event) {
			var favBtn = event.target.closest && event.target.closest('[data-favorite][data-product-id]');
			if (favBtn) {
				event.preventDefault();
				var product = productFromDom(favBtn);
				if (product) toggleFavorite(product);
				return;
			}
			var cmpBtn = event.target.closest && event.target.closest('[data-compare][data-product-id]');
			if (cmpBtn) {
				event.preventDefault();
				var cmpProduct = productFromDom(cmpBtn);
				if (cmpProduct) toggleCompare(cmpProduct);
				return;
			}
			var cartLink = event.target.closest && event.target.closest('[data-add-cart][data-product-id]');
			if (cartLink) {
				event.preventDefault();
				var cartProduct = productFromDom(cartLink);
				if (cartProduct) addCart(cartProduct);
			}
		});
		restore();
	}

	/**
	 * خواندن DTO جاسازی‌شده در کارت (`script.product-json`).
	 */
	function productFromDom(node) {
		var host = node.closest('article, tr, [data-product-host]');
		if (!host) return null;
		var script = host.querySelector('script.product-json');
		if (!script) return null;
		try {
			var dto = JSON.parse(script.textContent);
			return dto && dto.id ? dto : null;
		} catch (e) {
			return null;
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
