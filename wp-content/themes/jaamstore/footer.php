</div><!-- /#jaam-content -->
<?php
use JaamStore\Bootstrap;
use JaamStore\Catalog\Normalizer;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

$identity = Bootstrap::settings('identity');
$contact  = Bootstrap::settings('contact');
$header   = Bootstrap::settings('header');
$name     = trim((string) ($identity['name'] ?? '')) !== '' ? (string) $identity['name'] : 'جم استور';
$about    = (string) ($identity['about'] ?? '');
$address  = trim((string) ($contact['address'] ?? ''));
$mobile   = trim((string) ($contact['mobile'] ?? ''));
$phone    = trim((string) ($contact['phone'] ?? ''));
$email    = trim((string) ($contact['email'] ?? ''));
$social   = is_array($contact['social'] ?? null) ? $contact['social'] : [];
$showTop  = !array_key_exists('top', $identity) || !empty($identity['top']);
$rows     = is_array($header['desktop'] ?? null) ? $header['desktop'] : [];

$roleUrl = static function (string $role): string {
    $url = Permalinks::links(['url' => '/' . $role])['url'];

    return is_string($url) ? $url : '';
};
// Raw values: an unresolved role renders no link instead of a bogus home link.
$contactUrl = $roleUrl('contact') ?: home_url('/');
$help = [
    ['پیگیری سفارش', 'tracing'],
    ['سوالات متداول', 'faq'],
    ['قوانین و مقررات', 'terms'],
    ['مجوزهای فروشگاه', 'licenses'],
    ['ارتباط با ما', 'contact'],
];
?>
<footer class="footer">
    <div class="wrap">
        <div class="footer-head">
            <?php get_template_part('template-parts/navigation/brand'); ?>
            <div class="footer-head-actions">
                <?php if ($showTop) : ?>
                    <button class="back-top" type="button" data-back-top>
                        بازگشت به بالا
                        <?php echo Icons::get('arrow-up', 16); ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="footer-grid">
            <div>
                <h3>درباره <?php echo esc_html($name); ?></h3>
                <p><?php echo esc_html($about); ?></p>
                <?php if ($address !== '') : ?>
                    <a class="foot-address" href="<?php echo esc_url($contactUrl); ?>">
                        <?php echo Icons::get('map-pin', 18); ?>
                        <?php echo esc_html($address); ?>
                    </a>
                <?php endif; ?>
            </div>
            <div>
                <h3>دسترسی سریع</h3>
                <?php foreach ($rows as $row) : ?>
                    <?php
                    if (!is_array($row) || empty($row['enabled'])) {
                        continue;
                    }
                    $url   = (string) ($row['url'] ?? '');
                    $label = trim((string) ($row['title'] ?? ''));
                    if ($url === '' || $label === '') {
                        continue;
                    }
                    ?>
                    <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
                <?php $blogUrl = $roleUrl('blog'); ?>
                <?php if ($blogUrl !== '') : ?>
                    <a href="<?php echo esc_url($blogUrl); ?>">مجله جم</a>
                <?php endif; ?>
                <a href="<?php echo esc_url(jaam_page_url('my_account')); ?>">حساب کاربری</a>
            </div>
            <div>
                <h3>خدمات مشتریان</h3>
                <?php foreach ($help as [$label, $role]) : ?>
                    <?php $url = $roleUrl($role); ?>
                    <?php if ($url === '') : ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </div>
            <div>
                <h3>پشتیبانی و مشاوره</h3>
                <?php if ($mobile !== '') : ?>
                    <a href="tel:<?php echo esc_attr(Normalizer::tel($mobile)); ?>">
                        <?php echo Icons::get('headset', 18); ?>
                        <bdi dir="ltr"><?php echo esc_html(Normalizer::phone($mobile)); ?></bdi>
                    </a>
                <?php endif; ?>
                <?php if ($phone !== '') : ?>
                    <a href="tel:<?php echo esc_attr(Normalizer::tel($phone)); ?>">
                        <?php echo Icons::get('phone', 17); ?>
                        <bdi dir="ltr"><?php echo esc_html(Normalizer::phone($phone)); ?></bdi>
                    </a>
                <?php endif; ?>
                <?php if ($email !== '') : ?>
                    <a href="mailto:<?php echo esc_attr($email); ?>">
                        <?php echo Icons::get('mail', 18); ?>
                        <bdi dir="ltr"><?php echo esc_html($email); ?></bdi>
                    </a>
                <?php endif; ?>
                <?php foreach ($social as $item) : ?>
                    <?php
                    if (!is_array($item)) {
                        continue;
                    }
                    $label = trim((string) ($item['title'] ?? ''));
                    $url   = trim((string) ($item['url'] ?? ''));
                    if ($label === '' || $url === '') {
                        continue;
                    }
                    ?>
                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noreferrer">
                        <?php echo esc_html($label); ?>
                        <?php echo Icons::get('arrow-left', 16); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="footer-end"><?php echo esc_html((string) ($identity['copyright'] ?? '')); ?></div>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
