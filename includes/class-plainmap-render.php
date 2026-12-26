<?php
/**
 * What a visitor's page gets for a saved map: a box holding the map's numbers as a plain table, which the
 * script turns into the map. The shortcode and the block use this one function.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a saved map.
 */
class Plainmap_Render {

	/**
	 * How many boxes this request has printed (for unique ids).
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Hooks the shortcode.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'plainmap', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * The shortcode: [plainmap id="12"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), 'plainmap' );
		return self::box( absint( $atts['id'] ) );
	}

	/**
	 * A note only people who can edit pages see; visitors get nothing.
	 *
	 * @param string $message Plain text, already translated.
	 * @return string
	 */
	public static function editor_note( $message ) {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return '';
		}
		return '<p class="plainmap-note-editor">' . esc_html( $message ) . '</p>';
	}

	/**
	 * The box for one map.
	 *
	 * @param int $id Map number.
	 * @return string HTML, every part escaped where it is joined.
	 */
	public static function box( $id ) {
		$map = Plainmap_Store::get( $id );
		if ( ! $map ) {
			return self::editor_note( __( 'Plainmap: this map was deleted or does not exist.', 'plainmap' ) );
		}
		$s    = $map['settings'];
		$type = Plainmap_Types::get( $s['type'] );
		$link = 'link' === $s['click'];
		++self::$count;

		$rows = $s['rows'];
		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['v'] === $b['v'] ) {
					return strcmp( $a['n'], $b['n'] );
				}
				return $a['v'] < $b['v'] ? 1 : -1;
			}
		);

		global $wp_locale;
		$dec = Plainmap_Settings::decimals( $s );
		$ts  = isset( $wp_locale->number_format['thousands_sep'] ) ? $wp_locale->number_format['thousands_sep'] : ',';
		$ds  = isset( $wp_locale->number_format['decimal_point'] ) ? $wp_locale->number_format['decimal_point'] : '.';

		$with_notes = false;
		foreach ( $rows as $row ) {
			if ( isset( $row['t'] ) ) {
				$with_notes = true;
			}
		}
		$legend = '' !== $s['legend'] ? $s['legend'] : ( '' !== $map['title'] ? $map['title'] : __( 'Figure', 'plainmap' ) );
		$title  = '' !== $s['title'] ? $s['title'] : $map['title'];
		$column = $type ? $type['column'] : __( 'Region', 'plainmap' );

		$html  = '<table class="plainmap-data"><caption>' . esc_html( trim( $title . ' ' . $s['caption'] ) ) . '</caption>';
		$html .= '<thead><tr><th scope="col">' . esc_html( $column ) . '</th><th scope="col">' . esc_html( $legend ) . '</th>';
		$html .= $with_notes ? '<th scope="col">' . esc_html__( 'Note', 'plainmap' ) . '</th>' : '';
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$url   = $link && isset( $row['l'] ) ? $row['l'] : '';
			$attrs = ' data-region="' . esc_attr( $row['k'] ) . '" data-value="' . esc_attr( Plainmap_Settings::number_string( $row['v'] ) ) . '"';
			if ( '' !== $url ) {
				$attrs .= ' data-link="' . esc_url( $url ) . '"';
			}
			if ( isset( $row['t'] ) ) {
				$attrs .= ' data-note="' . esc_attr( $row['t'] ) . '"';
			}
			$name   = '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $row['n'] ) . '</a>' : esc_html( $row['n'] );
			$figure = $s['prefix'] . number_format_i18n( $row['v'], $dec ) . $s['suffix'];
			$html  .= '<tr' . $attrs . '><th scope="row">' . $name . '</th><td>' . esc_html( $figure ) . '</td>';
			$html  .= $with_notes ? '<td>' . ( isset( $row['t'] ) ? esc_html( $row['t'] ) : '' ) . '</td>' : '';
			$html  .= '</tr>';
		}
		$html .= '</tbody></table>';

		$attr = '';
		if ( $type ) {
			Plainmap_Assets::enqueue_for( $s['type'] );
			$config = array(
				'type'    => $s['type'],
				'colors'  => $s['colors'],
				'steps'   => 'steps' === $s['scale'],
				'click'   => $s['click'],
				'noun'    => $type['noun'],
				'plural'  => $type['plural'],
				'column'  => $type['column'],
				'count'   => Plainmap_Types::count_label( $s['type'], count( $rows ) ),
				'countN'  => count( $rows ),
				'title'   => $title,
				'caption' => $s['caption'],
				'legend'  => $s['legend'],
				'none'    => $s['none'],
				'fmt'     => array(
					'pre' => $s['prefix'],
					'suf' => $s['suffix'],
					'dec' => $dec,
					'ts'  => $ts,
					'ds'  => $ds,
				) + ( 'auto' === $s['decimals'] ? array() : array( 'fix' => 1 ) ),
			);
			/**
			 * Filters the settings the visitor's script reads for one map (colours, formats, labels). An add-on can pass
			 * its own keys through to its own script. The result is printed as an escaped attribute.
			 *
			 * @param array $config The settings.
			 * @param int   $id     The saved map's number.
			 * @param array $s      The map's cleaned settings.
			 */
			$config = apply_filters( 'plainmap_box_config', $config, (int) $id, $s );
			$attr   = ' data-plainmap="' . esc_attr( wp_json_encode( $config ) ) . '"';
		} else {
			$html .= self::editor_note( __( 'Plainmap: this map needs a map type that is not active on this site, so visitors see its last table.', 'plainmap' ) );
		}
		return '<div class="plainmap" id="plainmap-' . (int) self::$count . '"' . $attr . '>' . $html . '</div>';
	}
}
