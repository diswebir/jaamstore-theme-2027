<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** One short-lived, session-bound ticket. Only the private owner chat may decide. */
final class Approval {
	public static function owner(): int {
		return defined( 'JAAM_OWNER_ID' ) ? absint( constant( 'JAAM_OWNER_ID' ) ) : 0;
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && ( ! self::owner() || self::owner() === get_current_user_id() );
	}

	private static function chat(): string {
		return defined( 'JAAM_OWNER_CHAT' ) ? (string) constant( 'JAAM_OWNER_CHAT' ) : '';
	}

	public static function stop(): void {
		wp_die( esc_html__( 'عملیات متوقف شد. مالک باید پیام بله را بررسی کند؛ پس از تأیید، همین عملیات را در همین نشست تکرار کنید. در صورت نبود پیام، اتصال و تنظیمات مالک را بررسی کنید.', 'jaamstore' ), '', array( 'response' => 403 ) );
	}

	/** Pull explicit replies only on retry. Use a dedicated bot without a webhook. */
	private static function replies(): void {
		$offset   = (int) get_option( 'jaam_bale_offset', 0 );
		$response = wp_safe_remote_post(
			'https://tapi.bale.ai/bot' . Bale::token() . '/getUpdates',
			array(
				'timeout'     => 6,
				'redirection' => 0,
				'body'        => array(
					'offset'  => $offset,
					'limit'   => 100,
					'timeout' => 0,
				),
			)
		);
		$data     = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || empty( $data['ok'] ) || ! is_array( $data['result'] ?? null ) ) {
			return;
		}
		foreach ( $data['result'] as $update ) {
			$offset = max( $offset, 1 + (int) ( $update['update_id'] ?? 0 ) );
			$m      = $update['message'] ?? array();
			if ( (string) ( $m['from']['id'] ?? '' ) !== self::chat() || (string) ( $m['chat']['id'] ?? '' ) !== self::chat() || ! preg_match( '~^/(approve|deny) ([a-f0-9]{24})$~D', trim( (string) ( $m['text'] ?? '' ) ), $match ) ) {
				continue;
			}
			$key = 'jaam_decision_' . $match[2];
			if ( get_transient( 'jaam_open_' . $match[2] ) && ! get_transient( $key ) ) {
				set_transient( $key, $match[1], 300 );
				Audit::log( 'پاسخ مالک: ' . $match[1], 'security', self::owner(), substr( $match[2], 0, 8 ), get_userdata( self::owner() ) );
			}
		}
		update_option( 'jaam_bale_offset', $offset, false );
	}

	public static function check( string $event, string $binding = '' ): void {
		if ( ! self::owner() || ( defined( 'JAAM_BALE_RECOVERY' ) && true === constant( 'JAAM_BALE_RECOVERY' ) ) ) {
			return;
		}
		if ( ! preg_match( '/^[1-9][0-9]{0,19}$/D', self::chat() ) || ! preg_match( '/^[A-Za-z0-9:_-]{10,200}$/D', Bale::token() ) ) {
			self::stop();
		}
		$actor = get_current_user_id();
		$key   = 'jaam_request_' . wp_hash( serialize( array( self::owner(), self::chat(), $actor, wp_get_session_token(), $event, $binding ) ) );
		$id    = get_transient( $key );
		if ( $id ) {
			self::replies();
			$choice = get_transient( 'jaam_decision_' . $id );
			if ( $choice && get_transient( 'jaam_open_' . $id ) && delete_transient( $key ) ) {
				delete_transient( 'jaam_open_' . $id );
				delete_transient( 'jaam_decision_' . $id );
				if ( 'approve' === $choice ) {
					Audit::log( 'مصرف مجوز مالک', 'security', 0, $event );
					return;
				}
			}
			self::stop();
		}
		$id = bin2hex( random_bytes( 12 ) );
		set_transient( $key, $id, 300 );
		set_transient( 'jaam_open_' . $id, 1, 300 );
		$text = "درخواست مجوز • ۵ دقیقه\n" . $event . "\nکاربر #" . $actor . "\n" . wp_date( 'Y-m-d H:i:s' ) . "\nبرای تأیید ارسال کنید:\n/approve " . $id . "\nبرای رد:\n/deny " . $id;
		if ( ! Bale::send( self::chat(), $text ) ) {
			delete_transient( $key );
			delete_transient( 'jaam_open_' . $id );
		}
		Audit::log( 'درخواست مجوز مالک', 'security', 0, $event );
		self::stop();
	}
}
