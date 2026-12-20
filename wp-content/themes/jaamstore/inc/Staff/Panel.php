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
		$days     = ( is_int( $raw_days ) || is_string( $raw_days ) ) && preg_match( '/^\\d{1,3}$/D', (string) $raw_days ) ? (int) $raw_days : 90;
		$hour     = ( is_int( $raw_hour ) || is_string( $raw_hour ) ) && preg_match( '/^\\d{1,2}$/D', (string) $raw_hour ) ? min( 23, (int) $raw_hour ) : 8;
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
		$s            = Bale::settings();
		$actor        = absint( filter_input( INPUT_GET, 'actor', FILTER_VALIDATE_INT ) );
		$object       = absint( filter_input( INPUT_GET, 'object', FILTER_VALIDATE_INT ) );
		$page         = max( 1, absint( filter_input( INPUT_GET, 'paged', FILTER_VALIDATE_INT ) ) );
		$kind         = sanitize_key( (string) filter_input( INPUT_GET, 'kind' ) );
		$date         = (string) filter_input( INPUT_GET, 'day', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^\d{4}-\d{2}-\d{2}$/D' ) ) );
		$candidate    = $date ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;
		$day          = $candidate && $candidate->format( 'Y-m-d' ) === $date ? $candidate : null;
		$date         = $day ? $date : '';
		$start        = $day ? $day->getTimestamp() : 0;
		$end          = $day ? $day->modify( '+1 day' )->getTimestamp() : time() + 1;
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}jaam_staff WHERE stamp >= %d AND stamp < %d AND (%d=0 OR actor=%d) AND (%d=0 OR target=%d) AND (%s='' OR kind=%s) ORDER BY id DESC LIMIT 51 OFFSET %d", $start, $end, $actor, $actor, $object, $object, $kind, $kind, 50 * ( $page - 1 ) ) );
		$rows         = is_array( $rows ) ? $rows : array();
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
				<summary><strong>تنظیمات ربات بله و گزارش روزانه</strong><span>توکن، اعلان‌ها و نگهداری سوابق</span></summary>
				<div class="jaam-staff-card-body">
					<p>با ثبت توکن و گیرندگان، تغییر رمز مدیر، اعطای نقش مدیریتی و تغییر تنظیمات بله به ارسال موفق هشدار برای همه گیرندگان قبلی وابسته می‌شود. پیش از فعال‌سازی، دسترسی سرور برای بازیابی را بررسی کنید.</p>
					<p>برای امنیت بیشتر، توکن را با ثابت <code>JAAM_BALE_TOKEN</code> در wp-config.php تعریف کنید. در غیر این صورت توکن در پایگاه داده ذخیره می‌شود و در خروجی تنظیمات قالب قرار نمی‌گیرد.</p>
					<p class="jaam-token-state <?php echo $token_valid ? 'is-ready' : 'is-missing'; ?>">وضعیت توکن: <?php echo esc_html( $token_status ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'jaam_staff' ); ?>
						<input type="hidden" name="action" value="jaam_staff">
						<div class="jaam-staff-form">
							<?php if ( ! defined( 'JAAM_BALE_TOKEN' ) ) : ?>
								<label class="jaam-staff-field">توکن جدید<input type="password" name="token" dir="ltr" autocomplete="new-password" class="regular-text" placeholder="برای حفظ توکن فعلی خالی بگذارید"></label>
								<label class="jaam-staff-check jaam-staff-span"><input type="checkbox" name="remove_secret"><span>حذف توکن ذخیره‌شده از پایگاه داده</span></label>
							<?php endif; ?>
							<label class="jaam-staff-field jaam-staff-span">شناسهٔ عددی گفت‌وگوی مدیران بله؛ هر خط یک شناسه، حداکثر ۲۰ نفر. ابتدا هر مدیر ربات را شروع کند.<textarea rows="4" name="ids" dir="ltr" spellcheck="false" placeholder="نمونه: 1234567890"><?php echo esc_textarea( implode( "\n", $s['ids'] ) ); ?></textarea></label>
							<div class="jaam-staff-span"><div class="jaam-staff-checks">
								<?php
								foreach ( array(
									'daily'    => 'خلاصهٔ فعالیت دیروز؛ یک پیام برای هر مدیر',
									'purchase' => 'اعلان خرید در وضعیت پردازش یا تکمیل',
									'pending'  => 'اعلان سفارش در انتظار تماس یا بررسی',
								) as $key => $label ) :
									?>
									<label class="jaam-staff-check"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" <?php checked( $s[ $key ] ); ?>><span><?php echo esc_html( $label ); ?></span></label>
								<?php endforeach; ?>
							</div></div>
							<label class="jaam-staff-field">گزارش روزانه، از ساعت <input type="number" min="0" max="23" name="hour" value="<?php echo (int) $s['hour']; ?>"><small>به وقت منطقهٔ زمانی سایت</small></label>
							<label class="jaam-staff-field">نگهداری سوابق (روز)<select name="days">
							<?php
							foreach ( array( 30, 90, 180, 365 ) as $days ) :
								?>
								<option value="<?php echo (int) $days; ?>" <?php selected( $s['days'], $days ); ?>><?php echo (int) $days; ?></option><?php endforeach; ?></select></label>
							<p class="jaam-staff-span">ارسال از طریق زمان‌بند وردپرس است. در سایت کم‌ترافیک برای اجرای منظم، کرون سرور تنظیم کنید. همهٔ گیرندگان هر دو نوع گزارش فعال را دریافت می‌کنند.</p>
							<div class="jaam-staff-actions jaam-staff-span"><button class="button button-primary" type="submit">ذخیره تنظیمات</button><button class="button" name="test" value="1" type="submit">ذخیره و تست برای اولین مدیر</button></div>
						</div>
					</form>
					<h3 class="jaam-staff-section-title">آخرین وضعیت ارسال‌ها</h3>
					<?php
					if ( $deliveries ) :
						?>
						<div class="jaam-delivery-list">
						<?php
						foreach ( $deliveries as $job ) :
							?>
						<article class="jaam-delivery-item"><span><?php echo esc_html( $job->ref . ' | …' . substr( $job->recipient, -4 ) ); ?></span><strong><?php echo esc_html( $job->sent ? 'ارسال شد ' . wp_date( 'Y-m-d H:i', (int) $job->sent ) : ( $job->tries >= 5 ? 'ناموفق' : 'در صف' ) . ' | تلاش: ' . $job->tries ); ?></strong></article><?php endforeach; ?></div>
						<?php
