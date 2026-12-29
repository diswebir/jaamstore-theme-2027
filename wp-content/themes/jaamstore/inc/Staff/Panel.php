<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** Separate from portable theme settings: credentials are never in the export. */
final class Panel {
	public static function menu(): void {
		if ( ! Approval::allowed() ) {
			return;
		}
		$title = __( 'مدیریت کارمندان', 'jaamstore' );
		add_menu_page( $title, $title, 'manage_options', 'jaam-staff', array( self::class, 'render' ), 'dashicons-groups', 59 );
	}

	public static function assets( string $hook ): void {
		if ( 'toplevel_page_jaam-staff' !== $hook || ! Approval::allowed() ) {
			return;
		}
		$font = get_theme_file_path( 'assets/css/fonts.css' );
		$css  = get_theme_file_path( 'assets/css/admin-panel.css' );
		wp_enqueue_style( 'jaam-staff-admin-fonts', get_theme_file_uri( 'assets/css/fonts.css' ), array(), file_exists( $font ) ? (string) filemtime( $font ) : null );
		wp_enqueue_style( 'jaam-staff-admin', get_theme_file_uri( 'assets/css/admin-panel.css' ), array( 'jaam-staff-admin-fonts' ), file_exists( $css ) ? (string) filemtime( $css ) : null );
	}

	public static function save(): void {
		if ( ! Approval::allowed() ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز', 'jaamstore' ) );
		}
		check_admin_referer( 'jaam_staff' );
		$raw_token = filter_var( wp_unslash( $_POST['token'] ?? '' ), FILTER_UNSAFE_RAW );
		$raw_ids   = filter_var( wp_unslash( $_POST['ids'] ?? '' ), FILTER_UNSAFE_RAW );
		if ( ! is_string( $raw_token ) || ! is_string( $raw_ids ) ) {
			wp_die( esc_html__( 'توکن یا شناسه گفت‌وگو معتبر نیست.', 'jaamstore' ) );
		}
		$token = sanitize_text_field( $raw_token );
		$ids   = array_values( array_unique( (array) preg_split( '/[\\s,،]+/u', sanitize_textarea_field( $raw_ids ), -1, PREG_SPLIT_NO_EMPTY ) ) );
		if ( count( $ids ) > 20 || array_filter( $ids, static fn( $id )=> ! preg_match( '/^-?[1-9][0-9]{0,19}$/D', $id ) ) || ( $token && ! preg_match( '/^[A-Za-z0-9:_-]{10,200}$/D', $token ) ) ) {
			wp_die( esc_html__( 'توکن یا شناسه گفت‌وگو معتبر نیست.', 'jaamstore' ) );
		}
		$raw_days = filter_var( wp_unslash( $_POST['days'] ?? '90' ), FILTER_UNSAFE_RAW );
		$raw_hour = filter_var( wp_unslash( $_POST['hour'] ?? '8' ), FILTER_UNSAFE_RAW );
		$days     = is_string( $raw_days ) && preg_match( '/^\\d{1,3}$/D', $raw_days ) ? (int) $raw_days : 90;
		$hour     = is_string( $raw_hour ) && preg_match( '/^\\d{1,2}$/D', $raw_hour ) ? min( 23, (int) $raw_hour ) : 8;
		$s        = array(
			'ids'  => $ids,
			'hour' => $hour,
			'days' => in_array( $days, array( 30, 90, 180, 365 ), true ) ? $days : 90,
		);
		foreach ( array( 'daily', 'purchase', 'pending' ) as $key ) {
			$value     = filter_var( wp_unslash( $_POST[ $key ] ?? '' ), FILTER_UNSAFE_RAW );
			$s[ $key ] = in_array( $value, array( 'on', '1' ), true );
		}
		$old          = Bale::settings();
		$remove_value = filter_var( wp_unslash( $_POST['remove_secret'] ?? '' ), FILTER_UNSAFE_RAW );
		$remove       = in_array( $remove_value, array( 'on', '1' ), true ) && ! defined( 'JAAM_BALE_TOKEN' );
		$replace      = '' !== $token && ! defined( 'JAAM_BALE_TOKEN' ) && Bale::token() !== $token;
		$changed      = array();
		foreach ( $s as $key => $value ) {
			if ( $old[ $key ] !== $value ) {
				$changed[] = $key;
			}
		}
		if ( $remove || $replace ) {
			$changed[] = $remove ? 'حذف توکن' : 'تعویض توکن';
		}
		if ( $changed ) {
			Guard::require_notice( 'تنظیمات بله: ' . implode( '، ', $changed ) );
		}
		if ( $remove ) {
			delete_option( 'jaam_bale_secret' );
		} elseif ( $token && ! defined( 'JAAM_BALE_TOKEN' ) ) {
			update_option( 'jaam_bale_secret', $token, false );
		}
		update_option( 'jaam_staff_settings', $s, false );
		Audit::log( 'تنظیم اتصال بله', 'settings' );
		$result    = 'saved';
		$test_mode = filter_var( wp_unslash( $_POST['test'] ?? '' ), FILTER_UNSAFE_RAW );
		if ( '1' === $test_mode ) {
			$result = $ids && Bale::send( $ids[0], 'پیام آزمایشی مدیریت کارمندان' ) ? 'ok' : 'failed';
		}
		wp_safe_redirect( admin_url( 'admin.php?page=jaam-staff&result=' . $result ) );
		exit;
	}

