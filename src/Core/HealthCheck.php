<?php
/**
 * Health and dependency diagnostics.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HealthCheck {
	private Settings $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getStatus(): array {
		global $wpdb;

		$checks = array();

		$checks['php'] = array(
			'ok'      => version_compare( PHP_VERSION, '8.2.0', '>=' ),
			'label'   => 'PHP 8.2+',
			'detail'  => PHP_VERSION,
		);

		$checks['wordpress'] = array(
			'ok'     => version_compare( get_bloginfo( 'version' ), '6.6', '>=' ),
			'label'  => 'WordPress 6.6+',
			'detail' => get_bloginfo( 'version' ),
		);

		$checks['woocommerce'] = array(
			'ok'     => defined( 'WC_VERSION' ),
			'label'  => 'WooCommerce',
			'detail' => defined( 'WC_VERSION' ) ? (string) WC_VERSION : __( 'Not detected', 'woo-ai-copilot' ),
		);

		$table      = Installer::table( 'approval_queue' );
		$tableFound = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		$checks['database'] = array(
			'ok'     => $tableFound === $table && version_compare( (string) get_option( 'wac_db_version', '0.0.0' ), WAC_DB_VERSION, '>=' ),
			'label'  => 'Database schema',
			'detail' => (string) get_option( 'wac_db_version', '0.0.0' ),
		);

		$checks['action_scheduler'] = array(
			'ok'     => function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' ),
			'label'  => 'Action Scheduler',
			'detail' => function_exists( 'as_enqueue_async_action' ) ? __( 'Available', 'woo-ai-copilot' ) : __( 'Unavailable', 'woo-ai-copilot' ),
		);

		$checks['encryption'] = array(
			'ok'     => $this->settings->publicSettings()['encryption_available'] ?? false,
			'label'  => 'Credential encryption',
			'detail' => __( 'AES-256-GCM/Sodium', 'woo-ai-copilot' ),
		);

		$checks['provider'] = array(
			'ok'     => $this->settings->providerConfigured(),
			'label'  => 'AI provider',
			'detail' => $this->settings->provider() . ' / ' . $this->settings->model(),
		);

		$checks['aivmcp'] = array(
			'ok'     => true,
			'label'  => 'AI MCP integration',
			'detail' => function_exists( 'aivmcp_get_ai_client' ) ? __( 'Detected (optional)', 'woo-ai-copilot' ) : __( 'Standalone mode', 'woo-ai-copilot' ),
		);

		$jobsTable = Installer::table( 'job_state' );
		$failed    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$jobsTable} WHERE status = %s", 'failed' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$checks['jobs'] = array(
			'ok'     => 0 === $failed,
			'label'  => 'Background jobs',
			'detail' => sprintf( _n( '%d failed job', '%d failed jobs', $failed, 'woo-ai-copilot' ), $failed ),
		);

		$migrationError = (string) get_option( 'wac_migration_last_error', '' );
		$checks['migration'] = array(
			'ok'     => '' === $migrationError,
			'label'  => 'Migrations',
			'detail' => '' === $migrationError ? __( 'Up to date', 'woo-ai-copilot' ) : $migrationError,
		);

		$healthy = true;
		foreach ( $checks as $check ) {
			if ( empty( $check['ok'] ) ) {
				$healthy = false;
			}
		}

		return array(
			'healthy'    => $healthy,
			'plugin'     => WAC_VERSION,
			'generated_at' => gmdate( 'c' ),
			'checks'     => $checks,
		);
	}
}
