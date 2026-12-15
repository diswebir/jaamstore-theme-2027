<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
?>
<h2><?php echo esc_html(get_post_meta(get_the_ID(),'_jaam_license_title',true) ?: 'مجوزهای شرکت همراه جم اسپادانا'); ?></h2>
<p><?php echo esc_html(get_post_meta(get_the_ID(),'_jaam_license_description',true)); ?></p>
<div class="jaam-licenses">
    <?php foreach (get_post_meta(get_the_ID(),'_jaam_badges',true) ?: [] as $badge) : ?>
        <figure>
            <?php if ($url = StudioPresets::url($badge['image'])) : ?>
                <img src="<?php echo esc_url($url); ?>" alt="<?php echo esc_attr($badge['title']); ?>">
            <?php endif; ?>
            <?php echo Fields::clean(['html'=>['','badge']],$badge)['html']; ?>
            <figcaption><?php echo esc_html($badge['title']); ?></figcaption>
        </figure>
    <?php endforeach; ?>
</div>
