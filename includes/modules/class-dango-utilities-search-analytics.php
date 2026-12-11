<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Search_Analytics {
    // Every $wpdb call in this class targets a plugin-owned custom table
    // (Dango_Utilities_DB::search_*_table(), a hard-coded name built from
    // $wpdb->prefix, never user input). Identifier names cannot be bound as
    // prepare() placeholders, so the table name is concatenated while all values
    // stay bound with %d/%s. These are the plugin's own analytics tables, not
    // cacheable core objects, and CSV exports stream to php://output (a PHP
    // stream, not the real filesystem, so WP_Filesystem does not apply). The
    // DB/filesystem sniffs are suppressed with intent across the class.
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    private $settings;
    private $saved_this_request = false;
    private $last_recorded_term = '';
    private $last_recorded_hits = 0;
    private $last_recent_id     = 0;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    /**
     * A date in the site's own timezone, as stored in search_date.
     *
     * Buckets are keyed by the shop owner's calendar day, not UTC's. Keying
     * them by UTC meant "Today" began at 05:00 for a UTC+5 store, and searches
     * made before that were filed under yesterday.
     *
     * @param int $days_ago 0 for today, 1 for yesterday, and so on.
     */
    public static function site_date( int $days_ago = 0 ): string {
        $timestamp = current_time( 'timestamp' ) - ( $days_ago * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

        return gmdate( 'Y-m-d', $timestamp );
    }

    /**
     * WHERE clause for a reporting window, in the site's own dates.
     *
     * `$days` is a count of days *including today*, so 7 means today and the
     * six days before it. Every report used to build this inline as
     * `search_date >= site_date( $days )`, which is today plus $days earlier
     * dates — 31 days under a heading that said 30, and a total inflated by
     * roughly one day's traffic. Two report queries and two CSV exports each
     * had their own copy of that same off-by-one.
     *
     * @param int $days 0 for today only, -1 for all time, N for the last N days.
     */
    private function window_where( int $days ): string {
        global $wpdb;

        if ( null !== $this->range ) {
            return $wpdb->prepare( 'WHERE search_date BETWEEN %s AND %s', $this->range[0], $this->range[1] );
        }

        if ( $days < 0 ) {
            return '';
        }

        if ( 0 === $days ) {
            return $wpdb->prepare( 'WHERE search_date = %s', self::site_date() );
        }

        return $wpdb->prepare( 'WHERE search_date >= %s', self::site_date( $days - 1 ) );
    }

    /** A chosen date range (from, to as Y-m-d), or null for the fixed windows. */
    private $range = null;

    /**
     * Read a custom date range from the request (period=custom&from=&to=).
     * Sets $this->range and returns true when both dates are valid; a range
     * given backwards is turned round.
     */
    private function read_range(): bool {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filter.
        $from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
        $to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $ok = static function ( string $d ): bool {
            $dt = DateTime::createFromFormat( '!Y-m-d', $d );
            return $dt && $dt->format( 'Y-m-d' ) === $d;
        };
        if ( ! $ok( $from ) || ! $ok( $to ) ) {
            return false;
        }
        $this->range = $from <= $to ? array( $from, $to ) : array( $to, $from );
        return true;
    }

    /**
     * Searches by these people are not counted: administrators (when that
     * switch is on) and anyone holding a role ticked under "Also ignore".
     */
    private function is_ignored_visitor(): bool {
        if ( $this->settings->get( 'search_analytics', 'ignore_admin_searches', true ) && current_user_can( 'manage_options' ) ) {
            return true;
        }
        $roles = array_filter( explode( ',', (string) $this->settings->get( 'search_analytics', 'ignore_roles', '' ) ) );
        if ( ! $roles || ! is_user_logged_in() ) {
            return false;
        }
        return (bool) array_intersect( $roles, (array) wp_get_current_user()->roles );
    }

    public function register(): void {
        add_filter( 'the_posts', array( $this, 'record_search' ), 20, 2 );
        add_filter( 'found_posts', array( $this, 'capture_found_posts' ), 20, 2 );
        add_action( 'template_redirect', array( $this, 'capture_frontend_search' ), 20 );
        add_action( 'admin_post_dango_utilities_export_search_summary', array( $this, 'export_summary' ) );
        add_action( 'admin_post_dango_utilities_export_search_recent', array( $this, 'export_recent' ) );
        add_action( 'admin_post_dango_utilities_export_search_zero', array( $this, 'export_zero_results' ) );
        add_action( 'admin_post_dango_utilities_reset_search_data_from_search', array( $this, 'reset_search_data' ) );
        add_action( 'admin_post_dango_utilities_migrate_search_data', array( $this, 'migrate_search_data' ) );
        add_action( 'wp_ajax_dango_utilities_search_recheck', array( $this, 'ajax_recheck_terms' ) );

        if ( $this->settings->get( 'search_analytics', 'dashboard_widget_enabled', false ) ) {
            add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
        }
    }

    /**
     * Primary hook for capturing searches and calculating initial results count.
     * Ultra-lightweight: uses already loaded $posts array and WP_Query properties in memory.
     */
    public function record_search( array $posts, WP_Query $query ): array {
        if ( ! $query->is_search() || $query->is_paged() ) {
            return $posts;
        }

        // Only the main front-end search query is ever counted as a search.
        //
        // This used to make an exception for wp_doing_ajax(), which let ANY
        // secondary search query be counted during an AJAX request. On a store
        // whose theme has live search suggestions that is one recorded search
        // per keystroke — typing "shampoo" logged seven — which is the usual
        // reason these totals read far higher than real visitor traffic.
        // A secondary query may still correct the hit count of a search already
        // recorded on this request, but it can never create one.
        // A secondary query is not the results page. It used to be allowed to
        // raise the recorded result count whenever it reported more matches for
        // the same term, and since that correction only ever went upward, one
        // sidebar widget or "related searches" block searching more post types
        // than the results page did would permanently inflate the number — a
        // term shown as 40 results on a page that listed 3.
        //
        // The count now comes only from the main query, which is the one whose
        // results the visitor was looking at. capture_frontend_search() still
        // re-reads the global $wp_query after the theme has had its say, so a
        // count adjusted late is still picked up.
        if ( ! $query->is_main_query() ) {
            return $posts;
        }

        if ( ! $this->is_countable_request() || $this->saved_this_request ) {
            return $posts;
        }

        if ( $this->is_ignored_visitor() ) {
            return $posts;
        }

        if ( $this->settings->get( 'search_analytics', 'ignore_bots', true ) && $this->is_bot_request() ) {
            return $posts;
        }

        $term = trim( wp_unslash( (string) $query->get( 's' ) ) );
        if ( ! $this->is_countable_term( $term ) ) {
            return $posts;
        }

        $this->save_search( $term, $this->hit_count_for( $posts, $query ) );

        return $posts;
    }

    /**
     * Whether this request is a real visitor loading a search results page.
     *
     * Everything else — the admin UI, AJAX, the REST API, cron, feeds and
     * robots.txt — either never renders a search page a person looked at, or
     * fires many times for a single act of searching. Counting those is what
     * inflates the totals.
     */
    private function is_countable_request(): bool {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
            return false;
        }

        if ( is_feed() || is_robots() || is_trackback() ) {
            return false;
        }

        return true;
    }

    /**
     * Whether a term is worth recording. Very short terms are almost always a
     * partial word from a type-ahead box rather than a search someone made.
     */
    private function is_countable_term( string $term ): bool {
        if ( '' === $term || $this->is_filtered_term( $term ) ) {
            return false;
        }

        $min = absint( $this->settings->get( 'search_analytics', 'min_term_length', 2 ) );

        if ( $min > 0 && function_exists( 'mb_strlen' ) ) {
            return mb_strlen( $term ) >= $min;
        }

        return $min <= 0 || strlen( $term ) >= $min;
    }

    /** Best available result count for a query, without running another query. */
    private function hit_count_for( array $posts, WP_Query $query ): int {
        $found = ( isset( $query->found_posts ) && null !== $query->found_posts && $query->found_posts > 0 )
            ? absint( $query->found_posts )
            : 0;

        return max( count( $posts ), $found );
    }

    /**
     * Captures total found posts once calculated by core WP_Query without running extra queries.
     */
    public function capture_found_posts( int $found_posts, WP_Query $query ): int {
        // is_main_query() matters here: this filter fires for every search
        // query on the request, including ones a widget or a template ran.
        if ( $query->is_search() && $query->is_main_query() && ! $query->is_paged() && $this->saved_this_request && ! empty( $this->last_recorded_term ) ) {
            $term = trim( wp_unslash( (string) $query->get( 's' ) ) );
            if ( $term === $this->last_recorded_term && $found_posts > $this->last_recorded_hits ) {
                $this->update_recorded_hits( $term, $found_posts );
            }
        }
        return $found_posts;
    }

    /**
     * Frontend fallback on template_redirect: ensures final result count from global $wp_query
     * is accurately credited if WooCommerce or theme templates ran custom product queries.
     */
    public function capture_frontend_search(): void {
        if ( ! is_search() || ! $this->is_countable_request() ) {
            return;
        }
        if ( $this->is_ignored_visitor() ) {
            return;
        }
        if ( $this->settings->get( 'search_analytics', 'ignore_bots', true ) && $this->is_bot_request() ) {
            return;
        }
        if ( is_paged() ) {
            return;
        }

        global $wp_query;
        if ( ! $wp_query instanceof WP_Query || ! $wp_query->is_search() ) {
            return;
        }

        $term = trim( wp_unslash( (string) ( get_search_query( false ) ?: $wp_query->get( 's' ) ) ) );
        if ( ! $this->is_countable_term( $term ) ) {
            return;
        }

        $found_count = absint( $wp_query->found_posts ?? 0 );
        $post_count  = absint( $wp_query->post_count ?? 0 );
        $array_count = is_array( $wp_query->posts ) ? count( $wp_query->posts ) : 0;
        $hit_count   = max( $found_count, $post_count, $array_count );

        if ( ! $this->saved_this_request ) {
            $this->save_search( $term, $hit_count );
        } elseif ( $term === $this->last_recorded_term && $hit_count > $this->last_recorded_hits ) {
            $this->update_recorded_hits( $term, $hit_count );
        }
    }

    /**
     * Saves a new search entry into database. Increments search_count by 1.
     */
    private function save_search( string $term, int $hit_count ): void {
        global $wpdb;
        $summary_term = trim( (string) preg_replace( '/[,"\s]+/', ' ', $term ) );
        $details      = '';

        if ( $this->settings->get( 'search_analytics', 'verbose_details', false ) ) {
            foreach ( array( 'REQUEST_URI', 'REQUEST_METHOD', 'QUERY_STRING', 'REMOTE_ADDR', 'HTTP_USER_AGENT', 'HTTP_REFERER' ) as $key ) {
                $details .= $key . ': ' . sanitize_text_field( wp_unslash( $_SERVER[ $key ] ?? '' ) ) . "\n";
            }
        }

        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO ' . Dango_Utilities_DB::search_recent_table() . ' (terms, searched_at, hits, details) VALUES (%s, UTC_TIMESTAMP(), %d, %s)',
                $term,
                $hit_count,
                $details
            )
        );
        $this->last_recent_id = absint( $wpdb->insert_id );

        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO ' . Dango_Utilities_DB::search_summary_table() . ' (terms, search_date, search_count, last_hits) VALUES (%s, %s, 1, %d)
                ON DUPLICATE KEY UPDATE search_count = search_count + 1, last_hits = VALUES(last_hits)',
                $summary_term,
                self::site_date(),
                $hit_count
            )
        );

        $this->last_recorded_term = $term;
        $this->last_recorded_hits = $hit_count;
        $this->saved_this_request = true;

        $this->trim_recent_history();
    }

    /**
     * Updates hit count for the current request without double-incrementing search_count.
     */
    private function update_recorded_hits( string $term, int $new_hits ): void {
        global $wpdb;
        $summary_term = trim( (string) preg_replace( '/[,"\s]+/', ' ', $term ) );

        if ( $this->last_recent_id > 0 ) {
            $wpdb->query(
                $wpdb->prepare(
                    'UPDATE ' . Dango_Utilities_DB::search_recent_table() . ' SET hits = %d WHERE id = %d',
                    $new_hits,
                    $this->last_recent_id
                )
            );
        }

        $wpdb->query(
            $wpdb->prepare(
                'UPDATE ' . Dango_Utilities_DB::search_summary_table() . ' SET last_hits = %d WHERE terms = %s AND search_date = %s',
                $new_hits,
                $summary_term,
                self::site_date()
            )
        );

        $this->last_recorded_hits = $new_hits;
    }

    /**
     * Renders the complete, upgraded Search Analytics reporting dashboard.
     */
    public function render_admin(): void {
        if ( ! $this->can_view() ) {
            echo '<p>' . esc_html__( 'You do not have permission to view search analytics.', 'dango-system-utilities' ) . '</p>';
            return;
        }

        // Selected timeframe filter (today, 7, 30, 90, all)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '30';
        $valid_periods = array(
            'today' => array( 'label' => __( 'Today', 'dango-system-utilities' ), 'days' => 0 ),
            '7'     => array( 'label' => __( 'Last 7 Days', 'dango-system-utilities' ), 'days' => 7 ),
            '30'    => array( 'label' => __( 'Last 30 Days', 'dango-system-utilities' ), 'days' => 30 ),
            '90'    => array( 'label' => __( 'Last 90 Days', 'dango-system-utilities' ), 'days' => 90 ),
            'all'   => array( 'label' => __( 'All Time', 'dango-system-utilities' ), 'days' => -1 ),
        );
        if ( 'custom' === $period && $this->read_range() ) {
            $valid_periods['custom'] = array(
                /* translators: 1: first date, 2: last date */
                'label' => sprintf( __( '%1$s to %2$s', 'dango-system-utilities' ), date_i18n( get_option( 'date_format' ), strtotime( $this->range[0] ) ), date_i18n( get_option( 'date_format' ), strtotime( $this->range[1] ) ) ),
                'days'  => -2,
            );
        }
        if ( ! isset( $valid_periods[ $period ] ) ) {
            $period = '30';
        }
        $selected_days = $valid_periods[ $period ]['days'];

        echo '<h2>' . esc_html__( 'Search Analytics & Customer Demand', 'dango-system-utilities' ) . '</h2>';
        echo '<p class="dango-subtitle">' . esc_html__( 'Admin-only reporting of visitor search queries and catalog demand. Identifies popular items and zero-result search gaps.', 'dango-system-utilities' ) . '</p>';

        // Migration result feedback
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['migrated_summary'] ) || isset( $_GET['migrated_recent'] ) ) {
            $ms = isset( $_GET['migrated_summary'] ) ? absint( $_GET['migrated_summary'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $mr = isset( $_GET['migrated_recent'] ) ? absint( $_GET['migrated_recent'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            echo '<div class="notice notice-success inline" style="margin:15px 0;"><p>';
            echo esc_html( sprintf( /* translators: 1: summary rows, 2: recent rows */ __( 'Migration complete: %1$d summary row(s) and %2$d recent search row(s) imported from Search Meter.', 'dango-system-utilities' ), $ms, $mr ) );
            echo '</p></div>';
        }

        global $wpdb;
        $old_summary = $wpdb->prefix . 'searchmeter';
        $old_recent  = $wpdb->prefix . 'searchmeter_recent';
        $old_tables_exist = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_summary ) ) === $old_summary ) || ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_recent ) ) === $old_recent );
        $has_old_data = $old_tables_exist && ! get_option( 'dango_utilities_searchmeter_migrated' );

        if ( $has_old_data ) {
            $migrate_url = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_migrate_search_data' ), 'dango_utilities_migrate_search_data' );
            echo '<div class="notice notice-warning inline" style="margin: 15px 0; padding: 12px; border-left: 4px solid #ffb900; background: #fff; box-shadow: 0 1px 1px 0 rgba(0,0,0,.1);"><p>';
            echo '<strong>' . esc_html__( 'Old Search Meter Data Detected:', 'dango-system-utilities' ) . '</strong> ';
            echo esc_html__( 'We found search history data from the old Search Meter plugin. You can migrate it to the new database tables with one click.', 'dango-system-utilities' );
            echo '<br><br><a class="button button-primary" href="' . esc_url( $migrate_url ) . '">' . esc_html__( 'Migrate Old Search History Data', 'dango-system-utilities' ) . '</a>';
            echo '</p></div>';
        }

        // Timeframe tabs and Export Bar
        echo '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin:20px 0 15px;">';

        // Timeframe selector buttons
        echo '<div class="dango-timeframe-selector" style="display:inline-flex;background:#fff;border:1px solid #cbd5e1;border-radius:6px;overflow:hidden;padding:2px;">';
        foreach ( $valid_periods as $p_key => $p_data ) {
            if ( 'custom' === $p_key ) {
                continue;
            }
            $p_url     = add_query_arg( array( 'page' => 'dango-utilities-search-report', 'period' => $p_key ), admin_url( 'admin.php' ) );
            $is_active = ( $period === $p_key );
            $bg_color  = $is_active ? '#2271b1' : 'transparent';
            $txt_color = $is_active ? '#fff' : '#475569';
            $font_wt   = $is_active ? '600' : '400';
            echo '<a href="' . esc_url( $p_url ) . '" style="padding:6px 14px;font-size:13px;text-decoration:none;font-weight:' . esc_attr( $font_wt ) . ';background:' . esc_attr( $bg_color ) . ';color:' . esc_attr( $txt_color ) . ';border-radius:4px;transition:background .15s ease;">' . esc_html( $p_data['label'] ) . '</a>';
        }
        echo '</div>';

        // A date range of your own (a campaign week, a sale weekend).
        $range = null !== $this->range ? $this->range : array( self::site_date( 6 ), self::site_date( 0 ) );
        echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="dango-search-range" style="display:inline-flex;gap:6px;align-items:center;">';
        echo '<input type="hidden" name="page" value="dango-utilities-search-report"><input type="hidden" name="period" value="custom">';
        echo '<label>' . esc_html__( 'From', 'dango-system-utilities' ) . ' <input type="date" name="from" value="' . esc_attr( $range[0] ) . '" max="' . esc_attr( self::site_date( 0 ) ) . '"></label>';
        echo '<label>' . esc_html__( 'to', 'dango-system-utilities' ) . ' <input type="date" name="to" value="' . esc_attr( $range[1] ) . '" max="' . esc_attr( self::site_date( 0 ) ) . '"></label>';
        echo '<button type="submit" class="button' . ( 'custom' === $period ? ' button-primary' : '' ) . '">' . esc_html__( 'Show', 'dango-system-utilities' ) . '</button>';
        echo '</form>';

        // Export Actions
        $range_args  = 'custom' === $period ? array( 'from' => $this->range[0], 'to' => $this->range[1] ) : array();
        $summary_url = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'dango_utilities_export_search_summary', 'days' => $period ), $range_args ), admin_url( 'admin-post.php' ) ), 'dango_utilities_export_search_summary' );
        $zero_url    = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'dango_utilities_export_search_zero', 'days' => $period ), $range_args ), admin_url( 'admin-post.php' ) ), 'dango_utilities_export_search_zero' );
        $recent_url  = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_export_search_recent' ), 'dango_utilities_export_search_recent' );

        echo '<div style="display:inline-flex;gap:8px;align-items:center;">';
        echo '<a class="button button-secondary" href="' . esc_url( $summary_url ) . '"><span class="dashicons dashicons-download" style="vertical-align:text-bottom;font-size:16px;"></span> ' . esc_html__( 'Export Summary CSV', 'dango-system-utilities' ) . '</a>';
        echo '<a class="button button-secondary" href="' . esc_url( $zero_url ) . '"><span class="dashicons dashicons-warning" style="vertical-align:text-bottom;font-size:16px;color:#b32d2e;"></span> ' . esc_html__( 'Export 0-Result CSV', 'dango-system-utilities' ) . '</a>';
        echo '<a class="button button-secondary" href="' . esc_url( $recent_url ) . '"><span class="dashicons dashicons-clock" style="vertical-align:text-bottom;font-size:16px;"></span> ' . esc_html__( 'Export Log CSV', 'dango-system-utilities' ) . '</a>';
        echo '</div>';

        echo '</div>';

        // KPI Cards for Selected Timeframe
        $this->render_overview_cards_for_period( $selected_days, $valid_periods[ $period ]['label'] );
        $this->render_counting_status();

        // Live Term Instant Search Filter Input
        echo '<div style="margin:20px 0 15px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:12px 16px;display:flex;align-items:center;gap:12px;box-shadow:0 1px 2px rgba(0,0,0,0.03);">';
        echo '<span class="dashicons dashicons-search" style="color:#64748b;font-size:20px;"></span>';
        echo '<input type="text" id="dango-search-term-filter" placeholder="' . esc_attr__( 'Instant filter keywords in tables below (e.g. pigmentation, serum, cream, jacket)...', 'dango-system-utilities' ) . '" style="flex:1;border:none;outline:none;font-size:14px;background:transparent;">';
        echo '<span id="dango-filter-count" style="font-size:12px;color:#64748b;"></span>';
        echo '</div>';

        // Data Tables
        echo '<div class="dango-search-tables-container">';
        $this->render_summary_table( $selected_days, true, sprintf( /* translators: %s: timeframe label */ __( 'Top Searches: %s', 'dango-system-utilities' ), $valid_periods[ $period ]['label'] ), 30 );
        $this->render_summary_table( $selected_days, false, sprintf( /* translators: %s: timeframe label */ __( 'Unsuccessful Searches (0 Results): %s', 'dango-system-utilities' ), $valid_periods[ $period ]['label'] ), 30 );
        // Two day-level views, grouped by term with a count each, in place of
        // the old raw timestamped log: "what did people look for today" is the
        // question a shop owner actually asks. The full log is still available
        // as a CSV export for anyone who wants the individual rows.
        $this->render_summary_table(
            0,
            true,
            __( 'Searches Today', 'dango-system-utilities' ),
            30,
            self::site_date( 0 )
        );
        $this->render_summary_table(
            0,
            true,
            __( 'Searches Yesterday', 'dango-system-utilities' ),
            30,
            self::site_date( 1 )
        );
        echo '</div>';


        // Reset Data Action
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:40px;padding-top:20px;border-top:1px solid #e2e8f0;">';
        echo '<input type="hidden" name="action" value="dango_utilities_reset_search_data_from_search">';
        wp_nonce_field( 'dango_utilities_reset_search_data_from_search' );
        echo '<p><button type="submit" class="button button-link-delete" data-confirm="' . esc_attr__( 'Delete all recorded search history and summary analytics? This cannot be undone.', 'dango-system-utilities' ) . '">' . esc_html__( 'Reset All Search Analytics Data', 'dango-system-utilities' ) . '</button></p>';
        echo '</form>';
    }

    /**
     * Say plainly what is and is not being counted.
     *
     * The single most common "the numbers are wrong" report has nothing to do
     * with the numbers: a site owner searches their own shop while logged in to
     * check the report, those searches are deliberately ignored, and the count
     * does not move. The second is a page cache serving the search page without
     * WordPress running at all. Both are invisible unless the report says so.
     */
    private function render_counting_status(): void {
        $notes = array();

        if ( $this->settings->get( 'search_analytics', 'ignore_admin_searches', true ) && current_user_can( 'manage_options' ) ) {
            $notes[] = __( 'Searches made while logged in as an administrator are not counted — that includes you, and the "Test" buttons below. To see a search being counted, search from a private browser window.', 'dango-system-utilities' );
        }

        $ignored_roles = array_filter( explode( ',', (string) $this->settings->get( 'search_analytics', 'ignore_roles', '' ) ) );
        if ( $ignored_roles ) {
            $names = array();
            foreach ( $ignored_roles as $role ) {
                $names[] = isset( wp_roles()->role_names[ $role ] ) ? translate_user_role( wp_roles()->role_names[ $role ] ) : $role;
            }
            /* translators: %s: list of role names */
            $notes[] = sprintf( __( 'Searches by signed-in users with these roles are not counted: %s.', 'dango-system-utilities' ), implode( ', ', $names ) );
        }

        if ( $this->settings->get( 'search_analytics', 'ignore_bots', true ) ) {
            $notes[] = __( 'Crawlers, uptime monitors and scripts are not counted, and neither is a request with no browser identification.', 'dango-system-utilities' );
        }

        $min = absint( $this->settings->get( 'search_analytics', 'min_term_length', 2 ) );
        if ( $min > 1 ) {
            $notes[] = sprintf(
                /* translators: %s: minimum number of characters */
                _n( 'Terms shorter than %s character are not counted.', 'Terms shorter than %s characters are not counted.', $min, 'dango-system-utilities' ),
                number_format_i18n( $min )
            );
        }

        $notes[] = __( 'Only the search results page is counted, once per visit to it. Live suggestions while someone types, and later pages of results, are not searches of their own.', 'dango-system-utilities' );
        $notes[] = __( '"Results" is how many matches the visitor was shown at their most recent search. It does not change when you add products later — use "Check again now" under Unsuccessful Searches for today\'s numbers.', 'dango-system-utilities' );

        if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
            $notes[] = __( 'A page cache is active on this site. A search page served from the cache never reaches WordPress, so it cannot be counted. If searches seem to be missing, exclude URLs containing "?s=" from your cache.', 'dango-system-utilities' );
        }

        echo '<details class="dango-search-counting dango-callout dango-callout-info"><summary><strong>' . esc_html__( 'What is counted here', 'dango-system-utilities' ) . '</strong></summary><ul>';
        foreach ( $notes as $note ) {
            echo '<li>' . esc_html( $note ) . '</li>';
        }
        echo '</ul></details>';
    }

    /**
     * How many results each term finds right now, as a logged-out visitor would
     * see them. Read-only: the recorded history is left exactly as it was, so a
     * term that failed last week still shows that it did.
     */
    public function ajax_recheck_terms(): void {
        check_ajax_referer( 'dango_utilities_search_recheck', 'nonce' );

        if ( ! $this->can_view() ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to view search analytics.', 'dango-system-utilities' ) ), 403 );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each term is sanitized below.
        $raw   = isset( $_POST['terms'] ) && is_array( $_POST['terms'] ) ? wp_unslash( $_POST['terms'] ) : array();
        $terms = array_slice( array_unique( array_filter( array_map( 'sanitize_text_field', $raw ) ) ), 0, 50 );

        $counts = array();
        $fixed  = 0;
        foreach ( $terms as $term ) {
            // 'any' honours exclude_from_search, which is what the front-end
            // search does, and 'publish' is what a visitor is allowed to see —
            // an administrator's own query would also count private posts.
            $query = new WP_Query(
                array(
                    's'                      => $term,
                    'post_type'              => 'any',
                    'post_status'            => 'publish',
                    'posts_per_page'         => 1,
                    'fields'                 => 'ids',
                    'ignore_sticky_posts'    => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                )
            );

            $counts[ $term ] = (int) $query->found_posts;
            if ( $counts[ $term ] > 0 ) {
                ++$fixed;
            }
        }

        wp_send_json_success(
            array(
                'heading' => __( 'Now', 'dango-system-utilities' ),
                'counts'  => $counts,
                'summary' => sprintf(
                    /* translators: 1: terms that now return results, 2: terms checked */
                    __( '%1$s of %2$s now return results. The history above is unchanged.', 'dango-system-utilities' ),
                    number_format_i18n( $fixed ),
                    number_format_i18n( count( $terms ) )
                ),
            )
        );
    }

    public function register_dashboard_widget(): void {
        if ( $this->can_view() ) {
            wp_add_dashboard_widget( 'dango_utilities_search_widget', __( 'DANGO System Utilities Search Analytics', 'dango-system-utilities' ), array( $this, 'render_dashboard_widget' ) );
        }
    }
    /**
     * Compact "today" counters for the dashboard widget — one lightweight indexed query.
     */
    public function render_dashboard_widget(): void {
        $this->render_today_summary();
        $this->render_summary_table( 7, true, __( 'Last 7 Days', 'dango-system-utilities' ), 8 );
        echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => 'dango-utilities-search-report' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Open full Search Analytics dashboard &rarr;', 'dango-system-utilities' ) . '</a></p>';
    }

    private function render_today_summary(): void {
        global $wpdb;

        $stats = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT
                    COALESCE(SUM(search_count), 0) AS searches,
                    COUNT(DISTINCT terms) AS terms,
                    COALESCE(SUM(CASE WHEN last_hits = 0 THEN search_count ELSE 0 END), 0) AS zero_hits
                FROM ' . Dango_Utilities_DB::search_summary_table() . '
                WHERE search_date = %s',
                self::site_date()
            )
        );

        $searches  = $stats ? (int) $stats->searches : 0;
        $terms     = $stats ? (int) $stats->terms : 0;
        $zero_hits = $stats ? (int) $stats->zero_hits : 0;

        echo '<div style="display:flex;gap:10px;margin:0 0 12px;">';
        foreach ( array(
            array( __( 'Searches Today', 'dango-system-utilities' ), number_format_i18n( $searches ), '#1d2327' ),
            array( __( 'Distinct Terms', 'dango-system-utilities' ), number_format_i18n( $terms ), '#1d2327' ),
            array( __( 'No Results', 'dango-system-utilities' ), number_format_i18n( $zero_hits ), $zero_hits > 0 ? '#b32d2e' : '#00a32a' ),
        ) as $stat ) {
            list( $label, $value, $color ) = $stat;
            echo '<div style="flex:1;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:8px 10px;text-align:center;">';
            echo '<div style="font-size:20px;font-weight:600;line-height:1.2;color:' . esc_attr( $color ) . ';">' . esc_html( (string) $value ) . '</div>';
            echo '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.3px;color:#646970;">' . esc_html( $label ) . '</div>';
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Renders high-performance KPI overview cards for the selected timeframe.
     */
    private function render_overview_cards_for_period( int $days, string $period_label ): void {
        global $wpdb;
        $table = Dango_Utilities_DB::search_summary_table();

        $where = $this->window_where( $days );

        // Both figures below are derived from the same per-term rollup the
        // tables further down the page use, so the cards and the tables can no
        // longer disagree with each other.
        //
        // Two things were wrong here before:
        //
        //   Zero-result rate counted a term's searches as failures whenever any
        //   single day's row recorded 0 hits, even though the table below
        //   listed only terms still returning nothing. A term that failed last
        //   week and works today was counted as a failure and omitted from the
        //   list of failures at the same time.
        //
        //   "Avg results / search" was AVG(last_hits) — an average over rows,
        //   not over searches. One term searched five hundred times counted
        //   exactly as much as one searched once, so the number described the
        //   catalogue rather than what visitors experienced. It is now weighted
        //   by how many times each term was actually searched.
        $stats = $wpdb->get_row(
            "SELECT
                COALESCE(SUM(searches), 0) AS total_searches,
                COUNT(*) AS unique_terms,
                COALESCE(SUM(CASE WHEN hits = 0 THEN searches ELSE 0 END), 0) AS zero_hits,
                CASE WHEN SUM(searches) > 0 THEN SUM(hits * searches) / SUM(searches) ELSE 0 END AS avg_hits
            FROM (
                SELECT terms,
                    SUM(search_count) AS searches,
                    CAST(SUBSTRING(MAX(CONCAT(search_date, ' ', LPAD(last_hits, 10, '0'))), 12) AS UNSIGNED) AS hits
                FROM {$table}
                {$where}
                GROUP BY terms
            ) AS rollup"
        );

        $total_searches = $stats ? (int) $stats->total_searches : 0;
        $unique_terms   = $stats ? (int) $stats->unique_terms : 0;
        $zero_hits      = $stats ? (int) $stats->zero_hits : 0;
        $avg_hits       = $stats ? round( (float) $stats->avg_hits, 1 ) : 0;

        $zero_rate  = ( $total_searches > 0 ) ? round( ( $zero_hits / $total_searches ) * 100, 1 ) : 0;
        $zero_color = ( $zero_rate > 20 ) ? '#b32d2e' : ( $zero_rate > 10 ? '#d97706' : '#00a32a' );

        $card = function ( $label, $value, $sub = '', $accent = '#2271b1' ) {
            echo '<div style="flex:1 1 180px;min-width:160px;background:#fff;border:1px solid #cbd5e1;border-top:3px solid ' . esc_attr( $accent ) . ';border-radius:6px;padding:14px 18px;box-shadow:0 1px 2px rgba(0,0,0,0.03);">';
            echo '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.5px;font-weight:600;color:#64748b;">' . esc_html( $label ) . '</div>';
            echo '<div style="font-size:26px;font-weight:700;line-height:1.25;margin:4px 0 2px;color:#0f172a;">' . esc_html( (string) $value ) . '</div>';
            if ( '' !== $sub ) {
                echo '<div style="font-size:12px;color:#64748b;">' . wp_kses_post( $sub ) . '</div>';
            }
            echo '</div>';
        };

        echo '<div style="display:flex;flex-wrap:wrap;gap:12px;margin:0 0 10px;">';
        $card(
            sprintf( /* translators: %s: timeframe */ __( 'Total Searches (%s)', 'dango-system-utilities' ), $period_label ),
            number_format_i18n( $total_searches ),
            sprintf( /* translators: %s: count */ esc_html__( '%s total customer queries', 'dango-system-utilities' ), number_format_i18n( $total_searches ) ),
            '#2271b1'
        );
        $card(
            __( 'Unique Keywords', 'dango-system-utilities' ),
            number_format_i18n( $unique_terms ),
            __( 'Distinct search phrases', 'dango-system-utilities' ),
            '#0ea5e9'
        );
        $card(
            __( 'Zero-Result Rate', 'dango-system-utilities' ),
            $zero_rate . '%',
            sprintf( /* translators: 1: count, 2: total */ esc_html__( '%1$s of %2$s searches had 0 hits', 'dango-system-utilities' ), number_format_i18n( $zero_hits ), number_format_i18n( $total_searches ) ),
            $zero_color
        );
        $card(
            __( 'Avg Results / Search', 'dango-system-utilities' ),
            number_format_i18n( $avg_hits, 1 ),
            __( 'Average hits per query', 'dango-system-utilities' ),
            '#64748b'
        );
        echo '</div>';
    }

    /**
     * Renders summary table with 1-click frontend test links.
     */
    /**
     * Terms searched over a window, grouped with a count each.
     *
     * @param int      $days              Days back; 0 means today, -1 all time.
     * @param bool     $include_successes False lists only zero-result terms.
     * @param string   $exact_date        Y-m-d to report one single day instead.
     */
    private function render_summary_table( int $days, bool $include_successes, string $title, int $limit = 30, string $exact_date = '' ): void {
        global $wpdb;
        $having = $include_successes ? '' : 'HAVING CAST(hits AS UNSIGNED) = 0';

        $where = ( '' !== $exact_date )
            ? $wpdb->prepare( 'WHERE search_date = %s', $exact_date )
            : $this->window_where( $days );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT terms, SUM(search_count) AS searches, CAST(SUBSTRING(MAX(CONCAT(search_date, ' ', LPAD(last_hits, 10, '0'))), 12) AS UNSIGNED) AS hits
                FROM " . Dango_Utilities_DB::search_summary_table() . "
                {$where}
                GROUP BY terms {$having}
                ORDER BY searches DESC, terms ASC
                LIMIT %d",
                $limit
            )
        );

        echo '<div style="margin-top:24px;">';
        echo '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">';
        echo '<h3 style="margin:0;font-size:16px;">' . esc_html( $title ) . '</h3>';
        echo '</div>';

        if ( ! $include_successes ) {
            echo '<p style="font-size:12px;color:#64748b;margin:0 0 10px;">' . esc_html__( 'These keywords were searched by customers but returned 0 results. Use these insights to add new products, adjust titles, or add relevant tags.', 'dango-system-utilities' ) . '</p>';
        }

        if ( empty( $rows ) ) {
            echo '<p style="background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:14px 18px;color:#64748b;"><em>' . ( $include_successes ? esc_html__( 'No searches recorded for this period.', 'dango-system-utilities' ) : esc_html__( 'Great news! All searches in this period found matching results (0 zero-result searches).', 'dango-system-utilities' ) ) . '</em></p>';
            echo '</div>';
            return;
        }

        // Only the main "unsuccessful" table gets the re-check: it is the one
        // that goes stale in a way worth acting on, when products are added.
        $table_id = ( ! $include_successes && '' === $exact_date ) ? 'dango-search-zero' : '';
        if ( '' !== $table_id ) {
            echo '<p style="display:flex;align-items:center;gap:10px;margin:0 0 10px;">';
            echo '<button type="button" class="button" id="dango-search-recheck" data-table="#' . esc_attr( $table_id ) . '">' . esc_html__( 'Check again now', 'dango-system-utilities' ) . '</button>';
            echo '<span id="dango-search-recheck-status" class="description" role="status" aria-live="polite">' . esc_html__( 'Runs each term below against your site as a logged-out visitor would, to see which have been fixed since.', 'dango-system-utilities' ) . '</span>';
            echo '</p>';
        }

        echo '<table' . ( '' !== $table_id ? ' id="' . esc_attr( $table_id ) . '"' : '' ) . ' class="widefat striped dango-search-table" style="background:#fff;border:1px solid #cbd5e1;border-radius:6px;overflow:hidden;"><thead><tr><th style="padding:10px 14px;">' . esc_html__( 'Search Term', 'dango-system-utilities' ) . '</th><th style="width:140px;padding:10px 14px;">' . esc_html__( 'Searches', 'dango-system-utilities' ) . '</th><th style="width:140px;padding:10px 14px;" title="' . esc_attr__( 'Matches the visitor was shown at their most recent search for this term.', 'dango-system-utilities' ) . '">' . esc_html__( 'Results (last search)', 'dango-system-utilities' ) . '</th><th style="width:110px;padding:10px 14px;text-align:right;">' . esc_html__( 'Action', 'dango-system-utilities' ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            $hits_count = (int) $row->hits;
            $hits_badge = ( 0 === $hits_count )
                ? '<span style="display:inline-block;padding:2px 8px;font-size:11px;font-weight:600;background:#fee2e2;color:#b91c1c;border-radius:4px;">0 hits</span>'
                : '<span style="font-weight:600;color:#0f172a;">' . esc_html( number_format_i18n( $hits_count ) ) . '</span>';

            $test_url = add_query_arg( 's', $row->terms, home_url( '/' ) );

            echo '<tr><td class="dango-term-cell" style="padding:10px 14px;font-weight:500;"><strong>' . esc_html( $row->terms ) . '</strong></td><td style="padding:10px 14px;">' . esc_html( number_format_i18n( (int) $row->searches ) ) . '</td><td style="padding:10px 14px;">' . wp_kses_post( $hits_badge ) . '</td><td style="padding:10px 14px;text-align:right;"><a href="' . esc_url( $test_url ) . '" target="_blank" rel="noopener" class="button button-small" style="font-size:11px;" title="' . esc_attr__( 'Open this search on your site. Searches you make while logged in as an administrator are not counted.', 'dango-system-utilities' ) . '">' . esc_html__( 'Test ↗', 'dango-system-utilities' ) . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Renders recent searches table with request details and live test links.
     */
    /**
     * Crawlers and scrapers hit ?s= URLs constantly. Match bot markers in User-Agent.
     */
    private function is_bot_request(): bool {
        $agent = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );

        if ( '' === $agent ) {
            return true;
        }

        $markers = array(
            'bot', 'crawl', 'spider', 'slurp', 'archiver', 'scraper', 'monitor',
            'preview', 'fetch', 'curl', 'wget', 'python-requests', 'httpclient',
            'headless', 'phantomjs', 'lighthouse', 'facebookexternalhit',
            'ahrefs', 'semrush', 'mj12', 'dotbot', 'petalsearch', 'bytespider',
            'yandex', 'baiduspider', 'applebot', 'gptbot', 'ccbot', 'claudebot',
            'perplexity', 'amazonbot', 'dataforseo', 'serpstat', 'screaming frog',
            'go-http-client', 'okhttp', 'java/', 'axios', 'guzzle', 'postman',
            'uptime', 'pingdom', 'statuscake', 'site24x7', 'newrelic',
        );

        foreach ( $markers as $marker ) {
            if ( false !== stripos( $agent, $marker ) ) {
                return true;
            }
        }

        return false;
    }

    private function is_filtered_term( string $term ): bool {
        $words = preg_split( '/\s+/', (string) $this->settings->get( 'search_analytics', 'filter_words', '' ) );
        foreach ( array_filter( $words ) as $word ) {
            if ( false !== stripos( $term, $word ) ) {
                return true;
            }
        }
        return false;
    }

    private function trim_recent_history(): void {
        global $wpdb;
        $limit = absint( $this->settings->get( 'search_analytics', 'recent_history_limit', 500 ) );
        $threshold = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id FROM ' . Dango_Utilities_DB::search_recent_table() . ' ORDER BY searched_at DESC, id DESC LIMIT %d, 1',
                $limit
            )
        );

        if ( $threshold ) {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Dango_Utilities_DB::search_recent_table() . ' WHERE id < %d', absint( $threshold ) ) );
        }
    }

    private function can_view(): bool {
        return current_user_can( (string) $this->settings->get( 'search_analytics', 'view_capability', 'manage_options' ) );
    }

    private function verify_export( string $nonce ): void {
        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( $nonce );
    }

    private function csv( string $name, array $headers, array $rows ): void {
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name . '-' . gmdate( 'Y-m-d' ) . '.csv' ) . '"' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, $headers, ',', '"', '' );
        foreach ( $rows as $row ) {
            fputcsv( $out, Dango_Utilities_DB::csv_cells( array_values( (array) $row ) ), ',', '"', '' );
        }
        fclose( $out );
        exit;
    }

    public function export_summary(): void {
        $this->verify_export( 'dango_utilities_export_search_summary' );
        global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $days_param = isset( $_GET['days'] ) ? sanitize_key( wp_unslash( $_GET['days'] ) ) : '30';

        // Same window as the on-screen report, so an export never covers a
        // different span of days than the table it was downloaded from.
        if ( 'custom' === $days_param && $this->read_range() ) {
            $days = -2;
        } elseif ( 'today' === $days_param || '0' === $days_param ) {
            $days = 0;
        } elseif ( 'all' === $days_param ) {
            $days = -1;
        } else {
            $days = is_numeric( $days_param ) ? absint( $days_param ) : 30;
        }

        $where = $this->window_where( $days );

        $rows = $wpdb->get_results(
            "SELECT terms, SUM(search_count) AS searches, CAST(SUBSTRING(MAX(CONCAT(search_date, ' ', LPAD(last_hits, 10, '0'))), 12) AS UNSIGNED) AS last_hits
            FROM " . Dango_Utilities_DB::search_summary_table() . "
            {$where}
            GROUP BY terms
            ORDER BY searches DESC, terms ASC
            LIMIT 10000",
            ARRAY_A
        );
        $this->csv( 'dango-search-summary', array( 'Term', 'Searches', 'Last Hits' ), $rows ?: array() );
    }

    public function export_zero_results(): void {
        $this->verify_export( 'dango_utilities_export_search_zero' );
        global $wpdb;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $days_param = isset( $_GET['days'] ) ? sanitize_key( wp_unslash( $_GET['days'] ) ) : '30';

        // Same window as the on-screen report, so an export never covers a
        // different span of days than the table it was downloaded from.
        if ( 'custom' === $days_param && $this->read_range() ) {
            $days = -2;
        } elseif ( 'today' === $days_param || '0' === $days_param ) {
            $days = 0;
        } elseif ( 'all' === $days_param ) {
            $days = -1;
        } else {
            $days = is_numeric( $days_param ) ? absint( $days_param ) : 30;
        }

        $where = $this->window_where( $days );

        $rows = $wpdb->get_results(
            "SELECT terms, SUM(search_count) AS searches, CAST(SUBSTRING(MAX(CONCAT(search_date, ' ', LPAD(last_hits, 10, '0'))), 12) AS UNSIGNED) AS last_hits
            FROM " . Dango_Utilities_DB::search_summary_table() . "
            {$where}
            GROUP BY terms
            HAVING last_hits = 0
            ORDER BY searches DESC, terms ASC
            LIMIT 10000",
            ARRAY_A
        );
        $this->csv( 'dango-unsuccessful-searches-0-hits', array( 'Term', 'Failed Searches', 'Last Hits' ), $rows ?: array() );
    }

    public function export_recent(): void {
        $this->verify_export( 'dango_utilities_export_search_recent' );
        global $wpdb;
        $rows = $wpdb->get_results(
            'SELECT searched_at, terms, hits, details FROM ' . Dango_Utilities_DB::search_recent_table() . ' ORDER BY searched_at DESC LIMIT 5000',
            ARRAY_A
        );
        $this->csv( 'dango-search-recent-log', array( 'Searched At (UTC)', 'Term', 'Hits', 'Details' ), $rows ?: array() );
    }

    public function reset_search_data(): void {
        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_reset_search_data_from_search' );
        Dango_Utilities_DB::reset_search_data();
        // Re-arm the Search Meter migration so old data can be re-imported cleanly.
        delete_option( 'dango_utilities_searchmeter_migrated' );
        wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities-search-report', 'search_reset' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function migrate_search_data(): void {
        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        check_admin_referer( 'dango_utilities_migrate_search_data' );

        global $wpdb;
        $old_summary = $wpdb->prefix . 'searchmeter';
        $old_recent  = $wpdb->prefix . 'searchmeter_recent';

        $summary_migrated = 0;
        $recent_migrated  = 0;

        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_summary ) ) === $old_summary ) {
            $inserted = $wpdb->query(
                'INSERT IGNORE INTO ' . Dango_Utilities_DB::search_summary_table() . ' (terms, search_date, search_count, last_hits)
                SELECT terms, search_date, search_count, last_hits FROM ' . $old_summary
            );
            if ( false !== $inserted ) {
                $summary_migrated = absint( $inserted );
            }
        }

        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_recent ) ) === $old_recent ) {
            $details_select = $this->settings->get( 'search_analytics', 'verbose_details', false ) ? 'details' : "''";
            $inserted = $wpdb->query(
                'INSERT IGNORE INTO ' . Dango_Utilities_DB::search_recent_table() . ' (terms, searched_at, hits, details)
                SELECT terms, datetime, hits, ' . $details_select . ' FROM ' . $old_recent
            );
            if ( false !== $inserted ) {
                $recent_migrated = absint( $inserted );
            }
        }

        update_option( 'dango_utilities_searchmeter_migrated', 1, false );

        wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities-search-report', 'migrated_summary' => $summary_migrated, 'migrated_recent' => $recent_migrated ), admin_url( 'admin.php' ) ) );
        exit;
    }
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
}
