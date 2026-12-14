import articleIndex from '@/data/source-articles-index.json';

export type Product = {
  id: number;
  slug: string;
  name: string;
  brand: string;
  category: string;
  categorySlugs?: string[];
  price: number;
  image: string;
  fallbackImage?: string;
  imageIsOriginal?: boolean;
  inStock: boolean;
  specs: Record<string, string>;
};

export type Category = { id: number; name: string; slug: string; parent: string; art: string };
export const categories: Category[] = [
  { id: 16, name: 'گوشی موبایل', slug: 'mobile-phone', parent: '', art: 'orange' },
  { id: 2204, name: 'مک‌بوک اپل', slug: 'apple-macbook', parent: '', art: 'air' },
  { id: 1147, name: 'لوازم جانبی', slug: 'janebi', parent: '', art: 'max' },
  { id: 2533, name: 'گوشی کارکرده', slug: 'stock', parent: '', art: 'blue' },
  { id: 30, name: 'گوشی سامسونگ', slug: 'samsung-phone', parent: 'mobile-phone', art: 'galaxy' },
  { id: 33, name: 'گوشی اپل', slug: 'apple-phone', parent: 'mobile-phone', art: 'midnight' },
  { id: 31, name: 'گوشی شیائومی', slug: 'xiaomi-phone', parent: 'mobile-phone', art: 'redmi' },
  { id: 653, name: 'گوشی موتورولا', slug: 'motorola', parent: 'mobile-phone', art: 'note' },
  { id: 35, name: 'گوشی آنر', slug: 'honor-phone', parent: 'mobile-phone', art: 'a57' },
  { id: 36, name: 'گوشی هواوی', slug: 'huawei-phone', parent: 'mobile-phone', art: 'note' },
  { id: 32, name: 'گوشی نوکیا', slug: 'nokia-phone', parent: 'mobile-phone', art: 'a57' },
  { id: 34, name: 'گوشی ال‌جی', slug: 'lg-phone', parent: 'mobile-phone', art: 'galaxy' },
  { id: 2020, name: 'گوشی اوپو', slug: 'oppo', parent: 'mobile-phone', art: 'a57' },
  { id: 1537, name: 'گوشی داریا', slug: 'daria', parent: 'mobile-phone', art: 'galaxy' },
  { id: 1295, name: 'گوشی ناتینگ', slug: 'nothing', parent: 'mobile-phone', art: 'a57' },
  { id: 1154, name: 'گوشی ویکو', slug: 'wiko', parent: 'mobile-phone', art: 'galaxy' },
  { id: 1500, name: 'ساعت هوشمند', slug: 'watch', parent: 'janebi', art: 'graphite' },
  { id: 1148, name: 'هدفون و هندزفری', slug: 'handsf', parent: 'janebi', art: 'buds' },
  { id: 1150, name: 'اسپیکر', slug: 'speaker', parent: 'janebi', art: 'speaker' },
  { id: 1152, name: 'کابل و شارژر', slug: 'kabl', parent: 'janebi', art: 'plug' },
  { id: 1151, name: 'فلش و مموری', slug: 'ramm', parent: 'janebi', art: 'cord' },
  { id: 1149, name: 'گارد و گلس', slug: 'guard', parent: 'janebi', art: 'lilac' },
  { id: 2534, name: 'آیفون کارکرده', slug: 'used-iphone', parent: 'stock', art: 'sage' },
  { id: 2535, name: 'سامسونگ کارکرده', slug: 'used-samsung', parent: 'stock', art: 'galaxy' },
  { id: 2536, name: 'شیائومی کارکرده', slug: 'used-xiaomi', parent: 'stock', art: 'note' },
];

const aliases: Record<string, string> = {
  'ایفون-کارکرده': 'used-iphone',
  'آیفون-کارکرده': 'used-iphone',
  'سامسونگ-کارکرده': 'used-samsung',
  'شیائومی-کارکرده': 'used-xiaomi',
  'ناتینگ-nothing': 'nothing',
  'ویکو-wiko': 'wiko',
  apple: 'apple-phone',
  samsung: 'samsung-phone',
  xiaomi: 'xiaomi-phone',
  honor: 'honor-phone',
  huawei: 'huawei-phone',
  nokia: 'nokia-phone',
  lg: 'lg-phone',
};
export function decodeSlug(value: string) {
  try {
    return decodeURIComponent(value);
  } catch {
    return value;
  }
}
export const categoryFor = (slug: string) =>
  categories.find((c) => c.slug === (aliases[decodeSlug(slug)] || slug));
