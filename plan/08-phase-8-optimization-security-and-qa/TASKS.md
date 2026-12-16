# فاز ۸ — تسک‌های اتمی (سئو تکنیکال، Schema، امنیت، کارایی و QA نهایی)

مرجع: `01-seo-schema-and-accessibility.md`، `02-performance-security-and-qa-checklist.md`.

استراتژی کلی: بخش زیادی از پایه‌ها در فازهای قبل ساخته شده (الگوی تایتل، ClassicMode،
امنیت ادمین با nonce/capability، skip link و ARIAهای اصلی). این فاز گپ‌های باقی‌مانده
را می‌بندد: متاتگ‌ها و JSON-LD خودکار (با تشخیص Yoast/RankMath و توقف خروجی داخلی)،
محدودیت نرخ سفارش/پیگیری، هرس فرانت‌اند و کش مگامنو، و چک‌لیست تحویل مستند.

---

## T1 — متاتگ‌های سئو (`inc/Seo/MetaTags.php`)

**هدف:** خروجی خودکار description/canonical/OpenGraph در `<head>` بدون تکرار با افزونه‌های سئو.

**موارد:**
- بساز خالص `build_for($ctx)`: description (برش ۱۶۰ نویسه)، canonical، `og:locale=fa_IR`، `og:title/description/url/type/site_name`، `og:image` در صورت وجود، `twitter:card`؛ پرچم `noindex` برای جستجو (بدون canonical/description تکراری).
- `current_context()` از بافت وردپرس: صفحه اصلی (توضیح از bloginfo/درباره فوتر)، محصول (چکیده/تصویر DTO)، نوشته، برگه، آرشیو دسته، جستجو.
- تشخیص Yoast/RankMath (`WPSEO_VERSION`/`RANK_MATH_VERSION`/کلاس‌ها) ← در صورت فعال بودن هیچ خروجی‌ای رندر نمی‌شود. الگوی تایتل از قبل در ThemeSetup است و دست نمی‌خورد.

**معیار پذیرش:** تست Unit روی `build_for` (محصول/مقاله/خانه/سرچ) و منطق suppression؛ خروجی واقعی فقط در نبود افزونه سئو.

---

## T2 — اسکیماهای JSON-LD (`inc/Seo/SchemaBuilder.php`)

**هدف:** داده ساختاریافته خودکار Store/Breadcrumb/Product/Article/FAQPage (فقط بدون افزونه سئو).

**موارد:**
- بسازهای خالص: `store()` از تب عمومی/تماس، `breadcrumb(items)`، `product(dto,url)` (برند، SKU، تصویر، offers با قیمت ریالی ×۱۰ و موجودی واقعی)، `article()`، `faq(sections)`.
- `breadcrumb_items()` از بافت: خانه + زنجیره دسته/صفحه + عنوان جاری.
- رندر در `wp_head`؛ Store فقط صفحه اصلی، Product روی تک‌محصول، Article روی نوشته، FAQ فقط وقتی بخش متاباکسی هست.

**معیار پذیرش:** تست Unit شکل خروجی‌ها (offers/موجودی/FAQ)؛ JSON معتبر با `wp_json_encode`.

---

## T3 — ممیزی و رفع گپ‌های دسترس‌پذیری

**هدف:** بستن گپ‌های باقی‌مانده WCAG روی پایه موجود (skip link، فوکوس طلایی، combobox و status از قبل هست).

**موارد:**
- ورودی جستجو: `aria-autocomplete="list"` + `autocomplete="off"`.
- `store.js`: برچسب داینامیک دکمه‌های علاقه‌مندی/مقایسه در حالت فعال («حذف از…») همگام با `aria-pressed`.
- بازبینی نهایی: toast با `role=status`، سوییچ مقایسه، دیالوگ‌های native، `bdi` در مشخصات و کدهای پیگیری — بدون تغییر ساختار.

**معیار پذیرش:** کامب‌باکس جستجو الگوی کامل‌تری دارد؛ دکمه دوحالته برای اسکرین‌ریدرstate را درست می‌خواند.

