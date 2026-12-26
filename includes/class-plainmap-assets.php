<?php
/**
 * The visitor's files: one script, one stylesheet and the one outline a map needs. They load only on pages that show a map.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and enqueues the visitor's assets.
 */
class Plainmap_Assets {

	const VIEW = 'plainmap-view';

	/**
	 * Whether the translated strings were already attached to the script.
	 *
	 * @var bool
	 */
	private static $strings_added = false;

	/**
	 * Hooks registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_style' ) );
	}

	/**
	 * Registers the script and stylesheet (nothing is printed until something enqueues them).
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_script(
			self::VIEW,
			plugins_url( 'assets/plainmap.js', PLAINMAP_FILE ),
			array(),
			PLAINMAP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style( self::VIEW, plugins_url( 'assets/plainmap.css', PLAINMAP_FILE ), array(), PLAINMAP_VERSION );
	}

	/**
	 * The stylesheet goes in the head when the page's own content names a map, so the box never flashes unstyled.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_style() {
		if ( ! is_singular() ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', get_queried_object_id() );
		if ( has_shortcode( $content, 'plainmap' ) || has_block( 'plainmap/region-map', $content ) ) {
			wp_enqueue_style( self::VIEW );
		}
	}

	/**
	 * The handle of the outline script for a type.
	 *
	 * @param string $type Type id.
	 * @return string
	 */
	public static function outline_handle( $type ) {
		return 'plainmap-outline-' . $type;
	}

	/**
	 * Registers the outline of a type (a script that only stores data).
	 *
	 * @param string $type Type id.
	 * @return string The handle, or an empty string when the type has no outline.
	 */
	public static function register_outline( $type ) {
		$def = Plainmap_Types::get( $type );
		if ( ! $def || '' === $def['outline_url'] ) {
			return '';
		}
		$handle = self::outline_handle( $type );
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script(
				$handle,
				$def['outline_url'],
				array(),
				PLAINMAP_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		return $handle;
	}

	/**
	 * Enqueues what a map of this type needs: its outline first, then the script and the styles.
	 *
	 * @param string $type Type id.
	 * @return void
	 */
	public static function enqueue_for( $type ) {
		$handle = self::register_outline( $type );
		if ( '' !== $handle ) {
			wp_enqueue_script( $handle );
		}
		wp_enqueue_script( self::VIEW );
		wp_enqueue_style( self::VIEW );
		self::add_strings();
	}

	/**
	 * The words the script shows, translated once per page.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'mapView'      => __( 'Map', 'plainmap' ),
			'tableView'    => __( 'Table', 'plainmap' ),
			'showAs'       => __( 'Show as', 'plainmap' ),
			'noData'       => __( 'No data', 'plainmap' ),
			'noFigures'    => __( 'No figures yet.', 'plainmap' ),
			/* translators: 1: map title, 2: how many regions have figures (for example "12 states"), 3: the plural name of a region (for example "states"). */
			'mapLabel'     => __( '%1$s. %2$s with figures. Arrow keys move between %3$s, Enter selects, Escape leaves the map.', 'plainmap' ),
			/* translators: 1: map title, 2: how many regions have figures (for example "12 states"). */
			'tableCaption' => __( '%1$s. The same figures as the map: %2$s with figures.', 'plainmap' ),
			/* translators: %s: the name of a region. */
			'selected'     => __( '%s selected.', 'plainmap' ),
			'cleared'      => __( 'Selection cleared.', 'plainmap' ),
			'note'         => __( 'Note', 'plainmap' ),
			'figure'       => __( 'Figure', 'plainmap' ),
			'aToZ'         => __( 'A to Z', 'plainmap' ),
			'zToA'         => __( 'Z to A', 'plainmap' ),
			'lowFirst'     => __( 'low first', 'plainmap' ),
			'highFirst'    => __( 'high first', 'plainmap' ),
		);
	}

	/**
	 * Attaches the strings to the script once.
	 *
	 * @return void
	 */
	public static function add_strings() {
		if ( self::$strings_added ) {
			return;
		}
		self::$strings_added = true;
		wp_add_inline_script( self::VIEW, 'window.PlainmapI18n=' . wp_json_encode( self::strings(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}
}
