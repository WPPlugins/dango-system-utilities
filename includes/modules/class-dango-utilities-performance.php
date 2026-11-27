<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Performance {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_filter( 'heartbeat_settings', array( $this, 'heartbeat_settings' ) );
        add_action( 'init', array( $this, 'disable_heartbeat' ), 1 );
        add_filter( 'wp_revisions_to_keep', array( $this, 'limit_revisions' ), 10, 2 );

        if ( $this->settings->get( 'performance', 'remove_query_strings', false ) ) {
            add_filter( 'script_loader_src', array( $this, 'remove_query_strings' ), 15 );
            add_filter( 'style_loader_src', array( $this, 'remove_query_strings' ), 15 );
        }

        if ( $this->settings->get( 'performance', 'disable_emojis', false ) ) {
            add_action( 'init', array( $this, 'disable_emojis' ) );
        }

        if ( $this->settings->get( 'performance', 'disable_embeds', false ) ) {
            add_action( 'init', array( $this, 'disable_embeds' ), 9999 );
        }

        if ( $this->settings->get( 'performance', 'disable_jquery_migrate', false ) ) {
            add_action( 'wp_default_scripts', array( $this, 'drop_jquery_migrate' ) );
        }

        if ( $this->settings->get( 'performance', 'disable_guest_dashicons', false ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'drop_guest_dashicons' ), 100 );
        }

        add_action( 'admin_post_dango_utilities_clear_transients', array( $this, 'clear_transients' ) );
        add_action( 'admin_post_dango_utilities_clear_expired_transients', array( $this, 'clear_expired_transients' ) );
        add_action( 'admin_post_dango_utilities_purge_revisions', array( $this, 'purge_revisions' ) );
    }

    public function render_admin(): void {
        echo '<h2>' . esc_html__( 'Performance Tools', 'dango-system-utilities' ) . '</h2>';

        echo '<div class="dango-card dango-wide" style="margin-top: 20px;">';
        echo '<h3>' . esc_html__( 'Transients Cleanup', 'dango-system-utilities' ) . '</h3>';
        echo '<p>' . esc_html__( 'Transients are temporary cached data stored in the database. Sometimes they accumulate and slow down your site.', 'dango-system-utilities' ) . '</p>';
        echo '<p>';
        $this->action_link( 'dango_utilities_clear_expired_transients', __( 'Clear Expired Transients Only', 'dango-system-utilities' ) );
        echo ' <span class="description">' . esc_html__( 'Safe for routine cleanup. Removes only temporary data that is already past its expiration date.', 'dango-system-utilities' ) . '</span></p>';
        echo '<p>';
        $this->action_link( 'dango_utilities_clear_transients', __( 'Clear System Utilities Cache', 'dango-system-utilities' ), 'button-primary' );
        echo ' <span class="description">' . esc_html__( 'Clears only System Utilities temporary data such as cached diagnostics.', 'dango-system-utilities' ) . '</span></p>';
        echo '</div>';

        echo '<div class="dango-card dango-wide" style="margin-top: 20px;">';
        echo '<h3>' . esc_html__( 'Revision Purger', 'dango-system-utilities' ) . '</h3>';
        echo '<p>' . esc_html__( 'WordPress saves historical copies of your posts/products every time you update them. Purging revisions deletes these historical backups to save database space. Your main published and draft posts are perfectly safe.', 'dango-system-utilities' ) . '</p>';
        echo '<p>';
        $this->action_link( 'dango_utilities_purge_revisions', __( 'Purge All Old Revisions', 'dango-system-utilities' ) );
        echo '</p>';
        echo '</div>';
    }

    public function heartbeat_settings( array $settings ): array {
        $control = $this->settings->get( 'performance', 'heartbeat_control', 'default' );
        if ( '120s' === $control ) {
            $settings['interval'] = 120;
        } elseif ( '60s' === $control ) {
            $settings['interval'] = 60;
        }
        return $settings;
    }

    public function disable_heartbeat(): void {
        if ( 'disable' === $this->settings->get( 'performance', 'heartbeat_control', 'default' ) ) {
            wp_deregister_script( 'heartbeat' );
        }
    }

    /**
     * Load jQuery on the front end without jQuery Migrate.
     *
     * Migrate is a compatibility shim for code written against jQuery 1.x. Core
     * makes 'jquery' a bundle of 'jquery-core' plus 'jquery-migrate', so the
     * shim is loaded on every page whether anything needs it or not. This
     * rewrites the bundle's dependencies on the front end only — the admin is
     * where old plugin code most often still relies on it, so it is left alone.
     *
     * @param WP_Scripts $scripts Core script registry.
     */
    public function drop_jquery_migrate( $scripts ): void {
        if ( is_admin() || ! isset( $scripts->registered['jquery'] ) ) {
            return;
        }

        $jquery = $scripts->registered['jquery'];
        if ( is_array( $jquery->deps ) ) {
            $jquery->deps = array_values( array_diff( $jquery->deps, array( 'jquery-migrate' ) ) );
        }
    }

    /**
     * Stop loading the Dashicons font for visitors who are not logged in.
     *
     * Dashicons is the admin icon font. Core enqueues it on the front end only
     * for the admin bar, which a logged-out visitor never sees — yet plenty of
     * themes and plugins enqueue it for everyone, which puts ~35 KB of CSS and
     * a font file on every public page.
     *
     * This dequeues the handle; it deliberately does not deregister it. A
     * stylesheet that lists 'dashicons' as a dependency still pulls it in,
     * because deregistering would make WordPress drop that dependent
     * stylesheet altogether. The case this can break is front-end markup that
     * shows a Dashicon without declaring the dependency — which is why it is
     * off by default.
     */
    public function drop_guest_dashicons(): void {
        if ( is_user_logged_in() ) {
            return;
        }

        wp_dequeue_style( 'dashicons' );
    }

    public function limit_revisions( $num, WP_Post $post ): int {
        $limit = (int) $this->settings->get( 'performance', 'limit_revisions', 0 );
        if ( $limit > 0 ) {
            return $limit;
        }
        return $num;
    }

    public function remove_query_strings( string $src ): string {
        if ( is_admin() || empty( $src ) ) {
            return $src;
        }
        if ( strpos( $src, '?ver=' ) !== false || strpos( $src, '&ver=' ) !== false ) {
            $src = remove_query_arg( 'ver', $src );
        }
        return $src;
    }

    public function disable_emojis(): void {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
        add_filter( 'tiny_mce_plugins', array( $this, 'disable_emojis_tinymce' ) );
        add_filter( 'wp_resource_hints', array( $this, 'disable_emojis_dns_prefetch' ), 10, 2 );
    }

    public function disable_emojis_tinymce( array $plugins ): array {
        if ( is_array( $plugins ) ) {
            return array_diff( $plugins, array( 'wpemoji' ) );
        }
        return array();
    }

    public function disable_emojis_dns_prefetch( array $urls, string $relation_type ): array {
        if ( 'dns-prefetch' === $relation_type ) {
            $emoji_svg_url = apply_filters( 'emoji_svg_url', 'https://s.w.org/images/core/emoji/' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- core's own emoji address, named only to remove its dns-prefetch.
            $urls          = array_diff( $urls, array( $emoji_svg_url ) );
        }
        return $urls;
    }

    public function disable_embeds(): void {
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        add_filter( 'embed_oembed_discover', '__return_false' );
        remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        add_filter( 'rewrite_rules_array', array( $this, 'disable_embeds_rewrites' ) );
        wp_dequeue_script( 'wp-embed' );
    }

    public function disable_embeds_rewrites( array $rules ): array {
        foreach ( $rules as $rule => $rewrite ) {
            if ( false !== strpos( $rewrite, 'embed=true' ) ) {
                unset( $rules[ $rule ] );
            }
        }
        return $rules;
    }

    public function clear_transients(): void {
        $this->verify( 'dango_utilities_clear_transients' );
        delete_transient( 'dango_utilities_ttfb' );
        $this->redirect( array( 'transients_cleared' => 1 ) );
    }

    public function clear_expired_transients(): void {
        $this->verify( 'dango_utilities_clear_expired_transients' );
        global $wpdb;

        $time = time();
        // Admin-triggered maintenance sweeps over the core options/posts tables.
        // There is no core API to enumerate expired transients this way, and these
        // are one-shot cleanups whose whole point is to mutate the DB, so object
        // caching does not apply. All values are bound with placeholders.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $expired = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_value < %d", '\_transient\_timeout\_%', $time ) );
        $count = 0;

        if ( ! empty( $expired ) ) {
            foreach ( $expired as $transient ) {
                $key = str_replace( '_transient_timeout_', '', $transient );
                delete_transient( $key );
                $count++;
            }
        }

        $site_expired = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_value < %d", '\_site\_transient\_timeout\_%', $time ) );
        if ( ! empty( $site_expired ) ) {
            foreach ( $site_expired as $transient ) {
                $key = str_replace( '_site_transient_timeout_', '', $transient );
                delete_site_transient( $key );
                $count++;
            }
        }

        $this->redirect( array( 'transients_cleared' => $count ) );
    }

    public function purge_revisions(): void {
        $this->verify( 'dango_utilities_purge_revisions' );
        global $wpdb;
        $count = $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->posts WHERE post_type = %s", 'revision' ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $this->redirect( array( 'revisions_purged' => (int) $count ) );
    }

    private function action_link( string $action, string $label, string $class = 'button-secondary' ): void {
        $url = wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
        echo '<a class="button ' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
    }

    private function verify( string $nonce ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( $nonce );
    }

    private function redirect( array $args ): void {
        wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'dango-utilities', 'tab' => 'performance' ), $args ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
