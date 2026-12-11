<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// This plugin holds no licence and never contacts an external server, so
// uninstalling it cannot affect a Pro licence. Releasing the activation slot
// is the Pro add-on's job, in its own uninstall routine — deleting the free
// plugin must never cost someone their licence activation.

// Always unschedule our cron events, whether or not settings are being kept —
// leaving them behind means WordPress keeps firing hooks that no longer exist.
if ( file_exists( __DIR__ . '/includes/class-dango-utilities-cron.php' ) ) {
    require_once __DIR__ . '/includes/class-dango-utilities-cron.php';
    Dango_Utilities_Cron::clear_all();
}

// Check the user's delete-on-uninstall preference
$dango_utilities_settings = get_option( 'dango_utilities_settings', [] );
$dango_utilities_delete   = is_array( $dango_utilities_settings ) && ! empty( $dango_utilities_settings['data_purging']['delete_settings_on_uninstall'] );

if ( ! $dango_utilities_delete ) {
    return;
}

global $wpdb;

// ---- Core options ----
delete_option( 'dango_utilities_settings' );
delete_option( 'dango_utilities_version' );
delete_option( 'dango_utilities_activation_redirect' );
delete_option( 'dango_utilities_paused_crons' );
delete_option( 'dango_utilities_custom_schedules' );
delete_option( 'dango_utilities_email_log' );
delete_option( 'dango_utilities_searchmeter_migrated' );
delete_option( 'dango_utilities_task_runs' );
delete_option( 'dango_utilities_fp_flush' );
delete_option( 'dango_utilities_cache_gen' );

// Frontend posting: the per-user "can write articles" tick. The articles
// themselves are the site's content and stay.
foreach ( get_users( array( 'capability' => 'dango_write_articles', 'fields' => 'all' ) ) as $dango_writer ) {
    $dango_writer->remove_cap( 'dango_write_articles' );
}

// Administrator alerts: remembered sign-in addresses (hashed).
delete_metadata( 'user', 0, 'dango_utilities_known_ips', '', true );

// ---- Transients ----
// Named ones first, then a prefix sweep for the hash-keyed analytics caches
// which cannot be addressed by name. Both the value row and its separate
// timeout row have to go, or an orphaned timeout is left behind.
delete_transient( 'dango_utilities_ttfb' );
delete_transient( 'dango_utilities_autoload_size' );
delete_transient( 'dango_utilities_failed_logins' );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
foreach ( array( 'dango_utilities_', 'dango_oa_', 'dango_password_rule_', 'dango_empty_cart' ) as $dango_prefix ) {
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( '_transient_' . $dango_prefix ) . '%'
        )
    );
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( '_transient_timeout_' . $dango_prefix ) . '%'
        )
    );
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

// ---- Debug log folder (uploads/dango-system-utilities) ----
// Only the files this plugin writes there: its log files, index.php and
// .htaccess. The folder itself goes when nothing else is left in it.
$dango_uploads = wp_upload_dir( null, false );
if ( empty( $dango_uploads['error'] ) && ! empty( $dango_uploads['basedir'] ) ) {
    $dango_log_dir = trailingslashit( $dango_uploads['basedir'] ) . 'dango-system-utilities';
    if ( is_dir( $dango_log_dir ) ) {
        foreach ( array_merge( (array) glob( $dango_log_dir . '/*.log' ), array( $dango_log_dir . '/index.php', $dango_log_dir . '/.htaccess' ) ) as $dango_file ) {
            if ( is_file( $dango_file ) ) {
                wp_delete_file( $dango_file );
            }
        }
        if ( ! glob( $dango_log_dir . '/*' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder, now empty.
            rmdir( $dango_log_dir );
        }
    }
}

// ---- Tables owned by this plugin ----
// Pro's own tables are dropped by the Pro add-on's uninstall routine; this
// plugin never creates them and must not remove data it does not own.
// Table names are hard-coded strings prefixed with $wpdb->prefix (never user
// input) and cannot be bound as placeholders; this is a one-time uninstall
// schema teardown, so caching does not apply.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'dango_utilities_search_summary' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'dango_utilities_search_recent' );
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
