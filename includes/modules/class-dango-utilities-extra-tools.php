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

        if ( ! empty( $extra['admin_alerts_enabled'] ) ) {
            add_action( 'set_user_role', array( $this, 'alert_role_set' ), 10, 3 );
            add_action( 'add_user_role', array( $this, 'alert_role_added' ), 10, 2 );
            add_action( 'wp_login', array( $this, 'alert_admin_login' ), 10, 2 );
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
        $email = (string) $this->settings->get( 'extra_tools', 'failed_login_alert_email', '' );
        $email = '' !== $email ? $email : (string) get_option( 'admin_email' ); // An emptied field means the site's admin email.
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
                __( 'DANGO System Utilities: failed login alert', 'dango-system-utilities' ),
                sprintf( "Three failed login attempts were detected.\n\nUsername: %s\nIP: %s\nSite: %s", $username, $ip, home_url() )
            );
        }
    }

    /** Most addresses remembered per administrator for the new-address alert. */
    const KNOWN_ADDRESSES = 10;

    /** User meta: hashes of the addresses an administrator has signed in from. */
    const KNOWN_ADDRESSES_META = 'dango_utilities_known_ips';

    /**
     * Someone was given the administrator role (set_user_role: the role was
     * replaced, which is also how a new user is created).
     *
     * @param int      $user_id   User.
     * @param string   $role      New role.
     * @param string[] $old_roles Roles before.
     */
    public function alert_role_set( $user_id, $role, $old_roles = array() ): void {
        if ( 'administrator' !== $role || in_array( 'administrator', (array) $old_roles, true ) ) {
            return;
        }
        $this->send_new_admin_alert( (int) $user_id, empty( $old_roles ) );
    }

    /**
     * The administrator role was added next to another one.
     *
     * @param int    $user_id User.
     * @param string $role    Added role.
     */
    public function alert_role_added( $user_id, $role ): void {
        if ( 'administrator' !== $role ) {
            return;
        }
        $this->send_new_admin_alert( (int) $user_id, false );
    }

    private function send_new_admin_alert( int $user_id, bool $new_account ): void {
        // One email per user per request: creating a user fires set_user_role,
        // and a plugin may add the role a second way in the same request.
        static $sent = array();
        if ( isset( $sent[ $user_id ] ) ) {
            return;
        }
        $sent[ $user_id ] = true;

        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }
        // A role may be set more than once while an account is created, so
        // "new" is judged by when it was registered, not by its old roles.
        $new_account = $new_account || ( time() - (int) strtotime( $user->user_registered . ' UTC' ) ) < 120;
        $actor = wp_get_current_user();
        $by    = $actor && $actor->exists() ? $actor->user_login : __( 'no one signed in (a script, a plugin or the command line)', 'dango-system-utilities' );

        $this->send_alert(
            /* translators: %s: site name */
            sprintf( __( '[%s] A new administrator', 'dango-system-utilities' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
            sprintf(
                /* translators: 1: username, 2: email, 3: who made the change, 4: what happened, 5: users screen */
                __( "%4\$s\n\nUser: %1\$s (%2\$s)\nDone by: %3\$s\n\nIf you did not expect this, check the account now: %5\$s", 'dango-system-utilities' ),
                $user->user_login,
                $user->user_email,
                $by,
                $new_account ? __( 'A new account was created with the administrator role.', 'dango-system-utilities' ) : __( 'An existing account was given the administrator role.', 'dango-system-utilities' ),
                admin_url( 'user-edit.php?user_id=' . $user_id )
            )
        );
    }

    /**
     * An administrator signed in from an address this site has not seen for
     * them. The first sign-in after switching this on only learns the address.
     * Addresses are stored as salted hashes, never in plain text.
     *
     * @param string  $login Username.
     * @param WP_User $user  User.
     */
    public function alert_admin_login( $login, $user ): void {
        if ( ! $user instanceof WP_User || ! in_array( 'administrator', (array) $user->roles, true ) ) {
            return;
        }
        $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        if ( '' === $ip ) {
            return;
        }
        $hash  = wp_hash( 'dango-ip|' . $ip );
        $known = get_user_meta( $user->ID, self::KNOWN_ADDRESSES_META, true );
        $known = is_array( $known ) ? $known : array();
        $first = empty( $known );
        $seen  = in_array( $hash, $known, true );

        $known = array_values( array_diff( $known, array( $hash ) ) );
        $known[] = $hash;
        $known   = array_slice( $known, -self::KNOWN_ADDRESSES );
        update_user_meta( $user->ID, self::KNOWN_ADDRESSES_META, $known );

        if ( $seen || $first ) {
            return;
        }

        $agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
        $this->send_alert(
            /* translators: %s: site name */
            sprintf( __( '[%s] Administrator signed in from a new address', 'dango-system-utilities' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
            sprintf(
                /* translators: 1: username, 2: IP address, 3: browser, 4: time, 5: profile screen */
                __( "The administrator %1\$s signed in from an address not seen for this account before.\n\nAddress: %2\$s\nBrowser: %3\$s\nTime: %4\$s\n\nIf this was not you, change the password and sign out everywhere: %5\$s", 'dango-system-utilities' ),
                $login,
                $ip,
                '' !== $agent ? $agent : '-',
                wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                admin_url( 'profile.php' )
            )
        );
    }

    private function send_alert( string $subject, string $body ): void {
        $email = (string) $this->settings->get( 'extra_tools', 'failed_login_alert_email', '' );
        $email = '' !== $email ? $email : (string) get_option( 'admin_email' ); // An emptied field means the site's admin email.
        if ( ! is_email( $email ) ) {
            $email = (string) get_option( 'admin_email' );
        }
        if ( is_email( $email ) ) {
            wp_mail( $email, $subject, $body );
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
        fputcsv( $out, array( 'Type', 'Name', 'Version', 'Status' ), ',', '"', '' );

        $active = (array) get_option( 'active_plugins', array() );
        foreach ( get_plugins() as $file => $plugin ) {
            fputcsv( $out, Dango_Utilities_DB::csv_cells( array( 'Plugin', (string) ( $plugin['Name'] ?? $file ), (string) ( $plugin['Version'] ?? '' ), in_array( $file, $active, true ) ? 'Active' : 'Inactive' ) ), ',', '"', '' );
        }

        $theme = wp_get_theme();
        fputcsv( $out, Dango_Utilities_DB::csv_cells( array( 'Theme', (string) $theme->get( 'Name' ), (string) $theme->get( 'Version' ), 'Active' ) ), ',', '"', '' );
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
