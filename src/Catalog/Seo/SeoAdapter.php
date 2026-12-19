<?php
/**
 * SEO plugin adapter: Yoast, Rank Math, AIOSEO, or _wac_seo_* fallback.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Catalog\Seo;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SeoAdapter {
	public function getProvider(): string {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}

		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}

		return 'fallback';
	}

	public function getKey( string $field ): string {
		$provider = $this->getProvider();
		$map      = array(
			'yoast'     => array(
				'title'       => '_yoast_wpseo_title',
				'description' => '_yoast_wpseo_metadesc',
			),
			'rankmath'  => array(
				'title'       => 'rank_math_title',
				'description' => 'rank_math_description',
			),
			'aioseo'    => array(
				'title'       => '_aioseo_title',
				'description' => '_aioseo_description',
			),
			'fallback'  => array(
				'title'       => '_wac_seo_title',
				'description' => '_wac_seo_description',
			),
		);

		$keys = $map[ $provider ] ?? $map['fallback'];
		$keys = (array) apply_filters( 'wac_seo_meta_keys', $keys, $provider );
		$key  = isset( $keys[ $field ] ) ? (string) $keys[ $field ] : $map['fallback'][ $field ];

		return '' !== $key ? $key : $map['fallback'][ $field ];
	}

	public function getTitle( int $product_id ): string {
		$value = get_post_meta( $product_id, $this->getKey( 'title' ), true );
		return is_string( $value ) ? $value : '';
	}

	public function getDescription( int $product_id ): string {
		$value = get_post_meta( $product_id, $this->getKey( 'description' ), true );
		return is_string( $value ) ? $value : '';
	}

	public function setTitle( int $product_id, string $value ): void {
		update_post_meta( $product_id, $this->getKey( 'title' ), $value );
	}

	public function setDescription( int $product_id, string $value ): void {
		update_post_meta( $product_id, $this->getKey( 'description' ), $value );
	}

	/**
	 * Frontend fallback output when no SEO plugin owns the meta tags.
	 */
	public function registerFrontendHooks(): void {
		if ( 'fallback' === $this->getProvider() ) {
			add_filter( 'document_title_parts', array( $this, 'filterDocumentTitle' ) );
			add_action( 'wp_head', array( $this, 'outputMetaDescription' ), 1 );
		}

		if ( 'aioseo' === $this->getProvider() ) {
			add_filter( 'aioseo_title', array( $this, 'filterAioseoTitle' ), 10, 2 );
			add_filter( 'aioseo_description', array( $this, 'filterAioseoDescription' ), 10, 2 );
		}
	}

	/**
	 * @param array<string, string> $parts Title parts.
	 * @return array<string, string>
	 */
	public function filterDocumentTitle( array $parts ): array {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $parts;
		}

		$product_id = get_queried_object_id();
		$title      = $this->getTitle( $product_id );

		if ( '' !== $title ) {
			$parts['title'] = $title;
		}

		return $parts;
	}

	public function outputMetaDescription(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$description = $this->getDescription( get_queried_object_id() );

		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
	}

	/**
	 * @param mixed $title Current title.
	 * @param mixed $post  Post object.
	 */
	public function filterAioseoTitle( mixed $title, mixed $post = null ): mixed {
		$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;

		if ( $post_id > 0 && 'product' === get_post_type( $post_id ) ) {
			$custom = $this->getTitle( $post_id );
			if ( '' !== $custom ) {
				return $custom;
			}
		}

		return $title;
	}

	/**
	 * @param mixed $description Current description.
	 * @param mixed $post        Post object.
	 */
	public function filterAioseoDescription( mixed $description, mixed $post = null ): mixed {
		$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;

		if ( $post_id > 0 && 'product' === get_post_type( $post_id ) ) {
			$custom = $this->getDescription( $post_id );
			if ( '' !== $custom ) {
				return $custom;
			}
		}

		return $description;
	}
}
