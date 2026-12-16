<?php use JaamStore\Catalog\Storefront;
$sort=Storefront::input('sort') ?: 'default'; ?>
<div class="sort-choices"><?php foreach(['default'=>'پیشنهادی','new'=>'جدیدترین','cheap'=>'ارزان‌ترین','expensive'=>'گران‌ترین'] as $key=>$label): ?>
<button name="sort" value="<?php echo $key; ?>" aria-pressed="<?php echo $key===$sort?'true':'false'; ?>"><?php echo $label; ?></button>
<?php endforeach; ?></div>
