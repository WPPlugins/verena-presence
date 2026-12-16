<?php
/**
 * WordPress's own forms: login, registration, lost password, comments.
 *
 * Registration, lost password and comments are checked after WordPress's own checks of the form, so a token is
 * only spent on a submission that would otherwise go through: a taken username doesn't use it up. Login is the
 * exception: its token is checked whatever the password, or the answer would tell a bot which passwords are right.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress core forms.
 */
class Verena_Integration_WP {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'login_form', array( __CLASS__, 'login_field' ) );
		add_filter( 'login_form_middle', array( __CLASS__, 'login_form_middle' ) );
		add_filter( 'authenticate', array( __CLASS__, 'check_login' ), 99 );

		add_action( 'register_form', array( __CLASS__, 'register_field' ) );
		add_filter( 'registration_errors', array( __CLASS__, 'check_register' ), 99 );

		add_action( 'lostpassword_form', array( __CLASS__, 'lostpassword_field' ) );
		add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 99 );

		add_filter( 'comment_form_submit_field', array( __CLASS__, 'comment_field' ), 10 );
		add_filter( 'pre_comment_approved', array( __CLASS__, 'check_comment' ), 99, 2 );
	}

	/**
	 * Whether this request is a post of wp-login.php's own form.
	 *
	 * @return bool
	 */
	private static function on_login_page() {
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow']
			&& isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared to a constant.
	}

	/**
	 * Login form.
	 */
	public static function login_field() {
		if ( Verena_Settings::form_enabled( 'wp_login' ) ) {
			Verena_Widget::render( 'wp_login' );
		}
	}

	/**
	 * The same in wp_login_form(), which themes and plugins put on their own pages: it posts to wp-login.php.
	 *
	 * @param string $content What goes between the password and "Remember me".
	 * @return string
	 */
	public static function login_form_middle( $content ) {
		return Verena_Settings::form_enabled( 'wp_login' ) ? $content . Verena_Widget::html( 'wp_login' ) : $content;
	}

	/**
	 * Checks a login on wp-login.php, and on WooCommerce's My Account, which signs in the same way. The password
	 * may be wrong: a login without a human check gets the same answer either way.
	 *
	 * Which setting applies follows from where the form was posted, never from a field alone: a post to
	 * wp-login.php is WordPress's login, whatever else it carries.
	 *
	 * @param WP_User|WP_Error|null $user The user so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function check_login( $user ) {
		if ( self::on_login_page() ) {
			$enabled = Verena_Settings::form_enabled( 'wp_login' );
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Says which form this is; WooCommerce checks it.
			$enabled = isset( $_POST['woocommerce-login-nonce'] ) && Verena_Settings::form_enabled( 'woo_login' );
		}
		if ( ! $enabled ) {
			return $user;
		}
		$ok = Verena_Widget::verify_post( array( 'lockout_safe' => true ) );
		return is_wp_error( $ok ) ? new WP_Error( 'verena', $ok->get_error_message() ) : $user;
	}

	/**
	 * Registration form.
	 */
	public static function register_field() {
		if ( Verena_Settings::form_enabled( 'wp_register' ) ) {
			Verena_Widget::render( 'wp_register' );
		}
	}

	/**
	 * Checks a registration that WordPress accepted otherwise.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @return WP_Error
	 */
	public static function check_register( $errors ) {
		if ( ! Verena_Settings::form_enabled( 'wp_register' ) || ! self::on_login_page() || $errors->has_errors() ) {
			return $errors;
		}
		$ok = Verena_Widget::verify_post();
		if ( is_wp_error( $ok ) ) {
			$errors->add( 'verena', $ok->get_error_message() );
		}
		return $errors;
	}

	/**
	 * Lost password form.
	 */
	public static function lostpassword_field() {
		if ( Verena_Settings::form_enabled( 'wp_lostpassword' ) ) {
			Verena_Widget::render( 'wp_lostpassword' );
		}
	}

	/**
	 * Checks a lost-password request, from wp-login.php or WooCommerce's My Account.
	 *
	 * @param WP_Error $errors Errors so far.
	 */
	public static function check_lostpassword( $errors ) {
		// As for login: where the form was posted decides, not a field in it.
		if ( self::on_login_page() ) {
			$enabled = Verena_Settings::form_enabled( 'wp_lostpassword' );
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Says which form this is; WooCommerce checks it.
			$enabled = isset( $_POST['woocommerce-lost-password-nonce'] ) && Verena_Settings::form_enabled( 'woo_lostpassword' );
		}
		if ( ! $enabled || ! $errors instanceof WP_Error || $errors->has_errors() ) {
			return;
		}
		$ok = Verena_Widget::verify_post();
		if ( is_wp_error( $ok ) ) {
			$errors->add( 'verena', $ok->get_error_message() );
		}
	}

	/**
	 * The widget above the comment form's submit button.
	 *
	 * @param string $submit_field The submit button's HTML.
	 * @return string
	 */
	public static function comment_field( $submit_field ) {
		if ( ! Verena_Settings::form_enabled( 'wp_comments' ) || Verena_Widget::skip_current_user() ) {
			return $submit_field;
		}
		return Verena_Widget::html( 'wp_comments' ) . $submit_field;
	}

	/**
	 * Checks a comment from the comment form, after WordPress's own checks (required fields, duplicates, flooding).
	 * Comments made in the dashboard, by the REST API or by pingback aren't from the form, and aren't checked.
	 *
	 * @param int|string|WP_Error $approved    Approval so far.
	 * @param array               $commentdata The comment.
	 * @return int|string|WP_Error
	 */
	public static function check_comment( $approved, $commentdata ) {
		if ( is_wp_error( $approved ) || 'spam' === $approved || ! did_action( 'pre_comment_on_post' )
			|| ! Verena_Settings::form_enabled( 'wp_comments' ) || Verena_Widget::skip_current_user()
			|| ! in_array( $commentdata['comment_type'] ?? 'comment', array( '', 'comment' ), true ) ) {
			return $approved;
		}
		$ok = Verena_Widget::verify_post();
		return is_wp_error( $ok ) ? new WP_Error( 'verena', $ok->get_error_message(), 403 ) : $approved;
	}
}
