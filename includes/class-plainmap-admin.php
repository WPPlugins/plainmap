<?php
/**
 * The Maps screen: a list of saved maps and the editor for one.
 *
 * Saving goes through admin-post.php with a nonce and a capability check; the editor's form is printed by the
 * server and enhanced by assets/admin/admin.js (paste reading, match report, live preview).
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen.
 */
class Plainmap_Admin {

	const SLUG     = 'plainmap';
	const MAX_JSON = 600000;

	/**
	 * Hooks the screen and its form handlers.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_plainmap_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_plainmap_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_plainmap_duplicate', array( __CLASS__, 'handle_duplicate' ) );
	}

	/**
	 * Adds the Maps menu for anyone who can edit pages.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page( __( 'Maps', 'plainmap' ), __( 'Maps', 'plainmap' ), 'edit_pages', self::SLUG, array( __CLASS__, 'screen' ), 'dashicons-location-alt', 26 );
	}

	/**
	 * The address of the screen, with optional query arguments.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Enqueues the screen's files, on the screen only.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'plainmap-admin', plugins_url( 'assets/admin/admin.css', PLAINMAP_FILE ), array(), PLAINMAP_VERSION );
		if ( ! self::is_editor() ) {
			wp_enqueue_script( 'plainmap-admin-list', plugins_url( 'assets/admin/list.js', PLAINMAP_FILE ), array(), PLAINMAP_VERSION, true );
			wp_add_inline_script(
				'plainmap-admin-list',
				'window.PlainmapList=' . wp_json_encode(
					array(
						'copied'  => __( 'Copied', 'plainmap' ),
						'confirm' => __( 'Delete this map for good? It cannot be brought back, and wherever it is placed will show nothing. The Used on column may miss a map placed by a page builder, in a theme file, or while this plugin was off.', 'plainmap' ),
					),
					JSON_HEX_TAG | JSON_HEX_AMP
				) . ';',
				'before'
			);
			return;
		}
		// The editor: the visitor's own script draws the preview, so it and every outline load here.
		wp_enqueue_style( Plainmap_Assets::VIEW );
		$deps = array( Plainmap_Assets::VIEW );
		foreach ( Plainmap_Types::all() as $id => $type ) {
			$handle = Plainmap_Assets::register_outline( $id );
			if ( '' !== $handle ) {
				wp_enqueue_script( $handle );
			}
			if ( '' !== $type['match_url'] ) {
				wp_register_script(
					'plainmap-match-' . $id,
					$type['match_url'],
					array(),
					PLAINMAP_VERSION,
					array(
						'in_footer' => true,
						'strategy'  => 'defer',
					)
				);
				$deps[] = 'plainmap-match-' . $id;
			}
		}
		wp_enqueue_script( Plainmap_Assets::VIEW );
		Plainmap_Assets::add_strings();
		wp_enqueue_script(
			'plainmap-admin',
			plugins_url( 'assets/admin/admin.js', PLAINMAP_FILE ),
			$deps,
			PLAINMAP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'plainmap-admin', 'window.PlainmapAdmin=' . wp_json_encode( self::editor_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Whether this request shows the editor.
	 *
	 * @return bool
	 */
	private static function is_editor() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which screen to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		return 'edit' === $action || 'new' === $action;
	}

	/**
	 * What the editor's script needs from the server.
	 *
	 * @return array
	 */
	private static function editor_data() {
		global $wp_locale;
		$types = array();
		foreach ( Plainmap_Types::all() as $id => $type ) {
			$types[ $id ] = array(
				'label'   => $type['label'],
				'noun'    => $type['noun'],
				'plural'  => $type['plural'],
				'column'  => $type['column'],
				'example' => $type['example'],
			);
		}
		return array(
			'types'      => $types,
			'ramps'      => Plainmap_Settings::ramps(),
			'maxRows'    => 1000,
			'separators' => array(
				'ts' => isset( $wp_locale->number_format['thousands_sep'] ) ? $wp_locale->number_format['thousands_sep'] : ',',
				'ds' => isset( $wp_locale->number_format['decimal_point'] ) ? $wp_locale->number_format['decimal_point'] : '.',
			),
			'strings'    => array(
				'nothing'     => __( 'Nothing pasted yet. Each row is a name and a number, like Texas,41 or TX,41. A header row is fine.', 'plainmap' ),
				/* translators: 1: rows that matched, 2: rows read. */
				'matched'     => __( 'Matched %1$s of %2$s rows.', 'plainmap' ),
				'noneMatched' => __( 'No row matched.', 'plainmap' ),
				'problems'    => __( 'These rows will not be on the map:', 'plainmap' ),
				/* translators: %s: how many more rows have a problem. */
				'moreRows'    => __( 'and %s more', 'plainmap' ),
				'blank'       => __( '(blank)', 'plainmap' ),
				'unknown'     => __( 'not a name or code this map knows. Check the spelling.', 'plainmap' ),
				'noNumber'    => __( 'no number in this row.', 'plainmap' ),
				'twice'       => __( 'listed twice. The last one is used.', 'plainmap' ),
				'badLink'     => __( 'the link is not a web, mail or site address, so it is ignored.', 'plainmap' ),
				/* translators: %s: the largest number of rows a map takes. */
				'tooMany'     => __( 'That is more than %s rows. Paste fewer rows.', 'plainmap' ),
				'tooLarge'    => __( 'That file is larger than 2 MB. Try the first few thousand rows.', 'plainmap' ),
				'notCsv'      => __( 'That does not look like a CSV file. In your spreadsheet choose File, Download, then CSV.', 'plainmap' ),
				'unreadable'  => __( 'That file could not be read.', 'plainmap' ),
				/* translators: %s: a file name. */
				'readFile'    => __( 'Read %s in this browser. Nothing was uploaded.', 'plainmap' ),
				'secondCol'   => __( 'The number is in the second column.', 'plainmap' ),
				'rowSingular' => __( 'row', 'plainmap' ),
				'rowPlural'   => __( 'rows', 'plainmap' ),
				'brandNote'   => __( 'Built from your colour, light to dark.', 'plainmap' ),
				'previewNote' => __( 'The preview is drawn in your browser with the same script visitors get.', 'plainmap' ),
				'header'      => array(
					'link' => __( 'Link', 'plainmap' ),
					'note' => __( 'Note', 'plainmap' ),
				),
			),
		);
	}

	/**
	 * Prints the right screen.
	 *
	 * @return void
	 */
	public static function screen() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to use this screen.', 'plainmap' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap plainmap-admin">';
		self::notices();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which screen to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'edit' === $action || 'new' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which map to show; nothing is changed.
			$id = isset( $_GET['map'] ) ? absint( wp_unslash( $_GET['map'] ) ) : 0;
			self::editor( 'edit' === $action ? $id : 0 );
		} else {
			self::listing();
		}
		echo '</div>';
	}

	/**
	 * A one-line notice after a save, delete or duplicate.
	 *
	 * @return void
	 */
	private static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- showing a message; nothing is changed.
		$code  = isset( $_GET['plainmap_notice'] ) ? sanitize_key( wp_unslash( $_GET['plainmap_notice'] ) ) : '';
		$texts = array(
			'saved'      => array( 'success', __( 'Map saved.', 'plainmap' ) ),
			'deleted'    => array( 'success', __( 'Map deleted.', 'plainmap' ) ),
			'duplicated' => array( 'success', __( 'Map duplicated. This is the copy.', 'plainmap' ) ),
			'badtype'    => array( 'error', __( 'Choose a map type before saving.', 'plainmap' ) ),
			'toolarge'   => array( 'error', __( 'That map has too much data to save. Use fewer rows.', 'plainmap' ) ),
			'failed'     => array( 'error', __( 'The map could not be saved. Try again.', 'plainmap' ) ),
		);
		if ( isset( $texts[ $code ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $texts[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $texts[ $code ][1] ) . '</p></div>';
		}
	}

	/**
	 * The list of saved maps.
	 *
	 * @return void
	 */
	private static function listing() {
		$maps  = Plainmap_Store::all();
		$usage = Plainmap_Usage::places( wp_list_pluck( $maps, 'id' ) );
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Maps', 'plainmap' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add new map', 'plainmap' ) . '</a><hr class="wp-header-end">';
		if ( ! $maps ) {
			echo '<div class="plainmap-empty"><p>' . esc_html__( 'You have no maps yet. A map starts from two columns pasted out of a spreadsheet, a name and a number. You place it on a page with the Region map block or a shortcode.', 'plainmap' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Make your first map', 'plainmap' ) . '</a></p></div>';
			return;
		}
		echo '<table class="wp-list-table widefat fixed striped plainmap-list"><thead><tr>';
		foreach ( array( __( 'Title', 'plainmap' ), __( 'Type', 'plainmap' ), __( 'Regions', 'plainmap' ), __( 'Used on', 'plainmap' ), __( 'Shortcode', 'plainmap' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $maps as $map ) {
			$id    = $map['id'];
			$type  = Plainmap_Types::get( $map['settings']['type'] );
			$edit  = self::url(
				array(
					'action' => 'edit',
					'map'    => $id,
				)
			);
			$count = count( $map['settings']['rows'] );
			echo '<tr><td class="title column-title has-row-actions"><strong>';
			if ( current_user_can( 'edit_post', $id ) ) {
				echo '<a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $map['title'] ) . '</a></strong><div class="row-actions">';
				echo '<span class="edit"><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'plainmap' ) . '</a> | </span><span class="duplicate">';
				self::post_button( 'plainmap_duplicate', $id, __( 'Duplicate', 'plainmap' ), 'link' );
				echo '</span>' . ( current_user_can( 'delete_post', $id ) ? ' | ' : '' );
			} else {
				echo '<span class="row-title">' . esc_html( $map['title'] ) . '</span></strong><div class="row-actions">';
			}
			if ( current_user_can( 'delete_post', $id ) ) {
				echo '<span class="trash">';
				self::post_button( 'plainmap_delete', $id, __( 'Delete', 'plainmap' ), 'link delete' );
				echo '</span>';
			}
			echo '</div></td>';
			echo '<td>' . esc_html( $type ? $type['label'] : $map['settings']['type'] ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $count ) ) . '</td><td>';
			$places = $usage[ $id ]['places'];
			if ( ! $places ) {
				echo '<span class="plainmap-muted">' . ( $usage[ $id ]['more'] ? esc_html__( 'Used in a place not listed here', 'plainmap' ) : esc_html__( 'Not found in posts, pages, templates or widgets', 'plainmap' ) ) . '</span>';
			} else {
				$links = array();
				foreach ( array_slice( $places, 0, 5 ) as $use ) {
					$links[] = '' !== $use['link'] ? '<a href="' . esc_url( $use['link'] ) . '">' . esc_html( $use['title'] ) . '</a>' : esc_html( $use['title'] );
				}
				echo wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) );
				if ( count( $places ) > 5 ) {
					/* translators: %s: number of further pages. */
					echo ' ' . esc_html( sprintf( __( 'and %s more', 'plainmap' ), number_format_i18n( count( $places ) - 5 ) ) );
				}
				if ( $usage[ $id ]['more'] ) {
					echo ' <span class="plainmap-muted">' . esc_html__( '(and in a place not listed here)', 'plainmap' ) . '</span>';
				}
			}
			echo '</td><td>';
			self::shortcode_field( $id );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * A read-only field with the shortcode and a copy button.
	 *
	 * @param int $id Map number.
	 * @return void
	 */
	private static function shortcode_field( $id ) {
		$code = '[plainmap id="' . (int) $id . '"]';
		echo '<span class="plainmap-code"><input type="text" readonly class="plainmap-code-input" value="' . esc_attr( $code ) . '" aria-label="' . esc_attr__( 'Shortcode', 'plainmap' ) . '"> <button type="button" class="button button-small plainmap-copy">' . esc_html__( 'Copy', 'plainmap' ) . '</button></span>';
	}

	/**
	 * A one-button form that posts an action on one map, with its nonce.
	 *
	 * @param string $action Action name (admin-post).
	 * @param int    $id     Map number.
	 * @param string $label  Button text.
	 * @param string $class  Button classes.
	 * @return void
	 */
	private static function post_button( $action, $id, $label, $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="plainmap-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="plainmap_id" value="' . (int) $id . '">';
		wp_nonce_field( $action . '_' . (int) $id );
		echo '<button type="submit" class="plainmap-linkbtn ' . esc_attr( $class ) . '"' . ( 'plainmap_delete' === $action ? ' data-confirm="1"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Where a map's numbers can come from, as a filterable list. The two this plugin ships are paste and CSV file; both are
	 * read by the box on the editor screen. An add-on adds a source with its own label and, to show its own controls, a
	 * callback that prints them (it is given the map number and the map's settings).
	 *
	 * @return array Source id => array( 'label' => string, 'render' => callable|null ).
	 */
	public static function sources() {
		$list = apply_filters(
			'plainmap_data_sources',
			array(
				'paste' => array(
					'label'  => __( 'Paste or type', 'plainmap' ),
					'render' => null,
				),
				'csv'   => array(
					'label'  => __( 'CSV file', 'plainmap' ),
					'render' => null,
				),
			)
		);
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $id => $source ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $source ) || empty( $source['label'] ) || ! is_string( $source['label'] ) ) {
				continue;
			}
			$out[ $id ] = array(
				'label'  => $source['label'],
				'render' => isset( $source['render'] ) && is_callable( $source['render'] ) ? $source['render'] : null,
			);
		}
		return $out;
	}

	/**
	 * The editor for one map (0 for a new one).
	 *
	 * @param int $id Map number.
	 * @return void
	 */
	private static function editor( $id ) {
		$map = null;
		if ( $id ) {
			$map = Plainmap_Store::get( $id );
			if ( ! $map ) {
				echo '<h1>' . esc_html__( 'Map not found', 'plainmap' ) . '</h1><p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to all maps', 'plainmap' ) . '</a></p>';
				return;
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				wp_die( esc_html__( 'You do not have permission to edit this map.', 'plainmap' ), '', array( 'response' => 403 ) );
			}
		}
		$s     = $map ? $map['settings'] : Plainmap_Settings::defaults( '' );
		$title = $map ? $map['title'] : '';
		$types = Plainmap_Types::all();
		if ( ! $map && ! isset( $types[ $s['type'] ] ) ) {
			$s['type'] = (string) key( $types );
		}
		$type_known = isset( $types[ $s['type'] ] );
		$ramps      = Plainmap_Settings::ramps();

		echo '<h1>' . esc_html( $map ? __( 'Edit map', 'plainmap' ) : __( 'New map', 'plainmap' ) ) . '</h1>';
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All maps', 'plainmap' ) . '</a></p>';
		if ( ! $type_known ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This map was made with a map type that is not active on this site, so it cannot be edited here. Visitors see its last table.', 'plainmap' ) . '</p></div>';
			return;
		}
		echo '<noscript><div class="notice notice-error inline"><p>' . esc_html__( 'The map editor needs JavaScript. Turn it on in your browser to make or change maps.', 'plainmap' ) . '</p></div></noscript>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="plainmap-form" class="plainmap-editor" autocomplete="off">';
		echo '<input type="hidden" name="action" value="plainmap_save"><input type="hidden" name="plainmap_id" value="' . (int) $id . '">';
		wp_nonce_field( 'plainmap_save_' . (int) $id );
		echo '<input type="hidden" name="plainmap_rows" id="plainmap-rows" value=""><input type="hidden" name="plainmap_colors" id="plainmap-colors" value="">';
		// The script sets these to 1 when it has filled the two fields above; the server keeps what is stored if they are missing.
		echo '<input type="hidden" name="plainmap_rows_set" id="plainmap-rows-set" value=""><input type="hidden" name="plainmap_colors_set" id="plainmap-colors-set" value="">';
		$sources = self::sources();
		$custom  = array_filter(
			$sources,
			static function ( $source, $source_id ) {
				return null !== $source['render'] || ! in_array( $source_id, array( 'paste', 'csv' ), true );
			},
			ARRAY_FILTER_USE_BOTH
		);

		echo '<div class="plainmap-cols"><div class="plainmap-controls">';

		// Title.
		echo '<div class="plainmap-field"><label for="plainmap-title-input">' . esc_html__( 'Title', 'plainmap' ) . '</label><input type="text" id="plainmap-title-input" name="plainmap_title" class="regular-text" value="' . esc_attr( $title ) . '" maxlength="200" aria-describedby="plainmap-title-help"><p class="description" id="plainmap-title-help">' . esc_html__( 'Shown above the map and in your list of maps.', 'plainmap' ) . '</p></div>';

		// Type.
		echo '<fieldset class="plainmap-field"><legend>' . esc_html__( 'Map type', 'plainmap' ) . '</legend><div class="plainmap-choice">';
		foreach ( $types as $type_id => $type ) {
			echo '<label><input type="radio" name="plainmap_type" value="' . esc_attr( $type_id ) . '"' . checked( $s['type'], $type_id, false ) . '> <span>' . esc_html( $type['label'] ) . '</span></label>';
		}
		echo '</div></fieldset>';

		// Data. Where the numbers come from is a choice only when an add-on has added a source.
		if ( $custom ) {
			$chosen = isset( $sources[ $s['source'] ] ) ? $s['source'] : 'paste';
			echo '<fieldset class="plainmap-field"><legend>' . esc_html__( 'Where the numbers come from', 'plainmap' ) . '</legend><div class="plainmap-choice">';
			foreach ( $sources as $source_id => $source ) {
				echo '<label><input type="radio" name="plainmap_source" value="' . esc_attr( $source_id ) . '"' . checked( $chosen, $source_id, false ) . '> <span>' . esc_html( $source['label'] ) . '</span></label>';
			}
			echo '</div></fieldset>';
			foreach ( $custom as $source_id => $source ) {
				if ( null === $source['render'] ) {
					continue;
				}
				echo '<div class="plainmap-field plainmap-source" data-plainmap-source="' . esc_attr( $source_id ) . '">';
				call_user_func( $source['render'], (int) $id, $s );
				echo '</div>';
			}
		} else {
			echo '<input type="hidden" name="plainmap_source" value="' . esc_attr( 'csv' === $s['source'] ? 'csv' : 'paste' ) . '">';
		}
		echo '<div class="plainmap-field"><label for="plainmap-paste">' . esc_html__( 'Your numbers', 'plainmap' ) . '</label>';
		echo '<p class="description" id="plainmap-paste-help">' . esc_html__( 'Copy two columns from your spreadsheet and paste them here: a name or code, then a number. Optional third column: a link opened when the region is clicked. Optional fourth: a short note shown in the tooltip.', 'plainmap' ) . '</p>';
		echo '<textarea id="plainmap-paste" rows="10" class="large-text code" spellcheck="false" aria-describedby="plainmap-paste-help plainmap-report">' . esc_textarea( self::paste_text( $s, $types[ $s['type'] ] ) ) . '</textarea>';
		echo '<p class="plainmap-filerow"><label class="button" for="plainmap-file">' . esc_html__( 'Choose a CSV file', 'plainmap' ) . '</label><input type="file" id="plainmap-file" accept=".csv,.tsv,.txt,text/csv,text/plain"> <button type="button" class="button-link" id="plainmap-example">' . esc_html__( 'Fill in an example', 'plainmap' ) . '</button> <button type="button" class="button-link" id="plainmap-clear">' . esc_html__( 'Clear', 'plainmap' ) . '</button></p>';
		echo '<div id="plainmap-report" class="plainmap-report" role="status" aria-live="polite"></div></div>';

		// Colours.
		echo '<fieldset class="plainmap-field"><legend>' . esc_html__( 'Colours', 'plainmap' ) . '</legend><div class="plainmap-ramps">';
		$names = array(
			'teal'  => __( 'Teal', 'plainmap' ),
			'blue'  => __( 'Blue', 'plainmap' ),
			'green' => __( 'Green', 'plainmap' ),
			'amber' => __( 'Amber', 'plainmap' ),
			'rose'  => __( 'Rose', 'plainmap' ),
		);
		foreach ( $ramps as $ramp_id => $stops ) {
			$name = isset( $names[ $ramp_id ] ) ? $names[ $ramp_id ] : $ramp_id;
			echo '<label class="plainmap-ramp"><input type="radio" name="plainmap_ramp" value="' . esc_attr( $ramp_id ) . '"' . checked( $s['ramp'], $ramp_id, false ) . '><span class="plainmap-chip" style="background:linear-gradient(90deg,' . esc_attr( implode( ',', $stops ) ) . ')"></span><span class="screen-reader-text">' . esc_html( $name ) . '</span></label>';
		}
		echo '<label class="plainmap-ramp"><input type="radio" name="plainmap_ramp" value="brand"' . checked( $s['ramp'], 'brand', false ) . '><span class="plainmap-chip" id="plainmap-brand-chip"></span><span class="screen-reader-text">' . esc_html__( 'My own colour', 'plainmap' ) . '</span></label>';
		echo '</div><p class="plainmap-brandrow"><label for="plainmap-brand">' . esc_html__( 'My own colour', 'plainmap' ) . '</label> <input type="color" id="plainmap-brand" name="plainmap_brand" value="' . esc_attr( $s['brand'] ) . '"> <span id="plainmap-brand-note" class="description"></span></p>';
		echo '<div class="plainmap-choice"><label><input type="radio" name="plainmap_scale" value="smooth"' . checked( $s['scale'], 'smooth', false ) . '> <span>' . esc_html__( 'Smooth shading', 'plainmap' ) . '</span></label><label><input type="radio" name="plainmap_scale" value="steps"' . checked( $s['scale'], 'steps', false ) . '> <span>' . esc_html__( 'Five steps', 'plainmap' ) . '</span></label></div></fieldset>';

		// Words.
		echo '<fieldset class="plainmap-field"><legend>' . esc_html__( 'Words and numbers', 'plainmap' ) . '</legend>';
		self::text_field( 'plainmap_caption', __( 'Caption under the title', 'plainmap' ), $s['caption'], 400 );
		self::text_field( 'plainmap_legend', __( 'Legend label (what the colours mean)', 'plainmap' ), $s['legend'], 80 );
		self::text_field( 'plainmap_none', __( 'Word for regions with no data', 'plainmap' ), $s['none'], 40, __( 'No data', 'plainmap' ) );
		echo '<div class="plainmap-inline-fields">';
		self::text_field( 'plainmap_prefix', __( 'Before each number', 'plainmap' ), $s['prefix'], 12, '$' );
		self::text_field( 'plainmap_suffix', __( 'After each number', 'plainmap' ), $s['suffix'], 12, '%' );
		echo '<div class="plainmap-field"><label for="plainmap-decimals">' . esc_html__( 'Decimals', 'plainmap' ) . '</label><select id="plainmap-decimals" name="plainmap_decimals">';
		echo '<option value="auto"' . selected( $s['decimals'], 'auto', false ) . '>' . esc_html__( 'As in your numbers', 'plainmap' ) . '</option>';
		foreach ( array( '0', '1', '2', '3', '4' ) as $n ) {
			echo '<option value="' . esc_attr( $n ) . '"' . selected( $s['decimals'], $n, false ) . '>' . esc_html( $n ) . '</option>';
		}
		echo '</select></div></div></fieldset>';

		// Click.
		echo '<fieldset class="plainmap-field"><legend>' . esc_html__( 'When a visitor clicks a region', 'plainmap' ) . '</legend><div class="plainmap-choice">';
		echo '<label><input type="radio" name="plainmap_click" value="tip"' . checked( $s['click'], 'tip', false ) . '> <span>' . esc_html__( 'Show its figure', 'plainmap' ) . '</span></label>';
		echo '<label><input type="radio" name="plainmap_click" value="link"' . checked( $s['click'], 'link', false ) . '> <span>' . esc_html__( 'Open its link (the third column)', 'plainmap' ) . '</span></label>';
		echo '</div></fieldset>';

		/**
		 * Prints an add-on's own controls inside the editor form, above the Save button. Fields printed here are posted with the
		 * form and read in the plainmap_map_saved action; the nonce is already part of the form.
		 *
		 * @param int   $id Map number (0 for a map not saved yet).
		 * @param array $s  The map's settings as stored.
		 */
		do_action( 'plainmap_editor_panels', (int) $id, $s );

		// Printed disabled: the script enables it once it is running, so a save never goes out without the rows it reads.
		echo '<p class="submit"><button type="submit" id="plainmap-save" class="button button-primary button-large" disabled>' . esc_html__( 'Save map', 'plainmap' ) . '</button></p>';
		if ( $id ) {
			echo '<div class="plainmap-field"><span class="plainmap-label">' . esc_html__( 'Place it on a page', 'plainmap' ) . '</span><p class="description">' . esc_html__( 'In the block editor add the Region map block and choose this map. Anywhere else, paste this shortcode:', 'plainmap' ) . '</p>';
			self::shortcode_field( $id );
			echo '</div>';
		}
		echo '</div>';

		// Preview.
		echo '<div class="plainmap-previewcol"><div class="plainmap-previewbox"><h2>' . esc_html__( 'Preview', 'plainmap' ) . '</h2><div id="plainmap-preview" class="plainmap"></div><p class="description" id="plainmap-preview-note"></p></div></div>';
		echo '</div></form>';
	}

	/**
	 * A labelled one-line text field.
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param string $value       Current value.
	 * @param int    $max         Longest allowed.
	 * @param string $placeholder Placeholder.
	 * @return void
	 */
	private static function text_field( $name, $label, $value, $max, $placeholder = '' ) {
		$id = str_replace( '_', '-', $name );
		echo '<div class="plainmap-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) $max . '" placeholder="' . esc_attr( $placeholder ) . '" class="regular-text"></div>';
	}

	/**
	 * The stored rows as the text that goes back in the paste box (tab separated, with a header).
	 *
	 * @param array $s    Cleaned settings.
	 * @param array $type The type.
	 * @return string
	 */
	private static function paste_text( $s, $type ) {
		if ( ! $s['rows'] ) {
			return '';
		}
		$with_link = false;
		$with_note = false;
		foreach ( $s['rows'] as $row ) {
			$with_link = $with_link || isset( $row['l'] );
			$with_note = $with_note || isset( $row['t'] );
		}
		$head = array( $type['column'], '' !== $s['legend'] ? $s['legend'] : __( 'Figure', 'plainmap' ) );
		if ( $with_link || $with_note ) {
			$head[] = __( 'Link', 'plainmap' );
		}
		if ( $with_note ) {
			$head[] = __( 'Note', 'plainmap' );
		}
		// A cell with a quote or a tab is wrapped in quotes with the quotes doubled, as a spreadsheet exports it, so the
		// box reads back to exactly what was saved (5" wide stays 5" wide).
		$cell  = static function ( $text ) {
			return false !== strpbrk( $text, "\"\t" ) ? '"' . str_replace( '"', '""', $text ) . '"' : $text;
		};
		$head  = array_map( $cell, $head );
		$lines = array( implode( "\t", $head ) );
		foreach ( $s['rows'] as $row ) {
			$cells = array( $row['n'], Plainmap_Settings::number_string( $row['v'] ) );
			if ( $with_link || $with_note ) {
				$cells[] = isset( $row['l'] ) ? $row['l'] : '';
			}
			if ( $with_note ) {
				$cells[] = isset( $row['t'] ) ? $row['t'] : '';
			}
			$lines[] = implode( "\t", array_map( $cell, $cells ) );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Redirects back to the screen with a notice.
	 *
	 * @param string $notice Notice code.
	 * @param array  $args   Further query arguments.
	 * @return void
	 */
	private static function back( $notice, $args = array() ) {
		wp_safe_redirect( self::url( array_merge( array( 'plainmap_notice' => $notice ), $args ) ) );
		exit;
	}

	/**
	 * Saves a map from the editor's form.
	 *
	 * @return void
	 */
	public static function handle_save() {
		$id = isset( $_POST['plainmap_id'] ) ? absint( wp_unslash( $_POST['plainmap_id'] ) ) : 0;
		check_admin_referer( 'plainmap_save_' . $id );
		if ( $id ? ! current_user_can( 'edit_post', $id ) : ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to save this map.', 'plainmap' ), '', array( 'response' => 403 ) );
		}
		$text  = static function ( $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked at the top of handle_save().
			return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		};
		$affix = static function ( $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; Plainmap_Settings::affix() strips tags and control characters here, and keeps the spaces sanitize_text_field() would trim.
			return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? Plainmap_Settings::affix( wp_unslash( $_POST[ $key ] ) ) : '';
		};
		// The Maps screen's script fills the rows and colours fields and sets "<field>_set" to 1 beside each. Without that
		// marker (the script did not run) or with something that is not valid JSON, null comes back and the stored value is kept.
		// An owner who really emptied the box sends "[]" with the marker, which is honoured. $clean cleans what was decoded.
		$json  = static function ( $key, $clean ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; this is JSON, which text cleaning would break: it is decoded below and every field of it is cleaned there by $clean.
			$set = isset( $_POST[ $key . '_set' ] ) && '1' === $_POST[ $key . '_set' ];
			$raw = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
			// phpcs:enable
			if ( strlen( $raw ) > Plainmap_Admin::MAX_JSON ) {
				return false;
			}
			if ( ! $set || '' === $raw ) {
				return null;
			}
			$data = json_decode( $raw, true );
			return is_array( $data ) ? $clean( $data ) : null;
		};

		$type = $text( 'plainmap_type' );
		if ( null === Plainmap_Types::get( $type ) ) {
			self::back(
				'badtype',
				$id ? array(
					'action' => 'edit',
					'map'    => $id,
				) : array( 'action' => 'new' )
			);
		}
		$rows   = $json(
			'plainmap_rows',
			static function ( $data ) use ( $type ) {
				return Plainmap_Settings::rows( $data, $type );
			}
		);
		$colors = $json( 'plainmap_colors', array( 'Plainmap_Settings', 'colors' ) );
		if ( false === $rows || false === $colors ) {
			self::back( 'toolarge', $id ? array( 'action' => 'edit', 'map' => $id ) : array( 'action' => 'new' ) );
		}
		$stored  = $id ? Plainmap_Store::raw( $id ) : array();
		$sources = self::sources();
		if ( null === $rows ) {
			$rows = isset( $stored['rows'] ) && is_array( $stored['rows'] ) ? $stored['rows'] : array();
		}
		$ramp = $text( 'plainmap_ramp' );
		if ( null === $colors ) {
			// No colours came with the form: a preset's own colours follow the chosen ramp, anything else keeps what is stored.
			$presets = Plainmap_Settings::ramps();
			if ( isset( $presets[ $ramp ] ) ) {
				$colors = $presets[ $ramp ];
			} else {
				$colors = isset( $stored['colors'] ) && is_array( $stored['colors'] ) ? $stored['colors'] : null;
			}
		}
		$input = array(
			'type'     => $type,
			'source'   => isset( $sources[ $text( 'plainmap_source' ) ] ) ? $text( 'plainmap_source' ) : ( isset( $stored['source'] ) ? $stored['source'] : 'paste' ),
			'rows'     => $rows,
			'colors'   => $colors,
			'ramp'     => $ramp,
			'brand'    => $text( 'plainmap_brand' ),
			'scale'    => $text( 'plainmap_scale' ),
			'caption'  => $text( 'plainmap_caption' ),
			'legend'   => $text( 'plainmap_legend' ),
			'none'     => $text( 'plainmap_none' ),
			'prefix'   => $affix( 'plainmap_prefix' ),
			'suffix'   => $affix( 'plainmap_suffix' ),
			'decimals' => $text( 'plainmap_decimals' ),
			'click'    => $text( 'plainmap_click' ),
		);
		$input['title'] = $text( 'plainmap_title' );
		$saved          = Plainmap_Store::save( $id, $input['title'], $input );
		if ( is_wp_error( $saved ) ) {
			self::back( 'failed' );
		}
		/**
		 * Runs after a map is saved from the editor, so an add-on can store the settings it printed with plainmap_editor_panels.
		 * The nonce and the user's right to edit this map have been checked; read your own fields from the request, unslash and
		 * clean them yourself.
		 *
		 * @param int   $saved    The map's number.
		 * @param array $settings The settings as saved (cleaned).
		 */
		$after = Plainmap_Store::get( (int) $saved );
		do_action( 'plainmap_map_saved', (int) $saved, $after ? $after['settings'] : array() );
		self::back(
			'saved',
			array(
				'action' => 'edit',
				'map'    => $saved,
			)
		);
	}

	/**
	 * Deletes a map.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$id = isset( $_POST['plainmap_id'] ) ? absint( wp_unslash( $_POST['plainmap_id'] ) ) : 0;
		check_admin_referer( 'plainmap_delete_' . $id );
		if ( ! $id || ! current_user_can( 'delete_post', $id ) ) {
			wp_die( esc_html__( 'You do not have permission to delete this map.', 'plainmap' ), '', array( 'response' => 403 ) );
		}
		Plainmap_Store::delete( $id );
		self::back( 'deleted' );
	}

	/**
	 * Makes a copy of a map and opens it.
	 *
	 * @return void
	 */
	public static function handle_duplicate() {
		$id = isset( $_POST['plainmap_id'] ) ? absint( wp_unslash( $_POST['plainmap_id'] ) ) : 0;
		check_admin_referer( 'plainmap_duplicate_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You do not have permission to copy this map.', 'plainmap' ), '', array( 'response' => 403 ) );
		}
		$map = Plainmap_Store::get( $id );
		if ( ! $map ) {
			self::back( 'failed' );
		}
		/* translators: %s: the name of the map that was copied. */
		$title = sprintf( __( '%s (copy)', 'plainmap' ), $map['title'] );
		$raw   = Plainmap_Store::raw( $id );
		$new   = Plainmap_Store::save( 0, $title, $raw, $raw );
		if ( is_wp_error( $new ) ) {
			self::back( 'failed' );
		}
		// An add-on keeps its settings in post meta; they go to the copy too.
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( in_array( $key, array( Plainmap_Store::META_KEY, Plainmap_Usage::META_KEY ), true ) || 0 === strpos( $key, '_edit_' ) || 0 === strpos( $key, '_wp_' ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		/**
		 * Runs after a map is copied, once the nonce and the user's right to edit the original are checked. The copy already has
		 * the original's other post meta; use this for anything that meta cannot carry (a row in your own table, say).
		 *
		 * @param int $new The copy's number.
		 * @param int $old The original's number.
		 */
		do_action( 'plainmap_map_duplicated', (int) $new, (int) $id );
		self::back(
			'duplicated',
			array(
				'action' => 'edit',
				'map'    => $new,
			)
		);
	}
}
