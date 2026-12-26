<?php
/**
 * A saved map's settings: one versioned document, cleaned on the way in and again on the way out.
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings document of one map.
 */
class Plainmap_Settings {

	const VERSION = 1;

	/**
	 * The keys this plugin understands. Any other key already stored is kept untouched on save.
	 */
	const KNOWN = array( 'v', 'type', 'source', 'rows', 'colors', 'ramp', 'brand', 'scale', 'title', 'caption', 'legend', 'none', 'prefix', 'suffix', 'decimals', 'click' );

	/**
	 * The ready colour ramps, light to dark. The Maps screen builds a ramp from a brand colour the same way.
	 *
	 * @return array
	 */
	public static function ramps() {
		return array(
			'teal'  => array( '#b1d7d4', '#8cc6c1', '#63b3ae', '#329d97', '#05837e', '#045f5c', '#023e3c' ),
			'blue'  => array( '#b5d1ef', '#95bdea', '#72a7e2', '#4e8ed3', '#2f74bb', '#155490', '#053663' ),
			'green' => array( '#bad7bc', '#9bc6a0', '#79b481', '#579d62', '#388447', '#1d622e', '#0b4119' ),
			'amber' => array( '#ecc5a7', '#e3ac7c', '#d8914f', '#c7730d', '#a45e06', '#784404', '#502b02' ),
			'rose'  => array( '#f3bec2', '#eca1aa', '#e3828f', '#d16174', '#b8445a', '#8d293e', '#601426' ),
		);
	}

	/**
	 * Settings of a map with nothing in it yet.
	 *
	 * @param string $type Type id.
	 * @return array
	 */
	public static function defaults( $type = '' ) {
		$ramps = self::ramps();
		return array(
			'v'        => self::VERSION,
			'type'     => $type,
			'source'   => 'paste',
			'rows'     => array(),
			'colors'   => $ramps['teal'],
			'ramp'     => 'teal',
			'brand'    => '#1d6f8a',
			'scale'    => 'smooth',
			'title'    => '',
			'caption'  => '',
			'legend'   => '',
			'none'     => '',
			'prefix'   => '',
			'suffix'   => '',
			'decimals' => 'auto',
			'click'    => 'tip',
		);
	}

	/**
	 * A six-digit hex colour or an empty string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function hex( $value ) {
		return is_string( $value ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? strtolower( $value ) : '';
	}

	/**
	 * A short plain-text string.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Longest allowed, in characters.
	 * @return string
	 */
	public static function text( $value, $max ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * A short prefix or suffix for figures (a currency sign, " members"): plain text, spaces kept.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function affix( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$raw  = (string) $value;
		$core = wp_strip_all_tags( $raw, false ); // this also trims, so the spaces at either end are put back below.
		$core = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $core );
		$core = is_string( $core ) ? trim( $core ) : '';
		if ( '' === $core ) {
			return '';
		}
		$value = ( preg_match( '/^\s/', $raw ) ? ' ' : '' ) . $core . ( preg_match( '/\s$/', $raw ) ? ' ' : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 12 ) : substr( $value, 0, 12 );
	}

	/**
	 * A link kept only when it is a web, mail or same-site address.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function link( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 2000 ) {
			return '';
		}
		if ( preg_match( '#^/(?!/)#', $value ) ) {
			return esc_url_raw( $value );
		}
		return esc_url_raw( $value, array( 'http', 'https', 'mailto' ) );
	}

	/**
	 * A figure as a plain decimal string that JavaScript reads back exactly.
	 *
	 * @param float $value Number.
	 * @return string
	 */
	public static function number_string( $value ) {
		$s = rtrim( rtrim( number_format( (float) $value, 6, '.', '' ), '0' ), '.' );
		return ( '' === $s || '-' === $s || '-0' === $s ) ? '0' : $s;
	}

