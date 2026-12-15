<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
$art = StudioPresets::url(get_post_meta(get_the_ID(),'_jaam_contact_art',true) ?: 'store/gear.webp');
?>
<div class="contact-location">
    <div><?php get_template_part('template-parts/service/channels'); ?></div>
    <?php if ($art) : ?><img src="<?php echo esc_url($art); ?>" alt=""><?php endif; ?>
</div>
<?php echo Fields::clean(['map'=>['','map']],['map'=>get_post_meta(get_the_ID(),'_jaam_map_embed',true)])['map']; ?>
<?php foreach (get_post_meta(get_the_ID(),'_jaam_channels',true) ?: [] as $channel) : ?>
    <h2><?php echo esc_html($channel['title']); ?></h2>
    <p><?php echo nl2br(esc_html($channel['details'])); ?></p>
    <?php if ($channel['url']) : ?><a href="<?php echo esc_url($channel['url']); ?>">ارتباط با شعبه</a><?php endif; ?>
<?php endforeach; ?>
