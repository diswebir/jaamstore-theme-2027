# فاز ۶ — تسک‌های اتمی (GOAL / SCOPE / ACCEPTANCE)

> مرجع رفتار: اسناد `01`، `02`، `03` همین پوشه + کامپوننت‌های رفرنس
> `refrence/src/components/{store-context,compare,orders}.tsx` و `refrence/src/app/api/orders/route.ts`.
> قرارداد: بدون محصول/مقالهٔ هاردکد؛ بدون Gutenberg؛ پایهٔ بدون JS کاملاً قابل استفاده.

> **وضعیت: ✅ T1 تا T14 کامل شد.**
> - لینت: همهٔ فایل‌های PHP جدید/تغییریافته با `php-parser` OK + `node --check` روی `store.js`/`compare.js`/`orders.js`.
> - هارنس WASM فاز ۶: `RESULT=ALL_OK` (۶۸ چک — نشست/کوکی/سقف‌ها، State زنده، سفارش/کد JM/استعلام، وضعیت سفارشی، category/page، رندر ۷ قالب + کارت محصول با DTO + فوتر/tray).
> - رگرسیون: هارنس فاز ۵ همچنان `115/115 ALL_OK`.
> - تست‌ها فقط **نوشته** شده‌اند (اجرا با مالک): `tests/Unit/{SessionStore,StateEndpoint,OrdersEndpoint,OrderStatus}Test.php` + کیس‌های category/page در `CatalogEndpointTest` + استاب‌های `$wpdb`/`dbDelta`/`wc_create_order`/`WC_Order`/`wc_get_orders`/درگاه‌ها در `tests/bootstrap.php`.

---

## T1 — جدول نشست و `SessionStore` (`inc/State/SessionStore.php`)
- **GOAL:** نگه‌داشتن انتخاب‌های کاربر (علاقه‌مندی/مقایسه/سبد) بین صفحات و دستگاه‌ها با کوکی ۹۰ روزه.
- **SCOPE:** جدول `{$wpdb->prefix}jaam_sessions` (session_id, user_id, data, updated_at) با `dbDelta` هنگام `after_switch_theme` (+ گارد idempotent هنگام REST)؛ کوکی `jaam_session` (۳۲ کاراکتر hex، ۹۰ روز، `HttpOnly`, `SameSite=Lax`)؛ `get()/save()/ensure()`؛ اتصال `user_id` کاربر لاگین‌شده؛ سقف‌ها: علاقه‌مندی ≤۱۰۰، مقایسه ≤۴، سبد ≤۵۰ ردیف × تعداد ۱..۲۰.
- **ACCEPT:** فراخوانی مکرر `ensure()` جدول را یک‌بار می‌سازد؛ `save()` بعد از `get()` همان داده را برمی‌گرداند؛ کوکی با پرچم‌های درست ست می‌شود؛ کاربر لاگین‌شده user_id می‌گیرد؛ دادهٔ بیش از سقف هنگام `save` کوتاه می‌شود.

## T2 — REST وضعیت (`inc/REST/StateEndpoint.php`)
- **GOAL:** بازیابی زنده (قیمت/موجودی از دیتابیس لحظه‌ای) + ذخیرهٔ امن شناسه‌ها.
- **SCOPE:** مسیرهای `GET|POST /wp-json/jaamstore/v1/state`؛ GET: تبدیل شناسه‌ها به DTO کامل `ProductAdapter` (حذف محصولات حذف‌شده، قیمت زنده) + سبد با تعداد؛ POST: خواندن JSON `{favorites[], compare[], cart:[{id,quantity}]}`، پاک‌سازی اعداد صحیح، اعمال سقف‌ها، `SessionStore::save`.
- **ACCEPT:** تغییر قیمت محصول در پیشخوان بلافاصله در GET دیده می‌شود؛ محصول حذف‌شده از خروجی می‌افتد؛ POST نامعتبر (رشته به‌جای عدد) نادیده گرفته می‌شود؛ سقف‌ها رعایت می‌شوند؛ خروجی GET `{data:{favorites,compare,cart}}` و POST `{ok:true}`.

