<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Order_Analytics {
    private $settings;

    /**
     * Bumped whenever the shape of the cached analytics payload changes, so a
     * stale array from a previous version can never be served to new code.
     */
    const CACHE_VERSION = 'v7';

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action( 'admin_post_dango_utilities_refresh_order_analytics', array( $this, 'handle_refresh_cache' ) );
    }

    public function can_view(): bool {
        $cap = $this->settings->get( 'order_analytics', 'view_capability', 'manage_woocommerce' );
        return current_user_can( $cap ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
    }

    public function handle_refresh_cache(): void {
        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'Unauthorized.', 'dango-system-utilities' ) );
        }

        check_admin_referer( 'dango_utilities_refresh_order_analytics' );
        $this->clear_all_cache();

        $redirect = wp_get_referer();
        if ( ! $redirect ) {
            $redirect = admin_url( 'admin.php?page=dango-utilities-order-analytics' );
        }
        $redirect = add_query_arg( 'refreshed', '1', $redirect );
        wp_safe_redirect( $redirect );
        exit;
    }

    public function clear_all_cache(): void {
        Dango_Utilities_DB::purge_plugin_transients( array( 'dango_oa_' ) );
    }

    /**
     * Renders the Order Analytics report page.
     */
    public function render_admin(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WooCommerce is not active. Order Analytics requires WooCommerce to function.', 'dango-system-utilities' ) . '</p></div>';
            return;
        }

        if ( ! $this->can_view() ) {
            wp_die( esc_html__( 'You do not have permission to view Order Analytics.', 'dango-system-utilities' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'mtd';
        $valid_periods = array(
            'mtd'           => __( 'Month-to-Date (MTD)', 'dango-system-utilities' ),
            'this_month'    => __( 'This Month (Full Month)', 'dango-system-utilities' ),
            'last_month'    => __( 'Last Month (Complete)', 'dango-system-utilities' ),
            'last_3_months' => __( 'Last 3 Months (Complete)', 'dango-system-utilities' ),
            'today'         => __( 'Today', 'dango-system-utilities' ),
            'yesterday'     => __( 'Yesterday', 'dango-system-utilities' ),
            '7d'            => __( 'Last 7 Days', 'dango-system-utilities' ),
            'all'           => __( 'All Time', 'dango-system-utilities' ),
        );

        if ( ! array_key_exists( $period, $valid_periods ) ) {
            $period = 'mtd';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $refreshed = ! empty( $_GET['refreshed'] );
        if ( $refreshed ) {
            echo '<div class="notice notice-success is-dismissible" style="margin: 0 0 16px 0;"><p>' . esc_html__( 'Order Analytics cache refreshed with latest live store data.', 'dango-system-utilities' ) . '</p></div>';
        }

        $analytics = $this->get_analytics_for_period( $period );
        $metrics   = $analytics['metrics'];
        $statuses  = $analytics['statuses'];
        $products  = $analytics['products'];
        $channels  = $analytics['channels'] ?? array();
        $cities    = $analytics['cities'] ?? array();
        $range     = $analytics['range'];

        // Control header bar
        $refresh_url = wp_nonce_url( admin_url( 'admin-post.php?action=dango_utilities_refresh_order_analytics' ), 'dango_utilities_refresh_order_analytics' );
        ?>
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 24px;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <label for="dango-oa-timeframe" style="font-weight:600;font-size:14px;color:#1e293b;"><?php esc_html_e( 'Timeframe:', 'dango-system-utilities' ); ?></label>
                <select id="dango-oa-timeframe" onchange="window.location.href=this.value;" style="height:38px;padding:4px 32px 4px 12px;border-radius:6px;border:1px solid #cbd5e1;font-size:14px;font-weight:500;color:#0f172a;background:#fff;cursor:pointer;">
                    <?php foreach ( $valid_periods as $k => $label ) : ?>
                        <?php $url = add_query_arg( array( 'page' => 'dango-utilities-order-analytics', 'period' => $k ), admin_url( 'admin.php' ) ); ?>
                        <option value="<?php echo esc_url( $url ); ?>" <?php selected( $period, $k ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <span style="font-size:12px;color:#64748b;margin-left:6px;"><?php echo esc_html( $range['label'] ); ?></span>
            </div>
            <div style="display:flex;align-items:center;gap:10px;">
                <?php do_action( 'dango_utilities_order_analytics_header_actions', $period ); ?>
                <a href="<?php echo esc_url( $refresh_url ); ?>" class="button button-secondary" style="height:38px;display:inline-flex;align-items:center;gap:6px;border-radius:6px;" title="<?php esc_attr_e( 'Bypass cache and run fresh query', 'dango-system-utilities' ); ?>">
                    <span class="dashicons dashicons-update" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
                    <?php esc_html_e( 'Refresh Live Data', 'dango-system-utilities' ); ?>
                </a>
            </div>
        </div>

        <!-- KPI Metric Cards Grid -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:16px;margin-bottom:28px;">
            <!-- Realized Net Revenue -->
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid #059669;border-radius:10px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:#059669;margin-bottom:6px;"><?php esc_html_e( 'Realized Revenue', 'dango-system-utilities' ); ?></div>
                <div style="font-size:26px;font-weight:700;color:#0f172a;line-height:1.2;"><?php echo wp_kses_post( $this->format_currency( $metrics['realized_revenue'] ) ); ?></div>
                <div style="font-size:12px;color:#64748b;margin-top:6px;"><?php printf( /* translators: %s: realized order count */ esc_html__( '%s completed orders', 'dango-system-utilities' ), '<strong>' . esc_html( number_format_i18n( $metrics['realized_orders'] ) ) . '</strong>' ); ?></div>
            </div>

            <!-- Gross Orders Placed -->
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid #2563eb;border-radius:10px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:#2563eb;margin-bottom:6px;"><?php esc_html_e( 'Gross Orders Placed', 'dango-system-utilities' ); ?></div>
                <div style="font-size:26px;font-weight:700;color:#0f172a;line-height:1.2;"><?php echo esc_html( number_format_i18n( $metrics['total_orders'] ) ); ?></div>
                <div style="font-size:12px;color:#64748b;margin-top:6px;"><?php printf( /* translators: %s: gross sales amount */ esc_html__( '%s gross volume', 'dango-system-utilities' ), '<strong>' . wp_kses_post( $this->format_currency( $metrics['gross_sales'] ) ) . '</strong>' ); ?></div>
            </div>

            <!-- Pipeline / Fulfillment -->
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid #d97706;border-radius:10px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:#d97706;margin-bottom:6px;"><?php esc_html_e( 'In Fulfillment / Pipeline', 'dango-system-utilities' ); ?></div>
                <div style="font-size:26px;font-weight:700;color:#0f172a;line-height:1.2;"><?php echo esc_html( number_format_i18n( $metrics['pipeline_orders'] ) ); ?></div>
                <div style="font-size:12px;color:#64748b;margin-top:6px;"><?php printf( /* translators: %s: pipeline sales amount */ esc_html__( '%s processing / on-hold', 'dango-system-utilities' ), '<strong>' . wp_kses_post( $this->format_currency( $metrics['pipeline_revenue'] ) ) . '</strong>' ); ?></div>
            </div>

            <!-- Rejection / Lost Rate -->
            <?php
            $rejection_rate = $metrics['total_orders'] > 0 ? ( ( $metrics['lost_orders'] + $metrics['refunded_orders'] ) / $metrics['total_orders'] ) * 100 : 0;
            $rejection_color = $rejection_rate > 20 ? '#dc2626' : ( $rejection_rate > 10 ? '#d97706' : '#059669' );
            ?>
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid <?php echo esc_attr( $rejection_color ); ?>;border-radius:10px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:<?php echo esc_attr( $rejection_color ); ?>;margin-bottom:6px;"><?php esc_html_e( 'Lost / Rejection Rate', 'dango-system-utilities' ); ?></div>
                <div style="font-size:26px;font-weight:700;color:<?php echo esc_attr( $rejection_color ); ?>;line-height:1.2;"><?php echo esc_html( number_format_i18n( $rejection_rate, 1 ) ); ?>%</div>
                <div style="font-size:12px;color:#64748b;margin-top:6px;"><?php printf( /* translators: 1: lost count, 2: refunded count */ esc_html__( '%1$s cancelled/failed, %2$s refunded', 'dango-system-utilities' ), '<strong>' . esc_html( number_format_i18n( $metrics['lost_orders'] ) ) . '</strong>', '<strong>' . esc_html( number_format_i18n( $metrics['refunded_orders'] ) ) . '</strong>' ); ?></div>
            </div>

            <!-- Average Order Value (AOV) -->
            <?php
            $aov = $metrics['realized_orders'] > 0 ? ( $metrics['realized_revenue'] / $metrics['realized_orders'] ) : ( $metrics['total_orders'] > 0 ? ( $metrics['gross_sales'] / $metrics['total_orders'] ) : 0 );
            ?>
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid #7c3aed;border-radius:10px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:#7c3aed;margin-bottom:6px;"><?php esc_html_e( 'Average Order Value (AOV)', 'dango-system-utilities' ); ?></div>
                <div style="font-size:26px;font-weight:700;color:#0f172a;line-height:1.2;"><?php echo wp_kses_post( $this->format_currency( $aov ) ); ?></div>
                <div style="font-size:12px;color:#64748b;margin-top:6px;"><?php esc_html_e( 'Per realized customer order', 'dango-system-utilities' ); ?></div>
            </div>
        </div>

        <?php
        /**
         * An add-on can render extra comparison sections here. Everything above
         * and below this point is part of this plugin and always available.
         *
         * @param string                          $period Selected timeframe key.
         * @param Dango_Utilities_Order_Analytics $module This module instance.
         */
        do_action( 'dango_utilities_order_analytics_extra_sections', $period, $this );
        ?>

        <!-- Two Column Layout: Status Breakdown & Top Products -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(360px, 1fr));gap:20px;margin-bottom:28px;">
            <!-- Order Status Distribution -->
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <h3 style="margin:0 0 16px 0;font-size:16px;font-weight:700;color:#0f172a;"><?php esc_html_e( 'Order Status Distribution', 'dango-system-utilities' ); ?></h3>
                <?php if ( empty( $statuses ) ) : ?>
                    <p style="color:#64748b;font-size:13px;"><?php esc_html_e( 'No orders found in this timeframe.', 'dango-system-utilities' ); ?></p>
                <?php else : ?>
                    <table class="widefat striped" style="border:none;box-shadow:none;">
                        <thead>
                            <tr style="background:#f8fafc;">
                                <th style="padding:10px;font-weight:600;color:#475569;"><?php esc_html_e( 'Status', 'dango-system-utilities' ); ?></th>
                                <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Orders', 'dango-system-utilities' ); ?></th>
                                <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Share', 'dango-system-utilities' ); ?></th>
                                <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Amount', 'dango-system-utilities' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $statuses as $st ) : ?>
                                <?php
                                $status_label = wc_get_order_status_name( str_replace( 'wc-', '', $st->status ) );
                                $share = $metrics['total_orders'] > 0 ? ( $st->count / $metrics['total_orders'] ) * 100 : 0;
                                $badge_bg = '#f1f5f9';
                                $badge_color = '#334155';
                                if ( in_array( $st->status, array( 'wc-completed', 'completed' ), true ) ) {
                                    $badge_bg = '#dcfce7'; $badge_color = '#15803d';
                                } elseif ( in_array( $st->status, array( 'wc-processing', 'processing' ), true ) ) {
                                    $badge_bg = '#e0e7ff'; $badge_color = '#4338ca';
                                } elseif ( in_array( $st->status, array( 'wc-on-hold', 'on-hold' ), true ) ) {
                                    $badge_bg = '#fef3c7'; $badge_color = '#b45309';
                                } elseif ( in_array( $st->status, array( 'wc-cancelled', 'cancelled', 'wc-failed', 'failed' ), true ) ) {
                                    $badge_bg = '#fee2e2'; $badge_color = '#b91c1c';
                                } elseif ( in_array( $st->status, array( 'wc-refunded', 'refunded' ), true ) ) {
                                    $badge_bg = '#f3e8ff'; $badge_color = '#7e22ce';
                                }
                                ?>
                                <tr>
                                    <td style="padding:10px;">
                                        <span style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:12px;font-weight:600;background:<?php echo esc_attr( $badge_bg ); ?>;color:<?php echo esc_attr( $badge_color ); ?>;">
                                            <?php echo esc_html( $status_label ); ?>
                                        </span>
                                    </td>
                                    <td style="padding:10px;text-align:right;font-weight:600;color:#0f172a;"><?php echo esc_html( number_format_i18n( (int) $st->count ) ); ?></td>
                                    <td style="padding:10px;text-align:right;color:#64748b;font-size:12px;"><?php echo esc_html( number_format_i18n( $share, 1 ) ); ?>%</td>
                                    <td style="padding:10px;text-align:right;font-weight:500;"><?php echo wp_kses_post( $this->format_currency( (float) $st->total_amount ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Top 5 Best-Selling Products -->
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <h3 style="margin:0 0 16px 0;font-size:16px;font-weight:700;color:#0f172a;"><?php esc_html_e( 'Top 5 Best-Selling Products', 'dango-system-utilities' ); ?></h3>
                <?php if ( empty( $products ) ) : ?>
                    <p style="color:#64748b;font-size:13px;"><?php esc_html_e( 'No product sales recorded in this timeframe.', 'dango-system-utilities' ); ?></p>
                <?php else : ?>
                    <table class="widefat striped" style="border:none;box-shadow:none;">
                        <thead>
                            <tr style="background:#f8fafc;">
                                <th style="padding:10px;font-weight:600;color:#475569;"><?php esc_html_e( 'Product', 'dango-system-utilities' ); ?></th>
                                <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Qty Sold', 'dango-system-utilities' ); ?></th>
                                <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Revenue', 'dango-system-utilities' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $products as $prod ) : ?>
                                <tr>
                                    <td style="padding:10px;font-weight:500;color:#0f172a;"><?php echo esc_html( $prod->product_name ); ?></td>
                                    <td style="padding:10px;text-align:right;font-weight:600;"><?php echo esc_html( number_format_i18n( (int) $prod->total_qty ) ); ?></td>
                                    <td style="padding:10px;text-align:right;font-weight:600;color:#059669;"><?php echo wp_kses_post( $this->format_currency( (float) $prod->total_revenue ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $this->render_channel_performance( $channels );

        $this->render_channel_performance(
            $cities,
            __( 'City Performance', 'dango-system-utilities' ),
            __( 'Where orders are going, and how many of them completed. Uses the shipping city, falling back to billing when the order has no separate shipping address.', 'dango-system-utilities' ),
            __( 'City', 'dango-system-utilities' ),
            false
        );
        ?>

        <?php
    }

    /**
     * Where orders came from, and how many of each channel's orders actually
     * completed.
     *
     * Volume alone flatters a channel that brings browsers who never pay, so
     * every row carries a completion rate next to its order count: a source
     * sending 200 orders at 40% delivered is worth less than one sending 60 at
     * 95%, and only this view makes that visible.
     */
    private function render_channel_performance( array $channels, string $heading = '', string $blurb = '', string $first_col = '', bool $show_attribution_notice = true ): void {
        $heading   = '' !== $heading ? $heading : __( 'Channel Performance', 'dango-system-utilities' );
        $blurb     = '' !== $blurb ? $blurb : __( 'Where orders came from, and how many of them completed. Sources are named the way a person would say them, with paid advertising separated from free traffic out of the same place, and the raw values WooCommerce recorded shown underneath. Sourced from WooCommerce Order Attribution — this plugin sets no cookie and stores no visitor data of its own for this report.', 'dango-system-utilities' );
        $first_col = '' !== $first_col ? $first_col : __( 'Channel', 'dango-system-utilities' );

        $totals = array( 'received' => 0, 'delivered' => 0, 'pipeline' => 0, 'lost' => 0, 'refunded' => 0, 'realized' => 0.0 );
        foreach ( $channels as $row ) {
            $totals['received']  += (int) $row->orders_received;
            $totals['delivered'] += (int) $row->orders_delivered;
            $totals['pipeline']  += (int) $row->orders_pipeline;
            $totals['lost']      += (int) $row->orders_lost;
            $totals['refunded']  += (int) $row->orders_refunded;
            $totals['realized']  += (float) $row->realized_revenue;
        }

        $totals['settled'] = max( 0, $totals['received'] - $totals['pipeline'] );
        ?>
        <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;margin-bottom:28px;box-shadow:0 1px 3px rgba(0,0,0,0.03);">
            <h3 style="margin:0 0 4px 0;font-size:16px;font-weight:700;color:#0f172a;">
                <?php echo esc_html( $heading ); ?>
            </h3>
            <p style="margin:0 0 16px 0;font-size:12px;color:#64748b;">
                <?php echo esc_html( $blurb ); ?>
            </p>

            <?php if ( $show_attribution_notice && ! self::has_order_attribution() ) : ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:12px 14px;margin-bottom:16px;font-size:13px;color:#92400e;">
                    <?php esc_html_e( 'WooCommerce Order Attribution appears to be off, so most orders will group under "Unknown". Turn it on under WooCommerce → Settings → Advanced → Features to start recording where new orders come from. Existing orders are not backfilled.', 'dango-system-utilities' ); ?>
                </div>
            <?php endif; ?>

            <?php if ( empty( $channels ) ) : ?>
                <p style="color:#64748b;font-size:13px;margin:0;"><?php esc_html_e( 'No orders found in this timeframe.', 'dango-system-utilities' ); ?></p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                <table class="widefat striped" style="border:none;box-shadow:none;min-width:720px;">
                    <thead>
                        <tr style="background:#f8fafc;">
                            <th style="padding:10px;font-weight:600;color:#475569;"><?php echo esc_html( $first_col ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Received', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Delivered', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'In pipeline', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Lost', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Refunded', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Delivered %', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'Realized revenue', 'dango-system-utilities' ); ?></th>
                            <th style="padding:10px;font-weight:600;color:#475569;text-align:right;"><?php esc_html_e( 'AOV', 'dango-system-utilities' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ( $channels as $row ) :
                            $received  = (int) $row->orders_received;
                            $delivered = (int) $row->orders_delivered;
                            $pipeline  = (int) $row->orders_pipeline;
                            $realized  = (float) $row->realized_revenue;

                            // Rate is measured against SETTLED orders, not all
                            // received ones. Orders still in the pipeline have
                            // not failed — counting them against a channel makes
                            // every recent timeframe look like a disaster and
                            // punishes the channel that just delivered traffic.
                            $settled = max( 0, $received - $pipeline );
                            $rate    = $settled > 0 ? ( $delivered / $settled ) * 100 : 0.0;
                            $aov     = $delivered > 0 ? $realized / $delivered : 0.0;

                            if ( $rate >= 80 ) {
                                $rate_color = '#059669';
                            } elseif ( $rate >= 50 ) {
                                $rate_color = '#d97706';
                            } else {
                                $rate_color = '#dc2626';
                            }
                            ?>
                            <tr>
                                <td style="padding:10px;font-weight:500;color:#0f172a;"><?php
                                    // Rows arrive already labelled; fall back
                                    // so a blank never renders as an empty cell.
                                    $label = trim( (string) ( $row->channel ?? '' ) );
                                    echo esc_html( '' !== $label ? $label : __( 'Unknown / not tracked', 'dango-system-utilities' ) );

                                    // The friendly name is a translation of
                                    // what WooCommerce stored, so print what it
                                    // was translated from underneath it. Without
                                    // this the row cannot be reconciled against
                                    // WooCommerce's own Origin column, and a
                                    // renamed source would look like a new one.
                                    echo wp_kses_post( $this->channel_detail_line( $row ) );
                                ?></td>
                                <td style="padding:10px;text-align:right;font-weight:600;"><?php echo esc_html( number_format_i18n( $received ) ); ?></td>
                                <td style="padding:10px;text-align:right;font-weight:600;color:#059669;"><?php echo esc_html( number_format_i18n( $delivered ) ); ?></td>
                                <td style="padding:10px;text-align:right;color:#64748b;"><?php echo esc_html( number_format_i18n( (int) $row->orders_pipeline ) ); ?></td>
                                <td style="padding:10px;text-align:right;color:#dc2626;"><?php echo esc_html( number_format_i18n( (int) $row->orders_lost ) ); ?></td>
                                <td style="padding:10px;text-align:right;color:#64748b;"><?php echo esc_html( number_format_i18n( (int) $row->orders_refunded ) ); ?></td>
                                <td style="padding:10px;text-align:right;font-weight:700;color:<?php echo esc_attr( $rate_color ); ?>;"><?php echo esc_html( number_format_i18n( $rate, 1 ) ); ?>%</td>
                                <td style="padding:10px;text-align:right;font-weight:600;color:#059669;"><?php echo wp_kses_post( $this->format_currency( $realized ) ); ?></td>
                                <td style="padding:10px;text-align:right;color:#475569;"><?php echo wp_kses_post( $this->format_currency( $aov ) ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background:#f8fafc;font-weight:700;">
                            <td style="padding:10px;"><?php esc_html_e( 'All', 'dango-system-utilities' ); ?></td>
                            <td style="padding:10px;text-align:right;"><?php echo esc_html( number_format_i18n( $totals['received'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;color:#059669;"><?php echo esc_html( number_format_i18n( $totals['delivered'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;color:#64748b;"><?php echo esc_html( number_format_i18n( $totals['pipeline'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;color:#dc2626;"><?php echo esc_html( number_format_i18n( $totals['lost'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;"><?php echo esc_html( number_format_i18n( $totals['refunded'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;">
                                <?php echo esc_html( number_format_i18n( $totals['settled'] > 0 ? ( $totals['delivered'] / $totals['settled'] ) * 100 : 0, 1 ) ); ?>%
                            </td>
                            <td style="padding:10px;text-align:right;color:#059669;"><?php echo wp_kses_post( $this->format_currency( $totals['realized'] ) ); ?></td>
                            <td style="padding:10px;text-align:right;">
                                <?php echo wp_kses_post( $this->format_currency( $totals['delivered'] > 0 ? $totals['realized'] / $totals['delivered'] : 0.0 ) ); ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
                </div>

                <p style="margin:12px 0 0 0;font-size:12px;color:#64748b;">
                    <?php esc_html_e( 'Delivered % is measured against settled orders only — orders still in the pipeline are excluded, so a recent timeframe is not penalised for orders that simply have not finished yet. "Delivered" counts completed orders, including a custom "delivered" status if your store uses one; "Lost" is cancelled plus failed.', 'dango-system-utilities' ); ?>
                </p>
                <p style="margin:8px 0 0 0;font-size:12px;color:#64748b;">
                    <?php esc_html_e( 'A row is named "... Ads" only when the link carried an advertising medium (cpc, paid_social and the like), so paid traffic is never mixed in with free traffic from the same place — Instagram Ads and a link in an Instagram bio are separate rows. An ad whose URL was never tagged with a medium cannot be recognised as one, and is counted as an ordinary tagged link; the medium is printed under every name so you can check.', 'dango-system-utilities' ); ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * The small grey line under a channel name: how the visitor arrived, and
     * the raw value WooCommerce actually stored.
     *
     * Returns an empty string for rows that have neither — the City table
     * reuses this renderer and has no source behind its labels.
     */
    private function channel_detail_line( object $row ): string {
        $kind    = trim( (string) ( $row->channel_kind ?? '' ) );
        $sources = isset( $row->channel_sources ) && is_array( $row->channel_sources ) ? $row->channel_sources : array();
        $mediums = isset( $row->channel_mediums ) && is_array( $row->channel_mediums ) ? $row->channel_mediums : array();

        if ( '' === $kind && empty( $sources ) && empty( $mediums ) ) {
            return '';
        }

        // The medium is what earned the row an "Ads" name, so it has to be
        // visible: a row renamed on the strength of a value nobody can see is
        // impossible to check against WooCommerce's own Origin column.
        $sources = array_merge( $sources, array_map(
            static function ( $medium ) {
                return 'medium: ' . $medium;
            },
            $mediums
        ) );

        $parts = array();

        if ( '' !== $kind ) {
            $parts[] = $kind;
        }

        if ( ! empty( $sources ) ) {
            // Long tails of near-identical hostnames are noise in a table
            // cell; the full list stays in the tooltip.
            $shown = array_slice( $sources, 0, 3 );
            $extra = count( $sources ) - count( $shown );
            $list  = implode( ', ', $shown );

            if ( $extra > 0 ) {
                /* translators: 1: comma-separated source values, 2: how many more were not listed */
                $list = sprintf( __( '%1$s +%2$d more', 'dango-system-utilities' ), $list, $extra );
            }

            $parts[] = $list;
        }

        return sprintf(
            '<span style="display:block;margin-top:2px;font-size:11px;font-weight:400;color:#94a3b8;" title="%s">%s</span>',
            esc_attr( implode( ', ', $sources ) ),
            esc_html( implode( ' · ', $parts ) )
        );
    }

    /**
     * Retrieves analytics from transient cache or calculates live via fast SQL.
     */
    public function get_analytics_for_period( string $period ): array {
        $cache_key = 'dango_oa_' . md5( $period . self::CACHE_VERSION . Dango_Utilities_DB::cache_generation() . ( self::is_hpos_active() ? '_hpos' : '_posts' ) );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached && is_array( $cached ) ) {
            return $cached;
        }

        $range    = $this->get_period_date_range( $period );
        $metrics  = $this->query_order_metrics( $range['start_gmt'], $range['end_gmt'] );
        $statuses = $this->query_order_statuses( $range['start_gmt'], $range['end_gmt'] );
        $products = $this->query_top_products( $range['start_gmt'], $range['end_gmt'], 5 );
        $channels = $this->query_channel_performance( $range['start_gmt'], $range['end_gmt'] );
        $cities   = $this->query_city_performance( $range['start_gmt'], $range['end_gmt'] );

        $data = array(
            'period'   => $period,
            'range'    => $range,
            'metrics'  => $metrics,
            'statuses' => $statuses,
            'products' => $products,
            'channels' => $channels,
            'cities'   => $cities,
        );

        $cache_duration = (int) $this->settings->get( 'order_analytics', 'cache_duration_minutes', 60 ) * MINUTE_IN_SECONDS;
        set_transient( $cache_key, $data, max( 300, $cache_duration ) );

        return $data;
    }

    /**
     * Order status buckets, shared by every aggregate in this module so the
     * KPI cards and the channel table can never disagree about what counts as
     * delivered. Stores that add a custom "delivered" status are covered.
     *
     * @return array<string, string> Bucket name => SQL IN list.
     */
    private static function status_buckets(): array {
        return array(
            'delivered' => "'wc-completed', 'completed', 'wc-delivered', 'delivered'",
            'pipeline'  => "'wc-processing', 'processing', 'wc-on-hold', 'on-hold'",
            'lost'      => "'wc-cancelled', 'cancelled', 'wc-failed', 'failed'",
            'refunded'  => "'wc-refunded', 'refunded'",
        );
    }

    /**
     * Whether WooCommerce is recording where orders come from.
     *
     * Order Attribution is core WooCommerce (8.5+) and writes the meta this
     * report reads. Without it every order groups under "Unknown", so the
     * report says so rather than showing a chart of nothing.
     */
    public static function has_order_attribution(): bool {
        // The class ships with every WooCommerce since 8.5 whether or not the
        // feature is switched on, so it only says which default applies.
        $default = class_exists( '\\Automattic\\WooCommerce\\Internal\\Orders\\OrderAttributionController' ) ? 'yes' : 'no';
        return 'yes' === get_option( 'woocommerce_feature_order_attribution_enabled', $default );
    }

    /**
     * A derived table of advance payments by the order they belong to.
     *
     * An advance (paid before delivery) is booked on a small child order so
     * that its money is counted, and the main order's total drops by the same
     * amount to what the courier collects. Reports leave the child orders out
     * (they are not orders a customer placed) and add the paid advance back to
     * the order it belongs to, in that order's own status bucket. Only child
     * orders carrying an advance marker count: other plugins' child orders
     * (marketplace sub-orders) split the parent's total rather than add to it.
     *
     * Joined as: LEFT JOIN {sql} adv ON ( adv.pid = <order id> ).
     */
    private static function advance_paid_sql( bool $hpos ): string {
        global $wpdb;
        $keys = "'_dango_advance_for', '_dcof_deposit_for'";
        if ( $hpos ) {
            $orders = $wpdb->prefix . 'wc_orders';
            $meta   = $wpdb->prefix . 'wc_orders_meta';
            return "( SELECT c.parent_order_id AS pid, SUM( c.total_amount ) AS paid
                    FROM {$orders} c
                    WHERE c.type = 'shop_order' AND c.parent_order_id > 0
                      AND c.status IN ( 'wc-processing', 'wc-completed' )
                      AND EXISTS ( SELECT 1 FROM {$meta} cm WHERE cm.order_id = c.id AND cm.meta_key IN ( {$keys} ) )
                    GROUP BY c.parent_order_id )";
        }
        return "( SELECT c.post_parent AS pid, SUM( CAST( ct.meta_value AS DECIMAL(12,2) ) ) AS paid
                FROM {$wpdb->posts} c
                INNER JOIN {$wpdb->postmeta} ct ON ( ct.post_id = c.ID AND ct.meta_key = '_order_total' )
                WHERE c.post_type = 'shop_order' AND c.post_parent > 0
                  AND c.post_status IN ( 'wc-processing', 'wc-completed' )
                  AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} cm WHERE cm.post_id = c.ID AND cm.meta_key IN ( {$keys} ) )
                GROUP BY c.post_parent )";
    }

    /**
     * Orders grouped by the channel that produced them, with how many of each
     * channel's orders actually completed.
     *
     * Reads WooCommerce's own Order Attribution meta rather than tracking
     * visitors itself — this plugin sets no cookie and stores no visitor data
     * for this report.
     *
     * IMPORTANT: WooCommerce does not store the "Origin" string you see in the
     * orders list. That column is composed at render time from two separate
     * meta values, source_type and utm_source. Grouping on an
     * `_wc_order_attribution_origin` key therefore matches nothing and files
     * every order under "Unknown" — group on the two real keys instead.
     *
     * @return array<int, object>
     */
    public function query_channel_performance( string $start_gmt, string $end_gmt, int $limit = 30 ): array {
        global $wpdb;

        $buckets    = self::status_buckets();
        $key_type   = '_wc_order_attribution_source_type';
        $key_source = '_wc_order_attribution_utm_source';
        // utm_medium is the field that actually distinguishes an ad from a
        // link somebody tagged by hand. Without it the report can only say
        // "this was a tagged link", which is true of a bio link, a newsletter
        // and a paid campaign alike.
        $key_medium = '_wc_order_attribution_utm_medium';
        $limit      = max( 1, min( 100, $limit ) );
        // Rows are merged in PHP (case, brand variants), so fetch well past the
        // table's length and cut afterwards: a LIMIT before merging dropped
        // rows that belonged in the totals.
        $sql_limit  = 500;

        if ( self::is_hpos_active() ) {
            $orders = $wpdb->prefix . 'wc_orders';
            $meta   = $wpdb->prefix . 'wc_orders_meta';
            $adv    = self::advance_paid_sql( true );

            $sql = $wpdb->prepare(
                "SELECT
                    COALESCE(NULLIF(TRIM(st.meta_value), ''), '') AS source_type,
                    COALESCE(NULLIF(TRIM(us.meta_value), ''), '') AS utm_source,
                    COALESCE(NULLIF(TRIM(md.meta_value), ''), '') AS utm_medium,
                    COUNT(o.id) AS orders_received,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['delivered']}) THEN 1 ELSE 0 END), 0) AS orders_delivered,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['pipeline']}) THEN 1 ELSE 0 END), 0) AS orders_pipeline,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['lost']}) THEN 1 ELSE 0 END), 0) AS orders_lost,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['refunded']}) THEN 1 ELSE 0 END), 0) AS orders_refunded,
                    COALESCE(SUM(( o.total_amount + COALESCE( adv.paid, 0 ) )), 0) AS gross_revenue,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['delivered']}) THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue
                FROM {$orders} o
                LEFT JOIN {$meta} st ON ( o.id = st.order_id AND st.meta_key = %s )
                LEFT JOIN {$meta} us ON ( o.id = us.order_id AND us.meta_key = %s )
                LEFT JOIN {$meta} md ON ( o.id = md.order_id AND md.meta_key = %s )
                LEFT JOIN {$adv} adv ON ( adv.pid = o.id )
                WHERE o.type = 'shop_order'
                  AND o.parent_order_id = 0
                  AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s
                GROUP BY source_type, utm_source, utm_medium
                ORDER BY orders_received DESC
                LIMIT %d",
                $key_type,
                $key_source,
                $key_medium,
                $start_gmt,
                $end_gmt,
                $sql_limit
            );
        } else {
            $adv = self::advance_paid_sql( false );
            $sql = $wpdb->prepare(
                "SELECT
                    COALESCE(NULLIF(TRIM(st.meta_value), ''), '') AS source_type,
                    COALESCE(NULLIF(TRIM(us.meta_value), ''), '') AS utm_source,
                    COALESCE(NULLIF(TRIM(md.meta_value), ''), '') AS utm_medium,
                    COUNT(p.ID) AS orders_received,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['delivered']}) THEN 1 ELSE 0 END), 0) AS orders_delivered,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['pipeline']}) THEN 1 ELSE 0 END), 0) AS orders_pipeline,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['lost']}) THEN 1 ELSE 0 END), 0) AS orders_lost,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['refunded']}) THEN 1 ELSE 0 END), 0) AS orders_refunded,
                    COALESCE(SUM(( CAST(tot.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) )), 0) AS gross_revenue,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['delivered']}) THEN ( CAST(tot.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} st ON ( p.ID = st.post_id AND st.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} us ON ( p.ID = us.post_id AND us.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} md ON ( p.ID = md.post_id AND md.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} tot ON ( p.ID = tot.post_id AND tot.meta_key = '_order_total' )
                LEFT JOIN {$adv} adv ON ( adv.pid = p.ID )
                WHERE p.post_type = 'shop_order'
                  AND p.post_parent = 0
                  AND p.post_status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s
                GROUP BY source_type, utm_source, utm_medium
                ORDER BY orders_received DESC
                LIMIT %d",
                $key_type,
                $key_source,
                $key_medium,
                $start_gmt,
                $end_gmt,
                $sql_limit
            );
        }

        $rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is the result of $wpdb->prepare() above.

        return array_slice( $this->merge_channel_rows( is_array( $rows ) ? $rows : array() ), 0, $limit );
    }

    /**
     * Collapse raw (source_type, utm_source) pairs into labelled channels.
     *
     * SQL groups on the stored values, so "Google" and "google" arrive as two
     * rows that mean the same thing. Labelling first and summing second keeps
     * the table honest, and the friendly names fold a whole family of raw
     * values — facebook.com, m.facebook.com, com.facebook.katana — into the
     * one row a person would have counted by hand anyway.
     *
     * Rows are keyed on label *and* source type, never on the label alone: an
     * organic "google" and a campaign tagged "google" are the same word for
     * two different things, and merging free search traffic into paid would
     * quietly misreport what the ads are doing.
     *
     * @param array<int, object> $rows
     * @return array<int, object>
     */
    private function merge_channel_rows( array $rows ): array {
        $merged = array();

        foreach ( $rows as $row ) {
            $source_type = (string) ( $row->source_type ?? '' );
            $utm_source  = (string) ( $row->utm_source ?? '' );
            $utm_medium  = (string) ( $row->utm_medium ?? '' );
            $is_paid     = self::is_paid_medium( $utm_medium );
            $label       = self::channel_label_with_medium( $source_type, $utm_source, $utm_medium );

            // Paid is part of the key as well as the name. Instagram Ads and an
            // Instagram bio link are two different things to spend money on,
            // and folding them together would hide what the ads are doing —
            // the same reason organic is never merged into utm.
            $key = $label . '|' . strtolower( trim( $source_type ) ) . '|' . ( $is_paid ? 'paid' : 'unpaid' );

            if ( ! isset( $merged[ $key ] ) ) {
                $merged[ $key ] = (object) array(
                    'channel'          => $label,
                    'channel_kind'     => self::channel_kind_label( $source_type ),
                    // Kept on the row so identical names can be told apart
                    // afterwards; see disambiguate_channel_labels().
                    'source_type'      => strtolower( trim( $source_type ) ),
                    'is_paid'          => $is_paid,
                    'channel_mediums'  => array(),
                    'channel_sources'  => array(),
                    'orders_received'  => 0,
                    'orders_delivered' => 0,
                    'orders_pipeline'  => 0,
                    'orders_lost'      => 0,
                    'orders_refunded'  => 0,
                    'gross_revenue'    => 0.0,
                    'realized_revenue' => 0.0,
                );
            }

            // Keep the raw values behind the friendly name so the row can
            // still be matched against WooCommerce's own Origin column.
            $raw = trim( $utm_source );

            if ( '' !== $raw && ! in_array( $raw, $merged[ $key ]->channel_sources, true ) ) {
                $merged[ $key ]->channel_sources[] = $raw;
            }

            $medium = trim( $utm_medium );

            if ( '' !== $medium && ! in_array( $medium, $merged[ $key ]->channel_mediums, true ) ) {
                $merged[ $key ]->channel_mediums[] = $medium;
            }

            $merged[ $key ]->orders_received  += (int) $row->orders_received;
            $merged[ $key ]->orders_delivered += (int) $row->orders_delivered;
            $merged[ $key ]->orders_pipeline  += (int) $row->orders_pipeline;
            $merged[ $key ]->orders_lost      += (int) $row->orders_lost;
            $merged[ $key ]->orders_refunded  += (int) $row->orders_refunded;
            $merged[ $key ]->gross_revenue    += (float) $row->gross_revenue;
            $merged[ $key ]->realized_revenue += (float) $row->realized_revenue;
        }

        usort(
            $merged,
            static function ( $a, $b ) {
                return $b->orders_received <=> $a->orders_received;
            }
        );

        return self::disambiguate_channel_labels( array_values( $merged ) );
    }

    /**
     * Plain-English name for the source an order came from.
     *
     * WooCommerce stores whatever the browser reported —
     * "com.google.android.googlequicksearchbox", "t.co", "chatgpt.com" — and
     * core's Origin column prints it raw. That is accurate and unreadable: a
     * shop owner has no way to know the first one means the Google app's
     * Discover feed on Android. This maps the sources a store actually sees
     * onto names a person recognises; the raw value stays visible under the
     * label in the report, so nothing is hidden and every row can still be
     * reconciled against WooCommerce's own Origin column.
     *
     * Pure string work over the handful of rows the report already fetched —
     * no extra query, no remote lookup, nothing scheduled. It runs only while
     * a report is being rendered, and that result is itself cached.
     */
    public static function channel_label( string $source_type, string $utm_source = '' ): string {
        $source_type = strtolower( trim( $source_type ) );
        $token       = self::normalize_channel_token( $utm_source );

        // Source types that describe the whole channel on their own; their
        // utm_source is empty or meaningless.
        switch ( $source_type ) {
            case 'typein':
                return self::filter_channel_label( __( 'Direct (typed or bookmarked)', 'dango-system-utilities' ), $source_type, $utm_source );
            case 'admin':
                return self::filter_channel_label( __( 'Added by staff (admin)', 'dango-system-utilities' ), $source_type, $utm_source );
            case 'pos':
                return self::filter_channel_label( __( 'In-store (Point of Sale)', 'dango-system-utilities' ), $source_type, $utm_source );
        }

        if ( '' === $token ) {
            $label = 'mobile_app' === $source_type
                ? __( 'Mobile app', 'dango-system-utilities' )
                : __( 'Unknown / not tracked', 'dango-system-utilities' );

            return self::filter_channel_label( $label, $source_type, $utm_source );
        }

        $known = self::lookup_channel_name( $token );

        if ( null !== $known ) {
            $label = $known;
        } elseif ( 'organic' === $source_type ) {
            /* translators: %s: name of a search engine with no friendly name of its own */
            $label = sprintf( __( '%s Search', 'dango-system-utilities' ), self::prettify_channel_token( $token ) );
        } else {
            $label = self::prettify_channel_token( $token );
        }

        if ( 'mobile_app' === $source_type ) {
            /* translators: %s: application name */
            $label = sprintf( __( '%s (mobile app)', 'dango-system-utilities' ), $label );
        }

        // A tagged link that says "google" is an ad or a link somebody built,
        // not organic search, so it must not inherit the "... Search" wording
        // the same token earns under an organic visit. The two stay separate
        // rows either way; this only stops the paid one from reading as free.
        if ( 'utm' === $source_type ) {
            $suffix = __( ' Search', 'dango-system-utilities' );

            if ( strlen( $label ) > strlen( $suffix ) && substr( $label, -strlen( $suffix ) ) === $suffix ) {
                $label = substr( $label, 0, -strlen( $suffix ) );
            }
        }

        return self::filter_channel_label( $label, $source_type, $utm_source );
    }

    /**
     * Media values that mean somebody paid for the click.
     *
     * These are the conventional utm_medium values across Google Ads, Meta,
     * TikTok and every analytics guide that has ever been written; the list is
     * literals only, resolved from a hash, and never fetched.
     *
     * Note what this deliberately excludes: "affiliate", "email", "social" and
     * "referral" are not ads, however commercial the arrangement behind them.
     */
    private static function paid_mediums(): array {
        static $mediums = null;

        if ( null === $mediums ) {
            $mediums = array_flip(
                array(
                    'cpc', 'ppc', 'cpm', 'cpv', 'cpa', 'cpp', 'sem',
                    'paid', 'paidsearch', 'paidsocial', 'paidmedia', 'paidads',
                    'ad', 'ads', 'advert', 'advertising', 'adwords', 'googleads',
                    'display', 'banner', 'retargeting', 'remarketing',
                    'sponsored', 'promotedpost', 'shoppingads',
                )
            );
        }

        return $mediums;
    }

    /**
     * Whether an order arrived through advertising the shop paid for.
     *
     * This reads utm_medium and nothing else, on purpose. A `utm` source type
     * only says the link carried tracking parameters, which is equally true of
     * a bio link, a newsletter, an influencer's link and a paid campaign —
     * calling all of that "Ads" would be a claim the data does not make.
     *
     * The trade-off runs the other way too, and is worth knowing: an ad whose
     * URL was never tagged with a paid medium is not detectable here, and stays
     * filed as an ordinary tagged link. Under-claiming is the right side to err
     * on — a row labelled "Ads" should always be one.
     */
    public static function is_paid_medium( string $utm_medium ): bool {
        $token = strtolower( trim( $utm_medium ) );

        if ( '' === $token ) {
            return false;
        }

        // paid_social, paid-social and paidSocial are the same medium.
        $token = preg_replace( '/[^a-z0-9]+/', '', $token );

        return isset( self::paid_mediums()[ $token ] );
    }

    /**
     * The channel name plus the paid distinction, which is the name a shop
     * owner actually wants to read: "Instagram Ads", not "Instagram".
     *
     * channel_label() is left alone deliberately — its signature and its filter
     * are part of what an older add-on build calls, so the medium is layered on
     * here rather than threaded through it.
     */
    public static function channel_label_with_medium( string $source_type, string $utm_source = '', string $utm_medium = '' ): string {
        $label = self::channel_label( $source_type, $utm_source );

        if ( ! self::is_paid_medium( $utm_medium ) ) {
            return $label;
        }

        // channel_label() already drops a trailing " Search" from utm rows, so
        // this reads "Google Ads" rather than "Google Search Ads".
        /* translators: %s: a channel name, e.g. Instagram */
        return sprintf( __( '%s Ads', 'dango-system-utilities' ), $label );
    }

    /**
     * A two-or-three word tag used only to tell apart two rows that ended up
     * with the same friendly name.
     *
     * Shorter and blunter than channel_kind_label(), because it is appended to
     * a name that is already in a bold table cell — "Instagram (tagged link)"
     * reads; "Instagram (Link from another site or app)" does not.
     */
    public static function channel_qualifier( string $source_type ): string {
        switch ( strtolower( trim( $source_type ) ) ) {
            case 'organic':
                return __( 'organic search', 'dango-system-utilities' );
            case 'referral':
                return __( 'link from another site', 'dango-system-utilities' );
            case 'utm':
                return __( 'tagged link', 'dango-system-utilities' );
            case 'typein':
                return __( 'direct', 'dango-system-utilities' );
            case 'admin':
                return __( 'added by staff', 'dango-system-utilities' );
            case 'pos':
                return __( 'in-store', 'dango-system-utilities' );
            case 'mobile_app':
                return __( 'app', 'dango-system-utilities' );
        }

        return '';
    }

    /**
     * Make every channel name in a set of rows unique.
     *
     * Rows are deliberately kept apart by source type as well as by name — an
     * organic "google" and a campaign tagged "google" are free traffic and paid
     * traffic, and folding them together would report ad spend as organic. The
     * cost of that rule is that a brand reached two ways lands in the table
     * twice under one identical bold name (Instagram from a link in a bio, and
     * Instagram from a tagged campaign link), which reads as a bug rather than
     * as the distinction it actually is.
     *
     * So the rows stay separate and the *name* is made to say why: only where a
     * name genuinely collides is the qualifier appended, so a table with no
     * duplicates is left completely untouched.
     *
     * Rows must carry a `source_type` property; `channel` is rewritten in place.
     *
     * @param array<int, object> $rows
     * @return array<int, object>
     */
    public static function disambiguate_channel_labels( array $rows ): array {
        $types_by_label = array();

        foreach ( $rows as $row ) {
            $label = (string) ( $row->channel ?? '' );
            $type  = strtolower( trim( (string) ( $row->source_type ?? '' ) ) );

            $types_by_label[ $label ][ $type ] = true;
        }

        foreach ( $rows as $row ) {
            $label = (string) ( $row->channel ?? '' );

            if ( ! isset( $types_by_label[ $label ] ) || count( $types_by_label[ $label ] ) < 2 ) {
                continue;
            }

            $qualifier = self::channel_qualifier( (string) ( $row->source_type ?? '' ) );

            if ( '' === $qualifier ) {
                continue;
            }

            /* translators: 1: channel name, e.g. Instagram, 2: short qualifier, e.g. tagged link */
            $row->channel = sprintf( __( '%1$s (%2$s)', 'dango-system-utilities' ), $label, $qualifier );
        }

        return $rows;
    }

    /**
     * How the visitor arrived, in words — the second line under the channel
     * name, and what keeps "Google Search" (organic) from being merged with a
     * "google" campaign tag, which almost always means paid traffic instead.
     */
    public static function channel_kind_label( string $source_type ): string {
        switch ( strtolower( trim( $source_type ) ) ) {
            case 'organic':
                return __( 'Organic search', 'dango-system-utilities' );
            case 'referral':
                return __( 'Link from another site or app', 'dango-system-utilities' );
            case 'utm':
                return __( 'Tagged link', 'dango-system-utilities' );
            case 'typein':
                return __( 'Typed the address or used a bookmark', 'dango-system-utilities' );
            case 'admin':
                return __( 'Entered in the WordPress admin', 'dango-system-utilities' );
            case 'pos':
                return __( 'Point of Sale', 'dango-system-utilities' );
            case 'mobile_app':
                return __( 'Mobile app', 'dango-system-utilities' );
            default:
                return __( 'No source recorded', 'dango-system-utilities' );
        }
    }

    /**
     * The literal wording WooCommerce prints in its own Origin column.
     *
     * Mirrors core's get_origin_label(). Kept so anything that has to match
     * the orders list verbatim — an export, a support answer — still can, now
     * that the reports show friendly names instead.
     */
    public static function channel_origin_label( string $source_type, string $utm_source = '' ): string {
        $source_type = strtolower( trim( $source_type ) );
        $utm_source  = trim( $utm_source );
        $name        = '' === $utm_source ? __( '(unknown)', 'dango-system-utilities' ) : ucfirst( $utm_source );

        switch ( $source_type ) {
            case 'utm':
                /* translators: %s: campaign source name */
                return sprintf( __( 'Source: %s', 'dango-system-utilities' ), $name );
            case 'organic':
                /* translators: %s: search engine name */
                return sprintf( __( 'Organic: %s', 'dango-system-utilities' ), $name );
            case 'referral':
                /* translators: %s: referring site */
                return sprintf( __( 'Referral: %s', 'dango-system-utilities' ), $name );
            case 'typein':
                return __( 'Direct', 'dango-system-utilities' );
            case 'mobile_app':
                return __( 'Mobile app', 'dango-system-utilities' );
            case 'admin':
                return __( 'Web admin', 'dango-system-utilities' );
            case 'pos':
                return __( 'Point of Sale', 'dango-system-utilities' );
        }

        return __( 'Unknown / not tracked', 'dango-system-utilities' );
    }

    /**
     * Reduce a stored utm_source to the bare host or app package.
     *
     * Values arrive in every shape a browser can produce: with a scheme, with
     * a path, as an android-app:// URI, with stray case and whitespace.
     */
    private static function normalize_channel_token( string $utm_source ): string {
        $token = strtolower( trim( $utm_source ) );

        if ( '' === $token ) {
            return '';
        }

        $token = (string) preg_replace( '#^[a-z][a-z0-9+.\-]*://#', '', $token );
        $token = explode( '/', $token )[0];
        $token = explode( '?', $token )[0];
        $token = explode( '#', $token )[0];

        return trim( $token, " \t\n\r\0\x0B." );
    }

    /**
     * Friendly name for a known source, or null when we have never heard of it.
     */
    private static function lookup_channel_name( string $token ): ?string {
        $exact = self::channel_directory();

        if ( isset( $exact[ $token ] ) ) {
            return $exact[ $token ];
        }

        // Subdomains and country domains of a site we do know. Exact matches
        // are checked first above, so mail.google.com stays Gmail instead of
        // being swallowed by the .google.com rule.
        foreach ( self::channel_domain_suffixes() as $suffix => $label ) {
            if ( substr( $token, -strlen( $suffix ) ) === $suffix ) {
                return $label;
            }
        }

        foreach ( self::channel_domain_prefixes() as $prefix => $label ) {
            if ( 0 === strpos( $token, $prefix ) ) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Last resort for a source with no directory entry: make the raw value
     * readable without pretending to know what it is.
     */
    private static function prettify_channel_token( string $token ): string {
        // Reverse-domain package name, e.g. com.example.shop — the brand is
        // the second segment, and it is the only part worth showing.
        if ( preg_match( '/^(?:com|org|net|io|app|co|me|tv|jp|de|in|ru|br|cn)\.([a-z0-9-]+)\./', $token, $matches ) ) {
            /* translators: %s: brand taken from an Android app package name */
            return sprintf( __( '%s (app)', 'dango-system-utilities' ), ucfirst( str_replace( '-', ' ', $matches[1] ) ) );
        }

        foreach ( array( 'www.', 'm.', 'l.', 'lm.', 'web.', 'out.', 'amp.', 'mobile.' ) as $noise ) {
            if ( 0 === strpos( $token, $noise ) ) {
                $token = substr( $token, strlen( $noise ) );
                break;
            }
        }

        return ucfirst( str_replace( '_', ' ', $token ) );
    }

    /**
     * Exact source values mapped to names a shop owner recognises.
     *
     * Written brand-first so a whole family of raw values sits on one line and
     * the list stays easy to extend. Flattened once per request, and only when
     * a report is actually being rendered.
     *
     * @return array<string, string>
     */
    private static function channel_directory(): array {
        static $flat = null;

        if ( null !== $flat ) {
            return $flat;
        }

        $groups = array(
            // Search engines.
            __( 'Google Search', 'dango-system-utilities' )     => array( 'google', 'google.com', 'googleweblight.com', 'search.app' ),
            __( 'Bing Search', 'dango-system-utilities' )       => array( 'bing', 'bing.com', 'cn.bing.com' ),
            __( 'DuckDuckGo Search', 'dango-system-utilities' ) => array( 'duckduckgo', 'duckduckgo.com', 'html.duckduckgo.com' ),
            __( 'Yahoo Search', 'dango-system-utilities' )      => array( 'yahoo', 'yahoo.com', 'search.yahoo.com' ),
            __( 'Yandex Search', 'dango-system-utilities' )     => array( 'yandex', 'yandex.com', 'yandex.ru' ),
            __( 'Baidu Search', 'dango-system-utilities' )      => array( 'baidu', 'baidu.com' ),
            __( 'Ecosia Search', 'dango-system-utilities' )     => array( 'ecosia', 'ecosia.org' ),
            __( 'Brave Search', 'dango-system-utilities' )      => array( 'brave', 'search.brave.com' ),
            __( 'Startpage Search', 'dango-system-utilities' )  => array( 'startpage', 'startpage.com' ),
            __( 'Qwant Search', 'dango-system-utilities' )      => array( 'qwant', 'qwant.com' ),
            __( 'Naver Search', 'dango-system-utilities' )      => array( 'naver', 'naver.com', 'search.naver.com' ),
            __( 'Daum Search', 'dango-system-utilities' )       => array( 'daum', 'daum.net' ),
            __( 'Seznam Search', 'dango-system-utilities' )     => array( 'seznam', 'seznam.cz' ),
            __( 'Sogou Search', 'dango-system-utilities' )      => array( 'sogou', 'sogou.com' ),
            __( 'Petal Search', 'dango-system-utilities' )      => array( 'petalsearch', 'petalsearch.com' ),
            __( 'Kagi Search', 'dango-system-utilities' )       => array( 'kagi', 'kagi.com' ),
            __( 'Ask Search', 'dango-system-utilities' )        => array( 'ask', 'ask.com' ),
            __( 'AOL Search', 'dango-system-utilities' )        => array( 'aol', 'aol.com' ),
            __( 'Coc Coc Search', 'dango-system-utilities' )    => array( 'coccoc', 'coccoc.com' ),

            // Google surfaces that are not plain search.
            __( 'Google App & Discover (Android)', 'dango-system-utilities' ) => array( 'com.google.android.googlequicksearchbox', 'com.google.android.apps.searchlite' ),
            __( 'Google News', 'dango-system-utilities' )             => array( 'news.google.com', 'com.google.android.apps.magazines' ),
            __( 'Google Maps', 'dango-system-utilities' )             => array( 'maps.google.com', 'com.google.android.apps.maps' ),
            __( 'Google Lens', 'dango-system-utilities' )             => array( 'lens.google.com' ),
            __( 'Google Translate', 'dango-system-utilities' )        => array( 'translate.google.com' ),
            __( 'Google Ads', 'dango-system-utilities' )              => array( 'google_ads', 'googleads', 'google-ads', 'adwords', 'googleadservices.com', 'doubleclick.net', 'googleads.g.doubleclick.net', 'googlesyndication.com' ),
            __( 'Google Shopping', 'dango-system-utilities' )         => array( 'google_shopping', 'googleshopping', 'shopping', 'merchant_center' ),
            __( 'Google Business Profile', 'dango-system-utilities' ) => array( 'gmb', 'google_business', 'google-business-profile', 'business.google.com' ),
            __( 'Gmail', 'dango-system-utilities' )                   => array( 'mail.google.com', 'com.google.android.gm' ),
            __( 'YouTube', 'dango-system-utilities' )                 => array( 'youtube', 'youtube.com', 'm.youtube.com', 'youtu.be', 'com.google.android.youtube' ),
            __( 'Chrome browser', 'dango-system-utilities' )          => array( 'com.android.chrome' ),
            __( 'Samsung Internet browser', 'dango-system-utilities' ) => array( 'com.sec.android.app.sbrowser', 'com.samsung.android.app.sbrowser' ),
            __( 'Microsoft Edge browser', 'dango-system-utilities' )   => array( 'com.microsoft.emmx' ),
            __( 'Firefox browser', 'dango-system-utilities' )          => array( 'org.mozilla.firefox', 'org.mozilla.fenix' ),
            __( 'Opera browser', 'dango-system-utilities' )            => array( 'com.opera.browser', 'com.opera.mini.native' ),
            __( 'Brave browser', 'dango-system-utilities' )            => array( 'com.brave.browser' ),
            __( 'DuckDuckGo browser', 'dango-system-utilities' )       => array( 'com.duckduckgo.mobile.android' ),
            __( 'UC Browser', 'dango-system-utilities' )               => array( 'com.ucmobile.intl' ),
            __( 'Yandex Browser', 'dango-system-utilities' )           => array( 'com.yandex.browser' ),

            // Social networks and messengers.
            __( 'Facebook', 'dango-system-utilities' )           => array( 'facebook', 'facebook.com', 'fb', 'fb.com', 'fb.me', 'com.facebook.katana', 'com.facebook.lite' ),
            __( 'Facebook Messenger', 'dango-system-utilities' ) => array( 'messenger', 'messenger.com', 'm.me', 'com.facebook.orca' ),
            __( 'Meta Ads', 'dango-system-utilities' )           => array( 'meta_ads', 'meta-ads', 'facebook_ads', 'fb_ads', 'fbads' ),
            __( 'Instagram', 'dango-system-utilities' )          => array( 'instagram', 'instagram.com', 'ig', 'com.instagram.android' ),
            __( 'Threads', 'dango-system-utilities' )            => array( 'threads', 'threads.net', 'threads.com', 'com.instagram.barcelona' ),
            __( 'X (Twitter)', 'dango-system-utilities' )        => array( 'x', 'x.com', 'twitter', 'twitter.com', 't.co', 'com.twitter.android', 'com.x.android' ),
            __( 'TikTok', 'dango-system-utilities' )             => array( 'tiktok', 'tiktok.com', 'vm.tiktok.com', 'com.zhiliaoapp.musically', 'com.ss.android.ugc.trill' ),
            __( 'TikTok Ads', 'dango-system-utilities' )         => array( 'tiktok_ads', 'tiktokads' ),
            __( 'LinkedIn', 'dango-system-utilities' )           => array( 'linkedin', 'linkedin.com', 'lnkd.in', 'com.linkedin.android' ),
            __( 'Pinterest', 'dango-system-utilities' )          => array( 'pinterest', 'pinterest.com', 'pin.it', 'com.pinterest' ),
            __( 'Snapchat', 'dango-system-utilities' )           => array( 'snapchat', 'snapchat.com', 'com.snapchat.android' ),
            __( 'Reddit', 'dango-system-utilities' )             => array( 'reddit', 'reddit.com', 'out.reddit.com', 'com.reddit.frontpage' ),
            __( 'WhatsApp', 'dango-system-utilities' )           => array( 'whatsapp', 'whatsapp.com', 'wa.me', 'api.whatsapp.com', 'web.whatsapp.com', 'chat.whatsapp.com', 'com.whatsapp', 'com.whatsapp.w4b' ),
            __( 'Telegram', 'dango-system-utilities' )           => array( 'telegram', 't.me', 'telegram.me', 'telegram.org', 'web.telegram.org', 'org.telegram.messenger' ),
            __( 'Discord', 'dango-system-utilities' )            => array( 'discord', 'discord.com', 'discord.gg', 'discordapp.com', 'com.discord' ),
            __( 'Slack', 'dango-system-utilities' )              => array( 'slack', 'slack.com', 'app.slack.com', 'com.slack' ),
            __( 'Microsoft Teams', 'dango-system-utilities' )    => array( 'teams', 'teams.microsoft.com', 'com.microsoft.teams' ),
            __( 'LINE', 'dango-system-utilities' )               => array( 'line', 'line.me', 'jp.naver.line.android' ),
            __( 'Viber', 'dango-system-utilities' )              => array( 'viber', 'com.viber.voip' ),
            __( 'WeChat', 'dango-system-utilities' )             => array( 'wechat', 'com.tencent.mm' ),
            __( 'VK', 'dango-system-utilities' )                 => array( 'vk', 'vk.com' ),
            __( 'Tumblr', 'dango-system-utilities' )             => array( 'tumblr', 'tumblr.com' ),
            __( 'Twitch', 'dango-system-utilities' )             => array( 'twitch', 'twitch.tv' ),
            __( 'Quora', 'dango-system-utilities' )              => array( 'quora', 'quora.com', 'com.quora.android' ),
            __( 'Medium', 'dango-system-utilities' )             => array( 'medium', 'medium.com', 'com.medium.reader' ),
            __( 'Substack', 'dango-system-utilities' )           => array( 'substack', 'substack.com' ),
            __( 'Flipboard', 'dango-system-utilities' )          => array( 'flipboard', 'flipboard.com' ),
            __( 'Feedly', 'dango-system-utilities' )             => array( 'feedly', 'feedly.com' ),
            __( 'Hacker News', 'dango-system-utilities' )        => array( 'news.ycombinator.com' ),
            __( 'GitHub', 'dango-system-utilities' )             => array( 'github', 'github.com' ),

            // AI assistants — an increasingly ordinary way to arrive.
            __( 'ChatGPT', 'dango-system-utilities' )           => array( 'chatgpt', 'chatgpt.com', 'chat.openai.com', 'openai', 'openai.com' ),
            __( 'Perplexity', 'dango-system-utilities' )        => array( 'perplexity', 'perplexity.ai' ),
            __( 'Google Gemini', 'dango-system-utilities' )     => array( 'gemini', 'gemini.google.com', 'bard', 'bard.google.com' ),
            __( 'Claude', 'dango-system-utilities' )            => array( 'claude', 'claude.ai' ),
            __( 'Microsoft Copilot', 'dango-system-utilities' ) => array( 'copilot', 'copilot.microsoft.com', 'edgeservices.bing.com' ),
            __( 'Grok', 'dango-system-utilities' )              => array( 'grok', 'grok.com', 'x.ai' ),
            __( 'DeepSeek', 'dango-system-utilities' )          => array( 'deepseek', 'deepseek.com', 'chat.deepseek.com' ),
            __( 'Meta AI', 'dango-system-utilities' )           => array( 'meta.ai' ),
            __( 'Poe', 'dango-system-utilities' )               => array( 'poe.com' ),
            __( 'You.com', 'dango-system-utilities' )           => array( 'you.com' ),

            // Email, newsletters, and the tools that send them.
            __( 'Email newsletter', 'dango-system-utilities' ) => array( 'email', 'e-mail', 'mail', 'newsletter', 'enewsletter', 'email_campaign' ),
            __( 'Mailchimp email', 'dango-system-utilities' )  => array( 'mailchimp', 'mailchi.mp', 'list-manage.com' ),
            __( 'Klaviyo email', 'dango-system-utilities' )    => array( 'klaviyo', 'klaviyo.com' ),
            __( 'Brevo email', 'dango-system-utilities' )      => array( 'brevo', 'sendinblue' ),
            __( 'Omnisend email', 'dango-system-utilities' )   => array( 'omnisend' ),
            __( 'MailerLite email', 'dango-system-utilities' ) => array( 'mailerlite' ),
            __( 'Outlook mail', 'dango-system-utilities' )     => array( 'outlook.com', 'outlook.live.com', 'outlook.office.com', 'outlook.office365.com', 'com.microsoft.office.outlook' ),
            __( 'Yahoo Mail', 'dango-system-utilities' )       => array( 'mail.yahoo.com' ),

            // Marketplaces and classifieds.
            __( 'Amazon', 'dango-system-utilities' )     => array( 'amazon', 'amazon.com', 'in.amazon.mshop.android.shopping' ),
            __( 'eBay', 'dango-system-utilities' )       => array( 'ebay', 'ebay.com', 'com.ebay.mobile' ),
            __( 'Etsy', 'dango-system-utilities' )       => array( 'etsy', 'etsy.com', 'com.etsy.android' ),
            __( 'AliExpress', 'dango-system-utilities' ) => array( 'aliexpress', 'aliexpress.com', 'com.alibaba.aliexpresshd' ),
            __( 'Daraz', 'dango-system-utilities' )      => array( 'daraz', 'daraz.pk', 'daraz.com', 'com.daraz.android' ),
            __( 'OLX', 'dango-system-utilities' )        => array( 'olx', 'olx.com.pk' ),

            // Link-in-bio pages.
            __( 'Linktree', 'dango-system-utilities' )          => array( 'linktree', 'linktr.ee' ),
            __( 'Beacons link page', 'dango-system-utilities' ) => array( 'beacons.ai' ),
            __( 'Bio link page', 'dango-system-utilities' )     => array( 'bio.link', 'lnk.bio', 'taplink.cc', 'linkin.bio', 'campsite.bio' ),

            // Returns from a hosted payment page. Not really a traffic source,
            // but they arrive as one, and saying so is more useful than
            // printing the gateway's hostname.
            __( 'PayPal (return from checkout)', 'dango-system-utilities' )    => array( 'paypal', 'paypal.com', 'sandbox.paypal.com' ),
            __( 'Stripe (return from checkout)', 'dango-system-utilities' )    => array( 'stripe', 'stripe.com', 'checkout.stripe.com' ),
            __( 'JazzCash (return from checkout)', 'dango-system-utilities' )  => array( 'jazzcash', 'payments.jazzcash.com.pk', 'sandbox.jazzcash.com.pk' ),
            __( 'Easypaisa (return from checkout)', 'dango-system-utilities' ) => array( 'easypaisa', 'easypay.easypaisa.com.pk' ),
            __( 'Safepay (return from checkout)', 'dango-system-utilities' )   => array( 'safepay', 'getsafepay.com' ),
            __( 'Razorpay (return from checkout)', 'dango-system-utilities' )  => array( 'razorpay', 'razorpay.com' ),

            // Offline and one-off campaign tags stores commonly use.
            __( 'SMS message', 'dango-system-utilities' )      => array( 'sms', 'text', 'com.google.android.apps.messaging', 'com.samsung.android.messaging', 'com.android.messaging' ),
            __( 'QR code', 'dango-system-utilities' )          => array( 'qr', 'qrcode', 'qr_code' ),
            __( 'Affiliate link', 'dango-system-utilities' )   => array( 'affiliate', 'affiliates' ),
            __( 'Printed material', 'dango-system-utilities' ) => array( 'print', 'flyer', 'poster', 'brochure' ),
        );

        $flat = array();

        foreach ( $groups as $label => $tokens ) {
            foreach ( $tokens as $token ) {
                $flat[ $token ] = $label;
            }
        }

        return $flat;
    }

    /**
     * Domain suffixes, for the subdomains and country domains of a site the
     * directory already knows. Checked after exact matches.
     *
     * @return array<string, string>
     */
    private static function channel_domain_suffixes(): array {
        static $suffixes = null;

        if ( null !== $suffixes ) {
            return $suffixes;
        }

        $suffixes = array(
            '.google.com'      => __( 'Google Search', 'dango-system-utilities' ),
            '.bing.com'        => __( 'Bing Search', 'dango-system-utilities' ),
            '.yahoo.com'       => __( 'Yahoo Search', 'dango-system-utilities' ),
            '.facebook.com'    => __( 'Facebook', 'dango-system-utilities' ),
            '.instagram.com'   => __( 'Instagram', 'dango-system-utilities' ),
            '.tiktok.com'      => __( 'TikTok', 'dango-system-utilities' ),
            '.pinterest.com'   => __( 'Pinterest', 'dango-system-utilities' ),
            '.reddit.com'      => __( 'Reddit', 'dango-system-utilities' ),
            '.linkedin.com'    => __( 'LinkedIn', 'dango-system-utilities' ),
            '.youtube.com'     => __( 'YouTube', 'dango-system-utilities' ),
            '.whatsapp.com'    => __( 'WhatsApp', 'dango-system-utilities' ),
            '.list-manage.com' => __( 'Mailchimp email', 'dango-system-utilities' ),
            '.telegram.org'    => __( 'Telegram', 'dango-system-utilities' ),
            '.substack.com'    => __( 'Substack', 'dango-system-utilities' ),
            '.slack.com'       => __( 'Slack', 'dango-system-utilities' ),
        );

        return $suffixes;
    }

    /**
     * Token prefixes — country domains such as google.com.pk, and the app
     * packages a brand ships under more than one name.
     *
     * @return array<string, string>
     */
    private static function channel_domain_prefixes(): array {
        static $prefixes = null;

        if ( null !== $prefixes ) {
            return $prefixes;
        }

        $prefixes = array(
            'google.'        => __( 'Google Search', 'dango-system-utilities' ),
            'bing.'          => __( 'Bing Search', 'dango-system-utilities' ),
            'yandex.'        => __( 'Yandex Search', 'dango-system-utilities' ),
            'duckduckgo.'    => __( 'DuckDuckGo Search', 'dango-system-utilities' ),
            'ecosia.'        => __( 'Ecosia Search', 'dango-system-utilities' ),
            'amazon.'        => __( 'Amazon', 'dango-system-utilities' ),
            'daraz.'         => __( 'Daraz', 'dango-system-utilities' ),
            'olx.'           => __( 'OLX', 'dango-system-utilities' ),
            'com.facebook.'  => __( 'Facebook', 'dango-system-utilities' ),
            'com.instagram.' => __( 'Instagram', 'dango-system-utilities' ),
            'com.twitter.'   => __( 'X (Twitter)', 'dango-system-utilities' ),
            'com.snapchat.'  => __( 'Snapchat', 'dango-system-utilities' ),
            'com.linkedin.'  => __( 'LinkedIn', 'dango-system-utilities' ),
            'com.reddit.'    => __( 'Reddit', 'dango-system-utilities' ),
            'com.pinterest'  => __( 'Pinterest', 'dango-system-utilities' ),
            'com.whatsapp'   => __( 'WhatsApp', 'dango-system-utilities' ),
            'org.telegram.'  => __( 'Telegram', 'dango-system-utilities' ),
            'com.zhiliaoapp'      => __( 'TikTok', 'dango-system-utilities' ),
            'com.ss.android.ugc.' => __( 'TikTok', 'dango-system-utilities' ),
            'com.opera.'          => __( 'Opera browser', 'dango-system-utilities' ),
            'org.mozilla.'        => __( 'Firefox browser', 'dango-system-utilities' ),
        );

        return $prefixes;
    }

    /**
     * Let an add-on rename a channel. Same filter, same arguments as before
     * the friendly names landed, so anything already hooked keeps working.
     */
    private static function filter_channel_label( string $label, string $source_type, string $utm_source ): string {
        /**
         * Filter a channel's display label.
         *
         * @param string $label       Computed label.
         * @param string $source_type Raw WooCommerce source type.
         * @param string $utm_source  Raw utm_source value.
         */
        return (string) apply_filters( 'dango_utilities_channel_label', $label, $source_type, $utm_source );
    }

    /**
     * Orders grouped by destination city, with how many actually completed.
     *
     * Uses the shipping city where the store collects one and falls back to
     * billing, which is what WooCommerce itself displays when an order has no
     * separate shipping address.
     *
     * @return array<int, object>
     */
    public function query_city_performance( string $start_gmt, string $end_gmt, int $limit = 15 ): array {
        global $wpdb;

        $buckets = self::status_buckets();
        $limit   = max( 1, min( 100, $limit ) );
        // Spellings are merged in PHP, so fetch past the table's length and cut
        // afterwards (see query_channel_performance()).
        $sql_limit = 500;

        if ( self::is_hpos_active() ) {
            $orders    = $wpdb->prefix . 'wc_orders';
            $addresses = $wpdb->prefix . 'wc_order_addresses';
            $adv       = self::advance_paid_sql( true );

            $sql = $wpdb->prepare(
                "SELECT
                    COALESCE(NULLIF(TRIM(sh.city), ''), NULLIF(TRIM(bi.city), ''), '') AS city,
                    COUNT(o.id) AS orders_received,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['delivered']}) THEN 1 ELSE 0 END), 0) AS orders_delivered,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['pipeline']}) THEN 1 ELSE 0 END), 0) AS orders_pipeline,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['lost']}) THEN 1 ELSE 0 END), 0) AS orders_lost,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['refunded']}) THEN 1 ELSE 0 END), 0) AS orders_refunded,
                    COALESCE(SUM(( o.total_amount + COALESCE( adv.paid, 0 ) )), 0) AS gross_revenue,
                    COALESCE(SUM(CASE WHEN o.status IN ({$buckets['delivered']}) THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue
                FROM {$orders} o
                LEFT JOIN {$addresses} sh ON ( o.id = sh.order_id AND sh.address_type = 'shipping' )
                LEFT JOIN {$addresses} bi ON ( o.id = bi.order_id AND bi.address_type = 'billing' )
                LEFT JOIN {$adv} adv ON ( adv.pid = o.id )
                WHERE o.type = 'shop_order'
                  AND o.parent_order_id = 0
                  AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s
                GROUP BY city
                ORDER BY orders_received DESC
                LIMIT %d",
                $start_gmt,
                $end_gmt,
                $sql_limit
            );
        } else {
            $adv = self::advance_paid_sql( false );
            $sql = $wpdb->prepare(
                "SELECT
                    COALESCE(NULLIF(TRIM(sh.meta_value), ''), NULLIF(TRIM(bi.meta_value), ''), '') AS city,
                    COUNT(p.ID) AS orders_received,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['delivered']}) THEN 1 ELSE 0 END), 0) AS orders_delivered,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['pipeline']}) THEN 1 ELSE 0 END), 0) AS orders_pipeline,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['lost']}) THEN 1 ELSE 0 END), 0) AS orders_lost,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['refunded']}) THEN 1 ELSE 0 END), 0) AS orders_refunded,
                    COALESCE(SUM(( CAST(tot.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) )), 0) AS gross_revenue,
                    COALESCE(SUM(CASE WHEN p.post_status IN ({$buckets['delivered']}) THEN ( CAST(tot.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} sh ON ( p.ID = sh.post_id AND sh.meta_key = '_shipping_city' )
                LEFT JOIN {$wpdb->postmeta} bi ON ( p.ID = bi.post_id AND bi.meta_key = '_billing_city' )
                LEFT JOIN {$wpdb->postmeta} tot ON ( p.ID = tot.post_id AND tot.meta_key = '_order_total' )
                LEFT JOIN {$adv} adv ON ( adv.pid = p.ID )
                WHERE p.post_type = 'shop_order'
                  AND p.post_parent = 0
                  AND p.post_status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s
                GROUP BY city
                ORDER BY orders_received DESC
                LIMIT %d",
                $start_gmt,
                $end_gmt,
                $sql_limit
            );
        }

        $rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is the result of $wpdb->prepare() above.

        return array_slice( $this->merge_city_rows( is_array( $rows ) ? $rows : array() ), 0, $limit );
    }

    /**
     * Collapse city spellings that differ only by case or spacing.
     *
     * Shoppers type their own city, so "lahore", "Lahore" and "LAHORE" all
     * arrive as separate SQL groups for what is plainly one place.
     *
     * @param array<int, object> $rows
     * @return array<int, object>
     */
    private function merge_city_rows( array $rows ): array {
        $merged = array();

        foreach ( $rows as $row ) {
            $raw = trim( (string) ( $row->city ?? '' ) );
            $key = strtolower( preg_replace( '/\s+/', ' ', $raw ) );

            if ( '' === $key ) {
                $key   = '__unknown__';
                $label = __( 'Not provided', 'dango-system-utilities' );
            } else {
                $label = function_exists( 'mb_convert_case' )
                    ? mb_convert_case( $key, MB_CASE_TITLE, 'UTF-8' )
                    : ucwords( $key );
            }

            if ( ! isset( $merged[ $key ] ) ) {
                $merged[ $key ] = (object) array(
                    'channel'          => $label,
                    'orders_received'  => 0,
                    'orders_delivered' => 0,
                    'orders_pipeline'  => 0,
                    'orders_lost'      => 0,
                    'orders_refunded'  => 0,
                    'gross_revenue'    => 0.0,
                    'realized_revenue' => 0.0,
                );
            }

            $merged[ $key ]->orders_received  += (int) $row->orders_received;
            $merged[ $key ]->orders_delivered += (int) $row->orders_delivered;
            $merged[ $key ]->orders_pipeline  += (int) $row->orders_pipeline;
            $merged[ $key ]->orders_lost      += (int) $row->orders_lost;
            $merged[ $key ]->orders_refunded  += (int) $row->orders_refunded;
            $merged[ $key ]->gross_revenue    += (float) $row->gross_revenue;
            $merged[ $key ]->realized_revenue += (float) $row->realized_revenue;
        }

        usort(
            $merged,
            static function ( $a, $b ) {
                return $b->orders_received <=> $a->orders_received;
            }
        );

        return $merged;
    }

    public static function is_hpos_active(): bool {
        if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
            return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }
        return false;
    }

    public function query_order_metrics( string $start_gmt, string $end_gmt ): array {
        global $wpdb;

        if ( self::is_hpos_active() ) {
            $table = $wpdb->prefix . 'wc_orders';
            $adv   = self::advance_paid_sql( true );
            $sql = $wpdb->prepare(
                "SELECT
                    COUNT(o.id) AS total_orders,
                    COALESCE(SUM(( o.total_amount + COALESCE( adv.paid, 0 ) )), 0) AS gross_sales,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-completed', 'completed', 'wc-delivered', 'delivered') THEN 1 ELSE 0 END), 0) AS realized_orders,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-completed', 'completed', 'wc-delivered', 'delivered') THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-processing', 'processing', 'wc-on-hold', 'on-hold') THEN 1 ELSE 0 END), 0) AS pipeline_orders,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-processing', 'processing', 'wc-on-hold', 'on-hold') THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS pipeline_revenue,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-cancelled', 'cancelled', 'wc-failed', 'failed') THEN 1 ELSE 0 END), 0) AS lost_orders,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-cancelled', 'cancelled', 'wc-failed', 'failed') THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS lost_revenue,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-refunded', 'refunded') THEN 1 ELSE 0 END), 0) AS refunded_orders,
                    COALESCE(SUM(CASE WHEN o.status IN ('wc-refunded', 'refunded') THEN ( o.total_amount + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS refunded_revenue
                FROM {$table} o
                LEFT JOIN {$adv} adv ON ( adv.pid = o.id )
                WHERE o.type = 'shop_order'
                  AND o.parent_order_id = 0
                  AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s",
                $start_gmt,
                $end_gmt
            );
        } else {
            $adv = self::advance_paid_sql( false );
            $sql = $wpdb->prepare(
                "SELECT
                    COUNT(p.ID) AS total_orders,
                    COALESCE(SUM(( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) )), 0) AS gross_sales,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-completed', 'completed', 'wc-delivered', 'delivered') THEN 1 ELSE 0 END), 0) AS realized_orders,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-completed', 'completed', 'wc-delivered', 'delivered') THEN ( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS realized_revenue,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-processing', 'processing', 'wc-on-hold', 'on-hold') THEN 1 ELSE 0 END), 0) AS pipeline_orders,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-processing', 'processing', 'wc-on-hold', 'on-hold') THEN ( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS pipeline_revenue,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-cancelled', 'cancelled', 'wc-failed', 'failed') THEN 1 ELSE 0 END), 0) AS lost_orders,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-cancelled', 'cancelled', 'wc-failed', 'failed') THEN ( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS lost_revenue,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-refunded', 'refunded') THEN 1 ELSE 0 END), 0) AS refunded_orders,
                    COALESCE(SUM(CASE WHEN p.post_status IN ('wc-refunded', 'refunded') THEN ( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) ) ELSE 0 END), 0) AS refunded_revenue
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} m ON (p.ID = m.post_id AND m.meta_key = '_order_total')
                LEFT JOIN {$adv} adv ON ( adv.pid = p.ID )
                WHERE p.post_type = 'shop_order'
                  AND p.post_parent = 0
                  AND p.post_status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s",
                $start_gmt,
                $end_gmt
            );
        }

        $row = $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is the result of $wpdb->prepare() above.

        return array(
            'total_orders'     => $row ? (int) $row->total_orders : 0,
            'gross_sales'      => $row ? (float) $row->gross_sales : 0.0,
            'realized_orders'  => $row ? (int) $row->realized_orders : 0,
            'realized_revenue' => $row ? (float) $row->realized_revenue : 0.0,
            'pipeline_orders'  => $row ? (int) $row->pipeline_orders : 0,
            'pipeline_revenue' => $row ? (float) $row->pipeline_revenue : 0.0,
            'lost_orders'      => $row ? (int) $row->lost_orders : 0,
            'lost_revenue'     => $row ? (float) $row->lost_revenue : 0.0,
            'refunded_orders'  => $row ? (int) $row->refunded_orders : 0,
            'refunded_revenue' => $row ? (float) $row->refunded_revenue : 0.0,
        );
    }

    public function query_order_statuses( string $start_gmt, string $end_gmt ): array {
        global $wpdb;

        if ( self::is_hpos_active() ) {
            $table = $wpdb->prefix . 'wc_orders';
            $adv   = self::advance_paid_sql( true );
            $sql = $wpdb->prepare(
                "SELECT o.status AS status, COUNT(*) AS count, COALESCE(SUM(( o.total_amount + COALESCE( adv.paid, 0 ) )), 0) AS total_amount
                FROM {$table} o
                LEFT JOIN {$adv} adv ON ( adv.pid = o.id )
                WHERE o.type = 'shop_order'
                  AND o.parent_order_id = 0
                  AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s
                GROUP BY o.status
                ORDER BY count DESC",
                $start_gmt,
                $end_gmt
            );
        } else {
            $adv = self::advance_paid_sql( false );
            $sql = $wpdb->prepare(
                "SELECT p.post_status AS status, COUNT(*) AS count, COALESCE(SUM(( CAST(m.meta_value AS DECIMAL(12,2)) + COALESCE( adv.paid, 0 ) )), 0) AS total_amount
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} m ON (p.ID = m.post_id AND m.meta_key = '_order_total')
                LEFT JOIN {$adv} adv ON ( adv.pid = p.ID )
                WHERE p.post_type = 'shop_order'
                  AND p.post_parent = 0
                  AND p.post_status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' )
                  AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s
                GROUP BY p.post_status
                ORDER BY count DESC",
                $start_gmt,
                $end_gmt
            );
        }

        $results = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is the result of $wpdb->prepare() above.
        return is_array( $results ) ? $results : array();
    }

    public function query_top_products( string $start_gmt, string $end_gmt, int $limit = 5 ): array {
        global $wpdb;
        $items_table = $wpdb->prefix . 'woocommerce_order_items';
        $meta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';

        if ( self::is_hpos_active() ) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $sql = $wpdb->prepare(
                "SELECT i.order_item_name AS product_name,
                        SUM(CAST(m_qty.meta_value AS UNSIGNED)) AS total_qty,
                        SUM(CAST(m_tot.meta_value AS DECIMAL(12,2))) AS total_revenue
                FROM {$items_table} i
                INNER JOIN {$orders_table} o ON i.order_id = o.id
                INNER JOIN {$meta_table} m_qty ON (i.order_item_id = m_qty.order_item_id AND m_qty.meta_key = '_qty')
                INNER JOIN {$meta_table} m_tot ON (i.order_item_id = m_tot.order_item_id AND m_tot.meta_key = '_line_total')
                WHERE o.type = 'shop_order'
                  AND o.parent_order_id = 0
                  AND o.status IN ('wc-completed', 'completed', 'wc-processing', 'processing', 'wc-on-hold', 'on-hold', 'wc-delivered', 'delivered')
                  AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s
                  AND i.order_item_type = 'line_item'
                GROUP BY i.order_item_name
                ORDER BY total_revenue DESC
                LIMIT %d",
                $start_gmt,
                $end_gmt,
                $limit
            );
        } else {
            $sql = $wpdb->prepare(
                "SELECT i.order_item_name AS product_name,
                        SUM(CAST(m_qty.meta_value AS UNSIGNED)) AS total_qty,
                        SUM(CAST(m_tot.meta_value AS DECIMAL(12,2))) AS total_revenue
                FROM {$items_table} i
                INNER JOIN {$wpdb->posts} p ON i.order_id = p.ID
                INNER JOIN {$meta_table} m_qty ON (i.order_item_id = m_qty.order_item_id AND m_qty.meta_key = '_qty')
                INNER JOIN {$meta_table} m_tot ON (i.order_item_id = m_tot.order_item_id AND m_tot.meta_key = '_line_total')
                WHERE p.post_type = 'shop_order'
                  AND p.post_parent = 0
                  AND p.post_status IN ('wc-completed', 'completed', 'wc-processing', 'processing', 'wc-on-hold', 'on-hold', 'wc-delivered', 'delivered')
                  AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s
                  AND i.order_item_type = 'line_item'
                GROUP BY i.order_item_name
                ORDER BY total_revenue DESC
                LIMIT %d",
                $start_gmt,
                $end_gmt,
                $limit
            );
        }

        $results = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is the result of $wpdb->prepare() above.
        return is_array( $results ) ? $results : array();
    }

    public function get_period_date_range( string $period ): array {
        $tz  = wp_timezone();
        $now = new DateTime( 'now', clone $tz );
        $utc = new DateTimeZone( 'UTC' );

        switch ( $period ) {
            case 'today':
                $start = clone $now;
                $start->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->setTime( 23, 59, 59 );
                /* translators: %s: date */
                $label = sprintf( __( 'Today: %s', 'dango-system-utilities' ), $start->format( 'M j, Y' ) );
                break;

            case 'yesterday':
                $start = clone $now;
                $start->modify( '-1 day' )->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->modify( '-1 day' )->setTime( 23, 59, 59 );
                /* translators: %s: date */
                $label = sprintf( __( 'Yesterday: %s', 'dango-system-utilities' ), $start->format( 'M j, Y' ) );
                break;

            case '7d':
                $start = clone $now;
                $start->modify( '-6 days' )->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->setTime( 23, 59, 59 );
                $label = sprintf( '%s – %s', $start->format( 'M j' ), $end->format( 'M j, Y' ) );
                break;

            case 'mtd':
                $day_of_month = (int) $now->format( 'j' );
                $start = clone $now;
                $start->modify( 'first day of this month' )->setTime( 0, 0, 0 );
                if ( $day_of_month > 1 ) {
                    $end = clone $now;
                    $end->modify( '-1 day' )->setTime( 23, 59, 59 );
                    $label = sprintf( '%s – %s (%s)', $start->format( 'M 1' ), $end->format( 'M j, Y' ), __( 'Month-to-Date', 'dango-system-utilities' ) );
                } else {
                    $end = clone $now;
                    $end->setTime( 23, 59, 59 );
                    $label = sprintf( '%s (%s)', $start->format( 'M j, Y' ), __( 'Month-to-Date', 'dango-system-utilities' ) );
                }
                break;

            case 'this_month':
                $start = clone $now;
                $start->modify( 'first day of this month' )->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->setTime( 23, 59, 59 );
                $label = sprintf( '%s – %s (%s)', $start->format( 'M 1' ), $end->format( 'M j, Y' ), __( 'This Month', 'dango-system-utilities' ) );
                break;

            case 'last_month':
                $start = clone $now;
                $start->modify( 'first day of last month' )->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->modify( 'last day of last month' )->setTime( 23, 59, 59 );
                $label = sprintf( '%s – %s (%s)', $start->format( 'M j' ), $end->format( 'M j, Y' ), $start->format( 'F Y' ) );
                break;

            case 'last_3_months':
                // Complete 3 full calendar months prior to current month
                // E.g. If current month is August: May 1 00:00:00 to July 31 23:59:59
                $start = clone $now;
                $start->modify( 'first day of this month' )->modify( '-3 month' )->setTime( 0, 0, 0 );
                $end = clone $now;
                $end->modify( 'last day of last month' )->setTime( 23, 59, 59 );

                $m1 = clone $start;
                $m2 = clone $start; $m2->modify( '+1 month' );
                $m3 = clone $start; $m3->modify( '+2 month' );
                $months_str = sprintf( '%s, %s, %s', $m1->format( 'M' ), $m2->format( 'M' ), $m3->format( 'M' ) );

                $label = sprintf( '%s – %s (%s)', $start->format( 'M j' ), $end->format( 'M j, Y' ), $months_str );
                break;

            case 'all':
            default:
                $start = new DateTime( '2000-01-01 00:00:00', new DateTimeZone( 'UTC' ) );
                $end = clone $now;
                $end->setTime( 23, 59, 59 );
                $label = __( 'Lifetime / All Recorded Orders', 'dango-system-utilities' );
                break;
        }

        $start_gmt_dt = clone $start;
        $start_gmt_dt->setTimezone( $utc );
        $end_gmt_dt = clone $end;
        $end_gmt_dt->setTimezone( $utc );

        return array(
            'start_gmt' => $start_gmt_dt->format( 'Y-m-d H:i:s' ),
            'end_gmt'   => $end_gmt_dt->format( 'Y-m-d H:i:s' ),
            'label'     => $label,
        );
    }

    public function format_currency( float $amount ): string {
        if ( function_exists( 'wc_price' ) ) {
            return wc_price( $amount );
        }
        return '$' . number_format_i18n( $amount, 2 );
    }
}
