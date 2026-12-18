<?php
/* Template Name: ثبت سفارش */
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Store\Orders;
use JaamStore\Store\Rest;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
get_header();
// A gateway sends the customer back with the order key — render the success
// box server-side so the code survives a full page load. Pretty permalinks
// move the id into a query var; plain permalinks keep it in $_GET.
$receivedRaw = isset($_GET['order-received'])
    ? (string) wp_unslash($_GET['order-received'])
    : (string) get_query_var('order-received', '');
$received = absint($receivedRaw);
$returnKey = isset($_GET['key']) ? sanitize_text_field((string) wp_unslash($_GET['key'])) : '';
$success = null;
if ($received > 0 && $returnKey !== '' && function_exists('wc_get_order')) {
    $candidate = wc_get_order($received);
    if ($candidate && hash_equals((string) $candidate->get_order_key(), $returnKey)) {
        $success = Orders::present($candidate);
    }
}
$mode = Orders::mode();
$state = Session::read();
$hasCart = false;
foreach ($state['cart'] as $entry) {
    if (Rest::product((int) ($entry['id'] ?? 0)) !== null) {
        $hasCart = true;
        break;
    }
}
$cartUrl = jaam_page_url('cart');
$gateways = [];
if ($mode === 'online' && function_exists('WC') && WC()->payment_gateways()) {
    $gateways = WC()->payment_gateways()->get_available_payment_gateways();
}
$suggestions = CollectionQuery::run([], 1, 8, false);
$shop = function_exists('wc_get_shop_url') ? wc_get_shop_url() : home_url('/');
?>
<main class="wrap inner-page order-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => [
        ['سبد خرید', $cartUrl],
        $success ? 'ثبت شد' : 'ثبت درخواست',
    ]]); ?>
    <?php if ($hasCart || $success): ?>
        <?php get_template_part('template-parts/orders/steps', null, ['step' => $success ? 2 : 1]); ?>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="success-box" data-success>
            <?php echo Icons::get('circle-check-big', 48); ?>
            <h1>درخواست شما ثبت شد</h1>
            <p>کد پیگیری را نگه دارید. این درخواست در انتظار تأیید قیمت و موجودی است و پرداختی انجام نشده است.</p>
            <div class="code-box">
                <span>کد پیگیری</span>
                <strong><bdi dir="ltr"><?php echo esc_html($success['code']); ?></bdi></strong>
                <button type="button" data-copy aria-label="کپی کد پیگیری"><?php echo Icons::get('clipboard', 19); ?></button>
            </div>
            <a class="button dark" href="<?php echo esc_url(jaam_page_url('tracing') . '?code=' . rawurlencode($success['code'])); ?>">
                پیگیری درخواست <?php echo Icons::get('arrow-left', 18); ?>
            </a>
        </div>
    <?php elseif (!$hasCart): ?>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'shopping-cart',
            'title' => 'سبد خرید شما خالی است',
            'description' => 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.',
            'url' => $shop,
            'label' => 'مشاهده محصولات',
        ]); ?>
        <?php if ($suggestions['ids']): _prime_post_caches($suggestions['ids'], true, true); ?>
        <?php
        $items = [];
        foreach ($suggestions['ids'] as $id) {
            $item = function_exists('wc_get_product') ? wc_get_product((int) $id) : false;
            if ($item) {
                $items[] = $item;
            }
        }
        if ($items) {
            get_template_part('template-parts/catalog/product-rail', null, [
                'items' => $items,
                'settings' => ['title' => 'محصولات پیشنهادی', 'icon' => 'sparkles'],
            ]);
        }
        ?>
        <?php endif; ?>
    <?php else: ?>
        <?php get_template_part('template-parts/ui/page-head', null, ['title' => 'ثبت درخواست سفارش']); ?>
        <div class="order-layout">
            <form id="order" class="form-panel" data-order-form novalidate>
                <h2>مشخصات تحویل‌گیرنده</h2>
                <div class="form-grid">
                    <label>
                        نام و نام خانوادگی
                        <input required name="name" autocomplete="name" maxlength="100" placeholder="نام کامل تحویل‌گیرنده">
                    </label>
                    <label>
                        شماره موبایل
                        <input required name="phone" type="tel" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="15" placeholder="۰۹۱۲۱۲۳۴۵۶۷">
                    </label>
                    <label class="full-field">
                        نشانی کامل
                        <textarea required name="address" autocomplete="street-address" maxlength="500" rows="4" placeholder="استان، شهر، خیابان، پلاک و واحد"></textarea>
                    </label>
                </div>
                <?php if ($mode === 'online'): ?>
                    <fieldset class="gateway-list">
                        <legend>شیوه پرداخت</legend>
                        <?php $first = true; foreach ($gateways as $id => $gateway): ?>
                            <label class="gateway-option">
                                <input type="radio" name="gateway" value="<?php echo esc_attr($id); ?>"<?php echo $first ? ' checked' : ''; ?>>
                                <span>
                                    <b><?php echo esc_html($gateway->get_title()); ?></b>
                                    <small><?php echo esc_html($gateway->get_description()); ?></small>
                                </span>
                            </label>
                            <?php $first = false; ?>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="notice">
                        <?php echo Icons::get('info', 19); ?>
                        پس از ثبت درخواست، به درگاه پرداخت منتقل می‌شوید و کد پیگیری همان‌جا صادر می‌شود.
                    </div>
                <?php else: ?>
                    <div class="notice">
                        <?php echo Icons::get('info', 19); ?>
                        این فرم فقط برای ثبت درخواست است. در این مرحله پرداخت آنلاین انجام نمی‌شود.
                    </div>
                <?php endif; ?>
                <p class="form-error" data-form-error role="alert" hidden></p>
            </form>
            <?php get_template_part('template-parts/orders/summary', null, ['checkout' => true]); ?>
        </div>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
