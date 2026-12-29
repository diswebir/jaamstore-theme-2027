<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\{Ledger, Schema, Wallet};

/** Display wallet summary, recent ledger entries, and manual adjustment controls on WP user profiles. */
final class UserProfile {

	/** Hook into WordPress user profile rendering screens and admin notices. */
	public static function register(): void {
		add_action( 'show_user_profile', array( self::class, 'render' ) );
		add_action( 'edit_user_profile', array( self::class, 'render' ) );
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
	}

	/** Display wallet action feedback notices on profile.php and user-edit.php. */
	public static function render_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'profile', 'user-edit' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code.
		$code = isset( $_GET['jaam_notice'] ) && is_string( $_GET['jaam_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_notice'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$map = array(
			'adjusted' => array( 'success', __( 'تراکنش دستی کیف پول با موفقیت ثبت شد.', 'jaamstore' ) ),
			'frozen'   => array( 'warning', __( 'وضعیت کیف پول کاربر به‌روزرسانی شد.', 'jaamstore' ) ),
			'invalid'  => array( 'error', __( 'مبلغ یا دلیل تراکنش معتبر نیست.', 'jaamstore' ) ),
			'error'    => array( 'error', __( 'ثبت تراکنش دستی کیف پول ناموفق بود.', 'jaamstore' ) ),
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

	/** Render wallet section on user profile without nesting HTML forms. */
	public static function render( mixed $user ): void {
		if ( ! ( $user instanceof \WP_User ) || ! current_user_can( Schema::CAP_VIEW ) ) {
			return;
		}
		$wallet   = Ledger::wallet( $user->ID );
		$history  = Ledger::history( $user->ID, 'all', 1, 10 );
		$is_froz  = 'frozen' === $wallet['status'];
		$redirect = get_edit_user_link( $user->ID );
		?>
		<div class="jaam-wa-profile">
			<h2><?php esc_html_e( 'کیف پول جم استور', 'jaamstore' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th><?php esc_html_e( 'موجودی فعلی', 'jaamstore' ); ?></th>
					<td>
						<strong class="jaam-wa-profile-bal"><?php echo esc_html( Wallet::format_toman( $wallet['balance'] ) ); ?></strong>
						<span class="jaam-wa-pill <?php echo $is_froz ? 'is-rejected' : 'is-approved'; ?>">
							<?php echo $is_froz ? esc_html__( 'مسدود', 'jaamstore' ) : esc_html__( 'فعال', 'jaamstore' ); ?>
						</span>
					</td>
				</tr>
				<?php if ( current_user_can( Schema::CAP_MANAGE ) ) : ?>
					<tr>
						<th><?php esc_html_e( 'شارژ یا کسر دستی', 'jaamstore' ); ?></th>
						<td>
							<div class="jaam-wa-inline-controls" data-wa-profile-adjust>
								<select id="jaam-wap-dir">
									<option value="credit"><?php esc_html_e( 'شارژ دستی (+)', 'jaamstore' ); ?></option>
									<option value="debit"><?php esc_html_e( 'کسر دستی (−)', 'jaamstore' ); ?></option>
								</select>
								<input type="text" id="jaam-wap-amount" inputmode="numeric" placeholder="<?php esc_attr_e( 'مبلغ (تومان)', 'jaamstore' ); ?>">
								<input type="text" id="jaam-wap-note" placeholder="<?php esc_attr_e( 'دلیل (اجباری)', 'jaamstore' ); ?>" class="regular-text">
								<button
									type="button"
									class="button button-primary"
									data-wa-profile-submit
									data-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
									data-uid="<?php echo (int) $user->ID; ?>"
									data-redirect="<?php echo esc_url( $redirect ); ?>"
									data-nonce="<?php echo esc_attr( wp_create_nonce( 'jaam_wallet_adjust' ) ); ?>"
								><?php esc_html_e( 'ثبت تراکنش', 'jaamstore' ); ?></button>
								<button
									type="button"
									class="button"
									data-wa-profile-freeze
									data-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
									data-uid="<?php echo (int) $user->ID; ?>"
									data-freeze="<?php echo $is_froz ? '0' : '1'; ?>"
									data-redirect="<?php echo esc_url( $redirect ); ?>"
									data-nonce="<?php echo esc_attr( wp_create_nonce( 'jaam_wallet_freeze' ) ); ?>"
								><?php echo $is_froz ? esc_html__( 'رفع مسدودی کیف پول', 'jaamstore' ) : esc_html__( 'مسدود کردن کیف پول', 'jaamstore' ); ?></button>
							</div>
						</td>
					</tr>
				<?php endif; ?>
			</table>

			<?php if ( $history['items'] ) : ?>
				<h3><?php esc_html_e( '۱۰ تراکنش آخر', 'jaamstore' ); ?></h3>
				<table class="widefat striped jaam-wa-profile-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'تاریخ (شمسی)', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'نوع', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'مبلغ', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'مانده', 'jaamstore' ); ?></th>
							<th><?php esc_html_e( 'توضیح', 'jaamstore' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $history['items'] as $tx ) : ?>
							<tr>
								<td><?php echo esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', (int) $tx['created_at'] ) ); ?></td>
								<td><?php echo esc_html( Ledger::kind_label( (string) $tx['kind'] ) ); ?></td>
								<td class="<?php echo 'credit' === $tx['direction'] ? 'is-credit' : 'is-debit'; ?>">
									<?php echo esc_html( ( 'credit' === $tx['direction'] ? '+' : '−' ) . Wallet::format_toman( (int) $tx['amount'] ) ); ?>
								</td>
								<td><?php echo esc_html( Wallet::format_toman( (int) $tx['balance_after'] ) ); ?></td>
								<td><?php echo esc_html( (string) $tx['note'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
