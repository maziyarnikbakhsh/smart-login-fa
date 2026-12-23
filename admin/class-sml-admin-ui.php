<?php
/**
 * Frame of the settings page: menu entry, assets, settings storage, the REST
 * save endpoint and the rendering of sections, cards and basic field types.
 *
 * SML_Admin_Page describes the sections as arrays; this class prints them with
 * the Smart Nik UI kit (admin/assets/slui-*).
 *
 * Section array: title, desc and either 'cards' or 'tabs' (id => array( title, desc, cards )).
 * Card array: heading, desc, fields, optional 'show' (method name; the card is
 * printed only when it returns true, but its fields can always be saved),
 * 'bare' (print the fields without a card around them) and dep / dep_value.
 * Field types here: toggle, text, password, number, select, list, html. An
 * html field names a method in 'cb', called only while the page is printed.
 *
 * @package Smart_Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SML_Admin_UI {

	/** @var array */
	protected $cfg;

	/** @var string Hook suffix of the settings page. */
	protected $hook = '';

	public function __construct( array $cfg ) {
		$this->cfg = wp_parse_args(
			$cfg,
			array(
				'slug'        => '',
				'menu_title'  => '',
				'page_title'  => '',
				'brand'       => '',
				'version'     => '',
				'capability'  => 'manage_options',
				'menu_icon'   => 'dashicons-admin-generic',
				'position'    => 81,
				'assets_url'  => '',
				'option_name' => '',
				'defaults'    => array(),
				'rest_ns'     => '',
				'nav'         => array(),
				'sections'    => array(),
			)
		);

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
	}

	/* ── settings storage ────────────────────────────────────────────── */

	public function get_all() {
		$saved = get_option( $this->cfg['option_name'], array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $this->cfg['defaults'] );
	}

	/* ── menu + assets ───────────────────────────────────────────────── */

	public function register_menu() {
		$this->hook = add_menu_page(
			$this->cfg['page_title'],
			$this->cfg['menu_title'],
			$this->cfg['capability'],
			$this->cfg['slug'],
			array( $this, 'render' ),
			$this->cfg['menu_icon'],
			$this->cfg['position']
		);
	}

	/** @param string $hook Hook suffix of the current screen. */
	public function enqueue( $hook ) {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}

		$url = $this->cfg['assets_url'];
		$ver = $this->cfg['version'];

		wp_enqueue_style( 'slui-ui', $url . 'slui-ui.css', array( 'forms' ), $ver );
		wp_enqueue_style( 'slui-brand', $url . 'slui-brand.css', array( 'slui-ui' ), $ver );
		wp_enqueue_style( 'slui-rail', $url . 'slui-rail.css', array( 'slui-brand' ), $ver );
		wp_enqueue_style( 'sml-admin', $url . 'sml-admin.css', array( 'slui-rail' ), $ver );

		// The page script runs first: it resolves old address hashes before the
		// kit opens the section the address names.
		wp_enqueue_script( 'sml-admin', $url . 'sml-admin.js', array(), $ver, true );
		wp_enqueue_script( 'slui-ui', $url . 'slui-ui.js', array( 'sml-admin' ), $ver, true );
		wp_enqueue_script( 'slui-rail', $url . 'slui-rail.js', array( 'slui-ui' ), $ver, true );

		wp_add_inline_script(
			'sml-admin',
			'window.SML_ADMIN = ' . wp_json_encode( $this->script_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';'
				. 'window.sluiL10n = ' . wp_json_encode( $this->kit_strings(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/** @return array Data the page script needs. */
	protected function script_data() {
		return array(
			'restUrl'   => esc_url_raw( rest_url( $this->cfg['rest_ns'] ) ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'i18n'      => array(
				'unsavedOne'  => __( 'You have 1 unsaved change.', 'smart-login' ),
				/* translators: %d: number of unsaved changes */
				'unsavedMany' => __( 'You have %d unsaved changes.', 'smart-login' ),
				'saved'       => __( 'Settings saved.', 'smart-login' ),
				'saveFailed'  => __( 'Could not save — please try again.', 'smart-login' ),
				'discarded'   => __( 'Changes discarded.', 'smart-login' ),
			),
		);
	}

	/** @return string[] Strings of the kit components used on this page. */
	protected function kit_strings() {
		return array(
			'placeholder' => __( 'Select…', 'smart-login' ),
			'noOptions'   => __( 'No matches.', 'smart-login' ),
			/* translators: %s: name of the item that is taken out of the list */
			'remove'      => __( 'Remove %s', 'smart-login' ),
			'selectAll'   => __( 'Select all', 'smart-login' ),
			'clear'       => __( 'Clear', 'smart-login' ),
		);
	}

	/* ── REST ────────────────────────────────────────────────────────── */

	public function register_rest() {
		register_rest_route(
			$this->cfg['rest_ns'],
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'rest_get' ),
					'permission_callback' => array( $this, 'rest_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_save' ),
					'permission_callback' => array( $this, 'rest_permission' ),
				),
			)
		);
	}

	public function rest_permission() {
		return current_user_can( $this->cfg['capability'] );
	}

	protected function sanitize( $value, array $field ) {
		switch ( $field['type'] ) {
			case 'toggle':
				return (int) $value === 1 || '1' === $value ? 1 : 0;
			case 'number':
				$n = (int) $value;
				if ( isset( $field['min'] ) ) {
					$n = max( (int) $field['min'], $n );
				}
				if ( isset( $field['max'] ) ) {
					$n = min( (int) $field['max'], $n );
				}
				return $n;
			case 'select':
				$allowed = array_keys( (array) $field['options'] );
				return in_array( $value, $allowed, true ) ? $value : reset( $allowed );
			case 'list':
				$lines = array_filter( array_map( 'trim', preg_split( '/\R/', (string) $value ) ) );
				return implode( "\n", array_map( 'sanitize_text_field', $lines ) );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/** Every card of the page, whichever section or inner tab it is in. */
	protected function cards() {
		$out = array();
		foreach ( $this->cfg['sections'] as $section ) {
			$groups = isset( $section['tabs'] ) ? $section['tabs'] : array( $section );
			foreach ( $groups as $group ) {
				$out = array_merge( $out, $group['cards'] );
			}
		}
		return $out;
	}

	/** Flat map of field name => field config, across every section. */
	protected function field_index() {
		$out = array();
		foreach ( $this->cards() as $card ) {
			foreach ( $card['fields'] as $field ) {
				if ( ! empty( $field['name'] ) ) {
					$out[ $field['name'] ] = wp_parse_args( $field, array( 'type' => 'text' ) );
				}
			}
		}
		return $out;
	}

	/* ── page frame ──────────────────────────────────────────────────── */

	/** Icons as inner SVG markup (24 x 24, stroked). */
	const ICONS = array(
		'dashboard' => '<path d="M4 4h7v9H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 15h7v5H4z"/>',
		'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.500 20c0-3.600 2.900-6 6.500-6s6.500 2.400 6.500 6M16 4.800a3.500 3.500 0 0 1 0 6.400M18 14.500c2.200.8 3.500 2.800 3.500 5.500"/>',
		'form'      => '<path d="M14 4h5v16h-5M4 12h11M11 8l4 4-4 4"/>',
		'brush'     => '<path d="M20 4 10 14M9 13.500c-3 0-3.500 2-3.500 3.500S4.500 19.500 3 20c1.500 1 7.500 1.500 8.500-3 .2-1.200-.5-2.500-2.500-3.500z"/>',
		'code'      => '<path d="M4 5h16v11H11l-4 4v-4H4zM8 10.500h.01M12 10.500h.01M16 10.500h.01"/>',
		'mail'      => '<path d="M3 5h18v14H3zM3 7l9 6 9-6"/>',
		'shield'    => '<path d="M12 3l8 3v6c0 4.500-3.200 7.800-8 9-4.800-1.200-8-4.500-8-9V6zM9 12l2 2 4-4"/>',
		'list'      => '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
		'sliders'   => '<path d="M4 7h8M18 7h2M4 17h2M12 17h8"/><circle cx="15" cy="7" r="3"/><circle cx="9" cy="17" r="3"/>',
		'ok'        => '<circle cx="12" cy="12" r="9"/><path d="m8 12.500 2.500 2.500L16 9.500"/>',
		'warn'      => '<path d="M12 4 3 20h18zM12 10v4M12 17h.01"/>',
		'plug'      => '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4"/>',
		'copy'      => '<path d="M9 9h11v11H9zM5 15H4V4h11v1"/>',
		'eye'       => '<path d="M2 12s3.500-6.500 10-6.500S22 12 22 12s-3.500 6.500-10 6.500S2 12 2 12z"/><circle cx="12" cy="12" r="2.800"/>',
		'search'    => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.500-3.500"/>',
		'close'     => '<path d="m6 6 12 12M18 6 6 18"/>',
		'menu'      => '<path d="M4 6h16M4 12h16M4 18h16"/>',
		'chevron'   => '<path d="m15 6-6 6 6 6"/>',
		'moon'      => '<path d="M21 12.800A9 9 0 1 1 11.200 3a7 7 0 0 0 9.800 9.800z"/>',
	);

	/** @return string Fixed markup, safe to print. */
	public static function icon( $name, $class = '' ) {
		return '<svg class="slui-icon' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS[ $name ] . '</svg>';
	}

	public function render() {
		if ( ! current_user_can( $this->cfg['capability'] ) ) {
			return;
		}
		$s = $this->get_all();
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() returns fixed markup.
		?>
<div class="wrap slui-wrap">
<hr class="wp-header-end">
<div class="slui" data-scheme="light" data-layout="rail">
	<div class="slui-app">
		<aside class="slui-sidebar" id="slui-rail">
			<div class="slui-brand">
				<span class="slui-brand__logo" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 11h14v9H5zM8 11V8a4 4 0 0 1 8 0v3M12 14.500v2"/></svg></span>
				<div class="slui-brand__text">
					<h1 class="slui-brand__name"><bdi><?php echo esc_html( $this->cfg['brand'] ); ?></bdi> <span class="slui-badge slui-badge--primary slui-badge--plain slui-version">v<?php echo esc_html( $this->cfg['version'] ); ?></span></h1>
					<p class="slui-brand__by"><?php esc_html_e( 'Developer:', 'smart-login' ); ?> <a href="https://nik.marketing" target="_blank" rel="noopener">nik.marketing</a></p>
				</div>
			</div>
			<button type="button" class="slui-drawer__close" data-slui-nav-close aria-label="<?php esc_attr_e( 'Close menu', 'smart-login' ); ?>"><?php echo self::icon( 'close' ); ?></button>
			<div class="slui-rail__search"><?php echo self::icon( 'search' ); ?><input type="search" data-slui-nav-search aria-label="<?php esc_attr_e( 'Search sections', 'smart-login' ); ?>" placeholder="<?php esc_attr_e( 'Search sections', 'smart-login' ); ?>"></div>
			<nav class="slui-sidenav" data-slui-tabs data-slui-hash aria-label="<?php esc_attr_e( 'Plugin sections', 'smart-login' ); ?>"><?php $this->render_nav(); ?></nav>
			<p class="slui-rail__none" data-slui-nav-none role="status" hidden><?php esc_html_e( 'No section has this name.', 'smart-login' ); ?></p>
		</aside>
		<div class="slui-scrim"></div>
		<div class="slui-app__content">
			<header class="slui-appbar">
				<button type="button" class="slui-menubtn" data-slui-nav-open aria-controls="slui-rail" aria-expanded="false" aria-label="<?php esc_attr_e( 'Open menu', 'smart-login' ); ?>"><?php echo self::icon( 'menu' ); ?></button>
				<div class="slui-crumbs"><span><bdi><?php echo esc_html( $this->cfg['brand'] ); ?></bdi></span><?php echo self::icon( 'chevron' ); ?><strong data-slui-crumb></strong></div>
				<div class="slui-appbar__actions">
					<?php do_action( 'apx_topbar_' . $this->cfg['slug'] ); ?>
					<?php $this->render_appbar(); ?>
					<button type="button" class="slui-btn slui-btn--icon" data-slui-scheme-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Dark mode', 'smart-login' ); ?>"><?php echo self::icon( 'moon' ); ?></button>
				</div>
			</header>
			<?php foreach ( $this->cfg['sections'] as $id => $section ) : ?>
				<section class="slui-tabpanel" id="<?php echo esc_attr( $id ); ?>" tabindex="-1"<?php echo array_key_first( $this->cfg['sections'] ) === $id ? '' : ' hidden'; ?>>
					<div class="slui-page-head"><div class="slui-page-head__text"><h2><?php echo esc_html( $section['title'] ); ?></h2><?php echo empty( $section['desc'] ) ? '' : '<p>' . esc_html( $section['desc'] ) . '</p>'; ?></div></div>
					<?php
					if ( isset( $section['tabs'] ) ) {
						$this->render_tabs( $section, $s );
					} else {
						$this->render_cards( $section['cards'], $s );
					}
					?>
				</section>
			<?php endforeach; ?>
			<div class="slui-savebar" id="sml-savebar" role="region" aria-label="<?php esc_attr_e( 'Unsaved changes', 'smart-login' ); ?>" hidden>
				<span class="slui-savebar__text" aria-live="polite"></span>
				<button type="button" class="slui-btn slui-btn--ghost" data-sml-discard><?php esc_html_e( 'Discard', 'smart-login' ); ?></button>
				<button type="button" class="slui-btn slui-btn--primary" data-sml-save><?php esc_html_e( 'Save changes', 'smart-login' ); ?></button>
			</div>
		</div>
	</div>
	<?php $this->render_dialogs(); ?>
</div>
</div>
		<?php
		// phpcs:enable
	}

	protected function render_nav() {
		foreach ( $this->cfg['nav'] as $item ) {
			$item += array( 'group' => '', 'hint' => '', 'words' => '', 'end' => false );
			if ( '' !== $item['group'] ) {
				echo '<div class="slui-sidenav__group" role="presentation">' . esc_html( $item['group'] ) . '</div>';
			}

			$button = sprintf(
				'<button type="button" class="slui-sidenav__item" id="nav-%1$s" aria-controls="%1$s"%2$s>%3$s<span class="slui-sidenav__text"><span>%4$s</span>%5$s</span></button>',
				esc_attr( $item['key'] ),
				$item['end'] ? '' : ' data-words="' . esc_attr( $item['words'] ) . '"',
				self::icon( $item['icon'] ),
				esc_html( $item['label'] ),
				'' !== $item['hint'] ? '<small>' . esc_html( $item['hint'] ) . '</small>' : ''
			);

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo $item['end'] ? '<div class="slui-sidenav__end" role="presentation" data-words="' . esc_attr( $item['words'] ) . '">' . $button . '</div>' : $button;
		}
	}

	/** Extra items of the top bar. */
	protected function render_appbar() {}

	/** Dialogs, printed once after the page content. */
	protected function render_dialogs() {}

	protected function render_tabs( array $section, array $s ) {
		$first = array_key_first( $section['tabs'] );

		echo '<div class="slui-tabs" data-slui-tabs aria-label="' . esc_attr( $section['title'] ) . '">';
		foreach ( $section['tabs'] as $id => $tab ) {
			echo '<button type="button" class="slui-tab" aria-controls="' . esc_attr( $id ) . '">' . esc_html( $tab['title'] ) . '</button>';
		}
		echo '</div>';

		foreach ( $section['tabs'] as $id => $tab ) {
			echo '<div class="slui-tabpanel" id="' . esc_attr( $id ) . '"' . ( $first === $id ? '' : ' hidden' ) . '>';
			if ( ! empty( $tab['desc'] ) ) {
				echo '<p class="sml-lead">' . esc_html( $tab['desc'] ) . '</p>';
			}
			$this->render_cards( $tab['cards'], $s );
			echo '</div>';
		}
	}

	protected function render_cards( array $cards, array $s ) {
		foreach ( $cards as $card ) {
			if ( ! empty( $card['show'] ) && ! $this->{$card['show']}() ) {
				continue;
			}

			if ( empty( $card['bare'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in dep_attrs().
				echo '<section class="slui-card"' . self::dep_attrs( $card ) . '><div class="slui-card__head"><div><h3>' . esc_html( $card['heading'] ) . '</h3>';
				if ( ! empty( $card['desc'] ) ) {
					echo '<p>' . wp_kses_post( $card['desc'] ) . '</p>';
				}
				echo '</div></div><div class="slui-card__body">';
			}

			foreach ( $card['fields'] as $field ) {
				$this->render_field( wp_parse_args( $field, array( 'type' => 'text', 'name' => '', 'label' => '', 'desc' => '' ) ), $s );
			}

			if ( empty( $card['bare'] ) ) {
				echo '</div></section>';
			}
		}
	}

	/* ── fields ──────────────────────────────────────────────────────── */

	/**
	 * Attributes that show a row only while its master field (a toggle or a
	 * select) is on / has one of the listed values.
	 *
	 * @param array $f Field config.
	 * @return string Escaped.
	 */
	protected static function dep_attrs( array $f ) {
		if ( empty( $f['dep'] ) ) {
			return '';
		}

		return ' data-sml-dep="' . esc_attr( $f['dep'] ) . '"'
			. ( empty( $f['dep_value'] ) ? '' : ' data-sml-dep-value="' . esc_attr( $f['dep_value'] ) . '"' );
	}

	/** Attributes every saved input carries. Escaped. */
	protected static function field_attrs( array $f ) {
		return ' data-sml-field'
			. ( empty( $f['dep_master'] ) ? '' : ' data-sml-master="' . esc_attr( $f['dep_master'] ) . '"' )
			. ( '' === $f['desc'] ? '' : ' aria-describedby="' . esc_attr( $f['name'] ) . '-help"' );
	}

	/** Opens a settings row: label on one side, control on the other. */
	protected static function row_open( array $f, $for = '' ) {
		$for = '' !== $for ? $for : $f['name'];

		echo '<div class="slui-field slui-field--row"' . self::dep_attrs( $f ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '' !== $for
			? '<label class="slui-label" for="' . esc_attr( $for ) . '">' . esc_html( $f['label'] ) . '</label>'
			: '<span class="slui-label">' . esc_html( $f['label'] ) . '</span>';
		echo '<div class="slui-control">';
	}

	/** Prints the help text and closes the row. */
	protected static function row_close( array $f ) {
		if ( ! empty( $f['desc'] ) ) {
			echo '<p class="slui-help"' . ( empty( $f['name'] ) ? '' : ' id="' . esc_attr( $f['name'] ) . '-help"' ) . '>' . wp_kses_post( $f['desc'] ) . '</p>';
		}
		echo '</div></div>';
	}

	protected function render_field( array $f, array $s ) {
		$name = $f['name'];
		$val  = isset( $s[ $name ] ) ? $s[ $name ] : '';
		$data = self::field_attrs( $f );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $data is escaped in field_attrs(); callbacks escape their own output.

		switch ( $f['type'] ) {

			case 'html':
				$args = isset( $f['args'] ) ? $f['args'] : array();
				echo $this->{$f['cb']}( ...$args );
				break;

			case 'toggle':
				printf(
					'<div class="slui-switch-row"%1$s><label for="%2$s"><strong>%3$s</strong>%4$s</label><input type="checkbox" role="switch" class="slui-switch" id="%2$s" name="%2$s" value="1"%5$s%6$s></div>',
					self::dep_attrs( $f ),
					esc_attr( $name ),
					esc_html( $f['label'] ),
					'' !== $f['desc'] ? '<span class="slui-help" id="' . esc_attr( $name ) . '-help">' . wp_kses_post( $f['desc'] ) . '</span>' : '',
					checked( 1, (int) $val, false ),
					$data
				);
				break;

			case 'select':
				self::row_open( $f );
				echo '<select class="slui-select" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"' . $data . '>';
				foreach ( (array) $f['options'] as $key => $label ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( $val, $key, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				self::row_close( $f );
				break;

			case 'list':
				self::row_open( $f );
				printf(
					'<textarea class="slui-textarea slui-ltr" dir="ltr" id="%1$s" name="%1$s" rows="7" spellcheck="false" placeholder="%2$s"%3$s>%4$s</textarea>',
					esc_attr( $name ),
					esc_attr( isset( $f['placeholder'] ) ? $f['placeholder'] : '' ),
					$data,
					esc_textarea( $val )
				);
				self::row_close( $f );
				break;

			default: // text, password, number.
				self::row_open( $f );
				printf(
					'<input type="%1$s" class="slui-input%2$s" id="%3$s" name="%3$s" value="%4$s"%5$s%6$s%7$s%8$s>',
					esc_attr( $f['type'] ),
					'number' === $f['type'] ? ' slui-input--sm' : ( empty( $f['ltr'] ) ? '' : ' slui-ltr' ),
					esc_attr( $name ),
					esc_attr( $val ),
					isset( $f['min'] ) ? ' min="' . esc_attr( $f['min'] ) . '"' : '',
					isset( $f['max'] ) ? ' max="' . esc_attr( $f['max'] ) . '"' : '',
					empty( $f['ltr'] ) ? '' : ' dir="ltr"',
					$data
				);
				self::row_close( $f );
		}
		// phpcs:enable
	}
}