---

## T4 — محدودیت نرخ سفارش و پیگیری (`inc/Orders/RateLimiter.php`)

**هدف:** جلوگیری از اسپم ثبت سفارش و حدس کد پیگیری با Transient وردپرس.

**موارد:**
- `hit(bucket, ip, limit, window): bool` — کلید هش‌شده IP+bucket، شمارنده و پنجره زمانی در ترنزینت؛ نبود API ترنزینت ← fail-open.
- سیم‌کشی در OrdersController: ساخت سفارش ۵ در دقیقه/IP و پیگیری ۲۰ در دقیقه/IP؛ عبور از سقف ← خطای ۴۲۹ با پیام فارسی.

**معیار پذیرش:** تست Integration: سقف پر می‌شود ← رد؛ بعد از ریست پنجره ← قبول؛ IP متفاوت مستقل است.

---

## T5 — هرس فرانت‌اند و defer (`inc/Setup/FrontendPerformance.php`)

**هدف:** حذف دارایی‌های اضافی ووکامرس/jQuery بیرون بافت فروشگاهی و بارگذاری defer اسکریپت‌های قالب.

**موارد:**
- ‏`wp_enqueue_scripts` اولویت ۱۰۰: حذف `wc-cart-fragments` خارج از سبد/تسویه/حساب، `select2` خارج از تسویه/حساب، `jquery-migrate` خارج از بافت‌های فروشگاهی.
- فیلتر `script_loader_tag`: افزودن `defer` به هندل‌های jaamstore-*.
- حذف `wlwmanifest/rsd/shortlink` از هد (تکمیل clean_head موجود).

**معیار پذیرش:** در صفحه محصول/مقاله این هندل‌ها dequeue می‌شوند؛ در تسویه دست‌نخورده می‌مانند؛ اسکریپت‌های قالب defer می‌گیرند.

---

## T6 — کش گذرای مگامنو و دسته‌ها

**هدف:** کش Transient برای `MegaMenuResolver::resolve()` و `CategoryTree::families()` با باطل‌سازی خودکار.

**موارد:**
- کش فقط وقتی آرگومان override نیست؛ memo درون‌درخواستی + ترنزینت ۱۲ ساعته؛ کلید نسخه‌دار.
- ‏`CacheInvalidation`: هوک روی `save_post`/`delete_post`/`created_term`/`edited_term`/`delete_term`/`switch_theme` و آپدیت آپشن `jaamstore_options` ← پاک‌کردن هر دو کلید.

**معیار پذیرش:** تست Integration: خروجی دوم از کش می‌آید، بعد از flush تغییر می‌کند.

---

## T7 — ممیزی امنیت (مستند)

**هدف:** اثبات پوشش چک‌لیست امنیتی گام ۲ سند پلن روی کد فعلی + بستن گپ‌ها.

**موارد:**
- پنل: capability ‏(`manage_options`/`edit_post`/`manage_product_terms`) و nonce روی همه ذخیره‌ها و AJAX — بازبینی با grep و ثبت در چک‌لیست (از قبل برقرار، در فاز ۱–۲ ساخته شده).
- فرانت/REST: فراردهی خروجی‌ها، کوکی نشست HttpOnly/SameSite=Lax (فاز ۶)، و Rate Limit همین فاز (T4).
- ‏CSRF روی POSTهای نشست/سفارش: کوکی SameSite=Lax + بدون احراز نشست کاربری، ریسک عملی ندارد — در سند QA ثبت می‌شود.

**معیار پذیرش:** جدول ممیزی در QA-CHECKLIST.md با ارجاع به محل کد هر کنترل.

---

## T8 — چک‌لیست QA نهایی، تست و تحویل

**هدف:** سند QA-CHECKLIST.md (کلاسیک ادمین، داشبورد ۷ تبی، سناریوی بدون محصول/با محصول، بصری/رسپانسیو) + سوئیت سبز و کامیت.

