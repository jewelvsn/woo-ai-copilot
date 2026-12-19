<?php
/**
 * Admin menu and asset loading for the React SPA.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\RouterPresets;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;

final class AdminMenu {
	public const SLUG = 'wac-copilot';

	private Settings $settings;

	private IntegrationManager $integration;

	public function __construct( Settings $settings, IntegrationManager $integration ) {
		$this->settings    = $settings;
		$this->integration = $integration;
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'addMenu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function addMenu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'AI Store Copilot', 'woo-ai-copilot' ),
			__( 'AI Copilot', 'woo-ai-copilot' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' ),
			56
		);
	}

	/**
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'woocommerce_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}

		$build_dir = WAC_DIR . 'assets/admin/build/';
		$asset     = $build_dir . 'index.asset.php';
		$script    = $build_dir . 'index.js';
		$style     = 'index.css';

		if ( is_readable( $script ) ) {
			$deps = array( 'wp-element', 'wp-api-fetch', 'wp-i18n' );
			if ( is_readable( $asset ) ) {
				$meta = include $asset;
				if ( is_array( $meta ) && isset( $meta['dependencies'], $meta['version'] ) && is_array( $meta['dependencies'] ) ) {
					$deps = $meta['dependencies'];
				}
				$version = is_array( $meta ) && isset( $meta['version'] ) ? (string) $meta['version'] : WAC_VERSION;
			} else {
				$version = WAC_VERSION;
			}

			wp_enqueue_script(
				'wac-admin',
				WAC_URL . 'assets/admin/build/index.js',
				$deps,
				$version,
				true
			);

			wp_set_script_translations( 'wac-admin', 'woo-ai-copilot', WAC_DIR . 'languages' );

			wp_localize_script(
				'wac-admin',
				'wacAdmin',
				array(
					'restUrl'     => esc_url_raw( rest_url( 'wac-admin/v1' ) ),
					'nonce'       => wp_create_nonce( 'wp_rest' ),
					'pluginUrl'   => esc_url_raw( WAC_URL ),
					'adminUrl'    => esc_url_raw( admin_url() ),
					'version'     => WAC_VERSION,
					'settings'    => $this->settings->publicSettings(),
					'routerPresets' => RouterPresets::publicList(),
					'integration' => $this->integration->getCompatibilityStatus(),
					'user'        => array(
						'id'       => get_current_user_id(),
						'canManage'=> current_user_can( 'manage_woocommerce' ),
					),
				)
			);
		}

		if ( is_readable( $build_dir . $style ) ) {
			wp_enqueue_style( 'wac-admin', WAC_URL . 'assets/admin/build/' . $style, array(), WAC_VERSION );
		}
	}

	public function render(): void {
		if ( ! $this->settings->userCanAccess() ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'AI Store Copilot', 'woo-ai-copilot' ) . '</h1>';
			echo '<p>' . esc_html__( 'Your role does not have access to the AI Copilot. Ask an administrator to grant access.', 'woo-ai-copilot' ) . '</p></div>';
			return;
		}

		$built = is_readable( WAC_DIR . 'assets/admin/build/index.js' );

		echo '<div class="wrap wac-admin-wrap">';
		echo '<div id="wac-admin-root">';
		if ( ! $built ) {
			echo '<div class="notice notice-warning inline"><p>';
			echo esc_html__( 'The admin app has not been built yet. Run "pnpm install && pnpm build" in the plugin directory to generate assets.', 'woo-ai-copilot' );
			echo '</p></div>';
		} else {
			echo '<p>' . esc_html__( 'Loading the AI Copilot…', 'woo-ai-copilot' ) . '</p>';
		}
		echo '<noscript>' . esc_html__( 'The AI Copilot admin app requires JavaScript.', 'woo-ai-copilot' ) . '</noscript>';
		echo '</div>';
		echo '</div>';
	}
}
