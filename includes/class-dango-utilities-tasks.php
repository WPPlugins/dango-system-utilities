<?php

defined( 'ABSPATH' ) || exit;

/**
 * Background jobs: what runs on a schedule, when it last ran, what it did, and
 * a button to run it now.
 *
 * Every scheduled job this plugin (or an add-on) owns is described once, via
 * the 'dango_utilities_scheduled_tasks' filter. That one description drives
 * the Background Jobs panel, the "Run now" buttons placed next to individual
 * features, and the last-run record.
 *
 * Before this existed a job could only be triggered by waiting for WP-Cron, or
 * by finding its raw hook name in the Cron Manager and running that — which
 * says nothing about what the job is for or whether it did anything.
 *
 * A job may do its work in several passes. A callback that calls
 * report( array( 'more' => true, 'progress' => '…' ) ) is called again by the
 * browser until it stops asking, so a long scan shows progress instead of
 * running into PHP's time limit in one request.
 */
final class Dango_Utilities_Tasks {
    const RUNS_OPTION = 'dango_utilities_task_runs';
    const NONCE       = 'dango_utilities_tasks';

    /** @var array|null Task definitions, resolved once per request. */
    private static $tasks = null;

    /** @var array What the job that is running now has reported. */
    private static $report = array();

    /** @var string Task being run from the admin, '' for a scheduled run. */
    private static $manual = '';

    /** @var array<string,float> Start times of scheduled runs in progress. */
    private $started = array();

    public function register(): void {
        add_action( 'wp_ajax_dango_utilities_run_task', array( $this, 'ajax_run' ) );

        // After every module has registered its callbacks, so has_action() on
        // a job's hook answers whether its module is switched on.
        add_action( 'init', array( $this, 'watch_scheduled_runs' ), 100 );
    }

    /**
     * Every job, keyed by id.
     *
     * Each entry:
     *   label       string    What the job is called.
     *   description string    One sentence on what it does.
     *   hook        string    The WP-Cron hook it runs on.
     *   callback    callable  Optional. What "Run now" calls; defaults to
     *                         firing the hook. Use it when the hook's own
     *                         listener has a guard a manual run should skip.
     *   button      string    Optional. Button text, e.g. "Scan now".
     *   off_reason  string    Optional. Shown when the job's module is off.
     *
     * @return array<string, array>
     */
    public static function all(): array {
        if ( null !== self::$tasks ) {
            return self::$tasks;
        }

        /**
         * Background jobs shown in the Background Jobs panel.
         *
         * @param array<string, array> $tasks Job definitions keyed by id.
         */
        $tasks = (array) apply_filters( 'dango_utilities_scheduled_tasks', array() );

        $clean = array();
        foreach ( $tasks as $id => $task ) {
            if ( ! is_array( $task ) || empty( $task['hook'] ) || empty( $task['label'] ) ) {
                continue;
            }
            $clean[ sanitize_key( $id ) ] = wp_parse_args(
                $task,
                array(
                    'description' => '',
                    'callback'    => null,
                    'button'      => __( 'Run now', 'dango-system-utilities' ),
                    'off_reason'  => __( 'Its module is switched off.', 'dango-system-utilities' ),
                )
            );
        }

        self::$tasks = $clean;

        return self::$tasks;
    }

    /** Whether the job's module is loaded, i.e. something listens on its hook. */
    public static function is_available( array $task ): bool {
        return is_callable( $task['callback'] ) || (bool) has_action( $task['hook'] );
    }

    /**
     * Report progress or a result from inside a running job.
     *
     * @param array $report {
     *     @type bool   $more     True when the job has more passes to do.
     *     @type string $progress One line, shown while it is still running.
     *     @type int    $percent  0-100, drawn as a progress bar.
     *     @type string $summary  One line on what it did, kept as the last result.
     * }
     */
    public static function report( array $report ): void {
        self::$report = array_merge( self::$report, $report );
    }

    /** Whether the current request is a "Run now" from the admin. */
    public static function is_manual_run(): bool {
        return '' !== self::$manual;
    }

    /** Last recorded run per job id. */
    public static function runs(): array {
        $runs = get_option( self::RUNS_OPTION, array() );

        return is_array( $runs ) ? $runs : array();
    }

