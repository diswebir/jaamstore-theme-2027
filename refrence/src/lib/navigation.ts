import { type LucideIcon, BookOpen, Laptop, Headphones, Smartphone, RefreshCw } from 'lucide-react';
import { articles, categoryLink, subCategories } from './catalog';

export type NavLink = [string, string];
export type MenuGroup = {
  id: string;
  title: string;
  href: string;
  icon: LucideIcon;
  columns: { title: string; links: NavLink[] }[];
  feature: { label: string; title: string; image: string; href: string };
};
const brands: NavLink[] = subCategories('mobile-phone').map(({ name, slug }) => [
  name.replace('گوشی ', ''),
  categoryLink(slug),
]);
const magazineTitles: Record<string, string> = {
  'سامسونگ-گلکسی-a37-5g-بررسی': 'سامسونگ گلکسی A۳۷',
  'samsung-galaxy-a57-review': 'سامسونگ گلکسی A۵۷',
  'samsung-galaxy-s26-ultra-review': 'گلکسی S۲۶ اولترا',
  'samsung-galaxy-a54-review': 'سامسونگ گلکسی A۵۴',
  'samsung-galaxy-a54-vs-galaxy-a34': 'گلکسی A۵۴ و A۳۴',
  'oled-screen-vs-amoled-screen': 'نمایشگر اولد و امولد',
  'moto-edge40-vs-moto30-fusion': 'موتورولا اج ۴۰ و اج ۳۰',
  'iphone-13-pro-vs-iphone-15-pro': 'آیفون ۱۵ پرو و ۱۳ پرو',
};
const features = (key: string, limit: number): NavLink[] =>
  articles
    .filter((a) => a.tag === key)
    .slice(0, limit)
    .map((a) => [magazineTitles[a.slug] || a.title.split(/[:|،]/)[0], `/blog/${a.slug}`]);
const mobile = categoryLink('mobile-phone'),
  gear = categoryLink('janebi'),
  mac = categoryLink('apple-macbook'),
  stock = categoryLink('stock');