export const subCategories = (slug: string) => categories.filter((c) => c.parent === slug);
export const categoryLink = (slug: string) => (slug ? `/product-category/${slug}` : '/shop');
export const productLink = (product: Product) => `/shop/${encodeURIComponent(decodeSlug(product.slug))}`;
export const canOrder = (p: Product) => p.inStock && p.price > 0 && p.id !== 25522;
export const priceLabel = (p: Product) =>
  canOrder(p) ? `${formatPrice(p.price)} تومان` : p.inStock ? 'استعلام قیمت' : 'ناموجود';
export const support = '09138008763';
export const supportLabel = '۰۹۱۳ ۸۰۰ ۸۷۶۳';
export const address = 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷';
export const fa = (v: string | number) => String(v).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
export const latin = (value: string) =>
  value
    .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
    .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
const formatter = new Intl.NumberFormat('fa-IR');
export const formatPrice = (value: number) => formatter.format(value);
export function matchesCategory(p: Product, slug: string) {
  if (!slug) return true;
  if (slug === 'mobile-phone' && ['watch', 'janebi', 'speaker', 'kabl', 'handsf'].includes(p.category))
    return false;
  return (p.categorySlugs?.length ? p.categorySlugs : [p.category]).some(
    (c) => c === slug || categoryFor(c)?.parent === slug,
  );
}

const searchWords: [RegExp, string][] = [
  [/ای\s*فون/g, 'iphone'],
  [/گلکسی/g, 'galaxy'],
  [/ردمی/g, 'redmi'],
  [/مک\s*بوک/g, 'macbook'],
  [/ایر\s*پاد|air\s*pods?/g, 'airpod'],
  [/اپل/g, 'apple'],
  [/پرو/g, 'pro'],
  [/مکس/g, 'max'],
  [/مینی/g, 'mini'],
  [/اولترا/g, 'ultra'],
  [/پوکو/g, 'poco'],
  [/سامسونگ/g, 'samsung'],
  [/شیایومی|شیائومی|شیاومی/g, 'xiaomi'],
  [/واتچ|واچ/g, 'watch'],
  [/بادز/g, 'buds'],
  [/انر|هانر/g, 'honor'],
  [/پاور\s*بانک/g, 'powerbank'],
  [/\bpower\s*bank/g, 'powerbank'],
  [/ای\s*(?=\d)/g, 'a'],
  [/اس\s*(?=\d)/g, 's'],
  [/(^|\s)ا\s*(?=\d)/g, '$1a'],
  [/ایکس\s*(?=\d)/g, 'x'],
  [/نوت/g, 'note'],
  [/هندزفری/g, 'هدفون'],
  [/موتورولا/g, 'motorola'],
  [/ایر/g, 'air'],
];
export function normalizeSearch(value: string) {
  let str = latin(value)
    .toLowerCase()
    .replace(/ي|ى/g, 'ی')
    .replace(/ك/g, 'ک')
    .replace(/آ/g, 'ا')
    .replace(/[\u064b-\u065fـ]/g, '')
    .replace(/[-_+\u200c|.()،,/]/g, ' ');
  for (const [pattern, replacement] of searchWords) str = str.replace(pattern, replacement);
  return str
    .replace(/(iphone|samsung|galaxy|redmi|note|poco|pro|xiaomi|airpod)(?=[a-z0-9])/g, '$1 ')
    .replace(/\s+/g, ' ')
    .trim();
}
export function matchesSearch(text: string, query: string) {
  const target = normalizeSearch(text).replaceAll(' ', '');
  return normalizeSearch(query)
    .split(' ')
    .every((term) => target.includes(term));
}

