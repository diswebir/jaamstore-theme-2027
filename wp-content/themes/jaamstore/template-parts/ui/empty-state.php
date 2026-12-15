<div class="empty-state"><span class="empty-symbol"><?php echo JaamStore\UI\Icons::get(
    $args['icon'] ?? 'search-x',
    32,
); ?></span><h2><?php echo esc_html($args['title'] ?? 'نتیجه‌ای یافت نشد'); ?></h2><p><?php echo esc_html(
    $args['description'] ?? '',
); ?></p><a class="button yellow" href="<?php echo esc_url(
    $args['url'] ?? home_url('/'),
); ?>"><?php echo esc_html($args['label'] ?? 'بازگشت به خانه'); ?></a></div>
