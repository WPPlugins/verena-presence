<?php
/**
 * Wires the plugin together.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin.
 */
final class Verena_Plugin {

	/**
	 * The one instance.
	 *
	 * @var Verena_Plugin|null
	 */
	private static $instance = null;

	/**
	 * The one instance.
	 *
	 * @return Verena_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks everything.
	 */
	public function boot() {
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'rest_api_init', array( 'Verena_Drafts', 'register_routes' ) );
		add_action( 'verena_purge_used_tokens', array( 'Verena_Verifier', 'purge_used_tokens' ) );
		add_action( 'verena_purge_used_tokens', array( 'Verena_Drafts', 'purge' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		register_activation_hook( VERENA_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( VERENA_FILE, array( __CLASS__, 'deactivate' ) );

		if ( is_admin() ) {
			Verena_Admin::hooks();
			Verena_Connect::hooks();
		}

		require_once VERENA_DIR . 'includes/integrations/class-verena-integration-wp.php';
		require_once VERENA_DIR . 'includes/integrations/class-verena-integration-cf7.php';
		require_once VERENA_DIR . 'includes/integrations/class-verena-integration-wpforms.php';
		require_once VERENA_DIR . 'includes/integrations/class-verena-integration-woocommerce.php';
		Verena_Integration_WP::hooks();
		Verena_Integration_CF7::hooks();
		Verena_Integration_WPForms::hooks();
		Verena_Integration_WooCommerce::hooks();
	}

	/**
	 * On init: scripts, shortcode, block.
	 */
	public function init() {
		Verena_Widget::register_assets();
		add_shortcode( 'verena', array( $this, 'shortcode' ) );
		register_block_type(
			VERENA_DIR . 'blocks/human-check',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
		if ( ! wp_next_scheduled( 'verena_purge_used_tokens' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'verena_purge_used_tokens' );
		}
	}

	/**
	 * [verena gate="…"] in any form. Check it with verena_verify_request().
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'gate' => '',
				'form' => 'shortcode',
			),
			$atts,
			'verena'
		);
		if ( Verena_Widget::skip_current_user() ) {
			return '';
		}
		return Verena_Widget::html( sanitize_key( $atts['form'] ), array( 'gate' => $atts['gate'] ) );
	}

	/**
	 * The Verena block: the same as the shortcode.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		if ( Verena_Widget::skip_current_user() ) {
			return '';
		}
		return Verena_Widget::html( 'block', array( 'gate' => $attributes['gate'] ?? '' ) );
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . __( 'Some forms on this site use Verena (verena.se) to check that a real person sends them. The check runs in a frame from Verena: your device confirms you are a person, and Verena gives this site a token that says so, without your name, email address or an identifier that follows you across sites. This site sends the token to Verena to check it. See Verena\'s privacy policy at https://verena.se/privacy.', 'verena-presence' ) . '</p>';
		$text .= '<p>' . __( 'If you verify on an iPhone, the check can bring you back to the page in a new tab. To fill the form in again for you, what you typed (never passwords or payment details) is kept on this site\'s server, encrypted, for at most an hour, and removed as soon as it is restored or the form is sent.', 'verena-presence' ) . '</p>';
		wp_add_privacy_policy_content( 'Verena', wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * On activation.
	 */
	public static function activate() {
		if ( false === get_option( Verena_Settings::OPTION ) ) {
			add_option( Verena_Settings::OPTION, Verena_Settings::defaults(), '', true );
		}
	}

	/**
	 * On deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'verena_purge_used_tokens' );
	}
}
