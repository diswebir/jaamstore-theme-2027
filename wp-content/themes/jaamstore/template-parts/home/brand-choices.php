<section class="brand-choices">
<?php get_template_part('template-parts/ui/section-title',null,['title'=>'خرید بر اساس برند','icon'=>'layers']); ?>
<div><?php foreach ($args as $brand): ?><a href="<?php echo esc_url($brand['url']); ?>"><?php if ($brand['image']): ?><img width="48" height="48" loading="lazy" src="<?php echo esc_url($brand['image']); ?>" alt=""><?php endif; ?><strong><?php echo esc_html($brand['label']); ?></strong><?php echo JaamStore\UI\Icons::get('chevron-left'); ?></a><?php endforeach; ?></div>
</section>
