<?php
/**
 * Plugin Name:       Katalogiq
 * Plugin URI:        https://katalogiq.com/
 * Description:       Connect your WooCommerce store to Katalogiq: sync products, review AI scene photos, studio shots and cut-outs, and add approved images to your product galleries.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            NorthDock
 * Author URI:        https://profiles.wordpress.org/northdock/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       katalogiq
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Katalogiq
 */

/*
Katalogiq is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
any later version.

Katalogiq is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KATALOGIQ_VERSION', '1.0.0' );
define( 'KATALOGIQ_FILE', __FILE__ );
define( 'KATALOGIQ_DIR', plugin_dir_path( __FILE__ ) );
define( 'KATALOGIQ_URL', plugin_dir_url( __FILE__ ) );

require_once KATALOGIQ_DIR . 'includes/class-katalogiq-api.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-images.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-sync.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-render.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-admin.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-ajax.php';
require_once KATALOGIQ_DIR . 'includes/class-katalogiq-plugin.php';

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KATALOGIQ_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Katalogiq_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Katalogiq_Plugin', 'deactivate' ) );

Katalogiq_Plugin::instance();
