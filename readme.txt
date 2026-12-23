=== Smart Login FA ===
Contributors: azarpixel
Tags: login, registration, email verification, security, woocommerce
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern, secure login & registration plugin with email verification (code + link), for standard WordPress and WooCommerce sites.

== Description ==

Smart Login FA is the Persian-ready edition of Smart Login: the same plugin plus Iranian mobile numbers and National ID, SMS verification, login with a mobile number, Persian-digit handling, and Persian (fa_IR) and Spanish translations. It installs as its own plugin (folder `smart-login-fa`) and uses the same settings as the original, so it can replace it without reconfiguring: activating Smart Login FA switches the original off automatically.

Smart Login provides a single-shortcode login and registration form, `[smart_login_form]`, with mandatory email verification for new accounts — supporting both a 6-digit code and a clickable link in the same email.

Highlights:

* Shortcode-only front end — no wp-login.php replacement, no forced WooCommerce override.
* Optional "Continue with Google" sign-in / sign-up, off by default.
* Email verification via code and link, either of which completes verification.
* Configurable policy for whether unverified users can log in.
* Honeypot and optional Google reCAPTCHA v3 / Cloudflare Turnstile bot protection.
* Login lockout after repeated failed attempts.
* Optional WooCommerce My Account login/register form replacement.
* A login/logout button as a shortcode and as a menu item: `[smart_login_button]`.
* Choose how accounts are verified: by email (code + link) or by mobile number (SMS code). SMS needs the separate Smart Nik SMS plugin, version 0.3.0 or newer; everything else works without it.
* Log in, or reset a forgotten password, with a mobile number as well as an email address.
* Optional Iranian registration: Iranian mobile-number validation and a national ID (کد ملی) field, both switchable in Settings → General.
* Settings dashboard in the Smart Nik design: grouped menu with search, light and dark, right-to-left ready.
* Translated into Spanish (es_ES) and Persian (fa_IR, with full right-to-left layout); English is the source language.

= Requirements =

* WordPress 6.0+
* PHP 8.0+
* WooCommerce is optional and soft-detected.
* Smart Nik SMS 0.3.0+ is optional and only needed to send codes by SMS (to Iranian mobile numbers).

= Security notes =

