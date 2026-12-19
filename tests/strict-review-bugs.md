# گزارش باگ‌های بازبینی سخت‌گیرانه (Strict Review)

بازبینی کامل کد قالب (PHP، JS، قالب‌ها) با چرخهٔ دیباگ درجا. هر باگ در همان لحظهٔ کشف
اصلاح و با ابزارهای `tests/` (باتری ۷تایی با `strict-prepend.php` + phpcs + تست‌های مرورگر)
تأیید شد. شناسه‌های B در ترتیب کشف مرتب‌اند.

| شناسه | فایل (خط) | طبیعت باگ | اصلاح | شاهد |
|---|---|---|---|---|
| B1 | `inc/Store/Session.php:178` | خواندن `quantity` از رشته: `$entry[1]` روی رشتهٔ `"15"` یک کاراکتر برمی‌گرداند (۵) | بررسی `is_array` + تبدیل صریح `(int)` و کلاپ `1..20` | `tests/phase6.php` (نشست و سقف‌ها) |
| B2 | `inc/Store/Rest.php:92-93` | پارامترهای `page`/`per_page` بدون کلاپ عددی — مقدار غیرعددی/منفی مستقیم به کوئری می‌رفت | helper `self::int()` با کلاپ (`page 1..10000`، `per_page 1..MAX_PAGE`) | `tests/phase8.php` (REST) |
| B3 | `inc/Store/Rest.php:43` (`shape()`) | خروجی `price` با واحد خام فروشگاه (ریال) ولی برچسب «تومان» — جای نمایش/محاسبهٔ JS ده‌برابر اشتباه بود | `shape()` پس از B4 به تومان تبدیل می‌کند؛ `price_toman` هم‌ارز | `tests/storefront.php`، `tests/phase8.php` |
| B4 | `inc/UI/Money.php` / زنجیرهٔ قیمت | عدم تطابق واحد خام ↔ تومان در مسیرهای نمایش و اتصال B3 | یکسان‌سازی واحد در `shape()` و `Money` (تومان در خروجی JS، ریال در ذخیره) | باتری ۷تایی |
| B5 | `inc/Store/RateLimit.php:17` | `identity()` به کوکی تکیه داشت (بدون وابستگی به نشست WP) — جعل/دور زدن سقف با پاک کردن کوکی | هویت فقط از نشست/کاربر وردپرس (بدون کوکی) | `tests/phase8.php` (سقف نرخ) |
| B6 | `inc/Seo/JsonLd.php:29` | `wp_json_encode` بدون `JSON_HEX_TAG` — رشتهٔ نوشته‌شده توسط مدیر حاوی `</script>` از تگ `<script>` فرار می‌کرد (شکستن صفحه/XSS) | افزودن `JSON_HEX_TAG` به پرچم‌ها | `tests/phase8.php` (JSON-LD، رمزگذاری) |
| B7 | `inc/Seo/JsonLd.php:158-160` | پیشنهاد قیمت در JSON-LD همیشه `IRR = تومان×10` بود؛ با ارز غیرIRR مبلغ غلط | شرطی با `get_woocommerce_currency()`؛ فقط برای IRR ×۱۰ | `tests/phase8.php:415` (سوزن فراری‌شده) |
| B8 | `inc/Navigation/MegaMenuResolver.php:150-151` | `get_term_link` ممکن است `WP_Error` برگرداند و cast به `string` یک URL خراب می‌ساخت | نگهبان `is_wp_error` قبل از استفاده | `tests/phase4.php` (resolver) |
| B9 | `inc/Setup/ThemeSetup.php:80` | `stripFrontend` جی‌کوئری را حذف می‌کرد؛ در نتیجه `variants.js` (وابسته به `wc-add-to-cart-variation`) و `wc-add-to-cart` محصولات متغیر/فروشگاه بی‌صدا حذف می‌شدند — زنجیرهٔ متغیرها مرده بود | نگه‌داشتن سه‌گانهٔ jquery فقط در سطوح ووکامرس (`is_product/is_woocommerce/is_shop/is_search`)؛ سبد/تسویه/حساب همچنان پاک‌سازی‌شده | `tests/phase8.php` (دارایی‌های شرطی؛ ۱۵۲ چک) |
| B10 | `inc/Bootstrap.php:21` | closure هوک `clean_post_cache` پارامتر `\WP_Post` الزامی داشت — فراخوانی هوک با ۱ آرگومان `ArgumentCountError` مرگبار می‌داد | `($id, $post = null)` + نگهبان `instanceof \WP_Post` | باتری سخت‌گیرانه (بدون exception) |
| B11 | `inc/Admin/Content.php:32` | تقسیم متن کلاسیک با `preg_split` روی H2/H3 بدون بدنه — کلید تعریف‌نشدهٔ `$parts[$i + 1]` (هشدار strict) | `?? ''` | باتری سخت‌گیرانه (لاگ خالی) |
| B12 | `inc/Catalog/AttributeMapper.php:149` | کلید تعریف‌نشدهٔ `$color['name']` در ردیف‌های `_jaam_colors` | `($color['name'] ?? '') ?: $color['hex']` | باتری سخت‌گیرانه |
| B13 | `comments.php:19`، `template-parts/magazine/card.php:43`، `single.php:85` | تاریخ شمسی از رشتهٔ محلی با `strtotime`/`get_post_time('U')` (بدون GMT) — با منطقهٔ زمانی غیرUTC (مثل تهران) نمایش تاریخ `+۳:۳۰` جابه‌جا می‌شد (برای پست شبانه حتی روز بعد) | استفاده از `comment_date_gmt` / `post_date_gmt` / `get_post_time('U', true)` — timestamp درست | `tests/phase7.php` (دیدگاه/کارت) + `tests/phase6.php` |
| B14* | `template-parts/navigation/desktop-megamenu.php` (حلقهٔ ردیف‌ها) | ظنّ «هایجک شدن تریگر همه‌دسته‌ها توسط ردیف با `url` خالی» بررسی و **رد شد**: `Permalinks::links` در `Bootstrap::settings('header')` عمداً url ردیفِ دسته‌بندی را وقتی نقش حل‌نشده خالی می‌کند و همان ردیف، تریگر طبیعی است؛ اصلاح پیشنهادی باعث +۱ لینک اضافه و سرریز چیدمان در `phase6/7-browser` می‌شد → **بازگردانده شد** | بدون تغییت (رفتار فعلی عمدی است) | `tests/phase6-browser.cjs` / `tests/phase7-browser.cjs` (پس از بازگردانی سبز) |

