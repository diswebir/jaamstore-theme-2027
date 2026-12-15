<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
?>
<section class="specs-panel" id="specs">
    <h2>مشخصات <?php echo esc_html($args['name']); ?></h2>
    <?php foreach ($args['groups'] as $name => $rows): ?>
        <details open class="specs-group">
            <summary>
                <?php echo Icons::get('layers', 18), esc_html($name), Icons::get('chevron-down', 18); ?>
            </summary>
            <dl>
                <?php foreach ($rows as $key => $value): ?>
                    <div class="spec-row">
                        <dt><?php echo esc_html($key); ?></dt>
                        <dd><bdi><?php echo esc_html(Normalizer::fa($value)); ?></bdi></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </details>
    <?php endforeach; ?>
</section>
