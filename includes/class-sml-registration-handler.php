<?php
/**
 * Registration AJAX endpoints: register, verify-code, resend.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_Registration_Handler {

	const NONCE_ACTION = 'sml_registration';

	/** Minimum seconds between form render and submit — anything faster is treated as a bot. */
	const HONEYPOT_MIN_SECONDS = 3;

	/**
	 * IP-scoped ceiling on verification-email resends, on top of the
	 * per-account cooldown. Stops one client from cycling through user IDs
	 * to email-bomb arbitrary inboxes every cooldown window.
	 */
	const RESEND_IP_LIMIT  = 5;
	const RESEND_IP_WINDOW = 600; // 10 minutes.

	/**
	 * Registrations per IP while verifying by SMS (each one sends a text).
	 */
	const SMS_REGISTER_LIMIT  = 10;
	/** Transient: random token => the unverified account its browser may replace. */
	const REPLACE_PREFIX = 'sml_replace_';
	const SMS_REGISTER_WINDOW = 3600; // 1 hour.

	public static function init() {
		add_action( 'wp_ajax_nopriv_sml_register', array( __CLASS__, 'ajax_register' ) );
		add_action( 'wp_ajax_nopriv_sml_verify_code', array( __CLASS__, 'ajax_verify_code' ) );
		add_action( 'wp_ajax_nopriv_sml_resend', array( __CLASS__, 'ajax_resend' ) );
		add_action( 'wp_ajax_sml_resend', array( __CLASS__, 'ajax_resend' ) );
	}

	public static function ajax_register() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! SML_Settings::get( 'enable_registration' ) ) {
			wp_send_json_error( array( 'message' => __( 'Registration is currently disabled.', 'smart-login' ) ) );
		}

		$bot_check = self::check_bot_protection();
		if ( is_wp_error( $bot_check ) ) {
			wp_send_json_error( array( 'message' => $bot_check->get_error_message() ) );
		}

		$first_name    = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name     = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email         = isset( $_POST['email'] ) ? sanitize_email( SML_Iran::to_latin_digits( wp_unslash( $_POST['email'] ) ) ) : '';
		$country_id    = isset( $_POST['phone_country'] ) ? sanitize_key( wp_unslash( $_POST['phone_country'] ) ) : '';
		$typed_phone   = isset( $_POST['phone_number'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_number'] ) ) : '';
		$national_id   = isset( $_POST['national_id'] ) ? preg_replace( '/[^0-9]/', '', SML_Iran::to_latin_digits( wp_unslash( $_POST['national_id'] ) ) ) : '';
		$password      = isset( $_POST['password'] ) ? SML_Iran::to_latin_digits( (string) wp_unslash( $_POST['password'] ) ) : '';

		// Boxes the admin hid are ignored whatever the request carries. Without a
		// password box the account gets a long random one; its owner signs in
		// with codes.
		if ( SML_Settings::register_email_hidden() ) {
			$email = '';
			unset( $_POST['email'] );
		}
		if ( SML_Settings::register_password_hidden() ) {
			$password = wp_generate_password( 24, true, false );
		}

		// When verifying by mobile the email is optional: an empty one gets a
		// placeholder below. One that is entered must still be a real address.
		$mobile_mode = 'mobile' === SML_Verification::method();
		$email_given = isset( $_POST['email'] ) && '' !== trim( (string) wp_unslash( $_POST['email'] ) );

		// With one allowed country the form has no selector, so it is filled in
		// here; the number is reduced to its national digits whatever way it
		// was typed (+98…, 0098…, 0912…, 912…, Persian digits).
		$countries = SML_Countries::all();
		if ( '' === $country_id ) {
			$country_id = SML_Countries::single();
		}
		$phone_number = SML_Phone::national_digits( isset( $countries[ $country_id ] ) ? $countries[ $country_id ]['dial'] : '', $typed_phone );
		$has_phone    = '' !== $phone_number;

		// The detail that is not a way to sign in is optional, unless
		// verification needs it (see SML_Verification::email_required()).
		if ( ! $first_name || ! $last_name || ( ! $email_given && SML_Verification::email_required() ) || ( ! $has_phone && SML_Verification::phone_required() ) || ! $password ) {
			wp_send_json_error( array( 'message' => __( 'Please fill in all fields.', 'smart-login' ) ) );
		}

		// Same minimum the password-reset flow enforces — a form that gates
		// Cart and Checkout must not accept a one-character password.
		if ( strlen( $password ) < SML_Password_Reset_Handler::MIN_PASSWORD_LENGTH ) {
			wp_send_json_error(
				array(
					/* translators: %d: minimum password length */
					'message' => sprintf( __( 'Password must be at least %d characters.', 'smart-login' ), SML_Password_Reset_Handler::MIN_PASSWORD_LENGTH ),
				)
			);
		}

		if ( $email_given && ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'smart-login' ) ) );
		}

		if ( $email_given && SML_Disposable_Email::is_disposable( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Temporary or disposable email addresses are not allowed. Please register with a permanent email address.', 'smart-login' ) ) );
		}

		// "Change number" on the code step: this browser's own unfinished
		// account gives way to the corrected one.
		self::discard_unfinished( isset( $_POST['replace_token'] ) ? sanitize_text_field( wp_unslash( $_POST['replace_token'] ) ) : '' );

		$phone_dial = '';
		$iran_rules = false;

		if ( $has_phone ) {
			if ( ! isset( $countries[ $country_id ] ) || ! SML_Countries::is_allowed( $country_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Registration from the selected country is not available.', 'smart-login' ) ) );
			}

			$phone_dial = $countries[ $country_id ]['dial'];

			$phone_check = SML_Phone::validate( $country_id, $phone_number );
			if ( is_wp_error( $phone_check ) ) {
				wp_send_json_error( array( 'message' => $phone_check->get_error_message() ) );
			}

			$iran_rules = SML_Iran::applies_to( $country_id );
			if ( $iran_rules ) {
				$phone_number = SML_Iran::normalize_mobile( $phone_number );

				// Optional means "may be left empty", not "may be wrong": anything
				// that is entered is still checked and must be unique.
				if ( '' !== $national_id || SML_Iran::national_id_required() ) {
					if ( ! SML_Iran::is_valid_national_id( $national_id ) ) {
						wp_send_json_error( array( 'message' => __( 'Please enter a valid national ID (10 digits).', 'smart-login' ) ) );
					}

					if ( SML_Iran::national_id_exists( $national_id ) ) {
						wp_send_json_error( array( 'message' => __( 'An account with that national ID already exists.', 'smart-login' ) ) );
					}
				}
			}
		}

		if ( $email_given && email_exists( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'An account with that email already exists.', 'smart-login' ) ) );
		}

		// E.164 form of the number (one trunk zero dropped), kept on every
		// account so switching the verification method later needs no migration.
		$phone_e164 = $has_phone ? '+' . preg_replace( '/\D/', '', $phone_dial ) . preg_replace( '/^0/', '', $phone_number ) : '';

		if ( $mobile_mode && $has_phone ) {
			// SMS only reaches Iranian numbers: one from elsewhere cannot get a code
			// by SMS, so that visitor verifies by email instead.
			if ( ! $email_given && ! SML_SMS::can_send_to( $phone_e164 ) ) {
				wp_send_json_error( array( 'message' => __( 'SMS verification is only available for Iranian mobile numbers. Please enter an email address instead.', 'smart-login' ) ) );
			}

			// Only a *verified* owner blocks the number: otherwise anyone could
			// register a stranger's number and lock them out of signing up.
			$owners = get_users(
				array(
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'AND',
						array( 'key' => 'sml_phone_e164', 'value' => $phone_e164 ),
						array( 'key' => 'sml_email_verified', 'value' => '1' ),
					),
					'number'      => 1,
					'fields'      => 'ID',
					'count_total' => false,
				)
			);
			if ( $owners ) {
				wp_send_json_error( array( 'message' => __( 'An account with that mobile number already exists.', 'smart-login' ) ) );
			}

			// Every account created here costs an SMS, so cap it per IP.
			$sms_rate = SML_Rate_Limit::check( 'sms_register', self::SMS_REGISTER_LIMIT, self::SMS_REGISTER_WINDOW );
			if ( is_wp_error( $sms_rate ) ) {
				wp_send_json_error( array( 'message' => $sms_rate->get_error_message() ) );
			}
			SML_Rate_Limit::record( 'sms_register', self::SMS_REGISTER_WINDOW );
		}

		$placeholder_email = false;
		if ( ! $email_given ) {
			$placeholder_email = true;
			$email             = 'm' . substr( md5( $phone_e164 . wp_generate_password( 12, false ) ), 0, 14 ) . '@mobile.invalid';
		}

		$username = self::generate_username( $first_name, $last_name, $email );

		// wp_insert_user() itself never emails anyone, but WooCommerce (and
		// some themes) hook `user_register` to fire their own "welcome to
		// the site" email synchronously inside it. That races our own
		// verification-gated flow — the account isn't verified yet, so no
		// welcome email should go out until SML_Email::send_welcome() does
		// after the code/link is confirmed. Short-circuiting wp_mail() for
		// the duration of this one call blocks it regardless of which
		// plugin or hook is actually sending it.
		add_filter( 'pre_wp_mail', '__return_true' );
		$user_id = wp_insert_user(
			array(
				'user_login'  => $username,
				'user_email'  => $email,
				'user_pass'   => $password,
				'first_name'  => $first_name,
				'last_name'   => $last_name,
				'display_name' => trim( $first_name . ' ' . $last_name ),
				'role'        => SML_Settings::safe_default_role(),
			)
		);
		remove_filter( 'pre_wp_mail', '__return_true' );

		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( array( 'message' => $user_id->get_error_message() ) );
		}

		update_user_meta( $user_id, 'sml_email_verified', 0 );
		if ( $has_phone ) {
			update_user_meta( $user_id, 'sml_phone', $phone_dial . ' ' . SML_Phone::format( $phone_number ) );
			update_user_meta( $user_id, 'sml_phone_e164', $phone_e164 );
		}
		if ( $placeholder_email ) {
			update_user_meta( $user_id, 'sml_placeholder_email', 1 );
		}
		if ( $iran_rules && '' !== $national_id ) {
			update_user_meta( $user_id, SML_Iran::NATIONAL_META, $national_id );
		}

		$redirect_to = SML_Page_Guard::validate_redirect( isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '' );

		// Verification switched off: the account is active and signed in at once.
		// It is recorded as verified (so changing the method later never locks
		// these people out) together with how it got that way.
		if ( 'none' === SML_Verification::method() ) {
			update_user_meta( $user_id, 'sml_email_verified', 1 );
			update_user_meta( $user_id, 'sml_verified_via', 'none' );

			$new_user = get_user_by( 'id', $user_id );
			$landing  = $redirect_to ?: ( SML_Settings::post_login_redirect_url() ?: home_url( '/' ) );

			if ( ! SML_Login_Handler::role_allowed( $new_user ) ) {
				wp_send_json_success(
					array(
						'channel'   => 'none',
						'logged_in' => false,
						'message'   => __( 'Your account has been created, but your account type is not permitted to log in through this form.', 'smart-login' ),
						'redirect'  => $redirect_to ?: wp_login_url(),
					)
				);
			}

			wp_set_current_user( $user_id );
			wp_set_auth_cookie( $user_id );

			wp_send_json_success(
				array(
					'channel'   => 'none',
					'logged_in' => true,
					'message'   => __( 'Your account has been created. You are now logged in.', 'smart-login' ),
					'redirect'  => $landing,
				)
			);
		}

		$issued = SML_Verification::issue( $user_id );
		$user   = get_user_by( 'id', $user_id );
		$sent   = SML_Verification::deliver( $user, $issued, false, $redirect_to );

		$warning = '';
		if ( SML_SMS::is_uncertain( $sent ) ) {
			// It may still arrive, so the account and its code stay.
			$warning = $sent->get_error_message();
			$sent    = 'sms';
		}

		if ( is_wp_error( $sent ) ) {
			// No code reached them, so don't leave a dead unverified account
			// behind: they can simply submit the form again.
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user_id );
			SML_Log::write( 'error', 'Register', sprintf( 'Account #%d removed again: the verification code could not be delivered (%s).', $user_id, $sent->get_error_message() ) );
			wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
		}

		$replace_token = wp_generate_password( 32, false, false );
		set_transient( self::REPLACE_PREFIX . $replace_token, $user_id, HOUR_IN_SECONDS );

		wp_send_json_success(
			SML_Verification::destination( $user, $sent, false ) + array(
				'channel'          => $sent,
				'warning'          => $warning,
				'replace_token'    => $replace_token,
				'code_expires_in'  => SML_Verification::code_lifetime(),
				'user_id'          => $user_id,
				'code_expires_at'  => $issued['code_expires_at'] * 1000,
				'resend_available' => ( time() + (int) SML_Settings::get( 'resend_cooldown_seconds', 60 ) ) * 1000,
				'code_length'      => (int) SML_Settings::get( 'code_length', 6 ),
			)
		);
	}

	/**
	 * Deletes the account a visitor has just created but not verified, so they
	 * can go back and correct a mistyped number or email. Needs the random
	 * token only their browser was given, and never touches an account that
	 * has been verified since.
	 *
	 * @param string $token
	 */
	protected static function discard_unfinished( $token ) {
		if ( 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			return;
		}

		$user_id = (int) get_transient( self::REPLACE_PREFIX . $token );
		delete_transient( self::REPLACE_PREFIX . $token );

		if ( ! $user_id || ! get_user_by( 'id', $user_id ) || SML_Verification::is_verified( $user_id ) || ! SML_Verification::get_row( $user_id ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user_id );
	}

	public static function ajax_verify_code() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		if ( ! $user_id || ! $code ) {
			wp_send_json_error( array( 'message' => __( 'Missing verification data.', 'smart-login' ) ) );
		}

		$result = SML_Verification::verify_code( $user_id, $code );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$user = get_user_by( 'id', $user_id );
		SML_Email::send_welcome( $user );

		$redirect_to = SML_Page_Guard::validate_redirect( isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '' );

		// "Roles allowed to log in" must gate every path that opens a
		// session, not just ajax_login() — the email is now verified, but a
		// disallowed role is not signed in through this form.
		if ( ! SML_Login_Handler::role_allowed( $user ) ) {
			wp_send_json_error(
				array(
					'message'  => __( 'Your email has been verified, but your account type is not permitted to sign in through this form.', 'smart-login' ),
					'redirect' => $redirect_to ?: wp_login_url(),
				)
			);
		}

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id );

		wp_send_json_success(
			array(
				'message'  => __( 'Your email has been verified.', 'smart-login' ),
				'redirect' => $redirect_to ?: ( SML_Settings::post_login_redirect_url() ?: home_url( '/' ) ),
			)
		);
	}

	public static function ajax_resend() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$user_id          = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$cooldown_seconds = (int) SML_Settings::get( 'resend_cooldown_seconds', 120 );
		$code_expiry      = (int) SML_Settings::get( 'code_expiry_minutes', 10 );

		// Default payload for every non-issuing outcome — a missing account,
		// an already-verified account, and a genuine resend all return the
		// same shape so the endpoint can't be used to probe account state
		// (the forgot-password flow is enumeration-safe the same way).
		$response = array(
			'code_expires_at'  => ( time() + $code_expiry * MINUTE_IN_SECONDS ) * 1000,
			'code_expires_in'  => $code_expiry * MINUTE_IN_SECONDS,
			'resend_available' => ( time() + $cooldown_seconds ) * 1000,
		);

		// IP-scoped throttle, independent of the per-account cooldown below.
		$rate_check = SML_Rate_Limit::check( 'resend', self::RESEND_IP_LIMIT, self::RESEND_IP_WINDOW );
		if ( is_wp_error( $rate_check ) ) {
			wp_send_json_error( array( 'message' => $rate_check->get_error_message() ) );
		}
		SML_Rate_Limit::record( 'resend', self::RESEND_IP_WINDOW );

		$user = $user_id ? get_user_by( 'id', $user_id ) : false;

		// Only a real, still-unverified account actually gets another email.
		if ( $user && ! SML_Verification::is_verified( $user_id ) ) {
			$cooldown_check = SML_Verification::check_resend_cooldown( $user_id );

			if ( is_wp_error( $cooldown_check ) ) {
				// Still inside the per-account cooldown: no email goes out,
				// and the answer is the untouched generic payload. Returning
				// either a "wait N seconds" error or the true remaining time
				// would confirm that this user ID exists and is unverified —
				// exactly the probe the uniform response exists to prevent.
				// The cost is that a real user mid-cooldown sees a countdown
				// up to one full cooldown long rather than the exact
				// remainder; the resend still works the moment it elapses.
				wp_send_json_success( $response );
			}

			$redirect_to = SML_Page_Guard::validate_redirect( isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '' );

			$issued = SML_Verification::issue( $user_id );
			SML_Verification::deliver( $user, $issued, true, $redirect_to );

			$response['code_expires_at']  = $issued['code_expires_at'] * 1000;
			$response['resend_available'] = ( time() + $cooldown_seconds ) * 1000;
		}

		wp_send_json_success( $response );
	}

	/**
	 * Registration's full bot gate: honeypot + configured provider. The two
	 * halves are also callable on their own — the login / forgot-password /
	 * reset forms run only the provider half (they have no honeypot fields).
	 *
	 * @return true|WP_Error
	 */
	public static function check_bot_protection() {
		$honeypot = self::check_honeypot();
		if ( is_wp_error( $honeypot ) ) {
			return $honeypot;
		}

		return self::check_bot_provider();
	}

	/**
	 * Hidden-field + time-trap honeypot. Only the registration form carries
	 * the `sml_hp` / `sml_ts` inputs this reads.
	 *
	 * @return true|WP_Error
	 */
	public static function check_honeypot() {
		if ( ! SML_Settings::get( 'enable_honeypot' ) ) {
			return true;
		}

		$hp = isset( $_POST['sml_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['sml_hp'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $hp ) {
			return new WP_Error( 'sml_bot_detected', __( 'Submission rejected.', 'smart-login' ) );
		}

		$rendered_at = isset( $_POST['sml_ts'] ) ? absint( $_POST['sml_ts'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $rendered_at || ( time() - (int) round( $rendered_at / 1000 ) ) < self::HONEYPOT_MIN_SECONDS ) {
			return new WP_Error( 'sml_bot_detected', __( 'Submission rejected.', 'smart-login' ) );
		}

		return true;
	}

	/**
	 * The configured bot-protection provider (Google reCAPTCHA v3 /
	 * Cloudflare Turnstile), if any. Reads the `sml_bot_token` field that
	 * every form now includes. Safe to call when no provider is configured.
	 *
	 * @return true|WP_Error
	 */
	public static function check_bot_provider() {
		$provider_key = SML_Settings::get( 'bot_protection_provider', 'none' );
		if ( 'none' === $provider_key ) {
			return true;
		}

		$provider = SML_Loader::bot_provider( $provider_key );
		if ( ! $provider ) {
			return true;
		}

		$token = isset( $_POST['sml_bot_token'] ) ? sanitize_text_field( wp_unslash( $_POST['sml_bot_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $provider->verify( $token ) ) {
			return new WP_Error( 'sml_bot_detected', __( 'Bot verification failed. Please try again.', 'smart-login' ) );
		}

		return true;
	}

	/**
	 * The registration form collects name/email/phone, not a username, so
	 * one is derived here — from the name first, falling back to the email
	 * local part — and de-duplicated with a numeric suffix if taken.
	 *
	 * @param string $first_name
	 * @param string $last_name
	 * @param string $email
	 * @return string
	 */
	protected static function generate_username( $first_name, $last_name, $email ) {
		// Strict mode keeps only a-z, 0-9 and a few symbols, so a name written in
		// Persian (or any non-Latin script) leaves just the joining dot behind.
		// Strip what is left over and fall back step by step.
		$clean = function ( $value ) {
			return trim( sanitize_user( strtolower( (string) $value ), true ), '._-' );
		};

		$base = $clean( $first_name . '.' . $last_name );

		if ( '' === $base && false !== strpos( $email, '@' ) ) {
			$base = $clean( substr( $email, 0, strpos( $email, '@' ) ) );
		}

		if ( '' === $base ) {
			$base = 'user' . wp_rand( 1000, 9999 );
		}

		$username = $base;
		$suffix   = 1;

		while ( username_exists( $username ) ) {
			$username = $base . $suffix;
			$suffix++;
		}

		return $username;
	}
}