\* B14 به‌عنوان رکورد شفافیت ثبت شده: اصلاحِ پیشنهادیِ اولیه خودش باگ بود و درجا
بازگردانده شد. نکتهٔ باقی‌ماندهٔ شناخته‌شده (عمدی، وابسته به داده): ردیف‌های منو با
`url` خالی در نمایش‌دهنده‌های دسکتاپ با `href=""` رندر می‌شوند که در پیکربندی پیش‌فرض
و تست‌ها به همین شکل تکیه شده است (فوتر و دراور موبایل ردیف خالی را رد می‌کنند).

## وضعیت نهایی

- باتری PHP سخت‌گیرانه (۷ مجموعه): `normalizer، backfill، storefront، phase4 (171)، phase6، phase7 (121)، phase8 (152)` — همگی OK با `STRICT_REVIEW_LOG` خالی.
- `phpcs --standard=phpcs.xml` — بدون خطا.
- تست‌های مرورگر `phase4/phase6/phase7` محلی سبز؛ `storefront-browser` در CI
  (playwright-core@1.55.0 + @sparticuz/chromium@140.0.0) ملاک است چون نسخهٔ محلی
  کرومیوم metrics متفاوتی دارد (در CI آخرین اجرای سبز: run 50360794886 روی `950310e`).
