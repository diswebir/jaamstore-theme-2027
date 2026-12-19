<?php
/**
 * Horizontal product rail (JS-P5-T11; plan 05/02 §2.5).
 *
 * Native scroll + scroll-snap (storefront.css .product-rail); JS
 * (assets/js/sliders.js) only reveals arrows on REAL overflow and
 * steps two cards. Without JS every card stays reachable by
 * scroll/swipe/keyboard, and the arrows stay hidden — never a dead
 * control. At most 12 cards (§2.5); extra items are dropped here so
 * a caller bug cannot bloat the page.
 *
 * @param array{
 *   title?: string, icon?: string, url?: string, link_label?: string,
 *   id?: string, heading_level?: int,
 *   cards?: list<array<string,mixed>>,   // product-card $args, or a bare DTO array
 *   cart_url?: string
 * } $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_str = static fn($v): string => is_string($v) ? trim($v) : '';
$jaam_title = $jaam_str($args['title'] ?? null);
$jaam_cards = is_array($args['cards'] ?? null) ? array_slice(array_values($args['cards']), 0, 12) : [];
if ([] === $jaam_cards) {
	return;
}

$jaam_seq = (int) ($GLOBALS['jaam_rail_seq'] ?? 0) + 1;
$GLOBALS['jaam_rail_seq'] = $jaam_seq;
$jaam_id = preg_replace('/[^a-zA-Z0-9_-]/', '-', $jaam_str($args['id'] ?? null)) ?: '';
$jaam_track_id = ('' !== trim($jaam_id, '-') ? trim($jaam_id, '-') : 'jaam-rail-' . $jaam_seq) . '-track';
$jaam_level = in_array($args['heading_level'] ?? null, [2, 3], true) ? $args['heading_level'] : 2;
?>
<section class="rail-section" data-jaam-rail<?php echo '' !== $jaam_title ? ' aria-label="' . esc_attr($jaam_title) . '"' : ''; ?>>
	<?php
	if ('' !== $jaam_title) {
	get_template_part('template-parts/ui/section-title', null, [
		'title' => $jaam_title,
		'icon' => $jaam_str($args['icon'] ?? null),
		'url' => $jaam_str($args['url'] ?? null),
		'link_label' => $jaam_str($args['link_label'] ?? null) ?: 'مشاهده همه',
		'heading_level' => $jaam_level,
	]);
	}
	?>
	<div class="rail-arrows" data-rail-arrows hidden>
		<button type="button" data-rail-prev aria-controls="<?php echo esc_attr($jaam_track_id); ?>" aria-label="<?php echo esc_attr('' !== $jaam_title ? 'قبلی — ' . $jaam_title : 'قبلی'); ?>"><?php echo Icons::get('chevron-right', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></button>
		<button type="button" data-rail-next aria-controls="<?php echo esc_attr($jaam_track_id); ?>" aria-label="<?php echo esc_attr('' !== $jaam_title ? 'بعدی — ' . $jaam_title : 'بعدی'); ?>"><?php echo Icons::get('chevron-left', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></button>
	</div>
	<div class="product-rail" id="<?php echo esc_attr($jaam_track_id); ?>" data-rail-track tabindex="0" role="region"<?php echo '' !== $jaam_title ? ' aria-label="' . esc_attr($jaam_title) . '"' : ''; ?>>
		<?php
		foreach ($jaam_cards as $jaam_item) {
			if (!is_array($jaam_item)) {
				continue;
			}
			// Accept a bare DTO array or full product-card args.
			$jaam_card_args = isset($jaam_item['card']) || isset($jaam_item['subtitle'])
				? $jaam_item : ['card' => $jaam_item];
			if (!isset($jaam_card_args['cart_url']) && isset($args['cart_url'])) {
				$jaam_card_args['cart_url'] = $args['cart_url'];
			}
			$jaam_card_args['heading_level'] = min(4, $jaam_level + 1);
			get_template_part('template-parts/catalog/product-card', null, $jaam_card_args);
		}
		?>
	</div>
</section>
