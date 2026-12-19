<?php
/**
 * Product card (JS-P5-T09; plan 05/02 §2.1-2.4).
 *
 * Renders ONLY the governing ProductCardDTO shape (00/04 §4, as
 * DtoProductCard::toArray()). No query, no Woo call, no second card
 * shape. Display state is derived here in the §2.2 priority order;
 * the DTO carries no state field.
 *
 * Inquiry leak rule (the point of this template): when
 * price.is_inquiry is true — or the price is missing/non-integer/
 * non-positive, which core already folds into inquiry — every price
 * number is discarded BEFORE any output. No price, regular price,
 * discount, sale badge, data-* price or aria text can carry the
 * stored Woo price, even if a corrupt caller hands us one. The
 * money primitive is called with state=inquiry and no amount.
 * Price is never emitted in a data attribute in any state; the
 * phase-6 store re-reads truth from the server (plan 05/02 §2.3).
 *
 * @param array{
 *   card?: array<string,mixed>|object,
 *   subtitle?: string,
 *   cart_url?: string,
 *   external_url?: string,
 *   heading_level?: int,
 *   state?: array{favorite?:bool,compare?:bool,in_cart?:bool}
 * } $args subtitle = memory/RAM line or category name (caller-owned,
 *   DTO has no such field); absent subtitle AND brand = no line.
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_card = $args['card'] ?? null;
if (is_object($jaam_card) && method_exists($jaam_card, 'toArray')) {
	$jaam_card = $jaam_card->toArray();
}
if (!is_array($jaam_card)) {
	return;
}

$jaam_str = static fn($v): string => is_string($v) ? trim($v) : '';
$jaam_fa  = static fn(int $n): string => strtr((string) $n, [
	'0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
	'5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
]);

$jaam_id    = is_int($jaam_card['id'] ?? null) ? $jaam_card['id'] : 0;
$jaam_title = $jaam_str($jaam_card['title'] ?? null);
$jaam_url   = esc_url($jaam_str($jaam_card['url'] ?? null));
if ($jaam_id <= 0 || '' === $jaam_title || '' === $jaam_url) {
	return; // Corrupt DTO renders nothing, never a dead card.
}
$jaam_type = in_array($jaam_card['type'] ?? null, ['simple', 'variable', 'grouped', 'external'], true)
	? $jaam_card['type'] : 'simple';
$jaam_in_stock    = true === ($jaam_card['in_stock'] ?? null);
$jaam_purchasable = true === ($jaam_card['purchasable'] ?? null);

// --- price state machine (§2.2, priority order) -------------------------
$jaam_price = is_array($jaam_card['price'] ?? null) ? $jaam_card['price'] : [];
$jaam_amount  = $jaam_price['price_toman'] ?? null;
$jaam_regular = $jaam_price['regular_price_toman'] ?? null;
$jaam_inquiry = true === ($jaam_price['is_inquiry'] ?? null)
	|| !is_int($jaam_amount) || $jaam_amount <= 0;
if ($jaam_inquiry) {
	// Discard, do not merely hide: nothing below may see the numbers.
	$jaam_amount = null;
	$jaam_regular = null;
	$jaam_state = 'inquiry';
} elseif (!$jaam_in_stock || !$jaam_purchasable) {
	$jaam_state = 'unavailable';
} elseif ('variable' === $jaam_type) {
	$jaam_state = 'variable';
} elseif ('grouped' === $jaam_type || 'external' === $jaam_type) {
	$jaam_state = 'detail';
} elseif (true === ($jaam_price['on_sale'] ?? null)
	&& is_int($jaam_regular) && $jaam_regular > $jaam_amount) {
	$jaam_state = 'sale';
} else {
	$jaam_state = 'priced';
}
// Only the sale state may show a regular price / discount.
$jaam_discount = 0;
if ('sale' === $jaam_state) {
	$jaam_discount = intdiv(($jaam_regular - $jaam_amount) * 100, $jaam_regular);
} else {
	$jaam_regular = null;
}

// --- badge: at most one, discount wins over «جدید» (§2.4) ---------------
$jaam_badge = '';
if ($jaam_discount >= 1) {
	$jaam_badge = '٪' . $jaam_fa($jaam_discount) . ' تخفیف';
} elseif ('inquiry' !== $jaam_state && 'unavailable' !== $jaam_state) {
	foreach (is_array($jaam_card['badges'] ?? null) ? $jaam_card['badges'] : [] as $jaam_b) {
		if (is_array($jaam_b) && 'new' === ($jaam_b['key'] ?? null)) {
			$jaam_badge = 'جدید';
			break;
		}
	}
}

// --- image: validated srcset, broken/empty => placeholder (§2.4) --------
$jaam_image = is_array($jaam_card['image'] ?? null) ? $jaam_card['image'] : [];
$jaam_src   = esc_url($jaam_str($jaam_image['src'] ?? null));
$jaam_alt   = $jaam_str($jaam_image['alt'] ?? null);
$jaam_srcset = [];
foreach (explode(',', $jaam_str($jaam_image['srcset'] ?? null)) as $jaam_part) {
	$jaam_bits = preg_split('/\s+/', trim($jaam_part)) ?: [];
	$jaam_u = isset($jaam_bits[0]) ? esc_url($jaam_bits[0]) : '';
	if ('' === $jaam_u) {
		continue;
	}
	$jaam_desc = $jaam_bits[1] ?? '';
	$jaam_srcset[] = $jaam_u . (preg_match('/^\d+(?:\.\d+)?[wx]$/', $jaam_desc) ? ' ' . $jaam_desc : '');
}

// --- colors: max 4 valid hex + «+n», decorative only (§2.4) -------------
$jaam_colors = [];
foreach (is_array($jaam_card['colors'] ?? null) ? $jaam_card['colors'] : [] as $jaam_c) {
	if (!is_array($jaam_c)) {
		continue;
	}
	$jaam_hex = $jaam_str($jaam_c['hex'] ?? null);
	if (preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $jaam_hex)) {
		$jaam_colors[] = ['hex' => $jaam_hex, 'label' => $jaam_str($jaam_c['label'] ?? null)];
	}
}
$jaam_extra_colors = max(0, count($jaam_colors) - 4);
$jaam_colors = array_slice($jaam_colors, 0, 4);

// --- subtitle / rating / interactive state ------------------------------
$jaam_brand = is_array($jaam_card['brand'] ?? null) ? $jaam_str($jaam_card['brand']['label'] ?? null) : '';
$jaam_subtitle = $jaam_str($args['subtitle'] ?? null);
if ('' === $jaam_subtitle) {
	$jaam_subtitle = $jaam_brand;
}
$jaam_rating = is_array($jaam_card['rating'] ?? null) ? $jaam_card['rating'] : [];
$jaam_rating_avg = $jaam_rating['avg'] ?? null;
$jaam_rating_count = is_int($jaam_rating['count'] ?? null) ? max(0, $jaam_rating['count']) : 0;
$jaam_show_rating = $jaam_rating_count > 0
	&& (is_int($jaam_rating_avg) || is_float($jaam_rating_avg))
	&& $jaam_rating_avg > 0 && $jaam_rating_avg <= 5;

$jaam_ui = is_array($args['state'] ?? null) ? $args['state'] : [];
$jaam_favorite = true === ($jaam_ui['favorite'] ?? null);
$jaam_compare  = true === ($jaam_ui['compare'] ?? null);
$jaam_in_cart  = true === ($jaam_ui['in_cart'] ?? null)
	&& in_array($jaam_state, ['priced', 'sale'], true);
$jaam_cart_url = esc_url($jaam_str($args['cart_url'] ?? null));
$jaam_external_url = 'external' === $jaam_type
	? esc_url($jaam_str($args['external_url'] ?? null)) : '';
$jaam_view_url = '' !== $jaam_external_url ? $jaam_external_url : $jaam_url;
$jaam_level = in_array($args['heading_level'] ?? null, [2, 3, 4], true) ? $args['heading_level'] : 3;
$jaam_eager = true === ($args['eager'] ?? null);
$jaam_priority = true === ($args['fetch_priority'] ?? null);
?>
<article class="product-card" data-jaam-product-card data-product-id="<?php echo esc_attr((string) $jaam_id); ?>" data-card-state="<?php echo esc_attr($jaam_state); ?>"<?php echo '' !== $jaam_cart_url ? ' data-cart-url="' . esc_attr($jaam_cart_url) . '"' : ''; ?>>
	<div class="card-visual">
		<a class="product-image" href="<?php echo esc_url($jaam_url); ?>" tabindex="-1" aria-hidden="true">
			<?php if ('' !== $jaam_src) : ?>
				<img src="<?php echo esc_url($jaam_src); ?>"<?php echo [] !== $jaam_srcset ? ' srcset="' . esc_attr(implode(', ', $jaam_srcset)) . '" sizes="(max-width: 650px) 45vw, 300px"' : ''; ?> alt="<?php echo esc_attr('' !== $jaam_alt ? $jaam_alt : $jaam_title); ?>" width="600" height="600" loading="<?php echo $jaam_eager ? 'eager' : 'lazy'; ?>"<?php echo $jaam_priority ? ' fetchpriority="high"' : ''; ?> decoding="async">
			<?php else : ?>
				<span class="card-placeholder"><?php echo Icons::get('smartphone', 44); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></span>
			<?php endif; ?>
		</a>
		<?php if ('' !== $jaam_badge) : ?>
			<span class="card-badge<?php echo $jaam_discount >= 1 ? ' card-badge--sale' : ''; ?>"><?php echo esc_html($jaam_badge); ?></span>
		<?php endif; ?>
		<?php if ([] !== $jaam_colors) : ?>
			<div class="swatches" role="img" aria-label="<?php echo esc_attr('رنگ‌ها: ' . implode('، ', array_filter(array_column($jaam_colors, 'label')))); ?>">
				<?php foreach ($jaam_colors as $jaam_c) : ?>
					<span style="background:<?php echo esc_attr($jaam_c['hex']); ?>"<?php echo '' !== $jaam_c['label'] ? ' title="' . esc_attr($jaam_c['label']) . '"' : ''; ?> aria-hidden="true"></span>
				<?php endforeach; ?>
				<?php if ($jaam_extra_colors > 0) : ?>
					<small aria-hidden="true">+<?php echo esc_html($jaam_fa($jaam_extra_colors)); ?></small>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="card-actions">
			<button type="button" class="icon-button favorite-action" data-jaam-card-action="favorite" aria-pressed="<?php echo $jaam_favorite ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr('افزودن «' . $jaam_title . '» به علاقه‌مندی‌ها'); ?>"><?php echo Icons::get('heart', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></button>
			<button type="button" class="icon-button compare-action" data-jaam-card-action="compare" aria-pressed="<?php echo $jaam_compare ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr('افزودن «' . $jaam_title . '» به مقایسه'); ?>"><?php echo Icons::get('arrow-right-left', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></button>
		</div>
	</div>
	<div class="card-data">
		<h<?php echo $jaam_level; ?>><a href="<?php echo esc_url($jaam_url); ?>" aria-label="<?php echo esc_attr($jaam_title); ?>"><?php echo esc_html($jaam_title); ?></a></h<?php echo $jaam_level; ?>>
		<?php if ('' !== $jaam_subtitle) : ?>
			<p class="card-subtitle"><?php echo esc_html($jaam_subtitle); ?></p>
		<?php endif; ?>
		<?php if ($jaam_show_rating) : ?>
			<p class="card-rating" role="img" aria-label="<?php echo esc_attr('امتیاز ' . $jaam_fa((int) round((float) $jaam_rating_avg)) . ' از ۵، ' . $jaam_fa($jaam_rating_count) . ' دیدگاه'); ?>"><?php echo esc_html(strtr(number_format((float) $jaam_rating_avg, 1, '٫', ''), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'])); ?> <small>(<?php echo esc_html($jaam_fa($jaam_rating_count)); ?> دیدگاه)</small></p>
		<?php endif; ?>
	</div>
	<div class="product-bottom">
		<?php if ('inquiry' === $jaam_state) : ?>
			<?php get_template_part('template-parts/ui/money', null, ['state' => 'inquiry']); ?>
		<?php elseif ('unavailable' === $jaam_state) : ?>
			<span class="inquiry card-state-label">ناموجود</span>
		<?php else : ?>
			<span class="card-price">
				<?php if ('variable' === $jaam_state) : ?><span class="card-price-from">از</span><?php endif; ?>
				<?php get_template_part('template-parts/ui/money', null, ['amount' => $jaam_amount, 'currency' => 'toman']); ?>
				<?php if ('sale' === $jaam_state) : ?>
					<s class="card-regular"><?php get_template_part('template-parts/ui/money', null, ['amount' => $jaam_regular, 'currency' => 'toman']); ?></s>
				<?php endif; ?>
			</span>
		<?php endif; ?>
		<?php if ($jaam_in_cart && '' !== $jaam_cart_url) : ?>
			<a class="added" href="<?php echo esc_url($jaam_cart_url); ?>" aria-label="<?php echo esc_attr('مشاهده سبد خرید — «' . $jaam_title . '» در سبد است'); ?>"><?php echo Icons::get('check', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></a>
		<?php elseif ('priced' === $jaam_state || 'sale' === $jaam_state) : ?>
			<button type="button" class="add-button" data-jaam-card-action="cart" aria-label="<?php echo esc_attr('افزودن «' . $jaam_title . '» به سبد خرید'); ?>"><?php echo Icons::get('shopping-cart', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></button>
		<?php elseif ('variable' === $jaam_state) : ?>
			<a class="go-detail card-choose" href="<?php echo esc_url($jaam_url); ?>" aria-label="<?php echo esc_attr('انتخاب گزینه‌های «' . $jaam_title . '»'); ?>">انتخاب گزینه‌ها</a>
		<?php else : ?>
			<a class="go-detail" href="<?php echo esc_url($jaam_view_url); ?>"<?php echo '' !== $jaam_external_url ? ' rel="nofollow noopener"' : ''; ?> aria-label="<?php echo esc_attr('مشاهده «' . $jaam_title . '»'); ?>"><?php echo Icons::get('arrow-left', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?></a>
		<?php endif; ?>
	</div>
</article>
