<?php use JaamStore\Catalog\Storefront;
$current=$args['params']['sort'] ?? 'default'; ?>
<form method="get" action="<?php echo esc_url($args['base']); ?>" class="sort-choices">
<?php Storefront::hidden($args['base'],array_diff_key($args['params'],['sort'=>1])); ?><span>مرتب‌سازی:</span>
<?php foreach (Storefront::SORT as $key=>$label): ?><button type="submit" name="sort" value="<?php echo esc_attr($key); ?>" aria-pressed="<?php echo $current===$key?'true':'false'; ?>"><?php echo esc_html($label); ?></button><?php endforeach; ?>
</form>
<label class="mobile-sort">مرتب‌سازی<select data-sort><?php foreach (Storefront::SORT as $key=>$label): ?><option value="<?php echo esc_url(Storefront::url($args['base'],['sort'=>$key]+$args['params'])); ?>" <?php selected($key,$current); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
