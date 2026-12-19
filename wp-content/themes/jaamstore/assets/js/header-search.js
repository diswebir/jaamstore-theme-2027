/**
 * Header live search combobox (JS-P4-T04..T09; plan 04/01 §3.2-3.4).
 * Own module, separate from megamenu/mobile shell code. ARIA:
 * combobox + listbox + aria-activedescendant; real focus enters
 * the panel only in error/empty states (§3.3). Consumer of phase-3
 * REST only: GET {restUrl}?context=search&limit=5&q={query}. No
 * ranking/price math, no innerHTML with server data (textContent
 * only); inquiry price numbers never reach the DOM. Debounce is
 * injected from timings.js (01/02 §4.4 single owner).
 */

const MAX_CATEGORIES = 3;
const MAX_PRODUCTS = 5;
const MIN_QUERY = 2;
const MAX_QUERY = 64;

export function faNumber(value) {
	return new Intl.NumberFormat('fa-IR').format(Number(value) || 0);
}

export function buildSearchUrl(restUrl, query) {
	const sep = restUrl.includes('?') ? '&' : '?';
	return `${restUrl}${sep}context=search&limit=${MAX_PRODUCTS}`
		+ `&q=${encodeURIComponent(query)}`;
}

/** Price label from ProductSummaryDTO only; inquiry never leaks. */
export function priceLabel(product) {
	const price = (product && product.price) || {};
	if (price.is_inquiry) return 'استعلام قیمت';
	if (product && product.in_stock === false) return 'ناموجود';
	const toman = Number(price.price_toman);
	if (!Number.isFinite(toman) || toman <= 0) return 'استعلام قیمت';
	return `${faNumber(toman)} تومان`;
}

