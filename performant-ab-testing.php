<?php
/**
 * Plugin Name:       Performant AB Testing
 * Description:       A/B test a headline, button or section on cached pages. No flicker, no cookies, no account. A result only when the sample is big enough.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-ab-testing
 *
 * @package Performant\AbTesting
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFAB_VERSION', '0.1.0' );
define( 'PERFAB_FILE', __FILE__ );
define( 'PERFAB_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\AbTesting\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\AbTesting\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AbTesting\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( PERFAB_FILE, array( 'Performant\\AbTesting\\Lifecycle', 'activate' ) );
register_deactivation_hook( PERFAB_FILE, array( 'Performant\\AbTesting\\Lifecycle', 'deactivate' ) );
add_action( 'plugins_loaded', array( Performant\AbTesting\Plugin::class, 'boot' ) );
