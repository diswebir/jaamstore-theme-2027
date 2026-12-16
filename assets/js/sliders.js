/**
 * jaamstore — اسلایدر هیرو، ریل‌های محصول، گالری تک‌محصول، تب‌ها و فرم فیلتر (فاز ۵).
 *
 * رفتار تکمیلی (progressive enhancement): بدون این اسکریپت هم تمام محتوا
 * و لینک‌ها قابل استفاده‌اند.
 */
(function () {
	'use strict';

	var faDigits = '۰۱۲۳۴۵۶۷۸۹';

	function toLatin(str) {
		return String(str)
			.replace(/[۰-۹]/g, function (d) { return String(faDigits.indexOf(d)); })
			.replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); });
	}

	function faNumber(n) {
		return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬').replace(/[0-9]/g, function (d) { return faDigits[+d]; });
	}

	/* ————————————————————————————————
	   ۱) اسلایدر هیرو
	   ———————————————————————————————— */
	function initHero(banner) {
		var slides = Array.prototype.slice.call(banner.querySelectorAll('.hero-slide'));
		if (slides.length < 2) return;

		var dots = Array.prototype.slice.call(banner.querySelectorAll('[data-hero-dot]'));
		var index = 0;
		var start = null;

		function artOf(slide) {
			var m = (slide.className || '').match(/slide-([A-Za-z0-9_-]+)/);
			return m ? m[1] : '';
		}

		function go(next) {
			index = (next + slides.length) % slides.length;
			slides.forEach(function (slide, i) {
				if (i === index) {
					slide.classList.add('is-active');
					slide.removeAttribute('hidden');
				} else {
					slide.classList.remove('is-active');
					slide.setAttribute('hidden', '');
				}
			});
			dots.forEach(function (dot, i) {
				dot.setAttribute('aria-current', i === index ? 'true' : 'false');
			});
			var art = artOf(slides[index]);
			banner.className = banner.className.replace(/\bslide-[A-Za-z0-9_-]+\b/g, '').replace(/\s+/g, ' ').trim();
			if (art) banner.classList.add('slide-' + art);
		}

		var prev = banner.querySelector('[data-hero-prev]');
		var next = banner.querySelector('[data-hero-next]');
		if (prev) prev.addEventListener('click', function () { go(index - 1); });
		if (next) next.addEventListener('click', function () { go(index + 1); });
		dots.forEach(function (dot, i) {
			dot.addEventListener('click', function () { go(i); });
		});

		banner.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight') { e.preventDefault(); go(index - 1); }
			if (e.key === 'ArrowLeft') { e.preventDefault(); go(index + 1); }
		});

		banner.addEventListener('touchstart', function (e) {
			var t = e.touches[0];
			start = [t.clientX, t.clientY];
		}, { passive: true });

		banner.addEventListener('touchend', function (e) {
			if (!start) return;
			var t = e.changedTouches[0];
			var dx = t.clientX - start[0];
			var dy = t.clientY - start[1];
			if (Math.abs(dx) > Math.max(42, Math.abs(dy) * 1.4)) go(dx > 0 ? 1 : -1);
			start = null;
		}, { passive: true });

		go(0);
	}

	Array.prototype.forEach.call(document.querySelectorAll('[data-hero]'), initHero);

	/* ————————————————————————————————
	   ۲) ریل‌های افقی (۲ کارت در هر کلیک، گردش حلقوی RTL)
	   ———————————————————————————————— */
	function initRail(section) {
		var rail = section.querySelector('[data-rail]');
		if (!rail) return;

		function advance(direction) {
			if (!rail.children.length) return;
			var max = rail.scrollWidth - rail.clientWidth;
			var style = window.getComputedStyle(rail);
			var gap = parseFloat(style.columnGap || style.gap) || 0;
			var step = (rail.children[0].getBoundingClientRect().width + gap) * 2;
			var now = Math.abs(rail.scrollLeft);
			var target;
			if (direction === 1 && now >= max - 2) {
				target = 0;
			} else if (direction === -1 && now <= 2) {
				target = -max;
			} else {
				target = -now - direction * step;
			}
			if (typeof rail.scrollTo === 'function') {
				rail.scrollTo({ left: target, behavior: 'smooth' });
			} else {
				rail.scrollLeft = target;
			}
		}

		var prev = section.querySelector('[data-rail-prev]');
		var next = section.querySelector('[data-rail-next]');
		if (prev) prev.addEventListener('click', function () { advance(-1); });
		if (next) next.addEventListener('click', function () { advance(1); });
	}

	Array.prototype.forEach.call(document.querySelectorAll('.rail-section'), initRail);

	/* ————————————————————————————————
	   ۳) تب‌های مشخصات/درباره تک‌محصول
	   ———————————————————————————————— */
	Array.prototype.forEach.call(document.querySelectorAll('.specs-panel'), function (panel) {
		var tabs = Array.prototype.slice.call(panel.querySelectorAll('[data-tab]'));
		var panes = Array.prototype.slice.call(panel.querySelectorAll('[data-tabpanel]'));
		if (!tabs.length || !panes.length) return;

		function activate(name) {
			tabs.forEach(function (tab) {
				tab.setAttribute('aria-pressed', tab.getAttribute('data-tab') === name ? 'true' : 'false');
			});
			panes.forEach(function (pane) {
				if (pane.getAttribute('data-tabpanel') === name) pane.removeAttribute('hidden');
				else pane.setAttribute('hidden', '');
			});
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				activate(tab.getAttribute('data-tab'));
			});
		});

		activate('specs');
	});

	/* ————————————————————————————————
	   ۴) گالری تصویر تک‌محصول (نوار بنگ‌انگشتی + مودال)
	   ———————————————————————————————— */
	Array.prototype.forEach.call(document.querySelectorAll('[data-gallery]'), function (strip) {
		strip.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-gallery-src]') : null;
			if (!btn) return;
			var src = btn.getAttribute('data-gallery-src');
			if (!src) return;

			Array.prototype.forEach.call(document.querySelectorAll('.detail-zoom img, [data-viewer-main]'), function (img) {
				img.setAttribute('src', src);
			});
			Array.prototype.forEach.call(document.querySelectorAll('[data-gallery-src]'), function (other) {
				other.classList.toggle('is-active', other.getAttribute('data-gallery-src') === src);
			});
		});
	});

	/* ————————————————————————————————
	   ۵) فرم فیلتر: ارسال خودکار، جداکنندهٔ زنده، اعتبار بازه قیمت
	   ———————————————————————————————— */
	Array.prototype.forEach.call(document.querySelectorAll('[data-auto-submit]'), function (el) {
		el.addEventListener('change', function () {
			var form = el.form;
			if (form && typeof form.requestSubmit === 'function') form.requestSubmit();
			else if (form) form.submit();
		});
	});

	Array.prototype.forEach.call(document.querySelectorAll('[data-filter-form]'), function (form) {
		var min = form.querySelector('input[name="min"]');
		var max = form.querySelector('input[name="max"]');
		var error = form.querySelector('[data-price-error]');

		function raw(input) {
			return toLatin(input.value).replace(/\D/g, '').slice(0, 10);
		}

		function format(input) {
			var value = raw(input);
			input.dataset.raw = value;
			input.value = value ? faNumber(value) : '';
		}

		function validate() {
			if (!error) return true;
			var vMin = min ? (min.dataset.raw !== undefined ? min.dataset.raw : raw(min)) : '';
			var vMax = max ? (max.dataset.raw !== undefined ? max.dataset.raw : raw(max)) : '';
			if (vMin && vMax && Number(vMin) > Number(vMax)) {
				error.textContent = 'حداکثر قیمت باید از حداقل بیشتر باشد.';
				error.removeAttribute('hidden');
				return false;
			}
			error.setAttribute('hidden', '');
			return true;
		}

		[min, max].forEach(function (input) {
			if (!input) return;
			if (input.value) input.dataset.raw = toLatin(input).replace(/\D/g, '');
			input.addEventListener('input', function () { format(input); validate(); });
		});

		form.addEventListener('submit', function (e) {
			if (!validate()) {
				e.preventDefault();
				return;
			}
			[min, max].forEach(function (input) {
				if (input) input.value = input.dataset.raw || raw(input);
			});
		});
	});
})();
