# فاز ۴ اصلاح راند ۱ (HEAD 2f0e62f، بدون کامیت، refrence دست‌نخورده: ۰ فایل)
## بسته شد (نقص اثبات‌شده ممیزی دور۱)
- اسکیما تب۳: toggle `megamenu_empty_badge_enabled` (پیش‌فرض روشن، سیم‌کشی Resolver) + `magazine_category_id` در هر گروه مگامنو (ستون مقاله منتشرشده)؛ راهنمای desktop_nav/mobile_shortcuts صادقانه (دراور + اولویت فهرست کلاسیک).
- desktop_nav مصرف شد: فهرست کلاسیک مقدم، وگرنه ردیف‌های پنل (سقف ۸) — زنده اثبات شد.
- هشدار سلامت مگامنو در پنل: `MegaMenuResolver::configWarnings()` + notice فارسی در Panel (گروه بدون دسته مادر/ستون/مجله، بیش‌سقف).
- قفل اتمیک degrade: کلیدهای jaam_lock_/jaam_deg_ از CacheWpStore فاز۳ (INSERT IGNORE + incr اتمیک)؛ slot چک‌شده=slot نوشته‌شده، سقف ۴/۲۰ واقعاً می‌گیرد؛ ابطال: set_object_terms (product_cat+category)، ترم category، alt پرومو، گزینه‌های permalink/home/page_for_posts/shop.
- منبع Resolver محدود به پیکربندی: فقط زیردرخت دسته‌های پیکربندی‌شده، مجله فقط دسته انتخابی (سقف لینک)، مقاله تایپی با post__in، live-url فقط URLهای ارجاعی (url_to_postid+publish) — حذف ۵۰/۲۰۰ خاموش و N+1 دسته مقاله (۱ کوئری wp_get_object_terms)؛ preset پرومو در WP پر شد + باگ preset=''→promo_style (یافته پروب زنده).
- PageUrl + fallback قالب: فقط page+publish (وو/page_for_posts/اسلاگ/alias)، memo درون‌درخواستی + resetMemo.
- دراور: بج DTO حفظ و رندر می‌شود، featured حفظ؛ fallback خام فقط وقتی core غایب (DTO خالیِ معتبر گروه ردشده را زنده نمی‌کند) و سقف‌دار/اعتبارسنجی‌شده (گروه/ستون/لینک از اسکیما، URL ناامن و آیکون ناشناخته حذف)؛ menuLinks target=_blank/class منوی کلاسیک را نگه می‌دارد و در قالب‌ها رندر می‌شود.
- UX: دکمه بستن در هر بخش مگامنو؛ focusables شامل close+همه‌دسته‌بندی‌ها، Tab انتها/ابتدا preventDefault+بازگشت فوکوس به trigger، شنونده keydown تکراری حذف؛ بج مقایسه فارسی فقط >۰؛ tap44 دکمه دسته‌بندی و لینک مشاوره.
- SEO: کپسول جستجو rel=nofollow؛ تیترهای پوسته h3→p.shell-title (مگامنو/جستجو/دراور/فوتر، CSS هم‌نام)؛ لوگوی هدر thumbnail+srcset+sizes+fetchpriority (هر کاندید srcset با سیاست مسیر لوگو) و فوتر srcset.
- امنیت JS: safeSearchUrl بک‌اسلش/کنترل را رد می‌کند (open-redirect)؛ Resolver PHP هم.
- JS تنبل موبایل: megamenu.js dynamic import فقط دسکتاپ ≥960 با trigger موجود (+عبور به دسکتاپ)، از modulepreload حذف؛ گراف تحویلی مینیفای 11889 gzip (سقف 17408) و تست بسته انتشار (مینیفای واقعی + سقف) اضافه شد.
- growth-cap فاز۳: استخراج hookManifest/register/invalidator به trait `PriceGuardHookManifest` (۱۹۳ خط، سقف در تولد)؛ StoreApiPriceGuard ‏582→406 (baseline 530 دست‌نخورده، دلتا ‎-124)؛ denominator ‏190/203.
## اعداد
- هدفمند اول هر دسته: Phase4Fix1Test ‏8 تست + phase4-fix1.test.mjs ‏4 تست (قرمز→سبز).
- سوئیت کامل PHPUnit: **1049/1049** (16686 assertion). Vitest: **566/566**.
- check:architecture/css-bundles (۱۸)/version/growth-cap سبز؛ build:css+build:js+sync:version ‏1.0.0+551178bd.
- پروب زنده سریالی (مارکر اتمیک /tmp/jaam-live-owner، بکاپ DB ‏2896169 بایت با mariadb-dump، تعویض سیم‌لینک قالب+core، ری‌استارت، بازگردانی کامل DB+سیم‌لینک+ری‌استارت، مارکر حذف): **19/20 PASS** — مگامنوی پیکربندی‌شده واقعی (auto با دسته خالی+بج، مجله با مقاله، دستی، پرومو، desktop_nav پنل، بستن در هر بخش، nofollow، بدون preload مگامنو، بدون h3 پوسته، برگه draft هم‌اسلاگ compare لینک نشد)، فروشگاه ۲۰۰، ۶ محصول؛ بعد بازگردانی خانه ۲۰۰/۶ محصول/۰ ترم پروب.
## مانده صادقانه
- **T12/T32 axe/بصری: SKIP صریح محیطی** — اسپک `tests/e2e/phase4-shell.spec.mjs` نوشته شد (axe دسکتاپ/موبایل، کیبورد، tap44، اسکرین‌شات) ولی در این محیط اجرا نشد: کرومیوم Playwright نصب نیست و دانلودش timeout/نیازمند تأیید ماند؛ /opt/meta-chromium با خطای «Hatch WebGL domain policy is required for browser startup» لانچ نمی‌شود. اجرای آن در CI/محیط مالک با JAAM_PHASE4_BASE_URL لازم است؛ تا آن اجرا گیت بصری/axe بسته ادعا نمی‌شود.
- تکثیر DOM دسته‌ها در مگامنو+دراور+فوتر (SEO ۶) آگاهانه ماند: هر سه سطح برای خزنده/بدون-JS لازم‌اند؛ اندازه با مگامنوی پیکربندی‌شده در پروب زنده رندر شد ولی CWV/Lighthouse سنجیده نشد.
- بج مقایسه/علاقه‌مندی تا فاز ۶ صفر/مخفی (بدون تأمین‌کننده) — از قبل پذیرفته.
- کامیت نشده (دستور)؛ plan/WATCHDOG-LOG.md تغییر واچ‌داگ است.
