<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Plugin {
    const MAINTENANCE_HOOK = 'dango_utilities_weekly_maintenance';

    private static $instance = null;

    private $settings;
    private $admin;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function activate(): void {
        self::require_core();

        if ( false === get_option( DANGO_UTILITIES_OPTION ) ) {
            add_option( DANGO_UTILITIES_OPTION, Dango_Utilities_Settings::defaults(), '', false );
            add_option( 'dango_utilities_activation_redirect', 1, '', false );
        }

        update_option( 'dango_utilities_version', DANGO_UTILITIES_VERSION, false );
        Dango_Utilities_DB::create_search_tables();
    }

    public static function deactivate(): void {
        self::require_core();

        delete_transient( 'dango_utilities_ttfb' );
        Dango_Utilities_Cron::clear_all();
    }

    private function maybe_upgrade(): void {
        $installed = get_option( 'dango_utilities_version', '' );

        if ( $installed === DANGO_UTILITIES_VERSION ) {
            return;
        }

        self::require_core();
        Dango_Utilities_DB::create_search_tables();
        self::migrate_captcha_module_key();
        update_option( 'dango_utilities_version', DANGO_UTILITIES_VERSION, false );
    }

    /**
     * CAPTCHA moved from a Pro-only module ('pro_captcha') to a free one ('captcha')
     * in 1.5.2. Carry the old toggle across so sites that already had it running
     * don't silently lose their challenge on update. The keys themselves are
     * unchanged — they stay in the 'pro_settings' section.
     */
    private static function migrate_captcha_module_key(): void {
        $settings = get_option( 'dango_utilities_settings', array() );

        if ( ! is_array( $settings ) || ! isset( $settings['modules']['pro_captcha'] ) ) {
            return;
        }

        if ( ! isset( $settings['modules']['captcha'] ) ) {
            $settings['modules']['captcha'] = $settings['modules']['pro_captcha'];
        }

        unset( $settings['modules']['pro_captcha'] );
        update_option( 'dango_utilities_settings', $settings );
    }

    private function __construct() {
        self::require_core();

        // Translations for the plugin's own text domain are loaded automatically
        // by WordPress.org since WP 4.6, so no load_plugin_textdomain() call is
        // needed here.

        $this->maybe_upgrade();

        $this->settings = new Dango_Utilities_Settings();
        $this->admin    = new Dango_Utilities_Admin( $this->settings );

        $assets = new Dango_Utilities_Assets();
        $assets->register();

        $tasks = new Dango_Utilities_Tasks();
        $tasks->register();
        add_filter( 'dango_utilities_scheduled_tasks', array( $this, 'register_tasks' ), 5 );

        $this->admin->register();

        /**
         * Fired once the shared settings and admin objects exist, but before
         * modules are registered. The Pro add-on boots here: it hooks
         * 'dango_utilities_is_pro' so the tier check below is already correct,
         * and hooks 'dango_utilities_modules' to add its own modules.
         *
         * @param Dango_Utilities_Settings $settings Shared settings instance.
         * @param Dango_Utilities_Admin    $admin    Shared admin instance.
         */
        do_action( 'dango_utilities_init', $this->settings, $this->admin );

        $this->register_modules();

        add_action( self::MAINTENANCE_HOOK, array( $this, 'run_weekly_maintenance' ) );
        add_action( 'init', array( $this, 'maybe_schedule_maintenance' ) );
        add_action( 'init', array( 'Dango_Utilities_Cron', 'reconcile' ), 99 );
    }

    /**
     * Keep the weekly maintenance cron in sync with the setting. Schedules the
     * event when enabled and not yet scheduled; clears it when disabled. Runs on
     * every 'init' so toggling the setting takes effect on the next request
     * without needing reactivation.
     */
    public function maybe_schedule_maintenance(): void {
        $enabled   = (bool) $this->settings->get( 'data_purging', 'auto_maintenance_enabled', true );
        $scheduled = wp_next_scheduled( self::MAINTENANCE_HOOK );

        if ( $enabled && ! $scheduled ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::MAINTENANCE_HOOK );
        } elseif ( ! $enabled && $scheduled ) {
            wp_clear_scheduled_hook( self::MAINTENANCE_HOOK );
        }
    }

    /**
     * Weekly housekeeping: prune the plugin's own aged data so the site stays
     * light. Only ever touches System Utilities tables and transients — never
     * unrelated WordPress, WooCommerce, or third-party data. Pro time-series
     * logs are pruned only when the Pro tier is active.
     */
    public function run_weekly_maintenance(): void {
        if ( ! $this->settings->get( 'data_purging', 'auto_maintenance_enabled', true ) ) {
            return;
        }

        $this->run_maintenance_now();
    }

    /**
     * The maintenance pass itself, without the "is it switched on" guard, so
     * the Background Jobs panel can run it on demand even while the weekly
     * schedule is off.
     */
    public function run_maintenance_now(): void {
        $summary_days = (int) $this->settings->get( 'search_analytics', 'summary_retention_days', 90 );
        $recent_days  = (int) $this->settings->get( 'search_analytics', 'recent_retention_days', 30 );
        $purged       = Dango_Utilities_DB::purge_search_data( $summary_days, $recent_days );

        delete_transient( 'dango_utilities_ttfb' );
        delete_transient( 'dango_utilities_autoload_size' );

        // Let modules hook their own plugin-only cleanup onto the same schedule.
        do_action( 'dango_utilities_weekly_maintenance_run' );

        Dango_Utilities_Tasks::report(
            array(
                'summary' => sprintf(
                    /* translators: 1: search summary rows removed, 2: search log rows removed, 3: cached entries removed */
                    __( 'Removed %1$s old search summary row(s), %2$s search log row(s) and %3$s cached entry(ies).', 'dango-system-utilities' ),
                    number_format_i18n( (int) $purged['summary_deleted'] ),
                    number_format_i18n( (int) $purged['recent_deleted'] ),
                    number_format_i18n( (int) $purged['transients_deleted'] )
                ),
            )
        );
    }

    /**
     * This plugin's own background jobs, for the Background Jobs panel.
     *
     * @param array $tasks Jobs registered so far.
     */
    public function register_tasks( array $tasks ): array {
        $tasks['maintenance'] = array(
            'label'       => __( 'Weekly maintenance', 'dango-system-utilities' ),
            'description' => __( 'Prunes search analytics older than your retention settings and clears this plugin\'s cached report data. Never touches anything else.', 'dango-system-utilities' ),
            'hook'        => self::MAINTENANCE_HOOK,
            'callback'    => array( $this, 'run_maintenance_now' ),
            'button'      => __( 'Run maintenance now', 'dango-system-utilities' ),
        );

        return $tasks;
    }

    public function activation_redirect(): void {
        if ( ! current_user_can( 'manage_options' ) || ! get_option( 'dango_utilities_activation_redirect' ) ) {
            return;
        }

        if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }

        delete_option( 'dango_utilities_activation_redirect' );
        wp_safe_redirect( admin_url( 'admin.php?page=dango-utilities&first_setup=1&tab=settings' ) );
        exit;
    }

    private static function require_core(): void {
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-logger.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-settings.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-db.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-cron.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-tasks.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-admin.php';
        require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-assets.php';
    }

    /**
     * Is the Pro tier active?
     *
     * This plugin contains no licence client and never contacts an external
     * server. The separate "DANGO System Utilities Pro" add-on answers this filter
     * once it has verified its own licence. With only the free plugin
     * installed nothing hooks it, so this is always false and every Pro
     * section renders as a locked upsell.
     */
    public static function is_pro(): bool {
        return (bool) apply_filters( 'dango_utilities_is_pro', false );
    }

    private function register_modules(): void {
        $has_extra = $this->settings->has_any_extra_tool_enabled();

        $modules = array(
            'performance' => array(
                'file'  => 'class-dango-utilities-performance.php',
                'class' => 'Dango_Utilities_Performance',
            ),
            'security' => array(
                'file'  => 'class-dango-utilities-security.php',
                'class' => 'Dango_Utilities_Security',
            ),
            'diagnostics' => array(
                'file'  => 'class-dango-utilities-diagnostics.php',
                'class' => 'Dango_Utilities_Diagnostics',
            ),
            'cron_manager' => array(
                'file'  => 'class-dango-utilities-cron-manager.php',
                'class' => 'Dango_Utilities_Cron_Manager',
            ),
            'woocommerce' => array(
                'file'  => 'class-dango-utilities-woocommerce.php',
                'class' => 'Dango_Utilities_WooCommerce',
            ),
            'order_analytics' => array(
                'file'  => 'class-dango-utilities-order-analytics.php',
                'class' => 'Dango_Utilities_Order_Analytics',
            ),
            'search_analytics' => array(
                'file'  => 'class-dango-utilities-search-analytics.php',
                'class' => 'Dango_Utilities_Search_Analytics',
            ),
            'captcha' => array(
                'file'  => 'class-dango-utilities-captcha.php',
                'class' => 'Dango_Utilities_Captcha',
            ),
            'frontend_posts' => array(
                'file'  => 'class-dango-utilities-frontend-posts.php',
                'class' => 'Dango_Utilities_Frontend_Posts',
            ),
            'data_purging' => array(
                'file'  => 'class-dango-utilities-data-purging.php',
                'class' => 'Dango_Utilities_Data_Purging',
            ),
            'extra_tools' => array(
                'file'  => 'class-dango-utilities-extra-tools.php',
                'class' => 'Dango_Utilities_Extra_Tools',
            ),
        );

        /**
         * The Pro add-on registers its own modules here. Pro is a separate
         * plugin with its own folder, so this array only ever holds the free
         * modules; no Pro code is loaded from this plugin.
         *
         * @param array                    $modules  Module key => array{file,class}.
         * @param Dango_Utilities_Settings $settings Shared settings instance.
         */
        $modules = (array) apply_filters( 'dango_utilities_modules', $modules, $this->settings );

        // The admin screen needs to know which modules exist at all, not just
        // which are switched on, so it can render a section for a module the
        // user has yet to enable — and render nothing at all for one that is
        // not installed.
        $this->admin->set_available_modules( array_keys( $modules ) );

        foreach ( $modules as $key => $module ) {
            if ( 'extra_tools' === $key ) {
                // Read-only check of which admin screen is loading, to decide
                // whether to boot the extra-tools module; no state change, so no
                // nonce applies.
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
                if ( ! $has_extra && ! ( is_admin() && 'dango-utilities' === $current_page ) ) {
                    continue;
                }
            } elseif ( ! $this->settings->is_module_enabled( $key ) ) {
                continue;
            }

            if ( ! empty( $module['file'] ) ) {
                $file_path = $this->resolve_module_file( $module['file'] );
                if ( $file_path ) {
                    require_once $file_path;
                }
            }

            if ( class_exists( $module['class'] ) ) {
                $instance = new $module['class']( $this->settings );
                $instance->register();
                $this->admin->add_module( $key, $instance );
            }
        }

        $this->register_standalone_dashboard_widgets();
    }

    /**
     * Register the WP Dashboard widgets driven purely by their own
     * "dashboard_widget_enabled" flag, independent of the parent module toggle.
     *
     * The per-module register() already wires these when the module itself is
     * enabled, so here we only cover the case where the module is OFF but the
     * user has opted into just the dashboard widget — otherwise the checkbox
     * appeared to do nothing.
     */
    /**
     * Resolve a module class file to an absolute path.
     *
     * Pro modules carry their own subfolder prefix in the 'file' value
     * (e.g. 'pro/...' or 'pro/integrations/...') and live under includes/.
     * Free modules give a bare filename and live under includes/modules/.
     * We try includes/ first (covers Pro + any bare files kept at root),
     * then fall back to includes/modules/ (the free modules).
     *
     * @return string|false Absolute path if found, false otherwise.
     */
    private function resolve_module_file( string $file ) {
        // Modules contributed by the Pro add-on live in a different plugin
        // folder entirely, so they pass an absolute path rather than a name
        // to resolve against this plugin's directory.
        if ( is_file( $file ) ) {
            return $file;
        }

        $candidates = array(
            DANGO_UTILITIES_DIR . 'includes/' . $file,
            DANGO_UTILITIES_DIR . 'includes/modules/' . $file,
        );
        foreach ( $candidates as $path ) {
            if ( file_exists( $path ) ) {
                return $path;
            }
        }
        return false;
    }

    private function register_standalone_dashboard_widgets(): void {
        $widgets = array(
            'diagnostics' => array(
                'file'  => 'class-dango-utilities-diagnostics.php',
                'class' => 'Dango_Utilities_Diagnostics',
            ),
            'search_analytics' => array(
                'file'  => 'class-dango-utilities-search-analytics.php',
                'class' => 'Dango_Utilities_Search_Analytics',
            ),
        );

        foreach ( $widgets as $key => $module ) {
            if ( $this->settings->is_module_enabled( $key ) ) {
                continue; // Already handled by the module's own register().
            }
            if ( ! $this->settings->get( $key, 'dashboard_widget_enabled', false ) ) {
                continue;
            }

            $file_path = $this->resolve_module_file( $module['file'] );
            if ( $file_path ) {
                require_once $file_path;
            }
            if ( class_exists( $module['class'] ) ) {
                $instance = new $module['class']( $this->settings );
                add_action( 'wp_dashboard_setup', array( $instance, 'register_dashboard_widget' ) );
            }
        }
    }
}
