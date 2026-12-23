<?php
/**
 * Settings accessor. Wraps the single `sml_login_settings` option.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_Settings {

	const OPTION_NAME = 'sml_login_settings';

	/** Gateway settings of 1.x. Nothing reads them any more (see SML_SMS_Hub::finish_upgrade()). */
	const LEGACY_SMS = array( 'sms_provider', 'sms_api_key', 'sms_username', 'sms_sender', 'sms_template', 'sms_code_variable', 'sms_hourly_limit', 'sms_reset_template', 'sms_message', 'sms_reset_message', 'sms_site' );

	/**
	 * Default values for every field declared in the admin settings schema.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'enable_registration'      => 1,
			'enable_login_form'        => 1,
			'default_role'             => 'subscriber',
			'login_redirect_page_id'   => 0,
			'allowed_countries'        => SML_Countries::default_allowed_csv(),
			'button_bg_color'          => '#111114',
			'button_text_color'        => '#ffffff',
			'button_hover_color'       => '',
			'form_design'              => 'minimal',
			'form_logo'                => 'none',
			'form_logo_id'             => 0,
			'form_logo_height'         => 56,
			'design_panel_title'       => '',
			'design_panel_text'        => '',
			'form_terms_note'          => 0,
			'terms_page_id'            => 0,
			'block_disposable_emails'  => 1,
			'disposable_email_domains' => implode( "\n", SML_Disposable_Email::default_domains() ),
			'allowed_login_roles'      => '',
			'convert_digits_sitewide'  => 1,
			'login_identifier'         => 'both',
			'login_otp'                => 'off',
			'register_hide_email'      => 0,
			'register_hide_password'   => 0,
			'enable_iran_fields'       => 0,
			'iran_national_id_required' => 1,

			// Google login.
			'enable_google_login'      => 0,
			'google_client_id'         => '',
			'google_client_secret'     => '',
			'google_link_existing'     => 1,
			'google_allow_admin_roles' => 0,
			'google_remember_session'  => 1,

			// Verification.
			'verification_method'      => 'email',
			'code_length'              => 6,
			'code_expiry_minutes'      => 10,
			'link_expiry_minutes'      => 30,
			'resend_cooldown_seconds'  => 120,
			'block_until_verified'     => 'block',
			'grace_period_days'        => 0,
			'legacy_unverified_prompt' => 'none',
			'verify_intro_text'        => __( 'We sent a verification code to your email. Enter it below, or click the link in the email.', 'smart-login' ),

			// Security.
			'max_code_attempts'        => 5,
			'login_lockout_threshold'  => 5,
			'lockout_duration_minutes' => 15,
			'enable_honeypot'          => 1,
			'bot_protection_provider'  => 'none',
			'bot_site_key'             => '',
			'bot_secret_key'           => '',
			'recaptcha_threshold'      => 0.5,

			// Emails.
			'from_name'                => get_bloginfo( 'name' ),
			'from_email'               => get_bloginfo( 'admin_email' ),
			'verify_subject'           => __( 'Verify your email for {site_name}', 'smart-login' ),
			'verify_body'              => __( "Hi {user},\n\nUse the code below to verify your email address. It expires in {expiry_minutes} minutes.\n\n{code}\n\nOr verify instantly with the button below.\n\n{link}", 'smart-login' ),
			'resend_subject'           => __( 'Your new verification code for {site_name}', 'smart-login' ),
			'resend_body'              => __( "Hi {user},\n\nHere is your new verification code. It expires in {expiry_minutes} minutes.\n\n{code}\n\nOr verify instantly with the button below.\n\n{link}", 'smart-login' ),
			'welcome_subject'          => __( 'Welcome to {site_name}', 'smart-login' ),
			'welcome_body'             => __( "Hi {user},\n\nYour email has been verified and your account is now active.", 'smart-login' ),
			'reset_subject'            => __( 'Reset your password for {site_name}', 'smart-login' ),
			'reset_body'               => __( "Hi {user},\n\nWe received a request to reset your password. This link can only be used once and expires soon.\n\n{link}\n\nIf you didn't request this, you can safely ignore this email — your password won't be changed.", 'smart-login' ),
			'google_linked_subject'    => __( 'Google sign-in was added to your {site_name} account', 'smart-login' ),
			'google_linked_body'       => __( "Hi {user},\n\nYour Google account was just linked to your {site_name} account, so you can now sign in with Google as well as with your password.\n\nIf this wasn't you, reset your password straight away and contact us.", 'smart-login' ),
			'email_footer_name'        => '',
			'email_footer_text'        => '',

			// WooCommerce (only relevant if WooCommerce is active).
			'wc_replace_login'         => 0,
			'wc_replace_register'      => 0,
			'login_page_id'            => 0,
			'require_login_cart'       => 1,
			'require_login_checkout'   => 1,

			// Advanced.
			'delete_data_on_uninstall' => 0,
			'enable_debug_log'         => 0,
			'log_level'                => 'errors',
		);
	}

	/**
	 * @return array Full, defaults-merged settings array.
	 */
	public static function all() {
		$saved = get_option( self::OPTION_NAME, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * @param string $key
	 * @param mixed  $fallback
	 * @return mixed
	 */
	public static function get( $key, $fallback = '' ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/** @return array Gateway settings of 1.x that are still in the database. */
	public static function legacy_sms() {
		$saved = get_option( self::OPTION_NAME, array() );

		return is_array( $saved ) ? array_intersect_key( $saved, array_flip( self::LEGACY_SMS ) ) : array();
	}

	/**
	 * The look of the form.
	 *
	 * @return string 'minimal'|'google'|'soft'|'split'
	 */
	public static function form_design() {
		$value = (string) self::get( 'form_design', 'minimal' );

		return in_array( $value, array( 'google', 'soft', 'split' ), true ) ? $value : 'minimal';
	}

	/**
	 * The button colours as CSS custom properties, for a style attribute.
	 *
	 * @return string e.g. "--sml-accent:#111114;--sml-accent-fg:#ffffff;" (unescaped).
	 */
	public static function button_css_vars() {
		$css = '';

		foreach ( array(
			'button_bg_color'    => '--sml-accent',
			'button_text_color'  => '--sml-accent-fg',
			'button_hover_color' => '--sml-accent-hover',
		) as $key => $property ) {
			$color = sanitize_hex_color( (string) self::get( $key ) );
			if ( $color ) {
				$css .= $property . ':' . $color . ';';
			}
		}

		return $css;
	}

	/**
	 * What the Smart Login form signs visitors in with.
	 *
	 * @return string 'both'|'email'|'mobile'
	 */
	public static function login_identifier() {
		$value = (string) self::get( 'login_identifier', 'both' );

		return in_array( $value, array( 'email', 'mobile' ), true ) ? $value : 'both';
	}

	/**
	 * The email box is left off the registration form when the admin chose to
	 * hide it — possible only while no email is needed (see
	 * SML_Verification::email_required()).
	 *
	 * @return bool
	 */
	public static function register_email_hidden() {
		return (bool) self::get( 'register_hide_email' ) && ! SML_Verification::email_required();
	}

	/**
	 * The password box is left off the registration form when sign-in is by
	 * code only; the account gets a long random password it never needs.
	 *
	 * @return bool
	 */
	public static function register_password_hidden() {
		return (bool) self::get( 'register_hide_password' ) && SML_Login_Otp::password_refused();
	}

	/** @return bool Whether an email address / username can be used to sign in. */
	public static function login_allows_email() {
		return 'mobile' !== self::login_identifier();
	}

	/** @return bool Whether a mobile number can be used to sign in. */
	public static function login_allows_mobile() {
		return 'email' !== self::login_identifier();
	}

	/**
	 * The configured default role for self-registered users, but never one
	 * that can administer the site. A mis-set `default_role` (misconfig, or
	 * a tampered option row) would otherwise turn open registration into
	 * instant privilege escalation, so the admin dropdown hides privileged
	 * roles and this getter is the matching enforcement at point of use.
	 * Falls back to 'subscriber'.
	 *
	 * @return string
	 */
	public static function safe_default_role() {
		$role_key = (string) self::get( 'default_role', 'subscriber' );
		$role     = get_role( $role_key );

		if ( ! $role || $role->has_cap( 'manage_options' ) || $role->has_cap( 'edit_users' ) ) {
			return 'subscriber';
		}

		return $role_key;
	}

	/**
	 * Where to send a user after a login / email-verification / password
	 * reset that didn't carry an explicit `redirect_to` of its own. Resolves
	 * the configured "redirect after login" page to its permalink; returns
	 * an empty string when unset or the page no longer exists, so callers
	 * can fall back to the site home.
	 *
	 * @return string
	 */
	public static function post_login_redirect_url() {
		$page_id = (int) self::get( 'login_redirect_page_id' );
		if ( ! $page_id ) {
			return '';
		}

		$url = get_permalink( $page_id );

		return $url ? $url : '';
	}

	/**
	 * URL of the page that actually holds the `[smart_login_form]` shortcode
	 * — the landing page for password-reset and email-verification links, so
	 * they open the form instead of a bare home page.
	 *
	 * Prefers the configured "Login page" (Settings → General). If that's
	 * unset, scans published pages for the shortcode once and caches the
	 * result for a day. Falls back to the site home.
	 *
	 * @return string
	 */
	public static function form_page_url() {
		$page_id = (int) self::get( 'login_page_id' );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			$url = get_permalink( $page_id );
			if ( $url ) {
				return $url;
			}
		}

		// When Smart Login has taken over the WooCommerce My Account
		// login/register form, that page renders the form for logged-out
		// visitors even though its content is only [woocommerce_my_account],
		// so a shortcode scan would never find it. Treat it as a valid
		// landing page for reset / verification links.
		if ( function_exists( 'wc_get_page_id' )
			&& ( self::get( 'wc_replace_login' ) || self::get( 'wc_replace_register' ) ) ) {
			$wc_page_id = (int) wc_get_page_id( 'myaccount' );
			if ( $wc_page_id > 0 ) {
				$url = get_permalink( $wc_page_id );
				if ( $url ) {
					return $url;
				}
			}
		}

		$found = get_transient( 'sml_form_page_url' );
		if ( false === $found ) {
			$found = '';
			$ids   = get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => 'publish',
					'posts_per_page'   => 50,
					's'                => 'smart_login_form',
					'fields'           => 'ids',
					'suppress_filters' => true,
					'no_found_rows'    => true,
				)
			);
			foreach ( $ids as $pid ) {
				if ( has_shortcode( (string) get_post_field( 'post_content', $pid ), 'smart_login_form' ) ) {
					$found = (string) get_permalink( $pid );
					break;
				}
			}
			set_transient( 'sml_form_page_url', $found, DAY_IN_SECONDS );
		}

		return $found ? $found : home_url( '/' );
	}
}
