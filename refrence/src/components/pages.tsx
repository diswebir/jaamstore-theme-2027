import { notFound, redirect } from 'next/navigation';
import type { Metadata } from 'next';
import sourceArticles from '@/data/source-articles.json';
import sourcePages from '@/data/source-pages.json';
import { articles, categoryFor, decodeSlug, fa, shortName } from '@/lib/catalog';
import { categoryCounts, findProduct, picks, queryCollection, relatedProducts } from '@/lib/source-catalog';
import { Listing } from './listing';
import { CategoriesPage } from './home';
import { ProductPage } from './product-detail';
import { ComparePage } from './compare';
import { Magazine, ArticleDetail } from './magazine';
import { AccountPage, CartPage, CheckoutPage, TrackingPage, WishlistPage } from './orders';
import { ServicePage } from './service';

type Props = {
  params: Promise<{ path: string[] }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};
const alias: Record<string, string> = {
  وبلاگ: 'blog',
  'ارتباط-با-ما': 'contact',
  'سوالات-متداول': 'faq',
  'قوانین-و-مقررات': 'terms',
  'مجوز-ها': 'licenses',
  'لیست-علاقه-مندی': 'wishlist',
  مقایسه: 'compare',
  'my-account': 'my_account',
  'send-telegram': 'telegram',
  download: 'telegram',
  تلگرام: 'telegram',
  'ارسال-تلگرام': 'telegram',
  'ارسال-به-تلگرام': 'telegram',
  دانلود: 'telegram',
};
const names: Record<string, string> = {
  shop: 'فروشگاه',
  categories: 'همه دسته‌بندی‌ها',
  compare: 'مقایسه محصولات',
  wishlist: 'علاقه‌مندی‌ها',
  cart: 'سبد خرید',
  checkout: 'ثبت درخواست سفارش',
  tracing: 'پیگیری سفارش',
  blog: 'مجله جم',
  'daily-price': 'لیست قیمت موبایل',
  contact: 'ارتباط با ما',
  faq: 'سوالات متداول',
  terms: 'قوانین و مقررات',
  licenses: 'مجوزهای فروشگاه',
  my_account: 'حساب کاربری',
};
async function readPath(params: Props['params']) {
  const parts = (await params).path.map(decodeSlug);
  const [head, slug] = parts;
  const first = Object.hasOwn(alias, head) ? alias[head] : head;
  const last = parts.at(-1) || '';
  const pageIndex = parts.indexOf('page');
  const category =
    first === 'brand' || first === 'product-category'
      ? categoryFor(pageIndex >= 2 ? parts[pageIndex - 1] : last)
      : undefined;
  const product = first === 'shop' && slug !== 'page' && slug ? findProduct(slug) : undefined;
  const article = articles.find((a) => a.slug === last);
  return { first, slug, category, product, article, legacy: pageIndex > 0 ? parts[pageIndex + 1] : '' };
}
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { first, category, product, article } = await readPath(params);
  const title = product
    ? shortName(product)
    : article?.title || category?.name || (Object.hasOwn(names, first) ? names[first] : 'صفحه پیدا نشد');
  return {
    title,
    description: product ? fa(product.name) : article?.excerpt || `${title} در فروشگاه جم استور`,
  };
}
export async function RoutePage({ params, searchParams }: Props) {
  const { first, slug, category, product, article, legacy } = await readPath(params);
  const raw = await searchParams;
  const get = (key: string) => (typeof raw[key] === 'string' ? raw[key].slice(0, 120) : '');
  if (first === 'newd') redirect('/');
  if (first === 'telegram') redirect('/telegram');
  if (first === 'categories' || (first === 'product-category' && !slug))
    return <CategoriesPage counts={categoryCounts} />;
  if (first === 'shop' && slug && slug !== 'page') {
    if (!product) notFound();
    return <ProductPage key={product.id} product={product} related={relatedProducts(product)} />;
  }
  if (['product-category', 'brand'].includes(first) && !category) notFound();
  if (['shop', 'daily-price'].includes(first) || category) {
    const daily = first === 'daily-price';
    const p = new URLSearchParams();
    for (const key of ['q', 'brand', 'sort', 'view', 'min', 'max', 'available', 'ram', 'storage', 'page']) {
      const value = get(key);
      if (!value) continue;
      if (['min', 'max', 'page', 'ram', 'storage'].includes(key) && !/^[0-9]{1,10}$/.test(value)) continue;
      p.set(key, value);
    }
    if (legacy && !get('page')) p.set('page', legacy);
    const query = p.toString();
    if (category) p.set('category', category.slug);
    if (daily) {
      p.set('category', 'mobile-phone');
      p.set('available', '1');
    }
    return (
      <Listing
        category={category?.slug}
        query={query}
        data={queryCollection(p, daily ? 100 : 24)}
        daily={daily}
      />
    );
  }
  if (first === 'compare') return <ComparePage items={picks} />;
  if (first === 'wishlist') return <WishlistPage items={picks} />;
  if (first === 'cart') return <CartPage items={picks} />;
  if (first === 'checkout') return <CheckoutPage />;
  if (first === 'tracing') return <TrackingPage defaultCode={get('code')} />;
  if (first === 'my_account') return <AccountPage />;
  if (first === 'blog' && (!slug || slug === 'page')) return <Magazine topic={get('topic')} />;
  if (article) {
    const data = sourceArticles.find((a) => a.slug === article.slug);
    return (
      <ArticleDetail article={article} content={data?.content || article.excerpt} key={article.slug} />
    );
  }
  if (['contact', 'terms', 'faq', 'licenses'].includes(first))
    return (
      <ServicePage
        kind={first}
        content={sourcePages.find((p) => alias[p.slug] === first)?.content || ''}
        key={first}
      />
    );
  notFound();
}
