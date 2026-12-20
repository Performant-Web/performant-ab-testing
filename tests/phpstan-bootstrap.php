<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\AbTesting
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-ab-testing/performant-ab-testing.php' );

// WP-CLI is not installed for PHPStan: stub what src/Cli.php calls.
if ( ! class_exists( 'WP_CLI' ) ) {
	// phpcs:disable
	class WP_CLI {
		public static function add_command( string $name, $callable ): void {}
		public static function log( string $message ): void {}
		public static function success( string $message ): void {}
		public static function error( string $message, $exit = true ): void {}
		public static function halt( int $code ): void {}
		public static function print_value( $value, array $assoc_args = array() ): void {}
	}
	// phpcs:enable
}
