<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Admin\Fields;
use JaamStore\Meta;
use JaamStore\UI\Icons;
$art=StudioPresets::url(Meta::page('contact_art')) ?: StudioPresets::url('store/gear.webp');
$contact=jaam_settings('contact'); ?>
<div class="contact-location">
    <div><h2><?php echo Icons::get('map-pin'),esc_html(Meta::page('location_title') ?: 'نشانی فروشگاه'); ?></h2>
        <p><?php echo nl2br(esc_html($contact['address'])); ?></p>
        <?php if($contact['postal']): ?><p>کد پستی: <?php echo esc_html($contact['postal']); ?></p><?php endif; ?>
        <?php if($contact['map']): ?><a class="button yellow" href="<?php echo esc_url($contact['map']); ?>">مسیریابی روی نقشه</a><?php endif; ?>
    </div>
    <?php if($art): ?><img src="<?php echo esc_url($art); ?>" alt=""><?php endif; ?>
</div>
<?php echo Fields::clean(['map'=>['type'=>'map']],['map'=>Meta::page('map_embed')])['map']; ?>
<div class="contact-channels">
<?php foreach(['phone'=>'تلفن','mobile'=>'پشتیبانی','email'=>'ایمیل','instagram'=>'اینستاگرام','telegram'=>'تلگرام','whatsapp'=>'واتساپ','eitaa'=>'ایتا','rubika'=>'روبیکا'] as $key=>$label):
    if(!$contact[$key])continue;
    $prefix=match($key){'phone','mobile'=>'tel:','email'=>'mailto:',default=>''}; ?>
    <a href="<?php echo esc_url($prefix.$contact[$key]); ?>">
        <?php echo Icons::get($prefix==='mailto:'?'mail':($prefix?'phone':'external-link')); ?>
        <span><?php echo esc_html($label); ?></span>
        <?php if($prefix): ?><bdi dir="ltr"><?php echo esc_html($contact[$key]); ?></bdi><?php endif; ?>
    </a>
<?php endforeach; ?></div>
<?php foreach(Meta::rows(get_post_meta(get_the_ID(),'_jaam_channels',true),['title','details','url']) as $channel): ?>
    <h2><?php echo esc_html($channel['title']); ?></h2>
    <p><?php echo nl2br(esc_html($channel['details'])); ?></p>
    <?php if($channel['url']): ?><a href="<?php echo esc_url($channel['url']); ?>">ارتباط با شعبه</a><?php endif; ?>
<?php endforeach; ?>