	/**
	 * Cleans rows: only known regions, finite numbers, safe links, plain-text notes; the last row for a region wins.
	 *
	 * @param mixed  $rows Raw rows.
	 * @param string $type Type id.
	 * @return array
	 */
	public static function rows( $rows, $type ) {
		$regions = Plainmap_Types::regions( $type );
		$out     = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['k'] ) || ! is_scalar( $row['k'] ) ) {
				continue;
			}
			$key = (string) $row['k'];
			if ( null === $regions ) {
				// A type nobody provides right now: keep what was stored, in a safe shape.
				if ( ! preg_match( '/^[A-Za-z0-9_.-]{1,24}$/', $key ) ) {
					continue;
				}
				$name = self::text( isset( $row['n'] ) ? $row['n'] : $key, 120 );
			} else {
				if ( ! isset( $regions[ $key ] ) ) {
					continue;
				}
				$name = $regions[ $key ];
			}
			if ( ! isset( $row['v'] ) || ! is_numeric( $row['v'] ) ) {
				continue;
			}
			$value = (float) $row['v'];
			if ( ! is_finite( $value ) || abs( $value ) > 1.0e15 ) {
				continue;
			}
			$clean = array(
				'k' => $key,
				'n' => $name,
				'v' => round( $value, 6 ),
			);
			$link  = isset( $row['l'] ) ? self::link( $row['l'] ) : '';
			if ( '' !== $link ) {
				$clean['l'] = $link;
			}
			$note = isset( $row['t'] ) ? self::text( $row['t'], 200 ) : '';
			if ( '' !== $note ) {
				$clean['t'] = $note;
			}
			$out[ $key ] = $clean;
		}
		return array_values( $out );
	}

	/**
	 * The colour stops: two to nine valid colours, or the default ramp.
	 *
	 * @param mixed $colors Raw list.
	 * @return array
	 */
	public static function colors( $colors ) {
		$out = array();
		if ( is_array( $colors ) ) {
			foreach ( array_slice( $colors, 0, 9 ) as $c ) {
				$hex = self::hex( $c );
				if ( '' === $hex ) {
					return self::ramps()['teal'];
				}
				$out[] = $hex;
			}
		}
		return count( $out ) >= 2 ? $out : self::ramps()['teal'];
	}

	/**
	 * Cleans a settings document. Keys this plugin does not know are copied from $existing untouched.
	 *
	 * @param mixed $input    Raw settings (from a form or from storage).
	 * @param array $existing The document already stored for this map, if any.
	 * @return array
	 */
	public static function sanitize( $input, $existing = array() ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		if ( is_array( $existing ) ) {
			foreach ( $existing as $key => $value ) {
				if ( is_string( $key ) && ! in_array( $key, self::KNOWN, true ) ) {
					$out[ $key ] = $value;
				}
			}
		}
		$type = isset( $input['type'] ) && is_string( $input['type'] ) ? $input['type'] : '';
		if ( null === Plainmap_Types::get( $type ) ) {
			// A type this site does not know (an add-on that is off): leave it as it was stored.
			$type = is_array( $existing ) && isset( $existing['type'] ) && is_string( $existing['type'] ) ? $existing['type'] : $type;
		}
		$type = preg_match( '/^[a-z0-9][a-z0-9_-]{0,40}$/', $type ) ? $type : '';
		$d    = self::defaults( $type );

		$ramp = isset( $input['ramp'] ) && is_string( $input['ramp'] ) ? $input['ramp'] : $d['ramp'];
		if ( 'brand' !== $ramp && ! isset( self::ramps()[ $ramp ] ) ) {
			$ramp = $d['ramp'];
		}
		$brand    = isset( $input['brand'] ) ? self::hex( $input['brand'] ) : '';
		$decimals = isset( $input['decimals'] ) && is_scalar( $input['decimals'] ) ? (string) $input['decimals'] : 'auto';
		if ( 'auto' !== $decimals && ! preg_match( '/^[0-4]$/', $decimals ) ) {
			$decimals = 'auto';
		}
		$source = isset( $input['source'] ) && is_string( $input['source'] ) ? sanitize_key( $input['source'] ) : 'paste';

		$out['v']        = self::VERSION;
		$out['type']     = $type;
		$out['source']   = '' !== $source ? $source : 'paste';
		$out['rows']     = self::rows( isset( $input['rows'] ) ? $input['rows'] : array(), $type );
		$out['colors']   = self::colors( isset( $input['colors'] ) ? $input['colors'] : null );
		$out['ramp']     = $ramp;
		$out['brand']    = '' !== $brand ? $brand : $d['brand'];
		$out['scale']    = isset( $input['scale'] ) && 'steps' === $input['scale'] ? 'steps' : 'smooth';
		$out['title']    = self::text( isset( $input['title'] ) ? $input['title'] : '', 200 );
		$out['caption']  = self::text( isset( $input['caption'] ) ? $input['caption'] : '', 400 );
		$out['legend']   = self::text( isset( $input['legend'] ) ? $input['legend'] : '', 80 );
		$out['none']     = self::text( isset( $input['none'] ) ? $input['none'] : '', 40 );
		$out['prefix']   = self::affix( isset( $input['prefix'] ) ? $input['prefix'] : '' );
		$out['suffix']   = self::affix( isset( $input['suffix'] ) ? $input['suffix'] : '' );
		$out['decimals'] = $decimals;
		$out['click']    = isset( $input['click'] ) && 'link' === $input['click'] ? 'link' : 'tip';
		return $out;
	}

	/**
	 * The number of decimals to show: the chosen count, or for "auto" the most any figure carries (at most two).
	 *
	 * @param array $settings Cleaned settings.
	 * @return int
	 */
	public static function decimals( $settings ) {
		if ( 'auto' !== $settings['decimals'] ) {
			return (int) $settings['decimals'];
		}
		$most = 0;
		foreach ( $settings['rows'] as $row ) {
			$s = self::number_string( $row['v'] );
			$p = strpos( $s, '.' );
			if ( false !== $p ) {
				$most = max( $most, strlen( $s ) - $p - 1 );
			}
		}
		return min( 2, $most );
	}
}
