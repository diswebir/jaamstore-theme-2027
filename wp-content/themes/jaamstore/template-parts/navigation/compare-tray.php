<?php
use JaamStore\UI\Icons;
// The tray is a static shell: store.js fills the capsules, flips the counts
// and hides it entirely while the compare list is empty.
$compareUrl = jaam_page_url('compare');
?>
<aside class="compare-tray" data-tray hidden>
    <div class="wrap tray-inner">
        <button type="button" class="icon-button" data-tray-fold title="کوچک کردن" aria-label="کوچک کردن نوار مقایسه">
            <?php echo Icons::get('chevron-down', 22); ?>
        </button>
        <strong><span data-tray-count>۰</span> از ۴ محصول</strong>
        <div class="tray-products" data-tray-products></div>
        <button type="button" class="tray-remove" data-tray-clear>پاک کردن</button>
        <?php if ($compareUrl !== ''): ?>
            <a class="button yellow" href="<?php echo esc_url($compareUrl); ?>">
                مقایسه محصولات <?php echo Icons::get('arrow-left', 18); ?>
            </a>
        <?php else: ?>
            <button type="button" class="button yellow" data-toast="صفحه مقایسه هنوز فعال نیست.">
                مقایسه محصولات <?php echo Icons::get('arrow-left', 18); ?>
            </button>
        <?php endif; ?>
    </div>
</aside>
<button type="button" class="tray-mini" data-tray-mini hidden>
    <?php echo Icons::get('arrow-right-left', 18); ?>
    مقایسه (<span data-tray-mini-count>۰</span>)
    <?php echo Icons::get('chevron-up', 16); ?>
</button>
