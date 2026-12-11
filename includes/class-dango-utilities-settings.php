<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Settings {
    public static function defaults(): array {
        return array(
            'modules' => array(
                'performance'      => false,
                'security'         => false,
                'diagnostics'      => false,
                'cron_manager'     => false,
                'woocommerce'      => false,
                'order_analytics'  => true,
                'search_analytics' => false,
                'data_purging'     => false,
                'captcha'          => false,
                'frontend_posts'   => false,
                // An add-on's own modules are not listed here; see sanitize().
            ),

            'performance' => array(
                'heartbeat_control'    => 'default',
                'limit_revisions'      => 0,
                'remove_query_strings' => false,
                'disable_emojis'       => false,
                'disable_embeds'       => false,
                'disable_jquery_migrate'  => false,
                'disable_guest_dashicons' => false,
                'debug_log_enabled'    => false,
            ),
            'security' => array(
                'disable_xmlrpc'      => false,
                'disable_file_editor' => false,
                'hide_wp_version'     => false,
                'disable_pingbacks'   => false,
                'disable_app_passwords' => false,
            ),
            'diagnostics' => array(
                'cache_ttfb_minutes'       => 5,
                'dashboard_widget_enabled' => false,
            ),
            'cron_manager' => array(
                'view_capability' => 'manage_options',
            ),
            'woocommerce' => array(
                'password_strength_enabled' => false,
                'password_policy_preset'    => 'balanced',
                'password_min_length'       => 8,
                'password_min_strength'     => 2,
                'password_require_uppercase'=> false,
                'password_require_lowercase'=> false,
                'password_require_number'   => true,
                'password_require_special'  => false,
                'password_label_short'      => 'Short: Your password is too short.',
                'password_label_bad'        => 'Password Strength: Weak',
                'password_label_good'       => 'Password Strength: OK',
                'password_label_strong'     => 'Password Strength: Strong',
                'password_hint'             => 'Hint: The password should be at least twelve characters long. Use upper and lower case letters, numbers, and symbols.',
                'password_hide_hint'        => false,
                'password_hide_emoticons'   => false,
                'password_color_short'      => '#e2401c',
                'password_color_bad'        => '#e2401c',
                'password_color_good'       => '#3d9cd2',
                'password_color_strong'     => '#0f834d',
                'password_color_error'      => '#e2401c',
                'terms_checked_enabled'     => false,
                'empty_cart_button'         => false,
                'auto_update_cart'          => false,
                'remove_added_to_cart'      => false,
                'autocomplete_virtual'      => false,
                'format_phone_checkout'     => false,
                'phone_validation_strict'   => false,
                'auto_delete_product_images'=> false,
                'quarantine_deleted_images' => true,
                'scan_orphaned_media'       => false,
                'trashed_order_alerts'      => false,
                'order_customer_link'       => true,
                'trashed_order_recipients'  => get_option( 'admin_email' ),
                'trashed_order_sender_name' => 'DANGO System Utilities WooCommerce Alert',
                'trashed_order_sender_email'=> get_option( 'admin_email' ),
                'shipping_enabled'          => false,
                'shipping_methods'          => 'flat_rate',
                'shipping_currency_label'   => '',
                // Weight bands: each entry is [ 'max' => kg, 'cost' => amount ], sorted ascending by max.
                // A cart weight is charged the cost of the first band whose max it does not exceed.
                'shipping_bands'            => array(
                    array( 'max' => 0.5, 'cost' => 250 ),
                    array( 'max' => 1.0, 'cost' => 400 ),
                ),
                // Charged per additional kg beyond the heaviest band's max.
                'shipping_extra_per_kg'     => 200,
                // Legacy fields kept for back-compat migration into shipping_bands.
                'shipping_base_half_kg'     => 250,
                'shipping_base_one_kg'      => 400,
            ),
            'order_analytics' => array(
                'view_capability'          => 'manage_woocommerce',
                'cache_duration_minutes'   => 60,
            ),
            'search_analytics' => array(
                'dashboard_widget_enabled' => false,
                'view_capability'          => 'manage_options',
                'ignore_admin_searches'    => true,
                'ignore_roles'             => '',
                'ignore_bots'              => true,
                'verbose_details'          => false,
                'filter_words'             => '',
                'min_term_length'          => 2,
                'summary_retention_days'   => 90,
                'recent_retention_days'    => 30,
                'recent_history_limit'     => 500,
            ),
            // Frontend posting: who may write is opt-in (a profile tick or a role chosen here).
            'frontend_posts' => array(
                'writer_roles'   => '',
                'new_status'     => 'pending',
                'edit_published' => 'review',
                'delete'         => 'unpublished',
                'daily_limit'    => 5,
                'featured_image' => 'optional',
                'max_upload_mb'  => 5,
                'categories'     => 'single',
                'allowed_cats'   => '',
                'tags'           => 'new',
                'excerpt'        => true,
                'nofollow_links' => true,
                'page_id'        => 0,
                'account_tab'    => true,
                'write_button'   => true,
                'account_title'  => 'My Articles',
                'account_slug'   => 'my-articles',
                'notify_admin'   => true,
                'notify_to'      => '',
                'notify_writer'  => true,
                'notify_sent_back' => true,
            ),
            'data_purging' => array(
                'delete_settings_on_uninstall' => false,
                'auto_maintenance_enabled'     => true,
                'pro_log_retention_days'       => 90,
            ),
            'extra_tools' => array(
                'admin_notice_manager_enabled' => false,
                'admin_notice_scope'           => 'dango',
                'admin_notice_selectors'       => '',
                'login_security_enabled'       => false,
                'admin_alerts_enabled'         => false,
                'failed_login_alert_email'     => get_option( 'admin_email' ),
                'maintenance_mode_enabled'     => false,
                'maintenance_message'          => 'This site is temporarily under maintenance. Please check back soon.',
                'inventory_export_enabled'     => false,
                'safe_headers_enabled'         => false,
                'email_log_enabled'            => false,
                'email_log_limit'              => 50,
            ),
            'pro_settings' => array(
                // Cache Warmup
                'cache_warmup_urls'           => '',
                'cache_warmup_schedule'       => 'daily',
                // Report Generator
                'report_recipients'           => '',
                'report_frequency'            => 'weekly',
                'report_include_search'       => true,
                'report_include_health'       => true,
                'report_include_updates'      => true,
                // File Integrity
                'integrity_alert_email'       => '',
                'integrity_check_core'        => true,
                'integrity_check_plugins'     => false,
                'integrity_check_themes'      => false,
                // Harden
                'harden_block_user_enum'      => true,
                'harden_limit_logins'         => true,
                'harden_login_max_attempts'   => 5,
                'harden_login_lockout_mins'   => 30,
                'harden_login_allowlist_ips'  => '',
                'harden_pw_min_length'        => 8,
                'harden_pw_require_upper'     => false,
                'harden_pw_require_number'    => false,
                'harden_pw_require_symbol'    => false,
                'harden_pw_expire_days'       => 0,
                'harden_pw_breach_check'      => false,
                // CAPTCHA / Turnstile
                'captcha_provider'            => 'turnstile',
                'captcha_site_key'            => '',
                'captcha_secret_key'          => '',
                'captcha_on_login'            => false,
                'captcha_on_register'         => false,
                'captcha_on_comments'         => false,
                'captcha_on_lost_password'    => false,
                'captcha_theme'               => 'auto',
                'captcha_score_threshold'     => 0.5,
                'captcha_on_woo_login'        => false,
                'captcha_on_woo_checkout'     => false,
                'captcha_ip_allowlist'        => '',
                // SVG Upload Sanitizer
                'svg_sanitize_on_upload'      => true,
                // Slow Query Log
                'slow_query_threshold_ms'     => 200,
                'slow_query_retention_days'   => 14,
                // Post Cloner
                'post_cloner_post_types'      => '',
                'post_cloner_copy_meta'       => true,
                'post_cloner_copy_terms'      => true,
                'post_cloner_status'          => 'draft',
                // Abandoned Cart Recovery
                'ac_timeout_minutes'          => 60,
                'ac_email_delay_minutes'      => 120,
                'ac_email_subject'            => 'You left something in your cart',
                'ac_email_body'               => "Hi {customer_name},\n\nYou left some items in your cart. Click below to complete your order:\n\n{cart_url}",
                'ac_reminder_count'           => 1,
                // Discord Webhooks
                'discord_webhook_url'         => '',
                'discord_on_new_order'        => false,
                'discord_on_new_user'         => false,
                'discord_on_uptime_alert'     => false,
                'discord_on_login_failure'    => false,
                // Web Push Notifications
                'web_push_vapid_public'       => '',
                'web_push_vapid_private'      => '',
                'web_push_prompt_delay'       => 5,
                // GDPR Cookie Banner
                'gdpr_banner_text'            => 'We use cookies to improve your experience on our site. By using our site, you consent to cookies.',
                'gdpr_accept_label'           => 'Accept',
                'gdpr_decline_label'          => 'Decline',
                'gdpr_policy_url'             => '',
                'gdpr_enable_analytics'       => false,
                'gdpr_enable_marketing'       => false,
                'gdpr_auto_block_scripts'     => false,
                // Registration Approval
                'reg_approval_email'          => get_option( 'admin_email' ),
                'reg_approval_email_subject'  => 'New user registration awaiting approval',
                'reg_auto_reject_days'        => 0,
                // Firewall
                'firewall_rest_rate_limit'    => false,
                'firewall_rest_rate_per_min'  => 60,
                'firewall_ip_whitelist'       => '',
                'firewall_ip_blacklist'       => '',
                // GA4
                'ga4_measurement_id'          => '',
                'ga4_api_secret'              => '',
                'ga4_track_searches'          => true,
                'ga4_track_purchases'         => true,
                'ga4_track_registrations'     => true,
                // Stripe
                'stripe_webhook_secret'       => '',
                // Zapier
                'zapier_url_new_order'        => '',
                'zapier_url_new_user'         => '',
                'zapier_url_low_stock'        => '',
                // Cleanup
                'cleanup_schedule'            => 'weekly',
                'cleanup_orphaned_meta'       => true,
                'cleanup_old_transients'      => true,
                'cleanup_spam_comments'       => true,
                'cleanup_optimize_tables'     => false,
                'cleanup_revisions_days'      => 30,
                // Uptime
                'uptime_alert_email'          => '',
                'uptime_slack_webhook'        => '',
                'uptime_telegram_bot'         => '',
                'uptime_telegram_chat'        => '',
                // Login Log
                'login_log_retention_days'    => 90,
                // Activity Log
                'activity_log_retention_days' => 180,
                // Link Scanner
                'link_scanner_schedule'       => 'weekly',
                'link_scanner_internal'       => true,
                'link_scanner_alert_min'      => 1,
                'link_scanner_alert_email'    => '',
                'link_scanner_alert_telegram' => false,
                // Email Log Pro
                'email_log_backup_smtp_host'  => '',
                'email_log_backup_smtp_port'  => 587,
                'email_log_backup_smtp_user'  => '',
                'email_log_backup_smtp_pass'  => '',
                'email_log_pro_retention_days'=> 30,
                // Maintenance Pro
                'maintenance_pro_custom_html' => '',
                'maintenance_pro_title'       => '',
                'maintenance_pro_message'     => '',
                'maintenance_pro_countdown'   => false,
                'maintenance_pro_end_time'    => '',
                'maintenance_pro_allowed_ips' => '',
                // Dashboard Widgets
                'widgets_orders_origin'       => true,
                'widgets_quick_stats'         => true,
                // Two Factor
                'two_factor_roles'            => 'administrator',
                // Dashboard
                'health_refresh_seconds'      => 30,
                // Telegram Bot Notifications
                'telegram_bot_token'          => '',
                'telegram_chat_id'            => '',
                'telegram_notify_orders'      => true,
                'telegram_notify_logins'      => false,
                'telegram_notify_downtime'    => true,
                // WhatsApp 1-Click Direct Chat
                'whatsapp_admin_chat_enabled'     => false,
                'whatsapp_admin_template'         => "Hi {customer_name}, thank you for your order #{order_number} at {site_name}! We are preparing it for delivery.",
                'whatsapp_product_button_enabled' => false,
                'whatsapp_store_phone'            => '',
                'whatsapp_product_template'       => "Hi, I would like more details about {product_name} (SKU: {product_sku}) - {product_url}",
                // WebP Auto-Conversion
                'webp_quality'                => 82,
                // Cloudflare Cache Auto-Purge
                'cloudflare_api_token'        => '',
                'cloudflare_zone_id'          => '',
            ),
        );
    }

    public function all(): array {
        $saved = get_option( DANGO_UTILITIES_OPTION, array() );
        return $this->merge_defaults( self::defaults(), is_array( $saved ) ? $saved : array() );
    }

    public function section( string $section ): array {
        $settings = $this->all();
        return isset( $settings[ $section ] ) && is_array( $settings[ $section ] ) ? $settings[ $section ] : array();
    }

    public function get( string $section, string $key, $default = null ) {
        $section_values = $this->section( $section );
        return array_key_exists( $key, $section_values ) ? $section_values[ $key ] : $default;
    }

    public function is_module_enabled( string $module ): bool {
        $modules = $this->section( 'modules' );
        return ! empty( $modules[ $module ] );
    }

    /**
     * Persist settings submitted from a single tab's form.
     *
     * Each settings tab posts its own `<form>` containing only the fields
     * visible on that tab, so `$input` never contains the full settings
     * tree. To avoid wiping out every other tab's saved values, we layer
     * the incoming per-section data on top of the currently stored
     * settings before sanitizing, rather than starting from hardcoded
     * defaults. `$rendered_checkboxes` lists the field names of every
     * *editable* checkbox that was actually displayed on the submitted
     * tab, so checkboxes the user just unchecked (which browsers omit
     * from POST entirely) are correctly forced to false instead of
     * silently retaining their old stored value.
     */
    public function update( array $input, array $rendered_checkboxes = array() ): void {
        self::force_unchecked_checkboxes( $input, $rendered_checkboxes );

        $current = $this->all();
        $merged  = array();

        foreach ( self::defaults() as $section => $section_defaults ) {
            $current_section    = is_array( $current[ $section ] ?? null ) ? $current[ $section ] : array();
            $incoming_section    = ( isset( $input[ $section ] ) && is_array( $input[ $section ] ) ) ? $input[ $section ] : array();
            $merged[ $section ] = array_merge( $current_section, $incoming_section );
        }

        $clean = self::sanitize( $merged );
        update_option( DANGO_UTILITIES_OPTION, $clean, false );

        // The My Account tab's address lives in the rewrite rules: rebuild them
        // on the next request whenever it can have changed.
        $was = array( $current['modules']['frontend_posts'] ?? false, $current['frontend_posts']['account_tab'] ?? true, $current['frontend_posts']['account_slug'] ?? '' );
        $now = array( $clean['modules']['frontend_posts'], $clean['frontend_posts']['account_tab'], $clean['frontend_posts']['account_slug'] );
        if ( $was !== $now ) {
            update_option( 'dango_utilities_fp_flush', 1, false );
        }
    }

    /**
     * Given field names like `dango_utilities_settings[woocommerce][password_strength_enabled]`,
     * ensure the corresponding nested key exists in $input (set to '0' if
     * absent) so an unchecked checkbox is treated as an explicit "off"
     * rather than "not part of this submission".
     */
    private static function force_unchecked_checkboxes( array &$input, array $names ): void {
        foreach ( $names as $name ) {
            if ( ! preg_match_all( '/\[([^\]]*)\]/', $name, $matches ) || empty( $matches[1] ) ) {
                continue;
            }

            $path = $matches[1];
            $last = count( $path ) - 1;
            $ref  = &$input;

            foreach ( $path as $i => $segment ) {
                if ( '' === $segment ) {
                    continue 2;
                }

                if ( $i === $last ) {
                    if ( ! isset( $ref[ $segment ] ) ) {
                        $ref[ $segment ] = '0';
                    }
                } else {
                    if ( ! isset( $ref[ $segment ] ) || ! is_array( $ref[ $segment ] ) ) {
                        $ref[ $segment ] = array();
                    }
                    $ref = &$ref[ $segment ];
                }
            }
            unset( $ref );
        }
    }

    public static function sanitize( array $input ): array {
        $defaults = self::defaults();
        $out      = $defaults;

        foreach ( $defaults['modules'] as $module => $enabled ) {
            $out['modules'][ $module ] = ! empty( $input['modules'][ $module ] );
        }

        // An add-on's modules (registered through dango_utilities_modules) keep
        // their on/off switch without this plugin naming them: any well-formed
        // key is stored as a plain boolean. Only modules in the module map are
        // ever loaded, so a stray key does nothing — and keeping the flags of a
        // deactivated add-on means switching it back on restores its modules.
        $extra = 0;
        foreach ( (array) ( $input['modules'] ?? array() ) as $module => $enabled ) {
            if ( ! is_string( $module ) || isset( $out['modules'][ $module ] ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $module ) || ++$extra > 200 ) {
                continue;
            }
            $out['modules'][ $module ] = ! empty( $enabled );
        }

        $out['performance']['heartbeat_control']    = ( in_array( $input['performance']['heartbeat_control'] ?? 'default', array( 'default', '60s', '120s', 'disable' ), true ) ) ? $input['performance']['heartbeat_control'] : 'default';
        $out['performance']['limit_revisions']      = max( 0, absint( $input['performance']['limit_revisions'] ?? 0 ) );
        $out['performance']['remove_query_strings'] = ! empty( $input['performance']['remove_query_strings'] );
        $out['performance']['disable_emojis']       = ! empty( $input['performance']['disable_emojis'] );
        $out['performance']['disable_embeds']       = ! empty( $input['performance']['disable_embeds'] );
        $out['performance']['disable_jquery_migrate']  = ! empty( $input['performance']['disable_jquery_migrate'] );
        $out['performance']['disable_guest_dashicons'] = ! empty( $input['performance']['disable_guest_dashicons'] );
        $out['performance']['debug_log_enabled']    = ! empty( $input['performance']['debug_log_enabled'] );

        $sec = $input['security'] ?? array();
        foreach ( array( 'disable_xmlrpc', 'disable_file_editor', 'hide_wp_version', 'disable_pingbacks', 'disable_app_passwords' ) as $key ) {
            $out['security'][ $key ] = ! empty( $sec[ $key ] );
        }

        $out['diagnostics']['cache_ttfb_minutes']       = max( 1, absint( $input['diagnostics']['cache_ttfb_minutes'] ?? $defaults['diagnostics']['cache_ttfb_minutes'] ) );
        $out['diagnostics']['dashboard_widget_enabled'] = ! empty( $input['diagnostics']['dashboard_widget_enabled'] );

        $out['cron_manager']['view_capability']   = sanitize_key( $input['cron_manager']['view_capability'] ?? 'manage_options' );

        $woo = $input['woocommerce'] ?? array();
        foreach ( array( 'password_strength_enabled', 'password_require_uppercase', 'password_require_lowercase', 'password_require_number', 'password_require_special', 'password_hide_hint', 'password_hide_emoticons', 'terms_checked_enabled', 'empty_cart_button', 'auto_update_cart', 'remove_added_to_cart', 'autocomplete_virtual', 'format_phone_checkout', 'phone_validation_strict', 'auto_delete_product_images', 'quarantine_deleted_images', 'scan_orphaned_media', 'trashed_order_alerts', 'order_customer_link', 'shipping_enabled' ) as $key ) {
            $out['woocommerce'][ $key ] = ! empty( $woo[ $key ] );
        }
        $out['woocommerce']['password_policy_preset']     = in_array( $woo['password_policy_preset'] ?? 'balanced', array( 'relaxed', 'balanced', 'strict', 'custom' ), true )
            ? $woo['password_policy_preset'] : 'balanced';
        $out['woocommerce']['password_min_length']        = min( 64, max( 0, absint( $woo['password_min_length'] ?? 0 ) ) );
        $out['woocommerce']['password_min_strength']      = min( 4, max( 0, absint( $woo['password_min_strength'] ?? 3 ) ) );
        $out['woocommerce']['password_label_short']       = sanitize_text_field( $woo['password_label_short'] ?? $defaults['woocommerce']['password_label_short'] );
        $out['woocommerce']['password_label_bad']         = sanitize_text_field( $woo['password_label_bad'] ?? $defaults['woocommerce']['password_label_bad'] );
        $out['woocommerce']['password_label_good']        = sanitize_text_field( $woo['password_label_good'] ?? $defaults['woocommerce']['password_label_good'] );
        $out['woocommerce']['password_label_strong']      = sanitize_text_field( $woo['password_label_strong'] ?? $defaults['woocommerce']['password_label_strong'] );
        $out['woocommerce']['password_hint']              = sanitize_text_field( $woo['password_hint'] ?? $defaults['woocommerce']['password_hint'] );
        $out['woocommerce']['password_color_short']       = sanitize_hex_color( $woo['password_color_short'] ?? $defaults['woocommerce']['password_color_short'] );
        $out['woocommerce']['password_color_bad']         = sanitize_hex_color( $woo['password_color_bad'] ?? $defaults['woocommerce']['password_color_bad'] );
        $out['woocommerce']['password_color_good']        = sanitize_hex_color( $woo['password_color_good'] ?? $defaults['woocommerce']['password_color_good'] );
        $out['woocommerce']['password_color_strong']      = sanitize_hex_color( $woo['password_color_strong'] ?? $defaults['woocommerce']['password_color_strong'] );
        $out['woocommerce']['password_color_error']       = sanitize_hex_color( $woo['password_color_error'] ?? $defaults['woocommerce']['password_color_error'] );
        $out['woocommerce']['trashed_order_recipients']   = self::sanitize_email_list( $woo['trashed_order_recipients'] ?? get_option( 'admin_email' ) );
        $out['woocommerce']['trashed_order_sender_name']  = sanitize_text_field( $woo['trashed_order_sender_name'] ?? $defaults['woocommerce']['trashed_order_sender_name'] );
        $out['woocommerce']['trashed_order_sender_email'] = sanitize_email( $woo['trashed_order_sender_email'] ?? get_option( 'admin_email' ) );
        $out['woocommerce']['shipping_methods']           = self::sanitize_key_list( $woo['shipping_methods'] ?? 'flat_rate' );
        $out['woocommerce']['shipping_currency_label']    = sanitize_text_field( $woo['shipping_currency_label'] ?? '' );
        $out['woocommerce']['shipping_extra_per_kg']      = max( 0, (float) ( $woo['shipping_extra_per_kg'] ?? 200 ) );
        // Legacy fields retained so older saved data / filters still resolve.
        $out['woocommerce']['shipping_base_half_kg']      = max( 0, (float) ( $woo['shipping_base_half_kg'] ?? 250 ) );
        $out['woocommerce']['shipping_base_one_kg']       = max( 0, (float) ( $woo['shipping_base_one_kg'] ?? 400 ) );
        $out['woocommerce']['shipping_bands']             = self::sanitize_shipping_bands( $woo['shipping_bands'] ?? null, $defaults['woocommerce']['shipping_bands'] );

        $orders = $input['order_analytics'] ?? array();
        $out['order_analytics']['view_capability']        = sanitize_key( $orders['view_capability'] ?? 'manage_woocommerce' );
        $out['order_analytics']['cache_duration_minutes'] = max( 5, min( 1440, absint( $orders['cache_duration_minutes'] ?? 60 ) ) );

        $search = $input['search_analytics'] ?? array();
        $out['search_analytics']['dashboard_widget_enabled'] = ! empty( $search['dashboard_widget_enabled'] );
        $out['search_analytics']['view_capability']          = sanitize_key( $search['view_capability'] ?? 'manage_options' );
        $out['search_analytics']['ignore_admin_searches']    = ! empty( $search['ignore_admin_searches'] );
        $out['search_analytics']['ignore_roles']             = self::sanitize_key_list( $search['ignore_roles'] ?? '' );
        $out['search_analytics']['ignore_bots']              = ! empty( $search['ignore_bots'] );
        $out['search_analytics']['verbose_details']          = ! empty( $search['verbose_details'] );
        $out['search_analytics']['filter_words']             = sanitize_textarea_field( $search['filter_words'] ?? '' );
        $out['search_analytics']['min_term_length']          = max( 0, min( 20, absint( $search['min_term_length'] ?? 2 ) ) );
        $out['search_analytics']['summary_retention_days']   = max( 1, absint( $search['summary_retention_days'] ?? 90 ) );
        $out['search_analytics']['recent_retention_days']    = max( 1, absint( $search['recent_retention_days'] ?? 30 ) );
        $out['search_analytics']['recent_history_limit']     = max( 10, min( 10000, absint( $search['recent_history_limit'] ?? 500 ) ) );

        $fp  = $input['frontend_posts'] ?? array();
        $fpd = $defaults['frontend_posts'];
        $pick = static function ( string $key, array $allowed ) use ( $fp, $fpd ): string {
            return in_array( (string) ( $fp[ $key ] ?? '' ), $allowed, true ) ? (string) $fp[ $key ] : $fpd[ $key ];
        };
        $out['frontend_posts']['writer_roles']   = self::sanitize_key_list( $fp['writer_roles'] ?? '' );
        $out['frontend_posts']['new_status']     = $pick( 'new_status', array( 'pending', 'publish' ) );
        $out['frontend_posts']['edit_published'] = $pick( 'edit_published', array( 'review', 'locked', 'live' ) );
        $out['frontend_posts']['delete']         = $pick( 'delete', array( 'unpublished', 'any', 'none' ) );
        $out['frontend_posts']['daily_limit']    = min( 100, absint( $fp['daily_limit'] ?? $fpd['daily_limit'] ) );
        $out['frontend_posts']['featured_image'] = $pick( 'featured_image', array( 'optional', 'required', 'off' ) );
        $out['frontend_posts']['max_upload_mb']  = (float) max( 0.5, min( 50, round( (float) ( $fp['max_upload_mb'] ?? $fpd['max_upload_mb'] ), 1 ) ) );
        $out['frontend_posts']['categories']     = $pick( 'categories', array( 'single', 'multiple', 'off' ) );
        $out['frontend_posts']['allowed_cats']   = implode( ',', array_filter( array_map( 'absint', explode( ',', self::sanitize_key_list( $fp['allowed_cats'] ?? '' ) ) ) ) );
        $out['frontend_posts']['tags']           = $pick( 'tags', array( 'new', 'existing', 'off' ) );
        $out['frontend_posts']['page_id']        = absint( $fp['page_id'] ?? 0 );
        $out['frontend_posts']['account_title']  = sanitize_text_field( $fp['account_title'] ?? $fpd['account_title'] );
        $slug = sanitize_title( (string) ( $fp['account_slug'] ?? '' ) );
        $out['frontend_posts']['account_slug']   = '' !== $slug ? $slug : $fpd['account_slug'];
        $out['frontend_posts']['notify_to']      = self::sanitize_email_list( (string) ( $fp['notify_to'] ?? '' ) );
        // Default-on boxes: a key that never arrived (another tab saved) keeps its value.
        foreach ( array( 'excerpt', 'nofollow_links', 'account_tab', 'write_button', 'notify_admin', 'notify_writer', 'notify_sent_back' ) as $key ) {
            $out['frontend_posts'][ $key ] = array_key_exists( $key, $fp ) ? ! empty( $fp[ $key ] ) : $fpd[ $key ];
        }

        $out['data_purging']['delete_settings_on_uninstall'] = ! empty( $input['data_purging']['delete_settings_on_uninstall'] );
        $out['data_purging']['auto_maintenance_enabled']     = ! empty( $input['data_purging']['auto_maintenance_enabled'] );
        $out['data_purging']['pro_log_retention_days']       = max( 1, absint( $input['data_purging']['pro_log_retention_days'] ?? 90 ) );

        $extra = $input['extra_tools'] ?? array();
        foreach ( array( 'admin_notice_manager_enabled', 'login_security_enabled', 'admin_alerts_enabled', 'maintenance_mode_enabled', 'inventory_export_enabled', 'safe_headers_enabled', 'email_log_enabled' ) as $key ) {
            $out['extra_tools'][ $key ] = ! empty( $extra[ $key ] );
        }
        $out['extra_tools']['admin_notice_scope']       = sanitize_key( $extra['admin_notice_scope'] ?? 'dango' );
        $out['extra_tools']['admin_notice_selectors']   = sanitize_textarea_field( $extra['admin_notice_selectors'] ?? '' );
        $out['extra_tools']['failed_login_alert_email'] = sanitize_email( $extra['failed_login_alert_email'] ?? get_option( 'admin_email' ) );
        $out['extra_tools']['maintenance_message']      = sanitize_textarea_field( $extra['maintenance_message'] ?? $defaults['extra_tools']['maintenance_message'] );
        $out['extra_tools']['email_log_limit']          = max( 10, min( 500, absint( $extra['email_log_limit'] ?? 50 ) ) );

        // Pro settings
        $pro = $input['pro_settings'] ?? array();

        // Cache Warmup
        $out['pro_settings']['cache_warmup_urls']     = sanitize_textarea_field( $pro['cache_warmup_urls'] ?? '' );
        $out['pro_settings']['cache_warmup_schedule'] = in_array( $pro['cache_warmup_schedule'] ?? 'daily', array( 'daily', 'twicedaily', 'weekly' ), true )
            ? $pro['cache_warmup_schedule'] : 'daily';

        // Report Generator
        $out['pro_settings']['report_recipients']     = sanitize_textarea_field( $pro['report_recipients'] ?? '' );
        $out['pro_settings']['report_frequency']      = in_array( $pro['report_frequency'] ?? 'weekly', array( 'weekly', 'monthly' ), true )
            ? $pro['report_frequency'] : 'weekly';
        $out['pro_settings']['report_include_search'] = ! empty( $pro['report_include_search'] );
        $out['pro_settings']['report_include_health'] = ! empty( $pro['report_include_health'] );
        $out['pro_settings']['report_include_updates'] = array_key_exists( 'report_include_updates', $pro ) ? ! empty( $pro['report_include_updates'] ) : true;

        // File Integrity
        $out['pro_settings']['integrity_alert_email']   = sanitize_email( $pro['integrity_alert_email'] ?? '' );
        $out['pro_settings']['integrity_check_core']    = ! empty( $pro['integrity_check_core'] );
        $out['pro_settings']['integrity_check_plugins'] = ! empty( $pro['integrity_check_plugins'] );
        $out['pro_settings']['integrity_check_themes']  = ! empty( $pro['integrity_check_themes'] );

        // Harden
        $out['pro_settings']['harden_block_user_enum']    = ! empty( $pro['harden_block_user_enum'] );
        $out['pro_settings']['harden_limit_logins']       = ! empty( $pro['harden_limit_logins'] );
        $out['pro_settings']['harden_login_max_attempts'] = max( 1, absint( $pro['harden_login_max_attempts'] ?? 5 ) );
        $out['pro_settings']['harden_login_lockout_mins'] = max( 1, absint( $pro['harden_login_lockout_mins'] ?? 30 ) );
        $out['pro_settings']['harden_login_allowlist_ips'] = sanitize_textarea_field( $pro['harden_login_allowlist_ips'] ?? '' );
        $out['pro_settings']['harden_pw_min_length']      = max( 0, min( 64, absint( $pro['harden_pw_min_length'] ?? 8 ) ) );
        $out['pro_settings']['harden_pw_require_upper']   = ! empty( $pro['harden_pw_require_upper'] );
        $out['pro_settings']['harden_pw_require_number']  = ! empty( $pro['harden_pw_require_number'] );
        $out['pro_settings']['harden_pw_require_symbol']  = ! empty( $pro['harden_pw_require_symbol'] );
        $out['pro_settings']['harden_pw_expire_days']     = max( 0, absint( $pro['harden_pw_expire_days'] ?? 0 ) );
        $out['pro_settings']['harden_pw_breach_check']    = ! empty( $pro['harden_pw_breach_check'] );

        // CAPTCHA / Turnstile
        /**
         * CAPTCHA providers this install accepts. Cloudflare Turnstile is the
         * one this plugin implements; an add-on that implements another
         * provider adds its own id here.
         *
         * @param string[] $providers Accepted provider ids.
         */
        $captcha_providers                              = (array) apply_filters( 'dango_utilities_captcha_providers', array( 'turnstile' ) );
        $out['pro_settings']['captcha_provider']        = in_array( $pro['captcha_provider'] ?? 'turnstile', $captcha_providers, true )
            ? sanitize_key( $pro['captcha_provider'] ) : 'turnstile';
        $out['pro_settings']['captcha_site_key']         = sanitize_text_field( $pro['captcha_site_key'] ?? '' );
        $out['pro_settings']['captcha_secret_key']       = sanitize_text_field( $pro['captcha_secret_key'] ?? '' );
        $out['pro_settings']['captcha_on_login']         = ! empty( $pro['captcha_on_login'] );
        $out['pro_settings']['captcha_on_register']      = ! empty( $pro['captcha_on_register'] );
        $out['pro_settings']['captcha_on_comments']      = ! empty( $pro['captcha_on_comments'] );
        $out['pro_settings']['captcha_on_lost_password'] = ! empty( $pro['captcha_on_lost_password'] );
        $out['pro_settings']['captcha_theme']            = in_array( $pro['captcha_theme'] ?? 'auto', array( 'auto', 'light', 'dark' ), true )
            ? $pro['captcha_theme'] : 'auto';
        $out['pro_settings']['captcha_score_threshold']  = max( 0.0, min( 1.0, (float) ( $pro['captcha_score_threshold'] ?? 0.5 ) ) );
        $out['pro_settings']['captcha_on_woo_login']     = ! empty( $pro['captcha_on_woo_login'] );
        $out['pro_settings']['captcha_on_woo_checkout']  = ! empty( $pro['captcha_on_woo_checkout'] );
        $out['pro_settings']['captcha_ip_allowlist']     = sanitize_textarea_field( $pro['captcha_ip_allowlist'] ?? '' );

        // SVG Upload Sanitizer
        $out['pro_settings']['svg_sanitize_on_upload'] = ! empty( $pro['svg_sanitize_on_upload'] );

        // Slow Query Log
        $out['pro_settings']['slow_query_threshold_ms']   = max( 1, absint( $pro['slow_query_threshold_ms'] ?? 200 ) );
        $out['pro_settings']['slow_query_retention_days'] = max( 1, absint( $pro['slow_query_retention_days'] ?? 14 ) );

        // Post Cloner
        $out['pro_settings']['post_cloner_post_types'] = self::sanitize_key_list( $pro['post_cloner_post_types'] ?? '' );
        $out['pro_settings']['post_cloner_copy_meta']  = ! empty( $pro['post_cloner_copy_meta'] );
        $out['pro_settings']['post_cloner_copy_terms'] = ! empty( $pro['post_cloner_copy_terms'] );
        $out['pro_settings']['post_cloner_status']     = in_array( $pro['post_cloner_status'] ?? 'draft', array( 'draft', 'pending', 'publish' ), true )
            ? $pro['post_cloner_status'] : 'draft';

        // Abandoned Cart Recovery
        $out['pro_settings']['ac_timeout_minutes']     = max( 1, absint( $pro['ac_timeout_minutes'] ?? 60 ) );
        $out['pro_settings']['ac_email_delay_minutes'] = max( 1, absint( $pro['ac_email_delay_minutes'] ?? 120 ) );
        $out['pro_settings']['ac_email_subject']       = sanitize_text_field( $pro['ac_email_subject'] ?? $defaults['pro_settings']['ac_email_subject'] );
        $out['pro_settings']['ac_email_body']          = wp_kses_post( $pro['ac_email_body'] ?? $defaults['pro_settings']['ac_email_body'] );
        $out['pro_settings']['ac_reminder_count']      = max( 1, min( 5, absint( $pro['ac_reminder_count'] ?? 1 ) ) );

        // Discord Webhooks
        $out['pro_settings']['discord_webhook_url']      = esc_url_raw( $pro['discord_webhook_url'] ?? '' );
        $out['pro_settings']['discord_on_new_order']     = ! empty( $pro['discord_on_new_order'] );
        $out['pro_settings']['discord_on_new_user']      = ! empty( $pro['discord_on_new_user'] );
        $out['pro_settings']['discord_on_uptime_alert']  = ! empty( $pro['discord_on_uptime_alert'] );
        $out['pro_settings']['discord_on_login_failure'] = ! empty( $pro['discord_on_login_failure'] );

        // Web Push Notifications
        $out['pro_settings']['web_push_vapid_public']  = sanitize_text_field( $pro['web_push_vapid_public'] ?? '' );
        $out['pro_settings']['web_push_vapid_private'] = sanitize_text_field( $pro['web_push_vapid_private'] ?? '' );
        $out['pro_settings']['web_push_prompt_delay']  = max( 0, absint( $pro['web_push_prompt_delay'] ?? 5 ) );

        // GDPR Cookie Banner
        $out['pro_settings']['gdpr_banner_text']        = wp_kses_post( $pro['gdpr_banner_text'] ?? $defaults['pro_settings']['gdpr_banner_text'] );
        $out['pro_settings']['gdpr_accept_label']       = sanitize_text_field( $pro['gdpr_accept_label'] ?? 'Accept' );
        $out['pro_settings']['gdpr_decline_label']      = sanitize_text_field( $pro['gdpr_decline_label'] ?? 'Decline' );
        $out['pro_settings']['gdpr_policy_url']         = esc_url_raw( $pro['gdpr_policy_url'] ?? '' );
        $out['pro_settings']['gdpr_enable_analytics']   = ! empty( $pro['gdpr_enable_analytics'] );
        $out['pro_settings']['gdpr_enable_marketing']   = ! empty( $pro['gdpr_enable_marketing'] );
        $out['pro_settings']['gdpr_auto_block_scripts'] = ! empty( $pro['gdpr_auto_block_scripts'] );

        // Registration Approval
        $out['pro_settings']['reg_approval_email']         = sanitize_email( $pro['reg_approval_email'] ?? get_option( 'admin_email' ) );
        $out['pro_settings']['reg_approval_email_subject'] = sanitize_text_field( $pro['reg_approval_email_subject'] ?? $defaults['pro_settings']['reg_approval_email_subject'] );
        $out['pro_settings']['reg_auto_reject_days']       = max( 0, absint( $pro['reg_auto_reject_days'] ?? 0 ) );

        // Firewall
        $out['pro_settings']['firewall_rest_rate_limit']   = ! empty( $pro['firewall_rest_rate_limit'] );
        $out['pro_settings']['firewall_rest_rate_per_min'] = max( 1, absint( $pro['firewall_rest_rate_per_min'] ?? 60 ) );
        $out['pro_settings']['firewall_ip_whitelist']      = sanitize_textarea_field( $pro['firewall_ip_whitelist'] ?? '' );
        $out['pro_settings']['firewall_ip_blacklist']      = sanitize_textarea_field( $pro['firewall_ip_blacklist'] ?? '' );

        // GA4
        $out['pro_settings']['ga4_measurement_id']      = sanitize_text_field( $pro['ga4_measurement_id'] ?? '' );
        $out['pro_settings']['ga4_api_secret']          = sanitize_text_field( $pro['ga4_api_secret'] ?? '' );
        $out['pro_settings']['ga4_track_searches']      = ! empty( $pro['ga4_track_searches'] );
        $out['pro_settings']['ga4_track_purchases']     = ! empty( $pro['ga4_track_purchases'] );
        $out['pro_settings']['ga4_track_registrations'] = ! empty( $pro['ga4_track_registrations'] );

        // Stripe
        $out['pro_settings']['stripe_webhook_secret'] = sanitize_text_field( $pro['stripe_webhook_secret'] ?? '' );

        // Zapier
        $out['pro_settings']['zapier_url_new_order'] = esc_url_raw( $pro['zapier_url_new_order'] ?? '' );
        $out['pro_settings']['zapier_url_new_user']  = esc_url_raw( $pro['zapier_url_new_user'] ?? '' );
        $out['pro_settings']['zapier_url_low_stock'] = esc_url_raw( $pro['zapier_url_low_stock'] ?? '' );

        // Cleanup
        $out['pro_settings']['cleanup_schedule']       = in_array( $pro['cleanup_schedule'] ?? 'weekly', array( 'daily', 'twicedaily', 'weekly' ), true )
            ? $pro['cleanup_schedule'] : 'weekly';
        $out['pro_settings']['cleanup_orphaned_meta']  = ! empty( $pro['cleanup_orphaned_meta'] );
        $out['pro_settings']['cleanup_old_transients'] = ! empty( $pro['cleanup_old_transients'] );
        $out['pro_settings']['cleanup_spam_comments']  = ! empty( $pro['cleanup_spam_comments'] );
        $out['pro_settings']['cleanup_optimize_tables'] = ! empty( $pro['cleanup_optimize_tables'] );
        $out['pro_settings']['cleanup_revisions_days'] = max( 1, absint( $pro['cleanup_revisions_days'] ?? 30 ) );

        // Uptime
        $out['pro_settings']['uptime_alert_email']    = sanitize_email( $pro['uptime_alert_email'] ?? '' );
        $out['pro_settings']['uptime_slack_webhook']  = esc_url_raw( $pro['uptime_slack_webhook'] ?? '' );
        $out['pro_settings']['uptime_telegram_bot']   = sanitize_text_field( $pro['uptime_telegram_bot'] ?? '' );
        $out['pro_settings']['uptime_telegram_chat']  = sanitize_text_field( $pro['uptime_telegram_chat'] ?? '' );

        // Login Log
        $out['pro_settings']['login_log_retention_days'] = max( 1, absint( $pro['login_log_retention_days'] ?? 90 ) );

        // Activity Log
        $out['pro_settings']['activity_log_retention_days'] = max( 1, absint( $pro['activity_log_retention_days'] ?? 180 ) );

        // Link Scanner
        $out['pro_settings']['link_scanner_schedule'] = in_array( $pro['link_scanner_schedule'] ?? 'weekly', array( 'daily', 'twicedaily', 'weekly' ), true )
            ? $pro['link_scanner_schedule'] : 'weekly';
        $out['pro_settings']['link_scanner_internal'] = ! empty( $pro['link_scanner_internal'] );
        $out['pro_settings']['link_scanner_alert_min']      = min( 10000, absint( $pro['link_scanner_alert_min'] ?? 1 ) );
        $out['pro_settings']['link_scanner_alert_email']    = sanitize_email( $pro['link_scanner_alert_email'] ?? '' );
        $out['pro_settings']['link_scanner_alert_telegram'] = ! empty( $pro['link_scanner_alert_telegram'] );

        // Email Log Pro
        $out['pro_settings']['email_log_backup_smtp_host']   = sanitize_text_field( $pro['email_log_backup_smtp_host'] ?? '' );
        $out['pro_settings']['email_log_backup_smtp_port']   = absint( $pro['email_log_backup_smtp_port'] ?? 587 );
        $out['pro_settings']['email_log_backup_smtp_user']   = sanitize_text_field( $pro['email_log_backup_smtp_user'] ?? '' );
        $out['pro_settings']['email_log_backup_smtp_pass']   = sanitize_text_field( $pro['email_log_backup_smtp_pass'] ?? '' );
        $out['pro_settings']['email_log_pro_retention_days'] = max( 1, absint( $pro['email_log_pro_retention_days'] ?? 30 ) );

        // Maintenance Pro
        $out['pro_settings']['maintenance_pro_custom_html'] = wp_kses_post( $pro['maintenance_pro_custom_html'] ?? '' );
        $out['pro_settings']['maintenance_pro_title']       = sanitize_text_field( $pro['maintenance_pro_title'] ?? '' );
        $out['pro_settings']['maintenance_pro_message']     = sanitize_textarea_field( $pro['maintenance_pro_message'] ?? '' );
        $out['pro_settings']['maintenance_pro_countdown']   = ! empty( $pro['maintenance_pro_countdown'] );
        $out['pro_settings']['maintenance_pro_end_time']    = sanitize_text_field( $pro['maintenance_pro_end_time'] ?? '' );
        $out['pro_settings']['maintenance_pro_allowed_ips'] = sanitize_textarea_field( $pro['maintenance_pro_allowed_ips'] ?? '' );

        // Dashboard Widgets
        $out['pro_settings']['widgets_orders_origin'] = ! empty( $pro['widgets_orders_origin'] );
        $out['pro_settings']['widgets_quick_stats']   = ! empty( $pro['widgets_quick_stats'] );

        // Two Factor
        $out['pro_settings']['two_factor_roles'] = self::sanitize_key_list( $pro['two_factor_roles'] ?? 'administrator' );

        // Health Dashboard
        $out['pro_settings']['health_refresh_seconds'] = max( 5, absint( $pro['health_refresh_seconds'] ?? 30 ) );

        // Telegram Bot Notifications
        $out['pro_settings']['telegram_bot_token']       = sanitize_text_field( $pro['telegram_bot_token'] ?? '' );
        $out['pro_settings']['telegram_chat_id']         = sanitize_text_field( $pro['telegram_chat_id'] ?? '' );
        $out['pro_settings']['telegram_notify_orders']   = ! empty( $pro['telegram_notify_orders'] );
        $out['pro_settings']['telegram_notify_logins']   = ! empty( $pro['telegram_notify_logins'] );
        $out['pro_settings']['telegram_notify_downtime'] = ! empty( $pro['telegram_notify_downtime'] );

        // WhatsApp 1-Click Direct Chat
        $out['pro_settings']['whatsapp_admin_chat_enabled']     = ! empty( $pro['whatsapp_admin_chat_enabled'] );
        $out['pro_settings']['whatsapp_admin_template']         = sanitize_textarea_field( $pro['whatsapp_admin_template'] ?? $defaults['pro_settings']['whatsapp_admin_template'] );
        $out['pro_settings']['whatsapp_product_button_enabled'] = ! empty( $pro['whatsapp_product_button_enabled'] );
        $out['pro_settings']['whatsapp_store_phone']            = sanitize_text_field( $pro['whatsapp_store_phone'] ?? '' );
        $out['pro_settings']['whatsapp_product_template']       = sanitize_textarea_field( $pro['whatsapp_product_template'] ?? $defaults['pro_settings']['whatsapp_product_template'] );

        // WebP Auto-Conversion
        $out['pro_settings']['webp_quality'] = max( 10, min( 100, absint( $pro['webp_quality'] ?? 82 ) ) );

        // Cloudflare Cache Auto-Purge
        $out['pro_settings']['cloudflare_api_token'] = sanitize_text_field( $pro['cloudflare_api_token'] ?? '' );
        $out['pro_settings']['cloudflare_zone_id']   = sanitize_text_field( $pro['cloudflare_zone_id'] ?? '' );

        /**
         * Sanitize settings an installed add-on draws itself (see the
         * dango_utilities_settings_sections action). Keys not returned here are
         * not saved.
         *
         * @param array $sanitized Sanitized pro_settings so far.
         * @param array $raw       The submitted (merged) pro_settings.
         */
        $out['pro_settings'] = (array) apply_filters( 'dango_utilities_sanitize_pro_settings', $out['pro_settings'], is_array( $pro ) ? $pro : array() );

        // An add-on that is deactivated, or briefly unlicensed, is not there to
        // sanitize its own keys — keep what it saved rather than wiping its
        // configuration on the next save of any tab.
        foreach ( ( is_array( $pro ) ? $pro : array() ) as $key => $value ) {
            if ( ! array_key_exists( $key, $out['pro_settings'] ) && is_string( $key ) && preg_match( '/^[a-z0-9_]+$/', $key ) && is_scalar( $value ) ) {
                $out['pro_settings'][ $key ] = is_string( $value ) ? sanitize_textarea_field( $value ) : $value;
            }
        }

        return $out;
    }

    public function has_any_extra_tool_enabled(): bool {
        $extra = $this->section( 'extra_tools' );
        foreach ( array( 'admin_notice_manager_enabled', 'login_security_enabled', 'admin_alerts_enabled', 'maintenance_mode_enabled', 'inventory_export_enabled', 'safe_headers_enabled', 'email_log_enabled' ) as $key ) {
            if ( ! empty( $extra[ $key ] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalise a set of slugs — roles, post types — to a comma-separated
     * string of valid keys.
     *
     * Accepts three shapes, because all three occur:
     *
     *   array( 'administrator' => '1' )  the checkbox grid in the admin
     *   'administrator, editor'          typed into the text field this replaced
     *   '0'                              the marker meaning "shown, none ticked"
     *
     * The stored format stays a comma-separated string so that everything
     * already reading these values — including an add-on build older than this
     * one — keeps working unchanged.
     */
    private static function sanitize_key_list( $value ): string {
        if ( is_array( $value ) ) {
            // The checkbox grid posts key => '1' for ticked boxes only.
            $keys = array_keys( array_filter( $value ) );
        } elseif ( '0' === $value || '' === $value || null === $value ) {
            // Rendered, with nothing ticked. Not the same as "not submitted",
            // which never reaches here — update() layers the stored value in
            // first, and only a rendered control marks itself as clearable.
            $keys = array();
        } else {
            $keys = explode( ',', (string) $value );
        }

        $keys = array_filter( array_map( 'sanitize_key', array_map( 'trim', $keys ) ) );

        return implode( ',', array_unique( $keys ) );
    }

    public static function sanitize_email_list( string $emails ): string {
        $clean = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $emails ) ) );
        return implode( ', ', array_unique( $clean ) );
    }

    private function merge_defaults( array $defaults, array $saved ): array {
        foreach ( $defaults as $key => $value ) {
            if ( is_array( $value ) && ! self::is_list( $value ) ) {
                $saved[ $key ] = $this->merge_defaults( $value, isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array() );
            } elseif ( ! array_key_exists( $key, $saved ) ) {
                // List-style arrays (e.g. shipping_bands) are treated as whole leaf values,
                // never merged per-index, so a shorter saved list is not padded from defaults.
                $saved[ $key ] = $value;
            }
        }

        return $saved;
    }

    private static function is_list( array $arr ): bool {
        if ( array() === $arr ) {
            return true;
        }
        return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
    }

    /**
     * Sanitize the repeatable weight-band table posted from the admin UI.
     * Accepts either the nested [ ['max'=>..,'cost'=>..], ... ] shape or the
     * parallel-array shape ( [ 'max' => [..], 'cost' => [..] ] ) the JS repeater posts.
     * Returns a list of bands sorted ascending by max; falls back to $fallback if empty.
     */
    private static function sanitize_shipping_bands( $raw, array $fallback ): array {
        $bands = array();

        if ( is_array( $raw ) && isset( $raw['max'] ) && is_array( $raw['max'] ) ) {
            $costs = isset( $raw['cost'] ) && is_array( $raw['cost'] ) ? array_values( $raw['cost'] ) : array();
            foreach ( array_values( $raw['max'] ) as $i => $max ) {
                $bands[] = array( 'max' => $max, 'cost' => $costs[ $i ] ?? 0 );
            }
        } elseif ( is_array( $raw ) ) {
            foreach ( $raw as $band ) {
                if ( is_array( $band ) ) {
                    $bands[] = array( 'max' => $band['max'] ?? 0, 'cost' => $band['cost'] ?? 0 );
                }
            }
        }

        $clean = array();
        foreach ( $bands as $band ) {
            $max  = round( max( 0, (float) $band['max'] ), 3 );
            $cost = max( 0, (float) $band['cost'] );
            if ( $max > 0 ) {
                $clean[] = array( 'max' => $max, 'cost' => $cost );
            }
        }

        if ( empty( $clean ) ) {
            return $fallback;
        }

        usort( $clean, static function ( $a, $b ) {
            return $a['max'] <=> $b['max'];
        } );

        return array_values( $clean );
    }
}
