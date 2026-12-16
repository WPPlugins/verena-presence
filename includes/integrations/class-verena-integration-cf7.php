<?php
/**
 * Contact Form 7: the [verena] form tag.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7.
 */
class Verena_Integration_CF7 {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'wpcf7_init', array( __CLASS__, 'add_tag' ) );
		add_action( 'wpcf7_admin_init', array( __CLASS__, 'add_tag_generator' ), 60 );
		add_filter( 'wpcf7_validate', array( __CLASS__, 'validate' ), 99, 2 );
	}

	/**
	 * Registers [verena], with an optional gate: [verena gate:spring-sale].
	 */
	public static function add_tag() {
		wpcf7_add_form_tag( 'verena', array( __CLASS__, 'render' ), array( 'display-block' => true ) );
	}

	/**
	 * The tag's HTML, in CF7's wrapper so its validation message shows under the widget.
	 *
	 * @param WPCF7_FormTag $tag Tag.
	 * @return string
	 */
	public static function render( $tag ) {
		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;
		if ( self::skips( $contact_form ) ) {
			return '';
		}
		$form = $contact_form ? $contact_form->id() : 0;
		return '<span class="wpcf7-form-control-wrap" data-name="verena_token">'
			. Verena_Widget::html( 'cf7-' . $form, array( 'gate' => (string) $tag->get_option( 'gate', '', true ) ) )
			. '</span>';
	}

	/**
	 * Whether this visitor skips the check on this form. CF7 sends a form without the visitor's login unless the
	 * form verifies a nonce (WPCF7_VERIFY_NONCE, `subscribers_only`), so only then does the submission know
	 * who is logged in. Without it a logged-in visitor gets the check like anyone else: the page and the
	 * submission then agree.
	 *
	 * @param WPCF7_ContactForm|null $contact_form The form.
	 * @return bool
	 */
	private static function skips( $contact_form ) {
		if ( is_user_logged_in() && ! ( $contact_form && $contact_form->nonce_is_active() ) ) {
			return false;
		}
		return Verena_Widget::skip_current_user();
	}

	/**
	 * Checks forms with the tag, once CF7 found the rest valid.
	 *
	 * @param WPCF7_Validation $result Result so far.
	 * @param WPCF7_FormTag[]  $tags   The form's tags.
	 * @return WPCF7_Validation
	 */
	public static function validate( $result, $tags ) {
		$verena = null;
		foreach ( $tags as $tag ) {
			if ( 'verena' === $tag->basetype ) {
				$verena = $tag;
				break;
			}
		}
		if ( ! $verena || ! $result->is_valid() || self::skips( function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null ) ) {
			return $result;
		}
		$ok = Verena_Widget::verify_post( array( 'gate' => (string) $verena->get_option( 'gate', '', true ) ) );
		if ( is_wp_error( $ok ) ) {
			$result->invalidate(
				array(
					'type' => 'verena',
					'name' => 'verena_token',
				),
				$ok->get_error_message()
			);
		}
		return $result;
	}

	/**
	 * A "Verena" button in the form editor that inserts the tag.
	 */
	public static function add_tag_generator() {
		if ( ! class_exists( 'WPCF7_TagGenerator' ) ) {
			return;
		}
		WPCF7_TagGenerator::get_instance()->add(
			'verena',
			__( 'Verena', 'verena-presence' ),
			static function () {
				?>
				<div class="control-box">
					<p><?php esc_html_e( 'Asks the visitor to confirm they are a real person. Put it above the submit button.', 'verena-presence' ); ?></p>
				</div>
				<div class="insert-box">
					<input type="text" name="verena" class="tag code" readonly="readonly" onfocus="this.select()" value="[verena]">
					<div class="submitbox">
						<input type="button" class="button button-primary insert-tag" value="<?php esc_attr_e( 'Insert Tag', 'verena-presence' ); ?>">
					</div>
				</div>
				<?php
			},
			array( 'version' => '2' )
		);
	}
}
