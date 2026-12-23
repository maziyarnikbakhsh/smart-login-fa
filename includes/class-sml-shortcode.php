<?php
/**
 * [smart_login_form] shortcode, front-end asset loading, and the
 * ?sml_verify=TOKEN link endpoint.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_Shortcode {

	public static function init() {
		add_shortcode( 'smart_login_form', array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'maybe_handle_verify_link' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect_logged_in' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_digit_normaliser' ) );
	}

	/**
	 * Email and phone fields anywhere on the site (login, registration, the
	 * WooCommerce checkout and My Account, contact forms…) turn Persian and
	 * Arabic-Indic digits into ASCII digits as they are typed, so what gets
	 * stored and validated is always the ASCII form. Switchable in Settings.
	 */
	public static function enqueue_digit_normaliser() {
		if ( is_admin() || ! SML_Settings::get( 'convert_digits_sitewide' ) ) {
			return;
		}

		wp_register_script( 'smart-login-digits', false, array(), SML_VERSION, true );
		wp_enqueue_script( 'smart-login-digits' );
		wp_add_inline_script( 'smart-login-digits', self::digit_normaliser_js() );
	}

	/**
	 * @return string
	 */
	public static function digit_normaliser_js() {
		return <<<'JS'
( function () {
	var selector = 'input[type="email"], input[type="tel"], input[autocomplete="email"], input[autocomplete^="tel"], input[inputmode="tel"], input[inputmode="email"]';
	function toLatin( v ) {
		return v
			.replace( /[\u06F0-\u06F9]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 0x06F0 ); } )
			.replace( /[\u0660-\u0669]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 0x0660 ); } );
	}
	document.addEventListener( 'input', function ( e ) {
		var el = e.target;
		if ( ! el || ! el.matches || ! el.matches( selector ) ) { return; }
		var v = el.value;
		if ( ! /[\u06F0-\u06F9\u0660-\u0669]/.test( v ) ) { return; }
		var pos = null;
		try { pos = el.selectionStart; } catch ( err ) { /* not supported on this input type */ }
		el.value = toLatin( v );
		if ( pos !== null ) {
			try { el.setSelectionRange( pos, pos ); } catch ( err ) { /* ignore */ }
		}
	}, true );
}() );
JS;
	}

	/**
	 * The one-box-per-digit code input with where the code went and how long it
	 * lasts. Both lines are filled in by the script once a code has been sent.
	 * The first box accepts the whole code, so the phone's SMS autofill works.
	 *
	 * @return string
	 */
	protected static function code_boxes_html() {
		$length = max( 1, (int) SML_Settings::get( 'code_length', 6 ) );

		ob_start();
		?>
		<div class="sml-otp-label"><?php esc_html_e( 'Verification code', 'smart-login' ); ?></div>
		<div class="sml-otp" data-sml-otp role="group" aria-label="<?php esc_attr_e( 'Verification code', 'smart-login' ); ?>" dir="ltr">
			<?php for ( $i = 0; $i < $length; $i++ ) : ?>
				<input
					type="text"
					class="sml-otp-box sml-input"
					inputmode="numeric"
					pattern="[0-9]*"
					maxlength="<?php echo 0 === $i ? (int) $length : 1; ?>"
					autocomplete="<?php echo 0 === $i ? 'one-time-code' : 'off'; ?>"
					data-sml-otp-box
					aria-label="<?php echo esc_attr( sprintf( /* translators: %d: digit position */ __( 'Digit %d', 'smart-login' ), $i + 1 ) ); ?>">
			<?php endfor; ?>
		</div>
		<div class="sml-otp-dest" data-sml-otp-dest hidden>
			<span data-sml-otp-dest-text></span>
			<button type="button" class="sml-link-btn" data-sml-otp-change></button>
		</div>
		<p class="sml-countdown" data-sml-countdown hidden></p>
		<?php
		return ob_get_clean();
	}

	/**
	 * @param string $attribute Data attribute the script finds the button by.
	 * @return string
	 */
	protected static function resend_html( $attribute ) {
		return '<p class="sml-resend-link"><span>' . esc_html__( "Didn't get the code?", 'smart-login' ) . '</span> '
			. '<button type="button" class="sml-link-btn" ' . esc_attr( $attribute ) . '>' . esc_html__( 'Resend code', 'smart-login' ) . '</button></p>';
	}

	/**
	 * "By signing in you accept the terms", with a link when a page is chosen.
	 *
	 * @return string '' when switched off.
	 */
	protected static function terms_html() {
		if ( ! SML_Settings::get( 'form_terms_note' ) ) {
			return '';
		}

		$label = esc_html__( 'terms and conditions', 'smart-login' );
		$page  = (int) SML_Settings::get( 'terms_page_id' );
		$url   = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : '';
		if ( $url ) {
			$label = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $label . '</a>';
		}

		return '<p class="sml-terms">' . sprintf(
			/* translators: %s: "terms and conditions", usually a link */
			esc_html__( 'By signing in or creating an account on this site you accept its %s.', 'smart-login' ),
			$label
		) . '</p>';
	}

	/**
	 * The logo above the form: the site's own or a chosen image.
	 *
	 * @return string '' when switched off or when there is no image.
	 */
	protected static function logo_html() {
		$source = SML_Settings::get( 'form_logo' );
		$id     = 0;

		if ( 'site' === $source ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		} elseif ( 'custom' === $source ) {
			$id = (int) SML_Settings::get( 'form_logo_id' );
		}

		$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$image = $id ? wp_get_attachment_image(
			$id,
			'medium_large',
			false,
			array(
				'class'   => 'sml-logo-img',
				'alt'     => $name,
				'loading' => 'eager',
			)
		) : '';
		if ( ! $image ) {
			return '';
		}

		return '<a class="sml-logo" href="' . esc_url( home_url( '/' ) ) . '" style="--sml-logo-height:' . (int) SML_Settings::get( 'form_logo_height', 56 ) . 'px">' . $image . '</a>';
	}

	/**
	 * The coloured panel of the two-column design.
	 *
	 * @return string
	 */
	protected static function brand_panel_html() {
		$title = trim( (string) SML_Settings::get( 'design_panel_title' ) );
		$text  = trim( (string) SML_Settings::get( 'design_panel_text' ) );

		return '<div class="sml-brand"><div class="sml-brand-name">' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</div>'
			. '<div><div class="sml-brand-title">' . esc_html( '' !== $title ? $title : __( 'Welcome', 'smart-login' ) ) . '</div>'
			. '<p class="sml-brand-text">' . esc_html( '' !== $text ? $text : __( 'Sign in to see your orders and check out faster next time.', 'smart-login' ) ) . '</p></div></div>';
	}

	/**
	 * The country-code + number box. With a single allowed country there is no
	 * selector: the code is shown as plain text and sent along as a hidden
	 * value, so the visitor only types the number.
	 *
	 * @param string $input_id  id of the number input.
	 * @param string $select_id id of the country selector / hidden field.
	 * @param array  $countries SML_Countries::allowed().
	 * @param string $default   Country id to start on.
	 * @param bool   $required  Whether the number is required.
	 * @return string
	 */
	protected static function phone_group_html( $input_id, $select_id, array $countries, $default, $required ) {
		$single = 1 === count( $countries ) ? (string) array_key_first( $countries ) : '';
		$dial   = function ( $id ) use ( $countries ) {
			return isset( $countries[ $id ] ) ? preg_replace( '/\D/', '', $countries[ $id ]['dial'] ) : '';
		};

		ob_start();
		?>
		<div class="sml-phone-group">
			<div class="sml-phone-code">
				<span class="sml-phone-flag" data-sml-flag-wrap><?php echo SML_Flags::icon( $default ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php if ( '' !== $single ) : ?>
					<span class="sml-phone-dial" dir="ltr"><?php echo esc_html( $countries[ $single ]['dial'] ); ?></span>
					<input type="hidden" name="phone_country" id="<?php echo esc_attr( $select_id ); ?>" value="<?php echo esc_attr( $single ); ?>" data-max="<?php echo esc_attr( SML_Phone::max_length( $single ) ); ?>" data-dial="<?php echo esc_attr( $dial( $single ) ); ?>" data-sml-flag-select>
				<?php else : ?>
					<select name="phone_country" id="<?php echo esc_attr( $select_id ); ?>" class="sml-input" aria-label="<?php esc_attr_e( 'Country code', 'smart-login' ); ?>" data-sml-flag-select>
						<?php foreach ( $countries as $id => $country ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" data-max="<?php echo esc_attr( SML_Phone::max_length( $id ) ); ?>" data-dial="<?php echo esc_attr( $dial( $id ) ); ?>" data-flag="<?php echo esc_attr( base64_encode( SML_Flags::icon( $id ) ) ); ?>"<?php selected( $default, $id ); ?>><?php echo esc_html( $country['dial'] . ' ' . SML_Countries::name( $id ) ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</div>
			<input type="tel" id="<?php echo esc_attr( $input_id ); ?>" class="sml-input" name="phone_number" data-sml-phone-input autocomplete="tel-national" inputmode="numeric" dir="ltr" placeholder="<?php esc_attr_e( 'Phone number', 'smart-login' ); ?>" maxlength="<?php echo esc_attr( SML_Phone::max_length( $default ) + 4 ); ?>"<?php echo $required ? ' required' : ''; ?>>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * The country the phone fields start on: the US when it is allowed,
	 * otherwise the first allowed one; Iran on a Persian site with the Iranian
	 * rules on.
	 *
	 * @param array $allowed SML_Countries::allowed().
	 * @return string Country id.
	 */
	protected static function default_country( array $allowed ) {
		$default = isset( $allowed['us'] ) ? 'us' : (string) array_key_first( $allowed );

		if ( SML_Iran::enabled() && isset( $allowed['ir'] ) && 0 === strpos( determine_locale(), 'fa' ) ) {
			$default = 'ir';
		}

		return $default;
	}

	/**
	 * Where a visitor who is already signed in should go instead of seeing
	 * the login form: an explicit, validated `redirect_to`, else the
	 * configured "Redirect after login" page, else the site home. Other
	 * code (e.g. a membership dashboard) can choose per user.
	 *
	 * @return string
	 */
	public static function logged_in_destination() {
		$url = SML_Page_Guard::validate_redirect(
			isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		if ( ! $url ) {
			$url = SML_Settings::post_login_redirect_url();
		}

		if ( ! $url ) {
			$url = home_url( '/' );
		}

		/**
		 * Filters where a signed-in visitor is sent from the login page.
		 *
		 * @param string  $url  Destination.
		 * @param WP_User $user The signed-in user.
		 */
		return (string) apply_filters( 'sml_logged_in_redirect', $url, wp_get_current_user() );
	}

	/**
	 * Contexts where the form must stay visible even for a signed-in user:
	 * editors, previews and page builders, where an administrator is
	 * designing the page.
	 *
	 * @return bool
	 */
	protected static function is_design_context() {
		if ( is_admin() || is_customize_preview() || is_preview() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return true;
		}

		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['ct_builder'] ) || isset( $_GET['brizy-edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		return false;
	}

	/**
	 * A signed-in visitor opening the page that holds the login form is
	 * sent on to where they were headed. Password-reset links are left
	 * alone (they can be opened while signed in), and so are the status
	 * flags the form turns into a message.
	 */
	public static function maybe_redirect_logged_in() {
		if ( ! is_user_logged_in() || self::is_design_context() || ! is_singular() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['sml_reset'] ) || isset( $_GET['sml_verified'] ) || isset( $_GET['sml_google_error'] ) || isset( $_GET['sml_stay'] ) ) {
			return;
		}
		// phpcs:enable

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$login_page_id = (int) SML_Settings::get( 'login_page_id' );
		$is_form_page  = ( $login_page_id && (int) $post->ID === $login_page_id ) || has_shortcode( (string) $post->post_content, 'smart_login_form' );
		if ( ! $is_form_page ) {
			return;
		}

		$destination = self::logged_in_destination();

		// Never bounce a page to itself (the destination can be relative or absolute).
		$here_path = untrailingslashit( (string) wp_parse_url( SML_Page_Guard::current_url(), PHP_URL_PATH ) );
		$to_path   = untrailingslashit( (string) wp_parse_url( $destination, PHP_URL_PATH ) );
		$to_host   = wp_parse_url( $destination, PHP_URL_HOST );
		if ( $here_path === $to_path && ( ! $to_host || wp_parse_url( home_url(), PHP_URL_HOST ) === $to_host ) ) {
			return;
		}

		SML_Loader::bypass_page_cache();
		wp_safe_redirect( $destination );
		exit;
	}

	/**
	 * Shown in place of the form when a signed-in visitor still ends up
	 * on it (the page was reached some way that cannot redirect).
	 *
	 * @param string $verified_status 'success' | 'error' | '' from the verify-link landing.
	 * @return string
	 */
	protected static function logged_in_html( $verified_status = '' ) {
		$user        = wp_get_current_user();
		$destination = self::logged_in_destination();

		ob_start();
		?>
		<div class="sml-shell">
		<div class="sml-card sml-card--logged-in sml-design-<?php echo esc_attr( SML_Settings::form_design() ); ?>" style="<?php echo esc_attr( SML_Settings::button_css_vars() ); ?>">
			<div class="sml-main">
			<?php echo self::logo_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( 'success' === $verified_status ) : ?>
				<div class="sml-notice sml-notice--ok"><?php esc_html_e( 'Your email has been verified. You are now logged in.', 'smart-login' ); ?></div>
			<?php elseif ( 'error' === $verified_status ) : ?>
				<div class="sml-notice sml-notice--error"><?php esc_html_e( 'That verification link is invalid or has expired.', 'smart-login' ); ?></div>
			<?php endif; ?>
			<p class="sml-verify-intro">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: the signed-in user's display name */
						__( 'You are already logged in as %s.', 'smart-login' ),
						$user->display_name
					)
				);
				?>
			</p>
			<a class="sml-btn sml-btn--primary" href="<?php echo esc_url( $destination ); ?>"><?php esc_html_e( 'Continue', 'smart-login' ); ?></a>
			<a class="sml-btn sml-btn--secondary" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'smart-login' ); ?></a>
			</div>
		</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handles a visit to any URL carrying ?sml_verify=TOKEN — consumes the
	 * token and redirects with a status flag the shortcode reads back.
	 */
	public static function maybe_handle_verify_link() {
		if ( ! isset( $_GET['sml_verify'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		SML_Loader::bypass_page_cache();

		$token  = sanitize_text_field( wp_unslash( $_GET['sml_verify'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = SML_Verification::verify_link( $token );

		// Carried on the verify link itself (embedded when the email was
		// sent — see SML_Email::verify_link()), not the current request's
		// own query string, since this URL is only ever "?sml_verify=...".
		$redirect_to = SML_Page_Guard::validate_redirect(
			isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		if ( is_wp_error( $result ) ) {
			$redirect_url = add_query_arg( 'sml_verified', 'error', remove_query_arg( array( 'sml_verify', 'redirect_to' ) ) );
		} else {
			$user = get_user_by( 'id', $result );
			if ( $user ) {
				SML_Email::send_welcome( $user );
				wp_set_current_user( $result );
				wp_set_auth_cookie( $result );
			}

			// A verified visitor who came from Cart/Checkout goes straight
			// back there instead of wherever the login form happens to live.
			$redirect_url = $redirect_to
				? $redirect_to
				: add_query_arg( 'sml_verified', 'success', remove_query_arg( array( 'sml_verify', 'redirect_to' ) ) );
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	public static function enqueue_assets() {
		wp_enqueue_style( 'smart-login', SML_PLUGIN_URL . 'public/css/smart-login.css', array(), SML_VERSION );
		wp_enqueue_script( 'smart-login', SML_PLUGIN_URL . 'public/js/smart-login.js', array(), SML_VERSION, true );

		$provider_key = SML_Settings::get( 'bot_protection_provider', 'none' );

		wp_localize_script(
			'smart-login',
			'SmartLogin',
			array(
				'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
				'registrationNonce'  => wp_create_nonce( SML_Registration_Handler::NONCE_ACTION ),
				'loginNonce'         => wp_create_nonce( SML_Login_Handler::NONCE_ACTION ),
				'passwordResetNonce' => wp_create_nonce( SML_Password_Reset_Handler::NONCE_ACTION ),
				'botProvider'        => $provider_key,
				'botSiteKey'         => 'none' === $provider_key ? '' : SML_Settings::get( 'bot_site_key' ),
				'i18n'               => array(
					'verifying'      => __( 'Verifying…', 'smart-login' ),
					'sending'        => __( 'Sending…', 'smart-login' ),
					'loggingIn'      => __( 'Logging in…', 'smart-login' ),
					'resend'         => __( 'Resend code', 'smart-login' ),
					'resendIn'       => __( 'Resend in %ds', 'smart-login' ),
					'genericError'   => __( 'Something went wrong. Please try again.', 'smart-login' ),
					'show'           => __( 'Show', 'smart-login' ),
					'hide'           => __( 'Hide', 'smart-login' ),
					'resetting'      => __( 'Resetting…', 'smart-login' ),
					'codeSent'       => __( 'We sent you a code. Enter it below.', 'smart-login' ),
					/* translators: %s: mobile number or email address */
					'sentTo'         => __( 'The code was sent to %s.', 'smart-login' ),
					/* translators: %s: mobile number, email address or username the visitor typed */
					'sentToMaybe'    => __( 'If there is an account for %s, a code has been sent.', 'smart-login' ),
					'changePhone'    => __( 'Change number', 'smart-login' ),
					'changeEmail'    => __( 'Change email', 'smart-login' ),
					/* translators: %s: time left, e.g. 1:58 */
					'expiresIn'      => __( 'This code is valid for %s.', 'smart-login' ),
					'codeExpired'    => __( 'This code has expired. Please request a new one.', 'smart-login' ),
					'newCodeSent'    => __( 'We sent you a new code.', 'smart-login' ),
					'softVerify'     => __( 'Please verify your email address to secure your account. You can also choose "Not now" and verify later.', 'smart-login' ),
				),
			)
		);

		if ( 'none' !== $provider_key ) {
			$provider = SML_Loader::bot_provider( $provider_key );
			if ( $provider ) {
				$provider->enqueue();
			}
		}
	}

	/**
	 * User-facing text for a `?sml_google_error=` code from
	 * SML_Google_Auth. Any unrecognised code falls back to a generic
	 * message rather than leaking implementation detail.
	 *
	 * @param string $code
	 * @return string
	 */
	protected static function google_error_message( $code ) {
		$messages = array(
			'denied'                            => __( 'Google sign-in was cancelled.', 'smart-login' ),
			'state'                             => __( 'That Google sign-in link has expired. Please try again.', 'smart-login' ),
			'token'                             => __( 'Could not complete Google sign-in. Please try again.', 'smart-login' ),
			'profile'                           => __( 'Could not read your Google profile. Please try again.', 'smart-login' ),
			'role'                              => __( 'Your account type is not permitted to log in through this form.', 'smart-login' ),
			'sml_google_unverified'             => __( "Your Google account's email is not verified.", 'smart-login' ),
			'sml_google_email'                  => __( 'Google did not return a usable email address.', 'smart-login' ),
			'sml_google_registration_disabled'  => __( 'New account registration is currently disabled.', 'smart-login' ),
			'sml_google_disposable'             => __( 'Temporary or disposable email addresses are not allowed.', 'smart-login' ),
			'sml_google_link_disabled'          => __( 'An account with that email already exists. Please sign in with your password instead.', 'smart-login' ),
			'sml_google_blocked'                => __( 'This account cannot be accessed with Google sign-in. Please sign in with your password.', 'smart-login' ),
		);

		return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Google sign-in failed. Please try again.', 'smart-login' );
	}

	public static function render( $atts ) {
		self::enqueue_assets();

		$show_login    = (bool) SML_Settings::get( 'enable_login_form', 1 );
		$show_register = (bool) SML_Settings::get( 'enable_registration', 1 );

		if ( ! $show_login ) {
			return '';
		}

		// Already signed in: no form (that is what the user sees as "I logged in
		// but the form is still here"). Designers keep the form in editors.
		if ( is_user_logged_in() && ! self::is_design_context() && ! isset( $_GET['sml_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			SML_Loader::bypass_page_cache();

			return self::logged_in_html( isset( $_GET['sml_verified'] ) ? sanitize_text_field( wp_unslash( $_GET['sml_verified'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$verified_status = isset( $_GET['sml_verified'] ) ? sanitize_text_field( wp_unslash( $_GET['sml_verified'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$google_error    = SML_Google_Auth::error_from_request();

		// Where to send the visitor once they're logged in/verified — set
		// by SML_Page_Guard when a protected page (e.g. Cart, Checkout)
		// redirected them here. Carried through every form on this page as
		// a hidden field so it survives the AJAX round-trip.
		$redirect_to = SML_Page_Guard::validate_redirect(
			isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		// No explicit redirect_to, but this form isn't on its own dedicated
		// login page either — WooCommerce is rendering it inline, in place of
		// myaccount/form-login.php, on My Account itself or (critically) on
		// a Pay for Order page for an order that needs an account. That
		// second case never goes through SML_Page_Guard's redirect at all:
		// WooCommerce swaps the login form into the same URL rather than
		// redirecting, so there is no redirect_to to read. Falling back to
		// the current URL means "log in, then continue right here" — the
		// same order-pay link — instead of the site home.
		if ( ! $redirect_to && function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() ) ) {
			$redirect_to = SML_Page_Guard::validate_redirect( SML_Page_Guard::current_url() );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// This render is specific to the current visit — most importantly,
		// $redirect_to above gets baked into a hidden field on every form
		// below. A page cache that stored this response would serve that
		// same destination (e.g. one visitor's Checkout) to every later
		// visitor who loads this page with no query string at all, and
		// would keep serving it even after this visitor is signed in.
		if ( $redirect_to || $action || $verified_status || $google_error || isset( $_GET['sml_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			SML_Loader::bypass_page_cache();
		}
		$register_url  = esc_url( add_query_arg( 'action', 'register' ) );
		$forgot_url    = esc_url( add_query_arg( 'action', 'forgot' ) );
		$login_url     = esc_url( remove_query_arg( 'action' ) );

		// A visit carrying ?sml_reset=1&sml_key=...&sml_login=... is the link
		// from the password-reset email — checked (not consumed) here purely
		// to decide which panel to land on and whether to show an error;
		// SML_Password_Reset_Handler::ajax_reset_password() re-validates
		// (and actually consumes) the key when the form is submitted. The
		// bare `key` / `login` names are read as a fallback for links from
		// before 1.14.1, but only off WooCommerce pages, which intercept
		// those names first.
		$reset_key   = ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reset_login = ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['sml_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$reset_key = sanitize_text_field( wp_unslash( $_GET['sml_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$reset_key = sanitize_text_field( wp_unslash( $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( isset( $_GET['sml_login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$reset_login = sanitize_text_field( wp_unslash( $_GET['sml_login'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_GET['login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$reset_login = sanitize_text_field( wp_unslash( $_GET['login'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$is_reset_link   = isset( $_GET['sml_reset'] ) && $reset_key && $reset_login; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reset_key_valid = $is_reset_link && ! is_wp_error( check_password_reset_key( $reset_key, $reset_login ) );

		if ( $is_reset_link ) {
			$initial_panel = 'reset';
		} elseif ( 'register' === $action && $show_register ) {
			$initial_panel = 'register';
		} elseif ( 'forgot' === $action ) {
			$initial_panel = 'forgot';
		} else {
			$initial_panel = 'login';
		}

		/**
		 * Filters a notice shown above the login form on first load (for
		 * example "you were signed out because …"). The filter does its own
		 * reading of the request; Smart Login reads nothing for it.
		 *
		 * @param string $notice Plain text, escaped on output. Default ''.
		 */
		$login_notice = ( 'login' === $initial_panel ) ? (string) apply_filters( 'sml_login_notice', '' ) : '';
		if ( '' !== $login_notice ) {
			SML_Loader::bypass_page_cache();
		}

		// Bot-protection markup shared by every form. reCAPTCHA v3 is
		// invisible (token fetched in JS), so only Turnstile adds a visible
		// widget; the hidden token field is always present so the JS has one
		// place to write into and the server one field to read.
		$sml_bot_provider   = SML_Settings::get( 'bot_protection_provider', 'none' );
		$sml_bot_site_key   = 'none' === $sml_bot_provider ? '' : (string) SML_Settings::get( 'bot_site_key' );
		$sml_show_turnstile = 'turnstile' === $sml_bot_provider && '' !== $sml_bot_site_key;
		$sml_bot_fields     = '<input type="hidden" name="sml_bot_token" data-sml-bot-token value="">'
			. ( $sml_show_turnstile ? '<div class="sml-bot-widget" data-sml-turnstile></div>' : '' );

		$design    = SML_Settings::form_design();
		$sml_terms = self::terms_html();

		ob_start();
		?>
		<div class="sml-shell">
		<div class="sml-card sml-design-<?php echo esc_attr( $design ); ?>" data-sml-root style="<?php echo esc_attr( SML_Settings::button_css_vars() ); ?>">
			<?php if ( 'split' === $design ) : ?>
				<?php echo self::brand_panel_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
			<div class="sml-main">
			<?php echo self::logo_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( $verified_status ) : ?>
				<?php if ( 'success' === $verified_status ) : ?>
					<div class="sml-notice sml-notice--ok"><?php esc_html_e( 'Your email has been verified. You are now logged in.', 'smart-login' ); ?></div>
				<?php else : ?>
					<div class="sml-notice sml-notice--error"><?php esc_html_e( 'That verification link is invalid or has expired.', 'smart-login' ); ?></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $google_error ) : ?>
				<div class="sml-notice sml-notice--error"><?php echo esc_html( self::google_error_message( $google_error ) ); ?></div>
			<?php endif; ?>

			<div class="sml-message<?php echo '' !== $login_notice ? ' sml-message--ok' : ''; ?>" data-sml-message<?php echo '' === $login_notice ? ' hidden' : ''; ?>><?php echo esc_html( $login_notice ); ?></div>

			<div class="sml-panel" data-sml-panel="login"<?php echo 'login' === $initial_panel ? '' : ' hidden'; ?>>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Log In', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'to your account', 'smart-login' ); ?></div>
				</div>
				<?php echo SML_Google_Auth::button_html( $redirect_to ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<form data-sml-form="login" data-sml-otp-mode="<?php echo esc_attr( SML_Login_Otp::mode() ); ?>" novalidate>
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
					<?php
					$sml_login_mode      = SML_Settings::login_identifier();
					$sml_otp_mode        = SML_Login_Otp::mode();
					$sml_login_countries = SML_Countries::allowed();
					$sml_login_country   = self::default_country( $sml_login_countries );
					SML_Flags::sprite();
					?>
					<input type="hidden" name="login_mode" value="<?php echo 'mobile' === $sml_login_mode ? 'mobile' : 'account'; ?>" data-sml-login-mode>
					<?php if ( 'both' === $sml_login_mode ) : ?>
						<div class="sml-login-tabs" role="tablist">
							<button type="button" class="sml-login-tab is-active" role="tab" aria-selected="true" data-sml-login-tab="account"><?php esc_html_e( 'Email or username', 'smart-login' ); ?></button>
							<button type="button" class="sml-login-tab" role="tab" aria-selected="false" data-sml-login-tab="mobile"><?php esc_html_e( 'Mobile number', 'smart-login' ); ?></button>
						</div>
					<?php endif; ?>
					<?php if ( 'mobile' !== $sml_login_mode ) : ?>
						<div data-sml-login-group="account">
							<div class="sml-field-boxed">
								<input type="text" id="sml-login-user" class="sml-input" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr" placeholder=" " required>
								<label for="sml-login-user"><?php esc_html_e( 'Email or username', 'smart-login' ); ?></label>
							</div>
						</div>
					<?php endif; ?>
					<?php if ( 'email' !== $sml_login_mode ) : ?>
						<div data-sml-login-group="mobile"<?php echo 'both' === $sml_login_mode ? ' hidden' : ''; ?>>
							<div class="sml-field-boxed">
								<?php echo self::phone_group_html( 'sml-login-phone', 'sml-login-phone-country', $sml_login_countries, $sml_login_country, 'mobile' === $sml_login_mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<label for="sml-login-phone"><?php esc_html_e( 'Mobile number', 'smart-login' ); ?></label>
							</div>
						</div>
					<?php endif; ?>
					<?php if ( 'only' !== $sml_otp_mode ) : ?>
						<div class="sml-field-boxed">
							<div class="sml-password-group">
								<input type="password" id="sml-login-pass" class="sml-input" name="password" autocomplete="current-password" placeholder=" " required>
								<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
									<?php esc_html_e( 'Show', 'smart-login' ); ?>
								</button>
							</div>
							<label for="sml-login-pass"><?php esc_html_e( 'Password', 'smart-login' ); ?></label>
						</div>
						<a class="sml-forgot-link" data-sml-tab="forgot" href="<?php echo $forgot_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Forgot password?', 'smart-login' ); ?></a>
					<?php endif; ?>
					<?php echo $sml_bot_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="submit" class="sml-btn sml-btn--primary"><?php echo 'only' === $sml_otp_mode ? esc_html__( 'Send code', 'smart-login' ) : ( 'second' === $sml_otp_mode ? esc_html__( 'Continue', 'smart-login' ) : esc_html__( 'Log In', 'smart-login' ) ); ?></button>
					<?php if ( 'choice' === $sml_otp_mode ) : ?>
						<button type="button" class="sml-btn sml-btn--secondary" data-sml-login-code><?php esc_html_e( 'Sign in with a code', 'smart-login' ); ?></button>
					<?php endif; ?>
					<?php if ( $show_register ) : ?>
						<a class="sml-btn sml-btn--secondary" data-sml-tab="register" href="<?php echo $register_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Create Account', 'smart-login' ); ?></a>
					<?php endif; ?>
					<?php echo $sml_terms; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</form>
			</div>

			<?php if ( $show_register ) : ?>
				<div class="sml-panel" data-sml-panel="register"<?php echo 'register' === $initial_panel ? '' : ' hidden'; ?>>
					<div class="sml-heading">
						<div class="sml-heading-line1"><?php esc_html_e( 'Create Your', 'smart-login' ); ?></div>
						<div class="sml-heading-line2"><?php esc_html_e( 'Account', 'smart-login' ); ?></div>
					</div>
					<?php echo SML_Google_Auth::button_html( $redirect_to ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<form data-sml-form="register" novalidate>
						<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
						<div class="sml-field sml-hp-field" aria-hidden="true">
							<label for="sml-hp"><?php esc_html_e( 'Leave this field empty', 'smart-login' ); ?></label>
							<input type="text" id="sml-hp" name="sml_hp" tabindex="-1" autocomplete="off">
						</div>
						<input type="hidden" name="sml_ts" value="<?php echo esc_attr( (int) round( microtime( true ) * 1000 ) ); ?>">
						<div class="sml-field-row">
							<div class="sml-field-boxed">
								<input type="text" id="sml-reg-first" class="sml-input" name="first_name" autocomplete="given-name" placeholder=" " required>
								<label for="sml-reg-first"><?php esc_html_e( 'First name', 'smart-login' ); ?> <span class="sml-required">*</span></label>
							</div>
							<div class="sml-field-boxed">
								<input type="text" id="sml-reg-last" class="sml-input" name="last_name" autocomplete="family-name" placeholder=" " required>
								<label for="sml-reg-last"><?php esc_html_e( 'Last name', 'smart-login' ); ?> <span class="sml-required">*</span></label>
							</div>
						</div>
						<?php if ( ! SML_Settings::register_email_hidden() ) : ?>
							<div class="sml-field-boxed">
								<?php $sml_email_required = SML_Verification::email_required(); ?>
								<input type="email" id="sml-reg-email" class="sml-input" name="email" autocomplete="email" placeholder=" "<?php echo $sml_email_required ? ' required' : ''; ?>>
								<label for="sml-reg-email"><?php esc_html_e( 'Email', 'smart-login' ); ?><?php if ( $sml_email_required ) : ?> <span class="sml-required">*</span><?php else : ?> <span class="sml-optional">(<?php esc_html_e( 'optional', 'smart-login' ); ?>)</span><?php endif; ?></label>
							</div>
						<?php endif; ?>
						<?php
						$sml_allowed_countries = SML_Countries::allowed();
						$sml_default_country   = self::default_country( $sml_allowed_countries );
						?>
						<?php SML_Flags::sprite(); ?>
						<?php $sml_phone_required = SML_Verification::phone_required(); ?>
						<div class="sml-field-boxed">
							<?php echo self::phone_group_html( 'sml-reg-phone', 'sml-reg-phone-country', $sml_allowed_countries, $sml_default_country, $sml_phone_required ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<label for="sml-reg-phone"><?php esc_html_e( 'Mobile number', 'smart-login' ); ?><?php if ( $sml_phone_required ) : ?> <span class="sml-required">*</span><?php else : ?> <span class="sml-optional">(<?php esc_html_e( 'optional', 'smart-login' ); ?>)</span><?php endif; ?></label>
						</div>
						<?php if ( SML_Iran::enabled() ) : ?>
							<?php $sml_national_id_required = SML_Iran::national_id_required(); ?>
							<div class="sml-field-boxed" data-sml-national-id-wrap data-sml-national-id-required="<?php echo $sml_national_id_required ? '1' : '0'; ?>"<?php echo 'ir' === $sml_default_country ? '' : ' hidden'; ?>>
								<input type="text" id="sml-reg-national-id" class="sml-input" name="national_id" inputmode="numeric" autocomplete="off" maxlength="10" dir="ltr" placeholder=" "<?php echo ( $sml_national_id_required && 'ir' === $sml_default_country ) ? ' required' : ''; ?><?php echo 'ir' === $sml_default_country ? '' : ' disabled'; ?>>
								<label for="sml-reg-national-id"><?php esc_html_e( 'National ID', 'smart-login' ); ?><?php if ( $sml_national_id_required ) : ?> <span class="sml-required">*</span><?php endif; ?></label>
							</div>
						<?php endif; ?>
						<?php if ( ! SML_Settings::register_password_hidden() ) : ?>
							<div class="sml-field-boxed">
								<div class="sml-password-group">
									<input type="password" id="sml-reg-pass" class="sml-input" name="password" autocomplete="new-password" placeholder=" " required>
									<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
										<?php esc_html_e( 'Show', 'smart-login' ); ?>
									</button>
								</div>
								<label for="sml-reg-pass"><?php esc_html_e( 'Password', 'smart-login' ); ?> <span class="sml-required">*</span></label>
							</div>
						<?php endif; ?>
						<?php echo $sml_bot_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Create Account', 'smart-login' ); ?></button>
						<a class="sml-btn sml-btn--secondary" data-sml-tab="login" href="<?php echo $login_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Log In', 'smart-login' ); ?></a>
						<?php echo $sml_terms; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</form>
				</div>
			<?php endif; ?>

			<div class="sml-panel" data-sml-panel="forgot"<?php echo 'forgot' === $initial_panel ? '' : ' hidden'; ?>>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Reset Your', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'Password', 'smart-login' ); ?></div>
				</div>
				<?php
				$sml_sms_reset  = SML_SMS::is_configured( 'reset' ) && SML_Settings::login_allows_mobile();
				$sml_forgot_mob = 'mobile' === SML_Settings::login_identifier();
				?>
				<p class="sml-verify-intro">
					<?php
					if ( $sml_forgot_mob ) {
						esc_html_e( 'Enter your mobile number and we\'ll send you an SMS code to reset your password.', 'smart-login' );
					} elseif ( $sml_sms_reset ) {
						esc_html_e( 'Enter your email address or mobile number and we\'ll send you a link or an SMS code to reset your password.', 'smart-login' );
					} else {
						esc_html_e( 'Enter your email address and we\'ll send you a link to reset your password.', 'smart-login' );
					}
					?>
				</p>
				<form data-sml-form="forgot" novalidate>
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
					<div class="sml-field-boxed">
						<input type="text" id="sml-forgot-email" class="sml-input" name="login" autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr" placeholder=" " required>
						<label for="sml-forgot-email"><?php echo $sml_forgot_mob ? esc_html__( 'Mobile number', 'smart-login' ) : ( $sml_sms_reset ? esc_html__( 'Email or mobile number', 'smart-login' ) : esc_html__( 'Email', 'smart-login' ) ); ?></label>
					</div>
					<?php echo $sml_bot_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Send Reset Link', 'smart-login' ); ?></button>
					<a class="sml-btn sml-btn--secondary" data-sml-tab="login" href="<?php echo $login_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Back to Log In', 'smart-login' ); ?></a>
				</form>
			</div>

			<div class="sml-panel" data-sml-panel="resetcode" hidden>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Set a New', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'Password', 'smart-login' ); ?></div>
				</div>
				<p class="sml-verify-intro"><?php esc_html_e( 'Enter the code we sent by SMS and choose a new password.', 'smart-login' ); ?></p>
				<form data-sml-form="resetcode" novalidate>
					<input type="hidden" name="login" value="">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
					<div class="sml-field-boxed">
						<input type="text" id="sml-resetcode-code" class="sml-input" name="code" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="12" placeholder=" " required>
						<label for="sml-resetcode-code"><?php esc_html_e( 'Verification code', 'smart-login' ); ?></label>
					</div>
					<div class="sml-field-boxed">
						<div class="sml-password-group">
							<input type="password" id="sml-resetcode-pass" class="sml-input" name="password" autocomplete="new-password" placeholder=" " required>
							<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
								<?php esc_html_e( 'Show', 'smart-login' ); ?>
							</button>
						</div>
						<label for="sml-resetcode-pass"><?php esc_html_e( 'New password', 'smart-login' ); ?></label>
					</div>
					<div class="sml-field-boxed">
						<div class="sml-password-group">
							<input type="password" id="sml-resetcode-pass-confirm" class="sml-input" name="password_confirm" autocomplete="new-password" placeholder=" " required>
							<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
								<?php esc_html_e( 'Show', 'smart-login' ); ?>
							</button>
						</div>
						<label for="sml-resetcode-pass-confirm"><?php esc_html_e( 'Confirm password', 'smart-login' ); ?></label>
					</div>
					<?php echo $sml_bot_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Reset Password', 'smart-login' ); ?></button>
					<a class="sml-btn sml-btn--secondary" data-sml-tab="forgot" href="<?php echo $forgot_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Request a new link', 'smart-login' ); ?></a>
				</form>
			</div>

			<div class="sml-panel" data-sml-panel="reset"<?php echo 'reset' === $initial_panel ? '' : ' hidden'; ?>>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Set a New', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'Password', 'smart-login' ); ?></div>
				</div>
				<?php if ( $is_reset_link && ! $reset_key_valid ) : ?>
					<div class="sml-notice sml-notice--error"><?php esc_html_e( 'This password reset link is invalid or has expired.', 'smart-login' ); ?></div>
					<a class="sml-btn sml-btn--secondary" data-sml-tab="forgot" href="<?php echo $forgot_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Request a new link', 'smart-login' ); ?></a>
				<?php else : ?>
					<form data-sml-form="reset" novalidate>
						<input type="hidden" name="login" value="<?php echo esc_attr( $reset_login ); ?>">
						<input type="hidden" name="key" value="<?php echo esc_attr( $reset_key ); ?>">
						<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
						<div class="sml-field-boxed">
							<div class="sml-password-group">
								<input type="password" id="sml-reset-pass" class="sml-input" name="password" autocomplete="new-password" placeholder=" " required>
								<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
									<?php esc_html_e( 'Show', 'smart-login' ); ?>
								</button>
							</div>
							<label for="sml-reset-pass"><?php esc_html_e( 'New password', 'smart-login' ); ?></label>
						</div>
						<div class="sml-field-boxed">
							<div class="sml-password-group">
								<input type="password" id="sml-reset-pass-confirm" class="sml-input" name="password_confirm" autocomplete="new-password" placeholder=" " required>
								<button type="button" class="sml-password-toggle" data-sml-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'smart-login' ); ?>">
									<?php esc_html_e( 'Show', 'smart-login' ); ?>
								</button>
							</div>
							<label for="sml-reset-pass-confirm"><?php esc_html_e( 'Confirm password', 'smart-login' ); ?></label>
						</div>
						<?php echo $sml_bot_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Reset Password', 'smart-login' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="sml-panel" data-sml-panel="loginotp" hidden>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Enter Your', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'Code', 'smart-login' ); ?></div>
				</div>
				<form data-sml-form="loginotp" novalidate>
					<input type="hidden" name="ticket" data-sml-lotp-ticket value="">
					<input type="hidden" name="code" data-sml-otp-value value="">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
					<?php echo self::code_boxes_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Verify and log in', 'smart-login' ); ?></button>
					<?php echo self::resend_html( 'data-sml-lotp-resend' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<a class="sml-btn sml-btn--secondary" data-sml-tab="login" href="<?php echo $login_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Back to Log In', 'smart-login' ); ?></a>
					<?php echo $sml_terms; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</form>
			</div>

			<div class="sml-panel" data-sml-panel="verify" hidden>
				<?php
				$sml_intro = (string) SML_Settings::get( 'verify_intro_text' );
				// The stock wording may have been saved in English before the site
				// language was changed; show it translated all the same.
				$sml_stock = SML_Settings::defaults()['verify_intro_text'];
				if ( 'We sent a verification code to your email. Enter it below, or click the link in the email.' === $sml_intro ) {
					$sml_intro = $sml_stock;
				}
				// The stock email wording is wrong for SMS; a custom text is left alone.
				$sml_stock_sms = 'mobile' === SML_Verification::method() && $sml_stock === $sml_intro;
				if ( $sml_stock_sms ) {
					$sml_intro = __( 'We sent a verification code by SMS to your mobile number. Enter it below.', 'smart-login' );
				}
				?>
				<div class="sml-heading">
					<div class="sml-heading-line1"><?php esc_html_e( 'Enter Your', 'smart-login' ); ?></div>
					<div class="sml-heading-line2"><?php esc_html_e( 'Code', 'smart-login' ); ?></div>
				</div>
				<p class="sml-verify-intro"<?php echo $sml_stock_sms ? ' data-sml-stock-intro' : ''; ?>><?php echo esc_html( $sml_intro ); ?></p>
				<form data-sml-form="verify" novalidate>
					<input type="hidden" name="user_id" data-sml-user-id value="">
					<input type="hidden" name="code" data-sml-otp-value value="">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
					<?php echo self::code_boxes_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<button type="submit" class="sml-btn sml-btn--primary"><?php esc_html_e( 'Verify', 'smart-login' ); ?></button>
					<button type="button" class="sml-btn sml-btn--secondary" data-sml-verify-skip hidden><?php esc_html_e( 'Not now', 'smart-login' ); ?></button>
					<?php echo self::resend_html( 'data-sml-resend' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo $sml_terms; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</form>
			</div>
			</div>
		</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
