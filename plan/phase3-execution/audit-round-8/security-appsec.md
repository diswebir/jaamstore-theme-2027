# ممیزی دور ۸ فاز ۳ — امنیت/AppSec (تأییدی نهایی)

- مبنا: HEAD `a71a935`؛ `fix-round-7/STATUS.md`. شواهد زندهٔ
  ثبت‌شده را قبول دارم (هدفمند 6/6، دودویی 0/31، هدر ثابت،
  کامل 104/104، ۱ SKIP multisite)؛ خودم زدم:
  `Phase3Fix7Test` OK ‏5/41.

## نمره و رأی

**نمره: 8.7/10 — رأی تکمیل فاز ۳ از منظر امنیت: نه، تا یک
اصلاح ارزان.** اوراکل hidden دور ۷ واقعاً بسته است، ولی
دورزدن تازه‌ای پیدا و اثبات کردم: قیمت دقیق فرزند inquiry
از نود grouped عمومی در Store API نشت می‌کند. طبق قاعدهٔ
«بدون نقص اثبات‌شده» مانع تکمیل است؛ اصلاحش آینهٔ همان
`classicBadProduct` موجود است.

## تأیید fix7 (خواندن diff ‏`ea0cdd2..a71a935`)

- `hiddenTermExclusion()` مشترک با هر دو slug و
  `COUNT(DISTINCT slug)=2`، گروه‌بندی per-object؛
  `oracleExclusion()` آن را parent-aware
  ‏(`object_id IN (ID, post_parent)`) به clauses مسلح اضافه
  می‌کند؛ متای `_visibility` کمربند legacy. ویجت همان helper
  را با object_id خود محصول صدا می‌زند و fail-closed قبلی
  ‏(چک جدول‌ها پیش از helper در `guardPriceFilterSql`) سر جاست.
- چک‌های تازهٔ سالم: enum ‏`orderby` وو پین‌شده فقط `price`
  دارد (‏`price-desc` نیست، جهت با `order` است و مسلح می‌شود)؛
  ‏`max_price=0` را خود وو نادیده می‌گیرد
  ‏(`ProductQuery.php:577`) پس بیت «رایگان» نیست؛
  ‏`collection-data` بدون min/max هم `price_range` همیشه null
  است؛ تک‌term ‏(catalog-only/search-only) نمایانی مشروع در
  زمینهٔ دیگر است، نشت نیست؛ split والد/فرزند در GROUP BY
  ممکن نیست چون termها روی والدند.

## دورزدن تازه — grouped با فرزند inquiry (اثبات‌شده)

کلاسیک در fix5 همین را نقص دانست و بست
‏(`classicBadProduct`، `PriceGuardClassicArchive.php:69-92`:
هر فرزند بد، والد را بد می‌کند)، ولی seamهای REST فقط حالت
خود نود را می‌بینند:

- وو پین‌شده `ProductSchema::get_price_range()`
  ‏(`ProductSchema.php:1022-1037`) برای grouped روی
  `get_visible_children()` ‏min/max می‌سازد؛ فرزند inquiry
  منتشرشده و visible است (‏`is_visible_core` فقط
  catalog_visibility/وضعیت را می‌بیند، متای jaam را نه) و
  هیچ هوکی آن را حذف نمی‌کند. پس `prices.price` و
  `price_range.min/max_amount` والد عمومی، قیمت فرزند
  inquiry را حمل می‌کنند (تک‌فرزند = قیمت دقیق).
- اسکراب Store ‏(`PriceGuardStoreTransform.php:136-151`)
  فقط `nodeState` خود والد را چک می‌کند؛ `grouped_items`
  اصلاً در `collectIds` جمع نمی‌شود. اثبات اجرایی خودم:
  نود grouped عمومی با `grouped_items=[11]` و قیمت فرزند
  ‏876543200 از `scrubStoreData` رد شد — resolver فقط
  ‏`[10]` را پرسید، `list_removed=0`، قیمت دست‌نخورده ماند.
- همان ریشه در `guardWcPrepare`
  ‏(`PriceGuardCartWc.php:202-217`، حالت own-id) و اوراکل
  مسلح: lookup والد grouped ‏min/max فرزند inquiry را دارد،
  پس حضور والد در لیست min/max/on_sale هم بیت قیمت فرزند
  است؛ `oracleExclusion` فرزند grouped را نمی‌بیند
  ‏(post_parent فرزند grouped صفر است).

اصلاح لازم (ارزان): ‏`grouped_items` در `collectIds` جمع و
والد با هر فرزند بد `neutraliseProduct` شود (آینهٔ
`classicBadProduct`)؛ همین در prepare/catalog؛ برای اوراکل
مسلح، والد grouped با فرزند بد پیش‌کوئری حذف شود (join روی
متای سریالایز `_children` با تطبیق id فرزند بد)؛ بعد پروب
زندهٔ grouped+فرزند inquiry در Store ‏(لیست/تکی/min-max)
سبز شود. تا آن‌وقت رأی من نه است، هرچند بقیهٔ فاز از منظر
امنیت کامل است.

## پذیرفته/بازِ قبلی (تغییر نکرده)

فیلتر پلاگین بعد از PHP_INT_MAX؛ عنوان آیتم حذف‌شده در پیام
سبد؛ معافیت ویرایشگر (بازبینی با page-cache)؛ multisite و
CI e2e ‏SKIP ‏(T47 partial).