export const specGroups = [
  {
    name: 'صفحه‌نمایش و طراحی',
    keys: [
      'اندازه نمایشگر',
      'نوع نمایشگر',
      'وضوح تصویر',
      'ابعاد',
      'ابعاد قاب',
      'وزن',
      'جنس بدنه',
      'فرم صفحه نمایش',
      'فرم صفحه',
      'گوریلا گلس',
      'بند',
      'جنس بند',
      'نوع قفل بند',
    ],
  },
  {
    name: 'سخت‌افزار و حافظه',
    keys: ['تراشه', 'پردازنده', 'گرافیک', 'حافظه داخلی', 'حافظه رم', 'سیستم عامل', 'سیستم عامل های سازگار'],
  },
  { name: 'دوربین', keys: ['دوربین اصلی', 'دوربین سلفی'] },
  {
    name: 'باتری و شارژ',
    keys: [
      'باتری',
      'قابلیت شارژ',
      'شارژر',
      'ظرفیت',
      'ولتاژ ورودی',
      'شدت جریان ورودی',
      'شدت جریان خروجی',
      'توان خروجی',
    ],
  },
  {
    name: 'ارتباطات و امکانات',
    keys: [
      'شبکه ارتباطی',
      'تعداد سیم کارت',
      'درگاه اتصال',
      'بلوتوث',
      'حسگرها',
      'مکان‌یاب',
      'ان‌اف‌سی',
      'جک ۳٫۵ میلی‌متری هندزفری',
      'میکروفن',
      'اسپیکر',
      'قابلیت مکالمه',
    ],
  },
];
export function productGroups(products: Product[]) {
  const keys = Array.from(new Set(products.flatMap((p) => Object.keys(p.specs))));
  const extra = keys.filter((k) => !specGroups.some((g) => g.keys.includes(k)));
  return [
    ...specGroups.map((g) => ({ ...g, keys: g.keys.filter((k) => keys.includes(k)) })),
    { name: 'سایر مشخصات', keys: extra },
  ].filter((g) => g.keys.length);
}

export function capacity(p: Product, field: 'ram' | 'storage') {
  const match = latin(p.name).match(
    field === 'ram'
      ? /رم\s*[:：]?\s*([0-9]{1,2})(?!\d)/
      : /حافظه(?:\s*داخلی)?\s*[:：]?\s*(\d+)|ظرفیت\s*(\d+)\s*گیگ/,
  );
  const attr = latin(p.specs[field === 'ram' ? 'حافظه رم' : 'حافظه داخلی'] || '').match(/\d+/)?.[0];
  return match?.[1] || match?.[2] || attr || '';
}

const faModel = (t: string) =>
  t
    .replace(/\bapple\s+(?=iphone|watch)/gi, '')
    .replace(/\biphone\s*/gi, 'آیفون ')
    .replace(/\bgalaxy/gi, 'گلکسی')
    .replace(
      /\b(redmi|poco|note|ultra|plus|pro\s*max|pro|mini|lite|max|watch|air|edge|moto|series|buds|flip|fold)\b/gi,
      (word) =>
        (
          ({
            redmi: 'ردمی',
            poco: 'پوکو',
            note: 'نوت',
            ultra: 'اولترا',
            plus: 'پلاس',
            promax: 'پرو مکس',
            pro: 'پرو',
            mini: 'مینی',
            lite: 'لایت',
            max: 'مکس',
            watch: 'واچ',
            air: 'ایر',
            edge: 'اج',
            moto: 'موتو',
            series: 'سری',
            buds: 'بادز',
            flip: 'فلیپ',
            fold: 'فولد',
          }) as Record<string, string>
        )[word.toLowerCase().replace(/\s/g, '')],
    )
    .replace(/\bmacbook/gi, 'مک‌بوک')
    .replace(/\bapple/gi, 'اپل')
    .replace(/\bair\s*pods?/gi, 'ایرپاد')
    .replace(/\s+/g, ' ')
    .trim();
