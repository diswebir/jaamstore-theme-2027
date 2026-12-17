<?php
declare(strict_types=1);

/**
 * Classic widget area render (fix round 4, merchant M1).
 *
 * The jaamstore-widgets area (ThemeSetup::SIDEBAR_ID) is rendered
 * below the main content on the front shells so a widget the
 * operator assigns in «نمایش ← ابزارک‌ها» is visible on the site;
 * before this it rendered nowhere and the admin screen promised a
 * placement that did not exist. Nothing prints while the area is
 * empty. Phase 7 template-part sidebars may relocate this.
 *
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('is_active_sidebar')
    && is_active_sidebar('jaamstore-widgets')) : ?>
<aside class="widget-area" aria-label="<?php esc_attr_e('ناحیه ابزارک جم استور', 'jaamstore'); ?>">
<?php dynamic_sidebar('jaamstore-widgets'); ?>
</aside>
<?php endif; ?>
