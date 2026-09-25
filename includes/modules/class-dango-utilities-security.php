<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Security {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        if ( $this->settings->get( 'security', 'disable_xmlrpc', false ) ) {
            add_filter( 'xmlrpc_enabled', '__return_false' );
        }

        if ( $this->settings->get( 'security', 'disable_file_editor', false ) ) {
            add_filter( 'map_meta_cap', array( $this, 'disable_file_editor' ), 10, 2 );
        }

        if ( $this->settings->get( 'security', 'hide_wp_version', false ) ) {
            remove_action( 'wp_head', 'wp_generator' );
        }

        if ( $this->settings->get( 'security', 'disable_pingbacks', false ) ) {
            $this->disable_pingbacks();
        }

        // Application passwords let a user mint long-lived credentials for the
        // REST API and XML-RPC that bypass the login form — and with it any
        // CAPTCHA, lockout or two-factor check in front of it. Most sites never
        // use them, and the ones that do know they do.
        if ( $this->settings->get( 'security', 'disable_app_passwords', false ) ) {
            add_filter( 'wp_is_application_passwords_available', '__return_false' );
        }
    }

    /**
     * Switch off pingbacks and trackbacks.
     *
     * Two separate problems wear the same name. Incoming trackbacks are a spam
     * channel almost nobody moderates any more. Outgoing pingbacks are worse:
     * WordPress will make an HTTP request to any URL it finds in a published
     * post, which is what lets a WordPress site be recruited into a reflected
     * denial-of-service attack against somebody else, and which is why every
     * publish is slower than it needs to be. Self-pings — a post pinging your
     * own site because you linked internally — are pure noise.
     *
     * Disabling XML-RPC covers the remote pingback route on its own, but not
     * the outbound requests or the trackback endpoint, so this stands apart
     * from that switch rather than duplicating it.
     */
    private function disable_pingbacks(): void {
        // Stop WordPress calling out to every URL in a published post.
        add_filter( 'pre_ping', array( $this, 'drop_ping_targets' ) );

        // Refuse the incoming pingback XML-RPC method, and remove the header
        // that advertises the endpoint in the first place.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        add_filter( 'xmlrpc_methods', array( $this, 'remove_pingback_methods' ) );
        add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
        remove_action( 'wp_head', 'rsd_link' );

        // And close the door on new content, without touching what is already
        // published: existing posts keep whatever setting they were saved with.
        add_filter( 'pings_open', '__return_false', 20 );
    }

    /** @param array $links Outbound ping targets. */
    public function drop_ping_targets( $links ): array {
        return array();
    }

    /** @param array $methods XML-RPC methods offered by this site. */
    public function remove_pingback_methods( $methods ): array {
        $methods = is_array( $methods ) ? $methods : array();

        unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );

        return $methods;
    }

    /** @param array $headers Response headers. */
    public function remove_pingback_header( $headers ): array {
        $headers = is_array( $headers ) ? $headers : array();

        unset( $headers['X-Pingback'] );

        return $headers;
    }

    public function render_admin(): void {
        echo '<h2>' . esc_html__( 'Security Tweaks Status', 'dango-system-utilities' ) . '</h2>';

        echo '<table class="widefat striped"><tbody>';
        
        // XML-RPC — reading WordPress core's own 'xmlrpc_enabled' filter to report
        // its current state; the hook name belongs to core, not this plugin.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $xmlrpc_active = apply_filters( 'xmlrpc_enabled', true );
        echo '<tr><th>' . esc_html__( 'XML-RPC', 'dango-system-utilities' ) . '</th><td>';
        if ( $xmlrpc_active ) {
            echo '<span class="dango-error">' . esc_html__( 'Enabled (Vulnerable to brute-force attacks if unused)', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span class="dango-success">' . esc_html__( 'Disabled / Secured', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        // File Editor
        $editor_disabled = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ? true : false;
        if ( ! $editor_disabled && $this->settings->get( 'security', 'disable_file_editor', false ) ) {
            $editor_disabled = true; // Disabled via our filter
        }
        echo '<tr><th>' . esc_html__( 'Theme/Plugin File Editor', 'dango-system-utilities' ) . '</th><td>';
        if ( $editor_disabled ) {
            echo '<span class="dango-success">' . esc_html__( 'Disabled / Secured', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span class="dango-error">' . esc_html__( 'Enabled (Warning: attackers can edit code if admin is compromised)', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        // WP Version
        $version_hidden = $this->settings->get( 'security', 'hide_wp_version', false );
        echo '<tr><th>' . esc_html__( 'WordPress Version Exposure', 'dango-system-utilities' ) . '</th><td>';
        if ( $version_hidden ) {
            echo '<span class="dango-success">' . esc_html__( 'Hidden from HTML <head>', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span class="dango-error">' . esc_html__( 'Exposed (Attackers can scan for version vulnerabilities)', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        // Pingbacks and trackbacks
        $pingbacks_off = (bool) $this->settings->get( 'security', 'disable_pingbacks', false );
        echo '<tr><th>' . esc_html__( 'Pingbacks & Trackbacks', 'dango-system-utilities' ) . '</th><td>';
        if ( $pingbacks_off ) {
            echo '<span class="dango-success">' . esc_html__( 'Disabled — no outbound pings, no incoming pingback endpoint', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span class="dango-error">' . esc_html__( 'Enabled (this site will make an HTTP request to every URL you link to, and accepts pingback spam)', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        // Application passwords — read through core's own function so a
        // restriction applied by something else is reported too.
        $app_passwords_on = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
        echo '<tr><th>' . esc_html__( 'Application Passwords', 'dango-system-utilities' ) . '</th><td>';
        if ( $app_passwords_on ) {
            echo '<span class="dango-error">' . esc_html__( 'Available (users can create API credentials that skip the login form and its protections)', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span class="dango-success">' . esc_html__( 'Unavailable / Secured', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        echo '</tbody></table>';
    }

    public function disable_file_editor( array $caps, string $cap ): array {
        if ( 'edit_themes' === $cap || 'edit_plugins' === $cap ) {
            $caps[] = 'do_not_allow';
        }
        return $caps;
    }
}
