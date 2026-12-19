<?php
/**
 * Plugin Name:       WooCommerce AI Store Copilot
 * Plugin URI:        https://example.com/woo-ai-copilot
 * Description:       AI-powered catalog, search, review, and analytics copilot for WooCommerce with human approval and 30-day undo.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Zayaan
 * Author URI:        https://example.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woo-ai-copilot
 * Domain Path:       /languages
 * WC requires at least: 9.5
 * WC tested up to: 11.4
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WAC_VERSION', '1.0.0' );
define( 'WAC_DB_VERSION', '1.0.0' );
define( 'WAC_FILE', __FILE__ );
define( 'WAC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WAC_URL', plugin_dir_url( __FILE__ ) );

if ( PHP_VERSION_ID < 80200 ) {
	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'WooCommerce AI Store Copilot requires PHP 8.2 or newer. Please upgrade PHP before activating the plugin.', 'woo-ai-copilot' );
			echo '</p></div>';
		}
	);
	return;
}

$wac_composer_autoloader = WAC_DIR . 'vendor/autoload.php';
if ( is_readable( $wac_composer_autoloader ) ) {
	require_once $wac_composer_autoloader;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'WooAICopilot\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = WAC_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Declare compatibility with HPOS and Cart/Checkout blocks.
 */
function wac_declare_woocommerce_compatibility(): void {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WAC_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WAC_FILE, true );
}
add_action( 'before_woocommerce_init', 'wac_declare_woocommerce_compatibility' );

/**
 * Admin notice when WooCommerce is not active.
 */
function wac_woocommerce_missing_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'WooCommerce AI Store Copilot requires WooCommerce to be installed and active.', 'woo-ai-copilot' );
	echo '</p></div>';
}

/**
 * Activate plugin.
 */
function wac_activate_plugin(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wac_woocommerce_missing_notice' );
		return;
	}

	\WooAICopilot\Core\Installer::activate();
}
register_activation_hook( __FILE__, 'wac_activate_plugin' );

/**
 * Deactivate plugin.
 */
function wac_deactivate_plugin(): void {
	if ( class_exists( '\WooAICopilot\Core\Installer' ) ) {
		\WooAICopilot\Core\Installer::deactivate();
	}
}
register_deactivation_hook( __FILE__, 'wac_deactivate_plugin' );

/**
 * Bootstrap after all plugins have loaded.
 */
function wac_bootstrap_plugin(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wac_woocommerce_missing_notice' );
		return;
	}

	\WooAICopilot\Core\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'wac_bootstrap_plugin', 20 );

/**
 * Load translations.
 */
function wac_load_textdomain(): void {
	load_plugin_textdomain( 'woo-ai-copilot', false, dirname( plugin_basename( WAC_FILE ) ) . '/languages' );
}
add_action( 'init', 'wac_load_textdomain' );
