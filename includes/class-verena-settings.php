<?php
/**
 * The plugin's settings: one option, `verena_settings`.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's settings.
 */
class Verena_Settings {

	const OPTION = 'verena_settings';

	const PRODUCTION_API = 'https://verena.se';

	/**
	 * The forms that can be turned on and off here, with their names. CF7 and WPForms forms opt in per form
	 * instead, with the [verena] tag and the Verena field.
	 *
	 * @return array<string, string>
	 */
	public static function forms() {
		return array(
			'wp_login'         => __( 'WordPress login', 'verena-presence' ),
			'wp_register'      => __( 'WordPress registration', 'verena-presence' ),
			'wp_lostpassword'  => __( 'WordPress lost password', 'verena-presence' ),
			'wp_comments'      => __( 'Comments', 'verena-presence' ),
			'woo_checkout'     => __( 'WooCommerce checkout', 'verena-presence' ),
			'woo_login'        => __( 'WooCommerce My Account login', 'verena-presence' ),
			'woo_register'     => __( 'WooCommerce My Account registration', 'verena-presence' ),
			'woo_lostpassword' => __( 'WooCommerce lost password', 'verena-presence' ),
		);
	}

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'site_key'       => '',
			'secret_key'     => '',
			'key_id'         => '',
			'theme'          => 'auto',
			'forms'          => array( 'wp_register', 'wp_lostpassword', 'wp_comments', 'woo_register' ),
			'skip_logged_in' => true,
			'drafts'         => true,
			'drafts_ttl'     => 15,
			'drafts_skip'    => '',
			'fail_open'      => false,
		);
	}

	/**
	 * Field names the site owner never wants saved in a draft: the setting's lines, in lower case.
	 * A field is left out when its name contains one of them.
	 *
	 * @return string[]
	 */
	public static function drafts_skip() {
		$lines = preg_split( '/[\r\n,]+/', strtolower( (string) self::get( 'drafts_skip' ) ) );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * True while update() writes: the settings form's sanitizer then leaves the values alone.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Saves some settings, keeping the rest. The values are the plugin's own (connect, disconnect), not the
	 * settings form's, so the form's rules (such as "an empty key field keeps the saved key") don't apply.
	 *
	 * @param array<string, mixed> $values New values.
	 */
	public static function update( array $values ) {
		self::$writing = true;
		try {
			update_option( self::OPTION, array_merge( self::all(), $values ), true );
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * Whether update() is writing right now.
	 *
	 * @return bool
	 */
	public static function writing() {
		return self::$writing;
	}

	/**
	 * The site key: from VERENA_SITE_KEY in wp-config.php, or the settings.
	 *
	 * @return string
	 */
	public static function site_key() {
		return defined( 'VERENA_SITE_KEY' ) ? (string) VERENA_SITE_KEY : (string) self::get( 'site_key' );
	}

	/**
	 * The secret key: from VERENA_SECRET_KEY in wp-config.php, which keeps it out of the database, or the settings.
	 *
	 * @return string
	 */
	public static function secret_key() {
		return defined( 'VERENA_SECRET_KEY' ) ? (string) VERENA_SECRET_KEY : (string) self::get( 'secret_key' );
	}

	/**
	 * Verena's base URL, without a trailing slash: production, unless VERENA_API_URL in wp-config.php names
	 * another server (a sandbox, a local one). Not a setting: whoever chooses it chooses where the secret key
	 * is sent and which script this site's pages load.
	 *
	 * @return string
	 */
	public static function api_url() {
		$url = defined( 'VERENA_API_URL' ) ? untrailingslashit( esc_url_raw( (string) VERENA_API_URL ) ) : '';
		return $url ? $url : self::PRODUCTION_API;
	}

	/**
	 * Whether VERENA_DISABLED in wp-config.php turns the check off: no widget, and every form goes through.
	 * The way back in for an owner who protected the login and can't pass the check.
	 *
	 * @return bool
	 */
	public static function disabled() {
		return defined( 'VERENA_DISABLED' ) && VERENA_DISABLED;
	}

	/**
	 * Whether this site talks to Verena's production service.
	 *
	 * @return bool
	 */
	public static function is_production() {
		return self::PRODUCTION_API === self::api_url();
	}

	/**
	 * The widget script: the CDN for production, the server's own copy otherwise.
	 *
	 * @return string
	 */
	public static function script_url() {
		return self::is_production() ? 'https://widget.verena.se/js/verena.min.js' : self::api_url() . '/js/verena.min.js';
	}

	/**
	 * Whether both keys are there.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::site_key() && '' !== self::secret_key();
	}

	/**
	 * Whether a form in self::forms() is turned on.
	 *
	 * @param string $form Form key.
	 * @return bool
	 */
	public static function form_enabled( $form ) {
		return in_array( $form, (array) self::get( 'forms' ), true );
	}

	/**
	 * This site's origin, as Verena's allowed origins take it: scheme, host and port.
	 *
	 * @return string
	 */
	public static function site_origin() {
		$parts = wp_parse_url( home_url() );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return $parts['scheme'] . '://' . $parts['host'] . $port;
	}
}
