<?php
use JaamStore\Catalog\Storefront;
use JaamStore\UI\Icons;
$params=$args['params'];
?>
<form class="filter-form" action="<?php echo esc_url($args['base']); ?>" method="get">
<?php Storefront::hidden($args['base'],array_intersect_key($params,array_flip(['q','sort','view','category']))); ?>
<div class="filter-top"><strong>فیلترها</strong><a href="<?php echo esc_url($args['base']); ?>">حذف همه</a></div>
<label class="toggle-line">فقط محصولات موجود<input type="checkbox" name="available" value="1" <?php checked($params['available'] ?? '', '1'); ?>></label>
<details class="filter-group" open><summary>قیمت (تومان) <?php echo Icons::get('chevron-down',16); ?></summary>
<div class="amount-inputs"><?php foreach (['min'=>'از','max'=>'تا'] as $name=>$label): ?><label><?php echo esc_html($label); ?><input inputmode="numeric" dir="ltr" maxlength="19" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($params[$name] ?? ''); ?>"></label><?php endforeach; ?></div></details>
<?php foreach ($args['choices'] as $key=>$options): if (!$options) continue; ?>
<details class="filter-group" open><summary><?php echo esc_html($args['labels'][$key]),Icons::get('chevron-down',16); ?></summary>
<div class="filter-options"><?php foreach ($options as $value=>$label): ?>
<label><input type="radio" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($params[$key] ?? '',$value); ?>><?php echo esc_html($label); ?></label>
<?php endforeach; ?></div></details>
<?php endforeach; ?>
<div class="mobile-filter-foot"><button class="button yellow" type="submit">اعمال فیلترها</button></div>
</form>