## T3 — REST سفارش + وضعیت سفارش سفارشی (`inc/REST/OrdersEndpoint.php`, `inc/Setup/OrderStatus.php`)
- **GOAL:** ثبت سفارش واقعی ووکامرس با کد پیگیری `JM...` و استعلام امن با `کد + موبایل`.
- **SCOPE:** `POST /orders`: اعتبارسنجی نام ≥۳، موبایل `/^09\d{9}$/` (پس از `Normalizer::latin`)، نشانی ≥۱۰، ۱..۵۰ ردیف × تعداد ۱..۲۰، موجودی/قابل‌سفارش بودن زنده؛ `wc_create_order` + آیتم‌ها با قیمت لحظه‌ای + billing + `customer_id` در صورت لاگین + متا `_jaam_tracking` (پیشوند `orders.order_prefix` + زمان + تصادفی)؛ حالت `request` → وضعیت سفارشی `jaam-pending-call` «در انتظار تماس و تأیید» → `{code}`؛ حالت `online` → وضعیت `pending` + درگاه انتخابی → `{code, payment_url}`. `GET /orders?code&phone`: تطبیق هم‌زمان کد و موبایل → `{code,status,total,date}` وگرنه خطای ۴۰۴ فارسی. ثبت وضعیت سفارشی در `wc_order_statuses`.
- **ACCEPT:** پرداختهٔ معتبر → سفارش واقعی با متا JM و برچسب فارسی وضعیت؛ موبایل نادرست → پیام خطای فارسی؛ محصول ناموجود/غیرقابل‌سفارش → خطا؛ GET با موبایل غلط → ۴۰۴؛ تغییر وضعیت ادمین در پیشخوان در GET بازتاب می‌یابد.

## T4 — گسترش `CatalogEndpoint` برای انتخابگر مقایسه
- **GOAL:** جستجوی زنده با فیلتر دسته و صفحه‌بندی برای مودال `ComparePicker`.
- **SCOPE:** آرگومان‌های `category` (slug دسته) و `page` (≥۱) در `GET /catalog`؛ `limit` حداکثر ۲۰؛ خروجی `total` برای صفحه‌بندی ۲۰تایی؛ `full=true` همچنان `specs/spec_groups` می‌دهد.
- **ACCEPT:** رفتار پیش‌فرض (بدون category/page) با تست‌های موجود یکسان است؛ با `category` فقط همان دسته برمی‌گردد؛ `page=2` ردیف‌ها را جابه‌جا می‌کند.

## T5 — `assets/js/store.js` (هستهٔ State)
- **GOAL:** همگام‌سازی دو لایه `localStorage` + REST، توست، بج‌ها و وضعیت دکمه‌های کارت‌ها.
- **SCOPE:** کلید `jaam-store-v1`؛ بازیابی: کش محلی بلافاصله سپس `GET /state` (timeout ۳.۵ ثانیه، فقط وقتی دست نخورده)؛ ذخیره با debounce ۱۸۰ms روی `POST /state`؛ توابع `toggleFavorite/toggleCompare/addCart/changeQuantity/removeCart/clearCart/clearCompare` با سقف‌ها و پیام‌های فارسی رفرنس (`به سبد خرید اضافه شد`، `حداکثر ۴ محصول قابل مقایسه است`، …) به مدت `2.25s` از `JaamStore.toast`؛ فراخوانی `JaamNav.setCounts({favorites,compare,cart})`؛ همگام‌سازی `aria-pressed` دکمه‌های `data-favorite/data-compare` با `data-product-id`؛ رویداد سراسری `jaam:state` + `window.JaamStore.state`.
- **ACCEPT:** `node --check`؛ بدون JS صفحات فقط خالی‌ترند (پایهٔ GET سرور دست‌نخورده)؛ محدودیت‌های سقف با پیام درست.

## T6 — نوار شناور مقایسه (`template-parts/navigation/compare-tray.php`)
- **GOAL:** دسترسی دائمی به مقایسه از هر صفحه.
- **SCOPE:** پوستهٔ HTML: شمارنده «۱ از ۴ محصول»، تصویر/نام کوتاه با `X` تکی، «پاک کردن»، دکمهٔ زرد «مقایسه محصولات»، دکمهٔ کوچک‌سازی `.tray-mini`؛ پیش‌فرض `hidden`؛ اضافه‌شدن به `footer.php` کنار `toast`؛ رندر/نمایش با store.js + compare.js.
- **ACCEPT:** مارک‌آپ بدون JS موجود و مخفی است؛ با ۰ آیتم دیده نمی‌شود؛ CSS `navigation.css` از قبل پوشش می‌دهد.

