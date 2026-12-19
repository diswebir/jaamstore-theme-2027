# سازنده B — فاز ۶ سند ۰۲ (مقایسه پیشرفته + سینی شناور) — JS-P6-T11 تا T17

HEAD شروع: 3a12a0d. کامیت/پوش نشد. refrence/ دست نخورد.

## فایل‌ها (فایل:خطِ شروع)

- `wp-content/plugins/jaamstore-core/src/Catalog/SpecCanonicalizer.php:1` — T11: spec_key یک ردیف، اولویت منبع (woo>panel>metabox، override پنل)، نرمال‌سازی مقدار (ارقام/نیم‌فاصله/حروف/واحد هم‌معنا GB=گیگابایت…)، خالی برنده نمی‌شود.
- `wp-content/plugins/jaamstore-core/src/Catalog/ComparisonBoard.php:1` — T12: مدل جدول از شکل IndexSource؛ گروه اطلاعات کلی (برند/قیمت/مدل/ظرفیت) + گروه‌های پنل + سایر الفبایی فارسی؛ diff روی مقدار نرمال؛ «—» خالی؛ ردیف همه‌خالی حذف؛ کمترین قیمت فقط موجود+قیمت‌دار و ≥۲ قیمت، تساوی همه؛ سقف ۱۵۰ ردیف با برش از انتهای سایر (نگاشت‌شده هرگز بریده نمی‌شود) + `truncated`؛ گزارش `other_frequent`. قیمت فقط از DtoProductAdapter/DtoPrice (استعلامی null).
- `wp-content/themes/jaamstore/page-templates/template-compare.php:1` — T13: رندر سرور از `?ids=` (حداکثر ۴، منتشرشده/قابل‌مشاهده)، سرستون چسبان (عکس/نام کوتاه/قیمت زنده/موجودی/حذف/سبد یا استعلام تلفنی یا مشاهده برای متغیر)، نشان متنی کمترین قیمت/متفاوت، حالت ۰ (دو کارت + ریل پیشنهاد)، ۱ محصول راهنما، دیالوگ انتخابگر با دسته‌های مادر داینامیک.
- `wp-content/themes/jaamstore/assets/css/compare.css` (افزوده انتهای فایل) — snap، محو لبه، نشان‌ها، اسکلتون انتخابگر، چاپ بدون تری/کنترل، forced-colors، موبایل: ستون برچسب چسبان راست + یک ستون کامل در ۳۲۰ (override چیدمان منتقل‌شده). باندل‌ها با `scripts/build-css-bundles.mjs` بازسازی شدند.
- `wp-content/themes/jaamstore/assets/js/compare.js:1` — T14+T13: فقط تفاوت‌ها + جستجوی نرمال فارسی، اشتراک دو پالایه، پیام+پاک‌کردن پالایه خالی؛ بازسازی بدون رفرش از فرگمنت همان صفحه با حفظ پالایه/اسکرول افقی، شکست = جدول قبلی+Toast؛ افزودن به سبد از Store و اعلام تغییر قیمت با قیمت تازه در سرستون.
- `wp-content/themes/jaamstore/template-parts/navigation/compare-tray.php:1` + `assets/js/compare-tray.js:1` — T15: شمارنده n از ۴، عکس/نام کوتاه/حذف تکی، پاک‌کردن، «مقایسه محصولات» (با ۱ محصول هم فعال)، کوچک‌سازی کپسول با ترجیح sessionStorage (افزودن جدید بازش نمی‌کند)، قرارداد نوارهای فاز ۱ (`data-jaam-bar=tray`، bars coordinator). کارت‌ها از `GET /catalog?context=catalog&ids=`.
- `wp-content/themes/jaamstore/assets/js/compare-picker.js:1` — T16: dialog با modal manager فاز ۱ (top-layer، حبس/بازگشت فوکوس، قفل اسکرول)، `context=catalog&q&category&per_page=24` (نه limit)، debounce از `COMPARE_PICKER_DEBOUNCE_MS` در timings.js، لغو درخواست قبلی (AbortController)، انتخاب‌شده غیرقابل‌افزودن، ناموجود قابل انتخاب با برچسب، اسکلتون/خطا/آفلاین/خالی+تلاش دوباره، انتخاب مودال را نمی‌بندد مگر سقف ۴، ریل پیشنهاد حداکثر ۸.
- `wp-content/themes/jaamstore/assets/js/compare-store.js:1` — آداپتور مشترک روی قرارداد واقعی Store سازنده A (`state.compare.ids`، `subscribe`، `toggleCompare/clearCompare`، `addToCart({productId})`): تکراری=«در مقایسه هست» و پنجمی=خطای سقف، بدون صدا زدن Store و بدون تغییر فهرست.
- مشترک حداقلی: `inc/Setup/Enqueue.php` (ثبت ۳ entry + context compare + اسکریپت‌های صفحه مقایسه)، `footer.php` (رندر تری به‌جز صفحه مقایسه)، `assets/js/main.js` (بار تنبل تری؛ سقف JS آرشیو جا نداشت)، `assets/css/navigation.css` (`.is-user-capsule` + `[hidden]`)، `assets/js/js-manifest.json` (با اسکریپت پروژه).
- T17: `tests/fixtures/compare/products.json` (هم‌کلید با برچسب متفاوت، واحد هم‌معنا، تکراری دو منبع، خالی، ناموجود، استعلامی، تساوی قیمت)، `tests/e2e/compare.spec.mjs` (V-A26 تا V-A31؛ ۲ستونه/کپسول/اسکرول موبایل فقط assert عملکردی). مسیر پلن `tests/visual/compare.spec.ts` بود؛ قرارداد مخزن `tests/e2e/*.spec.mjs` است و playwright فقط همان را می‌خواند.

