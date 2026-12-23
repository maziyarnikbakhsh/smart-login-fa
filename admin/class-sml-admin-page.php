<?php
/**
 * Smart Login settings page: its sections and fields, the dashboard, users
 * and logs, and the REST / AJAX handlers behind them.
 *
 * SML_Admin_UI prints the page frame and the basic field types; this class adds
 * the plugin's own field types and never sends a saved secret to the browser.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SML_PLUGIN_DIR . 'admin/class-sml-admin-ui.php';

class SML_Admin_Page extends SML_Admin_UI {

	/** Placeholder written into the DOM in place of a saved secret. */
	const SECRET_PLACEHOLDER = '__sml_secret_unchanged__';

	public function __construct() {
		$form_tabs = array(
			'general' => $this->panel_general(),
			'social'  => $this->panel_social(),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$form_tabs['woocommerce'] = $this->panel_woocommerce();
		}

		parent::__construct(
			array(
				'slug'        => 'smart-login',
				'menu_title'  => __( 'Smart Login', 'smart-login' ),
				'page_title'  => __( 'Smart Login Settings', 'smart-login' ),
				'brand'       => 'Smart Login',
				'version'     => SML_VERSION,
				'menu_icon'   => 'dashicons-lock',
				'position'    => 81,
				'assets_url'  => SML_PLUGIN_URL . 'admin/assets/',
				'option_name' => SML_Settings::OPTION_NAME,
				'defaults'    => SML_Settings::defaults(),
				'rest_ns'     => 'smart-login/v1',
				'nav'         => array(
					array( 'key' => 'dashboard', 'label' => __( 'Dashboard', 'smart-login' ), 'icon' => 'dashboard', 'hint' => __( 'Statistics and status', 'smart-login' ) ),
					array( 'key' => 'users', 'label' => __( 'Users', 'smart-login' ), 'icon' => 'users', 'hint' => __( 'Accounts and their activity', 'smart-login' ) ),
					array( 'key' => 'form', 'label' => __( 'Login form', 'smart-login' ), 'icon' => 'form', 'group' => __( 'Settings', 'smart-login' ), 'hint' => __( 'Sign-in, registration, Google', 'smart-login' ), 'words' => implode( ' ', wp_list_pluck( $form_tabs, 'title' ) ) . ' OTP Google WooCommerce ' . __( 'Shortcode', 'smart-login' ) ),
					array( 'key' => 'appearance', 'label' => __( 'Appearance', 'smart-login' ), 'icon' => 'brush', 'hint' => __( 'Design, logo and colors', 'smart-login' ), 'words' => __( 'Terms and conditions', 'smart-login' ) ),
					array( 'key' => 'codes', 'label' => __( 'Codes and SMS', 'smart-login' ), 'icon' => 'code', 'hint' => __( 'Verification and SMS gateway', 'smart-login' ), 'words' => 'OTP SMS IPPanel Smart Nik SMS ' . __( 'Verification', 'smart-login' ) ),
					array( 'key' => 'emails', 'label' => __( 'Emails', 'smart-login' ), 'icon' => 'mail', 'hint' => __( 'Sender and email texts', 'smart-login' ) ),
					array( 'key' => 'security', 'label' => __( 'Security', 'smart-login' ), 'icon' => 'shield', 'hint' => __( 'Lockouts and bot protection', 'smart-login' ), 'words' => 'reCAPTCHA Turnstile' ),
					array( 'key' => 'logs', 'label' => __( 'Logs', 'smart-login' ), 'icon' => 'list', 'hint' => __( 'SMS, email and problems', 'smart-login' ) ),
					array( 'key' => 'advanced', 'label' => __( 'Advanced settings', 'smart-login' ), 'icon' => 'sliders', 'hint' => __( 'Import, export and uninstall', 'smart-login' ), 'words' => 'JSON', 'end' => true ),
				),
				// Section and tab ids are the address hashes. The tab ids are the
				// section ids of the older menu, so links to them keep working.
				'sections'    => array(
					'dashboard'  => array(
						'title' => __( 'Dashboard', 'smart-login' ),
						'desc'  => __( 'Sign-ups, verification, and recent activity at a glance.', 'smart-login' ),
						'cards' => array( array( 'bare' => true, 'fields' => array( array( 'type' => 'html', 'cb' => 'dashboard_html' ) ) ) ),
					),
					'users'      => $this->panel_users(),
					'form'       => array(
						'title' => __( 'Login form', 'smart-login' ),
						'desc'  => __( 'How visitors sign in and create an account.', 'smart-login' ),
						'tabs'  => $form_tabs,
					),
					'appearance' => $this->panel_appearance(),
					'codes'      => array(
						'title' => __( 'Codes and SMS', 'smart-login' ),
						'desc'  => __( 'How accounts are confirmed and how codes reach a mobile number.', 'smart-login' ),
						'tabs'  => array(
							'verification' => $this->panel_verification(),
							'sms'          => $this->panel_sms(),
						),
					),
					'emails'     => $this->panel_emails(),
					'security'   => $this->panel_security(),
					'logs'       => $this->panel_logs(),
					'advanced'   => $this->panel_advanced(),
				),
			)
		);

		add_action( 'wp_ajax_sml_users_table', array( $this, 'ajax_users_table' ) );
		add_action( 'wp_ajax_sml_email_preview', array( $this, 'ajax_email_preview' ) );
	}

	/* ── panel definitions ───────────────────────────────────────────── */

	// This class is built on every request (its REST routes must always exist),
	// so the arrays below run no queries. Anything that does is named in 'cb'
	// and called only while the page is printed.

	protected function panel_general() {
		return array(
			'title' => __( 'General', 'smart-login' ),
			'desc'  => __( 'Core behaviour of the login and registration form.', 'smart-login' ),
			'cards' => array(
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
					'desc'    => __( 'Let visitors sign in with a code sent to their mobile (SMS) or email instead of — or on top of — a password. The code goes by SMS when the account has an Iranian mobile number and an SMS gateway is set up (Codes and SMS → SMS gateway), otherwise by email. Nothing tells a visitor whether an account exists. Administrators can always use wp-login.php.', 'smart-login' ),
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
							'cb'   => 'shortcode_html',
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
							'desc'        => __( 'One domain per line, e.g. mailinator.com — no @ sign.', 'smart-login' ),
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
			'title' => __( 'Appearance', 'smart-login' ),
			'desc'  => __( 'The look of the login and registration form. Fonts always come from your theme.', 'smart-login' ),
			'cards' => array(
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
			'title' => __( 'Social Login', 'smart-login' ),
			'desc'  => __( 'Let visitors sign in or register with their Google account. Independent of the email/password flow — off by default.', 'smart-login' ),
			'cards' => array(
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
						array( 'type' => 'html', 'cb' => 'google_redirect_uri_html' ),
					),
				),
				array(
					'heading' => __( 'Credentials', 'smart-login' ),
					'desc'    => __( 'From an OAuth 2.0 "Web application" client in Google Cloud Console → APIs & Services → Credentials. Upload the downloaded client JSON to fill both fields, or paste them in by hand.', 'smart-login' ),
					'fields'  => array(
						array( 'type' => 'html', 'cb' => 'google_json_upload_html' ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'google_client_id', 'label' => __( 'Client ID', 'smart-login' ) ),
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
		return self::copy_row( __( 'Redirect URI', 'smart-login' ), SML_Google_Auth::callback_url() );
	}

	protected function shortcode_html() {
		return self::copy_row( __( 'Shortcode', 'smart-login' ), '[smart_login_form]' );
	}

	/** A fixed value with a copy button. */
	protected static function copy_row( $label, $value ) {
		return '<div class="slui-field slui-field--row"><span class="slui-label">' . esc_html( $label ) . '</span><div class="slui-control"><div class="slui-row">'
			. '<code class="sml-code" dir="ltr">' . esc_html( $value ) . '</code>'
			. '<button type="button" class="slui-btn slui-btn--sm" data-sml-copy="' . esc_attr( $value ) . '">' . self::icon( 'copy' ) . esc_html__( 'Copy', 'smart-login' ) . '</button>'
			. '</div></div></div>';
	}

	/**
	 * A file input that reads a Google OAuth client JSON on the client side
	 * (FileReader, never uploaded anywhere) and fills the Client ID / Secret
	 * fields below; see sml-admin.js.
	 */
	protected function google_json_upload_html() {
		return '<div class="slui-field slui-field--row"><label class="slui-label" for="sml-google-json">' . esc_html__( 'Upload client JSON', 'smart-login' ) . '</label><div class="slui-control">'
			. '<input type="file" id="sml-google-json" accept="application/json,.json">'
			. '<p class="sml-status" id="sml-google-json-status" role="status"></p>'
			. '<p class="slui-help">' . esc_html__( 'The file Google Cloud Console offers to download for this OAuth client. Read locally in your browser — it is never uploaded to this server as a file.', 'smart-login' ) . '</p>'
			. '</div></div>';
	}

	/**
	 * SMS gateway settings. Three cards can take the place of each other, decided
	 * while the page is printed: a note (Iran is not an allowed country), the
	 * status of the Smart Nik SMS plugin (it delivers the codes), and this
	 * plugin's own gateway. The fields of a card that is not shown keep their
	 * saved values.
	 */
	protected function panel_sms() {
		$all      = implode( ',', array_diff( array_keys( SML_SMS::providers() ), array( 'none' ) ) );
		$patterns = 'kavenegar,ippanel_ws,farazsms,ippanel,melipayamak';

		return array(
			'title' => __( 'SMS gateway', 'smart-login' ),
			'desc'  => __( 'Sends verification and password-reset codes by SMS to Iranian mobile numbers.', 'smart-login' ),
			'cards' => array(
				array(
					'bare'   => true,
					'show'   => 'sms_needs_iran',
					'fields' => array( array( 'type' => 'html', 'cb' => 'sms_iran_note_html' ) ),
				),
				array(
					'bare'   => true,
					'show'   => 'sms_hub_shown',
					'fields' => array( array( 'type' => 'html', 'cb' => 'sms_hub_html' ) ),
				),
				array(
					'heading' => __( 'Gateway', 'smart-login' ),
					'desc'    => __( 'Choose your SMS provider and enter its credentials, then use the test box to check them. Codes only go to numbers the gateway can reach: Iranian (+98) ones.', 'smart-login' ),
					'show'    => 'sms_own_gateway_shown',
					'fields'  => array(
						array(
							'type'       => 'select',
							'name'       => 'sms_provider',
							'label'      => __( 'SMS gateway', 'smart-login' ),
							'options'    => SML_SMS::providers(),
							'dep_master' => 'smsprov',
						),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_username', 'label' => __( 'Username', 'smart-login' ), 'desc' => __( 'Melipayamak only.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'melipayamak' ),
						array( 'type' => 'password', 'name' => 'sms_api_key', 'label' => __( 'API key', 'smart-login' ), 'secret' => true, 'desc' => __( 'IPPanel: the API token (sent as the Authorization header). For Melipayamak this is the account password or API key. Stored with autoload disabled and never rendered back in plaintext. Leave blank to keep the current value.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $all ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_sender', 'label' => __( 'Sender line number', 'smart-login' ), 'desc' => __( 'The line your messages are sent from. For the IPPanel web service use the international form, for example +983000505.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws,farazsms,ippanel' ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_template', 'label' => __( 'Template / pattern code', 'smart-login' ), 'desc' => __( 'Kavenegar: the verification template name. IPPanel (web service), FarazSMS and IPPanel (legacy): the pattern code. Melipayamak: the bodyId of the approved template. With the IPPanel web service, a pattern code makes the code go out as a pattern message, which is delivered right away without review; leave it empty to send the message text below instead.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $patterns ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_reset_template', 'label' => __( 'Password-reset template / pattern code', 'smart-login' ), 'desc' => __( 'Optional. A separate approved template for password-reset codes; leave empty to reuse the verification template above.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => $patterns ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_code_variable', 'label' => __( 'Code variable name', 'smart-login' ), 'desc' => __( 'IPPanel (web service), FarazSMS and IPPanel (legacy): the variable in your pattern that receives the code, for example code.', 'smart-login' ), 'dep' => 'smsprov', 'dep_value' => 'ippanel_ws,farazsms,ippanel' ),
					),
				),
				array(
					'heading' => __( 'Message text', 'smart-login' ),
					'show'    => 'sms_own_gateway_shown',
					'dep'     => 'smsprov',
					'dep_value' => 'ippanel_ws',
					'fields'  => array(
						array( 'type' => 'textarea', 'name' => 'sms_message', 'label' => __( 'Verification message text', 'smart-login' ), 'desc' => __( 'The text of the sign-up and login code message. Placeholders: {code} (or %code%), {site}, {site_name}, {expiry_minutes}. Plain text only; keep it short and leave out links. The code is a random number of the length set under Verification → Code length (6 by default). If the placeholder is missing the code is added at the end. Not used when a pattern code is set.', 'smart-login' ) ),
						array( 'type' => 'textarea', 'name' => 'sms_reset_message', 'label' => __( 'Password-reset message text', 'smart-login' ), 'desc' => __( 'Optional. The text of the password-reset code message; leave empty to use the verification message above.', 'smart-login' ) ),
						array( 'type' => 'text', 'ltr' => true, 'name' => 'sms_site', 'label' => __( 'Site address for messages', 'smart-login' ), 'desc' => __( 'Printed wherever a message uses {site}, for example example.com. Leave empty to use this site\'s own address.', 'smart-login' ) ),
						array( 'type' => 'html', 'cb' => 'sms_preview_html' ),
					),
				),
				array(
					'heading' => __( 'Limit and test', 'smart-login' ),
					'show'    => 'sms_available',
					'fields'  => array(
						array( 'type' => 'number', 'name' => 'sms_hourly_limit', 'label' => __( 'SMS codes per number per hour', 'smart-login' ), 'min' => 1, 'max' => 100, 'desc' => __( 'The most codes (sign-up, sign-in and password reset together) one phone number can be sent per hour, whichever account or IP asks. Protects you from SMS abuse and cost.', 'smart-login' ) ),
						array( 'type' => 'html', 'cb' => 'test_sms_html' ),
					),
				),
			),
		);
	}

	/** Whether the Iranian gateways are of no use yet. */
	protected function sms_needs_iran() {
		return ! SML_SMS::iran_allowed();
	}

	protected function sms_available() {
		return SML_SMS::iran_allowed();
	}

	protected function sms_hub_shown() {
		return SML_SMS::iran_allowed() && SML_SMS_Hub::active();
	}

	/** The plugin's own gateway is in use unless Smart Nik SMS delivers the codes. */
	protected function sms_own_gateway_shown() {
		return SML_SMS::iran_allowed() && ! SML_SMS_Hub::ready();
	}

	protected function sms_iran_note_html() {
		return '<div class="slui-source is-warn">' . self::icon( 'warn' )
			. '<p>' . esc_html__( 'SMS gateways are used for Iranian mobile numbers. Allow Iran under General → "Allowed countries for registration" (or switch on "Iranian registration") and this section opens up.', 'smart-login' ) . '</p>'
			. '<button type="button" class="slui-btn slui-btn--sm" data-slui-goto="form:general">' . esc_html__( 'Open General', 'smart-login' ) . '</button></div>';
	}

	/**
	 * What Smart Nik SMS does for this plugin: the panel and pattern the codes go
	 * out with, or what is still missing before it can take over.
	 */
	protected function sms_hub_html() {
		$hub  = SML_SMS_Hub::status();
		$link = '<a class="slui-btn' . ( $hub['ready'] ? '' : ' slui-btn--primary' ) . '" href="' . esc_url( $hub['url'] ) . '">' . esc_html__( 'Open Smart Nik SMS settings', 'smart-login' ) . '</a>';

		if ( ! $hub['ready'] ) {
			return '<div class="slui-source is-warn">' . self::icon( 'warn' ) . '<p><strong>'
				. ( $hub['on']
					? esc_html__( 'Smart Nik SMS is active but not ready yet', 'smart-login' )
					: esc_html__( 'Smart Login is switched off in Smart Nik SMS', 'smart-login' ) )
				. '</strong><br>'
				. ( $hub['on']
					? esc_html__( 'Connect an SMS panel there and choose an approved pattern with exactly one variable for verification codes. Until then the gateway below is used.', 'smart-login' )
					: esc_html__( 'Switch it on there to send codes through its panel. Until then the gateway below is used.', 'smart-login' ) )
				. '</p>' . $link . '</div>';
		}

		return '<section class="slui-card"><div class="slui-card__head"><div><h3>' . esc_html__( 'Smart Nik SMS', 'smart-login' ) . '</h3>'
			. '<p>' . esc_html__( 'Codes are sent with the panel and pattern set in Smart Nik SMS. Nothing has to be entered here.', 'smart-login' ) . '</p></div>'
			. '<span class="slui-badge slui-badge--success">' . esc_html__( 'Connected', 'smart-login' ) . '</span></div>'
			. '<div class="slui-card__body"><dl class="slui-dl">'
			. '<dt>' . esc_html__( 'SMS panel', 'smart-login' ) . '</dt><dd><bdi>' . esc_html( $hub['panel'] ? $hub['panel'] : '—' ) . '</bdi></dd>'
			. '<dt>' . esc_html__( 'Code pattern', 'smart-login' ) . '</dt><dd><bdi>' . esc_html( $hub['pattern'] ) . '</bdi></dd>'
			. '<dt>' . esc_html__( 'Used for', 'smart-login' ) . '</dt><dd>' . esc_html__( 'Sign-up, sign-in and password-reset codes', 'smart-login' ) . '</dd>'
			. '</dl><p class="slui-help sml-gap">' . esc_html__( 'To use a gateway of Smart Login itself, switch Smart Login off in Smart Nik SMS. Gateway settings saved earlier are kept.', 'smart-login' ) . '</p></div>'
			. '<div class="slui-card__foot">' . $link . '</div></section>';
	}

	/**
	 * Live preview of the verification message with a sample code, so the
	 * wording (and where {site} lands) can be judged before saving.
	 */
	protected function sms_preview_html() {
		return '<div class="slui-field slui-field--row"><span class="slui-label">' . esc_html__( 'Preview', 'smart-login' ) . '</span><div class="slui-control">'
			. '<div class="sml-sms" id="sml-sms-preview" dir="auto" data-site="' . esc_attr( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '" data-name="' . esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '" data-minutes="' . (int) SML_Settings::get( 'code_expiry_minutes', 10 ) . '"></div>'
			. '<p class="slui-help">' . esc_html__( 'Shown with a sample code. Real codes are random.', 'smart-login' ) . '</p></div></div>';
	}

	/**
	 * Logs screen: what to log, and the recent entries.
	 */
	protected function panel_logs() {
		return array(
			'title' => __( 'Logs', 'smart-login' ),
			'desc'  => __( 'What happened when Smart Login sent an SMS or an email, and other problems.', 'smart-login' ),
			'cards' => array(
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
					'bare'   => true,
					'fields' => array(
						array( 'type' => 'html', 'cb' => 'logs_viewer_html' ),
					),
				),
			),
		);
	}

	/**
	 * Table of recent log entries with a filter, refresh, download and clear.
	 * The rows are loaded over REST when the section is opened.
	 */
	protected function logs_viewer_html() {
		ob_start();
		?>
		<section class="slui-card" id="sml-logs">
			<div class="slui-card__head"><div><h3><?php esc_html_e( 'Recent entries', 'smart-login' ); ?></h3><p id="sml-logs-meta" role="status"></p></div></div>
			<div class="slui-card__body">
				<div class="slui-toolbar">
					<select class="slui-select" id="sml-logs-filter" aria-label="<?php esc_attr_e( 'Entries to show', 'smart-login' ); ?>">
						<option value=""><?php esc_html_e( 'All entries', 'smart-login' ); ?></option>
						<option value="SMS"><?php esc_html_e( 'SMS', 'smart-login' ); ?></option>
						<option value="Email"><?php esc_html_e( 'Email', 'smart-login' ); ?></option>
						<option value="Other"><?php esc_html_e( 'Other', 'smart-login' ); ?></option>
						<option value="errors"><?php esc_html_e( 'Problems only', 'smart-login' ); ?></option>
					</select>
					<button type="button" class="slui-btn" id="sml-logs-refresh"><?php esc_html_e( 'Refresh', 'smart-login' ); ?></button>
					<div class="slui-toolbar__end">
						<button type="button" class="slui-btn" id="sml-logs-download"><?php esc_html_e( 'Download', 'smart-login' ); ?></button>
						<button type="button" class="slui-btn slui-btn--danger" id="sml-logs-clear"><?php esc_html_e( 'Clear log', 'smart-login' ); ?></button>
					</div>
				</div>
				<div class="slui-table-wrap slui-table-wrap--scroll">
					<table class="slui-table slui-table--stack">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Time (UTC)', 'smart-login' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Level', 'smart-login' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Channel', 'smart-login' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'smart-login' ); ?></th>
						</tr></thead>
						<tbody id="sml-logs-body"></tbody>
					</table>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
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
			'title' => __( 'Verification', 'smart-login' ),
			'desc'  => __( 'Controls how new accounts confirm their email address or mobile number.', 'smart-login' ),
			'cards' => array(
				array(
					'heading' => __( 'Verification method', 'smart-login' ),
					'desc'    => __( 'Choose what new accounts must prove they own — or nothing at all. Mobile verification needs an SMS gateway (Codes and SMS → SMS gateway); until it is fully set up the site keeps verifying by email, so nobody is locked out of registering. Accounts created with Google sign-in are verified by Google and are never sent an SMS.', 'smart-login' ),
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
			'title' => __( 'Security', 'smart-login' ),
			'desc'  => __( 'Lockouts, bot protection, and rate limiting.', 'smart-login' ),
			'cards' => array(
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
						array( 'type' => 'text', 'ltr' => true, 'name' => 'bot_site_key', 'label' => __( 'Site key', 'smart-login' ), 'desc' => __( 'Used by whichever provider is selected above.', 'smart-login' ) ),
						array( 'type' => 'password', 'name' => 'bot_secret_key', 'label' => __( 'Secret key', 'smart-login' ), 'secret' => true, 'desc' => __( 'Stored with autoload disabled and never rendered back in plaintext. Leave blank to keep the current value.', 'smart-login' ) ),
						array( 'type' => 'decimal', 'name' => 'recaptcha_threshold', 'label' => __( 'reCAPTCHA v3 score threshold', 'smart-login' ), 'min' => 0, 'max' => 1, 'desc' => __( 'Only used when the provider is reCAPTCHA v3 (Turnstile is pass/fail).', 'smart-login' ) ),
					),
				),
			),
		);
	}

	protected function panel_emails() {
		return array(
			'title' => __( 'Emails', 'smart-login' ),
			'desc'  => __( 'Sender identity and message templates. Available placeholders: {code}, {link}, {user}, {site_name}, {expiry_minutes}', 'smart-login' ),
			'tabs'  => array(
				'emails-sender' => array(
					'title' => __( 'Sender and footer', 'smart-login' ),
					'cards' => array(
						array(
							'heading' => __( 'Sender', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'from_name', 'label' => __( 'From name', 'smart-login' ) ),
								array( 'type' => 'text', 'ltr' => true, 'name' => 'from_email', 'label' => __( 'From email', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'test_email_html' ),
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
					),
				),
				'emails-texts'  => array(
					'title' => __( 'Email texts', 'smart-login' ),
					'cards' => array(
						array(
							'heading' => __( 'Verification email', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'verify_subject', 'label' => __( 'Subject', 'smart-login' ) ),
								array( 'type' => 'textarea', 'name' => 'verify_body', 'label' => __( 'Body', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'email_preview_button', 'args' => array( 'verify' ) ),
							),
						),
						array(
							'heading' => __( 'Resend email', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'resend_subject', 'label' => __( 'Subject', 'smart-login' ) ),
								array( 'type' => 'textarea', 'name' => 'resend_body', 'label' => __( 'Body', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'email_preview_button', 'args' => array( 'resend' ) ),
							),
						),
						array(
							'heading' => __( 'Welcome email', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'welcome_subject', 'label' => __( 'Subject', 'smart-login' ) ),
								array( 'type' => 'textarea', 'name' => 'welcome_body', 'label' => __( 'Body', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'email_preview_button', 'args' => array( 'welcome' ) ),
							),
						),
						array(
							'heading' => __( 'Password reset email', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'reset_subject', 'label' => __( 'Subject', 'smart-login' ) ),
								array( 'type' => 'textarea', 'name' => 'reset_body', 'label' => __( 'Body', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'email_preview_button', 'args' => array( 'reset' ) ),
							),
						),
						array(
							'heading' => __( 'Google linked email', 'smart-login' ),
							'desc'    => __( 'Sent once, the first time a Google account is linked to an existing account — that account can be signed into without its password from then on, so its owner is told.', 'smart-login' ),
							'fields'  => array(
								array( 'type' => 'text', 'name' => 'google_linked_subject', 'label' => __( 'Subject', 'smart-login' ) ),
								array( 'type' => 'textarea', 'name' => 'google_linked_body', 'label' => __( 'Body', 'smart-login' ) ),
								array( 'type' => 'html', 'cb' => 'email_preview_button', 'args' => array( 'google_linked' ) ),
							),
						),
					),
				),
			),
		);
	}

	protected function panel_woocommerce() {
		return array(
			'title' => __( 'WooCommerce', 'smart-login' ),
			'desc'  => __( 'Optional integration with the WooCommerce My Account page.', 'smart-login' ),
			'cards' => array(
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
			'title' => __( 'Advanced', 'smart-login' ),
			'desc'  => __( 'Uninstall behaviour and settings import / export.', 'smart-login' ),
			'cards' => array(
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
						array( 'type' => 'html', 'cb' => 'import_export_html' ),
					),
				),
			),
		);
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
	 * The dashboard: setup steps while something is missing, shortcuts, numbers,
	 * the sign-up chart and the latest activity.
	 *
	 * @return string
	 */
	protected function dashboard_html() {
		$s      = $this->dash_stats();
		$checks = $this->setup_checks();
		$missing = array_filter(
			$checks,
			function ( $check ) {
				return ! $check['done'];
			}
		);
		$design = $this->field_index()['form_design']['options'];
		$roles  = array(
			array( __( 'Verified', 'smart-login' ), $s['verified'] ),
			array( __( 'Pending verification', 'smart-login' ), $s['pending'] ),
			array( __( 'Legacy accounts', 'smart-login' ), $s['legacy'] ),
		);

		ob_start();
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() and activity_table() return escaped markup.
		if ( $missing ) :
			$next = reset( $missing );
			?>
			<section class="slui-launch"><div>
				<h3><?php esc_html_e( 'Finish the setup', 'smart-login' ); ?></h3>
				<p><?php echo esc_html( $next['help'] ); ?></p>
				<ol>
					<?php foreach ( $checks as $check ) : ?>
						<li<?php echo $check['done'] ? ' class="is-done"' : ''; ?>><?php echo self::icon( $check['done'] ? 'ok' : $check['icon'] ); ?><span><?php echo esc_html( $check['label'] ); ?></span><span class="slui-sr-only"><?php $check['done'] ? esc_html_e( 'done', 'smart-login' ) : esc_html_e( 'not done', 'smart-login' ); ?></span></li>
					<?php endforeach; ?>
				</ol></div>
				<button type="button" class="slui-btn slui-launch__btn" data-slui-goto="<?php echo esc_attr( $next['goto'] ); ?>"><?php echo esc_html( $next['button'] ); ?></button>
			</section>
		<?php endif; ?>

		<nav class="slui-shortcuts" aria-label="<?php esc_attr_e( 'Shortcuts', 'smart-login' ); ?>">
			<button type="button" data-slui-goto="form:general"><?php echo self::icon( 'form' ); ?><span><strong><?php esc_html_e( 'Login form', 'smart-login' ); ?></strong><small><?php echo esc_html( $this->login_summary() ); ?></small></span></button>
			<button type="button" data-slui-goto="codes:sms"><?php echo self::icon( 'code' ); ?><span><strong><?php esc_html_e( 'SMS gateway', 'smart-login' ); ?></strong><small><?php echo esc_html( $this->sms_summary() ); ?></small></span></button>
			<button type="button" data-slui-goto="appearance"><?php echo self::icon( 'brush' ); ?><span><strong><?php esc_html_e( 'Form design', 'smart-login' ); ?></strong><small><?php echo esc_html( $design[ SML_Settings::form_design() ][0] ); ?></small></span></button>
		</nav>

		<div class="slui-cols">
			<section class="slui-card"><div class="slui-card__head"><div><h3><?php esc_html_e( 'New sign-ups and logins', 'smart-login' ); ?></h3></div></div><div class="slui-card__body"><ol class="slui-route">
				<li><span><?php esc_html_e( 'Sign-ups', 'smart-login' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['new_24h'] ) ); ?></strong><small><?php esc_html_e( 'last 24h', 'smart-login' ); ?></small></li>
				<li><span><?php esc_html_e( 'Sign-ups', 'smart-login' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['new_7d'] ) ); ?></strong><small><?php esc_html_e( 'last 7 days', 'smart-login' ); ?></small></li>
				<li><span><?php esc_html_e( 'Sign-ups', 'smart-login' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['new_30d'] ) ); ?></strong><small><?php esc_html_e( 'last 30 days', 'smart-login' ); ?></small></li>
				<li><span><?php esc_html_e( 'Logins', 'smart-login' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['logins_24h'] ) ); ?></strong><small><?php esc_html_e( 'last 24h', 'smart-login' ); ?></small></li>
			</ol></div></section>
			<section class="slui-card slui-figure"><div class="slui-card__head"><div><h3><?php esc_html_e( 'All users', 'smart-login' ); ?></h3></div></div><div class="slui-card__body"><div class="slui-figure__value"><?php echo esc_html( number_format_i18n( $s['total'] ) ); ?></div>
				<p>
				<?php
				if ( $s['total'] > 0 ) {
					/* translators: %s: percentage of accounts, e.g. 75 */
					echo esc_html( sprintf( __( '%s%% verified', 'smart-login' ), number_format_i18n( round( $s['verified'] / $s['total'] * 100 ) ) ) );
				}
				?>
				</p></div></section>
		</div>

		<div class="slui-cols">
			<section class="slui-card"><div class="slui-card__head"><div><h3><?php esc_html_e( 'Sign-ups — last 6 months', 'smart-login' ); ?></h3>
				<p>
				<?php
				$chart_total = array_sum( wp_list_pluck( $s['chart'], 'ok' ) );
				/* translators: %s: number of sign-ups */
				echo esc_html( sprintf( _n( '%s total', '%s total', $chart_total, 'smart-login' ), number_format_i18n( $chart_total ) ) );
				?>
				</p></div></div><div class="slui-card__body"><div class="slui-chart" id="sml-chart"
					data-rows="<?php echo esc_attr( wp_json_encode( $s['chart'] ) ); ?>"
					data-name="<?php esc_attr_e( 'Sign-ups — last 6 months', 'smart-login' ); ?>"
					data-value="<?php esc_attr_e( 'Sign-ups', 'smart-login' ); ?>"
					data-table="<?php esc_attr_e( 'Show as a table', 'smart-login' ); ?>"
					data-head="<?php esc_attr_e( 'Month', 'smart-login' ); ?>"></div></div></section>
			<section class="slui-card"><div class="slui-card__head"><div><h3><?php esc_html_e( 'Status', 'smart-login' ); ?></h3></div></div><div class="slui-card__body"><ul class="slui-rows">
				<?php foreach ( $this->status_rows() as $row ) : ?>
					<li><?php echo self::icon( $row['ok'] ? 'ok' : 'warn', 'slui-state' . ( $row['ok'] ? '' : ' is-warn' ) ); ?><div class="slui-grow"><span><?php echo esc_html( $row['text'] ); ?></span><small><?php echo esc_html( $row['hint'] ); ?></small></div></li>
				<?php endforeach; ?>
				<?php foreach ( $roles as $role ) : ?>
					<li><div class="slui-grow slui-meter"><span><?php echo esc_html( $role[0] ); ?></span><span><i style="width:<?php echo (int) round( $role[1] / max( 1, $s['total'] ) * 100 ); ?>%"></i></span><b><?php echo esc_html( number_format_i18n( $role[1] ) ); ?></b></div></li>
				<?php endforeach; ?>
			</ul></div></section>
		</div>

		<section class="slui-card">
			<div class="slui-card__head"><div><h3><?php esc_html_e( 'Recent activity', 'smart-login' ); ?></h3></div>
				<button type="button" class="slui-btn slui-btn--sm" data-slui-goto="users"><?php esc_html_e( 'All users', 'smart-login' ); ?></button></div>
			<div class="slui-card__body">
				<div class="slui-tabs slui-tabs--pills" data-slui-tabs aria-label="<?php esc_attr_e( 'Recent activity', 'smart-login' ); ?>">
					<button type="button" class="slui-tab" aria-controls="recent-signups"><?php esc_html_e( 'Recent sign-ups', 'smart-login' ); ?></button>
					<button type="button" class="slui-tab" aria-controls="recent-logins"><?php esc_html_e( 'Recent logins', 'smart-login' ); ?></button>
					<button type="button" class="slui-tab" aria-controls="recent-resets"><?php esc_html_e( 'Password resets', 'smart-login' ); ?></button>
				</div>
				<div class="slui-tabpanel" id="recent-signups"><?php echo $this->activity_table( $s['recent_signups'], __( 'Registered', 'smart-login' ), 'registered' ); ?></div>
				<div class="slui-tabpanel" id="recent-logins" hidden><?php echo $this->activity_table( $s['recent_logins'], __( 'Last login', 'smart-login' ), 'when' ); ?></div>
				<div class="slui-tabpanel" id="recent-resets" hidden>
					<p class="sml-lead"><?php esc_html_e( 'Accounts with the most password-reset requests.', 'smart-login' ); ?></p>
					<?php
					$rows = array();
					foreach ( $s['top_reset'] as $row ) {
						$rows[] = array( esc_html( $row['name'] ), self::ltr( $row['email'] ), esc_html( number_format_i18n( $row['count'] ) ), esc_html( $row['when'] ) );
					}
					echo self::table( array( __( 'User', 'smart-login' ), __( 'Email', 'smart-login' ), __( 'Requests', 'smart-login' ), __( 'Last request', 'smart-login' ) ), $rows, __( 'No password-reset requests yet.', 'smart-login' ) );
					?>
				</div>
			</div>
		</section>
		<?php
		// phpcs:enable
		return ob_get_clean();
	}

	/**
	 * What has to be in place before visitors can sign in.
	 *
	 * @return array<int,array{done:bool,label:string,help:string,goto:string,button:string,icon:string}>
	 */
	protected function setup_checks() {
		$checks = array(
			array(
				'done'   => $this->has_form_page(),
				'icon'   => 'form',
				'label'  => __( 'Login page', 'smart-login' ),
				'help'   => __( 'Put [smart_login_form] on a page and choose it as the Login page, so links in emails open the form.', 'smart-login' ),
				'goto'   => 'form:general',
				'button' => __( 'Choose the login page', 'smart-login' ),
			),
		);

		if ( $this->sms_wanted() ) {
			$checks[] = array(
				'done'   => SML_SMS::is_configured(),
				'icon'   => 'code',
				'label'  => __( 'SMS gateway', 'smart-login' ),
				'help'   => __( 'Your settings send codes to mobile numbers, but no SMS gateway is ready yet.', 'smart-login' ),
				'goto'   => 'codes:sms',
				'button' => __( 'Set up SMS', 'smart-login' ),
			);
		}

		return $checks;
	}

	/** Whether the login form can be found on a page of the site. */
	protected function has_form_page() {
		return 'page' === get_post_type( (int) SML_Settings::get( 'login_page_id' ) )
			|| untrailingslashit( SML_Settings::form_page_url() ) !== untrailingslashit( home_url( '/' ) );
	}

	/** Whether the saved settings rely on SMS. */
	protected function sms_wanted() {
		return 'mobile' === SML_Settings::get( 'verification_method' )
			|| ( 'off' !== SML_Settings::get( 'login_otp', 'off' ) && 'mobile' === SML_Settings::login_identifier() );
	}

	/** One line on how visitors sign in. */
	protected function login_summary() {
		$index = $this->field_index();

		return $index['login_identifier']['options'][ SML_Settings::login_identifier() ];
	}

	/** One line on who delivers SMS codes. */
	protected function sms_summary() {
		if ( SML_SMS_Hub::ready() ) {
			return __( 'Connected to Smart Nik SMS', 'smart-login' );
		}
		if ( ! SML_SMS::is_configured() ) {
			return __( 'Not set up', 'smart-login' );
		}
		$own = SML_SMS::provider();

		return $own ? SML_SMS::providers()[ $own ] : __( 'Another plugin', 'smart-login' );
	}

	/** @return array<int,array{ok:bool,text:string,hint:string}> */
	protected function status_rows() {
		$sms  = SML_SMS::is_configured();
		$page = $this->has_form_page();
		$bad  = 0;
		foreach ( SML_Log::read( 100, '', true ) as $entry ) {
			$bad += strtotime( $entry['time'] . ' UTC' ) > time() - DAY_IN_SECONDS ? 1 : 0;
		}

		return array(
			array(
				'ok'   => $page,
				'text' => $page ? __( 'The login page is found', 'smart-login' ) : __( 'No login page yet', 'smart-login' ),
				'hint' => $page ? (string) wp_parse_url( SML_Settings::form_page_url(), PHP_URL_PATH ) : __( 'Login form → General', 'smart-login' ),
			),
			array(
				'ok'   => $sms || ! $this->sms_wanted(),
				'text' => $sms ? __( 'SMS codes can be sent', 'smart-login' ) : __( 'Codes go by email only', 'smart-login' ),
				'hint' => $this->sms_summary(),
			),
			array(
				'ok'   => 0 === $bad,
				'text' => $bad ? __( 'Problems in the log', 'smart-login' ) : __( 'No problems in the last 24 hours', 'smart-login' ),
				'hint' => $bad
					/* translators: %s: number of log entries */
					? sprintf( _n( '%s entry in the last 24 hours', '%s entries in the last 24 hours', $bad, 'smart-login' ), number_format_i18n( $bad ) )
					: __( 'SMS and email delivery', 'smart-login' ),
			),
		);
	}

	/** Shortcode to copy and a link to the live form, in the top bar. */
	protected function render_appbar() {
		echo '<button type="button" class="slui-infochip" data-sml-copy="[smart_login_form]" title="' . esc_attr__( 'Copy the shortcode', 'smart-login' ) . '"><b dir="ltr">[smart_login_form]</b></button>';
		if ( $this->has_form_page() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed icon markup.
			echo '<a class="slui-btn sml-view" href="' . esc_url( SML_Settings::form_page_url() ) . '" target="_blank" rel="noopener">' . self::icon( 'eye' ) . '<span>' . esc_html__( 'View form', 'smart-login' ) . '</span></a>';
		}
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
		$cells = array();
		foreach ( $rows as $row ) {
			$cells[] = array(
				esc_html( $row['name'] ),
				self::ltr( $row['email'] ),
				self::ltr( $row['phone'] ),
				esc_html( isset( $row[ $time_key ] ) ? $row[ $time_key ] : '' ),
				self::status_badge( $row['status'] ),
			);
		}

		return self::table(
			array( __( 'User', 'smart-login' ), __( 'Email', 'smart-login' ), __( 'Phone', 'smart-login' ), $time_label, __( 'Status', 'smart-login' ) ),
			$cells,
			__( 'Nothing recorded yet.', 'smart-login' )
		);
	}

	/**
	 * @param string[]   $heads Column names.
	 * @param string[][] $rows  Cells as escaped HTML.
	 * @param string     $empty Message when there are no rows.
	 * @return string
	 */
	protected static function table( array $heads, array $rows, $empty ) {
		$out = '<div class="slui-table-wrap"><table class="slui-table slui-table--stack"><thead><tr>';
		foreach ( $heads as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$out .= '<tr>' . self::cells( $heads, $row ) . '</tr>';
		}
		if ( ! $rows ) {
			$out .= '<tr class="slui-table__empty"><td colspan="' . count( $heads ) . '">' . esc_html( $empty ) . '</td></tr>';
		}

		return $out . '</tbody></table></div>';
	}

	/** Table cells that carry their column name for the stacked mobile view. */
	protected static function cells( array $heads, array $row ) {
		$out = '';
		foreach ( $row as $i => $cell ) {
			$out .= '<td data-label="' . esc_attr( $heads[ $i ] ) . '">' . ( '' !== $cell ? $cell : '&mdash;' ) . '</td>';
		}
		return $out;
	}

	/** An email address or phone number, kept left to right in RTL pages. */
	protected static function ltr( $text ) {
		return '' === (string) $text ? '' : '<bdi dir="ltr">' . esc_html( $text ) . '</bdi>';
	}

	/** @param string $status verified|pending|legacy */
	protected static function status_badge( $status ) {
		if ( 'verified' === $status ) {
			return '<span class="slui-badge slui-badge--success">' . esc_html__( 'Verified', 'smart-login' ) . '</span>';
		}
		if ( 'pending' === $status ) {
			return '<span class="slui-badge slui-badge--warning">' . esc_html__( 'Pending', 'smart-login' ) . '</span>';
		}
		return '<span class="slui-badge">' . esc_html__( 'Legacy', 'smart-login' ) . '</span>';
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

	protected function panel_users() {
		return array(
			'title' => __( 'Users', 'smart-login' ),
			'desc'  => __( 'Every account, with data pulled together from Smart Login and (when active) WooCommerce.', 'smart-login' ),
			'cards' => array( array( 'bare' => true, 'fields' => array( array( 'type' => 'html', 'cb' => 'users_html' ) ) ) ),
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
	 * Column key => name. A key that is also a sort key gets a sort button.
	 *
	 * @return array<string,string>
	 */
	protected function users_columns() {
		$columns = array(
			'name'       => __( 'User', 'smart-login' ),
			'email'      => __( 'Email', 'smart-login' ),
			'phone'      => __( 'Phone', 'smart-login' ),
			'address'    => __( 'Address', 'smart-login' ),
			'registered' => __( 'Registered', 'smart-login' ),
			'last_login' => __( 'Last login', 'smart-login' ),
			'status'     => __( 'Verified', 'smart-login' ),
			'resets'     => __( 'Resets', 'smart-login' ),
		);

		if ( function_exists( 'wc_get_customer_order_count' ) ) {
			$columns += array(
				'orders'     => __( 'Orders', 'smart-login' ),
				'spent'      => __( 'Spent', 'smart-login' ),
				'last_order' => __( 'Last order', 'smart-login' ),
			);
		}

		return $columns;
	}

	/**
	 * The Users section: filter bar, table and pager. sml-admin.js refills the
	 * rows through ajax_users_table(); the first page is printed here so there is
	 * no initial flash.
	 */
	protected function users_html() {
		$first   = $this->users_table_payload( $this->users_table_args( array() ) );
		$columns = $this->users_columns();
		$sorts   = array_merge( array( 'name', 'email', 'registered' ), array_keys( $this->users_sort_meta() ) );

		ob_start();
		?>
		<div id="sml-users" data-nonce="<?php echo esc_attr( wp_create_nonce( 'sml_users_table' ) ); ?>">
			<div class="slui-toolbar">
				<div class="slui-search"><?php echo self::icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><input type="search" class="slui-input" data-filter="search" aria-label="<?php esc_attr_e( 'Search users', 'smart-login' ); ?>" placeholder="<?php esc_attr_e( 'Name, email, address, phone…', 'smart-login' ); ?>"></div>
				<select class="slui-select" data-filter="status" aria-label="<?php esc_attr_e( 'Status', 'smart-login' ); ?>">
					<option value=""><?php esc_html_e( 'All statuses', 'smart-login' ); ?></option>
					<option value="verified"><?php esc_html_e( 'Verified', 'smart-login' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Pending', 'smart-login' ); ?></option>
					<option value="legacy"><?php esc_html_e( 'Legacy', 'smart-login' ); ?></option>
				</select>
				<?php if ( isset( $columns['orders'] ) ) : ?>
					<select class="slui-select" data-filter="customer" aria-label="<?php esc_attr_e( 'Orders', 'smart-login' ); ?>">
						<option value=""><?php esc_html_e( 'All customers', 'smart-login' ); ?></option>
						<option value="has"><?php esc_html_e( 'Has orders', 'smart-login' ); ?></option>
						<option value="none"><?php esc_html_e( 'No orders', 'smart-login' ); ?></option>
					</select>
				<?php endif; ?>
				<select class="slui-select" data-filter="window" aria-label="<?php esc_attr_e( 'Registered', 'smart-login' ); ?>">
					<option value=""><?php esc_html_e( 'Registered: any time', 'smart-login' ); ?></option>
					<option value="d1"><?php esc_html_e( 'Registered: last 24h', 'smart-login' ); ?></option>
					<option value="d7"><?php esc_html_e( 'Registered: last 7 days', 'smart-login' ); ?></option>
					<option value="d30"><?php esc_html_e( 'Registered: last 30 days', 'smart-login' ); ?></option>
					<option value="m12"><?php esc_html_e( 'Registered: last 12 months', 'smart-login' ); ?></option>
				</select>
			</div>

			<div class="slui-table-wrap">
				<table class="slui-table slui-table--stack">
					<thead><tr>
						<?php
						foreach ( $columns as $key => $label ) {
							if ( in_array( $key, $sorts, true ) ) {
								echo '<th scope="col" data-sort="' . esc_attr( $key ) . '"><button type="button" class="slui-sort">' . esc_html( $label ) . '</button></th>';
							} else {
								echo '<th scope="col">' . esc_html( $label ) . '</th>';
							}
						}
						?>
					</tr></thead>
					<tbody><?php echo $first['tbody']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody>
				</table>
			</div>
			<div class="slui-pagination"><span class="slui-pagination__info" data-users-count role="status"><?php echo esc_html( $first['count'] ); ?></span><nav class="slui-pages" data-users-pager aria-label="<?php esc_attr_e( 'Pages', 'smart-login' ); ?>"><?php echo $first['pager']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></nav></div>
		</div>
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
		$heads = array_values( $this->users_columns() );
		$wc    = function_exists( 'wc_get_customer_order_count' );
		$fmt   = get_option( 'date_format' );

		if ( ! $ids ) {
			return '<tr class="slui-table__empty"><td colspan="' . count( $heads ) . '">' . esc_html__( 'No matching users.', 'smart-login' ) . '</td></tr>';
		}

		$out = '';
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}

			$last_ts = (int) get_user_meta( $id, 'sml_last_login', true );
			$resets  = (int) get_user_meta( $id, 'sml_reset_requests', true );
			$name    = $user->display_name ? $user->display_name : trim( $user->first_name . ' ' . $user->last_name );

			$row = array(
				'<a class="slui-table__title" href="' . esc_url( get_edit_user_link( $id ) ) . '">' . esc_html( $name ) . '</a>',
				self::ltr( $user->user_email ),
				self::ltr( $this->user_phone( $id ) ),
				esc_html( $this->billing_address_line( $id ) ),
				esc_html( $user->user_registered ? date_i18n( $fmt, strtotime( $user->user_registered . ' UTC' ) ) : '' ),
				/* translators: %s: human-readable time difference, e.g. "3 hours" */
				$last_ts ? esc_html( sprintf( __( '%s ago', 'smart-login' ), human_time_diff( $last_ts, time() ) ) ) : '',
				self::status_badge( $this->user_status( $id ) ),
				$resets ? esc_html( number_format_i18n( $resets ) ) : '',
			);

			if ( $wc ) {
				$summary = $this->wc_customer_summary( $id );
				$row[]   = esc_html( number_format_i18n( $summary['orders'] ) );
				$row[]   = wp_kses_post( $summary['spent'] );
				$row[]   = esc_html( $summary['last_order'] );
			}

			$out .= '<tr>' . self::cells( $heads, $row ) . '</tr>';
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
			return '<button type="button" class="slui-page" data-page="' . (int) $target . '"' . ( $current ? ' aria-current="page"' : '' ) . ( $disabled ? ' disabled' : '' ) . '>' . esc_html( $label ) . '</button>';
		};
		$gap = '<span class="slui-page slui-page--gap">&hellip;</span>';

		$out  = $btn( $page - 1, __( 'Prev', 'smart-login' ), $page <= 1 );
		$from = max( 1, $page - 2 );
		$to   = min( $pages, $page + 2 );

		if ( $from > 1 ) {
			$out .= $btn( 1, number_format_i18n( 1 ) ) . ( $from > 2 ? $gap : '' );
		}
		for ( $i = $from; $i <= $to; $i++ ) {
			$out .= $btn( $i, number_format_i18n( $i ), false, $i === $page );
		}
		if ( $to < $pages ) {
			$out .= ( $to < $pages - 1 ? $gap : '' ) . $btn( $pages, number_format_i18n( $pages ) );
		}

		return $out . $btn( $page + 1, __( 'Next', 'smart-login' ), $page >= $pages );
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
	 * @return array<int,array{label:string,short:string,ok:int}> Sign-ups per month, oldest first, 6 entries.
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
			// Counted from the first of the month: "-1 month" on the 31st can stay in the same month.
			$ts     = strtotime( "first day of -{$i} months" );
			$key    = gmdate( 'Y-m', $ts );
			$data[] = array(
				'label' => date_i18n( 'F Y', $ts ),
				'short' => date_i18n( 'M', $ts ),
				'ok'    => isset( $rows[ $key ] ) ? (int) $rows[ $key ]->c : 0,
			);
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
	 * A "Preview" button for one email type; all of them open the shared dialog
	 * printed by render_dialogs().
	 *
	 * @param string $type verify|resend|welcome|reset|google_linked
	 * @return string
	 */
	protected function email_preview_button( $type ) {
		return '<div class="slui-field slui-field--row"><span class="slui-label">' . esc_html__( 'Preview', 'smart-login' ) . '</span><div class="slui-control">'
			. '<div class="slui-row"><button type="button" class="slui-btn" data-sml-email-preview="' . esc_attr( $type ) . '">' . self::icon( 'eye' ) . esc_html__( 'Preview email', 'smart-login' ) . '</button></div>'
			. '<p class="slui-help">' . esc_html__( 'Shows this email exactly as a customer receives it — header, card, button and footer — using sample data. Unsaved edits above are included.', 'smart-login' ) . '</p>'
			. '</div></div>';
	}

	protected function render_dialogs() {
		?>
	<dialog class="slui-modal slui-modal--wide" id="sml-email-preview" aria-labelledby="sml-email-preview-title">
		<div class="slui-modal__head"><h2 id="sml-email-preview-title"><?php esc_html_e( 'Email preview', 'smart-login' ); ?></h2><button type="button" class="slui-btn slui-btn--icon slui-btn--ghost" data-slui-close aria-label="<?php esc_attr_e( 'Close', 'smart-login' ); ?>"><?php echo self::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button></div>
		<div class="slui-modal__body"><iframe class="sml-mail" title="<?php esc_attr_e( 'Email preview', 'smart-login' ); ?>"></iframe></div>
	</dialog>
		<?php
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
	 * Phone box + button that sends a sample code through the saved SMS
	 * settings (save first — the test reads the stored values).
	 */
	protected function test_sms_html() {
		return '<div class="slui-field slui-field--row"><label class="slui-label" for="sml-test-sms-number">' . esc_html__( 'Test SMS', 'smart-login' ) . '</label><div class="slui-control">'
			. '<div class="slui-secret"><input type="tel" class="slui-input slui-ltr" dir="ltr" id="sml-test-sms-number" placeholder="09123456789" autocomplete="off">'
			. '<button type="button" class="slui-btn" data-sml-test="sms">' . esc_html__( 'Send test SMS', 'smart-login' ) . '</button></div>'
			. '<p class="sml-status" role="status"></p>'
			. '<p class="slui-help">' . esc_html__( 'Sends a sample code to this number using the saved gateway settings (save your changes first). Use an Iranian number such as 09123456789, or +<country code><number>.', 'smart-login' ) . '</p>'
			. '</div></div>';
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

	/**
	 * A "does mail even work on this site" button. It calls wp_mail() the same
	 * way every other email in the plugin does, so if this fails too, the cause
	 * is the site's mailer (e.g. WP Mail SMTP) or server, not this plugin.
	 */
	protected function test_email_html() {
		return '<div class="slui-field slui-field--row"><span class="slui-label">' . esc_html__( 'Test delivery', 'smart-login' ) . '</span><div class="slui-control">'
			. '<div class="slui-row"><button type="button" class="slui-btn" data-sml-test="email">' . esc_html__( 'Send test email', 'smart-login' ) . '</button></div>'
			. '<p class="sml-status" role="status"></p>'
			. '<p class="slui-help">' . esc_html__( 'Sends a plain test email to your account using the exact same code path as every other Smart Login email. If this fails too, the problem is your SMTP setup (e.g. WP Mail SMTP), not this plugin.', 'smart-login' ) . '</p>'
			. '</div></div>';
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
	 * Import / export: download the current settings as a JSON file, or
	 * paste/upload one back. Secret-typed fields are never written into the
	 * export (they carry the same placeholder the save path treats as
	 * "unchanged"), so an export is safe to share for review.
	 */
	protected function import_export_html() {
		return '<div class="slui-field slui-field--row"><span class="slui-label">' . esc_html__( 'Export', 'smart-login' ) . '</span><div class="slui-control">'
			. '<div class="slui-row"><button type="button" class="slui-btn" id="sml-export-btn">' . esc_html__( 'Download settings JSON', 'smart-login' ) . '</button></div>'
			. '<p class="sml-status" id="sml-export-status" role="status"></p>'
			. '<p class="slui-help">' . esc_html__( 'Downloads every setting as a JSON file. Bot-protection secret keys are left out, so the file is safe to send for review.', 'smart-login' ) . '</p>'
			. '</div></div>'
			. '<div class="slui-field slui-field--row"><label class="slui-label" for="sml-import-json">' . esc_html__( 'Import', 'smart-login' ) . '</label><div class="slui-control">'
			. '<input type="file" accept="application/json,.json" id="sml-import-file" aria-label="' . esc_attr__( 'Settings file', 'smart-login' ) . '">'
			. '<textarea class="slui-textarea slui-code slui-ltr" dir="ltr" id="sml-import-json" rows="7" spellcheck="false" placeholder="{ &quot;settings&quot;: { ... } }"></textarea>'
			. '<div class="slui-row"><button type="button" class="slui-btn" id="sml-import-btn">' . esc_html__( 'Import', 'smart-login' ) . '</button></div>'
			. '<p class="sml-status" id="sml-import-status" role="status"></p>'
			. '<p class="slui-help">' . esc_html__( 'Paste an exported JSON above (or choose a file), then Import. Unknown keys are ignored; secret keys already stored are kept.', 'smart-login' ) . '</p>'
			. '</div></div>';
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

	/* ── field types of this plugin ────────────── */

	protected function render_field( array $f, array $s ) {
		$name = $f['name'];
		$val  = isset( $s[ $name ] ) ? $s[ $name ] : '';
		$data = self::field_attrs( $f );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $data is escaped in field_attrs().

		switch ( $f['type'] ) {

			case 'textarea':
				self::row_open( $f );
				echo '<textarea class="slui-textarea" dir="auto" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="5"' . $data . '>' . esc_textarea( $val ) . '</textarea>';
				self::row_close( $f );
				return;

			case 'page_select':
				self::row_open( $f );
				echo '<select class="slui-select" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"' . $data . '>';
				echo '<option value="0">' . esc_html__( '— Select a page —', 'smart-login' ) . '</option>';
				foreach ( (array) get_pages( array( 'sort_column' => 'post_title' ) ) as $page ) {
					echo '<option value="' . (int) $page->ID . '"' . selected( (int) $val, $page->ID, false ) . '>' . esc_html( $page->post_title ) . '</option>';
				}
				echo '</select>';
				self::row_close( $f );
				return;

			case 'decimal':
				self::row_open( $f );
				printf(
					'<input type="number" class="slui-input slui-input--sm" id="%1$s" name="%1$s" value="%2$s" step="0.1" min="%3$s" max="%4$s"%5$s>',
					esc_attr( $name ),
					esc_attr( $val ),
					esc_attr( isset( $f['min'] ) ? $f['min'] : 0 ),
					esc_attr( isset( $f['max'] ) ? $f['max'] : 1 ),
					$data
				);
				self::row_close( $f );
				return;

			case 'color':
				$this->render_color( $f, $s );
				return;

			case 'image':
				$this->render_image( $f, $s );
				return;

			case 'design':
				$this->render_design_picker( $f, $s );
				return;

			case 'countries':
				// Alphabetical by name, so a list of about 195 countries can be scanned.
				$all   = SML_Countries::all();
				$names = array();
				foreach ( $all as $id => $country ) {
					$names[ $id ] = SML_Countries::name( $id );
				}
				asort( $names, SORT_LOCALE_STRING );
				foreach ( $names as $id => $label ) {
					$names[ $id ] = $label . ' (' . $all[ $id ]['dial'] . ')';
				}
				$f['desc'] = __( 'Only checked countries appear in the mobile-number country selector.', 'smart-login' );
				$this->render_multiselect( $f, $val, $names );
				return;

			case 'roles':
				$options = array();
				foreach ( wp_roles()->roles as $role_key => $role ) {
					$options[ $role_key ] = translate_user_role( $role['name'] );
				}
				$f['desc'] = __( 'None selected = every role allowed.', 'smart-login' );
				$this->render_multiselect( $f, $val, $options );
				return;

			case 'password':
				if ( empty( $f['secret'] ) ) {
					break;
				}
				$saved = '' !== (string) $val;
				self::row_open( $f );
				printf(
					'<input type="password" class="slui-input slui-ltr" dir="ltr" id="%1$s" name="%1$s" value="%2$s" autocomplete="new-password" placeholder="%3$s"%4$s>',
					esc_attr( $name ),
					$saved ? esc_attr( self::SECRET_PLACEHOLDER ) : '',
					$saved ? esc_attr__( 'Saved — leave unchanged, or type a new value to replace it', 'smart-login' ) : '',
					$data
				);
				self::row_close( $f );
				return;
		}
		// phpcs:enable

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

		self::row_open( $f, $name . '-pick' );
		echo '<div class="slui-row" data-sml-color' . ( $auto ? ' data-auto="' . esc_attr( $auto ) . '"' : '' ) . '>';
		printf( '<input type="hidden" id="%1$s" name="%1$s" value="%2$s" data-sml-field>', esc_attr( $name ), esc_attr( $val ) );
		printf( '<input type="color" class="sml-swatch" id="%1$s-pick" value="%2$s">', esc_attr( $name ), esc_attr( $val ? $val : '#000000' ) );
		echo '<code data-hex></code>';
		if ( $auto ) {
			echo '<button type="button" class="slui-btn slui-btn--sm" data-reset>' . esc_html__( 'Automatic', 'smart-login' ) . '</button>';
		}
		echo '</div>';
		self::row_close( $f );
	}

	/** The settings page plus the media library, for the logo picker. */
	public function enqueue( $hook ) {
		parent::enqueue( $hook );
		if ( $hook === $this->hook ) {
			wp_enqueue_media();
		}
	}

	protected function script_data() {
		$data          = parent::script_data();
		$data['i18n'] += array(
			'copied'       => __( 'Copied!', 'smart-login' ),
			'automatic'    => __( 'Automatic', 'smart-login' ),
			'badGoogle'    => __( 'That does not look like a Google OAuth client JSON.', 'smart-login' ),
			'googleFilled' => __( 'Filled in below — review and Save.', 'smart-login' ),
			'sending'      => __( 'Sending…', 'smart-login' ),
			'failed'       => __( 'Request failed.', 'smart-login' ),
			'downloaded'   => __( 'Downloaded.', 'smart-login' ),
			'exportFailed' => __( 'Export failed.', 'smart-login' ),
			'importing'    => __( 'Importing…', 'smart-login' ),
			'importFailed' => __( 'Import failed.', 'smart-login' ),
			'logEmpty'     => __( 'Nothing logged yet.', 'smart-login' ),
			'logConfirm'   => __( 'Delete all log entries?', 'smart-login' ),
			'logFailed'    => __( 'Could not load the log.', 'smart-login' ),
			'logTime'      => __( 'Time (UTC)', 'smart-login' ),
			'logLevel'     => __( 'Level', 'smart-login' ),
			'logChannel'   => __( 'Channel', 'smart-login' ),
			'logMessage'   => __( 'Message', 'smart-login' ),
			'problem'      => __( 'Problem', 'smart-login' ),
			'ok'           => __( 'OK', 'smart-login' ),
		);
		$data['previewNonce'] = wp_create_nonce( 'sml_email_preview' );

		return $data;
	}

	/**
	 * An image from the media library, stored as its attachment ID.
	 */
	protected function render_image( array $f, array $s ) {
		$name = $f['name'];
		$id   = isset( $s[ $name ] ) ? absint( $s[ $name ] ) : 0;
		$url  = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';

		self::row_open( $f, $name . '-pick' );
		?>
		<div class="slui-row" data-sml-image="<?php echo esc_attr( $f['label'] ); ?>">
			<input type="hidden" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo (int) $id; ?>" data-sml-field>
			<img class="sml-logo" src="<?php echo esc_url( $url ); ?>" alt=""<?php echo $url ? '' : ' hidden'; ?>>
			<button type="button" class="slui-btn" id="<?php echo esc_attr( $name ); ?>-pick" data-pick><?php esc_html_e( 'Choose image', 'smart-login' ); ?></button>
			<button type="button" class="slui-btn slui-btn--ghost" data-remove<?php echo $url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'smart-login' ); ?></button>
		</div>
		<?php
		self::row_close( $f );
	}

	/**
	 * The form designs as small drawings, tinted with the chosen button colours.
	 */
	protected function render_design_picker( array $f, array $s ) {
		$name = $f['name'];
		$val  = SML_Settings::form_design();
		?>
		<div class="sml-designs-row">
			<input type="hidden" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $val ); ?>" data-sml-field data-sml-master="formdesign">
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
		<?php
	}

	/**
	 * A searchable multi-select. The value is saved as a comma-separated list in
	 * a hidden input, which sml-admin.js keeps in step with the list.
	 *
	 * @param array<string,mixed>  $f       Field config.
	 * @param string               $val     Saved comma-separated ids.
	 * @param array<string,string> $options id => display label.
	 */
	protected function render_multiselect( array $f, $val, array $options ) {
		$name     = $f['name'];
		$selected = array_filter( array_map( 'trim', explode( ',', (string) $val ) ) );

		self::row_open( $f, $name . '-list' );
		printf( '<input type="hidden" id="%1$s" name="%1$s" value="%2$s" data-sml-field>', esc_attr( $name ), esc_attr( $val ) );
		echo '<select class="slui-multiselect" multiple data-actions id="' . esc_attr( $name ) . '-list" data-sml-csv="' . esc_attr( $name ) . '">';
		foreach ( $options as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( in_array( (string) $id, $selected, true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		self::row_close( $f );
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
