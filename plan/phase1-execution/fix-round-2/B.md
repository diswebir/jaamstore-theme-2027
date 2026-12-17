# اصلاح دور ۲ فاز ۱ — عامل B (امنیت/اجزا/Enqueue) — 2026-12-17

مبنا: `audit-round-2/{security,merchant,architect,wp-woo}.md` + سنتز
(میانگین ۹٫۴۹). بدون کامیت/پوش/اجرای زنده؛ فقط فیکسچر واحد.
A=CSS/UX و C=PM/اسناد هم‌زمان بودند؛ این گزارش فقط سهم B است.
شاهد نهایی B: PHPUnit کامل **109/109 تست، 1181 assertion، OK**
(94 تست دور ۱ + 15 تست خصمانه تازه `tests/php/FixRound2BTest.php`،
185 assertion) با PHP قابل‌حمل 8.4.23.

## ۱. ماتریس گیت SVG پهن شد (S2-1/S2-2/S2-9/S2-10، merchant R2)

`src/Media/SvgUploadGate.php` + فایل اصلی core:

- هر مسیر نوشتن متا گارد دارد: `add_post/term_metadata` و
  `update_post/term_metadata` و `update_*_metadata_by_mid` (ترتیب
  آرگومان by_mid در WP 7.2 راستی‌آزمایی و جدا هندل شد). مقدار متا
  بازگشتی اسکن می‌شود: اسکالر، لیست کامایی و آرایه تودرتو
  (`_thumbnail_id=['42']` دیگر عبور نمی‌کند).
- نرمال‌سازی mime در هر سه جا یکی شد: بریدن پارامتر `;`، trim و
  lower؛ `image/svg` و `image/x-svg` هم SVG‌اند. prefilter نوع
  پارامتر‌دار با نام `x.png` و نام‌های `x.svg `/`x.svg.` را می‌گیرد؛
  `wp_check_filetype_and_ext` ext فاصله‌دار/بزرگ (`' svg'`/`'SVG'`) را
  می‌گیرد؛ `upload_mimes@999` کلید `'SVG'`/`' svg '` و هر مقدار mime
  SVG زیر کلید بی‌گناه را برمی‌دارد. `authorize_selection` با mime
  پارامتر‌دار/alias/خالی در زمینه محصول fail-closed است؛ لوگوی خود
  فروشگاه در فیلد لوگو همچنان قابل انتخاب دوباره است.
- `customize_register` با اولویت **999** ثبت می‌شود، بعد از
  `register_controls` (اولویت ۱۰ سازنده مدیر)، پس حذف
  `custom_logo` روی کنترل واقعاً ساخته‌شده می‌افتد؛ تست با مدیر
  دیرثبت. `site_icon` عمداً دست نخورد (فاوآیکون است، لوگو نیست؛
  نکته S2-2).
- **degrade بی‌گیت نیست:** در `plugins_loaded` اول فقط گارد رد SVG
  ثبت می‌شود (`jaamstore_core_register_svg_deny_gate`، require مستقیم
  سه فایل کلاس، مسیر رد PHP 7.4-امن)، بعد چهار گارد با همان ترتیب
  قبلی (multisite ← نسخه ← وو ← قالب) و بعد autoloader/HPOS/ثابت
  نسخه. در degrade هیچ سرویس دامنه‌ای ثبت نمی‌شود ولی افزونه
  SVG-فعال‌کن دفاع را دور نمی‌زند. توابع سراسری core با
  `function_exists` نگهبانی شدند و قالب فرزند با `get_template()` +
  نسخه والد سنجیده می‌شود، نه نام stylesheet فرزند.
- `process_logo_svg` **خصوصی** شد؛ تنها ورودی عمومی
  `handle_logo_upload` است. وقتی کاربر WP لاگین است، قابلیت از خود
  کاربر جاری گرفته می‌شود و آرایه صدا‌زننده نمی‌تواند آن را باد
  کند. هدف باید مسیر `.svg` باشد (نوشتن روی `.php` رد)، `size`
  باید int و برابر بایت خوانده‌شده باشد، و seam ‏`$reader` فقط با
  پرچم صریح `$allow_test_reader=true` کار می‌کند (قرارداد فاز ۲:
  پنل reader پاس نمی‌دهد؛ تست‌های موجود به‌روز شدند).

