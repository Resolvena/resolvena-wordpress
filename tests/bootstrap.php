<?php
/**
 * PHPUnit bootstrap: WordPress's own test framework, with the plugin loaded
 * the way a must-use plugin would be.
 *
 * @package Resolvena
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$resolvena_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
if ( ! $resolvena_tests_dir ) {
	echo "wp-phpunit is not installed: run `composer install`.\n";
	exit( 1 );
}

require_once $resolvena_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/resolvena.php';
	}
);

require $resolvena_tests_dir . '/includes/bootstrap.php';
