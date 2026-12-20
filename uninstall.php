<?php
/**
 * Uninstall: drops our tables and options, unless "Keep data" is on (SPEC §14).
 *
 * @package Performant\AbTesting
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AbTesting\Autoloader::register( __DIR__ . '/src' );

Performant\AbTesting\Lifecycle::uninstall();
