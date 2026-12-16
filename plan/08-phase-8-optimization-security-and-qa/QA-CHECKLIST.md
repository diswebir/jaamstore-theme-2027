# چک‌لیست QA و تحویل نهایی — فاز ۸

وضعیت هر بند با ارجاع به محل پیاده‌سازی/تست. بندهای «نیازمند وردپرس واقعی» کد کامل
دارند اما تأیید بصری/اجرایی‌شان فقط روی نصب واقعی ممکن است.

## ۱. امنیت (ممیزی کد — T7)

| کنترل | وضعیت | محل |
|---|---|---|
| پنل تنظیمات: `manage_options` + nonce روی AJAX | ✅ برقرار | `inc/Admin/ThemeOptions/AjaxHandlers.php:39-42` |
| متاباکس مقاله/محصول/برگه خدمات: nonce + `edit_post` | ✅ برقرار | `inc/Admin/MetaBoxes/ArticleMetaBox.php:68,80`، `ProductMetaBox.php:209,221`، `ServicePagesMetaBox.php:386,398` |
| متاباکس دسته: nonce + `manage_product_terms`/`manage_categories` | ✅ برقرار | `inc/Admin/MetaBoxes/CategoryTermMeta.php:85,88` |
| پاک‌سازی فیلدها هنگام ذخیره | ✅ برقرار | سانیتایزرهای `inc/Admin/ThemeOptions/OptionsSanitizer.php` و متاباکس‌ها |
| فراردهی خروجی فرانت (`esc_html/attr/url`) | ✅ برقرار | همه پارتیال‌ها؛ گیت trusted-HTML (ADR-11) برای HTML دستی مدیر |
| کوکی نشست `jaam_session` با HttpOnly + SameSite=Lax | ✅ برقرار | `inc/Store/SessionStore.php:111-119` |
| Rate Limit روی `POST /orders` (۵/دقیقه/IP) و `GET /orders` (۲۰/دقیقه/IP) | ✅ جدید | `inc/Orders/RateLimiter.php` + سیم‌کشی در `OrdersController`؛ تست `Phase8RateLimitCacheTest` |
| CSRF روی POSTهای نشست/سفارش | ✅ مستند | نشست مهمان کوکی SafeSite=Lax دارد و سایدکاربری احرازشده ندارد؛ ریسک عملی CSRF روی این مسیرها ناچیز است. در صورت افزودن حساب کاربری، nonce لازم می‌شود. |

## ۲. سئو و اسکیما (T1–T2)

| مورد | وضعیت | محل |
|---|---|---|
| الگوی تایتل «%s \| جم استور» | ✅ از قبل | `ThemeSetup::title_parts` |
| Description پویا (چکیده/مشخصات محصول، برش ۱۶۰) | ✅ جدید | `inc/Seo/MetaTags.php` |
| Canonical + `og:locale=fa_IR` + OG/Twitter | ✅ جدید | همان |
| توقف خروجی با Yoast/RankMath | ✅ جدید | `MetaTags::seo_plugin_active()` |
| JSON-LD: Store (خانه)، Product (تک‌محصول)، Article (نوشته)، FAQPage (متاباکس)، BreadcrumbList | ✅ جدید | `inc/Seo/SchemaBuilder.php` |
| جستجو `noindex` | ✅ جدید | `MetaTags::build_for` |

## ۳. کارایی (T5–T6)

| مورد | وضعیت | محل |
|---|---|---|
| حذف کامل گوتنبرگ + استایل‌های بلاک از فرانت | ✅ از قبل | `inc/Setup/ClassicMode.php` |
| حذف `wc-cart-fragments`/`select2` بیرون مسیر خرید؛ حذف jQuery/migrate بیرون بافت فروشگاهی | ✅ جدید | `inc/Setup/FrontendPerformance.php` |
| `defer` روی همه اسکریپت‌های `jaamstore-*` | ✅ جدید | همان (`script_loader_tag`) |
| حذف لینک‌های RSD/WLW/shortlink از هد | ✅ جدید | `ThemeSetup::clean_head` |
| بارگذاری شرطی استایل/اسکریپت ادمین و `wp_enqueue_media` | ✅ از قبل (فاز ۲) | `inc/Setup/Enqueue.php` بخش ادمین |
| کش Transient مگامنو + خانواده دسته‌ها با باطل‌سازی خودکار | ✅ جدید | `inc/Setup/FrontCache.php`؛ هوک روی save/delete پست و ترم، به‌روزرسانی آپشن و switch_theme |

## ۴. دسترس‌پذیری (T3)

| مورد | وضعیت |
|---|---|
| لینک پرش به `#main-content` | ✅ از قبل |
| فوکوس طلایی `:focus-visible` | ✅ از قبل |
| جستجو: combobox کامل (`aria-haspopup=listbox`, `aria-autocomplete=list`) | ✅ اصلاح شد (T3) |
| برچسب داینامیک علاقه‌مندی/مقایسه همگام با `aria-pressed` | ✅ جدید (T3) |
| Toast با `role=status`، دراور `<dialog>`، `<bdi>` برای کدها/اعداد لاتین | ✅ از قبل |

## ۵. چک‌لیست دستی روی وردپرس واقعی (تحویل نهایی)

- [ ] ادمین کلاسیک ۱۰۰٪: گوتنبرگ خاموش در نوشته/برگه/محصول/ابزارک؛ ادیتور کلاسیک + وزیرمتن روان.
- [ ] داشبورد ۷ تبی: ذخیره AJAX، آپلود رسانه، گالری استودیو، مگامنوساز، چیدمان خانه، نگاشت ویژگی، ساخت برگه سیستمی.
- [ ] سایت تازه بدون محصول: همه صفحات بدون خطای PHP.
- [ ] سایت محصول‌دار: دسته/ویژگی/محصول (قیمت‌دار، تخفیف‌دار، استعلامی، ناموجود، چندرنگ، گالری) + مقاله؛ اتصال خودکار استایل‌ها، فیلترها، جستجوی زنده، لیست قیمت و مقایسه.
- [ ] تطابق بصری ریسپانسیو ‏1440/900/375 در خانه، مگامنو، دراور، فروشگاه، تک‌محصول، لیست قیمت، مقایسه، علاقه‌مندی، سبد، سفارش/پیگیری، مجله (TOC + سایز متن)، FAQ، قوانین، مجوزها، تماس، ۴۰۴.
- [ ] بررسی خروجی `<head>` در نصب واقعی: نبود تگ تکراری کنار Yoast/RankMath (در صورت نصب).
- [ ] تست سرعت/CWV روی محیط واقعی (LCP/CLS تابع تصاویر و هاست است، نه قالب).

## ۶. نتیجه اجرای خودکار (فاز ۸)

- سوئیت PHPUnit کامل: **201 تست / 951 assertion سبز (30 فایل)** روی PHP-WASM.
- Lint پارس PHP: **99 فایل، 0 خطا**.
- `node --check` روی `store.js` تغییرکرده: سبز.
