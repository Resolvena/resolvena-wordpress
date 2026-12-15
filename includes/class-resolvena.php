<?php
/**
 * The plugin.
 *
 * @package Resolvena
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the parts together, once.
 */
final class Resolvena {

	/**
	 * The one instance.
	 *
	 * @var Resolvena|null
	 */
	private static $instance = null;

	/**
	 * The messenger tag.
	 *
	 * @var Resolvena_Frontend
	 */
	public $frontend;

	/**
	 * The connection endpoints.
	 *
	 * @var Resolvena_Connect
	 */
	public $connect;

	/**
	 * The store.
	 *
	 * @var Resolvena_WooCommerce
	 */
	public $woocommerce;

	/**
	 * The settings screen.
	 *
	 * @var Resolvena_Admin|null
	 */
	public $admin = null;

	/**
	 * Boot, or return the booted plugin.
	 *
	 * @return Resolvena
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	private function __construct() {
		register_activation_hook( RESOLVENA_FILE, array( __CLASS__, 'activate' ) );

		add_action( 'init', array( $this, 'load_textdomain' ) );

		$this->frontend    = new Resolvena_Frontend();
		$this->connect     = new Resolvena_Connect();
		$this->woocommerce = new Resolvena_WooCommerce();
		if ( is_admin() ) {
			$this->admin = new Resolvena_Admin();
		}
	}

	/**
	 * Translations. WordPress.org's language packs load on their own; the
	 * bundled Persian is for a site that installed the zip by hand.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'resolvena', false, dirname( plugin_basename( RESOLVENA_FILE ) ) . '/languages' );
	}

	/**
	 * First activation: the option exists, with defaults, so the settings
	 * screen never saves against a missing row.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( Resolvena_Options::OPTION, Resolvena_Options::defaults() );
	}
}
