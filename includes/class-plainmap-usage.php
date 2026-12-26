<?php
/**
 * Where each saved map is used. The answer is written down when a post is saved, as post meta on the map itself, so the
 * Maps list reads it with the maps and never searches the site's content.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record of which posts show which map.
 */
class Plainmap_Usage {

	/** On a map: one row for each post that shows it, holding the post's number. */
	const META_KEY = '_plainmap_used_in';

	/** Where Elementor, Beaver Builder and SiteOrigin keep a page's layout. */
	const LAYOUT_KEYS = array( '_elementor_data', '_fl_builder_data', 'panels_data' );

	/** The most posts one list of maps looks at. */
	const MAX_POSTS = 300;

	/**
	 * Hooks every way a post's content or layout changes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'record' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forget' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'layout_changed' ), 10, 3 );
		}
	}

	/**
	 * The maps named in a piece of content, by shortcode or block.
	 *
	 * @param string $text Post content, or a layout or widget as JSON.
	 * @return int[]
	 */
	public static function maps_in( $text ) {
		$ids = array();
		if ( preg_match_all( '/\[plainmap\s[^\]]*?\bid\s*=\s*(?:\\\\*(?:["\']|u0022)\s*)?(\d+)/i', $text, $m ) ) {
			$ids = $m[1];
		}
		if ( preg_match_all( '/wp:plainmap\\\\*\/region-map\s+\{[^}]*\\\\*"mapId\\\\*"\s*:\s*(\d+)/', $text, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * The maps a post shows, in its content or in a page builder's layout.
	 *
	 * @param WP_Post $post Post.
	 * @return int[]
	 */
	private static function maps_of( $post ) {
		$ids = self::maps_in( $post->post_content );
		foreach ( self::LAYOUT_KEYS as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( $value ) {
				$ids = array_merge( $ids, self::maps_in( is_string( $value ) ? $value : (string) wp_json_encode( $value ) ) );
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Writes down which maps a post shows, in place of what was written for it before.
	 *
	 * @param int $post_id Post number.
	 * @return void
	 */
	public static function record( $post_id ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || Plainmap_Store::POST_TYPE === $post->post_type || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		self::forget( $post->ID );
		foreach ( self::maps_of( $post ) as $map_id ) {
			if ( Plainmap_Store::POST_TYPE === get_post_type( $map_id ) ) {
				add_post_meta( $map_id, self::META_KEY, $post->ID );
			}
		}
	}

	/**
	 * Takes a post out of every map's record.
	 *
	 * @param int $post_id Post number.
	 * @return void
	 */
	public static function forget( $post_id ) {
		delete_metadata( 'post', 0, self::META_KEY, (int) $post_id, true );
	}

	/**
	 * A page builder saved, changed or removed a layout.
	 *
	 * @param int|int[] $meta_id  Not used.
	 * @param int       $post_id  Post number.
	 * @param string    $meta_key Meta key.
	 * @return void
	 */
	public static function layout_changed( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, self::LAYOUT_KEYS, true ) ) {
			self::record( $post_id );
		}
	}

	/**
	 * Where each of these maps is used, for the person looking. A place that person may not read is never named: the map is
	 * only marked as used somewhere else too, so that nobody deletes it believing it is unused.
	 *
	 * @param int[] $map_ids Map numbers.
	 * @return array Map number => array( 'places' => list of array( title, link ), 'more' => bool ).
	 */
	public static function places( $map_ids ) {
		$found   = array_fill_keys( $map_ids, array( 'places' => array(), 'more' => false ) );
		$used_in = array();
		$wanted  = array();
		foreach ( $map_ids as $map_id ) {
			$used_in[ $map_id ] = array_unique( array_map( 'absint', get_post_meta( $map_id, self::META_KEY ) ) );
			$wanted            += array_fill_keys( $used_in[ $map_id ], true );
		}
		$posts = array();
		if ( $wanted ) {
			$list = get_posts(
				array(
					'post_type'              => array_values( get_post_types() ),
					'post_status'            => array_values( get_post_stati() ),
					'post__in'               => array_slice( array_keys( $wanted ), 0, self::MAX_POSTS ),
					'posts_per_page'         => self::MAX_POSTS,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $list as $post ) {
				$posts[ $post->ID ] = $post;
			}
		}
		$limited = count( $wanted ) > self::MAX_POSTS;
		foreach ( $used_in as $map_id => $post_ids ) {
			foreach ( $post_ids as $post_id ) {
				if ( ! isset( $posts[ $post_id ] ) && $limited ) {
					$found[ $map_id ]['more'] = true;
					continue;
				}
				// Not in the list and not past its limit: a kind of post whose plugin is off, or one that is gone.
				$post = isset( $posts[ $post_id ] ) ? $posts[ $post_id ] : get_post( $post_id );
				if ( ! $post ) {
					continue;
				}
				// In the bin, or changed while the plugin was off.
				if ( in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) || ! in_array( $map_id, self::maps_of( $post ), true ) ) {
					continue;
				}
				if ( ! self::may_name( $post ) ) {
					$found[ $map_id ]['more'] = true;
					continue;
				}
				$found[ $map_id ]['places'][] = array(
					'title' => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'plainmap' ),
					'link'  => in_array( $post->post_type, array( 'wp_block', 'wp_template', 'wp_template_part' ), true ) ? '' : (string) get_edit_post_link( $post_id, 'raw' ),
				);
			}
		}
		return self::add_widgets( $found );
	}

	/**
	 * Whether the person looking may be told a post's title: they may read it, and either it is of a kind visitors can see or
	 * they may edit it. (Anyone logged in may "read" a published post of a private kind, though its screens are closed to them.)
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function may_name( $post ) {
		// WordPress cannot say who may read a kind or a status it does not know (the plugin that adds it is off), so nobody is told.
		if ( ! post_type_exists( $post->post_type ) || ! get_post_status_object( (string) get_post_status( $post ) ) ) {
			return false;
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return false;
		}
		return is_post_type_viewable( $post->post_type ) || current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Adds the widgets that show a map. They live in options WordPress has already loaded, so nothing is searched.
	 *
	 * @param array $found As places() builds it.
	 * @return array
	 */
	private static function add_widgets( $found ) {
		$sidebars = get_option( 'sidebars_widgets', array() );
		$allowed  = current_user_can( 'edit_theme_options' );
		$seen     = array();
		foreach ( is_array( $sidebars ) ? $sidebars : array() as $sidebar => $widgets ) {
			foreach ( is_array( $widgets ) ? $widgets : array() as $widget_id ) {
				if ( ! is_string( $widget_id ) || ! preg_match( '/^(.+)-(\d+)$/', $widget_id, $m ) ) {
					continue;
				}
				$instances = get_option( 'widget_' . $m[1], array() );
				if ( ! is_array( $instances ) || ! isset( $instances[ (int) $m[2] ] ) ) {
					continue;
				}
				foreach ( self::maps_in( (string) wp_json_encode( $instances[ (int) $m[2] ] ) ) as $map_id ) {
					if ( ! isset( $found[ $map_id ] ) || isset( $seen[ $map_id . '|' . $sidebar ] ) ) {
						continue;
					}
					$seen[ $map_id . '|' . $sidebar ] = true;
					if ( ! $allowed ) {
						$found[ $map_id ]['more'] = true;
						continue;
					}
					$found[ $map_id ]['places'][] = array(
						'title' => self::widget_label( $sidebar ),
						'link'  => admin_url( 'widgets.php' ),
					);
				}
			}
		}
		return $found;
	}

	/**
	 * What the list calls a widget that shows a map.
	 *
	 * @param string $sidebar Widget area id from sidebars_widgets.
	 * @return string
	 */
	private static function widget_label( $sidebar ) {
		if ( 'wp_inactive_widgets' === $sidebar ) {
			return __( 'An inactive widget', 'plainmap' );
		}
		$name = isset( $GLOBALS['wp_registered_sidebars'][ $sidebar ]['name'] ) ? (string) $GLOBALS['wp_registered_sidebars'][ $sidebar ]['name'] : $sidebar;
		/* translators: %s: the name of a widget area. */
		return sprintf( __( 'Widget in %s', 'plainmap' ), $name );
	}
}
