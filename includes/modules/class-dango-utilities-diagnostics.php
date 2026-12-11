<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Diagnostics {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action( 'admin_post_dango_utilities_test_email', array( $this, 'test_email' ) );
        add_action( 'admin_post_dango_utilities_flush_cache', array( $this, 'flush_cache' ) );
        add_action( 'admin_post_dango_utilities_phpinfo', array( $this, 'phpinfo' ) );

        if ( $this->settings->get( 'diagnostics', 'dashboard_widget_enabled', false ) ) {
            add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
        }
    }

    public function render_admin(): void {
        echo '<h2>' . esc_html__( 'System Diagnostics & Health Benchmarks', 'dango-system-utilities' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Detailed site, server, database, and WooCommerce diagnostics with WordPress/WooCommerce default and recommended values for easy comparison.', 'dango-system-utilities' ) . '</p>';

        if ( isset( $_GET['email_ok'] ) ) {
            /* translators: %d: milliseconds */
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Test email delivered in %d ms.', 'dango-system-utilities' ), absint( $_GET['email_ok'] ) ) ) . '</p></div>';
        }
        if ( isset( $_GET['email_fail'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Test email failed to send. Please check your mail/SMTP server configuration.', 'dango-system-utilities' ) . '</p></div>';
        }
        if ( isset( $_GET['cache_flushed'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Object cache and diagnostics transients flushed successfully.', 'dango-system-utilities' ) . '</p></div>';
        }

        echo '<div class="dango-diagnostics-actions" style="margin: 15px 0 20px;">';
        $this->action_link( 'dango_utilities_test_email', __( '📧 Send Test Email', 'dango-system-utilities' ) );
        echo ' ';
        $this->action_link( 'dango_utilities_flush_cache', __( '🔄 Flush Object Cache', 'dango-system-utilities' ) );
        echo ' ';
        $this->action_link( 'dango_utilities_phpinfo', __( 'ℹ️ Full phpinfo()', 'dango-system-utilities' ) );
        echo '</div>';

        echo '<div class="dango-diagnostics-grid">';
        $this->render_diagnostic_card( __( 'WordPress Configuration', 'dango-system-utilities' ), $this->wordpress_rows() );
        $this->render_diagnostic_card( __( 'PHP Environment', 'dango-system-utilities' ), $this->php_rows() );
        $this->render_diagnostic_card( __( 'Database Server', 'dango-system-utilities' ), $this->database_rows() );
        $this->render_diagnostic_card( __( 'Web Server & Security', 'dango-system-utilities' ), $this->server_rows() );
        if ( class_exists( 'WooCommerce' ) ) {
            $this->render_diagnostic_card( __( 'WooCommerce Store Health', 'dango-system-utilities' ), $this->woocommerce_rows() );
        }
        echo '</div>';

        $this->render_top_autoload_options();
        $this->render_database_tables_inspector();
    }

    public function test_email(): void {
        $this->verify( 'dango_utilities_test_email' );
        $start = microtime( true );
        $sent  = wp_mail( get_option( 'admin_email' ), 'DANGO System Utilities Email Test', 'This is a System Utilities diagnostic test email sent to verify your server mail configuration.' );
        $ms    = round( ( microtime( true ) - $start ) * 1000 );
        $this->redirect( array( $sent ? 'email_ok' : 'email_fail' => $sent ? $ms : 1 ) );
    }

    public function flush_cache(): void {
        $this->verify( 'dango_utilities_flush_cache' );
        wp_cache_flush();
        delete_transient( 'dango_utilities_ttfb' );
        delete_transient( 'dango_utilities_autoload_size' );
        $this->redirect( array( 'cache_flushed' => 1 ) );
    }

    public function phpinfo(): void {
        $this->verify( 'dango_utilities_phpinfo' );
        echo '<div class="wrap" style="padding:15px;"><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=dango-utilities-diagnostics' ) ) . '">&larr; ' . esc_html__( 'Back to Diagnostics', 'dango-system-utilities' ) . '</a></p><hr>';
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_phpinfo
        phpinfo();
        echo '</div>';
        exit;
    }

    private function wordpress_rows(): array {
        global $wpdb;
        $v = self::autoload_values();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $autoload_bytes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ( %s, %s, %s, %s )", $v[0], $v[1], $v[2], $v[3] ) );
        $autoload_kb    = round( $autoload_bytes / 1024, 1 );

        return array(
            array( __( 'WordPress Version', 'dango-system-utilities' ), get_bloginfo( 'version' ), __( 'Latest', 'dango-system-utilities' ), __( 'Current stable', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Site URL', 'dango-system-utilities' ), get_site_url(), get_site_url(), __( 'Valid URL', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Multisite', 'dango-system-utilities' ), is_multisite() ? __( 'Yes', 'dango-system-utilities' ) : __( 'No', 'dango-system-utilities' ), __( 'No', 'dango-system-utilities' ), __( 'Single/Multisite', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Language / Locale', 'dango-system-utilities' ), get_locale(), 'en_US', __( 'Site locale', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Timezone', 'dango-system-utilities' ), wp_timezone_string(), 'UTC', __( 'Local timezone', 'dango-system-utilities' ), 'ok' ),
            array( __( 'WP Memory Limit', 'dango-system-utilities' ), WP_MEMORY_LIMIT, '40M (64M multisite)', '256M+ (for Woo/plugins)', ( (int) WP_MEMORY_LIMIT >= 256 ) ? 'ok' : 'warn' ),
            array( __( 'WP Max Memory Limit', 'dango-system-utilities' ), defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : WP_MEMORY_LIMIT, '256M', '256M - 512M', 'ok' ),
            array( __( 'WP_DEBUG', 'dango-system-utilities' ), ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? __( 'Enabled (Active)', 'dango-system-utilities' ) : __( 'Disabled', 'dango-system-utilities' ), 'Disabled', __( 'Disabled on live sites', 'dango-system-utilities' ), ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'warn' : 'ok' ),
            array( __( 'WP_CRON System', 'dango-system-utilities' ), ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? __( 'External cron job', 'dango-system-utilities' ) : __( 'Built-in WP-Cron', 'dango-system-utilities' ), __( 'Built-in', 'dango-system-utilities' ), __( 'External for high traffic', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Active Plugins', 'dango-system-utilities' ), (string) count( (array) get_option( 'active_plugins', array() ) ), '—', __( 'Keep only needed', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Autoloaded Options Size', 'dango-system-utilities' ), $autoload_kb . ' KB', '< 800 KB', __( 'Healthy: < 800 KB, Critical: > 2 MB', 'dango-system-utilities' ), ( $autoload_kb > 2000 ? 'crit' : ( $autoload_kb > 800 ? 'warn' : 'ok' ) ) ),
            array( __( 'Server Response (TTFB)', 'dango-system-utilities' ), $this->ttfb_label(), '< 500 ms', __( 'Under 500 ms for fast loading', 'dango-system-utilities' ), 'ok' ),
        );
    }

    private function php_rows(): array {
        $opc_on   = function_exists( 'opcache_get_status' ) && @opcache_get_status( false ) !== false;
        $max_time = (int) ini_get( 'max_execution_time' );
        $max_vars = (int) ini_get( 'max_input_vars' );
        $mem_lim  = ini_get( 'memory_limit' );

        return array(
            array( __( 'PHP Version', 'dango-system-utilities' ), PHP_VERSION, '7.4+', '8.1 - 8.3 Recommended', version_compare( PHP_VERSION, '8.1', '>=' ) ? 'ok' : 'warn' ),
            array( __( 'PHP SAPI', 'dango-system-utilities' ), PHP_SAPI, 'fpm-fcgi / litespeed', 'FPM / FastCGI', 'ok' ),
            array( __( 'Memory Limit', 'dango-system-utilities' ), $mem_lim, '128M', '256M - 512M', ( (int) $mem_lim >= 256 ) ? 'ok' : 'warn' ),
            array( __( 'Max Execution Time', 'dango-system-utilities' ), $max_time . 's', '30s', '60s - 300s', ( $max_time >= 60 || 0 === $max_time ) ? 'ok' : 'warn' ),
            array( __( 'Max Input Variables', 'dango-system-utilities' ), (string) $max_vars, '1000', '3000+ (for stores)', ( $max_vars >= 3000 ) ? 'ok' : 'warn' ),
            array( __( 'Upload Max Filesize', 'dango-system-utilities' ), ini_get( 'upload_max_filesize' ), '2M', '64M - 256M', 'ok' ),
            array( __( 'Post Max Size', 'dango-system-utilities' ), ini_get( 'post_max_size' ), '8M', '64M - 256M', 'ok' ),
            array( __( 'OPcache', 'dango-system-utilities' ), $opc_on ? __( 'Enabled (Active)', 'dango-system-utilities' ) : __( 'Disabled', 'dango-system-utilities' ), __( 'Enabled', 'dango-system-utilities' ), __( 'Enabled for 2x PHP speed', 'dango-system-utilities' ), $opc_on ? 'ok' : 'warn' ),
            array( __( 'cURL Extension', 'dango-system-utilities' ), function_exists( 'curl_version' ) ? ( curl_version()['version'] ?? __( 'Loaded', 'dango-system-utilities' ) ) : __( 'Missing', 'dango-system-utilities' ), __( 'Loaded', 'dango-system-utilities' ), __( 'Required for APIs', 'dango-system-utilities' ), function_exists( 'curl_version' ) ? 'ok' : 'crit' ),
            array( __( 'OpenSSL & SSL Ciphers', 'dango-system-utilities' ), defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT : __( 'Loaded', 'dango-system-utilities' ), __( 'Loaded', 'dango-system-utilities' ), __( 'Required for HTTPS/APIs', 'dango-system-utilities' ), 'ok' ),
            array( __( 'mbstring Extension', 'dango-system-utilities' ), extension_loaded( 'mbstring' ) ? __( 'Loaded', 'dango-system-utilities' ) : __( 'Missing', 'dango-system-utilities' ), __( 'Loaded', 'dango-system-utilities' ), __( 'Required for UTF-8', 'dango-system-utilities' ), extension_loaded( 'mbstring' ) ? 'ok' : 'warn' ),
            array( __( 'ImageMagick (imagick)', 'dango-system-utilities' ), extension_loaded( 'imagick' ) ? __( 'Loaded', 'dango-system-utilities' ) : __( 'GD Only', 'dango-system-utilities' ), __( 'Loaded', 'dango-system-utilities' ), __( 'High-quality image processing', 'dango-system-utilities' ), 'ok' ),
        );
    }

    private function database_rows(): array {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $db_size   = $wpdb->get_var( $wpdb->prepare( 'SELECT ROUND(SUM(data_length+index_length)/1048576,2) FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s', DB_NAME ) );
        $tbl_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s', DB_NAME ) );
        $engine    = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s', DB_NAME, $wpdb->posts ) );
        $db_ver    = $wpdb->get_var( 'SELECT VERSION()' );

        $max_conn_row = $wpdb->get_row( "SHOW VARIABLES LIKE 'max_connections'" );
        $max_conn     = $max_conn_row ? $max_conn_row->Value : '151';

        $buf_pool_row = $wpdb->get_row( "SHOW VARIABLES LIKE 'innodb_buffer_pool_size'" );
        $buf_pool_val = $buf_pool_row ? (int) $buf_pool_row->Value : 0;
        $buf_pool_mb  = $buf_pool_val ? round( $buf_pool_val / 1048576 ) . ' MB' : __( 'Unknown', 'dango-system-utilities' );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return array(
            array( __( 'Database Server Version', 'dango-system-utilities' ), $db_ver, 'MySQL 8.0+ / MariaDB 10.5+', __( 'Latest supported release', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Database Name', 'dango-system-utilities' ), DB_NAME, '—', '—', 'ok' ),
            array( __( 'Database Host', 'dango-system-utilities' ), DB_HOST, 'localhost / 127.0.0.1', __( 'Fast local connection', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Table Prefix', 'dango-system-utilities' ), $wpdb->prefix, 'wp_', __( 'Custom prefix for security', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Total Table Count', 'dango-system-utilities' ), $tbl_count ? (string) $tbl_count : '0', '12 (core tables)', __( 'Increases with plugins', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Storage Engine (wp_posts)', 'dango-system-utilities' ), $engine ? $engine : 'InnoDB', 'InnoDB', 'InnoDB (Avoid MyISAM)', ( 'InnoDB' === $engine ) ? 'ok' : 'warn' ),
            array( __( 'Total Database Size', 'dango-system-utilities' ), $db_size ? $db_size . ' MB' : __( 'Unavailable', 'dango-system-utilities' ), '—', __( 'Prune revisions & logs if large', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Max Connections', 'dango-system-utilities' ), (string) $max_conn, '151', '150 - 500+', 'ok' ),
            array( __( 'InnoDB Buffer Pool Size', 'dango-system-utilities' ), $buf_pool_mb, '128 MB', __( '50-70% of DB size for caching', 'dango-system-utilities' ), 'ok' ),
        );
    }

    private function server_rows(): array {
        $disk_free  = function_exists( 'disk_free_space' ) ? round( disk_free_space( ABSPATH ) / 1073741824, 1 ) : null;
        $disk_total = function_exists( 'disk_total_space' ) ? round( disk_total_space( ABSPATH ) / 1073741824, 1 ) : null;
        /* translators: %s: total disk size in GB */
        $disk_info  = ( null !== $disk_free && null !== $disk_total ) ? $disk_free . ' GB ' . sprintf( __( 'free of %s GB', 'dango-system-utilities' ), $disk_total ) : __( 'Unavailable', 'dango-system-utilities' );

        return array(
            array( __( 'Operating System', 'dango-system-utilities' ), PHP_OS_FAMILY . ' (' . php_uname( 's' ) . ')', 'Linux', 'Linux / Unix', 'ok' ),
            array( __( 'Web Server Software', 'dango-system-utilities' ), sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? __( 'Unknown', 'dango-system-utilities' ) ) ), 'Nginx / Apache / LiteSpeed', 'Nginx / LiteSpeed / Apache', 'ok' ),
            array( __( 'HTTPS / SSL Encryption', 'dango-system-utilities' ), is_ssl() ? __( 'Active (HTTPS)', 'dango-system-utilities' ) : __( 'No SSL (Insecure)', 'dango-system-utilities' ), __( 'Active', 'dango-system-utilities' ), __( 'Required for security & SEO', 'dango-system-utilities' ), is_ssl() ? 'ok' : 'crit' ),
            array( __( 'Persistent Object Cache', 'dango-system-utilities' ), wp_using_ext_object_cache() ? __( 'External (Redis/Memcached)', 'dango-system-utilities' ) : __( 'Database-backed (Default)', 'dango-system-utilities' ), __( 'Database-backed', 'dango-system-utilities' ), __( 'Redis/Memcached for high speed', 'dango-system-utilities' ), wp_using_ext_object_cache() ? 'ok' : 'info' ),
            array( __( 'Available Disk Space', 'dango-system-utilities' ), $disk_info, '> 5 GB', __( 'Ensure headroom for media/backups', 'dango-system-utilities' ), ( null !== $disk_free && $disk_free < 2 ) ? 'warn' : 'ok' ),
            array( __( 'Max Upload Boundary', 'dango-system-utilities' ), size_format( wp_max_upload_size() ), '64 MB', '64 MB - 256 MB', 'ok' ),
        );
    }

    private function woocommerce_rows(): array {
        $hpos = get_option( 'woocommerce_custom_orders_table_enabled' ) === 'yes';
        $guest = get_option( 'woocommerce_enable_guest_checkout' ) === 'yes';
        $coupons = get_option( 'woocommerce_enable_coupons' ) === 'yes';

        return array(
            array( __( 'WooCommerce Version', 'dango-system-utilities' ), defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Unknown', 'dango-system-utilities' ), '8.0+', __( 'Latest supported version', 'dango-system-utilities' ), 'ok' ),
            array( __( 'High-Performance Order Storage (HPOS)', 'dango-system-utilities' ), $hpos ? __( 'Enabled (Custom Tables)', 'dango-system-utilities' ) : __( 'Disabled (Legacy Posts Table)', 'dango-system-utilities' ), __( 'Enabled', 'dango-system-utilities' ), __( 'HPOS delivers 5x faster order queries', 'dango-system-utilities' ), $hpos ? 'ok' : 'warn' ),
            $this->order_sync_row( $hpos ),
            array( __( 'Store Currency', 'dango-system-utilities' ), function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() . ' (' . get_woocommerce_currency_symbol() . ')' : '', 'USD', __( 'Store currency', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Weight Unit', 'dango-system-utilities' ), get_option( 'woocommerce_weight_unit', 'kg' ), 'kg / lbs', __( 'Used for weight-based shipping', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Dimension Unit', 'dango-system-utilities' ), get_option( 'woocommerce_dimension_unit', 'cm' ), 'cm / in', __( 'Product dimensions unit', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Guest Checkout', 'dango-system-utilities' ), $guest ? __( 'Enabled', 'dango-system-utilities' ) : __( 'Disabled (Login Required)', 'dango-system-utilities' ), __( 'Enabled', 'dango-system-utilities' ), __( 'Reduces checkout abandonment', 'dango-system-utilities' ), 'ok' ),
            array( __( 'Coupons', 'dango-system-utilities' ), $coupons ? __( 'Enabled', 'dango-system-utilities' ) : __( 'Disabled', 'dango-system-utilities' ), __( 'Enabled', 'dango-system-utilities' ), __( 'Discount code processing', 'dango-system-utilities' ), 'ok' ),
        );
    }

    /**
     * Whether WooCommerce keeps its two order stores (the order tables and the
     * old posts table) in step, and how many orders are waiting to be copied.
     * Out-of-step stores are what make an order show in one screen or report
     * and not in another. Read-only: it only asks WooCommerce.
     */
    private function order_sync_row( bool $hpos ): array {
        $label = __( 'Order data sync (compatibility mode)', 'dango-system-utilities' );
        $sync  = 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
        $pending = null;
        try {
            $class = 'Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer';
            if ( function_exists( 'wc_get_container' ) && class_exists( $class ) ) {
                $synchronizer = wc_get_container()->get( $class );
                if ( is_object( $synchronizer ) && method_exists( $synchronizer, 'get_current_orders_pending_sync_count_cached' ) ) {
                    $pending = (int) $synchronizer->get_current_orders_pending_sync_count_cached();
                }
            }
        } catch ( \Throwable $e ) {
            $pending = null;
        }

        $main = $hpos ? __( 'order tables', 'dango-system-utilities' ) : __( 'posts table', 'dango-system-utilities' );
        if ( $sync ) {
            $value = null === $pending
                /* translators: %s: which store WooCommerce reads from */
                ? sprintf( __( 'On (reads from the %s)', 'dango-system-utilities' ), $main )
                /* translators: 1: which store WooCommerce reads from, 2: number of orders */
                : sprintf( _n( 'On (reads from the %1$s); %2$s order waiting to be copied', 'On (reads from the %1$s); %2$s orders waiting to be copied', $pending, 'dango-system-utilities' ), $main, number_format_i18n( $pending ) );
        } else {
            // With sync off the other store is simply not kept up to date, so
            // differences there are expected and nothing to act on.
            /* translators: %s: which store WooCommerce reads from */
            $value = sprintf( __( 'Off (only the %s are used)', 'dango-system-utilities' ), $main );
        }
        $status = ( $sync && null !== $pending && $pending > 0 ) ? 'warn' : 'ok';

        return array(
            $label,
            $value,
            __( '0 waiting', 'dango-system-utilities' ),
            __( 'Orders waiting to be copied can be missing from one screen or report. WooCommerce → Settings → Advanced → Features syncs them.', 'dango-system-utilities' ),
            $status,
        );
    }

    private function ttfb_label(): string {
        $cached = get_transient( 'dango_utilities_ttfb' );
        if ( false !== $cached ) {
            return is_array( $cached ) ? ( $cached['error'] ?? __( 'Error', 'dango-system-utilities' ) ) : $cached . ' ms';
        }

        $start = microtime( true );
        // A request to this site itself. WordPress core's own loopback checks use
        // the same filter, which a host can set to verify its local certificate.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter.
        $resp  = wp_remote_head( home_url( '/' ), array( 'timeout' => 6, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) );
        $value = is_wp_error( $resp ) ? array( 'error' => $resp->get_error_message() ) : (int) round( ( microtime( true ) - $start ) * 1000 );
        set_transient( 'dango_utilities_ttfb', $value, max( 1, absint( $this->settings->get( 'diagnostics', 'cache_ttfb_minutes', 5 ) ) ) * MINUTE_IN_SECONDS );

        return is_array( $value ) ? $value['error'] : $value . ' ms';
    }

    private function render_diagnostic_card( string $title, array $rows ): void {
        echo '<div class="dango-card dango-wide" style="margin-bottom:20px;border-radius:6px;border:1px solid #dcdcde;">';
        echo '<h3 style="margin-top:0;padding-bottom:8px;border-bottom:1px solid #f0f0f1;">' . esc_html( $title ) . '</h3>';
        echo '<table class="widefat striped" style="border:none;"><thead><tr>';
        echo '<th style="width:30%;">' . esc_html__( 'Setting / Metric', 'dango-system-utilities' ) . '</th>';
        echo '<th style="width:25%;">' . esc_html__( 'Current Value', 'dango-system-utilities' ) . '</th>';
        echo '<th style="width:20%;">' . esc_html__( 'Core Default', 'dango-system-utilities' ) . '</th>';
        echo '<th style="width:25%;">' . esc_html__( 'Recommended', 'dango-system-utilities' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows as $row ) {
            list( $metric, $current, $default, $recommended, $status ) = $row;
            $badge = '';
            if ( 'crit' === $status ) {
                $badge = ' <span style="background:#fee2e2;color:#b91c1c;font-size:10px;font-weight:700;padding:2px 6px;border-radius:3px;">' . esc_html__( 'CRITICAL', 'dango-system-utilities' ) . '</span>';
            } elseif ( 'warn' === $status ) {
                $badge = ' <span style="background:#fef3c7;color:#92400e;font-size:10px;font-weight:700;padding:2px 6px;border-radius:3px;">' . esc_html__( 'ATTENTION', 'dango-system-utilities' ) . '</span>';
            }

            echo '<tr>';
            echo '<td><strong>' . esc_html( $metric ) . '</strong></td>';
            echo '<td><code>' . esc_html( (string) $current ) . '</code>' . wp_kses_post( $badge ) . '</td>';
            echo '<td style="color:#64748b;">' . esc_html( (string) $default ) . '</td>';
            echo '<td style="color:#2271b1;font-size:12px;">' . esc_html( (string) $recommended ) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table></div>';
    }

    /**
     * The autoload values that mean "loaded on every request". WordPress 6.6
     * added 'on', 'auto-on' and 'auto' beside the old 'yes'; counting 'yes'
     * alone under-reports every site that has updated since.
     */
    private static function autoload_values(): array {
        $values = function_exists( 'wp_autoload_values_to_autoload' )
            ? array_values( (array) wp_autoload_values_to_autoload() )
            : array( 'yes' );
        // Exactly four, to match the four placeholders in the queries.
        return array_slice( array_pad( $values, 4, $values[0] ), 0, 4 );
    }

    private function render_top_autoload_options(): void {
        global $wpdb;
        $v = self::autoload_values();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $top_opts = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, ROUND(LENGTH(option_value)/1024, 2) AS size_kb FROM {$wpdb->options} WHERE autoload IN ( %s, %s, %s, %s ) ORDER BY LENGTH(option_value) DESC LIMIT 10",
                $v[0],
                $v[1],
                $v[2],
                $v[3]
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        echo '<div class="dango-card dango-wide" style="margin-top:24px;border-radius:6px;border:1px solid #dcdcde;">';
        echo '<h3 style="margin-top:0;">' . esc_html__( 'Top 10 Autoloaded Options (Loaded on Every Request)', 'dango-system-utilities' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Autoloaded options load into server memory on every single page view. Large leftover options from deactivated plugins are a common cause of high memory usage.', 'dango-system-utilities' ) . '</p>';

        if ( empty( $top_opts ) ) {
            echo '<p><em>' . esc_html__( 'No autoloaded options found.', 'dango-system-utilities' ) . '</em></p>';
        } else {
            echo '<table class="widefat striped"><thead><tr>';
            echo '<th>' . esc_html__( 'Option Name', 'dango-system-utilities' ) . '</th>';
            echo '<th>' . esc_html__( 'Size (KB)', 'dango-system-utilities' ) . '</th>';
            echo '<th>' . esc_html__( 'Memory Impact', 'dango-system-utilities' ) . '</th>';
            echo '</tr></thead><tbody>';

            foreach ( $top_opts as $opt ) {
                $size = (float) $opt->size_kb;
                if ( $size > 100 ) {
                    $impact = '<span style="background:#fee2e2;color:#b91c1c;padding:2px 6px;border-radius:3px;font-size:11px;font-weight:700;">' . esc_html__( 'High', 'dango-system-utilities' ) . '</span>';
                } elseif ( $size > 40 ) {
                    $impact = '<span style="background:#fef3c7;color:#92400e;padding:2px 6px;border-radius:3px;font-size:11px;font-weight:700;">' . esc_html__( 'Medium', 'dango-system-utilities' ) . '</span>';
                } else {
                    $impact = '<span style="background:#dcfce7;color:#15803d;padding:2px 6px;border-radius:3px;font-size:11px;font-weight:700;">' . esc_html__( 'Normal', 'dango-system-utilities' ) . '</span>';
                }

                echo '<tr>';
                echo '<td><code>' . esc_html( $opt->option_name ) . '</code></td>';
                echo '<td>' . esc_html( (string) $opt->size_kb ) . ' KB</td>';
                echo '<td>' . wp_kses_post( $impact ) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    private function render_database_tables_inspector(): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $tables = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_ROWS AS rows_cnt, DATA_LENGTH AS data_len, INDEX_LENGTH AS idx_len, DATA_FREE AS data_free
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = %s
                ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
                LIMIT 50',
                DB_NAME
            )
        );

        echo '<div class="dango-setting-card" style="margin-top: 25px;">';
        echo '<div class="dango-card-header"><h3 class="dango-card-title">🗄️ ' . esc_html__( 'Database Tables & Storage Overhead Inspector', 'dango-system-utilities' ) . '</h3></div>';
        echo '<p class="dango-card-desc">' . esc_html__( 'Overview of the largest tables in your WordPress database. Monitors data size, index overhead, and storage engines (InnoDB/MyISAM).', 'dango-system-utilities' ) . '</p>';

        if ( empty( $tables ) ) {
            echo '<p>' . esc_html__( 'Unable to read database schema table metadata.', 'dango-system-utilities' ) . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Table Name', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Engine', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Estimated Rows', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Data Size', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Index Size', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Total Size', 'dango-system-utilities' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $tables as $tbl ) {
            $data_mb  = round( ( (int) $tbl->data_len ) / ( 1024 * 1024 ), 2 );
            $idx_mb   = round( ( (int) $tbl->idx_len ) / ( 1024 * 1024 ), 2 );
            $total_mb = round( $data_mb + $idx_mb, 2 );

            $highlight = ( $total_mb > 50 ) ? ' style="background:#fef2f2;font-weight:600;"' : '';

            echo '<tr' . ( $total_mb > 50 ? ' style="background:#fef2f2;font-weight:600;"' : '' ) . '>';
            echo '<td><code>' . esc_html( $tbl->name ) . '</code></td>';
            echo '<td>' . esc_html( (string) $tbl->engine ) . '</td>';
            echo '<td>' . esc_html( number_format_i18n( (int) $tbl->rows_cnt ) ) . '</td>';
            echo '<td>' . esc_html( (string) $data_mb ) . ' MB</td>';
            echo '<td>' . esc_html( (string) $idx_mb ) . ' MB</td>';
            echo '<td><strong>' . esc_html( (string) $total_mb ) . ' MB</strong></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    private function action_link( string $action, string $label ): void {
        $url = wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
        echo '<a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
    }

    private function verify( string $nonce ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( $nonce );
    }

    private function redirect( array $args ): void {
        wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'dango-utilities-diagnostics' ), $args ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function register_dashboard_widget(): void {
        // Server, PHP and database details are for administrators only:
        // every signed-in role with dashboard access would otherwise see them.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_add_dashboard_widget(
            'dango_utilities_dashboard_widget',
            __( 'DANGO System Utilities Status', 'dango-system-utilities' ),
            array( $this, 'dashboard_widget_content' )
        );
    }

    public function dashboard_widget_content(): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $tbl_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s', DB_NAME ) );

        $heartbeat = $this->settings->get( 'performance', 'heartbeat_control', 'default' );
        if ( 'disable' === $heartbeat ) {
            $hb_status = '<span style="color:#0f834d;font-weight:600;">Disabled</span>';
        } elseif ( '120s' === $heartbeat ) {
            $hb_status = '<span style="color:#0f834d;font-weight:600;">120s (Recommended)</span>';
        } elseif ( '60s' === $heartbeat ) {
            $hb_status = '<span style="color:#0f834d;font-weight:600;">60s</span>';
        } else {
            $hb_status = 'Default (15-60s)';
        }

        $cron_enabled = $this->settings->is_module_enabled( 'cron_manager' );

        echo '<ul style="margin:0; padding:0; list-style:none; line-height:1.8;">';
        echo '<li><strong>' . esc_html__( 'Database Tables:', 'dango-system-utilities' ) . '</strong> ' . esc_html( $tbl_count ? $tbl_count : '0' ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Server OS / PHP:', 'dango-system-utilities' ) . '</strong> ' . esc_html( PHP_OS_FAMILY . ' / PHP ' . PHP_VERSION ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Heartbeat Control:', 'dango-system-utilities' ) . '</strong> ' . wp_kses_post( $hb_status ) . '</li>';
        echo '<li><strong>' . esc_html__( 'Scheduled Cron Manager:', 'dango-system-utilities' ) . '</strong> ' . ( $cron_enabled ? '<span style="color:#0f834d;font-weight:600;">Active</span>' : 'Inactive' ) . '</li>';
        echo '<li style="margin-top:12px; border-top:1px solid #ddd; padding-top:10px;"><a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=dango-utilities' ) ) . '">' . esc_html__( 'Open System Utilities', 'dango-system-utilities' ) . '</a></li>';
        echo '</ul>';
    }
}
