<?php
use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Catalog\Normalizer;
use JaamStore\Magazine\{ContentParser,Journal};
use JaamStore\Meta;
use JaamStore\Navigation\MegaMenuResolver as Nav;
if(!is_singular('post')){get_template_part('index');return;}
get_header(); ?>
<main class="wrap inner-page" id="main">
<?php while(have_posts()): the_post();
get_template_part('template-parts/ui/crumbs');
if(post_password_required()){echo get_the_password_form();continue;}
ob_start();the_content();$html=ob_get_clean();
$parsed=Meta::page('enable_toc')==='0'?['html'=>$html,'toc'=>[]]:ContentParser::parse($html);
$topics=get_the_category(); ?>
<div class="read-layout">
    <aside class="read-sidebar">
        <div class="type-size">اندازه متن<div>
            <button data-delta="-1" aria-label="کوچک‌تر">−</button><b aria-live="polite">۱۷</b>
            <button data-delta="1" aria-label="بزرگ‌تر">+</button>
        </div></div>
        <?php if($parsed['toc']): ob_start(); ?>
        <nav aria-label="فهرست مطالب">
        <?php foreach($parsed['toc'] as $entry): ?>
            <a class="toc-<?php echo esc_attr(strtolower($entry['level'])); ?>" href="#<?php echo esc_attr($entry['id']); ?>"><?php echo esc_html($entry['title']); ?></a>
        <?php endforeach; ?>
        </nav>
        <?php $toc=ob_get_clean(); ?>
        <div class="toc"><h3>فهرست مطالب</h3><?php echo $toc; ?></div>
        <details class="toc-mobile"><summary>فهرست مطالب</summary><?php echo $toc; ?></details>
        <?php endif; ?>
    </aside>
    <article class="article-detail">
        <div class="article-meta">
        <?php if($topics): ?><a class="article-tag" href="<?php echo esc_url(get_category_link($topics[0])); ?>"><?php echo esc_html($topics[0]->name); ?></a><?php endif; ?>
        <time datetime="<?php echo esc_attr(get_post_time('c')); ?>"><?php echo esc_html(Journal::date(get_post_time('Y-m-d'))); ?></time>
        <span><?php echo Normalizer::fa((string)ArticleMetaBox::minutes(get_the_ID())); ?> دقیقه مطالعه</span>
        </div>
        <h1><?php the_title(); ?></h1>
        <?php the_post_thumbnail('jaam-article-cover',['class'=>'article-cover']); ?>
        <div class="article-body jaam-entry"><?php echo $parsed['html']; wp_link_pages(); ?></div>
        <div class="article-end"><a href="<?php echo esc_url(Nav::route('blog')); ?>">همه مقاله‌ها</a><a href="#jaam-top">بازگشت به بالا</a></div>
        <?php if(comments_open()||get_comments_number())comments_template(); ?>
    </article>
</div>
<?php $related=$topics?get_posts(['category__in'=>wp_list_pluck($topics,'term_id'),'exclude'=>[get_the_ID()],'numberposts'=>3,'has_password'=>false]):[];
if($related): ?>
<section class="related-posts"><h2>مطالب مرتبط</h2><div class="article-grid">
<?php foreach($related as $item)get_template_part('template-parts/magazine/card',null,['item'=>$item]); ?>
</div></section>
<?php endif; endwhile; ?></main>
<?php get_footer(); ?>