	public static function render(): void {
		global $wpdb;
		if ( ! Approval::allowed() ) {
			return;
		}
		$s           = Bale::settings();
		$actor       = absint( filter_input( INPUT_GET, 'actor', FILTER_VALIDATE_INT ) );
		$object      = absint( filter_input( INPUT_GET, 'object', FILTER_VALIDATE_INT ) );
		$page        = max( 1, absint( filter_input( INPUT_GET, 'paged', FILTER_VALIDATE_INT ) ) );
		$kind        = sanitize_key( (string) filter_input( INPUT_GET, 'kind' ) );
		$hide_views  = '1' === (string) filter_input( INPUT_GET, 'hide_views' );
		$date        = (string) filter_input( INPUT_GET, 'day', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^\d{4}-\d{2}-\d{2}$/D' ) ) );
		$candidate   = $date ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;
		$day         = $candidate && $candidate->format( 'Y-m-d' ) === $date ? $candidate : null;
		$date        = $day ? $date : '';
		$start       = $day ? $day->getTimestamp() : 0;
		$end         = $day ? $day->modify( '+1 day' )->getTimestamp() : time() + 1;
		$skip_screen = $hide_views && '' === $kind ? 1 : 0;
		$rows        = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}jaam_staff WHERE stamp >= %d AND stamp < %d AND (%d=0 OR actor=%d) AND (%d=0 OR target=%d) AND (%s='' OR kind=%s) AND (%d=0 OR kind<>'screen') ORDER BY id DESC LIMIT 51 OFFSET %d", $start, $end, $actor, $actor, $object, $object, $kind, $kind, $skip_screen, 50 * ( $page - 1 ) ) );
		$rows        = is_array( $rows ) ? $rows : array();
		$actor_ids   = array_values( array_unique( array_filter( array_map( static fn( $r ): int => (int) $r->actor, $rows ) ) ) );
		if ( $actor_ids ) {
			cache_users( $actor_ids );
		}
		$has_plugin = false;
		foreach ( $rows as $r ) {
			if ( 'plugin' === $r->kind ) {
				$has_plugin = true;
				break;
			}
		}
		$alerts       = array(
			'saved'  => 'تنظیمات ذخیره شد.',
			'ok'     => 'ارسال آزمایشی موفق بود.',
			'failed' => 'ارسال آزمایشی ناموفق بود؛ توکن، شناسه و دسترسی شبکه را بررسی کنید.',
		);
		$result       = sanitize_key( (string) filter_input( INPUT_GET, 'result' ) );
		$token        = Bale::token();
		$token_valid  = 1 === preg_match( '/^[A-Za-z0-9:_-]{10,200}$/D', $token );
		$token_status = $token_valid ? 'ثبت شده' : ( $token ? 'نامعتبر' : 'ثبت نشده' );
		$deliveries   = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}jaam_delivery ORDER BY id DESC LIMIT 15" );
		$deliveries   = is_array( $deliveries ) ? $deliveries : array();
		$kind_meta    = self::kind_meta();
		$base_url     = admin_url( 'admin.php?page=jaam-staff' );
		$plugin_names = $has_plugin ? self::plugin_names() : array();
		$role_labels  = array(
			'administrator' => 'مدیر کل',
			'shop_manager'  => 'مدیر فروشگاه',
			'editor'        => 'ویرایشگر',
			'author'        => 'نویسنده',
			'contributor'   => 'مشارکت‌کننده',
			'subscriber'    => 'مشترک',
			'customer'      => 'مشتری',
		);
		$quick_tabs   = array(
			'all'      => array(
				'label'  => 'همهٔ فعالیت‌ها',
				'url'    => $base_url,
				'active' => '' === $kind && ! $hide_views,
			),
			'actions'  => array(
				'label'  => 'فقط تغییرات مهم (بدون بازدیدها)',
				'url'    => add_query_arg( array( 'hide_views' => '1' ), $base_url ),
				'active' => '' === $kind && $hide_views,
			),
			'product'  => array(
				'label'  => 'محصولات',
				'url'    => add_query_arg( array( 'kind' => 'product' ), $base_url ),
				'active' => 'product' === $kind,
			),
			'order'    => array(
				'label'  => 'سفارش‌ها',
				'url'    => add_query_arg( array( 'kind' => 'shop_order' ), $base_url ),
				'active' => 'shop_order' === $kind,
			),
			'settings' => array(
				'label'  => 'تنظیمات',
				'url'    => add_query_arg( array( 'kind' => 'settings' ), $base_url ),
				'active' => 'settings' === $kind,
			),
			'security' => array(
				'label'  => 'امنیت',
				'url'    => add_query_arg( array( 'kind' => 'security' ), $base_url ),
				'active' => 'security' === $kind,
			),
		);
		?>
		<div class="wrap jaam-staff-panel" dir="rtl">
			<header class="jaam-staff-hero">
				<div><span class="jaam-staff-kicker">JAAM / TEAM OPERATIONS</span><h1><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e( 'مدیریت کارمندان', 'jaamstore' ); ?></h1><p>فعالیت حساب‌های دارای دسترسی مدیریتی، ویرایش و فروشگاه از زمان فعال بودن قالب ثبت می‌شود. کارکنان را از سیاست ثبت و نگهداری رویدادها مطلع کنید. باز کردن صفحه با ذخیره یا تکمیل تغییر یکسان نیست.</p></div>
				<div class="jaam-staff-summary" aria-label="وضعیت سامانه">
					<article><span>وضعیت توکن بله</span><strong class="<?php echo $token_valid ? 'is-ready' : 'is-missing'; ?>"><?php echo esc_html( $token_status ); ?></strong></article>
					<article><span>گیرندگان گزارش</span><strong><?php echo esc_html( (string) count( $s['ids'] ) ); ?> نفر</strong></article>
					<article><span>رویدادهای این صفحه</span><strong><?php echo esc_html( (string) min( 50, count( $rows ) ) ); ?> ردیف</strong></article>
				</div>
			</header>
			<?php if ( isset( $alerts[ $result ] ) ) : ?>
				<div class="notice notice-info jaam-staff-notice"><p><?php echo esc_html( $alerts[ $result ] ); ?></p></div>
			<?php endif; ?>
			<details class="jaam-staff-card" open>
				<summary>
					<div class="jaam-card-heading">
						<strong>تنظیمات ربات بله و گزارش روزانه</strong>
						<span>مدیریت اتصال ربات، اعلان‌های سفارش و زمان‌بندی گزارش</span>
					</div>
					<span class="jaam-token-state <?php echo $token_valid ? 'is-ready' : 'is-missing'; ?>"><?php echo esc_html( $token_status ); ?></span>
				</summary>
				<div class="jaam-staff-card-body">
					<div class="jaam-staff-callout is-warn" role="note">
						<span class="dashicons dashicons-shield" aria-hidden="true"></span>
						<div>
							<strong>حفاظت از تغییرات حساس</strong>
							<p>پس از ثبت توکن و گیرندگان، تغییر رمز مدیر، اعطای نقش مدیریتی و ویرایش تنظیمات بله به ارسال موفق هشدار برای همهٔ گیرندگان قبلی وابسته می‌شود. پیش از فعال‌سازی، دسترسی سرور برای بازیابی را بررسی کنید.</p>
						</div>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'jaam_staff' ); ?>
						<input type="hidden" name="action" value="jaam_staff">
						<div class="jaam-staff-groups">
							<fieldset class="jaam-staff-group">
								<legend><span class="dashicons dashicons-admin-network" aria-hidden="true"></span> اتصال ربات و گیرندگان</legend>
								<div class="jaam-staff-form">
									<?php if ( ! defined( 'JAAM_BALE_TOKEN' ) ) : ?>
										<div class="jaam-staff-field">
											<label for="jaam-bale-token">توکن ربات بله</label>
											<input id="jaam-bale-token" type="password" name="token" dir="ltr" autocomplete="new-password" placeholder="برای حفظ توکن فعلی خالی بگذارید">
											<small>برای امنیت بیشتر می‌توانید ثابت <code>JAAM_BALE_TOKEN</code> را در <code>wp-config.php</code> تعریف کنید. در غیر این صورت توکن فقط در پایگاه داده می‌ماند و در خروجی تنظیمات قالب قرار نمی‌گیرد.</small>
										</div>
										<div class="jaam-staff-field jaam-staff-token-side">
											<span class="jaam-staff-mini-label">وضعیت فعلی اتصال</span>
											<div class="jaam-token-box">
												<span class="jaam-token-state <?php echo $token_valid ? 'is-ready' : 'is-missing'; ?>">وضعیت توکن: <?php echo esc_html( $token_status ); ?></span>
												<label class="jaam-staff-check is-danger"><input type="checkbox" name="remove_secret"><span>حذف توکن ذخیره‌شده از پایگاه داده</span></label>
											</div>
										</div>
									<?php else : ?>
										<div class="jaam-staff-field jaam-staff-span">
											<span class="jaam-token-state <?php echo $token_valid ? 'is-ready' : 'is-missing'; ?>">وضعیت توکن: <?php echo esc_html( $token_status ); ?> (تعریف‌شده در wp-config.php)</span>
										</div>
									<?php endif; ?>
									<label class="jaam-staff-field jaam-staff-span">
										شناسهٔ عددی گفت‌وگوی مدیران بله
										<textarea rows="3" name="ids" dir="ltr" spellcheck="false" placeholder="نمونه:&#10;1234567890&#10;9876543210"><?php echo esc_textarea( implode( "\n", $s['ids'] ) ); ?></textarea>
										<small>هر خط یک شناسه عددی (حداکثر ۲۰ نفر). پیش از ثبت، هر مدیر باید یک‌بار ربات را در بله استارت (Start) کند.</small>
									</label>
								</div>
							</fieldset>

							<fieldset class="jaam-staff-group">
								<legend><span class="dashicons dashicons-bell" aria-hidden="true"></span> نوع اعلان‌ها و گزارش‌ها</legend>
								<div class="jaam-staff-checks">
									<?php
									foreach ( array(
										'daily'    => array( 'گزارش روزانه کارمندان', 'خلاصهٔ فعالیت دیروز؛ یک پیام برای هر مدیر' ),
										'purchase' => array( 'اعلان خرید جدید', 'اعلان سفارش هنگام پردازش یا تکمیل' ),
										'pending'  => array( 'اعلان سفارش در انتظار', 'اعلان سفارش در انتظار تماس یا بررسی' ),
									) as $key => list( $check_title, $check_desc ) ) :
										?>
										<label class="jaam-staff-check">
											<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" <?php checked( $s[ $key ] ); ?>>
											<span class="jaam-staff-check-copy"><strong><?php echo esc_html( $check_title ); ?></strong><small><?php echo esc_html( $check_desc ); ?></small></span>
										</label>
									<?php endforeach; ?>
								</div>
							</fieldset>

							<fieldset class="jaam-staff-group">
								<legend><span class="dashicons dashicons-clock" aria-hidden="true"></span> زمان‌بندی و نگهداری سوابق</legend>
								<div class="jaam-staff-form">
									<label class="jaam-staff-field">ساعت ارسال گزارش روزانه<input type="number" min="0" max="23" name="hour" value="<?php echo (int) $s['hour']; ?>"><small>عددی بین ۰ تا ۲۳ به وقت منطقهٔ زمانی سایت</small></label>
									<label class="jaam-staff-field">مدت نگهداری سوابق<select name="days">
									<?php
									foreach ( array(
										30  => '۳۰ روز (۱ ماه)',
										90  => '۹۰ روز (۳ ماه — پیشنهادی)',
										180 => '۱۸۰ روز (۶ ماه)',
										365 => '۳۶۵ روز (۱ سال)',
									) as $days => $days_label ) :
										?>
										<option value="<?php echo (int) $days; ?>" <?php selected( $s['days'], $days ); ?>><?php echo esc_html( $days_label ); ?></option><?php endforeach; ?></select><small>گزارش‌های قدیمی‌تر به‌صورت خودکار پاک می‌شوند.</small></label>
								</div>
								<p class="jaam-staff-hint"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span> ارسال از طریق زمان‌بند وردپرس انجام می‌شود. در سایت‌های کم‌ترافیک برای اجرای دقیق و منظم، کرون سرور تنظیم کنید. همهٔ گیرندگان، گزارش‌های فعال را دریافت می‌کنند.</p>
							</fieldset>
						</div>
						<div class="jaam-staff-actions">
							<button class="button button-primary" type="submit"><span class="dashicons dashicons-saved" aria-hidden="true"></span> ذخیره تنظیمات</button>
							<button class="button" name="test" value="1" type="submit"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span> ذخیره و تست برای اولین مدیر</button>
						</div>
					</form>
					<div class="jaam-delivery-block">
						<h3 class="jaam-staff-section-title">آخرین وضعیت ارسال‌ها</h3>
						<?php if ( $deliveries ) : ?>
							<div class="jaam-delivery-list">
							<?php foreach ( $deliveries as $job ) : ?>
								<?php
								$state_cls = $job->sent ? 'is-sent' : ( $job->tries >= 5 ? 'is-failed' : 'is-queued' );
								$state_txt = $job->sent ? 'ارسال شد • ' . \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d H:i', (int) $job->sent ) : ( $job->tries >= 5 ? 'ناموفق' : 'در صف' ) . ' • تلاش: ' . $job->tries;
								?>
								<article class="jaam-delivery-item">
									<div><strong><?php echo esc_html( self::format_delivery_ref( (string) $job->ref ) ); ?></strong><small>گیرنده: <span dir="ltr">…<?php echo esc_html( substr( (string) $job->recipient, -4 ) ); ?></span></small></div>
									<span class="jaam-delivery-badge <?php echo esc_attr( $state_cls ); ?>"><?php echo esc_html( $state_txt ); ?></span>
								</article>
							<?php endforeach; ?>
							</div>
						<?php else : ?>
							<div class="jaam-delivery-empty">
								<span class="dashicons dashicons-clock" aria-hidden="true"></span>
								<div><strong>هنوز گزارشی در صف ارسال نیست</strong><small>پس از ثبت توکن و فعال‌سازی اعلان‌ها، وضعیت ارسال هر سفارش یا گزارش روزانه در این بخش نمایش داده می‌شود.</small></div>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</details>
			<div class="jaam-owner-tools"><?php Owner::sessions(); ?></div>
			<div class="jaam-log-head">
				<div>
					<h2 class="jaam-staff-section-title">دفتر فعالیت‌ها</h2>
					<p>تمام اقدام‌های مدیران و کارکنان با زبان ساده؛ برای تمرکز روی تغییرات واقعی، گزینهٔ «فقط تغییرات مهم» را انتخاب کنید.</p>
				</div>
				<nav class="jaam-quick-filters" aria-label="فیلتر سریع فعالیت‌ها">
					<?php foreach ( $quick_tabs as $tab ) : ?>
						<a href="<?php echo esc_url( $tab['url'] ); ?>" class="<?php echo $tab['active'] ? 'is-active' : ''; ?>"><?php echo esc_html( $tab['label'] ); ?></a>
					<?php endforeach; ?>
				</nav>
			</div>
			<form class="jaam-staff-filter" method="get">
				<input type="hidden" name="page" value="jaam-staff">
				<?php if ( $hide_views && '' === $kind ) : ?>
					<input type="hidden" name="hide_views" value="1">
				<?php endif; ?>
				<label>شناسهٔ کارمند<input type="number" name="actor" placeholder="همهٔ کارکنان" value="<?php echo esc_attr( (string) ( $actor ? $actor : '' ) ); ?>"></label>
				<label>شناسهٔ محصول یا سفارش<input type="number" name="object" placeholder="همهٔ موارد" value="<?php echo esc_attr( (string) ( $object ? $object : '' ) ); ?>"></label>
				<label>نوع فعالیت<select name="kind"><option value="">همهٔ بخش‌ها</option>
				<?php foreach ( $kind_meta as $key => $meta ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $kind, $key ); ?>><?php echo esc_html( $meta['label'] ); ?></option>
				<?php endforeach; ?></select></label>
				<label>روز<input type="date" name="day" value="<?php echo esc_attr( $date ); ?>"></label>
				<button class="button button-primary" type="submit">فیلتر سوابق</button>
				<a class="button jaam-filter-reset" href="<?php echo esc_url( $base_url ); ?>">پاک‌کردن فیلتر</a>
			</form>
			<div class="jaam-table-wrap"><table class="widefat jaam-staff-table"><thead><tr><th>زمان</th><th>کارمند</th><th>چه کاری انجام شده؟</th><th>بخش</th><th>جزئیات</th></tr></thead><tbody>
			<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
				<?php
				$user        = get_userdata( (int) $row->actor );
				$display     = $user ? $user->display_name : 'حساب حذف شده';
				$first_role  = $user && ! empty( $user->roles ) ? (string) reset( $user->roles ) : '';
				$role_name   = $role_labels[ $first_role ] ?? '';
				$k_info      = $kind_meta[ $row->kind ] ?? array(
					'label' => (string) $row->kind,
					'tone'  => 'muted',
				);
				$event_tone  = self::event_tone( (string) $row->event );
				$friendly    = self::human_detail( (string) $row->kind, (string) $row->detail, (int) $row->target, $plugin_names );
				$is_quiet    = 'screen' === $row->kind;
				$avatar_char = 1 === preg_match( '/^./u', $display, $avatar_match ) ? $avatar_match[0] : '';
				$actor_url   = add_query_arg( array( 'actor' => (int) $row->actor ), $base_url );
				$target_url  = $row->target ? add_query_arg( array( 'object' => (int) $row->target ), $base_url ) : '';
				?>
				<tr class="<?php echo $is_quiet ? 'is-quiet' : 'is-action'; ?>">
					<td class="jaam-col-time">
						<strong><?php echo esc_html( self::relative_time( (int) $row->stamp ) ); ?></strong>
						<small dir="ltr"><?php echo esc_html( \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d • H:i', (int) $row->stamp ) ); ?></small>
					</td>
					<td class="jaam-col-actor">
						<a href="<?php echo esc_url( $actor_url ); ?>" class="jaam-actor-chip" title="فیلتر فعالیت‌های این کاربر">
							<span class="jaam-actor-avatar" aria-hidden="true"><?php echo 1 === preg_match( '/^[\d۰-۹٠-٩]/u', $display ) ? '<span class="dashicons dashicons-admin-users"></span>' : esc_html( $avatar_char ); ?></span>
							<span class="jaam-actor-copy">
								<strong><?php echo esc_html( $display ); ?></strong>
								<small><?php echo esc_html( ( $role_name ? $role_name . ' • ' : '' ) . 'شناسه #' . $row->actor ); ?></small>
							</span>
						</a>
					</td>
					<td class="jaam-col-event">
						<span class="jaam-event-pill is-<?php echo esc_attr( $event_tone ); ?>"><?php echo esc_html( (string) $row->event ); ?></span>
					</td>
					<td class="jaam-col-kind">
						<span class="jaam-kind-pill is-<?php echo esc_attr( $k_info['tone'] ); ?>"><?php echo esc_html( $k_info['label'] ); ?></span>
						<?php if ( $target_url ) : ?>
							<a class="jaam-target-id" href="<?php echo esc_url( $target_url ); ?>" title="فیلتر سوابق مربوط به این مورد">#<?php echo esc_html( (string) $row->target ); ?></a>
						<?php endif; ?>
					</td>
					<td class="jaam-col-detail"<?php echo $friendly['raw'] && $friendly['raw'] !== $friendly['text'] ? ' title="' . esc_attr( $friendly['raw'] ) . '"' : ''; ?>>
						<span class="jaam-detail-main"><?php echo esc_html( $friendly['text'] ); ?></span>
						<?php if ( $friendly['sub'] ) : ?>
							<small class="jaam-detail-sub"><?php echo esc_html( $friendly['sub'] ); ?></small>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5" class="jaam-log-empty"><strong>رویدادی با این فیلتر پیدا نشد</strong><small>می‌توانید فیلترها را پاک کنید تا همهٔ فعالیت‌های ثبت‌شده نمایش داده شوند.</small><a class="button" href="<?php echo esc_url( $base_url ); ?>">نمایش همهٔ فعالیت‌ها</a></td></tr>
			<?php endif; ?>
			</tbody></table></div>
			<div class="jaam-staff-pager">
				<?php
				if ( $page > 1 ) :
					?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page - 1 ) ); ?>">رویدادهای جدیدتر</a><?php endif; ?>
				<?php
				if ( count( $rows ) > 50 ) :
					?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page + 1 ) ); ?>">رویدادهای قدیمی‌تر</a><?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Map internal audit object kinds to readable Persian labels and badge tones.
	 *
	 * @return array<string,array{label:string,tone:string}>
	 */
	private static function kind_meta(): array {
		return array(
			'product'           => array(
				'label' => 'محصول',
				'tone'  => 'blue',
			),
			'product_variation' => array(
				'label' => 'تنوع محصول',
				'tone'  => 'indigo',
			),
			'shop_order'        => array(
				'label' => 'سفارش',
				'tone'  => 'green',
			),
			'user'              => array(
				'label' => 'حساب کاربری',
				'tone'  => 'teal',
			),
			'screen'            => array(
				'label' => 'بازدید صفحه',
				'tone'  => 'muted',
			),
			'settings'          => array(
				'label' => 'تنظیمات سایت',
				'tone'  => 'amber',
			),
			'post'              => array(
				'label' => 'نوشته',
				'tone'  => 'slate',
			),
			'page'              => array(
				'label' => 'برگه',
				'tone'  => 'slate',
			),
			'term'              => array(
				'label' => 'دسته‌بندی / ویژگی',
				'tone'  => 'purple',
			),
			'security'          => array(
				'label' => 'امنیت و دسترسی',
				'tone'  => 'red',
			),
			'plugin'            => array(
				'label' => 'افزونه',
				'tone'  => 'orange',
			),
		);
	}

	/** Assign a semantic color tone to an audit action label. */
	private static function event_tone( string $event ): string {
		if ( in_array( $event, array( 'ورود', 'ایجاد', 'ثبت سفارش', 'فعال‌سازی افزونه', 'بازیابی سفارش', 'ایجاد کاربر', 'ایجاد مقدار' ), true ) ) {
			return 'ok';
		}
		if ( in_array( $event, array( 'حذف دائمی', 'حذف سفارش', 'حذف کاربر', 'حذف افزونه', 'غیرفعال‌سازی افزونه', 'بازپرداخت', 'تغییر نقش', 'افزودن نقش', 'حذف نقش', 'خاتمه نشست‌ها', 'انتقال به زباله‌دان', 'حذف مقدار' ), true ) ) {
			return 'danger';
		}
		if ( in_array( $event, array( 'تغییر تنظیمات', 'تنظیم اتصال بله', 'ذخیره', 'ذخیره سفارش', 'درخواست تغییر', 'تغییر وضعیت', 'ویرایش کاربر', 'ویرایش مقدار', 'تاریخچه نقش' ), true ) ) {
			return 'info';
		}
		return 'muted';
	}

	/** Convert a UNIX timestamp into concise Persian relative wording. */
	private static function relative_time( int $stamp ): string {
		$diff = time() - $stamp;
		if ( $diff < 60 && $diff >= 0 ) {
			return 'چند لحظه پیش';
		}
		if ( $diff < 3600 && $diff >= 0 ) {
			return sprintf( '%d دقیقه پیش', (int) floor( $diff / 60 ) );
		}
		$today = current_datetime()->format( 'Y-m-d' );
		$day   = (string) wp_date( 'Y-m-d', $stamp );
		if ( $day === $today ) {
			return 'امروز، ' . (string) wp_date( 'H:i', $stamp );
		}
		$yesterday = current_datetime()->modify( '-1 day' )->format( 'Y-m-d' );
		if ( $day === $yesterday ) {
			return 'دیروز، ' . (string) wp_date( 'H:i', $stamp );
		}
		$days = (int) floor( max( 0, $diff ) / DAY_IN_SECONDS );
		return $days < 30 ? sprintf( '%d روز پیش', $days ) : \JaamStore\Commerce\PersianDate::format_timestamp( 'Y/m/d', $stamp );
	}

	/** Humanize delivery queue references into readable Persian titles. */
	private static function format_delivery_ref( string $ref ): string {
		$parts = explode( ':', $ref, 2 );
		$type  = $parts[0];
		$val   = $parts[1] ?? '';
		return match ( $type ) {
			'daily' => 'گزارش روزانه • ' . $val,
			'purchase' => 'اعلان خرید • سفارش #' . $val,
			'pending' => 'سفارش در انتظار • #' . $val,
			default => $ref,
		};
	}

	/**
	 * Load installed plugin file-to-name map for humanizing plugin audit rows.
	 *
	 * @return array<string,string>
	 */
	private static function plugin_names(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$map = array();
		foreach ( get_plugins() as $file => $info ) {
			$name = (string) ( $info['Name'] ?? '' );
			if ( '' !== $name ) {
				$map[ $file ] = $name;
			}
		}
		return $map;
	}

	/**
	 * Translate technical audit detail strings into plain Persian for shop owners.
	 *
	 * @param array<string,string> $plugin_names
	 * @return array{text:string,sub:string,raw:string}
	 */
	private static function human_detail( string $kind, string $raw, int $target, array $plugin_names ): array {
		$raw = trim( $raw );
		if ( 'screen' === $kind ) {
			$screens = array(
				'dashboard'                    => 'پیشخوان اصلی وردپرس',
				'toplevel_page_jaam-staff'     => 'صفحه «مدیریت کارمندان»',
				'toplevel_page_jaamstore'      => 'داشبورد «جم استور»',
				'plugins'                      => 'لیست افزونه‌ها',
				'plugin-install'               => 'نصب افزونه جدید',
				'plugin-editor'                => 'ویرایشگر کد افزونه',
				'update'                       => 'به‌روزرسانی افزونه یا قالب',
				'update-core'                  => 'به‌روزرسانی‌های وردپرس',
				'themes'                       => 'مدیریت قالب‌ها',
				'theme-install'                => 'نصب قالب جدید',
				'edit-product'                 => 'فهرست محصولات',
				'product'                      => 'ویرایش / افزودن محصول',
				'edit-product_cat'             => 'دسته‌بندی‌های محصول',
				'edit-shop_order'              => 'فهرست سفارش‌ها',
				'woocommerce_page_wc-orders'   => 'مدیریت سفارش‌های ووکامرس',
				'woocommerce_page_wc-settings' => 'تنظیمات ووکامرس',
				'woocommerce_page_wc-status'   => 'وضعیت سیستم ووکامرس',
				'edit-post'                    => 'فهرست نوشته‌های مجله',
				'post'                         => 'ویرایش / افزودن نوشته',
				'edit-page'                    => 'فهرست برگه‌ها',
				'page'                         => 'ویرایش / افزودن برگه',
				'upload'                       => 'کتابخانهٔ رسانه',
				'users'                        => 'فهرست کاربران',
				'user-new'                     => 'افزودن کاربر جدید',
				'user-edit'                    => 'ویرایش حساب کاربر',
				'profile'                      => 'پروفایل کاربری',
				'options-general'              => 'تنظیمات عمومی وردپرس',
				'options-permalink'            => 'تنظیمات پیوندهای یکتا',
				'options-reading'              => 'تنظیمات خواندن',
				'options-writing'              => 'تنظیمات نوشتن',
				'nav-menus'                    => 'فهرست‌ها (منوها)',
				'edit-comments'                => 'دیدگاه‌ها',
			);
			if ( isset( $screens[ $raw ] ) ) {
				return array(
					'text' => $screens[ $raw ],
					'sub'  => '',
					'raw'  => $raw,
				);
			}
			if ( str_ends_with( $raw, '_page_jaamstore-studio' ) ) {
				return array(
					'text' => 'صفحه «استودیو تنظیمات جم استور»',
					'sub'  => '',
					'raw'  => $raw,
				);
			}
			if ( str_contains( $raw, '_page_' ) ) {
				$slug = (string) substr( $raw, (int) strrpos( $raw, '_page_' ) + 6 );
				return array(
					'text' => 'صفحه «' . ( '' !== $slug ? $slug : $raw ) . '»',
					'sub'  => '',
					'raw'  => $raw,
				);
			}
			return array(
				'text' => '' !== $raw ? 'صفحه «' . $raw . '»' : 'صفحه مدیریت',
				'sub'  => '',
				'raw'  => $raw,
			);
		}
		if ( 'settings' === $kind ) {
			$options = array(
				'jaamstore_options'   => 'تنظیمات قالب جم استور (استودیو)',
				'blogname'            => 'نام سایت',
				'home'                => 'نشانی اصلی سایت',
				'siteurl'             => 'نشانی وردپرس',
				'admin_email'         => 'ایمیل مدیر کل',
				'users_can_register'  => 'اجازهٔ ثبت‌نام کاربران',
				'default_role'        => 'نقش پیش‌فرض کاربران جدید',
				'permalink_structure' => 'ساختار پیوندهای یکتا',
			);
			if ( isset( $options[ $raw ] ) ) {
				return array(
					'text' => $options[ $raw ],
					'sub'  => 'ذخیرهٔ تنظیمات بخش',
					'raw'  => $raw,
				);
			}
			if ( str_starts_with( $raw, 'woocommerce_' ) && str_ends_with( $raw, '_settings' ) ) {
				$slug = substr( $raw, 12, -9 );
				return array(
					'text' => 'تنظیمات ووکامرس: ' . $slug,
					'sub'  => '',
					'raw'  => $raw,
				);
			}
		}
		if ( 'plugin' === $kind && '' !== $raw ) {
			$name = $plugin_names[ $raw ] ?? pathinfo( dirname( $raw ) !== '.' ? dirname( $raw ) : $raw, PATHINFO_FILENAME );
			return array(
				'text' => 'افزونه «' . $name . '»',
				'sub'  => $raw !== $name ? $raw : '',
				'raw'  => $raw,
			);
		}
		if ( 'user' === $kind && '' === $raw && $target > 0 ) {
			$u = get_userdata( $target );
			return array(
				'text' => $u ? 'حساب «' . $u->display_name . '»' : 'حساب کاربری #' . $target,
				'sub'  => '',
				'raw'  => $raw,
			);
		}
		$parts      = '' !== $raw ? explode( ' | ', $raw, 2 ) : array();
		$changes    = $parts[0] ?? '';
		$title      = $parts[1] ?? '';
		$labels     = array(
			'regular_price'  => 'قیمت عادی',
			'sale_price'     => 'قیمت ویژه',
			'stock_quantity' => 'موجودی انبار',
			'stock_status'   => 'وضعیت موجودی',
			'status'         => 'وضعیت',
			'total'          => 'مبلغ کل',
			'post_title'     => 'عنوان',
			'post_content'   => 'محتوا',
			'post_excerpt'   => 'خلاصه',
			'post_name'      => 'نشانی (نامک)',
			'post_status'    => 'وضعیت انتشار',
			'post_parent'    => 'مورد والد',
			'post_author'    => 'نویسنده',
			'publish'        => 'منتشرشده',
			'draft'          => 'پیش‌نویس',
			'pending'        => 'در انتظار بررسی',
			'processing'     => 'در حال پردازش',
			'completed'      => 'تکمیل‌شده',
			'on-hold'        => 'در انتظار بررسی',
			'cancelled'      => 'لغوشده',
			'refunded'       => 'مستردشده',
			'trash'          => 'زباله‌دان',
			'instock'        => 'موجود',
			'outofstock'     => 'ناموجود',
			'jaam-call'      => 'در انتظار تماس',
		);
		$translated = $changes;
		foreach ( $labels as $from => $to ) {
			$translated = (string) preg_replace( '/\b' . preg_quote( $from, '/' ) . '\b/', $to, $translated );
		}
		if ( '' !== $title ) {
			return array(
				'text' => $title,
				'sub'  => $translated,
				'raw'  => $raw,
			);
		}
		return array(
			'text' => '' !== $translated ? $translated : '—',
			'sub'  => '',
			'raw'  => $raw,
		);
	}
}
