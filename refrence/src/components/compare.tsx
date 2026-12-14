'use client';
import Link from 'next/link';
import { useState, type CSSProperties } from 'react';
import {
  ArrowRightLeft,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronsLeftRight,
  Check,
  Plus,
  Search,
  Trash2,
  X,
} from 'lucide-react';
import {
  canOrder,
  fa,
  normalizeSearch,
  priceLabel,
  productCaption,
  productGroups,
  productLink,
  shortName,
  type Product,
} from '@/lib/catalog';
import { Crumbs, LookupItem, LookupState, Modal, PageHead, useLookup } from './ui';
import { ProductImage, ProductRail } from './product-card';
import { useStore } from './store-context';

function ComparePicker({ close }: { close: () => void }) {
  const { compare, toggleCompare } = useStore();
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [category, setCategory] = useState('');
  const result = useLookup(q, true, category, 20, page);
  return (
    <Modal title="انتخاب محصول برای مقایسه" className="picker" onClose={close}>
      <div className="picker-form">
        <label className="input-search">
          <Search size={20} />
          <input
            data-initial-focus
            placeholder="نام مدل یا برند را بنویسید"
            aria-label="جستجوی محصول برای مقایسه"
            type="search"
            value={q}
            onChange={(e) => {
              setQ(e.target.value);
              setPage(1);
            }}
          />
        </label>
        <select
          aria-label="دسته محصول"
          value={category}
          onChange={(e) => {
            setCategory(e.target.value);
            setPage(1);
          }}
        >
          <option value="">همه دسته‌ها</option>
          <option value="mobile-phone">گوشی موبایل</option>
          <option value="janebi">لوازم جانبی</option>
          <option value="watch">ساعت</option>
          <option value="apple-macbook">مک‌بوک</option>
          <option value="stock">کارکرده</option>
        </select>
      </div>
      <div key={`${page}-${category}-${q}`} className="picker-items">
        <LookupState result={result} />
        {!result.loading &&
          result.products
            .filter((p) => p.id !== 25522)
            .map((p) => {
              const selected = compare.some((x) => x.id === p.id);
              return (
                <button
                  className="lookup-item"
                  key={p.id}
                  onClick={() => {
                    toggleCompare(p);
                    close();
                  }}
                  disabled={selected}
                >
                  <LookupItem product={p} />
                  {selected ? <Check size={20} /> : <Plus size={20} />}
                </button>
              );
            })}
      </div>
      <div className="picker-end">
        <span>{fa(compare.length)} از ۴ محصول</span>
        {result.total > 20 && (
          <div>
            <button
              aria-label="صفحه قبلی محصولات"
              disabled={page === 1 || result.loading}
              className="icon-button"
              onClick={() => setPage(page - 1)}
            >
              <ChevronRight size={18} />
            </button>{' '}
            {fa(page)} از {fa(Math.ceil(result.total / 20))}{' '}
            <button
              aria-label="صفحه بعدی محصولات"
              disabled={page * 20 >= result.total || result.loading}
              className="icon-button"
              onClick={() => setPage(page + 1)}
            >
              <ChevronLeft size={18} />
            </button>
          </div>
        )}
      </div>
    </Modal>
  );
}
function ComparisonBoard({ products }: { products: Product[] }) {
  const { toggleCompare } = useStore();
  const [differences, setDiff] = useState(false);
  const [search, setSearch] = useState('');
  const groups = productGroups(products);
  const labels = [{ name: 'اطلاعات کلی', keys: ['برند', 'قیمت ثبت‌شده', 'مدل و ظرفیت'] }, ...groups];
  function value(p: Product, key: string) {
    if (key === 'برند') return p.brand;
    if (key === 'قیمت ثبت‌شده') return priceLabel(p);
    if (key === 'مدل و ظرفیت') return productCaption(p);
    return fa(p.specs[key] || '—');
  }
  function differs(key: string) {
    return new Set(products.map((p) => normalizeSearch(value(p, key)))).size > 1;
  }
  const filtered = labels
    .map((g) => ({
      ...g,
      keys: g.keys.filter(
        (key) =>
          (!differences || products.length < 2 || differs(key)) &&
          normalizeSearch(`${g.name} ${key}`).includes(normalizeSearch(search)),
      ),
    }))
    .filter((g) => g.keys.length);
  const minPrice = Math.min(...products.filter(canOrder).map((p) => p.price));
  const onlyDiff = differences && products.length > 1;
  return (
    <>
      <div className="comparison-controls">
        <label className="toggle-line">
          <span>فقط تفاوت‌ها</span>
          <input
            type="checkbox"
            role="switch"
            checked={onlyDiff}
            onChange={(e) => setDiff(e.target.checked)}
            disabled={products.length < 2}
          />
        </label>
        <label className="input-search">
          <Search size={18} />
          <input
            placeholder="جستجو در مشخصات"
            aria-label="جستجو در مشخصات"
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </label>
      </div>
      {products.length > 2 && (
        <p className="swipe-help">
          <ChevronsLeftRight size={18} />
          برای مشاهده سایر محصولات، جدول را به طرفین بکشید.
        </p>
      )}
      <div className="comparison-board" tabIndex={0} aria-label="جدول مقایسه محصولات">
        <div
          className={`compare-table cols-${products.length}`}
          style={{ '--cols': products.length } as CSSProperties}
        >
          <div className="compare-intro comp-line">
            <div className="comparison-key">
              <ArrowRightLeft />
              <strong>مقایسه {fa(products.length)} محصول</strong>
              <small>{fa(filtered.reduce((n, g) => n + g.keys.length, 0))} ویژگی</small>
            </div>
            {products.map((p) => (
              <div className="compare-product" key={p.id}>
                <button
                  aria-label={`حذف ${shortName(p)} از مقایسه`}
                  className="icon-button"
                  onClick={() => toggleCompare(p)}
                >
                  <X size={17} />
                </button>
                <Link href={productLink(p)}>
                  <ProductImage product={p} />
                  <strong>{shortName(p)}</strong>
                  <small>{priceLabel(p)}</small>
                </Link>
              </div>
            ))}
          </div>
          {filtered.map((g) => (
            <details key={g.name} open className="compare-group">
              <summary>
                <span>
                  {g.name}
                  <ChevronDown size={18} />
                </span>
              </summary>
              {g.keys.map((k) => (
                <div className={`compare-spec comp-line ${onlyDiff ? 'show-diff' : ''}`} key={k}>
                  <div className="comparison-key">
                    <span>{k}</span>
                  </div>
                  {products.map((p) => (
                    <div className="compare-value" key={p.id}>
                      <bdi>{value(p, k)}</bdi>
                      {k === 'قیمت ثبت‌شده' &&
                        p.price === minPrice &&
                        products.some((x) => canOrder(x) && x.price > p.price) && (
                          <small>کمترین قیمت</small>
                        )}
                    </div>
                  ))}
                </div>
              ))}
            </details>
          ))}
        </div>
        {!filtered.length && (
          <p className="lookup-state">
            ویژگی مطابق این فیلتر پیدا نشد.
            <button
              className="text-action"
              onClick={() => {
                setDiff(false);
                setSearch('');
              }}
            >
              حذف فیلترها
            </button>
          </p>
        )}
      </div>
      <p className="catalog-note">
        خط تیره نشان می‌دهد که اطلاعات این ویژگی ثبت نشده است. قیمت‌ها آرشیوی‌اند و نیاز به استعلام دارند.
      </p>
    </>
  );
}
export function ComparePage({ items }: { items: Product[] }) {
  const { compare, clearCompare } = useStore();
  const [picker, open] = useState(false);
  return (
    <div className="wrap inner-page comparison-page">
      <Crumbs items={['مقایسه محصولات']} />
      <PageHead
        title="مقایسه پیشرفته محصولات"
        description="حداکثر ۴ محصول را انتخاب کنید و مشخصات آن‌ها را کنار هم ببینید."
      >
        {!!compare.length && (
          <div className="comp-buttons">
            <button className="text-action" onClick={clearCompare}>
              <Trash2 size={17} /> پاک کردن همه
            </button>
            {compare.length < 4 && (
              <button className="button yellow" onClick={() => open(true)}>
                <Plus size={19} />
                افزودن محصول
              </button>
            )}
          </div>
        )}
      </PageHead>
      {compare.length ? (
        <ComparisonBoard products={compare} />
      ) : (
        <section className="compare-start">
          <button onClick={() => open(true)}>
            <span>
              <Plus size={24} />
            </span>
            <strong>انتخاب محصول اول</strong>
            <small>جستجو و افزودن</small>
          </button>
          <div>
            <ArrowRightLeft size={24} />
          </div>
          <button onClick={() => open(true)}>
            <span>
              <Plus size={24} />
            </span>
            <strong>انتخاب محصول دوم</strong>
            <small>جستجو و افزودن</small>
          </button>
        </section>
      )}
      {compare.length < 2 && (
        <ProductRail
          title="پیشنهادهای مقایسه"
          items={items.filter((p) => !compare.some((x) => x.id === p.id))}
        />
      )}
      {picker && <ComparePicker close={() => open(false)} />}
    </div>
  );
}
