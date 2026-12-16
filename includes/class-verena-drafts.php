<?php
/**
 * Saved form drafts, for visitors who verify on an iPhone and come back in a new tab.
 *
 * The App Clip sends the visitor back to the page in a new tab (often in another browser), where the
 * form starts empty. The loader saves what they filled in here, under the id of the check, and the
 * returning page gets it back once with that id. Drafts are encrypted with a key made from that id,
 * so the database alone can't read them, live for a few minutes, and are read once.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes and storage for drafts.
 */
class Verena_Drafts {

	/** The most a draft's request holds: a long message, not a file. */
	const MAX_BYTES = 8192;

	const MAX_FIELDS = 100;

	/** Draft requests a minute from one address: a visitor's form is saved again as they type. */
	const RATE_PER_MIN = 30;

	/** New drafts a minute from one address, and on the whole site. A visitor makes one per check. */
	const NEW_PER_MIN      = 5;
	const NEW_PER_MIN_SITE = 30;

	const SESSION_REGEX = '/^[a-f0-9]{32}$/';

	/**
	 * Registers the routes. Hooked on rest_api_init.
	 */
	public static function register_routes() {
		if ( ! Verena_Settings::get( 'drafts' ) ) {
			return;
		}
		register_rest_route(
			'verena/v1',
			'/drafts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'args'                => array(
					'session' => self::session_arg(),
					'form'    => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'fields'  => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'verena/v1',
			'/drafts/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'restore' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'args'                => array(
					'session' => self::session_arg(),
				),
			)
		);
	}

	/**
	 * The `session` argument: the 32-hex-character id of the visitor's check.
	 *
	 * @return array
	 */
	private static function session_arg() {
		return array(
			'type'              => 'string',
			'required'          => true,
			'validate_callback' => static function ( $value ) {
				return is_string( $value ) && (bool) preg_match( self::SESSION_REGEX, $value );
			},
		);
	}

	/**
	 * Draft endpoints are public: visitors aren't logged in, and a cached page can't carry a fresh nonce.
	 * Instead a request must come from this site's own pages, name a check id that only the visitor's
	 * browser knows (a draft is stored and encrypted under it), and stay within the limits: a draft is small,
	 * and only a few new ones a minute take room in the database (save()).
	 *
	 * Only from this site's own pages: a request from another origin is refused.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function allowed( $request ) {
		$origin = $request->get_header( 'origin' );
		if ( $origin && untrailingslashit( $origin ) !== Verena_Settings::site_origin() ) {
			return new WP_Error( 'verena_origin', 'Wrong origin.', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * POST /verena/v1/drafts {session, form, fields}: saves (or replaces) a draft.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( $request ) {
		if ( strlen( $request->get_body() ) > self::MAX_BYTES ) {
			return new WP_Error( 'verena_too_large', 'Draft too large.', array( 'status' => 413 ) );
		}
		$session = (string) $request->get_param( 'session' );
		$form    = sanitize_text_field( (string) $request->get_param( 'form' ) );
		$fields  = $request->get_param( 'fields' );
		if ( ! preg_match( self::SESSION_REGEX, $session ) || ! is_array( $fields ) ) {
			return new WP_Error( 'verena_bad_draft', 'Bad draft.', array( 'status' => 400 ) );
		}
		$ip = self::client_ip();
		if ( ! self::hit( 'ip|' . $ip, self::RATE_PER_MIN ) ) {
			return new WP_Error( 'verena_rate', 'Too many drafts.', array( 'status' => 429 ) );
		}
		$clean = self::clean_fields( $fields );
		if ( null === $clean ) {
			return new WP_Error( 'verena_bad_draft', 'Bad draft.', array( 'status' => 400 ) );
		}
		// Saving a draft again replaces it; a new one takes room until it expires. So new ones have their own,
		// lower limits: what all the drafts in the database can add up to is bounded, whoever sends them.
		if ( false === get_transient( self::key( $session ) )
			&& ! ( self::hit( 'new|' . $ip, self::NEW_PER_MIN ) && self::hit( 'new', self::NEW_PER_MIN_SITE ) ) ) {
			return new WP_Error( 'verena_rate', 'Too many drafts.', array( 'status' => 429 ) );
		}
		$plain = wp_json_encode(
			array(
				'form'   => $form,
				'fields' => $clean,
			)
		);
		set_transient( self::key( $session ), self::encrypt( $plain, $session ), self::ttl() );
		return new WP_REST_Response( array( 'saved' => true ), 200 );
	}

	/**
	 * POST /verena/v1/drafts/restore {session}: returns the draft once, and removes it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore( $request ) {
		$session = (string) $request->get_param( 'session' );
		if ( ! preg_match( self::SESSION_REGEX, $session ) ) {
			return new WP_Error( 'verena_bad_draft', 'Bad draft.', array( 'status' => 400 ) );
		}
		if ( ! self::hit( 'ip|' . self::client_ip(), self::RATE_PER_MIN ) ) {
			return new WP_Error( 'verena_rate', 'Too many requests.', array( 'status' => 429 ) );
		}
		$stored = get_transient( self::key( $session ) );
		delete_transient( self::key( $session ) );
		$plain = is_string( $stored ) ? self::decrypt( $stored, $session ) : null;
		$draft = $plain ? json_decode( $plain, true ) : null;
		if ( ! is_array( $draft ) ) {
			return new WP_REST_Response( array( 'draft' => null ), 200 );
		}
		$response = new WP_REST_Response( array( 'draft' => $draft ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Removes a draft: the form it belonged to was sent.
	 *
	 * @param string $session Id of the check.
	 */
	public static function forget( $session ) {
		if ( is_string( $session ) && preg_match( self::SESSION_REGEX, $session ) ) {
			delete_transient( self::key( $session ) );
		}
	}

	/**
	 * Keeps only plain name/value pairs, and never a field that looks like a password, payment detail or nonce,
	 * whatever the page sent: by its name (is_sensitive_name()) and by what is in it (is_sensitive_value()),
	 * as a form can call its card field anything.
	 *
	 * @param array $fields [{name, value}] where value is a string or a list of strings.
	 * @return array|null Null when the shape is wrong.
	 */
	public static function clean_fields( array $fields ) {
		if ( count( $fields ) > self::MAX_FIELDS ) {
			return null;
		}
		$clean = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) || ! is_string( $field['name'] ) || ! array_key_exists( 'value', $field ) ) {
				return null;
			}
			$name  = sanitize_text_field( $field['name'] );
			$value = $field['value'];
			if ( '' === $name || strlen( $name ) > 200 || self::is_sensitive_name( $name ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = array_values( array_map( 'sanitize_textarea_field', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) );
			} elseif ( is_scalar( $value ) ) {
				$value = sanitize_textarea_field( (string) $value );
			} else {
				continue;
			}
			if ( array_filter( (array) $value, array( __CLASS__, 'is_sensitive_value' ) ) ) {
				continue;
			}
			$clean[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		return $clean;
	}

	/**
	 * Field names never saved, also when the page's own filter missed them: the ones in the site's own list
	 * (the "Never keep these fields" setting) and the ones that look like a password or payment detail.
	 *
	 * @param string $name Field name.
	 * @return bool
	 */
	public static function is_sensitive_name( $name ) {
		foreach ( Verena_Settings::drafts_skip() as $skip ) {
			if ( false !== strpos( strtolower( $name ), $skip ) ) {
				return true;
			}
		}
		$pattern = '/(pass(word|wd)?|pwd|secret|card|cc[-_]?(num|number|exp|csc|cvc)|cvc|cvv|cvn|security[-_ ]?code|iban|bank|routing|sort[-_ ]?code|acc(oun)?t[-_ ]?(no|nr|num|number)|(^|[^a-z])(pin|bic|swift|otp|tan|ssn|tin)([^a-z]|$)|social[-_ ]?security|tax[-_ ]?(id|no|number)|passport|licen[cs]e|_wpnonce|nonce|token|verena_)/i';
		/**
		 * Filters the pattern of field names that drafts never keep.
		 *
		 * @param string $pattern A PCRE pattern.
		 */
		return (bool) preg_match( apply_filters( 'verena_draft_sensitive_pattern', $pattern ), $name );
	}

	/**
	 * Values never saved, whatever their field is called: a payment card number (13 to 19 digits that pass
	 * the Luhn check) or an IBAN (its check digits are right).
	 *
	 * @param string $value Field value.
	 * @return bool
	 */
	public static function is_sensitive_value( $value ) {
		$compact = preg_replace( '/[\s.\-]/', '', (string) $value );
		if ( preg_match( '/^\d{13,19}$/', $compact ) ) {
			$sum = 0;
			foreach ( str_split( strrev( $compact ) ) as $i => $digit ) {
				$digit = (int) $digit;
				if ( $i % 2 ) {
					$digit *= 2;
					$digit  = $digit > 9 ? $digit - 9 : $digit;
				}
				$sum += $digit;
			}
			return 0 === $sum % 10;
		}
		$compact = strtoupper( $compact );
		if ( preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $compact ) ) {
			$rest = 0;
			foreach ( str_split( substr( $compact, 4 ) . substr( $compact, 0, 4 ) ) as $char ) {
				// Letters count as 10 to 35; the remainder is carried a character at a time.
				foreach ( str_split( ctype_digit( $char ) ? $char : (string) ( ord( $char ) - 55 ) ) as $digit ) {
					$rest = ( $rest * 10 + (int) $digit ) % 97;
				}
			}
			return 1 === $rest;
		}
		return false;
	}

	/**
	 * How long a draft lives, in seconds: the setting, 5 to 60 minutes.
	 *
	 * @return int
	 */
	public static function ttl() {
		return max( 5, min( 60, (int) Verena_Settings::get( 'drafts_ttl' ) ) ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Where a draft is stored: a hash of the id, so the id itself isn't in the database.
	 *
	 * @param string $session Id of the check.
	 * @return string
	 */
	private static function key( $session ) {
		return 'verena_draft_' . substr( hash_hmac( 'sha256', $session, wp_salt( 'nonce' ) ), 0, 40 );
	}

	/**
	 * The encryption key: from the id and this site's salt.
	 *
	 * @param string $session Id of the check.
	 * @return string 32 bytes.
	 */
	private static function cipher_key( $session ) {
		return hash_hkdf( 'sha256', $session . wp_salt( 'auth' ), SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'verena-draft-v1' );
	}

	/**
	 * Encrypts a draft.
	 *
	 * @param string $plain   JSON.
	 * @param string $session Id of the check.
	 * @return string Base64 of nonce and ciphertext.
	 */
	public static function encrypt( $plain, $session ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::cipher_key( $session ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypts a draft.
	 *
	 * @param string $stored  What encrypt() gave.
	 * @param string $session Id of the check.
	 * @return string|null
	 */
	public static function decrypt( $stored, $session ) {
		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::cipher_key( $session )
		);
		return false === $plain ? null : $plain;
	}

	/**
	 * The visitor's address, for the limits. REMOTE_ADDR, which behind a proxy or CDN is the proxy's: there the
	 * site says which address is the visitor's with the `verena_client_ip` filter. A forwarded header is never
	 * believed on its own, as anyone can send one.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the visitor's IP address, as the draft limits count it.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		return (string) apply_filters( 'verena_client_ip', $ip );
	}

	/**
	 * Counts one request in this minute's bucket, and says whether the bucket is still within its limit.
	 * The count goes up in one step (the object cache's incr, or one INSERT … ON DUPLICATE KEY UPDATE), so
	 * requests at the same moment can't each read the old number.
	 *
	 * @param string $bucket What is counted: `ip|203.0.113.7`, `new`, ….
	 * @param int    $limit  The most in one minute.
	 * @return bool
	 */
	private static function hit( $bucket, $limit ) {
		global $wpdb;
		// The minute comes first and in the clear, so purge() can tell old buckets by name.
		$name = 'verena_rate_' . gmdate( 'YmdHi' ) . '_' . substr( hash_hmac( 'sha256', $bucket, wp_salt( 'nonce' ) ), 0, 24 );
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $name, 0, 'verena', 2 * MINUTE_IN_SECONDS );
			$count = wp_cache_incr( $name, 1, 'verena' );
			return false === $count || $count <= $limit;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1",
				$name
			)
		);
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		// phpcs:enable
		return $count <= $limit;
	}

	/**
	 * Hourly: removes the counters of minutes gone by, and drafts that expired and were never read (WordPress
	 * itself only clears expired transients once a day).
	 */
	public static function purge() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s",
				$wpdb->esc_like( 'verena_rate_' ) . '%',
				'verena_rate_' . gmdate( 'YmdHi', time() - 2 * MINUTE_IN_SECONDS )
			)
		);
		if ( ! wp_using_ext_object_cache() ) {
			delete_expired_transients();
		}
	}
}
