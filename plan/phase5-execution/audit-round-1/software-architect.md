# فاز ۵ — ممیزی معمار نرم‌افزار (HEAD 66fdc87)

**نمره: ۹٫۳/۱۰ — رأی: نه** (برای اعلام تکمیل فاز؛ نقص اثبات‌شده زیر باقی است)

## قوت‌ها (شاهد)
- یک کارت/یک DTO/یک گارد قیمت در خانه+آرشیو+مشابه‌ها (`CatalogWiring::cardsForIds`، سقف ۲۴، ترتیب ورودی، `guardPrice`)؛ آرشیو و REST یک موتور (`ArchiveQueryService`→`QueryParams/QueryCollection`) — برابری سرور/REST و نشت صفر در پروب زنده ۲۰/۲۰.
- بودجه‌ها داخل سقف (CSS/JS هر مسیر)، `check:architecture` تمیز (بازاجرا شد)، پوشش JS ۹۱٫۹/۷۴٫۲۸، سوئیت PHP ۱۰۹۷/۱۰۹۷ و JS ۶۰۴/۶۰۴ طبق E.
- شکاف‌ها صادقانه ثبت شده: Store فاز ۶، دیف بصری/T07/T12/T19/T33، پوشش PHP سنجیده‌نشده.

## نقص‌های اثبات‌شده
1. **ساخت سه‌باره موتور، برابری با کپی:** `DtoCatalogProvider/QueryCollection` در سه جا ساخته می‌شود (`CatalogWiring::endpoint`، `cardsForIds:261`، `ArchiveQueryService::live:55`) و SQL شمارش برند عیناً دوبار است (`ArchiveQueryService:277` = `CatalogWiring:523`). ساخت‌ها هم‌ارز نیستند (آرشیو/کارت بدون `categoryResolver/categoryCountsBatch/brandCounter` REST) و قرارداد این تفاوت تعریف نشده — درِ دریفت DTO باز است. اصلاح: یک کارخانه واحد در `CatalogWiring` (مثلاً `dtoProvider()`/`queryCollection()`) و حذف کپی.
2. **مرز تم/هسته ناسازگار با ادعای E:** ادعا «قالب‌ها هرگز کوئری نمی‌زنند/درز فیلتر» ولی تم مستقیم کلاس هسته صدا می‌زند (`front-page:36-96`، `archive-product:30-114`، `single-product:50`، `template-daily-price:25`)؛ برند خانه فیلتر می‌گیرد بعد مستقیم `brandTiles` صدا می‌زند (`front-page:88-90`). فراخوان‌های `front-page:40/70/90/96` بدون `class_exists`اند — هسته ناقص = fatal، برخلاف degrade ادعاشده.
3. **بدون degrade در درز فیلتر:** `cardsForIds` و `wpBrandFacet` در callback فیلتر (`CatalogWiring:136-144`) try/catch ندارند؛ استثنا = مرگ خانه/تک‌محصول، درحالی‌که آرشیو (`archive-product:112-124`) و آپشن خانه degrade دارند.
4. **قالب=کنترلر و رچت به‌جای تفکیک:** `archive-product.php` ‏۶۵۰ و `single-product.php` ‏۳۵۰ خط (منطق قیمت/حالت ساده و گروهی و کوئری مشابه‌ها داخل قالب، دوقلوی `VariationStateService`)، `Enqueue.php` ‏۱۶۵۰ خط، `CatalogWiring` ‏۶۲۸ با سقف رشد بالا رفته (۵۷۴→۶۲۸) نه شکسته‌شده.

## شرط رأی مثبت
رفع ۱ و ۳ (ارزان و هدفمند) + تست برابری DTO کارت خانه/مشابه با REST؛ ۲ و ۴ بدهی ثبت‌شده با برنامه، نه مسدودکننده؛ پوشش PHP در CI و دیف بصری طبق شکاف‌های E.
