<?php
/**
 * "Connect to Verena": makes a key pair for this site in the owner's Verena account, in one click.
 *
 * 1. The button sends the admin to Verena's /connect page with this site's origin, a state and a PKCE
 *    code challenge. They sign in there and confirm "Create a key for https://example.com".
 * 2. Verena makes the key pair, with this origin as its only allowed origin, and sends the admin back with
 *    a one-time code.
 * 3. This site trades the code and the PKCE verifier for the keys, server to server. The secret key
 *    never passes through the browser.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * The connect flow's two admin-post handlers.
 */
class Verena_Connect {

	const STATE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Hooks the handlers.
	 */
	public static function hooks() {
		add_action( 'admin_post_verena_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_verena_connect_return', array( __CLASS__, 'finish' ) );
		add_action( 'admin_post_verena_disconnect', array( __CLASS__, 'disconnect' ) );
	}

	/**
	 * The URL the Connect button posts to.
	 *
	 * @return string
	 */
	public static function start_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=verena_connect' ), 'verena_connect' );
	}

	/**
	 * Step 1: off to Verena.
	 */
	public static function start() {
		self::guard( 'verena_connect' );
		$state    = wp_generate_password( 32, false );
		$verifier = self::base64url( random_bytes( 48 ) );
		set_transient(
			self::state_key(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
			),
			self::STATE_TTL
		);
		$url = add_query_arg(
			array(
				'client'                => 'wordpress',
				'origin'                => rawurlencode( Verena_Settings::site_origin() ),
				'label'                 => rawurlencode( self::label() ),
				'return_url'            => rawurlencode( add_query_arg( '_wpnonce', wp_create_nonce( 'verena_connect_return' ), admin_url( 'admin-post.php?action=verena_connect_return' ) ) ),
				'state'                 => $state,
				'code_challenge'        => self::base64url( hash( 'sha256', $verifier, true ) ),
				'code_challenge_method' => 'S256',
			),
			Verena_Settings::api_url() . '/connect'
		);
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_verena_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Lets wp_safe_redirect() send the admin to Verena's /connect page.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public static function allow_verena_host( $hosts ) {
		$host = wp_parse_url( Verena_Settings::api_url(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Step 3: back from Verena with a code.
	 */
	public static function finish() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'verena-presence' ), 403 );
		}
		check_admin_referer( 'verena_connect_return' );
		$saved = get_transient( self::state_key() );
		delete_transient( self::state_key() );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';

		if ( 'access_denied' === $error ) {
			self::back( 'cancelled' );
		}
		if ( ! is_array( $saved ) || ! hash_equals( $saved['state'], $state ) || '' === $code ) {
			self::back( 'connect_failed' );
		}

		$response = wp_remote_post(
			Verena_Settings::api_url() . '/v1/connect/token',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => 'verena-wordpress/' . VERENA_VERSION,
				),
				'body'    => wp_json_encode(
					array(
						'code'          => $code,
						'code_verifier' => $saved['verifier'],
					)
				),
			)
		);
		$data     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $data )
			|| empty( $data['site_key'] ) || empty( $data['secret_key'] ) ) {
			self::back( 'connect_failed' );
		}

		Verena_Settings::update(
			array(
				'site_key'   => sanitize_text_field( $data['site_key'] ),
				'secret_key' => sanitize_text_field( $data['secret_key'] ),
				'key_id'     => isset( $data['key_id'] ) ? sanitize_text_field( $data['key_id'] ) : '',
			)
		);
		self::back( 'connected' );
	}

	/**
	 * Forgets the keys (they stay in the Verena dashboard, where they can be deleted).
	 */
	public static function disconnect() {
		self::guard( 'verena_disconnect' );
		Verena_Settings::update(
			array(
				'site_key'   => '',
				'secret_key' => '',
				'key_id'     => '',
			)
		);
		self::back( 'disconnected' );
	}

	/**
	 * Where to create keys by hand, with this site filled in.
	 *
	 * @return string
	 */
	public static function manual_keys_url() {
		return add_query_arg(
			array(
				'origin' => rawurlencode( Verena_Settings::site_origin() ),
				'label'  => rawurlencode( self::label() ),
			),
			Verena_Settings::api_url() . '/account/keys'
		);
	}

	/**
	 * The key's name in the dashboard.
	 *
	 * @return string
	 */
	private static function label() {
		$name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		return mb_substr( $name ? $name : wp_parse_url( home_url(), PHP_URL_HOST ), 0, 60 ) . ' (WordPress)';
	}

	/**
	 * Admins only, with a nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'verena-presence' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the settings page with a notice.
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( $notice ) {
		wp_safe_redirect( add_query_arg( 'verena_notice', $notice, Verena_Admin::page_url() ) );
		exit;
	}

	/**
	 * The admin's pending state.
	 *
	 * @return string
	 */
	private static function state_key() {
		return 'verena_connect_' . get_current_user_id();
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	public static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
