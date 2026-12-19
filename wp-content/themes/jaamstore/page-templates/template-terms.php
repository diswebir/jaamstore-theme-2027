<?php
/*
Template Name: خدمات مشتریان: قوانین و مقررات
*/
use JaamStore\Admin\Content;
use JaamStore\UI\Icons;
// Yellow notice + accordion clauses; Content::service() already converts the
// classic editor H2/H3 structure when the repeater is empty.
the_post();
$data = Content::service(get_queried_object_id());
$notice = trim((string) ($data['notice'] ?? ''));
$notice = $notice !== '' ? $notice : 'ثبت درخواست در این نسخه به معنای رزرو کالا یا پرداخت وجه نیست. پیش از خرید شرایط زیر را با دقت بخوانید.';
$clauses = (array) ($data['clauses'] ?? []);
get_template_part('template-parts/service/shell', null, [
    'role' => 'terms',
    'content' => static function () use ($notice, $clauses): void {
        if (!$clauses) {
            echo '<div class="jaam-rich">';
            the_content();
            wp_link_pages();
            echo '</div>';
            return;
        }
        ?>
        <div class="terms-text">
            <div class="notice">
                <?php echo Icons::get('shield-check', 22); ?>
                <p><?php echo esc_html($notice); ?></p>
            </div>
            <div class="faq-list">
                <?php $opened = false; ?>
                <?php foreach ($clauses as $clause): ?>
                    <?php if (empty($clause['title'])) continue; ?>
                    <details<?php echo $opened ? '' : ' open'; $opened = true; ?>>
                        <summary>
                            <?php echo esc_html($clause['title']); ?>
                            <?php echo Icons::get('chevron-down', 19); ?>
                        </summary>
                        <div class="terms-body"><?php echo wp_kses_post($clause['body'] ?? ''); ?></div>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    },
]);
