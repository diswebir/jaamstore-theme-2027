/**
 * تعامل‌های مجله و سوالات متداول (فاز ۷ گام‌های ۱ و ۲).
 *
 * - صفحه مقاله: اندازه متن ۱۵..۲۲ پیکسل با ذخیره در localStorage.
 * - آرشیو مجله و FAQ: فیلتر زنده روی کارت‌ها/پرسش‌های رندرشده صفحه جاری
 *   با نرمال‌سازی فارسی/عربی/ارقام (عین matchesSearch رفرنس).
 *
 * هر بخش فقط وقتی کانتینرش در صفحه باشد فعال می‌شود.
 */
(function () {
	'use strict';

	function faDigits(value) {
		if (window.JaamStore && window.JaamStore.fa) return window.JaamStore.fa(value);
		return String(value).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[Number(d)]; });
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

	function debounce(fn, wait) {
		var timer = null;
		return function () {
			var args = arguments;
			var self = this;
			window.clearTimeout(timer);
			timer = window.setTimeout(function () { fn.apply(self, args); }, wait);
		};
	}

	/* ---------------- اندازه متن مقاله ---------------- */
	var articleBody = document.querySelector('[data-jaam-article-body]');
	var fontDec = document.querySelector('[data-jaam-font-dec]');
	var fontInc = document.querySelector('[data-jaam-font-inc]');
	var fontLabel = document.querySelector('[data-jaam-font-size]');
	var FONT_KEY = 'jaam-article-font-size';
	var FONT_MIN = 15;
	var FONT_MAX = 22;
	var FONT_DEFAULT = 17;

	if (articleBody && fontDec && fontInc) {
		var fontSize = FONT_DEFAULT;
		try {
			var saved = parseInt(window.localStorage.getItem(FONT_KEY) || '', 10);
			if (!isNaN(saved)) fontSize = Math.max(FONT_MIN, Math.min(FONT_MAX, saved));
		} catch (e) { /* localStorage در دسترس نیست */ }

		function applyFontSize() {
			articleBody.style.fontSize = fontSize + 'px';
			if (fontLabel) fontLabel.textContent = faDigits(fontSize);
			fontDec.disabled = fontSize <= FONT_MIN;
			fontInc.disabled = fontSize >= FONT_MAX;
		}

		fontDec.addEventListener('click', function () {
			fontSize = Math.max(FONT_MIN, fontSize - 1);
			applyFontSize();
			try { window.localStorage.setItem(FONT_KEY, String(fontSize)); } catch (e) { /* noop */ }
		});
		fontInc.addEventListener('click', function () {
			fontSize = Math.min(FONT_MAX, fontSize + 1);
			applyFontSize();
			try { window.localStorage.setItem(FONT_KEY, String(fontSize)); } catch (e) { /* noop */ }
		});
		applyFontSize();
	}

	/* ---------------- جستجوی زنده آرشیو مجله ---------------- */
	var magSearch = document.querySelector('[data-jaam-mag-search]');
	if (magSearch) {
		var magCards = document.querySelectorAll('[data-jaam-article-card]');
		var magFeatured = document.querySelector('[data-jaam-mag-featured]');
		var magNoResult = document.querySelector('[data-jaam-mag-noresult]');

		var applyMagFilter = debounce(function () {
			var q = normalizeSearch(magSearch.value);
			var anyVisible = false;
			magCards.forEach(function (card) {
				var haystack = card.getAttribute('data-jaam-search-text') || card.textContent || '';
				var visible = !q || normalizeSearch(haystack).indexOf(q) !== -1;
				card.style.display = visible ? '' : 'none';
				if (visible) anyVisible = true;
			});
			if (magFeatured) magFeatured.style.display = q ? 'none' : '';
			if (magNoResult) magNoResult.hidden = !q || anyVisible;
		}, 120);

		magSearch.addEventListener('input', applyMagFilter);
	}

	/* ---------------- جستجوی زنده FAQ ---------------- */
	var faqSearch = document.querySelector('[data-jaam-faq-search]');
	if (faqSearch) {
		var faqSections = document.querySelectorAll('[data-jaam-faq-section]');
		var faqNoResult = document.querySelector('[data-jaam-faq-noresult]');

		var applyFaqFilter = debounce(function () {
			var q = normalizeSearch(faqSearch.value);
			var anyVisible = false;

			faqSections.forEach(function (section) {
				var sectionVisible = false;
				section.querySelectorAll('[data-jaam-faq-item]').forEach(function (item) {
					var haystack = item.getAttribute('data-jaam-search-text') || item.textContent || '';
					var visible = !q || normalizeSearch(haystack).indexOf(q) !== -1;
					item.style.display = visible ? '' : 'none';
					if (visible) sectionVisible = true;
				});
				section.style.display = sectionVisible ? '' : 'none';
				if (sectionVisible) anyVisible = true;
			});

			if (faqNoResult) faqNoResult.hidden = !q || anyVisible;
		}, 120);

		faqSearch.addEventListener('input', applyFaqFilter);
	}
})();
