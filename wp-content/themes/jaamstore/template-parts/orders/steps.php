<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
$step = (int) ($args['step'] ?? 0);
?>
<ol class="order-steps">
    <?php foreach (['سبد خرید', 'مشخصات تحویل', 'ثبت درخواست'] as $index => $text): ?>
        <li class="<?php echo $index <= $step ? 'complete' : ''; ?>"<?php echo $index === $step ? ' aria-current="step"' : ''; ?>>
            <span><?php echo $index < $step ? Icons::get('check', 17) : Normalizer::fa((string) ($index + 1)); ?></span>
            <?php echo esc_html($text); ?>
        </li>
    <?php endforeach; ?>
</ol>
