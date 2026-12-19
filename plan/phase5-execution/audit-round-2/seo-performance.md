# ممیزی SEO/Performance فاز ۵ — دور ۲ (HEAD `a4dc9c7`)

**نمره: ۹٫۴/۱۰ — رأی تکمیل فاز ۵: نه** (زیر بار >۹٫۵؛ نقص اثبات‌شده باقی است).
SEO ‏۹٫۴، Performance ‏۹٫۴. هر چهار نقص اصلی دور ۱ در مسیر اصلی بسته شده‌اند،
اما چهار نقص اثبات‌شدهٔ کوچک‌تر (دو مورد تازه/نمایان‌شده در fix1) مانده است.
CWV طبق `fix-round-1/LEDGER.md` ‏C4 تعویق صریح است، نه PASS و در نمره
به‌عنوان شاهد سرعت شمرده نشد.

شاهد خودم (تست زنده اجرا نشد، سریالی با ارکستراتور):
PHP ‏`Phase5Fix1Test|Phase5HomepageTest` ‏۱۵/۱۵، `Phase5IntegrationTest` ‏۶/۶؛
JS ‏`phase5-fix1`+`phase5-d` ‏۲۱/۲۱؛ `check:version` و `check:css-bundles` سبز؛
`measure:js-minify` برای اعداد بودجه (مانیفست تولیدی‌اش برگردانده شد).

## بسته‌شدهٔ دور ۱ (راستی‌آزمایی کد)

1. **h1 خانه بدون هیرو**: `front-page.php:54-67` — عنوان اسلاید اول نباشد
   (هیرو غایب/خالی/عنوان خالی) h1 پنهان نام برند/سایت می‌آید؛
   `store-hero.php:54` فقط اسلاید اول h1 است. دقیقاً یک h1.
2. **LCP آرشیو**: `archive-product.php:682-683` چهار کارت اول `eager` و اولی
   `fetchpriority=high` (`product-card.php:160-167`)؛ کارت AJAX هم همین
   (`archive-render.js:67-68`).
3. **srcset/sizes**: هیرو مسیر attachment با `wp_get_attachment_image` +
   sizes ‏`(max-width:768px) 100vw, 1200px` و eager/fetchpriority اسلاید اول
   (`store-hero.php:25-32`)؛ گالری اصلی srcset/sizes از
   `wp_get_attachment_image_srcset/sizes('large')`
   (`single-product.php:149-152`، `gallery.php:33-40`) و تعویض تصویر در
   `gallery.js:38-47` srcset را هم عوض می‌کند.
4. **روزانه سقف/کش**: `MAX_ROWS=500`، کوئری `posts_per_page=501` (پروب
   capped صادقانه + پیام قالب `template-daily-price.php:191-195`)،
   `posts_per_page=-1` حذف (`DailyPriceQueryService.php:21-25,192-205`)؛
   کش transient ‏TTL ۳۰۰ با ابطال رویدادی و کلید generation
   (`DailyPriceCache.php:9-55`، ثبت در `jaamstore-core.php:719`)؛ تست
   cap/cache/ابطال در `Phase5Fix1Test:170-205` سبز. جزیره JSON و SSR هر دو
   زیر سقف‌اند (۵۰۰/۱۰۰).
5. **بودجه‌ها** (minified gzip اندازهٔ خودم؛ گراف اصلی main ‏۷۶۹۸):
   خانه JS ‏۱۱۸۷۱/۲۰۴۸۰ (۵۸٪)، آرشیو اولیه ۱۶۱۲۶/۲۲۵۲۸ (۷۲٪؛ با ماژول
   dynamic ‏`archive-render` ‏۲۶۲۱ هنگام اولین فیلتر هم ۱۸۷۴۷، ۸۳٪)،
   تک‌محصول ۱۶۳۷۵/۲۲۵۲۸ (۷۳٪)، روزانه ۱۳۸۳۵/۲۲۵۲۸ (۶۱٪). حاشیهٔ نازک
   دور ۱ (۹۷٪/۹۶٪) واقعاً برطرف شده؛ CSS بدون تغییر و `check:css-bundles`
   سبز. dynamic import فقط روی درخواست فیلتر است
   (`archive-filters.js:458`)، هم‌الگوی megamenu/header-search
   (`Enqueue.php:368-371`)، پس از بودجهٔ بار اولیه بیرون است.

## نقص‌های اثبات‌شدهٔ باقی‌مانده

1. **آرشیو تاکسونومی بیرون ماتریس canonical/robots** (نمایان‌شده با fix1 #5):
   `CatalogCanonicalUrl::currentContext()` فقط shop/دسته است
   (`CatalogCanonicalUrl.php:334-340`)؛ آرشیو `product_brand`/`pa_*` با فیلتر
   اجباری و UI فیلتر (`archive-product.php:76-137`) و `product_tag` روی
   canonical هستهٔ وردپرس + robots پیش‌فرض index می‌مانند — گونه‌های
   فیلتردار indexable برخلاف ماتریس فروشگاه/دسته (فیلتر = noindex).
2. **تصویر دیالوگ گالری eager و بزرگ**: `gallery.php:88-96` بدون
   `loading=lazy` و با `sizes=100vw` — در دیالوگ بسته هم دانلود می‌شود و
   ممکن است واریانت بزرگ‌تر از تصویر اصلی (LCP) بگیرد؛ بندانگشتی‌های
   ۶۴px هم `src` سایز `large` بدون srcset دارند (`gallery.php:68-74,106`)
   تا ۱۰ تصویر بزرگ برای بندانگشتی.
3. **مانیفست بودجهٔ JS کهنه**: بازتولید `measure:js-minify` با مانیفست
   کامیت‌شده فرق دارد — `archive-render.js` در مانیفست نیست و sha/بایت
   `archive-filters.js` و `main.js` قدیمی است؛ گارد بودجه به gzip خام
   برمی‌گردد (`Enqueue.php:1285-1310`، محافظه‌کارانه ولی حسابرسی بودجه
   دقیق نیست) و هیچ تستی drift مانیفست را نمی‌گیرد. ادعای STATUS
   «بودجه §۷ سبز» با مانیفست کهنه اثبات شده بود.
4. **تکرار بنرهای کناری خانه**: هیرو و side_banners هر دو فعال و اسلاید
   خالی ⇒ بنرها دو بار رندر می‌شوند (یک بار از کیس hero با side_banners،
   بار دوم از کیس side_banners) — `front-page.php:72-85`؛ h2/لینک/تصویر
   تکراری در صفحهٔ اصلی.

جزئیِ باز از دور ۱: `alt=""` گوی دسته/مجله
(`category-row.php:28`، `magazine-strip.php:25`)؛ هیروی URL خامِ بدون
attachment هنوز srcset ندارد (`store-hero.php:35-38`)؛ sizes گالری خروجی
عمومی وردپرس است نه عرض واقعی چیدمان؛ برای h1/eager/srcset تست واحد
نیست (فقط پروب زندهٔ STATUS)؛ h1 جایگزین اگر نام برند و عنوان سایت هر دو
خالی شوند باز هم نیست (`front-page.php:62-66`، پیش‌فرض برند هست).

## برای عبور از ۹٫۵

ماتریس canonical/robots برای تاکسونومی‌ها (۱)، lazy+srcset بندانگشتی و
دیالوگ (۲)، بازتولید مانیفست + تست drift (۳)، حذف رندر تکراری بنر (۴).
CWV همچنان تعویق صریح C4 تا فاز ۸/پیش از لانچ است، نه PASS.