## ۲. فهرست سفید اسلات باریک شد (S2-3)

`inc/UI/SlotHtml.php`: بعد از `wp_kses` یک پس‌پردازش باریک‌کننده
اجرا می‌شود، چون wp_kses این‌ها را مدل نمی‌کند: اکشن فرم فقط نسبی
هم‌سایت (اکشن خارجی/پروتکل‌نسبی حذف، فرم می‌ماند)،
`input`های password/hidden/file/image کامل حذف، `href/src`
پروتکل‌نسبی `//evil` حذف، و `fill/stroke/clip-path/mask/filter`
با `url(...)` غیرفرگمنتی حذف (`url(#id)` می‌ماند). fallback بدون
wp_kses دیگر regex نیست: پارس واقعی DOM با همان فهرست سفید، پس
دورزدن بدون‌فاصله (`class="x"href="javascript:..."`) بسته است.

## ۳. `write_atomically` (S2-4)

`SvgSanitizer.php`: مد نهایی clamp می‌شود
(`(قبلی & 0664) | 0644`): ‏0600 قدیمی 0644 وب‌خوانا، 0777 بدون
جهان‌نویس‌پذیری (0664)، 0664 عمدی حفظ. هدف دارای NUL یا پوشه با
`false` برمی‌گردد (نه ValueError، نه warning نشت‌کرده rename) و
بعد از rename پوشه fsync می‌شود تا خود جایگزینی هم ماندگار باشد.

## ۴. `logo_url` (S2-5)

`Icons.php`: لوگو فقط مسیر زیر `uploads/` یا `assets/images/` با
پسوند تصویری، بدون query/fragment و بدون traversal/جداکننده
کدگذاری‌شده است — نسبی یا مطلق هم‌مبدأ (طرح+میزبان+پورت) با
`home_url`. ‏`/wp-admin/admin-ajax.php?action=...` و
`https://good:8443` و `http://good` در برابر home ‏https همگی به
نشان پیش‌فرض برمی‌گردند. قرارداد فاز ۲: پنل URL آپلود لوگو را
پاس می‌دهد، نه هر مسیر سایت.

## ۵. Enqueue (S2-6، architect #2)

`inc/Setup/Enqueue.php`:

- sweep با provenance دقیق روی مسیر پارس‌شده است (query/fragment
  بریده، decode شده): فقط توالی لنگردار
  `wp-includes/blocks/`، `wp-includes/css/dist/block-{library,editor}/`
  و `wp-content/plugins/woocommerce/assets/client/blocks/`. هندل
  درگاه با آن مسیر زیر پوشه خودش یا در query زنده می‌ماند؛ هندل
  رجیستری بلوک هم اگر srcش از پوشه افزونه دیگری باشد حذف نمی‌شود
  (فقط src غایب/alias یا provenance واقعی). hintها هم همین قاعده را
  دارند (درخت `assets/client` خود وو و `wp-includes/js/dist` حذف،
  hint درگاه می‌ماند).
- `module_tag` فقط ویژگی‌های واقعی تگ آغازین را دست می‌زند
  (توکنایزر با احترام به کوتیشن): `type=text/javascript` بی‌کوتیشن
  جایگزین می‌شود نه تکراری، و `type='x'` داخل مقدار src دست‌نخورده
  می‌ماند. فیلتر `jaamstore_module_entries` و ورودی صریح نمی‌توانند
  `jquery`/هندل‌های محافظت‌شده/بلوکی را ماژول یا تصاحب کنند
  (`isReservedHandle` در هر سه مسیر + خود `module_tag`).
