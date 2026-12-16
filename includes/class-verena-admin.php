<?php
/**
 * Settings → Verena.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * The settings page, its notices and the Site Health check.
 */
class Verena_Admin {

	const SLUG = 'verena';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'key_notice' ) );
		add_action( 'admin_post_verena_test', array( __CLASS__, 'test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VERENA_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'site_health' ) );
	}

	/**
	 * The page's URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Adds the page.
	 */
	public static function menu() {
		add_options_page( 'Verena', 'Verena', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			'verena',
			Verena_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Cleans what the form sent. The keys are kept when their fields come back empty,
	 * so saving the other settings never clears them.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( Verena_Settings::writing() && is_array( $input ) ) {
			return $input;
		}
		$old   = Verena_Settings::all();
		$input = is_array( $input ) ? $input : array();
		$out   = $old;

		foreach ( array( 'site_key', 'secret_key' ) as $key ) {
			if ( isset( $input[ $key ] ) && '' !== trim( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $input[ $key ] );
			}
		}
		$out['forms']          = array_values( array_intersect( array_keys( Verena_Settings::forms() ), (array) ( $input['forms'] ?? array() ) ) );
		$out['theme']          = in_array( $input['theme'] ?? '', array( 'light', 'dark', 'auto' ), true ) ? $input['theme'] : 'auto';
		$out['skip_logged_in'] = ! empty( $input['skip_logged_in'] );
		$out['drafts']         = ! empty( $input['drafts'] );
		$out['drafts_ttl']     = max( 5, min( 60, (int) ( $input['drafts_ttl'] ?? 15 ) ) );
		$out['drafts_skip']    = sanitize_textarea_field( substr( (string) ( $input['drafts_skip'] ?? '' ), 0, 2000 ) );
		$out['fail_open']      = ! empty( $input['fail_open'] );
		return $out;
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'verena-presence' ) . '</a>' );
		return $links;
	}

	/**
	 * A notice when Verena has turned down the site's secret key: forms can't be sent until it is fixed.
	 */
	public static function key_notice() {
		if ( current_user_can( 'manage_options' ) && get_option( 'verena_secret_rejected' ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>Verena</strong> — %s <a href="%s">%s</a></p></div>',
				esc_html__( 'Verena turned down this site\'s secret key, so forms with the human check can\'t be sent. Logins still work.', 'verena-presence' ),
				esc_url( self::page_url() ),
				esc_html__( 'Fix the keys', 'verena-presence' )
			);
		}
	}

	/**
	 * Test connection button.
	 */
	public static function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'verena-presence' ), 403 );
		}
		check_admin_referer( 'verena_test' );
		$ok = Verena_Verifier::test_connection();
		if ( is_wp_error( $ok ) ) {
			set_transient( 'verena_test_error_' . get_current_user_id(), $ok->get_error_message(), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'verena_notice', is_wp_error( $ok ) ? 'test_failed' : 'test_ok', self::page_url() ) );
		exit;
	}

	/**
	 * The notice after a redirect back here.
	 */
	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code     = isset( $_GET['verena_notice'] ) ? sanitize_key( wp_unslash( $_GET['verena_notice'] ) ) : '';
		$messages = array(
			'connected'      => array( 'success', __( 'Connected. Verena made a key pair for this site. Pick the forms to protect below, then try one in a private window.', 'verena-presence' ) ),
			'disconnected'   => array( 'info', __( 'Disconnected. The keys are still in your Verena dashboard, where you can delete them.', 'verena-presence' ) ),
			'cancelled'      => array( 'warning', __( 'Connecting was cancelled.', 'verena-presence' ) ),
			'connect_failed' => array( 'error', __( 'Connecting didn\'t work. Try again, or create the keys by hand below.', 'verena-presence' ) ),
			'test_ok'        => array( 'success', __( 'Verena accepted the secret key. The connection works.', 'verena-presence' ) ),
			'test_failed'    => array( 'error', (string) get_transient( 'verena_test_error_' . get_current_user_id() ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/**
	 * The page.
	 */
	public static function page() {
		$s          = Verena_Settings::all();
		$configured = Verena_Settings::is_configured();
		$opt        = Verena_Settings::OPTION;
		$from_const = defined( 'VERENA_SECRET_KEY' );
		wp_enqueue_style( 'verena-admin', VERENA_URL . 'assets/css/admin.css', array(), VERENA_VERSION );
		?>
		<div class="wrap verena-admin">
			<h1>Verena</h1>
			<?php self::notice(); ?>
			<?php if ( Verena_Settings::disabled() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The human check is turned off by VERENA_DISABLED in wp-config.php: forms show no check and are not checked.', 'verena-presence' ); ?></p></div>
			<?php endif; ?>

			<section class="verena-card">
				<h2><?php esc_html_e( 'Connection', 'verena-presence' ); ?></h2>
				<?php if ( $configured ) : ?>
					<p class="verena-status verena-status--ok">
						<?php
						printf(
							/* translators: 1: site key prefix, 2: site origin. */
							esc_html__( 'Connected with site key %1$s for %2$s.', 'verena-presence' ),
							'<code>' . esc_html( substr( Verena_Settings::site_key(), 0, 14 ) ) . '…</code>',
							'<code>' . esc_html( Verena_Settings::site_origin() ) . '</code>'
						);
						?>
					</p>
					<p>
						<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=verena_test' ), 'verena_test' ) ); ?>"><?php esc_html_e( 'Test connection', 'verena-presence' ); ?></a>
						<a class="button" href="<?php echo esc_url( Verena_Settings::api_url() . '/account' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the Verena dashboard', 'verena-presence' ); ?></a>
						<?php if ( ! defined( 'VERENA_SITE_KEY' ) && ! $from_const ) : ?>
							<a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=verena_disconnect' ), 'verena_disconnect' ) ); ?>"><?php esc_html_e( 'Disconnect', 'verena-presence' ); ?></a>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'Sign in to Verena with GitHub or GitLab and confirm: Verena creates a key pair for this site and sends it back here. No copying keys.', 'verena-presence' ); ?></p>
					<p><a class="button button-primary button-hero" href="<?php echo esc_url( Verena_Connect::start_url() ); ?>"><?php esc_html_e( 'Connect to Verena', 'verena-presence' ); ?></a></p>
					<?php if ( 0 !== strpos( Verena_Settings::site_origin(), 'https://' ) && false === strpos( Verena_Settings::site_origin(), '://localhost' ) ) : ?>
						<p class="description"><?php esc_html_e( 'The widget needs HTTPS (or localhost). This site\'s address starts with http://.', 'verena-presence' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<form method="post" action="options.php">
				<?php settings_fields( 'verena' ); ?>

				<details class="verena-card"<?php echo $configured ? '' : ' open'; ?>>
					<summary><h2><?php esc_html_e( 'Keys by hand', 'verena-presence' ); ?></h2></summary>
					<p>
						<?php
						printf(
							/* translators: %s: link to the Verena dashboard. */
							esc_html__( 'Or %s, with this site\'s address as the allowed origin, and paste both keys here.', 'verena-presence' ),
							'<a href="' . esc_url( Verena_Connect::manual_keys_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'create a key pair in the Verena dashboard', 'verena-presence' ) . '</a>'
						);
						?>
						<code><?php echo esc_html( Verena_Settings::site_origin() ); ?></code>
					</p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="verena-site-key"><?php esc_html_e( 'Site key', 'verena-presence' ); ?></label></th>
							<td><input id="verena-site-key" class="regular-text code" name="<?php echo esc_attr( $opt ); ?>[site_key]" value="<?php echo esc_attr( $s['site_key'] ); ?>" placeholder="site_…" autocomplete="off" <?php disabled( defined( 'VERENA_SITE_KEY' ) ); ?>></td>
						</tr>
						<tr>
							<th scope="row"><label for="verena-secret-key"><?php esc_html_e( 'Secret key', 'verena-presence' ); ?></label></th>
							<td>
								<input id="verena-secret-key" class="regular-text code" type="password" name="<?php echo esc_attr( $opt ); ?>[secret_key]" value="" placeholder="<?php echo esc_attr( Verena_Settings::secret_key() ? __( 'Saved — leave empty to keep', 'verena-presence' ) : 'sk_…' ); ?>" autocomplete="new-password" <?php disabled( $from_const ); ?>>
								<p class="description">
									<?php
									echo $from_const
										? esc_html__( 'Set by VERENA_SECRET_KEY in wp-config.php.', 'verena-presence' )
										: esc_html__( 'To keep it out of the database, define VERENA_SECRET_KEY in wp-config.php instead.', 'verena-presence' );
									?>
								</p>
							</td>
						</tr>
					</table>
				</details>

				<section class="verena-card">
					<h2><?php esc_html_e( 'Forms', 'verena-presence' ); ?></h2>
					<fieldset>
						<?php
						foreach ( Verena_Settings::forms() as $key => $label ) :
							$woo = 0 === strpos( $key, 'woo_' );
							if ( $woo && ! class_exists( 'WooCommerce' ) ) {
								continue;
							}
							?>
							<label class="verena-check"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[forms][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['forms'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<?php if ( defined( 'WPCF7_VERSION' ) ) : ?>
						<p><strong>Contact Form 7:</strong> <?php esc_html_e( 'add the [verena] tag to a form, above the submit button.', 'verena-presence' ); ?></p>
					<?php endif; ?>
					<?php if ( function_exists( 'wpforms' ) ) : ?>
						<p><strong>WPForms:</strong> <?php esc_html_e( 'add the "Verena human check" field to a form.', 'verena-presence' ); ?></p>
					<?php endif; ?>
					<p><strong><?php esc_html_e( 'Any other form:', 'verena-presence' ); ?></strong> <?php esc_html_e( 'the Verena block or the [verena] shortcode shows the check, and verena_verify_request() checks it in your PHP.', 'verena-presence' ); ?></p>
				</section>

				<section class="verena-card">
					<h2><?php esc_html_e( 'Options', 'verena-presence' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Theme', 'verena-presence' ); ?></th>
							<td>
								<select name="<?php echo esc_attr( $opt ); ?>[theme]">
									<?php
									foreach ( array(
										'auto'  => __( 'Follow the visitor\'s system', 'verena-presence' ),
										'light' => __( 'Light', 'verena-presence' ),
										'dark'  => __( 'Dark', 'verena-presence' ),
									) as $value => $label ) :
										?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['theme'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Logged-in users', 'verena-presence' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[skip_logged_in]" value="1" <?php checked( $s['skip_logged_in'] ); ?>> <?php esc_html_e( 'Skip the check for logged-in users (comments, checkout, forms)', 'verena-presence' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'iPhone redirects', 'verena-presence' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[drafts]" value="1" <?php checked( $s['drafts'] ); ?>> <?php esc_html_e( 'Fill the form in again when a visitor comes back from verifying on an iPhone', 'verena-presence' ); ?></label>
								<p class="description">
									<?php esc_html_e( 'What they typed is kept on this server, encrypted, for at most', 'verena-presence' ); ?>
									<input type="number" min="5" max="60" class="small-text" name="<?php echo esc_attr( $opt ); ?>[drafts_ttl]" value="<?php echo esc_attr( $s['drafts_ttl'] ); ?>">
									<?php esc_html_e( 'minutes, and removed once it is restored or the form is sent. Passwords, payment fields and files are never kept.', 'verena-presence' ); ?>
								</p>
								<p>
									<label for="verena-drafts-skip"><?php esc_html_e( 'Never keep these fields', 'verena-presence' ); ?></label><br>
									<textarea id="verena-drafts-skip" class="regular-text code" rows="3" name="<?php echo esc_attr( $opt ); ?>[drafts_skip]"><?php echo esc_textarea( $s['drafts_skip'] ); ?></textarea>
								</p>
								<p class="description"><?php esc_html_e( 'One field name per line. A field is left out when its name contains one of them.', 'verena-presence' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'If Verena can\'t be reached', 'verena-presence' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fail_open]" value="1" <?php checked( $s['fail_open'] ); ?>> <?php esc_html_e( 'Let forms through (not recommended: bots get through too)', 'verena-presence' ); ?></label></td>
						</tr>
					</table>
				</section>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Site Health: whether the site is connected and Verena answers.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function site_health( $tests ) {
		$tests['direct']['verena'] = array(
			'label' => 'Verena',
			'test'  => array( __CLASS__, 'site_health_test' ),
		);
		return $tests;
	}

	/**
	 * The Site Health test.
	 *
	 * @return array
	 */
	public static function site_health_test() {
		$ok     = Verena_Verifier::test_connection();
		$result = array(
			'label'       => is_wp_error( $ok ) ? __( 'Verena can\'t check your forms', 'verena-presence' ) : __( 'Verena is connected', 'verena-presence' ),
			'status'      => is_wp_error( $ok ) ? 'critical' : 'good',
			'badge'       => array(
				'label' => 'Verena',
				'color' => is_wp_error( $ok ) ? 'red' : 'blue',
			),
			'description' => '<p>' . esc_html( is_wp_error( $ok ) ? $ok->get_error_message() : __( 'Verena accepts this site\'s secret key.', 'verena-presence' ) ) . '</p>',
			'actions'     => '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Verena settings', 'verena-presence' ) . '</a>',
			'test'        => 'verena',
		);
		return $result;
	}
}
