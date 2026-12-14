'use client';
import { useState } from 'react';
import Link from 'next/link';
import {
  ArrowLeft,
  BadgeCheck,
  ChevronDown,
  ChevronLeft,
  Expand,
  ExternalLink,
  Info,
  Layers,
  Phone,
  ShieldCheck,
  Truck,
} from 'lucide-react';
import {
  canOrder,
  categoryFor,
  categoryLink,
  detailsSummary,
  fa,
  productCaption,
  productColors,
  productGroups,
  productLink,
  shortName,
  support,
  supportLabel,
  type Product,
} from '@/lib/catalog';
import { Crumbs, Modal } from './ui';
import { BuyButton, CompareButton, FavoriteButton, Money, ProductImage, ProductRail } from './product-card';

export function ProductPage({ product: p, related }: { product: Product; related: Product[] }) {
  const [zoom, showZoom] = useState(false);
  const [tab, showTab] = useState('specs');
  const groups = productGroups([p]);
  const colors = productColors(p);
  const details = detailsSummary(p);
  const title = shortName(p);
  const category = categoryFor(p.category);
  const crumbs: (string | [string, string])[] = [['فروشگاه', '/shop']];
  if (category) crumbs.push([category.name, categoryLink(category.slug)]);
  crumbs.push(title);
  return (
    <div className="wrap inner-page product-page">
      <Crumbs items={crumbs} />
      <div className="detail-layout">
        <div className="detail-visual">
          <div className="detail-controls">
            <FavoriteButton product={p} />
            <CompareButton product={p} />
          </div>
          <button
            className="detail-zoom"
            aria-label="بزرگ‌نمایی تصویر محصول"
            onClick={() => showZoom(true)}
          >
            <ProductImage product={p} eager />
            <span>
              <Expand size={18} />
            </span>
          </button>
          {!p.imageIsOriginal && <small>تصویر نمایشی است</small>}
        </div>
        {zoom && (
          <Modal title={title} className="image-viewer" onClose={() => showZoom(false)}>
            <ProductImage product={p} eager />
          </Modal>
        )}
        <div className="detail-main">
          <div className="detail-brand">
            <Link href={`/shop?brand=${encodeURIComponent(p.brand)}`}>{p.brand}</Link>
            <i />
            کد کالا: {fa(p.id)}
          </div>
          <h1>{title}</h1>
          <p className="detail-caption">{productCaption(p)}</p>
          {!!colors.length && (
            <div className="color-options">
              <b>رنگ‌بندی</b>
              {colors.map(([color, name]) => (
                <span key={color}>
                  <i style={{ backgroundColor: color }} />
                  {name}
                </span>
              ))}
            </div>
          )}
          {details.length > 0 && (
            <>
              <h2>ویژگی‌های اصلی</h2>
              <dl className="summary-features">
                {details.map(([label, value]) => (
                  <div key={label}>
                    <dt>{label}</dt>
                    <dd dir="auto">{fa(value)}</dd>
                  </div>
                ))}
              </dl>
            </>
          )}
          <a className="text-action" href="#specs" onClick={() => showTab('specs')}>
            مشاهده مشخصات کامل
            <ChevronLeft size={16} />
          </a>
        </div>
        <aside className="buy-box">
          <h2>
            <BadgeCheck size={22} />
            فروشگاه جم استور
          </h2>
          <div className="seller-line">
            <ShieldCheck size={19} />
            ضمانت اصالت کالا
          </div>
          <div className="seller-line">
            <Truck size={19} />
            ارسال به سراسر ایران
          </div>
          <a className="seller-line" href={`tel:${support}`}>
            <Phone size={18} />
            مشاوره خرید <b dir="ltr">{supportLabel}</b>
          </a>
          <div className="detail-price">
            {canOrder(p) ? (
              <>
                <span>قیمت ثبت‌شده</span>
                <Money amount={p.price} />
              </>
            ) : (
              <strong>{p.inStock ? 'نیاز به استعلام قیمت' : 'ناموجود'}</strong>
            )}
          </div>
          <p>
            <Info size={16} />
            {canOrder(p)
              ? 'قیمت آرشیوی است. قیمت و موجودی نهایی پس از استعلام مشخص می‌شود.'
              : 'برای اطلاع از قیمت و موجودی روز با ما تماس بگیرید.'}
          </p>
          <BuyButton product={p} wide />
          <CompareButton product={p} withText />
        </aside>
      </div>
      <section className="specs-panel" id="specs">
        <div className="segmented-tabs">
          <button onClick={() => showTab('specs')} aria-pressed={tab === 'specs'}>
            مشخصات فنی
          </button>
          <button onClick={() => showTab('about')} aria-pressed={tab === 'about'}>
            درباره محصول
          </button>
          <Link href="/compare">
            صفحه مقایسه <ArrowLeft size={16} />
          </Link>
        </div>
        {tab === 'specs' ? (
          <>
            <h2>مشخصات {title}</h2>
            {groups.length === 0 && <p>هنوز مشخصاتی برای این محصول ثبت نشده است.</p>}
            {groups.map((group) => (
              <details open key={group.name} className="specs-group">
                <summary>
                  <Layers size={18} />
                  {group.name}
                  <ChevronDown size={18} />
                </summary>
                <dl>
                  {group.keys.map((key) => (
                    <div className="spec-row" key={key}>
                      <dt>{key}</dt>
                      <dd>
                        <bdi>{fa(p.specs[key])}</bdi>
                      </dd>
                    </div>
                  ))}
                </dl>
              </details>
            ))}
          </>
        ) : (
          <div className="about-product">
            <h2>درباره {title}</h2>
            <p>{fa(p.name)}</p>
            {p.specs['گارانتی'] && (
              <p>
                <strong>گارانتی: </strong>
                {fa(p.specs['گارانتی'])}
              </p>
            )}
            {p.specs['اقلام همراه'] && (
              <p>
                <strong>همراه محصول: </strong>
                {fa(p.specs['اقلام همراه'])}
              </p>
            )}
            <a
              href={`https://jaamstore.ir${productLink(p)}/`}
              className="text-action"
              target="_blank"
              rel="noreferrer"
            >
              مشاهده در فروشگاه اصلی <ExternalLink size={16} />
            </a>
          </div>
        )}
      </section>
      <ProductRail
        title="محصولات مشابه"
        items={related}
        href={categoryLink(p.category === 'other' ? '' : p.category)}
      />
    </div>
  );
}
