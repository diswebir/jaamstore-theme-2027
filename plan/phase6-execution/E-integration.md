# فاز ۶ — یکپارچه‌سازی E (A+B+C)

HEAD شروع `3a12a0d` + کار کامیت‌نشدهٔ A/B/C. کامیت/پوش نشد؛ `refrence/` دست نخورد (git status خالی روی آن).

## قرارداد واحد Store

- `unifyStore` در `assets/js/store.js:414`: `state/getState/subscribe/load/refreshState`،
  `toggleWishlist→ids`، `toggleFavorite/toggleCompare→{active,ids}`، `clear*`،
  `updateCartItem`، `addToCart({productId,variationId?,attributes?,quantity?,expectedPriceToman?})`
  → CartDTO + `{unitPriceToman,priceLabel,price_changed}`. خطا `{code,messageFa,...}` و Toast داخل Store؛
  مصرف‌کننده با `messageFa` دوباره Toast نمی‌زند.
- `main.js:51-61`: همان شیء هم‌زمان `window.jaamStore` و `window.jaamUi.store`، رویدادهای
  `jaam:store-ready` و `jaam:store`. Store chunk معوق است (idle/pointerdown روی دکمهٔ state) تا first-load نباشد؛
  تری مقایسه با اولین state/کلیک compare لود می‌شود.
- `bindStoreDom` (`store.js:461`): بج‌ها، شمارندهٔ مقایسه، `aria-pressed` کارت/تک/روزانه و متن دکمهٔ مقایسه.
  کلیک کارت وقتی `product-card.js` حاضر است دوباره handle نمی‌شود (پرچم `jaamCards`) — toggle دوتایی نیست.
- سیم‌کشی: کارت (`product-card.js`، بدهی C7 و applyState نشانهٔ سبد بسته شد: mark/unmark + بازیابی aria-label)،
  تک‌محصول (`variation-picker.js` با attributes حاکم `attribute_*` و fallback مستقیم اصلاح‌شده)،
  روزانه (دکمهٔ خرید فقط `can_buy`: priced+موجود+simple+purchasable در
  `Catalog/DailyPriceQueryService.php:146`؛ استعلامی/متغیر/گروهی دکمه ندارند)،
  مقایسه/تری/picker (re-resolve روی `jaam:store-ready`؛ `compare-store.js` به `catalog-client.js` واحد delegate می‌کند)،
  علاقه‌مندی/سبد/تسویه/پیگیری (`orders.js` با REST base از `data-rest-base`، بدون hardcode؛ هم‌گامی بج با `jaamStore.load()`).

## تصمیم‌های ثبت‌شده

- **`price_changed` کلاینتی است، نه سروری**: بدنهٔ حاکم `00/04 §5` برای `POST /cart/add` قیمت موردانتظار ندارد و
  CartDTO شکل دقیق دارد؛ سرور صادقانه نمی‌تواند تغییر نسبت به قیمت رندر را بداند. adapter قیمت رندر را فقط محلی
  با `unit_price_toman` تازه مقایسه می‌کند؛ قیمت موردانتظار هرگز به سرور نمی‌رود. استعلامی (null) هرگز flag/label نمی‌گیرد.
- **بودجهٔ JS**: سقف‌های README §7 عوض نشدند. گراف first-load = importهای static هر مسیر
  (`Enqueue.php:jsImportGraph`)؛ chunkهای dynamic (store/tray/header-search/megamenu/archive-render) معوق‌اند و
  اندازه‌شان در js-manifest (۲۵ فایل) ثبت است. برآورد static: خانه ~۱۲٬۷۷۸/۲۰٬۴۸۰، آرشیو ~۱۷٬۱۳۰/۲۲٬۵۲۸،
  تک ~۱۷٬۴۹۸/۲۲٬۵۲۸، روزانه ~۱۸٬۶۶۸/۲۲٬۵۲۸، مقایسه ~۱۵٬۰۷۰/۲۰٬۴۸۰، سفارش ~۱۲٬۱۴۰/۲۰٬۴۸۰.
  تست‌های بودجه به همین معنا به‌روز شدند، بدون بالا بردن cap.
- **پنل مقایسه**: `spec_aliases` (repeater، سقف ۶۴) و `spec_priority` (سقف ۱۲۸) در
  `Options/OptionsSchema.php:229,238` + پذیرش شکل پنلی در `ComparisonBoard` + ردیف‌های §۳.۲ پلن فاز ۲.
- **صفحهٔ سیستمی مقایسه** ساخته نمی‌شد؛ به `SystemTools.php:198` اضافه شد (کنار wishlist/tracing).
- **growth-cap**: فقط baseline دو فایل مشترک A/B/C بالا رفت (`Migration/Registry.php` 610→686،
  `Api/RestBootstrap.php` 98→445)؛ cap همچنان +50 و تضعیف نشد. schema واقعی ۷ است (گام ۰۰۷) و checksum آن اصلاح شد.
- **مبدأ REST fail-closed است**: بدون `WP_ENVIRONMENT_TYPE` محلی/استیجینگ + `JAAM_ENV_ORIGIN`، مبدأ فقط
  `https://www.jaamstore.ir` است و هر محیط دیگر 403 می‌گیرد. استقرار استیجینگ باید این دو ثابت را اعلام کند.

## باگ‌های واقعی که پروب/پوشش پیدا و اصلاح کرد

