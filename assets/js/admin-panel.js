/*
 * jaamstore — admin-panel.js
 * منطق تب‌ها، تکرارگرهای Drag & Drop، آپلودر رسانه، گالری استودیویی،
 * انتخابگر رنگ/آیکون، جستجوگرهای AJAX محصول/دسته و ذخیره AJAX پنل ادمین.
 */
(function ($) {
	'use strict';

	var cfg = window.JaamAdmin || { ajaxUrl: '', nonce: '', studio: { store: [], fallbacks: [] }, i18n: {} };
	// فضای نام توابع مشترک بین پنل و اسکریپت‌های متاباکس‌ها
	// (JaamAdmin در فوتر بازنویسی می‌شود؛ این شیء دست‌نخورده می‌ماند).
	var fns = (window.JaamAdminFns = window.JaamAdminFns || {});

	/* ————— تب‌ها ————— */
	function initTabs() {
		var $tabs = $('.jaam-tab');

		$tabs.on('click', function () {
			activateTab($(this).data('tab'));
		});

		var hash = (window.location.hash || '').replace('#', '');
		if (hash && $('#jaam-panel-' + hash).length) {
			activateTab(hash);
		}
	}

	function activateTab(tab) {
		$('.jaam-tab')
			.removeClass('is-active')
			.attr('aria-selected', 'false')
			.filter('[data-tab="' + tab + '"]')
			.addClass('is-active')
			.attr('aria-selected', 'true');

		$('.jaam-panel').removeClass('is-active');
		$('#jaam-panel-' + tab).addClass('is-active');

		if (window.history && window.history.replaceState) {
			window.history.replaceState(null, '', '#' + tab);
		}
	}

	/* ————— سریال‌سازی فرم به شیء تو در تو ————— */
	function parsePath(path) {
		var keys = [];
		var re = /([^.[\]]+)|\[([^\]]*)\]/g;
		var m;
		while ((m = re.exec(path)) !== null) {
			keys.push(m[1] !== undefined ? m[1] : m[2]);
		}
		return keys;
	}

	function assign(obj, keys, value) {
		var cur = obj;
		for (var i = 0; i < keys.length; i++) {
			var key = keys[i];
			var last = i === keys.length - 1;
			var next = keys[i + 1];
			if (last) {
				cur[key] = value;
			} else {
				if (cur[key] === undefined || cur[key] === null || typeof cur[key] !== 'object') {
					cur[key] = /^\d+$/.test(next) ? [] : {};
				}
				cur = cur[key];
			}
		}
		return obj;
	}

	function serializeTab(tab) {
		var data = {};
		$('#jaam-panel-' + tab)
			.find('[name]')
			.each(function () {
				var $el = $(this);
				var name = $el.attr('name');
				if (!name) return;

				var type = ($el.attr('type') || '').toLowerCase();
				var value;

				if (type === 'checkbox') {
					value = $el.is(':checked');
					if (value && $el.val() && $el.val() !== 'on') {
						value = $el.val() === '1' || $el.val() === 'true' ? true : $el.val();
					}
				} else if (type === 'radio') {
					if (!$el.is(':checked')) return;
					value = $el.val();
				} else {
					value = $el.val();
				}

				var keys = parsePath(name);
				// شناسه‌های محصولات دستی: رشتهٔ «۱,۲» ← آرایهٔ عددی (قرارداد ذخیره‌سازی).
				if (keys[keys.length - 1] === 'ids' && typeof value === 'string') {
					value = value.split(',').filter(Boolean);
				}
				assign(data, keys, value);
			});
		return data;
	}

	/* ————— اعلان ————— */
	function toast(message, isError) {
		var $t = $('.jaam-toast');
		if (!$t.length) {
			$t = $('<div class="jaam-toast" role="status"></div>').appendTo('body');
		}
		$t.text(message || '').toggleClass('is-error', !!isError).prop('hidden', false);
		clearTimeout(toast._timer);
		toast._timer = setTimeout(function () {
			$t.prop('hidden', true);
		}, 2600);
	}

	function ajax(action, payload) {
		return $.ajax({
			url: cfg.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: $.extend({ action: action, nonce: cfg.nonce }, payload || {})
		});
	}

	/* ————— ذخیره / بازنشانی ————— */
	function initSave() {
		$(document).on('click', '[data-jaam-save]', function (e) {
			e.preventDefault();
			var tab = $(this).data('jaam-save');
			var $btn = $(this).prop('disabled', true);

			ajax('jaamstore_save_options', { tab: tab, data: JSON.stringify(serializeTab(tab)) })
				.done(function (res) {
					toast(res && res.success && res.data ? res.data.message : cfg.i18n.saved || 'ذخیره شد ✓');
				})
				.fail(function (xhr) {
					var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || 'خطا در ذخیره‌سازی';
					toast(msg, true);
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});

		$(document).on('click', '[data-jaam-reset]', function (e) {
			e.preventDefault();
			var tab = $(this).data('jaam-reset');
			if (!window.confirm('کل این بخش به مقادیر پیش‌فرض رفرنس بازنشانی شود؟')) return;

			ajax('jaamstore_reset_tab', { tab: tab }).done(function () {
				window.location.hash = tab;
				window.location.reload();
			});
		});
	}

	/* ————— تکرارگرها: افزودن/حذف/جابه‌جایی/شماره‌گذاری ————— */

	/**
	 * بازنویسی نام‌ها و data-index یک تکرارگر عمومی بر اساس data-path.
	 * بدون این بازشماری، حذف آیتم میانی دو فیلد با یک name می‌سازد
	 * و PHP هنگام ذخیره، آخرین مقدار را نگه می‌دارد (از دست رفتن داده).
	 */
	function renumberRepeater($list) {
		var path = String($list.closest('[data-jaam-repeater]').data('path') || '');
		if (!path) return;
		var esc = path.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		var re = new RegExp('^' + esc + '\\[\\d+\\]');

		$list.children('.jaam-rep-item').each(function (i) {
			var $item = $(this).attr('data-index', i);
			$item.find('[name]').each(function () {
				var n = $(this).attr('name') || '';
				$(this).attr('name', n.replace(re, path + '[' + i + ']'));
			});
			var $legend = $item.children('legend');
			var text = ($legend.text() || '').trim();
			if ($legend.length && (/^#\d+$/.test(text) || text === '#N')) {
				$legend.text('#' + (i + 1));
			}
		});
	}

	/**
	 * بازنویسی ایندکسِ اولِ نام‌ها برای لیست‌هایی با پیشوند ثابت
	 * (مگامنو، گروه‌های مشخصات فنی و…).
	 */
	function renumberPrefixed($list, prefix) {
		var re = new RegExp('^' + prefix + '\\[\\d+\\]');
		$list.children().each(function (i) {
			var $item = $(this).attr('data-index', i);
			$item.find('[name]').each(function () {
				var n = $(this).attr('name') || '';
				$(this).attr('name', n.replace(re, prefix + '[' + i + ']'));
			});
		});
	}

	function renumberSections($list) {
		$list.children('.jaam-section-row').each(function (i) {
			$(this)
				.find('input[type="hidden"], input[type="checkbox"]')
				.each(function () {
					var name = $(this).attr('name') || '';
					$(this).attr('name', name.replace(/\[\d+\]/, '[' + i + ']'));
				});
			$(this).attr('data-index', i);
		});
	}

	/** هدایت بازشماری بر اساس نوع لیست والد. */
	function renumberContainer($el) {
		if (!$el || !$el.length) return;
		if ($el.hasClass('jaam-repeater-list')) {
			renumberRepeater($el);
		} else if ($el.hasClass('jaam-mega')) {
			renumberPrefixed($el, 'megamenu');
		} else if ($el.hasClass('jaam-spec-groups')) {
			renumberPrefixed($el, 'spec_groups');
		} else if ($el.hasClass('jaam-sections')) {
			renumberSections($el);
		} else if ($el.hasClass('jaam-faq-sections') || $el.hasClass('jaam-faq-items')) {
			if (fns.renumberFaq) fns.renumberFaq($el.closest('[data-jaam-faq]'));
		} else if ($el.hasClass('jaam-clauses')) {
			if (fns.renumberTerms) fns.renumberTerms($el);
		} else if ($el.hasClass('jaam-channel-list')) {
			if (fns.renumberChannels) fns.renumberChannels($el);
		}
	}

	/** فعال‌سازی Drag & Drop روی همه لیست‌های مرتب‌شونده (با قفل ضدتکرار). */
	function refreshSortables($scope) {
		var sel = '.jaam-repeater-list, .jaam-mega, .jaam-sections, .jaam-faq-sections, .jaam-faq-items, .jaam-clauses, .jaam-channel-list';
		var $base = $scope && $scope.length ? $scope : $(document);
		$base.find(sel).addBack(sel).each(function () {
			makeSortable($(this));
		});
	}
	fns.refreshSortables = refreshSortables;

	function initRepeater() {
		$(document).on('click', '[data-jaam-add]', function (e) {
			e.preventDefault();
			var $wrap = $(this).closest('[data-jaam-repeater]');
			var $tpl = $wrap.children('script.jaam-tpl');
			var $list = $wrap.children('.jaam-repeater-list');
			var index = $list.children('.jaam-rep-item').length;
			var html = $tpl.html().replace(/\{\{i\}\}/g, String(index));
			$list.append(html);
			renumberRepeater($list);
			makeSortable($list);
		});

		$(document).on('click', '[data-jaam-del]', function (e) {
			e.preventDefault();
			var $item = $(this).closest('.jaam-rep-item, .jaam-spec-row, .jaam-section-row, .jaam-faq-item');
			if (!$item.length) return;
			var $parent = $item.parent();
			$item.remove();
			renumberContainer($parent);
		});

		// گروه مگامنو.
		$(document).on('click', '[data-jaam-mega-add]', function (e) {
			e.preventDefault();
			var $wrap = $(this).closest('[data-jaam-repeater]');
			var $tpl = $wrap.children('script.jaam-tpl');
			var $list = $wrap.children('.jaam-mega');
			var index = $list.children('.jaam-mega-group').length;
			var html = $tpl.html().replace(/\{\{g\}\}/g, String(index));
			$list.append(html);
			renumberPrefixed($list, 'megamenu');
			makeSortable($list);
		});

		// گروه مشخصات فنی.
		$(document).on('click', '[data-jaam-add-spec]', function (e) {
			e.preventDefault();
			var $wrap = $(this).closest('[data-jaam-repeater]');
			var $list = $wrap.children('.jaam-spec-groups');
			var index = $list.children('.jaam-spec-row').length;
			var html = $wrap.children('script.jaam-tpl').html().replace(/\{\{i\}\}/g, String(index));
			$list.append(html);
			renumberPrefixed($list, 'spec_groups');
		});

		// جابه‌جایی بخش‌های صفحه اصلی با دکمه.
		$(document).on('click', '[data-sec-up]', function () {
			var $row = $(this).closest('.jaam-section-row');
			$row.prev('.jaam-section-row').length && $row.insertBefore($row.prev('.jaam-section-row'));
			renumberSections($row.parent());
		});
		$(document).on('click', '[data-sec-down]', function () {
			var $row = $(this).closest('.jaam-section-row');
			$row.next('.jaam-section-row').length && $row.insertAfter($row.next('.jaam-section-row'));
			renumberSections($row.parent());
		});

		// جمع‌کردن (Collapse) با کلیک روی legend — خواستهٔ صریح سند فاز ۲.
		$(document).on('click', '.jaam-rep-item > legend, .jaam-mega-group > legend', function (e) {
			if ($(e.target).is('button, a, input')) return;
			if (makeSortable.lastAt && Date.now() - makeSortable.lastAt < 350) return; // پس از درگ، کلیک نادیده گرفته شود
			$(this).parent().toggleClass('is-collapsed');
		});

		refreshSortables($(document));
	}

	function makeSortable($el) {
		if (!$.fn.sortable || !$el || !$el.length || $el.data('jaam-sortable')) return;
		$el.sortable({
			items: '> .jaam-rep-item, > .jaam-mega-group, > .jaam-section-row, > .jaam-faq-item',
			handle: '.jaam-handle, legend, .jaam-rep-item, .jaam-faq-item',
			opacity: 0.9,
			placeholder: 'ui-sortable-placeholder',
			stop: function () {
				makeSortable.lastAt = Date.now();
				renumberContainer($el);
			}
		});
		$el.data('jaam-sortable', 1);
	}

	/* ————— رسانه وردپرس + گالری استودیویی ————— */
	function initImages() {
		$(document).on('click', '[data-media]', function (e) {
			e.preventDefault();
			var $field = $(this).closest('[data-jaam-image]');
			var frame = wp.media({
				title: cfg.i18n.useMedia || 'انتخاب تصویر',
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var url = frame.state().get('selection').first().toJSON().url;
				setImage($field, url, url);
			});
			frame.open();
		});

		$(document).on('click', '[data-clear]', function (e) {
			e.preventDefault();
			var $field = $(this).closest('[data-jaam-image]');
			setImage($field, '', '');
		});

		$(document).on('click', '[data-studio-picker]', function (e) {
			e.preventDefault();
			openStudio($(this).closest('[data-jaam-image]'));
		});
	}

	function setImage($field, value, url) {
		$field.find('input[type="hidden"]').first().val(value);
		var $prev = $field.find('.jaam-image-preview');
		$prev.html(url ? $('<img>').attr('src', url) : '<span class="jaam-image-empty">—</span>');
	}

	function openStudio($field) {
		if ($('.jaam-studio-backdrop').length) return;

		var groups = {};
		(cfg.studio.store || []).concat(cfg.studio.fallbacks || []).forEach(function (item) {
			(groups[item.group] = groups[item.group] || []).push(item);
		});

		var $backdrop = $('<div class="jaam-studio-backdrop"></div>');
		var $modal = $('<div class="jaam-studio-modal" role="dialog" aria-modal="true"></div>');
		$modal.append('<h2>' + (cfg.i18n.pickStudio || 'انتخاب از گالری استودیویی جم استور') + '</h2>');
		$modal.append('<p class="jaam-studio-hint">۲۳ تصویر استودیویی + ۱۰ تصویر پیش‌فرض قالب — یا از رسانه وردپرس استفاده کنید.</p>');

		Object.keys(groups).forEach(function (groupName) {
			var $g = $('<div class="jaam-studio-group"></div>').append('<h3>' + groupName + '</h3>');
			var $grid = $('<div class="jaam-studio-grid"></div>');
			groups[groupName].forEach(function (item) {
				var $item = $('<button type="button" class="jaam-studio-item"></button>');
				$item.append($('<img>').attr('src', item.url));
				$item.append($('<em></em>').text(item.label));
				$item.on('click', function () {
					setImage($field, item.file, item.url);
					$backdrop.remove();
				});
				$grid.append($item);
			});
			$g.append($grid);
			$modal.append($g);
		});

		$backdrop.on('click', function (e) {
			if (e.target === $backdrop[0]) $backdrop.remove();
		});
		$backdrop.append($modal).appendTo('body');
	}

	/* ————— آیکون و رنگ ————— */
	function initIcons() {
		$(document).on('click', '.jaam-icon-pick', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var $field = $btn.closest('.jaam-icons');
			$field.find('.jaam-icon-pick').removeClass('is-active');
			$btn.addClass('is-active');
			$field.find('input[type="hidden"]').first().val($btn.data('icon'));
		});
	}

	function initColors() {
		$(document).on('input', '.jaam-color input[type="color"]', function () {
			var $wrap = $(this).closest('.jaam-color');
			$wrap.find('.jaam-color-text').val(this.value);
			$(this).siblings('input[type="hidden"]').val(this.value);
			$wrap.find('input[type="hidden"]').first().val(this.value);
		});
		$(document).on('input', '.jaam-color .jaam-color-text', function () {
			var val = this.value;
			if (/^#[0-9a-fA-F]{6}$/.test(val)) {
				$(this).closest('.jaam-color').find('input[type="color"]').val(val);
				$(this).closest('.jaam-color').find('input[type="hidden"]').first().val(val);
			}
		});
	}

	/* ————— جستجوگرهای AJAX ————— */
	function initAjaxSearch() {
		$(document).on('input', '.jaam-ajax .jaam-ajax-label', function () {
			var $field = $(this).closest('[data-jaam-ajax]');
			var $input = $(this);
			clearTimeout($input.data('timer'));

			var q = $input.val().trim();
			var $results = $field.find('.jaam-ajax-results');

			if (q.length < 1) {
				$results.hide().empty();
				return;
			}

			$input.data(
				'timer',
				setTimeout(function () {
					$results.text(cfg.i18n.searching || 'در حال جستجو…').prop('hidden', false).show();

					ajax('jaamstore_search', {
						q: q,
						type: $field.data('jaam-ajax'),
						taxonomy: $field.data('taxonomy') || 'product_cat'
					}).done(function (res) {
						var items = (res && res.success && res.data.results) || [];
						$results.empty();

						if (!items.length) {
							$results.text(cfg.i18n.noResults || 'نتیجه‌ای پیدا نشد.');
							return;
						}

						items.forEach(function (item) {
							var $b = $('<button type="button"></button>').text(item.name);
							$b.on('click', function () {
								if ($field.data('jaam-ajax') === 'product') {
									addProductChip($field, item);
								} else {
									$field.find('input[type="hidden"]').first().val(item.id);
									$input.val(item.name);
									$results.hide().empty();
								}
							});
							$results.append($b);
						});
					});
				}),
				260
			);
		});

		$(document).on('focusin', '.jaam-ajax .jaam-ajax-label', function () {
			if ($(this).val().trim()) $(this).trigger('input');
		});

		$(document).on('click', function (e) {
			if (!$(e.target).closest('[data-jaam-ajax]').length) {
				$('.jaam-ajax-results').hide();
			}
		});

		$(document).on('click', '[data-chip-del]', function () {
			var $chip = $(this).closest('.jaam-chip');
			var $field = $chip.closest('[data-jaam-ajax]');
			var id = String($chip.data('id'));
			var $hidden = $field.find('input[type="hidden"]').first();
			var ids = String($hidden.val() || '')
				.split(',')
				.filter(function (x) {
					return x && x !== id;
				});
			$hidden.val(ids.join(','));
			$chip.remove();
		});
	}

	function addProductChip($field, item) {
		var $hidden = $field.find('input[type="hidden"]').first();
		var ids = String($hidden.val() || '')
			.split(',')
			.filter(Boolean);
		if (ids.indexOf(String(item.id)) !== -1) return;
		ids.push(String(item.id));
		$hidden.val(ids.join(','));

		var $chip = $('<span class="jaam-chip"></span>')
			.attr('data-id', item.id)
			.text(item.name + ' ');
		$chip.append($('<b data-chip-del>&times;</b>'));
		$field.find('.jaam-picked').append($chip);
		$field.find('.jaam-ajax-label').val('').focus();
		$field.find('.jaam-ajax-results').hide().empty();
	}

	/* ————— ابزارها: ساخت صفحه، ایندکس، برون‌بری/درون‌ریزی ————— */
	function initTools() {
		$(document).on('click', '[data-jaam-build-pages]', function (e) {
			e.preventDefault();
			var $btn = $(this).prop('disabled', true);
			var $out = $('.jaam-build-result').text('…');
			ajax('jaamstore_build_pages').done(function (res) {
				$out.text(res && res.success ? res.data.message : 'خطا');
				$btn.prop('disabled', false);
			});
		});

		$(document).on('click', '[data-jaam-rebuild-index]', function (e) {
			e.preventDefault();
			var $btn = $(this).prop('disabled', true);
			var $out = $('.jaam-rebuild-result').text('…');
			ajax('jaamstore_rebuild_index').done(function (res) {
				$out.text(res && res.success ? res.data.message : 'خطا');
				$btn.prop('disabled', false);
			});
		});

		$(document).on('click', '[data-jaam-export]', function (e) {
			e.preventDefault();
			ajax('jaamstore_export').done(function (res) {
				if (!res || !res.success) return;
				var blob = new Blob([JSON.stringify(res.data.options, null, 2)], { type: 'application/json' });
				var a = document.createElement('a');
				a.href = URL.createObjectURL(blob);
				a.download = res.data.file || 'jaamstore-options.json';
				document.body.appendChild(a);
				a.click();
				a.remove();
			});
		});

		$(document).on('change', '[data-jaam-import]', function () {
			var file = this.files && this.files[0];
			if (!file) return;
			var reader = new FileReader();
			reader.onload = function () {
				ajax('jaamstore_import', { json: String(reader.result) }).done(function (res) {
					toast(res && res.success ? res.data.message : 'خطا در درون‌ریزی', !(res && res.success));
					if (res && res.success) setTimeout(function () { window.location.reload(); }, 900);
				});
			};
			reader.readAsText(file);
		});
	}

	$(function () {
		initTabs();
		initSave();
		initRepeater();
		initImages();
		initIcons();
		initColors();
		initAjaxSearch();
		initTools();
	});
})(jQuery);
