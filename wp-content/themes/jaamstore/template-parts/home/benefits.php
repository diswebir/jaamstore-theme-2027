<?php
/**
 * JS-P5-T04 — benefits strip + dual decision banners (plan 05/01
 * §2.2): benefits render only with 2–4 items (invalid icon falls
 * back to a default registry icon), dual banners only as exactly 2
 * (.decision-links anchor, V-A04). Empty = no markup.
 *
 * @param array{benefits?:list<array<string,mixed>>,dual_banners?:list<array<string,mixed>>} $args
 */
declare(strict_types=1);
use JaamStore\UI\Icons;
if (!defined('ABSPATH')) {
    exit;
}
$jaam_benefits = is_array($args['benefits'] ?? null) ? array_values($args['benefits']) : [];
$jaam_dual = is_array($args['dual_banners'] ?? null) ? array_values($args['dual_banners']) : [];
if (count($jaam_dual) === 2) : ?>
<section class="decision-links" aria-label="<?php esc_attr_e('پیشنهادهای تصمیم‌گیری', 'jaamstore'); ?>">
    <?php foreach ($jaam_dual as $jaam_card) :
        $jaam_url = esc_url((string) ($jaam_card['url'] ?? ''));
        $jaam_tag = $jaam_url !== '' ? 'a' : 'div';
        ?>
        <<?php echo $jaam_tag; ?> <?php echo $jaam_url !== '' ? 'href="' . $jaam_url . '"' : ''; ?>>
            <?php if (($jaam_card['image']['url'] ?? '') !== '') : ?>
                <span class="decision-art"><img src="<?php echo esc_url((string) $jaam_card['image']['url']); ?>" alt="<?php echo esc_attr((string) ($jaam_card['image']['alt'] ?? '')); ?>" width="320" height="200" loading="lazy" decoding="async"></span>
            <?php endif; ?>
            <h2><?php echo esc_html((string) ($jaam_card['title'] ?? '')); ?></h2>
            <?php if (($jaam_card['subtitle'] ?? '') !== '') : ?><p><?php echo esc_html((string) $jaam_card['subtitle']); ?></p><?php endif; ?>
            <?php if (($jaam_card['button_text'] ?? '') !== '' && $jaam_url !== '') : ?><b><?php echo esc_html((string) $jaam_card['button_text']); ?></b><?php endif; ?>
        </<?php echo $jaam_tag; ?>>
    <?php endforeach; ?>
</section>
<?php endif;
if (count($jaam_benefits) >= 2) : ?>
<section class="benefits" aria-label="<?php esc_attr_e('مزیت‌های خرید', 'jaamstore'); ?>">
    <?php foreach (array_slice($jaam_benefits, 0, 4) as $jaam_benefit) :
        $jaam_icon = (string) ($jaam_benefit['icon'] ?? '');
        if (!Icons::exists($jaam_icon)) {
            $jaam_icon = 'shield-check';
        } ?>
        <div>
            <?php echo Icons::get($jaam_icon, 28); // phpcs:ignore -- registry SVG, unknown name renders empty. ?>
            <b><?php echo esc_html((string) ($jaam_benefit['title'] ?? '')); ?></b>
            <?php if (($jaam_benefit['subtitle'] ?? '') !== '') : ?><span><?php echo esc_html((string) $jaam_benefit['subtitle']); ?></span><?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
