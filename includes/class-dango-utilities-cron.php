<?php

defined( 'ABSPATH' ) || exit;

/**
 * Central registry of every WP-Cron hook this plugin schedules.
 *
 * Modules schedule their own events in register(), which only runs while the
 * module is enabled. Without a registry there is nothing to unschedule them
 * with when a module is switched off, the Pro tier lapses, or the plugin is
 * deactivated — the events stay in WordPress's cron array forever, firing on
 * schedule with no callback attached.
 */
final class Dango_Utilities_Cron {
    /**
     * Every recurring hook the plugin (free or Pro) may schedule. Add new hooks
     * here at the same time you add the wp_schedule_event() call.
     */
    const HOOKS = array(
        'dango_utilities_license_check',
        'dango_utilities_weekly_maintenance',
        'dango_pro_abandoned_cart_check',
        'dango_pro_cache_warmup_cron',
        'dango_pro_cleanup_cron',
        'dango_pro_email_log_cleanup',
        'dango_pro_integrity_cron',
        'dango_pro_link_scan_cron',
        'dango_pro_link_scan_continue',
        'dango_pro_login_log_cleanup',
        'dango_pro_pw_expiry_check',
        'dango_pro_reg_auto_reject_check',
        'dango_pro_report_cron',
        'dango_pro_slow_query_cleanup',
        'dango_pro_uptime_check',
    );

    /**
     * Unschedule every plugin cron event. Used on deactivate and uninstall.
     */
    public static function clear_all(): void {
        foreach ( self::HOOKS as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
    }

    /**
     * Drop scheduled events whose module is no longer loaded.
     *
     * Runs on 'init', after every enabled module has registered its callbacks,
     * so a plugin hook with no listener means the owning module is disabled or
     * the Pro tier is inactive. The weekly maintenance hook is excluded because
     * Dango_Utilities_Plugin::maybe_schedule_maintenance() owns its lifecycle.
     */
    public static function reconcile(): void {
        foreach ( self::HOOKS as $hook ) {
            if ( Dango_Utilities_Plugin::MAINTENANCE_HOOK === $hook ) {
                continue;
            }

            if ( ! has_action( $hook ) && wp_next_scheduled( $hook ) ) {
                wp_clear_scheduled_hook( $hook );
            }
        }
    }
}
