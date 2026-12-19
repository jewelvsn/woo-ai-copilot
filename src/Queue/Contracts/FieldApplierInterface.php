<?php
/**
 * Field applier contract.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue\Contracts;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

interface FieldApplierInterface {
	/**
	 * Object type this applier handles, e.g. product, review.
	 */
	public function getObjectType(): string;

	/**
	 * Allowlisted field names.
	 *
	 * @return array<int, string>
	 */
	public function getFields(): array;

	/**
	 * Whether the target object exists.
	 */
	public function exists( int $object_id ): bool;

	/**
	 * Read the live value for snapshots and conflict detection.
	 *
	 * @return mixed|WP_Error
	 */
	public function read( int $object_id, string $field ): mixed;

	/**
	 * Validate a proposed value without writing.
	 *
	 * @param mixed $value Proposed value.
	 * @return true|WP_Error
	 */
	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error;

	/**
	 * Write the value and return the actually applied value.
	 *
	 * @param mixed $value Sanitized value.
	 * @return mixed|WP_Error
	 */
	public function write( int $object_id, string $field, mixed $value ): mixed;

	/**
	 * Restore a previously captured snapshot value.
	 *
	 * @param array<string, mixed> $snapshot Snapshot payload.
	 * @return true|WP_Error
	 */
	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error;
}
