<?php $contact = jaam_settings('contact'); ?>
<?php foreach (['mobile'=>'tel:','phone'=>'tel:','email'=>'mailto:'] as $key=>$prefix) : ?>
    <?php if ($contact[$key]) : ?>
        <a class="contact-line" href="<?php echo esc_url($prefix.$contact[$key]); ?>"><bdi><?php echo esc_html($contact[$key]); ?></bdi></a>
    <?php endif; ?>
<?php endforeach; ?>
<?php foreach (['address','postal'] as $key) : ?>
    <?php if ($contact[$key]) : ?><p><?php echo esc_html($contact[$key]); ?></p><?php endif; ?>
<?php endforeach; ?>
<?php foreach (['map'=>'مسیریابی','instagram'=>'اینستاگرام','telegram'=>'تلگرام','whatsapp'=>'واتساپ','eitaa'=>'ایتا','rubika'=>'روبیکا'] as $key=>$label) : ?>
    <?php if ($contact[$key]) : ?><a href="<?php echo esc_url($contact[$key]); ?>"><?php echo esc_html($label); ?></a><?php endif; ?>
<?php endforeach; ?>
