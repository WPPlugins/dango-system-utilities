<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Cron_Manager {
    // Every admin_post_* handler in this class calls verify() as its first line,
    // which enforces the capability and runs check_admin_referer( $nonce ) before
    // any request data is touched. PHPCS cannot follow the nonce check through
    // that wrapper, so the NonceVerification sniffs are suppressed with intent
    // for the class; the actual verification is real and present.
    // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_filter( 'cron_schedules', array( $this, 'custom_schedules' ) );
        add_action( 'wp_loaded', array( $this, 'block_paused_hooks' ), 1 );
        foreach ( array(
            'run_cron',
            'delete_cron',
            'pause_cron',
            'resume_cron',
            'export_cron_csv',
            'clean_failed_actions',
            'add_schedule',
            'delete_schedule',
            'add_cron',
            'bulk_delete_cron'
        ) as $action ) {
            add_action( 'admin_post_dango_utilities_' . $action, array( $this, $action ) );
        }
    }

    public function render_admin(): void {
        if ( ! $this->can_view() ) {
            echo '<p>' . esc_html__( 'You do not have permission to view cron tools.', 'dango-system-utilities' ) . '</p>';
            return;
        }

        $export = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_export_cron_csv' ), 'dango_utilities_export_cron_csv' );
        $clean  = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_clean_failed_actions' ), 'dango_utilities_clean_failed_actions' );
        echo '<h2>' . esc_html__( 'Cron Manager', 'dango-system-utilities' ) . '</h2>';
        echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export Cron CSV', 'dango-system-utilities' ) . '</a> ';
        echo '<a class="button button-link-delete" data-confirm="' . esc_attr__( 'Delete failed Action Scheduler actions?', 'dango-system-utilities' ) . '" href="' . esc_url( $clean ) . '">' . esc_html__( 'Clean Failed Action Scheduler Tasks', 'dango-system-utilities' ) . '</a></p>';

        $this->render_events_table();

        // Custom schedules table
        $custom = get_option( 'dango_utilities_custom_schedules', array() );
        if ( ! empty( $custom ) && is_array( $custom ) ) {
            echo '<h3 style="margin-top:20px;">' . esc_html__( 'Your Custom Schedules', 'dango-system-utilities' ) . '</h3>';
            echo '<table class="widefat striped"><thead><tr><th>Slug</th><th>Interval</th><th>Display Label</th><th>Actions</th></tr></thead><tbody>';
            foreach ( $custom as $slug => $data ) {
                $del_url = wp_nonce_url( add_query_arg( array( 'action' => 'dango_utilities_delete_schedule', 'schedule' => $slug ), admin_url( 'admin-post.php' ) ), 'dango_utilities_delete_schedule' );
                echo '<tr><td><code>' . esc_html( $slug ) . '</code></td><td>' . esc_html( $data['interval'] ) . 's</td><td>' . esc_html( $data['display'] ) . '</td><td><a class="submitdelete" data-confirm="' . esc_attr__( 'Delete this schedule definition?', 'dango-system-utilities' ) . '" href="' . esc_url( $del_url ) . '">Delete</a></td></tr>';
            }
            echo '</tbody></table>';
        }

        // Forms section
        echo '<div class="dango-status-grid" style="margin-top: 20px;">';

        // Form 1: Add custom schedule
        echo '<div class="dango-card dango-wide"><h3>' . esc_html__( 'Add Custom Schedule', 'dango-system-utilities' ) . '</h3>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="dango_utilities_add_schedule">';
        wp_nonce_field( 'dango_utilities_add_schedule' );
        echo '<p><label>' . esc_html__( 'Schedule Hook/Slug (e.g. five_minutes)', 'dango-system-utilities' ) . '<br><input type="text" name="schedule_name" required class="regular-text"></label></p>';
        echo '<p><label>' . esc_html__( 'Interval (in seconds)', 'dango-system-utilities' ) . '<br><input type="number" name="schedule_interval" required min="1" class="regular-text"></label></p>';
        echo '<p><label>' . esc_html__( 'Display Label (e.g. Every 5 Minutes)', 'dango-system-utilities' ) . '<br><input type="text" name="schedule_display" required class="regular-text"></label></p>';
        submit_button( __( 'Add Schedule', 'dango-system-utilities' ) );
        echo '</form></div>';

        // Form 2: Add custom cron event
        echo '<div class="dango-card dango-wide"><h3>' . esc_html__( 'Add Custom Cron Event', 'dango-system-utilities' ) . '</h3>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="dango_utilities_add_cron">';
        wp_nonce_field( 'dango_utilities_add_cron' );
        echo '<p><label>' . esc_html__( 'Event Hook Name (e.g. my_custom_event)', 'dango-system-utilities' ) . '<br><input type="text" name="cron_hook" required class="regular-text"></label></p>';
        echo '<p><label>' . esc_html__( 'Schedule', 'dango-system-utilities' ) . '<br><select name="cron_schedule" class="postform">';
        echo '<option value="one-time">' . esc_html__( 'One-time (Non-repeating)', 'dango-system-utilities' ) . '</option>';
        foreach ( wp_get_schedules() as $slug => $sched ) {
            echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $sched['display'] ?? $slug ) . '</option>';
        }
        echo '</select></p>';
        echo '<p><label>' . esc_html__( 'Time delay (seconds from now, e.g. 0 for immediate)', 'dango-system-utilities' ) . '<br><input type="number" name="cron_time_offset" value="0" min="0" class="regular-text"></label></p>';
        submit_button( __( 'Add Cron Event', 'dango-system-utilities' ) );
        echo '</form></div>';

        echo '</div>'; // End status grid
    }

    public function custom_schedules( array $schedules ): array {
        $custom = get_option( 'dango_utilities_custom_schedules', array() );
        foreach ( is_array( $custom ) ? $custom : array() as $slug => $data ) {
            if ( ! isset( $schedules[ $slug ] ) && ! empty( $data['interval'] ) ) {
                $schedules[ $slug ] = array(
                    'interval' => absint( $data['interval'] ),
                    'display'  => sanitize_text_field( $data['display'] ?? $slug ),
                );
            }
        }
        return $schedules;
    }

    /**
     * Stop paused events from running, during cron only.
     *
     * This used to run on every request and, for each paused hook, called
     * remove_all_actions() and then bound __return_false to it. A paused cron
     * hook name is just a string an administrator typed, and plenty of them are
     * also ordinary action hooks used elsewhere in WordPress — so a paused
     * entry silently tore the callbacks off that hook for the whole site,
     * front end included, far beyond the scheduled task it was meant to stop.
     *
     * Suppression now happens only inside a real cron run, which is the only
     * request where the scheduled callback would otherwise fire, and it no
     * longer leaves a replacement callback bound to the hook.
     */
    public function block_paused_hooks(): void {
        if ( ! wp_doing_cron() ) {
            return;
        }

        $paused = get_option( 'dango_utilities_paused_crons', array() );
        foreach ( array_keys( is_array( $paused ) ? $paused : array() ) as $hook ) {
            remove_all_actions( $hook );
        }
    }

    public function run_cron(): void {
        $this->verify( 'dango_utilities_run_cron' );
        $hook = sanitize_text_field( wp_unslash( $_GET['hook'] ?? '' ) );
        $sig  = sanitize_text_field( wp_unslash( $_GET['sig'] ?? '' ) );
        $ran  = false;
        $crons = _get_cron_array();
        $schedules = wp_get_schedules();
        foreach ( (array) $crons as $time => $hooks ) {
            if ( isset( $hooks[ $hook ][ $sig ] ) ) {
                $event = $hooks[ $hook ][ $sig ];
                $args  = $event['args'] ?? array();
                $sched = $event['schedule'] ?? false;

                // Take this occurrence off first, as WP-Cron does: rescheduling
                // alone added a second copy and left this one behind. A
                // recurring event then starts a fresh interval from now.
                wp_unschedule_event( $time, $hook, $args );
                if ( $sched && isset( $schedules[ $sched ] ) ) {
                    wp_schedule_event( time() + (int) $schedules[ $sched ]['interval'], $sched, $hook, $args );
                }

                // Intentionally dispatches the selected existing cron hook so the admin can run it on demand.
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
                do_action_ref_array( $hook, $args );

                $ran = true;
                break;
            }
        }
        $this->redirect( array( 'ran' => $ran ? rawurlencode( $hook ) : '0' ) );
    }

    public function delete_cron(): void {
        $this->verify( 'dango_utilities_delete_cron' );
        $hook = sanitize_text_field( wp_unslash( $_GET['hook'] ?? '' ) );
        $sig  = sanitize_text_field( wp_unslash( $_GET['sig'] ?? '' ) );
        $crons = _get_cron_array();
        foreach ( (array) $crons as $time => $hooks ) {
            if ( isset( $hooks[ $hook ][ $sig ] ) ) {
                wp_unschedule_event( $time, $hook, $hooks[ $hook ][ $sig ]['args'] ?? array() );
                break;
            }
        }
        $this->redirect( array( 'deleted' => rawurlencode( $hook ) ) );
    }

    public function pause_cron(): void {
        $this->verify( 'dango_utilities_pause_cron' );
        $hook = sanitize_text_field( wp_unslash( $_GET['hook'] ?? '' ) );
        $paused = get_option( 'dango_utilities_paused_crons', array() );
        $paused = is_array( $paused ) ? $paused : array();
        $paused[ $hook ] = true;
        update_option( 'dango_utilities_paused_crons', $paused, false );
        $this->redirect( array( 'paused' => rawurlencode( $hook ) ) );
    }

    public function resume_cron(): void {
        $this->verify( 'dango_utilities_resume_cron' );
        $hook = sanitize_text_field( wp_unslash( $_GET['hook'] ?? '' ) );
        $paused = get_option( 'dango_utilities_paused_crons', array() );
        $paused = is_array( $paused ) ? $paused : array();
        unset( $paused[ $hook ] );
        update_option( 'dango_utilities_paused_crons', $paused, false );
        $this->redirect( array( 'resumed' => rawurlencode( $hook ) ) );
    }

    public function export_cron_csv(): void {
        $this->verify( 'dango_utilities_export_cron_csv' );
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="dango-cron-events-' . gmdate( 'Y-m-d' ) . '.csv"' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'Hook', 'Schedule', 'Next Run UTC', 'Args' ), ',', '"', '' );
        foreach ( (array) _get_cron_array() as $time => $hooks ) {
            foreach ( $hooks as $hook => $events ) {
                foreach ( $events as $event ) {
                    fputcsv( $out, Dango_Utilities_DB::csv_cells( array( (string) $hook, (string) ( $event['schedule'] ?? 'one-time' ), gmdate( 'Y-m-d H:i:s', $time ), (string) wp_json_encode( $event['args'] ?? array() ) ) ), ',', '"', '' );
                }
            }
        }
        // Streaming a download to the php://output stream, not a real file, so
        // WP_Filesystem does not apply.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose( $out );
        exit;
    }

    public function clean_failed_actions(): void {
        $this->verify( 'dango_utilities_clean_failed_actions' );
        global $wpdb;
        $deleted = 0;
        // Action Scheduler table names are built from $wpdb->prefix and a
        // hard-coded suffix (not user input); identifiers cannot be bound as
        // placeholders. Every value is bound (%s for status, a generated list of
        // %d for the ids). This is a one-shot admin cleanup of failed rows, so
        // object caching does not apply.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $table = $wpdb->prefix . 'actionscheduler_actions';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT action_id FROM ' . $table . ' WHERE status = %s LIMIT 500', 'failed' ) );
            if ( $ids ) {
                $logs = $wpdb->prefix . 'actionscheduler_logs';
                $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $logs . " WHERE action_id IN ({$placeholders})", ...array_map( 'absint', $ids ) ) );
                $deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $table . " WHERE action_id IN ({$placeholders})", ...array_map( 'absint', $ids ) ) );
            }
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $this->redirect( array( 'failed_cleaned' => $deleted ) );
    }

    public function add_schedule(): void {
        $this->verify( 'dango_utilities_add_schedule' );
        $name = sanitize_key( wp_unslash( $_POST['schedule_name'] ?? '' ) );
        $interval = absint( $_POST['schedule_interval'] ?? 0 );
        $display = sanitize_text_field( wp_unslash( $_POST['schedule_display'] ?? '' ) );

        if ( $name && $interval && $display ) {
            $custom = get_option( 'dango_utilities_custom_schedules', array() );
            $custom = is_array( $custom ) ? $custom : array();
            $custom[ $name ] = array(
                'interval' => $interval,
                'display'  => $display,
            );
            update_option( 'dango_utilities_custom_schedules', $custom, false );
            $this->redirect( array( 'schedule_added' => 1 ) );
        } else {
            $this->redirect( array( 'schedule_added' => 0 ) );
        }
    }

    public function delete_schedule(): void {
        $this->verify( 'dango_utilities_delete_schedule' );
        $name = sanitize_key( wp_unslash( $_GET['schedule'] ?? '' ) );
        if ( $name ) {
            $custom = get_option( 'dango_utilities_custom_schedules', array() );
            $custom = is_array( $custom ) ? $custom : array();
            unset( $custom[ $name ] );
            update_option( 'dango_utilities_custom_schedules', $custom, false );
            $this->redirect( array( 'schedule_deleted' => 1 ) );
        } else {
            $this->redirect( array( 'schedule_deleted' => 0 ) );
        }
    }

    public function add_cron(): void {
        $this->verify( 'dango_utilities_add_cron' );
        $hook = sanitize_key( wp_unslash( $_POST['cron_hook'] ?? '' ) );
        $sched = sanitize_text_field( wp_unslash( $_POST['cron_schedule'] ?? '' ) );
        $time_offset = absint( $_POST['cron_time_offset'] ?? 0 );

        if ( $hook ) {
            $time = time() + $time_offset;
            if ( 'one-time' === $sched || empty( $sched ) ) {
                wp_schedule_single_event( $time, $hook );
            } else {
                wp_schedule_event( $time, $sched, $hook );
            }
            $this->redirect( array( 'cron_added' => 1 ) );
        } else {
            $this->redirect( array( 'cron_added' => 0 ) );
        }
    }

    public function bulk_delete_cron(): void {
        $this->verify( 'dango_utilities_bulk_delete_cron' );
        // Each element is sanitized with sanitize_text_field() inside the loop
        // below before use; the array itself is only unslashed here.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $events = isset( $_POST['cron_events'] ) && is_array( $_POST['cron_events'] ) ? wp_unslash( $_POST['cron_events'] ) : array();
        $deleted = 0;
        foreach ( $events as $event_str ) {
            $parts = explode( '|', sanitize_text_field( $event_str ) );
            if ( count( $parts ) >= 2 ) {
                $hook = $parts[0];
                $sig  = $parts[1];
                $crons = _get_cron_array();
                foreach ( (array) $crons as $time => $hooks ) {
                    if ( isset( $hooks[ $hook ][ $sig ] ) ) {
                        wp_unschedule_event( $time, $hook, $hooks[ $hook ][ $sig ]['args'] ?? array() );
                        $deleted++;
                        break;
                    }
                }
            }
        }
        $this->redirect( array( 'bulk_deleted' => $deleted ) );
    }

    private function render_events_table(): void {
        $paused = get_option( 'dango_utilities_paused_crons', array() );
        $paused = is_array( $paused ) ? $paused : array();

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="dango_utilities_bulk_delete_cron">';
        wp_nonce_field( 'dango_utilities_bulk_delete_cron' );

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th class="manage-column column-cb check-column"><input type="checkbox" id="cron-select-all"></th>';
        echo '<th>Hook</th><th>Schedule</th><th>Next Run</th><th>Status</th><th>Actions</th></tr></thead><tbody>';

        $count = 0;
        foreach ( (array) _get_cron_array() as $time => $hooks ) {
            foreach ( $hooks as $hook => $events ) {
                foreach ( $events as $sig => $event ) {
                    $count++;
                    $run = wp_nonce_url( add_query_arg( array( 'action' => 'dango_utilities_run_cron', 'hook' => $hook, 'sig' => $sig ), admin_url( 'admin-post.php' ) ), 'dango_utilities_run_cron' );
                    $del = wp_nonce_url( add_query_arg( array( 'action' => 'dango_utilities_delete_cron', 'hook' => $hook, 'sig' => $sig ), admin_url( 'admin-post.php' ) ), 'dango_utilities_delete_cron' );
                    $pause_action = isset( $paused[ $hook ] ) ? 'resume_cron' : 'pause_cron';
                    $pause = wp_nonce_url( add_query_arg( array( 'action' => 'dango_utilities_' . $pause_action, 'hook' => $hook ), admin_url( 'admin-post.php' ) ), 'dango_utilities_' . $pause_action );

                    echo '<tr>';
                    echo '<th scope="row" class="check-column"><input type="checkbox" name="cron_events[]" value="' . esc_attr( $hook . '|' . $sig ) . '"></th>';
                    echo '<td><code>' . esc_html( $hook ) . '</code></td>';
                    echo '<td>' . esc_html( $event['schedule'] ?? 'one-time' ) . '</td>';
                    echo '<td>' . esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ), 'Y-m-d H:i:s' ) ) . '</td>';
                    echo '<td>' . esc_html( isset( $paused[ $hook ] ) ? 'Paused' : ( $time < time() ? 'Due/Overdue' : 'Pending' ) ) . '</td>';
                    echo '<td><a href="' . esc_url( $run ) . '">Run</a> | <a href="' . esc_url( $pause ) . '">' . esc_html( isset( $paused[ $hook ] ) ? 'Resume' : 'Pause' ) . '</a> | <a data-confirm="' . esc_attr__( 'Delete this cron event?', 'dango-system-utilities' ) . '" href="' . esc_url( $del ) . '">Delete</a></td>';
                    echo '</tr>';
                }
            }
        }
        if ( 0 === $count ) {
            echo '<tr><td colspan="6">' . esc_html__( 'No cron events found.', 'dango-system-utilities' ) . '</td></tr>';
        }
        echo '</tbody></table>';

        if ( $count > 0 ) {
            echo '<div style="margin-top:10px;"><input type="submit" class="button action button-link-delete" value="' . esc_html__( 'Delete Selected Events', 'dango-system-utilities' ) . '" data-confirm="' . esc_attr__( 'Delete all selected cron events?', 'dango-system-utilities' ) . '"></div>';
        }
        echo '</form>';
    }

    private function can_view(): bool {
        return current_user_can( (string) $this->settings->get( 'cron_manager', 'view_capability', 'manage_options' ) );
    }

    private function verify( string $nonce ): void {
        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'Permission denied.', 'dango-system-utilities' ) );
        }
        // check_admin_referer() validates $_REQUEST['_wpnonce'], so it covers both
        // GET links (wp_nonce_url) and POST forms (wp_nonce_field) uniformly.
        check_admin_referer( $nonce );
    }

    private function redirect( array $args ): void {
        wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'dango-utilities', 'tab' => 'tools' ), $args ), admin_url( 'admin.php' ) ) );
        exit;
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
}
