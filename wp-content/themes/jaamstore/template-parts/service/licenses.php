<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
?>
<section class="license-card"><?php echo JaamStore\UI\Icons::get(JaamStore\Meta::page("license_icon") ?: "file-badge",48); ?>
<h2><?php echo esc_html(JaamStore\Meta::page('license_title') ?: esc_html__( 'مجوزهای فروشگاه', 'jaamstore' )); ?></h2>
<p><?php echo esc_html(JaamStore\Meta::page('license_description')); ?></p>
<div class="jaam-licenses">
    <?php foreach (JaamStore\Meta::rows(get_post_meta(get_the_ID(),'_jaam_badges',true),['title', 'html', 'image']) ?: [] as $badge) : ?>
        <figure>
            <?php if ($url = StudioPresets::url($badge['image'])) : ?>
                <img src="<?php echo esc_url($url); ?>" alt="<?php echo esc_attr($badge['title']); ?>">
            <?php endif; ?>
            <?php echo Fields::clean(['html'=>['label'=>'','type'=>'badge']],$badge)['html']; ?>
            <figcaption><?php echo esc_html($badge['title']); ?></figcaption>
        </figure>
    <?php endforeach; ?>
</div>
</section>
