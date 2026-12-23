<?php
/**
 * Smart Login settings page, built on the AzarPixel WP Admin UI Kit.
 *
 * Extends the kit's schema-driven renderer with a few field types the kit
 * doesn't ship out of the box (textarea, decimal, secret password) and with
 * secret-masking behaviour for the bot-protection secret key.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SML_PLUGIN_DIR . 'admin/ui-kit/includes/class-apx-icons.php';
require_once SML_PLUGIN_DIR . 'admin/ui-kit/includes/class-apx-admin-page.php';

class SML_Admin_Page extends APX_Admin_Page {

	/** Placeholder written into the DOM in place of a saved secret. */
	const SECRET_PLACEHOLDER = '__sml_secret_unchanged__';

	public function __construct() {
		$wc_active = class_exists( 'WooCommerce' );

		$nav = array(
			array(
				'group' => __( 'Overview', 'smart-login' ),
				'items' => array(
					array( 'key' => 'dashboard', 'label' => __( 'Dashboard', 'smart-login' ), 'icon' => 'gauge' ),
					array( 'key' => 'users', 'label' => __( 'Users', 'smart-login' ), 'icon' => 'users' ),
				),
			),
			array(
				'group' => __( 'Setup', 'smart-login' ),
				'items' => array(
					array( 'key' => 'general', 'label' => __( 'General', 'smart-login' ), 'icon' => 'gear' ),
					array( 'key' => 'appearance', 'label' => __( 'Appearance', 'smart-login' ), 'icon' => 'brush' ),
					array( 'key' => 'social', 'label' => __( 'Social Login', 'smart-login' ), 'icon' => 'key' ),
					array( 'key' => 'verification', 'label' => __( 'Verification', 'smart-login' ), 'icon' => 'check' ),
					array( 'key' => 'sms', 'label' => __( 'SMS gateway', 'smart-login' ), 'icon' => 'cloud' ),
					array( 'key' => 'security', 'label' => __( 'Security', 'smart-login' ), 'icon' => 'lock' ),
					array( 'key' => 'emails', 'label' => __( 'Emails', 'smart-login' ), 'icon' => 'cloud' ),
					array( 'key' => 'logs', 'label' => __( 'Logs', 'smart-login' ), 'icon' => 'gauge' ),
				),
			),
		);

		if ( $wc_active ) {
			$nav[1]['items'][] = array( 'key' => 'woocommerce', 'label' => __( 'WooCommerce', 'smart-login' ), 'icon' => 'ext' );
		}

		$nav[1]['items'][] = array( 'key' => 'advanced', 'label' => __( 'Advanced', 'smart-login' ), 'icon' => 'wrench' );

		$panels = array(
			'dashboard'    => $this->panel_dashboard(),
			'users'        => $this->panel_users(),
			'general'      => $this->panel_general(),
			'appearance'   => $this->panel_appearance(),
			'social'       => $this->panel_social(),
			'verification' => $this->panel_verification(),
			'sms'          => $this->panel_sms(),
			'security'     => $this->panel_security(),
			'emails'       => $this->panel_emails(),
			'logs'         => $this->panel_logs(),
		);

		if ( $wc_active ) {
			$panels['woocommerce'] = $this->panel_woocommerce();
		}

		$panels['advanced'] = $this->panel_advanced();

		parent::__construct(
			array(
				'slug'        => 'smart-login',
				'menu_title'  => __( 'Smart Login', 'smart-login' ),
				'page_title'  => __( 'Smart Login Settings', 'smart-login' ),
				'brand'       => 'Smart Login',
				'version'     => SML_VERSION,
				'menu_icon'   => 'dashicons-lock',
				'position'    => 81,
				'assets_url'  => SML_PLUGIN_URL . 'admin/ui-kit/assets/',
				'option_name' => SML_Settings::OPTION_NAME,
				'defaults'    => SML_Settings::defaults(),
				'rest_ns'     => 'smart-login/v1',
				'help_html'   => sprintf(
					/* translators: %s: shortcode */
					esc_html__( 'Place %s on any page to render the login/register form.', 'smart-login' ),
					'<code>[smart_login_form]</code>'
				),
				'nav'         => $nav,
				'panels'      => $panels,
			)
		);

		add_action( 'wp_ajax_sml_users_table', array( $this, 'ajax_users_table' ) );
		add_action( 'wp_ajax_sml_email_preview', array( $this, 'ajax_email_preview' ) );
	}

	/* ── panel definitions ───────────────────────────────────────────── */

	/**
	 * The 'html' value here is deliberately left empty and filled in only
	 * inside render() — this whole config array is built unconditionally
	 * in the constructor (SML_Admin_Page is now constructed on every
	 * request, admin or not, so its REST route is always registered; see
	 * SML_Loader), so computing the dashboard's DB queries here would run
	 * them on every single front-end page load site-wide instead of only
	 * when this admin screen is actually being viewed.
	 */
	protected function panel_dashboard() {
		return array(
			'title'    => __( 'Dashboard', 'smart-login' ),
			'desc'     => __( 'Sign-ups, verification, and recent activity at a glance.', 'smart-login' ),
			'sections' => array(
				array(
					'fields' => array(
						array( 'type' => 'html', 'html' => '' ),
					),
				),
			),
		);
	}

	/**
	 * render() only ever runs from the actual admin_menu page callback, so
	 * this is the right (and only) place to compute the dashboard's
	 * queries — see the note on panel_dashboard().
	 */
	public function render() {
		$this->cfg['panels']['dashboard']['sections'][0]['fields'][0]['html'] = $this->dashboard_html();
		$this->cfg['panels']['users']['sections'][0]['fields'][0]['html']     = $this->users_html();
		parent::render();
	}

	protected function panel_general() {
		return array(
			'title'    => __( 'General', 'smart-login' ),
			'desc'     => __( 'Core behaviour of the login and registration form.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Sign-in method', 'smart-login' ),
					'desc'    => __( 'Choose what visitors sign in with. The detail that is not used to sign in becomes optional on the registration form — unless verification needs it: email verification needs an email address and mobile verification needs a mobile number. When only one country is allowed its code is filled in automatically, and a number typed as +98…, 0098…, 0912… or 912… (even with Persian digits) is read as the same number.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'    => 'select',
							'name'    => 'login_identifier',
							'label'   => __( 'Sign in with', 'smart-login' ),
							'options' => array(
								'both'   => __( 'Email and mobile number (two tabs)', 'smart-login' ),
								'email'  => __( 'Email only', 'smart-login' ),
								'mobile' => __( 'Mobile number only', 'smart-login' ),
							),
							'desc'    => __( 'This only changes the Smart Login form; wp-login.php still accepts usernames and emails. With "Mobile number only", accounts that have no mobile number — for example administrators created in the dashboard — sign in through wp-login.php instead.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'One-time code (OTP)', 'smart-login' ),
					'desc'    => __( 'Let visitors sign in with a code sent to their mobile (SMS) or email instead of — or on top of — a password. The code goes by SMS when the account has an Iranian mobile number and an SMS gateway is set up (Settings → SMS gateway), otherwise by email. Nothing tells a visitor whether an account exists. Administrators can always use wp-login.php.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'       => 'select',
							'name'       => 'login_otp',
							'label'      => __( 'Sign in with a code', 'smart-login' ),
							'options'    => array(
								'off'    => __( 'Off — password only', 'smart-login' ),
								'choice' => __( 'Optional — a "Sign in with a code" button next to the password', 'smart-login' ),
								'only'   => __( 'Code only — no password on the form', 'smart-login' ),
								'second' => __( 'Password, then a code (two steps)', 'smart-login' ),
							),
							'dep_master' => 'loginotp',
							'desc'       => __( 'With "Mobile number only" sign-in and no SMS gateway there is no way to deliver a code, so this stays off until a gateway is configured.', 'smart-login' ),
						),
						array(
							'type'  => 'toggle',
							'name'  => 'register_hide_password',
							'label' => __( 'Hide the password field when registering', 'smart-login' ),
							'desc'  => __( 'Only with "Code only". New accounts get a long random password that nobody needs; people sign in with codes.', 'smart-login' ),
							'dep'   => 'loginotp',
							'dep_value' => 'only',
						),
					),
				),
				array(
					'heading' => __( 'Registration form', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'register_hide_email',
							'label' => __( 'Hide the email field when registering', 'smart-login' ),
							'desc'  => __( 'Works while no email is needed: mobile-number sign-in with SMS verification. The account then gets an internal address that is never mailed. If email verification or email sign-in is on, the field stays.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Behaviour', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'enable_registration',
							'label' => __( 'Enable registration', 'smart-login' ),
							'desc'  => __( 'When off, the shortcode renders a login-only form and hides the Register tab.', 'smart-login' ),
						),
						array(
							'type'  => 'toggle',
							'name'  => 'enable_login_form',
							'label' => __( 'Enable custom login form', 'smart-login' ),
							'desc'  => __( 'Lets an admin disable the entire front-end form (shortcode renders nothing) without deactivating the plugin.', 'smart-login' ),
						),
						array(
							'type'    => 'select',
							'name'    => 'default_role',
							'label'   => __( 'Default role for new users', 'smart-login' ),
							'options' => $this->role_options(),
						),
						array(
							'type'  => 'page_select',
							'name'  => 'login_redirect_page_id',
							'label' => __( 'Redirect after login', 'smart-login' ),
							'desc'  => __( 'Where users land after logging in, verifying their email, or resetting their password — unless a specific destination was already requested (e.g. Cart/Checkout). Leave unset to use the site home page. Tip: point this at your My Account page.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Shortcode & form page', 'smart-login' ),
					'fields'  => array(
						array(
							'type' => 'html',
							'html' => '<div class="apx-row"><label>' . esc_html__( 'Shortcode', 'smart-login' ) . '</label>'
								. '<code id="sml-shortcode-ref" style="padding:6px 10px;border:1px solid var(--apx-border,#ddd);border-radius:6px;">[smart_login_form]</code> '
								. '<button type="button" class="button button-secondary" onclick="navigator.clipboard.writeText(\'[smart_login_form]\');this.textContent=\'' . esc_js( __( 'Copied!', 'smart-login' ) ) . '\';">' . esc_html__( 'Copy', 'smart-login' ) . '</button></div>',
						),
						array(
							'type'  => 'page_select',
							'name'  => 'login_page_id',
							'label' => __( 'Login page', 'smart-login' ),
							'desc'  => __( 'The page that contains the [smart_login_form] shortcode. Password-reset and email-verification links point here so they open the form. Also used as the redirect target for login-gated Cart/Checkout. If left unset, the plugin tries to find the page automatically.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Allowed countries for registration', 'smart-login' ),
					'desc'    => __( 'Only checked countries appear in the mobile-number country selector on the registration form; registering with any other country is rejected server-side too. Enabled by default: United States, Canada, and Western Europe.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'countries', 'name' => 'allowed_countries', 'label' => __( 'Allowed countries', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Persian digits', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'convert_digits_sitewide',
							'label' => __( 'Convert Persian digits in email and phone fields', 'smart-login' ),
							'desc'  => __( 'On every email and phone field of the public site — not only Smart Login\'s own forms, but also the WooCommerce checkout and My Account, contact forms and so on — Persian and Arabic digits are turned into English digits as they are typed. Smart Login\'s own forms and the user edit screen always do this on the server too.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Iranian registration', 'smart-login' ),
					'desc'    => __( 'Adds Iran to the country list, validates Iranian mobile numbers (10 digits starting with 9, a leading 0 is accepted) and can ask for the national ID when Iran is selected. Persian and Arabic digits are accepted in both fields.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'       => 'toggle',
							'name'       => 'enable_iran_fields',
							'label'      => __( 'Iranian mobile numbers & national ID', 'smart-login' ),
							'dep_master' => 'iran',
						),
						array(
							'type'  => 'toggle',
							'name'  => 'iran_national_id_required',
							'label' => __( 'Require the national ID', 'smart-login' ),
							'desc'  => __( 'When off, the field is still shown but may be left empty. Anything entered is always checked and must not already belong to another account.', 'smart-login' ),
							'dep'   => 'iran',
						),
					),
				),
				array(
					'heading' => __( 'Disposable email protection', 'smart-login' ),
					'desc'    => __( 'Rejects registration when the email address\'s domain matches the list below — reduces fake/fraudulent sign-ups from throwaway inboxes.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'block_disposable_emails',
							'label' => __( 'Block disposable/temporary email addresses', 'smart-login' ),
						),
						array(
							'type'        => 'list',
							'name'        => 'disposable_email_domains',
							'label'       => __( 'Blocked domains', 'smart-login' ),
							'help'        => __( 'One domain per line, e.g. mailinator.com — no @ sign.', 'smart-login' ),
							'placeholder' => "mailinator.com\nguerrillamail.com\n10minutemail.com",
						),
					),
				),
			),
		);
	}

	/**
	 * How the form looks: its design, the button colours and the small print.
	 */
	protected function panel_appearance() {
		return array(
			'title'    => __( 'Appearance', 'smart-login' ),
			'desc'     => __( 'The look of the login and registration form. Fonts always come from your theme.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Form design', 'smart-login' ),
					'fields'  => array(
						array(
							'type'    => 'design',
							'name'    => 'form_design',
							'label'   => __( 'Form design', 'smart-login' ),
							'options' => array(
								'minimal' => array( __( 'Minimal', 'smart-login' ), __( 'Plain boxes with fixed labels above them', 'smart-login' ) ),
								'google'  => array( __( 'Google style', 'smart-login' ), __( 'Outlined boxes; the label moves up onto the border', 'smart-login' ) ),
								'soft'    => array( __( 'Soft', 'smart-login' ), __( 'Rounded card with a shadow and filled boxes', 'smart-login' ) ),
								'split'   => array( __( 'Two columns', 'smart-login' ), __( 'A panel in the button color beside the form', 'smart-login' ) ),
							),
						),
						array(
							'type'      => 'text',
							'name'      => 'design_panel_title',
							'label'     => __( 'Panel title', 'smart-login' ),
							'desc'      => __( 'Shown on the colored panel under the site name. Leave empty for "Welcome".', 'smart-login' ),
							'dep'       => 'formdesign',
							'dep_value' => 'split',
						),
						array(
							'type'      => 'text',
							'name'      => 'design_panel_text',
							'label'     => __( 'Panel text', 'smart-login' ),
							'desc'      => __( 'One or two sentences under the title. Leave empty for the standard text. Hidden where the form is narrow, for example on phones.', 'smart-login' ),
							'dep'       => 'formdesign',
							'dep_value' => 'split',
						),
					),
				),
				array(
					'heading' => __( 'Logo', 'smart-login' ),
					'fields'  => array(
						array(
							'type'       => 'select',
							'name'       => 'form_logo',
							'label'      => __( 'Logo above the form', 'smart-login' ),
							'dep_master' => 'formlogo',
							'options'    => array(
								'none'   => __( 'No logo', 'smart-login' ),
								'site'   => __( 'Site logo', 'smart-login' ),
								'custom' => __( 'Another image', 'smart-login' ),
							),
							'desc'       => __( '"Site logo" is the one set in your theme (Appearance → Customize or the Site Editor). Without one nothing is shown.', 'smart-login' ),
						),
						array(
							'type'      => 'image',
							'name'      => 'form_logo_id',
							'label'     => __( 'Logo image', 'smart-login' ),
							'dep'       => 'formlogo',
							'dep_value' => 'custom',
						),
						array(
							'type'      => 'number',
							'name'      => 'form_logo_height',
							'label'     => __( 'Maximum logo height (pixels)', 'smart-login' ),
							'min'       => 20,
							'max'       => 200,
							'dep'       => 'formlogo',
							'dep_value' => 'site,custom',
						),
					),
				),
				array(
					'heading' => __( 'Button colors', 'smart-login' ),
					'desc'    => __( 'Colors of the main button (Log In, Create Account, Verify). The background color is also used for the active box and, in the two-column design, for the panel.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'color', 'name' => 'button_bg_color', 'label' => __( 'Button background color', 'smart-login' ) ),
						array( 'type' => 'color', 'name' => 'button_text_color', 'label' => __( 'Button text color', 'smart-login' ) ),
						array( 'type' => 'color', 'name' => 'button_hover_color', 'label' => __( 'Button color on hover', 'smart-login' ), 'auto' => 'button_bg_color', 'desc' => __( 'On "Automatic" a slightly different shade of the background color is used.', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Terms and conditions', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'form_terms_note',
							'label' => __( 'Show a terms and conditions note under the form', 'smart-login' ),
							'desc'  => __( '"By signing in or creating an account on this site you accept its terms and conditions."', 'smart-login' ),
						),
						array(
							'type'  => 'page_select',
							'name'  => 'terms_page_id',
							'label' => __( 'Terms and conditions page', 'smart-login' ),
							'desc'  => __( 'The note links to this page. Without one it is shown as plain text.', 'smart-login' ),
						),
					),
				),
			),
		);
	}

	/**
	 * "Continue with Google" settings — its own tab because setup (a
	 * Google Cloud OAuth client, an exact redirect URI) is a self-contained
	 * chunk of configuration, not something that belongs mixed into
	 * General or Security.
	 */
	protected function panel_social() {
		return array(
			'title'    => __( 'Social Login', 'smart-login' ),
			'desc'     => __( 'Let visitors sign in or register with their Google account. Independent of the email/password flow — off by default.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Google', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'enable_google_login',
							'label' => __( 'Enable "Continue with Google"', 'smart-login' ),
							'desc'  => __( 'Adds a Google button above the Log In and Create Account forms. Requires a Client ID and Secret below.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Redirect URI', 'smart-login' ),
					'desc'    => __( 'Add this exact URL to the OAuth client\'s "Authorized redirect URIs" in the Google Cloud Console — Google will refuse to sign in otherwise.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'html', 'html' => $this->google_redirect_uri_html() ),
					),
				),
				array(
					'heading' => __( 'Credentials', 'smart-login' ),
					'desc'    => __( 'From an OAuth 2.0 "Web application" client in Google Cloud Console → APIs & Services → Credentials. Upload the downloaded client JSON to fill both fields, or paste them in by hand.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'html', 'html' => $this->google_json_upload_html() ),
						array( 'type' => 'text', 'name' => 'google_client_id', 'label' => __( 'Client ID', 'smart-login' ) ),
						array( 'type' => 'password', 'name' => 'google_client_secret', 'label' => __( 'Client secret', 'smart-login' ), 'secret' => true, 'desc' => __( 'Stored with autoload disabled and never rendered back in plaintext. Leave blank to keep the current value.', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Access &amp; account linking', 'smart-login' ),
					'desc'    => __( 'Google sign-in does not go through the normal WordPress login, so plugins that add two-factor authentication there do not run on it. These settings decide how far that shortcut is allowed to reach.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'google_link_existing',
							'label' => __( 'Link Google to existing accounts', 'smart-login' ),
							'desc'  => __( 'When someone signs in with a Google address that already has an account here, connect the two. Google confirms the address belongs to them first. Turning this off means those visitors must use their password instead. The account owner is emailed the first time a link is made.', 'smart-login' ),
						),
						array(
							'type'  => 'toggle',
							'name'  => 'google_allow_admin_roles',
							'label' => __( 'Allow Google sign-in for site administrators', 'smart-login' ),
							'desc'  => __( 'Off by default, and best left off: with it on, anyone who controls an administrator\'s Google mailbox can sign in as that administrator without the WordPress password and without any second factor.', 'smart-login' ),
						),
						array(
							'type'  => 'toggle',
							'name'  => 'google_remember_session',
							'label' => __( 'Keep Google sign-ins signed in', 'smart-login' ),
							'desc'  => __( 'Stay signed in for 14 days after a Google sign-in. Turn off for shared or public computers, so the session ends when the browser closes.', 'smart-login' ),
						),
					),
				),
			),
		);
	}

	/** Read-only "Authorized redirect URI" box with a copy button. */
	protected function google_redirect_uri_html() {
		$url = SML_Google_Auth::callback_url();

		return '<div class="apx-row">'
			. '<label>' . esc_html__( 'Redirect URI', 'smart-login' ) . '</label>'
			. '<code style="padding:6px 10px;border:1px solid var(--apx-border,#ddd);border-radius:6px;word-break:break-all;">' . esc_html( $url ) . '</code> '
			. '<button type="button" class="button button-secondary" onclick="navigator.clipboard.writeText(\'' . esc_js( $url ) . '\');this.textContent=\'' . esc_js( __( 'Copied!', 'smart-login' ) ) . '\';">' . esc_html__( 'Copy', 'smart-login' ) . '</button>'
			. '</div>';
	}

	/**
	 * A file input that reads a Google OAuth client JSON on the client
	 * side (FileReader, never uploaded anywhere) and fills the Client
	 * ID / Secret fields below, dispatching real input events so the kit's
	 * unsaved-changes tracking picks them up.
	 */
	protected function google_json_upload_html() {
		return '<div class="apx-field-row">'
			. '<label><strong>' . esc_html__( 'Upload client JSON', 'smart-login' ) . '</strong></label>'
			. '<p class="description">' . esc_html__( 'The file Google Cloud Console offers to download for this OAuth client. Read locally in your browser — it is never uploaded to this server as a file.', 'smart-login' ) . '</p>'
			. '<input type="file" id="sml-google-json" accept="application/json,.json" style="margin:6px 0;">'
			. ' <span id="sml-google-json-status" style="font-size:13px;"></span>'
			. '</div>'
			. '<script>( function () {
				var input = document.getElementById( "sml-google-json" );
				var status = document.getElementById( "sml-google-json-status" );
				if ( ! input ) { return; }
				function fill( name, value ) {
					var el = document.querySelector( "[name=\\"" + name + "\\"]" );
					if ( ! el ) { return; }
					el.value = value;
					el.dispatchEvent( new Event( "input", { bubbles: true } ) );
					el.dispatchEvent( new Event( "change", { bubbles: true } ) );
				}
				input.addEventListener( "change", function () {
					var file = input.files && input.files[ 0 ];
					if ( ! file ) { return; }
					var reader = new FileReader();
					reader.onload = function () {
						var data;
						try { data = JSON.parse( String( reader.result || "" ) ); } catch ( e ) { data = null; }
						var block = data ? ( data.web || data.installed ) : null;
						if ( ! block || ! block.client_id || ! block.client_secret ) {
							status.style.color = "#d92d20";
							status.textContent = "' . esc_js( __( 'That does not look like a Google OAuth client JSON.', 'smart-login' ) ) . '";
							return;
						}
						fill( "google_client_id", block.client_id );
						fill( "google_client_secret", block.client_secret );
						status.style.color = "#12805c";
						status.textContent = "' . esc_js( __( 'Filled in below — review and Save.', 'smart-login' ) ) . '";
					};
					reader.readAsText( file );
				} );
			} )();</script>';
	}

	/**
	 * SMS gateway settings. The gateways are Iranian services, so the fields
	 * only appear once Iran is an allowed country; until then a note says how
	 * to get there.
	 */
	protected function panel_sms() {
		$panel = array(
			'title'    => __( 'SMS gateway', 'smart-login' ),
			'desc'     => __( 'Sends verification and password-reset codes by SMS to Iranian mobile numbers.', 'smart-login' ),
			'sections' => array(),
		);

		if ( ! SML_SMS::iran_allowed() ) {
			$panel['sections'][] = array(
				'heading' => __( 'SMS gateway', 'smart-login' ),
				'fields'  => array(
					array(
						'type' => 'html',
						'html' => '<div class="apx-row"><p class="description" style="max-width:640px;">'
							. esc_html__( 'SMS gateways are used for Iranian mobile numbers. Allow Iran under General → "Allowed countries for registration" (or switch on "Iranian registration") and this section opens up.', 'smart-login' )
							. '</p></div>',
					),
				),
			);

			return $panel;
		}

		$all      = implode( ',', array_diff( array_keys( SML_SMS::providers() ), array( 'none' ) ) );
		$patterns = 'kavenegar,ippanel_ws,farazsms,ippanel,melipayamak';

		$panel['sections'][] = array(
			'heading' => __( 'Gateway', 'smart-login' ),
			'desc'    => __( 'Choose your SMS provider and enter its credentials, then use the test box to check them. Codes only go to numbers the gateway can reach: Iranian (+98) ones.', 'smart-login' ),
			'fields'  => array(
				array(
					'type'       => 'select',
					'name'       => 'sms_provider',
					'label'      => __( 'SMS gateway', 'smart-login' ),
					'options'    => SML_SMS::providers(),
					'dep_master' => 'smsprov',
				),
				array( 'type' => 'text', 'name' => 'sms_site', 'label' => __( 'Site address for messages', 'smart-login' ), 'desc' => __( 'Printed wherever a message uses {site}, for example example.com. Leave empty to use this site\'s own address.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $all ),
				array( 'type' => 'text', 'name' => 'sms_username', 'label' => __( 'Username', 'smart-login' ), 'desc' => __( 'Melipayamak only.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'melipayamak' ),
				array( 'type' => 'password', 'name' => 'sms_api_key', 'label' => __( 'API key', 'smart-login' ), 'secret' => true, 'desc' => __( 'IPPanel: the API token (sent as the Authorization header). For Melipayamak this is the account password or API key. Stored with autoload disabled and never rendered back in plaintext. Leave blank to keep the current value.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $all ),
				array( 'type' => 'text', 'name' => 'sms_sender', 'label' => __( 'Sender line number', 'smart-login' ), 'desc' => __( 'The line your messages are sent from. For the IPPanel web service use the international form, for example +983000505.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws,farazsms,ippanel' ),
				array( 'type' => 'textarea', 'name' => 'sms_message', 'label' => __( 'Verification message text', 'smart-login' ), 'desc' => __( 'The text of the sign-up and login code message. Placeholders: {code} (or %code%), {site}, {site_name}, {expiry_minutes}. Plain text only; keep it short and leave out links. The code is a random number of the length set under Verification → Code length (6 by default). If the placeholder is missing the code is added at the end. Not used when a pattern code is set below.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws' ),
				array( 'type' => 'textarea', 'name' => 'sms_reset_message', 'label' => __( 'Password-reset message text', 'smart-login' ), 'desc' => __( 'Optional. The text of the password-reset code message; leave empty to use the verification message above.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws' ),
				array( 'type' => 'html', 'html' => $this->sms_preview_html() ),
				array( 'type' => 'text', 'name' => 'sms_template', 'label' => __( 'Template / pattern code', 'smart-login' ), 'desc' => __( 'Kavenegar: the verification template name. IPPanel (web service), FarazSMS and IPPanel (legacy): the pattern code. Melipayamak: the bodyId of the approved template. With the IPPanel web service, a pattern code makes the code go out as a pattern message, which is delivered right away without review; leave it empty to send the message text below instead.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $patterns ),
				array( 'type' => 'text', 'name' => 'sms_reset_template', 'label' => __( 'Password-reset template / pattern code', 'smart-login' ), 'desc' => __( 'Optional. A separate approved template for password-reset codes; leave empty to reuse the verification template above.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $patterns ),
				array( 'type' => 'text', 'name' => 'sms_code_variable', 'label' => __( 'Code variable name', 'smart-login' ), 'desc' => __( 'IPPanel (web service), FarazSMS and IPPanel (legacy): the variable in your pattern that receives the code, for example code.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws,farazsms,ippanel' ),
				array( 'type' => 'number', 'name' => 'sms_hourly_limit', 'label' => __( 'SMS codes per number per hour', 'smart-login' ), 'min' => 1, 'max' => 100, 'desc' => __( 'The most codes (sign-up, sign-in and password reset together) one phone number can be sent per hour, whichever account or IP asks. Protects you from SMS abuse and cost.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $all ),
				array( 'type' => 'html', 'html' => $this->test_sms_html() ),
			),
		);

		return $panel;
	}

	/**
	 * Logs screen: what to log, and the recent entries.
	 */
	protected function panel_logs() {
		return array(
			'title'    => __( 'Logs', 'smart-login' ),
			'desc'     => __( 'What happened when Smart Login sent an SMS or an email, and other problems.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Logging', 'smart-login' ),
					'fields'  => array(
						array(
							'type'    => 'select',
							'name'    => 'log_level',
							'label'   => __( 'What to log', 'smart-login' ),
							'options' => array(
								'errors' => __( 'Problems only (recommended)', 'smart-login' ),
								'all'    => __( 'Everything, including sends that worked', 'smart-login' ),
								'off'    => __( 'Nothing', 'smart-login' ),
							),
							'desc'    => __( 'Entries never contain codes, passwords or API keys, and phone numbers and email addresses are shortened. They are kept in a file under wp-content/uploads/smart-login-logs/ (the latest 2 MB). Switching logging off only stops new entries; use "Clear log" to delete the old ones.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Recent entries', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'html', 'html' => $this->logs_viewer_html() ),
					),
				),
			),
		);
	}

	/**
	 * Table of recent log entries with a filter, refresh, download and clear.
	 */
	protected function logs_viewer_html() {
		$t = array(
			'all'      => __( 'All entries', 'smart-login' ),
			'sms'      => __( 'SMS', 'smart-login' ),
			'email'    => __( 'Email', 'smart-login' ),
			'other'    => __( 'Other', 'smart-login' ),
			'errors'   => __( 'Problems only', 'smart-login' ),
			'refresh'  => __( 'Refresh', 'smart-login' ),
			'download' => __( 'Download', 'smart-login' ),
			'clear'    => __( 'Clear log', 'smart-login' ),
			'confirm'  => __( 'Delete all log entries?', 'smart-login' ),
			'empty'    => __( 'Nothing logged yet.', 'smart-login' ),
			'time'     => __( 'Time (UTC)', 'smart-login' ),
			'level'    => __( 'Level', 'smart-login' ),
			'channel'  => __( 'Channel', 'smart-login' ),
			'message'  => __( 'Message', 'smart-login' ),
			'error'    => __( 'Problem', 'smart-login' ),
			'info'     => __( 'OK', 'smart-login' ),
			'failed'   => __( 'Could not load the log.', 'smart-login' ),
		);

		return '<div id="sml-logs" class="apx-row">'
			. '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;">'
			. '<select id="sml-logs-filter">'
			. '<option value="">' . esc_html( $t['all'] ) . '</option>'
			. '<option value="SMS">' . esc_html( $t['sms'] ) . '</option>'
			. '<option value="Email">' . esc_html( $t['email'] ) . '</option>'
			. '<option value="Other">' . esc_html( $t['other'] ) . '</option>'
			. '<option value="errors">' . esc_html( $t['errors'] ) . '</option>'
			. '</select>'
			. '<button type="button" class="button" id="sml-logs-refresh">' . esc_html( $t['refresh'] ) . '</button>'
			. '<button type="button" class="button" id="sml-logs-download">' . esc_html( $t['download'] ) . '</button>'
			. '<button type="button" class="button" id="sml-logs-clear">' . esc_html( $t['clear'] ) . '</button>'
			. '<span id="sml-logs-meta" style="font-size:12px;color:#7a7a85;"></span>'
			. '</div>'
			. '<div style="overflow:auto;max-height:520px;border:1px solid #dcdcde;border-radius:6px;">'
			. '<table class="widefat striped" style="border:0;"><thead><tr>'
			. '<th style="width:150px;">' . esc_html( $t['time'] ) . '</th>'
			. '<th style="width:80px;">' . esc_html( $t['level'] ) . '</th>'
			. '<th style="width:90px;">' . esc_html( $t['channel'] ) . '</th>'
			. '<th>' . esc_html( $t['message'] ) . '</th>'
			. '</tr></thead><tbody id="sml-logs-body"></tbody></table>'
			. '</div>'
			. '</div>'
			. '<script>(function(){
				var T = ' . wp_json_encode( $t ) . ';
				var body = document.getElementById("sml-logs-body");
				if (!body) { return; }
				var filter = document.getElementById("sml-logs-filter");
				var meta = document.getElementById("sml-logs-meta");
				var last = [];
				function rest(path, opts) {
					opts = opts || {};
					opts.credentials = "same-origin";
					opts.headers = Object.assign({ "X-WP-Nonce": window.APX_UI.restNonce }, opts.headers || {});
					return fetch(window.APX_UI.restUrl.replace(/\\/$/, "") + path, opts).then(function(r){ return r.json(); });
				}
				function query(limit) {
					var v = filter.value, q = "?limit=" + limit;
					if (v === "errors") { q += "&only=errors"; } else if (v) { q += "&channel=" + encodeURIComponent(v); }
					return q;
				}
				function cell(text, style) {
					var td = document.createElement("td");
					td.textContent = text;
					if (style) { td.setAttribute("style", style); }
					return td;
				}
				function draw(entries) {
					body.textContent = "";
					if (!entries.length) {
						var tr = document.createElement("tr");
						var td = cell(T.empty); td.colSpan = 4; tr.appendChild(td); body.appendChild(tr);
						return;
					}
					entries.forEach(function(e){
						var tr = document.createElement("tr");
						tr.appendChild(cell(e.time, "white-space:nowrap;"));
						tr.appendChild(cell(e.level === "error" ? T.error : T.info, e.level === "error" ? "color:#d92d20;font-weight:600;" : "color:#12805c;"));
						tr.appendChild(cell(e.channel || "—"));
						tr.appendChild(cell(e.message, "word-break:break-word;"));
						body.appendChild(tr);
					});
				}
				function load() {
					rest("/logs" + query(200)).then(function(d){
						last = d.entries || [];
						draw(last);
						meta.textContent = (d.size ? Math.round(d.size / 1024) + " KB" : "0 KB");
					}).catch(function(){ meta.textContent = T.failed; });
				}
				document.getElementById("sml-logs-refresh").addEventListener("click", load);
				filter.addEventListener("change", load);
				document.getElementById("sml-logs-clear").addEventListener("click", function(){
					if (!window.confirm(T.confirm)) { return; }
					rest("/logs/clear", { method: "POST" }).then(load);
				});
				document.getElementById("sml-logs-download").addEventListener("click", function(){
					rest("/logs" + query(2000)).then(function(d){
						var text = (d.entries || []).map(function(e){ return "[" + e.time + "] [" + e.level.toUpperCase() + "] [" + e.channel + "] " + e.message; }).join("\\n");
						var a = document.createElement("a");
						a.href = URL.createObjectURL(new Blob([text + "\\n"], { type: "text/plain" }));
						a.download = "smart-login-log.txt";
						document.body.appendChild(a); a.click(); a.remove();
					});
				});
				document.addEventListener("click", function(e){
					var tab = e.target.closest ? e.target.closest("[data-apx-tab=\\"logs\\"]") : null;
					if (tab) { load(); }
				});
				if (location.hash === "#logs") { load(); }
			})();</script>';
	}

	/**
	 * @param WP_REST_Request $req
	 * @return WP_REST_Response
	 */
	public function rest_logs( WP_REST_Request $req ) {
		$limit   = max( 1, min( 2000, (int) $req->get_param( 'limit' ) ) );
		$channel = sanitize_text_field( (string) $req->get_param( 'channel' ) );
		$errors  = 'errors' === (string) $req->get_param( 'only' );

		return rest_ensure_response(
			array(
				'level'   => SML_Log::level(),
				'size'    => SML_Log::size(),
				'entries' => SML_Log::read( $limit, $channel, $errors ),
			)
		);
	}

	/**
	 * @return WP_REST_Response
	 */
	public function rest_logs_clear() {
		SML_Log::clear();

		return rest_ensure_response( array( 'cleared' => true ) );
	}

	protected function panel_verification() {
		return array(
			'title'    => __( 'Verification', 'smart-login' ),
			'desc'     => __( 'Controls how new accounts confirm their email address or mobile number.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Verification method', 'smart-login' ),
					'desc'    => __( 'Choose what new accounts must prove they own — or nothing at all. Mobile verification needs an SMS gateway (Settings → SMS gateway); until it is fully set up the site keeps verifying by email, so nobody is locked out of registering. Accounts created with Google sign-in are verified by Google and are never sent an SMS.', 'smart-login' ),
					'fields'  => array(
						array(
							'type'       => 'select',
							'name'       => 'verification_method',
							'label'      => __( 'Verify accounts by', 'smart-login' ),
							'options'    => array(
								'none'   => __( 'No verification (signed in right away)', 'smart-login' ),
								'email'  => __( 'Email (code and link)', 'smart-login' ),
								'mobile' => __( 'Mobile number (SMS code)', 'smart-login' ),
							),
							'desc'       => __( 'With no verification a new account is signed in as soon as it is created and nothing is sent. With mobile verification the email field on the registration form becomes optional, and a password-reset link no longer counts as verification.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Code & link', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'number', 'name' => 'code_length', 'label' => __( 'Code length', 'smart-login' ), 'min' => 4, 'max' => 8, 'desc' => __( 'Number of digits in the verification code.', 'smart-login' ) ),
						array( 'type' => 'number', 'name' => 'code_expiry_minutes', 'label' => __( 'Code expiry (minutes)', 'smart-login' ), 'min' => 1, 'max' => 1440, 'desc' => __( 'Drives both the backend TTL and the front-end countdown.', 'smart-login' ) ),
						array( 'type' => 'number', 'name' => 'link_expiry_minutes', 'label' => __( 'Link expiry (minutes)', 'smart-login' ), 'min' => 1, 'max' => 10080, 'desc' => __( 'Independent from the code expiry — the link uses its own signed, single-use token.', 'smart-login' ) ),
						array( 'type' => 'number', 'name' => 'resend_cooldown_seconds', 'label' => __( 'Resend cooldown (seconds)', 'smart-login' ), 'min' => 10, 'max' => 3600, 'desc' => __( 'The Resend button is disabled client-side for this long, and the server rejects early resend requests too.', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'verify_intro_text', 'label' => __( 'Verify page intro text', 'smart-login' ), 'desc' => __( 'Shown above the code input on the verify step.', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Access before verification', 'smart-login' ),
					'fields'  => array(
						array(
							'type'    => 'select',
							'name'    => 'block_until_verified',
							'label'   => __( 'Block login until verified', 'smart-login' ),
							'options' => array(
								'block'  => __( 'Block completely', 'smart-login' ),
								'notice' => __( 'Allow with notice', 'smart-login' ),
								'grace'  => __( 'Allow for a grace period', 'smart-login' ),
							),
						),
						array( 'type' => 'number', 'name' => 'grace_period_days', 'label' => __( 'Grace period before block (days)', 'smart-login' ), 'min' => 0, 'max' => 365, 'desc' => __( 'Only used when "Allow for a grace period" is selected above. 0 blocks immediately.', 'smart-login' ) ),
						array(
							'type'    => 'select',
							'name'    => 'legacy_unverified_prompt',
							'label'   => __( 'Pre-existing unverified accounts', 'smart-login' ),
							'options' => array(
								'none'       => __( 'No verification needed — log them straight in', 'smart-login' ),
								'email_only' => __( 'Send a reminder email only', 'smart-login' ),
								'prompt'     => __( 'Show a verification screen they can skip', 'smart-login' ),
							),
							'desc'    => __( 'How to treat accounts that existed before Smart Login was installed and never verified their email. They are never blocked. Only new registrations are ever required to verify. "Show a verification screen" adds the code entry on login with a "Not now" button.', 'smart-login' ),
						),
					),
				),
			),
		);
	}

	protected function panel_security() {
		return array(
			'title'    => __( 'Security', 'smart-login' ),
			'desc'     => __( 'Lockouts, bot protection, and rate limiting.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Lockouts', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'number', 'name' => 'max_code_attempts', 'label' => __( 'Max code attempts before lockout', 'smart-login' ), 'min' => 1, 'max' => 20 ),
						array( 'type' => 'number', 'name' => 'login_lockout_threshold', 'label' => __( 'Login attempt lockout threshold', 'smart-login' ), 'min' => 1, 'max' => 20 ),
						array( 'type' => 'number', 'name' => 'lockout_duration_minutes', 'label' => __( 'Lockout duration (minutes)', 'smart-login' ), 'min' => 1, 'max' => 1440 ),
					),
				),
				array(
					'heading' => __( 'Login access', 'smart-login' ),
					'desc'    => __( 'Restrict which user roles are permitted to log in through this form. Leave empty to allow every role (default). A user whose role isn\'t selected is signed back out immediately with a clear message — this only affects the [smart_login_form] form, not wp-login.php.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'roles', 'name' => 'allowed_login_roles', 'label' => __( 'Roles allowed to log in', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Bot protection', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'toggle', 'name' => 'enable_honeypot', 'label' => __( 'Enable honeypot field', 'smart-login' ), 'desc' => __( 'Adds a hidden field and a time-trap; submissions filled or submitted too fast are rejected as bots. This is a minor speed bump — the time-trap is a client-supplied value a scripted attacker can back-date. For real coverage on a public site, also select a bot-protection provider below.', 'smart-login' ) ),
						array(
							'type'    => 'select',
							'name'    => 'bot_protection_provider',
							'label'   => __( 'Bot protection provider', 'smart-login' ),
							'options' => array(
								'none'       => __( 'None', 'smart-login' ),
								'recaptcha'  => __( 'Google reCAPTCHA v3', 'smart-login' ),
								'turnstile'  => __( 'Cloudflare Turnstile', 'smart-login' ),
							),
						),
						array( 'type' => 'text', 'name' => 'bot_site_key', 'label' => __( 'Site key', 'smart-login' ), 'desc' => __( 'Used by whichever provider is selected above.', 'smart-login' ) ),
						array( 'type' => 'password', 'name' => 'bot_secret_key', 'label' => __( 'Secret key', 'smart-login' ), 'secret' => true, 'desc' => __( 'Stored with autoload disabled and never rendered back in plaintext. Leave blank to keep the current value.', 'smart-login' ) ),
						array( 'type' => 'decimal', 'name' => 'recaptcha_threshold', 'label' => __( 'reCAPTCHA v3 score threshold', 'smart-login' ), 'min' => 0, 'max' => 1, 'desc' => __( 'Only used when the provider is reCAPTCHA v3 (Turnstile is pass/fail).', 'smart-login' ) ),
					),
				),
			),
		);
	}

	protected function panel_emails() {
		return array(
			'title'    => __( 'Emails', 'smart-login' ),
			'desc'     => __( 'Sender identity and message templates. Available placeholders: {code}, {link}, {user}, {site_name}, {expiry_minutes}', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Sender', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'from_name', 'label' => __( 'From name', 'smart-login' ) ),
						array( 'type' => 'text', 'name' => 'from_email', 'label' => __( 'From email', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->test_email_html() ),
						array( 'type' => 'html', 'html' => $this->email_preview_ui() ),
					),
				),
				array(
					'heading' => __( 'Branding & footer', 'smart-login' ),
					'desc'    => __( 'Shown at the top and bottom of every email this plugin sends. {site_name} is available in the footer text.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'email_footer_name', 'label' => __( 'Site name in email', 'smart-login' ), 'desc' => __( 'Heading shown at the top of the email and in the footer line. Leave blank to use the WordPress site title.', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'email_footer_text', 'label' => __( 'Extra footer text', 'smart-login' ), 'desc' => __( 'Optional lines below the automated-message notice — company name, postal address, support contact, etc. Basic HTML and line breaks are allowed.', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Verification email', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'verify_subject', 'label' => __( 'Subject', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'verify_body', 'label' => __( 'Body', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->email_preview_button( 'verify' ) ),
					),
				),
				array(
					'heading' => __( 'Resend email', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'resend_subject', 'label' => __( 'Subject', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'resend_body', 'label' => __( 'Body', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->email_preview_button( 'resend' ) ),
					),
				),
				array(
					'heading' => __( 'Welcome email', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'welcome_subject', 'label' => __( 'Subject', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'welcome_body', 'label' => __( 'Body', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->email_preview_button( 'welcome' ) ),
					),
				),
				array(
					'heading' => __( 'Password reset email', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'reset_subject', 'label' => __( 'Subject', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'reset_body', 'label' => __( 'Body', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->email_preview_button( 'reset' ) ),
					),
				),
				array(
					'heading' => __( 'Google linked email', 'smart-login' ),
					'desc'    => __( 'Sent once, the first time a Google account is linked to an existing account — that account can be signed into without its password from then on, so its owner is told.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'text', 'name' => 'google_linked_subject', 'label' => __( 'Subject', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'google_linked_body', 'label' => __( 'Body', 'smart-login' ) ),
						array( 'type' => 'html', 'html' => $this->email_preview_button( 'google_linked' ) ),
					),
				),
			),
		);
	}

	protected function panel_woocommerce() {
		return array(
			'title'    => __( 'WooCommerce', 'smart-login' ),
			'desc'     => __( 'Optional integration with the WooCommerce My Account page.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'My Account forms', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'toggle', 'name' => 'wc_replace_login', 'label' => __( 'Replace My Account login form', 'smart-login' ), 'desc' => __( 'Swaps WooCommerce\'s default login form for the Smart Login form.', 'smart-login' ) ),
						array( 'type' => 'toggle', 'name' => 'wc_replace_register', 'label' => __( 'Replace My Account register form', 'smart-login' ), 'desc' => __( 'Swaps WooCommerce\'s default register form and applies the same verification flow.', 'smart-login' ) ),
					),
				),
				array(
					'heading' => __( 'Require login for these pages', 'smart-login' ),
					'desc'    => __( 'A visitor who isn\'t logged in is redirected to the Login page (set under General → "Shortcode & form page"), then sent back to the page they wanted once they log in or verify their email. If the Login page isn\'t set, this protection does nothing rather than risk locking visitors out.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'toggle', 'name' => 'require_login_cart', 'label' => __( 'Require login: Cart', 'smart-login' ) ),
						array( 'type' => 'toggle', 'name' => 'require_login_checkout', 'label' => __( 'Require login: Checkout', 'smart-login' ) ),
					),
				),
			),
		);
	}

	protected function panel_advanced() {
		return array(
			'title'    => __( 'Advanced', 'smart-login' ),
			'desc'     => __( 'Uninstall behaviour and settings import / export.', 'smart-login' ),
			'sections' => array(
				array(
					'heading' => __( 'Danger zone', 'smart-login' ),
					'fields'  => array(
						array(
							'type'  => 'toggle',
							'name'  => 'delete_data_on_uninstall',
							'label' => __( 'Delete plugin data on uninstall', 'smart-login' ),
							'desc'  => __( 'When on, deleting the plugin from Plugins → Installed Plugins permanently drops the verification table and settings. This cannot be undone.', 'smart-login' ),
						),
					),
				),
				array(
					'heading' => __( 'Import / export settings', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'html', 'html' => $this->import_export_html() ),
					),
				),
			),
		);
	}

	/**
	 * data-apx-dep attributes for a field row, so the settings screen can show
	 * the field only while its master (a toggle or a select) is on / has one
	 * of the listed values.
	 *
	 * @param array $f Field config.
	 * @return string
	 */
	protected static function dep_attrs( array $f ) {
		if ( empty( $f['dep'] ) ) {
			return '';
		}

		$out = ' data-apx-dep="' . esc_attr( $f['dep'] ) . '"';
		if ( ! empty( $f['dep_value'] ) ) {
			$out .= ' data-apx-dep-value="' . esc_attr( $f['dep_value'] ) . '"';
		}

		return $out;
	}

	/**
	 * Roles offered as the "default role for new users". Roles that can
	 * administer the site (manage_options / edit_users) are excluded — a
	 * self-registration default of Administrator is a privilege-escalation
	 * footgun, and SML_Settings::safe_default_role() enforces the same rule
	 * server-side regardless of what is stored.
	 *
	 * @return array<string,string>
	 */
	protected function role_options() {
		$roles = array();
		foreach ( wp_roles()->roles as $key => $role ) {
			$caps = isset( $role['capabilities'] ) ? (array) $role['capabilities'] : array();
			if ( ! empty( $caps['manage_options'] ) || ! empty( $caps['edit_users'] ) ) {
				continue;
			}
			$roles[ $key ] = translate_user_role( $role['name'] );
		}
		if ( ! $roles ) {
			$roles['subscriber'] = translate_user_role( 'Subscriber' );
		}
		return $roles;
	}

	/* ── dashboard ───────────────────────────────────────────────────── */

	/**
	 * Builds the whole dashboard panel body as one HTML block (KPI cards,
	 * sign-up chart, recent-logins table) — rendered as a single 'html'
	 * field since the kit's schema-driven panels don't otherwise support
	 * fully custom layouts.
	 *
	 * @return string
	 */
	protected function dashboard_html() {
		$s = $this->dash_stats();

		ob_start();
		?>
		<div class="apx-kpi-strip" style="display:flex;flex-wrap:wrap;gap:14px;margin-bottom:16px;">
			<?php
			echo $this->metric_card( __( 'All users', 'smart-login' ), number_format_i18n( $s['total'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->metric_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				__( 'Verified', 'smart-login' ),
				number_format_i18n( $s['verified'] ),
				'#12805c',
				$s['total'] > 0 ? sprintf( '%d%%', round( $s['verified'] / $s['total'] * 100 ) ) : ''
			);
			echo $this->metric_card( __( 'Pending verification', 'smart-login' ), number_format_i18n( $s['pending'] ), '#92590a' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->metric_card( __( 'Legacy accounts', 'smart-login' ), number_format_i18n( $s['legacy'] ), '#7a7a85' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<div class="apx-kpi-strip" style="display:flex;flex-wrap:wrap;gap:14px;margin-bottom:28px;">
			<div class="apx-metric" style="flex:2;min-width:280px;padding:15px 18px;background:#fcfcfd;border:1px solid #e9e9ee;border-top:3px solid #4d5fd6;border-radius:10px;">
				<div style="font-size:11.5px;font-weight:600;color:#8b8b95;text-transform:uppercase;letter-spacing:.05em;"><?php esc_html_e( 'New sign-ups', 'smart-login' ); ?></div>
				<div style="display:flex;gap:30px;margin-top:8px;">
					<div><div style="font-size:23px;font-weight:700;color:#3a3f4b;line-height:1.15;"><?php echo esc_html( number_format_i18n( $s['new_24h'] ) ); ?></div><div style="font-size:11px;color:#8b8b95;"><?php esc_html_e( 'last 24h', 'smart-login' ); ?></div></div>
					<div><div style="font-size:23px;font-weight:700;color:#3a3f4b;line-height:1.15;"><?php echo esc_html( number_format_i18n( $s['new_7d'] ) ); ?></div><div style="font-size:11px;color:#8b8b95;"><?php esc_html_e( 'last 7 days', 'smart-login' ); ?></div></div>
					<div><div style="font-size:23px;font-weight:700;color:#3a3f4b;line-height:1.15;"><?php echo esc_html( number_format_i18n( $s['new_30d'] ) ); ?></div><div style="font-size:11px;color:#8b8b95;"><?php esc_html_e( 'last 30 days', 'smart-login' ); ?></div></div>
				</div>
			</div>
			<?php echo $this->metric_card( __( 'Logins (24h)', 'smart-login' ), number_format_i18n( $s['logins_24h'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>

		<h2 class="apx-section-h">
			<?php esc_html_e( 'Sign-ups — last 6 months', 'smart-login' ); ?>
			<span style="font-weight:400;color:#7a7a85;font-size:13px;">
				<?php
				$chart_total = array_sum( $s['chart'] );
				/* translators: %s: number of sign-ups */
				echo esc_html( '(' . sprintf( _n( '%s total', '%s total', $chart_total, 'smart-login' ), number_format_i18n( $chart_total ) ) . ')' );
				?>
			</span>
		</h2>
		<?php echo $this->render_signup_chart( $s['chart'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:26px;margin-top:28px;">
			<div>
				<h2 class="apx-section-h"><?php esc_html_e( 'Recent sign-ups', 'smart-login' ); ?></h2>
				<?php echo $this->activity_table( $s['recent_signups'], __( 'Registered', 'smart-login' ), 'registered' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<div>
				<h2 class="apx-section-h"><?php esc_html_e( 'Recent logins', 'smart-login' ); ?></h2>
				<?php echo $this->activity_table( $s['recent_logins'], __( 'Last login', 'smart-login' ), 'when' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>

		<h2 class="apx-section-h" style="margin-top:28px;"><?php esc_html_e( 'Most password-reset requests', 'smart-login' ); ?></h2>
		<div class="apx-table-scroll">
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'User', 'smart-login' ); ?></th>
					<th><?php esc_html_e( 'Email', 'smart-login' ); ?></th>
					<th><?php esc_html_e( 'Requests', 'smart-login' ); ?></th>
					<th><?php esc_html_e( 'Last request', 'smart-login' ); ?></th>
				</tr></thead>
				<tbody>
					<?php if ( ! $s['top_reset'] ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No password-reset requests yet.', 'smart-login' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $s['top_reset'] as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['name'] ); ?></td>
							<td><?php echo esc_html( $row['email'] ); ?></td>
							<td><strong><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></strong></td>
							<td><?php echo esc_html( $row['when'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * One KPI card. $suffix is a small dimmed figure after the value
	 * (e.g. a percentage).
	 *
	 * @param string $label
	 * @param string $value
	 * @param string $color
	 * @param string $suffix
	 * @return string
	 */
	protected function metric_card( $label, $value, $color = '#3a3f4b', $suffix = '' ) {
		return sprintf(
			'<div class="apx-metric" style="flex:1;min-width:150px;padding:15px 18px;background:#fcfcfd;border:1px solid #e9e9ee;border-top:3px solid %2$s;border-radius:10px;">'
				. '<div style="font-size:11.5px;font-weight:600;color:#8b8b95;text-transform:uppercase;letter-spacing:.05em;">%1$s</div>'
				. '<div style="font-size:27px;font-weight:700;color:%2$s;margin-top:5px;line-height:1.15;">%3$s%4$s</div>'
				. '</div>',
			esc_html( $label ),
			esc_attr( $color ),
			esc_html( $value ),
			'' !== $suffix ? ' <span style="font-size:13px;font-weight:500;color:#8b8b95;">' . esc_html( $suffix ) . '</span>' : ''
		);
	}

	/**
	 * A compact activity table: User / Email / Phone / <time column> / Status.
	 *
	 * @param array  $rows       Each: name, email, phone, status, plus the $time_key value.
	 * @param string $time_label Header for the time column.
	 * @param string $time_key   Row key holding the pre-formatted time string.
	 * @return string
	 */
	protected function activity_table( array $rows, $time_label, $time_key ) {
		ob_start();
		?>
		<div class="apx-table-scroll">
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'User', 'smart-login' ); ?></th>
					<th><?php esc_html_e( 'Email', 'smart-login' ); ?></th>
					<th><?php esc_html_e( 'Phone', 'smart-login' ); ?></th>
					<th><?php echo esc_html( $time_label ); ?></th>
					<th><?php esc_html_e( 'Status', 'smart-login' ); ?></th>
				</tr></thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'Nothing recorded yet.', 'smart-login' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['name'] ); ?></td>
							<td><?php echo esc_html( $row['email'] ); ?></td>
							<td><?php echo esc_html( $row['phone'] ); ?></td>
							<td><?php echo esc_html( isset( $row[ $time_key ] ) ? $row[ $time_key ] : '' ); ?></td>
							<td>
								<?php if ( 'verified' === $row['status'] ) : ?>
									<span style="color:#12805c;">● <?php esc_html_e( 'Verified', 'smart-login' ); ?></span>
								<?php elseif ( 'pending' === $row['status'] ) : ?>
									<span style="color:#92590a;">● <?php esc_html_e( 'Pending', 'smart-login' ); ?></span>
								<?php else : ?>
									<span style="color:#9a9aa2;">— <?php esc_html_e( 'Legacy', 'smart-login' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Everything the dashboard shows, gathered in one place. Only ever
	 * called from render() — see the note on panel_dashboard().
	 *
	 * @return array<string,mixed>
	 */
	protected function dash_stats() {
		global $wpdb;

		$total    = (int) count_users()['total_users'];
		$verified = $this->count_verified_users();
		$pending  = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'sml_email_verified' AND meta_value = '0'" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		);
		$legacy = max( 0, $total - $verified - $pending );

		$since = function ( $sql_interval ) use ( $wpdb ) {
			return (int) $wpdb->get_var(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$sql_interval})"
			);
		};

		$logins_24h = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'sml_last_login' AND (meta_value + 0) >= %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				time() - DAY_IN_SECONDS
			)
		);

		return array(
			'total'          => $total,
			'verified'       => $verified,
			'pending'        => $pending,
			'legacy'         => $legacy,
			'new_24h'        => $since( '1 DAY' ),
			'new_7d'         => $since( '7 DAY' ),
			'new_30d'        => $since( '30 DAY' ),
			'logins_24h'     => $logins_24h,
			'chart'          => $this->signups_last_6_months(),
			'recent_signups' => $this->recent_signups( 8 ),
			'recent_logins'  => $this->recent_logins( 8 ),
			'top_reset'      => $this->top_reset_requesters( 8 ),
		);
	}

	/**
	 * Accounts that have requested the most password resets.
	 *
	 * @param int $limit
	 * @return array<int,array{name:string,email:string,count:int,when:string}>
	 */
	protected function top_reset_requesters( $limit = 8 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, meta_value AS c FROM {$wpdb->usermeta} WHERE meta_key = 'sml_reset_requests' AND ( meta_value + 0 ) > 0 ORDER BY ( meta_value + 0 ) DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$limit
			)
		);

		$ids = array_map(
			function ( $r ) {
				return (int) $r->user_id;
			},
			(array) $rows
		);
		if ( $ids ) {
			cache_users( $ids );
		}

		$out = array();
		foreach ( (array) $rows as $r ) {
			$user = get_userdata( (int) $r->user_id );
			if ( ! $user ) {
				continue;
			}
			$last = (int) get_user_meta( $user->ID, 'sml_reset_requested_at', true );
			$out[] = array(
				'name'  => $user->display_name ? $user->display_name : trim( $user->first_name . ' ' . $user->last_name ),
				'email' => $user->user_email,
				'count' => (int) $r->c,
				/* translators: %s: human-readable time difference, e.g. "3 hours" */
				'when'  => $last ? sprintf( __( '%s ago', 'smart-login' ), human_time_diff( $last, time() ) ) : '&mdash;',
			);
		}

		return $out;
	}

	/**
	 * @param int $limit
	 * @return array<int,array{name:string,email:string,phone:string,registered:string,status:string}>
	 */
	protected function recent_signups( $limit = 8 ) {
		$q = new WP_User_Query( array(
			'number'  => $limit,
			'orderby' => 'registered',
			'order'   => 'DESC',
			'fields'  => 'ID',
		) );

		$ids = array_map( 'intval', (array) $q->get_results() );
		if ( $ids ) {
			cache_users( $ids );
		}

		$out = array();
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}
			$out[] = array(
				'name'       => $user->display_name ? $user->display_name : trim( $user->first_name . ' ' . $user->last_name ),
				'email'      => $user->user_email,
				'phone'      => $this->user_phone( $id ),
				'registered' => $user->user_registered
					/* translators: %s: human-readable time difference, e.g. "3 hours" */
					? sprintf( __( '%s ago', 'smart-login' ), human_time_diff( strtotime( $user->user_registered . ' UTC' ), time() ) )
					: '',
				'status'     => $this->user_status( $id ),
			);
		}

		return $out;
	}

	/** sml_phone, falling back to the WooCommerce billing phone. */
	protected function user_phone( $user_id ) {
		$phone = (string) get_user_meta( $user_id, 'sml_phone', true );
		return '' !== $phone ? $phone : (string) get_user_meta( $user_id, 'billing_phone', true );
	}

	/** 'verified' | 'pending' | 'legacy'. */
	protected function user_status( $user_id ) {
		if ( SML_Verification::is_verified( $user_id ) ) {
			return 'verified';
		}
		return SML_Verification::has_verification_record( $user_id ) ? 'pending' : 'legacy';
	}

	/* ── Users panel ─────────────────────────────────────────────────── */

	/**
	 * The 'html' is filled in render() (see panel_dashboard note) so the
	 * per-user queries only run when this screen is actually viewed.
	 */
	protected function panel_users() {
		return array(
			'title'    => __( 'Users', 'smart-login' ),
			'desc'     => __( 'Every account, with data pulled together from Smart Login and (when active) WooCommerce.', 'smart-login' ),
			'sections' => array(
				array(
					'fields' => array(
						array( 'type' => 'html', 'html' => '' ),
					),
				),
			),
		);
	}

	/** Per-page row count for the Users table. */
	const USERS_PER_PAGE = 25;

	/** Meta key each sortable-by-value column maps to. */
	protected function users_sort_meta() {
		return array(
			'last_login' => 'sml_last_login',
			'resets'     => 'sml_reset_requests',
			'orders'     => '_order_count',
			'spent'      => '_money_spent',
		);
	}

	/**
	 * Static shell for the Users panel: filter bar, table, pager container.
	 * Rows are (re)filled by ajax_users_table() over admin-ajax; the first
	 * page is also rendered inline so there is no initial flash.
	 */
	protected function users_html() {
		$wc    = function_exists( 'wc_get_customer_order_count' );
		$first = $this->users_table_payload( $this->users_table_args( array() ) );
		$nonce = wp_create_nonce( 'sml_users_table' );

		$col = function ( $key, $label ) {
			return sprintf(
				'<th data-sort="%1$s" style="cursor:pointer;user-select:none;white-space:nowrap;">%2$s<span class="sml-arrow" style="color:#4d5fd6;"></span></th>',
				esc_attr( $key ),
				esc_html( $label )
			);
		};

		ob_start();
		?>
		<div id="sml-users" data-nonce="<?php echo esc_attr( $nonce ); ?>">

			<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px;">
				<input type="search" data-filter="search" placeholder="<?php esc_attr_e( 'Name, email, address, phone…', 'smart-login' ); ?>" style="min-width:260px;flex:1;max-width:420px;">
				<select data-filter="status">
					<option value=""><?php esc_html_e( 'All statuses', 'smart-login' ); ?></option>
					<option value="verified"><?php esc_html_e( 'Verified', 'smart-login' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Pending', 'smart-login' ); ?></option>
					<option value="legacy"><?php esc_html_e( 'Legacy', 'smart-login' ); ?></option>
				</select>
				<?php if ( $wc ) : ?>
					<select data-filter="customer">
						<option value=""><?php esc_html_e( 'All customers', 'smart-login' ); ?></option>
						<option value="has"><?php esc_html_e( 'Has orders', 'smart-login' ); ?></option>
						<option value="none"><?php esc_html_e( 'No orders', 'smart-login' ); ?></option>
					</select>
				<?php endif; ?>
				<select data-filter="window">
					<option value=""><?php esc_html_e( 'Registered: any time', 'smart-login' ); ?></option>
					<option value="d1"><?php esc_html_e( 'Registered: last 24h', 'smart-login' ); ?></option>
					<option value="d7"><?php esc_html_e( 'Registered: last 7 days', 'smart-login' ); ?></option>
					<option value="d30"><?php esc_html_e( 'Registered: last 30 days', 'smart-login' ); ?></option>
					<option value="m12"><?php esc_html_e( 'Registered: last 12 months', 'smart-login' ); ?></option>
				</select>
				<span data-users-count style="font-size:13px;color:#7a7a85;"></span>
			</div>

			<div class="apx-table-scroll">
				<table class="widefat striped">
					<thead><tr>
						<?php
						echo $col( 'name', __( 'User', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $col( 'email', __( 'Email', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
						<th><?php esc_html_e( 'Phone', 'smart-login' ); ?></th>
						<th><?php esc_html_e( 'Address', 'smart-login' ); ?></th>
						<?php
						echo $col( 'registered', __( 'Registered', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $col( 'last_login', __( 'Last login', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
						<th><?php esc_html_e( 'Verified', 'smart-login' ); ?></th>
						<?php echo $col( 'resets', __( 'Resets', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php if ( $wc ) : ?>
							<?php
							echo $col( 'orders', __( 'Orders', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo $col( 'spent', __( 'Spent', 'smart-login' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
							<th><?php esc_html_e( 'Last order', 'smart-login' ); ?></th>
						<?php endif; ?>
					</tr></thead>
					<tbody><?php echo $first['tbody']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody>
				</table>
			</div>

			<div data-users-pager style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin-top:12px;"><?php echo $first['pager']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</div>

		<script>
		( function () {
			var wrap = document.getElementById( 'sml-users' );
			if ( ! wrap || ! window.ajaxurl ) { return; }
			var tbody = wrap.querySelector( 'tbody' );
			var pager = wrap.querySelector( '[data-users-pager]' );
			var count = wrap.querySelector( '[data-users-count]' );
			var nonce = wrap.dataset.nonce;
			var timer = null;
			var state = { search: '', status: '', customer: '', window: '', orderby: 'registered', order: 'desc', page: 1 };

			function arrows() {
				wrap.querySelectorAll( 'th[data-sort]' ).forEach( function ( th ) {
					var s = th.querySelector( '.sml-arrow' );
					if ( ! s ) { return; }
					s.textContent = th.dataset.sort === state.orderby ? ( state.order === 'asc' ? ' ▲' : ' ▼' ) : '';
				} );
			}

			function load() {
				tbody.style.opacity = '0.45';
				var body = new URLSearchParams();
				body.set( 'action', 'sml_users_table' );
				body.set( 'nonce', nonce );
				Object.keys( state ).forEach( function ( k ) { body.set( k, state[ k ] ); } );
				fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						if ( res && res.success ) {
							tbody.innerHTML = res.data.tbody;
							pager.innerHTML = res.data.pager;
							if ( count ) { count.textContent = res.data.count || ''; }
						}
					} )
					.catch( function () {} )
					.then( function () { tbody.style.opacity = ''; arrows(); } );
			}

			wrap.addEventListener( 'input', function ( e ) {
				if ( ! e.target.matches( '[data-filter="search"]' ) ) { return; }
				state.search = e.target.value;
				state.page = 1;
				clearTimeout( timer );
				timer = setTimeout( load, 350 );
			} );
			wrap.addEventListener( 'change', function ( e ) {
				var el = e.target.closest( 'select[data-filter]' );
				if ( ! el ) { return; }
				state[ el.dataset.filter ] = el.value;
				state.page = 1;
				load();
			} );
			wrap.addEventListener( 'click', function ( e ) {
				var th = e.target.closest( 'th[data-sort]' );
				if ( th ) {
					var k = th.dataset.sort;
					if ( state.orderby === k ) { state.order = state.order === 'asc' ? 'desc' : 'asc'; }
					else { state.orderby = k; state.order = 'desc'; }
					state.page = 1;
					load();
					return;
				}
				var pg = e.target.closest( '[data-page]' );
				if ( pg ) {
					e.preventDefault();
					state.page = parseInt( pg.dataset.page, 10 ) || 1;
					load();
				}
			} );

			arrows();
		} )();
		</script>
		<?php
		return ob_get_clean();
	}

	/** admin-ajax handler for the Users table. */
	public function ajax_users_table() {
		check_ajax_referer( 'sml_users_table', 'nonce' );
		if ( ! current_user_can( $this->cfg['capability'] ) ) {
			wp_send_json_error();
		}

		wp_send_json_success( $this->users_table_payload( $this->users_table_args( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Normalises a request bag (or an empty array for defaults) into the
	 * filter / sort / page args the table uses.
	 *
	 * @param array $src
	 * @return array
	 */
	protected function users_table_args( $src ) {
		$get = function ( $k, $d = '' ) use ( $src ) {
			return isset( $src[ $k ] ) ? sanitize_text_field( wp_unslash( $src[ $k ] ) ) : $d;
		};

		$orderby = sanitize_key( $get( 'orderby', 'registered' ) );
		$allowed = array_merge( array( 'registered', 'name', 'email' ), array_keys( $this->users_sort_meta() ) );

		return array(
			'search'   => $get( 'search' ),
			'status'   => sanitize_key( $get( 'status' ) ),
			'customer' => sanitize_key( $get( 'customer' ) ),
			'window'   => sanitize_key( $get( 'window' ) ),
			'orderby'  => in_array( $orderby, $allowed, true ) ? $orderby : 'registered',
			'order'    => 'asc' === strtolower( $get( 'order' ) ) ? 'ASC' : 'DESC',
			'page'     => max( 1, (int) $get( 'page', 1 ) ),
		);
	}

	/**
	 * Runs the query for the given args and returns ready-to-inject
	 * tbody / pager HTML plus the results-count string.
	 *
	 * @param array $args
	 * @return array{tbody:string,pager:string,count:string}
	 */
	protected function users_table_payload( $args ) {
		$per_page = self::USERS_PER_PAGE;
		$found    = $this->users_query( $args );
		$pages    = max( 1, (int) ceil( $found['total'] / $per_page ) );

		if ( $found['ids'] ) {
			cache_users( $found['ids'] );
		}

		return array(
			'tbody' => $this->render_users_tbody( $found['ids'] ),
			'pager' => $this->render_users_pager( (int) $args['page'], $pages ),
			'count' => sprintf(
				/* translators: %s: number of users */
				_n( '%s user', '%s users', $found['total'], 'smart-login' ),
				number_format_i18n( $found['total'] )
			),
		);
	}

	/**
	 * @param array $args From users_table_args().
	 * @return array{ids:int[],total:int}
	 */
	protected function users_query( $args ) {
		$q = array(
			'number'      => self::USERS_PER_PAGE,
			'paged'       => $args['page'],
			'fields'      => 'ID',
			'count_total' => true,
		);

		if ( '' !== $args['search'] ) {
			$include = $this->search_user_ids( $args['search'] );
			if ( ! $include ) {
				return array( 'ids' => array(), 'total' => 0 );
			}
			$q['include'] = $include;
		}

		$meta_query = array();

		if ( 'verified' === $args['status'] ) {
			$meta_query[] = array( 'key' => 'sml_email_verified', 'value' => '1' );
		} elseif ( 'pending' === $args['status'] ) {
			$meta_query[] = array( 'key' => 'sml_email_verified', 'value' => '0' );
		} elseif ( 'legacy' === $args['status'] ) {
			$meta_query[] = array( 'key' => 'sml_email_verified', 'compare' => 'NOT EXISTS' );
		}

		if ( 'has' === $args['customer'] ) {
			$meta_query[] = array( 'key' => '_order_count', 'value' => 0, 'type' => 'NUMERIC', 'compare' => '>' );
		} elseif ( 'none' === $args['customer'] ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array( 'key' => '_order_count', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_order_count', 'value' => 0, 'type' => 'NUMERIC', 'compare' => '<=' ),
			);
		}

		$sort_meta = $this->users_sort_meta();
		if ( isset( $sort_meta[ $args['orderby'] ] ) ) {
			$key = $sort_meta[ $args['orderby'] ];
			// OR + NOT EXISTS forces a LEFT JOIN so users without the meta
			// still appear (they sort last).
			$meta_query['sml_sort'] = array(
				'relation' => 'OR',
				array( 'key' => $key, 'compare' => 'EXISTS', 'type' => 'NUMERIC' ),
				array( 'key' => $key, 'compare' => 'NOT EXISTS' ),
			);
			$q['orderby'] = array( 'sml_sort' => $args['order'], 'user_registered' => 'DESC' );
		} elseif ( 'name' === $args['orderby'] ) {
			$q['orderby'] = array( 'display_name' => $args['order'] );
		} elseif ( 'email' === $args['orderby'] ) {
			$q['orderby'] = array( 'user_email' => $args['order'] );
		} else {
			$q['orderby'] = array( 'user_registered' => $args['order'] );
		}

		if ( $meta_query ) {
			$q['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$days = array( 'd1' => 1, 'd7' => 7, 'd30' => 30, 'm12' => 365 );
		if ( isset( $days[ $args['window'] ] ) ) {
			$q['date_query'] = array(
				array( 'after' => $days[ $args['window'] ] . ' days ago', 'column' => 'user_registered', 'inclusive' => true ),
			);
		}

		$uq = new WP_User_Query( $q );

		return array(
			'ids'   => array_map( 'intval', (array) $uq->get_results() ),
			'total' => (int) $uq->get_total(),
		);
	}

	/**
	 * Union of user ids matching a term across the core columns and the
	 * phone / name / billing-address meta. Capped so a broad term can't
	 * blow up memory.
	 *
	 * @param string $term
	 * @return int[]
	 */
	protected function search_user_ids( $term ) {
		global $wpdb;

		$core = new WP_User_Query(
			array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ),
				'fields'         => 'ID',
				'number'         => 2000,
			)
		);
		$ids = array_map( 'intval', (array) $core->get_results() );

		$keys         = array( 'sml_phone', 'first_name', 'last_name', 'billing_phone', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country' );
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$meta_ids     = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ($placeholders) AND meta_value LIKE %s LIMIT 2000",
				array_merge( $keys, array( '%' . $wpdb->esc_like( $term ) . '%' ) )
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $meta_ids ) ) ) );
	}

	/**
	 * @param int[] $ids
	 * @return string <tr> markup.
	 */
	protected function render_users_tbody( array $ids ) {
		$wc  = function_exists( 'wc_get_customer_order_count' );
		$fmt = get_option( 'date_format' );

		if ( ! $ids ) {
			return '<tr><td colspan="' . ( $wc ? 11 : 8 ) . '">' . esc_html__( 'No matching users.', 'smart-login' ) . '</td></tr>';
		}

		$out = '';
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}

			$status  = $this->user_status( $id );
			$last_ts = (int) get_user_meta( $id, 'sml_last_login', true );
			$resets  = (int) get_user_meta( $id, 'sml_reset_requests', true );

			if ( 'verified' === $status ) {
				$badge = '<span style="color:#12805c;">&#9679; ' . esc_html__( 'Verified', 'smart-login' ) . '</span>';
			} elseif ( 'pending' === $status ) {
				$badge = '<span style="color:#92590a;">&#9679; ' . esc_html__( 'Pending', 'smart-login' ) . '</span>';
			} else {
				$badge = '<span style="color:#9a9aa2;">&mdash; ' . esc_html__( 'Legacy', 'smart-login' ) . '</span>';
			}

			$phone = $this->user_phone( $id );
			$addr  = $this->billing_address_line( $id );

			$out .= '<tr>';
			$out .= '<td>' . esc_html( $user->display_name ? $user->display_name : trim( $user->first_name . ' ' . $user->last_name ) ) . '</td>';
			$out .= '<td>' . esc_html( $user->user_email ) . '</td>';
			$out .= '<td>' . ( '' !== $phone ? esc_html( $phone ) : '&mdash;' ) . '</td>';
			$out .= '<td style="max-width:240px;">' . ( '' !== $addr ? esc_html( $addr ) : '&mdash;' ) . '</td>';
			$out .= '<td>' . esc_html( $user->user_registered ? date_i18n( $fmt, strtotime( $user->user_registered . ' UTC' ) ) : '' ) . '</td>';
			$out .= '<td>' . ( $last_ts ? esc_html( sprintf( __( '%s ago', 'smart-login' ), human_time_diff( $last_ts, time() ) ) ) : '&mdash;' ) . '</td>';
			$out .= '<td>' . $badge . '</td>';
			$out .= '<td>' . ( $resets ? esc_html( number_format_i18n( $resets ) ) : '&mdash;' ) . '</td>';

			if ( $wc ) {
				$summary = $this->wc_customer_summary( $id );
				$out    .= '<td>' . esc_html( number_format_i18n( $summary['orders'] ) ) . '</td>';
				$out    .= '<td>' . wp_kses_post( $summary['spent'] ) . '</td>';
				$out    .= '<td>' . ( '' !== $summary['last_order'] ? esc_html( $summary['last_order'] ) : '&mdash;' ) . '</td>';
			}

			$out .= '</tr>';
		}

		return $out;
	}

	/**
	 * @param int $page
	 * @param int $pages
	 * @return string
	 */
	protected function render_users_pager( $page, $pages ) {
		if ( $pages < 2 ) {
			return '';
		}
		$page = max( 1, min( $page, $pages ) );

		$btn = function ( $target, $label, $disabled = false, $current = false ) {
			$style = 'padding:3px 9px;border:1px solid #d5d5dd;border-radius:5px;font-size:12.5px;background:'
				. ( $current ? '#4d5fd6;color:#fff;' : '#fff;color:#2b2f38;' )
				. ( $disabled ? 'opacity:.4;pointer-events:none;' : 'cursor:pointer;' );
			return sprintf(
				'<button type="button" data-page="%1$d" style="%2$s">%3$s</button>',
				(int) $target,
				esc_attr( $style ),
				esc_html( $label )
			);
		};

		$out  = $btn( $page - 1, __( 'Prev', 'smart-login' ), $page <= 1 );
		$from = max( 1, $page - 2 );
		$to   = min( $pages, $page + 2 );

		if ( $from > 1 ) {
			$out .= $btn( 1, '1' );
			if ( $from > 2 ) {
				$out .= '<span style="color:#9a9aa2;">&hellip;</span>';
			}
		}
		for ( $i = $from; $i <= $to; $i++ ) {
			$out .= $btn( $i, (string) $i, false, $i === $page );
		}
		if ( $to < $pages ) {
			if ( $to < $pages - 1 ) {
				$out .= '<span style="color:#9a9aa2;">&hellip;</span>';
			}
			$out .= $btn( $pages, (string) $pages );
		}

		$out .= $btn( $page + 1, __( 'Next', 'smart-login' ), $page >= $pages );

		return $out;
	}

	/** WooCommerce billing address as one line, or '' when empty. */
	protected function billing_address_line( $user_id ) {
		$parts = array();
		foreach ( array( 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_country' ) as $key ) {
			$val = trim( (string) get_user_meta( $user_id, $key, true ) );
			if ( '' !== $val ) {
				$parts[] = $val;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Order count, lifetime spend (as wc_price() HTML) and last-order date
	 * for a customer.
	 *
	 * @param int $user_id
	 * @return array{orders:int,spent:string,last_order:string}
	 */
	protected function wc_customer_summary( $user_id ) {
		$orders = function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $user_id ) : 0;
		$spent  = function_exists( 'wc_get_customer_total_spent' ) ? (float) wc_get_customer_total_spent( $user_id ) : 0.0;

		$last = '';
		if ( function_exists( 'wc_get_customer_last_order' ) ) {
			$order = wc_get_customer_last_order( $user_id );
			if ( $order && is_a( $order, 'WC_Order' ) && $order->get_date_created() ) {
				$last = date_i18n( get_option( 'date_format' ), $order->get_date_created()->getTimestamp() );
			}
		}

		return array(
			'orders'     => $orders,
			'spent'      => function_exists( 'wc_price' ) ? wc_price( $spent ) : number_format_i18n( $spent, 2 ),
			'last_order' => $last,
		);
	}

	/**
	 * @return int Number of users with sml_email_verified = 1.
	 */
	protected function count_verified_users() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'sml_email_verified' AND meta_value = '1'" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		);
	}

	/**
	 * @return array<string,int> Month label (e.g. "Apr") => sign-up count, oldest first, 6 entries.
	 */
	protected function signups_last_6_months() {
		global $wpdb;

		$rows = $wpdb->get_results(
			"SELECT DATE_FORMAT(user_registered, '%Y-%m') AS ym, COUNT(*) AS c
			 FROM {$wpdb->users}
			 WHERE user_registered >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
			 GROUP BY ym", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			OBJECT_K
		);

		$data = array();
		for ( $i = 5; $i >= 0; $i-- ) {
			$ts    = strtotime( "-{$i} months" );
			$key   = gmdate( 'Y-m', $ts );
			$label = date_i18n( 'M', $ts );

			$data[ $label ] = isset( $rows[ $key ] ) ? (int) $rows[ $key ]->c : 0;
		}

		return $data;
	}

	/**
	 * @param int $limit
	 * @return array<int,array{name:string,email:string,phone:string,when:string,status:string}>
	 */
	protected function recent_logins( $limit = 8 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'sml_last_login' ORDER BY (meta_value + 0) DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$limit
			)
		);

		$ids = array_map( function ( $r ) {
			return (int) $r->user_id;
		}, (array) $rows );
		if ( $ids ) {
			cache_users( $ids );
		}

		$out = array();
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row->user_id );
			if ( ! $user ) {
				continue;
			}

			$out[] = array(
				'name'   => $user->display_name ? $user->display_name : trim( $user->first_name . ' ' . $user->last_name ),
				'email'  => $user->user_email,
				'phone'  => $this->user_phone( (int) $row->user_id ),
				/* translators: %s: human-readable time difference, e.g. "3 hours" */
				'when'   => sprintf( __( '%s ago', 'smart-login' ), human_time_diff( (int) $row->meta_value, time() ) ),
				'status' => $this->user_status( (int) $row->user_id ),
			);
		}

		return $out;
	}

	/**
	 * A dependency-free inline SVG bar chart — no charting library needed
	 * for six bars, and it keeps the plugin free of external/bundled JS
	 * assets for something this simple.
	 *
	 * @param array<string,int> $data
	 * @return string
	 */
	protected function render_signup_chart( array $data ) {
		$max     = max( 1, max( $data ) );
		$bar_w   = 46;
		$gap     = 30;
		$top_pad = 24; // headroom so the tallest bar's value label never clips
		$chart_h = 132;
		$n       = count( $data );
		$width   = max( 1, $n * ( $bar_w + $gap ) );
		$height  = $top_pad + $chart_h + 26;
		$baseline = $top_pad + $chart_h;

		$font = 'inherit';

		$svg = sprintf(
			'<svg viewBox="0 0 %1$d %2$d" preserveAspectRatio="xMinYMid meet" role="img" style="width:100%%;max-width:560px;height:auto;font-family:%3$s;">',
			$width,
			$height,
			$font
		);

		// Soft gradient fill — chic, and clearly not "solid black".
		$svg .= '<defs><linearGradient id="sml-bar" x1="0" y1="0" x2="0" y2="1">'
			. '<stop offset="0" stop-color="#7c8cf8"></stop>'
			. '<stop offset="1" stop-color="#4d5fd6"></stop>'
			. '</linearGradient></defs>';

		// Faint baseline.
		$svg .= sprintf(
			'<line x1="0" y1="%1$d" x2="%2$d" y2="%1$d" stroke="#e6e6ea" stroke-width="1"></line>',
			$baseline,
			$width
		);

		$x = 0;
		foreach ( $data as $label => $count ) {
			$bar_h = $count > 0 ? max( 6, ( $count / $max ) * $chart_h ) : 3;
			$bar_y = $baseline - $bar_h;
			$cx    = $x + ( $bar_w / 2 );

			// Ghost track behind each column so an empty month still reads as a slot.
			$svg .= sprintf(
				'<rect x="%1$.1f" y="%2$d" width="%3$d" height="%4$d" rx="7" fill="#f1f1f4"></rect>',
				$x,
				$top_pad,
				$bar_w,
				$chart_h
			);

			$svg .= sprintf(
				'<rect x="%1$.1f" y="%2$.1f" width="%3$d" height="%4$.1f" rx="7" fill="url(#sml-bar)"></rect>',
				$x,
				$bar_y,
				$bar_w,
				$bar_h
			);
			$svg .= sprintf(
				'<text x="%1$.1f" y="%2$.1f" text-anchor="middle" font-size="12" font-weight="600" fill="#4b4b55">%3$s</text>',
				$cx,
				$bar_y - 8,
				esc_html( $count )
			);
			$svg .= sprintf(
				'<text x="%1$.1f" y="%2$d" text-anchor="middle" font-size="11" fill="#9aa0a8">%3$s</text>',
				$cx,
				$baseline + 18,
				esc_html( $label )
			);

			$x += $bar_w + $gap;
		}

		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * A self-contained "does mail even work on this site" button. It calls
	 * wp_mail() the same way every other email in the plugin does (same
	 * from-address/content-type filters), independent of the
	 * registration/verification flow — so if this also fails, the cause is
	 * the site's mailer (e.g. WP Mail SMTP) or server, not this plugin.
	 */
	/**
	 * A "Preview" button for one email type. Rendered once per email
	 * section; all of them are wired by the shared script in
	 * email_preview_ui().
	 *
	 * @param string $type verify|resend|welcome|reset
	 * @return string
	 */
	protected function email_preview_button( $type ) {
		return '<div class="apx-row">'
			. '<label>' . esc_html__( 'Preview', 'smart-login' ) . '</label>'
			. '<button type="button" class="button button-secondary" data-sml-email-preview="' . esc_attr( $type ) . '">'
			. esc_html__( 'Preview email', 'smart-login' ) . '</button>'
			. '<p class="description">' . esc_html__( 'Shows this email exactly as a customer receives it — header, card, button and footer — using sample data. Unsaved edits above are included.', 'smart-login' ) . '</p>'
			. '</div>';
	}

	/**
	 * The shared modal + script that every "Preview email" button drives.
	 * Output once, in the Sender section.
	 */
	protected function email_preview_ui() {
		$nonce = wp_json_encode( wp_create_nonce( 'sml_email_preview' ) );

		return '<div id="sml-email-preview" hidden style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100050;display:flex;align-items:center;justify-content:center;padding:24px;">'
			. '<div style="background:#fff;border-radius:10px;width:min(700px,100%);max-height:90vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px -12px rgba(0,0,0,.4);">'
			. '<div style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid #ececf0;">'
			. '<strong>' . esc_html__( 'Email preview', 'smart-login' ) . '</strong>'
			. '<button type="button" data-close class="button-link" style="font-size:20px;line-height:1;color:#7a7a85;">&times;</button>'
			. '</div>'
			. '<iframe title="' . esc_attr__( 'Email preview', 'smart-login' ) . '" style="border:0;flex:1;width:100%;min-height:440px;background:#f5f5f5;"></iframe>'
			. '</div></div>'
			. '<script>( function () {'
			. 'var box = document.getElementById( "sml-email-preview" );'
			. 'if ( ! box || ! window.ajaxurl ) { return; }'
			. 'var frame = box.querySelector( "iframe" );'
			. 'var nonce = ' . $nonce . ';'
			. 'function close() { box.hidden = true; frame.srcdoc = ""; }'
			. 'box.addEventListener( "click", function ( e ) { if ( e.target === box || e.target.closest( "[data-close]" ) ) { close(); } } );'
			. 'document.addEventListener( "keydown", function ( e ) { if ( "Escape" === e.key && ! box.hidden ) { close(); } } );'
			. 'document.addEventListener( "click", function ( e ) {'
			. 'var btn = e.target.closest( "[data-sml-email-preview]" );'
			. 'if ( ! btn ) { return; }'
			. 'e.preventDefault();'
			. 'var type = btn.getAttribute( "data-sml-email-preview" );'
			. 'var subj = document.querySelector( "[name=\\"" + type + "_subject\\"]" );'
			. 'var body = document.querySelector( "[name=\\"" + type + "_body\\"]" );'
			. 'var b = new URLSearchParams();'
			. 'b.set( "action", "sml_email_preview" ); b.set( "nonce", nonce ); b.set( "type", type );'
			. 'b.set( "subject", subj ? subj.value : "" ); b.set( "body", body ? body.value : "" );'
			. 'btn.disabled = true;'
			. 'fetch( window.ajaxurl, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/x-www-form-urlencoded" }, body: b.toString() } )'
			. '.then( function ( r ) { return r.json(); } )'
			. '.then( function ( res ) { if ( res && res.success ) { frame.srcdoc = res.data.html; box.hidden = false; } } )'
			. '.catch( function () {} )'
			. '.then( function () { btn.disabled = false; } );'
			. '} );'
			. '} )();</script>';
	}

	/** admin-ajax: render one email as the customer sees it. */
	public function ajax_email_preview() {
		check_ajax_referer( 'sml_email_preview', 'nonce' );
		if ( ! current_user_can( $this->cfg['capability'] ) ) {
			wp_send_json_error();
		}

		$type    = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'verify'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$body    = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		wp_send_json_success(
			array( 'html' => SML_Email::render_preview( $type, array( 'subject' => $subject, 'body' => $body ) ) )
		);
	}

	/**
	 * A self-contained "does mail even work on this site" button. It calls
	 * wp_mail() the same way every other email in the plugin does (same
	 * from-address/content-type filters), independent of the
	 * registration/verification flow — so if this also fails, the cause is
	 * the site's mailer (e.g. WP Mail SMTP) or server, not this plugin.
	 */
	/**
	 * Live preview of the verification message with a sample code, so the
	 * wording (and where {site} lands) can be judged before saving.
	 */
	protected function sms_preview_html() {
		$default_site = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return '<div class="apx-row" data-apx-dep="smsprov" data-apx-dep-value="ippanel_ws">'
			. '<label>' . esc_html__( 'Preview', 'smart-login' ) . '</label>'
			. '<pre id="sml-sms-preview" dir="auto" style="white-space:pre-wrap;margin:6px 0;padding:10px 12px;max-width:640px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;font:inherit;"></pre>'
			. '<p class="description">' . esc_html__( 'Shown with a sample code. Real codes are random.', 'smart-login' ) . '</p>'
			. '</div>'
			. '<script>(function(){
				var out = document.getElementById("sml-sms-preview");
				if (!out) { return; }
				var fallbackSite = ' . wp_json_encode( $default_site ) . ';
				var minutes = ' . (int) SML_Settings::get( 'code_expiry_minutes', 10 ) . ';
				function field(n){ return document.querySelector("[name=\"" + n + "\"]"); }
				function render(){
					var t = field("sms_message") ? field("sms_message").value : "";
					t = t.replace(/<[^>]*>/g, "").replace(/\r\n?/g, "\n").slice(0, 280);
					if (t.indexOf("{code}") === -1 && t.indexOf("%code%") === -1) { t += "\n{code}"; }
					var site = field("sms_site") ? field("sms_site").value.trim() : "";
					site = (site || fallbackSite).replace(/^https?:\/\//i, "").replace(/\/+$/, "");
					out.textContent = t.split("{code}").join("123456").split("%code%").join("123456")
						.split("{site}").join(site).split("{site_name}").join(document.title.split(" ‹ ")[0])
						.split("{expiry_minutes}").join(String(minutes));
				}
				document.addEventListener("input", function(e){
					if (e.target && /^sms_(message|site)$/.test(e.target.name || "")) { render(); }
				});
				render();
			})();</script>';
	}

	/**
	 * Phone box + button that sends a sample code through the saved SMS
	 * settings (save first — the test reads the stored values).
	 */
	protected function test_sms_html() {
		return '<div class="apx-row" data-apx-dep="smsprov" data-apx-dep-value="' . esc_attr( implode( ',', array_diff( array_keys( SML_SMS::providers() ), array( 'none' ) ) ) ) . '">'
			. '<label>' . esc_html__( 'Test SMS', 'smart-login' ) . '</label>'
			. '<input type="text" id="sml-test-sms-number" dir="ltr" placeholder="09123456789" style="max-width:200px;"> '
			. '<button type="button" class="button button-secondary" id="sml-test-sms-btn">' . esc_html__( 'Send test SMS', 'smart-login' ) . '</button> '
			. '<span id="sml-test-sms-status" style="font-size:13px;"></span>'
			. '<p class="description">' . esc_html__( 'Sends a sample code to this number using the saved gateway settings (save your changes first). Use an Iranian number such as 09123456789, or +<country code><number>.', 'smart-login' ) . '</p>'
			. '</div>'
			. '<script>(function(){
				var btn = document.getElementById("sml-test-sms-btn");
				var input = document.getElementById("sml-test-sms-number");
				var status = document.getElementById("sml-test-sms-status");
				if (!btn) { return; }
				btn.addEventListener("click", function(){
					btn.disabled = true;
					status.textContent = "' . esc_js( __( 'Sending…', 'smart-login' ) ) . '";
					status.style.color = "";
					fetch(window.APX_UI.restUrl.replace(/\/$/, "") + "/test-sms", {
						method: "POST",
						credentials: "same-origin",
						headers: { "X-WP-Nonce": window.APX_UI.restNonce, "Content-Type": "application/json" },
						body: JSON.stringify({ phone: input.value })
					}).then(function(r){ return r.json(); }).then(function(data){
						status.textContent = data.message || "";
						status.style.color = data.sent ? "#12805c" : "#d92d20";
					}).catch(function(){
						status.textContent = "' . esc_js( __( 'Request failed.', 'smart-login' ) ) . '";
						status.style.color = "#d92d20";
					}).then(function(){ btn.disabled = false; });
				});
			})();</script>';
	}

	/**
	 * Sends a sample code through the saved gateway settings so an admin can
	 * confirm the credentials and template before turning mobile
	 * verification on.
	 *
	 * @param WP_REST_Request $req
	 * @return WP_REST_Response
	 */
	public function rest_test_sms( WP_REST_Request $req ) {
		$raw    = SML_Iran::to_latin_digits( (string) $req->get_param( 'phone' ) );
		$digits = preg_replace( '/\D/', '', $raw );
		$e164   = '';

		if ( 1 === preg_match( '/^09\d{9}$/', $digits ) ) {
			$e164 = '+98' . substr( $digits, 1 );
		} elseif ( 0 === strpos( trim( $raw ), '+' ) && strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) {
			$e164 = '+' . $digits;
		} elseif ( 0 === strpos( $digits, '00' ) && strlen( $digits ) >= 10 && strlen( $digits ) <= 17 ) {
			$e164 = '+' . substr( $digits, 2 );
		}

		if ( '' === $e164 ) {
			return rest_ensure_response(
				array(
					'sent'    => false,
					'message' => __( 'Please enter a valid mobile number.', 'smart-login' ),
				)
			);
		}

		if ( ! SML_SMS::is_configured() ) {
			return rest_ensure_response(
				array(
					'sent'    => false,
					'message' => __( 'Fill in the gateway settings and save them first.', 'smart-login' ),
				)
			);
		}

		// A fresh random code of the configured length, never a fixed one.
		$length = max( 4, min( 8, (int) SML_Settings::get( 'code_length', 6 ) ) );
		$sample = str_pad( (string) random_int( 0, (int) ( 10 ** $length ) - 1 ), $length, '0', STR_PAD_LEFT );
		$result = SML_SMS::send_code( $e164, $sample, false );

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$detail = is_array( $data ) && ! empty( $data['detail'] ) ? $data['detail'] : $result->get_error_message();

			return rest_ensure_response(
				array(
					'sent'    => false,
					/* translators: %s: error detail from the SMS gateway */
					'message' => sprintf( __( 'The gateway refused the message: %s', 'smart-login' ), $detail ),
				)
			);
		}

		return rest_ensure_response(
			array(
				'sent'    => true,
				/* translators: %s: masked phone number */
				'message' => sprintf( __( 'Sample code sent to %s.', 'smart-login' ), SML_SMS::mask( $e164 ) ),
			)
		);
	}

	protected function test_email_html() {
		return '<div class="apx-row">'
			. '<label>' . esc_html__( 'Test delivery', 'smart-login' ) . '</label>'
			. '<button type="button" class="button button-secondary" id="sml-test-email-btn">' . esc_html__( 'Send test email', 'smart-login' ) . '</button> '
			. '<span id="sml-test-email-status" style="font-size:13px;"></span>'
			. '<p class="description">' . esc_html__( 'Sends a plain test email to your account using the exact same code path as every other Smart Login email. If this fails too, the problem is your SMTP setup (e.g. WP Mail SMTP), not this plugin.', 'smart-login' ) . '</p>'
			. '</div>'
			. '<script>(function(){
				var btn = document.getElementById("sml-test-email-btn");
				var status = document.getElementById("sml-test-email-status");
				if (!btn) { return; }
				btn.addEventListener("click", function(){
					btn.disabled = true;
					status.textContent = "' . esc_js( __( 'Sending…', 'smart-login' ) ) . '";
					fetch(window.APX_UI.restUrl.replace(/\/$/, "") + "/test-email", {
						method: "POST",
						credentials: "same-origin",
						headers: { "X-WP-Nonce": window.APX_UI.restNonce }
					}).then(function(r){ return r.json(); }).then(function(data){
						status.textContent = data.message || "";
						status.style.color = data.sent ? "#12805c" : "#d92d20";
					}).catch(function(){
						status.textContent = "' . esc_js( __( 'Request failed.', 'smart-login' ) ) . '";
						status.style.color = "#d92d20";
					}).then(function(){ btn.disabled = false; });
				});
			})();</script>';
	}

	/**
	 * Sends a bare test email through the identical filters/content-type
	 * every other Smart Login email uses, to the current admin's address.
	 *
	 * @param WP_REST_Request $req
	 * @return WP_REST_Response
	 */
	public function rest_test_email( WP_REST_Request $req ) {
		$to             = wp_get_current_user()->user_email;
		$captured_error = null;

		$capture = function ( $error ) use ( &$captured_error ) {
			$captured_error = $error;
		};
		add_action( 'wp_mail_failed', $capture );

		add_filter( 'wp_mail_content_type', array( 'SML_Email', 'content_type' ) );
		add_filter( 'wp_mail_from', array( 'SML_Email', 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( 'SML_Email', 'from_name' ) );

		$sent = wp_mail(
			$to,
			__( 'Smart Login test email', 'smart-login' ),
			__( 'If you are reading this, Smart Login was able to send email through this site\'s configured mailer.', 'smart-login' )
		);

		remove_filter( 'wp_mail_content_type', array( 'SML_Email', 'content_type' ) );
		remove_filter( 'wp_mail_from', array( 'SML_Email', 'from_email' ) );
		remove_filter( 'wp_mail_from_name', array( 'SML_Email', 'from_name' ) );
		remove_action( 'wp_mail_failed', $capture );

		if ( ! $sent ) {
			return rest_ensure_response(
				array(
					'sent'    => false,
					'message' => $captured_error instanceof WP_Error
						? $captured_error->get_error_message()
						: __( 'wp_mail() returned false with no further detail from your mailer.', 'smart-login' ),
				)
			);
		}

		return rest_ensure_response(
			array(
				'sent'    => true,
				/* translators: %s: email address */
				'message' => sprintf( __( 'Sent to %s — check your inbox (and spam folder).', 'smart-login' ), $to ),
			)
		);
	}

	/**
	 * "Import / export settings" panel: download the current settings as a
	 * JSON file, or paste/upload one back. Secret-typed fields are never
	 * written into the export (they carry the same placeholder the save path
	 * treats as "unchanged"), so an export is safe to share for review.
	 */
	protected function import_export_html() {
		$rest = 'window.APX_UI.restUrl.replace(/\/$/, "")';

		return '<div class="apx-row">'
			. '<label>' . esc_html__( 'Export', 'smart-login' ) . '</label>'
			. '<button type="button" class="button button-secondary" id="sml-export-btn">' . esc_html__( 'Download settings JSON', 'smart-login' ) . '</button> '
			. '<span id="sml-export-status" style="font-size:13px;"></span>'
			. '<p class="description">' . esc_html__( 'Downloads every setting as a JSON file. Bot-protection secret keys are left out, so the file is safe to send for review.', 'smart-login' ) . '</p>'
			. '</div>'
			. '<div class="apx-field-row">'
			. '<label><strong>' . esc_html__( 'Import', 'smart-login' ) . '</strong></label>'
			. '<p class="description">' . esc_html__( 'Paste an exported JSON below (or choose a file), then Import. Unknown keys are ignored; secret keys already stored are kept.', 'smart-login' ) . '</p>'
			. '<input type="file" accept="application/json,.json" id="sml-import-file" style="margin:6px 0;">'
			. '<textarea id="sml-import-json" rows="7" spellcheck="false" style="width:100%;max-width:640px;font-family:monospace;font-size:12px;" placeholder="{ &quot;settings&quot;: { ... } }"></textarea>'
			. '<div style="margin-top:8px;"><button type="button" class="button button-primary" id="sml-import-btn">' . esc_html__( 'Import', 'smart-login' ) . '</button> '
			. '<span id="sml-import-status" style="font-size:13px;"></span></div>'
			. '</div>'
			. '<script>document.addEventListener("DOMContentLoaded", function(){
				var R = ' . $rest . ';
				var N = window.APX_UI.restNonce;
				var exBtn = document.getElementById("sml-export-btn");
				var exStatus = document.getElementById("sml-export-status");
				if (exBtn) {
					exBtn.addEventListener("click", function(){
						exBtn.disabled = true; exStatus.textContent = "";
						fetch(R + "/export", { method:"POST", credentials:"same-origin", headers:{ "X-WP-Nonce": N } })
							.then(function(r){ return r.json(); })
							.then(function(d){
								if (!d || !d.json) { throw 0; }
								var blob = new Blob([d.json], { type:"application/json" });
								var a = document.createElement("a");
								a.href = URL.createObjectURL(blob);
								a.download = d.filename || "smart-login-settings.json";
								document.body.appendChild(a); a.click(); a.remove();
								setTimeout(function(){ URL.revokeObjectURL(a.href); }, 1000);
								exStatus.style.color = "#12805c";
								exStatus.textContent = "' . esc_js( __( 'Downloaded.', 'smart-login' ) ) . '";
							})
							.catch(function(){ exStatus.style.color = "#d92d20"; exStatus.textContent = "' . esc_js( __( 'Export failed.', 'smart-login' ) ) . '"; })
							.then(function(){ exBtn.disabled = false; });
					});
				}
				var file = document.getElementById("sml-import-file");
				var ta = document.getElementById("sml-import-json");
				if (file && ta) {
					file.addEventListener("change", function(){
						var f = file.files && file.files[0];
						if (!f) { return; }
						var rd = new FileReader();
						rd.onload = function(){ ta.value = String(rd.result || ""); };
						rd.readAsText(f);
					});
				}
				var imBtn = document.getElementById("sml-import-btn");
				var imStatus = document.getElementById("sml-import-status");
				if (imBtn && ta) {
					imBtn.addEventListener("click", function(){
						imBtn.disabled = true; imStatus.style.color = ""; imStatus.textContent = "' . esc_js( __( 'Importing…', 'smart-login' ) ) . '";
						fetch(R + "/import", {
							method:"POST", credentials:"same-origin",
							headers:{ "X-WP-Nonce": N, "Content-Type":"application/json" },
							body: JSON.stringify({ json: ta.value })
						}).then(function(r){ return r.json(); }).then(function(d){
							imStatus.style.color = d && d.ok ? "#12805c" : "#d92d20";
							imStatus.textContent = (d && d.message) || "' . esc_js( __( 'Import failed.', 'smart-login' ) ) . '";
							if (d && d.ok) { setTimeout(function(){ window.location.reload(); }, 900); }
						}).catch(function(){
							imStatus.style.color = "#d92d20";
							imStatus.textContent = "' . esc_js( __( 'Request failed.', 'smart-login' ) ) . '";
						}).then(function(){ imBtn.disabled = false; });
					});
				}
			});</script>';
	}

	/**
	 * Builds the shareable export payload: metadata + every setting except
	 * secret-typed fields (those become the "unchanged" placeholder).
	 *
	 * @param WP_REST_Request $req
	 * @return WP_REST_Response
	 */
	public function rest_export_settings( WP_REST_Request $req ) {
		$all    = $this->get_all();
		$schema = $this->field_index();

		foreach ( $schema as $name => $field ) {
			if ( 'password' === $field['type'] && ! empty( $field['secret'] ) && isset( $all[ $name ] ) && '' !== (string) $all[ $name ] ) {
				$all[ $name ] = self::SECRET_PLACEHOLDER;
			}
		}

		$payload = array(
			'_plugin'      => 'smart-login',
			'_version'     => defined( 'SML_VERSION' ) ? SML_VERSION : '',
			'_exported_at' => gmdate( 'c' ),
			'_site'        => home_url( '/' ),
			'settings'     => $all,
		);

		$slug = sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) );

		return rest_ensure_response(
			array(
				'filename' => 'smart-login-settings-' . ( $slug ? $slug . '-' : '' ) . gmdate( 'Ymd-His' ) . '.json',
				'json'     => wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			)
		);
	}

	/**
	 * Applies a pasted/uploaded export. Only keys present in the field
	 * schema are accepted; each is sanitised exactly as a normal save; a
	 * secret field left as the placeholder keeps its stored value.
	 *
	 * @param WP_REST_Request $req
	 * @return WP_REST_Response
	 */
	public function rest_import_settings( WP_REST_Request $req ) {
		$body = (array) $req->get_json_params();
		$raw  = isset( $body['json'] ) ? (string) $body['json'] : '';

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return rest_ensure_response( array( 'ok' => false, 'message' => __( 'That is not valid JSON.', 'smart-login' ) ) );
		}

		// Accept both the wrapped export ({ "_plugin": …, "settings": {…} })
		// and a bare settings object.
		$incoming = ( isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ) ? $decoded['settings'] : $decoded;

		if ( isset( $decoded['_plugin'] ) && 'smart-login' !== $decoded['_plugin'] ) {
			return rest_ensure_response( array( 'ok' => false, 'message' => __( 'This file is an export from a different plugin.', 'smart-login' ) ) );
		}

		$schema  = $this->field_index();
		$all     = $this->get_all();
		$applied = 0;

		foreach ( $incoming as $name => $value ) {
			if ( ! isset( $schema[ $name ] ) ) {
				continue;
			}
			$field = $schema[ $name ];

			if ( 'password' === $field['type'] && ! empty( $field['secret'] ) && (string) $value === self::SECRET_PLACEHOLDER ) {
				continue;
			}

			// A media library ID means a different picture on another site.
			if ( 'image' === $field['type'] && ( ! isset( $decoded['_site'] ) || home_url( '/' ) !== $decoded['_site'] ) ) {
				continue;
			}

			$all[ $name ] = $this->sanitize( $value, $field );
			$applied++;
		}

		if ( 0 === $applied ) {
			return rest_ensure_response( array( 'ok' => false, 'message' => __( 'No recognised settings found in that file.', 'smart-login' ) ) );
		}

		update_option( $this->cfg['option_name'], $all );
		do_action( 'apx_settings_saved', $all, array_keys( $incoming ), $this->cfg['slug'] );

		return rest_ensure_response(
			array(
				'ok'      => true,
				/* translators: %d: number of settings applied */
				'message' => sprintf( __( 'Imported %d settings. Reloading…', 'smart-login' ), $applied ),
			)
		);
	}

	public function register_rest() {
		parent::register_rest();

		register_rest_route(
			$this->cfg['rest_ns'],
			'/logs',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_logs' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);

		register_rest_route(
			$this->cfg['rest_ns'],
			'/logs/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_logs_clear' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);

		register_rest_route(
			$this->cfg['rest_ns'],
			'/test-sms',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_test_sms' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);

		register_rest_route(
			$this->cfg['rest_ns'],
			'/test-email',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_test_email' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);

		register_rest_route(
			$this->cfg['rest_ns'],
			'/export',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_export_settings' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);

		register_rest_route(
			$this->cfg['rest_ns'],
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_import_settings' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
	}

	/* ── field-type extensions the base kit doesn't ship ────────────── */

	protected function render_field( array $f, array $s ) {
		$f = wp_parse_args( $f, array( 'type' => 'text', 'name' => '', 'label' => '', 'desc' => '' ) );

		if ( 'html' === $f['type'] ) {
			// Developer-authored markup (never user input) — printed as-is so
			// the inline copy-to-clipboard handler below isn't stripped by
			// wp_kses_post(), which removes onclick attributes.
			echo $f['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'textarea' === $f['type'] ) {
			$name = $f['name'];
			$val  = isset( $s[ $name ] ) ? $s[ $name ] : '';
			echo '<div class="apx-field-row"' . self::dep_attrs( $f ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			printf( '<label for="%1$s"><strong>%2$s</strong></label>', esc_attr( $name ), esc_html( $f['label'] ) );
			if ( $f['desc'] ) {
				echo '<p class="description">' . wp_kses_post( $f['desc'] ) . '</p>'; // phpcs:ignore
			}
			printf(
				'<textarea id="%1$s" name="%1$s" rows="5" style="width:100%%;max-width:640px" data-apx-field>%2$s</textarea>',
				esc_attr( $name ),
				esc_textarea( $val )
			);
			echo '</div>';
			return;
		}

		if ( 'page_select' === $f['type'] ) {
			$name  = $f['name'];
			$val   = isset( $s[ $name ] ) ? (int) $s[ $name ] : 0;
			$pages = get_pages( array( 'sort_column' => 'post_title' ) );
			echo '<div class="apx-row">';
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $name ), esc_html( $f['label'] ) );
			printf( '<select id="%1$s" name="%1$s" data-apx-field>', esc_attr( $name ) );
			printf( '<option value="0">%s</option>', esc_html__( '— Select a page —', 'smart-login' ) );
			foreach ( (array) $pages as $page ) {
				printf(
					'<option value="%1$d"%2$s>%3$s</option>',
					(int) $page->ID,
					selected( $val, $page->ID, false ),
					esc_html( $page->post_title )
				);
			}
			echo '</select>';
			if ( $f['desc'] ) {
				echo '<p class="description">' . wp_kses_post( $f['desc'] ) . '</p>'; // phpcs:ignore
			}
			echo '</div>';
			return;
		}

		if ( 'decimal' === $f['type'] ) {
			$name = $f['name'];
			$val  = isset( $s[ $name ] ) ? $s[ $name ] : '';
			echo '<div class="apx-row">';
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $name ), esc_html( $f['label'] ) );
			printf(
				'<input type="number" id="%1$s" name="%1$s" value="%2$s" step="0.1" min="%3$s" max="%4$s" style="width:100px" data-apx-field>',
				esc_attr( $name ),
				esc_attr( $val ),
				esc_attr( isset( $f['min'] ) ? $f['min'] : 0 ),
				esc_attr( isset( $f['max'] ) ? $f['max'] : 1 )
			);
			if ( $f['desc'] ) {
				echo '<p class="description">' . wp_kses_post( $f['desc'] ) . '</p>'; // phpcs:ignore
			}
			echo '</div>';
			return;
		}

		if ( 'color' === $f['type'] ) {
			$this->render_color( $f, $s );
			return;
		}

		if ( 'image' === $f['type'] ) {
			$this->render_image( $f, $s );
			return;
		}

		if ( 'design' === $f['type'] ) {
			$this->render_design_picker( $f, $s );
			return;
		}

		if ( 'countries' === $f['type'] ) {
			$all = SML_Countries::all();

			// Alphabetical by name so a ~195-country list is actually
			// scannable — the underlying array is grouped default-first for
			// readability of the source, not for display order here.
			$names = array();
			foreach ( $all as $id => $country ) {
				$names[ $id ] = SML_Countries::name( $id );
			}
			asort( $names, SORT_LOCALE_STRING );

			$options = array();
			foreach ( $names as $id => $label ) {
				$options[ $id ] = $label . ' (' . $all[ $id ]['dial'] . ')';
			}

			$this->render_searchable_multiselect(
				$f,
				$s,
				$options,
				__( 'Search countries…', 'smart-login' ),
				__( 'Only checked countries appear in the mobile-number country selector.', 'smart-login' )
			);
			return;
		}

		if ( 'roles' === $f['type'] ) {
			$options = array();
			foreach ( wp_roles()->roles as $role_key => $role ) {
				$options[ $role_key ] = translate_user_role( $role['name'] );
			}

			$this->render_searchable_multiselect(
				$f,
				$s,
				$options,
				__( 'Search roles…', 'smart-login' ),
				__( 'None selected = every role allowed.', 'smart-login' )
			);
			return;
		}

		if ( 'password' === $f['type'] && ! empty( $f['secret'] ) ) {
			$name    = $f['name'];
			$hasval  = '' !== (string) ( isset( $s[ $name ] ) ? $s[ $name ] : '' );
			$display = $hasval ? self::SECRET_PLACEHOLDER : '';
			echo '<div class="apx-row"' . self::dep_attrs( $f ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $name ), esc_html( $f['label'] ) );
			printf(
				'<input type="password" id="%1$s" name="%1$s" value="%2$s" autocomplete="new-password" placeholder="%3$s" style="min-width:340px" data-apx-field data-apx-secret="1">',
				esc_attr( $name ),
				esc_attr( $display ),
				$hasval ? esc_attr__( 'Saved — leave unchanged, or type a new value to replace it', 'smart-login' ) : ''
			);
			if ( $f['desc'] ) {
				echo '<p class="description">' . wp_kses_post( $f['desc'] ) . '</p>'; // phpcs:ignore
			}
			echo '</div>';
			return;
		}

		parent::render_field( $f, $s );
	}

	/**
	 * A colour picker with its hex code. With 'auto' => 'other_field' the value
	 * may also be empty ("Automatic"); the swatch then shows that other colour.
	 */
	protected function render_color( array $f, array $s ) {
		$name = $f['name'];
		$auto = ! empty( $f['auto'] ) ? $f['auto'] : '';
		$val  = isset( $s[ $name ] ) ? (string) sanitize_hex_color( $s[ $name ] ) : '';
		if ( '' === $val && ! $auto ) {
			$val = '#000000';
		}

		echo '<div class="apx-row" data-sml-color' . ( $auto ? ' data-auto="' . esc_attr( $auto ) . '"' : '' ) . '>';
		printf( '<label for="%1$s-pick">%2$s</label>', esc_attr( $name ), esc_html( $f['label'] ) );
		echo '<span style="display:flex;align-items:center;gap:10px">';
		printf( '<input type="hidden" id="%1$s" name="%1$s" value="%2$s" data-apx-field>', esc_attr( $name ), esc_attr( $val ) );
		printf( '<input type="color" id="%1$s-pick" value="%2$s" style="width:60px;height:36px;padding:2px;cursor:pointer">', esc_attr( $name ), esc_attr( $val ? $val : '#000000' ) );
		echo ' <code data-hex></code>';
		if ( $auto ) {
			echo ' <button type="button" class="button button-secondary" data-reset>' . esc_html__( 'Automatic', 'smart-login' ) . '</button>';
		}
		echo '</span>';
		if ( $f['desc'] ) {
			echo '<p class="description">' . wp_kses_post( $f['desc'] ) . '</p>';
		}
		echo '</div>';
	}

	/** The settings page plus the media library, for the logo picker. */
	public function enqueue() {
		parent::enqueue();
		wp_enqueue_media();
	}

	/**
	 * An image from the media library, stored as its attachment ID.
	 */
	protected function render_image( array $f, array $s ) {
		$name = $f['name'];
		$id   = isset( $s[ $name ] ) ? absint( $s[ $name ] ) : 0;
		$url  = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
		?>
		<div class="apx-row"<?php echo self::dep_attrs( $f ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<label for="<?php echo esc_attr( $name ); ?>-pick"><?php echo esc_html( $f['label'] ); ?></label>
			<span data-sml-image style="display:flex;flex-wrap:wrap;align-items:center;gap:10px">
				<input type="hidden" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo (int) $id; ?>" data-apx-field>
				<img src="<?php echo esc_url( $url ); ?>" alt="" style="max-width:180px;max-height:72px;padding:6px;border:1px solid #d5d8df;border-radius:6px;box-sizing:border-box"<?php echo $url ? '' : ' hidden'; ?>>
				<button type="button" class="button button-secondary" id="<?php echo esc_attr( $name ); ?>-pick" data-pick><?php esc_html_e( 'Choose image', 'smart-login' ); ?></button>
				<button type="button" class="button button-secondary" data-remove<?php echo $url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'smart-login' ); ?></button>
			</span>
		</div>
		<script>
		document.addEventListener( 'DOMContentLoaded', function () {
			var box = document.getElementById( <?php echo wp_json_encode( $name ); ?> ).parentNode;
			var input = box.querySelector( 'input' ), img = box.querySelector( 'img' ), remove = box.querySelector( '[data-remove]' );
			var saved = { id: input.value, url: img.getAttribute( 'src' ) };
			var frame;
			function show( url ) { if ( url ) { img.src = url; } img.hidden = ! url; remove.hidden = ! url; }
			function set( id, url ) { input.value = id; show( url ); input.dispatchEvent( new Event( 'change', { bubbles: true } ) ); saved[ 'url' + id ] = url; }
			box.querySelector( '[data-pick]' ).addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = wp.media( { title: <?php echo wp_json_encode( $f['label'] ); ?>, library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON();
						set( a.id, a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
					} );
				}
				frame.open();
			} );
			remove.addEventListener( 'click', function () { set( 0, '' ); } );
			var discard = document.querySelector( '.apx-savebar__discard' );
			if ( discard ) {
				discard.addEventListener( 'click', function () {
					// The kit has put the last saved ID back; show its picture again.
					setTimeout( function () { show( input.value === saved.id ? saved.url : saved[ 'url' + input.value ] ); }, 0 );
				} );
			}
		} );
		</script>
		<?php
	}

	/**
	 * The form designs as small drawings, tinted with the chosen button colours.
	 */
	protected function render_design_picker( array $f, array $s ) {
		$name = $f['name'];
		$val  = SML_Settings::form_design();
		?>
		<style>
		.sml-designs { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; max-width: 860px; margin: 8px 0 18px; }
		.sml-designs button { display: flex; flex-direction: column; gap: 3px; padding: 10px 10px 12px; text-align: start; font: inherit; color: inherit; background: #fff; border: 1px solid #d5d8df; border-radius: 8px; cursor: pointer; }
		.sml-designs button:hover { border-color: #8c93a5; }
		.sml-designs button[aria-checked="true"] { border-color: #4d5fd6; box-shadow: 0 0 0 1px #4d5fd6; }
		.sml-designs button:focus-visible { outline: 2px solid #4d5fd6; outline-offset: 2px; }
		.sml-designs small { font-size: 12px; line-height: 1.6; color: #6b7080; }
		.sml-dz { display: flex; height: 118px; margin-bottom: 7px; background: #f4f5f7; border-radius: 5px; align-items: center; justify-content: center; overflow: hidden; }
		.sml-dz-card { display: flex; flex-direction: column; justify-content: center; gap: 7px; width: 100px; padding: 10px; box-sizing: border-box; background: #fff; }
		.sml-dz i { display: block; box-sizing: border-box; }
		.sml-dz .h { width: 44%; height: 5px; margin: 0 auto; background: #3a3f4b; border-radius: 2px; }
		.sml-dz .l { width: 34%; height: 3px; margin-bottom: -4px; background: #9aa0ad; }
		.sml-dz .f { position: relative; height: 15px; border: 1px solid #c3c7d0; }
		.sml-dz .b { height: 15px; background: var(--dz-bg); }
		.sml-dz .b::after { content: ""; display: block; width: 30%; height: 3px; margin: 6px auto; background: var(--dz-fg); }
		.sml-dz--google .f, .sml-dz--google .b { border-radius: 3px; }
		.sml-dz--google .f::before { content: ""; position: absolute; top: -3px; inset-inline-start: 6px; width: 30%; height: 4px; background: #9aa0ad; box-shadow: 0 0 0 2px #fff; }
		.sml-dz--soft .sml-dz-card { border-radius: 10px; box-shadow: 0 5px 14px rgba(20, 24, 40, .16); }
		.sml-dz--soft .f { background: #eceef3; border: 0; border-radius: 5px; }
		.sml-dz--soft .b { border-radius: 5px; }
		.sml-dz--split .sml-dz-card { width: 88px; height: 90px; }
		.sml-dz--split .sml-dz-side { width: 58px; height: 90px; background: var(--dz-bg); border-start-start-radius: 6px; border-end-start-radius: 6px; }
		.sml-dz--split .sml-dz-side::before { content: ""; display: block; width: 28px; height: 5px; margin: 62px 9px 0; background: var(--dz-fg); }
		.sml-dz--split .h { margin: 0; }
		.sml-dz--split .f { border-width: 0 0 1px; }
		.sml-dz--split .b { border-radius: 3px; }
		</style>
		<div class="sml-designs-wrap">
			<input type="hidden" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $val ); ?>" data-apx-field data-apx-dep-master="formdesign">
			<div class="sml-designs" role="radiogroup" aria-label="<?php echo esc_attr( $f['label'] ); ?>" data-sml-designs="<?php echo esc_attr( $name ); ?>">
				<?php foreach ( $f['options'] as $key => $text ) : ?>
					<button type="button" role="radio" data-value="<?php echo esc_attr( $key ); ?>" aria-checked="<?php echo $key === $val ? 'true' : 'false'; ?>">
						<span class="sml-dz sml-dz--<?php echo esc_attr( $key ); ?>" aria-hidden="true">
							<?php if ( 'split' === $key ) : ?><i class="sml-dz-side"></i><?php endif; ?>
							<span class="sml-dz-card"><i class="h"></i><?php echo 'minimal' === $key ? '<i class="l"></i>' : ''; ?><i class="f"></i><?php echo 'minimal' === $key ? '<i class="l"></i>' : ''; ?><i class="f"></i><i class="b"></i></span>
						</span>
						<strong><?php echo esc_html( $text[0] ); ?></strong>
						<small><?php echo esc_html( $text[1] ); ?></small>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<script>
		document.addEventListener( 'DOMContentLoaded', function () {
			var auto = <?php echo wp_json_encode( __( 'Automatic', 'smart-login' ) ); ?>;
			var picker = document.querySelector( '[data-sml-designs]' );
			var field = document.getElementById( picker.getAttribute( 'data-sml-designs' ) );
			var colors = [].slice.call( document.querySelectorAll( '[data-sml-color]' ) );
			function store( row ) { return row.querySelector( '[data-apx-field]' ); }
			function set( el, value ) { el.value = value; el.dispatchEvent( new Event( 'change', { bubbles: true } ) ); draw(); }
			function draw() {
				[].forEach.call( picker.children, function ( b ) { b.setAttribute( 'aria-checked', b.getAttribute( 'data-value' ) === field.value ? 'true' : 'false' ); } );
				colors.forEach( function ( row ) {
					var v = store( row ).value;
					var from = row.getAttribute( 'data-auto' );
					row.querySelector( '[type="color"]' ).value = v || document.getElementById( from ).value;
					row.querySelector( '[data-hex]' ).textContent = v || auto;
				} );
				picker.style.setProperty( '--dz-bg', document.getElementById( 'button_bg_color' ).value );
				picker.style.setProperty( '--dz-fg', document.getElementById( 'button_text_color' ).value );
			}
			picker.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button' );
				if ( b ) { set( field, b.getAttribute( 'data-value' ) ); }
			} );
			colors.forEach( function ( row ) {
				row.querySelector( '[type="color"]' ).addEventListener( 'input', function () { set( store( row ), this.value ); } );
				var reset = row.querySelector( '[data-reset]' );
				if ( reset ) { reset.addEventListener( 'click', function () { set( store( row ), '' ); } ); }
			} );
			var discard = document.querySelector( '.apx-savebar__discard' );
			if ( discard ) { discard.addEventListener( 'click', function () { setTimeout( draw, 0 ); } ); }
			draw();
		} );
		</script>
		<?php
	}

	/**
	 * A searchable, checkbox-driven multi-select dropdown (search box + a
	 * filterable list of checkboxes + removable chips for what's already
	 * selected), backed by the same hidden CSV input the plain multi-select
	 * used — so save/sanitize logic for 'countries'/'roles' fields is
	 * unchanged. Built from scratch rather than a native <select multiple>
	 * because a ctrl/cmd-click listbox doesn't scale to ~195 countries.
	 *
	 * The CSS/JS for it is only printed once per page load (guarded, since
	 * this page can render this widget more than once) and only reaches the
	 * browser on this admin settings screen — never site-wide.
	 *
	 * @param array<string,mixed>  $f       Field config (name, label, desc).
	 * @param array<string,mixed>  $s       Current saved settings.
	 * @param array<string,string> $options id => display label.
	 * @param string               $search_placeholder
	 * @param string               $extra_desc Appended after $f['desc'], if any.
	 */
	protected function render_searchable_multiselect( array $f, array $s, array $options, $search_placeholder, $extra_desc = '' ) {
		$name    = $f['name'];
		$current = isset( $s[ $name ] ) ? (string) $s[ $name ] : '';
		$allowed = array_filter( array_map( 'trim', explode( ',', $current ) ) );

		if ( ! self::$ms_assets_printed ) {
			self::$ms_assets_printed = true;
			echo self::multiselect_assets(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '<div class="apx-field-row">';
		printf( '<label for="%1$s-search"><strong>%2$s</strong></label>', esc_attr( $name ), esc_html( $f['label'] ) );
		printf( '<input type="hidden" id="%1$s" name="%1$s" value="%2$s" data-apx-field>', esc_attr( $name ), esc_attr( $current ) );

		echo '<div class="sml-ms" data-sml-ms="' . esc_attr( $name ) . '">';
		echo '<div class="sml-ms-control" data-sml-ms-control tabindex="-1">';
		echo '<div class="sml-ms-chips" data-sml-ms-chips></div>';
		printf(
			'<input type="text" class="sml-ms-search" id="%1$s-search" placeholder="%2$s" autocomplete="off" data-sml-ms-search>',
			esc_attr( $name ),
			esc_attr( $search_placeholder )
		);
		echo '</div>';
		echo '<div class="sml-ms-dropdown" data-sml-ms-dropdown hidden>';
		foreach ( $options as $id => $label ) {
			printf(
				'<label class="sml-ms-option" data-sml-ms-label="%1$s"><input type="checkbox" value="%1$s"%2$s>%3$s</label>',
				esc_attr( $id ),
				checked( in_array( $id, $allowed, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '<div class="sml-ms-empty" data-sml-ms-empty hidden>' . esc_html__( 'No matches.', 'smart-login' ) . '</div>';
		echo '</div>';
		echo '</div>';

		$desc = trim( ( $f['desc'] ? $f['desc'] . ' ' : '' ) . $extra_desc );
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>'; // phpcs:ignore
		}

		echo '<script>window.smlInitMultiselect && window.smlInitMultiselect(' . wp_json_encode( $name ) . ', ' . wp_json_encode( $options ) . ');</script>';
		echo '</div>';
	}

	/** @var bool Printed once per page load regardless of how many multiselect fields render. */
	protected static $ms_assets_printed = false;

	/**
	 * @return string <style> + <script> for the searchable multi-select, and
	 *                the smlInitMultiselect() factory it calls per field.
	 */
	protected static function multiselect_assets() {
		ob_start();
		?>
		<style>
		.sml-ms { position: relative; max-width: 420px; }
		.sml-ms-control { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; border: 1px solid #8c8f94; border-radius: 4px; padding: 4px 6px; background: #fff; min-height: 32px; }
		.sml-ms-control:focus-within { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
		.sml-ms-chips { display: flex; flex-wrap: wrap; gap: 4px; }
		.sml-ms-chip { display: inline-flex; align-items: center; gap: 4px; background: #f0f0f1; border-radius: 3px; padding: 2px 4px 2px 8px; font-size: 12px; line-height: 1.6; }
		.sml-ms-chip button { border: 0; background: none; cursor: pointer; padding: 0 4px; font-size: 13px; line-height: 1; color: #646970; }
		.sml-ms-chip button:hover { color: #d63638; }
		.sml-ms-search { flex: 1 1 80px; min-width: 80px; border: 0 !important; box-shadow: none !important; padding: 2px 4px !important; margin: 0 !important; }
		.sml-ms-dropdown { position: absolute; z-index: 20; top: 100%; left: 0; right: 0; margin-top: 2px; max-height: 260px; overflow-y: auto; background: #fff; border: 1px solid #8c8f94; border-radius: 4px; box-shadow: 0 2px 8px rgba(0,0,0,.1); }
		.sml-ms-option { display: flex; align-items: center; gap: 8px; padding: 6px 10px; font-weight: 400; cursor: pointer; }
		.sml-ms-option:hover { background: #f0f6fc; }
		.sml-ms-empty { padding: 8px 10px; color: #646970; font-size: 12.5px; }
		</style>
		<script>
		(function () {
			if ( window.smlInitMultiselect ) { return; }

			window.smlInitMultiselect = function ( name, labels ) {
				var root = document.querySelector( '[data-sml-ms="' + name + '"]' );
				var hidden = document.getElementById( name );
				if ( ! root || ! hidden ) { return; }

				var control  = root.querySelector( '[data-sml-ms-control]' );
				var chips    = root.querySelector( '[data-sml-ms-chips]' );
				var search   = root.querySelector( '[data-sml-ms-search]' );
				var dropdown = root.querySelector( '[data-sml-ms-dropdown]' );
				var empty    = root.querySelector( '[data-sml-ms-empty]' );
				var options  = Array.prototype.slice.call( root.querySelectorAll( '.sml-ms-option' ) );

				function selectedIds() {
					return options.filter( function ( o ) { return o.querySelector( 'input' ).checked; } )
						.map( function ( o ) { return o.getAttribute( 'data-sml-ms-label' ); } );
				}

				function renderChips() {
					var ids = selectedIds();
					chips.innerHTML = '';
					ids.forEach( function ( id ) {
						var chip = document.createElement( 'span' );
						chip.className = 'sml-ms-chip';
						var text = document.createElement( 'span' );
						text.textContent = labels[ id ] || id;
						chip.appendChild( text );
						var remove = document.createElement( 'button' );
						remove.type = 'button';
						remove.setAttribute( 'aria-label', 'Remove' );
						remove.textContent = '×';
						remove.addEventListener( 'click', function ( e ) {
							e.stopPropagation();
							var opt = options.filter( function ( o ) { return o.getAttribute( 'data-sml-ms-label' ) === id; } )[0];
							if ( opt ) { opt.querySelector( 'input' ).checked = false; }
							sync();
						} );
						chip.appendChild( remove );
						chips.appendChild( chip );
					} );
				}

				function sync() {
					hidden.value = selectedIds().join( ',' );
					hidden.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					renderChips();
				}

				function filter() {
					var q = search.value.trim().toLowerCase();
					var visible = 0;
					options.forEach( function ( o ) {
						var match = ! q || o.textContent.toLowerCase().indexOf( q ) !== -1;
						o.hidden = ! match;
						if ( match ) { visible++; }
					} );
					empty.hidden = visible !== 0;
				}

				function open() {
					dropdown.hidden = false;
					filter();
				}
				function close() {
					dropdown.hidden = true;
				}

				control.addEventListener( 'click', function () { open(); search.focus(); } );
				search.addEventListener( 'focus', open );
				search.addEventListener( 'input', filter );
				search.addEventListener( 'keydown', function ( e ) {
					if ( 'Escape' === e.key ) { close(); search.blur(); }
				} );

				options.forEach( function ( o ) {
					o.querySelector( 'input' ).addEventListener( 'change', sync );
				} );

				document.addEventListener( 'click', function ( e ) {
					if ( ! root.contains( e.target ) ) { close(); }
				} );

				renderChips();
			};
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	protected function sanitize( $value, array $field ) {
		if ( 'page_select' === $field['type'] ) {
			$page_id = absint( $value );
			return ( $page_id && 'page' === get_post_type( $page_id ) ) ? $page_id : 0;
		}

		if ( 'color' === $field['type'] ) {
			$hex = sanitize_hex_color( (string) $value );
			if ( '' === (string) $value && ! empty( $field['auto'] ) ) {
				return '';
			}
			return $hex ? $hex : SML_Settings::defaults()[ $field['name'] ];
		}

		if ( 'image' === $field['type'] ) {
			$id = absint( $value );
			return $id && 'attachment' === get_post_type( $id ) && wp_attachment_is( 'image', $id ) ? $id : 0;
		}

		if ( 'design' === $field['type'] ) {
			return isset( $field['options'][ (string) $value ] ) ? (string) $value : SML_Settings::defaults()[ $field['name'] ];
		}

		if ( 'countries' === $field['type'] ) {
			$ids   = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
			$known = array_keys( SML_Countries::all() );
			$valid = array_values( array_intersect( $ids, $known ) );

			return $valid ? implode( ',', $valid ) : SML_Countries::default_allowed_csv();
		}

		if ( 'roles' === $field['type'] ) {
			$ids   = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
			$known = array_keys( wp_roles()->roles );
			return implode( ',', array_values( array_intersect( $ids, $known ) ) );
		}

		if ( 'textarea' === $field['type'] ) {
			// Email bodies may contain admin-authored basic HTML (see
			// SML_Email::send()), so this allows the wp_kses_post() tag set
			// rather than stripping tags outright.
			return wp_kses_post( (string) $value );
		}

		if ( 'decimal' === $field['type'] ) {
			$n = (float) $value;
			if ( isset( $field['min'] ) ) {
				$n = max( (float) $field['min'], $n );
			}
			if ( isset( $field['max'] ) ) {
				$n = min( (float) $field['max'], $n );
			}
			return $n;
		}

		if ( 'password' === $field['type'] && ! empty( $field['secret'] ) ) {
			return sanitize_text_field( (string) $value );
		}

		if ( 'text' === $field['type'] && 'from_email' === $field['name'] ) {
			return sanitize_email( (string) $value );
		}

		return parent::sanitize( $value, $field );
	}

	/**
	 * Overridden so a secret-typed field is never sent back to the browser
	 * in plaintext. The settings screen only needs to know whether a secret
	 * is set, not its value; any saved secret is replaced with the same
	 * placeholder the save path already recognises as "unchanged", so an
	 * untouched round-trip leaves the stored value alone.
	 */
	public function rest_get() {
		$all    = $this->get_all();
		$schema = $this->field_index();

		foreach ( $schema as $name => $field ) {
			if ( 'password' === $field['type'] && ! empty( $field['secret'] )
				&& isset( $all[ $name ] ) && '' !== (string) $all[ $name ] ) {
				$all[ $name ] = self::SECRET_PLACEHOLDER;
			}
		}

		return rest_ensure_response( $all );
	}

	/**
	 * Overridden (rather than calling parent::rest_save()) because a secret
	 * field left unchanged arrives as the literal placeholder string and
	 * must be dropped from the patch, not written to the stored option.
	 */
	public function rest_save( WP_REST_Request $req ) {
		$patch  = (array) $req->get_json_params();
		$schema = $this->field_index();
		$all    = $this->get_all();

		foreach ( $patch as $name => $value ) {
			if ( ! isset( $schema[ $name ] ) ) {
				continue;
			}

			$field = $schema[ $name ];

			if ( 'password' === $field['type'] && ! empty( $field['secret'] ) && (string) $value === self::SECRET_PLACEHOLDER ) {
				continue;
			}

			$all[ $name ] = $this->sanitize( $value, $field );
		}

		update_option( $this->cfg['option_name'], $all );

		do_action( 'apx_settings_saved', $all, array_keys( $patch ), $this->cfg['slug'] );

		return rest_ensure_response( array( 'saved' => true, 'settings' => $all ) );
	}
}
