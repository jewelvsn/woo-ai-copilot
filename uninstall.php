<?php
/**
 * Uninstall handler.
 *
 * Data is removed only when the merchant opted in.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'WAC_FILE' ) ) {
	define( 'WAC_FILE', __FILE__ );
}

$wac_delete_data = get_option( 'wac_settings', array() );
$wac_delete_data = is_array( $wac_delete_data ) && ! empty( $wac_delete_data['delete_data_on_uninstall'] );

/**
 * Allow hosts to force cleanup without exposing a UI option.
 */
$wac_delete_data = (bool) apply_filters( 'wac_delete_data_on_uninstall', $wac_delete_data );

if ( ! $wac_delete_data ) {
	return;
}

$wac_sites = array( get_current_blog_id() );
if ( is_multisite() ) {
	$wac_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
}

foreach ( $wac_sites as $wac_site_id ) {
	switch_to_blog( (int) $wac_site_id );

	global $wpdb;

	$wac_tables = array(
		$wpdb->prefix . 'wac_approval_queue',
		$wpdb->prefix . 'wac_snapshots',
		$wpdb->prefix . 'wac_zero_searches',
		$wpdb->prefix . 'wac_usage_logs',
		$wpdb->prefix . 'wac_job_state',
	);

	foreach ( $wac_tables as $wac_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$wac_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are generated from $wpdb->prefix.
	}

	$wac_options = array(
		'wac_settings',
		'wac_db_version',
		'wac_encryption_key_fingerprint',
		'wac_catalog_scan',
		'wac_weekly_audit',
		'wac_daily_briefing',
		'wac_migration_last_error',
		'wac_aivmcp_compatibility',
		'wac_zero_search_suggestions',
	);

	foreach ( $wac_options as $wac_option ) {
		delete_option( $wac_option );
	}

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'wac_transient_' ) . '%',
			$wpdb->esc_like( '_transient_wac_' ) . '%'
		)
	);

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( '_transient_timeout_wac_' ) . '%'
		)
	);

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'woo-ai-copilot' );
	}

	$wac_roles = wp_roles();
	foreach ( $wac_roles->roles as $wac_role_name => $wac_role_data ) {
		$wac_role = get_role( $wac_role_name );
		if ( $wac_role ) {
			$wac_role->remove_cap( 'wac_manage_copilot' );
			$wac_role->remove_cap( 'wac_rollback_copilot' );
		}
	}

	restore_current_blog();
}
