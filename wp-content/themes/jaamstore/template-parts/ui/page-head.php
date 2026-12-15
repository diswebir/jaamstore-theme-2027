<div class="page-head"><div><h1><?php echo esc_html($args['title']); ?></h1><?php if (
    !empty($args['description'])
) {
    echo '<p>', esc_html($args['description']), '</p>';
} ?></div><?php if (is_callable($args['actions'] ?? null)) {
    $args['actions']();
} ?></div>
