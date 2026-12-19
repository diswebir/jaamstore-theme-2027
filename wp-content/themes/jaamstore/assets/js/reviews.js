/**
 * Review pagination without a full reload (JS-P5-T23, 05/04 §2.5):
 * fetch the paginated page, adopt only the review list nodes
 * (never innerHTML — phase5 fix1 #13), scrub dangerous nodes/
 * attrs as defense-in-depth, keep scroll + focus; on failure
 * the previous list stays and the link falls back to normal
 * navigation.
 */

// Browsers strip tab/newline/CR inside a scheme, so
// `java\tscript:` executes; normalise before judging
// (fix round 2). srcset candidates judged one by one.
function scrub(root) {
	for (const tag of ['script', 'iframe', 'object', 'embed',
		'form', 'link', 'meta', 'base']) {
		for (const node of root.querySelectorAll(tag)) node.remove?.();
	}
	const scheme = /^(javascript|data|vbscript):/i;
	for (const node of root.querySelectorAll('*')) {
		for (const attr of [...(node.attributes || [])]) {
			const name = attr.name.toLowerCase();
			if (name.startsWith('on') || (/^(href|src(set)?|xlink:href)$/.test(name)
				&& String(attr.value || '').replace(/[\x00-\x20\x7f]/g, '')
					.split(',').some((c) => scheme.test(c)))) {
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

	const adopt = (target, fresh) => {
		target.replaceChildren(...[...(fresh.childNodes || [])]
			.map((n) => doc.importNode ? doc.importNode(n, true) : n));
		scrub(target);
	};

	async function load(url) {
		const scrollY = win?.scrollY ?? 0;
		root.setAttribute?.('aria-busy', 'true');
		try {
			const res = await fetchFn(url, { credentials: 'same-origin' });
			if (!res.ok) throw new Error(`reviews ${res.status}`);
			const html = await res.text();
			const parsed = new (options.DOMParser || globalThis.DOMParser)()
				.parseFromString(html, 'text/html');
			const fresh = parsed.querySelector('[data-jaam-review-list]');
			if (!fresh) throw new Error('reviews list missing');
			adopt(list, fresh);
			const freshNav = parsed.querySelector('[data-jaam-review-pagination]');
			const nav = root.querySelector('[data-jaam-review-pagination]');
			if (nav && freshNav) adopt(nav, freshNav);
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
			link.addEventListener('click', (e) => {
				if (!fetchFn) return;
				e.preventDefault();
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
