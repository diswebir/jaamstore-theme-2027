<?php
// Run with PHP CLI. No WordPress installation or database is needed.
if (PHP_SAPI !== 'cli') {
    exit();
}
use JaamStore\Catalog\Normalizer as N;
use JaamStore\UI\Icons;
$inc = dirname(__DIR__) . '/wp-content/themes/jaamstore/inc/';
require_once $inc . 'Catalog/Normalizer.php';
require_once $inc . 'UI/Icons.php';
$errors = 0;
function same($actual, $expected, $case)
{
    global $errors;
    if ($actual !== $expected) {
        $errors++;
        fwrite(
            STDERR,
            "$case: " . var_export($actual, true) . ' != ' . var_export($expected, true) . PHP_EOL,
        );
    }
}
foreach (
    [
        'آیفون۱۷پرو' => 'iphone 17 pro',
        'ای فون ١٧ پرو' => 'iphone 17 pro',
        'IPHONE17-Pro' => 'iphone 17 pro',
        'مك‌بوك اير' => 'macbook air',
        'مک بوک ایر' => 'macbook air',
        'اپل، ایر پاد' => 'apple airpod',
        'شيائومي ردمی نوت' => 'xiaomi redmi note',
        'شیایومی' => 'xiaomi',
        'شیاومی' => 'xiaomi',
        'گلکسی ای ۵۶' => 'galaxy a 56',
        'سامسونگ اس۲۶ اولترا' => 'samsung s 26 ultra',
        'پوکو ایکس ۶' => 'poco x 6',
        'A56' => 'a 56',
        's26' => 's 26',
        'X6' => 'x 6',
        'هواووی' => 'huawei',
        'هانر' => 'honor',
        'آنر' => 'honor',
        'موتورولا' => 'motorola',
        'هندزفری' => 'headphone',
        'هدفون' => 'headphone',
        'پاور بانک' => 'powerbank',
        'پلاس مکس مینی لایت واچ بادز' => 'plus max mini lite watch buds',
        ' -- ' => '',
    ]
    as $input => $expected
) {
    same(N::normalize($input), $expected, $input);
}
same(N::fa('012٣٤۵۶۷٨9'), '۰۱۲۳۴۵۶۷۸۹', 'digits');
foreach (
    ['1TB' => '1024', '۱ ترابایت' => '1024', '۲۵۶ گیگ' => '256', '۶ GB' => '6', 'بدون ظرفیت' => '']
    as $input => $expected
) {
    same(N::capacity($input), $expected, $input);
}
same(
    N::short_name('گوشی موبایل اپل مدل iPhone 17 دو سیم کارت ظرفیت ۲۵۶ گیگابایت'),
    'اپل iPhone ۱۷',
    'short name',
);
$summary = N::details_summary([
    'یک' => '۱',
    'دو' => '۲',
    'سه' => '۳',
    'چهار' => '۴',
    'پنج' => '۵',
    'شش' => '۶',
    'رم' => '۸',
    'حافظه داخلی' => '۲۵۶',
]);
same(count($summary), 6, 'summary length');
same(array_key_first($summary), 'حافظه داخلی', 'summary priority');
same(Icons::get('unknown'), '', 'no unknown icons');
same(Icons::get('ArrowLeft'), Icons::get('arrow-left'), 'icon aliases');
same(str_contains(Icons::get('AppleMark'), 'viewBox="0 0 36 42"'), true, 'AppleMark');
exit($errors ? 1 : 0);
