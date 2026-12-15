<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
$art = StudioPresets::url(JaamStore\Meta::page('contact_art') ?: 'store/gear.webp');
?>
<div class="contact-location">
    <div><?php get_template_part('template-parts/service/channels'); ?></div>
    <?php if ($art) : ?><img src="<?php echo esc_url($art); ?>" alt=""><?php endif; ?>
</div>
<?php echo Fields::clean(['map'=>['label'=>'','type'=>'map']],['map'=>JaamStore\Meta::page('map_embed')])['map']; ?>
<?php foreach (JaamStore\Meta::rows(get_post_meta(get_the_ID(),'_jaam_channels',true),['title', 'details', 'url']) ?: [] as $channel) : ?>
    <h2><?php echo esc_html($channel['title']); ?></h2>
    <p><?php echo nl2br(esc_html($channel['details'])); ?></p>
    <?php if ($channel['url']) : ?><a href="<?php echo esc_url($channel['url']); ?>"><?php esc_html_e('ارتباط با شعبه','jaamstore'); ?></a><?php endif; ?>
<?php endforeach; ?>
