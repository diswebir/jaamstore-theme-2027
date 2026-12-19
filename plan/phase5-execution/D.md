# فاز ۵ — سازنده D: تک‌محصول + قیمت روزانه (سند ۰۴، T20–T33)

پایه: `aad480f`. کامیت نشده. فقط سند ۰۴؛ فایل‌های جدا از سازنده‌های موازی.

## ساخته شد
- Core: `Catalog/VariationStateService.php` (ماشین حالت ۵وضعیتی+inquiry،
  option states، انتخاب اولیه URL/پیش‌فرض، payload سقف ۲۰۰ با truncated،
  offers §2.7 نمونه ۵۰ با هر دو کران و offerCount واقعی، گروهی با URL فرزند؛
  استعلامی: قیمت‌ها در سازنده null، خرید/ offers هرگز)،
  `Catalog/DailyPriceQueryService.php` (منبع واحد قیمت وو، ردیف
  priced/range/default_variation/inquiry، ناموجود با برچسب، updated_at بیشینه دامنه)،
  `Pricing/PriceFreshness.php` (مهر تغییر قیمت روی مقایسه پیش/پس ذخیره شیء +
  ۵ هوک نام‌دار سند؛ ذخیره تکراری و متای مستقیم مهر را جلو نمی‌برد؛ کهنگی
  آستانه پنل پیش‌فرض ۲۴س، نشان پیشخوان، تاریخ شمسی خالص)،
  `Catalog/ReviewGuard.php` (نانس فرم دیدگاه + حفظ متن در خطا با transient).
- قالب: `woocommerce/single-product.php` سه‌ستونه (گالری/مشخصات/باکس خرید،
  canonical پایه بدون پارامتر واریانت)، `template-parts/product/{gallery,
  variation-picker,buy-box,sticky-buy,specs,reviews,related}.php`،
  `page-templates/template-daily-price.php` (جستجو/برند/۴ مرتب‌سازی کلاینتی
  بدون پارامتر URL، canonical پایه + index,follow، بنر/کهنگی/updated-at شمسی،
  لینک ویرایش گروهی فقط `jaam_edit_prices`/`manage_options`، سقف ۱۰۰ ردیف نمایان).
- JS/CSS جدا: `variation-picker.js` (آینه ماشین حالت، بدنه خرید فقط
  product/variation/quantity/attribute بدون قیمت، pending مشترک باکس+نوار،
  بازیابی nonce_expired یک‌بار با همان Idempotency-Key، قیمت تازه سرور،
  fallback کلاسیک تا endpoint فاز ۶)، `gallery.js` (dialog/showModal،
  کیبورد RTL/سوایپ/بازگشت فوکوس)، `sticky-buy.js` (قرارداد نوار فاز ۱)،
  `daily-price.js`، `reviews.js`، `single-product.css`، `daily-price.css`.
- مشترک (کمینه): ۲ خط register در `jaamstore-core.php`؛ فیلد
  `daily_price_stale_hours` در OptionsSchema تب ۵.

## شاهد
- PHPUnit هدفمند `Phase5DTest`: ‏12/12 (157 assertion) — ۵ وضعیت،
  option states، URL نامعتبر، دیوار استعلامی، سقف payload، offers
  ‏۲۰۰→نمونه ۵۰ با هر دو کران (خریدنی و ناموجود)، ردیف‌های روزانه،
  کهنگی/شمسی (۲۸ آذر ۱۴۰۵)، قرارداد قالب‌ها.
- Vitest `phase5-d.test.mjs`: ‏13/13 — آینه حالت، سرور ساختگی خرید
  (بدنه بدون قیمت، بازیابی نانس، قیمت تازه، آفلاین)، نوار چسبان،
  فیلتر/مرتب‌سازی روزانه (استعلامی آخر).
- زنده: تک‌محصول واقعی WP تستی 200، باکس خرید+canonical پایه+جزیره داده؛
  `check-architecture` سبز؛ lint PHP همه فایل‌های D سبز.

## مانده برای یکپارچه‌سازی (E)
- برگه سیستمی `/daily-price/` در WP تستی ساخته نشده (404)؛ ساخت برگه با
  قالب `template-daily-price.php` + پروب زنده جدول/کهنگی.
- CSSهای جدا داخل باندل shop و JSها داخل گراف/بودجه shop تا سقف §۷ سنجیده شود؛
  کارت مشابه با پارت کارت سند ۰۲ (سازنده B) جایگزین شود.
- دیف بصری V-A17..V-A25 و فیکسچر T33، پذیرش بچ/CSV/هم‌زمانی T30–T32 روی
  فیکسچر فاز ۲، و endpoint سبد فاز ۶ (فعلاً fallback کلاسیک وو).
- محصول گروهی در جدول روزانه: بدون قیمت فرزند = استعلامی (سند حکم جدا ندارد).
