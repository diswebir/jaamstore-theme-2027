/**
 * jaamstore — صفحهٔ مقایسه و نوار شناور (فاز ۶).
 *
 * - نمایش/مخفی‌سازی `.compare-tray` و `.tray-mini` بر اساس state.
 * - حالت شروع `.compare-start` در مقابل جدول تطبیقی `ComparisonBoard`.
 * - مودال انتخابگر `ComparePicker`: جستجوی زندهٔ `/jaamstore/v1/catalog`
 *   با فیلتر دسته‌های مادر و صفحه‌بندی ۲۰تایی.
 * - سوییچ «فقط تفاوت‌ها»، جستجوی آنی در مشخصات و برچسب «کمترین قیمت».
 */
(function () {
	'use strict';

	var store = null;

	function fa(value) {
		return String(value).replace(/[0-9]/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(d));
		});
	}

	function norm(value) {
		return String(value == null ? '' : value)
			.replace(/[۰-۹]/g, function (d) {
				return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
			})
			.replace(/[٠-٩]/g, function (d) {
				return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d));
			})
			.replace(/\s+/g, ' ')
			.trim()
			.toLowerCase();
	}

	function money(amount) {
		return fa(
			String(Math.round(Number(amount) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')
		);
	}

	function shortName(product) {
		return product.short_name || product.name || '';
	}

	function caption(product) {
		return product.caption || '';
	}

	function priceLabel(product) {
		var price = Number(product.price) || 0;
		if (!price) return '—';
		return money(price) + ' تومان';
	}

	function canOrder(product) {
		return !!product && product.status === 'buy';
	}

	/* ——————————————————— نوار شناور مقایسه ——————————————————— */

	var trayPaths = /^\/$|^\/(shop|brand|product-category|wishlist|daily-price)(\/|$)/;

	function renderTray() {
		var tray = document.querySelector('[data-compare-tray]');
		var mini = document.querySelector('[data-tray-mini]');
		if (!tray || !mini || !store) return;

		var compare = store.state.compare || [];
		var path = decodeURIComponent(window.location.pathname.replace(/\/+$/, '') || '/');
		var allowed = trayPaths.test(path) || /لیست-علاقه/.test(path);

		if (!compare.length || !allowed) {
			tray.hidden = true;
			mini.hidden = true;
			document.body.classList.remove('tray-open');
			return;
		}

		if (tray.dataset.collapsed === '1') {
			tray.hidden = true;
			mini.hidden = false;
			mini.querySelector('[data-tray-mini-label]').textContent = 'مقایسه (' + fa(compare.length) + ')';
			return;
		}

		mini.hidden = true;
		tray.hidden = false;

		tray.querySelector('[data-tray-count]').textContent = fa(compare.length) + ' از ۴ محصول';

		var box = tray.querySelector('[data-tray-products]');
		box.innerHTML = '';
		compare.forEach(function (product) {
			var item = document.createElement('div');
			var img = document.createElement('img');
			img.src = (product.image && product.image.url) || '';
			img.alt = '';
			var span = document.createElement('span');
			span.textContent = shortName(product);
			var remove = document.createElement('button');
			remove.type = 'button';
			remove.setAttribute('aria-label', 'حذف ' + shortName(product));
			remove.innerHTML =
				'<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
			remove.addEventListener('click', function () {
				store.toggleCompare(product);
			});
			item.appendChild(img);
			item.appendChild(span);
			item.appendChild(remove);
			box.appendChild(item);
		});
	}

	function initTray() {
		var collapse = document.querySelector('[data-tray-collapse]');
		var mini = document.querySelector('[data-tray-mini]');
		var clear = document.querySelector('[data-tray-clear]');
		if (collapse) {
			collapse.addEventListener('click', function () {
				var tray = document.querySelector('[data-compare-tray]');
				if (tray) tray.dataset.collapsed = '1';
				renderTray();
			});
		}
		if (mini) {
			mini.addEventListener('click', function () {
				var tray = document.querySelector('[data-compare-tray]');
				if (tray) delete tray.dataset.collapsed;
				renderTray();
			});
		}
		if (clear) {
			clear.addEventListener('click', function () {
				if (store) store.clearCompare();
			});
		}
	}

	/* ——————————————————— صفحهٔ مقایسه ——————————————————— */

	function boardGroups(products) {
		var groups = [];
		var general = { name: 'اطلاعات کلی', keys: ['برند', 'قیمت ثبت‌شده', 'مدل و ظرفیت'] };
		groups.push(general);

		// اجتماع گروه‌های spec_groups محصولات (ترتیب اولین ظهور).
		var index = {};
		products.forEach(function (product) {
			(product.spec_groups || []).forEach(function (group) {
				var name = group.name || '';
				if (!name) return;
				if (!index[name]) {
					index[name] = { name: name, keys: [], _seen: {} };
					groups.push(index[name]);
				}
				(group.rows || []).forEach(function (row) {
					var key = Array.isArray(row) ? row[0] : row && row.key;
					if (key && !index[name]._seen[key]) {
						index[name]._seen[key] = true;
						index[name].keys.push(key);
					}
				});
			});
		});
		return groups;
	}

	function boardValue(product, key) {
		if (key === 'برند') return product.brand || '—';
		if (key === 'قیمت ثبت‌شده') return priceLabel(product);
		if (key === 'مدل و ظرفیت') return caption(product) || '—';
		var specs = product.specs || {};
		return specs[key] ? fa(specs[key]) : '—';
	}

	function renderBoard() {
		var host = document.querySelector('[data-compare-board]');
		var start = document.querySelector('[data-compare-start]');
		var suggest = document.querySelector('[data-compare-suggest]');
		var actions = document.querySelector('[data-compare-actions]');
		if (!host || !store) return;

		var products = store.state.compare || [];

		// دکمه‌های سربرگ.
		if (actions) {
			actions.hidden = !products.length;
			actions.innerHTML = '';
			if (products.length) {
				var clearBtn = document.createElement('button');
				clearBtn.type = 'button';
				clearBtn.className = 'text-action';
				clearBtn.innerHTML =
					'<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> پاک کردن همه';
				clearBtn.addEventListener('click', function () {
					store.clearCompare();
				});
				actions.appendChild(clearBtn);
				if (products.length < 4) {
					var addBtn = document.createElement('button');
					addBtn.type = 'button';
					addBtn.className = 'button yellow';
					addBtn.setAttribute('data-modal-open', 'jaam-compare-picker');
					addBtn.innerHTML =
						'<svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg> افزودن محصول';
					actions.appendChild(addBtn);
				}
			}
		}

		if (start) start.hidden = products.length > 0;
		if (suggest) suggest.hidden = products.length > 1;

		if (!products.length) {
			host.hidden = true;
			host.innerHTML = '';
			return;
		}

		host.hidden = false;
		var onlyDiff = host.dataset.onlyDiff === '1';
		var search = host.dataset.search || '';

		var filtered = boardGroups(products)
			.map(function (group) {
				return {
					name: group.name,
					keys: group.keys.filter(function (key) {
						var differs =
							!onlyDiff ||
							products.length < 2 ||
							products.map(function (p) {
								return norm(boardValue(p, key));
							}).filter(function (v, i, arr) {
								return arr.indexOf(v) === i;
							}).length > 1;
						var haystack = norm(group.name + ' ' + key);
						return differs && (!search || haystack.indexOf(norm(search)) !== -1);
					}),
				};
			})
			.filter(function (group) {
				return group.keys.length;
			});

		var buyable = products.filter(canOrder).map(function (p) {
			return Number(p.price) || 0;
		}).filter(function (p) {
			return p > 0;
		});
		var minPrice = buyable.length ? Math.min.apply(null, buyable) : 0;
		var hasLowerRival = buyable.length > 1;

		var totalKeys = filtered.reduce(function (n, g) {
			return n + g.keys.length;
		}, 0);

		var html = '';
		html +=
			'<div class="comparison-controls">' +
			'<label class="toggle-line"><span>فقط تفاوت‌ها</span>' +
			'<input type="checkbox" role="switch" data-board-diff ' +
			(onlyDiff ? 'checked ' : '') +
			(products.length < 2 ? 'disabled ' : '') +
			'/></label>' +
			'<label class="input-search">' +
			'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.34-4.34"/></svg>' +
			'<input type="search" data-board-search placeholder="جستجو در مشخصات" aria-label="جستجو در مشخصات" value="' +
			String(search).replace(/"/g, '&quot;') +
			'"></label></div>';

		if (products.length > 2) {
			html +=
				'<p class="swipe-help"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 7-5 5 5 5"/><path d="m15 7 5 5-5 5"/></svg> برای مشاهده سایر محصولات، جدول را به طرفین بکشید.</p>';
		}

		html += '<div class="comparison-board" tabindex="0" aria-label="جدول مقایسه محصولات">';
		html += '<div class="compare-table cols-' + products.length + '" style="--cols:' + products.length + '">';

		// سربرگ: مقدمه + کارت محصولات.
		html += '<div class="compare-intro comp-line"><div class="comparison-key">' +
			'<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>' +
			'<strong>مقایسه ' + fa(products.length) + ' محصول</strong>' +
			'<small>' + fa(totalKeys) + ' ویژگی</small></div>';

		products.forEach(function (product) {
			html += '<div class="compare-product">';
			html +=
				'<button type="button" class="icon-button" data-board-remove="' +
				product.id +
				'" aria-label="حذف ' +
				shortName(product) +
				' از مقایسه">' +
				'<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>';
			html += '<a href="' + product.url + '">';
			html += '<img src="' + ((product.image && product.image.url) || '') + '" alt="" loading="lazy">';
			html += '<strong>' + shortName(product) + '</strong>';
			html += '<small>' + priceLabel(product) + '</small></a></div>';
		});
		html += '</div>';

		// گروه‌ها.
		filtered.forEach(function (group) {
			html += '<details class="compare-group" open><summary><span>' + group.name +
				'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></span></summary>';
			group.keys.forEach(function (key) {
				html += '<div class="compare-spec comp-line' + (onlyDiff ? ' show-diff' : '') + '">' +
					'<div class="comparison-key"><span>' + key + '</span></div>';
				products.forEach(function (product) {
					var value = boardValue(product, key);
					var lowest =
						key === 'قیمت ثبت‌شده' &&
						canOrder(product) &&
						minPrice > 0 &&
						(Number(product.price) || 0) === minPrice &&
						hasLowerRival;
					html += '<div class="compare-value"><bdi>' + value + '</bdi>' +
						(lowest ? '<small>کمترین قیمت</small>' : '') + '</div>';
				});
				html += '</div>';
			});
			html += '</details>';
		});

		html += '</div>';
		if (!filtered.length) {
			html += '<p class="lookup-state">ویژگی مطابق این فیلتر پیدا نشد. <button type="button" class="text-action" data-board-reset>حذف فیلترها</button></p>';
		}
		html += '</div>';
		html += '<p class="catalog-note">خط تیره نشان می‌دهد که اطلاعات این ویژگی ثبت نشده است. قیمت‌ها آرشیوی‌اند و نیاز به استعلام دارند.</p>';

		host.innerHTML = html;

		var diffInput = host.querySelector('[data-board-diff]');
		if (diffInput) {
			diffInput.addEventListener('change', function () {
				host.dataset.onlyDiff = diffInput.checked ? '1' : '';
				renderBoard();
			});
		}
		var searchInput = host.querySelector('[data-board-search]');
		if (searchInput) {
			searchInput.addEventListener('input', function () {
				host.dataset.search = searchInput.value;
				var pos = searchInput.selectionStart;
				renderBoard();
				var again = host.querySelector('[data-board-search]');
				if (again) {
					again.focus();
					try {
						again.setSelectionRange(pos, pos);
					} catch (e) {
						/* ناخوانا */
					}
				}
			});
		}
		host.querySelectorAll('[data-board-remove]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var id = Number(btn.getAttribute('data-board-remove')) || 0;
				var target = (store.state.compare || []).filter(function (p) {
					return p.id === id;
				})[0];
				if (target) store.toggleCompare(target);
			});
		});
		var reset = host.querySelector('[data-board-reset]');
		if (reset) {
			reset.addEventListener('click', function () {
				host.dataset.onlyDiff = '';
				host.dataset.search = '';
				renderBoard();
			});
		}
	}

	/* ——————————————————— مودال انتخابگر ——————————————————— */

	var picker = { q: '', page: 1, category: '', total: 0, pages: 1, busy: false, timer: null };

	function pickerFetch() {
		var items = document.querySelector('[data-picker-items]');
		var pager = document.querySelector('[data-picker-pager]');
		var count = document.querySelector('[data-picker-count]');
		if (!items || !store) return;

		if (count) count.textContent = fa((store.state.compare || []).length) + ' از ۴ محصول';
		if (pager) pager.innerHTML = '';
		items.innerHTML = '<p class="lookup-state" role="status">در حال دریافت اطلاعات…</p>';

		var params = new URLSearchParams();
		if (picker.q) params.set('q', picker.q);
		if (picker.category) params.set('category', picker.category);
		params.set('page', String(picker.page));
		params.set('limit', '20');
		params.set('full', '1');

		fetch('/wp-json/jaamstore/v1/catalog?' + params.toString(), { cache: 'no-store' })
			.then(function (r) {
				return r.json();
			})
			.then(function (data) {
				renderPickerItems(data);
			})
			.catch(function () {
				items.innerHTML = '<p class="lookup-state">اتصال برقرار نشد. دوباره تلاش کنید.</p>';
			});
	}

	function renderPickerItems(data) {
		var items = document.querySelector('[data-picker-items]');
		var pager = document.querySelector('[data-picker-pager]');
		var count = document.querySelector('[data-picker-count]');
		if (!items || !store) return;

		var products = (data && data.products) || [];
		picker.total = Number(data && data.total) || 0;
		picker.pages = Math.max(1, Math.ceil(picker.total / 20));

		if (count) count.textContent = fa((store.state.compare || []).length) + ' از ۴ محصول';

		items.innerHTML = '';
		if (!products.length) {
			items.innerHTML = '<p class="lookup-state">محصولی پیدا نشد.</p>';
		}
		products.forEach(function (product) {
			var selected = (store.state.compare || []).some(function (p) {
				return p.id === product.id;
			});
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'lookup-item';
			btn.disabled = selected;
			btn.innerHTML =
				'<img src="' +
				((product.image && product.image.url) || '') +
				'" alt="" loading="lazy">' +
				'<span class="lookup-text"><b>' +
				(product.short_name || product.name || '') +
				'</b><small>' +
				priceLabel(product) +
				'</small></span>' +
				(selected
					? '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>'
					: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>');
			btn.addEventListener('click', function () {
				if (selected) return;
				store.toggleCompare(product);
				var dialog = document.getElementById('jaam-compare-picker');
				if (dialog && typeof dialog.close === 'function') dialog.close();
			});
			items.appendChild(btn);
		});

		if (pager && picker.total > 20) {
			var prev = document.createElement('button');
			prev.type = 'button';
			prev.className = 'icon-button';
			prev.setAttribute('aria-label', 'صفحه قبلی محصولات');
			prev.disabled = picker.page === 1;
			prev.innerHTML =
				'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>';
			prev.addEventListener('click', function () {
				if (picker.page > 1) {
					picker.page--;
					pickerFetch();
				}
			});
			var next = document.createElement('button');
			next.type = 'button';
			next.className = 'icon-button';
			next.setAttribute('aria-label', 'صفحه بعدی محصولات');
			next.disabled = picker.page >= picker.pages;
			next.innerHTML =
				'<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>';
			next.addEventListener('click', function () {
				if (picker.page < picker.pages) {
					picker.page++;
					pickerFetch();
				}
			});
			pager.appendChild(prev);
			var label = document.createElement('span');
			label.textContent = fa(picker.page) + ' از ' + fa(picker.pages);
			pager.appendChild(label);
			pager.appendChild(next);
		}
	}

	function initPicker() {
		var search = document.querySelector('[data-picker-search]');
		var category = document.querySelector('[data-picker-category]');
		var dialog = document.getElementById('jaam-compare-picker');

		if (search) {
			search.addEventListener('input', function () {
				clearTimeout(picker.timer);
				picker.timer = setTimeout(function () {
					picker.q = search.value;
					picker.page = 1;
					pickerFetch();
				}, 250);
			});
		}
		if (category) {
			category.addEventListener('change', function () {
				picker.category = category.value;
				picker.page = 1;
				pickerFetch();
			});
		}
		if (dialog) {
			dialog.addEventListener('close', function () {
				/* نگه‌داشتن آخرین نتایج برای بازگشت سریع */
			});
			dialog.addEventListener('open', function () {
				pickerFetch();
			});
			// باز شدن از هر دکمه‌ای با data-modal-open → fetch بگیرد.
			document.addEventListener('click', function (event) {
				var opener = event.target.closest && event.target.closest('[data-modal-open="jaam-compare-picker"]');
				if (opener) pickerFetch();
			});
		}
	}

	/* ——————————————————— راه‌اندازی ——————————————————— */

	function boot() {
		if (!window.JaamStore || typeof window.JaamStore.subscribe !== 'function') return;
		store = window.JaamStore;
		store.subscribe(function () {
			renderTray();
			renderBoard();
		});
		initTray();
		initPicker();
		renderTray();
		renderBoard();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
