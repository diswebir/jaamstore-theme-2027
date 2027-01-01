<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\Staff\Approval;
use JaamStore\Wallet\{Ledger, Schema, TopUp, Transfers, Wallet};

/** Register the top-level JaamStore Wallet admin dashboard, submenus, and action handlers. */
final class Menu {

	/** @var list<string> */
	private static array $hooks = array();

	/** Register admin menu pages, assets, and form POST handlers. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menus' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_jaam_wallet_topup_action', array( self::class, 'handle_topup_action' ) );
		add_action( 'admin_post_jaam_wallet_transfer_action', array( self::class, 'handle_transfer_action' ) );
		add_action( 'admin_post_jaam_wallet_adjust', array( self::class, 'handle_adjust' ) );
		add_action( 'admin_post_jaam_wallet_freeze', array( self::class, 'handle_freeze' ) );
		add_action( 'admin_post_jaam_wallet_reconcile', array( self::class, 'handle_reconcile' ) );
		Export::register();
	}

	/** Add top-level Wallet menu with combined pending-approval badge and subpages. */
	public static function add_menus(): void {
		$topup_pending = TopUp::pending_count();
		$trf_pending   = Transfers::pending_count();
		$total_pending = $topup_pending + $trf_pending;
		$badge_total   = $total_pending > 0 ? ' <span class="awaiting-mod count-' . $total_pending . '"><span class="pending-count">' . esc_html( Normalizer::fa( (string) $total_pending ) ) . '</span></span>' : '';
		$badge_topup   = $topup_pending > 0 ? ' <span class="awaiting-mod count-' . $topup_pending . '"><span class="pending-count">' . esc_html( Normalizer::fa( (string) $topup_pending ) ) . '</span></span>' : '';
		$badge_trf     = $trf_pending > 0 ? ' <span class="awaiting-mod count-' . $trf_pending . '"><span class="pending-count">' . esc_html( Normalizer::fa( (string) $trf_pending ) ) . '</span></span>' : '';
		$parent        = add_menu_page(
			__( 'کیف پول جم استور', 'jaamstore' ),
			__( 'کیف پول', 'jaamstore' ) . $badge_total,
			Schema::CAP_VIEW,
			'jaam-wallet',
			array( self::class, 'render_overview' ),
			'dashicons-wallet',
			56
		);
		$h_ov          = add_submenu_page( 'jaam-wallet', __( 'پیشخوان کیف پول', 'jaamstore' ), __( 'پیشخوان', 'jaamstore' ), Schema::CAP_VIEW, 'jaam-wallet', array( self::class, 'render_overview' ) );
		$h_top         = add_submenu_page( 'jaam-wallet', __( 'شارژهای آنلاین', 'jaamstore' ), __( 'شارژهای آنلاین', 'jaamstore' ) . $badge_topup, Schema::CAP_VIEW, 'jaam-wallet-topups', array( self::class, 'render_topups' ) );
		$h_trf         = add_submenu_page( 'jaam-wallet', __( 'درخواست‌های حواله', 'jaamstore' ), __( 'درخواست‌های حواله', 'jaamstore' ) . $badge_trf, Schema::CAP_VIEW, 'jaam-wallet-transfers', array( self::class, 'render_transfers' ) );
		$h_led         = add_submenu_page( 'jaam-wallet', __( 'دفتر تراکنش‌ها', 'jaamstore' ), __( 'تراکنش‌ها', 'jaamstore' ), Schema::CAP_VIEW, 'jaam-wallet-ledger', array( self::class, 'render_ledger' ) );
		$h_bal         = add_submenu_page( 'jaam-wallet', __( 'موجودی کاربران', 'jaamstore' ), __( 'موجودی کاربران', 'jaamstore' ), Schema::CAP_VIEW, 'jaam-wallet-balances', array( self::class, 'render_balances' ) );
		$h_set         = add_submenu_page( 'jaam-wallet', __( 'تنظیمات کیف پول', 'jaamstore' ), __( 'تنظیمات', 'jaamstore' ), 'manage_options', 'jaam-wallet-settings', array( self::class, 'render_settings_fallback' ) );
		if ( is_string( $h_set ) ) {
			add_action( 'load-' . $h_set, array( self::class, 'redirect_settings' ) );
		}
		self::$hooks = array_values( array_filter( array( $parent, $h_ov, $h_top, $h_trf, $h_led, $h_bal ), 'is_string' ) );
	}

