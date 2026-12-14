import sourceProducts from '@/data/source-products.json';
import imageIndex from '@/data/image-map.json';
import {
  canOrder,
  capacity,
  categories,
  categoryFor,
  decodeSlug,
  fa,
  latin,
  matchesCategory,
  normalizeSearch,
  shortName,
  type Product,
  type Collection,
} from './catalog';

const images: Record<string, string> = imageIndex;
const translation: Record<string, string> = {
  RAM: 'حافظه رم',
  Chipset: 'تراشه',
  CPU: 'پردازنده',
  USB: 'درگاه اتصال',
  gps: 'مکان‌یاب',
  NFC: 'ان‌اف‌سی',
  'نوع صفحه نمایش': 'نوع نمایشگر',
  'دوربین پشت': 'دوربین اصلی',
  'دوربین جلو': 'دوربین سلفی',
  بلوثوت: 'بلوتوث',
  'جک 3.5 میلی متری هندزفری': 'جک ۳٫۵ میلی‌متری هندزفری',
  ریجستری: 'رجیستری',
};
function clean(text: string) {
  return text
    .replace(/&#x([0-9a-f]+);/gi, (_, n: string) => String.fromCodePoint(parseInt(n, 16)))
    .replace(/&#(\d+);/g, (_, n: string) => String.fromCodePoint(Number(n)))
    .replace(/&amp;/g, '&')
    .replace(/&[a-z]+;/gi, ' ')
    .replace(/\s+/g, ' ')
    .replace(/Âµ/g, 'µ')
    .trim();
}
function brandOf(name: string, brand: string) {
  if (name.includes('انکر')) return 'انکر';
  if (name.includes('ویکو')) return 'ویکو';
  if (name.includes('ویوو')) return 'ویوو';
  if (/سامسونگ|samsung/i.test(name)) return 'سامسونگ';
  if (/اپل|iphone|apple|آیفون|air\s*pod/i.test(name)) return 'اپل';
  if (/شیائومی|xiaomi|redmi|poco/i.test(name)) return 'شیائومی';
  if (/آنر|هانر|honor/i.test(name)) return 'آنر';
  if (/موبو|mobo/i.test(name)) return 'موبو';
  if (/هواوی|هواووی|huawei/i.test(name)) return 'هواوی';
  if (/motorola|موتورولا/i.test(name)) return 'موتورولا';
  return brand.split(/[|(]/)[0].trim() || 'سایر برندها';
}
function productFromArchive(item: (typeof sourceProducts)[number]): Product {
  const name = clean(item.name);
  const specs: Record<string, string> = {};
  for (const a of item.attributes || []) {
    const value = clean(
      a.terms
        .map((t) => t.name)
        .filter(Boolean)
        .join('، '),
    );
    if (!a.name || !value) continue;
    const key =
      a.name === 'ابعاد' && value.includes('اینچ') ? 'اندازه نمایشگر' : translation[a.name] || a.name;
    specs[key] = value;
  }
  const brand = brandOf(name, specs['شرکت سازنده'] || item.categories[0]?.name || '');
  let slugs = item.categories.map((c) => categories.find((cat) => cat.id === c.id)?.slug || c.slug);
  if (!slugs.length) {
    const phone = categories.find((c) => c.parent === 'mobile-phone' && c.name === 'گوشی ' + brand);
    slugs = [
      /ساعت|watch/i.test(name)
        ? 'watch'
        : phone?.slug || (name.includes('گوشی') ? 'mobile-phone' : 'other'),
    ];
  }
  const category = item.id === 30617 ? 'janebi' : slugs.find((c) => categoryFor(c)?.parent) || slugs[0];
  const art = categoryFor(category)?.art || 'midnight';
  const fallback =
    category === 'handsf'
      ? '/store/buds.webp'
      : category === 'watch'
        ? '/images/product-watch.png'
        : category === 'apple-macbook'
          ? '/store/sky.webp'
          : category === 'kabl'
            ? '/store/plug.webp'
            : category === 'apple-phone'
              ? '/images/product-iphone.png'
              : category === 'xiaomi-phone'
                ? '/images/product-xiaomi.png'
                : category === 'speaker'
                  ? '/store/tower.webp'
                  : category === 'samsung-phone'
                    ? '/images/product-samsung.png'
                    : `/store/${art}.webp`;
  const product: Product = {
    id: item.id,
    slug: decodeSlug(item.slug),
    name,
    brand,
    category,
    categorySlugs: slugs,
    price: Number(item.prices?.price || 0),
    image: images[item.id] || fallback,
    imageIsOriginal: Boolean(images[item.id]),
    fallbackImage: fallback,
    inStock: item.id !== 25522 && item.is_in_stock,
    specs,
  };
  if (specs['شرکت سازنده']) specs['شرکت سازنده'] = brand;
  for (const [field, key] of [
    ['storage', 'حافظه داخلی'],
    ['ram', 'حافظه رم'],
  ] as const) {
    const n = capacity(product, field);
    if (n && (!specs[key] || !specs[key].includes('،') || /حافظه|ظرفیت|رم/.test(name)))
      specs[key] = n === '1' && field === 'storage' ? '۱ ترابایت' : `${fa(n)} گیگابایت`;
  }
  return product;
}
export const sourceCatalog: Product[] = sourceProducts.map(productFromArchive);
const bySlug = new Map(sourceCatalog.map((p) => [p.slug, p]));
const byId = new Map(sourceCatalog.map((p) => [p.id, p]));
export const findProduct = (slug: string) => bySlug.get(decodeSlug(slug));
export function selectProducts(ids: number[]) {
  return ids.map((id) => byId.get(id)).filter((p): p is Product => !!p);
}
export const picks = selectProducts([
  26476, 23864, 31581, 29787, 20317, 30619, 27585, 29524, 26915, 30617, 22562, 28714,
]);
export const categoryCounts = Object.fromEntries(
  categories.map((c) => [c.slug, sourceCatalog.filter((p) => matchesCategory(p, c.slug)).length]),
);
const searchIndex = sourceCatalog.map((product) => ({
  product,
  storage: capacity(product, 'storage'),
  ram: capacity(product, 'ram'),
  text: normalizeSearch(
    [
      product.name,
      shortName(product),
      product.brand,
      product.slug,
      categoryFor(product.category)?.name,
      product.specs['تراشه'],
      product.specs['پردازنده'],
    ].join(' '),
  ),
}));
export function queryCollection(params: URLSearchParams, size = 24): Collection {
  const q = normalizeSearch((params.get('q') || '').slice(0, 120))
    .split(' ')
    .filter(Boolean);
  const slug = params.get('slug');
  const category = params.get('category') || '';
  const brand = params.get('brand');
  const min = Number(latin(params.get('min') || '')) || 0;
  const max = Number(latin(params.get('max') || '')) || 0;
  const available = params.get('available') === '1';
  const sort = params.get('sort');
  const storage = params.get('storage'),
    ram = params.get('ram');
  const chosenCategory = categoryFor(category)?.slug || category;
  const matches = searchIndex.filter(({ product: p, text }) => {
    if ((slug && p.slug !== decodeSlug(slug)) || !matchesCategory(p, chosenCategory)) return false;
    if (q.length === 1 && q[0] === 'ساعت') return p.category === 'watch';
    if (q.length === 1 && q[0] === 'هدفون') return p.category === 'handsf';
    if (q.includes('iphone') && !q.includes('airpod') && p.category === 'handsf') return false;
    if (q.includes('airpod') && p.brand !== 'اپل') return false;
    return q.every((term) => text.includes(term));
  });
  const products = matches
    .filter(
      ({ product: p, storage: s, ram: r }) =>
        (!available || canOrder(p)) &&
        (!brand || p.brand === brand) &&
        (!storage || storage === s) &&
        (!ram || ram === r) &&
        (!min || p.price >= min) &&
        (!max || p.price <= max) &&
        (min || max ? canOrder(p) : true),
    )
    .map((m) => m.product);
  products.sort((a, b) => {
    if (a.id === 25522 || b.id === 25522) return Number(a.id === 25522) - Number(b.id === 25522);
    if (sort === 'new') return b.id - a.id;
    if (canOrder(a) !== canOrder(b)) return Number(canOrder(b)) - Number(canOrder(a));
    if (canOrder(a) && sort === 'cheap') return a.price - b.price;
    if (canOrder(a) && sort === 'expensive') return b.price - a.price;
    return (
      Number(b.inStock) - Number(a.inStock) ||
      Number(b.imageIsOriginal) - Number(a.imageIsOriginal) ||
      b.id - a.id
    );
  });
  const total = products.length,
    pages = Math.max(1, Math.ceil(total / size));
  const page = Math.max(1, Math.min(pages, parseInt(params.get('page') || '1', 10) || 1));
  const brands = Array.from(new Set(matches.map((m) => m.product.brand)));
  const list = (field: 'storage' | 'ram') =>
    Array.from(new Set(matches.map((m) => m[field]).filter(Boolean))).sort(
      (a, b) =>
        (field === 'storage' && a === '1' ? 1024 : Number(a)) -
        (field === 'storage' && b === '1' ? 1024 : Number(b)),
    );
  return {
    products: products.slice((page - 1) * size, page * size),
    page,
    pages,
    total,
    brands,
    storage: list('storage'),
    ram: list('ram'),
  };
}
export function relatedProducts(p: Product) {
  const family = categoryFor(p.category)?.parent || p.category;
  const rest = sourceCatalog.filter((x) => x.id !== p.id && x.imageIsOriginal && matchesCategory(x, family));
  rest.sort((a, b) =>
    Number(b.category === p.category) - Number(a.category === p.category) ||
    Number(canOrder(b)) - Number(canOrder(a)) ||
    Number(b.brand === p.brand) - Number(a.brand === p.brand),
  );
  const selected = new Map<string, Product>();
  for (const item of rest) {
    if (item.image !== p.image && !selected.has(item.image)) selected.set(item.image, item);
    if (selected.size === 8) break;
  }
  return [...selected.values()];
}
