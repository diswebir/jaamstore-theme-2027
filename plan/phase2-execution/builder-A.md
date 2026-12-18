# سازنده A — فاز ۲: اسکیما/ذخیره/درون‌ریزی تنظیمات + نقش فروشنده

برنچ `muse-edite`، مبنا HEAD `aea1316`. کامیت/پوش انجام نشد. `refrence/` دست نخورد.

## چه ساخته شد

| فایل | محتوا |
|---|---|
| `wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php` | ۵۳ فیلد در ۷ تب (هویت ۸، تماس ۱۲، هدر ۵، خانه ۹، فروشگاه ۱۰، سفارش ۹، ابزارها ۰ — تب ۷ فقط اقدام است)، نوع/پیش‌فرض/تب/برچسب فارسی/سقف‌های بند ۳.۲، `schema_version=1`، فهرست slug رزروشده تب ۵ |
| `src/Options/OptionsValidator.php` | اعتبارسنجی سخت‌گیرانه: گرافم با `grapheme_strlen` پس از NFC، موبایل `09xxxxxxxxx`/تلفن ثابت/ایمیل/کدپستی با نرمال‌سازی ارقام فارسی-عربی، URL فقط https یا نسبی داخلی (نقشه/اجتماعی فقط https)، سرریز = رد (نه برش/clamp)، کلید ناشناخته حذف+گزارش، خطای یک فیلد = رد کل تب، فیلد حساس نقش کمتر نادیده+`warnings[]` (بند ۷.۱)، رجیستری فیلتر (سقف ۸/الگو/رزروشده/تکراری)، جای‌نگهدار اعلان فقط `{tracking_last4}`/`{name}`/`{amount}`، alt تصویر اجباری مگر تزئینی، HTML خام در متن رد |
| `src/Options/OptionsDecoder.php` | داده خراب → پیش‌فرض همان فیلد + لاگ، بدون fatal؛ آیتم خراب تکرارگر حذف و بقیه می‌مانند؛ برش اجباری فقط با هشدار صریح (نام فیلد + طول قبل/بعد)؛ ناهم‌خوانی `schema_version` → پیش‌فرض + هشدار (حدس روی داده قدیمی ممنوع) |
| `src/Options/OptionsDb.php` | اینترفیس ذخیره + پیاده‌سازی `$wpdb`: CAS با `UPDATE wp_options … WHERE option_value=<خام قبلی>` در تراکنش، جدول `{$prefix}jaam_option_revisions` با ستون `tab`، جدول توکن درون‌ریزی `{$prefix}jaam_import_tokens` (فقط هش توکن) |
| `src/Options/OptionsStore.php` | خواندن/ذخیره تب با CAS اتمیک، بازبینی پیش از ذخیره، سقف ۵ بازبینی، rollback با شماره revision تازه (قابل برگشت)، بازنشانی بخش/کل |
| `src/Options/ImportExport.php` | برون‌بری JSON (با پرچم `contains_sensitive`)، درون‌ریزی سه‌مرحله‌ای dry-run diff (added/changed/removed) + توکن اعمال یک‌بارمصرف ۳۲ بایتیِ هش‌شده، ۱۵ دقیقه، گره‌خورده به sha256 فایل + revision + کاربر + schema_version؛ سقف 256KB/عمق ۱۰/۵۰۰۰ کلید؛ تکرار اعمال = گزارش نتیجه قبلی بدون تغییر دوم |
| `src/Roles/CapabilityMatrix.php` | ماتریس بند ۷.۱: فهرست بسته قابلیت بومی فروشنده، `jaam_*` فروشنده (storefront/prices/orders/logo_svg)، همه `jaam_*` مدیر کل (شامل refund/redirects)، نگاشت اقدام→قابلیت + `allows()` |
| `src/Roles/ShopManagerRole.php` | ساخت/همگام‌سازی idempotent نقش `jaam_shop_manager` با نسخه‌بندی قابلیت‌های اعطایی core، غیرفعال‌سازی (فقط قابلیت‌های core برداشته می‌شود، دستی می‌ماند و گزارش می‌شود، نقش با `read` می‌ماند)، uninstall (حذف `jaam_*` از همه نقش‌ها، حذف نقش فقط بدون کاربر وگرنه تنزل به `read`)، ثبت هوک همگام‌سازی روی `init` |
| `jaamstore-core.php` | فقط ۲ خط افزوده: ثبت `ShopManagerRole::register()` پس از گاردها (جراحی، منطق دیگران دست نخورد) |
| `src/Support/ErrorMessages.php` | ۴ ردیف از کاتالوگ موجود 08/02 §۱.۷ عین متن جدول اضافه شد: `validation_failed`، `revision_conflict`، `import_file_invalid`، `import_conflict` — کد تازه‌ای ساخته نشد تا تست همگام‌سازی کاتالوگ سبز بماند |
| `tests/php/Phase2OptionsTest.php` | ۱۷ تست واحد با FakeDb درون خود تست (استاب نقش هم همان‌جا؛ `wp-stubs.php` دست نخورد) |

