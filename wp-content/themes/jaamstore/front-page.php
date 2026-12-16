<?php
use JaamStore\{Bootstrap,Admin\Content};
get_header();
$sections = Content::homepage(Bootstrap::settings('home'));
$identity = Bootstrap::settings('identity');
?>
<main class="wrap home-wrap">
<?php
$keys = array_keys($sections);
foreach ($keys as $i=>$key) {
    $items = $sections[$key];
    if ($key === 'slides' || $key === 'banners') {
        // Combine adjacent panels only; independently reordered sections retain their position.
        if ($key === 'banners' && ($keys[$i-1] ?? '') === 'slides') continue;
        $hero = [$key=>$items];
        if ($key === 'slides' && ($keys[$i+1] ?? '') === 'banners') $hero['banners'] = $sections['banners'];
        get_template_part('template-parts/home/store-hero',null,$hero);
    } elseif (in_array($key,['first','second'],true)) {
        get_template_part('template-parts/catalog/product-rail',null,$items);
        if ($key === 'first' && !empty($identity['show_note']) && !empty($identity['note'])) {
            echo '<p class="catalog-note">',esc_html($identity['note']),'</p>';
        }
    } elseif ($items || $key === 'orbs') {
        $parts = ['orbs'=>'category-row','decisions'=>'decision-links','brands'=>'brand-choices','journal'=>'magazine-tease'];
        get_template_part('template-parts/home/'.$parts[$key],null,$items);
    }
}
?>
</main>
<?php get_footer(); ?>