// Display labels keep model numbers which frequently follow a pipe in the source title.
const accessoryNames: Record<number, string> = {
  30617: 'پاوربانک شیائومی PB200LZM',
  29787: 'ساعت هوشمند موبو K۱',
  29777: 'ساعت هوشمند موبو J۱',
  29524: 'ساعت هوشمند موبو H۱',
  29527: 'اسپیکر تسکو TS ۲۰۸۵',
  29516: 'اسپیکر سی‌یرا SR-SP۴۰۰۴',
  29503: 'اسپیکر سی‌یرا SR-۴۰۰۱',
  25573: 'گلکسی واچ ۸ سامسونگ',
  20909: 'اپل واچ سری ۱۰',
  20793: 'اپل واچ سری ۱۰',
  19757: 'شارژر بی‌سیم سامسونگ تریو',
  18396: 'گلکسی واچ ۶ کلاسیک',
  18105: 'هواوی واچ فیت ۳',
  16902: 'هواوی واچ GT۳ SE',
  15704: 'اپل واچ اولترا ۲',
  14633: 'شارژر ۲۰ وات اپل',
  14628: 'شارژر ۴۵ وات سامسونگ',
  14619: 'شارژر ۲۵ وات سامسونگ',
  14053: 'ایرپاد پرو نسل ۲ اپل',
  14049: 'ایرپاد ۳ اپل',
  13918: 'ساعت بلک‌ویو X۱ پرو',
  13912: 'ساعت بلک‌ویو W۱۰e',
  13910: 'ساعت بلک‌ویو W۱۰',
  13907: 'ساعت بلک‌ویو R۸',
  13738: 'گلکسی بادز FE سامسونگ',
  13733: 'گلکسی بادز ۲ پرو سامسونگ',
  13703: 'گلکسی واچ ۴ سامسونگ',
  13699: 'گلکسی واچ ۵ سامسونگ',
  13697: 'گلکسی واچ ۵ سامسونگ',
  13693: 'گلکسی واچ ۵ سامسونگ',
  13689: 'گلکسی واچ ۶ سامسونگ',
  13686: 'گلکسی واچ ۶ کلاسیک',
  12419: 'اپل واچ سری ۸',
  11147: 'اپل واچ سری ۹ SE',
  11143: 'اپل واچ سری ۹ SE',
  11136: 'اپل واچ سری ۹',
  11128: 'اپل واچ سری ۹',
  11098: 'ایرپاد ۲ اپل',
  11093: 'ایرپاد پرو ۲ اپل',
  11078: 'ایرپاد پرو ۲ اپل تایپ سی',
  9493: 'هندزفری انکر لیبرتی ایر ۲',
  9484: 'اپل واچ SE مدل ۲۰۲۲',
};
export function shortName(p: Product) {
  if (accessoryNames[p.id]) return accessoryNames[p.id];
  if (p.id === 25522) return p.name;
  const title = p.name
    .replace(/^(گوشی|موبایل|گوشی موبایل)\s*/, '')
    .replace(/^موبایل\s*/, '')
    .replace(/(?:حافظه|ظرفیت|دو سیم کارت|سازگار با دستگاه|\s+رم\s*\d+).*$/, '')
    .replace(/لپ تاپ مک بوک اپل مدل\s*\|/, '')
    .replace(/ساعت هوشمند اپل مدل\s*\|?/, 'اپل ')
    .replace(
      /(سامسونگ|شیائومی|آنر|هانر|اپل|نوکیا|موتورولا|هواوی)\s*،?\s*(?:مدل\s*)?(?:samsung|xiaomi|honor|apple|nokia|motorola|huawei)\b/gi,
      '$1 ',
    )
    .replace(/\s*،?\s*مدل\s*/g, ' ')
    .replace(/\s*\|\s*$/, '')
    .replace(/[“”"″]/g, '')
    .replace(/\s*\|\s*.*/, '')
    .replace(/\s*\(چین\)/, '')
    .replace(/گلوبال.*/, '')
    .trim();
  const used = p.category.startsWith('used-') && !title.includes('کارکرده');
  return (
    fa(
      faModel(title + (used ? ' کارکرده' : ''))
        .replace(/^اپل\s+آیفون/, 'آیفون')
        .replace(/اپل اپل/, 'اپل')
        .replace(/\s+/g, ' '),
    ) || fa(p.name)
  );
}
export function productCaption(p: Product) {
  const st = capacity(p, 'storage'),
    ram = capacity(p, 'ram');
  const size = p.category === 'watch' && p.name.match(/(\d+)\s*mm/i)?.[1];
  if (size) return `اندازه قاب ${fa(size)} میلی‌متر`;
  if (p.category === 'speaker') return 'قابل حمل و شارژی';
  if (st || ram)
    return [st && (st === '1' ? '۱ ترابایت' : `${fa(st)} گیگابایت`), ram && `رم ${fa(ram)} گیگابایت`]
      .filter(Boolean)
      .join('  |  ');
  if (p.id === 30617) return '۲۰٬۰۰۰ میلی‌آمپرساعت، ۱۸ وات';
  return categoryFor(p.category)?.name || p.brand;
}
export function detailsSummary(p: Product) {
  const s = p.specs;
  const cam = s['دوربین اصلی']?.match(/[\d۰-۹]+(?=\s*(?:mp|مگاپیکسل))/i)?.[0];
  const bat = s['باتری']?.match(/[\d۰-۹]{3,5}(?=\s*(?:mAh|میلی))/i)?.[0];
  const rows: [string, string][] = [
    [
      'حافظه داخلی',
      capacity(p, 'storage') === '1'
        ? '۱ ترابایت'
        : capacity(p, 'storage')
          ? `${capacity(p, 'storage')} گیگابایت`
          : '',
    ],
    ['حافظه رم', capacity(p, 'ram') ? `${capacity(p, 'ram')} گیگابایت` : ''],
    ['اندازه نمایشگر', s['اندازه نمایشگر']],
    ['دوربین اصلی', cam ? `${cam} مگاپیکسل` : ''],
    ['باتری', bat ? `${formatPrice(Number(latin(bat)))} میلی‌آمپرساعت` : ''],
    ['تراشه', s['تراشه'] || s['پردازنده']],
  ];
  for (const [key, value] of Object.entries(s))
    if (
      !rows.some(([k]) => k === key) &&
      value.length < 45 &&
      !['شرکت سازنده', 'رنگ بندی', 'گارانتی'].includes(key)
    )
      rows.push([key, value]);
  return rows.filter(([, v]) => v && v.length < 55).slice(0, 6);
}
const colors: [string, string][] = [
  ['مشکی', '#242630'],
  ['سرمه', '#253c60'],
  ['تیره', '#455269'],
  ['آبی', '#89bde5'],
  ['نقره', '#c5c8cd'],
  ['طوسی', '#9e9e9d'],
  ['خاکستری', '#777e84'],
  ['گرافیت', '#494a4d'],
  ['مدادی', '#4a4a4d'],
  ['بنفش', '#b6a4e1'],
  ['یاسی', '#d3bbee'],
  ['صورتی', '#f9adbf'],
  ['سبز', '#80c4a7'],
  ['زیتونی', '#909979'],
  ['طلایی', '#ddbf83'],
  ['نارنجی', '#ee782d'],
  ['قرمز', '#c13645'],
  ['زرد', '#fbdd62'],
  ['سفید', '#f6f6f6'],
  ['تیتانیوم', '#b6aa9c'],
];
export function productColors(p: Product) {
  const values = (p.specs['رنگ بندی'] || '').split('،');
  const result = new Map<string, string>();
  for (const v of values) {
    const c = colors.find(([k]) => v.includes(k));
    if (c) result.set(c[1], v.replace(/[a-zA-Z()\-]/g, '').trim());
  }
  return Array.from(result.entries());
}

export type Article = {
  slug: string;
  title: string;
  excerpt: string;
  date: string;
  image: string;
  tag: string;
  link: string;
};
export const articles: Article[] = articleIndex.map((a) => ({
  ...a,
  title: fa(a.title),
  date: new Intl.DateTimeFormat('fa-IR', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    timeZone: 'Asia/Tehran',
  }).format(new Date(a.date + '+03:30')),
  tag:
    a.title.includes('مقایسه') || a.slug.includes('-vs-')
      ? 'مقایسه'
      : /بهترین گوشی|معرفی 6|best/.test(a.slug + ' ' + a.title) && !a.title.includes('بررسی')
        ? 'راهنمای خرید'
        : /amoled|gauss/.test(a.slug)
          ? 'فناوری'
          : 'نقد و بررسی',
}));
export type Collection = {
  products: Product[];
  total: number;
  page: number;
  pages: number;
  brands: string[];
  storage: string[];
  ram: string[];
};