**موارد:**
- تکمیل چک‌لیست سند پلن با وضعیت هر بند (تأییدشده با تست/کد یا نیازمند بررسی روی وردپرس واقعی — صادقانه مشخص شود).
- تست‌های جدید: MetaTags و SchemaBuilder (Unit)، RateLimiter و کش مگامنو (Integration).
- اجرای سوئیت کامل + lint + `node --check` + کامیت و پوش.

**معیار پذیرش:** سوئیت کامل سبز؛ چک‌لیست تحویل بدون بند «نامشخص».

## وضعیت اجرا

- [x] **T1** — `inc/Seo/MetaTags.php`: بساز خالص `build_for` (description برش‌خورده ۱۶۰، canonical، `og:locale=fa_IR`، OG/Twitter، robots برای جستجو) + `current_context()` (خانه/محصول/نوشته/برگه/آرشیو) + تشخیص Yoast/RankMath (`seo_plugin_active`) که کل خروجی را متوقف می‌کند؛ ثبت در Bootstrap. ارقام فارسی فقط در title/description اعمال می‌شود.
- [x] **T2** — `inc/Seo/SchemaBuilder.php`: Store (از تب عمومی/تماس، فقط خانه)، BreadcrumbList هم‌خوان با خروجی بصری، Product (offers با قیمت ریالی ×۱۰ و موجودی واقعی)، Article (تاریخ ISO از GMT، نویسنده)، FAQPage (فقط با پرسش متاباکسی)؛ خروجی فقط بدون افزونه سئو.
- [x] **T3** — اصلاح ورودی جستجو (`aria-haspopup=listbox` + `aria-autocomplete=list`) و برچسب داینامیک دکمه‌های علاقه‌مندی/مقایسه در `store.js` همگام با `aria-pressed`.
- [x] **T4** — `inc/Orders/RateLimiter.php` (Transient با کلید هش‌شده IP، fail-open) + سیم‌کشی: ساخت سفارش ۵/دقیقه و پیگیری ۲۰/دقیقه با خطای ۴۲۹ فارسی.
- [x] **T5** — `inc/Setup/FrontendPerformance.php`: حذف `wc-cart-fragments`/`select2` بیرون مسیر خرید و jQuery/migrate بیرون بافت فروشگاهی (ووکامرس روی صفحه محصول دست‌نخورده می‌ماند) + `defer` روی اسکریپت‌های `jaamstore-*`؛ تکمیل `clean_head` با حذف RSD/WLW/shortlink.
- [x] **T6** — `inc/Setup/FrontCache.php` (memo + Transient ۱۲ ساعته): کش `MegaMenuResolver::resolve()` (فقط مسیر بدون آرگومان) و `CategoryTree::families()`، باطل‌سازی روی save/delete پست و ترم، آپشن `jaamstore_options` و `switch_theme`.
- [x] **T7** — ممیزی امنیت با ارجاع خط‌به‌خط کد در `QA-CHECKLIST.md` (capability/nonce همه متاباکس‌ها و AJAX پنل، کوکی HttpOnly/SameSite=Lax، ثبت تصمیم CSRF برای مسیرهای مهمان).
- [x] **T8** — تست‌های جدید: `MetaTagsTest` و `SchemaBuilderTest` (Unit)، `Phase8RateLimitCacheTest` (Integration)؛ سوئیت کامل **201 تست / 951 assertion سبز (30 فایل)**، lint پارس **99 فایل PHP، 0 خطا**، `node --check store.js` سبز، کامیت و پوش.

**انحراف‌های آگاهانه:**
- کش‌های گذرا فقط برای مگامنو و خانواده‌های دسته — نه نتایج کوئری کاتالوگ (ایندکس متا خودش ارزان است و کش کوئری ریسک کهنگی قیمت دارد).
- حذف jQuery/ووکامرس فقط هندل‌های امن و شناخته‌شده؛ اسکریپت اصلی ووکامرس دست نمی‌خورد تا حالت آنلاین سالم بماند.
- Schema روی صفحات فروشگاهی فقط در نبود افزونه سئو رندر می‌شود (عین شرط پلن).
