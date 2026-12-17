# اصلاح دور ۱ — ایجنت A: قراردادها و وردپرس/ووکامرس

> **تصحیح دور ۲:** شمارش‌های این گزارش برای endpoint و الگوی مسیر و نامک رزروشده با ADR-023 و گزارش `fix-round-2/A.md` جایگزین شده‌اند: ۱۳ endpoint ووکامرس شامل `payment-methods` و ۳۵ الگوی مسیر و ۳۸ نامک رزروشده (۱۸+۷+۱۳)؛ عددهای ۱۲ endpoint و ۳۴ الگو و ۱۷ نامک مسیر در متن زیر تاریخی و متن بازنده‌اند.

تاریخ: ۲۰۲۶-۱۲-۱۷. دامنه ویرایش: فقط اسناد حاکم `plan/README.md` و
`plan/00-discovery-and-architecture/02` و `03` و `04` و `06` و `08`؛ گزارش‌های
`audit-round-1/` و بقیه `phase0-execution/` ویرایش نشدند و این فایل تنها خروجی تازه آن پوشه است.
همه حکم‌ها در ADR-022 (`00/08:39`) ثبت و متن بازنده از اسناد حاکم حذف شد؛ پذیرش T69 به
ADR-001 تا ADR-022 به‌روز شد (`00/08:162`). شاهد سورس پین‌شده از ممیزی‌ها و بازبینی مستقیم
`~/workspace/wordpress-test/wordpress` است؛ عددی ساخته نشده و هر عدد تازه (۱۲۸ بیت، ۲۶ نویسه،
۱۳/۱۶ نویسه نامک، ۳۴ الگو) یا تصمیم فنی صریح ممیزی است یا شمارش از خود جدول/سورس.

## بستن C-1 تا C-14

| مورد | اصلاح قفل‌شده | فایل:خط |
|---|---|---|
| C-1 | فیلتر جدای `use_widgets_block_editor=false` کنار دو فیلتر post، با assert در تست Zero Gutenberg و پذیرش T11 | `plan/README.md:14`؛ `plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md:11` و `:167` |
| C-2 | هدر core فقط `Requires at least: 7.2` + `Requires PHP: 8.4` + `Requires Plugins: woocommerce` (+ text domain زیر)؛ هدر قالب هم همین حداقل‌ها؛ هدر سفارشی سازگاری با `extra_plugin_headers`/`extra_theme_headers` + `get_file_data()` خوانده می‌شود، نه تزئینی | `02-wordpress-dynamic-architecture.md:31` |
| C-3 | ستون فایل T09 از مسیر ناموجود به سند واقعی ADRها | `02-wordpress-dynamic-architecture.md:165` |
| C-4 | فهرست بسته نامک رزروشده یکجا: ۱۸ نامک مسیر/برگه + ۷ alias فارسی + ۱۳ نامک endpoint وو شامل `payment-methods` (جمع ۳۸؛ تصحیح دور ۲)؛ رد سروری ساخت/تغییرنام و گزارش سلامت موجود | `03-routing-permalinks-and-system-pages.md:43` |
| C-5 | `ToggleDTO.product_id:int\|null`؛ `OrderDTO.code_already_shown:bool` (نخست `false`، replay/پیگیری `true`)؛ `brand_source=ambiguous` فقط ایندکس و در DTO همیشه `brand=null` | `04-contracts-and-data-model.md:64` و `:59` و `:163` |
| C-6 | فهرست بسته هوک ایندکس: محصول/واریانت/زباله و حذف/term و رابطه/attribute/موجودی/متای قیمت (`updated_post_meta` فقط ۵ کلید) + صف صریح ویرایشگر قیمت گروهی؛ سند 02 فقط ارجاع به همین فهرست | `04-contracts-and-data-model.md:26`؛ `02-wordpress-dynamic-architecture.md:157` |
| C-7 | برش امن فقط مقدار نامعتبر با `decode_warning`؛ مقدار معتبر هرگز بریده/اصلاح خاموش نمی‌شود | `04-contracts-and-data-model.md:35` |
| C-8 | snapshot فقط برش `{tab,data}` همان تب؛ بازگردانی فقط همان تب را زیر CAS ادغام می‌کند و تب‌های دیگر دست‌نخورده‌اند + تست پذیرش سه‌مرحله‌ای؛ ردیف اسکیما هم‌متن | `04-contracts-and-data-model.md:36` و `:179` |
| C-9 | tie-break برند قطعی: `term_order` صعودی سپس `term_id` صعودی (taxonomy و attribute) | `04-contracts-and-data-model.md:160` |
| C-10 | `session_hash` ردیف حساب هش SHA-256 توکن تصادفی ≥۱۲۸ بیت، بی‌کوکی و خواندن فقط با `user_id`؛ پس از ادغام ورود ردیف مهمان حذف و کوکی `jaam_session` با انقضای گذشته باطل می‌شود | `04-contracts-and-data-model.md:151` |
| C-11 | وضعیت `wc-jaam-awaiting` (پس از `wc-` ‏۱۳ نویسه، کامل ۱۶، زیر سقف `varchar(20)` هر دو ذخیره) با دو فیلتر ثبت وو؛ کد `JM`+۲۶ نویسه از `random_bytes(16)` (≥۱۲۸ بیت)؛ منبع شمارش صدور دوباره: `reissue_count` عمر + audit پنجره ۲۴ساعته | `04-contracts-and-data-model.md:153` و `:173` |
| C-12 | نام `permission_callback` هر ۱۴ route در جدول (عمومی‌ها هم callback نام‌دار؛ `__return_true` بی‌نام ممنوع) | `04-contracts-and-data-model.md:69` و ردیف‌های `:73` تا `:86` |
| C-13 | نبود endpoint پیش‌اعتبارسنجی کوپن تصمیم صریح: کوپن فقط در `POST /orders`، خطا `422 coupon_invalid` با سبد/سفارش بی‌تغییر و ثبت دوباره با کلید تازه | `04-contracts-and-data-model.md:112` |
| C-14 | تعریف شمارش یگانه: ۳۴ الگوی مسیر = ۱۹ محتوایی + ۳ غیرمحتوایی (alias/صفحه‌بندی فرود/404) + ۱۲ endpoint وو؛ T19 و پروب مسیر و ردیابی هم‌عدد | `03-routing-permalinks-and-system-pages.md:39` و `:81`؛ `06-test-strategy-and-fixtures.md:42`؛ `08-decisions-risks-and-traceability.md:152` |