## T7 — صفحهٔ مقایسه (`page-templates/template-compare.php` + `assets/js/compare.js`)
- **GOAL:** مقایسهٔ ۴ ستونهٔ کاملاً پویا روی ویژگی‌های واقعی محصولات.
- **SCOPE:** حالت شروع `.compare-start` (دو کارت نقطه‌چین طلایی + ریل «پیشنهادهای مقایسه» از محصولات واقعی سرور)؛ مودال `ComparePicker` (جستجوی زنده `GET /catalog?q&category&page&limit=20` + دراپ‌داون دسته‌های مادر واقعی + صفحه‌بندی ۲۰تایی + نشان انتخاب‌شده)؛ `ComparisonBoard` سمت کلاینت: اجتماع کلیدهای `specs` گروه‌بندی‌شده با `spec_groups` + گروه «اطلاعات کلی» (برند، قیمت ثبت‌شده، مدل و ظرفیت) + «سایر مشخصات»؛ سوییچ «فقط تفاوت‌ها»؛ جستجوی آنی در مشخصات؛ برچسب `<small>کمترین قیمت</small>`؛ حذف تکی/پاک کردن همه؛ دکمهٔ «افزودن محصول» تا ۴.
- **ACCEPT:** بدون مقایسه → حالت شروع + پیشنهادها؛ با مقایسه → جدول با همهٔ کلیدها؛ فیلتر تفاوت/جستجو سطرها را کم می‌کند؛ کمترین قیمت فقط روی ارزان‌ترین قابل‌سفارش.

## T8 — صفحهٔ علاقه‌مندی‌ها (`page-templates/template-wishlist.php`)
- **GOAL:** گید علاقه‌مندی‌ها با شمارنده و حالت خالی + پیشنهاد.
- **SCOPE:** سرور: crumbs/page-head/«N محصول» (شمارنده اولیه ۰)، مهارکنندهٔ گید `[data-wishlist-grid]`، حالت خالی استاندارد + ریل «پیشنهادهای جم» (محصولات واقعی)؛ client: رندر گید از state (جدیدترین اول)، به‌روزرسانی شمارنده، جایگزینی حالت خالی هنگام پر شدن.
- **ACCEPT:** بدون JS: خالی + پیشنهادها دیده می‌شود؛ با JS: کارت‌ها از state می‌آیند.

## T9 — صفحهٔ حساب کاربری (`page-templates/template-account.php`)
- **GOAL:** داشبورد ۴ کارت + تاریخچهٔ سفارش‌های کاربر لاگین‌شده.
- **SCOPE:** سرور: کارت‌های علاقه‌مندی/مقایسه/سبد/پیگیری (لینک‌ها با `MegaMenuResolver::url`)؛ اگر `is_user_logged_in()` → کوئری سفارش‌های `shop_order` با `customer_id` → ردیف‌های «کد پیگیری JM، تاریخ شمسی، مبلغ، وضعیت فارسی» + حالت خالی؛ client: شمارنده‌های کارت‌ها از state؛ لینک «ورود/ثبت‌نام» به `wc_get_page_permalink('myaccount')`.
- **ACCEPT:** لاگین‌نشده بدون تاریخچه خطا نمی‌گیرد؛ لاگین‌شده سفارش‌های خودش را می‌بیند (سفارش‌های دیگران هرگز).

## T10 — صفحهٔ سبد خرید (`page-templates/template-cart.php` + بخشی از `orders.js`)
- **GOAL:** سبد ۲۰تایی با مراحل ۳گانه و خلاصهٔ استیکی.
- **SCOPE:** سرور: نوار `order-steps` (قدم ۰)، ساختار `order-layout` + مهارکننده‌های `[data-cart-items]` + `summary-box` + SupportLink + حالت خالی + ریل پیشنهادها؛ client: رندر آیتم‌ها (تصویر/نام/کپشن، دکمهٔ علاقه، حذف، تعداد ۱..۲۰ با ±)، جمع زنده در خلاصه، لینک «ادامه و ثبت درخواست».
- **ACCEPT:** بدون JS خالی+پیشنهاد بدون خطا؛ با JS تغییر تعداد بلافاصله در خلاصه اعمال می‌شود و به state می‌رود.

