<?php if (!empty($args['colors'])): ?>
<span class="swatches"><?php foreach ($args['colors'] as $name => $hex) {
    if (sanitize_hex_color($hex)) {
        echo '<span title="', esc_attr($name), '" style="background:', esc_attr($hex), '"></span>';
    }
} ?></span>
<?php endif; ?>