## تست هدفمند (سوئیت کامل/زنده اجرا نشد)

- `phpunit --filter Phase6CompareBoardTest` → OK (7 tests, 36 assertions): نرمال‌سازی واحد/ارقام، اولویت منبع+override، dedupe/گروه/diff، تساوی کمترین قیمت + ناموجود/استعلامی بیرون + نشت‌نکردن قیمت استعلامی (777 در خروجی نیست)، تک‌محصول بدون کمترین، سقف ۱۵۰، رندر پوسته تری.
- `vitest run tests/js/phase6-compare.test.mjs` → 9 passed: پالایه‌ها، سقف/تکراری/حذف/پاک‌کردن/خطای Store، پارامتر انتخابگر، برچسب استعلامی.
- `php -l` و `node --check` همه فایل‌های جدید سبز.

## شکاف‌ها / وابستگی‌ها

1. Store سازنده A هنگام شروع نبود، اواسط کار آمد (`assets/js/store.js`)؛ آداپتور با شکل واقعی‌اش هم‌تراز شد، ولی `window.jaamStore` هنوز هیچ‌جا assign نشده و سیم‌کشی‌اش (قبل از main.js، یا رویداد `jaam:store`) با یکپارچه‌ساز/A است؛ وگرنه تری تنبل و هم‌گامی صفحه مقایسه فعال نمی‌شوند. `price_changed` در پاسخ cart/add هم هنوز نیست (compare.js هر دو شکل `priceChanged/price_changed`+`priceLabel` را می‌خواند).
2. endpoint بورد مقایسه در قرارداد REST نیست؛ بازسازی از فرگمنت `?ids=` همان صفحه است. اگر A endpoint بدهد، فقط fetch در compare.js عوض می‌شود.
3. نگاشت فاز ۳ `spec_key`/اولویت منبع ندارد: کلید = اسلاگ ویژگی، متاباکس هم‌برچسب با ویژگی dedupe می‌شود، و `spec_aliases`/`spec_priority` اختیاری از کانفیگ پنل خوانده می‌شوند ولی فیلد پنل ندارند (فاز ۲/۳). گزارش سایر پرتکرار در مدل هست، سطح مدیریتی‌اش نیست.
4. پیشنهادهای انتخابگر از کاتالوگ موجودها می‌آیند، نه هم‌دسته اولین انتخاب/ریل فاز ۵ (DTO کارت دسته ندارد).
5. تری در صفحه علاقه‌مندی‌ها: پوسته در فوتر هست ولی context اسکریپت آن صفحه (سند ۰۳) هنوز نیست؛ یکپارچه‌ساز context را اضافه کند. تست قدیمی `Phase5IntegrationTest::testRouteScriptsAndCssModules` با entryهای جدید نیازمند به‌روزرسانی است. دیف بصری/baseline اجرا نشد (زنده ممنوع بود)؛ اسپک آماده است.