    private static function record( string $id, array $run ): void {
        $runs        = self::runs();
        $runs[ $id ] = $run;

        // Drop records for jobs that no longer exist, so the option cannot
        // grow with every add-on version that renames one.
        $runs = array_intersect_key( $runs, self::all() );

        update_option( self::RUNS_OPTION, $runs, false );
    }

    /**
     * Put a recorder around every job's hook, so a run WP-Cron makes on its
     * own schedule is recorded exactly like one started from the admin.
     */
    public function watch_scheduled_runs(): void {
        if ( ! wp_doing_cron() ) {
            return;
        }

        foreach ( self::all() as $id => $task ) {
            if ( ! has_action( $task['hook'] ) ) {
                continue;
            }

            $hook = $task['hook'];
            add_action(
                $hook,
                function () use ( $id ) {
                    $this->started[ $id ] = microtime( true );
                    self::$report         = array();
                },
                -1000
            );
            add_action(
                $hook,
                function () use ( $id ) {
                    $start = $this->started[ $id ] ?? microtime( true );
                    self::record(
                        $id,
                        array(
                            'at'       => time(),
                            'duration' => round( microtime( true ) - $start, 2 ),
                            'trigger'  => 'schedule',
                            'summary'  => (string) ( self::$report['summary'] ?? '' ),
                        )
                    );
                },
                1000
            );
        }
    }

