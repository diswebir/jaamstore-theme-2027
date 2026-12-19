# فاز ۵ — اصلاح دور ۱ (ممیزی 8.85/10) — وضعیت

فقط ۱۴ نقص سنتز؛ گیت پاس ادعا نمی‌شود؛ کامیت/پوش با ارکستراتور.
دفتر تسک/carry: `LEDGER.md` همین پوشه.

| # | چه شد | فایل:خط | تست هدفمند |
|---|---|---|---|
| ۱ | دیوار واحد استعلام: فرزند استعلامی/hidden/search-only/غیرمنتشر/گمشده ⇒ والد گروهی استعلامی در تک‌محصول، روزانه، مشابه، کارت/REST، structured data؛ فهرست فرزند والد دیوارخورده رندر نمی‌شود | `Catalog/InquiryWall.php:17`، `single-product.php`، `DailyPriceQueryService.php:156`، `Security/PriceGuardClassicArchive.php` | PHP `testGroupedWallSearchHiddenInquiryChild`+`testDailyGrouped…` سبز؛ پروب زنده نشت صفر |
| ۲ | کارت AJAX = کارت B: اسکلت سرور `<template>` کلون+پر می‌شود (حالت، اکشن، امتیاز، سواچ، تخفیف، CTA نوع، `data-jaam-product-card`)؛ رندر با dynamic import تا بودجه §۷ بماند | `archive-product.php:691`، `assets/js/archive-render.js:12` | JS fix1 کارت sale/variable/grouped سبز |
| ۳ | compare/favorite تک‌محصول و روزانه هندلر واقعی Store؛ بدون Store پیام صادقانه «این قابلیت هنوز فعال نشده است» (نه «دوباره تلاش کنید») | `product-card.js:32,184`، `daily-price.js` | JS fix1 دکمه مرده/روزانه سبز |
| ۴ | حفظ فوکوس checkbox/چیپ/صفحه‌بندی/جستجوی گروه و وضعیت show-more/search هنگام re-render | `archive-render.js:160`، `archive-filters.js` | JS fix1 فوکوس+expanded سبز |
| ۵ | آرشیو `product_tag`/`product_brand`/`pa_*`: برند/ویژگی ثبت‌شده فیلتر اجباری کاتالوگ (`data-forced`، چیپ غیرقابل‌حذف)، tag/ثبت‌نشده حلقه کلاسیک فیلترشده وو | `archive-product.php:506`، `inc/Setup/Enqueue.php` | پروب زنده tag/brand/pa_* ‏۲۰۰ و فیلترشده |
| ۶ | هوک‌های summary و shop_loop آتش می‌شوند (کال‌بک تکراری وو حذف)، structured data وو تولید می‌شود بدون نشت | `single-product.php:278,318,381`، `archive-product.php:677` | پروب: ld+json محصول عادی هست؛ گروهی بدون sentinel |
| ۷ | ReviewGuard فقط فرم فروشگاه را نانس‌خواهی می‌کند؛ ادمین/REST/برنامه‌ای معاف؛ فقط-خریدار-تأییدشده؛ هوک‌های `comment_form*`؛ pending فقط صفحه ۱ | `Catalog/ReviewPolicy.php:13,42`، `template-parts/product/reviews.php:131` | PHP ReviewGuard+verified سبز؛ پروب پاسخ ادمین ساخته شد |
| ۸ | سقف تعداد از وو: min/max/sold-individually/stock؛ هاردکد ۲۰ حذف؛ نبود سقف = null | `VariationStateService.php:460`، `buy-box.php`، `variation-picker.js` | PHP `testQtyLimitsFromWoo` + JS qty سبز |
| ۹ | روزانه: سقف ۵۰۰ ردیف (+پیام capped)، کش transient با ابطال رویدادی، حذف search-only/hidden؛ `posts_per_page=-1` حذف | `DailyPriceQueryService.php:25,192`، `Catalog/DailyPriceCache.php` | PHP روزانه cap/cache سبز؛ T30 سبز |
| ۱۰ | کارخانه واحد DTO/collection/params (یک محل ساخت)، حذف SQL برند تکراری، try/catch فیلترها، گارد `class_exists` خانه | `CatalogWiring.php:261,275`، `ArchiveQueryService.php`، `front-page.php` | PHP `testCardDtoEqualsRestItemDto` سبز |
| ۱۱ | h1 خانه بدون هیرو/عنوان خالی؛ ۴ کارت اول آرشیو eager و اولی fetchpriority؛ srcset/sizes هیرو و گالری | `front-page.php:65`، `store-hero.php`، `gallery.php`+`gallery.js`، `product-card.php` | پروب: خانه دقیقاً یک h1؛ کارت اول fetchpriority |
| ۱۲ | شمارش برند با join پست منتشرشده + `COUNT(DISTINCT)`؛ برند جدید خارج از alias با label واقعی؛ فیلد نام/لینک/لوگوی پنل مؤثر؛ ریل backfill از ذخیره‌ها تا سقف واقعی ۱۲ (نه ۲۴ سنتز — `RAIL_CAP=12`) و اعلام سقف در پنل | `HomepageBrandTiles.php:22,134`، `HomepageSettings.php`، `OptionsSchema.php` | PHP برند جدید/panel/backfill سبز |
| ۱۳ | `reviews.js` بدون innerHTML (adopt گره + scrub اسکریپت/on*/javascript:)؛ `daily-price.js` با safeUrl | `reviews.js:10,35`، `daily-price.js:55` | JS fix1 reviews/safeUrl سبز |
| ۱۴ | T30 تست یکپارچه اعمال/بازگردانی/تعارض بچ روی روزانه؛ دفتر T01–T33 و carry با مالک/مهلت | `Phase5Fix1Test::testT30BatchEffectOnDailyTable`، `LEDGER.md` | PHP T30 سبز؛ تعویق‌ها صریح، نه PASS |

