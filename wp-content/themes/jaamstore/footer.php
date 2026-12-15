<?php $brand = jaam_settings('brand'); ?>
<footer class="footer">
    <div class="wrap">
        <div class="footer-head">
            <?php get_template_part('template-parts/ui/brand'); ?>
            <?php if ($brand['back_top']) : ?><a class="button outline" href="#jaam-top"><?php esc_html_e('بازگشت به بالا','jaamstore'); ?></a><?php endif; ?>
        </div>
        <div class="footer-grid">
            <div><p><?php echo nl2br(esc_html($brand['about'])); ?></p></div>
            <?php foreach (['footer_quick'=>__('دسترسی سریع','jaamstore'),'footer_service'=>__('خدمات مشتریان','jaamstore')] as $location=>$title) : ?>
                <div><?php if (has_nav_menu($location)) : ?>
                    <h3><?php echo esc_html($title); ?></h3>
                    <?php wp_nav_menu(['theme_location'=>$location,'fallback_cb'=>false]); ?>
                <?php endif; ?></div>
            <?php endforeach; ?>
            <div><?php get_template_part('template-parts/service/channels'); ?></div>
        </div>
        <p class="footer-end"><?php echo esc_html($brand['copyright']); ?></p>
    </div>
</footer>
<div class="toast" id="jaam-toast" role="status" aria-live="polite" hidden>
    <?php echo JaamStore\UI\Icons::get('circle-check-big'); ?><span></span>
</div>
<?php wp_footer(); ?>
</body>
</html>
