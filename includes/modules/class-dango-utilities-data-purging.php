<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Data_Purging {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action( 'admin_post_dango_utilities_purge_search_data', array( $this, 'purge_search_data' ) );
        add_action( 'admin_post_dango_utilities_reset_search_data', array( $this, 'reset_search_data' ) );
        add_action( 'admin_post_dango_utilities_clear_cache', array( $this, 'clear_cache' ) );
    }

    public function render_admin(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $search = $this->settings->section( 'search_analytics' );

        echo '<h2>' . esc_html__( 'Plugin-Only Data Purging', 'dango-system-utilities' ) . '</h2>';
        $auto = (bool) $this->settings->get( 'data_purging', 'auto_maintenance_enabled', true );

        echo '<p>' . esc_html__( 'These buttons run on demand and only ever touch System Utilities data — never other WordPress, WooCommerce, or third-party plugin data.', 'dango-system-utilities' ) . '</p>';

        if ( $auto ) {
            $next = wp_next_scheduled( Dango_Utilities_Plugin::MAINTENANCE_HOOK );
            echo '<p class="description">' . esc_html__( 'Automatic weekly maintenance is ON: aged search history (and, on Pro, aged activity logs) is pruned for you every week, so you do not have to press these buttons.', 'dango-system-utilities' );
            if ( $next ) {
                echo ' ' . esc_html( sprintf( /* translators: %s: date and time of the next scheduled run */ __( 'Next run: %s.', 'dango-system-utilities' ), get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) $next ), 'Y-m-d H:i' ) ) );
            }
            echo '</p>';
        } else {
            echo '<p class="description">' . esc_html__( 'Automatic weekly maintenance is OFF, so old data is only removed when you press a button here. You can turn it on under Settings → Data Purging.', 'dango-system-utilities' ) . '</p>';
        }

        $this->post_button(
            'dango_utilities_purge_search_data',
            __( 'Purge Old Search Analytics Rows', 'dango-system-utilities' ),
            sprintf(
                /* translators: 1: summary retention days, 2: recent retention days */
                __( 'Uses current retention settings: summary older than %1$d days and recent rows older than %2$d days. Also drops stale report caches.', 'dango-system-utilities' ),
                absint( $search['summary_retention_days'] ?? 90 ),
                absint( $search['recent_retention_days'] ?? 30 )
            )
        );

        $this->post_button(
            'dango_utilities_reset_search_data',
            __( 'Reset Search Analytics Tables', 'dango-system-utilities' ),
            __( 'Deletes all System Utilities search analytics rows.', 'dango-system-utilities' ),
            true
        );

        $this->post_button(
            'dango_utilities_clear_cache',
            __( 'Clear Cached Report Data', 'dango-system-utilities' ),
            __( 'Deletes every cache this plugin owns — order analytics, diagnostics timings and autoload size. Reports rebuild from live data the next time you open them.', 'dango-system-utilities' )
        );
    }

    public function purge_search_data(): void {
        $this->verify();
        $search = $this->settings->section( 'search_analytics' );
        $result = Dango_Utilities_DB::purge_search_data(
            absint( $search['summary_retention_days'] ?? 90 ),
            absint( $search['recent_retention_days'] ?? 30 )
        );
        $this->redirect( array( 'purged_summary' => $result['summary_deleted'], 'purged_recent' => $result['recent_deleted'] ) );
    }

    public function reset_search_data(): void {
        $this->verify();
        Dango_Utilities_DB::reset_search_data();
        $this->redirect( array( 'search_reset' => 1 ) );
    }

    /**
     * Drop every cache this plugin owns.
     *
     * The order-analytics caches are keyed by a hash of the timeframe, so they
     * cannot be deleted by name; this used to clear a single TTFB transient and
     * leave the rest sitting in wp_options until they expired on their own.
     */
    public function clear_cache(): void {
        $this->verify();
        $removed = Dango_Utilities_DB::purge_plugin_transients();
        $this->redirect( array( 'cache_cleared' => 1, 'cache_rows' => $removed ) );
    }

    private function post_button( string $action, string $label, string $description, bool $danger = false ): void {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dango-inline-form">';
        echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
        wp_nonce_field( $action );
        echo '<p><button class="button ' . esc_attr( $danger ? 'button-link-delete' : 'button-secondary' ) . '" type="submit" ' . ( $danger ? 'data-confirm="' . esc_attr__( 'This deletes System Utilities search analytics data. Continue?', 'dango-system-utilities' ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></p>';
        echo '<p class="description">' . esc_html( $description ) . '</p>';
        echo '</form>';
    }

    private function verify(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( sanitize_key( wp_unslash( $_POST['action'] ?? '' ) ) );
    }

    private function redirect( array $args ): void {
        wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'dango-utilities', 'tab' => 'tools' ), $args ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
