# راهنمای تست قالب JaamStore

## ۱) سوئیت خودکار (قابل تکرار از clone تازه)

پیش‌نیاز: PHP ‎8.2+‎ و Composer. نسخهPHPUnit اعلام‌شده در `composer.json` ریشه ریپو `^11.0` است.

```bash
composer install
composer test
# معادل مستقیم:
vendor/bin/phpunit --configuration jaamstore/tests/phpunit.xml.dist
```

تست نرمال‌ساز سمت کلاینت (برابری JS/PHP):

```bash
node tools/test-store-js.mjs
```

خروجی مورد انتظار (دور ۶): **352 تست / 1450 assertion سبز (45 فایل) + JS ‏24/24**.
سوئیت روی هارنس FakeWordPress اجرا می‌شود (بدون نصب وردپرس) و همه مسیرهای
حیاتی را پوشش می‌دهد: ایندکس تایپ‌دار و خودترمیم (`CatalogIndexTest`)، جریان
revision پنل (`AjaxRevisionFlowTest`)، ساخت خودکار برگه‌ها
(`PermalinksSpecTest`)، پاک‌سازی توکن (`NormalizerSpecTest`) و uninstall
(`UninstallFileTest`).

## ۲) تست روی وردپرس/ووکامرس واقعی (چک‌لیست زنده)

این بخش در sandbox اجرا نشد (محیط WP/Woo/MySQL در دسترس نبود)؛ برای ممیزی
زنده روی استیج با wp-cli اجرا شود:

```bash
wp theme activate jaamstore
# برگه‌های سیستمی باید خودکار ساخته شده باشند (بدون باز کردن پنل):
wp post list --post_type=page --fields=post_name
curl -s -o /dev/null -w '%{http_code}\n' https://YOUR-SITE/مقایسه/
curl -s -o /dev/null -w '%{http_code}\n' https://YOUR-SITE/وبلاگ/

# ایندکس تایپ‌دار پس از فعال‌سازی پر شده است:
wp db tables | grep jaam_catalog_index
wp db query "SELECT COUNT(*) FROM wp_jaam_catalog_index"

# خودترمیم: جدول را دستی حذف کنید؛ جستجو باید بدون ورود به پنل برگردد:
wp db query "DROP TABLE wp_jaam_catalog_index"
curl -s 'https://YOUR-SITE/?q=%D8%A7%DB%8C%D9%81%D9%88%D9%86+%DB%B1%DB%B7' | head
wp db query "SELECT COUNT(*) FROM wp_jaam_catalog_index"

# شش پروب جستجو (هرکدام دقیقاً محصول درست):
#   iphone17 ، ایفون ۱۷ ، گلکسی ، samsung ، پوکو ، مک بوک
# برندها از حالت تمیز: مک‌بوک «اپل»، ساعت MOBO «موبو».

# سلامت توکن ایندکس (نباید تکه %-encoded یا واژه خراب باشد):
wp db query "SELECT post_id, meta_value FROM wp_postmeta WHERE meta_key='_jaam_search_index' AND meta_value LIKE '%\\%%' LIMIT 5"

# ذخیره پشت‌سرهم هر ۷ تب پنل در یک نشست (بدون refresh) باید موفق باشد.
```

## ۳) اسکرین‌شات بصری

به `VISUAL-AUDIT.md` مراجعه شود؛ اسکرین‌شات زنده در sandbox ممکن نبود و
موارد انجام‌نشده آنجا صریح ثبت شده‌اند.