## شواهد پایانی

- تست هدفمند PHP: `Phase5Fix1Test` ‏9/9 (48 assertion).
- تست هدفمند JS: `phase5-fix1.test.mjs` ‏8/8.
- سوئیت کامل PHP: **1106/1106** (17569 assertion) سبز.
- سوئیت کامل JS: **46/46 فایل** سبز (بودجه مسیر آرشیو §۷ و مخرج
  پوشش 217/233 پس از بازشماری درزها سبز).
- بررسی‌ها: `check:version`، `check:architecture`،
  `check:growth-cap` (۴ درز ADR-027 جدا شد)، `check:css-bundles` سبز.
- پروب زنده سریالی (مارکر، بکاپ DB، پاک‌سازی متای `_jaam_*`،
  بازگردانی DB+سیم‌لینک، حذف مارکر): درون-WP ‏6/6 و HTTP ‏29/29 —
  والد گروهی با فرزند استعلامی کمینه+hidden+search-only: sentinel
  ‏987654321 در خانه/تک‌محصول/فروشگاه/روزانه/tag/brand/pa_*/REST
  صفر؛ خانه یک h1؛ structured data محصول عادی؛ پاسخ ادمین سالم.
  پس از بازگردانی: خانه ۲۰۰ و ۶ محصول.

## باز صادقانه

- دیف بصری T07/T12/T19/T33 + baseline انسانی، پوشش PHP،
  axe/keyboard e2e و CWV: تعویق صریح در `LEDGER.md` (C1–C4)، نه PASS.
- T31/T32 طبق پلن قابل‌تعویق (C5). Store واقعی فاز ۶ است (C7)؛
  تا آن زمان پیام صادقانه.
- آرشیو برند فیکسچر پروب به‌علت ایندکس کهنه WP تستی ۰ محصول نشان
  داد (C6)؛ نگاشت فیلتر اجباری و رندر آرشیو اثبات شد، شمارش واقعی
  برند روی داده ایندکس‌شده در تست واحد پوشش دارد.
- عنوان فرزند استعلامی ممکن است در ریل مشابه‌ها به‌صورت کارت
  استعلامی (بدون قیمت) دیده شود؛ نشت قیمت صفر است.