/** '/' shortcut guard (§3.3): never steal typing or modified keys. */
export function shouldFocusSearch(event) {
	if (!event || event.key !== '/') return false;
	if (event.ctrlKey || event.altKey || event.metaKey) return false;
	const target = event.target || {};
	if (target.isContentEditable) return false;
	return !['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}

/** Exported for the fix-round-1 security test (backslash redirect). */
export function safeSearchUrl(url) {
	const raw = String(url || '').trim();
	// Backslash/control shapes: '/\\evil.example' resolves
	// cross-host in browsers (security audit 1); Icons.php S-4
	// already rejects them server-side — JS must match.
	if (/[\x00-\x20\x7f\\]/.test(raw)) return '';
	if (raw.startsWith('/') && !raw.startsWith('//')) return raw;
	if (/^https?:\/\//i.test(raw)) return raw;
	return '';
}

const safeUrl = safeSearchUrl;

function queryLength(query) {
	return [...query].length;
}

export function createHeaderSearch(els, deps = {}) {
	const doc = deps.document || els.input.ownerDocument;
	const fetchImpl = deps.fetch || ((...args) => fetch(...args));
	const navigate = deps.navigate || ((url) => { window.location.assign(url); });
	const setTimer = deps.setTimeout || ((fn, ms) => setTimeout(fn, ms));
	const clearTimer = deps.clearTimeout || ((id) => clearTimeout(id));
	const debounceMs = deps.debounceMs;
	if (!Number.isFinite(debounceMs) || debounceMs <= 0) {
		throw new Error('jaam search: debounceMs must come from timings.js (01/02 §4.4)');
	}
	const { form, input, panel, listbox, status } = els;
	const suggestions = els.suggestions || null;
	const stateBox = els.state || null;
	const clearButton = els.clear || null;
	const kbd = els.kbd || null;
	const restUrl = form.dataset.restUrl || '';
	const shopUrl = form.dataset.shopUrl || '/shop/';

	let mode = 'closed'; // closed|suggestions|loading|results|empty|error
	let wasOpen = false;
	let options = []; // [{url, el}]
	let activeIndex = -1;
	let sequence = 0;
	let controller = null;
	let debounceTimer = null;
	let retryTimer = null;
	let retryButton = null;
	let lastQuery = '';
	let inFlight = false;

	const query = () => input.value.trim();

	function announce(text) {
		if (status.textContent !== text) status.textContent = text;
	}

	function syncChrome() {
		const open = mode !== 'closed';
		// Coexistence with the desktop megamenu (04/02 §3.5): opening
		// search announces itself so the megamenu closes; the reverse
		// listener is registered below.
		if (open && !wasOpen) {
			const CE = deps.CustomEvent || globalThis.CustomEvent;
			if (CE && doc.dispatchEvent) {
				doc.dispatchEvent(new CE('jaam:search-open', { bubbles: true }));
			}
		}
		wasOpen = open;
		panel.hidden = !open;
		input.setAttribute('aria-expanded', open ? 'true' : 'false');
		if (!open || activeIndex < 0) {
			input.setAttribute('aria-activedescendant', '');
		}
		form.classList.toggle('is-open', open);
		if (clearButton) clearButton.hidden = input.value === '';
		if (kbd) kbd.hidden = !(input.value === '' && doc.activeElement !== input);
		panel.setAttribute('aria-busy', mode === 'loading' ? 'true' : 'false');
		panel.classList.toggle('is-loading', mode === 'loading');
	}

	function setActive(index) {
		activeIndex = index;
		options.forEach((option, i) => {
			option.el.setAttribute('aria-selected', i === index ? 'true' : 'false');
			option.el.classList.toggle('is-active', i === index);
		});
		if (index >= 0 && options[index]) {
			input.setAttribute('aria-activedescendant', options[index].el.id);
			if (options[index].el.scrollIntoView) {
				options[index].el.scrollIntoView({ block: 'nearest' });
			}
		} else {
			input.setAttribute('aria-activedescendant', '');
		}
	}

	function showSuggestions() {
		mode = 'suggestions';
		options = [];
		setActive(-1);
		listbox.replaceChildren();
		if (stateBox) { stateBox.hidden = true; stateBox.replaceChildren(); }
		if (suggestions) suggestions.hidden = false;
		syncChrome();
	}

	function close() {
		mode = 'closed';
		setActive(-1);
		syncChrome();
	}

	function el(tag, className, text) {
		const node = doc.createElement(tag);
		if (className) node.className = className;
		if (text !== undefined) node.textContent = text;
		return node;
	}

	function addOption(url, className, build) {
		const item = el('li', `search-option ${className}`);
		item.id = `jaam-search-opt-${options.length}`;
		item.setAttribute('role', 'option');
		item.setAttribute('aria-selected', 'false');
		build(item);
		const index = options.length;
		item.addEventListener('click', () => { if (url) navigate(url); });
		item.addEventListener('pointermove', () => setActive(index));
		options.push({ url, el: item });
		listbox.append(item);
	}

	function renderResults(data, q) {
		const items = Array.isArray(data.items) ? data.items.slice(0, MAX_PRODUCTS) : [];
		const cats = (data.suggestions && Array.isArray(data.suggestions.categories)
			? data.suggestions.categories : []).slice(0, MAX_CATEGORIES);
		const brands = (data.suggestions && Array.isArray(data.suggestions.brands)
			? data.suggestions.brands : []).slice(0, MAX_CATEGORIES);
		const total = Number(data.meta && data.meta.total) || items.length;

		if (items.length === 0 && cats.length === 0 && brands.length === 0) {
			renderEmpty(q);
			return;
		}
		mode = 'results';
		options = [];
		listbox.replaceChildren();
		if (stateBox) { stateBox.hidden = true; stateBox.replaceChildren(); }
		if (suggestions) suggestions.hidden = true;

		for (const cat of cats) {
			addOption(safeUrl(cat.url), 'search-option--pill', (item) => {
				item.append(el('span', 'search-option-name', String(cat.name || '')));
				item.append(el('span', 'search-option-meta', 'دسته‌بندی'));
			});
		}
		for (const brand of brands) {
			const label = String(brand.label || '');
			addOption(`${shopUrl}?s=${encodeURIComponent(label)}`,
				'search-option--pill', (item) => {
					item.append(el('span', 'search-option-name', label));
					item.append(el('span', 'search-option-meta', 'برند'));
				});
		}
		for (const product of items) {
			addOption(safeUrl(product.url), 'search-option--product', (item) => {
				const src = safeUrl(product.image && product.image.src);
				if (src) {
					const img = el('img', 'search-option-thumb');
					img.setAttribute('src', src);
					img.setAttribute('alt', '');
					img.setAttribute('width', '48');
					img.setAttribute('height', '48');
					img.setAttribute('loading', 'lazy');
					item.append(img);
				}
				const body = el('span', 'search-option-body');
				body.append(el('span', 'search-option-name',
					String(product.short_name || product.title || '')));
				if (product.brand && product.brand.label) {
					body.append(el('span', 'search-option-meta',
						String(product.brand.label)));
				}
				item.append(body);
				item.append(el('span', 'search-option-price', priceLabel(product)));
			});
		}
		addOption(`${shopUrl}?s=${encodeURIComponent(q)}`,
			'search-option--all', (item) => {
				item.append(el('span', 'search-option-name',
					`مشاهده همه نتایج (${faNumber(total)})`));
			});
		setActive(-1);
		announce(`${faNumber(total)} محصول پیدا شد`);
		syncChrome();
	}

	function renderEmpty(q) {
		mode = 'empty';
		options = [];
		setActive(-1);
		listbox.replaceChildren();
		if (stateBox) {
			stateBox.replaceChildren(
				el('p', 'search-state-text', `نتیجه‌ای برای «${q}» پیدا نشد`));
			stateBox.hidden = false;
		}
		if (suggestions) suggestions.hidden = false;
		announce('نتیجه‌ای پیدا نشد');
		syncChrome();
	}

	function renderError(kind, message, retryAfterSec) {
		mode = 'error';
		options = [];
		setActive(-1);
		listbox.replaceChildren();
		if (suggestions) suggestions.hidden = true;
		retryButton = el('button', 'search-retry', 'تلاش دوباره');
		retryButton.setAttribute('type', 'button');
		if (kind === 'rate' && retryAfterSec > 0) {
			retryButton.disabled = true;
			if (retryTimer) clearTimer(retryTimer);
			retryTimer = setTimer(() => {
				retryTimer = null;
				if (retryButton) retryButton.disabled = false;
			}, retryAfterSec * 1000);
			// A retry that 429s under focus must not drop focus to body.
			if (doc.activeElement && panel.contains(doc.activeElement)) {
				input.focus();
			}
		}
		retryButton.addEventListener('click', () => retry());
		if (stateBox) {
			stateBox.replaceChildren(
				el('p', 'search-state-text', message), retryButton);
			stateBox.hidden = false;
		}
		announce(message);
		syncChrome();
	}

	async function runFetch(q) {
		const mySequence = ++sequence;
		if (controller) controller.abort();
		controller = typeof AbortController !== 'undefined'
			? new AbortController() : null;
		inFlight = true;
		mode = 'loading';
		if (options.length === 0 && stateBox) {
			stateBox.replaceChildren(el('p', 'search-state-text', 'در حال جستجو…'));
			stateBox.hidden = false;
			if (suggestions) suggestions.hidden = true;
		}
		announce('در حال جستجو');
		syncChrome();
		try {
			const response = await fetchImpl(buildSearchUrl(restUrl, q), {
				headers: { Accept: 'application/json' },
				signal: controller ? controller.signal : undefined,
				credentials: 'same-origin',
			});
			if (mySequence !== sequence) return; // stale: newer query owns UI
			if (response.status === 429) {
				let retryAfter = Number(
					response.headers && response.headers.get
						? response.headers.get('Retry-After') : 0) || 0;
				if (!retryAfter) {
					try {
						const body = await response.json();
						retryAfter = Number(body && body.error
							&& body.error.retry_after) || 0;
					} catch { /* header was the contract; body optional */ }
				}
				renderError('rate', 'درخواست‌ها زیاد شد؛ کمی صبر کنید', retryAfter);
				return;
			}
			if (!response.ok) throw new Error(`http ${response.status}`);
			const body = await response.json();
			if (mySequence !== sequence) return;
			const data = (body && body.data) || {};
			if (data.meta && data.meta.degraded) {
				renderError('rate',
					String(data.meta.message_fa
						|| 'جستجو موقتاً در دسترس نیست؛ کمی بعد دوباره تلاش کنید.'),
					Number(data.meta.retry_after) || 0);
				return;
			}
			renderResults(data, q);
		} catch (error) {
			if (mySequence !== sequence) return;
			if (error && error.name === 'AbortError') return;
			renderError('network', 'اتصال برقرار نشد', 0);
		} finally {
			if (mySequence === sequence) inFlight = false;
		}
	}

	function scheduleFetch() {
		if (debounceTimer) clearTimer(debounceTimer);
		debounceTimer = setTimer(() => {
			debounceTimer = null;
			const q = query();
			if (queryLength(q) >= MIN_QUERY) {
				lastQuery = q;
				runFetch([...q].slice(0, MAX_QUERY).join(''));
			}
		}, debounceMs);
	}

	function retry() {
		if (inFlight || (retryButton && retryButton.disabled)) return;
		const q = lastQuery || query();
		if (queryLength(q) < MIN_QUERY) return;
		input.focus();
		runFetch(q);
	}

	/** Focusable panel controls in error/empty modes (§3.3 Tab table). */
	function panelControls() {
		if (mode === 'error') {
			return retryButton && !retryButton.disabled ? [retryButton] : [];
		}
		if (mode === 'empty' && suggestions) {
			return suggestions.querySelectorAll('a')
				.filter((a) => a.getAttribute('href'));
		}
		return [];
	}

	function onInput() {
		syncChrome();
		const q = query();
		if (queryLength(q) < MIN_QUERY) {
			sequence++; // invalidate any in-flight response
			if (controller) controller.abort();
			if (debounceTimer) clearTimer(debounceTimer);
			showSuggestions();
			return;
		}
		scheduleFetch();
	}

	function moveActive(delta) {
		if (options.length === 0) return;
		const next = activeIndex < 0
			? (delta > 0 ? 0 : options.length - 1)
			: (activeIndex + delta + options.length) % options.length;
		setActive(next);
	}

	function onInputKeydown(event) {
		const keyName = event.key;
		if (keyName === 'ArrowDown' || keyName === 'ArrowUp') {
			if (mode === 'error' || mode === 'empty') {
				event.preventDefault();
				const controls = panelControls();
				if (controls.length > 0 && keyName === 'ArrowDown') {
					controls[0].focus();
				} // 429: no enabled control; focus stays on input.
				return;
			}
			event.preventDefault();
			if (mode === 'closed') {
				if (queryLength(query()) >= MIN_QUERY && options.length > 0) {
					mode = 'results';
					syncChrome();
				} else if (queryLength(query()) < MIN_QUERY) {
					showSuggestions();
					return;
				} else {
					scheduleFetch();
					return;
				}
			}
			moveActive(keyName === 'ArrowDown' ? 1 : -1);
			return;
		}
		if ((keyName === 'Home' || keyName === 'End')
			&& mode === 'results' && activeIndex >= 0) {
			event.preventDefault();
			setActive(keyName === 'Home' ? 0 : options.length - 1);
			return;
		}
		if (keyName === 'Enter' && activeIndex >= 0 && options[activeIndex]) {
			event.preventDefault();
			if (options[activeIndex].url) navigate(options[activeIndex].url);
			return;
		}
		if (keyName === 'Escape') {
			if (mode !== 'closed') {
				event.preventDefault();
				close();
			} else if (input.value !== '') {
				event.preventDefault();
				input.value = '';
				sequence++;
				if (controller) controller.abort();
				syncChrome();
			}
			return;
		}
		if (keyName === 'Tab') {
			const controls = panelControls();
			if (!event.shiftKey && controls.length > 0
				&& (mode === 'error' || mode === 'empty')) {
				event.preventDefault();
				controls[0].focus();
				return;
			}
			// Results/suggestions/429: close, natural focus order.
			if (mode !== 'closed') close();
		}
	}

	function onPanelKeydown(event) {
		const target = event.target;
		if (event.key === 'Escape') {
			event.preventDefault();
			close();
			input.focus();
			return;
		}
		if (event.key === ' ' && target.tagName === 'A') {
			event.preventDefault(); // link semantics: Space never navigates
			return;
		}
		if ((event.key === 'Enter' || event.key === ' ')
			&& retryButton && target === retryButton) {
			event.preventDefault();
			retry();
			return;
		}
		if (event.key === 'Tab') {
			const controls = panelControls();
			const index = controls.indexOf(target);
			if (index < 0) return;
			if (event.shiftKey && index === 0) {
				event.preventDefault();
				input.focus();
			} else if (!event.shiftKey && index < controls.length - 1) {
				event.preventDefault();
				controls[index + 1].focus();
			} else if (!event.shiftKey && index === controls.length - 1) {
				close(); // natural focus continues past the panel
			}
		}
	}

	input.addEventListener('input', onInput);
	input.addEventListener('keydown', onInputKeydown);
	input.addEventListener('focus', () => {
		syncChrome();
		if (mode === 'closed' && queryLength(query()) < MIN_QUERY) {
			showSuggestions();
		} else if (mode === 'closed' && options.length > 0) {
			mode = 'results';
			syncChrome();
		}
	});
	input.addEventListener('blur', () => syncChrome());
	panel.addEventListener('keydown', onPanelKeydown);
	form.addEventListener('submit', (event) => {
		if (activeIndex >= 0 && options[activeIndex]) {
			event.preventDefault();
			if (options[activeIndex].url) navigate(options[activeIndex].url);
		}
		// Otherwise: native GET to shop ?s=… (no-JS path, §3.2).
	});
	if (clearButton) {
		clearButton.addEventListener('click', () => {
			input.value = '';
			sequence++;
			if (controller) controller.abort();
			input.focus();
			showSuggestions();
		});
	}
	doc.addEventListener('jaam:megamenu-open', () => { if (mode !== 'closed') close(); });
	doc.addEventListener('keydown', (event) => {
		if (shouldFocusSearch(event)) {
			event.preventDefault();
			input.focus();
			if (typeof input.select === 'function') input.select();
		}
	});
	doc.addEventListener('pointerdown', (event) => {
		if (mode !== 'closed' && !form.contains(event.target)) close();
	});

	syncChrome();
	return {
		close,
		get mode() { return mode; },
	};
}

/** Gather the server-rendered combobox and wire it (main.js entry). */
export function initHeaderSearch(doc, deps = {}) {
	const form = doc.querySelector('[data-jaam-search]');
	if (!form) return null;
	return createHeaderSearch({
		form,
		input: form.querySelector('#jaam-search-input'),
		panel: form.querySelector('#jaam-search-panel'),
		listbox: form.querySelector('#jaam-search-listbox'),
		status: form.querySelector('[data-search-status]'),
		suggestions: form.querySelector('[data-search-suggestions]'),
		state: form.querySelector('[data-search-state]'),
		clear: form.querySelector('.search-clear'),
		kbd: form.querySelector('kbd'),
	}, { document: doc, ...deps });
}
