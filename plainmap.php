<?php
/**
 * Plugin Name:       Plainmap: Interactive US and World Maps
 * Plugin URI:        https://plainmap.zabaca.com
 * Description:       Colour-by-value maps of US states and world countries, made from a pasted spreadsheet and placed with a block or a shortcode. No outside requests, no tracking.
 * Author:            Zabaca
 * Author URI:        https://zabaca.com
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plainmap
 *
 * @package Plainmap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLAINMAP_VERSION', '0.1.0' );
define( 'PLAINMAP_FILE', __FILE__ );
define( 'PLAINMAP_DIR', plugin_dir_path( __FILE__ ) );

require_once PLAINMAP_DIR . 'includes/class-plainmap-types.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-settings.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-store.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-usage.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-assets.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-render.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-block.php';
require_once PLAINMAP_DIR . 'includes/class-plainmap-admin.php';

Plainmap_Types::init();
Plainmap_Store::init();
Plainmap_Usage::init();
Plainmap_Assets::init();
Plainmap_Render::init();
Plainmap_Block::init();
if ( is_admin() ) {
	Plainmap_Admin::init();
}
