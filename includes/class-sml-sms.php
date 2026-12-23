<?php
/**
 * SMS delivery of verification codes. Smart Login creates and checks its own
 * codes; Smart Nik SMS (see SML_SMS_Hub) sends them and owns the panel, the
 * patterns, the hourly limits and the report.
 *
 * SMS only reaches Iranian numbers, so it is in play only while Iran is an
 * allowed country.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_SMS {

	/**
	 * Whether Iran is one of the countries visitors can register from.
	 *
	 * @return bool
	 */
	public static function iran_allowed() {
		return in_array( SML_Iran::COUNTRY_ID, SML_Countries::allowed_ids(), true );
	}

	/**
	 * Whether codes can go out by SMS: Iran is allowed and the hub is ready.
	 *
	 * @param string $context 'verify' (sign-up / login) or 'reset' (password reset).
	 * @return bool
	 */
	public static function is_configured( $context = 'verify' ) {
		return self::iran_allowed() && SML_SMS_Hub::ready( self::message( $context ) );
	}

	/**
	 * Whether an SMS can reach this number: only Iranian (+98) ones.
	 *
	 * @param string $e164 e.g. +989123456789
	 * @return bool
	 */
	public static function can_send_to( $e164 ) {
		return 0 === strpos( (string) $e164, '+98' );
	}

	/**
	 * Number as people write it: 09123456789 for Iranian numbers,
	 * 00<country code><number> for everything else.
	 *
	 * @param string $e164 e.g. +989123456789
	 * @return string
	 */
	public static function local_receptor( $e164 ) {
		$digits = preg_replace( '/\D/', '', (string) $e164 );

		if ( 0 === strpos( $digits, '98' ) ) {
			return '0' . substr( $digits, 2 );
		}

		return '00' . $digits;
	}

	/**
	 * Display-safe form of a number for logs and screens: 0912 *** 6789.
	 *
	 * @param string $e164
	 * @return string
	 */
	public static function mask( $e164 ) {
		$local = self::local_receptor( $e164 );
		$len   = strlen( $local );

		if ( $len < 8 ) {
			return str_repeat( '*', $len );
		}

		return substr( $local, 0, 4 ) . ' *** ' . substr( $local, -4 );
	}

	/**
	 * Sends a verification code. Callers must not log or display the code.
	 *
	 * @param string $e164    Recipient, +989123456789.
	 * @param string $code    Digits only.
	 * @param string $context 'verify' (sign-up / login) or 'reset' (password reset).
	 * @return true|WP_Error The message of the error is safe to show to visitors;
	 *                       the reason only goes to the log. Codes:
	 *                       'sml_sms_throttled' — hourly limit reached;
	 *                       'sml_sms_uncertain' — it may have gone out, so the
	 *                       code must stay valid (see is_uncertain());
	 *                       'sml_sms_failed' — not sent.
	 */
	public static function send_code( $e164, $code, $context = 'verify' ) {
		$e164 = (string) $e164;
		$code = preg_replace( '/\D/', '', (string) $code );

		if ( '' === $e164 || '' === $code ) {
			return self::failed();
		}

		if ( ! self::iran_allowed() || ! self::can_send_to( $e164 ) ) {
			self::log( 'error', $e164, $context, 'FAILED: SMS only goes to Iranian (+98) numbers, while Iran is an allowed country.' );

			return self::failed();
		}

		$sent = apply_filters( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'smartnik_sms_send',
			null,
			array(
				'app'     => SML_SMS_Hub::APP,
				'message' => self::message( $context ),
				'phone'   => $e164,
				'code'    => $code,
			)
		);

		if ( true === $sent ) {
			self::log( 'info', $e164, $context, 'sent' );

			return true;
		}

		if ( ! is_wp_error( $sent ) ) {
			self::log( 'error', $e164, $context, 'FAILED: Smart Nik SMS is not active.' );

			return self::failed();
		}

		$data   = $sent->get_error_data();
		$reason = $sent->get_error_code() . ': ' . $sent->get_error_message()
			. ( is_array( $data ) && ! empty( $data['detail'] ) && is_scalar( $data['detail'] ) ? ' (' . $data['detail'] . ')' : '' );
		// A panel may repeat the request in its answer.
		$reason = str_replace( $code, '***', $reason );

		if ( 'limit' === $sent->get_error_code() ) {
			self::log( 'info', $e164, $context, 'skipped: ' . $reason );

			return new WP_Error( 'sml_sms_throttled', __( 'Too many codes have been requested for this number. Please try again later.', 'smart-login' ) );
		}

		if ( 'uncertain' === $sent->get_error_code() ) {
			self::log( 'error', $e164, $context, 'UNCERTAIN: ' . $reason );

			return new WP_Error( 'sml_sms_uncertain', self::generic_error() );
		}

		self::log( 'error', $e164, $context, 'FAILED: ' . $reason );

		return self::failed();
	}

	/**
	 * Whether a send failed in a way that may still have delivered the code. The
	 * visitor is told it failed, but can enter the code if it arrives.
	 *
	 * @param mixed $result Result of send_code().
	 * @return bool
	 */
	public static function is_uncertain( $result ) {
		return is_wp_error( $result ) && 'sml_sms_uncertain' === $result->get_error_code();
	}

	/** @return string The hub's name for the message of a context. */
	protected static function message( $context ) {
		return 'reset' === $context ? 'reset' : 'code';
	}

	protected static function failed() {
		return new WP_Error( 'sml_sms_failed', self::generic_error() );
	}

	protected static function generic_error() {
		return __( 'We could not send the SMS. Please try again in a few minutes.', 'smart-login' );
	}

	protected static function log( $level, $e164, $context, $text ) {
		SML_Log::write( $level, 'SMS', sprintf( 'to=%s purpose=%s %s', self::mask( $e164 ), $context, $text ) );
	}
}
