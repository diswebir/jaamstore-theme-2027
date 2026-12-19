<?php
/*
Template Name: خدمات مشتریان: مجوزهای فروشگاه
*/
use JaamStore\Admin\Content;
use JaamStore\UI\Icons;
// Central license card: editable title/description plus the stored eNamad,
// Samandehi and any other badge codes or images from the classic metabox.
the_post();
$data = Content::service(get_queried_object_id());
$title = trim((string) ($data['license_title'] ?? ''));
$title = $title !== '' ? $title : 'مجوزهای فروشگاه جم استور';
$description = trim((string) ($data['description'] ?? ''));
$description = $description !== ''
    ? $description
    : 'برای بررسی اعتبار مجوزها و دیدن اطلاعات به‌روز، نشان‌های ثبت‌شده را در همین صفحه ببینید یا با پشتیبانی تماس بگیرید.';
$licenses = (array) ($data['licenses'] ?? []);
get_template_part('template-parts/service/shell', null, [
    'role' => 'licenses',
    'content' => static function () use ($title, $description, $licenses): void {
        ?>
        <div class="licenses-card">
            <span class="empty-symbol"><?php echo Icons::get('file-badge', 33); ?></span>
            <h2><?php echo esc_html($title); ?></h2>
            <p><?php echo esc_html($description); ?></p>
            <?php if ($licenses): ?>
                <div class="license-items">
                    <?php foreach ($licenses as $license): ?>
                        <div class="license-item">
                            <?php if (!empty($license['title'])): ?>
                                <b><?php echo esc_html($license['title']); ?></b>
                            <?php endif; ?>
                            <?php if (!empty($license['html'])): ?>
                                <span class="license-badge"><?php echo $license['html']; ?></span>
                            <?php endif; ?>
                            <?php if (!empty($license['image'])): ?>
                                <img src="<?php echo esc_url($license['image']); ?>" alt="<?php echo esc_attr($license['title'] ?? 'مجوز'); ?>" loading="lazy" width="150" height="80">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    },
]);
