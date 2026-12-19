<?php
/**
 * Installer, schema and lifecycle.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'wac_' . $name;
	}

	public static function activate(): void {
		self::createTables();
		self::addCapabilities();

		if ( false === get_option( 'wac_settings', false ) ) {
			add_option( 'wac_settings', Settings::defaults(), '', false );
		}

		update_option( 'wac_db_version', WAC_DB_VERSION, false );
		self::scheduleMaintenance();
	}

	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'woo-ai-copilot' );
		}

		foreach ( array( 'wac_prune_retention', 'wac_prune_jobs', 'wac_weekly_audit', 'wac_autopilot_backfill', 'wac_autopilot_briefing', 'wac_autopilot_zero_search_digest' ) as $hook ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( $hook );
			}
		}
	}

	public static function maybeUpgrade(): void {
		$current = (string) get_option( 'wac_db_version', '0.0.0' );
		if ( version_compare( $current, WAC_DB_VERSION, '<' ) ) {
			Migrations::run();
		}
	}

	public static function createTables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$approval = self::table( 'approval_queue' );
		$snapshots = self::table( 'snapshots' );
		$searches = self::table( 'zero_searches' );
		$usage = self::table( 'usage_logs' );
		$jobs = self::table( 'job_state' );

		$sql = array();

		$sql[] = "CREATE TABLE {$approval} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			module varchar(64) NOT NULL,
			object_type varchar(64) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			field_name varchar(128) NOT NULL,
			before_json longtext NULL,
			after_json longtext NULL,
			before_hash varchar(64) NOT NULL DEFAULT '',
			base_hash varchar(64) NOT NULL DEFAULT '',
			dedupe_key varchar(191) NOT NULL DEFAULT '',
			batch_id varchar(64) NULL,
			origin varchar(32) NOT NULL DEFAULT 'manual',
			mode varchar(32) NOT NULL DEFAULT 'queue',
			status varchar(32) NOT NULL DEFAULT 'pending',
			error_info text NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			reviewed_by bigint(20) unsigned NULL,
			created_at datetime NOT NULL,
			reviewed_at datetime NULL,
			applied_at datetime NULL,
			PRIMARY KEY  (id),
			KEY idx_status (status),
			KEY idx_status_created (status,created_at),
			KEY idx_created_at (created_at),
			KEY idx_object (object_type,object_id,status),
			KEY idx_dedupe (dedupe_key),
			KEY idx_batch (batch_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$snapshots} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			queue_id bigint(20) unsigned NOT NULL,
			object_type varchar(64) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			field_name varchar(128) NOT NULL,
			snapshot_json longtext NOT NULL,
			applied_json longtext NULL,
			checksum varchar(64) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'active',
			rolled_back_by bigint(20) unsigned NULL,
			rolled_back_at datetime NULL,
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_queue (queue_id),
			KEY idx_expires (expires_at),
			KEY idx_object (object_type,object_id),
			KEY idx_status (status)
		) {$charset};";

		$sql[] = "CREATE TABLE {$searches} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			query_term varchar(255) NOT NULL,
			normalized_term varchar(191) NOT NULL,
			hit_count int(10) unsigned NOT NULL DEFAULT 1,
			last_searched_at datetime NOT NULL,
			resolved_status varchar(32) NOT NULL DEFAULT 'unresolved',
			suggestion_json longtext NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_normalized (normalized_term),
			KEY idx_resolved (resolved_status),
			KEY idx_hits (hit_count),
			KEY idx_last (last_searched_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$usage} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NULL,
			provider varchar(64) NOT NULL,
			model varchar(128) NOT NULL,
			prompt_tokens int(10) unsigned NOT NULL DEFAULT 0,
			completion_tokens int(10) unsigned NOT NULL DEFAULT 0,
			estimated_cost_usd decimal(12,6) NOT NULL DEFAULT 0.000000,
			cost_source varchar(32) NOT NULL DEFAULT 'estimated',
			action_type varchar(64) NOT NULL,
			outcome varchar(32) NOT NULL DEFAULT 'success',
			shared_key tinyint(1) NOT NULL DEFAULT 0,
			request_id varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_created_at (created_at),
			KEY idx_provider_date (provider,created_at),
			KEY idx_action (action_type),
			KEY idx_shared (shared_key)
		) {$charset};";

		$sql[] = "CREATE TABLE {$jobs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_type varchar(64) NOT NULL,
			batch_id varchar(64) NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'queued',
			cursor_value bigint(20) unsigned NOT NULL DEFAULT 0,
			total_items int(10) unsigned NOT NULL DEFAULT 0,
			processed_items int(10) unsigned NOT NULL DEFAULT 0,
			failed_items int(10) unsigned NOT NULL DEFAULT 0,
			args_json longtext NULL,
			locked_until datetime NULL,
			last_error text NULL,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			completed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_batch (batch_id),
			KEY idx_type_status (job_type,status),
			KEY idx_status (status)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	public static function addCapabilities(): void {
		$roles = array( 'administrator', 'shop_manager' );
		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( 'wac_manage_copilot' );
				$role->add_cap( 'wac_rollback_copilot' );
			}
		}
	}

	public static function scheduleMaintenance(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}

		if ( ! as_has_scheduled_action( 'wac_prune_retention', array(), 'woo-ai-copilot' ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'wac_prune_retention', array(), 'woo-ai-copilot' );
		}
	}

	public static function dropTables(): void {
		global $wpdb;
		foreach ( array( 'approval_queue', 'snapshots', 'zero_searches', 'usage_logs', 'job_state' ) as $table ) {
			$name = self::table( $table );
			$wpdb->query( "DROP TABLE IF EXISTS `{$name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}
}
