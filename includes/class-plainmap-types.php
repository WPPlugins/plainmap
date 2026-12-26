<?php
/**
 * The list of map types.
 *
 * A type names its outline file, its region list and its labels. The two types this plugin ships are
 * registered through the same filter an add-on would use, so the screens and the visitor's map treat
 * every type alike.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of map types.
 */
class Plainmap_Types {

	/**
	 * Cache of the filtered list for this request.
	 *
	 * @var array|null
	 */
	private static $types = null;

	/**
	 * Hooks the plugin's own two types onto the filter.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'plainmap_map_types', array( __CLASS__, 'builtin' ) );
	}

	/**
	 * The two types this plugin ships.
	 *
	 * @param array $types Types so far, keyed by type id.
	 * @return array
	 */
	public static function builtin( $types ) {
		$types['us-states']       = array(
			'label'        => __( 'United States by state', 'plainmap' ),
			'noun'         => __( 'state', 'plainmap' ),
			'plural'       => __( 'states', 'plainmap' ),
			'column'       => __( 'State', 'plainmap' ),
			'outline_url'  => plugins_url( 'assets/outlines/us-states.js', PLAINMAP_FILE ),
			'regions_file' => PLAINMAP_DIR . 'includes/regions/us-states.php',
			'match_url'    => plugins_url( 'assets/admin/match/us-states.js', PLAINMAP_FILE ),
			'example'      => "State,Dealers\nCalifornia,41\nTX,38\nNew York,26",
		);
		$types['world-countries'] = array(
			'label'        => __( 'World by country', 'plainmap' ),
			'noun'         => __( 'country', 'plainmap' ),
			'plural'       => __( 'countries', 'plainmap' ),
			'column'       => __( 'Country', 'plainmap' ),
			'outline_url'  => plugins_url( 'assets/outlines/world-countries.js', PLAINMAP_FILE ),
			'regions_file' => PLAINMAP_DIR . 'includes/regions/world-countries.php',
			'match_url'    => plugins_url( 'assets/admin/match/world-countries.js', PLAINMAP_FILE ),
			'example'      => "Country,Members\nBrazil,120\nFR,85\nKorea,40",
		);
		return $types;
	}

	/**
	 * "12 states": a number and the right form of the type's word. The two built-in types use WordPress's plural forms
	 * (languages differ in how many there are); another type's own noun and plural are joined with the number.
	 *
	 * @param string $id Type id.
	 * @param int    $n  How many.
	 * @return string
	 */
	public static function count_label( $id, $n ) {
		$n = (int) $n;
		if ( 'us-states' === $id ) {
			/* translators: %s: how many US states have a figure, as a number. */
			return sprintf( _n( '%s state', '%s states', $n, 'plainmap' ), number_format_i18n( $n ) );
		}
		if ( 'world-countries' === $id ) {
			/* translators: %s: how many countries have a figure, as a number. */
			return sprintf( _n( '%s country', '%s countries', $n, 'plainmap' ), number_format_i18n( $n ) );
		}
		$type = self::get( $id );
		$word = $type ? ( 1 === $n ? $type['noun'] : $type['plural'] ) : '';
		return trim( number_format_i18n( $n ) . ' ' . $word );
	}

	/**
	 * Every registered type, each with its keys filled in.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$types ) {
			return self::$types;
		}
		$list = apply_filters( 'plainmap_map_types', array() );
		$out  = array();
		if ( is_array( $list ) ) {
			foreach ( $list as $id => $def ) {
				if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,40}$/', $id ) || ! is_array( $def ) ) {
					continue;
				}
				$out[ $id ] = array_merge(
					array(
						'label'        => $id,
						'noun'         => __( 'region', 'plainmap' ),
						'plural'       => __( 'regions', 'plainmap' ),
						'column'       => __( 'Region', 'plainmap' ),
						'outline_url'  => '',
						'regions'      => null,
						'regions_file' => '',
						'match_url'    => '',
						'example'      => '',
					),
					$def
				);
			}
		}
		self::$types = $out;
		return $out;
	}

	/**
	 * One type, or null when no active code provides it.
	 *
	 * @param string $id Type id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return is_string( $id ) && isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * The regions of a type as key => display name; null when the type is not known.
	 *
	 * @param string $id Type id.
	 * @return array|null
	 */
	public static function regions( $id ) {
		$type = self::get( $id );
		if ( null === $type ) {
			return null;
		}
		if ( is_array( $type['regions'] ) ) {
			return $type['regions'];
		}
		$file = (string) $type['regions_file'];
		if ( '' !== $file && is_readable( $file ) ) {
			$list = include $file;
			if ( is_array( $list ) ) {
				self::$types[ $id ]['regions'] = $list;
				return $list;
			}
		}
		return array();
	}

	/**
	 * Forgets the cached list (tests, and code that registers a type late).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$types = null;
	}
}
