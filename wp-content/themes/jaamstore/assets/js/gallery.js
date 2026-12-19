/**
 * Product gallery + zoom dialog (JS-P5-T22, plan 05/04 §2.4).
 * Thumbs and the zoom <dialog> share one active index; keyboard
 * (RTL: ArrowLeft = next, ArrowRight = previous, Escape = native
 * dialog close of the top layer only), swipe, focus returns to the
 * zoom button, body scroll locks while open. The dialog lives in
 * the browser top layer (showModal); toast popovers render above
 * it without stealing focus (ui/toast.js).
 */

export function initGallery(root) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const main = root.querySelector('[data-jaam-main-image]');
	const zoomButton = root.querySelector('[data-jaam-zoom]');
	const dialog = root.querySelector('[data-jaam-gallery-dialog]');
	const dialogImage = dialog?.querySelector('[data-jaam-dialog-image]');
	const thumbs = [...root.querySelectorAll('[data-jaam-thumb]')];
	const dialogThumbs = dialog
		? [...dialog.querySelectorAll('[data-jaam-dialog-thumb]')] : [];
	const images = thumbs.map((t) => ({
		src: t.dataset.full || t.dataset.src || '',
		srcset: t.dataset.srcset || '',
		sizes: t.dataset.sizes || '',
		alt: t.dataset.alt || '',
	}));
	if (!images.length && main?.src) {
		images.push({ src: main.src, alt: main.alt || '' });
	}
	let index = Math.max(0, thumbs.findIndex(
		(t) => t.getAttribute('aria-current') === 'true'));

	function show(next) {
		if (!images.length) return index;
		index = ((next % images.length) + images.length) % images.length;
		if (main) {
			main.src = images[index].src; main.alt = images[index].alt;
			if (images[index].srcset) {
				main.srcset = images[index].srcset;
				main.sizes = images[index].sizes || main.sizes;
			} else main.removeAttribute?.('srcset');
		}
		if (dialogImage) {
			dialogImage.src = images[index].src;
			dialogImage.alt = images[index].alt;
			if (images[index].srcset) dialogImage.srcset = images[index].srcset;
			else dialogImage.removeAttribute?.('srcset');
		}
		thumbs.forEach((t, i) => {
			t.classList.toggle('is-active', i === index);
			if (i === index) t.setAttribute('aria-current', 'true');
			else t.removeAttribute('aria-current');
		});
		dialogThumbs.forEach((t, i) => {
			t.classList.toggle('is-active', i === index);
			if (i === index) t.setAttribute('aria-current', 'true');
			else t.removeAttribute('aria-current');
		});
		return index;
	}

	thumbs.forEach((t, i) => t.addEventListener('click', () => show(i)));
	dialogThumbs.forEach((t, i) => t.addEventListener('click', () => show(i)));
	root.querySelector('[data-jaam-gallery-next]')
		?.addEventListener('click', () => show(index + 1));
	root.querySelector('[data-jaam-gallery-prev]')
		?.addEventListener('click', () => show(index - 1));
	dialog?.querySelector('[data-jaam-dialog-next]')
		?.addEventListener('click', () => show(index + 1));
	dialog?.querySelector('[data-jaam-dialog-prev]')
		?.addEventListener('click', () => show(index - 1));

	function open() {
		if (!dialog || typeof dialog.showModal !== 'function') return false;
		show(index);
		dialog.showModal();
		doc.body?.classList.add('jaam-scroll-locked');
		dialog.querySelector('[data-jaam-dialog-close]')?.focus?.();
		return true;
	}
	function close() {
		if (dialog?.open) dialog.close();
	}
	zoomButton?.addEventListener('click', open);
	main?.addEventListener('click', open);
	dialog?.querySelector('[data-jaam-dialog-close]')
		?.addEventListener('click', close);
	dialog?.addEventListener('close', () => {
		doc.body?.classList.remove('jaam-scroll-locked');
		zoomButton?.focus?.();
	});
	dialog?.addEventListener('click', (event) => {
		if (event.target === dialog) close();
	});
	const onKey = (event) => {
		if (event.key === 'ArrowLeft') { event.preventDefault(); show(index + 1); }
		if (event.key === 'ArrowRight') { event.preventDefault(); show(index - 1); }
		// Escape is the dialog's native top-layer close; not handled.
	};
	dialog?.addEventListener('keydown', onKey);
	root.addEventListener?.('keydown', (event) => {
		if (event.target?.closest?.('[data-jaam-thumb]')) onKey(event);
	});

	let touchX = null;
	const swipeTarget = dialog || root;
	swipeTarget.addEventListener?.('touchstart', (event) => {
		touchX = event.changedTouches?.[0]?.clientX ?? null;
	}, { passive: true });
	swipeTarget.addEventListener?.('touchend', (event) => {
		const endX = event.changedTouches?.[0]?.clientX;
		if (touchX === null || endX === undefined) return;
		const delta = endX - touchX;
		touchX = null;
		if (Math.abs(delta) < 40) return;
		// RTL: swipe left advances, swipe right goes back.
		show(delta < 0 ? index + 1 : index - 1);
	}, { passive: true });

	show(index);
	return { show, open, close, getIndex: () => index };
}

if (typeof document !== 'undefined') {
	const el = document.querySelector('[data-jaam-gallery]');
	if (el) initGallery(el);
}
