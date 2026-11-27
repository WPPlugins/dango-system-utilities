<?php

defined( 'ABSPATH' ) || exit;

/**
 * CAPTCHA protection, powered by Cloudflare Turnstile.
 *
 * Everything in this file is free and fully functional: the challenge can be
 * placed on the WordPress login, registration, lost-password and comment forms,
 * verification runs against Cloudflare, and nothing here is limited by time,
 * quota, or any kind of key check.
 *
 * The module is deliberately written as an extension point rather than as a
 * hard-coded Turnstile client: an add-on plugin may substitute a different
 * provider or add extra form placements through the filters and actions below.
 * No such add-on is required, and none of this file's behaviour changes when
 * one is absent.
 *
 * Settings live under the 'pro_settings' section for historical reasons — this
 * module used to live elsewhere, and keeping the keys where they are means
 * existing sites keep their configured keys without a migration.
 */
class Dango_Utilities_Captcha {
    private $settings;

    public function __construct( $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        // Without both keys the challenge can never be solved, so wiring the
        // verification filters up would lock everyone — including the site
        // owner — out of their own login form. Stay completely inert instead.
        if ( ! $this->is_configured() ) {
            return;
        }

        $on_login    = (bool) $this->settings->get( 'pro_settings', 'captcha_on_login', false );
        $on_register = (bool) $this->settings->get( 'pro_settings', 'captcha_on_register', false );
        $on_lostpw   = (bool) $this->settings->get( 'pro_settings', 'captcha_on_lost_password', false );
        $on_comments = (bool) $this->settings->get( 'pro_settings', 'captcha_on_comments', false );

        if ( $on_login ) {
            add_action( 'login_form', array( $this, 'render_field' ) );
            // Login forms that themes draw with wp_login_form() (header, sidebar,
            // pop-up) post to wp-login.php too, but never fire the login_form
            // action, so without this they could not pass the check at all.
            add_filter( 'login_form_middle', array( $this, 'login_form_middle' ), 10, 2 );
            add_filter( 'authenticate', array( $this, 'verify_login' ), 20, 3 );
        }

        if ( $on_register ) {
            add_action( 'register_form', array( $this, 'render_field' ) );
            add_filter( 'registration_errors', array( $this, 'verify_registration' ), 10, 3 );
        }

        if ( $on_lostpw ) {
            add_action( 'lostpassword_form', array( $this, 'render_field' ) );
            add_action( 'lostpassword_post', array( $this, 'verify_lost_password' ) );
        }

        if ( $on_comments ) {
            add_action( 'comment_form_after_fields', array( $this, 'render_field' ) );
            add_filter( 'preprocess_comment', array( $this, 'verify_comment' ) );
        }

        // Only load the provider's JS on requests that can actually show a
        // challenge, rather than on every front-end page view.
        if ( $on_login || $on_register || $on_lostpw ) {
            add_action( 'login_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        }

        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_front' ) );

        /**
         * Fires once the module has wired up its own placements.
         *
         * Add-ons use this to attach the challenge to forms this plugin does not
         * cover, reusing the public render_field()/verify_token() methods.
         *
         * @param Dango_Utilities_Captcha $module This module instance.
         */
        do_action( 'dango_utilities_captcha_registered', $this );
    }

    // -------------------------------------------------------------------------
    // Configuration
    // -------------------------------------------------------------------------

    public function is_configured(): bool {
        return '' !== $this->get_site_key() && '' !== $this->get_secret_key();
    }

    /**
     * The challenge provider this module talks to.
     *
     * Cloudflare Turnstile is the built-in provider and needs no add-on. The
     * array is filterable so an add-on can swap in another provider without this
     * plugin carrying that provider's code or contacting its servers.
     *
     * @return array{id:string,handle:string,script:string,strategy:string,field:string,verify_url:string}
     */
    public function get_provider(): array {
        $provider = array(
            'id'         => 'turnstile',
            'handle'     => 'dango-cf-turnstile',
            'script'     => 'https://challenges.cloudflare.com/turnstile/v0/api.js', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the provider's challenge script must come from the provider; documented under External services.
            'strategy'   => 'defer',
            'field'      => 'cf-turnstile-response',
            'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- server-side verification endpoint; documented under External services.
        );

        /**
         * Filter the CAPTCHA provider definition.
         *
         * @param array                   $provider Provider definition.
         * @param Dango_Utilities_Captcha $module   This module instance.
         */
        $filtered = apply_filters( 'dango_utilities_captcha_provider', $provider, $this );

        // A malformed provider from a third party must not break the login form.
        if ( ! is_array( $filtered ) ) {
            return $provider;
        }
        foreach ( array_keys( $provider ) as $key ) {
            if ( empty( $filtered[ $key ] ) || ! is_string( $filtered[ $key ] ) ) {
                return $provider;
            }
        }

        return $filtered;
    }

    public function get_site_key(): string {
        return trim( (string) $this->settings->get( 'pro_settings', 'captcha_site_key', '' ) );
    }

    public function get_secret_key(): string {
        return trim( (string) $this->settings->get( 'pro_settings', 'captcha_secret_key', '' ) );
    }

    private function get_theme(): string {
        $theme = (string) $this->settings->get( 'pro_settings', 'captcha_theme', 'auto' );
        return in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ? $theme : 'auto';
    }

    public function current_ip(): string {
        return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    }

    /**
     * Whether the current visitor should skip the challenge.
     *
     * Logged-in users always skip it; the filter lets an add-on widen that.
     */
    public function is_exempt(): bool {
        /**
         * Filter whether the current visitor is exempt from the challenge.
         *
         * @param bool                    $exempt Whether to skip the challenge.
         * @param Dango_Utilities_Captcha $module This module instance.
         */
        return (bool) apply_filters( 'dango_utilities_captcha_exempt', is_user_logged_in(), $this );
    }

    // -------------------------------------------------------------------------
    // Front end
    // -------------------------------------------------------------------------

    /**
     * Front-end pages are shared by the whole site, so narrow the script to the
     * pages that actually render a field.
     */
    public function maybe_enqueue_front(): void {
        $needed = (bool) $this->settings->get( 'pro_settings', 'captcha_on_comments', false )
            && is_singular()
            && comments_open();

        /**
         * Filter whether the challenge script is needed on this front-end request.
         *
         * @param bool                    $needed Whether to enqueue.
         * @param Dango_Utilities_Captcha $module This module instance.
         */
        $needed = (bool) apply_filters( 'dango_utilities_captcha_front_needed', $needed, $this );

        if ( $needed && ! $this->is_exempt() ) {
            $this->enqueue_scripts();
        }
    }

    public function enqueue_scripts(): void {
        $provider = $this->get_provider();

        if ( wp_script_is( $provider['handle'], 'enqueued' ) ) {
            return;
        }

        // A CAPTCHA provider's challenge script must be served from the
        // provider's own domain; it cannot be bundled or self-hosted or the
        // widget cannot verify anything. This runs only after an administrator
        // turns the module on and saves their own keys, and the service is
        // documented in readme.txt with its privacy policy and terms.
        // phpcs:disable PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
        wp_enqueue_script(
            $provider['handle'],
            $provider['script'],
            array(),
            null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
            array( 'strategy' => $provider['strategy'] )
        );
        // phpcs:enable PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent

        /**
         * Fires after the provider script is enqueued, so an add-on can attach
         * its own inline script with wp_add_inline_script().
         *
         * @param array                   $provider Provider definition.
         * @param Dango_Utilities_Captcha $module   This module instance.
         */
        do_action( 'dango_utilities_captcha_enqueued', $provider, $this );
    }

    public function render_field(): void {
        if ( $this->is_exempt() ) {
            return;
        }

        $provider = $this->get_provider();

        $html = sprintf(
            '<div class="cf-turnstile" data-sitekey="%1$s" data-theme="%2$s" style="margin-bottom:12px;"></div>',
            esc_attr( $this->get_site_key() ),
            esc_attr( $this->get_theme() )
        );

        /**
         * Filter the challenge markup.
         *
         * @param string                  $html     Challenge markup.
         * @param array                   $provider Provider definition.
         * @param Dango_Utilities_Captcha $module   This module instance.
         */
        $html = (string) apply_filters( 'dango_utilities_captcha_field_html', $html, $provider, $this );

        echo wp_kses(
            $html,
            array(
                'div'   => array(
                    'class'        => true,
                    'style'        => true,
                    'id'           => true,
                    'data-sitekey' => true,
                    'data-theme'   => true,
                    'data-action'  => true,
                ),
                'input' => array(
                    'type'  => true,
                    'name'  => true,
                    'value' => true,
                    'id'    => true,
                    'class' => true,
                ),
            )
        );
    }

    /**
     * Add the challenge to a login form drawn by wp_login_form().
     *
     * @param string $content Markup other code already added.
     * @param array  $args    wp_login_form() arguments.
     */
    public function login_form_middle( $content, $args = array() ): string {
        if ( $this->is_exempt() ) {
            return (string) $content;
        }
        // Printed in the footer: the page's head has already gone out.
        $this->enqueue_scripts();
        ob_start();
        $this->render_field();
        return (string) $content . (string) ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // Verification
    // -------------------------------------------------------------------------

    public function verify_token(): bool {
        if ( $this->is_exempt() ) {
            return true;
        }

        // Belt and braces: register() already refuses to hook anything when the
        // keys are missing, but never fail closed on a misconfiguration.
        if ( ! $this->is_configured() ) {
            return true;
        }

        $provider = $this->get_provider();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $token = isset( $_POST[ $provider['field'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $provider['field'] ] ) ) : '';

        // A real token is a few hundred characters. Refuse anything far larger
        // before spending a request to the provider on it.
        if ( '' === $token || strlen( $token ) > 2048 ) {
            return false;
        }

        $body = array(
            'secret'   => $this->get_secret_key(),
            'response' => $token,
        );

        $ip = $this->current_ip();
        if ( '' !== $ip ) {
            $body['remoteip'] = $ip;
        }

        $response = wp_remote_post(
            $provider['verify_url'],
            array(
                'timeout' => 10,
                'body'    => $body,
            )
        );

        // The provider could not be reached (or answered with a server error).
        // That is an outage on their side, not a failed challenge, and nothing a
        // visitor can cause — so let the form through rather than lock every
        // administrator out of the login screen until Cloudflare recovers. The
        // time is kept so the settings screen can say it happened.
        $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
        if ( is_wp_error( $response ) || $code >= 500 ) {
            set_transient( 'dango_utilities_captcha_unreachable', time(), WEEK_IN_SECONDS );
            /**
             * Whether a form goes through when the CAPTCHA provider cannot be
             * reached. Return false to block instead.
             *
             * @param bool                 $allow    Default true.
             * @param array|WP_Error       $response The HTTP response or error.
             */
            return (bool) apply_filters( 'dango_utilities_captcha_fail_open', true, $response );
        }

        $result = json_decode( wp_remote_retrieve_body( $response ), true );
        $result = is_array( $result ) ? $result : array();
        $passed = ! empty( $result['success'] );

        /**
         * Filter the verification outcome, e.g. to apply a provider-specific
         * score threshold on top of the plain success flag.
         *
         * @param bool                    $passed   Whether verification passed.
         * @param array                   $result   Decoded provider response.
         * @param array                   $provider Provider definition.
         * @param Dango_Utilities_Captcha $module   This module instance.
         */
        return (bool) apply_filters( 'dango_utilities_captcha_verified', $passed, $result, $provider, $this );
    }

    public function failure_message(): string {
        return __( 'Captcha verification failed. Please try again.', 'dango-system-utilities' );
    }

    /**
     * The authenticate filter also fires for XML-RPC, the REST API, application
     * passwords and any programmatic wp_signon() — none of which ever rendered a
     * challenge, so demanding one there would break them outright. Only enforce
     * on a real POST to wp-login.php.
     */
    private function is_login_form_post(): bool {
        if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
            return false;
        }

        // Plugins that move the login page to a custom address load
        // wp-login.php from index.php, so SCRIPT_NAME says index.php there; they
        // set $pagenow to wp-login.php, which is what WordPress itself reads.
        if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
            return true;
        }

        $script = sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ?? '' ) );

