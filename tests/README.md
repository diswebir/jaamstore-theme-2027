# تست‌های واحد قالب جم استور

این پوشه شامل تست‌های PHPUnit برای فازهای ۱ تا ۳ قالب است و **بدون نیاز به نصب
وردپرس** اجرا می‌شود؛ توابع و کلاس‌های موردنیاز در `bootstrap.php` به صورت
حافظه‌ای شبیه‌سازی شده‌اند.

## پیش‌نیاز

- PHP 8.1 یا بالاتر (قابلیت اجرای CLI)
- Composer (برای نصب PHPUnit)

## نحوه اجرا

```bash
# ۱) نصب PHPUnit فقط برای تست (در ریشه پروژه یا داخل tests/)
composer require --dev phpunit/phpunit

# ۲) اجرای کل مجموعه
./vendor/bin/phpunit -c tests/phpunit.xml.dist
```

اگر PHPUnit را سراسری نصب دارید:

```bash
phpunit -c tests/phpunit.xml.dist
```

## ساختار

| فایل | پوشش |
|------|------|
| `bootstrap.php` | ثابت‌های قالب، Autoloader `JaamStore\`، Stub های وردپرس/ووکامرس |
| `phpunit.xml.dist` | پیکربندی تست‌سوئیت |
| `Unit/NormalizerTest.php` | نرمال‌ساز فارسی/لاتین، جستجو، نام کوتاه، رنگ‌ها |
| `Unit/IconsTest.php` | موتور آیکون‌های Lucide، لوگو، انتخابگر استودیو |
| `Unit/OptionsSchemaTest.php` | ۷ تب تنظیمات، Sanitization، بازنشانی تب |
| `Unit/AttributeMapperTest.php` | نگاشت هوشمند ویژگی‌ها و گروه‌بندی مشخصات |
| `Unit/ProductAdapterTest.php` | DTO محصول، منطق canOrder، ایندکس خودکار |
| `Unit/CollectionQueryTest.php` | فیلترهای ترکیبی، ۴ مرتب‌سازی، فاست پویا |

## ثبت نتایج

پس از اجرا، نتیجه را در `tests/RESULTS.md` ثبت کنید (قالب از قبل آماده است):

1. خط فرمان اجرا و خروجی خلاصه را کپی کنید.
2. وضعیت هر فایل تست را در جدول مشخص کنید (✅/❌).
3. در صورت خطا، پیام خطای PHPUnit را در بخش «خطاها» بگذارید.
