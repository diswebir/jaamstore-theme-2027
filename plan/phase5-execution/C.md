# فاز۵ سازنده C — سند ۰۳ آرشیو/دسته/فیلتر (HEAD aad480f، بدون کامیت)

## ساخته شد (T13–T18)
- `core/src/Catalog/ArchiveQueryService.php` (جدید): رندر سرور از همان موتور REST فاز۳ (`QueryParams::parsePage` + `QueryCollection` فست exclude-own/کش نسل + DTO کارت)؛ برابری سرور/AJAX ساختاری، بدون مصرف rate-limit و بدون اسکن postmeta. شمارش دسته‌ها (visible+catalog، یک aggregate)، سقف قیمت دامنه، مونتاژ خانواده‌های دسته (سقف ۲۴، والد/پیش‌فرض خالی پنهان).
- `core/src/Catalog/FacetLanding.php` (جدید): تعریف کانونی facet (برندتنها ممنوع)، هش تعریف+base_path، تصمیم خالص ۳۰۱ (فقط تطابق دقیق تعریف+مسیر+صفحه۱)، rewrite ‏`/shop/landing/{slug}/` (+page)، ۴۰۴ نامک ناشناخته، robots/canonical فرود (اضافه‌فست=noindex)، سیم‌کشی یک‌خطی در `CatalogWiring::register` کنار BrandLanding.
- `Migration/Registry.php`: گام `20261219_005_landings` + نسخه اسکیما ۵ — DDL ‏`jaam_landings` (حاکم 00/04 §8) اصلاً در کد نبود و خواندن برند/facet با suppress روی جدول غایب بود؛ بدون این گام هیچ فرودی ساخته نمی‌شد. چک‌سام پین‌شده؛ تست نسخه در `Phase3FixATest` ‏۴→۵.
- `Migration/CatalogCanonicalUrl::robots()`: مرتب‌سازی/view/per_page تنها = index,follow (ماتریس §۲.۳)؛ قبلاً noindex بود. فیلتر/جستجو همچنان noindex، canonical پایه/خودش طبق قبل.
- `woocommerce/archive-product.php`: بازنویسی — خرده‌مسیر سلسله‌مراتبی، h1 (فرود/جستجو/دسته/همه محصولات)، شمارنده فارسی، نوار کپسولی زیر/هم‌سطح، چیپ لینکی (بدون JS هم کار می‌کند) + حذف همه (سقف ۸ + «+n فیلتر دیگر»)، سایدبار+شیت یک قرارداد (موجود/استعلامی، برند، قیمت فارسی، ویژگی‌های فست‌دار از جمله تب۵؛ گروه خالی پنهان، >۱۲ نمایش‌بیشتر+جستجوی گروه)، نوار ابزار ۴ مرتب‌سازی/نما/per_page ‏۲۴|۶۰/مرتب‌سازی موبایل، گرید از کارت B (`template-parts/catalog/product-card.php`، fallback حداقلی اگر نبود)، حالت خالی، صفحه‌بندی فارسی، توضیح دسته زیر صفحه‌بندی، شیت `<dialog>`، enqueue ماژولی `archive-filters.js` از خود قالب. هوک‌های وو به ترتیب پیش‌فرض می‌مانند (کال‌بک عنوان/شمارش/مرتب‌سازی/صفحه‌بندی/خرده‌مسیر پیش‌فرض برداشته شد تا تکراری نشود)؛ بدون core کاتالوگ = حلقه کلاسیک وو.
- `page-templates/template-categories.php` (جدید): کارت خانواده سطح اول + تصویر + زیردسته با شمارش فارسی/«بدون محصول».
- `assets/js/archive-filters.js` (جدید، gzip ‏۷٫۵KB): فقط `GET /catalog?context=catalog` (s→q، دسته از مسیر، page از مسیر؛ هرگز limit/view، بدون endpoint قطعه)، URL کانونی با ترتیب حاکم و حذف پیش‌فرض‌ها، pushState فقط پس از موفقیت، popstate، AbortController+توالی، aria-busy، خطا/آفلاین = حفظ وضعیت+URL قبلی و Toast «تلاش دوباره» (retry_after سرور در پیام)، شیت پیش‌نویس + شمارش پیش‌نمایش از total همان GET + اعمال واحد + برگشت فوکوس، قیمت فارسی زنده، رندر textContent-only. نما فقط URL (بدون refetch) و هیچ localStorageای نیست.
- `assets/css/shop.css`: افزوده انتهایی (لینک مرتب‌سازی/چیپ، per-page، intro/description، کارت خانواده، forced-colors، print) + بازسازی باندل shop/search.

## تست هدفمند (همه سبز)
- PHP ‏`tests/php/Phase5CTest.php` ‏۱۰/۱۰: برابری سرور/AJAX در بدون-q (catalog-only داخل، search-only بیرون)، s+فیلتر، دسته جاری، inquiry+attr تب۵؛ URL بدقالب/ثبت‌نشده؛ ماتریس robots/canonical؛ ۳۰۱ دقیق/مسیر دیگر/نزدیک/صفحه‌بندی/برندتنها؛ هش دو base_path؛ SEO فرود؛ خانواده‌ها.
- JS ‏`tests/js/phase5-c-archive.test.mjs` ‏۹/۹: URL کانونی، round-trip، نگاشت REST (بدون limit/view/s)، چیپ/حذف همه، قیمت فارسی.
- مرتبط: `Phase3FixATest` (رجیستری) و فیلتر هوک/کاننیکال در سوئیت کامل ۱۳/۱۳؛ `check-architecture` تمیز.
- زنده `tests/live/phase5-c-live-probe.py` ‏**۱۶/۱۶** + restore ‏home۲۰۰/۶ محصول (`C-live-probe.txt`): آرشیو/برابری شناسه سرور=REST/فرم+شیت/ماژول/canonical/مرتب‌سازی و نما index/برند شناخته noindex+چیپ/برند ناشناخته ۴۰۴/جستجو noindex/دسته/برگه دسته‌ها/۳۰۱ ترکیب/فرود ۲۰۰ index/فرود ناشناخته ۴۰۴. نکته: DB تست ۷۵۸ ردیف ایندکس کهنه از فیکسچرهای قبلی دارد (محصول منتشر ۶)؛ DTO گمشده‌ها را حذف می‌کند و برابری برقرار بود.

## باقی/برای یکپارچه‌ساز
- T19 فیکسچر+دیف بصری (V-A08..A16/M02/A53/A57) مال QA است؛ baseline انسانی ساخته نشد.
- `js-manifest.json` و کف پوشش JS برای `archive-filters.js` و مخرج پوشش PHP (۲ فایل جدید core) در یکپارچه‌سازی؛ بودجه JS مسیر shop با کارت B دوباره اندازه‌گیری شود.
- پس از رندر AJAX، اتصال دکمه‌های کارت B/Store فاز۶ روی گرید تازه لازم است (قلب/مقایسه در پاسخ عمومی نیست، طبق §۲.۲).
- ادمین ساخت رکورد فرود (سقف ۲۰/قفل/۳۰۱ تغییر تعریف) ساخته نشد؛ جدول+خواندن+۳۰۱ آماده است.
- گروه فست خالی طبق §۲.۴ پنهان است (تصمیم فاز۳ «disabled پایدار» در QueryCollection برای آرشیو اعمال نشد).
