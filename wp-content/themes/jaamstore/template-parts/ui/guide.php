<?php
use JaamStore\UI\Icons;
defined('ABSPATH') || exit;
if (!current_user_can('manage_options')) return;
get_header();
$part = static fn(string $name, array $values) => get_template_part('template-parts/ui/' . $name, null, $values);
?>
<main class="wrap inner-page jaam-guide">
    <?php
    $part('crumbs', ['term' => false, 'title' => 'سیستم طراحی']);
    $part('page-head', [
        'title' => 'راهنمای اجزای جم استور',
        'description' => 'این صفحه فقط برای مدیر قابل مشاهده است و داده‌ای در فروشگاه ذخیره نمی‌کند.',
        'actions' => static function () { ?>
            <a class="button dark" href="<?php echo esc_url(admin_url('admin.php?page=jaamstore#tools')); ?>">بازگشت به ابزارها</a>
        <?php },
    ]);
    ?>
    <section>
        <?php $part('section-title', ['title' => 'رنگ‌های قالب', 'icon' => 'layers', 'label' => 'نمادها', 'url' => '#symbols']); ?>
        <ul class="guide-palette">
            <?php foreach (['yellow','yellow-hover','cream','lemon','ink','text','secondary','gray','line','light','green','alert'] as $token): ?>
                <li><i style="background:var(--<?php echo esc_attr($token); ?>)"></i><code dir="ltr">--<?php echo esc_html($token); ?></code></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section>
        <?php $part('section-title', ['title' => 'وزیرمتن و نمایش قیمت', 'icon' => 'type']); ?>
        <?php foreach ([400,500,550,600,650,700,750,800,850,900,950] as $weight): ?>
            <p style="font-weight:<?php echo $weight; ?>"><bdi><?php echo $weight; ?></bdi> · گوشی هوشمند، ظرفیت ۲۵۶ گیگابایت</p>
        <?php endforeach; ?>
        <strong><?php $part('money', ['price' => 12345678, 'unit' => 'toman']); ?></strong>
    </section>
    <section>
        <?php $part('section-title', ['title' => 'تعامل و وضعیت خالی', 'icon' => 'sparkles']); ?>
        <?php $part('empty-state', [
            'title' => 'هنوز کالایی انتخاب نکرده‌اید',
            'description' => 'پنجره را با صفحه‌کلید یا لمس باز کنید.',
            'actions' => static function () { ?>
                <button type="button" class="button yellow" data-dialog="guide-dialog" aria-haspopup="dialog">نمایش پنجره</button>
            <?php },
        ]); ?>
        <?php $part('dialog', [
            'id' => 'guide-dialog', 'title' => 'نمونهٔ پنجره',
            'render' => static function () { ?>
                <div class="guide-dialog-body">
                    <p>برای بستن از کلید Escape یا دکمهٔ بستن استفاده کنید.</p>
                    <button type="button" class="button yellow" data-initial-focus data-close data-toast="پیام نمونه نمایش داده شد">بستن و نمایش اعلان</button>
                </div>
            <?php },
        ]); ?>
    </section>
    <section class="jaam-rich">
        <h2>محتوای ویرایشگر کلاسیک</h2>
        <h3>مشخصات فنی</h3>
        <blockquote>مقادیر این جدول صرفاً برای نمایش چیدمان هستند.</blockquote>
        <table><thead><tr><th>ویژگی</th><th>مقدار</th></tr></thead><tbody><tr><td>حافظه</td><td>۲۵۶ گیگابایت</td></tr></tbody></table>
    </section>
    <section id="symbols">
        <?php $part('section-title', ['title' => 'نمادهای رابط', 'icon' => 'layout-grid']); ?>
        <ul class="guide-symbols">
            <?php foreach (Icons::all_choices() as $name => $item): ?>
                <li><?php echo $item['svg']; ?><span><?php echo esc_html($item['label']); ?></span><code dir="ltr"><?php echo esc_html($name); ?></code></li>
            <?php endforeach; ?>
        </ul>
    </section>
</main>
<?php get_footer(); ?>
