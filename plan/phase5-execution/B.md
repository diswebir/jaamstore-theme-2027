# فاز ۵ — سازنده B (سند ۰۲: کارت محصول + ریل افقی)

- پایه: `aad480f`؛ کامیت نشد؛ فقط فایل‌های جدید جدا، هیچ فایل مشترک/باندل/مانیفست دست نخورد.
- T08 از قبل در core بود (`DtoProductCard/DtoPrice/DtoProductAdapter`، فاز ۳): استعلامی ⇒ `price_toman=null`. دوباره ساخته نشد.

## فایل‌ها (همه جدید)
- `wp-content/themes/jaamstore/template-parts/catalog/product-card.php` (T09)
- `wp-content/themes/jaamstore/template-parts/catalog/product-rail.php` (T11)
- `wp-content/themes/jaamstore/assets/js/product-card.js` (T10)
- `wp-content/themes/jaamstore/assets/js/sliders.js` (T11)
- `wp-content/themes/jaamstore/assets/css/product-card.css` (تکمیلی؛ توکن‌محور)
- `tests/php/Phase5BTest.php`، `tests/js/phase5-b.test.mjs`

## قرارداد کارت
- ورودی: `['card'=>ProductCardDTO::toArray()|object, 'subtitle'=>?, 'cart_url'=>?, 'external_url'=>?, 'heading_level'=>2|3|4, 'state'=>['favorite','compare','in_cart']]`. DTO خراب (id/title/url نامعتبر) ⇒ هیچ خروجی.
- ماشین حالت §2.2 به همان ترتیب: `inquiry > unavailable > variable(از+انتخاب گزینه‌ها) > grouped/external(مشاهده) > sale(خط‌خورده+٪) > priced(سبد)`. ناموجود قیمت نشان نمی‌دهد و دکمه مرده ندارد؛ متغیر/گروهی/خارجی افزودن مستقیم ندارند.
- **بدون نشت استعلامی:** `is_inquiry` یا قیمت غایب/غیرصحیح/≤۰ ⇒ هر دو عدد قبل از هر خروجی دور ریخته می‌شوند؛ `money` با `state=inquiry` و بدون amount صدا زده می‌شود؛ نشان فروش/تخفیف حذف؛ در هیچ حالتی قیمت در `data-*` نیست. تست با DTO خرابِ دارای قیمت ذخیره‌شده (۹۸۷٬۶۵۴٬۳۲۱) اثبات می‌کند هیچ عدد/٪/دکمه سبدی بیرون نمی‌آید.
- سقف‌ها §2.4: عنوان ۲ خط (CSS موجود) + `aria-label` کامل؛ زیرعنوان ۱ خط (ورودی یا برند، نبود هر دو = حذف خط)؛ سواچ حداکثر ۴ hex معتبر + `+n` فارسی؛ تصویر ۱:۱ lazy با srcset اعتبارسنجی‌شده، خالی/شکسته ⇒ placeholder؛ حداکثر ۱ نشان (تخفیف > جدید؛ در استعلامی/ناموجود هیچ‌کدام).
- JS کارت: Store فاز ۶ تزریقی است (`toggleFavorite/toggleCompare/addToCart/refreshState` + `toast.show(msg,{type})`)؛ این فایل URL/نانس ندارد. خوش‌بینانه فقط قلب/مقایسه + برگشت هنگام خطا؛ سبد فقط پس از تأیید سرور تیک می‌خورد؛ کلیک دوم در pending نادیده؛ `nonce_expired/403` ⇒ یک refresh + حداکثر یک تکرار؛ آفلاین ⇒ پیام و بدون وضعیت خوش‌بینانه؛ سقف مقایسه پیام فهمیدنی؛ کارت هم‌محصول در چند ریل هم‌گام؛ `applyState()` برای push فاز ۶؛ قیمت هرگز از کارت ارسال نمی‌شود.
- ریل: اسکرول بومی + snap، حداکثر ۱۲ کارت، فلش‌ها `hidden` تا JS سرریز واقعی ببیند (بدون JS همه کارت‌ها در دسترس، کنترل مرده نیست)؛ گام = ۲ کارت، بدون گردش حلقوی، غیرفعال در دو سر، جهت از `direction` محاسبه‌شده (RTL منفی)، بازسنجی resize/ResizeObserver، فوکوس کارت بیرون‌نما را داخل می‌آورد.

## تست هدفمند (سبز)
- `phpunit --filter Phase5BTest`: ‏5/5، 57 assert (پنج حالت، نشت استعلامی، قیمت صفر/رشته‌ای، سقف‌ها، ریل ۱۲تایی).
- `vitest run tests/js/phase5-b.test.mjs`: ‏4/4 (برگشت خوش‌بینانه، کلیک‌دوبل=۱ درخواست، تیک سبد پس از تأیید + نانس، آفلاین، سرریز/RTL/گام ۲ کارت).
- سوئیت کامل/زنده/دیف بصری اجرا نشد (لین؛ T12 پس از یکپارچه‌سازی).

## یکپارچه‌سازی لازم (مالک: ارکستراتور)
1. `product-card.css` به برش کارت `globals.css` (باندل base) منتقل شود تا فروشگاه/جستجو هم بگیرند؛ قواعد تکراری `.swatches/.product-image/.product-bottom` از `storefront.css` حذف شوند.
2. `product-card.js`+`sliders.js` در Enqueue/main وصل شوند (lazy روی حضور `[data-jaam-product-card]/[data-jaam-rail]`) + js-manifest؛ Store واقعی فاز ۶ به `initProductCards` تزریق شود.
3. سازنده A در `template-parts/home/product-rails.php` کارت fallback خودش را دارد و `template-parts/product/card.php` می‌جوید؛ باید به `template-parts/catalog/product-card` (مسیر سند ۰۲) وصل و fallback حذف شود (کارت دوم ممنوع، §4 سند). خروجی fallback فعلی نشت عددی ندارد ولی ناقص است.
4. T12: فیکسچر/دیف بصری ماتریس README §2.1 پس از ۱و۲.
