<?php
/**
 * Plugin Name:       Resolvena
 * Plugin URI:        https://github.com/Resolvena/resolvena-wordpress
 * Description:       The Resolvena AI support messenger on your site. It answers customers in Persian and English, hands off to your team, and with WooCommerce knows who is asking and finds their order.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Resolvena
 * Author URI:        https://resolvena.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       resolvena
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.1
 *
 * @package Resolvena
 */

defined( 'ABSPATH' ) || exit;

define( 'RESOLVENA_VERSION', '0.1.1' );
define( 'RESOLVENA_FILE', __FILE__ );
define( 'RESOLVENA_DIR', plugin_dir_path( __FILE__ ) );
define( 'RESOLVENA_URL', plugin_dir_url( __FILE__ ) );

require_once RESOLVENA_DIR . 'includes/class-resolvena-options.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena-identity.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena-frontend.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena-connect.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena-woocommerce.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena-admin.php';
require_once RESOLVENA_DIR . 'includes/class-resolvena.php';

Resolvena::instance();
