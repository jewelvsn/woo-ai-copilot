<?php
/**
 * Service provider contract.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core\Contracts;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Container;

interface ServiceProviderInterface {
	/**
	 * Register bindings. Do not execute hooks that perform I/O here.
	 */
	public function register( Container $container ): void;

	/**
	 * Boot hooks and services after all providers registered.
	 */
	public function boot( Container $container ): void;
}
