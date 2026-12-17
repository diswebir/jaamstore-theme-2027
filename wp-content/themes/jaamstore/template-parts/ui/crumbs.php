<?php
use JaamStore\UI\{Breadcrumbs, Icons};
// Pages with their own hierarchy (orders, tracing) pass `items` directly;
// entries are either [label, url] pairs or plain labels for the last crumb.
$trail = $args['items']
    ?? Breadcrumbs::trail($args['term'] ?? get_queried_object(), $args['title'] ?? '');
?>
<nav class="crumbs" aria-label="مسیر صفحه">
    <?php foreach ($trail as $index => $entry): ?>
        <?php
        $label = is_array($entry) ? (string) ($entry[0] ?? '') : (string) $entry;
        $url = is_array($entry) ? (string) ($entry[1] ?? '') : '';
        $last = $index === array_key_last($trail);
        ?>
        <?php if ($index): ?><span><?php echo Icons::get('chevron-left', 14); ?></span><?php endif; ?>
        <?php if ($last): ?>
            <span aria-current="page"><?php echo esc_html($label); ?></span>
        <?php elseif ($url !== ''): ?>
            <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
        <?php else: ?>
            <span><?php echo esc_html($label); ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