## رابط عمومی برای ایجنت B (پنل) — امضاهای دقیق

```php
use JaamStoreCore\Options\{OptionsSchema, OptionsStore, ImportExport};

OptionsSchema::tabs(): array    // tab_key => ['label'=>فارسی] به ترتیب پنل
OptionsSchema::fields(): array  // key => {key,type,tab,label,default,max?,min?,max_int?,
                                //         choices?,https_only?,format?,sensitive?,
                                //         max_items?,item? (زیراسکیمای تکرارگر)}
OptionsSchema::tab_fields(string $tab): string[]
OptionsSchema::defaults(): array

$store = OptionsStore::make();  // $wpdb-backed + ساخت جدول‌ها
$store->get(): array            // مقادیر رمزگشایی‌شده (پیش‌فرض روی خرابی)
$store->get_with_meta(): array  // {values,revision,schema_version,corrupted,warnings[],revision_token}
$store->revision_token(): string
$store->save_tab(string $tab, array $values, string $revision_token, int $user_id,
                 array $context = []): array
    // $context['can_manage_options'] را B باید از کاربر جاری پر کند (بند ۷.۱)؛
    // بدون آن از current_user_can خوانده می‌شود و در نبودش false (fail-closed).
    // نتیجه: {ok,status(200|409|422),code?,message?,errors?: field=>{code,reason,message},
    //         warnings: string[] (فیلد حساس نادیده), unknown: string[],
    //         revision?, revision_token?}
$store->revisions(int $limit = 5): array  // [{id,tab,user_id,revision_number,created_at}] تازه‌ترین اول
$store->rollback(int $revision_id, int $user_id, ?string $revision_token = null): array
$store->reset_tab(string $tab, int $user_id, string $revision_token): array
$store->reset_all(int $user_id, string $revision_token): array

$ie = new ImportExport($store);
$ie->export(int $user_id): array   // {ok,status,filename,json,revision,contains_sensitive:true}
                                   // هشدار سند داخلی + دانلود POST/nonce/هدرها با پنل است (بند ۴.۳)
$ie->dry_run(string $json, int $user_id): array
    // {ok,status,diff: field=>{change:added|changed|removed,before,after},
    //  unknown[],apply_token,expires_at,revision} — صفر تغییر تنظیمات
$ie->apply(string $apply_token, string $json, int $user_id): array
    // {ok,status(200|409),code?,revision?,already_applied?}
```

تب‌ها: `identity, contact, header, home, shop, orders, tools`.
ذخیره فقط فیلدهای همان تب را می‌پذیرد؛ فیلد غایب مقدار فعلی‌اش را نگه می‌دارد.

## نگاشت تسک‌های JS-P2-Txx

| تسک | وضعیت در این تحویل |
|---|---|
| JS-P2-T01 اسکیما + سقف بند ۳.۲ + گرافم | انجام (هسته)؛ شمارش خودکار کلید در برابر ردیف‌های جدول سند در `plan-consistency` نیست — تست واحد سقف‌های نمونه را می‌سنجد |
| JS-P2-T51 پیش‌فرض رفرنس + schema_version | جزئی: پیش‌فرض‌ها و رد نسخه ناسازگار هست؛ مهاجرت از نسخه قبلی وجود ندارد چون نسخه قبلی‌ای نیست (v1 اولین است) |
| JS-P2-T02 رمزگشای داده خراب | انجام (هسته)؛ بنر پنل با B است |
| JS-P2-T03 ذخیره تب اتمیک + فیلد حساس | هسته انجام؛ هندلر AJAX/nonce با B/دیگران است |
| JS-P2-T04 بازبینی + بازگردانی | انجام (سقف ۵، تب هر بازبینی، rollback تازه) |
| JS-P2-T05 CAS | انجام (UPDATE شرطی در تراکنش؛ تست دو ذخیره هم‌توکن: دقیقاً یک برنده، یک بازبینی) |
| JS-P2-T06 برون‌بری/درون‌ریزی + توکن | هسته انجام؛ هشدار پیش از دانلود/هدرها/حسابرسی با پنل است |
| JS-P2-T14 تا T17، T19 (داده تب‌ها) | اسکیمای داده هر ۷ تب آماده؛ رندر با B است |
| JS-P2-T21 نقش + ماتریس | نقش و ماتریس و چرخه عمر انجام؛ تست کاربر واقعی روی WP و رمز عبور برنامه/XML-RPC/نرخ بازیابی ساخته نشد |
| JS-P2-T55 meta-cap و گیت بازپرداخت | ساخته نشد (بیرون مالکیت A) |
| JS-P2-T57 تأیید تغییر تماس/لینک | ساخته نشد؛ فقط اعتبارسنجی قالب تماس/لینک در اسکیماست |

