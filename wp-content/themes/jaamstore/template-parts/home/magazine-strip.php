<?php
/**
 * JS-P5-T04 — magazine strip (plan 05/01 §2.2): max 3 published
 * posts from core DTO; zero posts = no markup.
 *
 * @param array{title?:string,items?:list<array{title:string,url:string,image:string,excerpt:string,date:string}>} $args
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
$jaam_items = is_array($args['items'] ?? null) ? array_slice(array_values($args['items']), 0, 3) : [];
$jaam_items = array_filter($jaam_items, static fn ($i): bool => is_array($i) && esc_url((string) ($i['url'] ?? '')) !== '');
if ($jaam_items === []) {
    return;
}
?>
<section class="mag-tease" aria-label="<?php echo esc_attr((string) ($args['title'] ?? '')); ?>">
    <?php get_template_part('template-parts/ui/section-title', null, ['title' => (string) ($args['title'] ?? '')]); ?>
    <div>
        <?php foreach ($jaam_items as $jaam_item) : ?>
            <article>
                <a href="<?php echo esc_url((string) $jaam_item['url']); ?>">
                    <?php if (($jaam_item['image'] ?? '') !== '') : ?>
                        <img src="<?php echo esc_url((string) $jaam_item['image']); ?>" alt="<?php echo esc_attr((string) $jaam_item['title']); ?>" width="480" height="300" loading="lazy" decoding="async">
                    <?php endif; ?>
                    <h3><?php echo esc_html((string) $jaam_item['title']); ?></h3>
                </a>
                <?php if (($jaam_item['excerpt'] ?? '') !== '') : ?><p><?php echo esc_html(wp_trim_words((string) $jaam_item['excerpt'], 18)); ?></p><?php endif; ?>
                <?php if (($jaam_item['date'] ?? '') !== '') : ?><time><?php echo esc_html((string) $jaam_item['date']); ?></time><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
