# فاز ۴ — سازنده B: مگامنوی دسکتاپ (04/02، T13–T22) — HEAD 78ae11f، بدون کامیت

## تحویل (فایل جدا از header/mobile؛ refrence دست‌نخورده)
- `jaamstore-core/src/Catalog/MegaMenuResolver.php` — DTO حاکم `00/04 §4` دقیق (`sections[{key,label,url,icon,columns[{title,url,links[{label,url,badge}]}],featured{image,label,title,subtitle,url}|null}]`) از تب۳ + دسته/برند/مقاله واقعی؛ صفر هاردکد.
  - auto: زیردسته‌های زنده `product_cat` با `term_order`+نام؛ افزودن/حذف زیردسته بدون پنل منعکس؛ تخت=یک ستون، تو‌در‌تو=ستون به‌ازای فرزند.
  - manual: لینک فیلتردار کانونی با `CatalogCanonicalUrl` (ترتیب ثابت، بدون `view`/پارامتر اضافه)، برند باید واقعی باشد (کلیدهای ایندکس)، لینک تایپی `brand_key/category_id/article_id`، مرده/پیش‌نویس/`javascript:`/http خارجی حذف بی‌صدا، https خارجی مجاز.
  - «بدون محصول»: شمارش `visible+catalog` از aggregate ایندکس (facets اجداد را دارند؛ hidden/search-only/پیش‌نویس صفر)؛ با اولین محصول خودکار می‌رود.
  - مجله: فقط `publish`، تازه‌ترین اول (با `article_category_ids` در گروه).
  - سقف‌ها از `OptionsSchema` خوانده می‌شوند (نه عدد دوم)؛ گروه بیش‌ازسقفِ ذخیره‌شده کلاً رد + `warnings()`/`jaam_megamenu_health_warning`، بدون برش خاموش؛ آیکون بیرون allowlist قالب ⇒ `icon=null`؛ پرومو با زیرعنوان، تصویر پیوست/preset نامعتبر ⇒ کارت حذف، منو سالم.
  - `fromWordPress()`: ۱ کوئری ترم + ۱ aggregate شمارش + ۱ کوئری مقاله + برند ایندکس؛ بدون N+1.
- `jaamstore-core/src/Support/MegaMenuCache.php` — کلید `jaam_megamenu_dto_v{schema}_{hash}`، TTL سقف ۱۲ساعت، ابطال رویدادی §3.4 (آپشن/ترم product_cat/وضعیت محصول و مقاله/ویرایش برگه/حذف)، single-flight (poll ۱۰ms تا ۱۰۰ms، degrade سقف ۴/۲۰)، بدون داده کاربر؛ فیلترهای `jaamstore_megamenu_groups` (مصرف دراور C) و `jaamstore_megamenu_dto`؛ یک خط `register()` در بوت‌استرپ core.
- `theme/template-parts/navigation/desktop-megamenu.php` — فقط DTO از `$args['megamenu']` (یا کش core)؛ نوار `.nav-inner` + دکمه دسته‌بندی (aria-haspopup/expanded/controls) + لینک‌های نوار/مقایسه با بج/مشاوره تب۲ از `$args`؛ پنل `#mega-menu` ریل+ستون+پرومو+پرده، بسته=`hidden`، escape کامل، `<small>بدون محصول</small>`، زیرعنوان خالی=بدون خط.
- `theme/assets/js/megamenu.js` — جدا از `navigation.js` موبایل و `header-search.js`؛ تایمرها فقط `timings.js` (165/115/140/220)، حرکت مورب نمی‌بندد، کلیک قفل/پرده/اسکرول می‌بندد، کیبورد Enter/جهت‌ها RTL/Escape/Tab، زیر ۹۶۰ فعال نمی‌شود، رویداد `jaam:megamenu-open` و شنیدن `jaam:search-open` (هم‌نشینی جستجو).
- `navigation.css`: فقط ۲ قاعده انتهایی (`[hidden]` واقعی + مخفی زیر ۹۶۰)؛ بقیه کلاس/توکن z موجود بود.
- تست هدفمند اول (قرمز→سبز): `tests/php/Phase4BTest.php` (7) + `tests/js/phase4-b.test.mjs` (4).

## شاهد
- `phpunit --filter Phase4BTest` OK (7/33)؛ `--filter 'Phase4|IconsTest'` OK (31/308)؛ vitest phase4-b+shell-nav+header-search: 23/23؛ `check-architecture` clean؛ php -l و node --check سالم. PHP از باینری portable ‏`~/workspace/wordpress-test/runtime/php/php`.

## یکپارچه‌سازی لازم (ارکستراتور/A؛ دست نزدم)
1. `header.php`: رندر `template-parts/navigation/desktop-megamenu` با `nav_links/consult/compare` از پنل.
2. `main.js`: `import { initDesktopNavigation } from './megamenu.js?ver=…'` + صدا زدن؛ جستجو هنگام بازشدن `jaam:search-open` بفرستد.
3. بازسازی CSS bundle بعد از قاعده `[hidden]`.

## گپ‌های صادقانه
- اسکیمای تب۳ واقعی toggle «بدون محصول» و انتخاب دسته مجله ندارد: برچسب همیشه پویا روشن است و مجله فقط با کلید آینده `article_category_ids` فعال می‌شود (Resolver آماده است)؛ افزودن فیلد به اسکیما کار فاز۲/یکپارچه‌سازی است.
- قفل transient fallback اتمیک کامل نیست (object-cache پایدار `wp_cache_add` اتمیک است)؛ قفل SQL اتمیک فاز۳ (`INSERT IGNORE`) در یکپارچه‌سازی به این کش وصل شود.
- اثبات زنده WP/بصری V-D01..05 و axe و بودجه README §۷ روی فیکسچر ۷۵۲ انجام نشد (تست واحد/قرارداد سبز است)؛ گیت فاز با آن‌ها بسته شود.
