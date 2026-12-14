'use client';
import Link from 'next/link';
import { useRef, type ReactNode } from 'react';
import {
  ArrowLeft,
  ArrowRightLeft,
  Check,
  ChevronRight,
  ChevronLeft,
  Heart,
  Phone,
  ShoppingCart,
} from 'lucide-react';
import {
  canOrder,
  fa,
  formatPrice,
  productCaption,
  productColors,
  productLink,
  shortName,
  support,
  type Product,
} from '@/lib/catalog';
import { useStore } from './store-context';
import { SectionTitle } from './ui';

export function ProductImage({
  product: p,
  className = '',
  eager = false,
}: {
  product: Product;
  className?: string;
  eager?: boolean;
}) {
  return (
    <img
      className={className}
      width={300}
      height={300}
      src={p.image}
      alt={shortName(p)}
      loading={eager ? 'eager' : 'lazy'}
      onError={(e) => {
        const f = p.fallbackImage;
        if (f && !e.currentTarget.src.endsWith(f)) e.currentTarget.src = f;
      }}
    />
  );
}
export function Money({ amount }: { amount: number }) {
  return (
    <span className="money">
      <b>{formatPrice(amount)}</b> <small>تومان</small>
    </span>
  );
}
export function FavoriteButton({ product: p }: { product: Product }) {
  const { favorites, toggleFavorite } = useStore();
  const selected = favorites.some((x) => x.id === p.id);
  const label = selected ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها';
  return (
    <button
      className="icon-button favorite-action"
      aria-label={label}
      title={label}
      aria-pressed={selected}
      onClick={() => toggleFavorite(p)}
    >
      <Heart size={20} fill={selected ? 'currentColor' : 'none'} />
    </button>
  );
}
export function CompareButton({ product: p, withText = false }: { product: Product; withText?: boolean }) {
  const { compare, toggleCompare } = useStore();
  const selected = compare.some((x) => x.id === p.id);
  const label = selected ? 'حذف از مقایسه' : 'افزودن به مقایسه';
  return (
    <button
      className={`${withText ? 'button outline' : 'icon-button'} compare-action`}
      aria-label={label}
      title={label}
      aria-pressed={selected}
      onClick={() => toggleCompare(p)}
    >
      <ArrowRightLeft size={19} />
      {withText && label}
    </button>
  );
}
export function BuyButton({ product: p, wide = false }: { product: Product; wide?: boolean }) {
  const { addCart, cart } = useStore();
  const added = cart.find((i) => i.product.id === p.id);
  if (!canOrder(p))
    return wide ? (
      <a className="button yellow" href={`tel:${support}`}>
        <Phone size={19} /> استعلام از فروشگاه
      </a>
    ) : (
      <Link
        className="icon-button go-detail"
        title="مشاهده مشخصات"
        aria-label="مشاهده مشخصات"
        href={productLink(p)}
      >
        <ArrowLeft size={18} />
      </Link>
    );
  if (added)
    return (
      <Link
        className={wide ? 'button yellow' : 'icon-button added'}
        title="مشاهده سبد خرید"
        aria-label="مشاهده سبد خرید"
        href="/cart"
      >
        <Check size={19} />
        {wide && `مشاهده سبد خرید (${fa(added.quantity)})`}
      </Link>
    );
  return (
    <button
      className={wide ? 'button yellow' : 'icon-button add-button'}
      aria-label="افزودن به سبد خرید"
      title="افزودن به سبد خرید"
      onClick={() => addCart(p)}
    >
      <ShoppingCart size={19} />
      {wide && 'افزودن به سبد خرید'}
    </button>
  );
}
export function ProductCard({ product: p }: { product: Product }) {
  const colors = productColors(p);
  const link = productLink(p);
  return (
    <article className="product-card">
      <div className="card-visual">
        <Link className="product-image" href={link} prefetch={false}>
          <ProductImage product={p} />
        </Link>
        <div className="card-actions">
          <FavoriteButton product={p} />
          <CompareButton product={p} />
        </div>
        {colors.length > 0 && (
          <div className="swatches">
            {colors.slice(0, 4).map(([color, name]) => (
              <span key={color} style={{ backgroundColor: color }} title={name} />
            ))}
            {colors.length > 4 && <small dir="ltr">+{fa(colors.length - 4)}</small>}
          </div>
        )}
      </div>
      <Link href={link} className="card-data" title={fa(p.name)} prefetch={false}>
        <h3>{shortName(p)}</h3>
        <p>{productCaption(p)}</p>
      </Link>
      <div className="product-bottom">
        <BuyButton product={p} />
        {canOrder(p) ? (
          <Money amount={p.price} />
        ) : (
          <span className="inquiry">{p.inStock ? 'استعلام قیمت' : 'ناموجود'}</span>
        )}
      </div>
    </article>
  );
}
export function ProductRail({
  items,
  title,
  href = '/shop',
  icon,
}: {
  items: Product[];
  title: string;
  href?: string;
  icon?: ReactNode;
}) {
  const rail = useRef<HTMLDivElement>(null);
  function advance(direction: number) {
    const el = rail.current;
    if (!el || !el.children.length) return;
    const max = el.scrollWidth - el.clientWidth;
    const step =
      (el.children[0].getBoundingClientRect().width + parseFloat(getComputedStyle(el).columnGap)) * 2;
    const now = Math.abs(el.scrollLeft);
    el.scrollTo({
      left:
        direction === 1 && now >= max - 2
          ? 0
          : direction === -1 && now <= 2
            ? -max
            : -now - direction * step,
      behavior: 'smooth',
    });
  }
  if (!items.length) return null;
  return (
    <section className="rail-section">
      <SectionTitle title={title} icon={icon} href={href}>
        {items.length > 5 && (
          <div className="rail-arrows">
            <button aria-label="محصولات قبلی" onClick={() => advance(-1)}>
              <ChevronRight size={18} />
            </button>
            <button aria-label="محصولات بعدی" onClick={() => advance(1)}>
              <ChevronLeft size={18} />
            </button>
          </div>
        )}
      </SectionTitle>
      <div className="product-rail" ref={rail}>
        {items.map((p) => (
          <ProductCard product={p} key={p.id} />
        ))}
      </div>
    </section>
  );
}
