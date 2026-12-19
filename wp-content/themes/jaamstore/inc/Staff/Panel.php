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

	public static function save(): void {
		if ( ! Approval::allowed() ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز', 'jaamstore' ) );
		}
		check_admin_referer( 'jaam_staff' );
		$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		$ids   = array_values( array_unique( (array) preg_split( '/[\s,،]+/u', sanitize_textarea_field( wp_unslash( $_POST['ids'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ) ) );
		if ( count( $ids ) > 20 || array_filter( $ids, static fn( $id )=> ! preg_match( '/^-?[1-9][0-9]{0,19}$/D', $id ) ) || ( $token && ! preg_match( '/^[A-Za-z0-9:_-]{10,200}$/D', $token ) ) ) {
			wp_die( esc_html__( 'توکن یا شناسه گفت‌وگو معتبر نیست.', 'jaamstore' ) );
		}
		$days = absint( $_POST['days'] ?? 90 );
		$s    = array(
			'ids'  => $ids,
			'hour' => min( 23, absint( $_POST['hour'] ?? 8 ) ),
			'days' => in_array( $days, array( 30, 90, 180, 365 ), true ) ? $days : 90,
		);
		foreach ( array( 'daily', 'purchase', 'pending' ) as $key ) {
			$s[ $key ] = isset( $_POST[ $key ] );
		}
		$old     = Bale::settings();
		$remove  = ! empty( $_POST['remove_secret'] ) && ! defined( 'JAAM_BALE_TOKEN' );
		$replace = '' !== $token && ! defined( 'JAAM_BALE_TOKEN' ) && Bale::token() !== $token;
		$changed = array();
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
		$result = 'saved';
		if ( isset( $_POST['test'] ) ) {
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
		$s      = Bale::settings();
		$actor  = absint( filter_input( INPUT_GET, 'actor', FILTER_VALIDATE_INT ) );
		$object = absint( filter_input( INPUT_GET, 'object', FILTER_VALIDATE_INT ) );
		$page   = max( 1, absint( filter_input( INPUT_GET, 'paged', FILTER_VALIDATE_INT ) ) );
		$kind   = sanitize_key( (string) filter_input( INPUT_GET, 'kind' ) );
		$date   = (string) filter_input( INPUT_GET, 'day', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^\d{4}-\d{2}-\d{2}$/D' ) ) );
		$day    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		$start  = $day ? $day->getTimestamp() : 0;
		$end    = $day ? $day->modify( '+1 day' )->getTimestamp() : time() + 1;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}jaam_staff WHERE stamp >= %d AND stamp < %d AND (%d=0 OR actor=%d) AND (%d=0 OR target=%d) AND (%s='' OR kind=%s) ORDER BY id DESC LIMIT 51 OFFSET %d", $start, $end, $actor, $actor, $object, $object, $kind, $kind, 50 * ( $page - 1 ) ) );
		$alerts = array(
			'saved'  => 'تنظیمات ذخیره شد.',
			'ok'     => 'ارسال آزمایشی موفق بود.',
			'failed' => 'ارسال آزمایشی ناموفق بود؛ توکن، شناسه و دسترسی شبکه را بررسی کنید.',
		);
		$result = sanitize_key( (string) filter_input( INPUT_GET, 'result' ) );
		?>
		<div class="wrap" dir="rtl"><h1>مدیریت کارمندان</h1>
		<?php
		if ( isset( $alerts[ $result ] ) ) :
			?>
			<div class="notice notice-info"><p><?php echo esc_html( $alerts[ $result ] ); ?></p></div><?php endif; ?>
		<p>فعالیت حساب‌های دارای دسترسی مدیریتی، ویرایش و فروشگاه از زمان فعال بودن قالب ثبت می‌شود. کارکنان را از سیاست ثبت و نگهداری رویدادها مطلع کنید. باز کردن صفحه با ذخیره یا تکمیل تغییر یکسان نیست.</p>
		<details class="card" style="max-width:none"><summary style="cursor:pointer"><strong>تنظیمات ربات بله و گزارش روزانه</strong></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'jaam_staff' ); ?>
		<input type="hidden" name="action" value="jaam_staff">
		<p>با ثبت توکن و گیرندگان، تغییر رمز مدیر، اعطای نقش مدیریتی و تغییر تنظیمات بله به ارسال موفق هشدار برای همه گیرندگان قبلی وابسته می‌شود. قبل از فعال‌سازی، دسترسی سرور برای بازیابی را بررسی کنید.</p>
		<p>برای امنیت بیشتر، توکن را با ثابت <code>JAAM_BALE_TOKEN</code> در wp-config.php تعریف کنید. در غیر این صورت توکن در پایگاه داده ذخیره می‌شود و در خروجی تنظیمات قالب قرار نمی‌گیرد.</p>
		<p>توکن: <?php echo Bale::token() ? 'ثبت شده' : 'ثبت نشده'; ?></p>
		<?php
		if ( ! defined( 'JAAM_BALE_TOKEN' ) ) :
			?>
			<label>توکن جدید <input type="password" name="token" dir="ltr" autocomplete="new-password" class="regular-text"></label> <label><input type="checkbox" name="remove_secret"> حذف توکن</label><?php endif; ?>
		<p><label>شناسه عددی گفت‌وگوی مدیران بله؛ هر خط یک شناسه، حداکثر ۲۰ نفر. ابتدا هر مدیر ربات را شروع کند.<br><textarea class="large-text" rows="4" name="ids" dir="ltr"><?php echo esc_textarea( implode( "\n", $s['ids'] ) ); ?></textarea></label></p>
		<?php
		foreach ( array(
			'daily'    => 'خلاصه فعالیت دیروز، یک پیام برای هر مدیر',
			'purchase' => 'اعلان خرید در وضعیت پردازش یا تکمیل',
			'pending'  => 'اعلان جداگانه سفارش در انتظار تماس یا در انتظار بررسی',
		) as $key => $label ) :
			?>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" <?php checked( $s[ $key ] ); ?>><?php echo esc_html( $label ); ?></label></p>
		<?php endforeach; ?>
		<label>گزارش از ساعت <input type="number" min="0" max="23" name="hour" value="<?php echo (int) $s['hour']; ?>"> به وقت سایت</label>
		<label>نگهداری سوابق (روز) <select name="days">
		<?php
		foreach ( array( 30, 90, 180, 365 ) as $days ) :
			?>
			<option <?php selected( $s['days'], $days ); ?>><?php echo (int) $days; ?></option><?php endforeach; ?></select></label>
		<p>ارسال از طریق زمان‌بند وردپرس است. در سایت کم‌ترافیک برای اجرای منظم، کرون سرور تنظیم کنید. همه گیرندگان هر دو نوع گزارش فعال را دریافت می‌کنند.</p>
		<button class="button button-primary">ذخیره تنظیمات</button> <button class="button" name="test" value="1">ذخیره و تست برای اولین مدیر</button></form>
		<h3>آخرین وضعیت ارسال‌ها</h3>
		<?php foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}jaam_delivery ORDER BY id DESC LIMIT 15" ) as $job ) : ?>
		<p><?php echo esc_html( $job->ref . ' | …' . substr( $job->recipient, -4 ) . ' | ' . ( $job->sent ? 'ارسال شد ' . wp_date( 'Y-m-d H:i', (int) $job->sent ) : ( $job->tries >= 5 ? 'ناموفق' : 'در صف' ) ) . ' | تلاش: ' . $job->tries ); ?></p>
		<?php endforeach; ?></details>
		<?php Owner::sessions(); ?>
		<h2>دفتر فعالیت‌ها</h2>
		<form method="get"><input type="hidden" name="page" value="jaam-staff">
		<input type="number" name="actor" aria-label="شناسه کارمند" placeholder="شناسه کارمند" value="<?php echo esc_attr( (string) ( $actor ? $actor : '' ) ); ?>">
		<input type="number" name="object" aria-label="شناسه مورد" placeholder="شناسه محصول یا سفارش" value="<?php echo esc_attr( (string) ( $object ? $object : '' ) ); ?>">
		<select name="kind" aria-label="نوع رویداد"><option value="">همه بخش‌ها</option>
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
																													<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $kind, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		<input type="date" name="day" aria-label="روز" value="<?php echo esc_attr( $date ); ?>"><button class="button">فیلتر</button> <a href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-staff' ) ); ?>">همه سوابق</a></form>
		<table class="widefat striped" style="margin-top:16px"><thead><tr><th>زمان سایت</th><th>کارمند</th><th>فعالیت</th><th>بخش و شناسه</th><th>جزئیات</th></tr></thead><tbody>
		<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
			<?php $user = get_userdata( (int) $row->actor ); ?>
		<tr><td dir="ltr"><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $row->stamp ) ); ?></td><td><?php echo esc_html( ( $user ? $user->display_name : 'حساب حذف شده' ) . ' #' . $row->actor ); ?></td><td><?php echo esc_html( $row->event ); ?></td><td><?php echo esc_html( $row->kind . ( $row->target ? ' #' . $row->target : '' ) ); ?></td><td><?php echo esc_html( $row->detail ); ?></td></tr>
		<?php endforeach; ?>
		<?php
		if ( ! $rows ) :
			?>
			<tr><td colspan="5">رویدادی پیدا نشد.</td></tr><?php endif; ?></tbody></table>
		<?php
		if ( $page > 1 ) :
			?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page - 1 ) ); ?>">جدیدتر</a><?php endif; ?>
		<?php
		if ( count( $rows ) > 50 ) :
			?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page + 1 ) ); ?>">قدیمی‌تر</a><?php endif; ?></div>
		<?php
	}
}
