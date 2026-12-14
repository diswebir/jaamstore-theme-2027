'use client';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import Link from 'next/link';
import { ArrowLeft, ChevronLeft, X, Search, LoaderCircle, RefreshCcw } from 'lucide-react';
import { fa, priceLabel, productCaption, shortName, type Product } from '@/lib/catalog';

export function Crumbs({ items }: { items: (string | [string, string])[] }) {
  return (
    <nav className="crumbs" aria-label="مسیر صفحه">
      <Link href="/">خانه</Link>
      {items.map((item, i) => (
        <span key={i}>
          <ChevronLeft size={14} />
          {Array.isArray(item) ? (
            <Link href={item[1]}>{item[0]}</Link>
          ) : (
            <span aria-current="page">{item}</span>
          )}
        </span>
      ))}
    </nav>
  );
}
export function PageHead({
  title,
  description,
  children,
}: {
  title: string;
  description?: string;
  children?: ReactNode;
}) {
  return (
    <div className="page-head">
      <div>
        <h1>{title}</h1>
        {description && <p>{description}</p>}
      </div>
      {children}
    </div>
  );
}
export function Empty({
  icon,
  title,
  text,
  href = '/shop',
  action = 'رفتن به فروشگاه',
  children,
}: {
  icon: ReactNode;
  title: string;
  text: string;
  href?: string;
  action?: string;
  children?: ReactNode;
}) {
  return (
    <div className="empty-state">
      <div className="empty-symbol">{icon}</div>
      <h2>{title}</h2>
      <p>{text}</p>
      {children || (
        <Link href={href} className="button yellow">
          {action} <ArrowLeft size={18} />
        </Link>
      )}
    </div>
  );
}
export function SectionTitle({
  title,
  icon,
  href,
  label = 'مشاهده همه',
  children,
}: {
  title: string;
  icon?: ReactNode;
  href?: string;
  label?: string;
  children?: ReactNode;
}) {
  return (
    <div className="section-heading">
      <h2>
        {icon}
        {title}
      </h2>
      <div className="section-actions">
        {children}
        {href && (
          <Link className="all-link" href={href}>
            {label}
            <ArrowLeft size={18} />
          </Link>
        )}
      </div>
    </div>
  );
}
export function Modal({
  title,
  onClose,
  className = '',
  children,
}: {
  title: string;
  onClose: () => void;
  className?: string;
  children: ReactNode;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const dialog = ref.current;
    const before = document.body.style.overflow;
    dialog?.showModal();
    document.body.style.overflow = 'hidden';
    dialog?.querySelector<HTMLElement>('[data-initial-focus]')?.focus();
    return () => {
      dialog?.close();
      document.body.style.overflow = before;
    };
  }, []);
  return (
    <dialog
      ref={ref}
      className={`modal ${className}`}
      aria-label={title}
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      onClick={(e) => {
        if (e.target === ref.current) onClose();
      }}
    >
      <div className="modal-inside">
        <div className="modal-title">
          <h2>{title}</h2>
          <button className="icon-button" onClick={onClose} aria-label="بستن پنجره">
            <X size={22} />
          </button>
        </div>
        {children}
      </div>
    </dialog>
  );
}
export function useLookup(query: string, active = true, category = '', limit = 6, page = 1) {
  const [result, set] = useState<{ url: string; products: Product[]; total: number; error?: boolean }>({
    url: '',
    products: [],
    total: 0,
  });
  const [retry, reload] = useState(0);
  const url =
    '/api/catalog?' +
    new URLSearchParams({ q: query.trim(), category, limit: String(limit), page: String(page) });
  useEffect(() => {
    if (!active) return;
    const c = new AbortController();
    const timer = setTimeout(
      async () => {
        try {
          const response = await fetch(url, { signal: c.signal });
          if (!response.ok) throw Error();
          const json = await response.json();
          if (!c.signal.aborted) set({ ...json, url });
        } catch {
          if (!c.signal.aborted) set({ url, products: [], total: 0, error: true });
        }
      },
      query ? 180 : 20,
    );
    return () => {
      c.abort();
      clearTimeout(timer);
    };
  }, [url, active, retry, query]);
  return {
    ...result,
    loading: result.url !== url,
    reload: () => {
      set({ ...result, url: '' });
      reload((r) => r + 1);
    },
  };
}
export function LookupState({ result }: { result: ReturnType<typeof useLookup> }) {
  if (result.loading)
    return (
      <p className="lookup-state" role="status">
        <LoaderCircle className="spin" size={18} />
        در حال جستجو…
      </p>
    );
  if (result.error)
    return (
      <button className="lookup-state" onClick={result.reload}>
        <RefreshCcw size={18} />
        تلاش دوباره
      </button>
    );
  if (!result.total)
    return (
      <div className="lookup-state">
        <Search size={17} />
        نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.
      </div>
    );
  return null;
}
export function LookupItem({ product: p, showPrice = true }: { product: Product; showPrice?: boolean }) {
  return (
    <>
      <img src={p.image} alt="" width="54" height="54" />
      <span className="lookup-text">
        <b>{shortName(p)}</b>
        <small>{productCaption(p)}</small>
      </span>
      {showPrice && <span className="lookup-price">{fa(priceLabel(p))}</span>}
    </>
  );
}
