/**
 * صفحه مقایسه پیشرفته (فاز ۶ گام ۲ — ComparePage رفرنس: compare.tsx).
 *
 * برد از `GET /jaamstore/v1/compare?ids=` می‌آید (گروه‌بندی، فلگ تفاوت و
 * کمترین قیمت سمت سرور) و فیلتر «فقط تفاوت‌ها»/جستجوی مشخصات سمت کلاینت
 * اعمال می‌شود. مودال پیکر از اندپوینت کاتالوگ (`q/category/page`) می‌خواند.
 * همه مقادیر محصول با textContent ساخته می‌شوند (ضد XSS).
 */
(function () {
	'use strict';

	var boardHost = document.querySelector('[data-jaam-compare-board]');
	if (!boardHost || !window.JaamStore) return;

	var cfg = window.JaamStoreCfg || {};
	var compareUrl = cfg.compareUrl || '/wp-json/jaamstore/v1/compare';
	var catalogUrl = cfg.catalogUrl || '/wp-json/jaamstore/v1/catalog';

	var ICONS = {
		x: '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
		plus: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
		check: '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		search: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
		chevronDown: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
		chevrons: '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-6 6 6 6"/><path d="m6 6 6 6-6 6"/></svg>',
		swap: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>'
	};

	function fa(value) {
		return window.JaamStore.fa ? window.JaamStore.fa(value) : String(value);
	}

	function normalizeSearch(value) {
		// نسخه کامل مشترک با جستجوی سرور (store.js)؛ فال‌بک سبک اگر نبود.
		if (window.JaamStore && typeof window.JaamStore.normalizeSearch === 'function') {
			return window.JaamStore.normalizeSearch(value);
		}
		return String(value || '')
			.toLowerCase()
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
			.replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/ة/g, 'ه')
			.replace(/[ً-ٰٟ]/g, '')
			.replace(/‌/g, '')
			.replace(/\s+/g, ' ')
			.trim();
	}

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) node.className = className;
		if (text != null) node.textContent = text;
		return node;
	}

	/* ---------------- برد مقایسه ---------------- */
	var boardData = null;
	var onlyDiff = false;
	var specQuery = '';
	var lastKey = '';

	function filteredGroups() {
		if (!boardData) return [];
		var needle = normalizeSearch(specQuery);
		var multi = boardData.products.length > 1;
		return boardData.groups.map(function (group) {
			return {
				name: group.name,
				rows: group.rows.filter(function (row) {
					if (onlyDiff && multi && !row.differs) return false;
					if (needle && normalizeSearch(group.name + ' ' + row.key).indexOf(needle) === -1) return false;
					return true;
				})
			};
		}).filter(function (group) { return group.rows.length > 0; });
	}

	function renderBoard() {
		boardHost.textContent = '';
		if (!boardData || !boardData.products.length) {
			boardHost.hidden = true;
			return;
		}
		boardHost.hidden = false;
		var products = boardData.products;
		var groups = filteredGroups();
		var featureCount = groups.reduce(function (n, g) { return n + g.rows.length; }, 0);
		var multi = products.length > 1;

		var controls = el('div', 'comparison-controls');
		var toggleLabel = el('label', 'toggle-line');
		toggleLabel.appendChild(el('span', '', 'فقط تفاوت‌ها'));
		var toggle = document.createElement('input');
		toggle.type = 'checkbox';
		toggle.setAttribute('role', 'switch');
		toggle.checked = onlyDiff && multi;
		toggle.disabled = !multi;
		toggle.setAttribute('data-jaam-compare-only-diff', '');
		toggle.addEventListener('change', function () {
			onlyDiff = toggle.checked;
			renderBoard();
		});
		toggleLabel.appendChild(toggle);
		controls.appendChild(toggleLabel);

		var searchLabel = el('label', 'input-search');
		searchLabel.innerHTML = ICONS.search;
		var searchInput = document.createElement('input');
		searchInput.type = 'search';
		searchInput.placeholder = 'جستجو در مشخصات';
		searchInput.setAttribute('aria-label', 'جستجو در مشخصات');
		searchInput.value = specQuery;
		searchInput.setAttribute('data-jaam-compare-spec-search', '');
		searchInput.addEventListener('input', function () {
			specQuery = searchInput.value;
			var pos = searchInput.selectionStart;
			renderBoard();
			var fresh = boardHost.querySelector('[data-jaam-compare-spec-search]');
			if (fresh) {
				fresh.focus();
				try { fresh.setSelectionRange(pos, pos); } catch (e) { /* noop */ }
			}
		});
		searchLabel.appendChild(searchInput);
		controls.appendChild(searchLabel);
		boardHost.appendChild(controls);

		if (products.length > 2) {
			var help = el('p', 'swipe-help');
			help.innerHTML = ICONS.chevrons + '<span>برای مشاهده سایر محصولات، جدول را به طرفین بکشید.</span>';
			boardHost.appendChild(help);
		}

		var board = el('div', 'comparison-board');
		board.tabIndex = 0;
		board.setAttribute('aria-label', 'جدول مقایسه محصولات');

		var table = el('div', 'compare-table cols-' + products.length);
		table.style.setProperty('--cols', String(products.length));

		var intro = el('div', 'compare-intro comp-line');
		var keyCell = el('div', 'comparison-key');
		keyCell.innerHTML = ICONS.swap;
		keyCell.appendChild(el('strong', '', 'مقایسه ' + fa(products.length) + ' محصول'));
		keyCell.appendChild(el('small', '', fa(featureCount) + ' ویژگی'));
		intro.appendChild(keyCell);

		products.forEach(function (p) {
			var cell = el('div', 'compare-product');
			var remove = el('button', 'icon-button');
			remove.type = 'button';
			remove.innerHTML = ICONS.x;
			remove.setAttribute('aria-label', 'حذف ' + (p.short_name || p.name || '') + ' از مقایسه');
			remove.setAttribute('data-jaam-compare-remove', String(p.id));
			cell.appendChild(remove);

			var link = document.createElement('a');
			link.href = p.url || '#';
			var img = document.createElement('img');
			img.src = p.image || '';
			img.alt = p.short_name || '';
			img.loading = 'lazy';
			img.width = 120; img.height = 120;
			if (p.fallback_image && p.fallback_image !== p.image) {
				img.addEventListener('error', function () {
					if (!img.src.endsWith(p.fallback_image)) img.src = p.fallback_image;
				});
			}
			link.appendChild(img);
			link.appendChild(el('strong', '', p.short_name || p.name || ''));
			link.appendChild(el('small', '', p.price_label || ''));
			cell.appendChild(link);
			intro.appendChild(cell);
		});
		table.appendChild(intro);

		groups.forEach(function (group) {
			var details = el('details', 'compare-group');
			details.open = true;
			var summary = document.createElement('summary');
			var summarySpan = el('span', '');
			summarySpan.appendChild(document.createTextNode(group.name));
			var summaryIcon = el('span', '');
			summaryIcon.innerHTML = ICONS.chevronDown;
			summarySpan.appendChild(summaryIcon);
			summary.appendChild(summarySpan);
			details.appendChild(summary);

			group.rows.forEach(function (row) {
				var line = el('div', 'compare-spec comp-line' + (onlyDiff && multi ? ' show-diff' : ''));
				line.appendChild(el('div', 'comparison-key', row.key));
				row.values.forEach(function (value, index) {
					var cell = el('div', 'compare-value');
					var bdi = document.createElement('bdi');
					bdi.textContent = value;
					cell.appendChild(bdi);
					if (row.key === 'قیمت ثبت‌شده' && products[index] && products[index].id === boardData.min_price_id) {
						cell.appendChild(el('small', '', 'کمترین قیمت'));
					}
					line.appendChild(cell);
				});
				details.appendChild(line);
			});
			table.appendChild(details);
		});

		board.appendChild(table);

		if (!groups.length) {
			var empty = el('p', 'lookup-state');
			empty.appendChild(document.createTextNode('ویژگی مطابق این فیلتر پیدا نشد. '));
			var clearBtn = el('button', 'text-action', 'حذف فیلترها');
			clearBtn.type = 'button';
			clearBtn.addEventListener('click', function () {
				onlyDiff = false;
				specQuery = '';
				renderBoard();
			});
			empty.appendChild(clearBtn);
			board.appendChild(empty);
		}
		boardHost.appendChild(board);

		var note = el('p', 'catalog-note', 'خط تیره نشان می‌دهد که اطلاعات این ویژگی ثبت نشده است. قیمت‌ها آرشیوی‌اند و نیاز به استعلام دارند.');
		boardHost.appendChild(note);
	}

	function loadBoard(ids) {
		var key = ids.join(',');
		if (key === lastKey) return;
		lastKey = key;
		if (!ids.length) {
			boardData = null;
			renderBoard();
			return;
		}
		window.fetch(compareUrl + '?ids=' + encodeURIComponent(key), { cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (key !== lastKey) return;
				boardData = data;
				renderBoard();
			})
			.catch(function () { /* برد قبلی می‌ماند */ });
	}

	/* ---------------- پوسته صفحه ---------------- */
	var emptySection = document.querySelector('[data-jaam-compare-empty]');
	var actions = document.querySelector('[data-jaam-compare-actions]');
	var addPick = document.querySelector('[data-jaam-compare-addpick]');
	var suggestions = document.querySelector('[data-jaam-compare-suggestions]');

	function syncShell(compare) {
		var count = compare.length;
		var ids = {};
		compare.forEach(function (p) { ids[p.id] = true; });

		if (emptySection) emptySection.hidden = count > 0;
		if (actions) actions.hidden = count === 0;
		if (addPick) addPick.hidden = count >= 4;

		if (suggestions) {
			suggestions.hidden = count >= 2;
			suggestions.querySelectorAll('[data-jaam-product-id]').forEach(function (card) {
				var id = parseInt(card.getAttribute('data-jaam-product-id'), 10) || 0;
				card.hidden = !!ids[id];
			});
		}

		loadBoard(compare.map(function (p) { return p.id; }));
	}

	document.addEventListener('jaamstore:state', function (event) {
		var data = event.detail || {};
		syncShell(Array.isArray(data.compare) ? data.compare : []);
	});

	if (actions) {
		actions.addEventListener('click', function (event) {
			if (event.target.closest('[data-jaam-compare-clear]')) {
				window.JaamStore.clearCompare();
			}
		});
	}

	boardHost.addEventListener('click', function (event) {
		var remove = event.target.closest('[data-jaam-compare-remove]');
		if (remove) {
			var id = parseInt(remove.getAttribute('data-jaam-compare-remove'), 10) || 0;
			window.JaamStore.toggleCompare(id, remove);
		}
	});

	/* ---------------- پیکر انتخاب محصول ---------------- */
	var pickerDialog = document.getElementById('jaam-compare-picker');
	var pickerItems = document.querySelector('[data-jaam-picker-items]');
	var pickerSearch = document.querySelector('[data-jaam-picker-search]');
	var pickerCategory = document.querySelector('[data-jaam-picker-category]');
	var pickerCount = document.querySelector('[data-jaam-picker-count]');
	var pickerPager = document.querySelector('[data-jaam-picker-pager]');
	var pickerPageLabel = document.querySelector('[data-jaam-picker-page-label]');
	var pickerPrev = document.querySelector('[data-jaam-picker-prev]');
	var pickerNext = document.querySelector('[data-jaam-picker-next]');
	var PER_PAGE = 20;
	var pickerPage = 1;
	var pickerTimer = null;

	function pickerState() {
		return window.JaamStore.getState();
	}

	function renderPickerItems(result) {
		if (!pickerItems) return;
		pickerItems.textContent = '';
		var compare = pickerState().compare;
		var inCompare = {};
		compare.forEach(function (p) { inCompare[p.id] = true; });

		if (!result.products.length) {
			pickerItems.appendChild(el('p', 'lookup-state', 'نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.'));
		}
		result.products.forEach(function (p) {
			var selected = !!inCompare[p.id];
			var item = el('button', 'lookup-item');
			item.type = 'button';
			item.disabled = selected;
			item.setAttribute('data-jaam-picker-item', String(p.id));

			var img = document.createElement('img');
			img.src = p.image || '';
			img.alt = '';
			img.loading = 'lazy';
			img.width = 50; img.height = 54;
			item.appendChild(img);

			var text = el('span', 'lookup-text');
			text.appendChild(el('b', '', p.short_name || ''));
			if (p.caption) text.appendChild(el('small', '', p.caption));
			item.appendChild(text);
			item.appendChild(el('span', 'lookup-price', p.price_label || ''));

			var icon = el('span', '');
			icon.innerHTML = selected ? ICONS.check : ICONS.plus;
			item.appendChild(icon);
			pickerItems.appendChild(item);
		});

		if (pickerCount) pickerCount.textContent = fa(compare.length) + ' از ۴ محصول';
		var pages = Math.max(1, Math.ceil((result.total || 0) / PER_PAGE));
		if (pickerPager) pickerPager.hidden = (result.total || 0) <= PER_PAGE;
		if (pickerPageLabel) pickerPageLabel.textContent = fa(pickerPage) + ' از ' + fa(pages);
		if (pickerPrev) pickerPrev.disabled = pickerPage <= 1;
		if (pickerNext) pickerNext.disabled = pickerPage >= pages;
	}

	function loadPicker() {
		if (!pickerItems) return;
		var q = pickerSearch ? pickerSearch.value.trim() : '';
		var cat = pickerCategory ? pickerCategory.value : '';
		var params = new URLSearchParams({
			q: q, category: cat, page: String(pickerPage), limit: String(PER_PAGE)
		});
		pickerItems.textContent = '';
		pickerItems.appendChild(el('p', 'lookup-state', 'در حال جستجو…'));
		window.fetch(catalogUrl + '?' + params.toString(), { cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				renderPickerItems({
					total: (res && res.total) || 0,
					products: (res && res.products) || []
				});
			})
			.catch(function () {
				pickerItems.textContent = '';
				pickerItems.appendChild(el('p', 'lookup-state', 'خطا در دریافت محصولات؛ دوباره تلاش کنید.'));
			});
	}

	function openPicker() {
		if (!pickerDialog) return;
		pickerPage = 1;
		loadPicker();
		if (window.JaamUI && typeof window.JaamUI.open === 'function') {
			window.JaamUI.open('jaam-compare-picker');
		}
	}

	document.querySelectorAll('[data-jaam-compare-pick]').forEach(function (btn) {
		btn.addEventListener('click', openPicker);
	});
	if (pickerItems) {
		pickerItems.addEventListener('click', function (event) {
			var item = event.target.closest('[data-jaam-picker-item]');
			if (!item || item.disabled) return;
			var id = parseInt(item.getAttribute('data-jaam-picker-item'), 10) || 0;
			window.JaamStore.toggleCompare(id, item);
			if (window.JaamUI && pickerDialog) window.JaamUI.close(pickerDialog);
		});
	}
	if (pickerSearch) {
		pickerSearch.addEventListener('input', function () {
			window.clearTimeout(pickerTimer);
			pickerTimer = window.setTimeout(function () {
				pickerPage = 1;
				loadPicker();
			}, 250);
		});
	}
	if (pickerCategory) {
		pickerCategory.addEventListener('change', function () {
			pickerPage = 1;
			loadPicker();
		});
	}
	if (pickerPrev) pickerPrev.addEventListener('click', function () {
		if (pickerPage > 1) { pickerPage--; loadPicker(); }
	});
	if (pickerNext) pickerNext.addEventListener('click', function () {
		pickerPage++; loadPicker();
	});

	/* راه‌اندازی: پس از آماده‌شدن store */
	if (window.JaamStore.ready && typeof window.JaamStore.ready.then === 'function') {
		window.JaamStore.ready.then(function () {
			syncShell(window.JaamStore.getState().compare);
			if (pickerDialog && pickerDialog.open) loadPicker();
		});
	} else {
		syncShell(window.JaamStore.getState().compare);
	}
})();
