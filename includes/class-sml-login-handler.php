<?php
/**
 * Login AJAX endpoint: wp_signon wrapper with lockout tracking and
 * "blocked until verified" branching.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_Login_Handler {

	const NONCE_ACTION = 'sml_login';

	public static function init() {
		add_action( 'wp_ajax_nopriv_sml_login', array( __CLASS__, 'ajax_login' ) );
		add_filter( 'logout_redirect', array( __CLASS__, 'logout_redirect' ), 10, 2 );
		add_action( 'admin_init', array( 'SML_Phone', 'maybe_backfill_e164' ) );
	}

	/**
	 * A logout that does not say where to go (the admin bar, a plain
	 * wp_logout_url(), a theme's own link) would land on wp-login.php, which
	 * is not the page visitors know. Send it to the login page instead.
	 * An explicit redirect_to — a menu item, WooCommerce's My Account — is
	 * left untouched.
	 *
	 * @param string $redirect_to           Where WordPress is about to send the user.
	 * @param string $requested_redirect_to What the logout link asked for ('' if nothing).
	 * @return string
	 */
	public static function logout_redirect( $redirect_to, $requested_redirect_to ) {
		if ( '' !== (string) $requested_redirect_to ) {
			return $redirect_to;
		}

		$login_page = SML_Settings::form_page_url();

		// form_page_url() falls back to the site home when it cannot find the
		// form anywhere; in that case keep WordPress's own behaviour.
		if ( trailingslashit( $login_page ) === trailingslashit( home_url( '/' ) ) ) {
			return $redirect_to;
		}

		/**
		 * Filters where a visitor lands after logging out without a requested destination.
		 *
		 * @param string $login_page The login page.
		 */
		return (string) apply_filters( 'sml_logout_redirect', $login_page );
	}

	public static function ajax_login() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		// With sign-in by code only, a password is never accepted here.
		if ( SML_Login_Otp::password_refused() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in with the code we send you.', 'smart-login' ) ) );
		}

		// With a code as the second step, the password only proves the first half:
		// no session is opened until the code is confirmed.
		$defer = 'second' === SML_Login_Otp::mode();

		$mobile_tab = isset( $_POST['login_mode'] ) && 'mobile' === sanitize_key( wp_unslash( $_POST['login_mode'] ) );

		// The form only offers the chosen method; a request for the other one
		// is refused here too.
		if ( $mobile_tab && ! SML_Settings::login_allows_mobile() ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your username/email and password.', 'smart-login' ) ) );
		}
		if ( ! $mobile_tab && ! SML_Settings::login_allows_email() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in with your mobile number and password.', 'smart-login' ) ) );
		}
		$username   = isset( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
		$password   = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$e164       = '';

		if ( $mobile_tab ) {
			// "Mobile number" tab: country code + national number, as on the
			// registration form. The leading zero is dropped for the lookup.
			$country_id = isset( $_POST['phone_country'] ) ? sanitize_key( wp_unslash( $_POST['phone_country'] ) ) : '';
			if ( '' === $country_id ) {
				$country_id = SML_Countries::single();
			}
			$typed      = isset( $_POST['phone_number'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_number'] ) ) : '';
			$countries  = SML_Countries::all();

			if ( '' === preg_replace( '/\D/', '', SML_Iran::to_latin_digits( $typed ) ) || ! $password ) {
				wp_send_json_error( array( 'message' => __( 'Please enter your mobile number and password.', 'smart-login' ) ) );
			}

			$e164 = isset( $countries[ $country_id ] ) ? SML_Phone::e164_for( $countries[ $country_id ]['dial'], $typed ) : '';

			// An Iranian number of the wrong length can never match an account;
			// say so instead of a vague "incorrect password".
			if ( 0 === strpos( $e164, '+98' ) && 1 !== preg_match( '/^\+989\d{9}$/', $e164 ) ) {
				wp_send_json_error( array( 'message' => SML_Phone::iranian_mobile_error( $typed ) ) );
			}
			// Only used for the lockout key below; the sign-in itself goes by the
			// account found for this number, never by this string.
			$username = $e164;
		} else {
			// An email address typed with Persian digits is stored with ASCII
			// ones, so look it up that way. (Plain usernames are left as typed.)
			if ( false !== strpos( $username, '@' ) ) {
				$username = SML_Iran::to_latin_digits( $username );
			}

			if ( ! $username || ! $password ) {
				wp_send_json_error( array( 'message' => __( 'Please enter your username/email and password.', 'smart-login' ) ) );
			}
		}

		$bot_check = SML_Registration_Handler::check_bot_provider();
		if ( is_wp_error( $bot_check ) ) {
			wp_send_json_error( array( 'message' => $bot_check->get_error_message() ) );
		}

		// A mobile number can stand in for the username. Lockout counts by the
		// normalised number, so 0912…, +98912… and Persian digits share one
		// counter instead of each format getting its own attempts.
		if ( ! $mobile_tab && SML_Settings::login_allows_mobile() ) {
			$e164 = SML_Phone::parse_e164( $username );
		}
		$lock_key = '' !== $e164 ? $e164 : $username;
		$matched = '';
		if ( '' !== $e164 ) {
			// Accounts made by older versions have no E.164 copy yet.
			SML_Phone::maybe_backfill_e164();

			$matched = SML_Phone::login_for( $e164, $password );
			if ( '' !== $matched ) {
				$username = $matched;
			}
		}

		// A mobile number that matches no account (or whose password is wrong)
		// is a plain failure. wp_signon() is not called for it, so other
		// plugins' sign-in hooks never see a made-up username.
		$no_account = $mobile_tab && '' === $matched;

		$lock_check = SML_Lockout::check( $lock_key );
		if ( is_wp_error( $lock_check ) ) {
			wp_send_json_error( array( 'message' => $lock_check->get_error_message() ) );
		}

		if ( $no_account ) {
			$user = new WP_Error( 'sml_no_account', 'No account matches this number and password.' );
		} else {
			$user = self::authenticate( $username, $password, $defer );
		}

		// Passwords are stored with ASCII digits (see registration and reset),
		// so a password typed with Persian digits is retried converted. The
		// as-typed attempt goes first so older passwords that really contain
		// Persian digits keep working.
		$passthrough = false;
		if ( is_wp_error( $user ) && ! $no_account ) {
			$passthrough = self::is_passthrough_error( $user );

			// A passed-through error is not a wrong password, so there is
			// nothing to retry.
			if ( ! $passthrough ) {
				$latin_password = SML_Iran::to_latin_digits( $password );
				if ( $latin_password !== $password ) {
					$user = self::authenticate( $username, $latin_password, $defer );

					if ( is_wp_error( $user ) ) {
						$passthrough = self::is_passthrough_error( $user );
					}
				}
			}
		}

		if ( is_wp_error( $user ) && $passthrough ) {
			// Another plugin refused this sign-in for its own reason (an account
			// lock, a device limit…): show its message, with its link when it
			// has one, and do not count it as a failed password attempt.
			$link = self::extract_link( $user->get_error_message() );

			wp_send_json_error(
				array(
					'message'    => wp_strip_all_tags( $user->get_error_message() ),
					'link'       => $link['url'],
					'link_label' => $link['label'],
				)
			);
		}

		if ( is_wp_error( $user ) ) {
			SML_Lockout::register_failure( $lock_key );
			wp_send_json_error( array( 'message' => __( 'Incorrect username/email or password.', 'smart-login' ) ) );
		}

		SML_Lockout::clear( $lock_key );

		if ( ! self::role_allowed( $user ) ) {
			wp_logout();
			wp_send_json_error( array( 'message' => __( 'Your account type is not permitted to log in through this form.', 'smart-login' ) ) );
		}

		$redirect_to = SML_Page_Guard::validate_redirect( isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '' );
		$notice      = '';

		if ( $defer ) {
			// Password accepted: now the code. No cookie has been set yet.
			$prefer  = $mobile_tab || '' !== $e164 ? 'sms' : 'email';
			$channel = SML_Login_Otp::channel_for( $user, $prefer );
			$started = SML_Login_Otp::start( $user, $prefer, $lock_key, $redirect_to );
			if ( is_wp_error( $started ) ) {
				wp_send_json_error( array( 'message' => $started->get_error_message() ) );
			}

			// The password was right, so the visitor may see where the code went.
			wp_send_json_success( array_merge( $started, SML_Verification::destination( $user, $channel ) ) );
		}

		if ( 'none' !== SML_Verification::method() && ! SML_Verification::is_verified( $user->ID ) ) {
			if ( SML_Verification::has_verification_record( $user->ID ) ) {
				// A real Smart Login registration — the configured policy applies.
				$branch = self::verification_branch( $user->ID );

				if ( 'block' === $branch ) {
					wp_logout();

					// Rather than leaving the user on the login form with an
					// error, drop them straight onto the verify-code screen —
					// issuing a fresh code (respecting the resend cooldown,
					// so repeated login attempts can't spam their inbox) so
					// there's always something valid waiting for them there.
					$cooldown_check = SML_Verification::check_resend_cooldown( $user->ID );
					if ( ! is_wp_error( $cooldown_check ) ) {
						$issued = SML_Verification::issue( $user->ID );
						SML_Verification::deliver( $user, $issued, true, $redirect_to );
					}

					$row              = SML_Verification::get_row( $user->ID );
					$cooldown_seconds = (int) SML_Settings::get( 'resend_cooldown_seconds', 120 );
					$resend_available = ( $row && $row->last_sent_at )
						? ( strtotime( $row->last_sent_at . ' UTC' ) + $cooldown_seconds ) * 1000
						: ( time() + $cooldown_seconds ) * 1000;

					wp_send_json_error(
						SML_Verification::destination( $user, SML_Verification::channel_for( $user->ID ) ) + array(
							'code_expires_in'  => self::code_seconds_left( $row ),
							'message'          => 'sms' === SML_Verification::channel_for( $user->ID )
								? __( 'Please verify your mobile number to continue. We just sent you a verification code by SMS.', 'smart-login' )
								: __( 'Please verify your email address to continue. We just sent you a verification code.', 'smart-login' ),
							'unverified'       => true,
							'user_id'          => $user->ID,
							'resend_available' => $resend_available,
						)
					);
				}
			} else {
				// A pre-existing account from before this plugin was active.
				// It is never blocked, and by default nothing at all happens —
				// only new registrations are ever asked to verify. The two
				// other modes are opt-in.
				$legacy_mode = SML_Settings::get( 'legacy_unverified_prompt', 'none' );

				if ( 'prompt' === $legacy_mode ) {
					// They're already signed in (wp_signon succeeded). Show
					// the verify screen with a fresh code, plus a "Not now"
					// escape hatch the front end wires to the redirect.
					$cooldown_check = SML_Verification::check_resend_cooldown( $user->ID );
					if ( ! is_wp_error( $cooldown_check ) ) {
						$issued = SML_Verification::issue( $user->ID );
						SML_Verification::deliver( $user, $issued, true, $redirect_to );
					}

					$row              = SML_Verification::get_row( $user->ID );
					$cooldown_seconds = (int) SML_Settings::get( 'resend_cooldown_seconds', 120 );
					$resend_available = ( $row && $row->last_sent_at )
						? ( strtotime( $row->last_sent_at . ' UTC' ) + $cooldown_seconds ) * 1000
						: ( time() + $cooldown_seconds ) * 1000;

					wp_send_json_success(
						SML_Verification::destination( $user, SML_Verification::channel_for( $user->ID ) ) + array(
							'code_expires_in'  => self::code_seconds_left( $row ),
							'redirect'         => $redirect_to ?: ( SML_Settings::post_login_redirect_url() ?: home_url( '/' ) ),
							'message'          => __( 'Login successful.', 'smart-login' ),
							'soft_verify'      => true,
							'user_id'          => $user->ID,
							'resend_available' => $resend_available,
						)
					);
				} elseif ( 'email_only' === $legacy_mode && self::maybe_send_legacy_reminder( $user ) ) {
					$notice = __( "We noticed your email address isn't verified yet — we've sent you a verification email.", 'smart-login' );
				}
				// 'none': nothing — they just log in.
			}
		}

		wp_send_json_success(
			array(
				'redirect' => $redirect_to ?: ( SML_Settings::post_login_redirect_url() ?: home_url( '/' ) ),
				'message'  => __( 'Login successful.', 'smart-login' ),
				'notice'   => $notice,
			)
		);
	}

	/**
	 * Checks a username and password. Normally that is wp_signon(); when a code
	 * is still to follow (`$defer`), the password is checked without opening a
	 * session.
	 *
	 * @param string $username
	 * @param string $password
	 * @param bool   $defer
	 * @return WP_User|WP_Error
	 */
	protected static function authenticate( $username, $password, $defer ) {
		if ( $defer ) {
			return wp_authenticate( $username, $password );
		}

		return wp_signon(
			array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => true,
			),
			is_ssl()
		);
	}

	/**
	 * Whether another plugin wants this sign-in error shown as it is instead
	 * of the generic "incorrect username or password".
	 *
	 * @param WP_Error $error The error wp_signon() returned.
	 * @return bool
	 */
	protected static function is_passthrough_error( WP_Error $error ) {
		/**
		 * Filters whether a sign-in error is passed through to the visitor.
		 *
		 * @param bool     $passthrough Default false.
		 * @param WP_Error $error       The error returned by wp_signon().
		 */
		return (bool) apply_filters( 'sml_login_passthrough_error', false, $error );
	}

	/**
	 * First link in an HTML message: its address (http/https only) and its text.
	 *
	 * @param string $html
	 * @return array{url:string,label:string}
	 */
	protected static function extract_link( $html ) {
		$url   = '';
		$label = '';

		if ( 1 === preg_match( '/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', (string) $html, $m ) ) {
			$url   = $m[2];
			$label = trim( wp_strip_all_tags( $m[3] ) );
		} elseif ( 1 === preg_match( '/href\s*=\s*(["\'])(.*?)\1/i', (string) $html, $m ) ) {
			$url = $m[2];
		}

		$url = '' !== $url ? esc_url_raw( html_entity_decode( $url, ENT_QUOTES ), array( 'http', 'https' ) ) : '';

		return array(
			'url'   => $url,
			'label' => '' !== $url ? $label : '',
		);
	}

	/**
	 * Sends a pre-existing, never-verified user a verification email after
	 * a successful login — at most once per day, so logging in repeatedly
	 * doesn't spam their inbox.
	 *
	 * @param WP_User $user
	 * @return bool True if an email was actually sent this time.
	 */
	protected static function maybe_send_legacy_reminder( WP_User $user ) {
		// Deliberately does NOT set the `sml_email_verified` meta key: doing
		// so would make has_verification_record() treat this pre-existing
		// account as a real Smart Login registration on its next login and
		// subject it to the "block until verified" policy. is_verified()
		// already reads a missing key as unverified, so the key isn't
		// needed until the account actually verifies (which sets it to 1).

		$throttle_key = 'sml_legacy_reminder_' . $user->ID;
		if ( get_transient( $throttle_key ) ) {
			return false;
		}

		$issued = SML_Verification::issue( $user->ID );
		SML_Email::send_verification( $user, $issued['code'], $issued['token'], true );
		set_transient( $throttle_key, 1, DAY_IN_SECONDS );

		return true;
	}

	/**
	 * Whether this user's role is permitted to log in through the Smart
	 * Login form. An empty setting means no restriction — every role is
	 * allowed — so an unconfigured site never locks anyone out by accident.
	 *
	 * Shared with the verification and password-reset handlers so the
	 * restriction covers every code path that opens a session, not only
	 * this one.
	 *
	 * @param WP_User $user
	 * @return bool
	 */
	public static function role_allowed( WP_User $user ) {
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) SML_Settings::get( 'allowed_login_roles', '' ) ) ) );
		if ( ! $allowed ) {
			return true;
		}

		return (bool) array_intersect( $allowed, (array) $user->roles );
	}

	/**
	 * Resolves the "block until verified" setting (including the grace
	 * period) into a simple 'block' or 'allow' decision for this login.
	 *
	 * @param int $user_id
	 * @return string 'block'|'allow'
	 */
	protected static function verification_branch( $user_id ) {
		$mode = SML_Settings::get( 'block_until_verified', 'block' );

		if ( 'notice' === $mode ) {
			return 'allow';
		}

		if ( 'grace' === $mode ) {
			$grace_days = (int) SML_Settings::get( 'grace_period_days', 0 );
			if ( $grace_days <= 0 ) {
				return 'block';
			}
			$user = get_userdata( $user_id );
			$registered = strtotime( $user->user_registered . ' UTC' );
			$deadline   = $registered + ( $grace_days * DAY_IN_SECONDS );
			return time() < $deadline ? 'allow' : 'block';
		}

		return 'block';
	}

	/**
	 * How long the visitor's current verification code still works.
	 *
	 * @param object|null $row Verification row.
	 * @return int Seconds, 0 when there is no usable code.
	 */
	protected static function code_seconds_left( $row ) {
		return $row && $row->code_expires_at ? max( 0, strtotime( $row->code_expires_at . ' UTC' ) - time() ) : 0;
	}
}
