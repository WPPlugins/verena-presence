<?php
/**
 * Plugin Name:       Verena Presence
 * Plugin URI:        https://verena.se/docs
 * Description:       Stops bots on your forms without puzzles: visitors prove they are human with their phone. Works with WordPress login and comments, Contact Form 7, WPForms and WooCommerce.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Verena
 * Author URI:        https://verena.se
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       verena-presence
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

define( 'VERENA_VERSION', '0.1.1' );
define( 'VERENA_FILE', __FILE__ );
define( 'VERENA_DIR', plugin_dir_path( __FILE__ ) );
define( 'VERENA_URL', plugin_dir_url( __FILE__ ) );

require_once VERENA_DIR . 'includes/class-verena-settings.php';
require_once VERENA_DIR . 'includes/class-verena-verifier.php';
require_once VERENA_DIR . 'includes/class-verena-widget.php';
require_once VERENA_DIR . 'includes/class-verena-drafts.php';
require_once VERENA_DIR . 'includes/class-verena-connect.php';
require_once VERENA_DIR . 'includes/class-verena-admin.php';
require_once VERENA_DIR . 'includes/class-verena-plugin.php';
require_once VERENA_DIR . 'includes/functions.php';

Verena_Plugin::instance()->boot();
