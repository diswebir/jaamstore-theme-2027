<?php
/**
 * Mobile bottom nav (JS-P4-T25; plan 04/03 §3.2): five canonical
 * destinations under 960px, live Persian badges only when > 0,
 * aria-current on the exact canonical tab. The categories tab opens
 * the drawer dialog (data-modal-open, ui/modal.js); navigation.js
 * keeps its aria-expanded in sync and hides the bar while the virtual
 * keyboard is open. data-jaam-bar="nav" feeds the bars coordinator
 * (body padding / tray stacking, JS-P1-T42).
 *
 * @param array{context?: array<string,mixed>} $args
 */

declare(strict_types=1);

use JaamStore\Navigation\ShellNav;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_ctx = is_array($args['context'] ?? null) ? $args['context'] : ShellNav::context();
$jaam_tabs = (array) ($jaam_ctx['tabs'] ?? []);
if ([] === $jaam_tabs) {
    return;
}
?>
<nav class="mobile-bottom" data-jaam-bar="nav"
    aria-label="<?php esc_attr_e('ناوبری اصلی موبایل', 'jaamstore'); ?>">
    <?php foreach ($jaam_tabs as $jaam_tab) :
        $jaam_badge = max(0, (int) ($jaam_tab['badge'] ?? 0));
        $jaam_label = (string) ($jaam_tab['label'] ?? '');
        $jaam_aria = $jaam_badge > 0
            ? sprintf(
                /* translators: 1: tab label, 2: item count in Persian digits. */
                __('%1$s، %2$s مورد', 'jaamstore'),
                $jaam_label,
                ShellNav::faDigits((string) $jaam_badge)
            )
            : $jaam_label;
        ?>
        <?php if ('categories' === (string) ($jaam_tab['key'] ?? '')) : ?>
            <button type="button" data-modal-open="jaam-mobile-drawer"
                data-drawer-opener aria-expanded="false"
                aria-controls="jaam-mobile-drawer"
                aria-label="<?php echo esc_attr($jaam_aria); ?>">
                <span>
                    <?php echo Icons::get((string) $jaam_tab['icon'], 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                </span>
                <?php echo esc_html($jaam_label); ?>
            </button>
        <?php else : ?>
            <a href="<?php echo esc_url((string) ($jaam_tab['url'] ?? '')); ?>"
                <?php echo !empty($jaam_tab['active']) ? 'aria-current="page"' : ''; ?>
                aria-label="<?php echo esc_attr($jaam_aria); ?>">
                <span>
                    <?php echo Icons::get((string) $jaam_tab['icon'], 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                    <?php if ($jaam_badge > 0) : ?>
                        <i data-jaam-badge="<?php echo esc_attr((string) $jaam_tab['key']); ?>"
                            aria-hidden="true"><?php echo esc_html(ShellNav::faDigits((string) $jaam_badge)); ?></i>
                    <?php else : ?>
                        <i data-jaam-badge="<?php echo esc_attr((string) $jaam_tab['key']); ?>"
                            aria-hidden="true" hidden></i>
                    <?php endif; ?>
                </span>
                <?php echo esc_html($jaam_label); ?>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
