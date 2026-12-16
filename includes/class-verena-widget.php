<?php
/**
 * The widget in a form, and the scripts behind it.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the widget's place in a form and loads Verena's script with this plugin's loader.
 */
class Verena_Widget {

	/** The field the token arrives in. */
	const TOKEN_FIELD = 'verena_token';

	/** The id of the check, to remove its saved draft once the form is sent. */
	const SESSION_FIELD = 'verena_session';

	/**
	 * Registers the scripts. Hooked on init.
	 */
	public static function register_assets() {
		wp_register_script( 'verena-sdk', Verena_Settings::script_url(), array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Verena versions its own script.
		wp_register_script( 'verena-wp', VERENA_URL . 'assets/js/verena-wp.js', array( 'verena-sdk' ), self::version( 'assets/js/verena-wp.js' ), true );
		wp_register_style( 'verena-wp', VERENA_URL . 'assets/css/verena-wp.css', array(), self::version( 'assets/css/verena-wp.css' ) );
	}

	/**
	 * A file's version for its URL: the plugin's, and the file's time, so browsers never keep an old copy.
	 *
	 * @param string $file Path in the plugin.
	 * @return string
	 */
	private static function version( $file ) {
		$time = @filemtime( VERENA_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return VERENA_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * Loads the scripts on this page, with their settings.
	 */
	public static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		if ( ! wp_script_is( 'verena-wp', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_script( 'verena-wp' );
		wp_enqueue_style( 'verena-wp' );
		$config = array(
			'siteKey' => Verena_Settings::site_key(),
			'theme'   => Verena_Settings::get( 'theme' ),
			'drafts'  => Verena_Settings::get( 'drafts' ) ? array(
				'url'  => esc_url_raw( rest_url( 'verena/v1/drafts' ) ),
				'skip' => Verena_Settings::drafts_skip(),
			) : false,
			'i18n'    => array(
				'needCheck' => __( 'Please complete the human check before you send the form.', 'verena-presence' ),
				'restored'  => __( 'Your form data was restored.', 'verena-presence' ),
				'failed'    => __( 'The human check could not start. Reload the page to try again.', 'verena-presence' ),
			),
		);
		if ( ! Verena_Settings::is_production() ) {
			$config['apiUrl'] = Verena_Settings::api_url() . '/';
		}
		wp_add_inline_script( 'verena-wp', 'window.verenaWP = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * The widget's place in a form, with the fields that carry the token.
	 *
	 * @param string $form Which form this is: a key from Verena_Settings::forms(), `cf7-12`, `wpforms-34`, ….
	 * @param array  $args Optional: `gate` (a gate slug), `class`.
	 * @return string HTML.
	 */
	public static function html( $form, array $args = array() ) {
		if ( Verena_Settings::disabled() ) {
			return '';
		}
		if ( ! Verena_Settings::site_key() ) {
			return current_user_can( 'manage_options' )
				? '<p class="verena-missing">' . esc_html__( 'Verena: connect this site under Settings → Verena to show the human check here.', 'verena-presence' ) . '</p>'
				: '';
		}
		self::enqueue();
		$gate  = isset( $args['gate'] ) ? sanitize_key( $args['gate'] ) : '';
		$class = 'verena-field' . ( empty( $args['class'] ) ? '' : ' ' . sanitize_html_class( $args['class'] ) );
		return sprintf(
			'<div class="%1$s" data-verena-form="%2$s"%3$s data-verena-nosave><div class="verena-mount"></div><input type="hidden" name="%4$s" value=""><input type="hidden" name="%5$s" value=""><p class="verena-noscript">%6$s</p></div>',
			esc_attr( $class ),
			esc_attr( $form ),
			$gate ? ' data-verena-gate="' . esc_attr( $gate ) . '"' : '',
			esc_attr( self::TOKEN_FIELD ),
			esc_attr( self::SESSION_FIELD ),
			esc_html__( 'Please turn on JavaScript to complete the human check.', 'verena-presence' )
		);
	}

	/**
	 * Prints the widget.
	 *
	 * @param string $form Form key.
	 * @param array  $args See html().
	 */
	public static function render( $form, array $args = array() ) {
		echo wp_kses( self::html( $form, $args ), self::allowed_html() );
	}

	/**
	 * The tags and attributes html() outputs, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'div'   => array(
				'class'              => true,
				'data-verena-form'   => true,
				'data-verena-gate'   => true,
				'data-verena-nosave' => true,
			),
			'input' => array(
				'type'  => true,
				'name'  => true,
				'value' => true,
			),
			'p'     => array( 'class' => true ),
			'span'  => array(
				'class'     => true,
				'data-name' => true,
			),
		);
	}

	/**
	 * The token posted with the form.
	 *
	 * @return string
	 */
	public static function posted_token() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The token is the check.
		return isset( $_POST[ self::TOKEN_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::TOKEN_FIELD ] ) ) : '';
	}

	/**
	 * The check's id posted with the form.
	 *
	 * @return string
	 */
	public static function posted_session() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ self::SESSION_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::SESSION_FIELD ] ) ) : '';
	}

	/**
	 * Checks the posted form. A pass also removes the form's saved draft.
	 *
	 * @param array $args See Verena_Verifier::verify().
	 * @return true|WP_Error
	 */
	public static function verify_post( array $args = array() ) {
		// Not connected, or turned off in wp-config.php: the form shows no widget, so there is nothing to check.
		if ( Verena_Settings::disabled() || ! Verena_Settings::is_configured() ) {
			return true;
		}
		$lockout_safe = ! empty( $args['lockout_safe'] );
		unset( $args['lockout_safe'] );
		$result = Verena_Verifier::verify( self::posted_token(), $args );
		// A valid answer has no code.
		$code = $result['code'] ?? '';
		if ( in_array( $code, array( 'invalid_secret', 'account_deleted' ), true ) ) {
			update_option( 'verena_secret_rejected', time(), false );
			// A secret key Verena turns down must not lock the site's admins out of wp-login.php.
			if ( $lockout_safe ) {
				return true;
			}
		}
		if ( ! $result['valid'] ) {
			return new WP_Error( 'verena_' . $code, $result['error'] ?? Verena_Verifier::message( $code ), $result );
		}
		Verena_Drafts::forget( self::posted_session() );
		return true;
	}

	/**
	 * Whether this visitor skips the check: logged in, with "skip for logged-in users" on.
	 *
	 * @return bool
	 */
	public static function skip_current_user() {
		$skip = is_user_logged_in() && Verena_Settings::get( 'skip_logged_in' );
		/**
		 * Filters whether the current visitor skips the human check.
		 *
		 * @param bool $skip Whether to skip it.
		 */
		return (bool) apply_filters( 'verena_skip_check', $skip );
	}
}
