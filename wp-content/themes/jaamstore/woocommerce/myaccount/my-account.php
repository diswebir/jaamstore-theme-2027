<?php
declare(strict_types=1);
/**
 * My account shell (JS-P6-T20): Woo endpoints, theme presentation.
 * @version 3.5.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
?>
<div class="account-area">
    <?php do_action('woocommerce_account_navigation'); ?>
    <div class="woocommerce-MyAccount-content">
        <?php do_action('woocommerce_account_content'); ?>
    </div>
</div>
