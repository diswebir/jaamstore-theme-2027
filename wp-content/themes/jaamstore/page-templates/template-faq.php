<?php
/*
Template Name: خدمات مشتریان: سوالات متداول
*/
use JaamStore\Admin\Content;
use JaamStore\UI\Icons;
// Live-filtered accordion of the classic FAQ repeater; falls back to the
// classic editor content when the repeater is empty.
the_post();
$data = Content::service(get_queried_object_id());
$sections = (array) ($data['faq'] ?? []);
get_template_part('template-parts/service/shell', null, [
    'role' => 'faq',
    'content' => static function () use ($sections): void {
        if (!$sections) {
            echo '<div class="jaam-rich">';
            the_content();
            wp_link_pages();
            echo '</div>';
            return;
        }
        ?>
        <label class="input-search">
            <?php echo Icons::get('search', 20); ?>
            <input type="search" data-faq-search aria-label="جستجو در سوالات" placeholder="جستجو در سوالات">
        </label>
        <?php foreach ($sections as $section): ?>
            <div class="faq-group">
                <?php if (!empty($section['title'])): ?>
                    <h2><?php echo esc_html($section['title']); ?></h2>
                <?php endif; ?>
                <div class="faq-list">
                    <?php foreach ((array) ($section['questions'] ?? []) as $question): ?>
                        <?php if (empty($question['title'])) continue; ?>
                        <details>
                            <summary>
                                <?php echo esc_html($question['title']); ?>
                                <?php echo Icons::get('chevron-down', 20); ?>
                            </summary>
                            <div class="faq-answer"><?php echo wp_kses_post($question['answer'] ?? ''); ?></div>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <p class="lookup-state" data-faq-empty hidden>
            <?php echo Icons::get('search-x', 20); ?> سوالی با این عبارت پیدا نشد.
        </p>
        <?php
    },
]);
