<?php
/**
 * Deleting the plugin removes its maps. Deactivating keeps everything.
 *
 * @package Plainmap
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes every saved map of the current site.
 *
 * @return void
 */
function plainmap_uninstall_site() {
	$ids = get_posts(
		array(
			'post_type'      => 'plainmap_map',
			'post_status'    => array_values( get_post_stati() ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $plainmap_site_id ) {
		switch_to_blog( $plainmap_site_id );
		plainmap_uninstall_site();
		restore_current_blog();
	}
} else {
	plainmap_uninstall_site();
}
