<?php
declare(strict_types=1);

/**
 * Product gallery + zoom dialog (JS-P5-T22, plan 05/04 §2.4).
 * Max 10 images (capped by the caller), first eager, rest lazy,
 * fixed dimensions. Thumbs and dialog share one active index
 * (gallery.js). One image = exactly the single-image reference:
 * no thumbs, zoom still available.
 *
 * @param array{images:list<array{src:string,alt:string,width:int,height:int}>,
 *   product_id:int,title:string} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_images = array_values(array_filter(
    (array) ($args['images'] ?? []),
    static fn ($i): bool => is_array($i) && '' !== trim((string) ($i['src'] ?? ''))
));
$jaam_product_id = (int) ($args['product_id'] ?? 0);
$jaam_title = (string) ($args['title'] ?? '');
?>
<div class="single-product__gallery" data-jaam-gallery>
    <?php if ([] === $jaam_images) : ?>
        <div class="single-product__main single-product__main--empty" role="img"
             aria-label="<?php echo esc_attr__('تصویری برای این محصول ثبت نشده است', 'jaamstore'); ?>"></div>
    <?php else : ?>
        <img class="single-product__main" data-jaam-main-image
             src="<?php echo esc_url($jaam_images[0]['src']); ?>"
             <?php echo '' !== (string) ($jaam_images[0]['srcset'] ?? '')
                 ? 'srcset="' . esc_attr((string) $jaam_images[0]['srcset']) . '"'
                     . ' sizes="' . esc_attr((string) ($jaam_images[0]['sizes'] ?? '(max-width: 768px) 100vw, 600px')) . '"'
                 : ''; ?>
             alt="<?php echo esc_attr($jaam_images[0]['alt'] ?: $jaam_title); ?>"
             width="<?php echo esc_attr((string) max(1, (int) ($jaam_images[0]['width'] ?? 800))); ?>"
             height="<?php echo esc_attr((string) max(1, (int) ($jaam_images[0]['height'] ?? 800))); ?>"
             fetchpriority="high" decoding="async">
        <div class="single-product__floating">
            <button type="button" data-jaam-favorite="<?php echo esc_attr((string) $jaam_product_id); ?>"
                    aria-pressed="false"
                    aria-label="<?php echo esc_attr__('افزودن به علاقه‌مندی‌ها', 'jaamstore'); ?>">
                <?php echo \JaamStore\UI\Icons::get('heart', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
            </button>
            <button type="button" data-jaam-compare="<?php echo esc_attr((string) $jaam_product_id); ?>"
                    aria-pressed="false"
                    aria-label="<?php echo esc_attr__('افزودن به مقایسه', 'jaamstore'); ?>">
                <?php echo \JaamStore\UI\Icons::get('scale', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG; unknown name renders empty. ?>
            </button>
        </div>
        <button type="button" class="single-product__zoom" data-jaam-zoom
                aria-label="<?php echo esc_attr__('بزرگ‌نمایی تصویر', 'jaamstore'); ?>">
            <?php echo \JaamStore\UI\Icons::get('search', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
        </button>
        <?php if (count($jaam_images) > 1) : ?>
            <div class="single-product__thumbs" role="group"
                 aria-label="<?php echo esc_attr__('تصاویر محصول', 'jaamstore'); ?>">
                <?php foreach ($jaam_images as $jaam_i => $jaam_image) : ?>
                    <button type="button" data-jaam-thumb
                            data-full="<?php echo esc_url($jaam_image['src']); ?>"
                            data-srcset="<?php echo esc_attr((string) ($jaam_image['srcset'] ?? '')); ?>"
                            data-sizes="<?php echo esc_attr((string) ($jaam_image['sizes'] ?? '')); ?>"
                            data-alt="<?php echo esc_attr($jaam_image['alt'] ?: $jaam_title); ?>"
                            <?php echo 0 === $jaam_i ? 'aria-current="true" class="is-active"' : ''; ?>
                            aria-label="<?php echo esc_attr(sprintf(
                                /* translators: %d: image number */
                                __('تصویر %d', 'jaamstore'), $jaam_i + 1)); ?>">
                        <img src="<?php echo esc_url(($jaam_image['thumb_src'] ?? '') ?: $jaam_image['src']); ?>"
                             <?php echo '' !== (string) ($jaam_image['thumb_srcset'] ?? '')
                                 ? 'srcset="' . esc_attr((string) $jaam_image['thumb_srcset']) . '" sizes="64px"'
                                 : ''; ?>
                             alt="" width="64" height="64" loading="lazy"
                             decoding="async">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <dialog class="single-product__dialog" data-jaam-gallery-dialog
                aria-label="<?php echo esc_attr__('بزرگ‌نمایی تصویر محصول', 'jaamstore'); ?>">
            <div class="single-product__dialog-bar">
                <button type="button" data-jaam-dialog-prev
                        aria-label="<?php echo esc_attr__('تصویر قبلی', 'jaamstore'); ?>">‹</button>
                <button type="button" data-jaam-dialog-close
                        aria-label="<?php echo esc_attr__('بستن', 'jaamstore'); ?>">
                    <?php echo \JaamStore\UI\Icons::get('x', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                </button>
                <button type="button" data-jaam-dialog-next
                        aria-label="<?php echo esc_attr__('تصویر بعدی', 'jaamstore'); ?>">›</button>
            </div>
            <img data-jaam-dialog-image loading="lazy" decoding="async"
                 src="<?php echo esc_url($jaam_images[0]['src']); ?>"
                 <?php echo '' !== (string) ($jaam_images[0]['srcset'] ?? '')
                     ? 'srcset="' . esc_attr((string) $jaam_images[0]['srcset'])
                         . '" sizes="(max-width: 768px) 100vw, 900px"'
                     : ''; ?>
                 alt="<?php echo esc_attr($jaam_images[0]['alt'] ?: $jaam_title); ?>">
            <?php if (count($jaam_images) > 1) : ?>
                <div class="single-product__thumbs" role="group"
                     aria-label="<?php echo esc_attr__('تصاویر محصول', 'jaamstore'); ?>">
                    <?php foreach ($jaam_images as $jaam_i => $jaam_image) : ?>
                        <button type="button" data-jaam-dialog-thumb
                                <?php echo 0 === $jaam_i ? 'aria-current="true" class="is-active"' : ''; ?>
                                aria-label="<?php echo esc_attr(sprintf(
                                    /* translators: %d: image number */
                                    __('تصویر %d', 'jaamstore'), $jaam_i + 1)); ?>">
                            <img src="<?php echo esc_url(($jaam_image['thumb_src'] ?? '') ?: $jaam_image['src']); ?>"
                                 <?php echo '' !== (string) ($jaam_image['thumb_srcset'] ?? '')
                                     ? 'srcset="' . esc_attr((string) $jaam_image['thumb_srcset']) . '" sizes="64px"'
                                     : ''; ?>
                                 alt="" width="64" height="64" loading="lazy" decoding="async">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </dialog>
    <?php endif; ?>
</div>