## T11 — صفحهٔ ثبت سفارش دوحالته (`page-templates/template-checkout.php` + `orders.js`)
- **GOAL:** ثبت درخواست بدون پرداخت (پیش‌فرض) یا پرداخت آنلاین درگاه ووکامرس.
- **SCOPE:** سرور: steps (قدم ۱)، فرم ۳ فیلدی (نام/موبایل/نشانی) + `form-error` + خلاصهٔ استیکی با دکمهٔ submit؛ حالت `online`: رادیوهای درگاه‌های فعال `WC()->payment_gateways()` + توضیح؛ client: اعتبارسنجی محلی (نام ≥۳، موبایل `09xxxxxxxxx` لاتین‌شده، نشانی ≥۱۰) → `POST /orders` → حالت request: `.success-box` با کد `JM...` + دکمهٔ کپی (کلیپ‌بورد + fallback انتخاب متن) + لینک پیگیری، پاک‌سازی سبد؛ حالت online: ریدایرکت به `payment_url`؛ هوک `woocommerce_thankyou` → نمایش همان `.success-box` با متا JM پس از بازگشت از بانک.
- **ACCEPT:** پرداختهٔ ناقص → پیام فارسی زیر فیلد درست؛ موفق → کد + سبد پاک؛ بدون درگاه فعال در حالت online → پیام راهنما؛ پس از بازگشت بانک کد نمایش داده می‌شود.

## T12 — صفحهٔ پیگیری (`page-templates/template-tracing.php` + `orders.js`)
- **GOAL:** استعلام وضعیت با تطبیق هم‌زمان کد و موبایل.
- **SCOPE:** سرور: ساختار `tracking-area` (فرم کد+موبایل، پیش‌پرکردن `?code=`، SupportLink)؛ client: `GET /orders?code&phone` → `.tracking-result` با وضعیت فارسی زنده، تاریخ شمسی (`HomeBuilder::jalali_date` سمت سرور در پاسخ؟ — خیر: تاریخ در پاسخ REST به شمسی تبدیل می‌شود)، مبلغ فارسی؛ خطاها فارسی.
- **ACCEPT:** کد+موبایل درست → وضعیت لحظه‌ای (تغییر ادمین همان لحظه دیده می‌شود)؛ ناهماهنگ → «درخواستی با این مشخصات پیدا نشد.».

## T13 — ستون‌های کلاسیک سفارش در پیشخوان (`inc/Admin/MetaBoxes/OrderAdminColumns.php`)
- **GOAL:** مدیریت سفارش‌ها در منوی استاندارد ووکامرس با ابزارهای قالب.
- **SCOPE:** ثبت وضعیت `jaam-pending-call` در `wc_order_statuses` (توضیح «در انتظار تماس و تأیید پیش از ارسال»)؛ ستون «کد پیگیری جم استور» (متا `_jaam_tracking`) و «موبایل مشتری» (لینک `tel:`) در `manage_edit-shop_order_columns` + محتوا؛ جستجوی مستقیم کد `JM...` در باکس جستجوی سفارش‌ها (`posts_search` فقط برای shop_order)؛ وضعیت در dropdown ویرایش سفارش.
- **ACCEPT:** سفارش ثبت‌شده در ستون‌ها کد و موبایل دارد؛ جستجوی `JM123` سفارش را پیدا می‌کند؛ تغییر وضعیت از dropdown در ردیف لیست اعمال می‌شود.

## T14 — تست‌های فاز ۶ (`tests/Unit/`)
- **GOAL:** پوشش منطق سمت سرور بدون اجرای تست توسط عامل (اجرا با مالک).
- **SCOPE:** `SessionStoreTest` (ensure/save/get، سقف‌ها، کوکی، user_id)، `StateEndpointTest` (هیدریت زندهٔ قیمت، حذف حذف‌شده‌ها، پاک‌سازی POST)، `OrdersEndpointTest` (ساخت سفارش + متا JM + وضعیت، خطاهای اعتبارسنجی، GET تطبیق/عدم‌تطبیق)، `OrderStatusTest` (برچسب فارسی در `wc_order_statuses`)، افزودن کیس‌های `category/page` به `CatalogEndpointTest`؛ استاب‌های لازم در `tests/bootstrap.php` ($wpdb، dbDelta، setcookie، wc_create_order/WC_Order، wc_get_orders، gateways).
- **ACCEPT:** همهٔ فایل‌ها با `php-parser` لینت OK؛ اجرای WASM هارنس فاز ۶ `RESULT=ALL_OK`؛ تست‌ها فقط نوشته می‌شوند.

---
**ترتیب اجرا:** T1 → T2 → T3 → T4 → T5 → T6 → T7 → T8 → T9 → T10 → T11 → T12 → T13 → T14 (+ لینت سراسری و هارنس WASM).