* Registration enforces an 8-character minimum password length, matching the password-reset flow.
* Login lockout and the resend / reset rate limits are keyed on `REMOTE_ADDR`. Behind a reverse proxy or CDN, configure your server so `REMOTE_ADDR` is the real client IP (e.g. Apache `mod_remoteip`, nginx `real_ip`, or your platform's trusted-proxy setting). Smart Login never reads `X-Forwarded-For` directly, because a client can spoof it.
* The honeypot time-trap filters only unsophisticated bots. For a public site, also enable a bot-protection provider (reCAPTCHA v3 or Turnstile) under Settings → Security.
* Distributed, IP-rotating credential stuffing against a single account is best mitigated at the edge (WAF, Cloudflare, fail2ban). The built-in lockout is per (IP, username) by design, so a targeted lock-out-the-victim attack is not possible through it.
* Google sign-in does not pass through WordPress's own login stack, so plugins that add two-factor authentication on the `authenticate` filter do not run on it. Administrator-capable accounts are therefore excluded from Google sign-in unless you turn on "Allow Google sign-in for site administrators", and the `sml_google_allow_login` filter lets a security plugin refuse any Google sign-in.
* The debug log lives at `wp-content/uploads/smart-login-logs/` under a per-site random filename, with `.htaccess` and `web.config` deny rules. It never contains verification codes or secrets, but it does record recipient addresses of plugin emails — if your host serves that directory, delete the folder after troubleshooting.

= Caching =

The page carrying `[smart_login_form]` is dynamic — the same URL renders differently per visitor (a `redirect_to` from Cart/Checkout, a password-reset or verification link, an OAuth round trip) and its result changes whether the visitor ends up logged in. On any request carrying that kind of state, Smart Login sets `DONOTCACHEPAGE` and no-cache headers, which every major WordPress caching plugin (WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, Breeze, Cache Enabler) and most managed-hosting caches (WP Engine, Kinsta, SiteGround) respect.

That signal only reaches a cache that WordPress itself is running behind. A CDN or reverse proxy in front of WordPress (Cloudflare's "Cache Everything", Varnish, an Nginx `fastcgi_cache` rule) can serve a cached response for a URL without ever reaching PHP, so it never sees these headers at all. If you use one of these:

* Exclude the page containing `[smart_login_form]` from full-page caching entirely, or
* Bypass cache whenever the request carries a `wordpress_logged_in_*` cookie (most caching plugins already do this; a raw CDN page rule usually needs it configured explicitly), and
* Bypass cache for any request whose query string contains `redirect_to`, `action`, `sml_verify`, `sml_reset`, `sml_google`, or `sml_google_error`.

After changing any caching configuration, purge the cache and test in a private/incognito window.

== Installation ==

1. Upload the `smart-login` folder to `/wp-content/plugins/`.
2. Activate the plugin through the "Plugins" screen.
3. Configure the plugin under the "Smart Login" admin menu.
4. Place `[smart_login_form]` on any page or post.

= Sending codes by SMS (optional) =

1. Allow Iran under Login form → General → "Allowed countries for registration".
2. Install and activate Smart Nik SMS 0.3.0 or newer.
3. In Smart Nik SMS, connect your SMS panel and choose an approved pattern with exactly one variable for Smart Login's codes. Password reset codes can have a pattern of their own; without one they use the same pattern.
4. Check Codes and SMS → SMS in Smart Login: it shows "Connected" with the panel and patterns in use.
5. Choose where codes are used: Codes and SMS → Verification, and Login form → General → "Sign in with a code".

Until Smart Nik SMS is ready, codes go by email.

== Changelog ==

= 2.0.0 =
* **Breaking:** Smart Login no longer has an SMS gateway of its own. Every SMS now goes through the separate Smart Nik SMS plugin, version 0.3.0 or newer, which holds the panel, the API key, the patterns, the hourly limits and the message report. Without it, codes go by email.
* **Upgrade in this order** to keep SMS working: install Smart Nik SMS, add your panel there, choose the patterns for verification and password reset codes, then update Smart Login.
* If you update first, nothing is lost: the old gateway settings, including the API key, stay in the database unused, and administrators see a notice saying what to set up. They are deleted on the first admin page loaded after Smart Nik SMS is ready. The API key is never copied, so enter it in Smart Nik SMS yourself.
* Removed: the Kavenegar, FarazSMS, IPPanel and Melipayamak gateways, the message texts and their preview, the site address, the hourly limit and the test SMS button. The SMS tab now shows the state of Smart Nik SMS instead.
* Changed: password reset codes can use a pattern of their own, chosen in Smart Nik SMS.
* Changed: when it is unknown whether an SMS went out (for example the panel did not answer in time), the visitor sees the error but can still enter the code if it arrives.
* Fixed: entries with Persian text were cut into pieces in the log viewer.
* Importing settings exported from 1.x still works; the old SMS gateway settings in the file are ignored.
* Developer: removed the `sml_sms_send` and `sml_sms_configured` filters and the `/test-sms` REST route. `SML_SMS::send_code()` now takes the number, the code and a context (`verify` or `reset`).

= 1.43.0 =
* New settings dashboard in the Smart Nik design. The menu is shorter and grouped: Dashboard, Users, Login form (General, Social login, WooCommerce), Appearance, Codes and SMS, Emails, Security, Logs and Advanced settings. It has a search box, light and dark schemes, and works right to left and on phones. Field names, saved settings and links to the older sections keep working.
* New: with the Smart Nik SMS plugin active and ready, codes go out with the panel and pattern set there. Smart Login shows the connection and a link to those settings instead of its own gateway fields. Without that plugin, or with Smart Login switched off in it, the built-in gateways work as before.
* New: the dashboard lists what is still missing in the setup and shows whether the login page, SMS delivery and the log are in order.
* Fixed: the sign-up chart could show a month twice at the end of a long month.

= 1.42.0 =
* Added: a logo above the form (Appearance → Logo): the site's own logo or another image from the media library, with a maximum height. Off by default.
* Fixed: the "Download settings JSON" and "Import" buttons did nothing.

= 1.41.0 =
* Added: a new "Appearance" settings panel with four form designs: Minimal (plain boxes, labels stay fixed above them), Google style (the label moves up onto the border), Soft (rounded card) and Two columns (a panel in the button color with your own title and text). Minimal is the default and differs slightly from the earlier look, where the labels moved.
* Added: a separate hover color for the main button. The button colors moved from General to Appearance.
* Added: the code step shows where the code was sent, a "Change number" link, and a countdown until the code expires.
* Added: optional terms and conditions note under the form, with a link to a page you choose.
* Changed: the code is submitted by itself once every digit is entered, also when it is pasted or filled in from the SMS. After a wrong code the boxes are cleared.
* Changed: correcting a mistyped number at sign-up replaces the unfinished account instead of leaving it behind.
* Fixed: on right-to-left sites the hidden spam-trap field made the page scroll sideways.
* Fixed: "Not now" was shown on the verification step to visitors who had to verify first.
* Fixed: the introduction on the verification step stayed in English on some translated sites.

= 1.40.0 =
* Added: IPPanel (web service) can now send codes as a pattern message. Enter the pattern code under "Template / pattern code" (and the variable name, default `code`) and the code goes out as a pattern, which IPPanel delivers immediately without review. With the field empty the message text is sent as before.
* Changed: the license holder is now maziyarnikbakhsh.

= 1.39.1 =
* Changed: the SMS budget per phone number is now 10 codes per hour (was 3) and can be changed in Settings → SMS gateway → "SMS codes per number per hour".

= 1.39.0 =
* Added: Settings → General → "One-time code (OTP)". Visitors can sign in with a code sent by SMS (when the account has an Iranian mobile number and an SMS gateway is set up) or by email: as an option next to the password, as the only way in (no password on the form), or as a second step after the password.
* Added: "Hide the password field when registering" (with code-only sign-in the account gets a long random password) and "Hide the email field when registering" (while no email is needed, for example mobile sign-in with SMS verification).
* Added: signing in with a code also verifies a not-yet-verified account, since the code reached its own mobile or inbox.
* Changed: asking for a code never reveals whether an account exists; codes are single-use, expire, are limited per number, per IP and by the existing lockout.
* Fixed: registration could fail with "Cannot create a user with an empty login name" when the name has no Latin letters (for example Persian) on sites that filter usernames; the username is now always a usable one, from the name, else the email, else a generated one.

= 1.38.1 =
* Fixed: translations are now loaded on the `init` hook and the settings page is built after that, as WordPress 6.7+ requires, which removes early-textdomain notices.

= 1.38.0 =
* Added: Settings → Logs. Smart Login now records what happened when an SMS or an email was sent (gateway, masked recipient, and the reason a send failed) and other problems such as Google sign-in errors, with a viewer: filter by SMS / Email / Other / problems only, refresh, download and clear.
* Added: "What to log" — problems only (default), everything including sends that worked, or nothing. Codes, passwords and API keys are never written, and phone numbers and email addresses are shortened.
* Changed: the old "debug log" toggle is replaced by this setting; sites that had it on keep logging everything.
* Fixed: the log file could stay empty on file systems that cannot lock files.

= 1.37.0 =
* Added: Settings → General → "Sign-in method": sign in with email and mobile number (two tabs, as before), with email only, or with a mobile number only. The form shows only what is chosen, and a request for the other method is refused on the server too.
* Added: the detail that is not used to sign in becomes optional on the registration form — with mobile-only sign-in the email is optional (an empty one gets an internal address that is never mailed), with email-only sign-in the mobile number is optional — unless verification needs it: email verification needs an email address and SMS verification needs a mobile number.
* Added: when only one country is allowed, the form has no country selector; its code (+98 for Iran) is shown as fixed text and filled in automatically, on registration and on the login mobile tab.
* Added: a mobile number is read the same however it is written. +98 912…, 0098 912…, 98912…, 0912…, 912… and Persian digits all become the same number, in the box as it is typed and again on the server.
* Changed: a mobile number with no matching account is now a plain failed sign-in; it no longer passes a made-up username to WordPress's sign-in hooks that other plugins (for example Smart CopyGuard) listen to, and it takes the same time to answer as a wrong password, so the response does not reveal whether a number is registered.
* Changed: password reset follows the sign-in method — mobile-only sign-in asks for a mobile number, email-only sign-in asks for an email.
= 1.36.0 =
* Added: IPPanel as a web-service SMS gateway (Settings → SMS gateway → "IPPanel (web service)"). Smart Login sends the text you write, through `POST https://edge.ippanel.com/v1/api/send` with your API token as the Authorization header, from your sender line (for example +983000505), to the number in international form. The gateway's own error message is shown on the test box and kept for the log. The IPPanel and Arvan servers may only answer requests coming from Iranian addresses, so the site's hosting needs to reach them.
* Added: the SMS settings now live in their own "SMS gateway" screen and open up only while Iran is an allowed country (General → Allowed countries, or "Iranian registration"). Until then the screen says how to enable it, and SMS verification stays off.
* Added: the verification message text is editable. Placeholders: `{code}` (or `%code%`), `{site}`, `{site_name}` and `{expiry_minutes}`; a separate optional text can be set for password-reset codes. The default is "Verification code / Code: {code} / {site}", with a live preview under the field. The text is plain (markup is removed), limited to what one SMS carries, and the code is appended if the placeholder is missing. The code itself is a random number of the configured length (6 by default); the test box now sends a fresh random code instead of a fixed one.
* Added: a "Site address for messages" field fills `{site}` (for example example.com); empty uses this site's own address.
* Changed: gateways that only reach Iran (IPPanel, FarazSMS, Melipayamak) are no longer asked to text a number from another country. Such a visitor verifies by email instead, and is asked for one at registration when it is the only way.
= 1.35.0 =
* Added: two extension points so other plugins can show their own sign-in messages, with no dependency on any particular plugin.
* Added: the `sml_login_passthrough_error` filter (`false`, the `WP_Error` from `wp_signon()`). Return `true` and the login form shows that error's text — HTML removed — plus the first link in it as a real link, instead of "Incorrect username/email or password.", and the attempt is not counted towards the failed-login lockout. Passed-through errors are also not retried with a converted password.
* Added: the `sml_login_notice` filter (`''`). Return text and it is shown above the login form on first load as an info message; the filter reads the request itself (for example a query argument). Pages that show a notice are kept out of page caches.
= 1.34.1 =
* Changed: with Iran selected, the leading 0 of a mobile number is removed from the box itself as soon as it is typed (0912… shows as 912…), on the registration form and on the login "Mobile number" tab, so it is clear how many digits are left. Other countries are untouched.
* Changed: a mobile number of the wrong length now says what is wrong — "An Iranian mobile number has 10 digits once the leading 0 is removed … You entered N" — on registration and on the login mobile tab, instead of a generic error or a vague "incorrect password".
= 1.34.0 =
* Changed: the plugin is now named "Smart Login FA" and ships in the folder `smart-login-fa`, so it installs next to — and can replace — the original Smart Login plugin. Settings, users and data are shared with the original; nothing has to be reconfigured.
* Added: because both plugins use the same classes, only one can run. Activating Smart Login FA while the original is active switches the original off by itself; if the two ever end up loaded together, Smart Login FA steps aside with a notice instead of causing a fatal error.
* Added: the hourly cleanup task is re-created automatically if it is missing (the original removes it when it is deactivated).
= 1.33.0 =
* Added: Persian and Arabic-Indic digits typed into any email or phone field of the public site are turned into English digits on the spot — not only Smart Login's own forms but also, for example, the WooCommerce checkout and My Account and contact forms. Only email and phone fields are touched (type email or tel, or an email / tel autocomplete or input mode); ordinary text fields and passwords are left alone, and the cursor stays where it was. It can be switched off under Settings → General → "Convert Persian digits in email and phone fields".
* Fixed: in the registration form's email box, Persian digits stayed as typed until an @ appeared; they are now converted immediately.
* Added: the mobile number and National ID boxes on the user edit screen convert Persian digits as they are typed.
* Note: this converts what the browser sends. Smart Login's own forms and the user edit screen also convert on the server; third-party forms rely on the browser conversion.
= 1.32.0 =
* Added: the login form now has two tabs, "Email or username" and "Mobile number". The mobile tab has a country code selector (like the registration form) and a number box; a leading 0 is dropped automatically, so 09126724066 with Iran selected signs in the same account as +989126724066. The tab last used is remembered in the browser.
* Fixed: signing in with a mobile number failed for accounts created by older versions, which kept only the number as typed (leading zero included) and no standard (E.164) copy. Those numbers are now converted automatically — in small batches in the admin, and on demand when a phone login finds nothing.
* Changed: a ten-digit Iranian mobile typed without its leading zero (9126724066) is also recognised in the "Email or username" box.
* Fixed: two country selectors on one page (registration and the login mobile tab) no longer interfere with each other — choosing Iran while logging in no longer toggles the registration form's National ID field.
= 1.31.1 =
* Fixed: logging out from a plain WordPress logout link (the admin bar, a theme's own link) landed on wp-login.php. It now returns to the Smart Login page. A logout link that names its own destination, such as a menu item or WooCommerce's My Account, is left alone, and the `sml_logout_redirect` filter can change the default.
* Changed: `[smart_login_button]` and the menu login/logout item now also return to the login page after logging out (`logout_redirect="login"`, the new default). Use `logout_redirect="home"` for the previous behaviour.
= 1.31.0 =
* Added: `[smart_login_button]` — one button that reads "Log In" for visitors and "Log out" for signed-in users. Attributes: `login_text`, `logout_text`, `login_url`, `redirect` (current, home, none or a URL, applied after logging in), `logout_redirect` (login, home, current, none or a URL), `style` (button or link) and `class`. After logging in the visitor returns to the page they were on.
* Added: the same button works in navigation menus, where shortcodes do not normally run. In a classic menu or in the block theme Navigation block add a Custom Link whose URL is `#sml-loginout` (its label becomes the login text), or whose label is the shortcode itself, for example `[smart_login_button login_text="Member login"]`. The link switches between login and logout by itself.
* Added: a third verification mode, "No verification (signed in right away)", next to email and mobile. New accounts are created, signed in and sent to the redirect page immediately and nothing is emailed or texted. Such accounts are stored as verified (so changing the method later never locks them out) and are marked on the user edit screen as having signed up without verification. While this mode is on nobody is held back at login, including accounts that were still pending from an earlier mode.
* Changed: the settings screens (Dashboard, Users and the rest) no longer ship their own font; they use the admin screen's body font like the rest of WordPress.
= 1.30.2 =
* Fixed: a visitor who was already signed in still saw the login form when they opened the page that holds it (for example /login/). Such a visitor is now sent on to where they were headed — an explicit `redirect_to`, else the "Redirect after login" page, else the site home — and, where a redirect cannot happen, the form is replaced by a short "You are already logged in" card with Continue and Log out buttons. Password-reset links, the verification-link landing and Google error messages are not redirected, so their messages still show, and the form stays visible in the editor, previews and the common page builders so it can still be designed.
* Added: the `sml_logged_in_redirect` filter lets another plugin choose the destination per user, for example a different dashboard for each role.
= 1.30.1 =
* Changed: Persian and Arabic-Indic digits are converted to ASCII digits automatically in the email address and the password as well, on top of the mobile number and National ID that were already handled. This happens on the server, so the database always holds the ASCII form; in the browser the email field is converted as it is typed. Registration, password reset (link and SMS code) and login all apply it. At login the password is first tried exactly as typed and then converted, so existing passwords that really contain Persian digits keep working.
* Changed: the form's headings ("Log In to your account", "Create Your Account", and so on) now sit on a single line, wrapping only when the space is too narrow.
* Changed: the form uses the theme's body font instead of its own system font stack, so it matches the rest of the site.
= 1.30.0 =
* Added: a "Smart Login" section on the user edit and profile screens showing the account's mobile number, National ID and verification state. Users who can edit other users (administrators) can change or clear the mobile number and National ID there; everyone else sees them read-only, so a verified number cannot be swapped without going through verification.
* Added: the same checks as the registration form apply on that screen — a valid mobile number (09123456789 or +<country code><number>, Persian digits accepted), a valid National ID with its check digit, no other verified account using the same number, and no other account using the same National ID. Nothing is saved when a check fails.
* Note: accounts registered by mobile number alone are marked on that screen, because their email address is an internal placeholder.
= 1.29.0 =
* Added: log in with a mobile number. The login field now accepts an email address, a username or a mobile number in any common form (09123456789, +989123456789, 00989123456789, with spaces or dashes, or typed with Persian digits). If several unverified accounts share a number, the one whose password was typed is used.
* Added: password reset by SMS. Typing a mobile number in "Forgot password?" texts a one-time code; a new step takes the code and the new password and signs the user in. The answer is identical whether or not the number belongs to an account, the code is single use, expires with the verification code expiry, locks after the configured number of wrong attempts, and every failure shows one generic message. Requires a configured SMS gateway; an optional separate template for reset codes can be set under Settings → Verification → SMS gateway.
* Changed: the failed-login lockout counts attempts per normalised mobile number, so changing the number's format (0912…, +98912…, Persian digits) does not give an attacker a fresh set of attempts.
* Changed: receiving a reset code by SMS marks the account verified only when the site verifies by mobile.
* Developer: new user meta `sml_reset_sms` (hashed code, expiry, attempts), removed on uninstall. `SML_SMS::send_code()` accepts an optional template override.
= 1.28.0 =
* Added: verification by mobile number. Settings → Verification → "Verification method" lets you choose between email (code and link, as before) and an SMS code. With SMS, the email field on the registration form becomes optional (an empty one gets an internal placeholder address that is never mailed), the verify screen reads accordingly, and unverified accounts that try to log in are sent a fresh code by SMS.
* Added: SMS gateway settings for Kavenegar (verify lookup), FarazSMS (new API), IPPanel (legacy API) and Melipayamak (shared-template send), each used in template/pattern mode so the gateway owns the message text. A "Send test SMS" button checks the saved credentials and shows the gateway's own error. The API key is stored like the other secrets and is never rendered back. The `sml_sms_send` and `sml_sms_configured` filters let other code provide its own gateway.
* Added: protections against SMS abuse and number squatting — registrations per IP are capped, a single number receives at most three codes per hour whichever account or IP asks, only a verified account blocks a number from being registered again, and an account whose code could not be sent is removed so the visitor can simply try again.
* Changed: while the site verifies by mobile, using a password-reset link no longer marks the account verified, because an inbox says nothing about the phone.
* Changed: Persian and Arabic-Indic digits are now accepted in the verification code boxes, including when pasted.
* Note: mobile verification only takes effect once a gateway is fully configured; until then the site keeps verifying by email, so a half-finished setup can never block registration. Accounts created with Google sign-in are verified by Google and are not sent an SMS. The IPPanel legacy host could not be reached from the test network, so that gateway's request format follows the official SDK and is not live-verified; FarazSMS is the recommended choice for the same company's service.
* Developer: new user meta `sml_phone_e164` (E.164 number) and `sml_placeholder_email`; both are removed on uninstall. The settings screen gained value-based dependencies (`dep_value`) for select fields.
= 1.27.0 =
* Added: optional Iranian registration, off by default (Settings → General → "Iranian registration"). When on, Iran is always selectable in the registration country list, Iranian mobile numbers are checked against the real format (10 digits starting with 9, with or without the leading 0, stored normalised as +98 912 345 6789), and a National ID (کد ملی) field appears whenever Iran is the selected country.
* Added: the National ID is checked with the official check-digit algorithm, rejects repeated-digit values, and must be unique across accounts. A second setting makes the field required or optional; when optional, a value that is entered is still validated.
* Added: Persian and Arabic-Indic digits typed on a Persian keyboard are converted to ASCII in the mobile-number and National ID fields, in the browser and again on the server.
* Added: on a Persian-language site with the Iranian rules enabled, the registration form starts with Iran selected.
* Developer: the National ID is stored in the `sml_national_id` user meta key and removed on uninstall.
= 1.26.0 =
* Added: Spanish (es_ES) and Persian (fa_IR) translations covering the whole plugin — the login/register form, every notice and error, the verification / reset / welcome / Google-linked email templates, and the entire settings screen. Regional variants (es_MX, es_AR, fa_AF, …) fall back to the closest shipped translation, and a translation pack from translate.wordpress.org still takes precedence over the bundled files.
* Added: right-to-left layout for Persian on the front-end form, the settings screen and HTML emails. Email, phone, password and code fields stay left-to-right, as is standard.
* Added: country names in the registration phone selector and in the Allowed countries setting now follow the site language (uses PHP's intl extension when it is installed, otherwise English).
* Fixed: translations are now loaded before the settings screen is built, so its menu, tabs and field labels are translated on the first request instead of falling back to English.
* Fixed: the settings screen's built-in strings (unsaved-changes bar, "Settings saved", list editor buttons, dialog buttons) now use the plugin's own text domain and are translatable; they were previously hard-coded English or on a separate, never-loaded domain.
* Fixed: the default welcome email body contained literal `

` sequences instead of line breaks.
* Developer: `languages/smart-login.pot` is included, and `bin/i18n.py` (no gettext required) regenerates the template, merges new strings into each `.po`, and compiles `.mo` files.
= 1.25.0 =
* Fixed: a customer sent to a "Pay for Order" link (e.g. `/checkout/order-pay/123/?pay_for_order=true&key=...`) for an order tied to an account, while logged out, landed on the site home after logging in instead of back on that payment page. WooCommerce renders the login form directly on that same order-pay page rather than redirecting to it, so there was never a `redirect_to` for the form to carry — it now falls back to the current page's own URL whenever it's shown this way (on Pay for Order or on My Account visited directly), for both the password and the Google sign-in path.

= 1.24.2 =
* Fixed: on a site with page caching, a visitor sent from Cart/Checkout to the login page (or through the "Continue with Google" round trip, or a password-reset/verification link) could see a stale response — a `redirect_to` destination baked into a cached page from an earlier, unrelated visit, or a page that doesn't yet reflect a sign-in that just happened. These requests now send `DONOTCACHEPAGE` and no-cache headers, which WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, Breeze, Cache Enabler and most host-level caches all honour.
* This does not cover a CDN or reverse proxy (e.g. Cloudflare, Varnish) caching by URL ahead of WordPress, without regard to cookies or query string — see "Caching" in this readme.

= 1.24.1 =
* Fixed: signing up with Google for the first time created the account but did not sign the visitor in — they had to click "Continue with Google" a second time. The welcome email (and WooCommerce's own new-account email, fired during account creation) were sent before the login cookie was issued, so a slow or failing SMTP hop could stall or end the request in between. The session is now established first and the email sent afterwards, and third-party mail is suppressed during account creation exactly as the password registration flow already does it.

= 1.24.0 =
* Security: the Google sign-in state token is now tied to the browser that started the flow, via a short-lived HttpOnly / SameSite=Lax cookie that must match the stored token. Previously the token was only held server-side, so an attacker could start a sign-in, hand their own link to someone else, and silently sign that person's browser into the attacker's account.
* Security: accounts that can administer the site (manage_options / edit_users) can no longer sign in with Google unless an admin explicitly turns on the new "Allow Google sign-in for site administrators" setting. Google sign-in does not run WordPress's normal login checks, so any two-factor plugin hooked there is skipped — this stops that shortcut reaching an administrator account by default.
* Security: added the `sml_google_allow_login` filter so security plugins can refuse a Google sign-in, restoring the veto they would normally get from the standard login flow.
* Security: linking Google to an existing account is now a setting ("Link Google to existing accounts", on by default), and the account owner is emailed the first time it happens — linking means that account can be signed into without its WordPress password, so it is no longer silent. The new message is editable under Settings → Emails → "Google linked email".
* Security: added PKCE (S256) to the Google OAuth flow, and made the `email_verified` check strict rather than merely truthy — that one field is what licenses matching a Google identity to an existing account by email.
* Security: the debug log now uses an unguessable per-site filename and ships a `web.config` alongside its `.htaccess`. The previous fixed `debug.log` name was protected only by `.htaccess`, which nginx and IIS ignore — leaving recipient email addresses and diagnostics downloadable on those servers. The log also rotates at 2 MB instead of growing without limit, and Google token errors now log only Google's error code, never the whole response body.
* Security: the "Resend verification email" endpoint no longer answers differently while an account is inside its cooldown. That difference let the endpoint be used to confirm which user IDs exist and are unverified, which the uniform response was meant to prevent; the countdown the caller sees is unchanged.
* Added a "Keep Google sign-ins signed in" setting — Google sign-in previously always issued a 14-day persistent session, with no way to shorten it for shared or public computers.

= 1.23.0 =
* Added "Continue with Google" sign-in / sign-up (Settings → Social Login), off by default. A self-contained OAuth 2.0 module (`SML_Google_Auth`) with its own on/off toggle, Client ID / Secret fields, a one-click JSON-upload that reads a downloaded Google Cloud OAuth client file locally in the browser and fills both fields, and a copyable "Redirect URI" to register in the Google Cloud Console. Matches an existing account by verified email (linking it), or creates a new one — both are marked verified immediately, since Google already proved the email. Respects "Roles allowed to log in" and the registration/disposable-email settings for new accounts.

= 1.22.0 =
* Each email under Settings → Emails now has a "Preview email" button that renders that message exactly as a customer receives it — the full branded HTML with header, card, styled code/button and footer — using sample data, and including whatever you have typed in the body field before saving.

= 1.21.0 =
* The Users table is now interactive: an AJAX (admin-ajax) search box with no page reload, filter dropdowns for verification status, WooCommerce customer (has / no orders) and registration window (24h / 7d / 30d / 12mo), click-to-sort columns (name, email, registered, last login, resets, orders, spend), a numbered pager, and a live results count. The server returns the rendered rows/pager, so all escaping and formatting stay in PHP.

= 1.20.0 =
* The "Users" tab is a real table again — this time rendered server-side (no REST/JS, which is what failed to load before). Columns: name, email, phone, WooCommerce billing address, registered, last login, verification status, password-reset count, and — when WooCommerce is active — order count, lifetime spend and last-order date. Search by name / email / address / phone with paging; both use plain links so they work without JavaScript.

= 1.19.0 =
* The Dashboard now has a "Most password-reset requests" table — the accounts that have asked for a reset link the most, with the request count and when they last asked. Useful for spotting a confused customer or abuse. Each forgot-password submission for a real account is counted from now on (older history isn't backfilled).

= 1.18.2 =
* Dashboard polish: the sign-up chart's solid-black bars are now a soft indigo gradient sitting in a light column track, with a baseline and no more clipped value label on the tallest bar. The KPI cards get a light background, a thin colour accent on top, and softer (not pure-black) numbers.

= 1.18.1 =
* A completed password reset now runs the full verification-complete path (clears any pending code/link row and fires the `sml_user_verified` hook), not just the meta flag — using a single-use link mailed to the account is proof of inbox ownership, same as the code/link flow. The account has been marked verified this way since 1.7.0; this only makes it consistent with the code path.

= 1.18.0 =
* User management moved to the native WordPress Users screen. It now shows "Verified" (Verified / Pending / Legacy), "Phone", "Last login" and "Registered" columns, with sortable Last login / Registered and Verified / Pending / Legacy filter links above the list. The plugin's own "Users" tab is now a shortcut to that screen; its bespoke REST-backed table (which wasn't loading on some sites) was removed.

= 1.17.2 =
* Added a "Settings" link to the plugin's row on Plugins → Installed Plugins.

= 1.17.1 =
* "Pre-existing unverified accounts" (Settings → Verification) gained a third choice, "No verification needed — log them straight in", which is now the default: accounts that predate the plugin are left completely alone and only new registrations are ever asked to verify. The "reminder email" and "skippable verification screen" options are still available.

= 1.17.0 =
* Expanded the Dashboard tab: verification breakdown cards (Verified / Pending / Legacy with percentages), a "New sign-ups" panel with 24-hour / 7-day / 30-day counts, a "Logins (24h)" figure, a total on the 6-month sign-up chart, and side-by-side "Recent sign-ups" and "Recent logins" tables that now also show phone and a three-state status.

= 1.16.0 =
* Added a "Users" tab (Settings → Users). Paged, searchable list of every account showing name, email, phone, WooCommerce billing address, sign-up date, last login, and verification status (Verified / Pending / Legacy). Search matches name, email, address and phone.

= 1.15.0 =
* Added a "Pre-existing unverified accounts" option (Settings → Verification → "Access before verification"). "Show a verification screen they can skip" drops these users onto the code-entry screen after login, with a "Not now" button that lets them continue to their destination (cart, checkout, account). Default stays "Send a reminder email only". These accounts are still never blocked.
* Fixed: a pre-existing unverified account was tagged with the verification meta on its first login, which then made a later login treat it as a real Smart Login registration and apply the "block until verified" policy. It now stays classified as pre-existing until it actually verifies.

= 1.14.1 =
* Fixed: on WooCommerce sites the password-reset link (pointed at /my-account/) was hijacked by WooCommerce's own lost-password handling — it grabbed the `key` / `login` query args, set a cookie and bounced to /my-account/lost-password/?show-reset-form=true with no form shown. The reset link now uses `sml_key` / `sml_login`, which WooCommerce ignores, so the Smart Login "Set a New Password" panel opens directly. Older links (bare `key` / `login`) still work on non-WooCommerce pages.

= 1.14.0 =
* Added "Import / export settings" under Settings → Advanced. Export downloads every setting as a JSON file (bot-protection secret keys are left out, so the file is safe to share for review); Import accepts a pasted or uploaded JSON, applies only recognised keys, and keeps any secret key already stored.

= 1.13.3 =
* Links in the plugin's emails (the verify / reset button, the plain-text URL fallback, and any links in the admin-authored body or footer text) now open in a new tab.

= 1.13.2 =
* The front-end form no longer follows the operating system's dark-mode setting — it now always renders on a light (white) card. Removed the dark colour scheme; `color-scheme: light` also keeps the country dropdown, autofill hints and scrollbars light on dark-mode devices.

= 1.13.1 =
* Fixed: reset / verification links still landed on the home page on sites that use the WooCommerce "Replace My Account login form" option without a separate shortcode page. When that option is on, links now point at the My Account page, which renders the Smart Login form for logged-out visitors.

= 1.13.0 =
* Fixed: the password-reset link opened the site home page instead of the reset form when the shortcode wasn't on the home page. Reset and email-verification links now point at the page that actually holds `[smart_login_form]`.
* The "Login page" setting moved from Settings → WooCommerce to Settings → General → "Shortcode & form page", since it now also drives where reset / verification links land — not just the Cart/Checkout gate. The saved value carries over.
* If no Login page is set, the plugin now auto-detects the page containing the shortcode (cached for a day; refreshed when settings or a page are saved) and falls back to the home page only if it can't find one.

= 1.12.1 =
* When Cloudflare Turnstile is the selected provider, each form's submit button is now disabled until the Turnstile challenge has passed — an account, login, or password request can't be sent before verification. The button re-locks if the token expires or a submit fails, and unlocks again once a fresh token is issued.

= 1.12.0 =
* Bot protection now covers every form. The selected provider (Google reCAPTCHA v3 / Cloudflare Turnstile) is verified on the login, registration, forgot-password and reset-password submissions — previously only registration was checked.
* The Cloudflare Turnstile widget now renders just above each form's submit button instead of at the very top of the card.
* Fixed: "Bot verification failed. Please try again." after a first submit that failed for another reason (e.g. a rejected email). Turnstile tokens are single-use; the widget is now reset after any failed submit so the retry gets a fresh token, and the token is read live from the widget rather than a cached copy.
* Turnstile is now rendered explicitly, one widget per visible panel, so switching tabs no longer leaves stale or duplicate challenges on the page.

= 1.11.2 =
* Theme compatibility: the verification-code digit boxes now hold their own square shape, background and font size instead of picking up a host theme's generic `input[type=text]` styling (which was rendering them as tall grey pills on some themes).

= 1.11.1 =
* Theme compatibility: every visible form field now carries an `.sml-input` class, and the stylesheet re-asserts the plugin's own field colours/shape for the properties host themes commonly override with generic `input[type=...]` / `.wd select` rules.
* Fixed: Chrome autofill made fields adopt the host theme's colours (via its `input:-webkit-autofill` rules). Autofilled fields now use the plugin's own background and text colour, matching a typed value.
* Fixed: the button in every plugin email was always near-black. It now uses the configured button colours (Settings → General → "Button appearance"), matching the front-end form.

= 1.11.0 =
* Fixed: the password-reset email's button read "Verify Email" — it now reads "Reset Password". The button label is set per email type rather than hard-coded.
* Fixed: after logging in, verifying an email, or resetting a password with no specific destination requested, users were always dropped on the site home page. Added a "Redirect after login" page setting (Settings → General) — point it at your My Account page, for example. Requests that already carry a destination (Cart/Checkout gating, etc.) are unchanged.
* Added: "Branding & footer" section under Settings → Emails — an overridable site name shown in the email header/footer (blank = WordPress site title) and an optional free-text footer block for company name, address, or support contact. {site_name} is available in the footer text.

= 1.10.0 =
* Security: registration now enforces the same 8-character minimum password length that the reset flow already required — the form gates Cart and Checkout, so a one-character password there was a real account-takeover path.
* Security: the bot-protection secret key is no longer returned in plaintext by the settings REST endpoint. The read path now returns the same "unchanged" placeholder the save path already used, so an untouched round-trip still leaves the stored value alone.
* Security: added IP-scoped rate limiting on top of the existing per-account cooldowns — 5 verification-email resends per 10 minutes, and 5 password-reset-link requests per 15 minutes, per client IP. Blunts email-bombing and reset-link volume abuse aimed at arbitrary accounts.
* Security: the "Resend verification email" endpoint is now enumeration-safe. A missing account, an already-verified account, and a genuine resend all return the same response; only a real, still-unverified account triggers another email.
* Security: "Roles allowed to log in" is now enforced on the email-verification and password-reset sign-in paths too, not only the login form. The verification or password change still completes; the session is just not established for a disallowed role.
* Security: the "Default role for new users" setting no longer lists roles that can administer the site (manage_options / edit_users), and registration falls back to Subscriber if a privileged role is somehow still stored — closing a self-registration privilege-escalation footgun.
* Docs: clarified that the honeypot time-trap is a minor deterrent only (recommend a bot-protection provider for public sites), and that lockout / rate limiting depend on REMOTE_ADDR being the real client IP behind a proxy or CDN. X-Forwarded-For is deliberately not trusted.
* Note: distributed (IP-rotating) credential stuffing against a single username is still best handled at the edge (WAF / Cloudflare / fail2ban); an IP-independent per-username lockout was considered but not added, since it would let an attacker lock a known user out on purpose.

= 1.7.1 =
* A login attempt with correct credentials but an unverified email now drops the user straight onto the verify-code screen (with a fresh code just sent) instead of showing an error and leaving them on the login form. Removed the now-unused inline "Resend verification email" prompt this replaces.

= 1.7.0 =
* Added a fully branded Forgot Password / Reset Password flow, replacing the previous redirect to wp-login.php: "Forgot password?" now opens an in-form panel to request a reset link, and the emailed link opens a matching "Set a New Password" panel — same card, same styling as the rest of the form. Built on WordPress's own reset-key primitives (`get_password_reset_key()`, `check_password_reset_key()`, `reset_password()`), not custom crypto.
* The reset email is admin-editable under Settings → Emails → "Password reset email", using the same {user}/{site_name}/{link} placeholders and branded button rendering as the other emails.
* Successfully resetting a password via the emailed link now also marks the account's email as verified, if it wasn't already — using a single-use link mailed to the account's own address is the same proof of ownership the code/link verification flow exists to establish.

= 1.6.1 =
* Increased spacing between the floated label and the field value once a field is focused or filled — they were rendering only ~2px apart.

= 1.9.1 =
* The "Allowed countries" and "Roles allowed to log in" admin fields are now a searchable multi-select dropdown (type to filter, click to check/uncheck, selected items shown as removable chips) instead of a plain ctrl/cmd-click list box — much easier to use with ~195 countries.

= 1.9.0 =
* Added a "Roles allowed to log in" setting (Settings → Security → Login access): a multi-select of WordPress/WooCommerce user roles permitted to log in through the [smart_login_form] form. Leave empty (default) to allow every role. A user whose role isn't selected — e.g. blocking Administrators while only allowing Customer — is signed back out immediately with a clear on-screen message. This only affects the Smart Login form, not wp-login.php.

= 1.8.0 =
* Added optional login requirement for Cart and Checkout (Settings → WooCommerce): a visitor who isn't logged in is redirected to a configured login page and sent back to the exact page they wanted (Cart or Checkout) once they log in or verify their email — including through the verify-link-in-email path, not just the in-page code entry. Enable/disable independently per page; if no login page is configured, this protection does nothing rather than risk locking visitors out.
* Added disposable/temporary email blocking (Settings → General): registration is rejected with a clear message when the email's domain matches an admin-editable list of disposable domains, seeded with a starter list of common throwaway-email providers. Toggle on/off independently.
* The "Allowed countries for registration" setting is now a true multi-select list box (previously a checkbox grid) and now covers essentially every country, not just ~27. Default-enabled countries (United States, Canada, Western Europe) are unchanged.
* The mobile-number country selector's flag now displays for every country: hand-drawn SVG flags for the original ~27 countries, and a neutral ISO-code badge (rather than a guessed/inaccurate flag design) for the rest.
* Added mobile number validation and live formatting based on the selected country: the maximum digit length is derived from the country's dial code (per ITU-T E.164), and the number is grouped into readable digit clusters as it's typed.
* Confirmed front-end and admin CSS/JS continue to load only on the pages that actually use them — the shortcode's assets only enqueue when `[smart_login_form]` renders, and the admin UI kit's assets only enqueue on the Smart Login settings screen — no site-wide asset loading.

= 1.6.0 =
* Added a Dashboard tab (Settings → Dashboard, now the default landing tab): All Users and Verified Email KPI cards, a sign-ups-per-month chart for the last 6 months, and a recent-logins table (name, email, verified status, last login).
* Pre-existing accounts (created before this plugin was active) are never blocked from logging in for being unverified — only accounts actually registered through Smart Login are subject to the "Block login until verified" policy. A pre-existing unverified user instead gets a verification email automatically after a successful login (at most once per day), with an on-screen notice telling them so.
* Login now records a last-login timestamp for every user (any login path, not just this plugin's form), powering the new dashboard table.

= 1.5.0 =
* Added "Button background color" and "Button text color" settings (Settings → General) — controls the primary button (Log In, Create Account, Verify) across the whole form; secondary buttons and links are unaffected.

= 1.4.0 =
* Redesigned every email (verification, resend, welcome) as a proper branded HTML message — a card with the site name in the header, the verification code shown as a large letter-spaced badge, the verify link shown as a real button (with the plain URL underneath as a fallback), and an "automated message" footer — instead of plain text with raw placeholders.
* Subject/body settings are unchanged (still plain text with {code}/{link}/{user}/{site_name}/{expiry_minutes} placeholders, still editable under Settings → Emails) — only the rendering improved, so existing customizations keep working.

= 1.3.0 =
* Added a "Send test email" diagnostic under Settings → Emails, and always-on logging of any failed `wp_mail()` call site-wide (not just this plugin's own sends) — use this to tell a Smart Login bug apart from a broken SMTP setup (e.g. WP Mail SMTP misconfiguration).
* Added an "Allowed countries for registration" setting (Settings → General): admin-selectable per-country checklist controlling which countries appear in the mobile-number country selector, enforced server-side on registration too. United States, Canada, and Western Europe are enabled by default.
* The mobile-number country selector now shows a real SVG flag next to the dial code (previously an emoji, which doesn't render as an actual flag on every OS).
* On narrow/mobile screens, the country selector and the phone number now stack onto separate lines instead of being squeezed onto one, and the number field has a single clean placeholder.
* Fixed a CSS specificity bug where the phone-number field's country selector and number input could render stacked instead of side by side, and could render taller than every other field.

= 1.2.0 =
* Redesigned every text field as a Material Design floating label: the label sits inside the field as a placeholder at rest, then floats to a small caption above the field on focus or once filled.
* Made the whole form noticeably more compact — smaller fields, tighter spacing, smaller headings.
* Hardened the field/label CSS with high-specificity, `!important`-backed rules so the plugin's styles reliably win against themes that style `input`/`select`/`label` broadly.

= 1.1.2 =
* Fixed WooCommerce (or a theme) sending its own "Welcome to {site}" new-account email immediately on registration, ahead of and independent from this plugin's own verification-gated welcome email. Registration now suppresses any mail fired during account creation itself; the plugin's own verification email still sends immediately after, and its welcome email still sends only once the code/link is confirmed.

= 1.1.1 =
* Fixed "Could not save — please try again." on the settings page: the REST route the Save button posts to was only ever registered while viewing wp-admin, but the save request itself is a separate REST API request (not an admin request), so the route was never actually available and every save failed.

= 1.1.0 =
* Redesigned the registration form: First/Last name, Email, Mobile number (with country dial-code selector), Password — username is now auto-generated instead of collected.
* Redesigned the front-end card: square-cornered, boxed labels-inside-fields layout, two-line headings, "Forgot password?" link (via WordPress's native lost-password screen), and a hover-lift animation on all buttons.
* Redesigned the verify step: one input box per digit (auto-advance, backspace, full-code paste), and its intro text is now editable from Settings → Verification.
* Added `?action=register` URL support so the registration form is directly linkable/bookmarkable, not only reachable via the in-page switch link.
* Changed the default resend cooldown from 60 to 120 seconds (still configurable).
* Stored the mobile number as user meta (`sml_phone`).

= 1.0.0 =
* Initial release: settings framework, verification core (code + link), registration and login handlers with lockout, honeypot + reCAPTCHA v3/Turnstile bot protection, email templating, shortcode front end, and optional WooCommerce My Account integration.
