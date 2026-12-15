<?php use JaamStore\UI\Icons; ?>
<div class="section-heading"><h2><?php echo Icons::get($args['icon'] ?? ''),
    esc_html($args['title']); ?></h2><div class="section-actions"><?php
if (is_callable($args['controls'] ?? null)) {
    $args['controls']();
}
if (!empty($args['url'])) {
    echo '<a class="all-link" href="',
        esc_url($args['url']),
        '">مشاهده همه',
        Icons::get('arrow-left'),
        '</a>';
}
?></div></div>
