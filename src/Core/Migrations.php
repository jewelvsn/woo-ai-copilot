<?php
/**
 * Ordered, non-destructive schema migrations.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migrations {
	/**
	 * @var array<string, string>
	 */
	private const MIGRATIONS = array(
		'1.0.0' => 'migrateTo100',
	);

	public static function run(): bool {
		$current = (string) get_option( 'wac_db_version', '0.0.0' );

		if ( version_compare( $current, WAC_DB_VERSION, '>=' ) ) {
			return true;
		}

		foreach ( self::MIGRATIONS as $version => $method ) {
			if ( version_compare( $current, $version, '>=' ) ) {
				continue;
			}

			try {
				if ( ! self::{$method}() ) {
					throw new \RuntimeException( 'Migration returned false.' );
				}
			} catch ( \Throwable $exception ) {
				update_option( 'wac_migration_last_error', PrivacyScrubber::limit( $exception->getMessage(), 500 ), false );
				if ( function_exists( 'do_action' ) ) {
					do_action( 'wac_error', 'error', 'Schema migration failed.', array( 'version' => $version ) );
				}
				return false;
			}

			$current = $version;
			update_option( 'wac_db_version', $version, false );
		}

		delete_option( 'wac_migration_last_error' );
		return true;
	}

	private static function migrateTo100(): bool {
		Installer::createTables();
		Installer::addCapabilities();
		return true;
	}
}
