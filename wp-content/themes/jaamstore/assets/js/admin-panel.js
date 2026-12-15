jQuery(function ($) {
  const { nonce, images, icons, palette } = JaamAdmin;
  const request = async (op, tab, extra = {}) => {
    const result = await $.post(ajaxurl, { action: 'jaam_panel', nonce, op, tab, ...extra });
    if (!result.success) throw Error(result.data || 'درخواست انجام نشد؛ صفحه را تازه کنید.');
    return result.data;
  };
  const button = (label, handler) =>
    $('<button type="button" class="button">').text(label).on('click', handler);
  function choose(items, render, select) {
    const dialog = $('<dialog class="jaam-picker" dir="rtl">').appendTo(document.body);
    const filter = $('<input type="search" placeholder="جستجو در گزینه‌ها…" aria-label="جستجو در گزینه‌ها">');
    dialog.attr('aria-label', 'انتخاب از گالری').append(
      filter,
      button('بستن', () => dialog[0].close()),
    );
    const grid = $('<div class="jaam-grid">').appendTo(dialog);
    for (const [key, item] of Object.entries(items)) {
      const text = items === images ? item.split('/').pop() : item.label || key;
      const option = button('', () => {
        select(key, item);
        dialog[0].close();
      });
      option.append(render(item)).attr('title', text).data('query', `${key} ${text}`.toLowerCase());
      if (!item.label) option.append($('<span>').text(text));
      grid.append(option);
    }
    filter.on('input', () =>
      grid.children().each(function () {
        $(this).toggle($(this).data('query').includes(filter.val().trim().toLowerCase()));
      }),
    );
    dialog.on('close', () => dialog.remove());
    dialog[0].showModal();
  }
  let serial = 0;
  // Readers are evaluated in DOM order, including nested sortable lists.
  function fields(root, schema, values = {}) {
    const readers = {};
    for (const [key, field] of Object.entries(schema)) {
      const [label, type, options] = Array.isArray(field) ? field : [field, 'text'];
      const value = values[key] ?? '';
      const box = $('<div class="jaam-field">').attr('data-key', key).appendTo(root),
        id = 'jaam_field_' + ++serial;
      $('<label>').attr('for', id).text(label).appendTo(box);
      if (type === 'group') {
        readers[key] = fields(box, options, value || {});
        continue;
      }
      if (type === 'rows') {
        const fixed = key === 'sections';
        const cap = { banners: 2, decisions: 2, benefits: 4, mobile: 4 }[key] || Infinity;
        const list = $('<div class="jaam-list">').appendTo(box);
        const count = $('<small>').appendTo(box.children('label'));
        const add = button('+ افزودن', () => {
          row();
          refresh();
        });
        function refresh() {
          const length = list.children().length;
          count.text(' · ' + length.toLocaleString('fa-IR'));
          add.prop('disabled', length >= cap);
          list.trigger('jaam:change');
        }
        // TinyMCE iframes lose their document when moved. Keep their text in the textarea.
        function detachEditors(item) {
          item.find('textarea').each(function () {
            const editor = window.tinymce?.get(this.id);
            if (!editor) return;
            if (!editor.isHidden()) editor.save();
            wp.editor.remove(this.id);
            $(this).closest('.jaam-field').children('.jaam-edit').show();
          });
        }
        list.sortable({
          handle: '.jaam-handle',
          items: '> details',
          start: (_, ui) => detachEditors(ui.item),
          update: refresh,
        });
        function row(data = {}, open = true) {
          const item = $('<details>').prop('open', open).appendTo(list);
          const summary = $('<summary>').appendTo(item);
          const name = $('<strong>').text(
            data.title ||
              data.name ||
              options.key?.[2]?.[data.key] ||
              data.key ||
              (data.id || data.category ? label + ' #' + (data.id || data.category) : label),
          );
          function move(up) {
            const neighbor = up ? item.prev() : item.next();
            if (!neighbor.length) return;
            detachEditors(item);
            if (up) item.insertBefore(neighbor);
            else item.insertAfter(neighbor);
            refresh();
            summary.trigger('focus');
          }
          summary.append(
            $('<span class="jaam-handle" title="جابه‌جایی">↕</span>'),
            name,
            button('↑', () => move(true)).attr('aria-label', 'انتقال به بالا'),
            button('↓', () => move(false)).attr('aria-label', 'انتقال به پایین'),
          );
          if (!fixed)
            summary.append(
              button('حذف', () => {
                if (!confirm('این ردیف حذف شود؟')) return;
                detachEditors(item);
                item.remove();
                refresh();
              }),
            );
          item.data('read', fields(item, options, data));
          if (fixed) {
            item.children('[data-key=key]').hide();
            const enabled = item.children('[data-key=enabled]').find('input');
            summary.append(enabled.attr('aria-label', 'نمایش ' + name.text()));
            item.children('[data-key=enabled]').hide();
            summary.on('click', (e) => {
              if (!$(e.target).closest('button,input').length) {
                e.preventDefault();
                enabled.trigger('click');
              }
            });
          }
          item
            .children('[data-key=title],[data-key=name],[data-key=key]')
            .children('input')
            .on('input', function () {
              name.text(this.value || label);
            });
        }
        let rows = value || [];
        if (fixed) {
          const keys = Object.keys(options.key[2]);
          const seen = new Set();
          rows = rows.filter((r) => keys.includes(r.key) && !seen.has(r.key) && seen.add(r.key));
          for (const k of keys) if (!seen.has(k)) rows.push({ key: k, enabled: false });
        }
        for (const r of rows) row(r, false);
        if (!fixed) box.append(add);
        if (key === 'sections') list.addClass('jaam-order');
        refresh();
        readers[key] = () =>
          list
            .children('details')
            .toArray()
            .map((el) => $(el).data('read')());
        continue;
      }
      const input = $(
        type === 'select'
          ? '<select>'
          : ['area', 'rich', 'badge', 'frame'].includes(type)
            ? '<textarea rows="4">'
            : '<input>',
      )
        .attr('id', id)
        .appendTo(box);
      readers[key] = () => input.val();
      if (type === 'select')
        for (const [k, text] of Object.entries(options)) input.append(new Option(text, k));
      if (type === 'check') {
        input.attr('type', 'checkbox').prop('checked', value !== '0' && !!value);
        readers[key] = () => input.prop('checked');
        continue;
      }
      if (type === 'number') input.attr({ type: 'number', min: ['limit', 'count'].includes(key) ? 1 : 0 });
      if (type === 'email') input.attr('type', 'email');
      if (['email', 'image', 'url', 'frame', 'badge'].includes(type)) input.attr('dir', 'ltr');
      if (key === 'group' && label === 'گروه') {
        const groups = $('<datalist>')
          .attr('id', id + '-groups')
          .appendTo(box);
        for (const group of JaamAdmin.groups) groups.append($('<option>').val(group));
        input.attr('list', groups.attr('id'));
      }
      if (value !== '' || type !== 'select' || Object.hasOwn(options, '')) input.val(value);
      if (type === 'rich') {
        box.append(
          button('ویرایش متن', function () {
            wp.editor.initialize(id, {
              tinymce: { directionality: 'rtl', toolbar1: 'bold italic bullist numlist link unlink' },
              quicktags: true,
            });
            $(this).hide();
          }).addClass('jaam-edit'),
        );
        readers[key] = () =>
          window.tinymce?.get(id)?.isHidden() === false ? tinymce.get(id).getContent() : input.val();
      }
      if (type === 'color') {
        input.wpColorPicker({
          palettes: Object.values(palette),
          change: () => setTimeout(() => box.trigger('jaam:change')),
          clear: () => setTimeout(() => box.trigger('jaam:change')),
        });
        if (key === 'hex')
          box.append(
            button('رنگ‌های جم', () =>
              choose(
                palette,
                (hex) => $('<span>●</span>').css({ color: hex, fontSize: 26 }),
                (name, hex) => {
                  input.wpColorPicker('color', hex);
                  root.find('input').first().val(name);
                },
              ),
            ),
          );
      }
      if (type === 'icon') {
        const preview = $('<span>').appendTo(box);
        const set = (k) => {
          input.val(k).trigger('jaam:change');
          preview.html(icons[k]?.svg || '');
        };
        set(value);
        input.attr('type', 'hidden');
        box.append(
          button('انتخاب نماد', () =>
            choose(icons, (i) => $('<span>').html(i.svg).append(document.createTextNode(i.label)), set),
          ),
          button('پاک', () => set('')),
        );
      }
      if (type === 'image') {
        const preview = $('<img width="90" alt="">').appendTo(box);
        const set = (url) => {
          input.val(url).trigger('jaam:change');
          preview.toggle(!!url).attr('src', url || null);
        };
        set(value);
        input.on('change', () => set(input.val()));
        if (key === 'logo')
          box.append(
            button('بارگذاری SVG ساده', () => {
              $('<input type="file" accept=".svg">')
                .on('change', async function () {
                  if (!this.files.length) return;
                  try {
                    const result = await $.post(ajaxurl, {
                      action: 'jaam_logo',
                      nonce,
                      svg: await this.files[0].text(),
                    });
                    if (!result.success) throw Error(result.data || 'درخواست انجام نشد؛ صفحه را تازه کنید.');
                    set(result.data);
                  } catch {
                    alert('فقط لوگوی SVG ساده با اشکال و رنگ‌های ثابت مجاز است.');
                  }
                })
                .trigger('click');
            }),
          );
        box.append(
          button('پاک کردن', () => set('')),
          button('رسانه وردپرس', () => {
            const frame = wp.media({ multiple: false, library: { type: 'image' } });
            frame.on('select', () => set(frame.state().get('selection').first().get('url')));
            frame.open();
          }),
          button('گالری جم', () =>
            choose(
              images,
              (url) => $('<img width="100" height="85" alt="">').attr('src', url),
              (_, url) => set(url),
            ),
          ),
        );
      }
      if (['product', 'product_cat', 'category', 'page'].includes(type)) {
        input.attr('type', 'hidden');
        const search = $('<input autocomplete="off" placeholder="جستجو…">').appendTo(box),
          results = $('<div aria-live="polite">').appendTo(box);
        search.attr('aria-label', label);
        box.children('label').attr('for', id + '-search');
        search.attr('id', id + '-search');
        let timer,
          sequence = 0;
        const find = async (id, q, version) => {
          try {
            const items = await request('lookup', type, { id, q });
            if (version !== sequence) return;
            if (id) {
              search.val(items[id] || '#' + id);
              return;
            }
            results.empty();
            if (!Object.keys(items).length) results.text('نتیجه‌ای پیدا نشد.');
            for (const [key, name] of Object.entries(items))
              results.append(
                button(name + ' #' + key, () => {
                  search[0].setCustomValidity('');
                  search.val(name);
                  input.val(key).trigger('change');
                  if (Object.keys(schema).length === 1) root.children('summary').find('strong').text(name);
                  results.empty();
                }),
              );
          } catch {
            if (version === sequence) results.text('خطا در جستجو');
          }
        };
        if (Number(value)) {
          search.val('#' + value);
          if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
              if (!entries.some((entry) => entry.isIntersecting)) return;
              observer.disconnect();
              if (!sequence) find(value, '', sequence);
            });
            observer.observe(search[0]);
          } else find(value, '', sequence);
        }
        search.on('keydown', (event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
            results.find('button').first().trigger('click');
          }
        });
        search.on('input', () => {
          search[0].setCustomValidity(search.val() ? 'نتیجه را انتخاب یا متن جستجو را پاک کنید.' : '');
          clearTimeout(timer);
          sequence++;
          input.val('').trigger('change');
          results.empty();
          if (search.val()) results.text('برای ثبت، یکی از نتایج را انتخاب کنید.');
          if (search.val()) timer = setTimeout(() => find(0, search.val(), sequence), 300);
        });
      }
    }
    const field = (key) => root.children(`[data-key="${key}"]`);
    function depend(key, callback) {
      if (!readers[key]) return;
      const apply = () => callback(readers[key]());
      field(key).on('change', apply);
      apply();
    }
    depend('show_note', (enabled) => field('note').toggle(enabled));
    depend('orb_mode', (mode) => field('orbs').toggle(mode === 'manual'));
    if (readers.columns)
      depend('mode', (mode) => {
        field('parent').toggle(mode === 'auto');
        field('columns').toggle(mode === 'manual');
      });
    depend('source', (source) => field('products').toggle(source === 'manual'));
    if (readers.quick) depend('quick', (enabled) => field('position').toggle(enabled));
    if (readers.licenses && !JaamAdmin.manage) field('licenses').hide();
    if (readers.sections) {
      field('sections').prepend(
        $('<p class="description">').text(
          'ترتیب ردیف‌ها را با فلش‌ها یا کشیدن تغییر دهید. تیک هر بخش، نمایش آن را کنترل می‌کند.',
        ),
      );
      field('sections')
        .find('details')
        .each(function () {
          const row = $(this),
            section = row.data('read')().key;
          const target = field(section === 'brands' ? 'parent' : section === 'orbs' ? 'orb_mode' : section);
          row.children('summary').append(
            button('تنظیمات', () => {
              target.attr('tabindex', -1).trigger('focus');
              target[0].scrollIntoView({ block: 'center' });
            }),
          );
        });
      field('brands').append(
        $('<small>').text('در صورت انتخاب برندهای دستی، این ترتیب بر زیرگروه‌های دستهٔ مادر اولویت دارد.'),
      );
    }
    if (readers.links)
      field('links').append($('<small>').text('اولویت مقصد: دستهٔ محصول، سپس برگه، سپس نشانی دستی.'));
    if (readers.groups)
      field('groups').append(
        $('<small>').text('نام یا نامک‌ها را با ویرگول جدا کنید. اولین گروه مطابق انتخاب می‌شود.'),
      );
    if (readers.short_name) {
      for (const [key, label] of Object.entries({
        short_name: 'عنوان و وضعیت فروش',
        colors: 'رنگ‌بندی',
        warranty: 'گارانتی و اقلام همراه',
        custom_specs: 'جدول مشخصات',
      })) {
        field(key).before($('<h3 class="jaam-subtitle">').text(label));
      }
      field('short_name').append($('<small>').text('خالی بگذارید تا نام کارت از عنوان محصول ساخته شود.'));
      field('price_mode').append(
        $('<small>').text('در حالت تلفنی، قیمت نمایش داده نمی‌شود و خرید غیرفعال است.'),
      );
    }
    if (readers.reading_time)
      field('reading_time').append(
        $('<small>').text('خالی یا صفر: محاسبه خودکار بر اساس ۲۰۰ واژه در دقیقه.'),
      );
    if (readers.clauses)
      field('clauses').append($('<small>').text('بدون بند دستی، تیترهای H2 و H3 متن برگه استفاده می‌شوند.'));
    return () => Object.fromEntries(Object.entries(readers).map(([key, read]) => [key, read()]));
  }
  $('.jaam-fields').each(function () {
    const root = $(this),
      config = root.data('config'),
      tab = root.data('tab');
    const render = (values) => root.empty().data('read', fields(root, config.fields, values));
    render(config.values);
    if (tab === 'contact_page')
      root.prepend($('<p>').text('اطلاعات تماس از تنظیمات «جم استور ← ارتباط با ما» خوانده می‌شود.'));
    root.data('render', render);
    if (!root.closest('.jaam-panel').length) {
      const hidden = $('<input type="hidden">').attr('name', `jaam_fields[${tab}]`).appendTo(root);
      const sync = () => hidden.val(JSON.stringify(root.data('read')()));
      const form = root.closest('form');
      form[0]?.addEventListener('submit', sync, true);
      form.on('submit', sync);
      if (form.is('#addtag')) {
        form[0].addEventListener(
          'click',
          (event) => {
            if (event.target.closest('#submit')) sync();
          },
          true,
        );
        $(document).ajaxComplete((_, xhr, o) => {
          const response = xhr.responseXML;
          if (String(o.data).includes('action=add-tag') && response?.querySelector('term[id],taxonomy[id],term_id') && !response.querySelector('wp_error')) {
            render(config.values);
            root.append(hidden);
          }
        });
      }
    }
  });
  function service() {
    const slug = String($('#page_template').val())
      .split('/')
      .pop()
      .replace(/^template-|\.php$/g, '');
    const nodes = $('#jaam-meta .jaam-fields')
      .hide()
      .filter((_, el) => el.dataset.tab === (slug === 'contact' ? 'contact_page' : slug))
      .show();
    $('#jaam-meta').toggle(!!nodes.length);
  }
  if ($('#post_type').val() === 'page') {
    $('#page_template').on('change', service);
    service();
  }
  const panel = $('.jaam-panel');
  if (!panel.length) return;
  const status = (text) => panel.find('[role=status]').text(text);
  const links = panel.find('nav a');
  const dirty = new Set();
  const snapshot = (root) => JSON.stringify(root.data('read')());
  function mark(root) {
    const tab = root.data('tab');
    const changed = snapshot(root) !== root.data('saved');
    if (changed) dirty.add(tab);
    else dirty.delete(tab);
    links.filter(`[href="#${tab}"]`).toggleClass('jaam-dirty', changed);
    root
      .siblings('.jaam-actions')
      .find('.jaam-state')
      .text(changed ? 'تغییرات ذخیره نشده' : '');
  }
  panel.find('.jaam-fields').each(function () {
    const root = $(this);
    root.data('saved', snapshot(root));
    root.on('input change jaam:change', () => queueMicrotask(() => mark(root)));
  });
  window.addEventListener('beforeunload', (event) => {
    if (!dirty.size) return;
    event.preventDefault();
    event.returnValue = '';
  });
  function switchTab() {
    const active = links.filter((_, a) => a.hash === location.hash);
    links.removeClass('active').removeAttr('aria-current');
    const hash = (active.length ? active : links.first())
      .addClass('active')
      .attr('aria-current', 'page')[0].hash;
    panel.find('section').prop('hidden', true);
    $('#jaam-' + hash.slice(1)).prop('hidden', false);
    status('');
  }
  $(window).on('hashchange', switchTab);
  switchTab();
  const lock = (busy) => {
    panel.find('[data-op],input[type=file]').prop('disabled', busy);
    panel.attr('aria-busy', String(busy));
  };
  panel.on('click', '[data-op]', async function () {
    const op = this.dataset.op,
      root = $(this).closest('section').find('.jaam-fields'),
      tab = root.data('tab');
    if (op === 'index' && dirty.has('shop')) { status('ابتدا تنظیمات فروشگاه را ذخیره کنید.'); return; }
    if (op === 'reset' && !confirm('تمام تغییرات این بخش با پیش‌فرض قالب جایگزین شود؟')) return;
    if (op === 'export' && dirty.size && !confirm('فقط تنظیمات ذخیره‌شده صادر می‌شود. ادامه می‌دهید؟'))
      return;
    if (op === 'pages' && !confirm('برگه‌های سیستمی جدید به صورت منتشرشده ساخته می‌شوند. ادامه می‌دهید؟'))
      return;
    if (op === 'save') {
      const invalid = root.find('input').filter((_, field) => !field.validity.valid).first();
      if (invalid.length) {
        invalid.parents('details').prop('open',true);
        status(invalid[0].validationMessage);
        invalid[0].reportValidity();
        return;
      }
    }
    lock(true);
    root.prop('inert', true);
    try {
      let page = 1,
        result;
      const data = root.length ? snapshot(root) : '{}';
      do {
        status(op === 'index' ? 'بازسازی ایندکس · دسته ' + page.toLocaleString('fa-IR') : 'در حال پردازش…');
        result = await request(op, tab, {
          data,
          run: result?.run || '',
          revision: root.data('config')?.revision,
        });
        page++;
      } while (result?.more);
      if (op === 'pages') {
        const report = $('<ul>');
        for (const [title, message] of Object.entries(result))
          report.append($('<li>').text(`${title}: ${message}`));
        panel.find('[role=status]').empty().append(report);
        return;
      }
      if (op === 'index') {
        panel.find('.jaam-index-warning').remove();
        status(`${result.processed.toLocaleString('fa-IR')} محصول بازسازی شد.`);
        return;
      }
      if (op === 'export') {
        const a = document.createElement('a');
        a.download = `jaamstore-${result.created.slice(0, 10)}.json`;
        a.href = URL.createObjectURL(
          new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' }),
        );
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
      }
      if (root.length) {
        root.data('config').revision = result.revision;
        if (result.needsIndex && !panel.find('.jaam-index-warning').length) {
          $('<p class="jaam-index-warning">برای به‌روزرسانی جستجو و فیلترها از <a href="#tools">ابزارها</a> ایندکس را بازسازی کنید.</p>').insertAfter(panel.find('main > [role=status]'));
        }
        const expanded = root
          .find('details')
          .map((_, el) => el.open)
          .get();
        root.data('render')(result.values);
        if (op === 'save') root.find('details').each((i, el) => (el.open = !!expanded[i]));
        root.data('saved', snapshot(root));
        mark(root);
      }
      status('با موفقیت انجام شد.' + (tab === 'shop' ? ' پس از تغییر نگاشت، ایندکس را بازسازی کنید.' : ''));
    } catch (error) {
      status(error.message || 'عملیات ناموفق بود. اتصال و نشست خود را بررسی کنید.');
    } finally {
      root.prop('inert', false);
      lock(false);
    }
  });
  panel.on('change', 'input[type=file]', async function () {
    const file = this.files[0];
    this.value = '';
    if (!file) return;
    if (dirty.size) {
      status('ابتدا تغییرات ذخیره‌نشده را تعیین تکلیف کنید.');
      return;
    }
    if (!confirm('تمام تنظیمات ذخیره‌شده جایگزین می‌شود. از تنظیمات فعلی پشتیبان دارید؟')) return;
    lock(true);
    try {
      const data = await file.text();
      const revisions = {};
      panel.find('.jaam-fields').each(function () {
        revisions[this.dataset.tab] = $(this).data('config').revision;
      });
      await request('import', 'tools', { data, revisions });
      location.reload();
    } catch (error) {
      status(error.message || 'درون‌ریزی انجام نشد.');
    } finally {
      lock(false);
    }
  });
});
