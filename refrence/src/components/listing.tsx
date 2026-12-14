'use client';
import { useState, useTransition, type FormEvent } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import {
  ArrowLeft,
  ArrowUpDown,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Grid2X2,
  Info,
  List,
  RefreshCcw,
  Search,
  SearchX,
  SlidersHorizontal,
  X,
} from 'lucide-react';
import {
  type Collection,
  type Product,
  categories,
  categoryFor,
  categoryLink,
  fa,
  formatPrice,
  latin,
  productCaption,
  productLink,
  shortName,
  subCategories,
  support,
} from '@/lib/catalog';
import { Crumbs, Empty, Modal, PageHead } from './ui';
import { ProductImage, ProductCard, CompareButton, Money } from './product-card';

const sorts = [
  ['default', 'پیشنهادی'],
  ['new', 'جدیدترین'],
  ['cheap', 'ارزان‌ترین'],
  ['expensive', 'گران‌ترین'],
];
const initialFilters = (query: string) => {
  const p = new URLSearchParams(query);
  return {
    brand: p.get('brand') || '',
    available: p.get('available') || '',
    ram: p.get('ram') || '',
    storage: p.get('storage') || '',
    min: p.get('min') || '',
    max: p.get('max') || '',
  };
};
type Filters = ReturnType<typeof initialFilters>;
function FilterForm({
  query,
  data,
  apply,
  mobile = false,
}: {
  query: string;
  data: Collection;
  apply: (v: Filters) => void;
  mobile?: boolean;
}) {
  const [state, set] = useState(() => initialFilters(query));
  const [error, setError] = useState('');
  function update(key: keyof Filters, value: string, immediate = true) {
    const next = { ...state, [key]: value };
    set(next);
    setError('');
    if (!mobile && immediate)
      apply({ ...next, min: initialFilters(query).min, max: initialFilters(query).max });
  }
  function confirm(e: FormEvent) {
    e.preventDefault();
    if (state.max && Number(state.min) > Number(state.max)) {
      setError('حداکثر قیمت باید از حداقل بیشتر باشد.');
      return;
    }
    apply(state);
  }
  const amountInput = (id: 'min' | 'max') => (
    <label>
      <span>{id === 'min' ? 'از' : 'تا'}</span>
      <input
        inputMode="numeric"
        aria-label={id === 'min' ? 'حداقل قیمت به تومان' : 'حداکثر قیمت به تومان'}
        value={state[id] ? formatPrice(Number(state[id])) : ''}
        placeholder={id === 'min' ? '۰' : 'بدون محدودیت'}
        onChange={(e) => update(id, latin(e.target.value).replace(/\D/g, '').slice(0, 10), false)}
      />
      <span>تومان</span>
    </label>
  );
  return (
    <form className="filter-form" onSubmit={confirm}>
      <div className="filter-top">
        <strong>
          <SlidersHorizontal size={18} />
          فیلترها
        </strong>
        <button
          type="button"
          onClick={() => {
            set(initialFilters(''));
            setError('');
            if (!mobile) apply(initialFilters(''));
          }}
        >
          حذف فیلترها
        </button>
      </div>
      <label className="toggle-line">
        <span>فقط محصولات موجود</span>
        <input
          type="checkbox"
          role="switch"
          checked={state.available === '1'}
          onChange={(e) => update('available', e.target.checked ? '1' : '')}
        />
      </label>
      {data.brands.length > 1 && (
        <details open className="filter-group">
          <summary>
            برند <ChevronDown size={18} />
          </summary>
          <div className="filter-options">
            {data.brands.map((b) => (
              <label key={b}>
                <input
                  type="checkbox"
                  checked={state.brand === b}
                  onChange={() => update('brand', state.brand === b ? '' : b)}
                />
                {b}
              </label>
            ))}
          </div>
        </details>
      )}
      <details open className="filter-group">
        <summary>
          محدوده قیمت <ChevronDown size={18} />
        </summary>
        <div className="amount-inputs">
          {amountInput('min')}
          {amountInput('max')}
          {error && (
            <p className="form-error" role="alert">
              {error}
            </p>
          )}
          {!mobile && (
            <button type="submit" className="button outline">
              اعمال محدوده قیمت
            </button>
          )}
        </div>
      </details>
      {(['storage', 'ram'] as const)
        .filter((field) => data[field].length > 0)
        .map((field) => (
          <details key={field} className="filter-group" open={!!state[field]}>
            <summary>
              {field === 'ram' ? 'حافظه رم' : 'حافظه داخلی'}
              <ChevronDown size={18} />
            </summary>
            <div className="filter-options">
              {data[field].map((v) => (
                <label key={v}>
                  <input
                    type="checkbox"
                    checked={v === state[field]}
                    onChange={() => update(field, v === state[field] ? '' : v)}
                  />
                  {field === 'storage' && v === '1' ? '۱ ترابایت' : `${fa(v)} گیگابایت`}
                </label>
              ))}
            </div>
          </details>
        ))}
      {mobile && (
        <div className="mobile-filter-foot">
          <button type="submit" className="button yellow">
            اعمال فیلترها <ArrowLeft size={18} />
          </button>
        </div>
      )}
    </form>
  );
}
function Pager({ data, href }: { data: Collection; href: (p: number) => string }) {
  if (data.pages < 2) return null;
  return (
    <nav className="pages-links" aria-label="صفحه‌بندی">
      {data.page > 1 && (
        <Link aria-label="صفحه قبل" href={href(data.page - 1)}>
          <ChevronRight size={20} />
        </Link>
      )}
      {Array.from({ length: data.pages }, (_, i) => i + 1).map((num) =>
        num === 1 || num === data.pages || Math.abs(num - data.page) <= 1 ? (
          <Link key={num} href={href(num)} aria-current={data.page === num ? 'page' : undefined}>
            {fa(num)}
          </Link>
        ) : Math.abs(num - data.page) === 2 ? (
          <span key={num}>…</span>
        ) : null,
      )}
      {data.page < data.pages && (
        <Link aria-label="صفحه بعد" href={href(data.page + 1)}>
          <ChevronLeft size={20} />
        </Link>
      )}
    </nav>
  );
}
function PriceTable({ products }: { products: Product[] }) {
  return (
    <div className="daily-list">
      <div className="daily-line daily-key">
        <b>مدل گوشی</b>
        <b>حافظه و رم</b>
        <b>قیمت ثبت‌شده</b>
        <b>مقایسه</b>
      </div>
      {products.map((p) => (
        <div key={p.id} className="daily-line">
          <Link href={productLink(p)} prefetch={false}>
            <ProductImage product={p} />
            <strong>{shortName(p)}</strong>
          </Link>
          <span>{productCaption(p)}</span>
          <Money amount={p.price} />
          <CompareButton product={p} />
        </div>
      ))}
    </div>
  );
}
export function Listing({
  data,
  category = '',
  query,
  daily = false,
}: {
  data: Collection;
  category?: string;
  query: string;
  daily?: boolean;
}) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [open, toggle] = useState(false);
  const params = new URLSearchParams(query);
  const q = params.get('q') || '';
  const sort = params.get('sort') || 'default';
  const list = params.get('view') === 'list';
  const current = categoryFor(category);
  const parent = categoryFor(current?.parent || '');
  const path = daily ? '/daily-price' : categoryLink(category);
  const state = initialFilters(query);
  const title = daily ? 'لیست قیمت موبایل' : q ? `نتایج جستجو برای «${q}»` : current?.name || 'همه محصولات';
  function href(changes: Record<string, string>) {
    const next = new URLSearchParams(query);
    next.delete('page');
    for (const [key, value] of Object.entries(changes)) {
      if (value) next.set(key, value);
      else next.delete(key);
    }
    return `${path}${next.size ? '?' + next : ''}`;
  }
  function navigate(changes: Record<string, string>) {
    toggle(false);
    start(() => router.push(href(changes), { scroll: false }));
  }
  const selected = Object.entries(state)
    .filter(([, value]) => !!value)
    .map(([key, value]) => ({
      key,
      label: (
        {
          brand: value,
          available: 'موجود',
          ram: `رم ${fa(value)} گیگابایت`,
          storage: value === '1' ? '۱ ترابایت' : `حافظه ${fa(value)} گیگابایت`,
          min: `از ${formatPrice(+value)} تومان`,
          max: `تا ${formatPrice(+value)} تومان`,
        } as Record<string, string>
      )[key],
    }));
  const groups = subCategories(category);
  const mobiles = categories.filter((c) => c.parent === 'mobile-phone');
  const crumbs: (string | [string, string])[] = daily
    ? ['لیست قیمت']
    : category || q
      ? [['فروشگاه', '/shop']]
      : ['فروشگاه'];
  if (!daily) {
    if (parent) crumbs.push([parent.name, categoryLink(parent.slug)]);
    if (current) crumbs.push(current.name);
    if (q) crumbs.push('جستجو');
  }
  return (
    <div className={`wrap inner-page catalog-page ${daily ? 'daily-page' : ''}`}>
      <Crumbs items={crumbs} />
      <PageHead title={title}>
        {daily ? (
          <a className="button outline" href={`tel:${support}`}>
            استعلام تلفنی <ArrowLeft size={17} />
          </a>
        ) : (
          <span className="count">{formatPrice(data.total)} محصول</span>
        )}
      </PageHead>
      {daily ? (
        <div className="daily-banner">
          <div>
            <Info size={20} />
            <p>
              این فهرست بر اساس قیمت‌های ثبت‌شده در آرشیو جم استور است. برای اطلاع از قیمت روز و موجودی تماس
              بگیرید.
            </p>
          </div>
          <a href="https://jaamstore.ir/daily-price/" target="_blank" rel="noreferrer">
            قیمت روز در سایت اصلی
            <ArrowLeft size={18} />
          </a>
        </div>
      ) : (
        <nav className="category-strip" aria-label="زیرگروه‌ها">
          {groups.map((c) => (
            <Link href={categoryLink(c.slug)} key={c.slug}>
              {c.parent === 'mobile-phone' ? c.name.replace('گوشی ', '') : c.name}
            </Link>
          ))}
          {!groups.length &&
            parent?.slug === 'mobile-phone' &&
            mobiles.slice(0, 6).map((c) => (
              <Link
                key={c.slug}
                aria-current={category === c.slug ? 'page' : undefined}
                href={categoryLink(c.slug)}
              >
                {c.name}
              </Link>
            ))}
          {!groups.length &&
            parent &&
            parent.slug !== 'mobile-phone' &&
            subCategories(parent.slug).map((c) => (
              <Link
                key={c.slug}
                aria-current={category === c.slug ? 'page' : undefined}
                href={categoryLink(c.slug)}
              >
                {c.name}
              </Link>
            ))}
          {current?.slug === 'apple-macbook' && (
            <>
              <Link href={href({ q: 'مک‌بوک ایر' })}>مک‌بوک ایر</Link>
              <Link href={href({ q: 'مک‌بوک پرو' })}>مک‌بوک پرو</Link>
            </>
          )}
          {!category && (
            <Link href="/categories">
              همه دسته‌بندی‌ها <ChevronLeft size={15} />
            </Link>
          )}
        </nav>
      )}
      <div className={`listing-layout ${daily ? 'daily' : ''}`}>
        {!daily && (
          <aside className="filter-side">
            <FilterForm key={query} query={query} data={data} apply={navigate} />
          </aside>
        )}
        {open && (
          <Modal className="filter-sheet" title="فیلتر محصولات" onClose={() => toggle(false)}>
            <FilterForm key={query} query={query} data={data} mobile apply={navigate} />
          </Modal>
        )}
        <div className="listing-main" aria-busy={pending}>
          <div className="results-toolbar">
            {daily ? (
              <>
                <form
                  className="input-search"
                  onSubmit={(e) => {
                    e.preventDefault();
                    navigate({ q: String(new FormData(e.currentTarget).get('q') || '').trim() });
                  }}
                  key={q}
                >
                  <button aria-label="جستجو در قیمت‌ها">
                    <Search size={19} />
                  </button>
                  <input
                    type="search"
                    name="q"
                    aria-label="نام مدل"
                    placeholder="جستجوی مدل گوشی"
                    defaultValue={q}
                  />
                </form>
                <select
                  className="daily-brand"
                  aria-label="انتخاب برند"
                  value={state.brand}
                  onChange={(e) => navigate({ brand: e.target.value })}
                >
                  <option value="">همه برندها</option>
                  {Array.from(new Set([...data.brands, state.brand]))
                    .filter(Boolean)
                    .map((b) => (
                      <option key={b}>{b}</option>
                    ))}
                </select>
              </>
            ) : (
              <button className="filter-toggle" onClick={() => toggle(true)}>
                <SlidersHorizontal size={18} />
                فیلترها {selected.length ? fa(selected.length) : ''}
              </button>
            )}
            <div className="sort-choices">
              <span>
                <ArrowUpDown size={18} />
                مرتب‌سازی:
              </span>
              {sorts.map(([k, label]) => (
                <button key={k} aria-pressed={sort === k} onClick={() => navigate({ sort: k })}>
                  {label}
                </button>
              ))}
            </div>
            <label className="mobile-sort">
              <ArrowUpDown size={16} />
              <select
                aria-label="مرتب‌سازی"
                value={sort}
                onChange={(e) => navigate({ sort: e.target.value })}
              >
                {sorts.map(([k, label]) => (
                  <option value={k} key={k}>
                    {label}
                  </option>
                ))}
              </select>
            </label>
            {!daily && (
              <div className="view-modes">
                <button
                  className="icon-button"
                  aria-label="نمای شبکه‌ای"
                  aria-pressed={!list}
                  onClick={() => navigate({ view: '' })}
                >
                  <Grid2X2 size={19} />
                </button>
                <button
                  className="icon-button"
                  aria-label="نمای فهرستی"
                  aria-pressed={list}
                  onClick={() => navigate({ view: 'list' })}
                >
                  <List size={21} />
                </button>
              </div>
            )}
          </div>
          {(selected.length > 0 || q) && (
            <div className="applied-filters">
              {q && (
                <button onClick={() => navigate({ q: '' })}>
                  جستجو: {q} <X size={15} />
                </button>
              )}
              {selected.map(({ key, label }) => (
                <button key={key} onClick={() => navigate({ [key]: '' })}>
                  {label}
                  <X size={15} />
                </button>
              ))}
              <Link href={path}>
                <RefreshCcw size={14} />
                حذف همه
              </Link>
            </div>
          )}
          {data.products.length ? (
            <>
              {daily ? (
                <PriceTable products={data.products} />
              ) : (
                <div className={`product-grid shop-product-grid ${list ? 'as-list' : ''}`}>
                  {data.products.map((p) => (
                    <ProductCard key={p.id} product={p} />
                  ))}
                </div>
              )}
              <Pager data={data} href={(n) => href({ page: String(n) })} />
              {!daily && (
                <p className="catalog-note">
                  قیمت‌ها آرشیوی‌اند و پیش از سفارش نیاز به تأیید دارند. برخی تصاویر، نمایشی‌اند.
                </p>
              )}
            </>
          ) : (
            <Empty
              icon={<SearchX />}
              title={selected.length || q ? 'نتیجه‌ای پیدا نشد' : 'در این دسته هنوز محصولی نیست'}
              text={
                selected.length || q
                  ? 'عبارت جستجو را کوتاه‌تر کنید یا یکی از فیلترها را بردارید.'
                  : 'می‌توانید محصولات گروه‌های دیگر را بررسی کنید.'
              }
              action={selected.length || q ? 'پاک کردن جستجو و فیلترها' : 'همه دسته‌بندی‌ها'}
              href={selected.length || q ? path : '/categories'}
            />
          )}
        </div>
      </div>
    </div>
  );
}
