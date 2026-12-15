<?php use JaamStore\Catalog\Normalizer; ?>
<?php if ($args['caption'] !== ''): ?>
    <p class="detail-caption"><?php echo esc_html($args['caption']); ?></p>
<?php endif; ?>
<?php if (!empty($args['summary'])): ?>
    <h2>ویژگی‌های اصلی</h2>
    <dl class="summary-features">
        <?php foreach ($args['summary'] as $label => $value): ?>
            <div>
                <dt><?php echo esc_html($label); ?></dt>
                <dd dir="auto"><?php echo esc_html(Normalizer::fa($value)); ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
<?php endif; ?>
