<?php
// Analysis-only stand-in for the WP-CLI members the search commands call. Never loaded at runtime.
if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
		/**
		 * Register a command.
		 *
		 * @param string       $name Command.
		 * @param string|class $handler Handler.
		 */
		public static function add_command( string $name, $handler ): void {}
		/**
		 * Print a line.
		 *
		 * @param string $message Text.
		 */
		public static function log( string $message ): void {}
		/**
		 * Print a success line.
		 *
		 * @param string $message Text.
		 */
		public static function success( string $message ): void {}
		/**
		 * Print an error and exit.
		 *
		 * @param string $message Text.
		 * @return never
		 */
		public static function error( string $message ) {
			exit( 1 );
		}
	}
}
