<?php if (!empty($args['colors'])): ?>
<span class="swatches"><?php foreach (array_slice($args['colors'],0,4,true) as $name => $hex) {
    if (sanitize_hex_color($hex)) {
        echo '<span title="', esc_attr($name), '" style="background:', esc_attr($hex), '"></span>';
    }
} if (count($args['colors'])>4) echo '<small dir="ltr">+',esc_html(\JaamStore\Catalog\Normalizer::fa(count($args['colors'])-4)),'</small>'; ?></span>
<?php endif; ?>