    public function ajax_run(): void {
        check_ajax_referer( self::NONCE, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to run background jobs.', 'dango-system-utilities' ) ), 403 );
        }

        $id    = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
        $step  = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
        $tasks = self::all();

        if ( ! isset( $tasks[ $id ] ) ) {
            wp_send_json_error( array( 'message' => __( 'That job does not exist.', 'dango-system-utilities' ) ), 404 );
        }

        $task = $tasks[ $id ];
        if ( ! self::is_available( $task ) ) {
            wp_send_json_error( array( 'message' => $task['off_reason'] ) );
        }

        self::$manual = $id;
        self::$report = array( 'step' => $step );
        $start        = microtime( true );

        if ( is_callable( $task['callback'] ) ) {
            call_user_func( $task['callback'], $step );
        } else {
            // A cron hook takes no arguments; the step is available to a
            // multi-pass job through report_step().
            do_action( $task['hook'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        }

        $more     = ! empty( self::$report['more'] );
        $duration = round( microtime( true ) - $start, 2 );

        if ( ! $more ) {
            self::record(
                $id,
                array(
                    'at'       => time(),
                    'duration' => $duration,
                    'trigger'  => 'manual',
                    'summary'  => (string) ( self::$report['summary'] ?? '' ),
                )
            );
        }

        wp_send_json_success(
            array(
                'more'     => $more,
                'step'     => $step + 1,
                'progress' => (string) ( self::$report['progress'] ?? '' ),
                'percent'  => isset( self::$report['percent'] ) ? max( 0, min( 100, (int) self::$report['percent'] ) ) : null,
                'summary'  => (string) ( self::$report['summary'] ?? __( 'Done.', 'dango-system-utilities' ) ),
                'last_run' => $more ? '' : self::describe_last_run( $id ),
            )
        );
    }

    /** Which pass of a multi-pass manual run this is; 0 for the first. */
    public static function report_step(): int {
        return (int) ( self::$report['step'] ?? 0 );
    }

    /** "3 hours ago · run manually · 1.2 s" for a job, or "Never". */
    public static function describe_last_run( string $id ): string {
        $runs = self::runs();
        if ( empty( $runs[ $id ]['at'] ) ) {
            return __( 'Not run yet', 'dango-system-utilities' );
        }

        $run   = $runs[ $id ];
        $parts = array(
            /* translators: %s: human-readable time difference, e.g. "3 hours" */
            sprintf( __( '%s ago', 'dango-system-utilities' ), human_time_diff( (int) $run['at'], time() ) ),
            'manual' === ( $run['trigger'] ?? '' ) ? __( 'run manually', 'dango-system-utilities' ) : __( 'on schedule', 'dango-system-utilities' ),
        );

        if ( isset( $run['duration'] ) ) {
            /* translators: %s: seconds, e.g. "1.2" */
            $parts[] = sprintf( __( '%s s', 'dango-system-utilities' ), number_format_i18n( (float) $run['duration'], 1 ) );
        }

        return implode( ' · ', $parts );
    }

    /** "in 2 days (Weekly)" for a job's next scheduled run. */
    public static function describe_next_run( array $task ): string {
        $next = wp_next_scheduled( $task['hook'] );
        if ( ! $next ) {
            return __( 'Not scheduled', 'dango-system-utilities' );
        }

        $when = $next <= time()
            ? __( 'due now', 'dango-system-utilities' )
            /* translators: %s: human-readable time difference, e.g. "2 days" */
            : sprintf( __( 'in %s', 'dango-system-utilities' ), human_time_diff( time(), $next ) );

        $recurrence = wp_get_schedule( $task['hook'] );
        $schedules  = wp_get_schedules();
        if ( $recurrence && isset( $schedules[ $recurrence ]['display'] ) ) {
            $when .= ' (' . $schedules[ $recurrence ]['display'] . ')';
        }

        return $when;
    }

    /**
     * A "Run now" button for one job, for placing next to the feature it
     * belongs to. The panel on the Tools tab uses the same markup.
     */
    public static function button( string $id, string $class = 'button' ): string {
        $tasks = self::all();
        if ( ! isset( $tasks[ $id ] ) || ! self::is_available( $tasks[ $id ] ) ) {
            return '';
        }

        return '<span class="dango-task-run" data-task="' . esc_attr( $id ) . '">'
            . '<button type="button" class="' . esc_attr( $class ) . ' dango-run-task">' . esc_html( $tasks[ $id ]['button'] ) . '</button>'
            . '<span class="dango-task-status" role="status" aria-live="polite"></span>'
            . '<span class="dango-task-bar" hidden><span></span></span>'
            . '</span>';
    }

    /** The full Background Jobs panel. */
    public static function render_panel(): void {
        $tasks = self::all();

        echo '<div class="dango-setting-card dango-tasks-card">';
        echo '<div class="dango-card-header"><h3 class="dango-card-title">' . esc_html__( 'Background Jobs', 'dango-system-utilities' ) . '</h3></div>';
        echo '<p class="dango-card-desc">' . esc_html__( 'Everything this plugin runs on a schedule, when it last ran and what it did. Any job can also be run now — useful after changing a setting, or when you would rather not wait for the next scheduled run.', 'dango-system-utilities' ) . '</p>';

        if ( empty( $tasks ) ) {
            echo '<p class="description">' . esc_html__( 'No background jobs are registered.', 'dango-system-utilities' ) . '</p></div>';
            return;
        }

        echo '<table class="widefat striped dango-tasks-table"><thead><tr>';
        echo '<th>' . esc_html__( 'Job', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Last run', 'dango-system-utilities' ) . '</th>';
        echo '<th>' . esc_html__( 'Next run', 'dango-system-utilities' ) . '</th>';
        echo '<th class="dango-tasks-action"><span class="screen-reader-text">' . esc_html__( 'Action', 'dango-system-utilities' ) . '</span></th>';
        echo '</tr></thead><tbody>';

        $runs = self::runs();
        foreach ( $tasks as $id => $task ) {
            $available = self::is_available( $task );
            $summary   = (string) ( $runs[ $id ]['summary'] ?? '' );

            echo '<tr class="' . esc_attr( $available ? '' : 'dango-task-off' ) . '" data-task-row="' . esc_attr( $id ) . '">';
            echo '<td><strong>' . esc_html( $task['label'] ) . '</strong>';
            if ( '' !== $task['description'] ) {
                echo '<br><span class="description">' . esc_html( $task['description'] ) . '</span>';
            }
            echo '</td>';

            echo '<td class="dango-task-last"><span class="dango-task-last-when">' . esc_html( self::describe_last_run( $id ) ) . '</span>';
            echo '<br><span class="description dango-task-last-summary">' . esc_html( $summary ) . '</span></td>';

            echo '<td>' . esc_html( $available ? self::describe_next_run( $task ) : __( 'Off', 'dango-system-utilities' ) ) . '</td>';

            echo '<td class="dango-tasks-action">';
            if ( $available ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every part it builds.
                echo self::button( $id );
            } else {
                echo '<span class="description">' . esc_html( $task['off_reason'] ) . '</span>';
            }
            echo '</td></tr>';
        }

        echo '</tbody></table></div>';
    }
}
