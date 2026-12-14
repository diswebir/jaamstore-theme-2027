'use client';
import { useState } from 'react';
import Link from 'next/link';
import {
  ArrowLeft,
  ChevronDown,
  ChevronLeft,
  ExternalLink,
  FileBadge,
  Headset,
  Mail,
  MapPin,
  Phone,
  Search,
  SearchX,
  ShieldCheck,
} from 'lucide-react';
import { address, fa, matchesSearch, support, supportLabel } from '@/lib/catalog';
import { helpLinks } from '@/lib/navigation';
import { Crumbs, PageHead } from './ui';

const help = [
  [
    'چطور محصولات را کنار هم مقایسه کنم؟',
    'روی نماد دو پیکان روی کارت محصول بزنید. در صفحه مقایسه می‌توانید تا چهار کالا را با نام مدل جستجو و اضافه کنید. گزینه «فقط تفاوت‌ها» ویژگی‌های یکسان را کنار می‌گذارد.',
  ],
  [
    'چگونه درخواست سفارش ثبت کنم؟',
    'محصول دارای قیمت را به سبد خرید اضافه کنید. پس از بررسی تعداد، مشخصات تحویل‌گیرنده را وارد کنید. این مرحله پرداخت آنلاین نیست و فقط یک درخواست ثبت می‌شود.',
  ],
  [
    'چطور درخواستم را پیگیری کنم؟',
    'کد پیگیری و شماره موبایلی را که هنگام ثبت وارد کرده‌اید در بخش پیگیری سفارش بنویسید. برای سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.',
  ],
  [
    'قیمت‌ها و موجودی به‌روز هستند؟',
    'قیمت‌ها و وضعیت موجودی مربوط به آرشیو فروشگاه‌اند. برای تأیید مبلغ و موجودی با پشتیبانی تماس بگیرید.',
  ],
  ['آیا خرید حضوری امکان‌پذیر است؟', `بله، نشانی فروشگاه: ${address}.`],
  [
    'کالا چگونه ارسال می‌شود؟',
    'شیوه ارسال با توجه به نشانی شما و هماهنگی فروشگاه انتخاب می‌شود. برای اطلاع از زمان تحویل و هزینه پست یا تیپاکس با فروشگاه تماس بگیرید.',
  ],
];
function groups(content: string, question = false) {
  const parts: { title: string; paragraphs: string[] }[] = [];
  for (const t of content
    .split(/\n\s*\n/)
    .map((v) => fa(v.trim()))
    .filter(Boolean)) {
    if (
      !parts.length ||
      (question
        ? /[؟?]\s*$/.test(t)
        : t.length < 50 && !/^[·\d۰-۹]|[.،]$/.test(t) && parts[parts.length - 1].paragraphs.length > 0)
    ) {
      parts.push({ title: t.replace(/\s*:\s*$/, ''), paragraphs: [] });
    } else parts[parts.length - 1].paragraphs.push(t);
  }
  return parts.filter((g, i) => !question || i > 0 || g.paragraphs.length);
}
function Questions({ content }: { content: string }) {
  const [search, set] = useState('');
  const source = groups(content, true);
  const filter = (s: string) => matchesSearch(s, search);
  const available = help.filter((pair) => filter(pair.join(' ')));
  const originals = source.filter((g) => filter([g.title, ...g.paragraphs].join(' ')));
  return (
    <div>
      <label className="input-search">
        <Search size={20} />
        <input
          type="search"
          aria-label="جستجو در سوالات"
          value={search}
          onChange={(e) => set(e.target.value)}
          placeholder="جستجو در سوالات"
        />
      </label>
      {!!available.length && (
        <div className="faq-list">
          {available.map(([title, text]) => (
            <details key={title}>
              <summary>
                {title}
                <ChevronDown size={20} />
              </summary>
              <p>{text}</p>
            </details>
          ))}
        </div>
      )}
      {!!originals.length && (
        <>
          <h2>پرسش‌های منتشرشده در فروشگاه اصلی</h2>
          <div className="faq-list">
            {originals.map((g) => (
              <details key={g.title}>
                <summary>
                  {g.title}
                  <ChevronDown size={20} />
                </summary>
                {g.paragraphs.map((v, i) => (
                  <p key={i}>{v}</p>
                ))}
              </details>
            ))}
          </div>
        </>
      )}
      {!originals.length && !available.length && (
        <p className="lookup-state">
          <SearchX size={20} />
          سوالی با این عبارت پیدا نشد.
        </p>
      )}
    </div>
  );
}
function Terms({ content }: { content: string }) {
  return (
    <div className="terms-text">
      <div className="notice">
        <ShieldCheck size={22} />
        <p>
          ثبت درخواست در این نسخه به معنای رزرو کالا یا پرداخت وجه نیست. متن زیر قوانین منتشرشده در فروشگاه
          اصلی است.
        </p>
      </div>
      <div className="faq-list">
        {groups(content).map((g, k) => (
          <details key={k} open={k === 0}>
            <summary>
              {g.title}
              <ChevronDown size={19} />
            </summary>
            {g.paragraphs.map((v, i) => (
              <p key={i}>{v}</p>
            ))}
          </details>
        ))}
      </div>
      <a
        className="text-action"
        href="https://jaamstore.ir/قوانین-و-مقررات/"
        target="_blank"
        rel="noreferrer"
      >
        مشاهده در سایت اصلی <ExternalLink size={16} />
      </a>
    </div>
  );
}
function Contact() {
  return (
    <div className="contacts">
      <div className="contact-location">
        <div>
          <h2>
            <MapPin size={22} />
            فروشگاه اصفهان
          </h2>
          <p>{address}</p>
          <p>کد پستی: ۸۱۴۳۷۱۳۹۱۱</p>
          <a
            className="button dark"
            href="https://www.google.com/maps/search/?api=1&query=جم+استور+اصفهان+خیابان+فردوسی"
            target="_blank"
            rel="noreferrer"
          >
            جستجو روی نقشه
            <ExternalLink size={16} />
          </a>
        </div>
        <img src="/store/gear.webp" alt="" />
      </div>
      <div className="contact-channels">
        <a href="tel:03132245500">
          <Phone />
          <span>دفتر فروش</span>
          <b dir="ltr">۰۳۱ ۳۲۲۴ ۵۵۰۰</b>
        </a>
        <a href={`tel:${support}`}>
          <Headset />
          <span>پشتیبانی فروش</span>
          <b dir="ltr">{supportLabel}</b>
        </a>
        <a href="mailto:hamrahjaam@gmail.com">
          <Mail />
          <span>ایمیل فروشگاه</span>
          <b dir="ltr">hamrahjaam@gmail.com</b>
        </a>
      </div>
    </div>
  );
}
export function ServicePage({ kind, content }: { kind: string; content: string }) {
  const title = helpLinks.find(([, href]) => href === '/' + kind)?.[0] || 'خدمات مشتریان';
  return (
    <div className="wrap inner-page service-page">
      <Crumbs items={[title]} />
      <PageHead title={title} />
      <div className="service-layout">
        <aside className="service-navigation">
          <h2>خدمات مشتریان</h2>
          {helpLinks.map(([name, href]) => (
            <Link key={href} href={href} aria-current={href === '/' + kind ? 'page' : undefined}>
              {name}
              <ChevronLeft size={16} />
            </Link>
          ))}
        </aside>
        <div className="service-main">
          {kind === 'contact' ? (
            <Contact />
          ) : kind === 'terms' ? (
            <Terms content={content} />
          ) : kind === 'faq' ? (
            <Questions content={content} />
          ) : (
            <div className="licenses-card">
              <span className="empty-symbol">
                <FileBadge />
              </span>
              <h2>مجوزهای شرکت همراه جم اسپادانا</h2>
              <p>
                برای بررسی اعتبار مجوزها و دیدن اطلاعات به‌روز، صفحه مجوزهای جم استور را در سایت اصلی باز
                کنید.
              </p>
              <a
                className="button yellow"
                href="https://jaamstore.ir/مجوز-ها/"
                target="_blank"
                rel="noreferrer"
              >
                مشاهده مجوزها <ExternalLink size={17} />
              </a>
            </div>
          )}
          {kind !== 'contact' && (
            <Link className="contact-line" href="/contact">
              <Headset size={24} />
              <div>
                <strong>نیاز به راهنمایی دارید؟</strong>
                <p>با کارشناسان جم استور در ارتباط باشید.</p>
              </div>
              <ArrowLeft size={20} />
            </Link>
          )}
        </div>
      </div>
    </div>
  );
}
