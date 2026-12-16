/**
 * admin-panel.js — منطق داشبورد کلاسیک جم استور و متاباکس‌ها (فاز ۲)
 *
 * - تب‌های عمودی با حفظ تب فعال در URL Hash
 * - تکرارگرهای مرتب‌شونده: افزودن، حذف، جمع‌کردن و Drag & Drop (HTML5)
 * - فیلد تصویر: رسانه وردپرس (wp.media) + گالری آماده استودیویی جم استور
 * - انتخابگر آیکون Lucide و پالت رنگ محصول
 * - جستجوگر AJAX محصولات/دسته‌ها
 * - ذخیره آنی تنظیمات هر تب با AJAX + بازنشانی بخش + برون‌بری/درون‌ریزی JSON
 *
 * قرارداد نام‌گذاری فیلدها: نمونه جدید از <template data-jaam-repeater-template>
 * کلون می‌شود و جای‌نگهدارهای __INDEX__ و __QINDEX__ با شناسه یکتا جایگزین
 * می‌شوند؛ سمت PHP هنگام sanitization کلیدها را با array_values بازشماری می‌کند.
 */
(function () {
  'use strict';

  var cfg = window.jaamAdmin || {};
  var nonce = cfg.nonce || '';
  var ajaxUrl = cfg.ajaxUrl || '/wp-admin/admin-ajax.php';
  var i18n = cfg.i18n || {};
  var counter = 0;

  function uniqueIndex() {
    counter += 1;
    return 'x' + Date.now().toString(36) + counter;
  }

  function qs(selector, root) {
    return (root || document).querySelector(selector);
  }
  function qsa(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  }

  // همه عناصر منطبق در یک زیردرخت (شامل خود root اگر منطبق باشد)؛
  // برای bind کردن ویجت‌های آیتم‌های تازه‌کلون‌شده تکرارگرها لازم است.
  function scopedAll(selector, root) {
    if (!root || root === document) return qsa(selector, document);
    var out = qsa(selector, root);
    if (root.nodeType === 1 && root.matches && root.matches(selector)) out.unshift(root);
    return out;
  }

  function adminToast(message, isError) {
    if (window.JaamUI && window.JaamUI.toast) {
      window.JaamUI.toast(message);
      return;
    }
    var status = qs('.jaam-tab-panel.is-active .jaam-form-status') || qs('.jaam-form-status');
    if (status) {
      status.textContent = message;
      status.classList.toggle('is-error', !!isError);
    } else {
      window.alert(message);
    }
  }

  function postAjax(data) {
    var body = new FormData();
    Object.keys(data).forEach(function (key) {
      body.append(key, data[key]);
    });
    body.append('_ajax_nonce', nonce);
    return window
      .fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (res) {
        return res.json();
      });
  }

  /* ---------------- تب‌های داشبورد ---------------- */

  function activateTab(hash) {
    var links = qsa('[data-jaam-tab-link]');
    var target = hash && hash.indexOf('#jaam-') === 0 ? hash.slice(1) : 'jaam-tab-general';
    var found = false;
    links.forEach(function (link) {
      var panelId = link.getAttribute('data-jaam-tab-link');
      var panel = document.getElementById(panelId);
      var active = panelId === target;
      if (active) found = true;
      link.classList.toggle('is-active', active);
      link.setAttribute('aria-selected', active ? 'true' : 'false');
      if (panel) panel.classList.toggle('is-active', active);
    });
    if (!found && links.length) {
      // هش ناشناخته: تب اول فعال می‌شود (بازخوانی ساده، بدون حلقه‌ای که پنل اول را دوباره خاموش کند).
      activateTab('#' + links[0].getAttribute('data-jaam-tab-link'));
    }
  }

  function initTabs() {
    var links = qsa('[data-jaam-tab-link]');
    if (!links.length) return;
    links.forEach(function (link) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
        var id = link.getAttribute('data-jaam-tab-link');
        if (window.history && window.history.replaceState) {
          window.history.replaceState(null, '', '#' + id);
        }
        activateTab('#' + id);
      });
    });
    window.addEventListener('hashchange', function () {
      activateTab(window.location.hash);
    });
    activateTab(window.location.hash);
  }

  /* ---------------- تکرارگرها ---------------- */

  function itemTitle(item) {
    var source = qs('[data-jaam-item-title-source]', item);
    var titleEl = qs('.jaam-item-title', item);
    if (!source || !titleEl) return;
    var value = '';
    if (source.tagName === 'SELECT') {
      value = source.options[source.selectedIndex] ? source.options[source.selectedIndex].text : '';
    } else {
      value = source.value || '';
    }
    titleEl.textContent = value.trim() !== '' ? value.trim() : 'آیتم جدید';
  }

  function refreshTitles(root) {
    qsa('[data-jaam-repeater-item]', root || document).forEach(itemTitle);
  }

  // در نام‌های براکتی، توکن فقط در اولین سگمنت براکتی جایگزین می‌شود تا جای‌نگهدار
  // سطوح توکار (مثل __INDEX__ پرسش‌ها داخل بخش تازه‌کلون‌شده) برای کلون همان سطح
  // باقی بماند؛ وگرنه همه پرسش‌های افزوده‌شده کلید یکسان می‌گرفتند و در POST
  // روی هم نوشته می‌شدند. شناسه‌ها (بدون براکت) مثل قبل کامل جایگزین می‌شوند.
  function replaceIndexes(node, indexValue, qIndexValue) {
    qsa('[name], [id], [for]', node).forEach(function (el) {
      ['name', 'id', 'for'].forEach(function (attr) {
        var val = el.getAttribute(attr);
        if (!val) return;
        if (val.indexOf('[') !== -1) {
          var parts = val.split('[');
          for (var i = 0; i < parts.length; i++) {
            if (parts[i].indexOf('__INDEX__') !== -1) {
              parts[i] = parts[i].split('__INDEX__').join(indexValue);
              break;
            }
            if (parts[i].indexOf('__QINDEX__') !== -1) {
              parts[i] = parts[i].split('__QINDEX__').join(qIndexValue);
              break;
            }
          }
          el.setAttribute(attr, parts.join('['));
        } else {
          if (val.indexOf('__INDEX__') !== -1) val = val.split('__INDEX__').join(indexValue);
          if (val.indexOf('__QINDEX__') !== -1) val = val.split('__QINDEX__').join(qIndexValue);
          el.setAttribute(attr, val);
        }
      });
    });
  }

  function addRepeaterItem(repeater, fill) {
    if (!repeater) return null;
    // قالب و فهرست خودِ همین تکرارگر (فرزند مستقیم)؛ اولین قالب در ترتیب سند
    // ممکن است قالب تکرارگر توکارِ آیتم اول باشد و آیتم اشتباه کلون شود.
    var template = qs(':scope > template[data-jaam-repeater-template]', repeater);
    var list = qs(':scope > .jaam-repeater-items', repeater);
    if (!template || !list) return null;
    var fragment = template.content.cloneNode(true);
    var wrapper = document.createElement('div');
    wrapper.appendChild(fragment);
    var item = qs('[data-jaam-repeater-item]', wrapper);
    if (!item) return null;
    replaceIndexes(item, uniqueIndex(), uniqueIndex());
    list.appendChild(item);
    if (typeof fill === 'function') fill(item);
    itemTitle(item);
    bindRepeaterItem(item);
    initWidgets(item);
    return item;
  }

  function bindRepeaterItem(item) {
    if (!item || item.dataset.jaamItemBound) return;
    item.dataset.jaamItemBound = '1';
    var collapseBtn = qs('.jaam-item-collapse', item);
    if (collapseBtn) {
      collapseBtn.addEventListener('click', function () {
        item.classList.toggle('is-collapsed');
      });
    }
    // جابه‌جایی با دکمه (جایگزین در دسترس Drag & Drop برای لمسی/کیبورد).
    var moveUpBtn = qs('[data-jaam-move-up]', item);
    if (moveUpBtn) {
      moveUpBtn.addEventListener('click', function () {
        if (item.previousElementSibling && item.parentNode) {
          item.parentNode.insertBefore(item, item.previousElementSibling);
        }
      });
    }
    var moveDownBtn = qs('[data-jaam-move-down]', item);
    if (moveDownBtn) {
      moveDownBtn.addEventListener('click', function () {
        if (item.nextElementSibling && item.parentNode) {
          item.parentNode.insertBefore(item.nextElementSibling, item);
        }
      });
    }
    var removeBtn = qs('.jaam-item-remove', item);
    if (removeBtn && !removeBtn.dataset.jaamBound) {
      removeBtn.dataset.jaamBound = '1';
      removeBtn.addEventListener('click', function () {
        item.remove();
      });
    }
    var source = qs('[data-jaam-item-title-source]', item);
    if (source) {
      source.addEventListener('input', function () {
        itemTitle(item);
      });
      source.addEventListener('change', function () {
        itemTitle(item);
      });
    }
    // دکمه افزودن آیتم تو در تو (مثل پرسش‌های داخل بخش FAQ).
    var nestedAdd = qs('[data-jaam-nested-add]', item);
    if (nestedAdd && !nestedAdd.dataset.jaamBound) {
      nestedAdd.dataset.jaamBound = '1';
      nestedAdd.addEventListener('click', function () {
        var nestedRepeater = nestedAdd.closest('[data-jaam-repeater]');
        addRepeaterItem(nestedRepeater);
      });
    }
    initDrag(item);
  }

  // یک هندلر سراسری mouseup برای همه آیتم‌ها (قبلاً هر آیتم یک لیسنر جدید روی document می‌افزود).
  var dragMouseupBound = false;
  function bindDragMouseupOnce() {
    if (dragMouseupBound) return;
    dragMouseupBound = true;
    document.addEventListener('mouseup', function () {
      qsa('[data-jaam-repeater-item][draggable="true"]').forEach(function (el) {
        el.removeAttribute('draggable');
      });
    });
  }

  function initDrag(item) {
    var handle = qs('[data-jaam-drag-handle]', item);
    if (!handle) return;
    bindDragMouseupOnce();
    handle.addEventListener('mousedown', function () {
      item.setAttribute('draggable', 'true');
    });
    item.addEventListener('dragstart', function (event) {
      item.classList.add('is-dragging');
      if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        try {
          event.dataTransfer.setData('text/plain', 'jaam-repeater-item');
        } catch (e) {}
      }
    });
    item.addEventListener('dragend', function () {
      item.classList.remove('is-dragging');
      item.removeAttribute('draggable');
    });
    item.addEventListener('dragover', function (event) {
      var dragging = qs('.jaam-repeater-item.is-dragging');
      if (!dragging || dragging === item) return;
      // فقط داخل همان لیست: درگ نباید آیتم را به تکرارگر دیگر (یا سطح توکار) ببرد
      // چون ساختار POST و نام فیلدها به هم می‌ریزد.
      if (dragging.parentNode !== item.parentNode) return;
      event.preventDefault();
      var list = item.parentNode;
      if (!list) return;
      var rect = item.getBoundingClientRect();
      var after = event.clientY < rect.top + rect.height / 2;
      // در لیست عمودی RTL هم ترتیب سند همان ترتیب نمایش است.
      if (after) {
        list.insertBefore(dragging, item);
      } else {
        list.insertBefore(dragging, item.nextSibling);
      }
    });
  }

  // بازشماری ایندکس نام فیلدهای تکرارگرها بر اساس ترتیب DOM، درست پیش از ارسال فرم.
  // کلون‌های توکار (مثل پرسش‌های FAQ داخل بخش تازه‌افزوده) ممکن است پیشوند والد اشتباه داشته
  // باشند؛ این بازشماری در هر سطح، سگمنت عددی درست را جایگزین می‌کند تا PHP ردیف‌ها را قاطی نکند.
  function bracketTokenSegment(name) {
    var parts = String(name || '').split('[');
    var seg = -1;
    parts.forEach(function (part, i) {
      if (seg === -1 && (part.indexOf('__INDEX__') !== -1 || part.indexOf('__QINDEX__') !== -1 || part.indexOf('__RINDEX__') !== -1)) {
        seg = i; // اولین سگمنت توکن = سطح همین تکرارگر (والد همیشه پیش از توکار می‌آید)
      }
    });
    return seg;
  }

  function rewriteBracketSegment(value, segIndex, newIndex) {
    if (!value || value.indexOf('[') === -1 || segIndex < 0) return value;
    var parts = value.split('[');
    if (segIndex >= parts.length) return value;
    parts[segIndex] = String(newIndex) + ']';
    return parts.join('[');
  }

  function renumberOneRepeater(repeater) {
    // فقط قالب خودِ تکرارگر (فرزند مستقیم)، نه قالب توکار آیتم‌ها.
    var template = qs(':scope > template[data-jaam-repeater-template]', repeater);
    if (!template || !template.content) return;
    // سطح این تکرارگر = کمینه اولین سگمنت توکن در میان همه فیلدهای قالب؛
    // مستقل از ترتیب فیلدها و از وجود قالب توکار پیش از اولین فیلد مستقیم.
    var seg = -1;
    template.content.querySelectorAll('[name]').forEach(function (probe) {
      var probeSeg = bracketTokenSegment(probe.getAttribute('name'));
      if (probeSeg >= 0 && (seg === -1 || probeSeg < seg)) seg = probeSeg;
    });
    if (seg < 0) return;
    qsa(':scope > .jaam-repeater-items > [data-jaam-repeater-item]', repeater).forEach(function (item, position) {
      qsa('[name]', item).forEach(function (el) {
        el.setAttribute('name', rewriteBracketSegment(el.getAttribute('name'), seg, position));
      });
      qsa('template[data-jaam-repeater-template]', item).forEach(function (tpl) {
        if (!tpl.content) return;
        tpl.content.querySelectorAll('[name]').forEach(function (el) {
          el.setAttribute('name', rewriteBracketSegment(el.getAttribute('name'), seg, position));
        });
      });
    });
  }

  function renumberAllRepeaters(root) {
    var repeaters = qsa('[data-jaam-repeater]', root || document);
    function domDepth(el) {
      var d = 0;
      while (el && el.parentElement) { d++; el = el.parentElement; }
      return d;
    }
    repeaters.sort(function (a, b) { return domDepth(a) - domDepth(b); }); // والدها پیش از فرزندان
    repeaters.forEach(renumberOneRepeater);
  }

  function initRepeaterRenumber() {
    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (form && form.querySelector && form.querySelector('[data-jaam-repeater]')) {
        renumberAllRepeaters(form);
      }
    }, true); // capture: پیش از هندلر ذخیره AJAX و پیش از submit بومی متاباکس‌ها
  }

  // bind کردن همه ویجت‌های داخل یک آیتم تازه‌افزوده‌شده (تصویر/آیکون/AJAX/تکرارگر توکار).
  function initWidgets(root) {
    initImageFields(root);
    initIconPickers(root);
    initAjaxSelects(root);
    initPalettes(root);
    initRepeaters(root);
  }

  function initRepeaters(root) {
    scopedAll('[data-jaam-repeater]', root).forEach(function (repeater) {
      var addBtn = qs('[data-jaam-repeater-add]', repeater);
      if (addBtn && !addBtn.dataset.jaamBound) {
        addBtn.dataset.jaamBound = '1';
        addBtn.addEventListener('click', function () {
          addRepeaterItem(repeater);
        });
      }
      // دکمه‌های افزودن تو در تو که مستقیم در repeater والد هستند (FAQ سطح بخش
      // از مسیر bindRepeaterItem پوشش داده می‌شوند؛ اینجا برای آیتم‌های سروری).
      qsa('[data-jaam-repeater-item]', repeater).forEach(function (item) {
        // bind فقط یک بار برای هر آیتم (پرچم روی خود آیتم).
        if (!item.dataset.jaamItemBound) {
          bindRepeaterItem(item);
        }
      });
    });
    // دکمه‌های nested-add که بیرون از آیتم بخش قرار دارند هم پوشش داده شوند.
    scopedAll('[data-jaam-nested-add]', root).forEach(function (btn) {
      if (btn.dataset.jaamBound) return;
      btn.dataset.jaamBound = '1';
      btn.addEventListener('click', function () {
        var nestedRepeater = btn.closest('[data-jaam-repeater]');
        addRepeaterItem(nestedRepeater);
      });
    });
    refreshTitles(root || document);
  }

  /* ---------------- فیلد تصویر ---------------- */

  function setImageValue(field, value, url) {
    var hidden = qs('.jaam-image-value', field);
    var preview = qs('.jaam-image-preview', field);
    if (hidden) hidden.value = value || '';
    if (preview) {
      if (url) {
        preview.src = url;
        field.classList.add('has-image');
      } else {
        preview.removeAttribute('src');
        field.classList.remove('has-image');
      }
    }
    qsa('.jaam-studio-item', field).forEach(function (btn) {
      btn.classList.toggle('is-selected', btn.getAttribute('data-value') === value);
    });
  }

  function initImageFields(root) {
    scopedAll('[data-jaam-image-field]', root).forEach(function (field) {
      if (field.dataset.jaamBound) return;
      field.dataset.jaamBound = '1';
      var mediaBtn = qs('.jaam-media-btn', field);
      if (mediaBtn) {
        mediaBtn.addEventListener('click', function () {
          if (!window.wp || !window.wp.media) return;
          var frame = window.wp.media({
            title: i18n.mediaTitle || 'انتخاب تصویر',
            button: { text: i18n.mediaButton || 'استفاده از این تصویر' },
            multiple: false
          });
          frame.on('select', function () {
            var selection = frame.state().get('selection');
            var first = selection && selection.first ? selection.first() : null;
            if (!first) return;
            var attachment = first.toJSON();
            var url = attachment.url || '';
            if (attachment.sizes && attachment.sizes.medium) url = attachment.sizes.medium.url;
            setImageValue(field, String(attachment.id), url);
          });
          frame.open();
        });
      }
      var studioBtn = qs('.jaam-studio-btn', field);
      var grid = qs('.jaam-studio-grid', field);
      if (studioBtn && grid) {
        studioBtn.addEventListener('click', function () {
          grid.hidden = !grid.hidden;
        });
      }
      var removeBtn = qs('.jaam-image-remove', field);
      if (removeBtn) {
        removeBtn.addEventListener('click', function () {
          setImageValue(field, '', '');
        });
      }
      qsa('.jaam-studio-item', field).forEach(function (btn) {
        btn.addEventListener('click', function () {
          setImageValue(field, btn.getAttribute('data-value'), btn.getAttribute('data-url'));
          if (grid) grid.hidden = true;
        });
      });
    });
  }

  /* ---------------- انتخابگر آیکون و پالت رنگ ---------------- */

  function initIconPickers(root) {
    scopedAll('[data-jaam-icon-picker]', root).forEach(function (picker) {
      if (picker.dataset.jaamBound) return;
      picker.dataset.jaamBound = '1';
      var hidden = qs('.jaam-icon-value', picker.parentNode) || picker.querySelector('input[type="hidden"]');
      // hidden input داخل همان wrapper فیلد است؛ نزدیک‌ترین والد مشترک را هم چک کن.
      if (!hidden) {
        var wrap = picker.closest('.jaam-field');
        hidden = wrap ? qs('.jaam-icon-value', wrap) : null;
      }
      qsa('.jaam-icon-option', picker).forEach(function (btn) {
        btn.addEventListener('click', function () {
          qsa('.jaam-icon-option', picker).forEach(function (b) {
            b.classList.remove('is-selected');
          });
          btn.classList.add('is-selected');
          if (hidden) hidden.value = btn.getAttribute('data-value') || '';
        });
      });
    });
  }

  function initPalettes(root) {
    scopedAll('[data-jaam-palette]', root).forEach(function (palette) {
      if (palette.dataset.jaamBound) return;
      palette.dataset.jaamBound = '1';
      var targetId = palette.getAttribute('data-jaam-palette');
      var repeater = document.getElementById(targetId);
      qsa('button[data-hex]', palette).forEach(function (btn) {
        btn.addEventListener('click', function () {
          var hex = btn.getAttribute('data-hex');
          var name = btn.getAttribute('data-name') || '';
          var item = addRepeaterItem(repeater, function (newItem) {
            var hexInput = qs('.jaam-color-hex', newItem);
            var nameInput = qs('.jaam-color-name', newItem);
            if (hexInput) hexInput.value = hex;
            if (nameInput) nameInput.value = name;
          });
          if (item) {
            var hexInput = qs('.jaam-color-hex', item);
            if (hexInput) hexInput.value = hex;
          }
        });
      });
    });
  }

  /* ---------------- جستجوگر AJAX محصول/دسته ---------------- */

  function initAjaxSelects(root) {
    scopedAll('[data-jaam-ajax-select]', root).forEach(function (wrap) {
      if (wrap.dataset.jaamBound) return;
      wrap.dataset.jaamBound = '1';
      var type = wrap.getAttribute('data-jaam-ajax-select');
      var input = qs('.jaam-ajax-input', wrap);
      var hidden = qs('.jaam-ajax-value', wrap);
      var results = qs('.jaam-ajax-results', wrap);
      // چیپ انتخاب بیرون از wrap جستجو و کنار آن (داخل .jaam-field) رندر می‌شود.
      var fieldWrap = wrap.closest ? wrap.closest('.jaam-field') : null;
      var chosen = fieldWrap ? qs('.jaam-ajax-chosen', fieldWrap) : qs('.jaam-ajax-chosen', wrap);
      var chosenText = chosen ? qs('.jaam-ajax-chosen-text', chosen) : null;
      var removeBtn = chosen ? qs('button', chosen) : null;
      if (!input || !hidden || !results) return;
      var timer = null;

      if (removeBtn) {
        removeBtn.addEventListener('click', function () {
          hidden.value = '';
          input.value = '';
          if (chosen) chosen.classList.remove('is-visible');
        });
      }

      // Enter داخل ورودی جستجو نباید فرم تب/متاباکس را submit کند.
      input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
          event.preventDefault();
        }
      });

      var searchSeq = 0;
      input.addEventListener('input', function () {
        window.clearTimeout(timer);
        // تایپ دستی یعنی انتخاب قبلی دیگر معتبر نیست: شناسه و چیپ پاک می‌شوند
        // تا متن نمایشی ورودی با شناسه ذخیره‌شده ناهمخوان نماند.
        if (hidden.value) {
          hidden.value = '';
          if (chosen) chosen.classList.remove('is-visible');
        }
        var q = input.value.trim();
        if (q.length < 2) {
          searchSeq++;
          results.classList.remove('is-open');
          results.innerHTML = '';
          return;
        }
        var mySeq = ++searchSeq;
        timer = window.setTimeout(function () {
          postAjax({
            action:
              type === 'categories'
                ? 'jaam_search_categories'
                : type === 'post_categories'
                  ? 'jaam_search_post_categories'
                  : 'jaam_search_products',
            q: q
          })
            .then(function (res) {
              // پاسخ قدیمی‌تر از جستجوی تازه‌تر نادیده گرفته می‌شود (race).
              if (mySeq !== searchSeq) return;
              results.innerHTML = '';
              var items = (res && res.data && res.data.items) || [];
              if (!items.length) {
                results.innerHTML =
                  '<div class="jaam-ajax-result" role="status">' +
                  (i18n.noResult || 'نتیجه‌ای پیدا نشد.') +
                  '</div>';
              } else {
                items.forEach(function (item) {
                  var btn = document.createElement('button');
                  btn.type = 'button';
                  btn.className = 'jaam-ajax-result';
                  btn.setAttribute('data-id', item.id);
                  btn.setAttribute('data-title', item.title);
                  var escText = function (s) {
                    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                  };
                  var escAttrValue = function (s) {
                    return escText(s).replace(/"/g, '&quot;');
                  };
                  var img = item.image
                    ? '<img src="' + escAttrValue(item.image) + '" alt="">'
                    : '';
                  btn.innerHTML =
                    img +
                    '<span>' +
                    escText(item.title) +
                    (item.sub ? '<small>' + escText(item.sub) + '</small>' : '') +
                    '</span>';
                  btn.addEventListener('click', function () {
                    hidden.value = String(item.id);
                    input.value = item.title;
                    if (chosen && chosenText) {
                      chosenText.textContent = item.title;
                      chosen.classList.add('is-visible');
                    }
                    results.classList.remove('is-open');
                    results.innerHTML = '';
                  });
                  results.appendChild(btn);
                });
              }
              results.classList.add('is-open');
            })
            .catch(function () {
              if (mySeq !== searchSeq) return;
              results.classList.remove('is-open');
            });
        }, 220);
      });

      bindAjaxOutsideOnce();
    });
  }

  // یک لیسنر document برای بستن نتایج همه جستجوگرها (قبلاً هر فیلد — و هر کلون
  // تکرارگر — یک لیسنر دائمی روی document می‌افزود و هرگز حذف نمی‌شد).
  var ajaxOutsideBound = false;
  function bindAjaxOutsideOnce() {
    if (ajaxOutsideBound) return;
    ajaxOutsideBound = true;
    document.addEventListener('click', function (event) {
      qsa('[data-jaam-ajax-select]').forEach(function (wrap) {
        if (wrap.contains(event.target)) return;
        var res = qs('.jaam-ajax-results', wrap);
        if (res) res.classList.remove('is-open');
      });
    });
  }

  /* ---------------- فرم‌های تنظیمات (ذخیره AJAX تبی) ---------------- */

  function initOptionForms() {
    qsa('form.jaam-options-form').forEach(function (form) {
      var status = qs('.jaam-form-status', form);
      var submitBtn = qs('button[type="submit"]', form);
      var saving = false;
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        // ارسال تکراری هم‌زمان دو revision می‌سازد و دومی 409 می‌خورد؛ در حین ذخیره قفل است.
        if (saving) return;
        saving = true;
        if (submitBtn) submitBtn.disabled = true;
        var section = form.getAttribute('data-section') || '';
        var body = new FormData(form);
        body.append('action', 'jaam_save_options');
        body.append('_ajax_nonce', nonce);
        if (status) {
          status.textContent = i18n.saving || 'در حال ذخیره…';
          status.classList.remove('is-error');
        }
        window
          .fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
          .then(function (res) {
            return res.json();
          })
          .then(function (res) {
            saving = false;
            if (submitBtn) submitBtn.disabled = false;
            if (res && res.success) {
              if (status) status.textContent = (res.data && res.data.message) || i18n.saved || 'ذخیره شد.';
              adminToast((res.data && res.data.message) || i18n.saved || 'ذخیره شد.');
              // همه فرم‌های تب‌ها یک revision مشترک دارند؛ پس از ذخیره موفق،
              // فیلد revision همه فرم‌ها (و فیلد ابزارها) تازه می‌شود تا ذخیره
              // پشت‌سرهم تب‌های دیگر بدون refresh صفحه با 409 رد نشود.
              if (res.data && res.data.revision != null) {
                document.querySelectorAll('input[name="jaam_revision"], #jaam-options-revision').forEach(function (f) {
                  f.value = String(res.data.revision);
                });
              }
            } else {
              var msg = (res && res.data && res.data.message) || i18n.error || 'خطا در ذخیره';
              if (status) {
                status.textContent = msg;
                status.classList.add('is-error');
              }
              adminToast(msg, true);
            }
          })
          .catch(function () {
            saving = false;
            if (submitBtn) submitBtn.disabled = false;
            if (status) {
              status.textContent = i18n.error || 'خطا در ذخیره';
              status.classList.add('is-error');
            }
            adminToast(i18n.error || 'خطا در ذخیره', true);
          });
      });

      var resetBtn = qs('[data-jaam-reset-section]', form);
      if (resetBtn) {
        resetBtn.addEventListener('click', function () {
          if (!window.confirm(i18n.confirmReset || 'این بخش به پیش‌فرض برگردد؟')) return;
          var revInput = form.querySelector('input[name="jaam_revision"]');
          postAjax({
            action: 'jaam_reset_options_section',
            section: form.getAttribute('data-section') || '',
            revision: revInput ? revInput.value : ''
          })
            .then(function (res) {
              if (res && res.success) {
                window.location.reload();
              } else {
                // پیام سرور (مثلاً راهنمای 409) گم نمی‌شود.
                adminToast((res && res.data && res.data.message) || i18n.error || 'خطا در بازنشانی', true);
              }
            })
            .catch(function () {
              adminToast(i18n.error || 'خطا در بازنشانی', true);
            });
        });
      }
    });
  }

  /* ---------------- ابزارها (تب ۷) ---------------- */

  function initTools() {
    var createBtn = document.getElementById('jaam-create-system-pages');
    if (createBtn) {
      createBtn.addEventListener('click', function () {
        if (!window.confirm(i18n.confirmPages || '')) return;
        createBtn.disabled = true;
        postAjax({ action: 'jaam_create_system_pages' })
          .then(function (res) {
            if (res && res.success) {
              var d = res.data || {};
              var msg =
                (i18n.pagesCreated || 'برگه‌های سیستمی آماده شدند.') +
                ' (' +
                (d.created_count || 0) +
                ' ساخته شد، ' +
                (d.skipped_count || 0) +
                ' از قبل بود)';
              adminToast(msg);
              // موفق: دکمه تا رفرش صفحه غیرفعال می‌ماند.
            } else {
              createBtn.disabled = false;
              adminToast((res && res.data && res.data.message) || i18n.error || 'خطا', true);
            }
          })
          .catch(function () {
            createBtn.disabled = false;
            adminToast(i18n.error || 'خطا', true);
          });
      });
    }

    var rebuildBtn = document.getElementById('jaam-rebuild-index');
    if (rebuildBtn) {
      rebuildBtn.addEventListener('click', function () {
        if (!window.confirm(i18n.confirmRebuild || '')) return;
        // بازسازی بچِ قابل ادامه: تا done شدن با cursor صفحه ادامه می‌دهد.
        rebuildBtn.disabled = true;
        var batchCount = 0;
        var lastPaged = 0;
        var runBatch = function (paged) {
          batchCount++;
          // حلقه بی‌نهایت: اگر سرور paged را جلو نبرد یا بچ‌ها بیش از حد شدند، متوقف شو.
          if (batchCount > 500 || paged <= lastPaged) {
            adminToast(i18n.error || 'خطا', true);
            rebuildBtn.disabled = false;
            return Promise.resolve();
          }
          lastPaged = paged;
          return postAjax({ action: 'jaam_rebuild_index', paged: paged }).then(function (res) {
            if (res && res.success) {
              var d = res.data || {};
              if (d.done) {
                adminToast(d.message || i18n.indexRebuilt || 'ایندکس بازسازی شد.');
                rebuildBtn.disabled = false;
              } else {
                adminToast(d.message || 'بازسازی ایندکس در حال انجام است…');
                return runBatch(d.paged || 1);
              }
            } else {
              adminToast((res && res.data && res.data.message) || i18n.error || 'خطا', true);
              rebuildBtn.disabled = false;
            }
          });
        };
        runBatch(1).catch(function () {
          adminToast(i18n.error || 'خطا', true);
          rebuildBtn.disabled = false;
        });
      });
    }

    var jsonBox = document.getElementById('jaam-options-json');
    var exportBtn = document.getElementById('jaam-export-options');
    if (exportBtn && jsonBox) {
      exportBtn.addEventListener('click', function () {
        var blob = new Blob([jsonBox.value], { type: 'application/json' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'jaamstore-options.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        // revoke هم‌زمان بعد از click در بعضی مرورگرها دانلود را لغو می‌کند.
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 0);
      });
    }

    var fileInput = document.getElementById('jaam-import-file');
    if (fileInput && jsonBox) {
      fileInput.addEventListener('change', function () {
        var file = fileInput.files && fileInput.files[0];
        // مقدار ورودی فایل پاک می‌شود تا انتخاب دوباره همان فایل هم رویداد change بدهد.
        fileInput.value = '';
        if (!file) return;
        // سقف سمت سرور ۱MB است؛ فایل بزرگ‌تر اصلاً خوانده نمی‌شود.
        if (file.size > 1048576) {
          adminToast(i18n.error || 'فایل بیش از حد بزرگ است (حداکثر ۱ مگابایت).', true);
          return;
        }
        var reader = new FileReader();
        reader.onload = function () {
          jsonBox.value = String(reader.result || '');
        };
        reader.onerror = function () {
          adminToast(i18n.error || 'خطا در خواندن فایل', true);
        };
        reader.readAsText(file);
      });
    }

    var importBtn = document.getElementById('jaam-import-options');
    if (importBtn && jsonBox) {
      importBtn.addEventListener('click', function () {
        var revEl = document.getElementById('jaam-options-revision');
        importBtn.disabled = true;
        postAjax({ action: 'jaam_import_options', json: jsonBox.value, revision: revEl ? revEl.value : '' })
          .then(function (res) {
            if (res && res.success) {
              window.location.reload();
            } else {
              importBtn.disabled = false;
              adminToast((res && res.data && res.data.message) || i18n.error || 'خطا در درون‌ریزی', true);
            }
          })
          .catch(function () {
            importBtn.disabled = false;
            adminToast(i18n.error || 'خطا در درون‌ریزی', true);
          });
      });
    }
  }

  // متاباکس‌های برگه‌های خدماتی: با تغییر «قالب برگه» همان لحظه فعال/غیرفعال می‌شوند
  // (فیلدها از قبل در DOM هستند؛ وضعیت اولیه را PHP با کلاس jaam-service-inactive می‌دهد).
  function initServiceTemplateToggle() {
    var select = document.getElementById('page_template');
    if (!select) return;
    var boxes = qsa('[data-jaam-service-box]');
    if (!boxes.length) return;
    var fileByKind = {
      faq: 'page-templates/template-faq.php',
      terms: 'page-templates/template-terms.php',
      licenses: 'page-templates/template-licenses.php',
      contact: 'page-templates/template-contact.php'
    };
    function syncServiceBoxes() {
      var tpl = select.value || '';
      boxes.forEach(function (box) {
        var kind = box.getAttribute('data-jaam-service-box');
        box.classList.toggle('jaam-service-inactive', fileByKind[kind] !== tpl);
      });
    }
    select.addEventListener('change', syncServiceBoxes);
    syncServiceBoxes();
  }

  function bootAdminPanel() {
    initTabs();
    initRepeaters();
    initImageFields();
    initIconPickers();
    initPalettes();
    initAjaxSelects();
    initOptionForms();
    initTools();
    initServiceTemplateToggle();
    initRepeaterRenumber();
  }

  // اگر اسکریپت دیرتر از DOMContentLoaded رسید (concat/defer)، بوت مستقیم اجرا شود؛
  // وگرنه کل پنل (تب‌ها، تکرارگرها) بدون هیچ خطایی مرده می‌ماند.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootAdminPanel);
  } else {
    bootAdminPanel();
  }
})();
