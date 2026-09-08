<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Logger {

    /**
     * Plugin-owned directory inside the uploads folder.
     *
     * Plugin-written files belong under wp_upload_dir(), not in the wp-content
     * root, and the location has to come from WordPress rather than a hardcoded
     * constant so it is correct on installs that move or rename that folder.
     *
     * @return string|false Absolute directory path, or false if unavailable.
     */
    private static function log_dir() {
        $uploads = wp_upload_dir( null, false );

        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return false;
        }

        $dir = trailingslashit( $uploads['basedir'] ) . 'dango-system-utilities';

        if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        self::protect( $dir );

        return $dir;
    }

    /**
     * Keep the log out of reach of a browser on servers that would otherwise
     * serve it: an index.php stops directory listing, and the .htaccess denies
     * direct access on Apache.
     */
    private static function protect( string $dir ): void {
        if ( ! file_exists( $dir . '/index.php' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            @file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
        }

        if ( ! file_exists( $dir . '/.htaccess' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            @file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
        }
    }

    /**
     * Log file path. The name carries a per-site salt so the file cannot be
     * guessed and fetched on a server that ignores the rules above.
     *
     * @return string|false
     */
    private static function log_file() {
        $dir = self::log_dir();

        if ( ! $dir ) {
            return false;
        }

        return $dir . '/debug-' . substr( md5( wp_salt( 'nonce' ) ), 0, 12 ) . '.log';
    }

    private static function enabled(): bool {
        $settings = get_option( DANGO_UTILITIES_OPTION, [] );
        return ! empty( $settings['performance']['debug_log_enabled'] );
    }

    public static function log( string $message, string $context = 'General' ): void {
        if ( ! self::enabled() ) {
            return;
        }

        $file = self::log_file();

        if ( ! $file ) {
            return;
        }

        $timestamp = current_time( 'mysql' );
        error_log( "[{$timestamp}] [Dango System Utilities: {$context}] {$message}\n", 3, $file ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    }
}