## یافته‌های تازه WP/Woo

| یافته | اصلاح قفل‌شده | فایل:خط |
|---|---|---|
| قفل ارتقا اتمیک نیست | گرفتن قفل فقط `INSERT IGNORE` خام با دقیقاً یک ردیف متأثر + ابطال کش کلید/`alloptions`/`notoptions`؛ `add_option` صریحاً ممنوع (در سورس پین‌شده `ON DUPLICATE KEY UPDATE` است و دو برنده می‌سازد). همین حکم برای ساخت نخست `jaamstore_options` و متن ADR-018 | `02-wordpress-dynamic-architecture.md:36`؛ `04-contracts-and-data-model.md:36`؛ `08-decisions-risks-and-traceability.md:32` |
| آپشن برگه وو هم‌گام نیست | پنج آپشن `woocommerce_shop/cart/checkout/myaccount/terms_page_id` با نگاشت جم هم‌گام؛ ابزار می‌نویسد، حل‌کننده ناهمگامی را در گزارش سلامت می‌نشاند، اصلاح فقط ابزار صریح | `03-routing-permalinks-and-system-pages.md:56` و `:62` |
| شورت‌کد برگه وو نامشخص | انتخاب قفل: سبد `[woocommerce_cart]` و حساب `[woocommerce_my_account]` در محتوا + رندر `the_content`؛ تسویه بدون شورت‌کد وو و رندر صریح فرم JM؛ برگه موجود بی‌شورت‌کد بازنویسی نمی‌شود و گزارش می‌شود | `03-routing-permalinks-and-system-pages.md:62` |
| endpoint حساب/تسویه در جدول نیست | ۱۲ ردیف endpoint (تسویه: `order-pay`، `order-received`؛ حساب: `orders`، `view-order`، `downloads`، `edit-account`، `edit-address`، `lost-password`، `customer-logout`، `add-payment-method`، `delete-payment-method`، `set-default-payment-method`) با قالب و `noindex` و قاعده تغییر نامک endpoint | `03-routing-permalinks-and-system-pages.md:25` تا `:36` و `:39` |
| پین `7.2.0` غلط | پین `7.2` با `$wp_db_version=64486` در README و 06 و ADR-002؛ دام `version_compare('7.2','7.2.0')=-1` و assert CI هر دو مقدار | `plan/README.md:3` و `:148`؛ `06-test-strategy-and-fixtures.md:23`؛ `08-decisions-risks-and-traceability.md:16` |
| `deactivate_plugins` مبهم | فقط شکل صریح سه‌آرگومانی: شبکه‌ای `(plugin_basename(__FILE__), false, true)` و تک‌سایت `(…, false, false)` | `02-wordpress-dynamic-architecture.md:39` |
| پین ارز IRT نیست | `woocommerce_currency='IRT'` قفل؛ ارز دیگر = هشدار ادمین + رد سفارش JM و ذخیره قیمت، بدون تبدیل حدسی؛ تنظیم فقط ابزار صریح با تأیید | `04-contracts-and-data-model.md:11` |
| `@version` override نیست | هر override زیر `woocommerce/` با `@version` برابر قالب پین‌شده وو؛ مقابله CI و مقابله diff تک‌تک در ارتقای وو | `02-wordpress-dynamic-architecture.md:150` |
| text domain/ترجمه نیست | قالب `jaamstore` و core ‏`jaamstore-core` با هدر و `Domain Path` و لود نام‌دار و `languages/` و `.pot`/`fa_IR.po`/`fa_IR.mo` هر دو در درخت | `02-wordpress-dynamic-architecture.md:31` و `:45` و `:94` و `:154` |
| theme support نیست | `add_theme_support('woocommerce')` روی `after_setup_theme`؛ پشتیبانی گالری وو صریحاً اعلام نمی‌شود + assert G1 | `02-wordpress-dynamic-architecture.md:155` |
| `rest_api_init` نیست | ثبت همه routeها فقط `RestBootstrap` روی `rest_api_init`؛ بیرون آن grep معماری رد می‌کند | `02-wordpress-dynamic-architecture.md:156`؛ `04-contracts-and-data-model.md:69` |
| slug وضعیت JM و سقف ۱۷ | در C-11 بسته شد (`jaam-awaiting` = ۱۳ نویسه پس از `wc-`) | `04-contracts-and-data-model.md:153` |

