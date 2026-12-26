<?php
/**
 * The Region map block: a dynamic block whose only setting is which saved map to show, plus the small
 * REST route the block editor uses to draw its preview.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
class Plainmap_Block {

	const EDITOR_HANDLE = 'plainmap-region-map-editor-script';

	/**
	 * Hooks the block and its route.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_styles' ) );
	}

	/**
	 * Registers the block from its block.json.
	 *
	 * @return void
	 */
	public static function register() {
		register_block_type(
			PLAINMAP_DIR . 'block',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Prints the block on a page: the same box the shortcode prints.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		$id = isset( $attributes['mapId'] ) ? absint( $attributes['mapId'] ) : 0;
		if ( ! $id ) {
			return Plainmap_Render::editor_note( __( 'Plainmap: choose a map in this block.', 'plainmap' ) );
		}
		$box = Plainmap_Render::box( $id );
		if ( '' === $box ) {
			return '';
		}
		// The wrapper carries the block's alignment class (alignwide), which the theme's layout reads.
		return '<div ' . get_block_wrapper_attributes() . '>' . $box . '</div>';
	}

	/**
	 * The route the block editor reads a map's box from.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			'plainmap/v1',
			'/maps/(?P<id>\d+)/box',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'box' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_pages' );
				},
				'args'                => array(
					'id' => array(
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Answers the route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function box( $request ) {
		return array( 'html' => Plainmap_Render::box( absint( $request['id'] ) ) );
	}

	/**
	 * Gives the editor the visitor's script, the outlines and the list of maps.
	 *
	 * @return void
	 */
	public static function editor_assets() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		wp_enqueue_script( Plainmap_Assets::VIEW );
		foreach ( array_keys( Plainmap_Types::all() ) as $type ) {
			$handle = Plainmap_Assets::register_outline( $type );
			if ( '' !== $handle ) {
				wp_enqueue_script( $handle );
			}
		}
		Plainmap_Assets::add_strings();
		$maps = array();
		foreach ( Plainmap_Store::names() as $map ) {
			$type   = Plainmap_Types::get( $map['type'] );
			$maps[] = array(
				'id'    => $map['id'],
				'title' => $map['title'],
				'type'  => $type ? $type['label'] : $map['type'],
			);
		}
		wp_set_script_translations( self::EDITOR_HANDLE, 'plainmap' );
		wp_add_inline_script(
			self::EDITOR_HANDLE,
			'window.PlainmapBlock=' . wp_json_encode(
				array(
					'maps'    => $maps,
					'newUrl'  => Plainmap_Admin::url( array( 'action' => 'new' ) ),
					'listUrl' => Plainmap_Admin::url(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * The map's styles inside the editor's page (the editor is an iframe, which only takes styles from this hook).
	 *
	 * @return void
	 */
	public static function editor_styles() {
		if ( is_admin() ) {
			wp_enqueue_style( Plainmap_Assets::VIEW );
		}
	}
}