        return 'wp-login.php' === basename( $script );
    }

    public function verify_login( $user, string $username, string $password ) {
        if ( empty( $password ) || ! $this->is_login_form_post() ) {
            return $user;
        }

        if ( ! $this->verify_token() ) {
            return new WP_Error( 'captcha_failed', $this->failure_message() );
        }

        return $user;
    }

    public function verify_registration( $errors, $sanitized_user_login, $user_email ) {
        if ( ! $this->verify_token() ) {
            $errors->add( 'captcha_failed', $this->failure_message() );
        }

        return $errors;
    }

    public function verify_comment( array $commentdata ): array {
        if ( ! $this->verify_token() ) {
            wp_die(
                esc_html( $this->failure_message() ),
                esc_html__( 'Captcha failed', 'dango-system-utilities' ),
                array( 'response' => 403, 'back_link' => true )
            );
        }

        return $commentdata;
    }

    public function verify_lost_password( $errors ): void {
        if ( is_wp_error( $errors ) && ! $this->verify_token() ) {
            $errors->add( 'captcha_failed', $this->failure_message() );
        }
    }

    // -------------------------------------------------------------------------
    // Admin
    // -------------------------------------------------------------------------

    public function render_admin(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $configured = $this->is_configured();

        $placements = array();
        foreach ( array(
            'captcha_on_login'         => __( 'Login', 'dango-system-utilities' ),
            'captcha_on_register'      => __( 'Registration', 'dango-system-utilities' ),
            'captcha_on_lost_password' => __( 'Lost password', 'dango-system-utilities' ),
            'captcha_on_comments'      => __( 'Comments', 'dango-system-utilities' ),
        ) as $key => $label ) {
            if ( $this->settings->get( 'pro_settings', $key, false ) ) {
                $placements[] = $label;
            }
        }

        /**
         * Filter the list of active placement labels shown on the status table.
         *
         * @param string[]                $placements Active placement labels.
         * @param Dango_Utilities_Captcha $module     This module instance.
         */
        $placements = (array) apply_filters( 'dango_utilities_captcha_placement_labels', $placements, $this );

        echo '<table class="widefat striped" style="max-width:560px;"><tbody>';

        echo '<tr><td>' . esc_html__( 'Configuration', 'dango-system-utilities' ) . '</td><td>';
        if ( $configured ) {
            echo '<span style="color:#0f834d;">&#10003; ' . esc_html__( 'Keys saved', 'dango-system-utilities' ) . '</span>';
        } else {
            echo '<span style="color:#b91c1c;">&#10007; ' . esc_html__( 'Not configured — the site key and secret key are both required. Until they are set, no captcha is shown and nothing is blocked.', 'dango-system-utilities' ) . '</span>';
        }
        echo '</td></tr>';

        echo '<tr><td>' . esc_html__( 'Active on', 'dango-system-utilities' ) . '</td><td>';
        echo $placements
            ? esc_html( implode( ', ', $placements ) )
            : '<em>' . esc_html__( 'No forms selected', 'dango-system-utilities' ) . '</em>';
        echo '</td></tr>';

        $unreachable = (int) get_transient( 'dango_utilities_captcha_unreachable' );
        if ( $unreachable ) {
            echo '<tr><td>' . esc_html__( 'Last outage', 'dango-system-utilities' ) . '</td><td>';
            echo '<span style="color:#b45309;">' . esc_html(
                sprintf(
                    /* translators: %s: date and time */
                    __( 'Cloudflare could not be reached on %s. Forms were let through instead of blocked. If this repeats, check that the server can make outgoing HTTPS requests.', 'dango-system-utilities' ),
                    wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $unreachable )
                )
            ) . '</span>';
            echo '</td></tr>';
        }

        echo '</tbody></table>';

        echo '<p class="description">';
        esc_html_e( 'Get free Turnstile keys from the Cloudflare dashboard under Turnstile.', 'dango-system-utilities' );
        echo '</p>';
    }
}