## راستی‌آزمایی grep (اسناد حاکم: README + `00/*`)

- متن بازنده به‌عنوان حکم فعال صفر است: `Requires WordPress`، `plan/00/adr`، «۱۹ مسیر جدول»،
  ردیف REST با `permission_callback` فقط «§۵.۱» و `add_option(` برای قفل/ساخت نخست هیچ‌کدام
  نیستند؛ رخدادهای باقی‌مانده `7.2.0` و `add_option` و شکل مبهم `deactivate_plugins(...,true)`
  فقط در جمله نفی صریح همان بندها هستند («پین نیست»/«ممنوع است»/«معتبر نیست»).
- حکم‌های تازه حاضرند: `use_widgets_block_editor` ‏۴، `INSERT IGNORE` ‏۴، `ADR-022` ‏۲،
  `wc-jaam-awaiting` ‏۲، `code_already_shown` ‏۳، `rest_api_init` ‏۳، «۳۴ الگوی» ‏۴ رخداد.
- `python3 plan/phase0-execution/plan-consistency.py` اجرا شد: مقابله متن بازنده
  «برخورد نامجاز: ۰» و «ADR: ۲۲ ADR بررسی شد» سبز است، ولی حکم کلی اسکریپت قرمز ماند
  (۶۱ شکست یتیم‌ردیف تسک و گیت ماتریس در اسناد فاز/حاکم، بیرون دامنه این اصلاح و هم‌زمان با
  اصلاح‌های دیگر)؛ خروجی ذخیره‌شده و خود اسکریپت ویرایش نشدند، چون مالک آن‌ها این ایجنت نیست.
- نکته هم‌گامی بیرون دامنه: متن فاز ۶ برای کد JM آنتروپی ۸۰ بیت/۱۶ نویسه دارد و با حکم حاکم
  تازه (≥۱۲۸ بیت/۲۶ نویسه، طبق ممیزی WP) متن بازنده است؛ ویرایش اسناد فاز در دامنه ایجنت A
  نبود و ADR-022 آن را باطل اعلام می‌کند تا مالک فاز ۶ هم‌متنش کند.
