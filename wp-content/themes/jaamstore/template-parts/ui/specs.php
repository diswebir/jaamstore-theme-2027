<?php foreach (['warranty'=>'گارانتی','in_box'=>'اقلام همراه'] as $key=>$label) : ?>
    <?php if ($args[$key]) : ?><p><strong><?php echo esc_html($label); ?>:</strong> <?php echo esc_html($args[$key]); ?></p><?php endif; ?>
<?php endforeach; ?>
<div class="faq-list">
    <?php foreach ($args['groups'] as $group=>$specs) : ?>
        <details>
            <summary><?php echo esc_html($group); ?></summary>
            <?php foreach ($specs as $name=>$value) : ?>
                <p><strong><?php echo esc_html($name); ?>:</strong> <?php echo esc_html($value); ?></p>
            <?php endforeach; ?>
        </details>
    <?php endforeach; ?>
</div>