export const menuGroups: MenuGroup[] = [
  {
    id: 'phones',
    title: 'گوشی موبایل',
    href: mobile,
    icon: Smartphone,
    columns: [
      { title: 'برندهای محبوب', links: brands.slice(0, 6) },
      { title: 'سایر برندها', links: brands.slice(6) },
      {
        title: 'بر اساس قیمت',
        links: [
          ['تا ۵۰ میلیون تومان', mobile + '?max=50000000'],
          ['۵۰ تا ۸۰ میلیون', mobile + '?min=50000000&max=80000000'],
          ['۸۰ تا ۱۲۰ میلیون', mobile + '?min=80000000&max=120000000'],
          ['۱۲۰ تا ۲۰۰ میلیون', mobile + '?min=120000000&max=200000000'],
          ['بیش از ۲۰۰ میلیون', mobile + '?min=200000001'],
          ['لیست قیمت موبایل', '/daily-price'],
        ],
      },
    ],
    feature: {
      label: 'خانواده اپل',
      title: 'سری آیفون ۱۷',
      image: 'orange',
      href: '/product-category/apple-phone?q=آیفون+۱۷',
    },
  },
  {
    id: 'gear',
    title: 'لوازم جانبی',
    href: gear,
    icon: Headphones,
    columns: [
      {
        title: 'صدا و موسیقی',
        links: [
          ['هدفون و هندزفری', categoryLink('handsf')],
          ['ایرپاد اپل', categoryLink('handsf') + '?q=ایرپاد'],
          ['گلکسی بادز', categoryLink('handsf') + '?q=بادز'],
          ['اسپیکر', categoryLink('speaker')],
        ],
      },
      {
        title: 'ساعت هوشمند',
        links: [
          ['تمام ساعت‌ها', categoryLink('watch')],
          ['اپل واچ', categoryLink('watch') + '?brand=اپل'],
          ['گلکسی واچ', categoryLink('watch') + '?brand=سامسونگ'],
          ['ساعت هواوی', categoryLink('watch') + '?brand=هواوی'],
          ['ساعت موبو', categoryLink('watch') + '?brand=موبو'],
        ],
      },
      {
        title: 'تجهیزات موبایل',
        links: [
          ['کابل و شارژر', categoryLink('kabl')],
          ['پاوربانک', gear + '?q=پاوربانک'],
          ['گارد و گلس', categoryLink('guard')],
          ['فلش و مموری', categoryLink('ramm')],
        ],
      },
    ],
    feature: {
      label: 'گجت‌های پوشیدنی',
      title: 'ساعت هوشمند',
      image: 'ultra',
      href: categoryLink('watch'),
    },
  },
  {
    id: 'mac',
    title: 'مک‌بوک اپل',
    href: mac,
    icon: Laptop,
    columns: [
      {
        title: 'خانواده مک‌بوک',
        links: [
          ['مک‌بوک ایر', mac + '?q=مک‌بوک+ایر'],
          ['مک‌بوک پرو', mac + '?q=مک‌بوک+پرو'],
          ['تمام مک‌بوک‌ها', mac],
        ],
      },
      {
        title: 'حافظه داخلی',
        links: [
          ['۲۵۶ گیگابایت', mac + '?storage=256'],
          ['۵۱۲ گیگابایت', mac + '?storage=512'],
        ],
      },
      {
        title: 'حافظه رم',
        links: [
          ['۸ گیگابایت', mac + '?ram=8'],
          ['۱۶ گیگابایت', mac + '?ram=16'],
          ['۱۸ گیگابایت', mac + '?ram=18'],
        ],
      },
    ],
    feature: { label: 'سبک و قدرتمند', title: 'مک‌بوک ایر', image: 'air', href: mac + '?q=مک‌بوک+ایر' },
  },
  {
    id: 'used',
    title: 'گوشی کارکرده',
    href: stock,
    icon: RefreshCw,
    columns: [
      {
        title: 'انتخاب برند',
        links: [
          ['آیفون کارکرده', categoryLink('used-iphone')],
          ['سامسونگ کارکرده', categoryLink('used-samsung')],
          ['شیائومی کارکرده', categoryLink('used-xiaomi')],
        ],
      },
      {
        title: 'انتخاب حافظه',
        links: [
          ['۱۲۸ گیگابایت', stock + '?storage=128'],
          ['۲۵۶ گیگابایت', stock + '?storage=256'],
          ['۵۱۲ گیگابایت', stock + '?storage=512'],
        ],
      },
      {
        title: 'راهنمای خرید',
        links: [
          ['مقایسه محصولات', '/compare'],
          ['مشاوره با فروشگاه', '/contact'],
          ['سوالات متداول', '/faq'],
        ],
      },
    ],
    feature: {
      label: 'خرید اقتصادی',
      title: 'آیفون کارکرده',
      image: 'blue',
      href: categoryLink('used-iphone'),
    },
  },
  {
    id: 'journal',
    title: 'مجله جم',
    href: '/blog',
    icon: BookOpen,
    columns: [
      {
        title: 'موضوعات',
        links: ['نقد و بررسی', 'مقایسه', 'راهنمای خرید', 'فناوری'].map(
          (topic) => [topic, `/blog?topic=${encodeURIComponent(topic)}`] as NavLink,
        ),
      },
      { title: 'بررسی تخصصی', links: features('نقد و بررسی', 4) },
      { title: 'مقایسه‌های خواندنی', links: features('مقایسه', 4) },
    ],
    feature: {
      label: 'از مجله جم',
      title: 'بررسی ایرپاد پرو ۲',
      image: 'buds',
      href: '/blog/airpod-pro-2-review',
    },
  },
];
export const shortcuts: NavLink[] = [
  ['فروشگاه', '/shop'],
  ['همه دسته‌بندی‌ها', '/categories'],
  ['لیست قیمت', '/daily-price'],
  ['مقایسه محصولات', '/compare'],
];
export const helpLinks: NavLink[] = [
  ['پیگیری سفارش', '/tracing'],
  ['سوالات متداول', '/faq'],
  ['قوانین و مقررات', '/terms'],
  ['مجوزهای فروشگاه', '/licenses'],
  ['ارتباط با ما', '/contact'],
];
