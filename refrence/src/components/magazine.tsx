'use client';
import Link from 'next/link';
import { useMemo, useState } from 'react';
import {
  ArrowLeft,
  CalendarDays,
  ChevronDown,
  Clock3,
  ExternalLink,
  List,
  Minus,
  Plus,
  Search,
  SearchX,
  Type,
} from 'lucide-react';
import { articles, fa, matchesSearch, type Article } from '@/lib/catalog';
import { Crumbs, Empty, PageHead, SectionTitle } from './ui';

export function ArticleCard({ article: a, featured = false }: { article: Article; featured?: boolean }) {
  return (
    <Link className={`article-card ${featured ? 'article-feature' : ''}`} href={`/blog/${a.slug}`}>
      <div className="article-image">
        <img width={460} height={260} src={a.image} alt="" loading={featured ? 'eager' : 'lazy'} />
      </div>
      <div className="article-preview">
        <div className="article-meta">
          <span className="article-tag">{a.tag}</span>
          <time>
            <CalendarDays size={15} />
            {a.date}
          </time>
        </div>
        <h2>{a.title}</h2>
        <p>{fa(a.excerpt.replace(/[🔥✨]/gu, '').trim())}…</p>
        <span className="read-more">
          خواندن مقاله <ArrowLeft size={17} />
        </span>
      </div>
    </Link>
  );
}
export function Magazine({ topic }: { topic: string }) {
  const [search, set] = useState('');
  const filtered = articles.filter(
    (a) => (!topic || a.tag === topic) && (!search || matchesSearch(a.title + ' ' + a.slug, search)),
  );
  const feature = !search && !topic ? filtered[1] : undefined;
  return (
    <div className="wrap inner-page mag-page">
      <Crumbs items={['مجله جم']} />
      <PageHead title="مجله جم" description="راهنمای خرید، مقایسه و بررسی تخصصی محصولات دیجیتال">
        <label className="input-search">
          <Search size={19} />
          <input
            type="search"
            aria-label="جستجو در مجله"
            placeholder="جستجو در مقاله‌ها"
            value={search}
            onChange={(e) => set(e.target.value)}
          />
        </label>
      </PageHead>
      <nav className="category-strip" aria-label="موضوعات مجله">
        {['', 'نقد و بررسی', 'مقایسه', 'راهنمای خرید', 'فناوری'].map((item) => (
          <Link
            href={item ? `/blog?topic=${encodeURIComponent(item)}` : '/blog'}
            key={item}
            scroll={false}
            onClick={() => set('')}
            aria-current={topic === item ? 'page' : undefined}
          >
            {item || 'همه مقاله‌ها'}
          </Link>
        ))}
      </nav>
      {feature && <ArticleCard article={feature} featured />}
      {filtered.length ? (
        <div className="article-grid">
          {filtered
            .filter((a) => a !== feature)
            .map((a) => (
              <ArticleCard key={a.slug} article={a} />
            ))}
        </div>
      ) : (
        <Empty title="مقاله‌ای پیدا نشد" text="موضوع یا عبارت جستجو را تغییر دهید." icon={<SearchX />}>
          <Link href="/blog" className="button yellow" onClick={() => set('')}>
            همه مقاله‌ها
          </Link>
        </Empty>
      )}
    </div>
  );
}
function isHeading(text: string) {
  if (
    !text ||
    text.length > 78 ||
    text.length < 5 ||
    /^[•·\d۰-۹\-+:]|[.،؛]$/.test(text) ||
    !/[آ-ی]/.test(text)
  )
    return false;
  return (
    text.length <= 48 ||
    /^(طراحی|بررسی|معرفی|صفحه|مقایسه|دوربین|نمایشگر|عملکرد|عمر باتری|نقاط|جمع‌بندی|نتیجه|مزایا|معایب|نرم.افزار|سخت.افزار|صدای|سوالات)/.test(
      text,
    )
  );
}
export function ArticleDetail({ article, content }: { article: Article; content: string }) {
  const [fontSize, setSize] = useState(17);
  const paragraphs = useMemo(
    () =>
      content
        .split(/\n\s*\n/)
        .map((p) => fa(p.trim()))
        .filter(Boolean)
        .map((text, i) => ({ id: `part-${i}`, text, heading: isHeading(text) })),
    [content],
  );
  const sections = paragraphs.filter((i) => i.heading);
  const toc = (
    <nav aria-label="سرفصل‌های مقاله">
      {sections.map((s) => (
        <a href={`#${s.id}`} key={s.id}>
          {s.text}
        </a>
      ))}
    </nav>
  );
  const related = articles
    .filter((a) => a.slug !== article.slug)
    .sort((a, b) => Number(b.tag === article.tag) - Number(a.tag === article.tag))
    .slice(0, 3);
  return (
    <div className="wrap inner-page article-page">
      <Crumbs items={[['مجله جم', '/blog'], article.title]} />
      <div className="read-layout">
        <aside className="read-sidebar">
          <div className="type-size">
            <Type size={18} />
            اندازه متن
            <div>
              <button
                onClick={() => setSize((n) => n - 1)}
                disabled={fontSize === 15}
                aria-label="کوچک کردن متن"
              >
                <Minus size={16} />
              </button>
              <b>{fa(fontSize)}</b>
              <button
                onClick={() => setSize((n) => n + 1)}
                disabled={fontSize === 22}
                aria-label="بزرگ کردن متن"
              >
                <Plus size={16} />
              </button>
            </div>
          </div>
          {!!sections.length && (
            <>
              <div className="toc">
                <h3>
                  <List size={18} />
                  فهرست مطالب
                </h3>
                {toc}
              </div>
              <details className="toc-mobile">
                <summary>
                  فهرست مطالب <ChevronDown size={17} />
                </summary>
                {toc}
              </details>
            </>
          )}
        </aside>
        <article className="article-detail">
          <div className="article-meta">
            <Link className="article-tag" href={`/blog?topic=${encodeURIComponent(article.tag)}`}>
              {article.tag}
            </Link>
            <time>
              <CalendarDays size={16} />
              {article.date}
            </time>
            <span>
              <Clock3 size={16} />
              {fa(Math.ceil(content.split(/\s+/).length / 200))} دقیقه مطالعه
            </span>
          </div>
          <h1>{article.title}</h1>
          <img className="article-cover" alt={article.title} src={article.image} width={820} height={461} />
          <div className="article-body" style={{ fontSize }}>
            {paragraphs.map((p) =>
              p.heading ? (
                <h2 id={p.id} key={p.id}>
                  {p.text}
                </h2>
              ) : (
                <p key={p.id}>{p.text}</p>
              ),
            )}
          </div>
          <div className="article-end">
            <a href={article.link} target="_blank" rel="noreferrer">
              مقاله در سایت اصلی <ExternalLink size={16} />
            </a>
            <Link className="text-action" href="/blog">
              بازگشت به مجله <ArrowLeft size={17} />
            </Link>
          </div>
        </article>
      </div>
      <SectionTitle title="مطالب مرتبط" href="/blog" />
      <div className="article-grid">
        {related.map((a) => (
          <ArticleCard key={a.slug} article={a} />
        ))}
      </div>
    </div>
  );
}