else :
	?>
	<p>هنوز گزارشی در صف ارسال نیست.</p><?php endif; ?>
				</div>
			</details>
			<div class="jaam-owner-tools"><?php Owner::sessions(); ?></div>
			<h2 class="jaam-staff-section-title">دفتر فعالیت‌ها</h2>
			<form class="jaam-staff-filter" method="get">
				<input type="hidden" name="page" value="jaam-staff">
				<label>شناسهٔ کارمند<input type="number" name="actor" placeholder="همهٔ کارکنان" value="<?php echo esc_attr( (string) ( $actor ? $actor : '' ) ); ?>"></label>
				<label>شناسهٔ محصول یا سفارش<input type="number" name="object" placeholder="همهٔ موارد" value="<?php echo esc_attr( (string) ( $object ? $object : '' ) ); ?>"></label>
				<label>نوع فعالیت<select name="kind"><option value="">همهٔ بخش‌ها</option>
				<?php
				foreach ( array(
					'product'           => 'محصول',
					'product_variation' => 'تنوع',
					'shop_order'        => 'سفارش',
					'user'              => 'کاربر',
					'screen'            => 'بازدید مدیریت',
					'settings'          => 'تنظیمات',
					'post'              => 'نوشته',
					'page'              => 'برگه',
					'term'              => 'طبقه‌بندی',
					'security'          => 'امنیت و دسترسی',
					'plugin'            => 'افزونه',
				) as $key => $label ) :
					?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $kind, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?></select></label>
				<label>روز<input type="date" name="day" value="<?php echo esc_attr( $date ); ?>"></label>
				<button class="button button-primary" type="submit">فیلتر سوابق</button>
				<a class="button jaam-filter-reset" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-staff' ) ); ?>">پاک‌کردن فیلتر</a>
			</form>
			<div class="jaam-table-wrap"><table class="widefat striped jaam-staff-table"><thead><tr><th>زمان سایت</th><th>کارمند</th><th>فعالیت</th><th>بخش و شناسه</th><th>جزئیات</th></tr></thead><tbody>
			<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
				<?php $user = get_userdata( (int) $row->actor ); ?>
				<tr><td dir="ltr"><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $row->stamp ) ); ?></td><td><?php echo esc_html( ( $user ? $user->display_name : 'حساب حذف شده' ) . ' #' . $row->actor ); ?></td><td><?php echo esc_html( $row->event ); ?></td><td><?php echo esc_html( $row->kind . ( $row->target ? ' #' . $row->target : '' ) ); ?></td><td><?php echo esc_html( $row->detail ); ?></td></tr>
			<?php endforeach; ?>
			<?php
			if ( ! $rows ) :
				?>
				<tr><td colspan="5">رویدادی پیدا نشد.</td></tr><?php endif; ?>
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
}
