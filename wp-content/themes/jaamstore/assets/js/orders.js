function orders() {
  const J = window.jaam,
    { node, button, fa, image, link, toast } = J;
  const layout = document.querySelector('[data-order-page]'),
    inquiry = document.querySelector('#inquiry'),
    tracking = document.querySelector('#tracking');
  let busy = false;
  function draw() {
    if (!layout) return;
    const cart = J.data.cart,
      items = layout.querySelector('.cart-items'),
      total = layout.querySelector('[data-total]');
    const empty = document.querySelector('[data-empty-cart]');
    if (items && empty) {
      empty.hidden = cart.length > 0;
      layout.hidden = !cart.length;
    }
    items?.replaceChildren();
    total.replaceChildren();
    let sum = 0,
      valid = !!cart.length;
    for (const line of cart) {
      const p = line.product,
        n = line.quantity;
      sum += p.price * n;
      if (p.mode !== 'buy' || n > 20) valid = false;
      const row = node('div', '', 'cost-line');
      row.append(node('span', `${p.name} × ${fa(n)}`), node('b', J.price({ ...p, price: p.price * n })));
      total.append(row);
      if (!items) continue;
      const card = node('article', '', 'cart-item'),
        thumb = node('div', '', 'cart-thumb'),
        description = node('div', '', 'cart-description'),
        controls = node('div', '', 'cart-actions'),
        quantity = node('div', '', 'quantity');
      const change = async (value) => {
        if (busy) return;
        busy = true;
        await J.sync({ cart: [{ key: line.key, quantity: value }] });
        busy = false;
        if (!value && !J.data.cart.some(x=>x.key===line.key)) toast('از سبد خرید حذف شد');
        else if (J.data.cart.some(x=>x.key===line.key && x.quantity===value)) toast('تعداد به‌روز شد');
      };
      const plus = button('+', () => change(n + 1)),
        minus = button('−', () => change(n - 1));
      plus.setAttribute('aria-label', `افزایش تعداد ${p.name}`);
      minus.setAttribute('aria-label', `کاهش تعداد ${p.name}`);
      plus.disabled = n >= 20;
      minus.disabled = n <= 1;
      quantity.append(plus, node('span', fa(n)), minus);
      thumb.append(image(p));
      const a = link(p);
      a.textContent = p.name;
      description.append(a, node('p', J.price(p)));
      const fav = J.data.favorites.some((x) => x.id === line.parent);
      controls.append(
        quantity,
        button(fav ? 'حذف از علاقه‌مندی' : 'افزودن به علاقه‌مندی', () =>
          J.toggle('favorites', { ...p, id: line.parent }),
        ),
        button('حذف', () => change(0)),
      );
      description.append(controls);
      card.append(thumb, description);
      items.append(card);
    }
    total.append(node('strong', cart.length ? `جمع کالاها: ${fa(sum)} تومان` : 'سبد خرید خالی است'));
    if (inquiry) inquiry.querySelector('button').disabled = !valid || busy;
    else layout.querySelector('[data-next]').hidden = !valid;
  }
  window.addEventListener('jaam:render', draw);
  draw();
  if (inquiry)
    inquiry.onsubmit = async (e) => {
      e.preventDefault();
      if (busy || inquiry.querySelector('button').disabled || layout.hidden) return;
      busy = true;
      draw();
      try {
        const result = await J.api('orders', Object.fromEntries(new FormData(inquiry)));
        layout.hidden = true;
        const success = document.querySelector('.success-box');
        success.hidden = false;
        success.querySelector('bdi').textContent = result.code;
        success.querySelector('button').onclick = async () => {
          try {
            await navigator.clipboard.writeText(result.code);
            toast('کد کپی شد');
          } catch {
            toast(result.code);
          }
        };
        for (const step of document.querySelectorAll('.order-steps li')) step.removeAttribute('aria-current');
        document.querySelector('.order-steps li:last-child').setAttribute('aria-current', 'step');
        inquiry.reset();
        await J.sync();
      } catch (err) {
        toast(err.message);
      } finally {
        busy = false;
        draw();
      }
    };
  let trackingRevision = 0;
  if (tracking)
    tracking.onsubmit = async (e) => {
      e.preventDefault();
      const revision = ++trackingRevision;
      const result = document.querySelector('.tracking-result');
      result.textContent = 'در حال بررسی…';
      const { code, mobile } = Object.fromEntries(new FormData(tracking));
      try {
        const order = await J.api(
          'orders',
          null,
          { code },
          {
            'X-Jaam-Mobile': mobile
              .replace(/[۰-۹]/g, (c) => String(c.charCodeAt(0) - 1776))
              .replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632)),
          },
        );
        if (revision !== trackingRevision) return;
        const date = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
          timeZone: 'Asia/Tehran',
          dateStyle: 'long',
        }).format(order.date * 1000);
        result.replaceChildren(
          node('strong', order.status),
          node('p', date),
          node('b', `${fa(order.total)} تومان`),
        );
      } catch (err) {
        if (revision === trackingRevision) result.textContent = err.message;
      }
    };
}
if (window.jaam) orders();
else window.addEventListener('jaam:ready', orders, { once: true });
