'use client';
import Link from 'next/link';
import { useRef, useState } from 'react';
import {
  ArrowLeft,
  ArrowRightLeft,
  BookOpen,
  ChevronLeft,
  ChevronRight,
  Headset,
  LayoutGrid,
  ShieldCheck,
  Smartphone,
  Sparkles,
  Truck,
  WalletCards,
  Zap,
} from 'lucide-react';
import { articles, categoryLink, fa, formatPrice, subCategories, type Product } from '@/lib/catalog';
import { ProductRail } from './product-card';
import { Crumbs, PageHead, SectionTitle } from './ui';
import { ArticleCard } from './magazine';

const slides = [
  {
    title: 'آیفون ۱۷ پرو مکس',
    line: 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
    link: 'مشاهده مدل‌ها',
    href: '/product-category/apple-phone?q=آیفون+۱۷',
    art: 'studio',
    alt: 'آیفون‌های سری ۱۷ پرو به رنگ نقره‌ای و سرمه‌ای',
  },
  {
    title: 'مک‌بوک ایر',
    line: 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
    link: 'مشاهده مک‌بوک‌ها',
    href: '/product-category/apple-macbook?q=مک‌بوک+ایر',
    art: 'air',
    alt: 'مک‌بوک ایر اپل',
  },
  {
    title: 'گوشی‌های سامسونگ',
    line: 'از سری اقتصادی تا پرچم‌داران گلکسی',
    link: 'مشاهده گوشی‌ها',
    href: '/product-category/samsung-phone',
    art: 'galaxy',
    alt: 'گلکسی اولترا با قلم هوشمند',
  },
  {
    title: 'مقایسه هوشمند',
    line: 'قیمت و مشخصات چهار محصول در یک نگاه',
    link: 'شروع مقایسه',
    href: '/compare',
    art: 'phones',
    alt: 'گوشی‌های هوشمند در کنار هم',
  },
];
function AppleMark() {
  return (
    <svg
      className="apple-mark"
      aria-hidden="true"
      width="34"
      height="39"
      viewBox="0 0 36 42"
      fill="currentColor"
    >
      <path
        d="M29.4 22.19c.05-3.23 1.78-6.22 4.57-7.91a9.99 9.99 0 0 0-7.84-4.3c-3.32-.34-6.5 1.97-8.18 1.97-1.7 0-4.3-1.93-7.08-1.87a10.45 10.45 0 0 0-8.84 5.34C-1.8 21.98 1.07 31.8 4.72 37.1c1.82 2.58 3.94 5.31 6.72 5.21 2.7-.1 3.72-1.73 6.98-1.73 3.23 0 4.18 1.73 6.98 1.66 2.91-.04 4.77-2.59 6.53-5.2a21.39 21.39 0 0 0 3.01-6.13 9.29 9.29 0 0 1-5.54-8.72ZM23.83 6.49A9.32 9.32 0 0 0 25.91 0a9.62 9.62 0 0 0-6.14 3.1 8.87 8.87 0 0 0-2.13 6.32 7.92 7.92 0 0 0 6.19-2.93Z"
        transform="scale(.99 .96)"
      />
    </svg>
  );
}
function StoreHero() {
  const [index, setIndex] = useState(0);
  const start = useRef<[number, number] | null>(null);
  const slide = slides[index];
  const move = (by: number) => setIndex((i) => (i + by + slides.length) % slides.length);
  return (
    <section aria-label="محصولات ویژه" className="showcase">
      <div
        className={`main-banner slide-${slide.art}`}
        role="region"
        aria-roledescription="اسلایدر"
        tabIndex={0}
        onKeyDown={(e) => {
          if (e.key === 'ArrowRight') move(-1);
          if (e.key === 'ArrowLeft') move(1);
        }}
        onTouchStart={(e) => {
          start.current = [e.touches[0].clientX, e.touches[0].clientY];
        }}
        onTouchEnd={(e) => {
          const s = start.current;
          if (!s) return;
          const dx = e.changedTouches[0].clientX - s[0],
            dy = e.changedTouches[0].clientY - s[1];
          if (Math.abs(dx) > Math.max(42, Math.abs(dy) * 1.4)) move(dx > 0 ? 1 : -1);
          start.current = null;
        }}
      >
        <img
          key={slide.art}
          className="studio"
          src={`/store/${slide.art}.webp`}
          alt={slide.alt}
          fetchPriority="high"
        />
        <div className="hero-copy" key={slide.title} aria-live="polite">
          {index < 2 ? (
            <AppleMark />
          ) : index === 2 ? (
            <Smartphone className="apple-mark" />
          ) : (
            <ArrowRightLeft className="apple-mark" />
          )}
          <h1>{slide.title}</h1>
          <p>{slide.line}</p>
          <Link className="button dark" href={slide.href}>
            {slide.link} <ArrowLeft size={19} />
          </Link>
        </div>
        <div className="slide-arrows">
          <button onClick={() => move(-1)} aria-label="اسلاید قبلی">
            <ChevronRight size={20} />
          </button>
          <button onClick={() => move(1)} aria-label="اسلاید بعدی">
            <ChevronLeft size={20} />
          </button>
        </div>
        <div className="slide-dots">
          {slides.map((s, i) => (
            <button
              key={s.art}
              onClick={() => setIndex(i)}
              aria-current={index === i}
              aria-label={`اسلاید ${fa(i + 1)}: ${s.title}`}
            >
              <span />
            </button>
          ))}
        </div>
      </div>
      <div className="side-banners">
        <Link className="ad ad-audio" href="/product-category/handsf">
          <div className="ad-image">
            <img src="/store/max.webp" alt="" />
          </div>
          <div className="ad-text">
            <h2>
              هدفون و <b className="wide-label">هندزفری</b>
              <b className="small-label">ایرپاد</b>
            </h2>
            <span>
              مشاهده همه <ArrowLeft size={16} />
            </span>
          </div>
        </Link>
        <Link className="ad ad-watch" href="/product-category/watch">
          <div className="ad-image">
            <img src="/store/ultra.webp" alt="" />
          </div>
          <div className="ad-text">
            <h2>ساعت هوشمند</h2>
            <span>
              مشاهده همه <ArrowLeft size={16} />
            </span>
          </div>
        </Link>
      </div>
    </section>
  );
}
const quickCategories = [
  ['گوشی موبایل', 'mobile-phone', 'orange'],
  ['مک‌بوک', 'apple-macbook', 'air'],
  ['ساعت هوشمند', 'watch', 'graphite'],
  ['ایرپاد و هندزفری', 'handsf', 'buds'],
  ['اسپیکر', 'speaker', 'speaker'],
  ['پاوربانک', 'janebi?q=پاوربانک', 'battery'],
  ['کابل و شارژر', 'kabl', 'plug'],
  ['گوشی کارکرده', 'stock', 'blue'],
];
export function CategoryRow() {
  return (
    <nav className="quick-categories" aria-label="دسته‌بندی‌های پرطرفدار">
      {quickCategories.map(([name, slug, art]) => (
        <Link key={slug} href={categoryLink(slug)}>
          <span className={`category-orb orb-${art}`}>
            <img src={`/store/${art}.webp`} alt="" />
            {art === 'plug' && <img className="cord" src="/store/cord.webp" alt="" />}
          </span>
          <b>
            {art === 'buds' ? (
              <>
                <span className="wide-label">ایرپاد و </span>هندزفری
              </>
            ) : (
              name
            )}
          </b>
        </Link>
      ))}
      <Link href="/categories" className="all-cats">
        <span className="category-orb">
          <LayoutGrid size={38} strokeWidth={1.75} />
        </span>
        <b>همه دسته‌ها</b>
      </Link>
    </nav>
  );
}
function Benefits() {
  return (
    <div className="benefits">
      <Link href="/faq">
        <Truck />
        <div>
          <strong>ارسال به سراسر ایران</strong>
          <small>پست یا تیپاکس</small>
        </div>
      </Link>
      <Link href="/terms">
        <ShieldCheck />
        <div>
          <strong>ضمانت اصالت کالا</strong>
          <small>شرایط گارانتی و بازگشت</small>
        </div>
      </Link>
      <Link href="/contact">
        <Headset />
        <div>
          <strong>مشاوره تخصصی</strong>
          <small>راهنمایی قبل از خرید</small>
        </div>
      </Link>
      <Link href="/tracing">
        <WalletCards />
        <div>
          <strong>پیگیری سفارش</strong>
          <small>بررسی وضعیت درخواست</small>
        </div>
      </Link>
    </div>
  );
}
export function HomePage({ products, accessories }: { products: Product[]; accessories: Product[] }) {
  return (
    <div className="wrap home-wrap">
      <StoreHero />
      <CategoryRow />
      <ProductRail
        title="پیشنهادهای ویژه جم"
        href="/shop?available=1"
        items={products}
        icon={<Zap className="bolt" fill="currentColor" size={30} />}
      />
      <p className="catalog-note">
        قیمت‌ها مربوط به آرشیو فروشگاه هستند. پیش از خرید، قیمت و موجودی روز را استعلام کنید.
      </p>
      <section className="decision-links">
        <Link href="/compare" className="decision-compare">
          <div>
            <h2>مقایسه محصولات</h2>
            <p>تفاوت‌های چهار مدل را کنار هم ببینید.</p>
            <b>
              شروع مقایسه <ArrowLeft size={17} />
            </b>
          </div>
          <div className="decision-art">
            <img src="/store/lilac.webp" alt="" />
            <span>
              <ArrowRightLeft size={21} />
            </span>
            <img src="/store/sage.webp" alt="" />
          </div>
        </Link>
        <Link href="/daily-price" className="decision-price">
          <div>
            <h2>لیست قیمت موبایل</h2>
            <p>بر اساس برند و بودجه انتخاب کنید.</p>
            <b>
              مشاهده قیمت‌ها <ArrowLeft size={17} />
            </b>
          </div>
          <img src="/store/galaxy.webp" alt="" />
        </Link>
      </section>
      <section className="brand-choices">
        <SectionTitle title="خرید بر اساس برند" href="/categories" />
        <div>
          {subCategories('mobile-phone')
            .slice(0, 6)
            .map((c) => (
              <Link key={c.id} href={categoryLink(c.slug)}>
                <strong>{c.name.replace('گوشی ', '')}</strong>
                <ChevronLeft size={18} />
              </Link>
            ))}
        </div>
      </section>
      <ProductRail
        title="لوازم جانبی منتخب"
        href="/product-category/janebi"
        items={accessories}
        icon={<Sparkles size={25} />}
      />
      <section className="mag-tease">
        <SectionTitle
          title="تازه‌های مجله جم"
          icon={<BookOpen size={25} />}
          href="/blog"
          label="همه مقاله‌ها"
        />
        <div className="article-grid">
          {articles.slice(0, 3).map((a) => (
            <ArticleCard key={a.slug} article={a} />
          ))}
        </div>
      </section>
      <Benefits />
    </div>
  );
}
export function CategoriesPage({ counts }: { counts: Record<string, number> }) {
  return (
    <div className="wrap inner-page">
      <Crumbs items={['دسته‌بندی کالاها']} />
      <PageHead title="همه دسته‌بندی‌ها">
        <Link className="button outline" href="/shop">
          فروشگاه <ArrowLeft size={17} />
        </Link>
      </PageHead>
      <div className="family-cards">
        {subCategories('').map((group) => (
          <section className={`family-card family-${group.slug}`} key={group.id}>
            <Link href={categoryLink(group.slug)} className="family-heading">
              <div>
                <h2>{group.name}</h2>
                <span>
                  مشاهده {formatPrice(counts[group.slug])} محصول <ArrowLeft size={17} />
                </span>
              </div>
              <img src={`/store/${group.art}.webp`} alt="" />
            </Link>
            <div className="family-links">
              {subCategories(group.slug).map((c) => (
                <Link key={c.id} href={categoryLink(c.slug)}>
                  {c.name}
                  <small>{counts[c.slug] ? fa(counts[c.slug]) : 'بدون محصول'}</small>
                </Link>
              ))}
              {group.slug === 'apple-macbook' && (
                <>
                  <Link href={categoryLink(group.slug) + '?q=مک‌بوک+ایر'}>
                    مک‌بوک ایر
                    <ChevronLeft size={16} />
                  </Link>
                  <Link href={categoryLink(group.slug) + '?q=مک‌بوک+پرو'}>
                    مک‌بوک پرو
                    <ChevronLeft size={16} />
                  </Link>
                </>
              )}
              {group.slug === 'janebi' && (
                <Link href={categoryLink(group.slug) + '?q=پاوربانک'}>
                  پاوربانک
                  <ChevronLeft size={16} />
                </Link>
              )}
            </div>
          </section>
        ))}
      </div>
    </div>
  );
}