- مسیر کدگذاری‌شده رد است: `%2e%2e`/`%2f`/`%5c` و decode-then-check
  برای کدگذاری دوتایی؛ query/fragment/کنترل هم رد.
- هندل مسیرمحور تصادم‌ناپذیر شد: `-` داخل سگمنت `--` و `.` می‌شود
  `-.`؛ ‏`a/b-c.js` ‏(`jaamstore-a-b--c`) و `a-b/c.js`
  ‏(`jaamstore-a--b-c`) دیگر یکی نیستند.
- `deps` اعتبارسنجی می‌شود: هندل بلوکی (صریح/رجیستری) از dep حذف،
  self-dep و تکراری حذف، `jquery` می‌ماند.
- **گارد بودجه فیلتر stylesheet:** سقف gzip هر مسیر
  (`ROUTE_CSS_BUDGET` از README §7/css-inventory: خانه 19456،
  فروشگاه/جستجو 17408، بقیه 15360) در `front()` اعمال می‌شود؛
  ورودی‌ای که مسیر را از سقف رد کند drop می‌شود. تصمیم خالص در
  `stylesheetsWithinBudget()` تست شده است.

## ۶. سقف ابعاد پاک‌ساز (S2-7)

فقط `svg/symbol` نیست: `width/height` همه عناصر بوم‌مانند
(rect/use/pattern/marker/filter/mask)، `markerWidth/Height` و
`r/rx/ry` سقف 2048 دارند، درصد سقف 100، `width/height/r=0` رد،
`transform/gradientTransform/patternTransform` با
`scale`/`matrix` بالای `MAX_SCALE=100` رد، و `font-size`/
`stroke-width` بالای 2048 رد. کامنتی که فقط نام `<!DOCTYPE` را
می‌آورد دیگر مثبت کاذب نمی‌دهد؛ DOCTYPE واقعی بعد از کامنت همچنان
رد است.

## ۷. money (S2-8)

float از نمایش ده‌دهی کوتاه‌ترین round-trip خوانده می‌شود:
`0.4999999999` دقیق می‌ماند و **پایین** گرد می‌شود («۰ تومان»، نه
پیش‌گرد 0.500000 و «۱»)؛ `123456789012345.6` دقیق چاپ می‌شود.
حکم رشته‌ای صریح و تست‌شده: `.5` و `5.` پذیرفته، گروه‌بندی
هزارگان باید واقعی باشد (`5,00,0` خراب است، نه 5000)، و صفرهای
پیشرو سقف طول را نمی‌شکنند.

## ۸. متن degrade و ثبت‌کننده‌ها (merchant R1، architect #4)

`Bootstrap::degrade_notices` بر اساس توان خواننده شاخه می‌شود:
مدیر دارای `activate_plugins` دستور نصب می‌بیند؛ اپراتور
(`manage_woocommerce`/`jaam_manage_storefront`) متن «با مدیر
فروشگاه هماهنگ کنید» را می‌بیند، نه دستور نصبی که از دستش
برنمی‌آید. سرویس‌های gated در متن هشدار نام برده می‌شوند و نام
تکراری یک بار ثبت می‌شود. شرط کهنه fallback ادیتور
(merchant R3) را عامل A هم‌زمان کامل‌تر بست (fallback سه‌فایلی
fonts/tokens/editor-style در هر دو حالت فونت)؛ B آن را راستی‌آزمایی
کرد و دوباره ننوشت.

## مانده/قرارداد فاز ۲

- ماتریس کامل زنده SVG روی WP واقعی همچنان آیتم G1 است (این دور
  فقط واحد + فیکسچر؛ طبق دستور، اجرای زنده انجام نشد).
- پنل فاز ۲: `handle_logo_upload` بدون reader، هدف `.svg` زیر
  آپلود، و `logo_url` از همان مسیر آپلود. فرم واقعی پنل اگر روزی
  از اسلات رد شود، اکشنش باید نسبی هم‌سایت و بدون
  password/hidden باشد، وگرنه اسلات آن را می‌اندازد.
- هیچ کامیت/پوش انجام نشد.
