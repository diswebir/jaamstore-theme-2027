/* global JaamAdmin, jQuery, wp, ajaxurl */
(($, config) => {
  'use strict';
  const {__} = wp.i18n;
  const editors = new Map();
  const dirty = new Set();
  const panel = document.querySelector('.jaam-panel');
  const deferred = [];
  const isVisibleField = node => !panel || (node.isConnected && !node.closest('[data-tab][hidden]') && !node.closest('details:not([open])'));
  function whenVisible(node, fn) {
    if (isVisibleField(node)) fn();
    else deferred.push({ node, fn });
  }
  function runDeferred() {
    for (let i = deferred.length - 1; i >= 0; i--) {
      const item = deferred[i];
      if (!item.node.isConnected) { deferred.splice(i, 1); continue; }
      if (isVisibleField(item.node)) {
        deferred.splice(i, 1);
        item.fn();
      }
    }
  }
  document.addEventListener('toggle', event => {
    if (event.target?.open) runDeferred();
  }, true);
  let timer;
  function notify(message, tone = 'info', sticky = false) {
    const status = panel?.querySelector('.j-status');
    if (!status) return window.alert(message);
    status.hidden = false;
    status.textContent = message;
    status.dataset.tone = tone;
    clearTimeout(timer);
    if (!sticky) timer = setTimeout(() => { status.hidden = true; }, tone === 'error' ? 6000 : 4000);
  }
  async function request(op, args = {}) {
    const response = await fetch(ajaxurl, {
      method: 'POST', body: new URLSearchParams({action:'jaam_admin', nonce:config.nonce, revision:config.revision, op, ...args}),
    });
    if (response.status === 413) throw Error(__('حجم تنظیمات بیشتر از حد مجاز است.','jaamstore'));
    if (response.status === 403) throw Error(__('مجوز یا نشست معتبر نیست. صفحه را تازه کنید.','jaamstore'));
    const result = await response.json().catch(() => null);
    if (!result || typeof result !== 'object') throw Error(__('پاسخ سرور معتبر نیست. ورود به پنل را بررسی کنید.','jaamstore'));
    if (response.ok === false || result.success !== true) throw Error(typeof result.data === 'string' && result.data || __('درخواست ناموفق بود. صفحه را تازه کنید.','jaamstore'));
    return result.data;
  }
  async function requestForm(op, formData) {
    formData.set('action', 'jaam_admin');
    formData.set('nonce', config.nonce);
    formData.set('revision', config.revision);
    formData.set('op', op);
    const response = await fetch(ajaxurl, { method: 'POST', body: formData });
    const result = await response.json().catch(() => null);
    if (result && typeof result === 'object' && response.ok && result.success === true) return result.data;
    if (result && typeof result.data === 'string' && result.data) throw Error(result.data);
    if (response.status === 413) throw Error(__('حجم فایل فونت بیشتر از حد مجاز سرور است.','jaamstore'));
    if (response.status === 415) throw Error(__('فرمت فایل فونت پشتیبانی نمی‌شود یا فایل معتبر نیست.','jaamstore'));
    if (response.status === 403) throw Error(__('مجوز یا نشست معتبر نیست. صفحه را تازه کنید.','jaamstore'));
    throw Error(__('آپلود یا پردازش فونت ناموفق بود. دوباره تلاش کنید.','jaamstore'));
  }
  function el(parent, tag, cls = '', text = '') {
    const node = document.createElement(tag);
    node.className = cls;
    node.textContent = text;
    parent.append(node);
    return node;
  }
  function button(parent, text, fn, cls = 'button') {
    const b = el(parent, 'button', cls, text);
    b.type = 'button';
    b.onclick = fn;
    return b;
  }
  function picker(title, values, draw, choose) {
    const dialog = el(document.body, 'dialog', 'jaam-picker');
    dialog.dir = 'rtl';
    dialog.setAttribute('aria-label',title);
    button(dialog, __('بستن','jaamstore'), () => dialog.close());
    el(dialog,'h2','',title);
    const grid = el(dialog,'div','j-grid');
    Object.entries(values).forEach(([key, item]) => {
      const b = button(grid,'',() => { choose(key); dialog.close(); },'j-choice');
      draw(b,key,item);
    });
    dialog.onclose = () => dialog.remove();
    dialog.showModal();
  }
  function artwork(box, type, initial, set) {
    const preview = el(box,'div','j-preview');
    let current;
    function show(key, url) {
      current = key;
      preview.replaceChildren();
      if (type === 'icon') {
        // Only the theme's built-in SVG registry is trusted markup.
        if (config.icons[key]) preview.innerHTML = config.icons[key].svg;
      } else if (url || config.images[key]) {
        const src = url || config.images[key];
        const alt = box.querySelector('strong').textContent;
        whenVisible(box, () => {
          if (current !== key) return;
          preview.replaceChildren();
          Object.assign(el(preview,'img'), {src,alt,loading:'lazy',decoding:'async'});
        });
      } else if (key) {
        whenVisible(box, () => {
          if (current !== key) return;
          request('lookup',{kind:'image',id:key}).then(items => {
            if (current === key && items[key]) show(key,items[key]);
          }).catch(() => {});
        });
      }
    }
    show(initial);
    if (type === 'image') {
      button(box,__('رسانه وردپرس','jaamstore'),() => {
        const frame = wp.media({title:__('انتخاب تصویر','jaamstore'),library:{type:'image'},multiple:false});
        frame.on('select',() => {
          const image = frame.state().get('selection').first()?.toJSON();
          if (!image?.id) return;
          set(String(image.id)); show(String(image.id),image.url);
        });
        frame.open();
      });
    } else {
      const title = __('انتخاب آیکون','jaamstore');
      button(box,title,() => picker(title,config.icons,(b,key,item) => {
        b.innerHTML = item.svg;
        el(b,'span','',item.label);
      },key => { set(key); show(key); }));
    }
    button(box,__('حذف','jaamstore'),() => { set(''); show(''); },'button-link-delete');
  }
  function latin(text) {
    return text.replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) & 15));
  }
  function lookup(box, kind, value, set, label) {
    const input = el(box,'input');
    input.type = 'search'; input.placeholder = __('جستجو یا #شناسه…','jaamstore'); input.setAttribute('aria-label',label);
    const selected = el(box,'div','j-selected');
    const caption = box.closest('.j-row')?.querySelector(':scope > summary .j-caption');
    const single = Object.keys(box.closest('.j-row')?.record || {}).length === 1;
    const fallback = caption?.textContent;
    const list = el(box,'div','j-results');
    let timeout, seq = 0;
    function select(id, text) {
      seq++; clearTimeout(timeout); list.replaceChildren(); selected.replaceChildren(); input.value = '';
      if (single && caption) caption.textContent = id ? `${text} • ${id}` : fallback;
      if (!id) return;
      selected.textContent = `${text} • ${id} `;
      button(selected,__('حذف','jaamstore'),() => { set(0); select(0); },'button-link-delete');
    }
    box.clearLookup = () => select(0);
    if (value) {
      select(value,__('شناسه','jaamstore'));
      const ticket = seq;
      whenVisible(box, () => {
        if (seq !== ticket) return;
        request('lookup',{kind,id:value}).then(items => {
          if (seq === ticket) select(value,items[value] || __('در دسترس نیست','jaamstore'));
        }).catch(() => {});
      });
    }
    input.onkeydown = event => {
      if (event.key === 'Enter') event.preventDefault();
      if (event.key === 'Escape') { seq++; clearTimeout(timeout); list.replaceChildren(); }
    };
    input.oninput = () => {
      const ticket = ++seq;
      clearTimeout(timeout); list.replaceChildren();
      if (!input.value.trim()) return;
      timeout = setTimeout(async () => {
        try {
          const query = latin(input.value.trim());
          const items = await request('lookup', /^#[1-9]\d*$/.test(query) ? {kind,id:query.slice(1)} : {kind,q:input.value});
          if (ticket !== seq) return;
          if (!Object.keys(items).length) list.textContent = __('نتیجه‌ای یافت نشد','jaamstore');
          Object.entries(items).forEach(([id,text]) => button(list,`${text} • ${id}`,() => {
            select(id,text); set(Number(id));
          }));
        } catch (error) { if (ticket === seq) list.textContent = error.message; }
      },300);
    };
  }
  function sortable(container, changed) {
    // Keyboard and touch alternative to mouse-only dragging.
    container.onclick = event => {
      const move = event.target.closest('[data-move]');
      const item = move?.closest('.j-row');
      if (!item || item.parentElement !== container) return;
      event.preventDefault();
      const up = move.dataset.move === 'up';
      const neighbor = up ? item.previousElementSibling : item.nextElementSibling;
      if (!neighbor) return;
      if (up) neighbor.before(item); else neighbor.after(item);
      changed([...container.children].map(child => child.record));
      move.focus();
    };
    $(container).sortable({items:'> .j-row',handle:'.j-grip',axis:'y',update(event,ui) {
      if (ui.item.parent()[0] === container) changed([...container.children].map(row => row.record));
    }});
  }
  function row(parent,title,record,remove) {
    const details = el(parent,'details','j-row');
    details.record = record;
    const summary = el(details,'summary');
    el(summary,'span','j-grip','⠿');
    el(summary,'span','j-caption',title);
    for (const [dir,arrow,name] of [['up','↑','انتقال به بالا'],['down','↓','انتقال به پایین']]) {
      const move = button(summary,arrow,null,'button-link j-move');
      move.dataset.move = dir;
      move.setAttribute('aria-label',name);
    }
    if (remove) button(summary,__('حذف','jaamstore'),event => {
      event.preventDefault(); event.stopPropagation();
      if (confirm(__('این مورد حذف شود؟','jaamstore'))) { details.remove(); remove(); }
    },'button-link-delete');
    return details;
  }
  let boardId = 0;
  function board(box, key, schema, data, set) {
    const pair = key === 'desktop' && schema.mobile?.type === 'layout';
    if (pair && !data.mobile) data.mobile = structuredClone(schema.mobile.initial ?? data.desktop);
    const devices = pair ? ['desktop', 'mobile'] : [key];
    const variant = schema[key]?.variant || (key === 'footbuilder' ? 'footer' : 'header');
    const metaOf = id => schema[key]?.meta?.[id] || {};
    const laneDefs = [
      { id: 'top', title: variant === 'footer' ? __('ردیف بالای فوتر', 'jaamstore') : __('ردیف بالا', 'jaamstore'), hint: variant === 'footer' ? __('ردیف برند در بالای فوتر.', 'jaamstore') : __('نوار باریک بالای هدر؛ مناسب لینک‌ها و تلفن پشتیبانی.', 'jaamstore') },
      { id: 'main', title: __('ردیف اصلی', 'jaamstore'), hint: variant === 'footer' ? __('ستون‌های اصلی فوتر در این ردیف کنار هم قرار می‌گیرند.', 'jaamstore') : __('ردیف اصلی هدر که همیشه دیده می‌شود.', 'jaamstore') },
      { id: 'bottom', title: variant === 'footer' ? __('ردیف پایین فوتر', 'jaamstore') : __('ردیف پایین', 'jaamstore'), hint: variant === 'footer' ? __('نوار کپی‌رایت در پایین فوتر.', 'jaamstore') : __('ردیف دوم؛ مناسب جستجو در موبایل یا دکمه اختصاصی.', 'jaamstore') },
      { id: 'off', title: __('کتابخانه اجزا', 'jaamstore'), hint: __('خارج از چیدمان؛ در سایت نمایش داده نمی‌شود. برای نمایش، جزء را به یک ردیف بکشید یا «نمایش» را بزنید.', 'jaamstore') },
    ];
    let active = devices[0];
    let query = '';
    const root = el(box, 'div', 'j-fb');
    const head = el(root, 'div', 'j-fb-head');
    const devTabs = el(head, 'div', 'j-fb-devices');
    devTabs.setAttribute('role', 'group');
    devTabs.setAttribute('aria-label', __('دستگاه هدف چیدمان', 'jaamstore'));
    const devButtons = {};
    devices.forEach(device => {
      const label = device === 'desktop' ? __('دسکتاپ', 'jaamstore') : __('موبایل و تبلت', 'jaamstore');
      const tab = button(devTabs, label, () => { active = device; draw(); }, 'j-fb-device-tab');
      tab.dataset.device = device;
      tab.setAttribute('aria-pressed', String(device === active));
      devButtons[device] = tab;
    });
    const filterInput = el(head, 'input', 'j-fb-filter');
    filterInput.type = 'search';
    filterInput.placeholder = __('جستجوی جزء…', 'jaamstore');
    filterInput.setAttribute('aria-label', __('جستجوی جزء در چیدمان', 'jaamstore'));
    filterInput.oninput = () => { query = filterInput.value.trim().toLowerCase(); draw(); };
    const stats = el(head, 'span', 'j-fb-stats');
    stats.setAttribute('aria-live', 'polite');
    const toolbar = el(root, 'div', 'j-presets j-fb-toolbar');
    const preview = el(root, 'div', 'j-wire j-fb-preview');
    preview.setAttribute('aria-live', 'polite');
    const chrome = el(preview, 'div', 'j-fb-browser');
    const dots = el(chrome, 'span', 'j-fb-dots');
    dots.innerHTML = '<i></i><i></i><i></i>';
    const urlPill = el(chrome, 'span', 'j-fb-url', 'jaamstore.ir');
    const deviceChip = el(chrome, 'span', 'j-fb-device-chip');
    const previewRows = el(preview, 'div', 'j-fb-preview-rows');
    const canvas = el(root, 'div', 'j-canvas j-fb-canvas');
    canvas.id = `jaam-board-${++boardId}`;
    el(root, 'div', 'j-fb-foot', __('نکته: جزء را بکشید یا با فلش‌ها و منوی انتقال جابه‌جا کنید؛ کیبورد و لمسی هم پشتیبانی می‌شود و هر دستگاه جدا ذخیره می‌شود.', 'jaamstore'));
    const history = [], future = [];
    const snap = () => pair
      ? { desktop: structuredClone(data.desktop), mobile: structuredClone(data.mobile) }
      : structuredClone(data[key]);
    function restore(next) {
      if (pair) { data.desktop = structuredClone(next.desktop); data.mobile = structuredClone(next.mobile); }
      set(pair ? data.desktop : structuredClone(next));
    }
    function apply(next, stack) {
      if (!next || JSON.stringify(next) === JSON.stringify(snap())) return;
      if (!stack) future.length = 0;
      const target = stack || history;
      target.push(snap());
      if (target.length > 50) target.shift();
      restore(next);
      draw();
    }
    const undo = button(toolbar, __('برگردان', 'jaamstore'), () => apply(history.pop(), future));
    const redo = button(toolbar, __('انجام دوباره', 'jaamstore'), () => apply(future.pop(), history));
    el(toolbar, 'span', 'j-fb-sep');
    const presetButtons = {};
    for (const [name, label] of Object.entries({ initial: __('پایه', 'jaamstore'), compact: __('مینیمال', 'jaamstore'), extended: __('کامل', 'jaamstore') })) {
      presetButtons[name] = button(toolbar, label, () => {
        const next = snap();
        next[active] = structuredClone(schema[active]?.[name] ?? schema[key][name]);
        apply(next);
      }, 'j-fb-preset');
    }
    const copyBtn = button(toolbar, '', () => {
      if (!pair) return;
      const other = active === 'desktop' ? 'mobile' : 'desktop';
      const next = snap();
      next[other] = structuredClone(data[active]);
      apply(next);
    }, 'j-fb-copy');
    function drawPreview() {
      preview.classList.toggle('is-mobile', active === 'mobile');
      deviceChip.textContent = active === 'mobile' ? __('پیش‌نمایش موبایل', 'jaamstore') : __('پیش‌نمایش دسکتاپ', 'jaamstore');
      urlPill.textContent = active === 'mobile' ? 'jaamstore.ir/m' : 'jaamstore.ir';
      previewRows.replaceChildren();
      for (const lane of laneDefs.slice(0, 3)) {
        const items = data[active][lane.id] || [];
        const rowEl = el(previewRows, 'div', `j-fb-wire-row is-${lane.id}`);
        if (lane.id === 'main' && variant === 'footer' && active === 'desktop') rowEl.classList.add('j-wire-columns');
        if (!items.length) {
          el(rowEl, 'span', 'j-fb-wire-empty', `${lane.title} — ${__('خالی', 'jaamstore')}`);
          continue;
        }
        for (const id of items) {
          const meta = metaOf(id);
          const cell = el(rowEl, 'span', `j-fb-cell j-fb-cell-${id}`);
          const icon = el(cell, 'span', 'j-fb-cell-icon');
          const svg = meta.icon && config.icons?.[meta.icon]?.svg;
          if (svg) icon.innerHTML = svg;
          el(cell, 'span', 'j-fb-cell-label', schema[key].rules[id] || id);
        }
      }
      const offCount = (data[active].off || []).length;
      if (offCount) el(previewRows, 'div', 'j-fb-wire-off', `${__('جزء مخفی در کتابخانه', 'jaamstore')}: ${offCount}`);
    }
    function draw() {
      undo.disabled = !history.length;
      redo.disabled = !future.length;
      for (const [name, presetBtn] of Object.entries(presetButtons)) {
        const preset = schema[active]?.[name] ?? schema[key][name];
        presetBtn.classList.toggle('is-active', !!preset && JSON.stringify(preset) === JSON.stringify(data[active]));
        presetBtn.setAttribute('aria-pressed', String(!!preset && JSON.stringify(preset) === JSON.stringify(data[active])));
      }
      if (pair) {
        Object.entries(devButtons).forEach(([device, tab]) => tab.setAttribute('aria-pressed', String(device === active)));
        copyBtn.textContent = active === 'desktop' ? __('کپی به موبایل', 'jaamstore') : __('کپی به دسکتاپ', 'jaamstore');
        copyBtn.hidden = false;
      } else {
        copyBtn.hidden = true;
      }
      const activeCount = ['top', 'main', 'bottom'].reduce((sum, lane) => sum + (data[active][lane]?.length || 0), 0);
      const offCount = data[active].off?.length || 0;
      const otherText = pair ? ` · ${active === 'desktop' ? __('موبایل', 'jaamstore') : __('دسکتاپ', 'jaamstore')}: ${['top', 'main', 'bottom'].reduce((sum, lane) => sum + (data[active === 'desktop' ? 'mobile' : 'desktop'][lane]?.length || 0), 0)} ${__('جزء فعال', 'jaamstore')}` : '';
      stats.textContent = `${__('جزء فعال', 'jaamstore')}: ${activeCount} · ${__('مخفی', 'jaamstore')}: ${offCount}${otherText}`;
      drawPreview();
      $(canvas).empty();
      const lists = {};
      for (const laneDef of laneDefs) {
        const lane = laneDef.id;
        const wrap = el(canvas, 'div', `j-lane j-fb-lane is-${lane}`);
        const laneHead = el(wrap, 'div', 'j-fb-lane-head');
        el(laneHead, 'b', 'j-fb-lane-title', laneDef.title);
        const count = el(laneHead, 'span', 'j-fb-count', String(data[active][lane]?.length || 0));
        count.setAttribute('aria-label', `${laneDef.title}: ${data[active][lane]?.length || 0}`);
        el(laneHead, 'span', 'j-fb-lane-hint', laneDef.hint);
        if (lane !== 'off' && data[active][lane]?.length) {
          button(laneHead, __('خالی‌کردن ردیف', 'jaamstore'), () => {
            const next = snap();
            next[active].off.push(...next[active][lane]);
            next[active][lane] = [];
            apply(next);
          }, 'button-link j-fb-clear');
        }
        const list = lists[lane] = el(wrap, 'div', 'j-slots j-fb-slots');
        list.setAttribute('aria-label', laneDef.title);
        for (const [index, id] of (data[active][lane] || []).entries()) {
          const label = schema[key].rules[id] || id;
          const meta = metaOf(id);
          const chip = el(list, 'div', `j-chip j-fb-chip is-${lane}`);
          chip.dataset.id = id;
          const handle = el(chip, 'span', 'j-handle j-fb-handle', '⠿');
          handle.title = __('بکشید برای جابه‌جایی', 'jaamstore');
          handle.setAttribute('aria-hidden', 'true');
          const iconWrap = el(chip, 'span', 'j-fb-icon');
          iconWrap.setAttribute('aria-hidden', 'true');
          const svg = meta.icon && config.icons?.[meta.icon]?.svg;
          if (svg) iconWrap.innerHTML = svg;
          else iconWrap.textContent = label.trim().charAt(0);
          const body = el(chip, 'span', 'j-fb-body');
          el(body, 'strong', 'j-fb-label', label);
          if (meta.desc) el(body, 'small', 'j-fb-desc', meta.desc);
          const controls = el(chip, 'span', 'j-fb-controls');
          function move(targetLane, pos) {
            const next = snap();
            const boardNow = next[active];
            boardNow[lane].splice(index, 1);
            boardNow[targetLane].splice(pos, 0, id);
            apply(next);
            canvas.querySelector(`[data-id="${id}"] select`)?.focus();
          }
          for (const delta of [-1, 1]) {
            const b = button(controls, delta < 0 ? '→' : '←', () => move(lane, index + delta), 'j-step j-fb-step');
            b.disabled = !data[active][lane][index + delta];
            b.setAttribute('aria-label', label + ' ' + (delta < 0 ? __('قبلی', 'jaamstore') : __('بعدی', 'jaamstore')));
          }
          const toggle = button(controls, lane === 'off' ? __('نمایش', 'jaamstore') : __('پنهان', 'jaamstore'), () => {
            if (lane === 'off') move('main', data[active].main.length);
            else move('off', data[active].off.length);
          }, 'j-fb-toggle');
          toggle.setAttribute('aria-label', `${label} — ${lane === 'off' ? __('نمایش در ردیف اصلی', 'jaamstore') : __('پنهان‌کردن جزء', 'jaamstore')}`);
          const target = el(controls, 'select', 'j-fb-lane-select');
          target.setAttribute('aria-label', `${label} — ${__('انتقال به ردیف', 'jaamstore')}`);
          for (const def of laneDefs) el(target, 'option', '', def.id === 'off' ? __('مخفی (کتابخانه)', 'jaamstore') : def.title).value = def.id;
          target.value = lane;
          target.onchange = () => move(target.value, data[active][target.value]?.length || 0);
          if (query) {
            const haystack = `${label} ${meta.desc || ''} ${meta.icon || ''}`.toLowerCase();
            if (!haystack.includes(query)) chip.hidden = true;
          }
        }
        if (!(data[active][lane] || []).length) {
          el(wrap, 'div', 'j-fb-empty', lane === 'off' ? __('همه اجزا در چیدمان هستند.', 'jaamstore') : __('این ردیف خالی است؛ جزء را اینجا بکشید یا از کتابخانه اضافه کنید.', 'jaamstore'));
        }
      }
      // While filtering, dragging is paused so hidden cards cannot corrupt the order.
      for (const list of query ? [] : Object.values(lists)) $(list).sortable({
        connectWith: `#${canvas.id} .j-slots`,
        handle: '.j-handle',
        items: '> .j-chip',
        placeholder: 'j-placeholder j-fb-placeholder',
        stop: () => {
          const next = snap();
          for (const [lane, node] of Object.entries(lists)) {
            next[active][lane] = [...node.children].filter(c => c.dataset.id).map(c => c.dataset.id);
          }
          apply(next);
        },
      });
    }
    draw();
  }
  function footerTrustPicker(box, select, choices, initial, onPick) {
    const specs = {
      dark: { num: 'طرح ۳', title: 'دارک پرمیوم (Dark Vault)', note: 'کارت تیره هماهنگ با بنر پشتیبانی' },
      bento: { num: 'طرح ۵', title: 'بنتو نامتقارن (Bento Deck)', note: '۳ کارت تأیید + ۲ ردیف درگاه پرداخت' },
    };
    box.classList.add('j-fs-field');
    const wrap = el(box, 'div', 'j-fs-picker j-trust-picker');
    wrap.setAttribute('role', 'group');
    wrap.setAttribute('aria-label', __('پیش‌نمایش طرح‌های نماد اعتماد فوتر', 'jaamstore'));
    const cards = new Map();
    Object.keys(choices).forEach(id => {
      if (!specs[id]) return;
      const card = button(wrap, '', () => {
        select.value = id;
        sync(id);
        onPick(id);
      }, 'j-fs-card j-trust-card');
      const wire = el(card, 'span', `j-trust-wire is-${id}`);
      wire.setAttribute('aria-hidden', 'true');
      if (id === 'dark') {
        el(wire, 'i', 'tw-copy');
        const tiles = el(wire, 'i', 'tw-tiles');
        for (let i = 0; i < 4; i++) el(tiles, 'b', 'tw-tile');
      } else {
        const seals = el(wire, 'i', 'tw-seals');
        for (let i = 0; i < 3; i++) el(seals, 'b', 'tw-seal');
        const gws = el(wire, 'i', 'tw-gws');
        el(gws, 'b', 'tw-gw');
        el(gws, 'b', 'tw-gw');
      }
      const meta = el(card, 'span', 'j-fs-meta');
      el(meta, 'em', '', specs[id].num);
      el(meta, 'b', '', specs[id].title);
      el(meta, 'small', '', specs[id].note);
      cards.set(id, card);
    });
    const sync = active => {
      cards.forEach((card, id) => {
        const on = id === active;
        card.classList.toggle('is-active', on);
        card.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    };
    sync(initial);
    return sync;
  }
  function footerStylePicker(box, select, choices, initial, onPick) {
    const specs = {
      minimal: { num: 'طرح ۱', title: 'مینیمال + گرد', cls: 'is-minimal' },
      card: { num: 'طرح ۲', title: 'کارت + ۲×۲', cls: 'is-card' },
      contrast: { num: 'طرح ۳', title: 'دکمه تیره + چیپ', cls: 'is-contrast' },
      editorial: { num: 'طرح ۴', title: 'ادیتوریال + آیدی', cls: 'is-editorial' },
      dock: { num: 'طرح ۵', title: 'کپسولی + کپی + داک', cls: 'is-dock' },
    };
    box.classList.add('j-fs-field');
    const wrap = el(box, 'div', 'j-fs-picker');
    wrap.setAttribute('role', 'group');
    wrap.setAttribute('aria-label', __('پیش‌نمایش طرح‌های پشتیبانی فوتر', 'jaamstore'));
    const cards = new Map();
    const paintWire = (node, id) => {
      const wire = el(node, 'span', `j-fs-wire ${specs[id]?.cls || ''}`);
      wire.setAttribute('aria-hidden', 'true');
      if (id === 'minimal') {
        for (let i = 0; i < 3; i++) {
          const r = el(wire, 'i', 'w-row');
          el(r, 'b', 'w-sq');
          el(r, 'b', 'w-ln');
        }
        const s = el(wire, 'i', 'w-dots');
        for (let i = 0; i < 4; i++) el(s, 'b', 'w-dot');
      } else if (id === 'card') {
        const c = el(wire, 'i', 'w-card');
        el(c, 'b', 'w-cream');
        el(c, 'b', 'w-ln');
        el(c, 'b', 'w-ln w-short');
        const g = el(wire, 'i', 'w-grid2');
        for (let i = 0; i < 4; i++) el(g, 'b', 'w-pill');
      } else if (id === 'contrast') {
        el(wire, 'b', 'w-dark');
        el(wire, 'b', 'w-ln');
        el(wire, 'b', 'w-ln w-short');
        const g = el(wire, 'i', 'w-chips');
        for (let i = 0; i < 4; i++) el(g, 'b', 'w-chip');
      } else if (id === 'editorial') {
        for (let i = 0; i < 3; i++) {
          const r = el(wire, 'i', 'w-split');
          el(r, 'b', 'w-mini');
          el(r, 'b', 'w-val');
        }
        el(wire, 'b', 'w-div');
        const g = el(wire, 'i', 'w-grid2');
        for (let i = 0; i < 4; i++) el(g, 'b', 'w-dotline');
      } else if (id === 'dock') {
        el(wire, 'b', 'w-hrs');
        for (let i = 0; i < 3; i++) {
          const r = el(wire, 'i', 'w-copyrow');
          el(r, 'b', 'w-val');
          el(r, 'b', 'w-cp');
        }
        const d = el(wire, 'i', 'w-dock');
        ['ig', 'bale', 'tg', 'wa'].forEach(k => el(d, 'b', `w-tile is-${k}`));
      }
    };
    const updateActive = current => {
      cards.forEach((btn, id) => {
        const active = id === current;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', String(active));
      });
    };
    Object.keys(choices).forEach(id => {
      if (!specs[id]) return;
      const card = button(wrap, '', () => {
        select.value = id;
        updateActive(id);
        onPick(id);
      }, 'j-fs-card');
      paintWire(card, id);
      const foot = el(card, 'span', 'j-fs-card-meta');
      el(foot, 'span', 'j-fs-badge', specs[id].num);
      el(foot, 'span', 'j-fs-name', specs[id].title);
      cards.set(id, card);
    });
    updateActive(initial);
    return updateActive;
  }
  function fields(parent,schema,data,sync) {
    const grid = el(parent,'div','j-fields');
    // Desktop/mobile links and manual mega links have one effective destination.
    const link = schema.post?.type === 'post' && schema.page?.type === 'page' && schema.category?.type === 'product_cat';
    const targets = ['post','page','category','url','route'];
    for (const [key,{label,type = 'text',initial,rules:choices}] of Object.entries(schema)) {
      const value = data[key] ??= structuredClone(initial ?? ({rows:[],group:{},multi:[],toggle:false}[type] ?? ''));
      // The responsive frame builder edits desktop and mobile in one widget.
      if (key === 'mobile' && type === 'layout' && schema.desktop?.type === 'layout') continue;
      const set = next => {
        if (link && next && targets.includes(key)) {
          for (const other of targets) {
            if (other === key || !schema[other]) continue;
            const field = grid.querySelector(`:scope > [data-field="${other}"]`);
            if (field.clearLookup) { field.clearLookup(); data[other] = 0; }
            else {
              const control = field.querySelector('select,input');
              control.value = ''; control.setCustomValidity(''); data[other] = '';
            }
          }
        }
        data[key] = next;
        if (key === 'title' && parent.matches('.j-row')) parent.querySelector('.j-caption').textContent = next || label;
        sync();
      };
      const box = el(grid,'div',`j-field j-${type === "layout" ? "board" : type}`);
      box.dataset.field = key;
      el(box,'strong','',label);
      if (type === 'layout') board(box,key,schema,data,set);
      else if (type === 'rows') {
        const list = el(box,'div','j-list');
        function add(item,open = false) {
          const details = row(list,item.title || label,item,() => {
            value.splice(value.indexOf(item),1); sync();
          });
          fields(details,choices,item,sync); details.open = open;
        }
        value.forEach(item => add(item));
        sortable(list,items => { value.splice(0,value.length,...items); sync(); });
        button(box,__('+ افزودن','jaamstore'),() => { const item = {}; value.push(item); add(item,true); sync(); });
        if (key === 'colors') {
          const palette = el(box,'div','j-palette');
          Object.entries(config.colors).forEach(([title,color]) => {
            const b = button(palette,'',() => { const item = {title,color}; value.push(item); add(item); sync(); },'j-swatch');
            b.style.backgroundColor = color; b.title = title; b.setAttribute('aria-label',title);
          });
        }
      } else if (type === 'group' && choices.desktop?.type === 'layout') {
        const details = el(box,'details','j-variant');
        el(details,'summary','',__('ویرایش طرح ویژه برگه‌ها','jaamstore'));
        details.addEventListener('toggle',() => {
          if (details.open && !details.querySelector('.j-fields')) { fields(details,choices,value,sync); sync(); }
        });
      } else if (type === 'group') fields(box,choices,value,sync);
      else if (['product','post','page','product_cat','category'].includes(type)) lookup(box,type,value,set,label);
      else if (['image','icon'].includes(type)) artwork(box,type,value,set);
      else if (['select','multi'].includes(type)) {
        const select = el(box,'select'); select.multiple = type === 'multi'; select.setAttribute('aria-label',label);
        Object.entries(choices).forEach(([id,text]) => select.add(new Option(text,id,false,select.multiple ? value.includes(id) : value === id)));
        const syncStyle = type === 'select' && key === 'style' && choices.minimal && choices.card && choices.contrast && choices.editorial && choices.dock
          ? footerStylePicker(box, select, choices, value, set)
          : (type === 'select' && key === 'style' && choices.dark && choices.bento && Object.keys(choices).length === 2
            ? footerTrustPicker(box, select, choices, value, set)
            : null);
        const toggleSealFields = mode => {
          if (type !== 'select' || key !== 'kind' || !choices.image || !choices.embed) return;
          const rowGrid = box.parentElement;
          if (!rowGrid) return;
          const isEmbed = mode === 'embed';
          rowGrid.querySelectorAll('[data-field="code"]').forEach(n => { n.hidden = !isEmbed; });
          rowGrid.querySelectorAll('[data-field="image"],[data-field="url"],[data-field="new_tab"]').forEach(n => { n.hidden = isEmbed; });
        };
        if (type === 'select' && key === 'kind' && choices.image && choices.embed) {
          queueMicrotask(() => toggleSealFields(value));
        }
        select.onchange = () => {
          const next = select.multiple ? [...select.selectedOptions].map(o => o.value) : select.value;
          if (syncStyle) syncStyle(next);
          toggleSealFields(next);
          set(next);
        };
      } else {
        const input = el(box,['area','rich','badge','embed','map'].includes(type) ? 'textarea' : 'input');
        input.setAttribute('aria-label',label);
        if (type === 'toggle') { input.type = 'checkbox'; input.checked = value; }
        else {
          if (['count','number'].includes(type)) { input.inputMode = 'numeric'; input.dir = 'ltr';
            input.pattern = '[0-9]*';
            if (type === 'count') { input.required = true; } }
          if (type === 'email') input.type = 'email';
          if (['url','tel','email','badge','embed','map'].includes(type)) input.dir = 'ltr';
          if (type === 'embed') input.rows = 4;
          input.value = value;
        }
        if (type === 'tel') input.type = 'tel';
        input.oninput = () => {
          if (['tel','count','number'].includes(type)) {
            const start = input.selectionStart;
            input.value = latin(input.value);
            input.setSelectionRange(start,start);
          }
          if (type === 'count') input.setCustomValidity(/^[0-9]+$/.test(input.value) && +input.value >= 1 && +input.value <= 500 ? '' : __('عدد صحیح بین ۱ تا ۵۰۰ وارد کنید.','jaamstore'));
          if (type === 'url') input.setCustomValidity(/^(?!https?:|mailto:|tel:)[a-z][a-z0-9+.\-]*:/i.test(input.value.trim()) ? __('پروتکل لینک مجاز نیست.','jaamstore') : '');
          if (type === 'count' && input.validity.valid) set(Number(input.value));
          else set(type === 'toggle' ? input.checked : input.value);
        };
        if (type === 'color') whenVisible(box, () => {
          if (input.dataset.pickerReady) return;
          input.dataset.pickerReady = '1';
          $(input).wpColorPicker({palettes: Object.values(config.colors || {}).length ? Object.values(config.colors) : true,change:(_,ui) => set(ui.color.toString()),clear:() => set('')});
        });
        if (type === 'spec') {
          const list = el(box,'datalist'); list.id = 'spec-'+Math.random().toString(36).slice(2);
          input.setAttribute('list',list.id);
          config.groups.forEach(title => { el(list,'option').value = title; });
        }
        if (type === 'rich') {
          for (const [tag,text] of [['strong',__('پررنگ','jaamstore')],['em',__('مورب','jaamstore')],['p',__('پاراگراف','jaamstore')]]) button(box,text,() => {
            const {selectionStart:a,selectionEnd:b} = input;
            input.setRangeText(`<${tag}>${input.value.slice(a,b)}</${tag}>`,a,b,'select');
            input.focus(); set(input.value);
          });
        }
      }
    }
  }
  function typeStudio(body,schema,data,sync,adjustBaseline) {
    const allowedFormats = Array.isArray(config.fontFormats) && config.fontFormats.length ? config.fontFormats : ['woff2','woff','ttf','otf','eot'];
    const maxFontBytes = Number(config.fontMaxBytes) > 0 ? Number(config.fontMaxBytes) : 15 * 1024 * 1024;
    const weightChoices = [
      ['variable', __('متغیر / همه وزن‌ها (۱۰۰–۹۰۰)','jaamstore')],
      ['100','100 - Thin'],
      ['200','200 - ExtraLight'],
      ['300','300 - Light'],
      ['400','400 - Regular'],
      ['500','500 - Medium'],
      ['600','600 - SemiBold'],
      ['700','700 - Bold'],
      ['800','800 - ExtraBold'],
      ['900','900 - Black'],
    ];
    const styleChoices = [
      ['normal', __('معمولی (Normal)','jaamstore')],
      ['italic', __('مورب (Italic)','jaamstore')],
    ];
    const formatSize = bytes => {
      const n = Number(bytes) || 0;
      if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
      return Math.max(1, Math.round(n / 1024)) + ' KB';
    };
    const updateCustomStyle = css => {
      let tag = document.getElementById('jaam-custom-fonts-css');
      if (!tag) {
        tag = document.createElement('style');
        tag.id = 'jaam-custom-fonts-css';
        document.head.append(tag);
      }
      tag.textContent = css || '';
    };
    const controls = el(body,'div','j-type-controls');
    const sample = el(controls,'input');
    sample.placeholder = __('متن دلخواه برای آزمایش فونت','jaamstore');
    sample.setAttribute('aria-label',sample.placeholder);
    const sampleText = __('فروشگاه فارسی • انتخاب هوشمند ۱۲۳۴۵۶۷۸۹۰','jaamstore');
    const previews = [];
    let mobile = false;
    const refresh = () => previews.forEach(update => update());
    sample.oninput = refresh;
    const device = button(controls,__('پیش‌نمایش موبایل','jaamstore'),() => {
      mobile = !mobile;
      device.setAttribute('aria-pressed',String(mobile));
      device.textContent = mobile ? __('پیش‌نمایش دسکتاپ','jaamstore') : __('پیش‌نمایش موبایل','jaamstore');
      refresh();
    });
    const manager = el(body,'div','j-font-manager');
    const managerHead = el(manager,'div','j-font-head');
    el(managerHead,'h3','',__('آپلود و مدیریت فونت سفارشی','jaamstore'));
    el(managerHead,'span','j-font-meta',`${__('فرمت‌های مجاز:','jaamstore')} ${allowedFormats.map(f => f.toUpperCase()).join('، ')} • ${__('حداکثر حجم هر فایل:','jaamstore')} ${(maxFontBytes / 1048576).toFixed(1)} MB`);
    const drop = el(manager,'div','j-font-drop');
    const formRow = el(drop,'div','j-font-form');
    const nameInput = el(formRow,'input');
    nameInput.type = 'text';
    nameInput.placeholder = __('نام نمایشی فونت (مثلاً ایران‌سنس)','jaamstore');
    nameInput.setAttribute('aria-label',__('نام نمایشی فونت','jaamstore'));
    const weightSelect = el(formRow,'select');
    weightSelect.setAttribute('aria-label',__('وزن فایل فونت','jaamstore'));
    weightSelect.add(new Option(__('وزن: تشخیص خودکار','jaamstore'),'auto'));
    weightChoices.forEach(([val,label]) => weightSelect.add(new Option(label,val)));
    const styleSelect = el(formRow,'select');
    styleSelect.setAttribute('aria-label',__('سبک فایل فونت','jaamstore'));
    styleSelect.add(new Option(__('سبک: تشخیص خودکار','jaamstore'),'auto'));
    styleChoices.forEach(([val,label]) => styleSelect.add(new Option(label,val)));
    const uploadWrap = el(drop,'div','j-font-actions');
    const fileLabel = el(uploadWrap,'label','button button-primary j-file-button',__('انتخاب و آپلود فایل فونت','jaamstore'));
    const fileInput = el(fileLabel,'input');
    fileInput.type = 'file';
    fileInput.multiple = true;
    fileInput.accept = allowedFormats.map(f => '.' + f).join(',');
    fileInput.setAttribute('aria-label',__('انتخاب و آپلود فایل فونت','jaamstore'));
    el(uploadWrap,'span','j-font-drop-hint',__('یا فایل‌های فونت را اینجا بکشید و رها کنید. می‌توانید چند وزن/فرمت را هم‌زمان انتخاب کنید تا زیر یک نام گروه‌بندی شوند.','jaamstore'));
    const fontStatus = el(manager,'div','j-font-status');
    fontStatus.hidden = true;
    fontStatus.setAttribute('role','status');
    const fontList = el(manager,'div','j-font-list');
    const setFontStatus = (text, isError = false) => {
      fontStatus.hidden = !text;
      fontStatus.textContent = text;
      fontStatus.classList.toggle('is-error', isError);
    };
    const jump = el(body,'div','j-type-jump');
    const grid = el(body,'div');
    const changed = () => { refresh(); sync(); };
    fields(grid,schema,data,changed);
    const applyFontResponse = (res, deletedFamily = '') => {
      config.customFonts = Array.isArray(res.fonts) ? res.fonts : [];
      if (typeof res.css === 'string') updateCustomStyle(res.css);
      const stacks = res.stacks && typeof res.stacks === 'object' ? res.stacks : null;
      const choices = res.choices && typeof res.choices === 'object' ? res.choices : null;
      let clearedUnsaved = false;
      for (const [key,spec] of Object.entries(schema)) {
        if (stacks) spec.stacks = stacks;
        if (choices) {
          const autoLabel = spec.rules.family.rules.auto || __('پیش‌فرض قالب','jaamstore');
          spec.rules.family.rules = {auto:autoLabel, ...choices};
          const select = grid.querySelector(`[data-field="${key}"] [data-field="family"] select`);
          if (select) {
            const current = data[key].family;
            select.replaceChildren();
            Object.entries(spec.rules.family.rules).forEach(([id,text]) => select.add(new Option(text,id,false,id === current)));
            if (deletedFamily && current === deletedFamily) {
              data[key].family = 'auto';
              select.value = 'auto';
              clearedUnsaved = true;
            } else if (!Object.hasOwn(spec.rules.family.rules,current)) {
              data[key].family = 'auto';
              select.value = 'auto';
              clearedUnsaved = true;
            }
          }
        }
      }
      if (deletedFamily) {
        if (typeof res.revision === 'string' && res.revision) config.revision = res.revision;
        if (adjustBaseline) adjustBaseline(deletedFamily);
      }
      if (clearedUnsaved) changed();
      else refresh();
      drawFonts();
    };
    let uploading = false;
    async function uploadFiles(rawFiles, targetFamily = '') {
      const files = [...(rawFiles || [])];
      if (!files.length || uploading) return;
      for (const file of files) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext === 'svg') {
          setFontStatus(__('آپلود فونت با فرمت SVG به‌دلیل مسائل امنیتی مجاز نیست. از WOFF2، WOFF، TTF، OTF یا EOT استفاده کنید.','jaamstore'), true);
          return;
        }
        if (!allowedFormats.includes(ext)) {
          setFontStatus(`${__('فرمت فایل مجاز نیست:','jaamstore')} ${file.name} (${allowedFormats.map(f => f.toUpperCase()).join('، ')})`, true);
          return;
        }
        if (file.size <= 0) {
          setFontStatus(`${__('فایل فونت خالی است:','jaamstore')} ${file.name}`, true);
          return;
        }
        if (file.size > maxFontBytes) {
          setFontStatus(`${__('حجم فایل بیش از حد مجاز است:','jaamstore')} ${file.name} (${__('حداکثر','jaamstore')} ${(maxFontBytes / 1048576).toFixed(1)} MB)`, true);
          return;
        }
      }
      uploading = true;
      manager.inert = true;
      let familyId = targetFamily;
      let uploaded = 0;
      const errors = [];
      try {
        for (let i = 0; i < files.length; i++) {
          const file = files[i];
          setFontStatus(`${__('در حال آپلود','jaamstore')} ${i + 1} / ${files.length}: ${file.name}`);
          const fd = new FormData();
          fd.set('font', file);
          fd.set('family', familyId);
          fd.set('name', familyId ? '' : nameInput.value.trim());
          fd.set('weight', targetFamily ? 'auto' : weightSelect.value);
          fd.set('style', targetFamily ? 'auto' : styleSelect.value);
          try {
            const res = await requestForm('font_upload', fd);
            familyId = res.family_id || familyId;
            applyFontResponse(res);
            uploaded++;
          } catch (error) {
            errors.push(`${file.name}: ${error.message}`);
          }
        }
        if (uploaded && !targetFamily) nameInput.value = '';
        if (errors.length) {
          setFontStatus((uploaded ? `${uploaded} ${__('فایل آپلود شد؛ خطا در:','jaamstore')} ` : '') + errors.join(' | '), true);
        } else {
          setFontStatus(`${uploaded} ${__('فایل فونت با موفقیت آپلود شد و اکنون در فهرست فونت‌ها قابل انتخاب است.','jaamstore')}`, false);
          notify(__('فونت سفارشی با موفقیت آپلود شد.','jaamstore'));
        }
      } finally {
        uploading = false;
        manager.inert = false;
      }
    }
    fileInput.onchange = () => {
      const files = fileInput.files;
      uploadFiles(files);
      fileInput.value = '';
    };
    ['dragenter','dragover'].forEach(ev => drop.addEventListener(ev, e => {
      e.preventDefault();
      drop.classList.add('is-drag');
    }));
    ['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => {
      e.preventDefault();
      drop.classList.remove('is-drag');
    }));
    drop.addEventListener('drop', e => {
      if (e.dataTransfer?.files?.length) uploadFiles(e.dataTransfer.files);
    });
    function drawFonts() {
      const list = Array.isArray(config.customFonts) ? config.customFonts : [];
      fontList.replaceChildren();
      if (!list.length) {
        el(fontList,'p','j-font-empty',__('هنوز فونت سفارشی آپلود نشده است.','jaamstore'));
        return;
      }
      list.forEach(font => {
        const card = el(fontList,'div','j-font-card');
        const top = el(card,'div','j-font-card-head');
        const titleWrap = el(top,'div','j-font-title');
        const renameInput = el(titleWrap,'input');
        renameInput.type = 'text';
        renameInput.value = font.name;
        renameInput.setAttribute('aria-label',__('نام فونت','jaamstore'));
        button(titleWrap,__('تغییر نام','jaamstore'),async () => {
          const nextName = renameInput.value.trim();
          if (!nextName || nextName === font.name) return;
          manager.inert = true;
          try {
            const fd = new FormData();
            fd.set('family', font.id);
            fd.set('name', nextName);
            applyFontResponse(await requestForm('font_rename', fd));
            setFontStatus(__('نام فونت با موفقیت به‌روزرسانی شد.','jaamstore'), false);
          } catch (error) { setFontStatus(error.message, true); }
          finally { manager.inert = false; }
        });
        const cardActions = el(top,'div','j-font-card-actions');
        const addLabel = el(cardActions,'label','button j-file-button',__('+ افزودن وزن/فرمت','jaamstore'));
        const addInput = el(addLabel,'input');
        addInput.type = 'file';
        addInput.multiple = true;
        addInput.accept = allowedFormats.map(f => '.' + f).join(',');
        addInput.setAttribute('aria-label',`${__('+ افزودن وزن/فرمت','jaamstore')} ${font.name}`);
        addInput.onchange = () => {
          const files = addInput.files;
          uploadFiles(files, font.id);
          addInput.value = '';
        };
        button(cardActions,__('حذف فونت','jaamstore'),async () => {
          if (!confirm(__('این فونت و تمام فایل‌های آن حذف شوند؟','jaamstore'))) return;
          manager.inert = true;
          try {
            const fd = new FormData();
            fd.set('family', font.id);
            applyFontResponse(await requestForm('font_delete', fd), font.id);
            setFontStatus(__('فونت سفارشی حذف شد.','jaamstore'), false);
          } catch (error) { setFontStatus(error.message, true); }
          finally { manager.inert = false; }
        },'button-link-delete');
        const cardSample = el(card,'div','j-font-sample',sample.value || sampleText);
        cardSample.style.fontFamily = font.stack;
        const facesWrap = el(card,'div','j-font-faces');
        (font.faces || []).forEach(face => {
          const rowEl = el(facesWrap,'div','j-font-face');
          const info = el(rowEl,'div','j-font-face-info');
          el(info,'code','',face.orig || face.file);
          el(info,'span','j-font-badge',(face.ext || '').toUpperCase());
          el(info,'span','j-font-size',formatSize(face.size));
          if (face.missing) el(info,'span','j-font-missing',__('فایل روی سرور پیدا نشد','jaamstore'));
          const meta = el(rowEl,'div','j-font-face-controls');
          const wSel = el(meta,'select');
          wSel.setAttribute('aria-label',__('وزن فایل','jaamstore'));
          weightChoices.forEach(([val,label]) => wSel.add(new Option(label,val,false,val === face.weight)));
          const sSel = el(meta,'select');
          sSel.setAttribute('aria-label',__('سبک فایل','jaamstore'));
          styleChoices.forEach(([val,label]) => sSel.add(new Option(label,val,false,val === face.style)));
          const saveMeta = async () => {
            manager.inert = true;
            try {
              const fd = new FormData();
              fd.set('family', font.id);
              fd.set('face', face.id);
              fd.set('weight', wSel.value);
              fd.set('style', sSel.value);
              applyFontResponse(await requestForm('font_update', fd));
              setFontStatus(__('وزن و سبک فایل به‌روزرسانی شد.','jaamstore'), false);
            } catch (error) { setFontStatus(error.message, true); drawFonts(); }
            finally { manager.inert = false; }
          };
          wSel.onchange = saveMeta;
          sSel.onchange = saveMeta;
          button(meta,__('حذف فایل','jaamstore'),async () => {
            if (!confirm(__('این فایل فونت حذف شود؟','jaamstore'))) return;
            manager.inert = true;
            try {
              const fd = new FormData();
              fd.set('family', font.id);
              fd.set('face', face.id);
              const res = await requestForm('font_face_delete', fd);
              applyFontResponse(res, res.removed_family ? font.id : '');
              setFontStatus(__('فایل فونت حذف شد.','jaamstore'), false);
            } catch (error) { setFontStatus(error.message, true); }
            finally { manager.inert = false; }
          },'button-link-delete');
        });
      });
    }
    previews.push(() => {
      fontList.querySelectorAll('.j-font-sample').forEach(node => { node.textContent = sample.value || sampleText; });
    });
    drawFonts();
    for (const [key,spec] of Object.entries(schema)) {
      const group = grid.querySelector(`[data-field="${key}"]`);
      group.tabIndex = -1;
      button(jump,spec.label,() => { group.focus(); group.scrollIntoView({block:'center'}); });
      const preview = el(group,'div','j-type-sample');
      const tools = el(group,'div','j-type-tools');
      function patch(values) {
        for (const [name,value] of Object.entries(values)) {
          const input = group.querySelector(`[data-field="${name}"] select`);
          if (input && Object.hasOwn(spec.rules[name].rules,value)) { input.value = value; data[key][name] = value; }
        }
        changed();
      }
      if (key !== 'base') button(tools,__('کپی از متن پایه','jaamstore'),() => patch(data.base));
      button(tools,__('بازنشانی این قلم','jaamstore'),() => patch(Object.fromEntries(Object.keys(spec.rules).map(k => [k,'auto']))));
      previews.push(() => {
        const s = data[key];
        const value = name => s[name] === 'auto' ? '' : s[name].slice(1);
        const size = value(mobile ? 'mobile' : 'desktop');
        preview.textContent = sample.value || sampleText;
        Object.assign(preview.style,{
          fontFamily:spec.stacks[s.family] || spec.stacks[data.base.family] || spec.stacks.vazir,
          fontSize:(size || (key === 'heading' ? 26 : 16))+'px',
          fontWeight:value('weight') || (key === 'heading' ? '700' : '400'),
          lineHeight:value('leading') ? String(Number(value('leading'))/100) : '1.8',
          wordSpacing:(value('words') || 0)+'px',maxWidth:mobile ? '360px' : '100%',
        });
      });
    }
    refresh();
  }
  function markDirty() {
    const pending = panel?.querySelector('.j-pending');
    if (pending) {
      pending.replaceChildren();
      panel.querySelector('[data-tool=bulk]').disabled = !dirty.size;
      if (!dirty.size) pending.textContent = __('تغییر ذخیره‌نشده‌ای ندارید','jaamstore');
      for (const key of dirty) {
        const link = panel.querySelector(`nav a[href="#${key}"]`);
        if (link) el(pending,'a','',link.textContent).href = link.hash;
      }
    }
    panel?.querySelectorAll('nav a').forEach(a => a.toggleAttribute('data-unsaved',dirty.has(a.hash.slice(1))));
  }
  document.querySelectorAll('.jaam-fields').forEach(root => {
    const hidden = root.querySelector('input');
    const key = hidden.name.slice(5,-1);
    const schema = JSON.parse(root.dataset.schema);
    const initial = JSON.parse(hidden.value);
    const body = el(root,'div');
    let snapshot;
    const bar = root.closest('[data-tab]')?.querySelector('.j-bar');
    if (bar) button(bar,__('لغو تغییرات این بخش','jaamstore'),() => {
      if (dirty.has(key) && confirm(__('تغییرات ذخیره‌نشده این بخش لغو شوند؟','jaamstore'))) render(JSON.parse(snapshot));
    });
    function render(data) {
      if ($(body).hasClass('ui-sortable')) $(body).sortable('destroy');
      body.onclick = null;
      $(body).empty();
      let ready = false, baseline;
      const sync = () => {
        hidden.value = JSON.stringify(data);
        if (schema.desktop?.type === 'layout') {
          for (const wire of body.querySelectorAll('.j-wire')) {
            const variant = wire.closest('.j-group')?.dataset.field;
            const settings = variant ? data[variant] : data;
            wire.style.backgroundColor = settings.background || '';
            wire.style.color = settings.foreground || '';
            wire.style.setProperty('--wire-accent',settings.accent || '#f4ca47');
            wire.style.setProperty('--wire-gap',({tight:3,regular:6,airy:12})[settings.spacing]+'px');
            wire.style.setProperty('--wire-cols',({two:2,three:3,four:4,five:5})[settings.columns] || 1);
          }
        }
        if (ready && root.closest('.jaam-panel')) {
          if (hidden.value === baseline) dirty.delete(key); else dirty.add(key);
          markDirty();
        }
      };
      if (key === 'home') {
        for (const section of Object.keys(data)) {
          const {label,rules:children} = schema[section];
          fields(row(body,label,section),children,data[section],sync);
        }
        sortable(body,keys => { data = Object.fromEntries(keys.map(k => [k,data[k]])); sync(); });
      } else if (key === 'typography') typeStudio(body,schema,data,sync,deletedFamily => {
        try {
          const parsed = JSON.parse(baseline);
          for (const slot of Object.keys(parsed)) {
            if (parsed[slot]?.family === deletedFamily) parsed[slot].family = 'auto';
          }
          snapshot = baseline = JSON.stringify(parsed);
        } catch {}
      });
      else fields(body,schema,data,sync);
      sync(); snapshot = baseline = hidden.value; hidden.disabled = false; ready = true; dirty.delete(key); markDirty();
    }
    render(structuredClone(initial));
    editors.set(key,{render,hidden,schema});
    if (['category','swatch'].includes(key) && document.querySelector('#addtag')) {
      $(document).ajaxComplete((_,xhr,settings) => {
        if (String(settings.data).includes('action=add-tag') && xhr.responseXML?.querySelector('term_id,term') && !xhr.responseXML.querySelector('wp_error')) render(structuredClone(initial));
      });
    }
  });
  const template = document.querySelector('#page_template');
  if (template) {
    const refresh = () => ['terms','faq','licenses','contact'].forEach(key => {
      const box = document.getElementById('jaam-'+key);
      if (!box) return;
      box.hidden = template.value !== `page-templates/template-${key}.php`;
      // Inactive template controls must not validate or submit, but retain unsaved edits.
      box.querySelectorAll('.jaam-fields input,.jaam-fields textarea,.jaam-fields select,[name^="jaam_nonce_"]').forEach(control => {
        control.disabled = box.hidden;
      });
    });
    template.addEventListener('change',refresh); refresh();
  }
  document.addEventListener('click',event => {
    const toggle = event.target.closest?.('.j-field.j-toggle');
    if (!toggle || event.target.closest('input,a,button,select,textarea,label')) return;
    const input = toggle.querySelector('input[type=checkbox]');
    if (!input || input.disabled) return;
    input.checked = !input.checked;
    input.dispatchEvent(new Event('input',{bubbles:true}));
    input.dispatchEvent(new Event('change',{bubbles:true}));
  });
  if (!panel) return;
  window.addEventListener('beforeunload', event => {
    if (dirty.size) { event.preventDefault(); event.returnValue = ''; }
  });
  const tabs = [...panel.querySelectorAll('[data-tab]')];
  function navigate() {
    const active = tabs.find(t => '#'+t.dataset.tab === location.hash) || tabs[0];
    tabs.forEach(t => { t.hidden = t !== active; });
    panel.querySelectorAll('nav a').forEach(a => a.setAttribute('aria-current',String(a.hash === '#'+active.dataset.tab)));
    runDeferred();
  }
  window.addEventListener('hashchange',navigate); navigate();
  const finder = panel.querySelector('#jaam-find'), results = panel.querySelector('#jaam-matches');
  const normalize = text => text.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s‌]+/g,'');
  if (finder && results) {
    finder.oninput = () => {
      const q = normalize(finder.value);
      results.replaceChildren();
      results.hidden = !q;
      if (!q) return;
      for (const heading of panel.querySelectorAll('[data-tab] .j-field > strong')) {
        if (!normalize(heading.textContent).includes(q)) continue;
        const tab = heading.closest('[data-tab]');
        const field = heading.parentElement;
        button(results,`${tab.querySelector('h2').textContent} · ${heading.textContent}`,() => {
          location.hash = tab.dataset.tab;
          navigate();
          for (let p=field.parentElement; p && p!==panel; p=p.parentElement) if (p.matches('details')) p.open=true;
          results.hidden=true;
          finder.value='';
          field.tabIndex=-1;
          field.focus();
          field.scrollIntoView?.({block:'center'});
        });
        if (results.childElementCount===20) break;
      }
      if (!results.childElementCount) results.textContent=__('تنظیمی پیدا نشد.','jaamstore');
    };
  }
  const savedTimers = new WeakMap();
  async function run(op,file,trigger) {
    if (op === 'export' && dirty.size && !confirm(__('فقط تغییرات ذخیره‌شده صادر می‌شوند. ادامه می‌دهید؟','jaamstore'))) return;
    const tab = tabs.find(t => !t.hidden).dataset.tab;
    if (['import','reset','import_menu'].includes(op) && !confirm(__('مقادیر فعلی جایگزین می‌شوند. ادامه می‌دهید؟','jaamstore'))) return;
    const controls = panel.querySelector('.j-layout');
    if (controls.inert) return;
    const batch = op === 'bulk' ? [...dirty] : [tab];
    if (!batch.length) return;
    if (op === 'save' || op === 'bulk') {
      const invalid = batch.map(key => panel.querySelector(`[data-tab="${key}"] :invalid`)).find(Boolean);
      if (invalid) {
        for (let node = invalid.parentElement; node !== panel; node = node.parentElement) {
          if (node.matches('details')) node.open = true;
        }
        location.hash = invalid.closest('[data-tab]').dataset.tab;
        navigate(); invalid.reportValidity();
        return;
      }
    }
    const actionBtn = trigger || (op === 'save' ? panel.querySelector(`[data-tab="${tab}"] [data-tool="save"]`) : panel.querySelector(`[data-tool="${op}"]`));
    const busyLabels = {
      save: __('در حال ذخیره…','jaamstore'),
      bulk: __('در حال ذخیره همه…','jaamstore'),
      reset: __('در حال بازنشانی…','jaamstore'),
      export: __('در حال آماده‌سازی…','jaamstore'),
      import: __('در حال درون‌ریزی…','jaamstore'),
      import_menu: __('در حال درون‌ریزی…','jaamstore'),
      index: __('در حال بازسازی…','jaamstore'),
    };
    const originalText = actionBtn?.dataset.label || actionBtn?.textContent || '';
    if (actionBtn) {
      clearTimeout(savedTimers.get(actionBtn));
      actionBtn.dataset.label = originalText;
      actionBtn.classList.remove('is-saved');
      actionBtn.classList.add('is-loading');
      actionBtn.setAttribute('aria-busy', 'true');
      actionBtn.disabled = true;
      if (busyLabels[op]) actionBtn.textContent = busyLabels[op];
    }
    const bulkBtn = op === 'save' ? null : panel.querySelector('[data-tool="bulk"]');
    if (bulkBtn && bulkBtn !== actionBtn) bulkBtn.disabled = true;
    controls.inert = true;
    controls.setAttribute('aria-busy', 'true');
    controls.classList.add('is-busy');
    notify(busyLabels[op] || __('در حال انجام عملیات…','jaamstore'), 'loading', true);
    let succeeded = false;
    try {
      if (op === 'export') {
        const data = await request(op);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([JSON.stringify(data)],{type:'application/json'}));
        a.download = 'jaamstore.json'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href),1000);
        notify(__('فایل پشتیبان آماده شد.','jaamstore'), 'success');
      } else if (op === 'index') {
        let page = 1, count = 0, size;
        do { size = await request(op,{page:page++}); count += size; notify(`${__('در حال بازسازی ایندکس:','jaamstore')} ${count}`, 'loading', true); } while (size === 50);
        notify(`${__('بازسازی کامل شد:','jaamstore')} ${count} ${__('محصول','jaamstore')}`, 'success');
      } else {
        if (file && file.size > config.maxBytes) throw Error(__('حداکثر حجم فایل یک مگابایت است.','jaamstore'));
        const json = op === 'bulk' ? JSON.stringify(Object.fromEntries(batch.map(key => [key,JSON.parse(editors.get(key).hidden.value)]))) : file ? await file.text() : (op === 'reset' || op === 'import_menu') ? '{}' : editors.get(tab).hidden.value;
        const detailSelector = `[data-tab="${tab}"] details:not(.j-variant details)`;
        const open = op === 'save' ? [...panel.querySelectorAll(detailSelector)].map(row => row.open) : [];
        if (file) {
          try { JSON.parse(json); } catch { throw Error(__('فایل پشتیبان JSON معتبر نیست.','jaamstore')); }
        }
        const {settings:data,revision} = await request(op,{tab,json});
        const keys = op === 'import' ? [...editors.keys()] : op === 'import_menu' ? ['header'] : batch;
        if (!revision || typeof revision !== 'string' || keys.some(key => {
          const tabData = data?.[key];
          const {schema} = editors.get(key);
          return !tabData || typeof tabData !== 'object' || Array.isArray(tabData) ||
            Object.keys(schema).some(field => !Object.hasOwn(tabData, field)) ||
            (key === 'home' && Object.keys(tabData).some(field => !Object.hasOwn(schema, field)));
        }))
          throw Error(__('پاسخ سرور معتبر نیست. ورود به پنل را بررسی کنید.','jaamstore'));
        config.revision = revision;
        for (const key of keys) editors.get(key)?.render(data[key]);
        if (open.length) panel.querySelectorAll(detailSelector).forEach((row,i) => { row.open = !!open[i]; });
        succeeded = true;
        notify(op === 'reset' ? __('این بخش بازنشانی شد.','jaamstore') : __('تنظیمات با موفقیت ذخیره شد.','jaamstore'), 'success');
      }
    } catch (error) { notify(error.message, 'error'); }
    finally {
      controls.inert = false;
      controls.removeAttribute('aria-busy');
      controls.classList.remove('is-busy');
      if (actionBtn) {
        actionBtn.classList.remove('is-loading');
        actionBtn.removeAttribute('aria-busy');
        if (actionBtn.dataset.tool !== 'bulk') actionBtn.disabled = false;
        if (succeeded && (op === 'save' || op === 'bulk')) {
          actionBtn.classList.add('is-saved');
          actionBtn.textContent = __('ذخیره شد','jaamstore');
          savedTimers.set(actionBtn, setTimeout(() => {
            actionBtn.classList.remove('is-saved');
            actionBtn.textContent = originalText;
          }, 1800));
        } else {
          actionBtn.textContent = originalText;
        }
      }
      markDirty();
    }
  }
  document.addEventListener('keydown',event => {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || document.querySelector('dialog[open]')) return;
    if (event.code === 'KeyK' && finder) { event.preventDefault(); finder.focus(); finder.select(); }
    if (event.code === 'KeyS' && !event.repeat) {
      event.preventDefault();
      const active = tabs.find(t => !t.hidden);
      if (active && dirty.has(active.dataset.tab)) run('save');
    }
  });
  panel.querySelectorAll('[data-tool]').forEach(b => b.onclick = () => run(b.dataset.tool, undefined, b));
  panel.querySelector('.j-tools [type=file]').onchange = event => {
    const file = event.target.files[0]; if (file) run('import',file); event.target.value = '';
  };
})(jQuery,JaamAdmin);
