/**
 * Review pagination without a full reload (JS-P5-T23, 05/04 §2.5):
 * fetch the paginated page, adopt only the review list nodes
 * (never innerHTML — phase5 fix1 #13), scrub dangerous nodes/
 * attrs as defense-in-depth, keep scroll + focus; on failure
 * the previous list stays and the link falls back to normal
 * navigation.
 */

function scrub(root) {
	for (const tag of ['script', 'iframe', 'object', 'embed',
		'form', 'link', 'meta', 'base']) {
		for (const node of root.querySelectorAll(tag)) node.remove?.();
	}
	for (const node of root.querySelectorAll('*')) {
		for (const attr of [...(node.attributes || [])]) {
			const name = attr.name.toLowerCase();
			if (name.startsWith('on')
				|| ((name === 'href' || name === 'src')
					&& /^\s*(?:javascript|data|vbscript):/i.test(attr.value))) {
				node.removeAttribute(attr.name);
			}
		}
	}
}

export function initReviews(root, options = {}) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const list = root.querySelector('[data-jaam-review-list]');
	if (!list) return null;
	const fetchFn = options.fetchFn || globalThis.fetch?.bind(globalThis);
	const win = options.window || globalThis.window;

	function adoptInto(target, fresh) {
		const nodes = [...(fresh.childNodes || [])].map((node) =>
			doc.importNode ? doc.importNode(node, true) : node);
		target.replaceChildren(...nodes);
		scrub(target);
	}

	async function load(url) {
		const scrollY = win?.scrollY ?? 0;
		root.setAttribute?.('aria-busy', 'true');
		try {
			const response = await fetchFn(url, { credentials: 'same-origin' });
			if (!response.ok) throw new Error(`reviews ${response.status}`);
			const html = await response.text();
			const parsed = new (options.DOMParser || globalThis.DOMParser)()
				.parseFromString(html, 'text/html');
			const fresh = parsed.querySelector('[data-jaam-review-list]');
			if (!fresh) throw new Error('reviews list missing');
			adoptInto(list, fresh);
			const freshNav = parsed.querySelector('[data-jaam-review-pagination]');
			const nav = root.querySelector('[data-jaam-review-pagination]');
			if (nav && freshNav) adoptInto(nav, freshNav);
			bind();
			win?.scrollTo?.(0, scrollY);
			// Focus lands on the current page link, not body.
			root.querySelector(
				'[data-jaam-review-pagination] [aria-current="page"]')
				?.focus?.();
		} finally {
			root.setAttribute?.('aria-busy', 'false');
		}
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
