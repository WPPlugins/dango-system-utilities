<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_DB {
    // -------------------------------------------------------------------------
    // Search Analytics tables
    // -------------------------------------------------------------------------

    /**
     * Make a CSV row safe to open in a spreadsheet. A cell starting with = + - @
     * or a tab / carriage return is read as a formula by Excel and LibreOffice,
     * and search terms and the like come from visitors. Such a cell gets a
     * leading apostrophe; plain numbers (including negative ones) are left alone.
     *
     * @param array $row Cells.
     * @return array
     */
    public static function csv_cells( array $row ): array {
        foreach ( $row as $i => $cell ) {
            if ( is_string( $cell ) && '' !== $cell && ! is_numeric( $cell ) && false !== strpos( "=+-@\t\r", $cell[0] ) ) {
                $row[ $i ] = "'" . $cell;
            }
        }
        return $row;
    }

    public static function search_summary_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_utilities_search_summary';
    }

    public static function search_recent_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_utilities_search_recent';
    }

    // -------------------------------------------------------------------------
    // Pro table name helpers
    // -------------------------------------------------------------------------

    public static function login_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_login_log';
    }

    public static function email_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_email_log';
    }

    public static function integrity_hashes_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_integrity_hashes';
    }

    public static function redirects_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_redirects';
    }

    public static function uptime_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_uptime_log';
    }

    public static function slow_queries_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_slow_queries';
    }

    public static function abandoned_carts_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_abandoned_carts';
    }

    public static function web_push_subscribers_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_web_push_subscribers';
    }

    public static function gdpr_consent_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_gdpr_consent';
    }

    public static function registration_queue_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'dango_pro_registration_queue';
    }

    // -------------------------------------------------------------------------
    // Table creation
    // -------------------------------------------------------------------------

    public static function create_all_tables(): void {
        self::create_search_tables();
        self::create_pro_tables();
    }

    public static function create_search_tables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $summary = self::search_summary_table();
        $recent  = self::search_recent_table();

        dbDelta(
            "CREATE TABLE {$summary} (
                terms varchar(191) NOT NULL,
                search_date date NOT NULL,
                search_count int unsigned NOT NULL DEFAULT 0,
                last_hits int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (terms, search_date),
                KEY search_date (search_date)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$recent} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                terms varchar(191) NOT NULL,
                searched_at datetime NOT NULL,
                hits int unsigned NOT NULL DEFAULT 0,
                details text NULL,
                PRIMARY KEY (id),
                KEY searched_at (searched_at),
                KEY terms (terms)
            ) {$charset};"
        );
    }

    public static function create_pro_tables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        // Login activity log
        dbDelta(
            "CREATE TABLE " . self::login_log_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint unsigned NOT NULL DEFAULT 0,
                username varchar(60) NOT NULL DEFAULT '',
                ip varchar(45) NOT NULL DEFAULT '',
                user_agent varchar(255) NOT NULL DEFAULT '',
                event varchar(20) NOT NULL DEFAULT '',
                occurred_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY occurred_at (occurred_at),
                KEY event (event)
            ) {$charset};"
        );

        // Full email log (Pro version)
        dbDelta(
            "CREATE TABLE " . self::email_log_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                to_email varchar(191) NOT NULL DEFAULT '',
                subject varchar(255) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT '',
                message_id varchar(255) NOT NULL DEFAULT '',
                error text NULL,
                sent_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY sent_at (sent_at),
                KEY status (status)
            ) {$charset};"
        );

        // File integrity hashes
        dbDelta(
            "CREATE TABLE " . self::integrity_hashes_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                file_path varchar(500) NOT NULL DEFAULT '',
                hash_sha256 varchar(64) NOT NULL DEFAULT '',
                file_size bigint unsigned NOT NULL DEFAULT 0,
                checked_at datetime NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'ok',
                PRIMARY KEY (id),
                UNIQUE KEY file_path (file_path(255)),
                KEY status (status)
            ) {$charset};"
        );

        // Redirect rules
        dbDelta(
            "CREATE TABLE " . self::redirects_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                source_path varchar(500) NOT NULL DEFAULT '',
                target_url varchar(500) NOT NULL DEFAULT '',
                http_code smallint NOT NULL DEFAULT 301,
                label varchar(255) NOT NULL DEFAULT '',
                hit_count int unsigned NOT NULL DEFAULT 0,
                last_hit_at datetime NULL,
                is_active tinyint NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY is_active (is_active)
            ) {$charset};"
        );

        // Uptime check log
        dbDelta(
            "CREATE TABLE " . self::uptime_log_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                url varchar(500) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'up',
                http_code smallint NOT NULL DEFAULT 0,
                response_ms int unsigned NOT NULL DEFAULT 0,
                error text NULL,
                checked_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY checked_at (checked_at),
                KEY status (status)
            ) {$charset};"
        );

        // Slow query log
        dbDelta(
            "CREATE TABLE " . self::slow_queries_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                query text NOT NULL,
                query_time_ms int unsigned NOT NULL DEFAULT 0,
                caller varchar(500) NOT NULL DEFAULT '',
                occurred_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY occurred_at (occurred_at),
                KEY query_time_ms (query_time_ms)
            ) {$charset};"
        );

        // Abandoned carts (WooCommerce)
        dbDelta(
            "CREATE TABLE " . self::abandoned_carts_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                cart_key varchar(191) NOT NULL DEFAULT '',
                user_id bigint unsigned NOT NULL DEFAULT 0,
                email varchar(191) NOT NULL DEFAULT '',
                cart_contents longtext NULL,
                cart_total decimal(18,4) NOT NULL DEFAULT 0,
                recovery_token varchar(64) NOT NULL DEFAULT '',
                reminders_sent int unsigned NOT NULL DEFAULT 0,
                last_reminder_at datetime NULL,
                status varchar(20) NOT NULL DEFAULT 'abandoned',
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY cart_key (cart_key),
                KEY status (status),
                KEY email (email)
            ) {$charset};"
        );

        // Web push subscribers
        dbDelta(
            "CREATE TABLE " . self::web_push_subscribers_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                endpoint varchar(500) NOT NULL DEFAULT '',
                public_key varchar(255) NOT NULL DEFAULT '',
                auth_token varchar(255) NOT NULL DEFAULT '',
                user_id bigint unsigned NOT NULL DEFAULT 0,
                subscribed_at datetime NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY endpoint (endpoint(191))
            ) {$charset};"
        );

        // GDPR consent log
        dbDelta(
            "CREATE TABLE " . self::gdpr_consent_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                ip varchar(45) NOT NULL DEFAULT '',
                consent_status varchar(20) NOT NULL DEFAULT '',
                analytics_consent tinyint NOT NULL DEFAULT 0,
                marketing_consent tinyint NOT NULL DEFAULT 0,
                consented_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY consented_at (consented_at)
            ) {$charset};"
        );

        // Registration approval queue
        dbDelta(
            "CREATE TABLE " . self::registration_queue_table() . " (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint unsigned NOT NULL DEFAULT 0,
                user_login varchar(60) NOT NULL DEFAULT '',
                user_email varchar(191) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'pending',
                requested_at datetime NOT NULL,
                decided_at datetime NULL,
                decided_by bigint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY status (status),
                KEY user_id (user_id)
            ) {$charset};"
        );
    }

    // -------------------------------------------------------------------------
    // Data operations
    //
    // Every query below runs against a plugin-owned custom table whose name comes
    // from a hard-coded string prefixed with $wpdb->prefix (see the *_table()
    // helpers above) — never from user input. Table/identifier names cannot be
    // passed as $wpdb->prepare() placeholders, so the table name is concatenated
    // while every *value* is still bound with a %d/%s placeholder. These are
    // maintenance deletes on custom tables, so object caching does not apply.
    // The sniffs below are therefore suppressed with intent for this section.
    // -------------------------------------------------------------------------

    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter

    public static function purge_search_data( int $summary_days, int $recent_days ): array {
        global $wpdb;

        // search_date is the site's own calendar day (see
        // Dango_Utilities_Search_Analytics::site_date()), so the cut-off is too.
        // Comparing it against UTC_DATE() kept or dropped a day early or late
        // depending on which side of UTC the site sits.
        $cutoff = gmdate( 'Y-m-d', current_time( 'timestamp' ) - ( max( 0, $summary_days ) * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

        $summary_deleted = (int) $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . self::search_summary_table() . ' WHERE search_date < %s',
                $cutoff
            )
        );

        $recent_deleted = (int) $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM ' . self::search_recent_table() . ' WHERE searched_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)',
                $recent_days
            )
        );

        // Stale analytics caches describe rows that no longer exist.
        $transients_deleted = self::purge_plugin_transients();

        return array(
            'summary_deleted'    => $summary_deleted,
            'recent_deleted'     => $recent_deleted,
            'transients_deleted' => $transients_deleted,
        );
    }

    /**
     * Prune aged Pro time-series logs. Only touches plugin-owned tables and only
     * rows that are safe to drop after the retention window:
     *  - uptime / slow-query / email logs: purely historical, pruned by age
     *  - broken-link issues: only rows already marked resolved
     *  - abandoned carts: only recovered/expired carts (active ones are kept)
     *  - registration queue: only decided rows (pending approvals are kept)
     * Config/baseline/compliance tables (redirects, integrity hashes, push
     * subscribers, GDPR consent) are intentionally never auto-purged.
     */
    /**
     * Delete this plugin's own cached transients.
     *
     * Analytics caches are keyed by a hash of the timeframe, so they cannot be
     * removed by name one at a time and would otherwise sit in wp_options until
     * they expired on their own. Only rows whose name starts with one of this
     * plugin's own prefixes are touched — never an unrelated transient.
     *
     * Note the two DELETEs: WordPress stores a `_transient_x` value and a
     * separate `_transient_timeout_x` row, and removing only the first leaves
     * an orphaned timeout behind.
     *
     * @param string[] $prefixes Transient name prefixes owned by this plugin.
     * @return int Rows removed.
     */
    public static function purge_plugin_transients( array $prefixes = array() ): int {
        global $wpdb;

        if ( empty( $prefixes ) ) {
            $prefixes = array( 'dango_utilities_', 'dango_oa_', 'dango_password_rule_', 'dango_empty_cart' );
        }

        $removed = 0;

        // With a persistent object cache (Redis, Memcached) transients never
        // reach the options table, so the DELETE below finds nothing. Cached
        // reports carry this generation number in their key; moving it on
        // makes every one of them stale at once, wherever it is stored.
        update_option( 'dango_utilities_cache_gen', self::cache_generation() + 1 );

        foreach ( $prefixes as $prefix ) {
            // A literal prefix of our own, not user input; escaped for LIKE all
            // the same so an underscore cannot act as a wildcard.
            $like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
            $removed += (int) $wpdb->query(
                $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
            );

            $like = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
            $removed += (int) $wpdb->query(
                $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like )
            );
        }

        return $removed;
    }

    /** Part of every cached report's key; see purge_plugin_transients(). */
    public static function cache_generation(): int {
        return (int) get_option( 'dango_utilities_cache_gen', 0 );
    }

    public static function purge_pro_logs( int $days ): array {
        global $wpdb;
        $days    = max( 1, $days );
        $deleted = array();

        $by_age = array(
            'uptime'        => array( self::uptime_log_table(), 'checked_at' ),
            'slow_queries'  => array( self::slow_queries_table(), 'occurred_at' ),
            'email_log'     => array( self::email_log_table(), 'sent_at' ),
        );
        foreach ( $by_age as $key => $spec ) {
            list( $table, $column ) = $spec;
            $deleted[ $key ] = (int) $wpdb->query(
                $wpdb->prepare( "DELETE FROM {$table} WHERE {$column} < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )", $days )
            );
        }

        $deleted['abandoned_carts'] = (int) $wpdb->query(
            $wpdb->prepare( 'DELETE FROM ' . self::abandoned_carts_table() . " WHERE status IN ( 'recovered', 'expired' ) AND updated_at < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )", $days )
        );

        $deleted['registration_queue'] = (int) $wpdb->query(
            $wpdb->prepare( 'DELETE FROM ' . self::registration_queue_table() . " WHERE status <> 'pending' AND decided_at IS NOT NULL AND decided_at < DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY )", $days )
        );

        return $deleted;
    }

    public static function reset_search_data(): array {
        global $wpdb;

        $summary = (int) $wpdb->query( 'TRUNCATE TABLE ' . self::search_summary_table() );
        $recent  = (int) $wpdb->query( 'TRUNCATE TABLE ' . self::search_recent_table() );

        return array(
            'summary_deleted' => $summary,
            'recent_deleted'  => $recent,
        );
    }
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
