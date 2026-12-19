<?php
/**
 * JS-P5-T03/T05/T06 — hero slider + side banners (plan 05/01 §2).
 * DTO only ($args from core HomepageSettings); no query/option reads,
 * no hard-coded slide/text/link. Empty section = no markup at all.
 * Link empty = non-clickable card (never a placeholder link). First hero image
 * eager + fetchpriority=high; the rest lazy with fixed aspect (CSS).
 * Without JS the first slide is server-rendered and visible.
 *
 * @param array{slides?:list<array<string,mixed>>,side_banners?:list<array<string,mixed>>} $args
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
$jaam_slides = is_array($args['slides'] ?? null) ? array_values($args['slides']) : [];
$jaam_side = is_array($args['side_banners'] ?? null) ? array_values($args['side_banners']) : [];
if ($jaam_slides === [] && $jaam_side === []) {
    return;
}
$jaam_img = static function (array $item, bool $first): string {
    $url = esc_url((string) ($item['image']['url'] ?? ''));
    // Attachment path carries srcset/sizes (LCP on mobile);
    // raw URL is only for images with no attachment id.
    if ((int) ($item['image']['id'] ?? 0) > 0 && function_exists('wp_get_attachment_image')) {
        return (string) wp_get_attachment_image((int) $item['image']['id'], 'large', false, [
            'class' => 'studio', 'alt' => (string) ($item['image']['alt'] ?? ''),
            'loading' => $first ? 'eager' : 'lazy',
            'fetchpriority' => $first ? 'high' : 'auto',
            'sizes' => '(max-width: 768px) 100vw, 1200px',
        ]);
    }
    if ($url === '') {
        return '';
    }
    return '<img class="studio" src="' . $url . '" alt="' . esc_attr((string) ($item['image']['alt'] ?? ''))
        . '" width="1200" height="484" decoding="async"'
        . ($first ? ' fetchpriority="high"' : ' loading="lazy"') . '>';
};
?>
<section class="showcase<?php echo $jaam_side === [] ? ' showcase--full' : ''; ?>" aria-label="<?php esc_attr_e('پیشنهادهای اصلی فروشگاه', 'jaamstore'); ?>">
<?php if ($jaam_slides !== []) : ?>
    <div class="main-banner" data-hero-slider data-slide-count="<?php echo count($jaam_slides); ?>">
        <?php foreach ($jaam_slides as $jaam_i => $jaam_slide) :
            $jaam_url = esc_url((string) ($jaam_slide['url'] ?? ''));
            $jaam_tag = $jaam_url !== '' ? 'a' : 'div';
            ?>
            <<?php echo $jaam_tag; ?> class="hero-slide<?php echo $jaam_i === 0 ? ' is-active' : ''; ?>"
                data-hero-slide<?php echo $jaam_i === 0 ? '' : ' aria-hidden="true"'; ?>
                <?php echo $jaam_url !== '' ? 'href="' . $jaam_url . '"' : ''; ?>
                <?php echo $jaam_i > 0 && $jaam_url !== '' ? 'tabindex="-1"' : ''; ?>>
                <?php echo $jaam_img($jaam_slide, $jaam_i === 0); // phpcs:ignore -- escaped in builder above. ?>
                <span class="hero-copy">
                    <?php if ($jaam_i === 0 && '' !== trim((string) ($jaam_slide['title'] ?? ''))) : ?><h1><?php echo esc_html((string) $jaam_slide['title']); ?></h1>
                    <?php elseif ('' !== trim((string) ($jaam_slide['title'] ?? ''))) : ?><span class="hero-title"><?php echo esc_html((string) $jaam_slide['title']); ?></span><?php endif; ?>
                    <?php if (($jaam_slide['subtitle'] ?? '') !== '') : ?><p><?php echo esc_html((string) $jaam_slide['subtitle']); ?></p><?php endif; ?>
                    <?php if (($jaam_slide['button_text'] ?? '') !== '' && $jaam_url !== '') : ?><span class="button"><?php echo esc_html((string) $jaam_slide['button_text']); ?></span><?php endif; ?>
                </span>
            </<?php echo $jaam_tag; ?>>
        <?php endforeach; ?>
        <?php if (count($jaam_slides) > 1) : ?>
            <div class="slide-arrows">
                <button type="button" data-hero-prev aria-label="<?php esc_attr_e('اسلاید قبلی', 'jaamstore'); ?>">‹</button>
                <button type="button" data-hero-next aria-label="<?php esc_attr_e('اسلاید بعدی', 'jaamstore'); ?>">›</button>
            </div>
            <div class="slide-dots" role="tablist" aria-label="<?php esc_attr_e('انتخاب اسلاید', 'jaamstore'); ?>">
                <?php foreach ($jaam_slides as $jaam_i => $jaam_slide) : ?>
                    <button type="button" data-hero-dot="<?php echo $jaam_i; ?>" aria-label="<?php echo esc_attr(sprintf(__('اسلاید %d', 'jaamstore'), $jaam_i + 1)); ?>"<?php echo $jaam_i === 0 ? ' aria-current="true"' : ''; ?>></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($jaam_side !== []) : ?>
    <div class="side-banners<?php echo count($jaam_side) === 1 ? ' side-banners--single' : ''; ?>">
        <?php foreach ($jaam_side as $jaam_banner) :
            $jaam_url = esc_url((string) ($jaam_banner['url'] ?? ''));
            $jaam_tag = $jaam_url !== '' ? 'a' : 'div';
            ?>
            <<?php echo $jaam_tag; ?> class="ad" <?php echo $jaam_url !== '' ? 'href="' . $jaam_url . '"' : ''; ?>>
                <?php echo $jaam_img($jaam_banner, false); // phpcs:ignore -- escaped in builder above. ?>
                <span class="ad-text"><h2><?php echo esc_html((string) ($jaam_banner['title'] ?? '')); ?></h2>
                <?php if (($jaam_banner['subtitle'] ?? '') !== '') : ?><span><?php echo esc_html((string) $jaam_banner['subtitle']); ?></span><?php endif; ?></span>
            </<?php echo $jaam_tag; ?>>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
</section>
