<?php if ($args['items']): ?>
<section class="mag-tease">
<?php get_template_part('template-parts/ui/section-title',null,['title'=>$args['title'],'icon'=>'book-open','url'=>jaam_page_url('blog')]); ?>
<div class="article-grid"><?php foreach ($args['items'] as $article): ?>
<a class="article-card" href="<?php echo esc_url(get_permalink($article)); ?>"><?php echo get_the_post_thumbnail($article,'jaam-article-card',['loading'=>'lazy']); ?><h3><?php echo esc_html(get_the_title($article)); ?></h3><small><?php echo esc_html(get_the_date('', $article)); ?></small></a>
<?php endforeach; ?></div></section>
<?php endif; if ($args['benefits']) get_template_part('template-parts/home/benefits',null,$args['benefits']); ?>
