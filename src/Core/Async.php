<?php
/**
 * Grouped Action Scheduler helpers. Never fatal when Action Scheduler is missing.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class Async {
	public const GROUP = 'woo-ai-copilot';

	public static function isAvailable(): bool {
		return function_exists( 'as_enqueue_async_action' )
			&& function_exists( 'as_schedule_recurring_action' )
			&& function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * @param array<int, mixed> $args Action args.
	 * @return int|WP_Error Action id.
	 */
	public static function enqueue( string $hook, array $args = array(), int $when = 0 ): int|WP_Error {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return new WP_Error(
				'wac_action_scheduler_missing',
				__( 'Action Scheduler is unavailable. Make sure WooCommerce is active and its scheduled actions are working.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		$id = as_enqueue_async_action( $hook, $args, self::GROUP, false, $when );

		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return new WP_Error( 'wac_async_enqueue_failed', __( 'The background job could not be scheduled.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		return (int) $id;
	}

	/**
	 * @param array<int, mixed> $args Action args.
	 * @return int|WP_Error Action id.
	 */
	public static function scheduleRecurring( string $hook, int $timestamp, int $interval, array $args = array() ): int|WP_Error {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return new WP_Error(
				'wac_action_scheduler_missing',
				__( 'Action Scheduler is unavailable.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, self::GROUP ) ) {
			return 0;
		}

		$id = as_schedule_recurring_action( $timestamp, max( 300, $interval ), $hook, $args, self::GROUP, false );

		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return new WP_Error( 'wac_async_schedule_failed', __( 'The recurring job could not be scheduled.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		return (int) $id;
	}

	/**
	 * @param array<int, mixed> $args Action args.
	 */
	public static function hasScheduled( string $hook, array $args = array() ): bool {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}

		return (bool) as_has_scheduled_action( $hook, $args, self::GROUP );
	}

	/**
	 * @param array<int, mixed> $args Action args.
	 */
	public static function unschedule( string $hook, array $args = array() ): void {
		if ( function_exists( 'as_unschedule_action' ) ) {
			as_unschedule_action( $hook, $args, self::GROUP );
			return;
		}

		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( $hook, $args );
		}
	}

	/**
	 * @param array<int, mixed> $args Action args.
	 */
	public static function nextScheduled( string $hook, array $args = array() ): ?int {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return null;
		}

		$next = as_next_scheduled_action( $hook, $args, self::GROUP );

		return is_numeric( $next ) && (int) $next > 0 ? (int) $next : null;
	}
}
