<?php
/**
 * Where saved maps live: an item of their own kind, not public, not in search, edited by anyone who can edit pages.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saved-map storage.
 */
class Plainmap_Store {

	const POST_TYPE = 'plainmap_map';
	const META_KEY  = '_plainmap_settings';

	/**
	 * Hooks the item kind.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Registers the kind with page capabilities and no public face.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Maps', 'plainmap' ),
					'singular_name' => __( 'Map', 'plainmap' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'can_export'          => true,
			)
		);
	}

	/**
	 * One saved map, or null when there is none with that number.
	 *
	 * @param int $id Map number.
	 * @return array|null Keys: id, title, settings (cleaned again on the way out).
	 */
	public static function get( $id ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return array(
			'id'       => (int) $post->ID,
			'title'    => $post->post_title,
			'settings' => Plainmap_Settings::sanitize( self::raw( $post->ID ) ),
			'modified' => $post->post_modified_gmt,
		);
	}

	/**
	 * The stored document as it was written, unknown keys included.
	 *
	 * @param int $id Map number.
	 * @return array
	 */
	public static function raw( $id ) {
		$json = get_post_meta( $id, self::META_KEY, true );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The newest 500 maps as WordPress keeps them.
	 *
	 * @return WP_Post[]
	 */
	private static function posts() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * The number, title and type of every saved map, newest first: all a list to choose from needs.
	 *
	 * @return array
	 */
	public static function names() {
		$out = array();
		foreach ( self::posts() as $post ) {
			$raw   = self::raw( $post->ID );
			$out[] = array(
				'id'    => (int) $post->ID,
				'title' => $post->post_title,
				'type'  => isset( $raw['type'] ) && is_string( $raw['type'] ) ? sanitize_key( $raw['type'] ) : '',
			);
		}
		return $out;
	}

	/**
	 * Every saved map, newest first.
	 *
	 * @return array
	 */
	public static function all() {
		$out = array();
		foreach ( self::posts() as $post ) {
			$map = self::get( $post->ID );
			if ( $map ) {
				$out[] = $map;
			}
		}
		return $out;
	}

	/**
	 * Creates or updates a map. The caller has already checked the nonce and the capability.
	 *
	 * @param int    $id       Map number, or 0 to create.
	 * @param string $title    Title.
	 * @param array  $input    Raw settings from the form.
	 * @param array  $carry    Fields to keep that this plugin does not know (a copy carries them over); for an update they come from storage.
	 * @return int|WP_Error The map number.
	 */
	public static function save( $id, $title, $input, $carry = array() ) {
		$id       = absint( $id );
		$existing = is_array( $carry ) ? $carry : array();
		if ( $id ) {
			$map = self::get( $id );
			if ( ! $map ) {
				return new WP_Error( 'plainmap_missing', __( 'That map no longer exists.', 'plainmap' ) );
			}
			$existing = self::raw( $id );
		}
		$settings = Plainmap_Settings::sanitize( $input, $existing );
		$title    = Plainmap_Settings::text( $title, 200 );
		if ( '' === $title ) {
			$title = __( 'Untitled map', 'plainmap' );
		}
		$post = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $title,
		);
		if ( $id ) {
			$post['ID'] = $id;
			$result     = wp_update_post( wp_slash( $post ), true );
		} else {
			$result = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		update_post_meta( $result, self::META_KEY, wp_slash( wp_json_encode( $settings ) ) );
		return (int) $result;
	}

	/**
	 * Deletes a map for good. The caller has already checked the nonce and the capability.
	 *
	 * @param int $id Map number.
	 * @return bool
	 */
	public static function delete( $id ) {
		$map = self::get( $id );
		return $map && wp_delete_post( $map['id'], true ) ? true : false;
	}
}
