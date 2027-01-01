<?php
use JaamStore\Commerce\Orders;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
$page   = $args['page'];
$config = jaam_settings( 'orders' );
get_header(); ?>
<main class="wrap inner-page order-page" id="main">
<?php
get_template_part( 'template-parts/ui/crumbs' );
if ( ! in_array( $page, array( 'tracing', 'account' ), true ) ) :
	?>
<h1><?php the_title(); ?></h1>
<?php endif; ?>
<?php if ( ! function_exists( 'WC' ) ) : ?>
<p><?php esc_html_e( 'فروشگاه در دسترس نیست.', 'jaamstore' ); ?></p>
<?php elseif ( 'account' === $page ) : ?>
	<?php
	$current_user = is_user_logged_in() ? wp_get_current_user() : null;
	$display_name = $current_user ? ( \JaamStore\Meta::populated( $current_user->display_name ) ?? $current_user->user_email ) : '';
	$intro_title  = $current_user ? $display_name : get_the_title();
	$intro_text   = $current_user
		? esc_html__( 'پیشخوان حساب کاربری', 'jaamstore' )
		: esc_html__( 'انتخاب‌ها و درخواست‌های شما در فروشگاه', 'jaamstore' );
	?>
<section class="account-area<?php echo $current_user ? ' is-logged-in' : ''; ?>">
	<div class="account-intro">
		<span><?php echo wp_kses( Icons::get( 'user-round', 28 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		<div class="account-intro-copy">
			<h1><?php echo esc_html( $intro_title ); ?></h1>
			<p><?php echo esc_html( $intro_text ); ?></p>
		</div>
		<?php if ( $current_user ) : ?>
		<a class="account-logout" href="<?php echo esc_url( wp_logout_url( Nav::route( 'my_account' ) ) ); ?>"><?php esc_html_e( 'خروج از حساب', 'jaamstore' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $current_user ) : ?>
	<div class="account-cards">
		<?php
		foreach ( array(
			'wishlist' => array( 'heart', esc_html__( 'علاقه‌مندی‌ها', 'jaamstore' ), esc_html__( 'محصولات ذخیره‌شده', 'jaamstore' ) ),
			'compare'  => array( 'arrow-right-left', esc_html__( 'مقایسه', 'jaamstore' ), esc_html__( 'بررسی کنار هم', 'jaamstore' ) ),
			'cart'     => array( 'shopping-cart', esc_html( jaam_label( 'customer', 'cart' ) ), esc_html__( 'ادامه و ثبت سفارش', 'jaamstore' ) ),
			'tracing'  => array( 'package-check', esc_html( jaam_label( 'customer', 'track' ) ), esc_html__( 'با کد پیگیری', 'jaamstore' ) ),
		) as $key => [$icon, $title, $subtitle] ) :
			?>
		<a href="<?php echo esc_url( Nav::route( $key ) ); ?>">
			<span class="account-card-icon"><?php echo wp_kses( Icons::get( $icon, 20 ), \JaamStore\UI\Icons::allowed() ); ?></span>
			<span class="account-card-copy">
				<strong><?php echo esc_html( $title ); ?></strong>
				<small><?php echo esc_html( $subtitle ); ?></small>
			</span>
			<i class="account-badge" hidden data-count="<?php echo esc_attr( $key ); ?>"></i>
			<span class="account-card-arrow"><?php echo wp_kses( Icons::get( 'chevron-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		</a>
		<?php endforeach; ?>
		<?php JaamStore\Wallet\Account::render_dashboard_card( $current_user->ID ); ?>
	</div>
	<?php endif; ?>
	<?php
	$render_account_orders = null;
	if ( $current_user && ! is_wc_endpoint_url() ) {
		$render_account_orders = static function () {
			$raw_orders = wc_get_orders(
				array(
					'customer_id' => get_current_user_id(),
					'limit'       => 5,
					'orderby'     => 'date',
					'order'       => 'DESC',
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exclude internal wallet top-ups from account dashboard.
						array(
							'key'     => JaamStore\Wallet\TopUp::META_FLAG,
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			$orders     = array();
			if ( is_array( $raw_orders ) ) {
				foreach ( $raw_orders as $candidate ) {
					if ( $candidate instanceof \WC_Order && ! JaamStore\Wallet\TopUp::is_topup_order( $candidate ) ) {
						$orders[] = $candidate;
						if ( count( $orders ) >= 5 ) {
							break;
						}
					}
				}
			}
			if ( ! $orders ) {
				return;
			}
			?>
	<div class="account-orders">
		<div class="account-orders-head">
			<h2><?php echo esc_html( jaam_label( 'customer', 'orders' ) ); ?></h2>
			<a class="all-link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'همه سفارش‌ها', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></a>
		</div>
			<?php
			foreach ( $orders as $order ) :
				$summary = Orders::summary( $order );
				?>
		<a class="account-order-row" href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
			<bdi class="account-order-code" dir="ltr">#<?php echo esc_html( $summary['code'] ); ?></bdi>
				<?php if ( ! empty( $summary['date_jalali'] ) ) : ?>
			<span class="account-order-date"><?php echo esc_html( $summary['date_jalali'] ); ?></span>
			<?php endif; ?>
				<?php if ( ! empty( $summary['postal_code'] ) ) : ?>
			<span class="account-order-postal"><?php esc_html_e( 'پستی:', 'jaamstore' ); ?> <bdi dir="ltr"><?php echo esc_html( $summary['postal_code'] ); ?></bdi></span>
			<?php endif; ?>
				<?php if ( ! empty( $summary['total'] ) ) : ?>
			<span class="account-order-total"><?php echo esc_html( JaamStore\Catalog\Normalizer::fa( number_format( (int) $summary['total'], 0, '', '٬' ) ) ); ?> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
			<?php endif; ?>
			<span class="account-order-status"><?php echo esc_html( $summary['status'] ); ?></span>
			<span class="account-card-arrow"><?php echo wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		</a>
				<?php
			endforeach;
			?>
	</div>
			<?php
		};
		add_action( 'woocommerce_account_dashboard', $render_account_orders );
	}
	?>
	<div class="account-woo">
	<?php
	if ( ! $current_user && \JaamStore\Sms\Settings::sms_login_active() ) {
		get_template_part( 'template-parts/auth/otp-login', null, array( 'redirect' => Nav::route( 'my_account' ) ) );
	} else {
		echo do_shortcode( '[woocommerce_my_account]' );
	}
	?>
	</div>
	<?php
	if ( $render_account_orders ) {
		remove_action( 'woocommerce_account_dashboard', $render_account_orders );
	}
	?>
	<div class="account-support"><?php JaamStore\Navigation\Shell::support_banner(); ?></div>
</section>
	<?php
elseif ( 'tracing' === $page ) :
	$tracking_code = JaamStore\PublicQuery::text( 'code' );
	?>
<section class="tracking-area">
	<div class="tracking-title">
		<div class="empty-symbol"><?php echo wp_kses( Icons::get( 'package-check', 28 ), \JaamStore\UI\Icons::allowed() ); ?></div>
		<h1><?php the_title(); ?></h1>
		<p><?php echo esc_html( $config['tracking'] ); ?></p>
	</div>
	<form class="form-panel" id="tracking" novalidate>
		<label><?php echo esc_html( jaam_label( 'customer', 'tracking_code' ) ); ?>
			<input required name="code" dir="ltr" maxlength="32" autocomplete="off" placeholder="JM123456" value="<?php echo esc_attr( $tracking_code ); ?>">
		</label>
		<label><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
			<input required name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="18" placeholder="09121234567">
		</label>
		<button class="button yellow" type="submit"><?php echo esc_html( jaam_label( 'customer', 'track' ) ), wp_kses( Icons::get( 'arrow-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?></button>
	</form>
	<div class="tracking-result" aria-live="polite" hidden></div>
	<div class="tracking-support"><?php JaamStore\Navigation\Shell::support_banner(); ?></div>
</section>
	<?php
else :
	$is_online       = 'online' === $config['mode'];
	$is_endpoint     = 'checkout' === $page && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
	$is_received     = $is_endpoint && is_wc_endpoint_url( 'order-received' );
	$use_wc_checkout = 'checkout' === $page && ( $is_online || $is_endpoint );
	$step_labels     = ( $use_wc_checkout || $is_online )
		? array( esc_html( jaam_label( 'customer', 'cart' ) ), esc_html__( 'مشخصات تحویل و پرداخت', 'jaamstore' ), esc_html__( 'تکمیل و تشکر از خرید', 'jaamstore' ) )
		: array( esc_html( jaam_label( 'customer', 'cart' ) ), esc_html( jaam_label( 'customer', 'delivery' ) ), esc_html__( 'ثبت درخواست', 'jaamstore' ) );
	$active_step     = 'cart' === $page ? 0 : ( $is_received ? 2 : 1 );
	?>
<ol class="order-steps">
	<?php
	foreach ( $step_labels as $i => $label ) :
		?>
	<li
		<?php
		if ( $i < $active_step ) {
			echo ' class="complete"';
		} elseif ( $i === $active_step ) {
			echo ' aria-current="step"';
		}
		?>
><b><?php echo esc_html( JaamStore\Catalog\Normalizer::fa( (string) ( $i + 1 ) ) ); ?></b><span><?php echo esc_html( $label ); ?></span></li><?php endforeach; ?></ol>
	<?php if ( $is_endpoint ) : ?>
		<div class="jaam-wc-checkout is-endpoint"><?php echo do_shortcode( '[woocommerce_checkout]' ); ?></div>
	<?php elseif ( $is_online && 'checkout' === $page && is_user_logged_in() ) : ?>
		<div class="jaam-wc-checkout">
			<div class="jaam-wc-checkout-bar">
				<a class="back-cart" href="<?php echo esc_url( Nav::route( 'cart' ) ); ?>"><?php echo wp_kses( Icons::get( 'chevron-right', 16 ), Icons::allowed() ); ?><?php echo esc_html( jaam_label( 'customer', 'return_cart' ) ); ?></a>
			</div>
			<?php echo do_shortcode( '[woocommerce_checkout]' ); ?>
		</div>
		<?php
	else :
		woocommerce_output_all_notices();
		?>
		<?php if ( 'cart' === $page ) : ?>
<div data-empty-cart hidden role="status">
			<?php
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				array(
					'icon'        => 'shopping-cart',
					'title'       => esc_html( jaam_label( 'customer', 'empty' ) ),
					'description' => esc_html( jaam_label( 'customer', 'empty_hint' ) ),
					'label'       => esc_html( jaam_label( 'customer', 'store' ) ),
					'url'         => Nav::route( 'shop' ),
				)
			);
			?>
</div>
	<?php endif; ?>
<div class="order-layout" data-order-page="<?php echo esc_attr( $page ); ?>">
		<?php
		if ( 'cart' === $page ) :
			?>
	<section class="cart-card">
		<div class="cart-card-head">
			<span data-cart-head-count><?php esc_html_e( 'کالاهای داخل سبد', 'jaamstore' ); ?></span>
			<button type="button" class="cart-clear-btn" data-clear-cart hidden><?php echo wp_kses( Icons::get( 'trash2', 14 ), Icons::allowed() ); ?><?php esc_html_e( 'خالی کردن', 'jaamstore' ); ?></button>
		</div>
		<div class="cart-items" aria-live="polite"></div>
	</section>
	<?php else : ?>
		<?php if ( ! is_user_logged_in() ) : ?>
			<?php
			$checkout_url = Nav::route( 'checkout' );
			$allow_signup = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
			$auto_pass    = 'no' !== get_option( 'woocommerce_registration_generate_password' );
			?>
<section class="checkout-auth-card account-woo" aria-labelledby="checkout-auth-title">
	<div class="checkout-auth-head">
		<span class="checkout-auth-icon"><?php echo wp_kses( Icons::get( 'user-round', 24 ), Icons::allowed() ); ?></span>
		<div>
			<h2 id="checkout-auth-title"><?php esc_html_e( 'برای ثبت سفارش وارد حساب کاربری شوید', 'jaamstore' ); ?></h2>
			<p><?php esc_html_e( 'با ورود یا عضویت، مشخصات تحویل و کد ملی شما به‌صورت خودکار از حساب کاربری خوانده می‌شود و سفارش در تاریخچه حساب شما ثبت خواهد شد.', 'jaamstore' ); ?></p>
		</div>
	</div>
			<?php if ( \JaamStore\Sms\Settings::sms_login_active() && ! empty( \JaamStore\Sms\Settings::section( 'auth' )['replace_checkout_auth'] ) ) : ?>
				<?php get_template_part( 'template-parts/auth/otp-login', null, array( 'redirect' => $checkout_url ) ); ?>
	<?php else : ?>
			<?php if ( $allow_signup ) : ?>
	<div class="checkout-auth-tabs" role="tablist" aria-label="<?php esc_attr_e( 'ورود یا عضویت', 'jaamstore' ); ?>">
		<button type="button" role="tab" aria-selected="true" aria-controls="checkout-tab-login" data-auth-tab="login"><?php esc_html_e( 'ورود به حساب', 'jaamstore' ); ?></button>
		<button type="button" role="tab" aria-selected="false" aria-controls="checkout-tab-register" data-auth-tab="register"><?php esc_html_e( 'عضویت سریع', 'jaamstore' ); ?></button>
	</div>
			<?php endif; ?>
	<div class="checkout-auth-panel" id="checkout-tab-login" role="tabpanel" data-auth-panel="login">
			<?php
			woocommerce_login_form(
				array(
					'redirect' => $checkout_url,
					'hidden'   => false,
				)
			);
			?>
	</div>
			<?php if ( $allow_signup ) : ?>
	<div class="checkout-auth-panel" id="checkout-tab-register" role="tabpanel" data-auth-panel="register" hidden>
		<form method="post" class="woocommerce-form woocommerce-form-register register" action="<?php echo esc_url( $checkout_url ); ?>" <?php do_action( 'woocommerce_register_form_tag' ); ?>>
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="jaam_reg_email"><?php esc_html_e( 'آدرس ایمیل', 'jaamstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="email" id="jaam_reg_email" autocomplete="email" dir="ltr" required value="<?php echo ! empty( $_POST['email'] ) && is_scalar( $_POST['email'] ) ? esc_attr( sanitize_email( wp_unslash( (string) $_POST['email'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing ?>">
			</p>
				<?php if ( ! $auto_pass ) : ?>
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="jaam_reg_password"><?php esc_html_e( 'گذرواژه', 'jaamstore' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
				<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password" id="jaam_reg_password" autocomplete="new-password" required>
			</p>
				<?php else : ?>
			<p class="checkout-auth-hint"><?php esc_html_e( 'یک لینک برای تعیین رمز عبور جدید به آدرس ایمیل شما ارسال می‌شود و بلافاصله به همین صفحه بازمی‌گردید.', 'jaamstore' ); ?></p>
				<?php endif; ?>
				<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
			<input type="hidden" name="redirect" value="<?php echo esc_url( $checkout_url ); ?>">
			<p class="woocommerce-form-row form-row">
				<button type="submit" class="woocommerce-Button woocommerce-button button woocommerce-form-register__submit" name="register" value="<?php esc_attr_e( 'عضویت', 'jaamstore' ); ?>"><?php esc_html_e( 'عضویت و ادامه ثبت سفارش', 'jaamstore' ); ?></button>
			</p>
		</form>
	</div>
			<?php endif; ?>
	<?php endif; ?>
</section>
		<?php else : ?>
			<?php
			$profile       = Orders::customer_profile( get_current_user_id() );
			$countries_obj = WC()->countries;
			$allowed_ctrs  = $countries_obj ? (array) $countries_obj->get_allowed_countries() : array( 'IR' => __( 'ایران', 'jaamstore' ) );
			$selected_ctr  = isset( $allowed_ctrs[ $profile['country'] ] ) ? $profile['country'] : ( isset( $allowed_ctrs['IR'] ) ? 'IR' : (string) array_key_first( $allowed_ctrs ) );
			$states_map    = array();
			if ( $countries_obj ) {
				foreach ( array_unique( array( 'IR', $selected_ctr ) ) as $code ) {
					$list = $countries_obj->get_states( $code );
					if ( is_array( $list ) && $list ) {
						$states_map[ $code ] = $list;
					}
				}
			}
			$current_states = $states_map[ $selected_ctr ] ?? array();
			?>
<form id="inquiry" class="form-panel" novalidate data-states="<?php echo esc_attr( wp_json_encode( $states_map, JSON_UNESCAPED_UNICODE ) ); ?>">
	<div class="form-head">
		<h2><?php echo esc_html( jaam_label( 'customer', 'delivery' ) ); ?></h2>
		<a class="form-account-link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-address' ) ); ?>"><?php esc_html_e( 'ویرایش نشانی در حساب کاربری', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'chevron-left', 14 ), Icons::allowed() ); ?></a>
	</div>
	<p class="buyer-prefill-note"><?php echo wp_kses( Icons::get( 'info', 16 ), Icons::allowed() ); ?><span><?php esc_html_e( 'اطلاعات حساب کاربری شما به‌صورت خودکار جایگذاری شده و پس از ثبت سفارش در پروفایل شما ذخیره می‌ماند.', 'jaamstore' ); ?></span></p>
	<h3 class="form-section-title"><?php echo wp_kses( Icons::get( 'user-round', 16 ), Icons::allowed() ); ?><?php esc_html_e( 'اطلاعات خریدار', 'jaamstore' ); ?></h3>
	<div class="form-grid">
		<label><span class="field-label"><?php esc_html_e( 'نام', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required autocomplete="given-name" minlength="2" maxlength="80" name="first_name" value="<?php echo esc_attr( $profile['first_name'] ); ?>">
		</label>
		<label><span class="field-label"><?php esc_html_e( 'نام خانوادگی', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required autocomplete="family-name" minlength="2" maxlength="80" name="last_name" value="<?php echo esc_attr( $profile['last_name'] ); ?>">
		</label>
		<label><span class="field-label"><?php esc_html_e( 'کد ملی', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required type="text" inputmode="numeric" dir="ltr" name="national_code" maxlength="10" placeholder="0123456789" value="<?php echo esc_attr( $profile['national_code'] ); ?>">
			<small class="field-hint"><?php esc_html_e( '۱۰ رقم بدون خط تیره (روی سفارش درج می‌شود)', 'jaamstore' ); ?></small>
		</label>
		<label><span class="field-label"><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required type="tel" inputmode="tel" autocomplete="tel" dir="ltr" name="mobile" maxlength="14" placeholder="09121234567" value="<?php echo esc_attr( $profile['mobile'] ); ?>">
		</label>
		<label><span class="field-label"><?php esc_html_e( 'آدرس ایمیل', 'jaamstore' ); ?></span>
			<input type="email" autocomplete="email" dir="ltr" name="email" maxlength="120" placeholder="name@example.com" value="<?php echo esc_attr( $profile['email'] ); ?>">
		</label>
		<label><span class="field-label"><?php esc_html_e( 'نام شرکت / سازمان (اختیاری)', 'jaamstore' ); ?></span>
			<input type="text" autocomplete="organization" name="company" maxlength="120" value="<?php echo esc_attr( $profile['company'] ); ?>">
		</label>
	</div>
	<h3 class="form-section-title"><?php echo wp_kses( Icons::get( 'map-pin', 16 ), Icons::allowed() ); ?><?php esc_html_e( 'نشانی تحویل', 'jaamstore' ); ?></h3>
	<div class="form-grid">
		<label><span class="field-label"><?php esc_html_e( 'کشور', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<select required autocomplete="country" name="country">
				<?php foreach ( $allowed_ctrs as $ctr_code => $ctr_name ) : ?>
				<option value="<?php echo esc_attr( (string) $ctr_code ); ?>" <?php selected( $selected_ctr, $ctr_code ); ?>><?php echo esc_html( (string) $ctr_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span class="field-label"><?php esc_html_e( 'استان', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<span data-state-wrap>
				<?php if ( $current_states ) : ?>
				<select required autocomplete="address-level1" name="state">
					<option value=""><?php esc_html_e( 'انتخاب استان…', 'jaamstore' ); ?></option>
					<?php foreach ( $current_states as $st_code => $st_name ) : ?>
					<option value="<?php echo esc_attr( (string) $st_code ); ?>" <?php selected( $profile['state'], $st_code ); ?>><?php echo esc_html( (string) $st_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php else : ?>
				<input required type="text" autocomplete="address-level1" name="state" maxlength="100" value="<?php echo esc_attr( $profile['state'] ); ?>">
				<?php endif; ?>
			</span>
		</label>
		<label><span class="field-label"><?php esc_html_e( 'شهر', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required type="text" autocomplete="address-level2" minlength="2" maxlength="100" name="city" value="<?php echo esc_attr( $profile['city'] ); ?>">
		</label>
		<label><span class="field-label"><?php esc_html_e( 'کد پستی', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required type="text" inputmode="numeric" autocomplete="postal-code" dir="ltr" name="postcode" maxlength="16" placeholder="1234567890" value="<?php echo esc_attr( $profile['postcode'] ); ?>">
		</label>
		<label class="full-field"><span class="field-label"><?php esc_html_e( 'نشانی کامل (خیابان، کوچه، پلاک)', 'jaamstore' ); ?> <span class="req" aria-hidden="true">*</span></span>
			<input required type="text" autocomplete="address-line1" minlength="8" maxlength="400" name="address_1" value="<?php echo esc_attr( $profile['address_1'] ); ?>">
		</label>
		<label class="full-field"><span class="field-label"><?php esc_html_e( 'واحد، طبقه، زنگ یا جزئیات تکمیلی (اختیاری)', 'jaamstore' ); ?></span>
			<input type="text" autocomplete="address-line2" maxlength="200" name="address_2" value="<?php echo esc_attr( $profile['address_2'] ); ?>">
		</label>
		<label class="full-field"><span class="field-label"><?php esc_html_e( 'یادداشت سفارش (اختیاری)', 'jaamstore' ); ?></span>
			<textarea name="note" maxlength="500" placeholder="<?php esc_attr_e( 'زمان تحویل دلخواه یا توضیحات ویژه…', 'jaamstore' ); ?>"></textarea>
		</label>
	</div>
	<p class="form-error" role="alert" data-form-error hidden></p>
	<button class="button yellow checkout-submit-btn" type="submit" disabled><?php echo esc_html( jaam_label( 'customer', 'submit' ) ); ?><?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></button>
</form>
		<?php endif; ?>
	<?php endif; ?>
<aside class="summary-wrap"><div class="summary-box"><div class="summary-head"><h2><?php echo esc_html( jaam_label( 'customer', 'summary' ) ); ?></h2><span class="summary-count" data-cart-summary-count hidden></span></div><div class="summary-body"><div data-total></div><p class="summary-note"><?php echo esc_html( $config['shipping'] ); ?></p><p class="summary-note"><?php echo esc_html( $config['guide'] ); ?></p>
		<?php
		if ( 'cart' === $page ) :
			?>
			<a hidden class="button yellow summary-cta" data-next href="<?php echo esc_url( Nav::route( 'checkout' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'checkout' ) ); ?><?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a>
			<?php
	else :
		?>
		<a class="back-cart" href="<?php echo esc_url( Nav::route( 'cart' ) ); ?>"><?php echo wp_kses( Icons::get( 'chevron-right', 16 ), Icons::allowed() ); ?><?php echo esc_html( jaam_label( 'customer', 'return_cart' ) ); ?></a><?php endif; ?></div></div></aside></div>
		<?php if ( ! $is_online ) : ?>
<div class="success-box" hidden><?php echo wp_kses( Icons::get( 'circle-check-big', 42 ), Icons::allowed() ); ?><h2><?php echo esc_html( $config['success'] ); ?></h2><div class="code-box"><bdi dir="ltr"></bdi><button type="button"><?php echo esc_html( jaam_label( 'customer', 'copy' ) ); ?></button></div><dl class="success-meta" data-success-meta hidden></dl><a class="button yellow" href="<?php echo esc_url( Nav::route( 'tracing' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'track' ) ); ?><?php echo wp_kses( Icons::get( 'arrow-left', 16 ), Icons::allowed() ); ?></a></div>
		<?php endif; ?>
		<?php
	endif;
endif;
?>
</main><?php get_footer(); ?>
