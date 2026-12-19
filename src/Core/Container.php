<?php
/**
 * Lightweight dependency injection container.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Closure;
use RuntimeException;

final class Container {
	/**
	 * @var array<string, array{factory: Closure, singleton: bool}>
	 */
	private array $bindings = array();

	/**
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	public function bind( string $id, Closure $factory, bool $singleton = false ): void {
		$this->bindings[ $id ] = array(
			'factory'   => $factory,
			'singleton' => $singleton,
		);
	}

	public function singleton( string $id, Closure $factory ): void {
		$this->bind( $id, $factory, true );
	}

	public function has( string $id ): bool {
		return isset( $this->bindings[ $id ] ) || isset( $this->instances[ $id ] );
	}

	/**
	 * @template T
	 * @param class-string<T>|string $id
	 * @return T|mixed
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->bindings[ $id ] ) ) {
			throw new RuntimeException( sprintf( 'WooAICopilot container has no binding for %s.', $id ) );
		}

		$binding  = $this->bindings[ $id ];
		$instance = ( $binding['factory'] )( $this );

		if ( $binding['singleton'] ) {
			$this->instances[ $id ] = $instance;
		}

		return $instance;
	}
}
