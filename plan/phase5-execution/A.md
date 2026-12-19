# فاز ۵ — سازنده A: خانه داینامیک (سند ۰۱، JS-P5-T01..T06)

HEAD مبنا: `aad480f` — کامیت نشده (دستور). فایل جدا؛ فایل مشترک (Enqueue/functions/اسکیما) دست نخورده. `refrence/` فقط خوانده شد (نام کلاس‌های CSS موجود در `storefront.css`).

## ساخته شد
- `wp-content/plugins/jaamstore-core/src/Options/HomepageSettings.php` — DTO تنظیمات تب ۴ پنل: ترتیب/فعال‌بودن ۸ بخش، سقف تعداد §2.2 (هیرو ۶، کناری ۲، گوی ۱۲، دوگانه دقیقاً ۲ وگرنه حذف، مزیت ۲–۴، برند ۸)، لینک فقط http/https (خالی = غیرقابل‌کلیک)، ردیف خراب با هشدار صریح حذف، بدون برش خاموش متن (سقف متن مال فاز ۲/decoder). برند پنل فقط با `brand_key` کانونی؛ ردیف نام/لینک (دسته) هرگز کاشی برند نمی‌شود.
- `wp-content/plugins/jaamstore-core/src/Catalog/HomepageQueryService.php` — انتخاب خالص ریل‌ها (دستی با حفظ ترتیب، ویژه، تخفیف‌دار، جدیدترین موجودِ دسته؛ سقف ۱۲؛ پیش‌نویس/خصوصی/رمزدار/مخفی حذف بدون جایگزینی تصادفی)، `brandTiles` فقط از DTO فست برند با count ‏visible+catalog>0 و لینک `shop?brand={key}`، آداپتور WP یک‌کوئری برای ردیف محصول + مجله (۳ نوشته منتشرشده) + گوی دسته (پنل یا تیک `_jaam_show_in_orbs` با ترتیب `_jaam_orb_order`).
- `wp-content/themes/jaamstore/front-page.php` — چیدمان از پنل، داده واقعی OptionsStore/Woo، راهنمای «اولین محصول» فقط `edit_products` + هر دو ریل خالی (در HTML مهمان نیست)، اسکریپت اسلایدر فقط با ≥۲ اسلاید.
- `template-parts/home/{store-hero,category-row,product-rails,brand-tiles,magazine-strip,benefits}.php` — DTO-only، بخش خالی = بدون مارکاپ، تصویر اول هیرو `fetchpriority=high` بدون lazy و بقیه lazy با ابعاد ثابت، `.decision-links`/`.rail-section` لنگرهای V-A04/V-A03، آیکون نامعتبر مزیت = پیش‌فرض رجیستری.
- `assets/js/hero-slider.js` — ماشین حالت §2.3: `goTo` واحد (سوایپ/کیبورد/دکمه/نقطه)، توقف هاور/فوکوس/تب مخفی/reduced-motion، زمان فقط از `timings.js:heroDwellMs`، بدون JS اسلاید اول SSR.
- `tests/php/Phase5HomepageTest.php` — تست هدفمند اول نوشته و قرمز دیده شد، بعد سبز.

## تست
`php vendor/phpunit/phpunit/phpunit tests/php/Phase5HomepageTest.php` → OK (6 tests, 45 assertions). `php -l` همه فایل‌ها و `node --check hero-slider.js` سالم. (php سیستم نیست؛ از `~/workspace/wordpress-test/runtime/php/php` استفاده شد.)

## شکاف/وابستگی (صریح، جعل نشده)
1. کارت محصول سند ۰۲ (`template-parts/product/card.php`) و DTO قیمت روزانه: ریل به آن واگذار می‌کند و فیلتر `jaamstore_homepage_cards` نقطه اتصال core است؛ تا آن زمان کارت حداقلی عنوان/لینک/تصویر بدون قیمت (قیمت هاردکد/حدسی نیست).
2. فست برند ایندکس: فیلتر `jaamstore_homepage_brands` باید از QueryIndexReader پر شود؛ بدون آن بخش برند حذف می‌شود (از دسته ساخته نمی‌شود). اسکیمای فعلی `brand_items` فیلد `brand_key` ندارد — افزودنش کار فاز ۲/یکپارچه‌سازی است.
3. «همه دسته‌ها»: فیلتر `jaamstore_all_categories_url` با پیش‌فرض لینک فروشگاه Woo؛ نگاشت برگه سیستمی جدا در اسکیما نیست.
4. T07 (فیکسچر/دیف بصری V-A01..V-A05) و گیت G5 انجام نشده؛ CSS اسلایدهای غیرفعال/چاپ/forced-colors نیازمند بررسی بصری در یکپارچه‌سازی است.
5. یادداشت کاتالوگ در §۱ آمده ولی در اسکیمای پنل/تسک‌ها فیلد ندارد — ساخته نشد.
