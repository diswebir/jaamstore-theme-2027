<?php
/**
 * Empty state primitive (JS-P1-T34; plan 01/03 §5.4).
 * Texts and action come from the caller per situation (empty category,
 * empty search, empty cart/wishlist, 404). Never a blank page, never a
 * PHP error: with no content at all it renders nothing, but an
 * action-only call (label + valid URL, no title/text) still renders
 * the button — never a blank dead end (fix round 1, merchant D2).
 * action_html is sanitized through SlotHtml (wp_kses whitelist),
 * never printed raw. Non-string $args values degrade to empty.
 *
 * @param array{icon?: string, title?: string, text?: string, action_label?: string, action_url?: string, action_html?: string} $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;
use JaamStore\UI\SlotHtml;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str          = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
$jaam_icon         = $jaam_str($args['icon'] ?? null, 'search-x');
$jaam_title        = $jaam_str($args['title'] ?? null);
$jaam_text         = $jaam_str($args['text'] ?? null);
$jaam_action_label = $jaam_str($args['action_label'] ?? null);
$jaam_action_url   = esc_url($jaam_str($args['action_url'] ?? null));
$jaam_action_html  = SlotHtml::sanitize(is_string($args['action_html'] ?? null) ? $args['action_html'] : '');
$jaam_has_action   = '' !== trim($jaam_action_html)
	|| ('' !== $jaam_action_label && '' !== $jaam_action_url);

if ('' === $jaam_title && '' === $jaam_text && !$jaam_has_action) {
	return;
}
?>
<div class="empty-state">
	<div class="empty-symbol"><?php echo Icons::get($jaam_icon, 30); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG; unknown name renders empty. ?></div>
	<?php if ('' !== $jaam_title) : ?>
		<h2><?php echo esc_html($jaam_title); ?></h2>
	<?php endif; ?>
	<?php if ('' !== $jaam_text) : ?>
		<p><?php echo esc_html($jaam_text); ?></p>
	<?php endif; ?>
	<?php if ('' !== trim($jaam_action_html)) : ?>
		<?php echo $jaam_action_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SlotHtml wp_kses whitelist above. ?>
	<?php elseif ('' !== $jaam_action_label && '' !== $jaam_action_url) : ?>
		<a class="button yellow" href="<?php echo $jaam_action_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url() above; invalid URL renders no link. ?>">
			<?php echo esc_html($jaam_action_label); ?>
			<?php echo Icons::get('arrow-left', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		</a>
	<?php endif; ?>
</div>
