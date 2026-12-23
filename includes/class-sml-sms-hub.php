<?php
/**
 * Smart Nik SMS, a separate plugin that holds the SMS panel and patterns for
 * all plugins of a site.
 *
 * It takes over delivery by itself through the `sml_sms_send` and
 * `sml_sms_configured` filters. This class only asks it whether it does, so the
 * settings screen can show that instead of this plugin's own gateway fields.
 * Do not call it before `init` has finished: asking makes the hub collect the
 * plugins that use it.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_SMS_Hub {

	/** Name the hub knows this plugin by. */
	const APP = 'smartlogin';

	/** @return bool Whether the plugin is active and knows Smart Login. */
	public static function active() {
		return null !== self::app();
	}

	/** @return bool Whether it delivers the codes: switched on, with an approved pattern. */
	public static function ready() {
		if ( ! self::active() ) {
			return false;
		}

		try {
			return (bool) \SmartnikSms\Apps::ready( self::APP, 'otp' );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * @return array{ready:bool,on:bool,panel:string,pattern:string,url:string}
	 */
	public static function status() {
		$app = self::app();
		$out = array(
			'ready'   => self::ready(),
			'on'      => ! empty( $app['on'] ),
			'panel'   => '',
			'pattern' => '',
			'url'     => admin_url( 'admin.php?page=smartnik-sms#' . ( empty( $app['on'] ) ? 'settings' : 'app-' . self::APP ) ),
		);

		if ( $out['ready'] ) {
			try {
				$pattern        = (array) \SmartnikSms\Apps::otp_pattern( self::APP );
				$out['pattern'] = (string) ( ! empty( $pattern['title'] ) ? $pattern['title'] : $pattern['code'] );
				$out['panel']   = (string) \SmartnikSms\Panels::name( (string) $pattern['panel'] );
			} catch ( \Throwable $e ) {
				unset( $e ); // Only the names are missing; the status itself is right.
			}
		}

		return $out;
	}

	/** @return array|null This plugin's entry in the hub. */
	protected static function app() {
		if ( ! class_exists( '\SmartnikSms\Apps' ) || ! is_callable( array( '\SmartnikSms\Apps', 'get' ) ) ) {
			return null;
		}

		try {
			$app = \SmartnikSms\Apps::get( self::APP );
		} catch ( \Throwable $e ) {
			return null;
		}

		return is_array( $app ) ? $app : null;
	}
}
