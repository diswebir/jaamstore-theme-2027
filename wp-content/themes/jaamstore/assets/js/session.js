const config = document.querySelector('#jaam-api')?.dataset;
if (config) {
  const key = 'jaam-store-v1',
    owner = 'jaam-store-owner';
  const fa = (n) => Number(n).toLocaleString('fa-IR');
  const toast = (detail) => document.dispatchEvent(new CustomEvent('jaam:toast', { detail }));
  function node(tag, text = '', cls = '') {
    const el = document.createElement(tag);
    el.textContent = text;
    el.className = cls;
    return el;
  }
  function button(text, fn, cls = '') {
    const b = node('button', text, cls);
    b.type = 'button';
    b.onclick = fn;
    return b;
  }
  function image(p) {
    const img = node('img');
    img.src = p.image;
    img.alt = p.title;
    img.loading = 'lazy';
    return img;
  }
  function link(p) {
    const a = node('a', p.title);
    try {
      const url = new URL(p.url, location.href);
      if (p.url && ['https:', 'http:'].includes(url.protocol)) a.href = url;
    } catch { /* Keep the product label usable without a malformed link. */ }
    return a;
  }
  function price(p) {
    return p.mode === 'buy' ? `${fa(p.price)} تومان` : p.mode === 'inquiry' ? 'استعلام قیمت' : 'ناموجود';
  }
  const fetchError = (cause) => {
    const err = Error('ارتباط برقرار نشد');
    err.name = cause?.name === 'AbortError' ? 'AbortError' : 'NetworkError';
    err.cause = cause;
    return err;
  };
  let unloading = false;
  let readController = null;
  async function api(path, body, params = {}, headers = {}, signal) {
    const url = new URL(config.api + path, location.href);
    for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
    let response;
    try {
      response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
        headers: {
          'X-WP-Nonce': config.nonce,
          ...(body ? { 'Content-Type': 'application/json' } : {}),
          ...headers,
        },
        body: body ? JSON.stringify(body) : undefined,
      });
    } catch (error) {
      throw fetchError(error);
    }
    let data;
    try {
      data = await response.json();
    } catch (error) {
      if (error?.name === 'AbortError' || error instanceof TypeError || unloading) throw fetchError(error);
      throw error;
    }
    if (!response.ok) throw Error(data?.message || 'ارتباط برقرار نشد');
    return data;
  }
  const empty = () => ({ favorites: [], compare: [], cart: [] });
  let data = empty(),
    serial = Promise.resolve(),
    revision = 0,
    collapsed = false;
  const tray = document.querySelector('.compare-tray'),
    mini = document.querySelector('.tray-mini');
  function render() {
    const count = data.cart.reduce((n, l) => n + l.quantity, 0);
    for (const [name, n] of Object.entries({
      cart: count,
      compare: data.compare.length,
      wishlist: data.favorites.length,
    }))
      for (const b of document.querySelectorAll(`[data-count="${name}"]`)) {
        b.hidden = !n;
        b.textContent = fa(n);
      }
    if (tray) {
      const items = data.compare;
      tray.hidden = !items.length || collapsed;
      mini.hidden = !items.length || !collapsed;
      mini.textContent = `مقایسه (${fa(items.length)}) ↑`;
      mini.onclick = () => {
        collapsed = false;
        render();
      };
      tray.querySelector('strong').textContent = `${fa(items.length)} از ۴ محصول`;
      tray.querySelector('[data-collapse]').onclick = () => {
        collapsed = true;
        render();
      };
      tray.querySelector('[data-clear]').onclick = () => setList('compare', []);
      const group = tray.querySelector('.tray-products');
      group.replaceChildren();
      for (const p of items) {
        const item = node('div');
        const remove = button('×', () => toggle('compare', p));
        remove.setAttribute('aria-label', `حذف ${p.title} از مقایسه`);
        item.append(image(p), node('span', p.title), remove);
        group.append(item);
      }
    }
    const list = document.querySelector('[data-wishlist]');
    if (list) {
      const countEl = document.querySelector('[data-fav-count]');
      const emptyEl = document.querySelector('[data-no-favorites]');
      const recEl = document.querySelector('[data-wishlist-recommended]');
      const showFavorites = data.favorites.length > 0;
      if (!hydrated && !showFavorites) {
        if (emptyEl) emptyEl.hidden = true;
        if (recEl) recEl.hidden = true;
        if (countEl) countEl.textContent = '';
        if (list.dataset.loading !== 'true') {
          list.dataset.loading = 'true';
          list.replaceChildren();
          for (let i = 0; i < 4; i++) {
            const sk = node('div', '', 'product-card wishlist-skeleton');
            sk.setAttribute('aria-hidden', 'true');
            sk.innerHTML = '<div class="sk-img"></div><div class="sk-line"></div><div class="sk-line short"></div><div class="sk-bottom"></div>';
            list.append(sk);
          }
        }
      } else {
        delete list.dataset.loading;
        if (countEl) countEl.textContent = showFavorites ? `${fa(data.favorites.length)} محصول` : '';
        if (emptyEl) emptyEl.hidden = showFavorites;
        if (recEl) recEl.hidden = !hydrated;
        list.hidden = !showFavorites;
        list.replaceChildren();
        const cardStyle = ['modern', 'commerce', 'compact', 'dark', 'ticket', 'tray'].includes(list.dataset.cardStyle)
          ? list.dataset.cardStyle
          : 'classic';
        const showSwatches = list.dataset.showSwatches !== '0';
        const showCaption = list.dataset.showCaption !== '0';
        const makeDots = (colors, limit, showPlus) => {
          const frag = document.createDocumentFragment();
          const valid = (Array.isArray(colors) ? colors : []).filter((c) => /^#[0-9a-f]{3,8}$/i.test(c?.color || ''));
          for (const color of valid.slice(0, limit)) {
            const dot = node('span');
            dot.style.backgroundColor = color.color;
            if (color.title) dot.title = color.title;
            frag.append(dot);
          }
          if (showPlus && valid.length > limit) {
            const plus = node('small', `+${fa(valid.length - limit)}`);
            plus.dir = 'ltr';
            frag.append(plus);
          }
          return { frag, count: valid.length };
        };
        const toFaText = (txt) => String(txt || '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
        const arrowSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7" /> <path d="M19 12H5" /></svg>';
        for (const p of data.favorites) {
          const card = node(
            'article',
            '',
            cardStyle === 'classic' ? 'product-card wishlist-card' : `product-card wishlist-card card-style-${cardStyle}`,
          );
          card.dataset.cardStyle = cardStyle;
          const actions = node('div', '', 'card-actions');

          const favBtn = button('', () => toggle('favorites', p), 'icon-button favorite-action');
          favBtn.setAttribute('aria-pressed', 'true');
          favBtn.setAttribute('aria-label', 'حذف از علاقه‌مندی‌ها');
          favBtn.title = 'حذف از علاقه‌مندی‌ها';
          favBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" /></svg>';

          const isCompared = data.compare.some((x) => x.id === p.id);
          const cmpLabel = isCompared ? 'حذف از مقایسه' : 'افزودن به مقایسه';
          const cmpBtn = button('', () => toggle('compare', p), 'icon-button compare-action');
          cmpBtn.setAttribute('aria-pressed', String(isCompared));
          cmpBtn.setAttribute('aria-label', cmpLabel);
          cmpBtn.title = cmpLabel;
          cmpBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 4 4-4 4" /> <path d="M20 7H4" /> <path d="m8 21-4-4 4-4" /> <path d="M4 17h16" /></svg>';
          actions.append(favBtn, cmpBtn);

          const imgLink = link(p);
          imgLink.textContent = '';
          imgLink.className = 'product-image';
          imgLink.setAttribute('aria-label', p.title || '');
          const img = image(p);
          img.width = 300;
          img.height = 300;
          imgLink.append(img);

          const mode = p.mode === 'buy' && Number(p.price) > 0 ? 'buy' : p.mode === 'inquiry' ? 'inquiry' : 'unavailable';
          const regular = Number(p.regular) || 0;
          const amount = Number(p.price) || 0;
          const discountPct = mode === 'buy' && regular > amount && amount > 0 ? Math.round(((regular - amount) / regular) * 100) : 0;
          const storageTxt = toFaText(String(p.storage || '').trim());
          const ramRaw = String(p.ram || '').trim();
          const ramTxt = ramRaw ? toFaText(/^(?:رم|ram)(?:\s|$)/iu.test(ramRaw) ? ramRaw : `رم ${ramRaw}`) : '';
          const ramStripped = ramTxt.replace(/^(?:رم|ram)\s*/iu, '').trim();
          const ramTicket = ramStripped ? (/^[0-9۰-۹]+$/u.test(ramStripped) ? `${ramStripped} گیگ` : ramStripped) : '';
          const cleanCaption = String(p.caption || '').replace(/(?<!\p{L})رم\s+رم(?=\s|$)/gu, 'رم').trim();
          const statusLabel = mode === 'inquiry' ? 'استعلام قیمت' : 'ناموجود';
          const shortStatus = mode === 'buy' ? 'موجود' : mode === 'inquiry' ? 'استعلام' : 'ناموجود';

          const makePriceBox = () => {
            const box = node('div', '', 'card-price-box');
            if (mode === 'buy') {
              if (cardStyle === 'commerce' && discountPct > 0) {
                const disc = node('span', `${toFaText(discountPct)}%`, 'card-discount-inline');
                disc.dir = 'ltr';
                box.append(disc);
              }
              if (regular > amount) {
                const del = node('del');
                const oldMoney = node('span', '', 'money');
                oldMoney.append(`${fa(regular)} `, node('small', 'تومان'));
                del.append(oldMoney);
                box.append(del);
              }
              const money = node('span', '', 'money');
              money.append(node('b', fa(amount)), ' ', node('small', 'تومان'));
              box.append(money);
              if ((cardStyle === 'compact' || cardStyle === 'tray') && discountPct > 0) {
                const off = node('span', `${cardStyle === 'tray' ? '−' : ''}${toFaText(discountPct)}%`, cardStyle === 'tray' ? 'card-tray-off' : 'card-off-tag');
                off.dir = 'ltr';
                box.append(off);
              }
            } else {
              box.append(node('span', statusLabel, cardStyle === 'classic' ? 'inquiry' : `card-status is-${mode}`));
            }
            return box;
          };

          const isPillCta = cardStyle === 'commerce' || cardStyle === 'ticket';
          const goBtn = link(p);
          goBtn.textContent = '';
          goBtn.className = isPillCta ? 'go-detail card-cta-pill' : 'icon-button go-detail';
          goBtn.setAttribute('aria-label', 'مشاهده محصول');
          goBtn.title = 'مشاهده محصول';
          if (cardStyle === 'commerce') goBtn.textContent = 'مشاهده';
          else if (cardStyle === 'ticket') goBtn.textContent = 'بررسی';
          else goBtn.innerHTML = arrowSvg;

          const dataLink = link(p);
          dataLink.textContent = '';
          dataLink.className = 'card-data';
          dataLink.append(node('h3', p.title || ''));

          const visual = node('div', '', 'card-visual');
          if (cardStyle === 'modern') {
            visual.append(actions);
            if (discountPct > 0) {
              const disc = node('span', `−${toFaText(discountPct)}%`, 'card-discount');
              disc.dir = 'ltr';
              visual.append(disc);
            }
            visual.append(imgLink);
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 3, true);
              if (count) {
                const pill = node('div', '', 'swatches card-swatch-pill');
                pill.append(frag);
                visual.append(pill);
              }
            }
            if (showCaption && (storageTxt || ramTxt || cleanCaption)) {
              const meta = node('div', '', 'card-meta-row');
              if (storageTxt && ramTxt) {
                const sep = node('i', '', 'card-spec-dot');
                sep.setAttribute('aria-hidden', 'true');
                meta.append(node('span', storageTxt), sep, node('span', ramTxt));
              } else {
                meta.append(node('span', storageTxt || ramTxt || cleanCaption));
              }
              dataLink.append(meta);
            }
            const bottom = node('div', '', 'product-bottom');
            bottom.append(makePriceBox(), goBtn);
            card.append(visual, dataLink, bottom);
          } else if (cardStyle === 'commerce') {
            const topBar = node('div', '', 'card-top-bar');
            topBar.append(node('span', p.brand ? String(p.brand) : '', p.brand ? 'card-brand-tag' : ''), actions);
            visual.append(imgLink);
            if (showCaption && (storageTxt || ramTxt || cleanCaption)) {
              const badges = node('div', '', 'card-spec-badges');
              if (storageTxt) badges.append(node('span', storageTxt, 'card-spec-pill'));
              if (ramTxt) badges.append(node('span', ramTxt, 'card-spec-pill'));
              if (!storageTxt && !ramTxt && cleanCaption) badges.append(node('span', cleanCaption, 'card-spec-pill'));
              dataLink.append(badges);
            }
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 4, false);
              if (count) {
                const row = node('div', '', 'swatches card-swatch-row');
                row.append(frag, node('small', `${fa(count)} رنگ`));
                dataLink.append(row);
              }
            }
            const bottom = node('div', '', 'product-bottom');
            bottom.append(makePriceBox(), goBtn);
            card.append(topBar, visual, dataLink, bottom);
          } else if (cardStyle === 'compact') {
            visual.append(actions, imgLink);
            const avail = node('span', '', `card-avail is-${mode}`);
            const dot = node('i');
            dot.setAttribute('aria-hidden', 'true');
            avail.append(dot, mode === 'buy' ? 'موجود' : statusLabel);
            visual.append(avail);
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 4, false);
              if (count) {
                const cLeft = node('div', '', 'swatches card-colors-left');
                cLeft.append(frag);
                visual.append(cLeft);
              }
            }
            if (showCaption && (storageTxt || ramTxt || cleanCaption)) {
              const line = node('div', '', 'card-spec-line');
              if (storageTxt && ramTxt) line.append(node('span', storageTxt), node('span', ramTxt));
              else line.append(node('span', storageTxt || ramTxt || cleanCaption));
              dataLink.append(line);
            }
            const bottom = node('div', '', 'product-bottom');
            bottom.append(makePriceBox(), goBtn);
            card.append(visual, dataLink, bottom);
          } else if (cardStyle === 'dark') {
            visual.append(actions);
            if (discountPct > 0) {
              const disc = node('span', `−${toFaText(discountPct)}%`, 'card-dark-badge is-sale');
              disc.dir = 'ltr';
              visual.append(disc);
            }
            visual.append(imgLink);
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 4, true);
              if (count) {
                const sw = node('div', '', 'swatches card-dark-swatches');
                sw.append(frag);
                visual.append(sw);
              }
            }
            if (showCaption && (storageTxt || ramTxt || cleanCaption)) {
              const specs = node('div', '', 'card-dark-specs');
              if (storageTxt) specs.append(node('span', storageTxt));
              if (ramTxt) specs.append(node('span', ramTxt));
              if (!storageTxt && !ramTxt && cleanCaption) specs.append(node('span', cleanCaption));
              dataLink.append(specs);
            }
            const bottom = node('div', '', 'product-bottom');
            bottom.append(makePriceBox(), goBtn);
            card.append(visual, dataLink, bottom);
          } else if (cardStyle === 'ticket') {
            const top = node('div', '', 'card-ticket-top');
            const brandWrap = node('span', '', 'card-ticket-brand');
            const dot = node('i', '', `is-${mode}`);
            dot.setAttribute('aria-hidden', 'true');
            brandWrap.append(dot, p.brand ? String(p.brand) : 'جم استور');
            top.append(brandWrap);
            if (mode === 'buy' && discountPct > 0) {
              const off = node('span', `−${toFaText(discountPct)}%`, 'card-ticket-off');
              off.dir = 'ltr';
              top.append(off);
            } else {
              top.append(node('span', shortStatus, `card-ticket-status is-${mode}`));
            }
            visual.append(actions, imgLink);
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 4, true);
              if (count) {
                const sw = node('div', '', 'swatches card-ticket-swatches');
                sw.append(frag);
                visual.append(sw);
              }
            }
            if (showCaption && (storageTxt || ramTicket || cleanCaption)) {
              const grid = node('div', '', 'card-ticket-grid');
              if (storageTxt && ramTicket) {
                const c1 = node('div', '', 'card-ticket-cell');
                c1.append(node('small', 'حافظه داخلی'), node('b', storageTxt));
                const c2 = node('div', '', 'card-ticket-cell');
                c2.append(node('small', 'حافظه رم'), node('b', ramTicket));
                grid.append(c1, c2);
              } else {
                const c = node('div', '', 'card-ticket-cell is-full');
                c.append(node('small', 'مشخصه کلیدی'), node('b', storageTxt || ramTicket || cleanCaption));
                grid.append(c);
              }
              dataLink.append(grid);
            }
            const bottom = node('div', '', 'product-bottom card-ticket-foot');
            bottom.append(makePriceBox(), goBtn);
            card.append(top, visual, dataLink, bottom);
          } else if (cardStyle === 'tray') {
            const surface = node('div', '', 'card-tray-surface');
            const head = node('div', '', 'card-tray-head');
            const chip = node('span', '', `card-tray-chip is-${mode}`);
            const dot = node('i');
            dot.setAttribute('aria-hidden', 'true');
            chip.append(dot, shortStatus);
            head.append(chip, actions);
            visual.append(imgLink);
            const traySpec = showCaption
              ? (storageTxt && ramTxt ? `${storageTxt} | ${ramTxt}` : (storageTxt || ramTxt || cleanCaption))
              : '';
            const dotsInfo = showSwatches ? makeDots(p.colors, 4, true) : { frag: null, count: 0 };
            if (traySpec || dotsInfo.count) {
              const meta = node('div', '', 'card-tray-meta');
              if (traySpec) meta.append(node('span', traySpec, 'card-tray-spec'));
              if (traySpec && dotsInfo.count) {
                const sep = node('i', '', 'card-tray-sep');
                sep.setAttribute('aria-hidden', 'true');
                meta.append(sep);
              }
              if (dotsInfo.count) {
                const sw = node('div', '', 'swatches card-tray-swatches');
                sw.append(dotsInfo.frag);
                meta.append(sw);
              }
              dataLink.append(meta);
            }
            surface.append(head, visual, dataLink);
            const bottom = node('div', '', 'product-bottom card-tray-deck');
            bottom.append(makePriceBox(), goBtn);
            card.append(surface, bottom);
          } else {
            visual.append(actions, imgLink);
            if (showSwatches) {
              const { frag, count } = makeDots(p.colors, 4, true);
              if (count) {
                const sw = node('div', '', 'swatches');
                sw.append(frag);
                visual.append(sw);
              }
            }
            if (showCaption && cleanCaption) dataLink.append(node('p', cleanCaption));
            const bottom = node('div', '', 'product-bottom');
            bottom.append(makePriceBox(), goBtn);
            card.append(visual, dataLink, bottom);
          }
          list.append(card);
        }
      }
    }
    window.dispatchEvent(new CustomEvent('jaam:render', { detail: data }));
  }
  function validState(next) {
    const product = p => Number.isSafeInteger(p?.id) && p.id > 0;
    const list = (items, limit) => Array.isArray(items) && items.length <= limit && items.every(product) &&
      new Set(items.map(p => p.id)).size === items.length;
    return list(next?.favorites, 100) && list(next.compare, 4) &&
      Array.isArray(next.cart) && next.cart.every(line => product(line?.product) && Number.isFinite(line.quantity) && line.quantity > 0 && typeof line.key === 'string' && line.key.length > 0);
  }
  function publish(next) {
    if (!validState(next)) throw Error('اطلاعات نامعتبر است');
    data = next;
    try {
      localStorage.setItem(owner, config.user);
      localStorage.setItem(key, JSON.stringify(data));
    } catch {}
    window.dispatchEvent(new Event('jaam:store'));
    render();
  }
  // Never derive a replacement list from an empty placeholder after a failed first GET.
  const pending = [];
  let hydrated = false, loading = false;
  function receive(next) {
    publish(next);
    hydrated = true;
    for (const args of pending.splice(0)) toggle(...args);
  }
  function sync(body, rollback) {
    unloading = false;
    const current = ++revision;
    serial = serial.then(async () => {
      if (unloading) return;
      const controller = body ? null : new AbortController();
      if (controller) readController = controller;
      try {
        const next = await api('state', body, {}, {}, controller?.signal);
        if (current === revision) receive(next);
      } catch (e) {
        if (unloading || e?.name === 'AbortError') return;
        if (!body && e?.name === 'NetworkError') return;
        toast(e.message);
        if (body && current === revision) {
          try {
            const restored = await api('state');
            if (current === revision) receive(restored);
          } catch {
            if (rollback && current === revision) publish(rollback);
          }
        }
      } finally {
        if (controller && readController === controller) readController = null;
      }
    });
    return serial;
  }
  function setList(name, items) {
    if (items.length > (name === 'compare' ? 4 : 100))
      return toast(name === 'compare' ? 'حداکثر چهار محصول قابل مقایسه است' : 'حداکثر ۱۰۰ علاقه‌مندی');
    const prev = { ...data, [name]: [...data[name]] };
    const added = items.length > data[name].length;
    publish({ ...data, [name]: items });
    toast((name === 'compare' ? 'مقایسه' : 'علاقه‌مندی‌ها') + (added ? ' · اضافه شد' : ' · حذف شد'));
    sync({ [name]: items.map((p) => p.id) }, prev);
  }
  function toggle(name, p) {
    if (!hydrated) {
      pending.push([name, p]);
      if (!loading) hydrate(undefined, false);
      return;
    }
    const items = data[name];
    setList(name, items.some((x) => x.id === p.id) ? items.filter((x) => x.id !== p.id) : [...items, p]);
  }
  window.jaam = {
    api,
    sync,
    toggle,
    setList,
    render,
    fa,
    toast,
    node,
    button,
    image,
    link,
    price,
    get data() {
      return data;
    },
    get hydrated() {
      return hydrated;
    },
    get loading() {
      return loading;
    },
  };
  window.addEventListener('storage', (e) => {
    if (e.key === key && e.newValue) {
      try {
        if (localStorage.getItem(owner) === config.user && localStorage.getItem(key) === e.newValue) {
          const next = JSON.parse(e.newValue);
          if (!validState(next)) return;
          data = next;
          window.dispatchEvent(new Event('jaam:store'));
          render();
        }
      } catch {}
    }
  });
  const markLeaving = () => {
    unloading = true;
    readController?.abort();
  };
  window.addEventListener('pagehide', markLeaving);
  window.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target?.closest?.('a[href]');
    if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) return;
    const rawHref = a.getAttribute('href');
    if (!rawHref || rawHref.startsWith('#')) return;
    try {
      const url = new URL(a.href, location.href);
      if (!['http:', 'https:'].includes(url.protocol)) return;
      if (url.origin === location.origin && url.pathname === location.pathname && url.search === location.search && url.hash) return;
    } catch { return; }
    markLeaving();
  });
  window.addEventListener('pageshow', (e) => {
    unloading = false;
    if (e.persisted) sync();
  });
  document.addEventListener('jaam:cart', ({ detail }) => {
    if (!['add', 'remove'].includes(detail?.action)) return;
    toast(detail.action === 'add' ? 'به سبد خرید اضافه شد' : 'از سبد خرید حذف شد');
    sync();
  });
  // WooCommerce can publish native events for changes it handles itself.
  for (const action of ['add', 'remove']) {
    const type = action === 'add' ? 'wc-blocks_added_to_cart' : 'wc-blocks_removed_from_cart';
    document.addEventListener(type, () => {
      document.dispatchEvent(new CustomEvent('jaam:cart', { detail: { action } }));
    });
  }
  let migrate;
  try {
    const previous = localStorage.getItem(owner),
      cached = JSON.parse(localStorage.getItem(key));
    if (!previous && cached && config.user === '0') {
      migrate = {};
      for (const name of ['favorites', 'compare'])
        if (Array.isArray(cached[name])) {
          const ids = cached[name].map(p => p?.id).filter(id => Number.isSafeInteger(id) && id > 0);
          if (ids.length) migrate[name] = [...new Set(ids)].slice(0, name === 'compare' ? 4 : 100);
        }
    }
    if (previous !== config.user) localStorage.removeItem(key);
    else if (cached && validState(cached)) data = cached;
  } catch {}
  render();
  function hydrate(body, retry = true) {
    loading = true;
    sync(body).finally(() => {
      loading = false;
      window.dispatchEvent(new CustomEvent('jaam:hydrated', { detail: { ok: hydrated } }));
      if (!hydrated && pending.length) {
        if (retry) hydrate(undefined, false);
        else pending.length = 0; // Never replay failed clicks during an unrelated later refresh.
      }
    });
  }
  hydrate(migrate && Object.keys(migrate).length ? migrate : undefined);
  window.dispatchEvent(new Event('jaam:ready'));
}
