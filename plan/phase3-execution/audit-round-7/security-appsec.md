# ممیزی دور ۷ فاز ۳ — امنیت/AppSec (تأییدی نهایی)

- مبنا: HEAD `ea0cdd2`؛ `fix-round-6/STATUS.md`. شواهد زندهٔ
  ثبت‌شده را قبول دارم (هدفمند 9/9، کامل 104/104، ۱ SKIP
  multisite)؛ خودم زدم: `Phase3Fix6Test|Phase3Fix5Test`
  ‏OK ‏19/92.

## نمره و رأی

**نمره: 9.0/10 — رأی تکمیل فاز ۳ از منظر امنیت: نه، تا یک
اصلاح ارزان.** هر دو ضعف ویجت دور ۶ واقعاً بسته‌اند، ولی
قضاوت نکتهٔ `PriceGuardRestDispatch.php:59` برخلاف فرض دور ۶
درآمد: در مسیر Store API پوشش وو وجود ندارد و اوراکل قیمت
محصول hidden برای مهمان فعال است (اثبات در کد زیر). طبق قاعدهٔ
«بدون نقص اثبات‌شده» مانع تکمیل است؛ اصلاحش همان الگوی fix6 است.

## تأیید fix6 (خواندن diff ‏`6c2118b..ea0cdd2`)

- **hidden term-based**: `guardPriceFilterSql`
  ‏(`PriceGuardClassicArchive.php:243-297`) حالا NOT EXISTS روی
  term_relationships/term_taxonomy/terms با هر دو slug و
  `COUNT(DISTINCT slug)=2` دارد — دقیقاً تعریف hidden در
  `isHidden` ‏(`StoreApiPriceGuard.php:485-509`)؛ متای legacy
  کمربند مانده. پروب زنده با `_visibility=''` و کران درست
  (12345000) این را روی DB واقعی ثابت کرده.
- **fail-closed**: aggregate lookup با شکل ناشناخته (بدون
  زیرکوئری posts، بدون `)` پایانی، جدول term غایب) به
  `SELECT NULL AS min_price, NULL AS max_price` می‌رسد، نه
  ردکردن بی‌صدا. معافیت ویرایشگر پیش از آن است (تصمیم طراحی
  قبلی). SQL غیر-widget دست نمی‌خورد.
- **رگرسیون 409 سبد**: `guardCartItemIsPurchasable`
  ‏(`PriceGuardCartWc.php:74`) فقط روی
  `woocommerce_cart_item_is_purchasable` است که در وو پین‌شده
  تنها مصرفش لود سشن سبد است (`class-wc-cart-session.php:198`)؛
  آیتم بد از لود رد می‌شود تا `guardCartLoaded` حذفش کند و
  checkout ‏409 `jaam_inquiry_item_removed` بدهد (زنده ثابت).
  مسیر خرید تازه‌ای باز نمی‌کند: افزودن به سبد و checkout
  همچنان پشت نگهبان‌اند.

## قضاوت RestDispatch:59 — مانع است

`guardStorePriceOracleClauses` ‏(`PriceGuardRestDispatch.php:44-64`)
hidden را فقط با متای مردهٔ `_visibility='hidden'` حذف می‌کند.
فرض دور ۶ («پوشش tax_query وو نجاتش می‌دهد») فقط برای کلاسیک
درست است: کوئری اصلی (`class-wc-query.php:982`) و شورت‌کد با
visibility پیش‌فرض، `exclude-from-catalog` را حذف می‌کنند. اما
Store API: پارامتر `catalog_visibility` پیش‌فرض ندارد
(`Products.php:422-428`) و بدون آن `ProductQuery` هیچ tax_query
visibility نمی‌سازد (`ProductQuery.php:218-235`)؛ پس محصول
hiddenِ منتشرشده وارد کوئری مهمان می‌شود و فقط در اسکراب
پس‌پاسخ حذف می‌شود. نتیجه اوراکل فعال:

- `GET /wc/store/v1/products?min_price=X&max_price=Y` مسلح
  می‌شود ولی hidden حذف پیش‌کوئری نمی‌شود؛ اگر قیمتش در بازه
  باشد اسکراب حذفش می‌کند و هدرهای `X-WP-Total` برداشته
  می‌شوند (`PriceGuardRestDispatch.php:134-148`)، وگرنه هدرها
  هستند — یک بیت تمیز برای جست‌وجوی دودویی قیمت hidden.
  همین برای `orderby=price` (جای خالی/طول صفحه) و `on_sale`.
- پروب زنده این را پوشش نداده: اوراکل‌های Store در
  `live-output.txt` روی fixture استعلامی‌اند و fixture hidden
  فقط در چک هدفمند ویجت بود و بعد حذف شد.

اصلاح لازم (ارزان، هم‌الگوی fix6): همان NOT EXISTS term-based
با هر دو slug به clauses اضافه شود، parent-aware
‏(`object_id IN (posts.ID, posts.post_parent)`)؛ بعد پروب زندهٔ
دودویی Store با fixture hidden (هدر/حضور) سبز شود. تا آن‌وقت
رأی من نه است، هرچند بقیهٔ فاز از منظر امنیت کامل است.

## پذیرفته/بازِ قبلی (تغییر نکرده)

فیلتر پلاگین بعد از PHP_INT_MAX؛ عنوان آیتم حذف‌شده در پیام
سبد؛ معافیت ویرایشگر (بازبینی با page-cache)؛ multisite و
CI e2e ‏SKIP ‏(T47 partial).
