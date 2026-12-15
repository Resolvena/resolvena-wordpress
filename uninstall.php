<?php
/**
 * Runs when the plugin is deleted from the plugins screen.
 *
 * Everything the plugin stored goes: the option with the key and secret,
 * the pending connection if any, and the per-person "not now" on the
 * notice. The workspace itself lives on Resolvena and is untouched; the REST
 * keys WooCommerce made for it are WooCommerce's, listed under its own
 * REST API settings.
 *
 * @package Resolvena
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'resolvena' );
delete_transient( 'resolvena_connect_state' );
delete_metadata( 'user', 0, 'resolvena_dismissed_connect_notice', '', true );
