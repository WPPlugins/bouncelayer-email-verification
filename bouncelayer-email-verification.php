<?php
/**
 * Plugin Name:       BounceLayer Email Verification
 * Description:       Stops fake, throwaway and mistyped email addresses in WordPress, WooCommerce, Contact Form 7, WPForms, Gravity Forms and Elementor forms. Real visitors are never blocked when the service is slow.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            BounceLayer
 * Author URI:        https://bouncelayer.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bouncelayer-email-verification
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOUNCELAYER_VERSION', '1.0.0' );
define( 'BOUNCELAYER_FILE', __FILE__ );
define( 'BOUNCELAYER_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOUNCELAYER_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'BOUNCELAYER_API_BASE' ) ) {
	define( 'BOUNCELAYER_API_BASE', 'https://api.bouncelayer.com/api/v1' );
}

require_once BOUNCELAYER_DIR . 'includes/class-bouncelayer-settings.php';
require_once BOUNCELAYER_DIR . 'includes/class-bouncelayer-api.php';
require_once BOUNCELAYER_DIR . 'includes/class-bouncelayer-checker.php';
require_once BOUNCELAYER_DIR . 'includes/class-bouncelayer-integrations.php';

if ( is_admin() ) {
	require_once BOUNCELAYER_DIR . 'includes/class-bouncelayer-admin.php';
	BounceLayer_Admin::init();
}

add_action( 'plugins_loaded', array( 'BounceLayer_Integrations', 'init' ) );

register_activation_hook( __FILE__, array( 'BounceLayer_Settings', 'activate' ) );

/**
 * Checks one email address with the plugin's rules.
 *
 * Developers can call this from their own forms. It returns an array with
 * `action` ("allow" or "block"), `reason`, `message` and `suggestion`.
 *
 * @param string $email   Address to check.
 * @param string $context Short name of the form, for example "my-signup".
 * @return array
 */
function bouncelayer_check_email( $email, $context = 'custom' ) {
	return BounceLayer_Checker::check( $email, $context );
}
