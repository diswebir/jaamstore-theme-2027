<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
?>
<section class="specs-panel" id="specs">
    <?php if (isset($args['about'])): ?>
    <div class="segmented-tabs"><button data-spec="technical" aria-pressed="true">مشخصات فنی</button><button data-spec="about" aria-pressed="false">درباره محصول</button></div>
    <?php endif; ?>
    <div data-panel="technical">
    <?php if (!$args['groups']) echo '<p>مشخصات فنی هنوز ثبت نشده است.</p>'; ?>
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
    </div>
    <?php if (isset($args['about'])): ?>
    <div class="about-product jaam-rich" data-panel="about">
        <?php the_content(); wp_link_pages(); foreach (['warranty'=>'گارانتی','in_box'=>'اقلام همراه'] as $key=>$label): if (empty($args['about'][$key])) continue; ?>
            <h3><?php echo esc_html($label); ?></h3><p><?php echo nl2br(esc_html($args['about'][$key])); ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
