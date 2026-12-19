<div class="benefits"><?php foreach (array_slice($args,0,4) as $item): ?>
<a <?php if (!empty($item['url'])) echo 'href="',esc_url($item['url']),'"'; ?>><?php echo JaamStore\UI\Icons::get($item['icon'] ?? '',32); ?><div><strong><?php echo esc_html($item['title']); ?></strong><small><?php echo esc_html($item['subtitle'] ?? ''); ?></small></div></a>
<?php endforeach; ?></div>
