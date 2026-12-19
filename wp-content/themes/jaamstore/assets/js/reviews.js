/**
 * Review pagination without a full reload (JS-P5-T23, 05/04 §2.5):
 * fetch the paginated page, swap only the review list, keep the
 * scroll position; on any failure the previous list stays and the
 * link falls back to normal navigation.
 */

export function initReviews(root, options = {}) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const list = root.querySelector('[data-jaam-review-list]');
	if (!list) return null;
	const fetchFn = options.fetchFn || globalThis.fetch?.bind(globalThis);
	const win = options.window || globalThis.window;

	async function load(url) {
		const scrollY = win?.scrollY ?? 0;
		const response = await fetchFn(url, { credentials: 'same-origin' });
		if (!response.ok) throw new Error(`reviews ${response.status}`);
		const html = await response.text();
		const parsed = new (options.DOMParser || globalThis.DOMParser)()
			.parseFromString(html, 'text/html');
		const fresh = parsed.querySelector('[data-jaam-review-list]');
		if (!fresh) throw new Error('reviews list missing');
		list.innerHTML = fresh.innerHTML;
		const freshNav = parsed.querySelector('[data-jaam-review-pagination]');
		const nav = root.querySelector('[data-jaam-review-pagination]');
		if (nav && freshNav) nav.innerHTML = freshNav.innerHTML;
		bind();
		win?.scrollTo?.(0, scrollY);
	}

	function bind() {
		for (const link of root.querySelectorAll(
			'[data-jaam-review-pagination] a')) {
			link.addEventListener('click', (event) => {
				if (!fetchFn) return;
				event.preventDefault();
				load(link.href).catch(() => {
					// Keep the previous list; normal navigation.
					if (win?.location) win.location.href = link.href;
				});
			});
		}
	}
	bind();
	return { load };
}

if (typeof document !== 'undefined') {
	const el = document.querySelector('[data-jaam-reviews]');
	if (el) initReviews(el);
}
