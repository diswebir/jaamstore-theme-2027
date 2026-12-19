<?php
/*
Template Name: خدمات مشتریان: ارتباط با ما
*/
use JaamStore\Admin\Content;
use JaamStore\Bootstrap;
use JaamStore\UI\Icons;
// Physical location card + direct channel cards. The address block comes from
// the classic «ارتباط با ما» panel; the page adds the store photo, the map
// frame and any page-specific channels.
the_post();
$data = Content::service(get_queried_object_id());
$contact = (array) ($data['contact'] ?? Bootstrap::settings('contact'));
$storeImage = (string) ($data['store_image'] ?? '');
$frame = trim((string) ($data['iframe'] ?? ''));
$channels = array_values(array_filter((array) ($data['channels'] ?? []), static fn($row): bool => !empty($row['title']) && !empty($row['url'])));
get_template_part('template-parts/service/shell', null, [
    'role' => 'contact',
    'content' => static function () use ($contact, $storeImage, $frame, $channels): void {
        $social = array_values(array_filter((array) ($contact['social'] ?? []), static fn($row): bool => !empty($row['title']) && !empty($row['url'])));
        ?>
        <div class="contacts">
            <div class="contact-location">
                <div>
                    <h2><?php echo Icons::get('map-pin', 22); ?> فروشگاه جم استور</h2>
                    <?php if (!empty($contact['address'])): ?>
                        <p><?php echo esc_html($contact['address']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($contact['postal'])): ?>
                        <p>کد پستی: <?php echo esc_html($contact['postal']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($contact['map'])): ?>
                        <a class="button dark" href="<?php echo esc_url($contact['map']); ?>" target="_blank" rel="noopener">
                            جستجو روی نقشه <?php echo Icons::get('external-link', 16); ?>
                        </a>
                    <?php endif; ?>
                </div>
                <img src="<?php echo esc_url($storeImage ?: get_theme_file_uri('assets/images/store/gear.webp')); ?>"
                     alt="فروشگاه جم استور" loading="lazy" width="560" height="300">
            </div>
            <div class="contact-channels">
                <?php if (!empty($contact['phone'])): ?>
                    <a href="tel:<?php echo esc_attr(preg_replace('/\D/', '', (string) $contact['phone'])); ?>">
                        <?php echo Icons::get('phone', 24); ?>
                        <span>تلفن ثابت</span>
                        <b dir="ltr"><?php echo esc_html($contact['phone']); ?></b>
                    </a>
                <?php endif; ?>
                <?php if (!empty($contact['mobile'])): ?>
                    <a href="tel:<?php echo esc_attr(preg_replace('/\D/', '', (string) $contact['mobile'])); ?>">
                        <?php echo Icons::get('headset', 24); ?>
                        <span>مشاوره و پشتیبانی</span>
                        <b dir="ltr"><?php echo esc_html($contact['mobile']); ?></b>
                    </a>
                <?php endif; ?>
                <?php if (!empty($contact['email'])): ?>
                    <a href="mailto:<?php echo esc_attr($contact['email']); ?>">
                        <?php echo Icons::get('mail', 24); ?>
                        <span>ایمیل فروشگاه</span>
                        <b dir="ltr"><?php echo esc_html($contact['email']); ?></b>
                    </a>
                <?php endif; ?>
                <?php foreach ($channels as $channel): ?>
                    <a href="<?php echo esc_url($channel['url']); ?>" target="_blank" rel="noopener">
                        <?php echo Icons::get('send', 24); ?>
                        <span><?php echo esc_html($channel['title']); ?></span>
                        <b><?php echo esc_html($channel['text'] ?? ''); ?></b>
                    </a>
                <?php endforeach; ?>
                <?php foreach ($social as $network): ?>
                    <a href="<?php echo esc_url($network['url']); ?>" target="_blank" rel="noopener">
                        <?php echo Icons::get('external-link', 24); ?>
                        <span><?php echo esc_html($network['title']); ?></span>
                        <b><?php echo esc_html(parse_url((string) $network['url'], PHP_URL_HOST) ?: ''); ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ($frame !== ''): ?>
                <div class="contact-map"><?php echo $frame; ?></div>
            <?php endif; ?>
        </div>
        <?php
    },
]);
