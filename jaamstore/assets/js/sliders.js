/**
 * تعامل‌های صفحات فروشگاهی (فاز ۵):
 *  - اسلایدر هیرو صفحه اصلی (دکمه/نقطه/کیبورد/سوایپ — عین منطق رفرنس)
 *  - اسکرول ریل‌های محصول با گردش حلقوی RTL (advance رفرنس)
 *  - گالری تک‌محصول: بندانگشتی‌ها و مودال زوم
 *  - تب‌های مشخصات/درباره محصول
 *  - انتخاب رنگ متغیر (به‌روزرسانی قیمت نمایشی)
 *  - بهبود فرم فیلتر آرشیو: قالب‌بندی قیمت، اعتبارسنجی بازه، سابمیت خودکار دسکتاپ
 *
 * قراردادهای دیتا: [data-jaam-hero] [data-jaam-slide] [data-jaam-rail]
 * [data-jaam-thumb] [data-jaam-tab] [data-jaam-color] [data-jaam-filter-form]
 */
(function () {
	'use strict';

	/* ---------------- اسلایدر هیرو ---------------- */
	document.querySelectorAll('[data-jaam-hero]').forEach(function (banner) {
		var slides = Array.prototype.slice.call(banner.querySelectorAll('[data-jaam-slide]'));
		if (!slides.length) return;
		// گروه‌بندی بر اساس اندیس: هر اندیس یک تصویر (.studio) + یک کپی (.hero-copy) دارد.
		var total = 0;
		slides.forEach(function (el) {
			total = Math.max(total, parseInt(el.getAttribute('data-jaam-slide'), 10) + 1 || 0);
		});
		if (total < 2) return;

		var dots = Array.prototype.slice.call(banner.querySelectorAll('[data-jaam-hero-dot]'));
		var index = 0;
		var touchStart = null;

		function show(i) {
			index = ((i % total) + total) % total;
			slides.forEach(function (el) {
				var n = parseInt(el.getAttribute('data-jaam-slide'), 10);
				el.hidden = n !== index;
				if (n === index && el.getAttribute('data-jaam-art')) {
					banner.classList.remove.apply(
						banner.classList,
						Array.prototype.filter.call(banner.classList, function (c) {
							return c.indexOf('slide-') === 0;
						})
					);
					banner.classList.add('slide-' + el.getAttribute('data-jaam-art'));
				}
			});
			dots.forEach(function (dot, di) {
				if (di === index) {
					dot.setAttribute('aria-current', 'true');
				} else {
					dot.removeAttribute('aria-current');
				}
			});
		}

		function move(by) {
			show(index + by);
		}

		banner.querySelectorAll('[data-jaam-hero-prev]').forEach(function (btn) {
			btn.addEventListener('click', function () { move(-1); });
		});
		banner.querySelectorAll('[data-jaam-hero-next]').forEach(function (btn) {
			btn.addEventListener('click', function () { move(1); });
		});
		dots.forEach(function (dot) {
			dot.addEventListener('click', function () {
				show(parseInt(dot.getAttribute('data-jaam-hero-dot'), 10) || 0);
			});
		});

		// جهت کیبورد عین رفرنس: ArrowRight ← قبلی، ArrowLeft ← بعدی (RTL).
		banner.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight') move(-1);
			else if (e.key === 'ArrowLeft') move(1);
			else return;
			e.preventDefault();
		});

		// سوایپ لمسی عین رفرنس: آستانه ۴۲px و نسبت ۱٫۴ نسبت به حرکت عمودی.
		banner.addEventListener('touchstart', function (e) {
			var t = e.touches[0];
			touchStart = [t.clientX, t.clientY];
		}, { passive: true });
		banner.addEventListener('touchend', function (e) {
			if (!touchStart) return;
			var t = e.changedTouches[0];
			var dx = t.clientX - touchStart[0];
			var dy = t.clientY - touchStart[1];
			if (Math.abs(dx) > Math.max(42, Math.abs(dy) * 1.4)) move(dx > 0 ? 1 : -1);
			touchStart = null;
		}, { passive: true });

		show(0);
	});

	/* ---------------- ریل‌های محصول ---------------- */
	document.querySelectorAll('[data-jaam-rail]').forEach(function (section) {
		var track = section.querySelector('.product-rail');
		if (!track || !track.children.length) return;

		// عین advance رفرنس: اسکرول نرم دوکارتی با گردش حلقوی در ابتدا/انتها (RTL).
		function advance(direction) {
			var max = track.scrollWidth - track.clientWidth;
			var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
			var step = (track.children[0].getBoundingClientRect().width + gap) * 2;
			var now = Math.abs(track.scrollLeft);
			track.scrollTo({
				left: direction === 1 && now >= max - 2
					? 0
					: direction === -1 && now <= 2
						? -max
						: -now - direction * step,
				behavior: 'smooth',
			});
		}

		section.querySelectorAll('[data-jaam-rail-next]').forEach(function (btn) {
			btn.addEventListener('click', function () { advance(1); });
		});
		section.querySelectorAll('[data-jaam-rail-prev]').forEach(function (btn) {
			btn.addEventListener('click', function () { advance(-1); });
		});
	});

	/* ---------------- گالری تک‌محصول ---------------- */
	var mainImage = document.querySelector('[data-jaam-main-image]');
	var modalImage = document.querySelector('[data-jaam-modal-image]');

	function setGalleryImage(src, alt) {
		if (mainImage && src) {
			mainImage.src = src;
			if (alt) mainImage.alt = alt;
		}
		if (modalImage && src) {
			modalImage.src = src;
			if (alt) modalImage.alt = alt;
		}
		document.querySelectorAll('[data-jaam-thumb]').forEach(function (thumb) {
			var active = thumb.getAttribute('data-jaam-thumb') === src;
			thumb.classList.toggle('active', active);
			thumb.setAttribute('aria-pressed', active ? 'true' : 'false');
		});
	}

	document.querySelectorAll('[data-jaam-thumb]').forEach(function (thumb) {
		thumb.addEventListener('click', function () {
			setGalleryImage(thumb.getAttribute('data-jaam-thumb'), thumb.getAttribute('data-jaam-alt') || '');
		});
	});

	var zoomOpen = document.querySelector('[data-jaam-open-viewer]');
	if (zoomOpen) {
		zoomOpen.addEventListener('click', function () {
			if (window.JaamUI && typeof window.JaamUI.open === 'function') {
				window.JaamUI.open('jaam-image-viewer');
			} else {
				var dlg = document.getElementById('jaam-image-viewer');
				if (dlg && typeof dlg.showModal === 'function' && !dlg.open) dlg.showModal();
			}
		});
	}

	/* ---------------- تب‌های مشخصات/درباره ---------------- */
	document.querySelectorAll('[data-jaam-tabs]').forEach(function (wrap) {
		var tabs = Array.prototype.slice.call(wrap.querySelectorAll('[data-jaam-tab]'));
		var panels = {};
		wrap.querySelectorAll('[data-jaam-tab-panel]').forEach(function (panel) {
			panels[panel.getAttribute('data-jaam-tab-panel')] = panel;
		});
		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				var key = tab.getAttribute('data-jaam-tab');
				tabs.forEach(function (t) {
					var on = t === tab;
					t.classList.toggle('active', on);
					t.setAttribute('aria-selected', on ? 'true' : 'false');
					t.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				Object.keys(panels).forEach(function (k) {
					panels[k].hidden = k !== key;
				});
			});
		});
	});

	/* ---------------- انتخاب رنگ متغیر ---------------- */
	document.querySelectorAll('[data-jaam-color]').forEach(function (option) {
		option.addEventListener('click', function () {
			var group = option.closest('[data-jaam-colors]');
			if (group) {
				group.querySelectorAll('[data-jaam-color]').forEach(function (o) {
					o.classList.toggle('active', o === option);
					o.setAttribute('aria-pressed', o === option ? 'true' : 'false');
				});
			}
			var label = option.getAttribute('data-jaam-price-label');
			var priceEl = document.querySelector('[data-jaam-price-amount]');
			if (label && priceEl) {
				priceEl.textContent = label;
			}
			var nameEl = document.querySelector('[data-jaam-color-name-display]');
			if (nameEl && option.getAttribute('data-jaam-color-name')) {
				nameEl.textContent = option.getAttribute('data-jaam-color-name');
			}
		});
	});

	/* ---------------- فرم فیلتر آرشیو ---------------- */
	function toLatinDigits(value) {
		return String(value)
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });
	}

	function formatFaPrice(value) {
		var latin = toLatinDigits(value).replace(/[^\d]/g, '');
		if (!latin) return '';
		return Number(latin).toLocaleString('fa-IR').replace(/٬/g, '٬');
	}

	function initFilterForm(form, autoSubmit) {
		var minInput = form.querySelector('input[name="min"]');
		var maxInput = form.querySelector('input[name="max"]');
		var errorEl = form.querySelector('.form-error');

		[minInput, maxInput].forEach(function (input) {
			if (!input) return;
			input.addEventListener('input', function () {
				input.value = formatFaPrice(input.value);
			});
			input.addEventListener('blur', function () {
				input.value = formatFaPrice(input.value);
			});
		});

		form.addEventListener('submit', function (e) {
			[minInput, maxInput].forEach(function (input) {
				if (input) input.value = toLatinDigits(input.value).replace(/[^\d]/g, '');
			});
			var min = minInput ? parseInt(toLatinDigits(minInput.value), 10) || 0 : 0;
			var max = maxInput ? parseInt(toLatinDigits(maxInput.value), 10) || 0 : 0;
			if (min > 0 && max > 0 && max <= min) {
				e.preventDefault();
				if (errorEl) {
					errorEl.textContent = 'حداکثر قیمت باید از حداقل قیمت بیشتر باشد.';
					errorEl.hidden = false;
				}
				if (maxInput) maxInput.focus();
			}
		});

		if (autoSubmit) {
			form.addEventListener('change', function (e) {
				if (e.target === minInput || e.target === maxInput) return;
				form.requestSubmit ? form.requestSubmit() : form.submit();
			});
		}
	}

	// فرم دسکتاپ: سابمیت خودکار روی تغییر (عین رفرنس)؛ شیت موبایل دکمه اعمال دارد.
	document.querySelectorAll('[data-jaam-filter-form]').forEach(function (form) {
		var inDialog = !!form.closest('dialog');
		initFilterForm(form, !inDialog);
	});

	// سلکت مرتب‌سازی موبایل: با تغییر انتخاب فرم را می‌فرستد.
	document.querySelectorAll('[data-jaam-mobile-sort]').forEach(function (select) {
		select.addEventListener('change', function () {
			var form = select.form;
			if (form) form.requestSubmit ? form.requestSubmit() : form.submit();
		});
	});
})();
