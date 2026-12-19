<?php
/**
 * Field applier registry.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Queue\Contracts\FieldApplierInterface;

final class FieldApplierRegistry {
	/**
	 * @var array<string, array<string, FieldApplierInterface>>
	 */
	private array $appliers = array();

	public function register( FieldApplierInterface $applier ): void {
		foreach ( $applier->getFields() as $field ) {
			$this->appliers[ $applier->getObjectType() ][ $field ] = $applier;
		}
	}

	public function get( string $object_type, string $field ): ?FieldApplierInterface {
		return $this->appliers[ $object_type ][ $field ] ?? null;
	}

	/**
	 * @return array<string, array<string, FieldApplierInterface>>
	 */
	public function all(): array {
		return $this->appliers;
	}

	/**
	 * @return array<int, string>
	 */
	public function fieldsFor( string $object_type ): array {
		return array_keys( $this->appliers[ $object_type ] ?? array() );
	}
}