## شواهد تست (عدد واقعی)

```
$ ~/workspace/wordpress-test/runtime/php/php vendor/bin/phpunit --filter Phase2Options
OK (17 tests, 323 assertions)

$ ~/workspace/wordpress-test/runtime/php/php vendor/bin/phpunit   # کل سوئیت PHP
OK (179 tests, 2398 assertions)
```

پوشش تست A: اسکیما/برچسب/سقف‌ها، بردار گرافم (نیم‌فاصله، اعراب ترکیبی، ایموجی خانواده)،
رد سرریز متن/عدد/تکرارگر، قالب موبایل/تلفن/ایمیل/کدپستی/URL (https و نسبی و رد
javascript/data/http/پروتکل‌نسبی)، کلید ناشناخته، فیلد حساس فروشنده، رجیستری فیلتر،
جای‌نگهدار اعلان، alt تصویر، خرابی decoder و برش با هشدار، CAS یک‌برنده، سقف ۵ بازبینی و
rollback رفت‌وبرگشت، بازنشانی بخش/کل، export→dry-run→apply و تکرار idempotent، هر چهار
ناهم‌خوانی توکن (کاربر/فایل/revision/انقضا) با 409، سقف‌های فایل درون‌ریزی، نقش idempotent
و فهرست بسته و غیرفعال‌سازی/uninstall و ماتریس اقدام.

## موارد باز صادقانه

1. **روی WP واقعی اجرا نشد**: تست‌ها واحد و با FakeDb هستند که معنای UPDATE شرطی را
   مدل می‌کند؛ مسیر `$wpdb` (تراکنش، ساخت جدول، CAS روی MariaDB) پروب زنده ندارد.
2. **عنوان پیش‌فرض ۵ گروه مگامنو** («گوشی موبایل» و…) از رفرنس خوانده نشده و پیش‌فرض
   قابل‌ویرایشِ موقت است؛ مقابله با فیکسچر رفرنس لازم است. بقیه پیش‌فرض‌های نام‌برده سند
   (کپسول‌ها، ۵ گروه مشخصات، حالت استعلامی، ۱۰۰ ردیف قیمت) عین سند است.
3. **audit** رویدادهای تنظیمات/import/نقش نوشته نمی‌شود (کاتالوگ audit مالک دیگری
   دارد)؛ `warnings[]` فیلد حساس برگردانده می‌شود تا caller ثبت کند. شکست audit =
   توقف عمل (fail-closed بند ۷.۱) هنوز پیاده نشده.
4. **تأیید تغییر تماس/لینک بیرونی (JS-P2-T57)** و هشدار فوری مدیر کل ساخته نشد.
5. نقش: گارد meta-cap، گیت بازپرداخت، خاموشی رمز عبور برنامه/XML-RPC و نرخ بازیابی
   رمز (JS-P2-T21/T55) ساخته نشد؛ فقط نقش/ماتریس/چرخه عمر است.
6. سقف‌های فرعیِ بی‌ردیف در جدول ۳.۲ با انتخاب محافظه‌کارانه: گیرنده اعلان حداکثر ۱۰،
   آیکون ۶۴ گرافم، محصول دستی هر ریل ۴۸، ویژگی هر گروه مشخصات ۶۴ — در اسکیما صریح‌اند
   و اگر سند عدد دیگری قفل کند باید عوض شوند.
7. مهاجرت اسکیما از نسخه قبلی وجود ندارد (فقط v1)؛ نسخه ناسازگار در decoder/import رد
   و گزارش می‌شود.
