/* global JaamAdmin, jQuery, wp, ajaxurl */
(($, config) => {
  'use strict';
  const {__} = wp.i18n;
  const editors = new Map();
  const dirty = new Set();
  const panel = document.querySelector('.jaam-panel');
  let timer;
  function notify(message) {
    const status = panel?.querySelector('.j-status');
    if (!status) return window.alert(message);
    status.hidden = false;
    status.textContent = message;
    clearTimeout(timer);
    timer = setTimeout(() => { status.hidden = true; }, 4000);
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
        Object.assign(el(preview,'img'), {src:url || config.images[key],alt:box.querySelector('strong').textContent});
      } else if (key) {
        request('lookup',{kind:'image',id:key}).then(items => {
          if (current === key && items[key]) show(key,items[key]);
        }).catch(() => {});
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
    }
    const icons = type === 'icon';
    const title = icons ? __('انتخاب آیکون','jaamstore') : __('گالری استودیویی','jaamstore');
    button(box,title,() => picker(title,icons ? config.icons : config.images,(b,key,item) => {
      if (icons) b.innerHTML = item.svg;
      else Object.assign(el(b,'img'), {src:item,alt:''});
      el(b,'span','',icons ? item.label : key.split('/')[1]);
    },key => { set(key); show(key); }));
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
      request('lookup',{kind,id:value}).then(items => {
        if (seq === ticket) select(value,items[value] || __('در دسترس نیست','jaamstore'));
      }).catch(() => {});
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
  function board(box,key,schema,data,set) {
    const spec = schema[key], lanes = {
      top:__('ردیف بالا','jaamstore'), main:__('ردیف اصلی','jaamstore'),
      bottom:__('ردیف پایین','jaamstore'), off:__('غیرفعال','jaamstore'),
    };
    const other = key === 'desktop' ? 'mobile' : 'desktop';
    const toolbar = el(box,'div','j-presets');
    const preview = el(box,'div','j-wire');
    const canvas = el(box,'div','j-canvas');
    canvas.id = `jaam-board-${++boardId}`;
    preview.setAttribute('aria-live','polite');
    const history = [], future = [];
    const undo = button(toolbar,__('برگردان','jaamstore'),() => apply(history.pop(),future));
    const redo = button(toolbar,__('انجام دوباره','jaamstore'),() => apply(future.pop(),history));
    function apply(next,stack) {
      if (!next || JSON.stringify(next) === JSON.stringify(data[key])) return;
      if (!stack) future.length = 0;
      const target = stack || history;
      target.push(structuredClone(data[key]));
      if (target.length > 50) target.shift();
      set(structuredClone(next)); draw();
    }
    for (const [name,label] of Object.entries({initial:__('پایه','jaamstore'), compact:__('مینیمال','jaamstore'), extended:__('کامل','jaamstore')})) {
      button(toolbar,label,() => apply(spec[name]));
    }
    button(toolbar,__('کپی از','jaamstore')+' '+schema[other].label,() => apply(data[other]));
    function draw() {
      undo.disabled = !history.length;
      redo.disabled = !future.length;
      preview.replaceChildren(); $(canvas).empty();
      const lists = {};
      for (const [lane,title] of Object.entries(lanes)) {
        const row = el(canvas,'div','j-lane');
        el(row,'b','',title);
        const list = lists[lane] = el(row,'div','j-slots');
        const wire = lane !== 'off' && data[key][lane].length && el(preview,'div');
        for (const [index,id] of data[key][lane].entries()) {
          if (wire && lane === 'main' && schema.columns && key === 'desktop') wire.className = 'j-wire-columns';
          const label = spec.rules[id];
          if (wire) el(wire,'span','',label);
          const chip = el(list,'div','j-chip'); chip.dataset.id = id;
          el(chip,'span','j-handle','⠿ '+label);
          function move(target,pos) {
            const next = structuredClone(data[key]);
            next[lane].splice(index,1); next[target].splice(pos,0,id);
            apply(next); canvas.querySelector(`[data-id="${id}"] select`).focus();
          }
          for (const delta of [-1,1]) {
            const b = button(chip,delta < 0 ? '→' : '←',() => move(lane,index+delta),'j-step');
            b.disabled = !data[key][lane][index+delta];
            b.setAttribute('aria-label',label+' '+(delta < 0 ? __('قبلی','jaamstore') : __('بعدی','jaamstore')));
          }
          const target = el(chip,'select'); target.setAttribute('aria-label',label);
          for (const [k,v] of Object.entries(lanes)) el(target,'option','',v).value = k;
          target.value = lane; target.onchange = () => move(target.value,data[key][target.value].length);
        }
      }
      for (const list of Object.values(lists)) $(list).sortable({
        connectWith:`#${canvas.id} .j-slots`,
        handle:'.j-handle',items:'> .j-chip',placeholder:'j-placeholder',
        stop:() => {
          const next = {};
          for (const [lane,node] of Object.entries(lists)) next[lane] = [...node.children].map(c => c.dataset.id);
          apply(next);
        },
      });
    }
    draw();
  }
  function fields(parent,schema,data,sync) {
    const grid = el(parent,'div','j-fields');
    // Desktop/mobile links and manual mega links have one effective destination.
    const link = schema.post?.type === 'post' && schema.page?.type === 'page' && schema.category?.type === 'product_cat';
    const targets = ['post','page','category','url','route'];
    for (const [key,{label,type = 'text',initial,rules:choices}] of Object.entries(schema)) {
      const value = data[key] ??= structuredClone(initial ?? ({rows:[],group:{},multi:[],toggle:false}[type] ?? ''));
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
        select.onchange = () => set(select.multiple ? [...select.selectedOptions].map(o => o.value) : select.value);
      } else {
        const input = el(box,['area','rich','badge','map'].includes(type) ? 'textarea' : 'input');
        input.setAttribute('aria-label',label);
        if (type === 'toggle') { input.type = 'checkbox'; input.checked = value; }
        else {
          if (['count','number'].includes(type)) { input.inputMode = 'numeric'; input.dir = 'ltr';
            input.pattern = '[0-9]*';
            if (type === 'count') { input.required = true; } }
          if (type === 'email') input.type = 'email';
          if (['url','tel','email','badge','map'].includes(type)) input.dir = 'ltr';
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
        if (type === 'color') $(input).wpColorPicker({palettes: Object.values(config.colors || {}).length ? Object.values(config.colors) : true,change:(_,ui) => set(ui.color.toString()),clear:() => set('')});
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
  function typeStudio(body,schema,data,sync) {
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
    const jump = el(body,'div','j-type-jump');
    const grid = el(body,'div');
    const changed = () => { refresh(); sync(); };
    fields(grid,schema,data,changed);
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
      } else if (key === 'typography') typeStudio(body,schema,data,sync);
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
  if (!panel) return;
  window.addEventListener('beforeunload', event => {
    if (dirty.size) { event.preventDefault(); event.returnValue = ''; }
  });
  const tabs = [...panel.querySelectorAll('[data-tab]')];
  function navigate() {
    const active = tabs.find(t => '#'+t.dataset.tab === location.hash) || tabs[0];
    tabs.forEach(t => { t.hidden = t !== active; });
    panel.querySelectorAll('nav a').forEach(a => a.setAttribute('aria-current',String(a.hash === '#'+active.dataset.tab)));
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
  async function run(op,file) {
    if (op === 'export' && dirty.size && !confirm(__('فقط تغییرات ذخیره‌شده صادر می‌شوند. ادامه می‌دهید؟','jaamstore'))) return;
    const tab = tabs.find(t => !t.hidden).dataset.tab;
    if (['import','reset'].includes(op) && !confirm(__('مقادیر فعلی جایگزین می‌شوند. ادامه می‌دهید؟','jaamstore'))) return;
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
    controls.inert = true;
    try {
      if (op === 'export') {
        const data = await request(op);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([JSON.stringify(data)],{type:'application/json'}));
        a.download = 'jaamstore.json'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href),1000);
      } else if (op === 'index') {
        let page = 1, count = 0, size;
        do { size = await request(op,{page:page++}); count += size; notify(`بازسازی: ${count}`); } while (size === 50);
        notify(`بازسازی کامل شد: ${count} محصول`);
      } else {
        if (file && file.size > config.maxBytes) throw Error(__('حداکثر حجم فایل یک مگابایت است.','jaamstore'));
        const json = op === 'bulk' ? JSON.stringify(Object.fromEntries(batch.map(key => [key,JSON.parse(editors.get(key).hidden.value)]))) : file ? await file.text() : op === 'reset' ? '{}' : editors.get(tab).hidden.value;
        const detailSelector = `[data-tab="${tab}"] details:not(.j-variant details)`;
        const open = op === 'save' ? [...panel.querySelectorAll(detailSelector)].map(row => row.open) : [];
        if (file) {
          try { JSON.parse(json); } catch { throw Error(__('فایل پشتیبان JSON معتبر نیست.','jaamstore')); }
        }
        const {settings:data,revision} = await request(op,{tab,json});
        const keys = op === 'import' ? [...editors.keys()] : batch;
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
        notify(__('تنظیمات با موفقیت ذخیره شد.','jaamstore'));
      }
    } catch (error) { notify(error.message); }
    finally { controls.inert = false; }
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
  panel.querySelectorAll('[data-tool]').forEach(b => b.onclick = () => run(b.dataset.tool));
  panel.querySelector('.j-tools [type=file]').onchange = event => {
    const file = event.target.files[0]; if (file) run('import',file); event.target.value = '';
  };
})(jQuery,JaamAdmin);
