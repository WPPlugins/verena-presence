<?php
/**
 * Checks proof tokens with Verena's POST /v1/verify.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server-side check of a proof token. Fails closed: a timeout, a network error or an unexpected answer
 * is never a pass, unless the site owner turned on "fail open".
 */
class Verena_Verifier {

	/** How long a plain token is good for at Verena, and so how long this site remembers it was used. */
	const TOKEN_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * Answers already given in this request, by token, so two hooks on one submission ask once.
	 *
	 * @var array<string, array>
	 */
	private static $memo = array();

	/**
	 * Checks a token.
	 *
	 * @param string $token Proof token from the widget.
	 * @param array  $args  Optional: `gate` (slug the token must be for), `single_use` (default true:
	 *                      refuse a token this site accepted before).
	 * @return array{valid: bool, code?: string, error?: string, entry?: string, repeat?: bool, gate?: string}
	 */
	public static function verify( $token, array $args = array() ) {
		$args  = array_merge(
			array(
				'gate'       => '',
				'single_use' => true,
			),
			$args
		);
		$token = is_string( $token ) ? trim( $token ) : '';

		if ( '' === $token ) {
			return self::result( false, 'missing_token' );
		}
		if ( strlen( $token ) > 4096 ) {
			return self::result( false, 'token_invalid' );
		}
		$memo_key = hash( 'sha256', $token . '|' . $args['gate'] );
		if ( isset( self::$memo[ $memo_key ] ) ) {
			return self::$memo[ $memo_key ];
		}
		if ( ! Verena_Settings::is_configured() ) {
			return self::result( false, 'not_configured' );
		}

		$result = self::call( $token, (string) $args['gate'] );

		// A plain token stays valid at Verena for an hour: this site takes it once.
		if ( $result['valid'] && $args['single_use'] && empty( $result['unavailable'] ) && ! self::spend( $token ) ) {
			$result = self::result( false, 'token_used' );
		}

		/**
		 * Filters the answer for a proof token.
		 *
		 * @param array  $result The answer: `valid`, and `code`, `entry`, `repeat`, `gate` when Verena gave them.
		 * @param string $token  The token.
		 * @param array  $args   The arguments given to verify().
		 */
		$result                  = apply_filters( 'verena_verify_result', $result, $token, $args );
		self::$memo[ $memo_key ] = $result;
		return $result;
	}

	/**
	 * Marks a token as used on this site. One INSERT IGNORE on the unique option_name, so of two submissions
	 * at the same moment only one gets it (add_option() would let both through: it updates a row that exists).
	 *
	 * @param string $token Token.
	 * @return bool False when it was used before.
	 */
	private static function spend( $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				'verena_used_' . substr( hash( 'sha256', $token ), 0, 40 ),
				(string) ( time() + self::TOKEN_LIFETIME )
			)
		);
		return 1 === $inserted;
	}

	/**
	 * Forgets this request's answers (for tests).
	 */
	public static function reset_memo() {
		self::$memo = array();
	}

	/**
	 * Calls Verena.
	 *
	 * @param string $token Token.
	 * @param string $gate  Gate slug, or ''.
	 * @return array
	 */
	private static function call( $token, $gate ) {
		$body = array( 'token' => $token );
		if ( '' !== $gate ) {
			$body['gate'] = $gate;
		}
		$response = wp_remote_post(
			Verena_Settings::api_url() . '/v1/verify',
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . Verena_Settings::secret_key(),
					'Content-Type'  => 'application/json',
					'User-Agent'    => 'verena-wordpress/' . VERENA_VERSION,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$data   = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status && is_array( $data ) && isset( $data['valid'] ) ) {
			if ( get_option( 'verena_secret_rejected' ) ) {
				delete_option( 'verena_secret_rejected' );
			}
			if ( true === $data['valid'] ) {
				return array_merge( $data, array( 'valid' => true ) );
			}
			return self::result( false, isset( $data['code'] ) ? (string) $data['code'] : 'token_invalid', $data );
		}
		if ( 401 === $status ) {
			return self::result( false, 'invalid_secret' );
		}
		// Verena answered and said no (403: the key's account is gone): that is a refusal, not Verena being
		// down, so "fail open" never lets it through.
		if ( $status >= 400 && $status < 500 ) {
			return self::result( false, is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'refused' );
		}

		// Verena didn't answer (no connection, a timeout, a 5xx): refuse, unless the owner chose to let visitors
		// through while it's down.
		if ( Verena_Settings::get( 'fail_open' ) ) {
			return array(
				'valid'       => true,
				'code'        => 'unavailable',
				'unavailable' => true,
			);
		}
		return self::result( false, 'unavailable' );
	}

	/**
	 * A result array.
	 *
	 * @param bool   $valid Whether it passed.
	 * @param string $code  Reason code.
	 * @param array  $extra Other fields from Verena.
	 * @return array
	 */
	private static function result( $valid, $code, array $extra = array() ) {
		return array_merge(
			$extra,
			array(
				'valid' => $valid,
				'code'  => $code,
				'error' => self::message( $code ),
			)
		);
	}

	/**
	 * What to tell the visitor.
	 *
	 * @param string $code Reason code.
	 * @return string
	 */
	public static function message( $code ) {
		switch ( $code ) {
			case 'missing_token':
				return __( 'Please complete the human check before you send the form.', 'verena-presence' );
			case 'unavailable':
				return __( 'The human check could not be confirmed right now. Please try again in a moment.', 'verena-presence' );
			case 'not_configured':
			case 'invalid_secret':
			case 'account_deleted':
			case 'refused':
				return __( 'The human check on this site is not set up correctly. Please contact the site owner.', 'verena-presence' );
			case 'token_used':
				return __( 'This human check was already used. Please verify again.', 'verena-presence' );
			default:
				return __( 'The human check expired or failed. Please verify again.', 'verena-presence' );
		}
	}

	/**
	 * Hourly: forgets used tokens that have expired anyway.
	 */
	public static function purge_used_tokens() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( 'verena_used_' ) . '%',
				time()
			)
		);
	}

	/**
	 * Checks the secret key: Verena answers a made-up token with 200 and `token_invalid` when the key is right,
	 * and 401 when it isn't.
	 *
	 * @return true|WP_Error
	 */
	public static function test_connection() {
		if ( ! Verena_Settings::is_configured() ) {
			return new WP_Error( 'not_configured', __( 'Add both keys first.', 'verena-presence' ) );
		}
		if ( 0 !== strpos( Verena_Settings::site_key(), 'site_' ) ) {
			return new WP_Error( 'bad_site_key', __( 'The site key should start with site_.', 'verena-presence' ) );
		}
		$result = self::call( 'connection-test-' . wp_generate_password( 16, false ), '' );
		$code   = $result['code'] ?? '';
		if ( 'invalid_secret' === $code ) {
			return new WP_Error( 'invalid_secret', __( 'Verena did not accept the secret key.', 'verena-presence' ) );
		}
		if ( in_array( $code, array( 'account_deleted', 'refused' ), true ) ) {
			return new WP_Error( $code, __( 'Verena refused this secret key. Check the key and its account in the Verena dashboard.', 'verena-presence' ) );
		}
		if ( 'unavailable' === $code ) {
			return new WP_Error( 'unavailable', __( 'Could not reach Verena from this server.', 'verena-presence' ) );
		}
		return true;
	}
}
