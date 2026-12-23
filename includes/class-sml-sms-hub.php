<?php
/**
 * Smart Nik SMS (the "hub"), a separate plugin that holds the SMS panel, the
 * patterns, the hourly limits and the message report for all plugins of a site.
 *
 * Only its public hooks are used, never its classes, so nothing here depends on
 * the hub being installed. Version 0.3.0 is the first one that answers them.
 *
 * Also finishes the upgrade from 1.x, where Smart Login had an SMS gateway of
 * its own: the old gateway settings stay in the database, unused, until the hub
 * is ready, and are deleted then.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_SMS_Hub {

	/** Name the hub knows this plugin by. */
	const APP = 'smartlogin';

	public static function init() {
		// Priority 20 replaces the entry the hub adds for Smart Login 1.x.
		add_action( 'smartnik_sms_register', array( __CLASS__, 'register' ), 20 );

		add_action( 'admin_init', array( __CLASS__, 'finish_upgrade' ) );
		add_action( 'admin_notices', array( __CLASS__, 'upgrade_notice' ) );
	}

	/**
	 * @param object $apps The hub's list of plugins.
	 */
	public static function register( $apps ) {
		$apps->app(
			self::APP,
			array(
				'label'       => 'Smart Login',
				'description' => __( 'Login, sign-up and password reset codes', 'smart-login' ),
				'icon'        => 'lock',
				'text'        => false,
				'own_sms'     => false,
				'codes'       => array( 'reset' => __( 'Password reset code', 'smart-login' ) ),
			)
		);
	}

	/**
	 * Whether the hub would send a code, and with what.
	 *
	 * Asking makes the hub collect the plugins that use it, which must not
	 * happen before `init` has finished; until then the answer is null.
	 *
	 * @param string $message 'code' (sign-up, login, verification) or 'reset'.
	 * @return array{ready:bool,on:bool,panel:string,pattern:string,url:string}|null
	 *         Null when the hub is missing, not active or older than 0.3.0.
	 */
	public static function status( $message = 'code' ) {
		if ( ! did_action( 'init' ) || doing_action( 'init' ) ) {
			return null;
		}

		$status = apply_filters( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'smartnik_sms_status',
			null,
			array(
				'app'     => self::APP,
				'message' => $message,
			)
		);

		if ( ! is_array( $status ) ) {
			return null;
		}

		return array(
			'ready'   => ! empty( $status['ready'] ),
			'on'      => ! empty( $status['on'] ),
			'panel'   => isset( $status['panel'] ) ? (string) $status['panel'] : '',
			'pattern' => isset( $status['pattern'] ) ? (string) $status['pattern'] : '',
			'url'     => isset( $status['url'] ) ? (string) $status['url'] : '',
		);
	}

	/**
	 * @param string $message 'code' or 'reset'.
	 * @return bool
	 */
	public static function ready( $message = 'code' ) {
		$status = self::status( $message );

		return $status && $status['ready'];
	}

	/**
	 * What still has to be done in the hub before codes can be sent.
	 *
	 * @param array|null $status Result of status().
	 * @return string '' when nothing is missing.
	 */
	public static function missing( $status ) {
		if ( ! $status ) {
			return __( 'Sending SMS needs the Smart Nik SMS plugin, version 0.3.0 or newer. Install and activate it, connect your SMS panel there and choose an approved pattern for verification codes.', 'smart-login' );
		}
		if ( $status['ready'] ) {
			return '';
		}

		return $status['on']
			? __( 'Connect an SMS panel in Smart Nik SMS and choose an approved pattern with exactly one variable for verification codes.', 'smart-login' )
			: __( 'Smart Login is switched off in Smart Nik SMS. Switch it on there to send codes by SMS.', 'smart-login' );
	}

	/**
	 * Deletes the gateway settings of 1.x once they are of no more use: when the
	 * hub is ready, or right away when no API key was ever saved.
	 */
	public static function finish_upgrade() {
		$old = SML_Settings::legacy_sms();
		if ( ! $old || ( ! empty( $old['sms_api_key'] ) && ! self::ready() ) ) {
			return;
		}

		$saved = get_option( SML_Settings::OPTION_NAME );
		update_option( SML_Settings::OPTION_NAME, array_diff_key( $saved, $old ) );
	}

	/** Tells administrators what to set up while the API key of 1.x is still kept. */
	public static function upgrade_notice() {
		if ( ! current_user_can( 'manage_options' ) || empty( SML_Settings::legacy_sms()['sms_api_key'] ) ) {
			return;
		}

		$status = self::status();
		$todo   = self::missing( $status );
		if ( '' === $todo ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>'
			. esc_html__( 'Smart Login can no longer send SMS by itself', 'smart-login' ) . '</strong><br>'
			. esc_html( $todo ) . ' '
			. esc_html__( 'Until then no codes go out by SMS. Your old gateway settings, including the API key, are kept unused and are deleted once Smart Nik SMS is ready.', 'smart-login' ) . '</p>'
			. ( $status && '' !== $status['url'] ? '<p><a class="button button-primary" href="' . esc_url( $status['url'] ) . '">' . esc_html__( 'Open Smart Nik SMS settings', 'smart-login' ) . '</a></p>' : '' )
			. '</div>';
	}
}
