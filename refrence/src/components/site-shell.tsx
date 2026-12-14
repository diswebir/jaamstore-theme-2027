'use client';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { useState, type ReactNode } from 'react';
import {
  ArrowLeft,
  ArrowRightLeft,
  ArrowUp,
  Check,
  ChevronDown,
  ChevronUp,
  Headset,
  Mail,
  MapPin,
  Phone,
  X,
} from 'lucide-react';
import { address, decodeSlug, fa, shortName, support, supportLabel } from '@/lib/catalog';
import { helpLinks, shortcuts } from '@/lib/navigation';
import { Brand, Header } from './navigation';
import { FooterDownloadButton, ProjectDownloadBar } from './download-bar';
import { useStore } from './store-context';

function Footer({ archiveSizeLabel }: { archiveSizeLabel?: string }) {
  return (
    <footer className="footer">
      <div className="wrap">
        <div className="footer-head">
          <Brand />
          <div className="footer-head-actions">
            <FooterDownloadButton sizeLabel={archiveSizeLabel} />
            <button className="back-top" onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}>
              بازگشت به بالا <ArrowUp size={16} />
            </button>
          </div>
        </div>
        <div className="footer-grid">
          <div>
            <h3>درباره جم استور</h3>
            <p>
              فروشگاه آنلاین و حضوری تلفن همراه و لوازم جانبی در اصفهان. مشخصات گوشی‌ها را بررسی کنید،
              مدل‌ها را کنار هم بگذارید و برای خرید با ما در تماس باشید.
            </p>
            <Link className="foot-address" href="/contact">
              <MapPin size={18} />
              {address}
            </Link>
          </div>
          <div>
            <h3>دسترسی سریع</h3>
            {[...shortcuts, ['مجله جم', '/blog'], ['حساب کاربری', '/my_account']].map(([t, h]) => (
              <Link href={h} key={h}>
                {t}
              </Link>
            ))}
          </div>
          <div>
            <h3>خدمات مشتریان</h3>
            {helpLinks.map(([t, h]) => (
              <Link href={h} key={h}>
                {t}
              </Link>
            ))}
          </div>
          <div>
            <h3>پشتیبانی و مشاوره</h3>
            <a href={`tel:${support}`}>
              <Headset size={18} />
              <b dir="ltr">{supportLabel}</b>
            </a>
            <a href="tel:03132245500">
              <Phone size={17} />
              <b dir="ltr">۰۳۱ ۳۲۲۴ ۵۵۰۰</b>
            </a>
            <a href="mailto:hamrahjaam@gmail.com">
              <Mail size={18} />
              <span dir="ltr">hamrahjaam@gmail.com</span>
            </a>
            <a href="https://instagram.com/jaamstore.ir" target="_blank" rel="noreferrer">
              اینستاگرام جم استور <ArrowLeft size={16} />
            </a>
          </div>
        </div>
        <div className="footer-end">تمامی حقوق این وب‌سایت متعلق به جم استور است.</div>
      </div>
    </footer>
  );
}
function CompareTray() {
  const path = decodeSlug(usePathname());
  const { compare, toggleCompare, clearCompare } = useStore();
  const [collapsed, setCollapsed] = useState('');
  const key = compare.map((p) => p.id).join('-');
  if (
    !compare.length ||
    !(path === '/' || /^\/(shop|brand|product-category|wishlist|daily-price|لیست-علاقه)/.test(path))
  )
    return null;
  if (collapsed === key)
    return (
      <button className="tray-mini" onClick={() => setCollapsed('')}>
        <ArrowRightLeft size={18} />
        مقایسه ({fa(compare.length)})<ChevronUp size={16} />
      </button>
    );
  return (
    <aside className="compare-tray">
      <div className="wrap tray-inner">
        <button
          className="icon-button"
          onClick={() => setCollapsed(key)}
          title="کوچک کردن"
          aria-label="کوچک کردن نوار مقایسه"
        >
          <ChevronDown size={22} />
        </button>
        <strong>{fa(compare.length)} از ۴ محصول</strong>
        <div className="tray-products">
          {compare.map((p) => (
            <div key={p.id}>
              <img src={p.image} alt="" />
              <span>{shortName(p)}</span>
              <button onClick={() => toggleCompare(p)} aria-label={`حذف ${shortName(p)}`}>
                <X size={16} />
              </button>
            </div>
          ))}
        </div>
        <button className="tray-remove" onClick={clearCompare}>
          پاک کردن
        </button>
        <Link href="/compare" className="button yellow">
          مقایسه محصولات <ArrowLeft size={18} />
        </Link>
      </div>
    </aside>
  );
}
export function SiteShell({
  children,
  archiveSizeLabel,
}: {
  children: ReactNode;
  archiveSizeLabel?: string;
}) {
  const { toast } = useStore();
  const route = usePathname();
  return (
    <>
      <a className="skip" href="#main-content">
        پرش به محتوای صفحه
      </a>
      <ProjectDownloadBar sizeLabel={archiveSizeLabel} />
      <Header key={route} />
      <main id="main-content">{children}</main>
      <Footer archiveSizeLabel={archiveSizeLabel} />
      <CompareTray />
      {toast && (
        <div className="toast" role="status">
          <Check size={18} />
          {toast}
        </div>
      )}
    </>
  );
}
