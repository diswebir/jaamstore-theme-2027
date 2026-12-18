# ممیزی دور ۶ فاز ۳ — امنیت/AppSec (تأییدی، خصمانه)

- مبنا: HEAD `6c2118b`؛ `fix-round-5/STATUS.md` (V1/V2 دور ۵).
  شواهد زنده را قبول دارم و تکرار نمی‌کنم: grep قیمت در
  HTML/JSON-LD صفر، هدفمند 8/8، پروب کامل 104/104
  (0 FAIL، 4 SKIP). تست هدفمند را خودم زدم:
  `Phase3Fix5Test` ‏OK ‏15/67.

## نمره و رأی

**نمره: 9.5/10 — رأی تکمیل فاز ۳ از منظر امنیت: بله.**
دورزدن تازهٔ اثبات‌شده برای مهمان پیدا نشد؛ V1/V2 بسته‌اند.
نیم نمرهٔ کسر بابت دو ضعف دفاع‌درعمقِ زیر و پذیرفته‌های قبلی
است، نه نشت فعال.

## تأیید بستن V1/V2 (خواندن هدفمند)

- V1: manifest در PHP_INT_MAX روی `woocommerce_get_price_html`
  (برچسب «قیمت استعلامی» برای همهٔ نقش‌ها)،
  `woocommerce_structured_data_product` (حذف offers)،
  `woocommerce_available_variation` (خنثی‌سازی هر سه کلید
  قیمت + purchasable)، `woocommerce_is_purchasable`/
  `variation_is_purchasable` و `woocommerce_product_is_on_sale`
  ‏(`StoreApiPriceGuard.php:214-233`، پیاده‌سازی
  `PriceGuardClassicArchive.php:62-125`). والد گروهی/متغیر با
  هر فرزند بد هم برچسب می‌گیرد (`:31-55`) — نشت بازهٔ گروهی
  که زنده پیدا شده بود بسته است.
- V2: مسلح‌سازی `pre_get_posts` برای هر کوئری محصولِ
  مرتب/فیلترشده با قیمت (شورت‌کد، ویجت، GET)، کمربند
  clauses روی lookup/`_price`، حذف داخل SQL ویجت فیلتر قیمت،
  و فیلتر فهرست on-sale ‏(`PriceGuardClassicArchive.php:137-323`).

## جست‌وجوی دورزدن تازه (همه بسته)

- قالب/بلوک‌های وو پین‌شده: تنها چاپ‌های مستقیم
  `wc_price(get_price())` در قالب گروهی و بلوک
  AddToCartWithOptions گروهی‌اند و هر دو پشت
  `!is_purchasable()`‌اند که نگهبان برای استعلامی false
  می‌کند؛ بقیه از `get_price_html` می‌گذرند (ProductPrice،
  FeaturedProduct، شورت‌کد add_to_cart، ویجت‌ها).
- `wc-ajax=get_variation` از `get_available_variation`
  می‌گذرد ← همان فیلتر خنثی‌ساز؛ کلیدهای دادهٔ واریانت
  وو دقیقاً همان سه کلید پوشش‌داده‌شده‌اند.
- state اینتراکتیویتی بلوک‌ها قیمت محصول ندارد (سبد از
  Store API هیدراته و اسکراب‌شده است)؛ قالب/پلاگین خودمان
  og:price/JSON-LD/‏itemprop قیمت ندارند؛ تنها REST مهمان
  `jaamstore/v1/catalog` است (اسکراب دورهای قبل).
- اوراکل‌های ثانویهٔ باقی‌مانده: `orderby=price` از GET روی
  هر شورت‌کدی (best_selling/sale هم) با
  `classicPriceOrdered`+کمربند clauses مسلح می‌شود؛
  جست‌وجوی محصول با `orderby/min_price` در GET روی کوئری
  اصلی مسلح است؛ شمارش‌های layered-nav/رتبه/موجودی فقط
  حضور را می‌دهند که با برچسب استعلامی از قبل معلوم است.
- افزودن به سبد کلاسیک/گروهی/‏`?add-to-cart` پشت
  purchasable=false و اعتبارسنجی نگهبان است.

## ضعف‌های باقی‌مانده (اثبات‌شده در کد، نشت فعال نیست)

1. **متای مرده در حذف SQL ویجت**: `guardPriceFilterSql`
   ‏(`PriceGuardClassicArchive.php:268-272`) محصول hidden را
   با `_visibility='hidden'` در postmeta حذف می‌کند، ولی وو
   مدرن visibility را فقط به‌صورت term ذخیره می‌کند
   (`update_visibility` در دیتااستور وو؛ `_visibility` متای
   داخلی/legacy است). امروز نشت نیست چون ویجت فقط روی
   shop/تاکسونومی رندر می‌شود و tax_query کوئری اصلی وو
   ‏`exclude-from-catalog` را حذف می‌کند؛ ولی اگر ویجت جای
   دیگری رندر شود یا آن tax_query عوض شود، کران‌ها قیمت
   محصول hidden را می‌دهند. اصلاح ارزان: حذف term-based
   ‏(NOT EXISTS روی term_relationships با هر دو term) در
   کنار متا؛ همین الگوی متا-تنها در حذف clauses اوراکل
   ‏(`PriceGuardRestDispatch.php:59`) هم هست و آنجا هم
   پوشش وو نجاتش می‌دهد.
2. **fail-open شکل SQL**: اگر SQL ویجت به `)` ختم نشود
   (فیلتر پلاگین دیگری پیش از نگهبان شکل را عوض کند)
   نگهبان بی‌صدا رد می‌کند و کران استعلامی برمی‌گردد
   ‏(`:261-264`). نیازمند پلاگین ثالث است؛ هم‌خانوادهٔ
   پذیرفتهٔ «فیلتر بعد از PHP_INT_MAX» ولی جهت مخالف.
   پیشنهاد: در شکل ناشناخته، به‌جای ردکردن، SQL را با
   aggregate خالی/امن جایگزین کن (fail-closed).

## پذیرفته/بازِ قبلی (تغییر نکرده)

فیلتر پلاگین بعد از PHP_INT_MAX؛ عنوان آیتم حذف‌شده در
پیام سبد؛ معافیت ویرایشگر از اوراکل/کران ویجت (تصمیم
طراحی، ولی با آمدن page-cache در فازهای بعد باید بازبینی
شود)؛ multisite و CI e2e ‏SKIP ‏(T47 partial).