1. handlerهای `/orders` و `/shipping/quote` سشن/سبد وو را در REST init نمی‌کردند → همیشه 503/cart_empty.
   اصلاح: `RestBootstrap.php:339,368`.
2. replay سفارش بعد از پاک‌شدن سبد به `cart_empty` می‌خورد؛ claim idempotency قبل از چک سبد رفت
   (`OrderCreator.php:66`)، با release روی خطای بعدی.
3. تری `ids` را رشته می‌فرستاد و picker پیشنهادها `per_page=8` می‌خواست؛ هر دو با قرارداد catalog-client رد می‌شدند
   (نام تری/ریل پیشنهاد هرگز پر نمی‌شد). اصلاح به آرایه و `per_page=24` + slice هشت‌تایی.
4. نشان «تفاوت» مقایسه کنتراست ۴٫۰۹ داشت؛ متن `--ink` روی همان tint شد.
5. کوئری مستقیم `wc_orders` حذف شد (دادهٔ سفارش فقط از API وو)؛ ایمیل‌های سفارش به سه فایل تک‌کلاسه تقسیم شدند.

## شواهد

- PHP کامل: **1157 تست، 18574 assertion، سبز**.
- JS کامل: **659 تست، 52 فایل، سبز** (flake آرشیو فاز ۵ با انتظار شرطی در تست اصلاح شد).
- پوشش JS: خط 90.31٪ / شاخه 73.01٪ (گیت 80/70) + کف per-file ماژول‌های فاز ۶ در `vitest.config.mjs`.
  تست رفتاری تازه: `tests/js/phase6-coverage.test.mjs` (تری/picker/مقایسه/سفارش/روزانه/تک/store-DOM).
- پوشش PHP: مخرج 254/289 بازشماری شد (`phpunit.xml.dist`)؛ اندازه‌گیری محلی ممکن نیست — PHP تستی درایور
  xdebug/pcov ندارد؛ گیت باید در CI/محیط دارای درایور سنجیده شود.
- checkها سبز: architecture، growth-cap، woo-template-versions (۱۸ override)، css-bundles (۱۸ فایل، بدون drift)،
  version (`1.0.0+de2aad9c`).
- `plan-consistency` قرمزِ ازپیش‌موجود: ۳۵ شکست، همه در اسناد ممیزی فاز ۳/۵ (عدد بودجه/نرخ بیرون سند حاکم)؛
  هیچ‌کدام از فاز ۶ یا ردیف‌های تازهٔ پنل نیست. مالک: ممیزی/گیت فاز ۶؛ مهلت پیشنهادی: قبل از بستن گیت.
- **پروب زنده** (`tests/live/phase6-e-live-probe.py`، خروجی `E-live-probe.txt`): **19/19** —
  state مهمان بدون کوکی و بدون Set-Cookie، toggle علاقه/مقایسه و ماندگاری سشن، افزودن سبد، رد استعلامی و گروهی
  با sentinel صفر در همهٔ پاسخ‌ها، صفحه‌های مقایسه/علاقه‌مندی/تسویه ۲۰۰، quote، سفارش حالت ۱ (201)،
  replay بدون کد کامل و یک ردیف سفارش، پیگیری POST و 404 یکدست، GET پیگیری رد شد.
  بازگردانی کامل: DB و symlinkها و wp-config برگشت، خانه ۲۰۰ با ۶ محصول، مارکر حذف شد.
  نکته: quote در محیط تست `methods=0` داد چون zone ارسال پیکربندی نشده؛ پاسخ صادقانهٔ خالی بود، نه خطا.

## شکاف‌های صادقانهٔ باقی‌مانده (مالک / مهلت پیشنهادی)

1. پروب‌های هم‌زمانی C (رزرو/کوپن، شمارش مهمان HPOS+سازگاری، ایمیل deferred، جستجو/bulk ادمین) فقط سورس‌محورند؛
   دیف بصری/baseline مقایسه و fixture بصری T31 ساخته نشده. مالک: ممیزی فاز ۶؛ مهلت: قبل از گیت.
2. ثبت‌نام یکدست و برابری مسیر ایمیل تازه کامل اثبات نشده؛ یادداشت سفارش کلید پنل ندارد (همیشه فعال)؛
   شمارش سفارش فعال موبایل فقط ۵۰ awaiting اخیر را می‌خواند؛ escalation تعطیلات/یادآوری ۴ ساعته کامل نیست؛
   sweep بازیابی همهٔ قدم‌های OrderCreator را بازاجرا نمی‌کند. مالک: سازندهٔ C/ممیزی؛ مهلت: فاز ۶ fix round ۱.
3. پیشنهادهای picker هم‌دستهٔ اولین انتخاب نیستند (DTO کارت دسته ندارد). مالک: ممیزی؛ مهلت: fix round ۱.
4. کلیک خیلی سریع قبل از لود Store معوق ممکن است پیام «هنوز فعال نشده» بگیرد (pointerdown لود را شروع می‌کند ولی
   قصد اول صف نمی‌شود). مالک: ممیزی UX؛ مهلت: fix round ۱.
5. سازگاری constructor ایمیل‌ها با `WC_Email` واقعی در پروب دیده نشد (سفارش ساخته شد ولی ارسال ایمیل سنجیده نشد).
   مالک: ممیزی؛ مهلت: قبل از گیت.
6. تکمیل فاز ۶ ادعا نمی‌شود: ممیزی سخت‌گیرانه و گیت هنوز انجام نشده‌اند.