	/** Redirect the Settings submenu link straight to the Wallet tab before admin headers are sent. */
	public static function redirect_settings(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=jaamstore#wallet' ) );
		exit;
	}

	/** Fallback link if redirect headers could not be sent. */
	public static function render_settings_fallback(): void {
		printf(
			'<div class="wrap"><h1>%s</h1><p><a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'تنظیمات کیف پول', 'jaamstore' ),
			esc_url( admin_url( 'admin.php?page=jaamstore#wallet' ) ),
			esc_html__( 'رفتن به زبانه کیف پول در تنظیمات قالب', 'jaamstore' )
		);
	}

	/** Enqueue admin wallet CSS/JS only on wallet, user profile, and order edit screens. */
	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		$is_w   = in_array( $hook, self::$hooks, true );
		$is_usr = in_array( $hook, array( 'profile.php', 'user-edit.php' ), true );
		$is_ord = $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );
		if ( ! $is_w && ! $is_usr && ! $is_ord ) {
			return;
		}
		wp_enqueue_style( 'jaam-wallet-admin', get_theme_file_uri( 'assets/css/wallet-admin.css' ), array(), filemtime( get_theme_file_path( 'assets/css/wallet-admin.css' ) ) );
		wp_enqueue_script( 'jaam-wallet-admin', get_theme_file_uri( 'assets/js/wallet-admin.js' ), array(), filemtime( get_theme_file_path( 'assets/js/wallet-admin.js' ) ), true );
	}

	/** Print admin feedback banner from query string. */
	private static function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code.
		$code = isset( $_GET['jaam_notice'] ) && is_string( $_GET['jaam_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_notice'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$map = array(
			'topup_approved'  => array( 'success', __( 'شارژ آنلاین تأیید و مبلغ به کیف پول کاربر واریز شد.', 'jaamstore' ) ),
			'topup_rejected'  => array( 'success', __( 'درخواست شارژ آنلاین رد شد و مبلغی به کیف پول واریز نگردید.', 'jaamstore' ) ),
			'approved'        => array( 'success', __( 'درخواست حواله تأیید و مبلغ به کیف پول کاربر واریز شد.', 'jaamstore' ) ),
			'rejected'        => array( 'success', __( 'درخواست حواله رد شد و قفل کاربر آزاد گردید.', 'jaamstore' ) ),
			'adjusted'        => array( 'success', __( 'تراکنش دستی کیف پول با موفقیت ثبت شد.', 'jaamstore' ) ),
			'frozen'          => array( 'warning', __( 'وضعیت کیف پول کاربر به‌روزرسانی شد.', 'jaamstore' ) ),
			'reconciled_ok'   => array( 'success', __( 'تطبیق دفتر کل انجام شد؛ هیچ مغایرتی یافت نشد.', 'jaamstore' ) ),
			'reconciled_warn' => array( 'error', __( 'مغایرت امنیتی در تطبیق دفتر کل کشف شد؛ کیف پول‌های دارای مغایرت مسدود شدند.', 'jaamstore' ) ),
			'invalid'         => array( 'error', __( 'مقادیر واردشده معتبر نیستند یا دلیل الزامی ثبت نشده است.', 'jaamstore' ) ),
			'error'           => array( 'error', __( 'انجام عملیات با خطا مواجه شد.', 'jaamstore' ) ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $map[ $code ][0] ),
			esc_html( $map[ $code ][1] )
		);
	}

	/** Render Wallet Admin Overview Dashboard. */
	public static function render_overview(): void {
		if ( ! current_user_can( Schema::CAP_VIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		global $wpdb;
		$tz                   = wp_timezone();
		$now_dt               = new \DateTimeImmutable( 'now', $tz );
		$day_start            = ( new \DateTimeImmutable( 'today', $tz ) )->getTimestamp();
		list( $jy, $jm )      = PersianDate::to_jalali( (int) $now_dt->format( 'Y' ), (int) $now_dt->format( 'n' ), (int) $now_dt->format( 'j' ) );
		list( $gy, $gm, $gd ) = PersianDate::to_gregorian( $jy, $jm, 1 );
		$month_dt             = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', sprintf( '%04d-%02d-%02d 00:00:00', $gy, $gm, $gd ), $tz );
		$month_ts             = $month_dt instanceof \DateTimeImmutable ? $month_dt->getTimestamp() : ( new \DateTimeImmutable( 'first day of this month', $tz ) )->setTime( 0, 0 )->getTimestamp();
		$liability            = (int) $wpdb->get_var( "SELECT COALESCE(SUM(balance), 0) FROM {$wpdb->prefix}jaam_wallets" );
		$wallet_cnt           = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallets" );
		$frozen_cnt           = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallets WHERE status = 'frozen'" );
		$today_top            = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}jaam_wallet_tx WHERE kind IN ('topup_gateway','topup_transfer') AND created_at >= %d",
				$day_start
			)
		);
		$month_top            = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$wpdb->prefix}jaam_wallet_tx WHERE kind IN ('topup_gateway','topup_transfer') AND created_at >= %d",
				$month_ts
			)
		);
		$topup_pending        = TopUp::pending_count();
		$pending              = Transfers::pending_count();
		$oldest_ts            = (int) $wpdb->get_var( "SELECT MIN(created_at) FROM {$wpdb->prefix}jaam_wallet_transfers WHERE status = 'pending'" );
		$alerts               = get_option( Schema::ALERTS_OPTION, array() );
		$alerts               = is_array( $alerts ) ? $alerts : array();
		$all_cards            = Wallet::destination_cards( false );
		$bad_cards            = array_filter( $all_cards, static fn( array $c ): bool => ! $c['valid_card'] || ! $c['valid_iban'] );
		?>
		<div class="wrap jaam-wa-wrap">
			<h1><?php esc_html_e( 'پیشخوان کیف پول جم استور', 'jaamstore' ); ?></h1>
			<?php self::render_notice(); ?>

			<?php if ( $alerts ) : ?>
				<div class="notice notice-error">
					<p><strong><?php esc_html_e( 'هشدار امنیتی دفتر کل:', 'jaamstore' ); ?></strong>
					<?php
					/* translators: %d: count of wallets with anomalies */
					printf( esc_html__( 'در %d کیف پول مغایرت زنجیره HMAC یا موجودی شناسایی شده و به‌صورت خودکار مسدود شده‌اند.', 'jaamstore' ), count( $alerts ) );
					?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $bad_cards ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'برخی کارت‌های مقصد ثبت‌شده در تنظیمات کیف پول دارای شماره کارت یا شبای نامعتبر هستند و به کاربران نمایش داده نمی‌شوند.', 'jaamstore' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=jaamstore#wallet' ) ); ?>"><?php esc_html_e( 'بررسی تنظیمات', 'jaamstore' ); ?></a></p>
				</div>
			<?php endif; ?>

			<div class="jaam-wa-kpis">
				<div class="jaam-wa-kpi is-dark">
					<span><?php esc_html_e( 'کل بدهی کیف پول‌ها (مجموع موجودی)', 'jaamstore' ); ?></span>
					<strong><?php echo esc_html( Wallet::format_toman( $liability ) ); ?></strong>
					<small><?php echo esc_html( Normalizer::fa( (string) $wallet_cnt ) . ' ' . __( 'حساب فعال/ثبت‌شده', 'jaamstore' ) . ( $frozen_cnt > 0 ? ' • ' . Normalizer::fa( (string) $frozen_cnt ) . ' ' . __( 'مسدود', 'jaamstore' ) : '' ) ); ?></small>
				</div>
				<div class="jaam-wa-kpi">
					<span><?php esc_html_e( 'شارژ امروز', 'jaamstore' ); ?></span>
					<strong><?php echo esc_html( Wallet::format_toman( $today_top ) ); ?></strong>
					<small><?php esc_html_e( 'درگاه + حواله‌های تأییدشده', 'jaamstore' ); ?></small>
				</div>
				<div class="jaam-wa-kpi">
					<span><?php esc_html_e( 'شارژ این ماه', 'jaamstore' ); ?></span>
					<strong><?php echo esc_html( Wallet::format_toman( $month_top ) ); ?></strong>
					<small><?php esc_html_e( 'مجموع واریز موفق ماه جاری', 'jaamstore' ); ?></small>
				</div>
				<div class="jaam-wa-kpi<?php echo $topup_pending > 0 ? ' is-amber' : ''; ?>">
					<span><?php esc_html_e( 'شارژهای آنلاین در انتظار تأیید', 'jaamstore' ); ?></span>
					<strong><?php echo esc_html( Normalizer::fa( (string) $topup_pending ) ); ?></strong>
					<small><?php echo $topup_pending > 0 ? esc_html__( 'پرداخت‌شده در درگاه — نیازمند تأیید مدیر', 'jaamstore' ) : esc_html__( 'صف بررسی خالی است', 'jaamstore' ); ?></small>
				</div>
				<div class="jaam-wa-kpi<?php echo $pending > 0 ? ' is-amber' : ''; ?>">
					<span><?php esc_html_e( 'حواله‌های در انتظار بررسی', 'jaamstore' ); ?></span>
					<strong><?php echo esc_html( Normalizer::fa( (string) $pending ) ); ?></strong>
					<small>
						<?php
						if ( $oldest_ts > 0 ) {
							echo esc_html( __( 'قدیمی‌ترین:', 'jaamstore' ) . ' ' . PersianDate::format_timestamp( 'Y/m/d H:i', $oldest_ts ) );
						} else {
							esc_html_e( 'صف بررسی خالی است', 'jaamstore' );
						}
						?>
					</small>
				</div>
			</div>

			<div class="jaam-wa-actions-bar">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-topups&status=pending' ) ); ?>"><?php esc_html_e( 'مدیریت شارژهای آنلاین', 'jaamstore' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-transfers&status=pending' ) ); ?>"><?php esc_html_e( 'مدیریت درخواست‌های حواله', 'jaamstore' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-ledger' ) ); ?>"><?php esc_html_e( 'مشاهده دفتر تراکنش‌ها', 'jaamstore' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jaam-wallet-balances' ) ); ?>"><?php esc_html_e( 'موجودی کاربران', 'jaamstore' ); ?></a>
				<?php if ( current_user_can( Schema::CAP_MANAGE ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="jaam_wallet_reconcile">
						<?php wp_nonce_field( 'jaam_wallet_reconcile' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'بررسی سلامت دفتر کل (HMAC)', 'jaamstore' ); ?></button>
					</form>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jaamstore#wallet' ) ); ?>"><?php esc_html_e( 'تنظیمات کیف پول', 'jaamstore' ); ?></a>
				<?php endif; ?>
			</div>

			<p class="description">
				<?php
				echo esc_html(
					__( 'وضعیت شارژ آنلاین:', 'jaamstore' ) . ' ' .
					( Wallet::online_topup_enabled() ? __( 'فعال', 'jaamstore' ) : __( 'غیرفعال (یا حالت استعلام تلفنی)', 'jaamstore' ) ) .
					' | ' . __( 'وضعیت حواله کارت‌به‌کارت:', 'jaamstore' ) . ' ' .
					( Wallet::transfer_enabled() ? __( 'فعال', 'jaamstore' ) : __( 'غیرفعال (نیازمند حداقل یک کارت مقصد معتبر)', 'jaamstore' ) )
				);
				?>
			</p>
		</div>
		<?php
	}

	/** Render Online Top-ups review queue page with mandatory Approve/Reject dialogs. */
	public static function render_topups(): void {
		if ( ! current_user_can( Schema::CAP_VIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		$table = new TopUpsTable();
		$table->prepare_items();
		$table->render_views_and_form();
		?>
		<dialog id="jaam-wa-topup-approve-dialog" class="jaam-wa-dialog" aria-labelledby="jaam-wa-topup-approve-title">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jaam_wallet_topup_action">
				<input type="hidden" name="decision" value="approve">
				<input type="hidden" name="order_id" id="jaam-wa-topup-approve-id" value="">
				<input type="hidden" name="redirect" value="<?php echo esc_attr( admin_url( 'admin.php?page=jaam-wallet-topups' ) ); ?>">
				<?php wp_nonce_field( 'jaam_wallet_topup_action' ); ?>
				<h2 id="jaam-wa-topup-approve-title"><?php esc_html_e( 'تأیید و شارژ آنلاین کیف پول', 'jaamstore' ); ?></h2>
				<p><?php esc_html_e( 'مبلغ قابل واریز به کیف پول:', 'jaamstore' ); ?> <strong id="jaam-wa-topup-approve-amount"></strong></p>
				<p><label for="jaam-wa-topup-approve-note"><?php esc_html_e( 'یادداشت (اختیاری):', 'jaamstore' ); ?></label>
				<textarea id="jaam-wa-topup-approve-note" name="note" rows="3" class="widefat"></textarea></p>
				<div class="jaam-wa-dialog-foot">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'تأیید و شارژ کیف پول', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-wa-close><?php esc_html_e( 'انصراف', 'jaamstore' ); ?></button>
				</div>
			</form>
		</dialog>

		<dialog id="jaam-wa-topup-reject-dialog" class="jaam-wa-dialog" aria-labelledby="jaam-wa-topup-reject-title">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jaam_wallet_topup_action">
				<input type="hidden" name="decision" value="reject">
				<input type="hidden" name="order_id" id="jaam-wa-topup-reject-id" value="">
				<input type="hidden" name="redirect" value="<?php echo esc_attr( admin_url( 'admin.php?page=jaam-wallet-topups' ) ); ?>">
				<?php wp_nonce_field( 'jaam_wallet_topup_action' ); ?>
				<h2 id="jaam-wa-topup-reject-title"><?php esc_html_e( 'رد درخواست شارژ آنلاین', 'jaamstore' ); ?></h2>
				<p class="description"><?php esc_html_e( 'در صورت رد، هیچ مبلغی به کیف پول واریز نمی‌شود. اگر وجه از حساب بانکی مشتری کسر شده باشد، استرداد بانکی باید به‌صورت دستی انجام شود.', 'jaamstore' ); ?></p>
				<p><label for="jaam-wa-topup-reject-reason"><?php esc_html_e( 'دلیل رد درخواست (اجباری — به کاربر نمایش داده می‌شود):', 'jaamstore' ); ?></label>
				<textarea id="jaam-wa-topup-reject-reason" name="note" rows="3" class="widefat" required></textarea></p>
				<div class="jaam-wa-dialog-foot">
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'رد درخواست شارژ', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-wa-close><?php esc_html_e( 'انصراف', 'jaamstore' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	/** Render Transfers review queue page with Approve/Reject modals and receipt lightbox. */
	public static function render_transfers(): void {
		if ( ! current_user_can( Schema::CAP_VIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		$table = new TransfersTable();
		$table->prepare_items();
		$table->render_views_and_form();
		?>
		<dialog id="jaam-wa-approve-dialog" class="jaam-wa-dialog" aria-labelledby="jaam-wa-approve-title">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jaam_wallet_transfer_action">
				<input type="hidden" name="decision" value="approve">
				<input type="hidden" name="transfer_id" id="jaam-wa-approve-id" value="">
				<?php wp_nonce_field( 'jaam_wallet_transfer_action' ); ?>
				<h2 id="jaam-wa-approve-title"><?php esc_html_e( 'تأیید درخواست حواله', 'jaamstore' ); ?></h2>
				<p><label for="jaam-wa-approve-amount"><?php esc_html_e( 'مبلغ واقعی دریافت‌شده (تومان):', 'jaamstore' ); ?></label>
				<input type="text" id="jaam-wa-approve-amount" name="approved_amount" class="widefat" inputmode="numeric" required></p>
				<p><label for="jaam-wa-approve-note"><?php esc_html_e( 'یادداشت (اختیاری):', 'jaamstore' ); ?></label>
				<textarea id="jaam-wa-approve-note" name="note" rows="3" class="widefat"></textarea></p>
				<div class="jaam-wa-dialog-foot">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'تأیید و شارژ کیف پول', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-wa-close><?php esc_html_e( 'انصراف', 'jaamstore' ); ?></button>
				</div>
			</form>
		</dialog>

		<dialog id="jaam-wa-reject-dialog" class="jaam-wa-dialog" aria-labelledby="jaam-wa-reject-title">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jaam_wallet_transfer_action">
				<input type="hidden" name="decision" value="reject">
				<input type="hidden" name="transfer_id" id="jaam-wa-reject-id" value="">
				<?php wp_nonce_field( 'jaam_wallet_transfer_action' ); ?>
				<h2 id="jaam-wa-reject-title"><?php esc_html_e( 'رد درخواست حواله', 'jaamstore' ); ?></h2>
				<p><label for="jaam-wa-reject-reason"><?php esc_html_e( 'دلیل رد درخواست (اجباری — به کاربر نمایش داده می‌شود):', 'jaamstore' ); ?></label>
				<textarea id="jaam-wa-reject-reason" name="note" rows="3" class="widefat" required></textarea></p>
				<div class="jaam-wa-dialog-foot">
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'رد درخواست و آزادسازی قفل', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-wa-close><?php esc_html_e( 'انصراف', 'jaamstore' ); ?></button>
				</div>
			</form>
		</dialog>

		<dialog id="jaam-wa-receipt-dialog" class="jaam-wa-dialog is-wide" aria-label="<?php esc_attr_e( 'مشاهده تصویر رسید', 'jaamstore' ); ?>">
			<div class="jaam-wa-receipt-view">
				<img id="jaam-wa-receipt-img" alt="<?php esc_attr_e( 'تصویر رسید حواله', 'jaamstore' ); ?>">
			</div>
			<div class="jaam-wa-dialog-foot">
				<a id="jaam-wa-receipt-full" class="button" target="_blank" rel="noopener"><?php esc_html_e( 'باز کردن در تب جدید', 'jaamstore' ); ?></a>
				<button type="button" class="button button-primary" data-wa-close><?php esc_html_e( 'بستن', 'jaamstore' ); ?></button>
			</div>
		</dialog>
		<?php
	}

	/** Render Ledger transactions table page with CSV export button. */
	public static function render_ledger(): void {
		if ( ! current_user_can( Schema::CAP_VIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		$table = new LedgerTable();
		$table->prepare_items();
		?>
		<div class="wrap jaam-wa-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'دفتر تراکنش‌های کیف پول', 'jaamstore' ); ?></h1>
			<?php if ( current_user_can( Schema::CAP_MANAGE ) ) : ?>
				<a class="page-title-action" href="<?php echo esc_url( Export::url( $table->active_filters() ) ); ?>"><?php esc_html_e( 'خروجی CSV', 'jaamstore' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php self::render_notice(); ?>
			<form method="get">
				<input type="hidden" name="page" value="jaam-wallet-ledger">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/** Render User Balances page with manual credit/debit modal. */
	public static function render_balances(): void {
		if ( ! current_user_can( Schema::CAP_VIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		$table = new BalancesTable();
		$table->prepare_items();
		?>
		<div class="wrap jaam-wa-wrap">
			<h1><?php esc_html_e( 'موجودی کیف پول کاربران', 'jaamstore' ); ?></h1>
			<?php self::render_notice(); ?>
			<form method="get">
				<input type="hidden" name="page" value="jaam-wallet-balances">
				<?php $table->search_box( __( 'جستجوی کاربر', 'jaamstore' ), 'jaam-wallet-user' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>

		<?php if ( current_user_can( Schema::CAP_MANAGE ) ) : ?>
			<dialog id="jaam-wa-adjust-dialog" class="jaam-wa-dialog" aria-labelledby="jaam-wa-adjust-title">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="jaam_wallet_adjust">
					<input type="hidden" name="user_id" id="jaam-wa-adjust-uid" value="">
					<input type="hidden" name="idem_token" id="jaam-wa-adjust-idem" value="">
					<input type="hidden" name="redirect" value="<?php echo esc_attr( admin_url( 'admin.php?page=jaam-wallet-balances' ) ); ?>">
					<?php wp_nonce_field( 'jaam_wallet_adjust' ); ?>
					<h2 id="jaam-wa-adjust-title"><?php esc_html_e( 'شارژ یا کسر دستی کیف پول', 'jaamstore' ); ?></h2>
					<p id="jaam-wa-adjust-user"></p>
					<p><label for="jaam-wa-adjust-dir"><?php esc_html_e( 'نوع عملیات:', 'jaamstore' ); ?></label>
					<select id="jaam-wa-adjust-dir" name="direction" class="widefat">
						<option value="credit"><?php esc_html_e( 'افزایش موجودی (شارژ دستی)', 'jaamstore' ); ?></option>
						<option value="debit"><?php esc_html_e( 'کاهش موجودی (کسر دستی)', 'jaamstore' ); ?></option>
					</select></p>
					<p><label for="jaam-wa-adjust-amount"><?php esc_html_e( 'مبلغ (تومان):', 'jaamstore' ); ?></label>
					<input type="text" id="jaam-wa-adjust-amount" name="amount" class="widefat" inputmode="numeric" required></p>
					<p><label for="jaam-wa-adjust-note"><?php esc_html_e( 'دلیل (اجباری — در لاگ کارکنان ثبت می‌شود):', 'jaamstore' ); ?></label>
					<textarea id="jaam-wa-adjust-note" name="note" rows="3" class="widefat" required></textarea></p>
					<div class="jaam-wa-dialog-foot">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت تراکنش', 'jaamstore' ); ?></button>
						<button type="button" class="button" data-wa-close><?php esc_html_e( 'انصراف', 'jaamstore' ); ?></button>
					</div>
				</form>
			</dialog>
		<?php endif; ?>
		<?php
	}

	/** Handle online top-up approve/reject submission. */
	public static function handle_topup_action(): void {
		if ( ! current_user_can( Schema::CAP_REVIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_topup_action' );
		$order_id  = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
		$decision  = sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) );
		$note      = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$raw_redir = sanitize_url( wp_unslash( $_POST['redirect'] ?? '' ) );
		$redirect  = '' !== $raw_redir ? wp_validate_redirect( $raw_redir, admin_url( 'admin.php?page=jaam-wallet-topups' ) ) : admin_url( 'admin.php?page=jaam-wallet-topups' );
		if ( 'approve' === $decision ) {
			$res    = TopUp::approve( $order_id, get_current_user_id(), $note );
			$notice = is_wp_error( $res ) ? 'error' : 'topup_approved';
		} elseif ( 'reject' === $decision ) {
			$res    = TopUp::reject( $order_id, get_current_user_id(), $note );
			$notice = is_wp_error( $res ) ? 'invalid' : 'topup_rejected';
		} else {
			$notice = 'invalid';
		}
		wp_safe_redirect( add_query_arg( 'jaam_notice', $notice, $redirect ) );
		exit;
	}

	/** Handle transfer approve/reject submission. */
	public static function handle_transfer_action(): void {
		if ( ! current_user_can( Schema::CAP_REVIEW ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_transfer_action' );
		$id       = absint( wp_unslash( $_POST['transfer_id'] ?? 0 ) );
		$decision = sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) );
		$note     = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$redirect = admin_url( 'admin.php?page=jaam-wallet-transfers' );
		if ( 'approve' === $decision ) {
			$raw_amt = sanitize_text_field( wp_unslash( $_POST['approved_amount'] ?? '' ) );
			$amt     = '' !== trim( $raw_amt ) ? Ledger::parse_amount( $raw_amt ) : null;
			$res     = Transfers::approve( $id, get_current_user_id(), $amt, $note );
			$notice  = is_wp_error( $res ) ? 'error' : 'approved';
		} elseif ( 'reject' === $decision ) {
			$res    = Transfers::reject( $id, get_current_user_id(), $note );
			$notice = is_wp_error( $res ) ? 'invalid' : 'rejected';
		} else {
			$notice = 'invalid';
		}
		wp_safe_redirect( add_query_arg( 'jaam_notice', $notice, $redirect ) );
		exit;
	}

	/** Handle manual admin credit/debit adjustment with optional Bale owner approval threshold. */
	public static function handle_adjust(): void {
		if ( ! current_user_can( Schema::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_adjust' );
		$user_id   = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$direction = sanitize_key( wp_unslash( $_POST['direction'] ?? '' ) );
		$amount    = Ledger::parse_amount( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '' ) ) );
		$note      = trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) );
		$raw_redir = sanitize_url( wp_unslash( $_POST['redirect'] ?? '' ) );
		$redirect  = '' !== $raw_redir ? wp_validate_redirect( $raw_redir, admin_url( 'admin.php?page=jaam-wallet-balances' ) ) : admin_url( 'admin.php?page=jaam-wallet-balances' );
		if ( $user_id <= 0 || ! ( get_userdata( $user_id ) instanceof \WP_User ) || ! in_array( $direction, array( 'credit', 'debit' ), true ) || $amount <= 0 || '' === $note ) {
			wp_safe_redirect( add_query_arg( 'jaam_notice', 'invalid', $redirect ) );
			exit;
		}
		$raw_token = is_string( $_POST['idem_token'] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_POST['idem_token'] ) ) ) : '';
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{12,64}$/D', $raw_token ) ) {
			wp_safe_redirect( add_query_arg( 'jaam_notice', 'invalid', $redirect ) );
			exit;
		}
		$token     = $raw_token;
		$threshold = Wallet::owner_approval_threshold();
		if ( $threshold > 0 && $amount >= $threshold && class_exists( Approval::class ) && Approval::owner() > 0 ) {
			Approval::check(
				'تعدیل دستی کیف پول: ' . ( 'credit' === $direction ? '+' : '-' ) . $amount . ' تومان (کاربر #' . $user_id . ')',
				$user_id . ':' . $direction . ':' . $amount . ':' . md5( $note ) . ':' . $token
			);
		}
		$kind = 'credit' === $direction ? 'admin_credit' : 'admin_debit';
		$idem = 'admin:' . get_current_user_id() . ':' . $user_id . ':' . $token;
		$tx   = Ledger::post( $user_id, $direction, $amount, $kind, 'user', $user_id, $idem, $note, get_current_user_id(), true );
		if ( is_wp_error( $tx ) ) {
			wp_safe_redirect( add_query_arg( 'jaam_notice', 'error', $redirect ) );
			exit;
		}
		if ( empty( $tx['duplicate'] ) ) {
			\JaamStore\Staff\Audit::log(
				'credit' === $direction ? 'شارژ دستی کیف پول' : 'کسر دستی کیف پول',
				'wallet',
				$user_id,
				$amount . ' تومان | ' . $note
			);
			do_action(
				'jaam_wallet_notify',
				'admin_adjust',
				array(
					'user_id'       => $user_id,
					'amount'        => $amount,
					'direction'     => $direction,
					'balance_after' => (int) $tx['balance_after'],
					'note'          => $note,
				)
			);
		}
		wp_safe_redirect( add_query_arg( 'jaam_notice', 'adjusted', $redirect ) );
		exit;
	}

	/** Handle freeze/unfreeze toggle for a user's wallet. */
	public static function handle_freeze(): void {
		if ( ! current_user_can( Schema::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_freeze' );
		$user_id   = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );
		$freeze    = '1' === sanitize_text_field( wp_unslash( $_POST['freeze'] ?? '0' ) );
		$reason    = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
		$raw_redir = sanitize_url( wp_unslash( $_POST['redirect'] ?? '' ) );
		$redirect  = '' !== $raw_redir ? wp_validate_redirect( $raw_redir, admin_url( 'admin.php?page=jaam-wallet-balances' ) ) : admin_url( 'admin.php?page=jaam-wallet-balances' );
		if ( $user_id <= 0 || ! ( get_userdata( $user_id ) instanceof \WP_User ) ) {
			wp_safe_redirect( add_query_arg( 'jaam_notice', 'invalid', $redirect ) );
			exit;
		}
		Ledger::freeze( $user_id, $freeze, $reason, get_current_user_id() );
		wp_safe_redirect( add_query_arg( 'jaam_notice', 'frozen', $redirect ) );
		exit;
	}

	/** Trigger manual full ledger reconciliation. */
	public static function handle_reconcile(): void {
		if ( ! current_user_can( Schema::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_reconcile' );
		$res    = Ledger::reconcile_all();
		$notice = empty( $res['anomalies'] ) ? 'reconciled_ok' : 'reconciled_warn';
		wp_safe_redirect( add_query_arg( 'jaam_notice', $notice, admin_url( 'admin.php?page=jaam-wallet' ) ) );
		exit;
	}
}
