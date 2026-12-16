<?php
use JaamStore\UI\Money;
$d = $args['data'];
if (!$d['canOrder']) {
    echo '<span class="inquiry">',esc_html($d['status']),'</span>';
    return;
}
$regular = $d['regular'] ?? 0;
?>
<span class="money"><?php if ($regular>$d['price']): ?><del><?php echo Money::html($regular); ?></del><?php endif; ?><b><?php echo Money::html($d['price']); ?></b></span>
