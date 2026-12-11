<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Admin {
    private $settings;
    private $modules = array();
    private $available_modules = array();
    private $rendered_checkboxes = array();

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_action( 'admin_init', array( $this, 'activation_redirect' ) );
        add_action( 'admin_post_dango_utilities_save_settings', array( $this, 'save_settings' ) );
        add_action( 'admin_post_dango_utilities_export_settings_json', array( $this, 'export_settings_json' ) );
        add_action( 'admin_post_dango_utilities_import_settings_json', array( $this, 'import_settings_json' ) );
        add_action( 'admin_post_dango_utilities_apply_recommended', array( $this, 'apply_recommended_settings' ) );
        add_action( 'admin_post_dango_utilities_apply_preset', array( $this, 'apply_preset' ) );
        add_action( 'wp_ajax_dango_utilities_search_index', array( $this, 'ajax_search_index' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( DANGO_UTILITIES_FILE ), array( $this, 'plugin_action_links' ) );
    }

    public function add_module( string $key, object $module ): void {
        $this->modules[ $key ] = $module;
    }

    public function set_modules( array $modules ): void {
        $this->modules = $modules;
    }

    /**
     * Record every module key that is installed, whether or not it is switched
     * on. Settings are only ever rendered for modules that are actually
     * present — this plugin never shows disabled placeholder controls for
     * features it does not ship.
     *
     * @param string[] $keys Registered module keys.
     */
    public function set_available_modules( array $keys ): void {
        $this->available_modules = $keys;
    }

    /** Whether a module is installed (not necessarily enabled). */
    public function has_module( string $module_key ): bool {
        return in_array( $module_key, $this->available_modules, true );
    }

    /**
     * Open an add-on module's settings section.
     *
     * Every section is its own card, so a tab with a dozen modules on it reads
     * as a dozen separate things rather than one undifferentiated column of
     * fields — which is exactly how the Security tab used to read.
     *
     * Returns false when that module is not installed, in which case nothing at
     * all has been rendered and the caller skips its rows. A caller that gets
     * true MUST close the card with end_section().
     */
    public function addon_section( string $module_key, string $label, string $description = '', bool $recommended = false ): bool {
        if ( ! $this->has_module( $module_key ) ) {
            return false;
        }

        $this->open_section();
        $this->module_section_header( $module_key, $label, false, $description, $recommended );

        return true;
    }

    /** Open a settings card. Pair with end_section(). */
    private function open_section(): void {
        echo '<div class="dango-setting-card">';
    }

    /** Close the card opened by open_section() / addon_section(). */
    public function end_section(): void {
        echo '</div>';
    }

    /**
     * A heading that groups several cards on one tab.
     *
     * Tabs grew to ten-plus modules apiece and the only thing separating, say,
     * login hardening from SVG uploads was the order they happened to be
     * written in. Grouping them gives the page a shape you can scan.
     */
    public function group_heading( string $title, string $description = '' ): void {
        echo '<div class="dango-group-heading">';
        echo '<h2>' . esc_html( $title ) . '</h2>';
        if ( '' !== $description ) {
            echo '<p>' . esc_html( $description ) . '</p>';
        }
        echo '</div>';
    }

    /**
     * A coloured callout inside a card, for the consequence a setting has that
     * its label cannot say on its own — a phone number that becomes public, a
     * lockout you can inflict on yourself, an upload type that carries script.
     *
     * @param string $level 'info', 'warn' or 'danger'.
     */
    public function callout( string $text, string $level = 'warn' ): void {
        $levels = array(
            'info'   => '&#8505;',
            'warn'   => '&#9888;',
            'danger' => '&#9888;',
        );
        $icon = $levels[ $level ] ?? $levels['warn'];

        echo '<p class="dango-callout dango-callout-' . esc_attr( $level ) . '">';
        echo '<span class="dango-callout-icon" aria-hidden="true">' . wp_kses_post( $icon ) . '</span>';
        echo '<span>' . esc_html( $text ) . '</span>';
        echo '</p>';
    }

    /**
     * A pointer to where a related setting actually lives, so one feature never
     * has to be configured from two different tabs.
     */
    private function cross_reference( string $text, string $tab, string $link_text ): void {
        echo '<p class="dango-callout dango-callout-info">';
        echo '<span class="dango-callout-icon" aria-hidden="true">&#8505;</span>';
        echo '<span>' . esc_html( $text ) . ' <a href="' . esc_url( $this->tab_url( $tab ) ) . '">' . esc_html( $link_text ) . '</a></span>';
        echo '</p>';
    }

    /** Whether any of the given add-on modules is installed. */
    private function has_any_module( array $keys ): bool {
        foreach ( $keys as $key ) {
            if ( $this->has_module( $key ) ) {
                return true;
            }
        }

        return false;
    }

    public function admin_menu(): void {
        add_menu_page(
            __( 'DANGO System Utilities', 'dango-system-utilities' ),
            __( 'DANGO System Utilities', 'dango-system-utilities' ),
            'manage_options',
            'dango-utilities',
            array( $this, 'render_page' ),
            'dashicons-admin-tools',
            58
        );

        // Detailed report sub-pages. These surface each module's full
        // render_admin() report (data tables, tools) which is otherwise not
        // reachable from the tabbed settings screen. Only shown when the
        // owning module is active, so the menu stays clean.
        if ( $this->settings->is_module_enabled( 'search_analytics' ) ) {
            add_submenu_page(
                'dango-utilities',
                __( 'Search Report', 'dango-system-utilities' ),
                __( 'Search Report', 'dango-system-utilities' ),
                $this->settings->get( 'search_analytics', 'view_capability', 'manage_options' ),
                'dango-utilities-search-report',
                array( $this, 'render_search_report_page' )
            );
        }

        if ( class_exists( 'WooCommerce' ) && $this->settings->is_module_enabled( 'order_analytics' ) ) {
            add_submenu_page(
                'dango-utilities',
                __( 'Order Analytics', 'dango-system-utilities' ),
                __( 'Order Analytics', 'dango-system-utilities' ),
                $this->settings->get( 'order_analytics', 'view_capability', 'manage_woocommerce' ),
                'dango-utilities-order-analytics',
                array( $this, 'render_order_analytics_page' )
            );
        }

        if ( $this->settings->is_module_enabled( 'diagnostics' ) ) {
            add_submenu_page(
                'dango-utilities',
                __( 'Diagnostics', 'dango-system-utilities' ),
                __( 'Diagnostics', 'dango-system-utilities' ),
                'manage_options',
                'dango-utilities-diagnostics',
                array( $this, 'render_diagnostics_page' )
            );
        }
    }

    public function render_search_report_page(): void {
        $this->render_module_report_page( 'search_analytics', __( 'Search Report', 'dango-system-utilities' ) );
    }

    public function render_order_analytics_page(): void {
        $this->render_module_report_page( 'order_analytics', __( 'Order Analytics & Intelligence', 'dango-system-utilities' ) );
    }

    public function render_diagnostics_page(): void {
        $this->render_module_report_page( 'diagnostics', __( 'Diagnostics', 'dango-system-utilities' ) );
    }

    /**
     * Render a standalone admin page that wraps a module's render_admin()
     * report in the standard plugin chrome. Falls back to loading the module
     * on demand if it was not registered into $this->modules.
     */
    private function render_module_report_page( string $key, string $heading ): void {
        // The same capability the menu entry was registered with: a role given
        // the Search Report in its settings must be able to open it, and
        // Diagnostics stays with administrators.
        $caps = array(
            'search_analytics' => (string) $this->settings->get( 'search_analytics', 'view_capability', 'manage_options' ),
            'order_analytics'  => (string) $this->settings->get( 'order_analytics', 'view_capability', 'manage_woocommerce' ),
        );
        if ( ! current_user_can( $caps[ $key ] ?? 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'dango-system-utilities' ) );
        }

        $module = $this->get_module_instance( $key );

        echo '<div class="wrap dango-utilities-wrap">';
        echo '<h1>' . esc_html( $heading ) . '</h1>';
        echo '<p class="dango-subtitle"><a href="' . esc_url( admin_url( 'admin.php?page=dango-utilities' ) ) . '">&larr; ' . esc_html__( 'Back to DANGO System Utilities settings', 'dango-system-utilities' ) . '</a></p>';
        echo '<div class="dango-panel">';
        if ( $module && method_exists( $module, 'render_admin' ) ) {
            $module->render_admin();
        } else {
            echo '<p>' . esc_html__( 'This report is unavailable because its module is not active.', 'dango-system-utilities' ) . '</p>';
        }
        echo '</div></div>';
    }

    /**
     * Return a registered module instance, loading and instantiating it on
     * demand if it was not already registered (e.g. widget-only scenarios).
     */
    private function get_module_instance( string $key ) {
        if ( isset( $this->modules[ $key ] ) ) {
            return $this->modules[ $key ];
        }

        $map = array(
            'search_analytics' => array( 'class-dango-utilities-search-analytics.php', 'Dango_Utilities_Search_Analytics' ),
            'order_analytics'  => array( 'class-dango-utilities-order-analytics.php', 'Dango_Utilities_Order_Analytics' ),
            'diagnostics'      => array( 'class-dango-utilities-diagnostics.php', 'Dango_Utilities_Diagnostics' ),
        );
        if ( ! isset( $map[ $key ] ) ) {
            return null;
        }

        list( $file, $class ) = $map[ $key ];
        $path = DANGO_UTILITIES_DIR . 'includes/modules/' . $file;
        if ( file_exists( $path ) ) {
            require_once $path;
        }
        if ( class_exists( $class ) ) {
            $instance = new $class( $this->settings );
            $this->modules[ $key ] = $instance;
            return $instance;
        }
        return null;
    }

    public function activation_redirect(): void {
        if ( ! current_user_can( 'manage_options' ) || ! get_option( 'dango_utilities_activation_redirect' ) ) {
            return;
        }

        if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }

        delete_option( 'dango_utilities_activation_redirect' );
        wp_safe_redirect( admin_url( 'admin.php?page=dango-utilities&first_setup=1&tab=overview' ) );
        exit;
    }

    public function plugin_action_links( array $links ): array {
        array_unshift(
            $links,
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=dango-utilities' ) ),
                esc_html__( 'Settings', 'dango-system-utilities' )
            )
        );

        return $links;
    }

    public function save_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to save these settings.', 'dango-system-utilities' ) );
        }

        check_admin_referer( 'dango_utilities_save_settings' );

        $was_active_before = Dango_Utilities_Plugin::is_pro();

        /**
         * Licence handling lives entirely in the Pro add-on. This plugin has no
         * licence client, so it hands the submitted form off and takes no view
         * on what a key is or whether it is valid.
         */
        do_action( 'dango_utilities_save_settings' );

        // The raw settings array is unslashed here and then fully sanitized field
        // by field inside Dango_Utilities_Settings::update()/sanitize(); sanitizing
        // the whole nested array at this point would flatten its structure.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $input = isset( $_POST['dango_utilities_settings'] ) && is_array( $_POST['dango_utilities_settings'] ) ? wp_unslash( $_POST['dango_utilities_settings'] ) : array();

        $rendered_checkboxes = isset( $_POST['_dango_rendered_checkboxes'] )
            ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_POST['_dango_rendered_checkboxes'] ) ) ) )
            : array();

        $this->settings->update( $input, $rendered_checkboxes );

        $is_active_after = Dango_Utilities_Plugin::is_pro();
        if ( ! $was_active_before && $is_active_after ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => 'overview', 'pro_just_activated' => 1 ), admin_url( 'admin.php' ) ) );
            exit;
        }

        $redirect_tab = isset( $_POST['_dango_current_tab'] ) ? sanitize_key( wp_unslash( $_POST['_dango_current_tab'] ) ) : 'overview';
        wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => $redirect_tab, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'dango-system-utilities' ) );
        }

        $tab  = $this->current_tab();
        $tabs = $this->tabs();
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'overview';
        }


        echo '<div class="wrap dango-utilities-wrap">';
        echo '<h1>' . esc_html__( 'DANGO System Utilities', 'dango-system-utilities' ) . '</h1>';
        echo '<p class="dango-subtitle">' . esc_html__( 'Centralized lightweight utilities by DANGO.', 'dango-system-utilities' ) . ' <a href="https://solutions.dango.pk" target="_blank" rel="noopener">solutions.dango.pk</a></p>';

        $this->render_notices();
        $this->render_tabs( $tabs, $tab );

        if ( 'overview' !== $tab && 'upgrade' !== $tab && 'license' !== $tab ) {
            echo '<div class="dango-search-bar-wrap" style="margin: 15px 0;">';
            echo '<input type="text" id="dango-settings-quick-search" placeholder="' . esc_attr__( '🔍 Quick search settings (e.g. heartbeat, emojis, phone, purge)...', 'dango-system-utilities' ) . '" style="width: 100%; max-width: 500px; padding: 7px 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: inset 0 1px 2px rgba(0,0,0,0.04);">';
            echo '<p id="dango-search-elsewhere" class="description" hidden></p>';
            echo '</div>';
        }

        echo '<div class="dango-panel">';
        $this->render_settings( $tab );
        echo '</div>';

        echo '</div>';
    }

    /**
     * AJAX: the setting names on every other tab, for the quick search's
     * "also on other tabs" line. Built in its own request — rendering a tab
     * collects its checkbox names, and doing that while drawing the page would
     * mix other tabs' fields into this tab's form. Cached for a day per
     * installed module set, version and language.
     */
    public function ajax_search_index(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        check_ajax_referer( 'dango_utilities_search_index', 'nonce' );

        $key   = 'dango_utilities_search_index_' . md5( DANGO_UTILITIES_VERSION . '|' . get_user_locale() . '|' . wp_json_encode( array_keys( $this->modules ) ) . '|' . wp_json_encode( $this->available_modules ) );
        $index = get_transient( $key );
        if ( ! is_array( $index ) ) {
            $index = array();
            $saved = $this->rendered_checkboxes;
            foreach ( $this->tabs() as $tab => $label ) {
                if ( in_array( $tab, array( 'overview', 'upgrade', 'license' ), true ) ) {
                    continue;
                }
                ob_start();
                try {
                    $this->render_settings( $tab );
                } catch ( Throwable $e ) {
                    unset( $e );
                }
                $html                      = (string) ob_get_clean();
                $this->rendered_checkboxes = $saved;
                $index[ $tab ]             = array(
                    'label' => $label,
                    'url'   => admin_url( 'admin.php?page=dango-utilities&tab=' . $tab ),
                    'items' => self::search_terms( $html ),
                );
            }
            set_transient( $key, $index, DAY_IN_SECONDS );
        }
        wp_send_json_success( $index );
    }

    /** Headings and field names a person sees on a rendered tab (not help text). */
    private static function search_terms( string $html ): array {
        $out = array();
        preg_match_all( '#<h[2-4][^>]*>(.*?)</h[2-4]>#s', $html, $h );
        preg_match_all( '#<th scope="row">(?:<label[^>]*>)?([^<]+)#', $html, $t );
        foreach ( array_merge( $h[1], $t[1] ) as $raw ) {
            $text = trim( html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' ) );
            if ( '' !== $text ) {
                $out[ $text ] = true;
            }
        }
        return array_keys( $out );
    }

    private function current_tab(): string {
        // Read-only navigation state (which admin tab to display). No action is
        // taken on it, so no nonce applies.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';

        // Frontend Posting had a tab of its own in 2.8.4; it now lives on
        // Content. Old bookmarks and links land there.
        return 'writing' === $tab ? 'content' : $tab;
    }

    protected function tabs(): array {
        $tabs = [
            'overview'    => __( 'Overview', 'dango-system-utilities' ),
            'performance' => __( 'Performance', 'dango-system-utilities' ),
            'security'    => __( 'Security', 'dango-system-utilities' ),
            'content'     => __( 'Content', 'dango-system-utilities' ),
        ];

        // Every media setting belongs to an add-on module, so the tab only
        // exists when one of them is installed.
        if ( $this->has_any_module( array( 'pro_media_cleanup', 'pro_webp', 'pro_media_analyzer' ) ) ) {
            $tabs['media'] = __( 'Media', 'dango-system-utilities' );
        }

        if ( class_exists( 'WooCommerce' ) ) {
            $tabs['woocommerce'] = __( 'WooCommerce', 'dango-system-utilities' );
        }

        if ( $this->has_any_module( array( 'pro_ga4', 'pro_stripe', 'pro_zapier', 'pro_discord', 'pro_telegram', 'pro_whatsapp', 'pro_cloudflare', 'pro_web_push', 'pro_email_log_pro', 'pro_report' ) ) ) {
            $tabs['integrations'] = __( 'Integrations', 'dango-system-utilities' );
        }

        // 2FA is not listed here: it is configured on the Security tab with the
        // other login protections, not in two places at once.
        if ( $this->has_any_module( array( 'pro_gdpr', 'pro_registration_approval' ) ) ) {
            $tabs['privacy'] = __( 'Privacy & Users', 'dango-system-utilities' );
        }

        $tabs['tools'] = __( 'Tools', 'dango-system-utilities' );

        // This plugin has no licence of its own and never checks one. The tab
        // only exists when an add-on has registered a screen for it.
        if ( has_action( 'dango_utilities_render_license_tab' ) ) {
            $tabs['license'] = __( 'License', 'dango-system-utilities' );
        } else {
            $tabs['upgrade'] = __( 'Add-ons', 'dango-system-utilities' );
        }

        return $tabs;
    }

    private function render_tabs( array $tabs, string $current ): void {
        echo '<nav class="nav-tab-wrapper dango-tabs">';
        foreach ( $tabs as $key => $label ) {
            $url = add_query_arg( array( 'page' => 'dango-utilities', 'tab' => $key ), admin_url( 'admin.php' ) );
            echo '<a class="nav-tab ' . esc_attr( $current === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
    }

    private function render_notices(): void {
        // These are read-only display flags set on our own post-save redirects; no
        // state changes here, so no nonce applies.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( ! empty( $_GET['first_setup'] ) ) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Welcome. All modules are off by default. Enable only what you need from Settings.', 'dango-system-utilities' ) . '</p></div>';
        }

        if ( ! empty( $_GET['updated'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'dango-system-utilities' ) . '</p></div>';
        }

        if ( isset( $_GET['recommended_applied'] ) ) {
            $applied = absint( $_GET['recommended_applied'] );
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
                sprintf(
                    /* translators: %s: number of settings changed */
                    _n( '%s recommended setting applied. Everything else was left as it was.', '%s recommended settings applied. Everything else was left as it was.', $applied, 'dango-system-utilities' ),
                    number_format_i18n( $applied )
                )
            ) . '</p></div>';
        }

        if ( isset( $_GET['preset_applied'] ) ) {
            $presets = $this->setup_presets();
            $which   = sanitize_key( wp_unslash( $_GET['preset_applied'] ) );
            if ( isset( $presets[ $which ] ) ) {
                /* translators: %s: preset name */
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '"%s" settings applied. Everything else was left as it was.', 'dango-system-utilities' ), $presets[ $which ]['title'] ) ) . '</p></div>';
            }
        }

        if ( ! empty( $_GET['settings_imported'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings successfully imported and restored from backup JSON!', 'dango-system-utilities' ) . '</p></div>';
        }

        // The purge and cache tools redirect back with their result counts.
        // Without these the buttons appeared to do nothing at all.
        if ( isset( $_GET['purged_summary'] ) || isset( $_GET['purged_recent'] ) ) {
            $purged_summary = isset( $_GET['purged_summary'] ) ? absint( $_GET['purged_summary'] ) : 0;
            $purged_recent  = isset( $_GET['purged_recent'] ) ? absint( $_GET['purged_recent'] ) : 0;
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
                sprintf(
                    /* translators: 1: summary rows removed, 2: recent rows removed */
                    __( 'Purge complete: %1$s summary row(s) and %2$s recent search row(s) removed.', 'dango-system-utilities' ),
                    number_format_i18n( $purged_summary ),
                    number_format_i18n( $purged_recent )
                )
            ) . '</p></div>';
        }

        if ( ! empty( $_GET['search_reset'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Search analytics tables emptied.', 'dango-system-utilities' ) . '</p></div>';
        }

        if ( ! empty( $_GET['cache_cleared'] ) ) {
            $cache_rows = isset( $_GET['cache_rows'] ) ? absint( $_GET['cache_rows'] ) : 0;
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
                sprintf(
                    /* translators: %s: number of cached rows removed */
                    __( 'Cached report data cleared (%s row(s)). Reports rebuild from live data when you next open them.', 'dango-system-utilities' ),
                    number_format_i18n( $cache_rows )
                )
            ) . '</p></div>';
        }

        if ( ! empty( $_GET['settings_import_error'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Failed to import settings: Invalid or corrupted JSON file format.', 'dango-system-utilities' ) . '</p></div>';
        }

        if ( ! empty( $_GET['pro_just_activated'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Add-on licence activated. Its modules are now available.', 'dango-system-utilities' ) . '</p></div>';
        }

        if ( ! empty( $_GET['pro_activated'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'DANGO System Utilities Pro has been installed and activated.', 'dango-system-utilities' ) . '</p></div>';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }


    private function render_settings( string $tab ): void {
        $s = $this->settings->all();

        // These tabs render operational UIs, not settings forms
        $operational_tabs = [ 'overview', 'upgrade', 'license' ];
        $is_settings_tab  = ! in_array( $tab, $operational_tabs, true );

        if ( $is_settings_tab ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="dango_utilities_save_settings">';
            echo '<input type="hidden" name="_dango_current_tab" value="' . esc_attr( $tab ) . '">';
            wp_nonce_field( 'dango_utilities_save_settings' );
        }

        switch ( $tab ) {
            case 'overview':
                $this->render_tab_overview();
                break;
            case 'performance':
                $this->render_tab_performance( $s );
                break;
            case 'security':
                $this->render_tab_security( $s );
                break;
            case 'content':
                $this->render_tab_content( $s );
                break;
            case 'media':
                $this->render_tab_media( $s );
                break;
            case 'woocommerce':
                $this->render_tab_woocommerce( $s );
                break;
            case 'integrations':
                $this->render_tab_integrations( $s );
                break;
            case 'privacy':
                $this->render_tab_privacy( $s );
                break;
            case 'tools':
                $this->render_tab_tools( $s );
                break;
            case 'license':
                $this->render_license( $s );
                break;
            case 'upgrade':
                $this->render_upgrade_tab();
                break;
        }

        if ( $is_settings_tab ) {
            /**
             * Field names of every editable checkbox rendered on this tab, so
             * an unchecked box is saved as off rather than left at its stored
             * value. An add-on that renders its own checkbox rows adds them here.
             *
             * @param string[] $rendered_checkboxes Checkbox field names.
             */
            $rendered = (array) apply_filters( 'dango_utilities_rendered_checkboxes', $this->rendered_checkboxes );
            echo '<input type="hidden" name="_dango_rendered_checkboxes" value="' . esc_attr( implode( ',', $rendered ) ) . '">';
            submit_button( __( 'Save Changes', 'dango-system-utilities' ) );
            echo '</form>';
            // Operational UIs rendered OUTSIDE the form
            $this->render_tab_operational( $tab );
        }
    }

    // -------------------------------------------------------------------------
    // Tab renderers
    // -------------------------------------------------------------------------

    private function render_tab_overview(): void {
        echo '<h2>' . esc_html__( 'Site Overview', 'dango-system-utilities' ) . '</h2>';

        // Stat cards
        $post_count   = wp_count_posts( 'post' );
        $page_count   = wp_count_posts( 'page' );
        $user_count   = count_users();
        $plugins      = get_plugins();
        $active_count = count( get_option( 'active_plugins', [] ) );

        echo '<div class="dango-stat-cards">';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $post_count->publish ) ) . '</strong><span>' . esc_html__( 'Posts', 'dango-system-utilities' ) . '</span></div>';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $page_count->publish ) ) . '</strong><span>' . esc_html__( 'Pages', 'dango-system-utilities' ) . '</span></div>';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $user_count['total_users'] ) ) . '</strong><span>' . esc_html__( 'Users', 'dango-system-utilities' ) . '</span></div>';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $active_count ) ) . '</strong><span>' . esc_html__( 'Active Plugins', 'dango-system-utilities' ) . '</span></div>';
        echo '</div>';

        // Environment info
        echo '<table class="dango-env-table">';
        echo '<tr><td>' . esc_html__( 'PHP Version', 'dango-system-utilities' ) . '</td><td><strong>' . esc_html( PHP_VERSION ) . '</strong></td></tr>';
        echo '<tr><td>' . esc_html__( 'WordPress Version', 'dango-system-utilities' ) . '</td><td><strong>' . esc_html( get_bloginfo( 'version' ) ) . '</strong></td></tr>';
        echo '<tr><td>' . esc_html__( 'Memory Limit', 'dango-system-utilities' ) . '</td><td><strong>' . esc_html( WP_MEMORY_LIMIT ) . '</strong></td></tr>';
        echo '</table>';

        $this->render_recommended_card();
        $this->render_presets_card();
        $this->render_site_checks();
        $this->render_jobs_overview();

        if ( isset( $this->modules['pro_health_dashboard'] ) && method_exists( $this->modules['pro_health_dashboard'], 'render_admin' ) ) {
            echo '<hr style="margin: 24px 0;">';
            echo '<h3>' . esc_html__( 'Site Health', 'dango-system-utilities' ) . '</h3>';
            $this->modules['pro_health_dashboard']->render_admin();
        }

        if ( isset( $this->modules['pro_uptime'] ) && method_exists( $this->modules['pro_uptime'], 'render_admin' ) ) {
            echo '<hr style="margin: 24px 0;">';
            echo '<h3>' . esc_html__( 'Uptime Status', 'dango-system-utilities' ) . '</h3>';
            $this->modules['pro_uptime']->render_admin();
        }
    }

    /**
     * Settings this plugin recommends for a typical site, and what each one is
     * for in one line.
     *
     * This is the same advice the per-field help bubbles already give, gathered
     * in one place so it can be acted on rather than discovered a tooltip at a
     * time. It is also the single source of truth for both: if a recommendation
     * changes, it changes here.
     *
     * Deliberately limited to settings this plugin owns, that are reversible
     * from the same screens, and whose downside is described in the field's own
     * help. Nothing here touches WordPress itself, an add-on, or any content.
     *
     * @return array<int, array{section:string,key:string,value:mixed,module:string,tab:string,label:string,why:string}>
     */
    private function recommended_settings(): array {
        return array(
            array(
                'section' => 'security', 'key' => 'disable_xmlrpc', 'value' => true,
                'module'  => 'security', 'tab' => 'security',
                'label'   => __( 'Disable XML-RPC', 'dango-system-utilities' ),
                'why'     => __( 'Closes the endpoint most automated password attacks go through. Only needed by the legacy mobile app and remote publishing tools.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'security', 'key' => 'disable_file_editor', 'value' => true,
                'module'  => 'security', 'tab' => 'security',
                'label'   => __( 'Disable the theme and plugin file editor', 'dango-system-utilities' ),
                'why'     => __( 'Stops anyone who gets into an admin account from rewriting your site\'s PHP through the dashboard.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'security', 'key' => 'hide_wp_version', 'value' => true,
                'module'  => 'security', 'tab' => 'security',
                'label'   => __( 'Hide the WordPress version number', 'dango-system-utilities' ),
                'why'     => __( 'Slows down scanners looking for sites on a version with a known unpatched flaw.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'security', 'key' => 'disable_pingbacks', 'value' => true,
                'module'  => 'security', 'tab' => 'security',
                'label'   => __( 'Disable pingbacks and trackbacks', 'dango-system-utilities' ),
                'why'     => __( 'Ends pingback spam and self-pings, and stops your site making an outbound request to every URL you link to.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'performance', 'key' => 'heartbeat_control', 'value' => '120s',
                'module'  => 'performance', 'tab' => 'performance',
                'label'   => __( 'Throttle the Heartbeat API to 120 seconds', 'dango-system-utilities' ),
                'why'     => __( 'Cuts the background admin-ajax.php polling that quietly dominates CPU on busy dashboards. Autosave slows to the same interval.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'performance', 'key' => 'limit_revisions', 'value' => 10,
                'module'  => 'performance', 'tab' => 'performance',
                'label'   => __( 'Keep at most 10 revisions per post', 'dango-system-utilities' ),
                'why'     => __( 'Unlimited revisions grow the database forever. Ten is more history than anyone reaches for.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'performance', 'key' => 'disable_emojis', 'value' => true,
                'module'  => 'performance', 'tab' => 'performance',
                'label'   => __( 'Disable the core emoji script', 'dango-system-utilities' ),
                'why'     => __( 'Removes a script and a stylesheet from every page. Modern browsers render emoji natively anyway.', 'dango-system-utilities' ),
            ),
            array(
                'section' => 'performance', 'key' => 'disable_embeds', 'value' => true,
                'module'  => 'performance', 'tab' => 'performance',
                'label'   => __( 'Disable the core oEmbed script', 'dango-system-utilities' ),
                'why'     => __( 'Removes another script from every page. Only matters if other WordPress sites embed your posts as rich cards.', 'dango-system-utilities' ),
            ),
        );
    }

    /**
     * Which recommendations are not currently in force.
     *
     * A recommendation whose owning module is switched off counts as not
     * applied, because a stored value in a disabled module does nothing.
     */
    private function pending_recommendations(): array {
        $pending = array();

        foreach ( $this->recommended_settings() as $rec ) {
            $current = $this->settings->get( $rec['section'], $rec['key'] );

            $matches = is_bool( $rec['value'] )
                ? ( (bool) $current === $rec['value'] )
                : ( (string) $current === (string) $rec['value'] );

            if ( ! $matches || ! $this->settings->is_module_enabled( $rec['module'] ) ) {
                $pending[] = $rec;
            }
        }

        return $pending;
    }

    /**
     * The recommendations card.
     *
     * Every one of these was already stated in the help bubble of its own
     * field, which meant finding them all took opening two tabs and hovering
     * fifteen question marks. Listing them where they can be read, and applied,
     * is the difference between advice and a working default.
     *
     * Nothing is applied without the button being pressed, and every change is
     * named before it happens.
     */
    private function render_recommended_card(): void {
        $pending = $this->pending_recommendations();

        echo '<div class="dango-setting-card">';
        echo '<div class="dango-card-header"><div class="dango-card-header-left">';
        echo '<h3 class="dango-card-title">' . esc_html__( 'Recommended Settings', 'dango-system-utilities' ) . '</h3>';
        echo '<span class="' . ( empty( $pending ) ? 'dango-on' : 'dango-off' ) . '">';
        echo empty( $pending )
            ? esc_html__( 'All applied', 'dango-system-utilities' )
            /* translators: %s: number of settings not yet applied */
            : esc_html( sprintf( _n( '%s not applied', '%s not applied', count( $pending ), 'dango-system-utilities' ), number_format_i18n( count( $pending ) ) ) );
        echo '</span>';
        echo '</div></div>';

        if ( empty( $pending ) ) {
            echo '<p class="dango-card-desc">' . esc_html__( 'Every setting this plugin recommends for a typical site is already in place. Nothing to do here.', 'dango-system-utilities' ) . '</p>';
            echo '</div>';
            return;
        }

        echo '<p class="dango-card-desc">' . esc_html__( 'These are safe for most sites and can be undone individually from the tab each one lives on. Each row says what it does and what you give up; apply them one at a time from those tabs if you would rather.', 'dango-system-utilities' ) . '</p>';

        echo '<ul class="dango-rec-list">';
        foreach ( $pending as $rec ) {
            echo '<li>';
            echo '<strong>' . esc_html( $rec['label'] ) . '</strong>';
            echo '<span>' . esc_html( $rec['why'] ) . '</span>';
            echo '<a href="' . esc_url( $this->tab_url( $rec['tab'] ) ) . '">' . esc_html__( 'Open the setting', 'dango-system-utilities' ) . '</a>';
            echo '</li>';
        }
        echo '</ul>';

        // The owning modules have to be on for any of it to take effect, so say
        // so rather than applying settings that silently do nothing.
        $modules = array();
        foreach ( $pending as $rec ) {
            if ( ! $this->settings->is_module_enabled( $rec['module'] ) ) {
                $modules[ $rec['module'] ] = true;
            }
        }

        if ( ! empty( $modules ) ) {
            $this->callout(
                sprintf(
                    /* translators: %s: comma-separated module names */
                    __( 'Applying these also switches on the modules that own them: %s. Nothing else is enabled.', 'dango-system-utilities' ),
                    implode( ', ', array_map( array( $this, 'module_display_name' ), array_keys( $modules ) ) )
                ),
                'info'
            );
        }

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="dango_utilities_apply_recommended">';
        wp_nonce_field( 'dango_utilities_apply_recommended' );
        // data-confirm is picked up by assets/admin.js; no inline handler.
        echo '<button type="submit" class="button button-primary" data-confirm="' . esc_attr__( 'Apply all recommended settings listed above?', 'dango-system-utilities' ) . '">';
        /* translators: %s: number of settings that will change */
        echo esc_html( sprintf( __( 'Apply all %s', 'dango-system-utilities' ), number_format_i18n( count( $pending ) ) ) );
        echo '</button>';
        echo '</form>';
        echo '</div>';
    }

    /**
     * Starting points by kind of site. Each is a short, named list of this
     * plugin's own settings (and the modules that own them); applying one
     * writes exactly those keys, like the recommendations above, and every
     * one of them can be changed back on its tab. Nothing here touches
     * WordPress itself, content, or an add-on.
     *
     * @return array<string, array{title:string,desc:string,modules:string[],values:array}>
     */
    private function setup_presets(): array {
        $base = array(
            'security'    => array( 'disable_xmlrpc' => true, 'disable_file_editor' => true, 'hide_wp_version' => true, 'disable_pingbacks' => true ),
            'performance' => array( 'heartbeat_control' => '120s', 'limit_revisions' => 10, 'disable_emojis' => true, 'disable_embeds' => true ),
        );
        $presets = array();
        if ( class_exists( 'WooCommerce' ) ) {
            $presets['store'] = array(
                'title'   => __( 'Online store', 'dango-system-utilities' ),
                'desc'    => __( 'The recommended security and speed settings, plus: cart updates as quantities change, checkout phone numbers tidied and checked, balanced customer password rules, an email when an order is moved to the bin, and search and order reports.', 'dango-system-utilities' ),
                'modules' => array( 'security', 'performance', 'woocommerce', 'order_analytics', 'search_analytics' ),
                'values'  => $base + array(
                    'woocommerce' => array(
                        'auto_update_cart'          => true,
                        'format_phone_checkout'     => true,
                        'phone_validation_strict'   => true,
                        'password_strength_enabled' => true,
                        'password_policy_preset'    => 'balanced',
                        'password_min_length'       => 8,
                        'password_require_number'   => true,
                        'trashed_order_alerts'      => true,
                        'order_customer_link'       => true,
                    ),
                ),
            );
        }
        $presets['blog'] = array(
            'title'   => __( 'Blog or content site', 'dango-system-utilities' ),
            'desc'    => __( 'The recommended security and speed settings, plus search analytics to see what readers look for, and the site diagnostics report.', 'dango-system-utilities' ),
            'modules' => array( 'security', 'performance', 'search_analytics', 'diagnostics' ),
            'values'  => $base,
        );
        $presets['hardened'] = array(
            'title'   => __( 'Security first', 'dango-system-utilities' ),
            'desc'    => __( 'The recommended security settings, application passwords switched off, and emails to the site admin address for repeated failed logins and for new administrators or administrator sign-ins from a new address.', 'dango-system-utilities' ),
            'modules' => array( 'security' ),
            'values'  => array(
                'security'    => $base['security'] + array( 'disable_app_passwords' => true ),
                'extra_tools' => array( 'login_security_enabled' => true, 'admin_alerts_enabled' => true ),
            ),
        );
        return $presets;
    }

    /** "Start from a preset" on the Overview tab. */
    private function render_presets_card(): void {
        echo '<div class="dango-setting-card">';
        echo '<div class="dango-card-header"><div class="dango-card-header-left"><h3 class="dango-card-title">' . esc_html__( 'Quick start by kind of site', 'dango-system-utilities' ) . '</h3></div></div>';
        echo '<p class="dango-card-desc">' . esc_html__( 'Switches on a sensible set of modules and settings for one kind of site. Only the settings named are changed; everything else stays as it is, and each one can be changed back on its own tab.', 'dango-system-utilities' ) . '</p>';
        echo '<div class="dango-site-presets">';
        foreach ( $this->setup_presets() as $key => $preset ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dango-site-preset">';
            echo '<input type="hidden" name="action" value="dango_utilities_apply_preset">';
            echo '<input type="hidden" name="preset" value="' . esc_attr( $key ) . '">';
            wp_nonce_field( 'dango_utilities_apply_preset' );
            echo '<strong>' . esc_html( $preset['title'] ) . '</strong>';
            echo '<span>' . esc_html( $preset['desc'] ) . '</span>';
            /* translators: %s: preset name */
            echo '<p><button type="submit" class="button" data-confirm="' . esc_attr( sprintf( __( 'Apply the "%s" settings?', 'dango-system-utilities' ), $preset['title'] ) ) . '">' . esc_html__( 'Apply', 'dango-system-utilities' ) . '</button></p>';
            echo '</form>';
        }
        echo '</div></div>';
    }

    public function apply_preset(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to change these settings.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_apply_preset' );

        $key     = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
        $presets = $this->setup_presets();
        if ( ! isset( $presets[ $key ] ) ) {
            wp_safe_redirect( $this->tab_url( 'overview' ) );
            exit;
        }

        $input = array();
        foreach ( $presets[ $key ]['values'] as $section => $values ) {
            foreach ( $values as $k => $v ) {
                $input[ $section ][ $k ] = is_bool( $v ) ? ( $v ? '1' : '0' ) : $v;
            }
        }
        foreach ( $presets[ $key ]['modules'] as $module ) {
            $input['modules'][ $module ] = '1';
        }
        // No rendered-checkbox list: only the named keys change.
        $this->settings->update( $input );

        wp_safe_redirect( add_query_arg( 'preset_applied', $key, $this->tab_url( 'overview' ) ) );
        exit;
    }

    /** Human name for one of this plugin's own module keys. */
    private function module_display_name( string $key ): string {
        $names = array(
            'security'    => __( 'Core Security & Hardening', 'dango-system-utilities' ),
            'performance' => __( 'Core Performance & Server Optimization', 'dango-system-utilities' ),
        );

        return $names[ $key ] ?? $key;
    }

    /**
     * Apply every pending recommendation in one go.
     *
     * Writes only the keys listed in recommended_settings(), layered over the
     * stored settings, so nothing else on any tab is touched.
     */
    public function apply_recommended_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to change these settings.', 'dango-system-utilities' ) );
        }

        check_admin_referer( 'dango_utilities_apply_recommended' );

        $pending = $this->pending_recommendations();
        $input   = array();

        foreach ( $pending as $rec ) {
            $input[ $rec['section'] ][ $rec['key'] ] = is_bool( $rec['value'] ) ? ( $rec['value'] ? '1' : '0' ) : $rec['value'];
            $input['modules'][ $rec['module'] ]      = '1';
        }

        if ( ! empty( $input ) ) {
            // No rendered-checkbox list: this writes the named keys only and
            // must not clear anything it did not mention.
            $this->settings->update( $input );
        }

        wp_safe_redirect(
            add_query_arg(
                array( 'page' => 'dango-utilities', 'tab' => 'overview', 'recommended_applied' => count( $pending ) ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Build the tab URL for a settings tab so a check can link straight to its fix.
     */
    private function tab_url( string $tab ): string {
        return add_query_arg(
            array( 'page' => 'dango-utilities', 'tab' => $tab ),
            admin_url( 'admin.php' )
        );
    }

    /**
     * The address this request came from, for the "add your own IP" hints on
     * the allow-list fields.
     *
     * Read straight off the current request and printed back to the person
     * making it — never stored, never logged, never sent anywhere. Behind a
     * proxy or CDN this is the proxy's address, which is exactly what an
     * allow-list would have to match anyway.
     */
    private function current_ip_display(): string {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $ip = filter_var( $ip, FILTER_VALIDATE_IP );

        return $ip ? $ip : __( 'not detected', 'dango-system-utilities' );
    }

    /**
     * Total size in bytes of autoloaded options — loaded on every single request,
     * so a bloated value is one of the most common silent performance problems.
     * WordPress 6.6 introduced 'on'/'auto'/'auto-on' alongside the legacy 'yes'.
     */
    private function autoloaded_options_size(): int {
        $cached = get_transient( 'dango_utilities_autoload_size' );
        if ( false !== $cached ) {
            return (int) $cached;
        }

        global $wpdb;
        // Aggregate over the core options table; there is no core API for the
        // total autoloaded byte size. The result is cached in a transient for an
        // hour (see the get_transient() guard above), so this runs at most once
        // per hour.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $size = (int) $wpdb->get_var(
            "SELECT SUM( LENGTH( option_value ) ) FROM {$wpdb->options} WHERE autoload IN ( 'yes', 'on', 'auto', 'auto-on' )"
        );

        set_transient( 'dango_utilities_autoload_size', $size, HOUR_IN_SECONDS );

        return $size;
    }

    /**
     * A one-line-per-job summary of the Background Jobs panel, so the Overview
     * says what is running on this site without a trip to the Tools tab.
     */
    private function render_jobs_overview(): void {
        $tasks = Dango_Utilities_Tasks::all();
        if ( empty( $tasks ) ) {
            return;
        }

        echo '<h3>' . esc_html__( 'Background jobs', 'dango-system-utilities' ) . '</h3>';
        echo '<div class="dango-checks">';
        foreach ( $tasks as $id => $task ) {
            $available = Dango_Utilities_Tasks::is_available( $task );
            $state     = $available ? 'good' : 'warn';

            echo '<div class="dango-check dango-check-' . esc_attr( $state ) . '">';
            echo '<span class="dango-check-icon" aria-hidden="true">' . ( $available ? '&#9679;' : '&#9675;' ) . '</span>';
            echo '<div class="dango-check-body"><strong>' . esc_html( $task['label'] ) . '</strong>';
            echo '<span>';
            if ( $available ) {
                echo esc_html(
                    sprintf(
                        /* translators: 1: last run description, 2: next run description */
                        __( 'Last: %1$s. Next: %2$s.', 'dango-system-utilities' ),
                        Dango_Utilities_Tasks::describe_last_run( $id ),
                        Dango_Utilities_Tasks::describe_next_run( $task )
                    )
                );
            } else {
                echo esc_html( $task['off_reason'] );
            }
            echo '</span></div>';
            if ( $available ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it builds.
                echo Dango_Utilities_Tasks::button( $id, 'button button-small' );
            }
            echo '</div>';
        }
        echo '</div>';
        echo '<p><a href="' . esc_url( $this->tab_url( 'tools' ) . '#dango-jobs' ) . '">' . esc_html__( 'All background jobs and their results &rarr;', 'dango-system-utilities' ) . '</a></p>';
    }

    /**
     * Actionable site checks. Each problem links straight to the setting that
     * fixes it.
     */
    private function render_site_checks(): void {
        $checks = array();

        // --- PHP version ---
        if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
            $checks[] = array( 'bad', __( 'PHP is out of date', 'dango-system-utilities' ), sprintf( /* translators: %s: PHP version */ __( 'You are on PHP %s, which no longer receives security fixes. Ask your host to upgrade to PHP 8.1 or newer.', 'dango-system-utilities' ), PHP_VERSION ), '', '' );
        } elseif ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
            $checks[] = array( 'warn', __( 'PHP could be newer', 'dango-system-utilities' ), sprintf( /* translators: %s: PHP version */ __( 'PHP %s still works, but 8.1+ is noticeably faster and supported for longer.', 'dango-system-utilities' ), PHP_VERSION ), '', '' );
        } else {
            $checks[] = array( 'good', __( 'PHP version is current', 'dango-system-utilities' ), sprintf( /* translators: %s: PHP version */ __( 'Running PHP %s.', 'dango-system-utilities' ), PHP_VERSION ), '', '' );
        }

        // --- Pending updates ---
        $plugin_updates = get_site_transient( 'update_plugins' );
        $pending        = ( $plugin_updates && ! empty( $plugin_updates->response ) ) ? count( $plugin_updates->response ) : 0;
        if ( $pending > 0 ) {
            $checks[] = array(
                'warn',
                /* translators: %d: number of plugins */
                sprintf( _n( '%d plugin needs updating', '%d plugins need updating', $pending, 'dango-system-utilities' ), $pending ),
                __( 'Outdated plugins are the most common way WordPress sites get compromised.', 'dango-system-utilities' ),
                admin_url( 'plugins.php' ),
                __( 'Review updates', 'dango-system-utilities' ),
            );
        } else {
            $checks[] = array( 'good', __( 'All plugins are up to date', 'dango-system-utilities' ), '', '', '' );
        }

        // --- Debug output visible to visitors ---
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
            $checks[] = array(
                'bad',
                __( 'Debug errors are shown to visitors', 'dango-system-utilities' ),
                __( 'WP_DEBUG is on with display enabled. PHP warnings leak file paths publicly — set WP_DEBUG_DISPLAY to false in wp-config.php.', 'dango-system-utilities' ),
                '',
                '',
            );
        }

        // --- Hardening toggles this plugin can flip ---
        if ( ! $this->settings->get( 'security', 'disable_file_editor', false ) && ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) ) {
            $checks[] = array(
                'warn',
                __( 'Theme and plugin file editor is enabled', 'dango-system-utilities' ),
                __( 'Anyone who gets into an admin account can rewrite your site\'s PHP from the dashboard.', 'dango-system-utilities' ),
                $this->tab_url( 'security' ),
                __( 'Disable it', 'dango-system-utilities' ),
            );
        }

        if ( ! $this->settings->get( 'security', 'disable_xmlrpc', false ) ) {
            $checks[] = array(
                'warn',
                __( 'XML-RPC is enabled', 'dango-system-utilities' ),
                __( 'Rarely needed on modern sites, and routinely used for brute-force login attempts.', 'dango-system-utilities' ),
                $this->tab_url( 'security' ),
                __( 'Disable it', 'dango-system-utilities' ),
            );
        }

        // --- Revisions ---
        if ( 0 === (int) $this->settings->get( 'performance', 'limit_revisions', 0 ) ) {
            $checks[] = array(
                'warn',
                __( 'Post revisions are unlimited', 'dango-system-utilities' ),
                __( 'Every save keeps a full copy of the post forever, which grows the database indefinitely.', 'dango-system-utilities' ),
                $this->tab_url( 'performance' ),
                __( 'Set a limit', 'dango-system-utilities' ),
            );
        }

        // --- Autoloaded options ---
        $autoload = $this->autoloaded_options_size();
        if ( $autoload > 800 * KB_IN_BYTES ) {
            $checks[] = array(
                'warn',
                __( 'Autoloaded options are large', 'dango-system-utilities' ),
                sprintf(
                    /* translators: %s: formatted size, e.g. 1.2 MB */
                    __( '%s of options load on every single request. Deactivated plugins often leave this behind.', 'dango-system-utilities' ),
                    size_format( $autoload, 1 )
                ),
                '',
                '',
            );
        } else {
            $checks[] = array( 'good', __( 'Autoloaded options are a healthy size', 'dango-system-utilities' ), size_format( $autoload, 1 ), '', '' );
        }

        // --- HTTPS ---
        if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
            $checks[] = array(
                'bad',
                __( 'Site is not served over HTTPS', 'dango-system-utilities' ),
                __( 'Logins and checkout data travel unencrypted, and browsers mark the site as not secure.', 'dango-system-utilities' ),
                '',
                '',
            );
        }

        $problems = count( array_filter( $checks, static function ( $c ) {
            return 'good' !== $c[0];
        } ) );

        echo '<h3>' . esc_html__( 'Site Checks', 'dango-system-utilities' ) . '</h3>';
        echo '<p class="description">';
        if ( $problems > 0 ) {
            /* translators: %d: number of issues found */
            echo esc_html( sprintf( _n( '%d thing worth looking at.', '%d things worth looking at.', $problems, 'dango-system-utilities' ), $problems ) );
        } else {
            echo esc_html__( 'Everything checks out.', 'dango-system-utilities' );
        }
        echo '</p>';

        $icons = array( 'good' => '&#10003;', 'warn' => '&#9888;', 'bad' => '&#10007;' );

        echo '<div class="dango-checks">';
        foreach ( $checks as $check ) {
            list( $level, $title, $detail, $link, $link_text ) = $check;
            echo '<div class="dango-check dango-check-' . esc_attr( $level ) . '">';
            echo '<span class="dango-check-icon">' . wp_kses_post( $icons[ $level ] ) . '</span>';
            echo '<span class="dango-check-body"><strong>' . esc_html( $title ) . '</strong>';
            if ( '' !== $detail ) {
                echo '<span>' . esc_html( $detail ) . '</span> ';
            }
            if ( '' !== $link ) {
                echo '<a href="' . esc_url( $link ) . '">' . esc_html( $link_text ) . '</a>';
            }
            echo '</span></div>';
        }
        echo '</div>';

        echo '<p class="description">' . esc_html__( 'These checks run when you open this page.', 'dango-system-utilities' ) . '</p>';
    }

    private function render_tab_performance( array $s ): void {
        $this->group_heading(
            __( 'Speed and server load', 'dango-system-utilities' ),
            __( 'Fewer background requests, fewer assets, and a database that does not grow forever.', 'dango-system-utilities' )
        );

        $this->settings_performance( $s );

        $p = $s['pro_settings'];

        if ( ! $this->has_any_module( array( 'pro_cache_warmup', 'pro_slow_query_log' ) ) ) {
            return;
        }

        $this->group_heading(
            __( 'Add-on performance tools', 'dango-system-utilities' ),
            __( 'Caching and query profiling contributed by the add-on plugin.', 'dango-system-utilities' )
        );

        if ( $this->addon_section( 'pro_cache_warmup', __( 'Cache Warmup', 'dango-system-utilities' ), __( 'Visits key pages on a schedule so the cache is already warm when a real visitor arrives.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][cache_warmup_urls]',
                __( 'Pages to warm (one URL per line)', 'dango-system-utilities' ),
                $p['cache_warmup_urls'] ?? '',
                false,
                __( 'Your home page, main category or shop page, and anything else that is slow to build.', 'dango-system-utilities' ),
                __( 'Requests each URL on the schedule below so its cached copy is regenerated before anyone asks for it.', 'dango-system-utilities' ),
                __( 'Removes the slow first hit that one unlucky visitor pays after every cache purge.', 'dango-system-utilities' ),
                __( 'Each URL is a real page render on your own server. A long list is a scheduled load spike; keep it to the pages that matter.', 'dango-system-utilities' ),
                '',
                __( 'Five to ten of your most-visited pages', 'dango-system-utilities' )
            );
            $this->select_row(
                'dango_utilities_settings[pro_settings][cache_warmup_schedule]',
                __( 'Warm the cache', 'dango-system-utilities' ),
                $p['cache_warmup_schedule'] ?? 'daily',
                array(
                    'daily'      => __( 'Daily (recommended)', 'dango-system-utilities' ),
                    'twicedaily' => __( 'Twice daily', 'dango-system-utilities' ),
                    'weekly'     => __( 'Weekly', 'dango-system-utilities' ),
                ),
                false,
                '',
                __( 'How often the warmup pass runs.', 'dango-system-utilities' ),
                __( 'Matching it to how long your cache actually lives is what makes it worth anything.', 'dango-system-utilities' ),
                __( 'Warming more often than the cache expires just burns server time re-rendering pages that were already cached.', 'dango-system-utilities' ),
                '',
                __( 'Daily', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_slow_query_log', __( 'Slow Query Log', 'dango-system-utilities' ), __( 'Records database queries that take longer than the threshold, so you can find what is actually slow.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'This is a diagnostic tool, not something to leave running. It times every query on every request and writes the slow ones to the database, which itself costs performance. Switch it on while investigating, then off again.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][slow_query_threshold_ms]',
                __( 'Log queries slower than (milliseconds)', 'dango-system-utilities' ),
                $p['slow_query_threshold_ms'] ?? 200,
                'number',
                false,
                __( 'Anything faster than this is timed and then ignored.', 'dango-system-utilities' ),
                __( 'The cut-off above which a query is written to the log.', 'dango-system-utilities' ),
                __( 'A high threshold surfaces only the queries genuinely worth your attention.', 'dango-system-utilities' ),
                __( 'Set very low it logs almost every query, which fills the table fast and slows the site further.', 'dango-system-utilities' ),
                '',
                __( '200ms while investigating', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][slow_query_retention_days]',
                __( 'Keep entries for (days)', 'dango-system-utilities' ),
                $p['slow_query_retention_days'] ?? 30,
                'number',
                false,
                __( 'Older entries are removed by the weekly maintenance task.', 'dango-system-utilities' ),
                __( 'How long logged queries are kept.', 'dango-system-utilities' ),
                __( 'Enough history to compare before and after a change.', 'dango-system-utilities' ),
                __( 'Logged SQL can contain values from real requests, so a long retention keeps that data around.', 'dango-system-utilities' ),
                '',
                __( '7 to 30 days', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    /**
     * CAPTCHA settings. Everything rendered here is free and fully functional.
     */
    private function settings_captcha( array $p ): void {
        $this->open_section();
        $this->module_section_header(
            'captcha',
            __( 'CAPTCHA / Turnstile', 'dango-system-utilities' ), true,
            __( 'Adds a spam-blocking CAPTCHA challenge to your login, registration, lost-password and comment forms. Cloudflare Turnstile is free and needs no account beyond a free Cloudflare login.', 'dango-system-utilities' ),
            true
        );

        $configured = '' !== trim( (string) ( $p['captcha_site_key'] ?? '' ) ) && '' !== trim( (string) ( $p['captcha_secret_key'] ?? '' ) );

        if ( ! $configured ) {
            $this->callout( __( 'Both keys below are required. Until both are saved the challenge stays completely inactive, so a half-finished setup can never lock you out of your own login form.', 'dango-system-utilities' ), 'info' );
        }

        echo '<table class="form-table"><tbody>';

        $this->input_row(
            'dango_utilities_settings[pro_settings][captcha_site_key]',
            __( 'Site key', 'dango-system-utilities' ),
            $p['captcha_site_key'] ?? '',
            'text',
            false,
            '',
            __( 'From the Cloudflare dashboard: Turnstile → Add site. The site key is public and appears in your page source.', 'dango-system-utilities' )
        );
        $this->input_row(
            'dango_utilities_settings[pro_settings][captcha_secret_key]',
            __( 'Secret key', 'dango-system-utilities' ),
            $p['captcha_secret_key'] ?? '',
            'password',
            false,
            __( 'Both keys are required. Until both are saved the captcha stays completely inactive, so a half-finished setup can never lock you out.', 'dango-system-utilities' ),
            __( 'Issued alongside the site key. Keep it private — it is only ever sent server-to-server.', 'dango-system-utilities' )
        );
        $this->select_row(
            'dango_utilities_settings[pro_settings][captcha_theme]',
            __( 'Widget theme', 'dango-system-utilities' ),
            $p['captcha_theme'] ?? 'auto',
            array(
                'auto'  => __( 'Match the visitor\'s system theme', 'dango-system-utilities' ),
                'light' => __( 'Light', 'dango-system-utilities' ),
                'dark'  => __( 'Dark', 'dango-system-utilities' ),
            )
        );

        $this->checkbox_row(
            'dango_utilities_settings[pro_settings][captcha_on_login]',
            __( 'Protect the login form', 'dango-system-utilities' ),
            (bool) ( $p['captcha_on_login'] ?? false ),
            false,
            __( 'Challenges anyone signing in at wp-login.php.', 'dango-system-utilities' ),
            __( 'Puts the challenge on the WordPress login form.', 'dango-system-utilities' ),
            __( 'Stops automated password guessing before it reaches WordPress at all.', 'dango-system-utilities' ),
            __( 'If the keys are ever wrong the challenge cannot be solved, so keep a way in over SFTP. The module deactivates itself while either key is blank.', 'dango-system-utilities' ),
            __( 'No challenge in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[pro_settings][captcha_on_register]',
            __( 'Protect the registration form', 'dango-system-utilities' ),
            (bool) ( $p['captcha_on_register'] ?? false ),
            false,
            __( 'Only relevant if anyone can register on this site.', 'dango-system-utilities' ),
            __( 'Puts the challenge on the account registration form.', 'dango-system-utilities' ),
            __( 'Registration forms are the single biggest source of spam accounts on open sites.', 'dango-system-utilities' ),
            __( 'No effect at all if registration is closed.', 'dango-system-utilities' ),
            __( 'No challenge in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled wherever registration is open', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[pro_settings][captcha_on_lost_password]',
            __( 'Protect the lost-password form', 'dango-system-utilities' ),
            (bool) ( $p['captcha_on_lost_password'] ?? false ),
            false,
            '',
            __( 'Puts the challenge on the password reset request form.', 'dango-system-utilities' ),
            __( 'Stops bots triggering reset emails to your users in bulk.', 'dango-system-utilities' ),
            __( 'Adds one extra step for someone already having trouble signing in.', 'dango-system-utilities' ),
            __( 'No challenge in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[pro_settings][captcha_on_comments]',
            __( 'Protect the comment form', 'dango-system-utilities' ),
            (bool) ( $p['captcha_on_comments'] ?? false ),
            false,
            __( 'Logged-in visitors are never challenged.', 'dango-system-utilities' ),
            __( 'Puts the challenge on the comment form for logged-out visitors.', 'dango-system-utilities' ),
            __( 'Cuts comment spam at the source rather than filtering it afterwards.', 'dango-system-utilities' ),
            __( 'Adds a small delay before a genuine comment can be posted. Pointless if comments are closed site-wide.', 'dango-system-utilities' ),
            __( 'No challenge in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled wherever comments are open', 'dango-system-utilities' )
        );

        /**
         * Lets an add-on append its own CAPTCHA rows to this section.
         *
         * Nothing in this plugin is gated on it: with no add-on installed the
         * section above is the complete, fully working CAPTCHA configuration.
         *
         * @param array $p Current pro_settings values.
         */
        do_action( 'dango_utilities_captcha_settings_rows', $p );

        echo '</tbody></table>';
        $this->end_section();
    }

    private function render_tab_security( array $s ): void {
        $this->group_heading(
            __( 'Core hardening', 'dango-system-utilities' ),
            __( 'Switches that close off the parts of WordPress most sites never use and attackers always try.', 'dango-system-utilities' )
        );

        $this->settings_security( $s );

        $p = $s['pro_settings'];

        $this->group_heading(
            __( 'Spam and bot protection', 'dango-system-utilities' ),
            __( 'Puts a challenge in front of the forms bots submit automatically.', 'dango-system-utilities' )
        );

        $this->settings_captcha( $p );

        $login_addons = array( 'pro_harden', 'pro_firewall', 'pro_two_factor' );
        $file_addons  = array( 'pro_svg_upload', 'pro_file_integrity' );

        if ( $this->has_any_module( $login_addons ) ) {
            $this->group_heading(
                __( 'Login and request protection', 'dango-system-utilities' ),
                __( 'Who gets to try logging in, how often, and what they need besides a password.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_harden', __( 'Login Hardening & Password Policy', 'dango-system-utilities' ), __( 'Blocks user-enumeration scans, locks out repeated failed logins, and enforces a stronger password policy for everyone who signs in.', 'dango-system-utilities' ), true ) ) {
            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128274; ' . esc_html__( 'Brute-force protection', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_block_user_enum]',
                __( 'Block user enumeration', 'dango-system-utilities' ),
                (bool) ( $p['harden_block_user_enum'] ?? true ),
                false,
                __( 'Stops /?author=1 and the REST users endpoint from handing your usernames to anyone who asks.', 'dango-system-utilities' ),
                __( 'Blocks the requests scanners use to collect valid usernames before trying passwords against them.', 'dango-system-utilities' ),
                __( 'An attacker has to guess the username as well as the password, which removes most automated attempts outright.', 'dango-system-utilities' ),
                __( 'A headless front end or an integration that reads the REST users endpoint will stop seeing author data.', 'dango-system-utilities' ),
                __( 'Usernames are publicly readable in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_limit_logins]',
                __( 'Limit login attempts', 'dango-system-utilities' ),
                (bool) ( $p['harden_limit_logins'] ?? true ),
                false,
                __( 'Temporarily blocks an IP address after too many failed logins in a row.', 'dango-system-utilities' ),
                __( 'Counts failed logins per IP address and refuses further attempts once the limit is reached.', 'dango-system-utilities' ),
                __( 'Password guessing at scale stops being possible. WordPress core allows unlimited attempts.', 'dango-system-utilities' ),
                __( 'Everyone behind a shared office IP shares one counter, so one colleague with a stale saved password can lock out the rest.', 'dango-system-utilities' ),
                __( 'Unlimited attempts in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][harden_login_max_attempts]',
                __( 'Failed attempts before lockout', 'dango-system-utilities' ),
                $p['harden_login_max_attempts'] ?? 5,
                'number',
                false,
                __( 'How many wrong passwords one IP address may try before it is blocked.', 'dango-system-utilities' ),
                __( 'The threshold for the lockout above.', 'dango-system-utilities' ),
                __( 'Lower is stricter and stops guessing sooner.', 'dango-system-utilities' ),
                __( 'Below about three, ordinary typos and stale saved passwords start locking out real staff.', 'dango-system-utilities' ),
                __( 'No limit in WordPress core', 'dango-system-utilities' ),
                __( '5 attempts', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][harden_login_lockout_mins]',
                __( 'Lockout duration (minutes)', 'dango-system-utilities' ),
                $p['harden_login_lockout_mins'] ?? 30,
                'number',
                false,
                __( 'How long a blocked IP address waits before it may try again.', 'dango-system-utilities' ),
                __( 'The length of the block applied once the attempt limit is hit.', 'dango-system-utilities' ),
                __( 'A long lockout makes large-scale guessing impractically slow.', 'dango-system-utilities' ),
                __( 'It applies to you too, if you mistype your own password too many times.', 'dango-system-utilities' ),
                __( 'Not applicable — core has no lockout', 'dango-system-utilities' ),
                __( '30 minutes', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][harden_login_allowlist_ips]',
                __( 'Never lock out these IPs or ranges (one per line)', 'dango-system-utilities' ),
                $p['harden_login_allowlist_ips'] ?? '',
                false,
                sprintf(
                    /* translators: %s: the current visitor IP address */
                    __( 'Your current IP address is %s. Listing it means a lockout can never shut you out of your own site.', 'dango-system-utilities' ),
                    $this->current_ip_display()
                ),
                __( 'Addresses listed here skip the failed-login lockout entirely. Ranges work too, for example 203.0.113.0/24 for an office network.', 'dango-system-utilities' ),
                __( 'An escape hatch for your own connection, so the lockout rule can be strict without being risky.', 'dango-system-utilities' ),
                __( 'Anyone on a listed address gets unlimited password attempts, so only list connections you control. Home connections usually change address periodically.', 'dango-system-utilities' ),
                __( 'Empty', 'dango-system-utilities' ),
                __( 'Your office or static IP, if you have one', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';

            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128273; ' . esc_html__( 'Password policy', 'dango-system-utilities' ) . '</h4>';
            $this->callout( __( 'This policy applies to every WordPress account on the site, including yours. Existing passwords keep working until they are next changed.', 'dango-system-utilities' ), 'info' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][harden_pw_min_length]',
                __( 'Minimum password length', 'dango-system-utilities' ),
                $p['harden_pw_min_length'] ?? 8,
                'number',
                false,
                __( 'Passwords shorter than this are rejected when set or changed.', 'dango-system-utilities' ),
                __( 'A floor on password length for all WordPress accounts.', 'dango-system-utilities' ),
                __( 'Length is the single biggest factor in how hard a password is to crack.', 'dango-system-utilities' ),
                __( 'Very high values push people towards writing passwords down.', 'dango-system-utilities' ),
                __( 'No minimum in WordPress core', 'dango-system-utilities' ),
                __( '12 characters', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_pw_require_upper]',
                __( 'Require an uppercase letter', 'dango-system-utilities' ),
                (bool) ( $p['harden_pw_require_upper'] ?? false ),
                false,
                '',
                __( 'Rejects passwords made entirely of lowercase characters.', 'dango-system-utilities' ),
                __( 'Widens the range of characters an attacker has to search.', 'dango-system-utilities' ),
                __( 'Character rules add far less strength than length does, and irritate people more.', 'dango-system-utilities' ),
                __( 'Not required', 'dango-system-utilities' ),
                __( 'Optional — prefer a longer minimum length', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_pw_require_number]',
                __( 'Require a number', 'dango-system-utilities' ),
                (bool) ( $p['harden_pw_require_number'] ?? true ),
                false,
                '',
                __( 'Rejects passwords with no digit in them.', 'dango-system-utilities' ),
                __( 'Rules out the most obvious dictionary words used on their own.', 'dango-system-utilities' ),
                __( 'Most people satisfy it by appending a 1, which adds very little.', 'dango-system-utilities' ),
                __( 'Not required', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_pw_require_symbol]',
                __( 'Require a symbol', 'dango-system-utilities' ),
                (bool) ( $p['harden_pw_require_symbol'] ?? false ),
                false,
                '',
                __( 'Rejects passwords made only of letters and numbers.', 'dango-system-utilities' ),
                __( 'The largest single increase in the character set an attacker must search.', 'dango-system-utilities' ),
                __( 'The most complained-about rule, and the one most likely to end with a password on a sticky note.', 'dango-system-utilities' ),
                __( 'Not required', 'dango-system-utilities' ),
                __( 'Optional', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][harden_pw_expire_days]',
                __( 'Force a password change every (days)', 'dango-system-utilities' ),
                $p['harden_pw_expire_days'] ?? 0,
                'number',
                false,
                __( 'Set 0 to never force a change.', 'dango-system-utilities' ),
                __( 'Requires each user to set a new password once their current one reaches this age.', 'dango-system-utilities' ),
                __( 'Limits how long a password that leaked without anyone noticing stays usable.', 'dango-system-utilities' ),
                __( 'Current guidance, including NIST, advises against routine expiry: it pushes people towards predictable variations, which is weaker overall. Prefer 2FA and the breach check below.', 'dango-system-utilities' ),
                __( 'Never expires in WordPress core', 'dango-system-utilities' ),
                __( '0 — leave off unless a policy requires it', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][harden_pw_breach_check]',
                __( 'Reject passwords found in known breaches', 'dango-system-utilities' ),
                (bool) ( $p['harden_pw_breach_check'] ?? false ),
                false,
                __( 'Checks new passwords against the Have I Been Pwned breach corpus.', 'dango-system-utilities' ),
                __( 'Sends the first five characters of the password hash to the Have I Been Pwned range API. The password itself never leaves your server.', 'dango-system-utilities' ),
                __( 'Blocks the passwords attackers actually try first, which is far more effective than any character rule.', 'dango-system-utilities' ),
                __( 'Adds a call to an external service (api.pwnedpasswords.com) whenever a password is set. If it cannot be reached the password is accepted rather than the change being blocked.', 'dango-system-utilities' ),
                __( 'No check in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';
            $this->end_section();
        }

        // 2FA is configured here and nowhere else. It used to appear on this
        // tab and again under Privacy & Users, the same field rendered twice,
        // which left no way to tell which of the two was the real one.
        if ( $this->addon_section( 'pro_two_factor', __( 'Two-Factor Authentication (2FA)', 'dango-system-utilities' ), __( 'Emails a one-time code at login, on top of the password, for the roles you tick below.', 'dango-system-utilities' ), true ) ) {
            $this->callout( __( 'Codes are delivered by email. If this site cannot send mail reliably, everyone in a ticked role is locked out. Send yourself a test email from the Tools tab first, and keep a second administrator account exempt.', 'dango-system-utilities' ), 'danger' );
            echo '<table class="form-table"><tbody>';
            $this->multicheck_row(
                'dango_utilities_settings[pro_settings][two_factor_roles]',
                __( 'Require 2FA for these roles', 'dango-system-utilities' ),
                (string) ( $p['two_factor_roles'] ?? 'administrator' ),
                $this->role_choices(),
                __( 'Users holding any ticked role must enter an emailed code after their password. Individual accounts can be exempted in the table below this form.', 'dango-system-utilities' ),
                __( 'Adds a second step to login, for the selected roles only.', 'dango-system-utilities' ),
                __( 'A stolen or guessed password stops being enough on its own — by far the highest-value login protection available.', 'dango-system-utilities' ),
                __( 'Every ticked role depends on this site being able to send email. Roles with no dashboard access gain little from it.', 'dango-system-utilities' ),
                __( 'No 2FA in WordPress core', 'dango-system-utilities' ),
                __( 'Administrator, plus Shop manager on a store', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_firewall', __( 'REST API Firewall', 'dango-system-utilities' ), __( 'Rate-limits and IP-filters requests to your REST API to blunt scraping and abuse.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'The REST API is what the block editor, many plugins, and every mobile or headless client use. Set the limit high enough that ordinary editing never reaches it.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][firewall_rest_rate_limit]',
                __( 'Rate-limit REST API requests', 'dango-system-utilities' ),
                (bool) ( $p['firewall_rest_rate_limit'] ?? false ),
                false,
                __( 'Caps how many REST requests a single IP address may make each minute.', 'dango-system-utilities' ),
                __( 'Counts REST API requests per IP and rejects anything beyond the allowance below.', 'dango-system-utilities' ),
                __( 'Makes bulk scraping of posts, products or users impractical.', 'dango-system-utilities' ),
                __( 'Set too low it breaks the block editor, WooCommerce admin screens, and any app that talks to your site.', 'dango-system-utilities' ),
                __( 'Unlimited in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled, with a generous limit', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][firewall_rest_rate_per_min]',
                __( 'Requests allowed per minute', 'dango-system-utilities' ),
                $p['firewall_rest_rate_per_min'] ?? 60,
                'number',
                false,
                __( 'Per IP address. Someone editing a post can easily use thirty or more in a busy minute.', 'dango-system-utilities' ),
                __( 'The allowance used by the rate limit above.', 'dango-system-utilities' ),
                __( 'Higher is safer for real users; lower is stricter on bots.', 'dango-system-utilities' ),
                __( 'Anything under about thirty risks interrupting normal editing.', 'dango-system-utilities' ),
                __( 'Unlimited', 'dango-system-utilities' ),
                __( '60 to 120 per minute', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][firewall_ip_whitelist]',
                __( 'Always allow these IPs (one per line)', 'dango-system-utilities' ),
                $p['firewall_ip_whitelist'] ?? '',
                false,
                sprintf(
                    /* translators: %s: the current visitor IP address */
                    __( 'These are never blocked or rate limited. Ranges work too (203.0.113.0/24). Your current IP address is %s.', 'dango-system-utilities' ),
                    $this->current_ip_display()
                ),
                __( 'Requests from these addresses bypass both the rate limit and the block list.', 'dango-system-utilities' ),
                __( 'Keeps your own connection, and any server that integrates with the site, working whatever the rules say.', 'dango-system-utilities' ),
                __( 'Only list addresses you control.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][firewall_ip_blacklist]',
                __( 'Block these IPs entirely (one per line)', 'dango-system-utilities' ),
                $p['firewall_ip_blacklist'] ?? '',
                false,
                __( 'Requests from these addresses are refused outright. Ranges work too (203.0.113.0/24).', 'dango-system-utilities' ),
                __( 'A hard block, applied before anything else.', 'dango-system-utilities' ),
                __( 'Useful for shutting off one persistent source of abuse immediately.', 'dango-system-utilities' ),
                __( 'Addresses are shared and reassigned constantly, so a block list ages badly and eventually blocks a real customer. Prefer the rate limit for anything ongoing.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->has_any_module( array( 'pro_login_log', 'pro_activity_log' ) ) ) {
            $this->group_heading(
                __( 'Audit trail', 'dango-system-utilities' ),
                __( 'A record of who signed in, and who changed what, for when something needs explaining.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_login_log', __( 'Login Activity Log', 'dango-system-utilities' ), __( 'Records every successful and failed sign-in with its time, account and IP address. The log itself is shown below this form.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][login_log_retention_days]',
                __( 'Keep login records for (days)', 'dango-system-utilities' ),
                $p['login_log_retention_days'] ?? 90,
                'number',
                false,
                __( 'Older entries are deleted once a day.', 'dango-system-utilities' ),
                __( 'How long a sign-in record is kept before it is pruned.', 'dango-system-utilities' ),
                __( 'Long enough to look back over an incident you only noticed weeks later.', 'dango-system-utilities' ),
                __( 'Each record holds an IP address, which is personal data in many jurisdictions. Keep it no longer than you have a reason to.', 'dango-system-utilities' ),
                __( 'Not logged in WordPress core', 'dango-system-utilities' ),
                __( '90 days', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_activity_log', __( 'Admin Activity Log', 'dango-system-utilities' ), __( 'Records changes made in the dashboard — plugins and themes switched, users and roles changed, content deleted, settings saved — with who did it and when. The log itself is shown below this form.', 'dango-system-utilities' ), true ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][activity_log_retention_days]',
                __( 'Keep activity records for (days)', 'dango-system-utilities' ),
                $p['activity_log_retention_days'] ?? 180,
                'number',
                false,
                __( 'Older entries are removed by the weekly maintenance job.', 'dango-system-utilities' ),
                __( 'How long a change record is kept before it is pruned.', 'dango-system-utilities' ),
                __( 'When a setting, a price or a user\'s role changed and nobody remembers doing it, this is the answer.', 'dango-system-utilities' ),
                __( 'Each record names the account and IP address that made the change. Very busy sites with many editors produce a lot of rows, which is why it is pruned.', 'dango-system-utilities' ),
                __( 'Not logged in WordPress core', 'dango-system-utilities' ),
                __( '180 days', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->has_any_module( $file_addons ) ) {
            $this->group_heading(
                __( 'Files and uploads', 'dango-system-utilities' ),
                __( 'What may be uploaded to the site, and whether anything on disk changes without you.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_svg_upload', __( 'SVG Upload', 'dango-system-utilities' ), __( 'Allows SVG image files in the Media Library, sanitized to strip embedded scripts.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'An SVG is a document that can carry JavaScript, not just a picture — which is why WordPress blocks them by default. Every uploaded SVG is rebuilt from a list of plain drawing elements, and anything else is removed. Still, only let people you would trust with an administrator account upload files.', 'dango-system-utilities' ), 'danger' );
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_file_integrity', __( 'File Integrity Monitor', 'dango-system-utilities' ), __( 'Checks every WordPress core file against the official checksums from WordPress.org once a day, and emails you when one is changed or missing.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][integrity_alert_email]',
                __( 'Send alerts to', 'dango-system-utilities' ),
                $p['integrity_alert_email'] ?? '',
                'email',
                false,
                sprintf(
                    /* translators: %s: site administration email address */
                    __( 'Leave blank to use the site administration address (%s).', 'dango-system-utilities' ),
                    get_option( 'admin_email' )
                ),
                __( 'Where the "a file changed" notice is sent.', 'dango-system-utilities' ),
                __( 'A mailbox someone actually reads turns a compromise noticed in months into one noticed in hours.', 'dango-system-utilities' ),
                __( 'Updates legitimately change files, so expect a message after every plugin or core update.', 'dango-system-utilities' ),
                __( 'No monitoring in WordPress core', 'dango-system-utilities' ),
                __( 'An address that is checked daily', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    /**
     * Frontend posting: chosen customers write blog articles from the site.
     * The first cards on the Content tab, grouped the way an owner thinks
     * about it: who, how articles are published, the form, where writers find
     * it, emails.
     */
    /**
     * A heading for one part of a module (inside a .dango-module-block), as
     * opposed to group_heading(), which separates different modules.
     */
    private function module_part( string $title, string $description = '' ): void {
        echo '<div class="dango-module-part">';
        echo '<h3>' . esc_html( $title ) . '</h3>';
        if ( '' !== $description ) {
            echo '<p>' . esc_html( $description ) . '</p>';
        }
        echo '</div>';
    }

    /** Says whether the chosen writers' page can show the form, with a one-click fix. */
    private function writer_page_status( int $page_id ): void {
        $create = '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dango_fp_create_page' ), 'dango_fp_create_page' ) ) . '">' . esc_html__( 'Create a "Write for us" page', 'dango-system-utilities' ) . '</a>';
        $level  = '';
        $text   = '';
        if ( ! $page_id ) {
            $level = 'info';
            $text  = __( 'No page chosen. Writers use the My Account tab, or create a page that holds the form:', 'dango-system-utilities' );
        } elseif ( class_exists( 'Dango_Utilities_Frontend_Posts' ) ) {
            $title = get_the_title( $page_id );
            switch ( Dango_Utilities_Frontend_Posts::page_problem( $page_id ) ) {
                case 'posts_page':
                    $level = 'danger';
                    /* translators: %s: page title */
                    $text = sprintf( __( '"%s" is your blog\'s posts page (Settings → Reading). WordPress lists your posts there and never shows the page\'s own content, so the writing form cannot appear on it. Pick a page of its own, or create one. Writers reading the blog still get a "Write an article" button if it is switched on below.', 'dango-system-utilities' ), $title );
                    break;
                case 'no_shortcode':
                    $level = 'warn';
                    /* translators: 1: page title, 2: shortcode */
                    $text = sprintf( __( '"%1$s" does not contain %2$s, so it shows no writing form. Add the shortcode to that page, or create a ready-made page:', 'dango-system-utilities' ), $title, '[dango_articles]' );
                    break;
            }
        }
        if ( '' === $level ) {
            echo '<p class="dango-callout dango-callout-info"><span class="dango-callout-icon" aria-hidden="true">&#10003;</span><span>';
            /* translators: %s: page title */
            $url   = (string) get_permalink( $page_id );
            $menus = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? admin_url( 'site-editor.php?path=%2Fnavigation' ) : admin_url( 'nav-menus.php' );
            /* translators: %s: page title */
            echo esc_html( sprintf( __( 'The writing form is on "%s". Point writers to this address, for example as a menu item:', 'dango-system-utilities' ), get_the_title( $page_id ) ) );
            echo ' <code>' . esc_html( $url ) . '</code> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open it', 'dango-system-utilities' ) . '</a> &middot; <a href="' . esc_url( $menus ) . '">' . esc_html__( 'Add it to a menu', 'dango-system-utilities' ) . '</a>';
            echo '</span></p>';
            return;
        }
        echo '<p class="dango-callout dango-callout-' . esc_attr( $level ) . '"><span class="dango-callout-icon" aria-hidden="true">' . ( 'info' === $level ? '&#8505;' : '&#9888;' ) . '</span><span>' . esc_html( $text ) . ' ' . $create . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $create is built from escaped parts above.
    }

    private function render_frontend_posting( array $s ): void {
        $f   = $s['frontend_posts'];
        $key = 'dango_utilities_settings[frontend_posts]';
        $on  = $this->settings->is_module_enabled( 'frontend_posts' );

        // All of this module's cards sit in one frame, so it is plain where
        // Frontend Posting's settings end and the next module's begin.
        echo '<div class="dango-module-block">';

        $this->open_section();
        $this->module_section_header(
            'frontend_posts',
            __( 'Frontend Posting', 'dango-system-utilities' ),
            true,
            __( 'Let chosen customers write blog articles from your website, in a clean form on a page or in their My Account area, without ever seeing wp-admin. They see and manage only their own articles, and you approve each one in Posts before it goes live.', 'dango-system-utilities' )
        );
        $this->callout( __( 'Switching this on gives nobody access by itself. A customer can write only after you tick "Can write articles from the website" on their profile (or use Users → Bulk actions), or pick their role below. Editors and administrators can always use it.', 'dango-system-utilities' ), 'info' );
        $this->end_section();

        $this->module_part( __( 'Who can write', 'dango-system-utilities' ), __( 'Two ways to give access. Use either or both; nobody can write until you do.', 'dango-system-utilities' ) );
        $this->open_section();
        $has_class = class_exists( 'Dango_Utilities_Frontend_Posts' );
        $count     = $has_class ? Dango_Utilities_Frontend_Posts::writer_count() : 0;
        $shown     = $has_class && $count ? Dango_Utilities_Frontend_Posts::writers( 8 ) : array();

        echo '<div class="dango-access-ways">';

        // Way 1: chosen people, no role change.
        echo '<div class="dango-access-way dango-access-way-rec">';
        echo '<h3><span class="dango-access-num">1</span>' . esc_html__( 'Chosen people', 'dango-system-utilities' ) . ' <span class="dango-badge-rec">' . esc_html__( 'Recommended', 'dango-system-utilities' ) . '</span></h3>';
        echo '<p>' . esc_html__( 'Pick exactly who may write. Their role does not change: a customer stays a customer, so their orders, coupons and account work as before.', 'dango-system-utilities' ) . '</p>';
        echo '<ol class="dango-access-steps">';
        echo '<li>' . esc_html__( 'One person: open their profile under Users, tick "Can write articles from the website" and click Update User.', 'dango-system-utilities' ) . '</li>';
        echo '<li>' . esc_html__( 'Several at once: tick them on the Users list, choose "Allow writing articles" under Bulk actions and click Apply.', 'dango-system-utilities' ) . '</li>';
        echo '<li>' . esc_html__( 'To take access away, untick the box or use "Remove writing access".', 'dango-system-utilities' ) . '</li>';
        echo '</ol>';

        echo '<div class="dango-access-who">';
        if ( $count ) {
            /* translators: %s: number of users */
            echo '<strong>' . esc_html( sprintf( _n( '%s person can write:', '%s people can write:', $count, 'dango-system-utilities' ), number_format_i18n( $count ) ) ) . '</strong> ';
            $links = array();
            foreach ( $shown as $writer ) {
                $links[] = '<a href="' . esc_url( get_edit_user_link( $writer->ID ) ) . '">' . esc_html( $writer->display_name ) . '</a>';
            }
            echo wp_kses_post( implode( ', ', $links ) );
            if ( $count > count( $shown ) ) {
                /* translators: %s: number of further users */
                echo ' ' . esc_html( sprintf( __( 'and %s more', 'dango-system-utilities' ), number_format_i18n( $count - count( $shown ) ) ) );
            }
        } else {
            echo esc_html__( 'Nobody has been ticked yet.', 'dango-system-utilities' );
        }
        echo '</div>';

        echo '<p class="dango-access-actions">';
        echo '<a class="button button-primary" href="' . esc_url( admin_url( 'users.php' ) ) . '">' . esc_html__( 'Choose writers on the Users screen', 'dango-system-utilities' ) . '</a> ';
        if ( $count ) {
            echo '<a class="button" href="' . esc_url( admin_url( 'users.php?dango_writers=1' ) ) . '">' . esc_html__( 'See all writers', 'dango-system-utilities' ) . '</a>';
        }
        echo '</p>';
        if ( ! $on ) {
            echo '<p class="description">' . esc_html__( 'Switch the module on and save first: the profile tick and the bulk actions appear on the Users screen only while it is on.', 'dango-system-utilities' ) . '</p>';
        }
        echo '</div>';

        // Way 2: whole roles.
        echo '<div class="dango-access-way">';
        echo '<h3><span class="dango-access-num">2</span>' . esc_html__( 'Whole roles', 'dango-system-utilities' ) . '</h3>';
        echo '<p>' . esc_html__( 'Optional. Everyone with a ticked role can write, on top of the people chosen above. The list shows every role on this site, including ones added by other plugins, so a role you create for writers appears here too.', 'dango-system-utilities' ) . '</p>';
        echo '<table class="form-table"><tbody>';
        $roles = $this->role_choices();
        unset( $roles['administrator'], $roles['editor'], $roles['shop_manager'] );
        $this->multicheck_row(
            $key . '[writer_roles]',
            __( 'Everyone with these roles can write', 'dango-system-utilities' ),
            (string) $f['writer_roles'],
            $roles,
            __( 'Leave all unticked to give access only to the people you tick on their profile. Ticking Customer lets every customer write.', 'dango-system-utilities' ),
            __( 'Gives a whole role the writing form at once, on top of the people ticked one by one.', 'dango-system-utilities' ),
            __( 'Quick when a role already means "writer", such as Author or Contributor.', 'dango-system-utilities' ),
            __( 'Ticking a broad role such as Customer or Subscriber opens the form to everyone who signs up.', 'dango-system-utilities' ),
            __( 'None', 'dango-system-utilities' ),
            __( 'None: tick people on their profile', 'dango-system-utilities' )
        );
        echo '</tbody></table>';
        echo '</div>';
        echo '</div>';
        echo '<p class="description dango-access-note">' . esc_html__( 'Editors and administrators can always write, and their articles are published without review.', 'dango-system-utilities' ) . '</p>';
        $this->end_section();

        $this->module_part( __( 'Review and publishing', 'dango-system-utilities' ), __( 'Approval is WordPress\'s own: articles wait in Posts as Pending Review until someone who can publish posts publishes them.', 'dango-system-utilities' ) );
        $this->open_section();
        echo '<table class="form-table"><tbody>';
        $this->select_row(
            $key . '[new_status]',
            __( 'A new article', 'dango-system-utilities' ),
            (string) $f['new_status'],
            array(
                'pending' => __( 'Waits for approval (Pending Review)', 'dango-system-utilities' ),
                'publish' => __( 'Is published straight away', 'dango-system-utilities' ),
            ),
            false,
            '',
            __( 'What happens when a writer presses Submit.', 'dango-system-utilities' ),
            __( 'Approval keeps spam and mistakes off your site.', 'dango-system-utilities' ),
            __( 'Publishing straight away puts whatever a writer types on your site with nobody checking it.', 'dango-system-utilities' ),
            __( 'Waits for approval', 'dango-system-utilities' ),
            __( 'Waits for approval', 'dango-system-utilities' )
        );
        $this->select_row(
            $key . '[edit_published]',
            __( 'When a writer changes a published article', 'dango-system-utilities' ),
            (string) $f['edit_published'],
            array(
                'review' => __( 'It goes back for approval', 'dango-system-utilities' ),
                'locked' => __( 'Published articles cannot be changed', 'dango-system-utilities' ),
                'live'   => __( 'The change goes live straight away', 'dango-system-utilities' ),
            ),
            false,
            __( 'Going back for approval hides the article from the site until you publish it again.', 'dango-system-utilities' ),
            __( 'Stops an approved article from being edited into something you would not have approved.', 'dango-system-utilities' ),
            __( 'Every change is checked before readers see it.', 'dango-system-utilities' ),
            __( '"Straight away" means an approved writer can change a live article to anything, including spam links.', 'dango-system-utilities' ),
            __( 'It goes back for approval', 'dango-system-utilities' ),
            __( 'It goes back for approval', 'dango-system-utilities' )
        );
        $this->select_row(
            $key . '[delete]',
            __( 'Writers can delete', 'dango-system-utilities' ),
            (string) $f['delete'],
            array(
                'unpublished' => __( 'Their drafts and articles still waiting for approval', 'dango-system-utilities' ),
                'any'         => __( 'Any of their own articles, published ones too', 'dango-system-utilities' ),
                'none'        => __( 'Nothing: only you can delete articles', 'dango-system-utilities' ),
            ),
            false,
            __( 'Deleted articles go to the bin in Posts, where you can restore them for 30 days.', 'dango-system-utilities' ),
            __( 'Whether writers can remove their own articles. They can never touch anyone else\'s.', 'dango-system-utilities' ),
            __( 'Writers tidy up their own drafts without asking you.', 'dango-system-utilities' ),
            __( 'Letting writers delete published articles can break links other pages point to.', 'dango-system-utilities' ),
            __( 'Drafts and waiting articles', 'dango-system-utilities' ),
            __( 'Drafts and waiting articles', 'dango-system-utilities' )
        );
        $this->input_row(
            $key . '[daily_limit]',
            __( 'New articles per writer per day', 'dango-system-utilities' ),
            (int) $f['daily_limit'],
            'number',
            false,
            __( '0 = no limit. Editors and administrators are never limited.', 'dango-system-utilities' ),
            __( 'Caps how many articles one writer can start in 24 hours, deleted ones included.', 'dango-system-utilities' ),
            __( 'A hijacked or careless account cannot flood your review queue.', 'dango-system-utilities' ),
            __( 'Set it too low and a keen writer is turned away.', 'dango-system-utilities' ),
            '5',
            '5'
        );
        $this->checkbox_row(
            $key . '[nofollow_links]',
            __( 'Mark writers\' links as user content', 'dango-system-utilities' ),
            (bool) $f['nofollow_links'],
            false,
            '',
            __( 'Adds rel="nofollow ugc" to links in articles written by customers, the way WordPress marks links in comments.', 'dango-system-utilities' ),
            __( 'A link placed to win search ranking earns nothing, so there is no reason to spam one in.', 'dango-system-utilities' ),
            __( 'Genuine links in customer articles pass no search ranking either.', 'dango-system-utilities' ),
            '',
            __( 'Enabled', 'dango-system-utilities' )
        );
        echo '</tbody></table>';
        $this->end_section();

        $this->module_part( __( 'The writing form', 'dango-system-utilities' ) );
        $this->open_section();
        echo '<table class="form-table"><tbody>';
        $this->select_row(
            $key . '[featured_image]',
            __( 'Cover image', 'dango-system-utilities' ),
            (string) $f['featured_image'],
            array(
                'optional' => __( 'Optional', 'dango-system-utilities' ),
                'required' => __( 'Required', 'dango-system-utilities' ),
                'off'      => __( 'Not asked for', 'dango-system-utilities' ),
            ),
            false,
            __( 'JPG, PNG, WEBP or GIF, checked on the server. A writer can upload 20 images a day.', 'dango-system-utilities' ),
            __( 'The article\'s featured image, uploaded by drag and drop.', 'dango-system-utilities' ),
            __( 'Articles look finished on your blog page.', 'dango-system-utilities' ),
            __( 'Required can put off writers who have no picture to hand.', 'dango-system-utilities' ),
            __( 'Optional', 'dango-system-utilities' ),
            __( 'Optional', 'dango-system-utilities' )
        );
        $this->input_row(
            $key . '[max_upload_mb]',
            __( 'Largest image (MB)', 'dango-system-utilities' ),
            (float) $f['max_upload_mb'],
            'number',
            false,
            /* translators: %s: size in MB */
            sprintf( __( 'Your server accepts up to %s MB; a larger value here is capped to that.', 'dango-system-utilities' ), number_format_i18n( wp_max_upload_size() / MB_IN_BYTES, 1 ) ),
            __( 'Images larger than this are refused before they upload.', 'dango-system-utilities' ),
            __( 'Keeps phone photos of 15 MB out of your media library.', 'dango-system-utilities' ),
            __( 'Too small and ordinary photos are refused.', 'dango-system-utilities' ),
            '5',
            '5'
        );
        $this->select_row(
            $key . '[categories]',
            __( 'Category', 'dango-system-utilities' ),
            (string) $f['categories'],
            array(
                'single'   => __( 'Writer picks one', 'dango-system-utilities' ),
                'multiple' => __( 'Writer picks one or more', 'dango-system-utilities' ),
                'off'      => __( 'Not asked: you file the article', 'dango-system-utilities' ),
            ),
            false,
            '',
            __( 'Whether the form asks which category the article belongs in.', 'dango-system-utilities' ),
            __( 'Articles arrive already filed.', 'dango-system-utilities' ),
            __( 'Writers sometimes pick the wrong one; you can change it when you approve.', 'dango-system-utilities' ),
            __( 'Writer picks one', 'dango-system-utilities' ),
            __( 'Writer picks one', 'dango-system-utilities' )
        );
        $cats = array();
        foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
            $cats[ (string) $cat->term_id ] = $cat->name;
        }
        $this->multicheck_row(
            $key . '[allowed_cats]',
            __( 'Categories writers can choose', 'dango-system-utilities' ),
            (string) $f['allowed_cats'],
            $cats,
            __( 'None ticked = every category.', 'dango-system-utilities' ),
            __( 'Narrows the category list writers see.', 'dango-system-utilities' ),
            __( 'Keeps customer articles out of categories meant for your own news.', 'dango-system-utilities' ),
            __( 'A new category you add later is not offered until you tick it here.', 'dango-system-utilities' ),
            __( 'Every category', 'dango-system-utilities' ),
            __( 'Only the categories meant for customer articles', 'dango-system-utilities' )
        );
        $this->select_row(
            $key . '[tags]',
            __( 'Tags', 'dango-system-utilities' ),
            (string) $f['tags'],
            array(
                'new'      => __( 'Writers add tags, new ones too', 'dango-system-utilities' ),
                'existing' => __( 'Writers use tags that already exist', 'dango-system-utilities' ),
                'off'      => __( 'Not asked', 'dango-system-utilities' ),
            ),
            false,
            __( 'At most five tags per article, 30 characters each.', 'dango-system-utilities' ),
            __( 'Whether writers can tag their articles.', 'dango-system-utilities' ),
            __( 'Readers find related articles through tags.', 'dango-system-utilities' ),
            __( 'Letting writers create tags can fill your tag list with near-duplicates.', 'dango-system-utilities' ),
            __( 'New ones too', 'dango-system-utilities' ),
            __( 'New ones too, or existing only on a busy site', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            $key . '[excerpt]',
            __( 'Ask for a short summary', 'dango-system-utilities' ),
            (bool) $f['excerpt'],
            false,
            '',
            __( 'An optional excerpt field, shown by most themes on the blog page.', 'dango-system-utilities' ),
            __( 'Writers describe their article in their own words.', 'dango-system-utilities' ),
            __( 'One more field on the form.', 'dango-system-utilities' ),
            '',
            __( 'Enabled', 'dango-system-utilities' )
        );
        echo '</tbody></table>';
        $this->end_section();

        $this->module_part( __( 'Where writers find it', 'dango-system-utilities' ) );
        $this->open_section();
        echo '<table class="form-table"><tbody>';
        $pages = array( '0' => __( '— None —', 'dango-system-utilities' ) );
        foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $page ) {
            $pages[ (string) $page->ID ] = $page->post_title;
        }
        $this->select_row(
            $key . '[page_id]',
            __( 'Writers\' page', 'dango-system-utilities' ),
            (string) (int) $f['page_id'],
            $pages,
            false,
            /* translators: %s: shortcode */
            sprintf( __( 'The page that shows the writing form: any page containing %s, but not the page that lists your blog posts. Links in emails and the "Write an article" button lead here.', 'dango-system-utilities' ), '[dango_articles]' ),
            __( 'The page where writers see their articles and write new ones.', 'dango-system-utilities' ),
            __( 'A page of its own can be linked from your menu, footer or emails.', 'dango-system-utilities' ),
            __( 'Without a page and without the My Account tab, writers have nowhere to go.', 'dango-system-utilities' ),
            '',
            __( 'A page, or the My Account tab on a store', 'dango-system-utilities' )
        );
        echo '</tbody></table>';
        $this->writer_page_status( (int) $f['page_id'] );
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            $key . '[write_button]',
            __( 'Show writers a "Write an article" button', 'dango-system-utilities' ),
            (bool) $f['write_button'],
            false,
            __( 'A floating button on your blog: the posts page, categories, tags and each article. Only signed-in writers see it.', 'dango-system-utilities' ),
            __( 'Writers who are reading your blog get one click to the writing form.', 'dango-system-utilities' ),
            __( 'Writers find the form without knowing where it lives.', 'dango-system-utilities' ),
            __( 'It sits over the corner of the page; a theme with its own floating buttons there may overlap it.', 'dango-system-utilities' ),
            __( 'Enabled', 'dango-system-utilities' ),
            __( 'Enabled', 'dango-system-utilities' )
        );
        if ( class_exists( 'WooCommerce' ) ) {
            $this->checkbox_row(
                $key . '[account_tab]',
                __( 'Add a tab to My Account', 'dango-system-utilities' ),
                (bool) $f['account_tab'],
                false,
                __( 'Only writers see it.', 'dango-system-utilities' ),
                __( 'Puts the same writing studio in the customer\'s My Account area, styled by your theme.', 'dango-system-utilities' ),
                __( 'Customers find it where they already manage their orders.', 'dango-system-utilities' ),
                __( 'One more tab in My Account for the people you made writers.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->input_row( $key . '[account_title]', __( 'Tab name', 'dango-system-utilities' ), (string) $f['account_title'], 'text', false, '', __( 'The label in the My Account menu.', 'dango-system-utilities' ), '', '', 'My Articles', '' );
            $this->input_row( $key . '[account_slug]', __( 'Tab address', 'dango-system-utilities' ), (string) $f['account_slug'], 'text', false, __( 'Lowercase letters, numbers and dashes. Must not match another My Account tab.', 'dango-system-utilities' ), __( 'The last part of the tab\'s web address, as in /my-account/my-articles/.', 'dango-system-utilities' ), '', __( 'Changing it breaks old links to the tab.', 'dango-system-utilities' ), 'my-articles', '' );
        }
        echo '</tbody></table>';
        $this->end_section();

        $this->module_part( __( 'Emails', 'dango-system-utilities' ) );
        $this->open_section();
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            $key . '[notify_admin]',
            __( 'Email me when an article needs review', 'dango-system-utilities' ),
            (bool) $f['notify_admin'],
            false,
            __( 'Once per article sent for review, and when a published one is changed. Never for drafts.', 'dango-system-utilities' ),
            __( 'A short email with a link straight to the article in Posts.', 'dango-system-utilities' ),
            __( 'Nothing waits in the queue unnoticed.', 'dango-system-utilities' ),
            __( 'A busy site sends one email per article.', 'dango-system-utilities' ),
            '',
            __( 'Enabled', 'dango-system-utilities' )
        );
        $this->input_row( $key . '[notify_to]', __( 'Send review emails to', 'dango-system-utilities' ), (string) $f['notify_to'], 'text', false, __( 'One or more addresses, separated by commas. Empty = the site\'s admin email.', 'dango-system-utilities' ), __( 'Who reviews customer articles.', 'dango-system-utilities' ), '', '', (string) get_option( 'admin_email' ), '' );
        $this->checkbox_row(
            $key . '[notify_writer]',
            __( 'Email the writer when their article is published', 'dango-system-utilities' ),
            (bool) $f['notify_writer'],
            false,
            __( 'Only for articles written from the website, and not when they published it themselves.', 'dango-system-utilities' ),
            __( 'Tells the writer their article was approved, with a link to it.', 'dango-system-utilities' ),
            __( 'Writers come back to see and share their article.', 'dango-system-utilities' ),
            __( 'None.', 'dango-system-utilities' ),
            '',
            __( 'Enabled', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            $key . '[notify_sent_back]',
            __( 'Email the writer when you send an article back for changes', 'dango-system-utilities' ),
            (bool) $f['notify_sent_back'],
            false,
            __( 'Sent when you switch a website article from Pending or Published to Draft. Moving it to the bin still sends nothing. Their articles list marks it "Needs a few changes" either way.', 'dango-system-utilities' ),
            __( 'A friendly email asking the writer to edit the article and send it again, with a link to it.', 'dango-system-utilities' ),
            __( 'Writers know what happened instead of finding a draft they did not expect.', 'dango-system-utilities' ),
            __( 'The email cannot say what to change: tell them separately if it is not obvious.', 'dango-system-utilities' ),
            '',
            __( 'Enabled', 'dango-system-utilities' )
        );
        echo '</tbody></table>';
        $this->end_section();
        echo '</div>';
    }

    private function render_tab_content( array $s ): void {
        $this->settings_search( $s );

        $this->render_frontend_posting( $s );

        $p = $s['pro_settings'];

        if ( ! $this->has_any_module( array( 'pro_post_cloner', 'pro_redirect_manager', 'pro_link_scanner', 'pro_maintenance_pro' ) ) ) {
            return;
        }

        $this->group_heading(
            __( 'Editing and publishing', 'dango-system-utilities' ),
            __( 'Tools that sit alongside the post and page editor.', 'dango-system-utilities' )
        );

        if ( $this->addon_section( 'pro_post_cloner', __( 'Post & Page Duplicator', 'dango-system-utilities' ), __( 'Adds a one-click Duplicate action to the post list, copying content, meta and terms.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->multicheck_row(
                'dango_utilities_settings[pro_settings][post_cloner_post_types]',
                __( 'Add the Duplicate action to', 'dango-system-utilities' ),
                (string) ( $p['post_cloner_post_types'] ?? 'post,page' ),
                $this->post_type_choices(),
                __( 'Every public post type registered on this site is listed. Products appear once WooCommerce is active.', 'dango-system-utilities' ),
                __( 'Controls which list screens get a Duplicate link.', 'dango-system-utilities' ),
                __( 'Building a near-identical product or landing page stops being copy and paste.', 'dango-system-utilities' ),
                __( 'A duplicate is a full second copy, so cloning large post types in bulk grows the database quickly.', 'dango-system-utilities' ),
                __( 'No duplicate action in WordPress core', 'dango-system-utilities' ),
                __( 'Posts and pages, plus Products on a store', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][post_cloner_copy_meta]',
                __( 'Copy custom fields', 'dango-system-utilities' ),
                (bool) ( $p['post_cloner_copy_meta'] ?? true ),
                false,
                '',
                __( 'Copies post meta, which is where page builders, SEO plugins and product data all live.', 'dango-system-utilities' ),
                __( 'Without it a duplicated page-builder layout or product comes out empty.', 'dango-system-utilities' ),
                __( 'Meta that is supposed to be unique — an SEO canonical URL, an external ID — is copied too, and needs editing afterwards.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][post_cloner_copy_terms]',
                __( 'Copy categories and tags', 'dango-system-utilities' ),
                (bool) ( $p['post_cloner_copy_terms'] ?? true ),
                false,
                '',
                __( 'Copies every taxonomy term the original is filed under.', 'dango-system-utilities' ),
                __( 'The copy lands in the same categories, so it behaves like the original straight away.', 'dango-system-utilities' ),
                __( 'Term counts double until the draft is published or deleted.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->select_row(
                'dango_utilities_settings[pro_settings][post_cloner_status]',
                __( 'Create the copy as', 'dango-system-utilities' ),
                $p['post_cloner_status'] ?? 'draft',
                array(
                    'draft'   => __( 'Draft (recommended)', 'dango-system-utilities' ),
                    'pending' => __( 'Pending review', 'dango-system-utilities' ),
                    'publish' => __( 'Published immediately', 'dango-system-utilities' ),
                ),
                false,
                '',
                __( 'The status the duplicated post is given.', 'dango-system-utilities' ),
                __( 'Draft means a mis-click never puts anything in front of visitors.', 'dango-system-utilities' ),
                __( 'Publishing immediately puts a duplicate of an existing page live at a new URL, which search engines read as duplicate content.', 'dango-system-utilities' ),
                '',
                __( 'Draft', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_redirect_manager', __( 'Redirect Manager', 'dango-system-utilities' ), __( 'Sends old URLs to new ones with a 301 or 302, for renamed or removed pages.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'A 301 is permanent and browsers cache it hard — a wrong one can be difficult to undo for anyone who already hit it. Use a 302 while you are still deciding.', 'dango-system-utilities' ), 'info' );
            echo '<p class="description">' . esc_html__( 'The rules themselves are managed in the table below this form.', 'dango-system-utilities' ) . '</p>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_link_scanner', __( 'Broken Link Scanner', 'dango-system-utilities' ), __( 'Crawls your content on a schedule and lists links that no longer resolve.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->select_row(
                'dango_utilities_settings[pro_settings][link_scanner_schedule]',
                __( 'Scan frequency', 'dango-system-utilities' ),
                $p['link_scanner_schedule'] ?? 'weekly',
                array(
                    'weekly'     => __( 'Weekly (recommended)', 'dango-system-utilities' ),
                    'daily'      => __( 'Daily', 'dango-system-utilities' ),
                    'twicedaily' => __( 'Twice daily', 'dango-system-utilities' ),
                ),
                false,
                '',
                __( 'How often every link in your content is requested to see whether it still works.', 'dango-system-utilities' ),
                __( 'Dead links cost you readers and search ranking, and nobody notices them by hand.', 'dango-system-utilities' ),
                __( 'Each scan makes an outbound request per link, which takes server time and can look like crawling to the sites on the other end. Weekly is plenty for most content.', 'dango-system-utilities' ),
                __( 'No scanning in WordPress core', 'dango-system-utilities' ),
                __( 'Weekly', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][link_scanner_internal]',
                __( 'Check links to your own site too', 'dango-system-utilities' ),
                (bool) ( $p['link_scanner_internal'] ?? true ),
                false,
                __( 'Also finds links to pages on this site that have been deleted, renamed or moved — the kind a visitor hits as a 404.', 'dango-system-utilities' ),
                __( 'Includes links whose address is on this site, as well as links to other sites.', 'dango-system-utilities' ),
                __( 'A renamed product or a deleted page leaves links pointing at it all over your content. These are the broken links you can always fix, because both ends are yours.', 'dango-system-utilities' ),
                __( 'Each internal link is a request to your own server, so a scan of a large site adds some load while it runs.', 'dango-system-utilities' ),
                __( 'No scanning in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled (Checked)', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][link_scanner_alert_min]',
                __( 'Tell me when a scheduled scan finds at least this many broken links', 'dango-system-utilities' ),
                (int) ( $p['link_scanner_alert_min'] ?? 1 ),
                'number',
                false,
                __( '0 = no alert. Only scheduled scans send one; when you press "Run now" you see the result here.', 'dango-system-utilities' ),
                __( 'After each scheduled scan the result is emailed, and also sent to Telegram if you tick that below.', 'dango-system-utilities' ),
                __( 'You hear about broken links without remembering to open this screen.', 'dango-system-utilities' ),
                __( 'A link to a site that is briefly down counts as broken until the next scan, so set a higher number if one or two stray links are normal for you.', 'dango-system-utilities' ),
                __( 'No alerts in WordPress core', 'dango-system-utilities' ),
                '1'
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][link_scanner_alert_email]',
                __( 'Send the broken-link alert to', 'dango-system-utilities' ),
                (string) ( $p['link_scanner_alert_email'] ?? '' ),
                'email',
                false,
                __( 'Empty = the site admin email.', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][link_scanner_alert_telegram]',
                __( 'Also send it to Telegram', 'dango-system-utilities' ),
                (bool) ( $p['link_scanner_alert_telegram'] ?? false ),
                false,
                __( 'Uses the bot and chat set up under Integrations → Telegram.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_maintenance_pro', __( 'Maintenance Mode', 'dango-system-utilities' ), __( 'Shows visitors a holding page while you work, optionally with a countdown.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'While this module is enabled, logged-out visitors see the holding page instead of your site — and so do search engines. Add your own IP below before enabling it, so you can still browse the real site.', 'dango-system-utilities' ), 'danger' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_title]',
                __( 'Heading', 'dango-system-utilities' ),
                (string) ( $p['maintenance_pro_title'] ?? '' ),
                'text',
                false,
                __( 'Empty = "We\'ll be right back!". Not used when you paste your own page below.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_message]',
                __( 'Message', 'dango-system-utilities' ),
                (string) ( $p['maintenance_pro_message'] ?? '' ),
                false,
                __( 'Empty = a short "scheduled maintenance" note. Not used when you paste your own page below.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_custom_html]',
                __( 'Holding page HTML', 'dango-system-utilities' ),
                $p['maintenance_pro_custom_html'] ?? '',
                false,
                __( 'Leave blank for a plain default message.', 'dango-system-utilities' ),
                __( 'The full body of the page shown to visitors.', 'dango-system-utilities' ),
                __( 'A branded page reads as planned work rather than as an outage.', 'dango-system-utilities' ),
                __( 'This is rendered as raw HTML, so only paste markup you trust.', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_countdown]',
                __( 'Show a countdown', 'dango-system-utilities' ),
                (bool) ( $p['maintenance_pro_countdown'] ?? false ),
                false,
                '',
                __( 'Counts down to the end time set below.', 'dango-system-utilities' ),
                __( 'Telling people when to come back keeps them from giving up entirely.', 'dango-system-utilities' ),
                __( 'Only as good as the time you set: if the work runs over, the site comes back before you are ready.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_end_time]',
                __( 'Maintenance ends at', 'dango-system-utilities' ),
                $p['maintenance_pro_end_time'] ?? '',
                'datetime-local',
                false,
                __( 'In the site timezone. At this time maintenance mode switches itself off and the site is back. Leave empty to end it by hand.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][maintenance_pro_allowed_ips]',
                __( 'These IPs see the real site (one per line)', 'dango-system-utilities' ),
                $p['maintenance_pro_allowed_ips'] ?? '',
                false,
                sprintf(
                    /* translators: %s: the current visitor IP address */
                    __( 'Add yours before you switch maintenance mode on. Your current IP address is %s.', 'dango-system-utilities' ),
                    $this->current_ip_display()
                ),
                __( 'Visitors from these addresses bypass the holding page.', 'dango-system-utilities' ),
                __( 'Lets you and your team keep testing the live site while everyone else sees the notice.', 'dango-system-utilities' ),
                __( 'Logged-in administrators normally bypass it anyway; this is for testing while signed out.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    private function render_tab_media( array $s ): void {
        $p = $s['pro_settings'];

        $this->group_heading(
            __( 'Media', 'dango-system-utilities' ),
            __( 'What happens to images when they are uploaded, and what happens to them when their post is gone.', 'dango-system-utilities' )
        );

        if ( $this->addon_section( 'pro_webp', __( 'Automatic WebP Conversion', 'dango-system-utilities' ), __( 'Converts newly uploaded JPEG and PNG images to WebP, which is typically 30-70% smaller at the same visual quality.', 'dango-system-utilities' ), true ) ) {
            $this->callout( __( 'Only images uploaded from now on are converted. Everything already in the Media Library is left exactly as it is.', 'dango-system-utilities' ), 'info' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][webp_quality]',
                __( 'Compression quality (10-100)', 'dango-system-utilities' ),
                $p['webp_quality'] ?? 82,
                'number',
                false,
                __( 'Higher means a larger, sharper file. 82 is the usual sweet spot.', 'dango-system-utilities' ),
                __( 'The quality setting handed to GD or Imagick when the WebP is written.', 'dango-system-utilities' ),
                __( 'Smaller images are the single biggest win available on most page-speed scores.', 'dango-system-utilities' ),
                __( 'Below about 70, compression artefacts start showing on photographs — and the conversion is one-way, so re-uploading is the only way back.', 'dango-system-utilities' ),
                __( 'No conversion in WordPress core', 'dango-system-utilities' ),
                __( '82', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_media_cleanup', __( 'Product Image Cleanup', 'dango-system-utilities' ), __( 'Removes or quarantines a product\'s images when the product itself is permanently deleted.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'This only ever runs on a permanent delete, never on a move to trash. An image used by more than one product is not touched.', 'dango-system-utilities' ), 'info' );
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[woocommerce][auto_delete_product_images]',
                __( 'Act on a product\'s images when it is permanently deleted', 'dango-system-utilities' ),
                (bool) ( $s['woocommerce']['auto_delete_product_images'] ?? false ),
                false,
                __( 'Without this, deleting a product leaves its images in the Media Library forever.', 'dango-system-utilities' ),
                __( 'Collects the featured image and gallery images of a product being permanently deleted.', 'dango-system-utilities' ),
                __( 'Stops the uploads folder growing with images nothing references any more.', 'dango-system-utilities' ),
                __( 'An image referenced from a page or a post body — rather than attached to the product — cannot be detected, so keep quarantine on below.', 'dango-system-utilities' ),
                __( 'Images are always kept in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled, with quarantine on', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[woocommerce][quarantine_deleted_images]',
                __( 'Quarantine instead of deleting', 'dango-system-utilities' ),
                (bool) ( $s['woocommerce']['quarantine_deleted_images'] ?? true ),
                false,
                __( 'Strongly recommended. Quarantined files can be restored from the list below.', 'dango-system-utilities' ),
                __( 'Moves the files aside rather than unlinking them.', 'dango-system-utilities' ),
                __( 'A wrong guess is recoverable. Deletion is not.', 'dango-system-utilities' ),
                __( 'Quarantined files still take up disk space until you clear them.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_media_analyzer', __( 'Media Analyzer', 'dango-system-utilities' ), __( 'Scans the Media Library for unused, oversized and duplicate files.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'The scan only reads and reports — nothing is deleted by it. "Unused" means no reference was found in post content or meta, which cannot see references built by a theme or a page builder at render time. Check before removing anything.', 'dango-system-utilities' ), 'warn' );
            echo '<p class="description">' . esc_html__( 'Results and the quarantine list appear below this form.', 'dango-system-utilities' ) . '</p>';
            $this->end_section();
        }
    }

    private function render_tab_woocommerce( array $s ): void {
        $this->settings_woocommerce( $s );

        /**
         * Let an installed add-on draw its own settings cards on this tab, with
         * this screen's row helpers. Nothing is drawn when nothing is hooked.
         *
         * @param string                $tab   Tab key.
         * @param array                 $s     All settings.
         * @param Dango_Utilities_Admin $admin This screen.
         */
        do_action( 'dango_utilities_settings_sections', 'woocommerce', $s, $this );

        $p = $s['pro_settings'];

        if ( ! $this->has_any_module( array( 'pro_dashboard_widgets', 'pro_abandoned_cart' ) ) ) {
            return;
        }

        $this->group_heading(
            __( 'Store add-ons', 'dango-system-utilities' ),
            __( 'Extra store features contributed by the add-on plugin.', 'dango-system-utilities' )
        );

        if ( $this->addon_section( 'pro_dashboard_widgets', __( 'Dashboard Widgets', 'dango-system-utilities' ), __( 'Adds at-a-glance store widgets to the main WordPress dashboard.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][widgets_orders_origin]',
                __( 'Show the "where orders came from" widget', 'dango-system-utilities' ),
                (bool) ( $p['widgets_orders_origin'] ?? true ),
                false,
                '',
                __( 'A compact version of the Channel Performance report, on the dashboard home screen.', 'dango-system-utilities' ),
                __( 'The number most worth seeing daily, without opening a report.', 'dango-system-utilities' ),
                __( 'Reads order attribution data, so it is only as good as what WooCommerce recorded.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][widgets_quick_stats]',
                __( 'Show the quick stats widget', 'dango-system-utilities' ),
                (bool) ( $p['widgets_quick_stats'] ?? true ),
                false,
                '',
                __( 'Revenue, order count and average order value for the current period.', 'dango-system-utilities' ),
                __( 'Answers "how are we doing" the moment you log in.', 'dango-system-utilities' ),
                __( 'Adds a widget to a dashboard that is often already crowded. Every user who can see it sees your revenue.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_abandoned_cart', __( 'Abandoned Cart Recovery', 'dango-system-utilities' ), __( 'Emails shoppers who filled a cart and left without buying.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'These emails go to people who have not completed a purchase, which makes them marketing rather than transactional mail. Check what consent your jurisdiction requires. Every email carries a one-click "no more cart reminders" link, and an address that uses it is never emailed again.', 'dango-system-utilities' ), 'danger' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][ac_timeout_minutes]',
                __( 'Treat a cart as abandoned after (minutes)', 'dango-system-utilities' ),
                $p['ac_timeout_minutes'] ?? 60,
                'number',
                false,
                __( 'Measured from the last time the cart was touched.', 'dango-system-utilities' ),
                __( 'How long a cart must sit idle before it counts as abandoned.', 'dango-system-utilities' ),
                __( 'Long enough that a slow shopper is never chased mid-purchase.', 'dango-system-utilities' ),
                __( 'Too short and you email people who are still shopping, which reads as surveillance.', 'dango-system-utilities' ),
                '',
                __( '60 minutes', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][ac_email_delay_minutes]',
                __( 'Wait before the first email (minutes)', 'dango-system-utilities' ),
                $p['ac_email_delay_minutes'] ?? 60,
                'number',
                false,
                __( 'Counted from the moment the cart is considered abandoned.', 'dango-system-utilities' ),
                __( 'The delay between abandonment and the first reminder.', 'dango-system-utilities' ),
                __( 'The first hour or two is where nearly all recovery happens.', 'dango-system-utilities' ),
                __( 'An email arriving seconds after someone closes a tab is unsettling rather than helpful.', 'dango-system-utilities' ),
                '',
                __( '60 minutes', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][ac_email_subject]',
                __( 'Email subject', 'dango-system-utilities' ),
                $p['ac_email_subject'] ?? '',
                'text',
                false,
                __( 'Keep it plainly about their cart. Fake-urgency subject lines are what get a sending domain filtered.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][ac_email_body]',
                __( 'Email body', 'dango-system-utilities' ),
                $p['ac_email_body'] ?? '',
                false,
                __( 'Placeholders: {customer_name}, {cart_url} (the link that refills their cart), {site_name}, {unsubscribe_url}. A "no more cart reminders" link is added at the end of every email unless you place {unsubscribe_url} yourself; whoever uses it is never sent another reminder.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][ac_reminder_count]',
                __( 'How many reminders to send', 'dango-system-utilities' ),
                $p['ac_reminder_count'] ?? 1,
                'number',
                false,
                __( 'Per abandoned cart, in total.', 'dango-system-utilities' ),
                __( 'The number of recovery emails one abandoned cart triggers.', 'dango-system-utilities' ),
                __( 'A second reminder typically recovers a little more than the first.', 'dango-system-utilities' ),
                __( 'Past two or three, complaints and unsubscribes cost more than the recovered orders are worth, and they hurt deliverability for your order emails too.', 'dango-system-utilities' ),
                '',
                __( '1 or 2', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    private function render_tab_integrations( array $s ): void {
        if ( ! $this->has_any_module( array( 'pro_ga4', 'pro_stripe', 'pro_zapier', 'pro_discord', 'pro_telegram', 'pro_whatsapp', 'pro_cloudflare', 'pro_web_push', 'pro_email_log_pro', 'pro_report' ) ) ) {
            echo '<p>' . esc_html__( 'No integration modules are installed.', 'dango-system-utilities' ) . '</p>';
            return;
        }

        $p = $s['pro_settings'];

        // Every section below is wrapped in its own `if`. It used to render the
        // header conditionally but the fields unconditionally, so a site with
        // one integration installed was shown the settings for all ten.
        if ( $this->has_any_module( array( 'pro_telegram', 'pro_discord', 'pro_whatsapp', 'pro_web_push' ) ) ) {
            $this->group_heading(
                __( 'Messaging and alerts', 'dango-system-utilities' ),
                __( 'Where the site sends you, your team, or your customers a message.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_telegram', __( 'Telegram Alerts', 'dango-system-utilities' ), __( 'Pushes instant alerts to your phone through a free Telegram bot. No paid API and no per-message cost.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Anyone who obtains the bot token can post as your bot. Treat it like a password, and revoke it in @BotFather if it ever leaks.', 'dango-system-utilities' ), 'warn' );
            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128274; ' . esc_html__( 'Connection', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][telegram_bot_token]',
                __( 'Bot token', 'dango-system-utilities' ),
                $p['telegram_bot_token'] ?? '',
                'password',
                false,
                __( 'Message @BotFather in Telegram, send /newbot, and copy the token it gives you.', 'dango-system-utilities' ),
                __( 'Authenticates this site to the Telegram Bot API.', 'dango-system-utilities' ),
                __( 'Free, instant, and delivered to a phone you already carry.', 'dango-system-utilities' ),
                __( 'Alerts leave your server and travel through Telegram\'s servers. Do not enable order alerts if customer names must never leave your infrastructure.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][telegram_chat_id]',
                __( 'Chat ID', 'dango-system-utilities' ),
                $p['telegram_chat_id'] ?? '',
                'text',
                false,
                __( 'Your own user ID, or a group or channel ID such as -100123456789. Message @userinfobot to find yours.', 'dango-system-utilities' ),
                __( 'Where the messages are delivered.', 'dango-system-utilities' ),
                __( 'A group ID reaches the whole team at once.', 'dango-system-utilities' ),
                __( 'The bot has to have been added to a group before it can post there.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';

            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128276; ' . esc_html__( 'What to send', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][telegram_notify_orders]',
                __( 'New WooCommerce orders', 'dango-system-utilities' ),
                (bool) ( $p['telegram_notify_orders'] ?? true ),
                false,
                '',
                __( 'One message per order as it is placed.', 'dango-system-utilities' ),
                __( 'You know about a sale before the confirmation email has finished sending.', 'dango-system-utilities' ),
                __( 'On a busy store this is a lot of messages, and each one carries order details through Telegram.', 'dango-system-utilities' ),
                __( 'Email only, in WooCommerce', 'dango-system-utilities' ),
                __( 'Enabled on low to medium volume stores', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][telegram_notify_downtime]',
                __( 'Site downtime and errors', 'dango-system-utilities' ),
                (bool) ( $p['telegram_notify_downtime'] ?? true ),
                false,
                '',
                __( 'Sent when the uptime monitor cannot reach the site.', 'dango-system-utilities' ),
                __( 'The one alert worth waking up for, and email is exactly what stops working when a site does.', 'dango-system-utilities' ),
                __( 'A flapping host can produce repeated messages.', 'dango-system-utilities' ),
                __( 'No monitoring in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][telegram_notify_logins]',
                __( 'Failed login attempts', 'dango-system-utilities' ),
                (bool) ( $p['telegram_notify_logins'] ?? false ),
                false,
                '',
                __( 'One message per failed sign-in.', 'dango-system-utilities' ),
                __( 'Makes a targeted attempt against a specific account obvious immediately.', 'dango-system-utilities' ),
                __( 'Every public WordPress site is scanned constantly, so this can mean hundreds of messages a day. Leave it off unless you are investigating something.', 'dango-system-utilities' ),
                __( 'No notification in WordPress core', 'dango-system-utilities' ),
                __( 'Disabled, except while investigating', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_discord', __( 'Discord Notifications', 'dango-system-utilities' ), __( 'Posts alerts into a Discord channel through a webhook.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'A Discord webhook URL is a password in link form: anyone holding it can post into that channel. Do not paste it anywhere public, and delete the webhook in Discord if it leaks.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][discord_webhook_url]',
                __( 'Webhook URL', 'dango-system-utilities' ),
                $p['discord_webhook_url'] ?? '',
                'url',
                false,
                __( 'In Discord: Server Settings, Integrations, Webhooks, New Webhook.', 'dango-system-utilities' ),
                __( 'Where the messages are posted.', 'dango-system-utilities' ),
                __( 'The whole team sees alerts in a channel they already have open.', 'dango-system-utilities' ),
                __( 'Everyone with access to the channel sees whatever the alerts contain, including order details.', 'dango-system-utilities' )
            );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][discord_on_new_order]', __( 'Post new orders', 'dango-system-utilities' ), (bool) ( $p['discord_on_new_order'] ?? true ), false, '', __( 'One message per order.', 'dango-system-utilities' ), __( 'Gives a shared team channel a live sales feed.', 'dango-system-utilities' ), __( 'Order details become visible to everyone in the channel.', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][discord_on_new_user]', __( 'Post new user registrations', 'dango-system-utilities' ), (bool) ( $p['discord_on_new_user'] ?? false ), false, '', __( 'One message per account created.', 'dango-system-utilities' ), __( 'Useful on a members site where each sign-up matters.', 'dango-system-utilities' ), __( 'Noisy on any site with open registration, and it puts email addresses in a chat channel.', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][discord_on_uptime_alert]', __( 'Post uptime alerts', 'dango-system-utilities' ), (bool) ( $p['discord_on_uptime_alert'] ?? true ), false, '', __( 'Sent when the uptime monitor cannot reach the site.', 'dango-system-utilities' ), __( 'Reaches the team even when the site and its mail are both down.', 'dango-system-utilities' ), __( 'A flapping host can repeat itself.', 'dango-system-utilities' ), '', __( 'Enabled', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][discord_on_login_failure]', __( 'Post failed logins', 'dango-system-utilities' ), (bool) ( $p['discord_on_login_failure'] ?? false ), false, '', __( 'One message per failed sign-in.', 'dango-system-utilities' ), __( 'Makes a targeted attempt obvious.', 'dango-system-utilities' ), __( 'Public sites are scanned constantly, so this can flood a channel. Leave off unless investigating.', 'dango-system-utilities' ), '', __( 'Disabled', 'dango-system-utilities' ) );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( class_exists( 'WooCommerce' ) && $this->addon_section( 'pro_whatsapp', __( 'WhatsApp 1-Click Chat & Orders', 'dango-system-utilities' ), __( 'Adds one-click WhatsApp buttons on the order screen and on product pages, using free wa.me links. No WhatsApp Business API account required.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'The store number below is printed into every product page, so it is public — use a business number, never a personal one. The buttons only open WhatsApp with a message pre-typed: nothing is sent until a person presses send, and no message is logged by this plugin.', 'dango-system-utilities' ), 'warn' );
            $this->callout( __( 'Messaging a customer first is a marketing message. In many countries — and under WhatsApp\'s own Business Policy — that needs their consent, and unsolicited messages get numbers banned. Contacting a customer about an order they placed is normally fine; promotional blasts are not.', 'dango-system-utilities' ), 'danger' );

            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128179; ' . esc_html__( 'On the order screen (staff)', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][whatsapp_admin_chat_enabled]',
                __( 'Show a WhatsApp button beside the billing phone', 'dango-system-utilities' ),
                (bool) ( $p['whatsapp_admin_chat_enabled'] ?? false ),
                false,
                __( 'Visible only to staff, on the order edit screen.', 'dango-system-utilities' ),
                __( 'Opens WhatsApp with the customer\'s number and the template below already filled in.', 'dango-system-utilities' ),
                __( 'Order confirmation calls stop being copy-and-paste, which matters most on cash-on-delivery stores.', 'dango-system-utilities' ),
                __( 'Only works when the billing phone is a real WhatsApp number in international format.', 'dango-system-utilities' ),
                __( 'No such button in WooCommerce', 'dango-system-utilities' ),
                __( 'Enabled if you confirm orders by phone', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][whatsapp_admin_template]',
                __( 'Message to pre-fill', 'dango-system-utilities' ),
                $p['whatsapp_admin_template'] ?? "Hi {customer_name}, thank you for your order #{order_number} at {site_name}! We are preparing it for delivery.",
                false,
                __( 'Tags: {customer_name}, {order_number}, {site_name}, {order_total}, {order_date}', 'dango-system-utilities' ),
                __( 'The text WhatsApp opens with. Your staff can edit it before sending.', 'dango-system-utilities' ),
                __( 'A consistent, correctly spelled message every time.', 'dango-system-utilities' ),
                __( 'Nothing is sent automatically — a person still has to press send in WhatsApp.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';

            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128717; ' . esc_html__( 'On product pages (customers)', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][whatsapp_product_button_enabled]',
                __( 'Show an "Order / Inquire via WhatsApp" button', 'dango-system-utilities' ),
                (bool) ( $p['whatsapp_product_button_enabled'] ?? false ),
                false,
                __( 'Public. Requires the store number below.', 'dango-system-utilities' ),
                __( 'Adds a button on every single product page that opens a chat with your store.', 'dango-system-utilities' ),
                __( 'Captures buyers who will message but will not fill in a checkout form.', 'dango-system-utilities' ),
                __( 'Orders taken over chat never go through checkout, so they are missing from stock, tax and every report in this plugin. It also publishes your store number to scrapers.', 'dango-system-utilities' ),
                __( 'No such button in WooCommerce', 'dango-system-utilities' ),
                __( 'Enabled only if someone is actually watching that number', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][whatsapp_store_phone]',
                __( 'Store WhatsApp number', 'dango-system-utilities' ),
                $p['whatsapp_store_phone'] ?? '',
                'text',
                false,
                __( 'Country code first, digits only — 923001234567 or 14155552671. No +, spaces or dashes.', 'dango-system-utilities' ),
                __( 'The number the product-page button opens a chat with.', 'dango-system-utilities' ),
                __( 'One number for every inquiry, so nothing is missed.', 'dango-system-utilities' ),
                __( 'This appears in your public page source. Use a business number you are willing to publish, and expect some spam.', 'dango-system-utilities' )
            );
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][whatsapp_product_template]',
                __( 'Message to pre-fill', 'dango-system-utilities' ),
                $p['whatsapp_product_template'] ?? "Hi, I would like more details about {product_name} (SKU: {product_sku}) - {product_url}",
                false,
                __( 'Tags: {product_name}, {product_sku}, {product_price}, {product_url}, {site_name}', 'dango-system-utilities' ),
                __( 'What the customer\'s WhatsApp opens with, so you know which product they are asking about.', 'dango-system-utilities' ),
                __( 'Saves the back-and-forth of working out what they are looking at.', 'dango-system-utilities' ),
                __( 'The customer can edit or delete it before sending, so do not rely on the tags arriving.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_web_push', __( 'Web Push Notifications', 'dango-system-utilities' ), __( 'Lets visitors opt in to browser notifications so you can reach them when they are not on the site.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Browsers only ever show the permission prompt once. A visitor who blocks it can only undo that in their own browser settings, so do not ask the moment somebody lands.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][web_push_vapid_public]',
                __( 'VAPID public key', 'dango-system-utilities' ),
                $p['web_push_vapid_public'] ?? '',
                'text',
                false,
                __( 'Generated as a pair. The public key is sent to visitors\' browsers.', 'dango-system-utilities' ),
                __( 'Identifies this site to the browser push services.', 'dango-system-utilities' ),
                __( 'Standard, works across browsers, and costs nothing.', 'dango-system-utilities' ),
                __( 'Regenerating the pair invalidates every existing subscription — everyone has to opt in again.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][web_push_vapid_private]',
                __( 'VAPID private key', 'dango-system-utilities' ),
                $p['web_push_vapid_private'] ?? '',
                'password',
                false,
                __( 'Keep this secret. It never leaves your server.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][web_push_prompt_delay]',
                __( 'Wait before asking (seconds)', 'dango-system-utilities' ),
                $p['web_push_prompt_delay'] ?? 5,
                'number',
                false,
                __( 'How long a visitor browses before the permission prompt appears.', 'dango-system-utilities' ),
                __( 'Delays the browser permission request after page load.', 'dango-system-utilities' ),
                __( 'Asking after someone has shown interest gets a far higher acceptance rate than asking on arrival.', 'dango-system-utilities' ),
                __( 'Too long and most visitors have left before they are ever asked.', 'dango-system-utilities' ),
                __( 'No push in WordPress core', 'dango-system-utilities' ),
                __( '20 to 30 seconds, or after a second page view', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->has_any_module( array( 'pro_ga4', 'pro_stripe', 'pro_zapier', 'pro_cloudflare' ) ) ) {
            $this->group_heading(
                __( 'Connected services', 'dango-system-utilities' ),
                __( 'Credentials for services this site talks to on your behalf.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_ga4', __( 'Google Analytics 4', 'dango-system-utilities' ), __( 'Sends purchase, search and registration events to GA4 from your server, which survives ad blockers and cookie refusals that stop the JavaScript tag.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Server-side events bypass the browser, so they also bypass any cookie banner running in it. If you offer an analytics consent category, make sure this is not quietly sending data for visitors who refused.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][ga4_measurement_id]',
                __( 'Measurement ID', 'dango-system-utilities' ),
                $p['ga4_measurement_id'] ?? '',
                'text',
                false,
                __( 'Looks like G-XXXXXXXXXX. In GA4: Admin, Data Streams, your web stream.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][ga4_api_secret]',
                __( 'API secret', 'dango-system-utilities' ),
                $p['ga4_api_secret'] ?? '',
                'password',
                false,
                __( 'Created on the same screen, under Measurement Protocol API secrets. Keep it private.', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][ga4_track_purchases]',
                __( 'Send purchases', 'dango-system-utilities' ),
                (bool) ( $p['ga4_track_purchases'] ?? true ),
                false,
                '',
                __( 'Sends a purchase event with order value when an order is paid.', 'dango-system-utilities' ),
                __( 'Revenue reporting stops under-counting the roughly quarter of buyers whose browsers block the tag.', 'dango-system-utilities' ),
                __( 'If the GA4 JavaScript tag also reports purchases you will double-count. Send from one place, not both.', 'dango-system-utilities' ),
                '',
                __( 'Enabled, with browser-side purchase tracking switched off', 'dango-system-utilities' )
            );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][ga4_track_searches]', __( 'Send site searches', 'dango-system-utilities' ), (bool) ( $p['ga4_track_searches'] ?? true ), false, '', __( 'Sends a search event with the term used.', 'dango-system-utilities' ), __( 'Shows what people look for and fail to find.', 'dango-system-utilities' ), __( 'Search terms sometimes contain personal information people typed by mistake, and they are then in Google\'s hands.', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][ga4_track_registrations]', __( 'Send user registrations', 'dango-system-utilities' ), (bool) ( $p['ga4_track_registrations'] ?? true ), false, '', __( 'Sends a sign_up event when an account is created.', 'dango-system-utilities' ), __( 'Completes the funnel from visit to account.', 'dango-system-utilities' ), __( 'Adds an event per registration; no personal data is included.', 'dango-system-utilities' ) );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_stripe', __( 'Stripe Webhooks', 'dango-system-utilities' ), __( 'Receives Stripe webhook events at your site, checks each one\'s signature, and keeps a log of the last 50.', 'dango-system-utilities' ) ) ) {
            $this->callout(
                sprintf(
                    /* translators: %s: webhook URL */
                    __( 'In Stripe, add an endpoint with this URL: %s. Events are refused until the signing secret below is saved.', 'dango-system-utilities' ),
                    rest_url( 'dango-utilities/v1/stripe-webhook' )
                ),
                'info'
            );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][stripe_webhook_secret]',
                __( 'Webhook signing secret', 'dango-system-utilities' ),
                $p['stripe_webhook_secret'] ?? '',
                'password',
                false,
                __( 'Starts with whsec_. From the Stripe dashboard, under Developers, Webhooks, your endpoint.', 'dango-system-utilities' ),
                __( 'Proves an incoming webhook really came from Stripe.', 'dango-system-utilities' ),
                __( 'Without it, anyone who knows your webhook URL could post fake payment events at it.', 'dango-system-utilities' ),
                __( 'Stripe issues a different secret per endpoint, and rotating it in Stripe means updating it here.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_zapier', __( 'Zapier Webhooks', 'dango-system-utilities' ), __( 'Posts store events to Zapier so you can wire them into anything else.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Each URL below receives the full event data, including customer details on order events. Leave a field blank to send nothing for that event.', 'dango-system-utilities' ), 'info' );
            echo '<table class="form-table"><tbody>';
            $this->input_row( 'dango_utilities_settings[pro_settings][zapier_url_new_order]', __( 'On a new order, POST to', 'dango-system-utilities' ), $p['zapier_url_new_order'] ?? '', 'url', false, __( 'From a Zapier "Webhooks by Zapier — Catch Hook" trigger.', 'dango-system-utilities' ), __( 'Sends order data to Zapier as each order is placed.', 'dango-system-utilities' ), __( 'Connects your store to accounting, fulfilment or CRM without custom code.', 'dango-system-utilities' ), __( 'Customer name, address and email leave your server for Zapier. Check that this is covered by your privacy policy.', 'dango-system-utilities' ) );
            $this->input_row( 'dango_utilities_settings[pro_settings][zapier_url_new_user]', __( 'On a new registration, POST to', 'dango-system-utilities' ), $p['zapier_url_new_user'] ?? '', 'url', false, '', __( 'Sends the new account details to Zapier.', 'dango-system-utilities' ), __( 'Adds sign-ups to a mailing list automatically.', 'dango-system-utilities' ), __( 'Email addresses leave your server. Adding someone to a marketing list still needs their consent.', 'dango-system-utilities' ) );
            $this->input_row( 'dango_utilities_settings[pro_settings][zapier_url_low_stock]', __( 'On low stock, POST to', 'dango-system-utilities' ), $p['zapier_url_low_stock'] ?? '', 'url', false, '', __( 'Fires when a product crosses WooCommerce\'s low-stock threshold.', 'dango-system-utilities' ), __( 'Reordering can be triggered without anyone watching stock levels.', 'dango-system-utilities' ), __( 'Uses whatever threshold WooCommerce is set to; it is not configured here.', 'dango-system-utilities' ) );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_cloudflare', __( 'Cloudflare Cache Auto-Purge', 'dango-system-utilities' ), __( 'Clears the Cloudflare edge cache automatically whenever a post, page or product is updated.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][cloudflare_api_token]',
                __( 'API token', 'dango-system-utilities' ),
                $p['cloudflare_api_token'] ?? '',
                'password',
                false,
                __( 'Create it at dash.cloudflare.com/profile/api-tokens with Zone, Cache Purge, Edit — and nothing else.', 'dango-system-utilities' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- help text naming a page, nothing is loaded from it.
                __( 'Lets this site ask Cloudflare to drop cached copies of a page.', 'dango-system-utilities' ),
                __( 'Edits appear immediately instead of waiting for the cache to expire, so you can cache aggressively.', 'dango-system-utilities' ),
                __( 'Use a scoped token, never a Global API Key: a global key can do anything to your entire Cloudflare account, and this one is stored in your database.', 'dango-system-utilities' ),
                '',
                __( 'A token limited to Cache Purge on one zone', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][cloudflare_zone_id]',
                __( 'Zone ID', 'dango-system-utilities' ),
                $p['cloudflare_zone_id'] ?? '',
                'text',
                false,
                __( 'On the Overview page of your domain in Cloudflare, in the right-hand column.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->has_any_module( array( 'pro_email_log_pro', 'pro_report' ) ) ) {
            $this->group_heading(
                __( 'Email and reporting', 'dango-system-utilities' ),
                __( 'What the site sends out, and what it keeps a record of.', 'dango-system-utilities' )
            );
        }

        if ( $this->addon_section( 'pro_email_log_pro', __( 'Email Log & SMTP Fallback', 'dango-system-utilities' ), __( 'Keeps a searchable record of every email the site sends, and retries through a backup SMTP server when the primary one fails.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'The log keeps each email’s recipient, subject and any error, not the message itself. Subjects still carry names and order numbers, so keep retention short and remember the log is inside your database backups.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row( 'dango_utilities_settings[pro_settings][email_log_backup_smtp_host]', __( 'Backup SMTP host', 'dango-system-utilities' ), $p['email_log_backup_smtp_host'] ?? '', 'text', false, __( 'Only used when the normal send fails. Leave blank to disable the fallback.', 'dango-system-utilities' ), __( 'A second mail route, tried after the first one errors.', 'dango-system-utilities' ), __( 'Password resets and order emails still arrive when your main mail provider has an outage.', 'dango-system-utilities' ), __( 'Mail sent through a different provider than your domain expects can land in spam if SPF and DKIM do not cover it.', 'dango-system-utilities' ) );
            $this->input_row( 'dango_utilities_settings[pro_settings][email_log_backup_smtp_port]', __( 'Backup SMTP port', 'dango-system-utilities' ), $p['email_log_backup_smtp_port'] ?? 587, 'number', false, __( 'Usually 587 for STARTTLS, or 465 for implicit TLS.', 'dango-system-utilities' ) );
            $this->input_row( 'dango_utilities_settings[pro_settings][email_log_backup_smtp_user]', __( 'Backup SMTP username', 'dango-system-utilities' ), $p['email_log_backup_smtp_user'] ?? '', 'text' );
            $this->input_row( 'dango_utilities_settings[pro_settings][email_log_backup_smtp_pass]', __( 'Backup SMTP password', 'dango-system-utilities' ), $p['email_log_backup_smtp_pass'] ?? '', 'password', false, __( 'Stored in the database. Prefer a provider-issued app password over your real mailbox password.', 'dango-system-utilities' ) );
            $this->input_row(
                'dango_utilities_settings[pro_settings][email_log_pro_retention_days]',
                __( 'Keep logged emails for (days)', 'dango-system-utilities' ),
                $p['email_log_pro_retention_days'] ?? 30,
                'number',
                false,
                __( 'Older entries are deleted once a day.', 'dango-system-utilities' ),
                __( 'How long log entries stay in the database.', 'dango-system-utilities' ),
                __( 'Long enough to debug "the customer says they never got it"; short enough to stay small.', 'dango-system-utilities' ),
                __( 'A long retention keeps personal data around longer than most privacy policies promise, and grows the table.', 'dango-system-utilities' ),
                '',
                __( '14 to 30 days', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_report', __( 'Scheduled Email Report', 'dango-system-utilities' ), __( 'Emails a summary of site health and search activity on a schedule.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][report_recipients]',
                __( 'Send the report to', 'dango-system-utilities' ),
                $p['report_recipients'] ?? '',
                'email',
                false,
                sprintf(
                    /* translators: %s: site administration email address */
                    __( 'Leave blank to use the site administration address (%s).', 'dango-system-utilities' ),
                    get_option( 'admin_email' )
                )
            );
            $this->select_row(
                'dango_utilities_settings[pro_settings][report_frequency]',
                __( 'How often', 'dango-system-utilities' ),
                $p['report_frequency'] ?? 'weekly',
                array(
                    'weekly'  => __( 'Weekly', 'dango-system-utilities' ),
                    'monthly' => __( 'Monthly', 'dango-system-utilities' ),
                ),
                false,
                '',
                __( 'How often the summary is generated and sent.', 'dango-system-utilities' ),
                __( 'Weekly is frequent enough to catch a problem while it is still small.', 'dango-system-utilities' ),
                __( 'A report nobody reads is worse than none, because it trains people to ignore mail from the site.', 'dango-system-utilities' ),
                '',
                __( 'Weekly', 'dango-system-utilities' )
            );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][report_include_search]', __( 'Include search analytics', 'dango-system-utilities' ), (bool) ( $p['report_include_search'] ?? true ), false, '', __( 'Adds top and failed search terms to the report.', 'dango-system-utilities' ), __( 'Failed searches are the cheapest product and content research there is.', 'dango-system-utilities' ), __( 'Search terms occasionally contain things visitors typed by accident, and they end up in an inbox.', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][report_include_health]', __( 'Include site health', 'dango-system-utilities' ), (bool) ( $p['report_include_health'] ?? true ), false, '', __( 'Adds the environment and health checks to the report.', 'dango-system-utilities' ), __( 'Surfaces a growing database or an out-of-date PHP version before it becomes urgent.', 'dango-system-utilities' ), __( 'Makes the email longer.', 'dango-system-utilities' ) );
            $this->checkbox_row( 'dango_utilities_settings[pro_settings][report_include_updates]', __( 'Include available updates', 'dango-system-utilities' ), (bool) ( $p['report_include_updates'] ?? true ), false, '', __( 'Lists plugins with an update waiting.', 'dango-system-utilities' ), __( 'Out-of-date plugins are the most common way into a WordPress site.', 'dango-system-utilities' ), __( 'Makes the email longer.', 'dango-system-utilities' ) );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    private function render_tab_privacy( array $s ): void {
        if ( ! $this->has_any_module( array( 'pro_gdpr', 'pro_registration_approval' ) ) ) {
            // Unreachable in practice — tabs() does not list this tab unless
            // one of those modules is installed — but render_settings() is a
            // plain switch, so it stays as the safe default.
            echo '<p>' . esc_html__( 'No privacy or user-management modules are installed.', 'dango-system-utilities' ) . '</p>';

            return;
        }

        $p = $s['pro_settings'];

        if ( $this->addon_section( 'pro_gdpr', __( 'Cookie Consent Banner', 'dango-system-utilities' ), __( 'Shows a cookie-consent banner and can hold tracking scripts back until a visitor accepts.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'A banner is one part of a privacy obligation, not the whole of it. It does not make a site compliant with GDPR, ePrivacy or any other law on its own — take advice on what your site actually has to do.', 'dango-system-utilities' ), 'warn' );
            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#128172; ' . esc_html__( 'What the banner says', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->textarea_row(
                'dango_utilities_settings[pro_settings][gdpr_banner_text]',
                __( 'Banner text', 'dango-system-utilities' ),
                $p['gdpr_banner_text'] ?? 'We use cookies to improve your experience.',
                false,
                __( 'Shown to every visitor who has not yet answered.', 'dango-system-utilities' ),
                __( 'The wording of the consent notice itself.', 'dango-system-utilities' ),
                __( 'Saying plainly what you actually collect reads better than boilerplate, and is what most regimes ask for.', 'dango-system-utilities' ),
                __( 'Long text turns the banner into a wall that people dismiss without reading.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][gdpr_accept_label]',
                __( 'Accept button label', 'dango-system-utilities' ),
                $p['gdpr_accept_label'] ?? 'Accept All',
                'text'
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][gdpr_decline_label]',
                __( 'Decline button label', 'dango-system-utilities' ),
                $p['gdpr_decline_label'] ?? 'Decline',
                'text',
                false,
                __( 'Keep this as visible as the accept button. A hidden or greyed decline option is treated as no consent at all under EU rules.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][gdpr_policy_url]',
                __( 'Privacy policy URL', 'dango-system-utilities' ),
                $p['gdpr_policy_url'] ?? '',
                'url',
                false,
                sprintf(
                    /* translators: %s: the URL of the privacy policy page configured in WordPress, or an empty string */
                    __( 'Linked from the banner. WordPress has a privacy policy page set at: %s', 'dango-system-utilities' ),
                    get_privacy_policy_url() ? get_privacy_policy_url() : __( 'none set', 'dango-system-utilities' )
                )
            );
            echo '</tbody></table>';
            echo '</div>';

            echo '<div class="dango-setting-subgroup">';
            echo '<h4>&#127850; ' . esc_html__( 'What visitors can choose', 'dango-system-utilities' ) . '</h4>';
            echo '<table class="form-table"><tbody>';
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][gdpr_enable_analytics]',
                __( 'Offer an analytics category', 'dango-system-utilities' ),
                (bool) ( $p['gdpr_enable_analytics'] ?? true ),
                false,
                '',
                __( 'Lets a visitor accept or refuse analytics cookies separately from everything else.', 'dango-system-utilities' ),
                __( 'Granular choice is what most privacy regimes actually require; a single accept-everything button often is not enough.', 'dango-system-utilities' ),
                __( 'Only meaningful if your analytics scripts are actually held back — see the script blocking option below.', 'dango-system-utilities' ),
                __( 'No consent handling in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][gdpr_enable_marketing]',
                __( 'Offer a marketing category', 'dango-system-utilities' ),
                (bool) ( $p['gdpr_enable_marketing'] ?? true ),
                false,
                '',
                __( 'Lets a visitor accept or refuse advertising and remarketing cookies separately.', 'dango-system-utilities' ),
                __( 'Advertising pixels are the category regulators look at hardest.', 'dango-system-utilities' ),
                __( 'Refusals will reduce the audiences your ad platforms can build.', 'dango-system-utilities' ),
                __( 'No consent handling in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled if you run any ad pixel', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][gdpr_auto_block_scripts]',
                __( 'Hold tracking scripts back until consent', 'dango-system-utilities' ),
                (bool) ( $p['gdpr_auto_block_scripts'] ?? false ),
                false,
                __( 'Without this the banner records an answer but every script still loads regardless.', 'dango-system-utilities' ),
                __( 'Prevents known analytics and advertising scripts from running until the visitor has accepted the matching category.', 'dango-system-utilities' ),
                __( 'This is the part that makes the banner mean something. A banner with nothing behind it offers no protection at all.', 'dango-system-utilities' ),
                __( 'Test the site after enabling. Anything that depends on a blocked script — a chat widget, an embedded video, a conversion tag — will not run until the visitor accepts, and some themes assume their scripts are always present.', 'dango-system-utilities' ),
                __( 'Scripts always load in WordPress core', 'dango-system-utilities' ),
                __( 'Enabled, then tested on the front end', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            echo '</div>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_registration_approval', __( 'Registration Approval', 'dango-system-utilities' ), __( 'Holds new sign-ups in a pending state until an administrator approves them.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Pending users cannot sign in and are not told why unless your approval email says so. Somebody has to work the queue below, or registrations quietly pile up.', 'dango-system-utilities' ), 'warn' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][reg_approval_email]',
                __( 'Notify this address of new sign-ups', 'dango-system-utilities' ),
                $p['reg_approval_email'] ?? '',
                'email',
                false,
                sprintf(
                    /* translators: %s: site administration email address */
                    __( 'Leave blank to use the site administration address (%s).', 'dango-system-utilities' ),
                    get_option( 'admin_email' )
                ),
                __( 'Where the "someone is waiting for approval" message goes.', 'dango-system-utilities' ),
                __( 'A queue nobody is told about is a queue nobody works.', 'dango-system-utilities' ),
                __( 'On a busy site this can be a lot of mail; consider a shared inbox.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][reg_approval_email_subject]',
                __( 'Subject of the email sent to the new user', 'dango-system-utilities' ),
                $p['reg_approval_email_subject'] ?? 'Your account is pending approval',
                'text',
                false,
                __( 'Sent to the person who just registered, so they know their account exists but is waiting.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][reg_auto_reject_days]',
                __( 'Auto-reject after (days)', 'dango-system-utilities' ),
                $p['reg_auto_reject_days'] ?? 30,
                'number',
                false,
                __( 'Set 0 to keep pending registrations forever.', 'dango-system-utilities' ),
                __( 'Removes sign-ups that have sat unapproved for this long.', 'dango-system-utilities' ),
                __( 'Keeps the queue and the users table from filling with spam registrations.', 'dango-system-utilities' ),
                __( 'A genuine applicant who happened to arrive during a quiet period is deleted along with the spam.', 'dango-system-utilities' ),
                __( 'No approval step in WordPress core', 'dango-system-utilities' ),
                __( '30 days', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        // Two-factor authentication is deliberately absent from this tab: it is
        // configured once, on Security, with the other login protections.
        if ( $this->has_module( 'pro_two_factor' ) ) {
            $this->cross_reference(
                __( 'Two-factor authentication is a login setting, so it lives with the other login protections rather than being configurable from two places.', 'dango-system-utilities' ),
                'security',
                __( 'Configure 2FA on the Security tab', 'dango-system-utilities' )
            );
        }
    }

    private function render_tab_tools( array $s ): void {
        $this->group_heading(
            __( 'Background jobs', 'dango-system-utilities' ),
            __( 'What runs on a schedule, and a button to run any of it now.', 'dango-system-utilities' )
        );
        echo '<div id="dango-jobs"></div>';
        Dango_Utilities_Tasks::render_panel();

        $this->group_heading(
            __( 'Diagnostics and scheduling', 'dango-system-utilities' ),
            __( 'What this site is running on, and what it runs in the background.', 'dango-system-utilities' )
        );

        $this->settings_diagnostics( $s );
        $this->settings_cron( $s );

        $this->group_heading(
            __( 'Data and housekeeping', 'dango-system-utilities' ),
            __( 'What is kept, what is cleaned up, and what leaves with the plugin.', 'dango-system-utilities' )
        );

        $this->settings_purge( $s );
        $this->settings_extra_tools( $s );

        $p = $s['pro_settings'];

        $addons = array( 'pro_cleanup', 'pro_export', 'pro_rollback', 'pro_uptime', 'pro_health_dashboard' );
        if ( ! $this->has_any_module( $addons ) ) {
            return;
        }

        $this->group_heading(
            __( 'Add-on tools', 'dango-system-utilities' ),
            __( 'Maintenance and monitoring contributed by the add-on plugin.', 'dango-system-utilities' )
        );

        if ( $this->addon_section( 'pro_cleanup', __( 'Scheduled Database Cleanup', 'dango-system-utilities' ), __( 'Removes orphaned meta, expired transients, spam comments and stale revisions on a schedule.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'This deletes rows from your database on a schedule with no confirmation step. Make sure you have working backups before switching it on.', 'dango-system-utilities' ), 'danger' );
            echo '<table class="form-table"><tbody>';
            $this->select_row(
                'dango_utilities_settings[pro_settings][cleanup_schedule]',
                __( 'Run', 'dango-system-utilities' ),
                $p['cleanup_schedule'] ?? 'weekly',
                array(
                    'weekly'     => __( 'Weekly (recommended)', 'dango-system-utilities' ),
                    'daily'      => __( 'Daily', 'dango-system-utilities' ),
                    'twicedaily' => __( 'Twice daily', 'dango-system-utilities' ),
                ),
                false,
                '',
                __( 'How often the cleanup task runs.', 'dango-system-utilities' ),
                __( 'Weekly keeps the database tidy without the deletes ever overlapping real traffic much.', 'dango-system-utilities' ),
                __( 'Each run is a set of large deletes. On a big database, running it often adds load for no extra benefit.', 'dango-system-utilities' ),
                '',
                __( 'Weekly', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][cleanup_orphaned_meta]',
                __( 'Remove orphaned post meta', 'dango-system-utilities' ),
                (bool) ( $p['cleanup_orphaned_meta'] ?? true ),
                false,
                '',
                __( 'Deletes meta rows whose post no longer exists.', 'dango-system-utilities' ),
                __( 'These rows can never be read again and often outnumber the real ones on an old site.', 'dango-system-utilities' ),
                __( 'A plugin that deliberately stores meta against a placeholder post ID would lose it.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][cleanup_old_transients]',
                __( 'Remove expired transients', 'dango-system-utilities' ),
                (bool) ( $p['cleanup_old_transients'] ?? true ),
                false,
                '',
                __( 'Deletes cached values whose expiry has already passed.', 'dango-system-utilities' ),
                __( 'WordPress only clears expired transients when something happens to ask for them, so they accumulate.', 'dango-system-utilities' ),
                __( 'Anything cached is rebuilt on next use, so the first page load afterwards is slightly slower.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][cleanup_spam_comments]',
                __( 'Delete spam comments', 'dango-system-utilities' ),
                (bool) ( $p['cleanup_spam_comments'] ?? true ),
                false,
                '',
                __( 'Permanently removes comments already marked as spam.', 'dango-system-utilities' ),
                __( 'The spam queue is pure weight in the comments table.', 'dango-system-utilities' ),
                __( 'A real comment wrongly flagged as spam is gone for good once this runs.', 'dango-system-utilities' ),
                '',
                __( 'Enabled', 'dango-system-utilities' )
            );
            $this->checkbox_row(
                'dango_utilities_settings[pro_settings][cleanup_optimize_tables]',
                __( 'Optimise tables that have space to give back', 'dango-system-utilities' ),
                (bool) ( $p['cleanup_optimize_tables'] ?? false ),
                false,
                __( 'After the cleanup, runs OPTIMIZE TABLE on this site\'s tables that can actually shrink: older MyISAM tables with any free space, and others with at least 10 MB and a fifth of their size free.', 'dango-system-utilities' ),
                __( 'Tables over 1 GB are skipped, and so are InnoDB tables when the database keeps all tables in one shared file, because optimising cannot return that space. Each run stops after about 20 seconds and continues next time.', 'dango-system-utilities' ),
                __( 'Gives disk space back after large deletions and keeps old MyISAM tables from fragmenting.', 'dango-system-utilities' ),
                __( 'A table is locked or slowed for a moment while it is optimised. On a modern InnoDB database there is usually little to gain, which is why this is off by default.', 'dango-system-utilities' ),
                __( 'Never run by WordPress core', 'dango-system-utilities' ),
                __( 'On for older MyISAM databases or after big cleanups; off otherwise', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_export', __( 'Data Export', 'dango-system-utilities' ), __( 'Downloads settings, orders and other site data as a file.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Exported files can contain customer names, addresses and email addresses. They land in your downloads folder unencrypted — treat them as you would the database itself.', 'dango-system-utilities' ), 'warn' );
            echo '<p class="description">' . esc_html__( 'The export buttons are below this form.', 'dango-system-utilities' ) . '</p>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_rollback', __( 'Update Rollback', 'dango-system-utilities' ), __( 'Reverts a plugin or theme to its previous version when an update breaks something.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'Rolling back restores old code, not old data — a plugin that migrated its database on update may not run correctly on the older version. It also puts back whatever security fixes the update contained.', 'dango-system-utilities' ), 'warn' );
            echo '<p class="description">' . esc_html__( 'Rollback history and actions are below this form.', 'dango-system-utilities' ) . '</p>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_uptime', __( 'Uptime Monitor', 'dango-system-utilities' ), __( 'Checks that the site is answering, and alerts you when it stops.', 'dango-system-utilities' ) ) ) {
            $this->callout( __( 'The check runs on this server through WP-Cron, so a server that is completely down cannot report itself down. For that, use an external monitor as well.', 'dango-system-utilities' ), 'info' );
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][uptime_alert_email]',
                __( 'Alert email', 'dango-system-utilities' ),
                $p['uptime_alert_email'] ?? '',
                'email',
                false,
                sprintf(
                    /* translators: %s: site administration email address */
                    __( 'Leave blank to use the site administration address (%s).', 'dango-system-utilities' ),
                    get_option( 'admin_email' )
                ),
                __( 'Where downtime notices are emailed.', 'dango-system-utilities' ),
                __( 'The simplest route, and it needs no extra service.', 'dango-system-utilities' ),
                __( 'If the site is down its email often is too. Pair it with one of the chat alerts below.', 'dango-system-utilities' )
            );

            // Telegram credentials used to be asked for twice — here and in the
            // Telegram integration — with no hint that either would do.
            if ( $this->has_module( 'pro_telegram' ) ) {
                $this->cross_reference(
                    __( 'Leave the Telegram fields below blank to reuse the bot already configured for Telegram alerts.', 'dango-system-utilities' ),
                    'integrations',
                    __( 'Telegram settings', 'dango-system-utilities' )
                );
            }

            $this->input_row(
                'dango_utilities_settings[pro_settings][uptime_slack_webhook]',
                __( 'Slack webhook URL', 'dango-system-utilities' ),
                $p['uptime_slack_webhook'] ?? '',
                'url',
                false,
                __( 'Optional. An incoming-webhook URL from a Slack app.', 'dango-system-utilities' ),
                __( 'Posts downtime alerts into a Slack channel.', 'dango-system-utilities' ),
                __( 'Reaches the team where they already are, and does not depend on your site\'s mail working.', 'dango-system-utilities' ),
                __( 'The URL is a password in link form — anyone holding it can post to that channel.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][uptime_telegram_bot]',
                __( 'Telegram bot token', 'dango-system-utilities' ),
                $p['uptime_telegram_bot'] ?? '',
                'password',
                false,
                __( 'Optional, and only needed to use a different bot from the one under Integrations.', 'dango-system-utilities' )
            );
            $this->input_row(
                'dango_utilities_settings[pro_settings][uptime_telegram_chat]',
                __( 'Telegram chat ID', 'dango-system-utilities' ),
                $p['uptime_telegram_chat'] ?? '',
                'text',
                false,
                __( 'Optional. Leave blank to use the chat configured under Integrations.', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }

        if ( $this->addon_section( 'pro_health_dashboard', __( 'Live Health Dashboard', 'dango-system-utilities' ), __( 'A live-updating panel of server and site health metrics on the Overview tab.', 'dango-system-utilities' ) ) ) {
            echo '<table class="form-table"><tbody>';
            $this->input_row(
                'dango_utilities_settings[pro_settings][health_refresh_seconds]',
                __( 'Refresh every (seconds)', 'dango-system-utilities' ),
                $p['health_refresh_seconds'] ?? 30,
                'number',
                false,
                __( 'How often the panel re-reads its metrics while you have it open.', 'dango-system-utilities' ),
                __( 'The polling interval for the live panel.', 'dango-system-utilities' ),
                __( 'A short interval makes a change visible while you are still watching for it.', 'dango-system-utilities' ),
                __( 'Every refresh is a request to your own server. Under about 15 seconds this is doing to your server exactly what the Heartbeat throttle on the Performance tab exists to prevent.', 'dango-system-utilities' ),
                '',
                __( '30 seconds', 'dango-system-utilities' )
            );
            echo '</tbody></table>';
            $this->end_section();
        }
    }

    /**
     * The licence tab.
     *
     * This plugin ships no licence client, checks no key, and never contacts an
     * external server. The tab is only listed when a separate add-on plugin has
     * registered a screen for it, and its entire contents come from that add-on.
     */
    private function render_license( array $s ): void {
        /**
         * An add-on renders its own licence UI here. Nothing in this plugin
         * reads, stores, or validates a licence key.
         *
         * @param array $s Full settings array.
         */
        do_action( 'dango_utilities_render_license_tab', $s );
    }

    // -------------------------------------------------------------------------
    // Operational UI (rendered outside the settings form)
    // -------------------------------------------------------------------------

    private function render_tab_operational( string $tab ): void {
        switch ( $tab ) {
            case 'performance':
                $this->render_module_tools( 'performance' );
                if ( isset( $this->modules['pro_slow_query_log'] ) && method_exists( $this->modules['pro_slow_query_log'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Slow Query Log', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_slow_query_log']->render_admin();
                }
                break;

            case 'security':
                $this->render_module_tools( 'security' );
                // The 2FA per-user exemption table. It was never reachable
                // before: the module rendered a screen nothing ever called.
                if ( isset( $this->modules['pro_two_factor'] ) && method_exists( $this->modules['pro_two_factor'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Two-Factor Authentication', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_two_factor']->render_admin();
                }
                if ( isset( $this->modules['pro_login_log'] ) && method_exists( $this->modules['pro_login_log'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Login Activity Log', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_login_log']->render_admin();
                }
                if ( isset( $this->modules['pro_activity_log'] ) && method_exists( $this->modules['pro_activity_log'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Admin Activity Log', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_activity_log']->render_admin();
                }
                if ( isset( $this->modules['pro_svg_upload'] ) && method_exists( $this->modules['pro_svg_upload'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'SVG Upload Sanitizer', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_svg_upload']->render_admin();
                }
                if ( isset( $this->modules['captcha'] ) && method_exists( $this->modules['captcha'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Captcha Protection', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['captcha']->render_admin();
                }
                break;

            case 'content':
                if ( $this->settings->is_module_enabled( 'frontend_posts' ) ) {
                    $pending = (int) ( wp_count_posts( 'post' )->pending ?? 0 );
                    echo '<div class="dango-card dango-wide" style="margin-top: 20px;"><h3>' . esc_html__( 'Getting started', 'dango-system-utilities' ) . '</h3><ol>';
                    echo '<li>' . esc_html__( 'Give writers a place: create a page below, or use the My Account tab.', 'dango-system-utilities' ) . '</li>';
                    echo '<li>' . esc_html__( 'Choose who writes: on Users, tick people with Bulk actions → "Allow writing articles", or tick a role above.', 'dango-system-utilities' ) . '</li>';
                    echo '<li>' . esc_html__( 'Approve articles in Posts → Pending.', 'dango-system-utilities' ) . '</li></ol><p>';
                    echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dango_fp_create_page' ), 'dango_fp_create_page' ) ) . '">' . esc_html__( 'Create a "Write for us" page', 'dango-system-utilities' ) . '</a> ';
                    /* translators: %s: number of articles */
                    echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_status=pending&post_type=post' ) ) . '">' . esc_html( sprintf( _n( '%s article waiting for review', '%s articles waiting for review', $pending, 'dango-system-utilities' ), number_format_i18n( $pending ) ) ) . '</a>';
                    echo '</p></div>';
                }
                if ( isset( $this->modules['pro_redirect_manager'] ) && method_exists( $this->modules['pro_redirect_manager'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Redirect Rules', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_redirect_manager']->render_admin();
                }
                if ( isset( $this->modules['pro_link_scanner'] ) && method_exists( $this->modules['pro_link_scanner'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Link Scanner Results', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_link_scanner']->render_admin();
                }
                if ( isset( $this->modules['pro_post_cloner'] ) && method_exists( $this->modules['pro_post_cloner'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Post Cloner', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_post_cloner']->render_admin();
                }
                break;

            case 'woocommerce':
                if ( isset( $this->modules['pro_abandoned_cart'] ) && method_exists( $this->modules['pro_abandoned_cart'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Abandoned Cart Recovery', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_abandoned_cart']->render_admin();
                }
                break;

            case 'integrations':
                if ( isset( $this->modules['pro_email_log_pro'] ) && method_exists( $this->modules['pro_email_log_pro'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    $this->modules['pro_email_log_pro']->render_admin();
                }
                if ( isset( $this->modules['pro_discord'] ) && method_exists( $this->modules['pro_discord'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Discord Webhooks', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_discord']->render_admin();
                }
                if ( isset( $this->modules['pro_web_push'] ) && method_exists( $this->modules['pro_web_push'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Web Push Notifications', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_web_push']->render_admin();
                }
                break;

            case 'privacy':
                if ( isset( $this->modules['pro_registration_approval'] ) && method_exists( $this->modules['pro_registration_approval'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Registration Approval Queue', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_registration_approval']->render_admin();
                }
                if ( isset( $this->modules['pro_gdpr'] ) && method_exists( $this->modules['pro_gdpr'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'GDPR Cookie Consent', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_gdpr']->render_admin();
                }
                break;

            case 'media':
                if ( isset( $this->modules['pro_media_analyzer'] ) && method_exists( $this->modules['pro_media_analyzer'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Media Analyzer', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_media_analyzer']->render_admin();
                }
                if ( isset( $this->modules['pro_media_cleanup'] ) && method_exists( $this->modules['pro_media_cleanup'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Media Cleanup & Quarantine', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_media_cleanup']->render_admin();
                }
                break;

            case 'tools':
                // Its import form must sit outside the settings form: a form
                // inside a form ends the outer one early, which left Save
                // Changes and every card below it outside any form.
                $this->render_settings_backup_card();
                $this->render_module_tools( 'cron_manager' );
                $this->render_module_tools( 'data_purging' );
                $this->render_module_tools( 'extra_tools' );
                if ( isset( $this->modules['pro_export'] ) && method_exists( $this->modules['pro_export'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Data Export', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_export']->render_admin();
                }
                if ( isset( $this->modules['pro_rollback'] ) && method_exists( $this->modules['pro_rollback'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Rollback History', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_rollback']->render_admin();
                }
                if ( isset( $this->modules['pro_cleanup'] ) && method_exists( $this->modules['pro_cleanup'], 'render_admin' ) ) {
                    echo '<hr style="margin: 28px 0;">';
                    echo '<h3>' . esc_html__( 'Transient Manager & Options Cleaner', 'dango-system-utilities' ) . '</h3>';
                    $this->modules['pro_cleanup']->render_admin();
                }
                break;
        }
    }

    /**
     * A free module's own tools screen (buttons, tables, forms of its own),
     * drawn below the settings form. These handlers redirect back to the tab
     * that shows them, so each one must stay on that tab.
     */
    private function render_module_tools( string $key ): void {
        if ( ! isset( $this->modules[ $key ] ) || ! method_exists( $this->modules[ $key ], 'render_admin' ) ) {
            return;
        }
        echo '<div class="dango-setting-card dango-module-tools" style="margin-top: 25px;">';
        $this->modules[ $key ]->render_admin();
        echo '</div>';
    }

    // -------------------------------------------------------------------------
    // Legacy/shared settings sections
    // -------------------------------------------------------------------------

    private function settings_performance( array $s ): void {
        $p = $s['performance'];
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'performance', __( 'Core Performance & Server Optimization', 'dango-system-utilities' ), false, __( 'High-impact speed tweaks: throttle background Heartbeat AJAX requests and cap post revision history to prevent database table bloat.', 'dango-system-utilities' ), true );
        echo '<table class="form-table"><tbody>';
        $this->select_row(
            'dango_utilities_settings[performance][heartbeat_control]',
            __( 'Heartbeat API Control', 'dango-system-utilities' ),
            $p['heartbeat_control'] ?? 'default',
            array(
                'default' => __( 'WordPress Default (15s edit screen, 60s dashboard)', 'dango-system-utilities' ),
                '120s'    => __( '120 seconds — Greatly Reduced (Recommended)', 'dango-system-utilities' ),
                '60s'     => __( '60 seconds — Reduced', 'dango-system-utilities' ),
                'disable' => __( 'Disable Completely (Caution: Disables Auto-save)', 'dango-system-utilities' ),
            ),
            false,
            __( 'Controls how often wp-admin sends background AJAX requests to the server.', 'dango-system-utilities' ),
            __( 'Throttles or disables the WordPress Heartbeat API, which sends background polling requests to admin-ajax.php.', 'dango-system-utilities' ),
            __( 'Massively reduces server CPU usage, memory spikes, and admin-ajax.php database traffic.', 'dango-system-utilities' ),
            __( 'Auto-save frequency in the post editor slows down to the chosen interval.', 'dango-system-utilities' ),
            __( '15s on post editor, 60s on dashboard', 'dango-system-utilities' ),
            __( '120 seconds (or 60 seconds)', 'dango-system-utilities' )
        );
        $this->input_row(
            'dango_utilities_settings[performance][limit_revisions]',
            __( 'Limit Post Revisions', 'dango-system-utilities' ),
            $p['limit_revisions'],
            'number',
            false,
            __( 'Caps how many revisions WordPress keeps per post. Set 0 for unlimited revisions (WP default).', 'dango-system-utilities' ),
            __( 'Restricts the maximum number of revisions stored for each post or page.', 'dango-system-utilities' ),
            __( 'Prevents massive database table bloat in wp_posts and wp_postmeta tables, speeding up database backups and queries.', 'dango-system-utilities' ),
            __( 'You cannot restore post edits further back than the specified limit.', 'dango-system-utilities' ),
            __( '0 (Unlimited revisions in WordPress core)', 'dango-system-utilities' ),
            __( '5 to 10 revisions', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][remove_query_strings]',
            __( 'Remove Query Strings from Static Resources', 'dango-system-utilities' ),
            $p['remove_query_strings'] ?? false,
            false,
            __( 'Strips "?ver=..." query strings from stylesheet (.css) and script (.js) URLs on the frontend for non-admins.', 'dango-system-utilities' ),
            __( 'Removes version query parameters from static asset tags.', 'dango-system-utilities' ),
            __( 'Enables aggressive caching on proxy servers (Varnish/Squid) and CDNs (Cloudflare/Fastly) that ignore URLs with query strings.', 'dango-system-utilities' ),
            __( 'If you update a theme/plugin stylesheet, browser caches may take longer to refresh unless cache is cleared.', 'dango-system-utilities' ),
            __( 'Disabled (Query strings included in WordPress core)', 'dango-system-utilities' ),
            __( 'Enabled (Checked) for maximum CDN/caching performance', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][disable_emojis]',
            __( 'Disable WordPress Core Emojis', 'dango-system-utilities' ),
            $p['disable_emojis'] ?? false,
            false,
            __( 'Prevents WordPress core emoji scripts and styles from loading on every page of your site.', 'dango-system-utilities' ),
            __( 'Removes wp-emoji-release.min.js and inline styling from wp_head.', 'dango-system-utilities' ),
            __( 'Eliminates unnecessary HTTP requests and JavaScript overhead on page load.', 'dango-system-utilities' ),
            __( 'Modern operating systems and browsers render native Unicode emojis automatically.', 'dango-system-utilities' ),
            __( 'Enabled in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][disable_embeds]',
            __( 'Disable WordPress Core oEmbed Scripts', 'dango-system-utilities' ),
            $p['disable_embeds'] ?? false,
            false,
            __( 'Disables wp-embed.min.js script and oEmbed discovery links for sites that do not embed external WordPress posts.', 'dango-system-utilities' ),
            __( 'Deregisters wp-embed.min.js and removes REST API oEmbed discovery endpoints.', 'dango-system-utilities' ),
            __( 'Saves extra HTTP requests and cleans up your frontend HTML <head>.', 'dango-system-utilities' ),
            __( 'Other sites will not be able to embed your posts as rich interactive cards.', 'dango-system-utilities' ),
            __( 'Enabled in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][disable_jquery_migrate]',
            __( 'Remove jQuery Migrate on the Front End', 'dango-system-utilities' ),
            $p['disable_jquery_migrate'] ?? false,
            false,
            __( 'Loads jQuery for visitors without the jQuery Migrate compatibility layer. The admin screens keep it.', 'dango-system-utilities' ),
            __( 'jQuery Migrate restores functions removed from jQuery years ago, so that code written for old versions keeps running. WordPress loads it alongside jQuery on every page by default.', 'dango-system-utilities' ),
            __( 'One less script (about 13 KB) on every public page that uses jQuery, and no Migrate warnings in the browser console.', 'dango-system-utilities' ),
            __( 'A theme or plugin that still calls a removed jQuery function will throw an error on the front end — a slider that stops sliding, a menu that stops opening. Check your key pages after switching this on, and switch it back off if anything stops working.', 'dango-system-utilities' ),
            __( 'Loaded with jQuery in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked) on sites with a maintained theme — test your key pages afterwards', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][disable_guest_dashicons]',
            __( 'Don\'t Load Dashicons for Visitors', 'dango-system-utilities' ),
            $p['disable_guest_dashicons'] ?? false,
            false,
            __( 'Stops the admin icon font being loaded on public pages for visitors who are not logged in.', 'dango-system-utilities' ),
            __( 'Dashicons is the icon font the WordPress admin uses. Logged-out visitors do not see the admin bar, but many themes and plugins enqueue the font for everyone anyway.', 'dango-system-utilities' ),
            __( 'Saves a stylesheet and a font download (roughly 35 KB) on every page a visitor loads. Logged-in users still get it, so the admin bar is untouched.', 'dango-system-utilities' ),
            __( 'Front-end markup that shows a Dashicon without declaring it as a dependency will show a blank square instead. Stylesheets that do declare it still load it, on purpose.', 'dango-system-utilities' ),
            __( 'Loaded whenever something enqueues it', 'dango-system-utilities' ),
            __( 'Enabled (Checked) if your theme does not use Dashicons on the front end', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[performance][debug_log_enabled]',
            __( 'Enable plugin debug log', 'dango-system-utilities' ),
            $p['debug_log_enabled'],
            false,
            __( 'Writes diagnostic entries (module errors, hook execution) to a protected file in your uploads folder for troubleshooting. Leave off during normal use.', 'dango-system-utilities' ),
            __( 'Enables internal plugin logging for troubleshooting.', 'dango-system-utilities' ),
            __( 'Helpful for diagnosing module errors, hook execution, or confirming background cron tasks.', 'dango-system-utilities' ),
            __( 'Generates disk writes; should be disabled once debugging is complete.', 'dango-system-utilities' ),
            __( 'Disabled (Off)', 'dango-system-utilities' ),
            __( 'Disabled during normal production use', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';
    }

    private function settings_security( array $s ): void {
        $sec = $s['security'];
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'security', __( 'Core Security & Hardening', 'dango-system-utilities' ), false, __( 'Essential security hardening switches. Protects against brute-force bots, code execution vulnerabilities, and automated exploit scanners.', 'dango-system-utilities' ), true );
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[security][disable_xmlrpc]',
            __( 'Disable XML-RPC API', 'dango-system-utilities' ),
            $sec['disable_xmlrpc'],
            false,
            __( 'Closes the legacy xmlrpc.php remote-access interface targeted by automated brute-force attacks.', 'dango-system-utilities' ),
            __( 'Disables the xmlrpc.php endpoint.', 'dango-system-utilities' ),
            __( 'Instantly blocks 90%+ of automated brute-force attacks and pingback amplification DDoS attempts.', 'dango-system-utilities' ),
            __( 'Disables legacy remote publishing and the official WordPress Mobile App if used.', 'dango-system-utilities' ),
            __( 'Enabled in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked) for virtually all sites', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[security][disable_file_editor]',
            __( 'Disable Theme & Plugin Code Editor', 'dango-system-utilities' ),
            $sec['disable_file_editor'],
            false,
            __( 'Removes the built-in code editor from wp-admin (Appearance → Theme File Editor & Plugins → Plugin File Editor).', 'dango-system-utilities' ),
            __( 'Defines DISALLOW_FILE_EDIT to disable in-browser theme and plugin file editing.', 'dango-system-utilities' ),
            __( 'Critical security measure: prevents attackers with compromised admin logins from injecting PHP backdoors via browser.', 'dango-system-utilities' ),
            __( 'Code files must be edited via SFTP, SSH, or hosting cPanel file manager instead of wp-admin.', 'dango-system-utilities' ),
            __( 'Enabled in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked) on all production sites', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[security][hide_wp_version]',
            __( 'Hide WordPress Version Number', 'dango-system-utilities' ),
            $sec['hide_wp_version'],
            false,
            __( 'Strips the WordPress version from page source generator tags, RSS feeds, and script/style query strings.', 'dango-system-utilities' ),
            __( 'Removes version fingerprints from headers and static asset URLs.', 'dango-system-utilities' ),
            __( 'Slows down automated vulnerability scanners looking for known unpatched core vulnerabilities.', 'dango-system-utilities' ),
            __( 'Security by obscurity; does not replace the necessity of keeping WordPress and plugins updated.', 'dango-system-utilities' ),
            __( 'Visible in WordPress core source', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[security][disable_pingbacks]',
            __( 'Disable Pingbacks & Trackbacks', 'dango-system-utilities' ),
            $sec['disable_pingbacks'] ?? false,
            false,
            __( 'Stops this site making an outbound request to every URL you link to, and closes the pingback endpoint other sites call.', 'dango-system-utilities' ),
            __( 'Removes the pingback XML-RPC method and the X-Pingback header, drops outbound ping targets, and closes pings on new content.', 'dango-system-utilities' ),
            __( 'Ends pingback spam, removes the self-pings you get from your own internal links, makes publishing faster, and stops your site being usable as a reflector in a denial-of-service attack against someone else.', 'dango-system-utilities' ),
            __( 'You stop being notified when another site links to you, and you stop notifying sites you link to. Already-published posts keep whatever setting they were saved with.', 'dango-system-utilities' ),
            __( 'Enabled in WordPress core', 'dango-system-utilities' ),
            __( 'Disabled (Checked) — almost nobody uses pingbacks any more', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[security][disable_app_passwords]',
            __( 'Disable Application Passwords', 'dango-system-utilities' ),
            $sec['disable_app_passwords'] ?? false,
            false,
            __( 'Removes the "Application Passwords" section from user profiles and refuses API logins that use one.', 'dango-system-utilities' ),
            __( 'Application passwords are long-lived credentials for the REST API and XML-RPC. They are checked on their own, without the login form, so any CAPTCHA, lockout or two-factor check you have on that form never sees them.', 'dango-system-utilities' ),
            __( 'Closes a login route that sidesteps every protection on the login form, and removes one more thing a compromised account can quietly create for later.', 'dango-system-utilities' ),
            __( 'Breaks anything that signs in to this site with one: the WordPress mobile app, some backup and management services, WooCommerce API clients and similar. Existing application passwords stop working immediately; they are not deleted, and work again if you switch this off.', 'dango-system-utilities' ),
            __( 'Available to every user in WordPress core', 'dango-system-utilities' ),
            __( 'Enabled (Checked) unless something connects to this site with an application password', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';
    }

    private function settings_diagnostics( array $s ): void {
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'diagnostics', __( 'System Diagnostics & Health Benchmarks', 'dango-system-utilities' ), false, __( 'Comprehensive environment diagnostics comparing your server, PHP, database, and WooCommerce configuration against core and recommended benchmarks.', 'dango-system-utilities' ) );
        echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=dango-utilities-diagnostics' ) ) . '">📊 ' . esc_html__( 'Open Full Diagnostics & Benchmarks Report', 'dango-system-utilities' ) . '</a></p>';
        echo '<table class="form-table"><tbody>';
        $this->input_row(
            'dango_utilities_settings[diagnostics][cache_ttfb_minutes]',
            __( 'Server Response Time (TTFB) Cache (minutes)', 'dango-system-utilities' ),
            $s['diagnostics']['cache_ttfb_minutes'],
            'number',
            false,
            __( 'How long the measured server response time is cached before being re-tested.', 'dango-system-utilities' ),
            __( 'TTFB (Time To First Byte) measures how fast your web server starts delivering the response.', 'dango-system-utilities' ),
            __( 'Prevents repetitive server self-ping overhead on administrative pages.', 'dango-system-utilities' ),
            __( 'Changes in TTFB take up to this interval to reflect in the report.', 'dango-system-utilities' ),
            __( '5 minutes', 'dango-system-utilities' ),
            __( '5 to 15 minutes', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[diagnostics][dashboard_widget_enabled]',
            __( 'Show Status Widget on WP Dashboard', 'dango-system-utilities' ),
            $s['diagnostics']['dashboard_widget_enabled'],
            false,
            __( 'Adds a "System Utilities Status" health card to your main WordPress Dashboard (wp-admin) home screen.', 'dango-system-utilities' ),
            __( 'Displays key database, server, heartbeat, and cron metrics at a glance.', 'dango-system-utilities' ),
            __( 'Provides instant visibility into site health every time you log in.', 'dango-system-utilities' ),
            __( 'Adds a small widget to the dashboard home screen.', 'dango-system-utilities' ),
            __( 'Disabled (Off)', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';
    }

    private function settings_cron( array $s ): void {
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'cron_manager', __( 'Scheduled Cron Manager', 'dango-system-utilities' ), false, __( 'Inspect, execute, pause, and manage all background WP-Cron schedules, custom intervals, and failed queue tasks.', 'dango-system-utilities' ) );
        echo '<table class="form-table"><tbody>';
        $this->select_row(
            'dango_utilities_settings[cron_manager][view_capability]',
            __( 'Who Can View & Manage Scheduled Tasks', 'dango-system-utilities' ),
            $s['cron_manager']['view_capability'],
            array(
                'manage_options'    => __( 'Administrators only (manage_options — Recommended)', 'dango-system-utilities' ),
                'edit_others_posts' => __( 'Editors and Administrators (edit_others_posts)', 'dango-system-utilities' ),
                'publish_posts'     => __( 'Authors, Editors, and Administrators (publish_posts)', 'dango-system-utilities' ),
            ),
            false,
            __( 'WordPress user capability required to access the Cron Manager screen.', 'dango-system-utilities' ),
            __( 'Controls access permissions for viewing and triggering background scheduled tasks.', 'dango-system-utilities' ),
            __( 'Restricts low-level cron event management to authorized staff.', 'dango-system-utilities' ),
            __( 'Lowering permissions allows non-admins to run or delete scheduled tasks.', 'dango-system-utilities' ),
            __( 'manage_options (Administrators only)', 'dango-system-utilities' ),
            __( 'manage_options', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';
    }

    private function settings_woocommerce( array $s ): void {
        $w = $s['woocommerce'];
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'woocommerce', __( 'WooCommerce Store Utilities', 'dango-system-utilities' ), false, __( 'Essential checkout friction reducers, phone validation, password security policies, and weight-based shipping.', 'dango-system-utilities' ) );
        echo '<p style="margin:12px 0 20px 0;"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=dango-utilities-order-analytics' ) ) . '">📊 ' . esc_html__( 'Open Order Analytics & Intelligence Dashboard', 'dango-system-utilities' ) . '</a></p>';

        // Sub-section 1: Checkout & Cart Experience
        echo '<div class="dango-setting-subgroup">';
        echo '<h4>🛒 ' . esc_html__( 'Checkout & Cart Experience', 'dango-system-utilities' ) . '</h4>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][terms_checked_enabled]',
            __( 'Check Terms & Conditions by Default', 'dango-system-utilities' ),
            $w['terms_checked_enabled'],
            false,
            __( 'Pre-ticks the "I have read and agree to the terms" checkbox on the checkout page.', 'dango-system-utilities' ),
            __( 'Sets the default state of the checkout terms agreement checkbox to checked.', 'dango-system-utilities' ),
            __( 'Reduces checkout friction and prevents abandoned orders caused by missed checkboxes.', 'dango-system-utilities' ),
            __( 'Some jurisdictions (e.g. EU GDPR) require explicit un-ticked consent.', 'dango-system-utilities' ),
            __( 'Unchecked in WooCommerce core', 'dango-system-utilities' ),
            __( 'Enabled for non-EU stores', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][empty_cart_button]',
            __( 'Show "Empty Cart" Button on Cart Page', 'dango-system-utilities' ),
            $w['empty_cart_button'],
            false,
            __( 'Adds a 1-click button on the cart page allowing shoppers to clear all items instantly.', 'dango-system-utilities' ),
            __( 'Adds an Empty Cart action button beside the Update Cart button.', 'dango-system-utilities' ),
            __( 'Convenient for shoppers who want to start over without deleting items one by one.', 'dango-system-utilities' ),
            __( 'Adds an additional button to the cart actions row.', 'dango-system-utilities' ),
            __( 'Not present in WooCommerce core', 'dango-system-utilities' ),
            __( 'Enabled for multi-item stores', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][auto_update_cart]',
            __( 'Auto-Update Cart on Quantity Change', 'dango-system-utilities' ),
            $w['auto_update_cart'] ?? false,
            false,
            __( 'Automatically recalculates cart subtotals and totals via AJAX whenever a customer alters the quantity stepper on the cart page.', 'dango-system-utilities' ),
            __( 'Triggers instant AJAX cart re-calculation on input/change without requiring manual clicks.', 'dango-system-utilities' ),
            __( 'Provides a modern, seamless checkout flow and eliminates forgotten "Update Cart" clicks.', 'dango-system-utilities' ),
            __( 'Cart reloads totals automatically when quantity numbers are adjusted.', 'dango-system-utilities' ),
            __( 'Manual in WooCommerce core (Requires clicking "Update Cart")', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][remove_added_to_cart]',
            __( 'Remove "Added to Cart" Notice Banner', 'dango-system-utilities' ),
            $w['remove_added_to_cart'],
            false,
            __( 'Suppresses the green notice banner shown at the top of the shop after adding a product.', 'dango-system-utilities' ),
            __( 'Removes the standard WooCommerce added-to-cart confirmation banner.', 'dango-system-utilities' ),
            __( 'Provides a cleaner UX for stores using AJAX slide-out carts or mini-cart drawers.', 'dango-system-utilities' ),
            __( 'On non-AJAX themes without a header cart counter, customers might not realize the item was added.', 'dango-system-utilities' ),
            __( 'Banner displayed in WooCommerce core', 'dango-system-utilities' ),
            __( 'Enabled if using slide-out/mini cart', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][autocomplete_virtual]',
            __( 'Auto-Complete Virtual & Downloadable Orders', 'dango-system-utilities' ),
            $w['autocomplete_virtual'],
            false,
            __( 'Automatically marks orders containing purely virtual services or downloadable products as "Completed" upon successful payment.', 'dango-system-utilities' ),
            __( 'Transitions paid virtual/downloadable orders from Processing to Completed immediately.', 'dango-system-utilities' ),
            __( 'Grants customers instant access to digital purchases and eliminates manual fulfillment clicks.', 'dango-system-utilities' ),
            __( 'Do not enable if your virtual products require manual review or physical dispatch.', 'dango-system-utilities' ),
            __( 'Orders remain in Processing until manually completed', 'dango-system-utilities' ),
            __( 'Enabled for digital goods, courses, memberships, and services', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][format_phone_checkout]',
            __( 'Sanitize & Format International Phone Numbers', 'dango-system-utilities' ),
            $w['format_phone_checkout'] ?? false,
            false,
            __( 'Cleans checkout phone numbers by stripping dashes, brackets, and spaces while preserving international (+) country dial codes.', 'dango-system-utilities' ),
            __( 'Normalizes billing and shipping phone numbers on checkout submission.', 'dango-system-utilities' ),
            __( 'Prevents courier label printing failures, SMS notification errors, and corrupt database records.', 'dango-system-utilities' ),
            __( 'None. Standardizes phone strings cleanly for all countries worldwide.', 'dango-system-utilities' ),
            __( 'Raw user input stored in WooCommerce core', 'dango-system-utilities' ),
            __( 'Enabled (Recommended for all stores)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][phone_validation_strict]',
            __( 'Enforce International Phone Length (7 to 15 digits ITU-T E.164)', 'dango-system-utilities' ),
            $w['phone_validation_strict'] ?? false,
            false,
            __( 'Validates that customer phone numbers meet global telecom standards (7 to 15 digits) before allowing checkout.', 'dango-system-utilities' ),
            __( 'Checks phone digit length against the global ITU-T E.164 standard.', 'dango-system-utilities' ),
            __( 'Blocks fake, incomplete, or invalid numbers that cause courier delivery failure.', 'dango-system-utilities' ),
            __( 'Customers typing fewer than 7 digits will be prompted to enter a valid phone number.', 'dango-system-utilities' ),
            __( 'No phone length validation in WooCommerce core', 'dango-system-utilities' ),
            __( 'Enabled (Recommended)', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';

        // Sub-section 2: Password Requirements
        echo '<div class="dango-setting-subgroup">';
        echo '<h4>🔐 ' . esc_html__( 'Customer Password Security Policy', 'dango-system-utilities' ) . '</h4>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][password_strength_enabled]',
            __( 'Enforce Custom Password Policy', 'dango-system-utilities' ),
            $w['password_strength_enabled'],
            false,
            __( 'Replaces WooCommerce\'s rigid default password meter with customizable length, character, and preset rules.', 'dango-system-utilities' ),
            __( 'Enforces custom password requirements on registration and account edit forms.', 'dango-system-utilities' ),
            __( 'Prevents customer checkout frustration caused by overly strict default password rules while ensuring account security.', 'dango-system-utilities' ),
            __( 'Overly relaxed passwords can be vulnerable to automated brute-force attacks.', 'dango-system-utilities' ),
            __( 'WooCommerce requires level 3 (Strong) with no length rule', 'dango-system-utilities' ),
            __( 'Enabled (Balanced Preset)', 'dango-system-utilities' )
        );
        $this->select_row(
            'dango_utilities_settings[woocommerce][password_policy_preset]',
            __( 'Requirement Preset', 'dango-system-utilities' ),
            $w['password_policy_preset'] ?? 'balanced',
            array(
                'relaxed'  => __( 'Relaxed — easy for customers (Min 6 chars)', 'dango-system-utilities' ),
                'balanced' => __( 'Balanced — recommended (Min 8 chars + Number)', 'dango-system-utilities' ),
                'strict'   => __( 'Strict — high security (Min 12 chars + Upper/Lower/Number/Special)', 'dango-system-utilities' ),
                'custom'   => __( 'Custom — set your own rules below', 'dango-system-utilities' ),
            ),
            false,
            __( 'Pick a ready-made policy or choose Custom to configure exact rules.', 'dango-system-utilities' )
        );
        echo '</tbody></table>';

        echo '<div id="dango-pw-preset-desc" class="dango-preset-desc" style="margin:0 0 12px;padding:12px 14px;border-left:4px solid #2271b1;background:#f0f6fc;border-radius:2px;font-size:13px;line-height:1.6;"></div>';

        echo '<table class="form-table"><tbody>';
        $this->input_row( 'dango_utilities_settings[woocommerce][password_min_length]', __( 'Minimum password length', 'dango-system-utilities' ), $w['password_min_length'] ?? 0, 'number', false, __( 'Minimum number of characters. 0 = no minimum (WooCommerce default).', 'dango-system-utilities' ) );
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_require_lowercase]', __( 'Require a lowercase letter (a–z)', 'dango-system-utilities' ), $w['password_require_lowercase'] ?? false );
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_require_uppercase]', __( 'Require an uppercase letter (A–Z)', 'dango-system-utilities' ), $w['password_require_uppercase'] ?? false );
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_require_number]', __( 'Require a number (0–9)', 'dango-system-utilities' ), $w['password_require_number'] ?? false );
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_require_special]', __( 'Require a special character (! ? @ # …)', 'dango-system-utilities' ), $w['password_require_special'] ?? false, false, __( 'Any character that is not a letter or number.', 'dango-system-utilities' ) );
        $this->select_row(
            'dango_utilities_settings[woocommerce][password_min_strength]',
            __( 'Strength meter must show at least', 'dango-system-utilities' ),
            (string) (int) $w['password_min_strength'],
            array(
                '0' => __( 'Off — use only the rules above', 'dango-system-utilities' ),
                '1' => __( 'Weak', 'dango-system-utilities' ),
                '2' => __( 'Medium', 'dango-system-utilities' ),
                '3' => __( 'Strong', 'dango-system-utilities' ),
                '4' => __( 'Very strong', 'dango-system-utilities' ),
            ),
            false,
            __( 'The coloured meter WooCommerce shows under the password field. "Off" is best when you use the character rules above.', 'dango-system-utilities' )
        );
        echo '</tbody></table>';

        $wc = 'dango_utilities_settings[woocommerce]';
        // Preset texts are translated here and handed to the script as JSON.
        $preset_text = wp_json_encode(
            array(
                'relaxed'  => __( 'At least 6 characters. No character-type requirements — easiest for customers to complete checkout.', 'dango-system-utilities' ),
                'balanced' => __( 'At least 8 characters and must include a number. A sensible default for most stores.', 'dango-system-utilities' ),
                'strict'   => __( 'At least 12 characters and must include lowercase, uppercase, a number and a special character. Best for high-security stores.', 'dango-system-utilities' ),
                'custom'   => __( 'Set each rule manually below.', 'dango-system-utilities' ),
            )
        );
        $preset_js = "(function(){
            var text={$preset_text};
            var presets={
                relaxed:{len:6,str:0,lower:false,upper:false,number:false,special:false},
                balanced:{len:8,str:2,lower:false,upper:false,number:true,special:false},
                strict:{len:12,str:3,lower:true,upper:true,number:true,special:true},
                custom:{}
            };
            var q=function(n){return document.querySelector('[name=\"'+n+'\"]');};
            var sel=q('{$wc}[password_policy_preset]');
            var len=q('{$wc}[password_min_length]');
            var str=q('{$wc}[password_min_strength]');
            var lower=q('{$wc}[password_require_lowercase]');
            var upper=q('{$wc}[password_require_uppercase]');
            var number=q('{$wc}[password_require_number]');
            var special=q('{$wc}[password_require_special]');
            var desc=document.getElementById('dango-pw-preset-desc');
            if(!sel||!len||!str)return;
            // A preset owns these fields. readOnly does nothing on a select or a
            // checkbox, and disabled would stop the value being saved, so the
            // field is taken out of reach instead and announced as unavailable.
            function lock(el,locked){
                if(!el)return;
                el.style.pointerEvents=locked?'none':'';
                el.style.opacity=locked?'0.6':'';
                if(locked){el.setAttribute('aria-disabled','true');el.tabIndex=-1;}else{el.removeAttribute('aria-disabled');el.removeAttribute('tabindex');}
                if(el.tagName==='INPUT'&&el.type!=='checkbox'){el.readOnly=locked;}
            }
            function apply(fill){
                var p=presets[sel.value]||presets.custom;var custom=(sel.value==='custom');
                [len,str,lower,upper,number,special].forEach(function(el){lock(el,!custom);});
                if(!custom&&fill){
                    len.value=p.len;str.value=p.str;
                    if(lower)lower.checked=p.lower;if(upper)upper.checked=p.upper;
                    if(number)number.checked=p.number;if(special)special.checked=p.special;
                }
                if(desc){
                    desc.textContent='';
                    var b=document.createElement('strong');b.textContent=sel.options[sel.selectedIndex].text+': ';
                    desc.appendChild(b);desc.appendChild(document.createTextNode(text[sel.value]||text.custom));
                }
            }
            sel.addEventListener('change',function(){apply(true);});
            apply(false);
        })();";
        wp_add_inline_script( 'dango-utilities-admin', $preset_js );

        echo '<table class="form-table"><tbody>';
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_hide_hint]', __( 'Hide password hint text', 'dango-system-utilities' ), $w['password_hide_hint'], false, __( 'Hides the descriptive hint shown under the password field.', 'dango-system-utilities' ) );
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][password_hide_emoticons]', __( 'Hide strength emoticons', 'dango-system-utilities' ), $w['password_hide_emoticons'], false, __( 'Hides the emoji faces some themes show beside the strength meter.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[woocommerce][password_label_short]', __( 'Password label: short', 'dango-system-utilities' ), $w['password_label_short'] );
        $this->color_row( 'dango_utilities_settings[woocommerce][password_color_short]', __( 'Short Text Color', 'dango-system-utilities' ), $w['password_color_short'] ?? '#e2401c' );
        $this->input_row( 'dango_utilities_settings[woocommerce][password_label_bad]', __( 'Password label: weak', 'dango-system-utilities' ), $w['password_label_bad'] );
        $this->color_row( 'dango_utilities_settings[woocommerce][password_color_bad]', __( 'Weak Text Color', 'dango-system-utilities' ), $w['password_color_bad'] ?? '#e2401c' );
        $this->input_row( 'dango_utilities_settings[woocommerce][password_label_good]', __( 'Password label: OK', 'dango-system-utilities' ), $w['password_label_good'] );
        $this->color_row( 'dango_utilities_settings[woocommerce][password_color_good]', __( 'OK Text Color', 'dango-system-utilities' ), $w['password_color_good'] ?? '#3d9cd2' );
        $this->input_row( 'dango_utilities_settings[woocommerce][password_label_strong]', __( 'Password label: strong', 'dango-system-utilities' ), $w['password_label_strong'] );
        $this->color_row( 'dango_utilities_settings[woocommerce][password_color_strong]', __( 'Strong Text Color', 'dango-system-utilities' ), $w['password_color_strong'] ?? '#0f834d' );
        $this->color_row( 'dango_utilities_settings[woocommerce][password_color_error]', __( 'Error Text Color', 'dango-system-utilities' ), $w['password_color_error'] ?? '#e2401c' );
        $this->input_row( 'dango_utilities_settings[woocommerce][password_hint]', __( 'Password hint', 'dango-system-utilities' ), $w['password_hint'] );
        echo '</tbody></table></div>';

        echo '<div class="dango-setting-subgroup">';
        echo '<h4>' . esc_html__( 'Orders list', 'dango-system-utilities' ) . '</h4>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[woocommerce][order_customer_link]',
            __( 'Customer page link on each order', 'dango-system-utilities' ),
            (bool) ( $w['order_customer_link'] ?? true ),
            false,
            __( 'Adds a "Customer page" column to WooCommerce → Orders. Its link opens the order as the customer sees it, in a new tab, instead of the edit screen.', 'dango-system-utilities' ),
            __( 'A quick way to check what the customer sees, or to copy the link for them.', 'dango-system-utilities' ),
            __( 'No need to open the order and hunt for the link; works with both order storage modes.', 'dango-system-utilities' ),
            __( 'One more column in the orders list. Staff who can manage orders can open any customer order page with it.', 'dango-system-utilities' ),
            __( 'Off (WooCommerce has no such link)', 'dango-system-utilities' ),
            __( 'Enabled', 'dango-system-utilities' )
        );
        echo '</tbody></table></div>';

        // Sub-section 3: Trashed Order Alerts
        echo '<div class="dango-setting-subgroup">';
        echo '<h4>🗑️ ' . esc_html__( 'Trashed Order Email Alerts', 'dango-system-utilities' ) . '</h4>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][trashed_order_alerts]', __( 'Trashed order email alerts', 'dango-system-utilities' ), $w['trashed_order_alerts'], false, __( 'Emails the recipients below whenever an order is moved to Trash to prevent accidental order deletion.', 'dango-system-utilities' ) );
        $this->textarea_row( 'dango_utilities_settings[woocommerce][trashed_order_recipients]', __( 'Trashed order recipients', 'dango-system-utilities' ), $w['trashed_order_recipients'], false, __( 'One or more email addresses, separated by commas or new lines.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[woocommerce][trashed_order_sender_name]', __( 'Alert sender name', 'dango-system-utilities' ), $w['trashed_order_sender_name'] );
        $this->input_row( 'dango_utilities_settings[woocommerce][trashed_order_sender_email]', __( 'Alert sender email', 'dango-system-utilities' ), $w['trashed_order_sender_email'], 'email' );
        echo '</tbody></table></div>';

        // Sub-section 4: Weight-Based Shipping
        echo '<div class="dango-setting-subgroup">';
        echo '<h4>📦 ' . esc_html__( 'Weight-Based Shipping Tiers', 'dango-system-utilities' ) . '</h4>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row( 'dango_utilities_settings[woocommerce][shipping_enabled]', __( 'Enable weight-based shipping', 'dango-system-utilities' ), $w['shipping_enabled'], false, __( 'Overrides shipping cost and label based on total cart weight brackets.', 'dango-system-utilities' ) );
        $this->multicheck_row(
            'dango_utilities_settings[woocommerce][shipping_methods]',
            __( 'Use the weight price for', 'dango-system-utilities' ),
            (string) $w['shipping_methods'],
            $this->shipping_method_choices(),
            __( 'Tick the delivery options whose price should come from the weight bands below. Options you leave unticked keep the price set in WooCommerce → Settings → Shipping.', 'dango-system-utilities' ),
            __( 'Each option shows the shipping zones that use it, so you can see which customers it affects.', 'dango-system-utilities' ),
            __( 'Weight pricing applies only where you want it; free shipping and pickup keep their own price.', 'dango-system-utilities' ),
            __( 'With nothing ticked, the weight bands are not used anywhere.', 'dango-system-utilities' ),
            __( 'Flat rate', 'dango-system-utilities' ),
            __( 'Flat rate', 'dango-system-utilities' )
        );
        $this->input_row(
            'dango_utilities_settings[woocommerce][shipping_currency_label]',
            __( 'Currency shown in the delivery label', 'dango-system-utilities' ),
            $w['shipping_currency_label'],
            'text',
            false,
            sprintf(
                /* translators: %s: the store currency symbol */
                __( 'Shown before the price in the label customers see, e.g. "Delivery (1.5kg): Rs. 400". Leave blank to use your store currency (%s).', 'dango-system-utilities' ),
                function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : ''
            )
        );
        echo '</tbody></table>';

        $this->render_shipping_bands( is_array( $w['shipping_bands'] ?? null ) ? $w['shipping_bands'] : array() );

        echo '<table class="form-table"><tbody>';
        $this->input_row( 'dango_utilities_settings[woocommerce][shipping_extra_per_kg]', __( 'Extra cost per additional kg', 'dango-system-utilities' ), $w['shipping_extra_per_kg'], 'number', false, __( 'Charged for every whole kg above the heaviest band. Set to 0 to cap shipping at top band price.', 'dango-system-utilities' ) );
        echo '</tbody></table></div>';

        echo '</div>'; // End dango-setting-card
    }

    /**
     * Render the repeatable weight-band table for weight-based shipping.
     */
    private function render_shipping_bands( array $bands ): void {
        if ( empty( $bands ) ) {
            $bands = array( array( 'max' => 0.5, 'cost' => 250 ), array( 'max' => 1.0, 'cost' => 400 ) );
        }

        echo '<p><strong>' . esc_html__( 'Weight bands', 'dango-system-utilities' ) . '</strong> ';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $this->help_tip( __( 'A cart is charged the cost of the first band whose "up to" weight it does not exceed. Add as many bands as you like; they are sorted by weight automatically when saved.', 'dango-system-utilities' ) );
        echo '</p>';
        echo '<p class="description">' . esc_html__( 'Example: a band "up to 0.5 kg → 250" charges 250 for any cart weighing 0.5 kg or less.', 'dango-system-utilities' ) . '</p>';

        echo '<table class="dango-bands-table" id="dango-shipping-bands"><thead><tr>';
        echo '<th>' . esc_html__( 'Up to weight (kg)', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Shipping cost', 'dango-system-utilities' ) . '</th>';
        echo '<th></th></tr></thead><tbody>';
        foreach ( $bands as $band ) {
            $this->shipping_band_row( (float) ( $band['max'] ?? 0 ), (float) ( $band['cost'] ?? 0 ) );
        }
        echo '</tbody></table>';
        echo '<p><button type="button" class="button" id="dango-add-band">+ ' . esc_html__( 'Add band', 'dango-system-utilities' ) . '</button></p>';

    }

    private function shipping_band_row( float $max, float $cost ): void {
        echo '<tr>';
        echo '<td><input type="number" step="0.01" min="0" name="dango_utilities_settings[woocommerce][shipping_bands][max][]" value="' . esc_attr( (string) $max ) . '"></td>';
        echo '<td><input type="number" step="0.01" min="0" name="dango_utilities_settings[woocommerce][shipping_bands][cost][]" value="' . esc_attr( (string) $cost ) . '"></td>';
        echo '<td><button type="button" class="button-link dango-band-remove" aria-label="' . esc_attr__( 'Remove band', 'dango-system-utilities' ) . '">&times;</button></td>';
        echo '</tr>';
    }

    private function settings_search( array $s ): void {
        $a = $s['search_analytics'];
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'search_analytics', __( 'Search Analytics & Keyword Intelligence', 'dango-system-utilities' ), false, __( 'Records visitor search queries in lightweight local tables to uncover customer demand trends, top searches, and 0-result missing product keywords.', 'dango-system-utilities' ) );
        echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=dango-utilities-search-report' ) ) . '">🔍 ' . esc_html__( 'Open Search Analytics & Insights Report', 'dango-system-utilities' ) . '</a></p>';
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[search_analytics][dashboard_widget_enabled]',
            __( 'Show Search Widget on WP Dashboard', 'dango-system-utilities' ),
            $a['dashboard_widget_enabled'],
            false,
            __( 'Adds a "System Utilities Search Analytics" panel to the main WordPress Dashboard showing top searches from the last 7 days.', 'dango-system-utilities' ),
            __( 'Renders a search trends summary widget on wp-admin dashboard.', 'dango-system-utilities' ),
            __( 'Instant insight into what visitors are searching for right from the home screen.', 'dango-system-utilities' ),
            __( 'Adds a widget to dashboard home screen.', 'dango-system-utilities' ),
            __( 'Disabled (Off)', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[search_analytics][ignore_admin_searches]',
            __( 'Do not log searches by administrators', 'dango-system-utilities' ),
            $a['ignore_admin_searches'],
            false,
            __( 'Skips recording searches performed while logged in as an administrator, so your own testing does not skew the data.', 'dango-system-utilities' ),
            __( 'Ignores search requests from users with manage_options capability.', 'dango-system-utilities' ),
            __( 'Keeps search metrics clean and representative of real visitor activity.', 'dango-system-utilities' ),
            __( 'Admin testing searches will not appear in the log.', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->multicheck_row(
            'dango_utilities_settings[search_analytics][ignore_roles]',
            __( 'Also ignore searches by these roles', 'dango-system-utilities' ),
            (string) ( $a['ignore_roles'] ?? '' ),
            $this->role_choices(),
            __( 'Signed-in users with a ticked role are not counted, for example your shop managers and editors.', 'dango-system-utilities' ),
            __( 'Checked against the roles of the signed-in visitor. Guests are always counted.', 'dango-system-utilities' ),
            __( 'Staff checking the catalogue do not inflate the demand you see.', 'dango-system-utilities' ),
            __( 'Do not tick Customer or Subscriber: their searches are the demand you want to see.', 'dango-system-utilities' ),
            __( 'None', 'dango-system-utilities' ),
            __( 'Shop Manager and Editor on a shop with staff', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[search_analytics][ignore_bots]',
            __( 'Do not log searches from bots and crawlers', 'dango-system-utilities' ),
            $a['ignore_bots'],
            false,
            __( 'Recommended. Search engines, SEO scanners, and scrapers hit search URLs constantly and are the most common reason search counts look far higher than real traffic.', 'dango-system-utilities' ),
            __( 'Detects bot user agents (Googlebot, Bing, Ahrefs, scrapers) and skips recording them.', 'dango-system-utilities' ),
            __( 'Filters out automated bot noise and prevents inflated search counts.', 'dango-system-utilities' ),
            __( 'None.', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[search_analytics][verbose_details]',
            __( 'Record extra request details', 'dango-system-utilities' ),
            $a['verbose_details'],
            false,
            __( 'Also stores visitor URL, IP address, user agent, and referrer with each recorded search.', 'dango-system-utilities' ),
            __( 'Logs full HTTP request headers alongside search queries.', 'dango-system-utilities' ),
            __( 'Useful for technical diagnostics and identifying malicious scrapers.', 'dango-system-utilities' ),
            __( 'Increases database row size; IP addresses are personal data in some jurisdictions.', 'dango-system-utilities' ),
            __( 'Disabled (Off)', 'dango-system-utilities' ),
            __( 'Disabled unless investigating scrapers', 'dango-system-utilities' )
        );
        $this->select_row(
            'dango_utilities_settings[search_analytics][view_capability]',
            __( 'Who can view search reports', 'dango-system-utilities' ),
            $a['view_capability'],
            array(
                'manage_options'    => __( 'Administrators only (manage_options — Recommended)', 'dango-system-utilities' ),
                'edit_others_posts' => __( 'Editors and Administrators (edit_others_posts)', 'dango-system-utilities' ),
                'publish_posts'     => __( 'Authors, Editors, and Administrators (publish_posts)', 'dango-system-utilities' ),
            ),
            false,
            __( 'WordPress capability required to view the search analytics report.', 'dango-system-utilities' )
        );
        $this->textarea_row( 'dango_utilities_settings[search_analytics][filter_words]', __( 'Ignore searches containing these words', 'dango-system-utilities' ), $a['filter_words'], false, __( 'Searches containing any of these words are not recorded. Separate words with spaces.', 'dango-system-utilities' ) );
        $this->input_row(
            'dango_utilities_settings[search_analytics][min_term_length]',
            __( 'Minimum search term length', 'dango-system-utilities' ),
            $a['min_term_length'] ?? 2,
            'number',
            false,
            __( 'Shorter terms are ignored. Set to 0 to record every term.', 'dango-system-utilities' ),
            __( 'Type-ahead search boxes fire a request per keystroke, so one-and two-letter fragments are usually partial words rather than searches anyone made.', 'dango-system-utilities' ),
            __( 'Keeps the report focused on real intent and keeps the counts honest.', 'dango-system-utilities' ),
            __( 'A genuine one-letter search (a size or model name) would not be recorded.', 'dango-system-utilities' ),
            __( 'Not applicable', 'dango-system-utilities' ),
            __( '2 characters', 'dango-system-utilities' )
        );
        $this->input_row( 'dango_utilities_settings[search_analytics][summary_retention_days]', __( 'Keep daily summaries for (days)', 'dango-system-utilities' ), $a['summary_retention_days'], 'number', false, __( 'Aggregated per-day search counts older than this are pruned by weekly maintenance.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[search_analytics][recent_retention_days]', __( 'Keep individual searches for (days)', 'dango-system-utilities' ), $a['recent_retention_days'], 'number', false, __( 'Individual timestamped search rows older than this are pruned.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[search_analytics][recent_history_limit]', __( 'Maximum individual searches to keep', 'dango-system-utilities' ), $a['recent_history_limit'], 'number', false, __( 'Hard cap on stored individual search rows; oldest rows are pruned once exceeded.', 'dango-system-utilities' ) );
        echo '</tbody></table></div>';
    }

    private function settings_purge( array $s ): void {
        echo '<div class="dango-setting-card">';
        $this->module_section_header( 'data_purging', __( 'Plugin Data Maintenance & Purging', 'dango-system-utilities' ), false, __( 'Controls how long System Utilities retains its own recorded data before pruning it. Only this plugin\'s tables are ever touched.', 'dango-system-utilities' ) );
        echo '<table class="form-table"><tbody>';
        $this->checkbox_row(
            'dango_utilities_settings[data_purging][delete_settings_on_uninstall]',
            __( 'Delete System Utilities data on uninstall', 'dango-system-utilities' ),
            $s['data_purging']['delete_settings_on_uninstall'],
            false,
            __( 'Off by default. When on, removing the plugin also deletes its database tables and settings instead of preserving them.', 'dango-system-utilities' ),
            __( 'Completely drops plugin tables upon deletion.', 'dango-system-utilities' ),
            __( 'Leaves zero database footprints when you uninstall the plugin.', 'dango-system-utilities' ),
            __( 'If you ever reinstall, previous settings and search history cannot be recovered.', 'dango-system-utilities' ),
            __( 'Disabled (Preserves data)', 'dango-system-utilities' ),
            __( 'Disabled unless permanently removing the plugin', 'dango-system-utilities' )
        );
        $this->checkbox_row(
            'dango_utilities_settings[data_purging][auto_maintenance_enabled]',
            __( 'Run weekly automatic maintenance', 'dango-system-utilities' ),
            $s['data_purging']['auto_maintenance_enabled'],
            false,
            __( 'Once a week, prune the plugin\'s aged data (search logs and Pro activity logs) so the database stays lean. Never touches WordPress core or WooCommerce data.', 'dango-system-utilities' ),
            __( 'Executes weekly background garbage collection for System Utilities tables.', 'dango-system-utilities' ),
            __( 'Ensures database never accumulates excess logging rows over time.', 'dango-system-utilities' ),
            __( 'None.', 'dango-system-utilities' ),
            __( 'Enabled (Weekly maintenance active)', 'dango-system-utilities' ),
            __( 'Enabled (Checked)', 'dango-system-utilities' )
        );
        if ( $this->has_module( 'pro_login_log' ) || $this->has_module( 'pro_uptime' ) ) {
            $this->input_row( 'dango_utilities_settings[data_purging][pro_log_retention_days]', __( 'Keep Pro activity logs for (days)', 'dango-system-utilities' ), $s['data_purging']['pro_log_retention_days'], 'number', false, __( 'Uptime checks, slow-query records, and sent-email logs older than this are pruned.', 'dango-system-utilities' ) );
        }
        echo '</tbody></table></div>';
    }

    private function settings_extra_tools( array $s ): void {
        $e = $s['extra_tools'];
        echo '<div class="dango-setting-card">';
        echo '<div class="dango-card-header"><h3 class="dango-card-title">🧰 ' . esc_html__( 'Extra Lightweight Standalone Tools', 'dango-system-utilities' ) . '</h3></div>';
        echo '<p class="dango-card-desc">' . esc_html__( 'Modular standalone tools. Each is independent — turn on only what you need. Their individual options appear below.', 'dango-system-utilities' ) . '</p>';
        echo '<table class="form-table"><tbody>';

        foreach ( array(
            'admin_notice_manager_enabled' => array(
                __( 'Admin notice manager', 'dango-system-utilities' ),
                __( 'Hides the pile-up of plugin banners and upgrade nags at the top of your admin screens.', 'dango-system-utilities' ),
                __( 'Use Scope option below to hide notices on System Utilities screens or across wp-admin.', 'dango-system-utilities' ),
            ),
            'login_security_enabled' => array(
                __( 'Failed login email alerts', 'dango-system-utilities' ),
                __( 'Emails you when someone repeatedly fails to log in, alerting you to brute-force attempts.', 'dango-system-utilities' ),
                __( 'Notifies you after 3 failed login attempts from an IP.', 'dango-system-utilities' ),
            ),
            'admin_alerts_enabled' => array(
                __( 'Administrator alerts', 'dango-system-utilities' ),
                __( 'Emails you when someone becomes an administrator, and when an administrator signs in from an address this site has not seen for them.', 'dango-system-utilities' ),
                __( 'The first sign-in after you switch this on only learns the address. Home connections change address now and then, so an occasional alert for yourself is normal. Addresses are stored as hashes.', 'dango-system-utilities' ),
            ),
            'maintenance_mode_enabled' => array(
                __( 'Maintenance mode', 'dango-system-utilities' ),
                __( 'Shows visitors a lightweight 503 maintenance message while you work. Logged-in admins still see the site.', 'dango-system-utilities' ),
                __( 'Remember to turn off when finished so visitors and search engines see the live site.', 'dango-system-utilities' ),
            ),
            'inventory_export_enabled' => array(
                __( 'Plugin/theme inventory export', 'dango-system-utilities' ),
                __( 'Downloads a CSV of every installed plugin and theme with version and status for audits.', 'dango-system-utilities' ),
                __( 'Adds an export button to the Tools tab.', 'dango-system-utilities' ),
            ),
            'safe_headers_enabled' => array(
                __( 'Safe browser security headers', 'dango-system-utilities' ),
                __( 'Adds standard security headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy) to reduce clickjacking risks.', 'dango-system-utilities' ),
                __( 'Conservative headers that are safe for all sites.', 'dango-system-utilities' ),
            ),
            'email_log_enabled' => array(
                __( 'Email log lite', 'dango-system-utilities' ),
                __( 'Keeps a lightweight log of recent emails your site sent to confirm order or reset emails.', 'dango-system-utilities' ),
                __( 'Stores recent outgoing emails capped by the limit below.', 'dango-system-utilities' ),
            ),
        ) as $key => $meta ) {
            list( $label, $description, $help ) = $meta;
            $this->checkbox_row( 'dango_utilities_settings[extra_tools][' . $key . ']', $label, $e[ $key ], false, $description, $help );
        }
        echo '</tbody></table>';

        echo '<h4 style="margin-top:20px;">⚙️ ' . esc_html__( 'Tool Options', 'dango-system-utilities' ) . '</h4><table class="form-table"><tbody>';
        $this->select_row( 'dango_utilities_settings[extra_tools][admin_notice_scope]', __( 'Admin notice scope', 'dango-system-utilities' ), $e['admin_notice_scope'] ?? 'dango', array(
            'dango' => __( 'DANGO System Utilities screens only (Recommended)', 'dango-system-utilities' ),
            'all'   => __( 'Site-wide (all admin pages)', 'dango-system-utilities' ),
        ), false, __( 'Where the notice manager is allowed to hide notices.', 'dango-system-utilities' ) );
        $this->textarea_row( 'dango_utilities_settings[extra_tools][admin_notice_selectors]', __( 'Notice CSS selectors to hide', 'dango-system-utilities' ), $e['admin_notice_selectors'], false, __( 'Optional. One CSS selector per line, e.g. .my-plugin-upsell.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[extra_tools][failed_login_alert_email]', __( 'Alert email', 'dango-system-utilities' ), $e['failed_login_alert_email'], 'email', false, __( 'Where failed-login and administrator alerts are sent. Defaults to admin email.', 'dango-system-utilities' ) );
        $this->textarea_row( 'dango_utilities_settings[extra_tools][maintenance_message]', __( 'Maintenance message', 'dango-system-utilities' ), $e['maintenance_message'], false, __( 'The text visitors see while maintenance mode is active.', 'dango-system-utilities' ) );
        $this->input_row( 'dango_utilities_settings[extra_tools][email_log_limit]', __( 'Email log limit', 'dango-system-utilities' ), $e['email_log_limit'], 'number', false, __( 'How many recent email attempts to keep.', 'dango-system-utilities' ) );
        echo '</tbody></table></div>';
    }

    // -------------------------------------------------------------------------
    // Helper: Module section headers & form rows
    // -------------------------------------------------------------------------

    /**
     * Render a module's card header with its on/off toggle.
     *
     * Every section this renders belongs to a module that is installed, so
     * there is no locked or read-only variant: what is on screen can always be
     * switched on and used.
     */
    private function module_section_header( string $module_key, string $label, bool $is_new = false, string $description = '', bool $recommended = false ): void {
        $enabled = $this->settings->is_module_enabled( $module_key );
        $badge   = $is_new ? ' <span class="dango-badge-new">' . esc_html__( 'New', 'dango-system-utilities' ) . '</span>' : '';

        // A module worth switching on for almost every site says so, rather
        // than leaving the reader to work it out from a paragraph of prose.
        if ( $recommended ) {
            $badge .= ' <span class="dango-badge-rec" title="' . esc_attr__( 'Worth switching on for most sites.', 'dango-system-utilities' ) . '">' . esc_html__( 'Recommended', 'dango-system-utilities' ) . '</span>';
        }

        echo '<div class="dango-card-header">';
        echo '<div class="dango-card-header-left">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<h3 class="dango-card-title">' . esc_html( $label ) . $badge . '</h3>';
        echo ' <span class="' . ( $enabled ? 'dango-on' : 'dango-off' ) . '">' . ( $enabled ? esc_html__( 'Active', 'dango-system-utilities' ) : esc_html__( 'Disabled', 'dango-system-utilities' ) ) . '</span>';
        echo '</div>';

        $name                        = 'dango_utilities_settings[modules][' . $module_key . ']';
        $this->rendered_checkboxes[] = $name;
        echo '<label class="dango-toggle"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $enabled, true, false ) . ' /> <span>' . esc_html__( 'Enable Module', 'dango-system-utilities' ) . '</span></label>';
        echo '</div>';

        if ( '' !== $description ) {
            echo '<p class="dango-card-desc">' . esc_html( $description ) . '</p>';
        }
    }

    private function description_html( string $description ): string {
        return '' === $description ? '' : '<p class="description">' . esc_html( $description ) . '</p>';
    }

    /**
     * Return a small "?" help icon with an accessible hover/focus popup bubble.
     */
    private function help_tip( string $text, string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): string {
        if ( '' === $text && '' === $pros && '' === $cons && '' === $default && '' === $recommended ) {
            return '';
        }

        static $n = 0;
        $id     = 'dango-help-' . ( ++$n );
        $bubble = '<span class="dango-help-bubble" role="tooltip" id="' . esc_attr( $id ) . '">';
        if ( '' !== $text ) {
            $bubble .= '<span class="dango-help-desc">' . esc_html( $text ) . '</span>';
        }
        if ( '' !== $default ) {
            $bubble .= '<span class="dango-help-item dango-help-default"><strong>⚙️ ' . esc_html__( 'Core Default:', 'dango-system-utilities' ) . '</strong> ' . esc_html( $default ) . '</span>';
        }
        if ( '' !== $recommended ) {
            $bubble .= '<span class="dango-help-item dango-help-rec"><strong>💡 ' . esc_html__( 'Recommended:', 'dango-system-utilities' ) . '</strong> ' . esc_html( $recommended ) . '</span>';
        }
        if ( '' !== $pros ) {
            $bubble .= '<span class="dango-help-item dango-help-pros"><strong>✅ ' . esc_html__( 'Pros:', 'dango-system-utilities' ) . '</strong> ' . esc_html( $pros ) . '</span>';
        }
        if ( '' !== $cons ) {
            $bubble .= '<span class="dango-help-item dango-help-cons"><strong>⚠️ ' . esc_html__( 'Considerations:', 'dango-system-utilities' ) . '</strong> ' . esc_html( $cons ) . '</span>';
        }
        $bubble .= '</span>';

        // A focusable control: a button role and a name, with the bubble as its
        // description (role="note" on a focusable element, and an empty
        // aria-label whenever only pros/cons were given, read as nothing).
        return '<span class="dango-help" tabindex="0" role="button" aria-label="' . esc_attr__( 'More about this setting', 'dango-system-utilities' ) . '" aria-describedby="' . esc_attr( $id ) . '">?' . $bubble . '</span>';
    }

    private function label_with_help( string $label, string $help, string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): string {
        return esc_html( $label ) . $this->help_tip( $help, $pros, $cons, $default, $recommended );
    }

    public function checkbox_row( string $name, string $label, bool $checked, bool $requires_addon = false, string $description = '', string $help = '', string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): void {
        if ( $requires_addon ) {
            return;
        }

        $this->rendered_checkboxes[] = $name;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row">' . $this->label_with_help( $label, $help, $pros, $cons, $default, $recommended ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '> ' . esc_html__( 'Enabled', 'dango-system-utilities' ) . '</label>' . $this->description_html( $description ) . '</td></tr>';
    }

    public function input_row( string $name, string $label, $value, string $type = 'text', bool $requires_addon = false, string $description = '', string $help = '', string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): void {
        if ( $requires_addon ) {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row">' . $this->label_with_help( $label, $help, $pros, $cons, $default, $recommended ) . '</th><td><input class="regular-text" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . ( 'number' === $type ? ' step="any"' : '' ) . ( 'password' === $type ? ' autocomplete="new-password"' : '' ) . '>' . $this->description_html( $description ) . '</td></tr>';
    }

    public function textarea_row( string $name, string $label, string $value, bool $requires_addon = false, string $description = '', string $help = '', string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): void {
        if ( $requires_addon ) {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row">' . $this->label_with_help( $label, $help, $pros, $cons, $default, $recommended ) . '</th><td><textarea class="large-text" rows="3" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>' . $this->description_html( $description ) . '</td></tr>';
    }

    private function color_row( string $name, string $label, string $value, bool $requires_addon = false, string $description = '' ): void {
        if ( $requires_addon ) {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row"><label>' . esc_html( $label ) . '</label></th><td><input class="regular-text color-field" type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">' . $this->description_html( $description ) . '</td></tr>';
    }

    /**
     * A set of checkboxes for a value that is stored as a comma-separated list
     * of keys — roles, post types, capabilities.
     *
     * Typing "administrator, shop_manager" into a text box asks the reader to
     * know WordPress's internal role slugs, spell them correctly, and find out
     * the hard way (by being locked out, in the 2FA case) when they do not.
     * The list of valid values is something the site already knows, so it is
     * offered rather than demanded.
     *
     * The stored format stays a comma-separated string, so anything already
     * reading these settings — including an older add-on build — keeps working.
     *
     * @param string                $current_csv Stored comma-separated value.
     * @param array<string, string> $choices     key => human label.
     */
    public function multicheck_row( string $name, string $label, string $current_csv, array $choices, string $description = '', string $help = '', string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): void {
        // Registering the parent name means "nothing ticked" is saved as an
        // empty list instead of silently keeping the previous value — the same
        // trick the plain checkbox rows use.
        $this->rendered_checkboxes[] = $name;

        $selected = array_filter( array_map( 'trim', explode( ',', $current_csv ) ) );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row">' . $this->label_with_help( $label, $help, $pros, $cons, $default, $recommended ) . '</th><td>';

        if ( empty( $choices ) ) {
            echo '<p class="description">' . esc_html__( 'Nothing available to choose from.', 'dango-system-utilities' ) . '</p>';
        } else {
            echo '<div class="dango-multicheck">';
            foreach ( $choices as $key => $text ) {
                $key = (string) $key;
                echo '<label class="dango-multicheck-item">';
                echo '<input type="checkbox" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="1" ' . checked( in_array( $key, $selected, true ), true, false ) . '>';
                echo '<span class="dango-multicheck-label">' . esc_html( $text ) . '</span>';
                echo '<code>' . esc_html( $key ) . '</code>';
                echo '</label>';
            }
            echo '</div>';

            // Values saved before this control existed can name something that
            // no longer exists on the site. Silently dropping them from the UI
            // would make the setting look wrong; saying so lets it be fixed.
            $orphans = array_diff( $selected, array_map( 'strval', array_keys( $choices ) ) );
            if ( ! empty( $orphans ) ) {
                echo '<p class="description dango-orphan-note">' . esc_html(
                    sprintf(
                        /* translators: %s: comma-separated list of stored values that no longer exist */
                        __( 'Also saved, but no longer present on this site: %s. Saving this form removes them.', 'dango-system-utilities' ),
                        implode( ', ', $orphans )
                    )
                ) . '</p>';
            }
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $this->description_html( $description ) . '</td></tr>';
    }

    /**
     * The store's delivery options as method type => "Flat rate — used in:
     * Pakistan, Lahore". The weight price matches on the method type, so one
     * tick covers every zone that offers that option.
     */
    private function shipping_method_choices(): array {
        if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Shipping_Zones' ) ) {
            return array();
        }
        $used    = array();
        $zones   = WC_Shipping_Zones::get_zones();
        $zones[] = array(
            'zone_name'        => __( 'Locations not covered by your other zones', 'dango-system-utilities' ),
            'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods(),
        );
        foreach ( $zones as $zone ) {
            foreach ( (array) ( $zone['shipping_methods'] ?? array() ) as $method ) {
                if ( is_object( $method ) && isset( $method->id ) && 'yes' === ( $method->enabled ?? 'yes' ) ) {
                    $used[ $method->id ][] = (string) $zone['zone_name'];
                }
            }
        }
        $choices = array();
        foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
            $title = wp_strip_all_tags( (string) $method->get_method_title() );
            $title = '' !== $title ? $title : (string) $id;
            $choices[ $id ] = isset( $used[ $id ] )
                /* translators: 1: shipping method, 2: list of shipping zones */
                ? sprintf( __( '%1$s — used in: %2$s', 'dango-system-utilities' ), $title, implode( ', ', array_unique( $used[ $id ] ) ) )
                /* translators: %s: shipping method */
                : sprintf( __( '%s — not used in any zone yet', 'dango-system-utilities' ), $title );
        }
        return $choices;
    }

    /** Every role registered on this site, as key => display name. */
    private function role_choices(): array {
        if ( ! function_exists( 'wp_roles' ) ) {
            return array();
        }

        $names = wp_roles()->get_names();

        return is_array( $names ) ? array_map( 'translate_user_role', $names ) : array();
    }

    /** Public post types, plus any already-selected non-public ones. */
    private function post_type_choices(): array {
        $choices = array();

        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
            if ( 'attachment' === $type->name ) {
                continue;
            }
            $choices[ $type->name ] = $type->labels->name ?? $type->name;
        }

        return $choices;
    }

    public function select_row( string $name, string $label, string $value, array $options, bool $requires_addon = false, string $description = '', string $help = '', string $pros = '', string $cons = '', string $default = '', string $recommended = '' ): void {
        if ( $requires_addon ) {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<tr><th scope="row">' . $this->label_with_help( $label, $help, $pros, $cons, $default, $recommended ) . '</th><td><select name="' . esc_attr( $name ) . '">';
        foreach ( $options as $val => $text ) {
            echo '<option value="' . esc_attr( (string) $val ) . '" ' . selected( $value, $val, false ) . '>' . esc_html( $text ) . '</option>';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</select>' . $this->description_html( $description ) . '</td></tr>';
    }

    // -------------------------------------------------------------------------
    // Upgrade tab
    // -------------------------------------------------------------------------

    /**
     * A short, factual note about the separate add-on plugin.
     *
     * Nothing in this plugin is withheld or limited by the add-on's absence:
     * every module shipped here is complete and works on its own. This tab
     * exists only so people know the add-on exists and where to get it.
     */
    /**
     * The "Add-ons" tab: a plain description of the separate paid plugin.
     *
     * This is the ONLY place in this plugin that mentions what the add-on
     * offers, and it says so in words and a comparison table — there is no
     * setting, field, provider option, or disabled control for any of it
     * anywhere in this plugin. Nothing here is withheld: every module listed in
     * the "Included" column is complete and works with no add-on installed.
     *
     * Keep it that way. See the compliance notes in CLAUDE.md before adding any
     * add-on reference to a settings screen.
     */
    private function render_upgrade_tab(): void {
        echo '<div class="dango-addon-box">';
        echo '<h2>' . esc_html__( 'DANGO System Utilities Pro (separate add-on)', 'dango-system-utilities' ) . '</h2>';
        echo '<p>' . esc_html__( 'Pro is a separate, commercially licensed plugin from DANGO. It is not required, is not bundled here, and this plugin is fully functional without it. Installing it adds modules of its own and extends a few of the ones you already have; removing it leaves everything here working exactly as before.', 'dango-system-utilities' ) . '</p>';
        echo '</div>';

        $this->render_feature_comparison();

        echo '<p style="margin-top:18px;">';
        echo '<a class="button button-secondary" href="https://solutions.dango.pk/software/dango-utilities" target="_blank" rel="noopener">' . esc_html__( 'Read more at solutions.dango.pk', 'dango-system-utilities' ) . '</a>';
        echo '</p>';
    }

    /**
     * Feature comparison between this plugin and the separate add-on.
     *
     * Every row is descriptive text only. Rows ticked in both columns are part
     * of this plugin and stay available whether or not the add-on is present.
     */
    private function render_feature_comparison(): void {
        $groups = $this->feature_comparison_rows();

        // A plain count first, so the table reads as "this much is already
        // yours, and this much more exists" rather than as a list to scan for
        // what is missing.
        $here  = 0;
        $extra = 0;
        foreach ( $groups as $rows ) {
            foreach ( $rows as $row ) {
                if ( $row[1] ) {
                    ++$here;
                } else {
                    ++$extra;
                }
            }
        }

        echo '<div class="dango-compare-summary">';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $here ) ) . '</strong><span>' . esc_html__( 'features included in this plugin, free', 'dango-system-utilities' ) . '</span></div>';
        echo '<div class="dango-stat-card"><strong>' . esc_html( number_format_i18n( $extra ) ) . '</strong><span>' . esc_html__( 'more that the add-on provides', 'dango-system-utilities' ) . '</span></div>';
        echo '</div>';

        echo '<table class="dango-compare">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'Feature', 'dango-system-utilities' ) . '</th>';
        echo '<th class="dango-compare-col">' . esc_html__( 'Included here', 'dango-system-utilities' ) . '</th>';
        echo '<th class="dango-compare-col">' . esc_html__( 'With the add-on', 'dango-system-utilities' ) . '</th>';
        echo '</tr></thead><tbody>';

        $yes = '<span class="dango-yes" aria-hidden="true">&#10003;</span><span class="screen-reader-text">' . esc_html__( 'Yes', 'dango-system-utilities' ) . '</span>';
        $no  = '<span class="dango-no" aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No', 'dango-system-utilities' ) . '</span>';

        foreach ( $groups as $group => $rows ) {
            $group_here = count( array_filter( array_column( $rows, 1 ) ) );
            echo '<tr class="dango-compare-group"><td>' . esc_html( $group ) . '</td>';
            echo '<td class="dango-compare-count">' . esc_html( number_format_i18n( $group_here ) ) . '</td>';
            echo '<td class="dango-compare-count">' . esc_html( number_format_i18n( count( $rows ) ) ) . '</td></tr>';

            foreach ( $rows as $row ) {
                list( $label, $in_free ) = $row;

                echo '<tr' . ( $in_free ? '' : ' class="dango-compare-addon"' ) . '>';
                echo '<td>' . esc_html( $label ) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<td class="dango-compare-mark">' . ( $in_free ? $yes : $no ) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<td class="dango-compare-mark">' . $yes . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';

        echo '<p class="description">' . esc_html__( 'The add-on requires this plugin, so everything in the first column remains available alongside it.', 'dango-system-utilities' ) . '</p>';
    }

    /**
     * Comparison rows, grouped by area. Second value is whether this plugin
     * provides it on its own.
     *
     * @return array<string, array<int, array{0:string,1:bool}>>
     */
    private function feature_comparison_rows(): array {
        return array(
            __( 'Performance', 'dango-system-utilities' ) => array(
                array( __( 'Heartbeat API throttling and post revision limits', 'dango-system-utilities' ), true ),
                array( __( 'Remove asset query strings, disable core emoji and oEmbed scripts', 'dango-system-utilities' ), true ),
                array( __( 'Remove jQuery Migrate on the front end, and Dashicons for logged-out visitors', 'dango-system-utilities' ), true ),
                array( __( 'Scheduled cache warm-up', 'dango-system-utilities' ), false ),
                array( __( 'Slow query log', 'dango-system-utilities' ), false ),
            ),
            __( 'Security', 'dango-system-utilities' ) => array(
                array( __( 'Cloudflare Turnstile CAPTCHA on login, registration, lost password and comments', 'dango-system-utilities' ), true ),
                array( __( 'Hardening switches: disable XML-RPC, the file editor, and version fingerprints', 'dango-system-utilities' ), true ),
                array( __( 'Disable pingbacks and trackbacks, including outbound self-pings', 'dango-system-utilities' ), true ),
                array( __( 'Disable application passwords, the API login route that skips the login form', 'dango-system-utilities' ), true ),
                array( __( 'Email alerts when someone becomes an administrator, or an administrator signs in from a new address', 'dango-system-utilities' ), true ),
                array( __( 'Google reCAPTCHA v3 as an alternative CAPTCHA provider, with a score threshold', 'dango-system-utilities' ), false ),
                array( __( 'CAPTCHA on the WooCommerce account and checkout forms, including the Block checkout', 'dango-system-utilities' ), false ),
                array( __( 'CAPTCHA IP allowlist, with address ranges for office networks', 'dango-system-utilities' ), false ),
                array( __( 'Login attempt limiting, with an IP allowlist, and password policy enforcement', 'dango-system-utilities' ), false ),
                array( __( 'Two-factor sign-in by emailed code or authenticator app (QR setup, backup codes)', 'dango-system-utilities' ), false ),
                array( __( 'File integrity monitoring', 'dango-system-utilities' ), false ),
                array( __( 'REST API rate limiting and IP filtering', 'dango-system-utilities' ), false ),
                array( __( 'Login activity log', 'dango-system-utilities' ), false ),
                array( __( 'Admin activity log: plugins, themes, users, roles, content and settings changes, with CSV export', 'dango-system-utilities' ), false ),
                array( __( 'Sanitised SVG uploads', 'dango-system-utilities' ), false ),
            ),
            __( 'WooCommerce', 'dango-system-utilities' ) => array(
                array( __( 'Password policy rules and presets', 'dango-system-utilities' ), true ),
                array( __( 'International phone sanitisation and E.164 validation', 'dango-system-utilities' ), true ),
                array( __( 'Auto-updating cart, empty cart button, terms pre-checked', 'dango-system-utilities' ), true ),
                array( __( 'Auto-complete virtual and downloadable orders', 'dango-system-utilities' ), true ),
                array( __( 'Weight-based shipping bands', 'dango-system-utilities' ), true ),
                array( __( 'Trashed order email alerts', 'dango-system-utilities' ), true ),
                array( __( 'Customer page link on each order in the orders list', 'dango-system-utilities' ), true ),
                array( __( 'Order analytics: revenue, pipeline, rejection rate, AOV, top products', 'dango-system-utilities' ), true ),
                array( __( 'Channel performance: orders received vs delivered per traffic source, with completion rate and realized revenue', 'dango-system-utilities' ), true ),
                array( __( 'Plain-English traffic source names, with the value WooCommerce recorded shown alongside', 'dango-system-utilities' ), true ),
                array( __( 'Paid advertising separated from free traffic out of the same source, read from the campaign medium', 'dango-system-utilities' ), true ),
                array( __( 'City performance: orders received vs delivered per destination city', 'dango-system-utilities' ), true ),
                array( __( 'Channel by city: which traffic sources actually convert in which cities', 'dango-system-utilities' ), false ),
                array( __( 'Channel by device: which traffic sources convert on phones, tablets and computers', 'dango-system-utilities' ), false ),
                array( __( 'Month-to-date pacing against the past three months', 'dango-system-utilities' ), false ),
                array( __( 'Payment gateway performance, peak-hour heatmap, CSV export', 'dango-system-utilities' ), false ),
                array( __( 'Tax-year sales summary: sales, refunds, discounts, delivery charges, tax and payment methods for a financial year, with CSV', 'dango-system-utilities' ), false ),
                array( __( 'Advance payment on cash-on-delivery orders: the customer pays part online before dispatch, for every order or only riskier ones', 'dango-system-utilities' ), false ),
                array( __( 'Order calls: a phone-verification queue for cash-on-delivery orders, shared by your team, with call agents who see only the queue', 'dango-system-utilities' ), false ),
                array( __( 'Call results on the orders list and on each order: confirmed, no answer, call back, rejected, who called and when, with one-tap call and WhatsApp buttons', 'dango-system-utilities' ), false ),
                array( __( 'Order calls screen: items, delivery address and payment status on every call, and a manager approves cancelling orders nobody could reach', 'dango-system-utilities' ), false ),
                array( __( 'Payment reminder calls: bank-transfer orders confirmed on the phone come back to the queue until the payment arrives', 'dango-system-utilities' ), false ),
                array( __( 'Record payments received outside the website (bank, JazzCash, Easypaisa) with the slip: part, full or extra amounts, duplicate-reference warning', 'dango-system-utilities' ), false ),
                array( __( 'Abandoned cart recovery emails, on the classic and the Block checkout, with a one-click "no more reminders" link', 'dango-system-utilities' ), false ),
                array( __( 'Order origin and quick stats dashboard widgets', 'dango-system-utilities' ), false ),
            ),
            __( 'Content and media', 'dango-system-utilities' ) => array(
                array( __( 'Search analytics: top searches, zero-result keywords, any date range, CSV export', 'dango-system-utilities' ), true ),
                array( __( 'Re-check zero-result searches against your catalogue as it is today', 'dango-system-utilities' ), true ),
                array( __( 'Search Meter one-click import', 'dango-system-utilities' ), true ),
                array( __( 'Frontend posting: chosen customers write blog articles from the site or their My Account area, you approve each one in Posts', 'dango-system-utilities' ), true ),
                array( __( 'Maintenance mode', 'dango-system-utilities' ), true ),
                array( __( 'Custom maintenance page with countdown and IP bypass', 'dango-system-utilities' ), false ),
                array( __( 'Post and page cloner', 'dango-system-utilities' ), false ),
                array( __( 'Redirect manager', 'dango-system-utilities' ), false ),
                array( __( 'Broken link scanner for links to other sites and to your own pages, with a live progress bar, one-click re-check and email or Telegram alerts', 'dango-system-utilities' ), false ),
                array( __( 'Automatic WebP image conversion', 'dango-system-utilities' ), false ),
                array( __( 'Media library analyzer', 'dango-system-utilities' ), false ),
                array( __( 'Product image cleanup and quarantine', 'dango-system-utilities' ), false ),
            ),
            __( 'Tools and diagnostics', 'dango-system-utilities' ) => array(
                array( __( 'Diagnostics, benchmarks, autoloaded options, database table inspector and WooCommerce order-sync status', 'dango-system-utilities' ), true ),
                array( __( 'Cron manager: inspect, run, pause and delete scheduled events', 'dango-system-utilities' ), true ),
                array( __( 'Background jobs panel: what each job did last, when it runs next, and a button to run it now', 'dango-system-utilities' ), true ),
                array( __( 'Run scans, cache warm-up, database cleanup, uptime checks and reports on demand from that panel', 'dango-system-utilities' ), false ),
                array( __( 'Plugin-only data purging and weekly maintenance', 'dango-system-utilities' ), true ),
                array( __( 'Settings backup and one-click site clone', 'dango-system-utilities' ), true ),
                array( __( 'Quick-start presets for an online store, a blog or a security-first site', 'dango-system-utilities' ), true ),
                array( __( 'Recommended-settings checklist, applied in one click', 'dango-system-utilities' ), true ),
                array( __( 'Plugin and theme inventory CSV export', 'dango-system-utilities' ), true ),
                array( __( 'Email attempt log', 'dango-system-utilities' ), true ),
                array( __( 'Full email log with SMTP fallback, delivery status and one-click resend of failed emails', 'dango-system-utilities' ), false ),
                array( __( 'Scheduled database cleanup, with optional table optimisation where it gives space back', 'dango-system-utilities' ), false ),
                array( __( 'Uptime monitoring with email, Slack and Telegram alerts', 'dango-system-utilities' ), false ),
                array( __( 'Live health dashboard', 'dango-system-utilities' ), false ),
                array( __( 'Plugin and theme update rollback', 'dango-system-utilities' ), false ),
                array( __( 'Scheduled email reports', 'dango-system-utilities' ), false ),
            ),
            __( 'Integrations', 'dango-system-utilities' ) => array(
                array( __( 'Telegram bot push notifications', 'dango-system-utilities' ), false ),
                array( __( 'One-click WhatsApp direct chat on orders and products', 'dango-system-utilities' ), false ),
                array( __( 'Discord channel notifications', 'dango-system-utilities' ), false ),
                array( __( 'Cloudflare edge cache auto-purge', 'dango-system-utilities' ), false ),
                array( __( 'Google Analytics 4 server-side events', 'dango-system-utilities' ), false ),
                array( __( 'Stripe webhook endpoint with signature checks and an event log', 'dango-system-utilities' ), false ),
                array( __( 'Zapier webhooks', 'dango-system-utilities' ), false ),
                array( __( 'Browser web push notifications', 'dango-system-utilities' ), false ),
                array( __( 'GDPR cookie consent banner', 'dango-system-utilities' ), false ),
                array( __( 'Manual registration approval', 'dango-system-utilities' ), false ),
            ),
        );
    }

    private function render_settings_backup_card(): void {
        $export_url = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_export_settings_json' ), 'dango_utilities_export_settings_json' );
        $import_url = admin_url( 'admin-post.php' );

        echo '<div class="dango-setting-card" style="margin-top: 25px;">';
        echo '<div class="dango-card-header"><h3 class="dango-card-title">📦 ' . esc_html__( 'Settings Backup & 1-Click Site Clone (JSON)', 'dango-system-utilities' ) . '</h3></div>';
        echo '<p class="dango-card-desc">' . esc_html__( 'Export your complete System Utilities configuration to a portable JSON backup file, or import and restore settings from another WordPress site in 1 click.', 'dango-system-utilities' ) . '</p>';

        echo '<div style="display:flex;flex-wrap:wrap;gap:20px;margin-top:15px;align-items:flex-start;">';

        // Export side
        echo '<div style="flex:1;min-width:250px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:16px;">';
        echo '<h4 style="margin-top:0;">' . esc_html__( '📥 Export Settings Backup', 'dango-system-utilities' ) . '</h4>';
        echo '<p style="font-size:13px;color:#64748b;">' . esc_html__( 'Downloads all active settings, security policies, and module configurations as a .json backup file.', 'dango-system-utilities' ) . '</p>';
        echo '<a class="button button-primary" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export Settings JSON', 'dango-system-utilities' ) . '</a>';
        echo '</div>';

        // Import side
        echo '<div style="flex:1;min-width:250px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:16px;">';
        echo '<h4 style="margin-top:0;">' . esc_html__( '📤 Import & Restore Settings', 'dango-system-utilities' ) . '</h4>';
        echo '<p style="font-size:13px;color:#64748b;">' . esc_html__( 'Upload a valid System Utilities .json file. Settings are validated and applied instantly.', 'dango-system-utilities' ) . '</p>';
        echo '<form method="post" action="' . esc_url( $import_url ) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action" value="dango_utilities_import_settings_json">';
        wp_nonce_field( 'dango_utilities_import_settings_json' );
        echo '<input type="file" name="settings_json_file" accept=".json" required style="margin-bottom:10px;display:block;">';
        echo '<button type="submit" class="button button-secondary" data-confirm="' . esc_attr__( 'Overwrite your current System Utilities settings with this file? Export a backup first if you want a way back.', 'dango-system-utilities' ) . '">' . esc_html__( 'Import & Restore JSON', 'dango-system-utilities' ) . '</button>';
        echo '</form>';
        echo '</div>';

        echo '</div>';
        echo '</div>';
    }

    public function export_settings_json(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_export_settings_json' );

        $settings = $this->settings->all();
        $payload  = array(
            'generator'   => 'DANGO System Utilities by DANGO',
            'version'     => DANGO_UTILITIES_VERSION,
            'exported_at' => current_time( 'mysql' ),
            'site_url'    => get_site_url(),
            'settings'    => $settings,
        );

        $json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        $filename = 'dango-utilities-settings-' . gmdate( 'Y-m-d' ) . '.json';

        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON file download (wp_json_encode output), not HTML.
        exit;
    }

    public function import_settings_json(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_import_settings_json' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary upload path, checked with is_uploaded_file() below.
        $tmp = isset( $_FILES['settings_json_file']['tmp_name'] ) ? (string) $_FILES['settings_json_file']['tmp_name'] : '';
        $err = isset( $_FILES['settings_json_file']['error'] ) ? (int) $_FILES['settings_json_file']['error'] : UPLOAD_ERR_NO_FILE;
        if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_uploaded_file( $tmp ) || filesize( $tmp ) > MB_IN_BYTES ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => 'tools', 'settings_import_error' => 1 ), admin_url( 'admin.php' ) ) );
            exit;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a just-uploaded temporary file, not a remote URL.
        $raw_content = (string) file_get_contents( $tmp );
        $decoded     = json_decode( $raw_content, true );

        if ( ! is_array( $decoded ) || ( ! isset( $decoded['settings'] ) && ! isset( $decoded['modules'] ) ) ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => 'tools', 'settings_import_error' => 1 ), admin_url( 'admin.php' ) ) );
            exit;
        }

        $imported_settings = isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ? $decoded['settings'] : $decoded;
        $sanitized         = Dango_Utilities_Settings::sanitize( $imported_settings );

        update_option( DANGO_UTILITIES_OPTION, $sanitized, false );

        wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => 'tools', 'settings_imported' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
