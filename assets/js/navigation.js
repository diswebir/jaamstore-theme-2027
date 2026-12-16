/**
 * jaamstore — ناوبری سراسری: جستجوی زنده، مگامنو دسکتاپ، دراور موبایل، بج‌ها
 *
 * رفتار منطبق بر رفرنس (navigation.tsx):
 *  - جستجو: فوکوس با `/`، debounce ۱۸۰ms + AbortController، وضعیت‌های کامل.
 *  - مگامنو: hover-intent 165/115ms، تعویض ریل 140ms، خروج 220ms، قفل کلیک،
 *    Escape/کلیک بیرون/اسکرول/resize، کیبورد کامل.
 *  - دراور: آکاردئون، بستن با کلیک لینک؛ back-top؛ بج‌ها با JaamNav.setCounts().
 *
 * @package JaamStore
 */
(function () {
	'use strict';

	var cfg = window.JaamNav || {};
	var i18n = cfg.i18n || {};
	var FA = '۰۱۲۳۴۵۶۷۸۹';

	function fa(value) {
		return String(value).replace(/[0-9]/g, function (d) {
			return FA[Number(d)];
		});
	}
	function $(sel, root) {
		return (root || document).querySelector(sel);
	}
	function $$(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}
	function esc(value) {
		var div = document.createElement('div');
		div.textContent = value == null ? '' : String(value);
		return div.innerHTML;
	}
	function svg(paths, size, extraClass) {
		return (
			'<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size +
			'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
			'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' +
			(extraClass ? ' class="' + extraClass + '"' : '') + '>' + paths + '</svg>'
		);
	}

	var ICON = {
		loader: '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>',
		refresh: '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>' +
			'<path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>',
		search: '<path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/>',
		chevronLeft: '<path d="m15 18-6-6 6-6"/>',
		arrowLeft: '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
		arrowUpLeft: '<path d="M7 17V7h10"/><path d="M17 17 7 7"/>',
		cornerDownLeft: '<path d="M20 4v7a4 4 0 0 1-4 4H4"/><path d="m9 10-5 5 5 5"/>'
	};

	var priceFmt = (function () {
		try {
			return new Intl.NumberFormat('fa-IR');
		} catch (e) {
			return null;
		}
	})();
	function formatPrice(value) {
		if (priceFmt) {
			return priceFmt.format(value);
		}
		return fa(String(Math.round(value)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));
	}

	/* ==================================================================
	   ۱) جستجوی زندهٔ هدر
	   ================================================================== */
	function initSearch() {
		var wrap = $('[data-search]');
		if (!wrap) return;

		var form = $('[data-search-form]', wrap);
		var input = $('[data-search-input]', wrap);
		var panel = $('[data-search-panel]', wrap);
		var kbd = $('[data-search-kbd]', wrap);
		var clearBtn = $('[data-search-clear]', wrap);
		if (!form || !input || !panel) return;

		var emptyBox = $('[data-search-empty]', panel);
		var liveBox = $('[data-search-live]', panel);
		var catsBox = $('[data-search-cats]', liveBox);
		var stateBox = $('[data-search-state]', liveBox);
		var itemsBox = $('[data-search-items]', liveBox);
		var allLink = $('[data-search-all]', liveBox);
		var totalSpan = $('[data-search-total]', liveBox);

		var isOpen = false;
		var debounce = null;
		var controller = null;
		var lastQuery = '';

		function setOpen(value) {
			isOpen = !!value;
			wrap.classList.toggle('is-open', isOpen);
			panel.hidden = !isOpen;
			if (kbd) kbd.hidden = isOpen;
			if (clearBtn) clearBtn.hidden = !isOpen;
			input.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
			if (!isOpen) resetToEmpty();
		}

		function resetToEmpty() {
			if (emptyBox) emptyBox.hidden = false;
			if (liveBox) liveBox.hidden = true;
			if (allLink) allLink.hidden = true;
			if (stateBox) stateBox.innerHTML = '';
			if (itemsBox) itemsBox.innerHTML = '';
			if (catsBox) {
				catsBox.innerHTML = '';
				catsBox.hidden = true;
			}
		}

		function showLive() {
			if (emptyBox) emptyBox.hidden = true;
			if (liveBox) liveBox.hidden = false;
		}

		function renderState(kind, query) {
			if (!stateBox) return;
			if (kind === 'loading') {
				stateBox.innerHTML =
					'<p class="lookup-state" role="status">' +
					svg(ICON.loader, 18, 'spin') + ' ' + esc(i18n.searching || 'در حال جستجو…') +
					'</p>';
			} else if (kind === 'error') {
				stateBox.innerHTML =
					'<button type="button" class="lookup-state" data-search-retry>' +
					svg(ICON.refresh, 18) + ' ' + esc(i18n.retry || 'تلاش دوباره') +
					'</button>';
				var retry = $('[data-search-retry]', stateBox);
				if (retry) {
					retry.addEventListener('click', function () {
						run(query);
					});
				}
			} else if (kind === 'empty') {
				stateBox.innerHTML =
					'<div class="lookup-state">' +
					svg(ICON.search, 17) + ' ' +
					esc(i18n.notFound || 'نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.') +
					'</div>';
			} else {
				stateBox.innerHTML = '';
			}
		}

		function productHTML(product) {
			var image = product.image && product.image.url ? product.image.url : '';
			var caption = [product.storage ? fa(product.storage) + ' گیگابایت' : '',
				product.ram ? 'رم ' + fa(product.ram) + ' گیگابایت' : '']
				.filter(Boolean).join('  |  ');
			var priceLabel;
			if (product.status === 'buy') {
				priceLabel = formatPrice(product.price) + ' ' + (i18n.toman || 'تومان');
			} else if (product.status === 'inquiry') {
				priceLabel = i18n.inquiry || 'استعلام قیمت';
			} else {
				priceLabel = i18n.out || 'ناموجود';
			}

			return (
				'<a class="lookup-item" href="' + esc(product.url || (cfg.shopUrl || '/')) + '">' +
				(image ? '<img src="' + esc(image) + '" alt="" width="54" height="54" loading="lazy">' : '') +
				'<span class="lookup-text">' +
				'<b>' + esc(product.short_name || product.name || '') + '</b>' +
				(caption ? '<small>' + esc(caption) + '</small>' : '') +
				'</span>' +
				'<span class="lookup-price">' + esc(priceLabel) + '</span>' +
				'</a>'
			);
		}

		function render(data, query) {
			var categories = (data.categories || []).slice(0, 3);
			if (catsBox) {
				catsBox.innerHTML = categories
					.map(function (cat) {
						return '<a href="' + esc(cat.url || '#') + '">' +
							esc(cat.name) + svg(ICON.chevronLeft, 15) + '</a>';
					})
					.join('');
				catsBox.hidden = categories.length === 0;
			}

			var total = Number(data.total || 0);
			if (!total) {
				if (itemsBox) itemsBox.innerHTML = '';
				renderState('empty');
				if (allLink) allLink.hidden = true;
				return;
			}

			renderState(null);
			if (itemsBox) {
				itemsBox.innerHTML = (data.products || []).slice(0, 5).map(productHTML).join('');
			}
			if (totalSpan) totalSpan.textContent = fa(total);
			if (allLink) {
				allLink.href = (cfg.shopUrl || '/shop') + '?q=' + encodeURIComponent(query);
				allLink.hidden = false;
			}
		}

		function run(query) {
			if (controller) controller.abort();
			controller = typeof AbortController === 'function' ? new AbortController() : null;
			lastQuery = query;
			showLive();
			renderState('loading');

			var url = (cfg.rest || '') + '?q=' + encodeURIComponent(query) + '&limit=5';
			var options = controller ? { signal: controller.signal, headers: { Accept: 'application/json' } } : {};

			fetch(url, options)
				.then(function (response) {
					if (!response.ok) throw new Error('http');
					return response.json();
				})
				.then(function (data) {
					if (query !== lastQuery) return;
					render(data, query);
				})
				.catch(function (err) {
					if (err && err.name === 'AbortError') return;
					if (query !== lastQuery) return;
					renderState('error', query);
				});
		}

		function schedule(value) {
			clearTimeout(debounce);
			var text = String(value || '').trim();
			if (!text) {
				lastQuery = '';
				if (controller) controller.abort();
				resetToEmpty();
				return;
			}
			debounce = setTimeout(function () {
				run(text);
			}, 180);
		}

		input.addEventListener('focus', function () {
			setOpen(true);
		});
		input.addEventListener('click', function () {
			setOpen(true);
		});
		input.addEventListener('input', function () {
			setOpen(true);
			schedule(input.value);
		});

		if (clearBtn) {
			clearBtn.addEventListener('click', function () {
				if (input.value) {
					input.value = '';
					input.focus();
					schedule('');
				} else {
					setOpen(false);
					input.blur();
				}
			});
		}

		// چرخش چرخشی با کلیدهای جهت‌دار بین ورودی و نتایج.
		wrap.addEventListener('keydown', function (event) {
			if (!isOpen || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) return;
			var targets = [input].concat(
				$$('a, button', panel).filter(function (el) {
					return !el.hidden && el.offsetParent !== null;
				})
			);
			var index = targets.indexOf(document.activeElement);
			if (index === -1) index = event.key === 'ArrowDown' ? -1 : 0;
			event.preventDefault();
			var next = (index + (event.key === 'ArrowDown' ? 1 : -1) + targets.length) % targets.length;
			if (targets[next]) targets[next].focus();
		});

		// بستن با Escape و کلیک/فوکوس بیرون.
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && isOpen) {
				setOpen(false);
				input.blur();
			}
		});
		document.addEventListener('pointerdown', function (event) {
			if (isOpen && !wrap.contains(event.target)) setOpen(false);
		});
		document.addEventListener('focusin', function (event) {
			if (isOpen && !wrap.contains(event.target)) setOpen(false);
		});

		// فرم بدون JS هم کار می‌کند (GET به /shop?q=)؛ فقط حالت باز را می‌بندیم.
		form.addEventListener('submit', function () {
			setOpen(false);
		});
	}

	/* ==================================================================
	   ۲) مگامنوی دسکتاپ (hover-intent + کیبورد + قفل)
	   ================================================================== */
	function initMega() {
		var nav = $('[data-megamenu]');
		if (!nav) return;

		var shade = $('[data-mega-shade]');
		var container = $('[data-mega-container]', nav);
		var panel = $('[data-mega-panel]', nav);
		var triggers = $$('[data-mega-trigger]', nav);
		var sections = $$('[data-mega-section]', nav);
		var contents = panel ? $$('[data-group]', panel) : [];
		if (!container || !panel) return;

		var trigger = '';
		var section = contents.length ? contents[0].getAttribute('data-group') : '';
		var locked = false;
		var timer = null;
		var lastButton = null;

		function clear() {
			if (timer) {
				clearTimeout(timer);
				timer = null;
			}
		}

		function setSection(id) {
			if (!id) return;
			section = id;
			sections.forEach(function (button) {
				var active = button.getAttribute('data-mega-section') === id;
				button.classList.toggle('chosen', active);
				button.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
			contents.forEach(function (content) {
				content.hidden = content.getAttribute('data-group') !== id;
			});
		}

		function setTrigger(id) {
			trigger = id || '';
			var open = !!trigger;
			container.hidden = !open;
			if (shade) shade.hidden = !open;
			triggers.forEach(function (button) {
				button.setAttribute(
					'aria-expanded',
					button.getAttribute('data-mega-trigger') === trigger ? 'true' : 'false'
				);
			});
		}

		function close() {
			clear();
			locked = false;
			setTrigger('');
		}

		function reveal(id, button, pin) {
			clear();
			if (button) lastButton = button;
			locked = !!pin;
			setTrigger(id);
			var active = document.activeElement;
			if (active && active.closest && active.closest('.header-search') && active.blur) {
				active.blur();
			}
			setSection(id === 'all' ? section : id);
		}

		function enter(event, id, button) {
			clear();
			if (event.pointerType && event.pointerType !== 'mouse') return;
			if (id === trigger) return;
			var active = document.activeElement;
			if (active && active.closest && active.closest('.header-search')) return;
			var delay = trigger ? 115 : 165;
			timer = setTimeout(function () {
				reveal(id, button, false);
			}, delay);
		}

		function leave() {
			clear();
			if (!locked) {
				timer = setTimeout(close, 220);
			}
		}

		triggers.forEach(function (button) {
			var id = button.getAttribute('data-mega-trigger');
			button.addEventListener('pointerenter', function (event) {
				enter(event, id, button);
			});
			button.addEventListener('pointerleave', clear);
			button.addEventListener('click', function () {
				if (locked && trigger === id) {
					close();
					return;
				}
				reveal(id, button, true);
			});
			button.addEventListener('keydown', function (event) {
				if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					reveal(id, button, true);
					requestAnimationFrame(function () {
						var chosen = $('.mega-rail .chosen', panel);
						if (chosen) chosen.focus();
					});
				}
			});
		});

		// هدر ریل: تعویض گروه با ۱۴۰ms تاخیر موشی.
		sections.forEach(function (button) {
			button.addEventListener('pointerenter', function (event) {
				clear();
				if (event.pointerType && event.pointerType !== 'mouse') return;
				timer = setTimeout(function () {
					setSection(button.getAttribute('data-mega-section'));
				}, 140);
			});
			button.addEventListener('pointerleave', clear);
			button.addEventListener('click', function () {
				clear();
				locked = true;
				setSection(button.getAttribute('data-mega-section'));
			});
			button.addEventListener('keydown', function (event) {
				if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
				var sibling = event.key === 'ArrowDown'
					? button.nextElementSibling
					: button.previousElementSibling;
				if (sibling && sibling.tagName === 'BUTTON') {
					event.preventDefault();
					sibling.focus();
					sibling.click();
				}
			});
		});

		// کیبورد: چپ از ریل به هدینگ، راست از محتوا به ریل.
		panel.addEventListener('keydown', function (event) {
			var target = event.target;
			if (!target || !target.closest) return;
			if (event.key === 'ArrowLeft' && target.closest('.mega-rail')) {
				event.preventDefault();
				var heading = $('.mega-heading a', panel);
				if (heading) heading.focus();
			} else if (event.key === 'ArrowRight' && target.closest('.mega-content')) {
				event.preventDefault();
				var chosen = $('.mega-rail .chosen', panel);
				if (chosen) chosen.focus();
			}
		});

		var closeButton = $('[data-mega-close]', panel);
		if (closeButton) closeButton.addEventListener('click', close);

		// لینک داخل پنل می‌بنددش.
		nav.addEventListener('click', function (event) {
			if (event.target.closest && event.target.closest('a')) close();
		});

		// ترک نوار با موشی → بستن پس از ۲۲۰ms (مگر قفل).
		nav.addEventListener('pointerleave', leave);
		nav.addEventListener('pointerenter', clear);
		if (container) {
			container.addEventListener('pointerenter', clear);
		}

		document.addEventListener('pointerdown', function (event) {
			if (trigger && !nav.contains(event.target)) close();
		});
		document.addEventListener('focusin', function (event) {
			if (trigger && !nav.contains(event.target)) close();
		});
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && trigger) {
				close();
				if (lastButton) lastButton.focus();
			}
		});
		window.addEventListener('resize', function () {
			if (window.innerWidth < 960) close();
		});
		window.addEventListener(
			'scroll',
			function () {
				if (!trigger) return;
				var bottom = nav.getBoundingClientRect().bottom;
				if (bottom < 16 && !panel.querySelector('.mega-menu:focus-within')) close();
			},
			{ passive: true }
		);
	}

	/* ==================================================================
	   ۳) دراور موبایل، بک‌تاپ و بج‌ها
	   ================================================================== */
	function initDrawer() {
		$$('[data-drawer-toggle]').forEach(function (button) {
			button.addEventListener('click', function () {
				var expanded = button.getAttribute('aria-expanded') === 'true';
				button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
				var child = button.nextElementSibling;
				if (child) child.hidden = expanded;
			});
		});

		var drawer = document.getElementById('jaam-phone-drawer');
		if (drawer) {
			drawer.addEventListener('click', function (event) {
				if (event.target.closest && event.target.closest('a') && typeof drawer.close === 'function') {
					drawer.close();
				}
			});
		}
	}

	function initMisc() {
		var backTop = $('[data-back-top]');
		if (backTop) {
			backTop.addEventListener('click', function () {
				window.scrollTo({ top: 0, behavior: 'smooth' });
			});
		}

		// API به‌روزرسانی بج‌ها برای store.js (فاز ۶).
		window.JaamNav = cfg;
		window.JaamNav.setCounts = function (counts) {
			if (!counts) return;
			Object.keys(counts).forEach(function (key) {
				var value = Number(counts[key]) || 0;
				$$('[data-count="' + key + '"]').forEach(function (badge) {
					// بج سبد خرید همیشه نمایان است (مثل رفرنس).
					if (value > 0 || key === 'cart') {
						badge.textContent = fa(value);
						badge.hidden = false;
					} else {
						badge.textContent = '';
						badge.hidden = true;
					}
				});
			});
		};
	}

	function boot() {
		initSearch();
		initMega();
		initDrawer();
		initMisc();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
