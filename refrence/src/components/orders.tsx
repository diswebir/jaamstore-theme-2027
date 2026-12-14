'use client';
import { useState, type FormEvent } from 'react';
import Link from 'next/link';
import {
  ArrowLeft,
  ArrowRight,
  ArrowRightLeft,
  BadgeCheck,
  Check,
  ChevronLeft,
  CircleCheckBig,
  Clipboard,
  ExternalLink,
  Headset,
  Heart,
  Info,
  LoaderCircle,
  Minus,
  PackageCheck,
  Plus,
  ShoppingBag,
  ShoppingCart,
  Trash2,
  UserRound,
} from 'lucide-react';
import {
  fa,
  formatPrice,
  latin,
  productCaption,
  productLink,
  shortName,
  support,
  supportLabel,
  type Product,
} from '@/lib/catalog';
import { Crumbs, Empty, PageHead } from './ui';
import { Money, ProductCard, ProductImage, ProductRail, FavoriteButton } from './product-card';
import { useStore } from './store-context';

function Waiting() {
  return (
    <div className="wrap inner-page lookup-state" role="status">
      <LoaderCircle className="spin" size={22} />
      در حال دریافت اطلاعات…
    </div>
  );
}
function SupportLink() {
  return (
    <a className="support-link" href={`tel:${support}`}>
      <Headset size={21} />
      <span>مشاوره خرید</span>
      <b dir="ltr">{supportLabel}</b>
    </a>
  );
}
export function WishlistPage({ items }: { items: Product[] }) {
  const { favorites, ready } = useStore();
  if (!ready) return <Waiting />;
  return (
    <div className="wrap inner-page">
      <Crumbs items={['علاقه‌مندی‌ها']} />
      <PageHead title="علاقه‌مندی‌ها">
        <span className="count">{fa(favorites.length)} محصول</span>
      </PageHead>
      {favorites.length ? (
        <div className="product-grid">
          {[...favorites].reverse().map((p) => (
            <ProductCard key={p.id} product={p} />
          ))}
        </div>
      ) : (
        <>
          <Empty
            icon={<Heart />}
            title="لیست علاقه‌مندی‌ها خالی است"
            text="با انتخاب قلب روی کارت هر محصول، آن را اینجا نگه دارید."
          />
          <ProductRail title="پیشنهادهای جم" items={items} />
        </>
      )}
    </div>
  );
}
export function AccountPage() {
  const { favorites, compare, cart } = useStore();
  const actions = [
    { title: 'علاقه‌مندی‌ها', href: '/wishlist', icon: Heart, detail: `${fa(favorites.length)} محصول` },
    { title: 'لیست مقایسه', href: '/compare', icon: ArrowRightLeft, detail: `${fa(compare.length)} محصول` },
    {
      title: 'سبد خرید',
      href: '/cart',
      icon: ShoppingCart,
      detail: `${fa(cart.reduce((s, c) => s + c.quantity, 0))} کالا`,
    },
    { title: 'پیگیری سفارش', href: '/tracing', icon: PackageCheck, detail: 'با کد پیگیری' },
  ];
  return (
    <div className="wrap inner-page">
      <Crumbs items={['حساب کاربری']} />
      <div className="account-area">
        <div className="account-intro">
          <span>
            <UserRound size={30} />
          </span>
          <div>
            <h1>حساب کاربری</h1>
            <p>انتخاب‌ها و درخواست‌های شما در این مرورگر</p>
          </div>
        </div>
        <div className="account-cards">
          {actions.map(({ title, href, icon: Icon, detail }) => (
            <Link href={href} key={href}>
              <Icon />
              <div>
                <h2>{title}</h2>
                <p>{detail}</p>
              </div>
              <ChevronLeft size={20} />
            </Link>
          ))}
        </div>
        <a
          className="account-external"
          href="https://jaamstore.ir/my_account/"
          target="_blank"
          rel="noreferrer"
        >
          ورود یا ثبت‌نام در فروشگاه اصلی <ExternalLink size={17} />
        </a>
        <SupportLink />
      </div>
    </div>
  );
}
function OrderSteps({ step }: { step: number }) {
  return (
    <ol className="order-steps">
      {['سبد خرید', 'مشخصات تحویل', 'ثبت درخواست'].map((text, i) => (
        <li key={i} className={i <= step ? 'complete' : ''} aria-current={step === i ? 'step' : undefined}>
          <span>{i < step ? <Check size={17} /> : fa(i + 1)}</span>
          {text}
        </li>
      ))}
    </ol>
  );
}
function OrderSummary({ checkout = false, busy = false }: { checkout?: boolean; busy?: boolean }) {
  const { cart } = useStore();
  const total = cart.reduce((n, i) => n + i.product.price * i.quantity, 0);
  return (
    <aside className="summary-wrap">
      <div className="summary-box">
        <h2>خلاصه سفارش</h2>
        {checkout &&
          cart.map(({ product: p, quantity }) => (
            <div className="order-preview" key={p.id}>
              <ProductImage product={p} />
              <div>
                <b>{shortName(p)}</b>
                <p>
                  {fa(quantity)} عدد ـ {productCaption(p)}
                </p>
              </div>
            </div>
          ))}
        <div className="cost-line">
          <span>تعداد کالاها</span>
          <b>{fa(cart.reduce((t, i) => t + i.quantity, 0))} عدد</b>
        </div>
        <div className="cost-line">
          <span>هزینه ارسال</span>
          <b>پس از هماهنگی</b>
        </div>
        <div className="cost-line total-line">
          <span>جمع تقریبی</span>
          <Money amount={total} />
        </div>
        <p>
          <Info size={17} />
          به دلیل تغییرات قیمت و موجودی، مبلغ نهایی پس از استعلام مشخص می‌شود.
        </p>
        {checkout ? (
          <button type="submit" form="order" disabled={busy} className="button yellow">
            {busy ? 'در حال ثبت…' : 'ثبت درخواست سفارش'} <ArrowLeft size={19} />
          </button>
        ) : (
          <Link href="/checkout" className="button yellow">
            ادامه و ثبت درخواست <ArrowLeft size={19} />
          </Link>
        )}
        {checkout && (
          <Link className="back-cart" href="/cart">
            <ArrowRight size={16} />
            بازگشت به سبد خرید
          </Link>
        )}
      </div>
      <SupportLink />
    </aside>
  );
}
const emptyCart = (
  <Empty
    title="سبد خرید شما خالی است"
    icon={<ShoppingBag />}
    text="برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید."
  />
);
export function CartPage({ items }: { items: Product[] }) {
  const { cart, ready, removeCart, changeQuantity } = useStore();
  if (!ready) return <Waiting />;
  return (
    <div className="wrap inner-page order-page">
      <Crumbs items={['سبد خرید']} />
      {!!cart.length && <OrderSteps step={0} />}
      <PageHead title="سبد خرید شما">
        {!!cart.length && (
          <Link href="/shop" className="text-action">
            ادامه خرید <ArrowLeft size={17} />
          </Link>
        )}
      </PageHead>
      {cart.length ? (
        <div className="order-layout">
          <div className="cart-items">
            {cart.map(({ product: p, quantity }) => (
              <article key={p.id} className="cart-item">
                <Link className="cart-thumb" href={productLink(p)}>
                  <ProductImage product={p} />
                </Link>
                <div className="cart-description">
                  <Link href={productLink(p)}>{shortName(p)}</Link>
                  <p>{productCaption(p)}</p>
                </div>
                <div className="cart-actions">
                  <FavoriteButton product={p} />
                  <button
                    className="icon-button delete-item"
                    onClick={() => removeCart(p.slug)}
                    title="حذف از سبد"
                    aria-label="حذف از سبد"
                  >
                    <Trash2 size={19} />
                  </button>
                </div>
                <div className="quantity">
                  <button
                    disabled={quantity >= 20}
                    aria-label="افزایش تعداد"
                    onClick={() => changeQuantity(p.slug, 1)}
                  >
                    <Plus size={17} />
                  </button>
                  <b>{fa(quantity)}</b>
                  <button
                    disabled={quantity <= 1}
                    aria-label="کاهش تعداد"
                    onClick={() => changeQuantity(p.slug, -1)}
                  >
                    <Minus size={17} />
                  </button>
                </div>
                <Money amount={p.price * quantity} />
              </article>
            ))}
          </div>
          <OrderSummary />
        </div>
      ) : (
        <>
          {emptyCart}
          <ProductRail title="محصولات پیشنهادی" items={items} />
        </>
      )}
    </div>
  );
}
const phonePattern = /^09\d{9}$/;
const normalizePhone = (v: string) => latin(v).replace(/[\s\-]/g, '');
function Success({ code }: { code: string }) {
  const [copied, set] = useState(false);
  return (
    <div className="success-box">
      <CircleCheckBig size={48} />
      <h1>درخواست شما ثبت شد</h1>
      <p>کد پیگیری را نگه دارید. این درخواست در انتظار تأیید قیمت و موجودی است و پرداختی انجام نشده است.</p>
      <div className="code-box">
        <span>کد پیگیری</span>
        <strong dir="ltr">{code}</strong>
        <button
          onClick={async () => {
            try {
              await navigator.clipboard.writeText(code);
              set(true);
            } catch {
              window.getSelection()?.selectAllChildren(document.querySelector('.code-box strong')!);
            }
          }}
          aria-label="کپی کد پیگیری"
        >
          {copied ? <Check size={19} /> : <Clipboard size={19} />}
        </button>
      </div>
      <Link className="button dark" href={`/tracing?code=${code}`}>
        پیگیری درخواست <ArrowLeft size={18} />
      </Link>
    </div>
  );
}
export function CheckoutPage() {
  const { cart, ready, clearCart } = useStore();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (busy) return;
    const form = e.currentTarget;
    const values = new FormData(form);
    const name = String(values.get('name') || '').trim(),
      phone = normalizePhone(String(values.get('phone') || '')),
      address = String(values.get('address') || '').trim();
    const invalid = (message: string, field: string) => {
      setError(message);
      form.querySelector<HTMLElement>(`[name=${field}]`)?.focus();
    };
    if (name.length < 3) return invalid('نام و نام خانوادگی را کامل وارد کنید.', 'name');
    if (!phonePattern.test(phone))
      return invalid('شماره موبایل باید ۱۱ رقم باشد و با ۰۹ آغاز شود.', 'phone');
    if (address.length < 10) return invalid('نشانی تحویل را به صورت کامل بنویسید.', 'address');
    setBusy(true);
    setError('');
    try {
      const res = await fetch('/api/orders', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          name,
          phone,
          address,
          items: cart.map((i) => ({ product: { slug: i.product.slug }, quantity: i.quantity })),
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        setError(data.error);
        return;
      }
      setCode(data.code);
      clearCart();
      window.scrollTo(0, 0);
    } catch {
      setError('ثبت درخواست انجام نشد. لطفاً اتصال اینترنت را بررسی کنید.');
    } finally {
      setBusy(false);
    }
  }
  if (!ready) return <Waiting />;
  return (
    <div className="wrap inner-page order-page">
      <Crumbs items={[['سبد خرید', '/cart'], 'ثبت درخواست']} />
      {(!!cart.length || code) && <OrderSteps step={code ? 2 : 1} />}
      {code ? (
        <Success code={code} />
      ) : !cart.length ? (
        emptyCart
      ) : (
        <>
          <PageHead title="ثبت درخواست سفارش" />
          <div className="order-layout">
            <form id="order" className="form-panel" onSubmit={submit} noValidate>
              <h2>مشخصات تحویل‌گیرنده</h2>
              <div className="form-grid">
                <label>
                  نام و نام خانوادگی
                  <input
                    required
                    name="name"
                    autoComplete="name"
                    maxLength={100}
                    placeholder="نام کامل تحویل‌گیرنده"
                  />
                </label>
                <label>
                  شماره موبایل
                  <input
                    required
                    name="phone"
                    type="tel"
                    dir="ltr"
                    inputMode="tel"
                    autoComplete="tel"
                    maxLength={15}
                    placeholder="۰۹۱۲۱۲۳۴۵۶۷"
                  />
                </label>
                <label className="full-field">
                  نشانی کامل
                  <textarea
                    required
                    name="address"
                    autoComplete="street-address"
                    maxLength={500}
                    rows={4}
                    placeholder="استان، شهر، خیابان، پلاک و واحد"
                  />
                </label>
              </div>
              <div className="notice">
                <Info size={19} />
                این فرم فقط برای ثبت درخواست است. در این مرحله پرداخت آنلاین انجام نمی‌شود.
              </div>
              {error && (
                <p className="form-error" role="alert">
                  {error}
                </p>
              )}
            </form>
            <OrderSummary checkout busy={busy} />
          </div>
        </>
      )}
    </div>
  );
}
export function TrackingPage({ defaultCode }: { defaultCode: string }) {
  const [code, setCode] = useState(defaultCode);
  const [phone, setPhone] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [result, setResult] = useState<{
    code: string;
    total: number;
    status: string;
    createdAt: string;
  } | null>(null);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setResult(null);
    setError('');
    const tel = normalizePhone(phone);
    if (!code.trim() || !phonePattern.test(tel)) {
      setError('کد پیگیری و شماره موبایل ۱۱ رقمی را وارد کنید.');
      return;
    }
    try {
      setBusy(true);
      const res = await fetch(
        '/api/orders?' + new URLSearchParams({ phone: tel, code: latin(code.trim()) }),
        { cache: 'no-store' },
      );
      const data = await res.json();
      if (!res.ok) {
        setError(data.error);
        return;
      }
      setResult(data.order);
    } catch {
      setError('اتصال برقرار نشد. دوباره تلاش کنید.');
    } finally {
      setBusy(false);
    }
  }
  return (
    <div className="wrap inner-page">
      <Crumbs items={['پیگیری سفارش']} />
      <div className="tracking-area">
        <div className="tracking-title">
          <div className="empty-symbol">
            <PackageCheck />
          </div>
          <h1>پیگیری سفارش</h1>
          <p>کد پیگیری و شماره موبایل زمان ثبت درخواست را وارد کنید.</p>
        </div>
        <form className="form-panel" noValidate onSubmit={submit}>
          <label>
            کد پیگیری
            <input
              required
              placeholder="کد دریافتی پس از ثبت درخواست"
              value={code}
              dir="ltr"
              maxLength={32}
              onChange={(e) => {
                setResult(null);
                setCode(e.target.value);
              }}
            />
          </label>
          <label>
            شماره موبایل
            <input
              required
              placeholder="۰۹۱۲۱۲۳۴۵۶۷"
              type="tel"
              value={phone}
              inputMode="tel"
              dir="ltr"
              maxLength={15}
              onChange={(e) => {
                setResult(null);
                setPhone(e.target.value);
              }}
            />
          </label>
          {error && (
            <p className="form-error" role="alert">
              {error}
            </p>
          )}
          <button className="button yellow" disabled={busy}>
            {busy ? 'در حال جستجو…' : 'پیگیری درخواست'} <ArrowLeft size={18} />
          </button>
        </form>
        {result && (
          <div className="tracking-result" role="status">
            <strong>
              <BadgeCheck size={20} />
              {result.status}
            </strong>
            <p>
              کد درخواست: <bdi>{result.code}</bdi> •{' '}
              {new Date(result.createdAt).toLocaleDateString('fa-IR')}
            </p>
            <p>مبلغ تقریبی: {formatPrice(result.total)} تومان</p>
          </div>
        )}
        <p>برای پیگیری سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.</p>
        <SupportLink />
      </div>
    </div>
  );
}
