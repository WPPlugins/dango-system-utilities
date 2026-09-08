<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Extra_Tools {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        $extra = $this->settings->section( 'extra_tools' );

        if ( ! empty( $extra['admin_notice_manager_enabled'] ) ) {
            add_action( 'admin_enqueue_scripts', array( $this, 'hide_admin_notices' ) );
        }

        if ( ! empty( $extra['login_security_enabled'] ) ) {
            add_action( 'wp_login_failed', array( $this, 'failed_login_alert' ) );
        }

        if ( ! empty( $extra['maintenance_mode_enabled'] ) ) {
            add_action( 'template_redirect', array( $this, 'maintenance_mode' ), 0 );
        }

        if ( ! empty( $extra['inventory_export_enabled'] ) ) {
            add_action( 'admin_post_dango_utilities_export_inventory', array( $this, 'export_inventory' ) );
        }

        if ( ! empty( $extra['safe_headers_enabled'] ) ) {
            add_action( 'send_headers', array( $this, 'send_safe_headers' ) );
        }

        if ( ! empty( $extra['email_log_enabled'] ) ) {
            add_filter( 'wp_mail', array( $this, 'log_email_attempt' ) );
        }
    }

    public function render_admin(): void {
        $extra = $this->settings->section( 'extra_tools' );
        echo '<h2>' . esc_html__( 'Extra Lightweight Tools', 'dango-system-utilities' ) . '</h2>';
        echo '<p>' . esc_html__( 'These tools are independent and remain hook-free until enabled in Settings.', 'dango-system-utilities' ) . '</p>';

        if ( ! empty( $extra['inventory_export_enabled'] ) ) {
            $url = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_export_inventory' ), 'dango_utilities_export_inventory' );
            echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Export Plugin/Theme Inventory CSV', 'dango-system-utilities' ) . '</a></p>';
        }

        if ( ! empty( $extra['email_log_enabled'] ) ) {
            $log = get_option( 'dango_utilities_email_log', array() );
            echo '<h3>' . esc_html__( 'Recent Email Attempts', 'dango-system-utilities' ) . '</h3>';
            if ( empty( $log ) ) {
                echo '<p>' . esc_html__( 'No email attempts logged yet.', 'dango-system-utilities' ) . '</p>';
            } else {
                echo '<table class="widefat striped"><thead><tr><th>Time</th><th>To</th><th>Subject</th></tr></thead><tbody>';
                foreach ( array_slice( array_reverse( $log ), 0, 20 ) as $row ) {
                    echo '<tr><td>' . esc_html( $row['time'] ) . '</td><td>' . esc_html( $row['to'] ) . '</td><td>' . esc_html( $row['subject'] ) . '</td></tr>';
                }
                echo '</tbody></table>';
            }
        }
    }

    public function hide_admin_notices(): void {
        $scope = $this->settings->get( 'extra_tools', 'admin_notice_scope', 'dango' );
        if ( 'dango' === $scope ) {
            // Read-only page check for a cosmetic admin-CSS decision; no state
            // changes here, so no nonce applies.
            $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( 'dango-utilities' !== $page ) {
                return;
            }
        }

        $selectors = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $this->settings->get( 'extra_tools', 'admin_notice_selectors', '' ) ) ) );
        if ( empty( $selectors ) ) {
            return;
        }

        // The value is an administrator-authored list of CSS selectors, not
        // HTML. Tags are hard-stripped so nothing can escape the stylesheet.
        $css = wp_strip_all_tags( implode( ',', $selectors ) ) . '{display:none!important;}';

        wp_register_style( 'dango-utilities-notice-manager', false, array(), DANGO_UTILITIES_VERSION );
        wp_enqueue_style( 'dango-utilities-notice-manager' );
        wp_add_inline_style( 'dango-utilities-notice-manager', $css );
    }

    /** How many attempt counters the tracker will hold at once. */
    const FAILED_LOGIN_MAX_TRACKED = 100;

    /** How long a single counter stays alive, in seconds. */
    const FAILED_LOGIN_WINDOW = HOUR_IN_SECONDS;

    /**
     * Count failed logins and email once an attacker hits three.
     *
     * Every counter lives in one bounded transient rather than a transient per
     * username+IP pair. A per-pair key let anyone who can reach wp-login.php
     * create unlimited rows in the options table just by varying the username,
     * which is unauthenticated write amplification and, on a site without
     * persistent object caching, straightforward database bloat.
     */
    public function failed_login_alert( string $username ): void {
        $email = (string) $this->settings->get( 'extra_tools', 'failed_login_alert_email', get_option( 'admin_email' ) );
        if ( ! is_email( $email ) ) {
            return;
        }

        $ip  = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        $key = md5( strtolower( $username ) . '|' . $ip );
        $now = time();

        $tracked = get_transient( 'dango_utilities_failed_logins' );
        $tracked = is_array( $tracked ) ? $tracked : array();

        // Drop entries whose window has passed.
        foreach ( $tracked as $k => $entry ) {
            if ( ! is_array( $entry ) || ( $entry['expires'] ?? 0 ) < $now ) {
                unset( $tracked[ $k ] );
            }
        }

        $count = isset( $tracked[ $key ]['count'] ) ? (int) $tracked[ $key ]['count'] + 1 : 1;

        $tracked[ $key ] = array(
            'count'   => $count,
            'expires' => $now + self::FAILED_LOGIN_WINDOW,
        );

        // Hard cap the tracker. Once it is full the oldest entries go first, so
        // a flood of made-up usernames can never grow the stored value without
        // bound.
        if ( count( $tracked ) > self::FAILED_LOGIN_MAX_TRACKED ) {
            uasort(
                $tracked,
                static function ( $a, $b ) {
                    return ( $a['expires'] ?? 0 ) <=> ( $b['expires'] ?? 0 );
                }
            );
            $tracked = array_slice( $tracked, -self::FAILED_LOGIN_MAX_TRACKED, null, true );
        }

        set_transient( 'dango_utilities_failed_logins', $tracked, self::FAILED_LOGIN_WINDOW );

        if ( 3 === $count ) {
            wp_mail(
                $email,
                __( 'Dango System Utilities: failed login alert', 'dango-system-utilities' ),
                sprintf( "Three failed login attempts were detected.\n\nUsername: %s\nIP: %s\nSite: %s", $username, $ip, home_url() )
            );
        }
    }

    public function maintenance_mode(): void {
        if ( is_user_logged_in() || is_admin() || wp_doing_ajax() ) {
            return;
        }

        $message = (string) $this->settings->get( 'extra_tools', 'maintenance_message', 'This site is temporarily under maintenance.' );
        status_header( 503 );
        nocache_headers();
        wp_die( esc_html( $message ), esc_html__( 'Maintenance', 'dango-system-utilities' ), array( 'response' => 503 ) );
    }

    public function export_inventory(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_export_inventory' );

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="dango-utilities-inventory-' . gmdate( 'Y-m-d' ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'Type', 'Name', 'Version', 'Status' ) );

        $active = (array) get_option( 'active_plugins', array() );
        foreach ( get_plugins() as $file => $plugin ) {
            fputcsv( $out, array( 'Plugin', $plugin['Name'] ?? $file, $plugin['Version'] ?? '', in_array( $file, $active, true ) ? 'Active' : 'Inactive' ) );
        }

        $theme = wp_get_theme();
        fputcsv( $out, array( 'Theme', $theme->get( 'Name' ), $theme->get( 'Version' ), 'Active' ) );
        // Streaming a download to the php://output stream, not a real file, so
        // WP_Filesystem does not apply.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $out );
        exit;
    }

    public function send_safe_headers(): void {
        if ( headers_sent() ) {
            return;
        }

        header( 'X-Content-Type-Options: nosniff' );
        header( 'X-Frame-Options: SAMEORIGIN' );
        header( 'Referrer-Policy: strict-origin-when-cross-origin' );
    }

    public function log_email_attempt( array $mail ): array {
        $limit = absint( $this->settings->get( 'extra_tools', 'email_log_limit', 50 ) );
        $log   = get_option( 'dango_utilities_email_log', array() );
        $log   = is_array( $log ) ? $log : array();

        $to = $mail['to'] ?? '';
        if ( is_array( $to ) ) {
            $to = implode( ', ', $to );
        }

        $log[] = array(
            'time'    => current_time( 'mysql' ),
            'to'      => sanitize_text_field( (string) $to ),
            'subject' => sanitize_text_field( (string) ( $mail['subject'] ?? '' ) ),
        );

        if ( count( $log ) > $limit ) {
            $log = array_slice( $log, -1 * $limit );
        }

        update_option( 'dango_utilities_email_log', $log, false );
        return $mail;
    }
}
