jQuery(function ($) {
  const { nonce, images, icons, palette } = JaamAdmin;
  const request = async (op, tab, extra = {}) => {
    const result = await $.post(ajaxurl, { action: 'jaam_panel', nonce, op, tab, ...extra });
    if (!result.success) throw Error();
    return result.data;
  };
  const button = (label, handler) =>
    $('<button type="button" class="button">').text(label).on('click', handler);
  function choose(items, render, select) {
    const dialog = $('<dialog class="jaam-picker" dir="rtl">').appendTo(document.body);
    dialog.append(button('بستن', () => dialog[0].close()));
    for (const [key, item] of Object.entries(items))
      dialog.append(
        button('', () => {
          select(key, item);
          dialog[0].close();
        }).append(render(item)),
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
      const box = $('<div class="jaam-field">').appendTo(root),
        id = 'jaam_field_' + ++serial;
      $('<label>').attr('for', id).text(label).appendTo(box);
      if (type === 'group') {
        readers[key] = fields(box, options, value || {});
        continue;
      }
      if (type === 'rows') {
        const list = $('<div>').appendTo(box).sortable({ handle: '.jaam-handle', items: '> details' });
        const row = (data = {}, open = true) => {
          const item = $('<details>').prop('open', open).appendTo(list);
          const summary = $('<summary>').appendTo(item);
          summary.append(
            $('<span class="jaam-handle">↕</span>'),
            document.createTextNode(
              data.title || data.name || options.key?.[2]?.[data.key] || data.key || label,
            ),
            button('حذف', () => item.remove()),
          );
          item.data('read', fields(item, options, data));
        };
        for (const r of value || []) row(r, false);
        box.append(button('+ افزودن', () => row()));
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
        input.attr('type', 'checkbox').prop('checked', !!value);
        readers[key] = () => input.prop('checked');
        continue;
      }
      if (type === 'number') input.attr({ type: 'number', min: 0 });
      if (value !== '' || type !== 'select' || Object.hasOwn(options, '')) input.val(value);
      if (type === 'rich') {
        box.append(
          button('ویرایش متن', function () {
            wp.editor.initialize(id, {
              tinymce: { directionality: 'rtl', toolbar1: 'bold italic bullist numlist link unlink' },
              quicktags: true,
            });
            $(this).remove();
          }),
        );
        readers[key] = () =>
          window.tinymce?.get(id)?.isHidden() === false ? tinymce.get(id).getContent() : input.val();
      }
      if (type === 'color') {
        input.wpColorPicker({ palettes: Object.values(palette) });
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
          input.val(k);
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
          input.val(url);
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
                    if (!result.success) throw Error();
                    set(result.data);
                  } catch {
                    alert('فقط لوگوی SVG ساده با اشکال و رنگ‌های ثابت مجاز است.');
                  }
                })
                .trigger('click');
            }),
          );
        box.append(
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
        const search = $('<input placeholder="جستجو…">').appendTo(box),
          results = $('<div>').appendTo(box);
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
            for (const [key, name] of Object.entries(items))
              results.append(
                button(name + ' #' + key, () => {
                  search.val(name);
                  input.val(key);
                  results.empty();
                }),
              );
          } catch {
            results.text('خطا در جستجو');
          }
        };
        if (Number(value)) find(value, '', sequence);
        search.on('input', () => {
          clearTimeout(timer);
          sequence++;
          input.val('');
          results.empty();
          if (search.val()) timer = setTimeout(() => find(0, search.val(), sequence), 300);
        });
      }
    }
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
          if (String(o.data).includes('action=add-tag') && xhr.responseText.includes('<term ')) {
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
  function switchTab() {
    const links = panel.find('nav a').removeClass('active');
    const active = links.filter((_, a) => a.hash === location.hash);
    const hash = (active.length ? active : links.first()).addClass('active')[0].hash;
    panel.find('section').prop('hidden', true);
    $('#jaam-' + hash.slice(1)).prop('hidden', false);
    status('');
  }
  $(window).on('hashchange', switchTab);
  switchTab();
  panel.on('click', '[data-op]', async function () {
    const op = this.dataset.op,
      root = $(this).closest('section').find('.jaam-fields'),
      tab = root.data('tab');
    if (op === 'reset' && !confirm('بازنشانی این بخش؟')) return;
    this.disabled = true;
    try {
      let page = 1,
        data = JSON.stringify(root.data('read')?.() || {}),
        result;
      do {
        status('در حال پردازش… ' + page);
        result = await request(op, tab, { data, page: page++ });
      } while (result?.more);
      if (op === 'pages') {
        const report = $('<ul>');
        for (const [title, message] of Object.entries(result)) {
          report.append($('<li>').text(`${title}: ${message}`));
        }
        panel.find('[role=status]').empty().append(report);
        return;
      }
      if (op === 'export') {
        const a = document.createElement('a');
        a.download = 'jaamstore.json';
        a.href = URL.createObjectURL(
          new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' }),
        );
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
      }
      if (op === 'reset') root.data('render')(result);
      status('با موفقیت انجام شد.' + (tab === 'shop' ? ' پس از تغییر نگاشت، ایندکس را بازسازی کنید.' : ''));
    } catch {
      status('عملیات ناموفق بود.');
    } finally {
      this.disabled = false;
    }
  });
  panel.on('change', 'input[type=file]', async function () {
    if (!this.files.length || !confirm('جایگزینی همه تنظیمات؟')) return;
    try {
      await request('import', 'tools', { data: await this.files[0].text() });
      location.reload();
    } catch {
      status('درون‌ریزی انجام نشد.');
    }
  });
});
