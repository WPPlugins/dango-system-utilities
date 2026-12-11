<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_WooCommerce {
    private $settings;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );

        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        if ( $this->settings->get( 'woocommerce', 'password_strength_enabled', false ) ) {
            add_filter( 'woocommerce_min_password_strength', array( $this, 'password_strength' ), 30 );
            add_filter( 'password_hint', array( $this, 'password_hint' ) );
            add_action( 'wp_enqueue_scripts', array( $this, 'password_labels' ), 99 );
            add_action( 'wp_enqueue_scripts', array( $this, 'password_css' ), 99 );

            if ( $this->has_password_rules() ) {
                add_action( 'woocommerce_register_post', array( $this, 'validate_password_rules_register' ), 10, 3 );
                add_action( 'woocommerce_save_account_details_errors', array( $this, 'validate_password_rules_account' ), 10, 2 );
            }
        }

        if ( $this->settings->get( 'woocommerce', 'terms_checked_enabled', false ) ) {
            add_filter( 'woocommerce_terms_is_checked', '__return_true' );
            add_filter( 'woocommerce_terms_is_checked_default', '__return_true' );
        }

        if ( $this->settings->get( 'woocommerce', 'trashed_order_alerts', false ) ) {
            // Two routes into the bin: wp_trash_post() on stores that keep orders
            // as posts, and the order data store on HPOS stores, which never
            // touches wp_posts and so never fires transition_post_status.
            add_action( 'transition_post_status', array( $this, 'trashed_order_alert' ), 10, 3 );
            add_action( 'woocommerce_trash_order', array( $this, 'trashed_order_alert_hpos' ) );
        }

        if ( $this->settings->get( 'woocommerce', 'order_customer_link', true ) ) {
            add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_customer_link_column' ), 20 );
            add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_customer_link_column' ), 10, 2 );
            add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_customer_link_column' ), 20 );
            add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_customer_link_column' ), 10, 2 );
            add_filter( 'woocommerce_order_received_verify_known_shoppers', array( $this, 'let_staff_view_order_page' ) );
        }

        if ( $this->settings->get( 'woocommerce', 'shipping_enabled', false ) ) {
            add_filter( 'woocommerce_package_rates', array( $this, 'weight_based_shipping' ), 20, 2 );
        }

        if ( $this->settings->get( 'woocommerce', 'empty_cart_button', false ) ) {
            add_action( 'woocommerce_cart_actions', array( $this, 'add_empty_cart_button' ) );
            add_action( 'init', array( $this, 'process_empty_cart' ) );
        }

        if ( $this->settings->get( 'woocommerce', 'auto_update_cart', false ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'auto_update_cart_script' ), 99 );
        }

        if ( $this->settings->get( 'woocommerce', 'remove_added_to_cart', false ) ) {
            add_filter( 'wc_add_to_cart_message_html', '__return_false' );
        }

        if ( $this->settings->get( 'woocommerce', 'autocomplete_virtual', false ) ) {
            add_action( 'woocommerce_order_status_processing', array( $this, 'autocomplete_virtual_orders' ), 10, 2 );
        }

        if ( $this->settings->get( 'woocommerce', 'format_phone_checkout', false ) ) {
            add_filter( 'woocommerce_process_checkout_field_billing_phone', array( $this, 'sanitize_checkout_phone' ) );
        }
        // The length check is its own switch: it used to run only when number
        // formatting was on as well, so ticking it alone did nothing.
        if ( $this->settings->get( 'woocommerce', 'format_phone_checkout', false ) || $this->settings->get( 'woocommerce', 'phone_validation_strict', false ) ) {
            add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_phone' ) );
        }
    }

    public function render_admin(): void {
        echo '<h2>' . esc_html__( 'WooCommerce Utilities', 'dango-system-utilities' ) . '</h2>';
        if ( ! class_exists( 'WooCommerce' ) ) {
            echo '<p>' . esc_html__( 'WooCommerce is not active. WooCommerce-specific hooks are not loaded.', 'dango-system-utilities' ) . '</p>';
            return;
        }

        $w = $this->settings->section( 'woocommerce' );
        echo '<table class="widefat striped"><tbody>';
        foreach ( array(
            'password_strength_enabled' => 'Password requirements',
            'terms_checked_enabled'     => 'Terms checked by default',
            'empty_cart_button'         => 'Empty Cart Button',
            'remove_added_to_cart'      => 'Remove Added-to-Cart Notice',
            'autocomplete_virtual'      => 'Auto-complete Virtual Orders',
            'trashed_order_alerts'      => 'Trashed order alerts',
            'shipping_enabled'          => 'Weight based shipping',
        ) as $key => $label ) {
            echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( ! empty( $w[ $key ] ) ? 'Enabled' : 'Off' ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    public function declare_hpos_compatibility(): void {
        if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DANGO_UTILITIES_FILE, true );
        }
    }

    public function password_strength(): int {
        return absint( $this->settings->get( 'woocommerce', 'password_min_strength', 3 ) );
    }

    private function min_password_length(): int {
        return (int) $this->settings->get( 'woocommerce', 'password_min_length', 0 );
    }

    /**
     * Whether any custom password rule (length or character class) is active
     * and therefore needs server-side enforcement beyond the strength meter.
     */
    private function has_password_rules(): bool {
        return $this->min_password_length() > 0
            || $this->settings->get( 'woocommerce', 'password_require_uppercase', false )
            || $this->settings->get( 'woocommerce', 'password_require_lowercase', false )
            || $this->settings->get( 'woocommerce', 'password_require_number', false )
            || $this->settings->get( 'woocommerce', 'password_require_special', false );
    }

    /**
     * Validate a password against every configured rule.
     *
     * @return string[] List of human-readable error messages ( empty = valid ).
     */
    private function check_password_rules( string $password ): array {
        $errors = array();
        if ( '' === $password ) {
            return $errors; // Let WooCommerce handle the "password required" case.
        }

        $min = $this->min_password_length();
        if ( $min > 0 && strlen( $password ) < $min ) {
            /* translators: %d: minimum number of characters */
            $errors[] = sprintf( __( 'Password must be at least %d characters long.', 'dango-system-utilities' ), $min );
        }
        if ( $this->settings->get( 'woocommerce', 'password_require_uppercase', false ) && ! preg_match( '/[A-Z]/', $password ) ) {
            $errors[] = __( 'Password must include at least one uppercase letter (A–Z).', 'dango-system-utilities' );
        }
        if ( $this->settings->get( 'woocommerce', 'password_require_lowercase', false ) && ! preg_match( '/[a-z]/', $password ) ) {
            $errors[] = __( 'Password must include at least one lowercase letter (a–z).', 'dango-system-utilities' );
        }
        if ( $this->settings->get( 'woocommerce', 'password_require_number', false ) && ! preg_match( '/[0-9]/', $password ) ) {
            $errors[] = __( 'Password must include at least one number (0–9).', 'dango-system-utilities' );
        }
        if ( $this->settings->get( 'woocommerce', 'password_require_special', false ) && ! preg_match( '/[^A-Za-z0-9]/', $password ) ) {
            $errors[] = __( 'Password must include at least one special character (e.g. ! ? @ # $ %).', 'dango-system-utilities' );
        }

        return $errors;
    }

    /**
     * Enforce password rules on the My Account registration form.
     *
     * @param string   $username Submitted username.
     * @param string   $email    Submitted email.
     * @param WP_Error $errors   Error collector passed by WooCommerce.
     */
    public function validate_password_rules_register( $username, $email, $errors ): void {
        if ( ! is_wp_error( $errors ) ) {
            return;
        }
        // A password must be evaluated verbatim; sanitizing it would alter the
        // value the customer typed. It is only measured against the rules here and
        // WooCommerce owns the nonce for its own registration form.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
        foreach ( $this->check_password_rules( $password ) as $i => $message ) {
            $errors->add( 'dango_password_rule_' . $i, $message );
        }
    }

    /**
     * Enforce password rules on the My Account "edit account" form.
     *
     * @param WP_Error $errors Error collector passed by WooCommerce.
     * @param stdClass $user   User object being saved.
     */
    public function validate_password_rules_account( $errors, $user ): void {
        if ( ! is_wp_error( $errors ) || empty( $user->user_pass ) ) {
            return;
        }
        foreach ( $this->check_password_rules( (string) $user->user_pass ) as $i => $message ) {
            $errors->add( 'dango_password_rule_' . $i, $message );
        }
    }

    public function password_hint( string $hint ): string {
        if ( $this->settings->get( 'woocommerce', 'password_hide_hint', false ) ) {
            return '';
        }

        return (string) $this->settings->get( 'woocommerce', 'password_hint', $hint );
    }

    public function password_labels(): void {
        if ( ! wp_script_is( 'wc-password-strength-meter', 'enqueued' ) && ! wp_script_is( 'wc-password-strength-meter', 'registered' ) ) {
            return;
        }

        wp_localize_script(
            'wc-password-strength-meter',
            'pwsL10n',
            array(
                'empty'    => '',
                'short'   => (string) $this->settings->get( 'woocommerce', 'password_label_short', 'Short: Your password is too short.' ),
                'bad'     => (string) $this->settings->get( 'woocommerce', 'password_label_bad', 'Password Strength: Weak' ),
                'good'    => (string) $this->settings->get( 'woocommerce', 'password_label_good', 'Password Strength: OK' ),
                'strong'  => (string) $this->settings->get( 'woocommerce', 'password_label_strong', 'Password Strength: Strong' ),
                'mismatch'=> __( 'Your passwords do not match, please re-enter them.', 'dango-system-utilities' ),
            )
        );
    }

    public function password_css(): void {
        $css = '';
        if ( $this->settings->get( 'woocommerce', 'password_hide_emoticons', false ) ) {
            $css .= '.woocommerce-password-strength:after{display:none!important;}';
        }
        if ( $this->settings->get( 'woocommerce', 'password_hide_hint', false ) ) {
            $css .= '.woocommerce-password-strength{display:inline-block;float:right;width:100%;}.woocommerce-password-hint{display:none!important;}';
        }

        $short  = sanitize_hex_color( (string) $this->settings->get( 'woocommerce', 'password_color_short', '#e2401c' ) );
        $bad    = sanitize_hex_color( (string) $this->settings->get( 'woocommerce', 'password_color_bad', '#e2401c' ) );
        $good   = sanitize_hex_color( (string) $this->settings->get( 'woocommerce', 'password_color_good', '#3d9cd2' ) );
        $strong = sanitize_hex_color( (string) $this->settings->get( 'woocommerce', 'password_color_strong', '#0f834d' ) );
        $error  = sanitize_hex_color( (string) $this->settings->get( 'woocommerce', 'password_color_error', '#e2401c' ) );

        if ( $short ) {
            $css .= '.woocommerce-password-strength.short{color:' . $short . '!important;}';
        }
        if ( $bad ) {
            $css .= '.woocommerce-password-strength.bad{color:' . $bad . '!important;}';
        }
        if ( $good ) {
            $css .= '.woocommerce-password-strength.good{color:' . $good . '!important;}';
        }
        if ( $strong ) {
            $css .= '.woocommerce-password-strength.strong{color:' . $strong . '!important;}';
        }
        if ( $error ) {
            $css .= '.woocommerce-error{border-top-color:' . $error . '!important;}';
        }

        if ( $css ) {
            // $css is assembled entirely from hard-coded selectors and colour
            // values that were each passed through sanitize_hex_color() above.
            wp_register_style( 'dango-utilities-password', false, array(), DANGO_UTILITIES_VERSION );
            wp_enqueue_style( 'dango-utilities-password' );
            wp_add_inline_style( 'dango-utilities-password', wp_strip_all_tags( $css ) );
        }
    }

    public function trashed_order_alert( string $new_status, string $old_status, WP_Post $post ): void {
        if ( 'trash' !== $new_status || 'trash' === $old_status || 'shop_order' !== $post->post_type || ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $this->send_trashed_order_alert( (int) $post->ID );
    }

    public function trashed_order_alert_hpos( $order_id ): void {
        if ( function_exists( 'wc_get_order' ) ) {
            $this->send_trashed_order_alert( absint( $order_id ) );
        }
    }

    private function send_trashed_order_alert( int $order_id ): void {
        // With compatibility sync on, both routes fire for one order.
        static $sent = array();
        if ( isset( $sent[ $order_id ] ) ) {
            return;
        }
        $sent[ $order_id ] = true;

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $recipients = Dango_Utilities_Settings::sanitize_email_list( (string) $this->settings->get( 'woocommerce', 'trashed_order_recipients', get_option( 'admin_email' ) ) );
        if ( '' === $recipients ) {
            return;
        }

        $sender_name  = (string) $this->settings->get( 'woocommerce', 'trashed_order_sender_name', 'DANGO System Utilities WooCommerce Alert' );
        $sender_email = sanitize_email( (string) $this->settings->get( 'woocommerce', 'trashed_order_sender_email', get_option( 'admin_email' ) ) );
        $headers = array( 'Content-Type: text/plain; charset=UTF-8' );
        if ( is_email( $sender_email ) ) {
            $headers[] = 'From: ' . $sender_name . ' <' . $sender_email . '>';
        }

        $message = sprintf(
            "A WooCommerce order was moved to Trash.

Order ID: %d
Customer: %s
Email: %s
Total: %s
Date: %s

View Order: %s",
            $order_id,
            trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            $order->get_billing_email(),
            html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ) ),
            $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i:s' ) : '',
            $order->get_edit_order_url()
        );

        wp_mail( array_map( 'trim', explode( ',', $recipients ) ), 'WooCommerce Alert: Order #' . $order->get_order_number() . ' Moved to Trash', $message, $headers );
    }

    /**
     * A "Customer page" column in the orders list: one click opens the order
     * the way the customer sees it, instead of the edit screen.
     */
    public function add_customer_link_column( $columns ): array {
        $columns = (array) $columns;
        $out     = array();
        foreach ( $columns as $key => $label ) {
            $out[ $key ] = $label;
            if ( 'order_status' === $key ) {
                $out['dango_customer_page'] = __( 'Customer page', 'dango-system-utilities' );
            }
        }
        if ( ! isset( $out['dango_customer_page'] ) ) {
            $out['dango_customer_page'] = __( 'Customer page', 'dango-system-utilities' );
        }
        return $out;
    }

    /**
     * @param string       $column
     * @param int|WC_Order $order  Post ID on the legacy screen, the order on HPOS.
     */
    public function render_customer_link_column( $column, $order ): void {
        if ( 'dango_customer_page' !== $column ) {
            return;
        }
        $order = is_object( $order ) ? $order : wc_get_order( absint( $order ) );
        if ( ! $order || ! is_callable( array( $order, 'get_checkout_order_received_url' ) ) ) {
            return;
        }
        printf(
            '<a href="%1$s" target="_blank" rel="noopener" title="%2$s">%3$s <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;" aria-hidden="true"></span><span class="screen-reader-text">%4$s</span></a>',
            esc_url( $order->get_checkout_order_received_url() ),
            esc_attr__( 'Open the order as the customer sees it, in a new tab', 'dango-system-utilities' ),
            esc_html__( 'View', 'dango-system-utilities' ),
            esc_html__( '(opens in a new tab)', 'dango-system-utilities' )
        );
    }

    /**
     * WooCommerce asks anyone but the customer to log in as them before it
     * shows the order page of a registered customer. Staff who can already
     * see every order in the admin are let through; nobody else is affected.
     */
    public function let_staff_view_order_page( $verify ): bool {
        return current_user_can( 'edit_shop_orders' ) ? false : (bool) $verify;
    }

    public function weight_based_shipping( array $rates, array $package ): array {
        if ( empty( $rates ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return $rates;
        }

        // This package's own weight (a split cart has several packages), in kg
        // whatever unit the store uses: the bands are set in kilograms.
        $weight = 0.0;
        foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
            $product = $item['data'] ?? null;
            if ( $product instanceof WC_Product && ! $product->is_virtual() ) {
                $weight += (float) $product->get_weight() * (float) ( $item['quantity'] ?? 1 );
            }
        }
        if ( empty( $package['contents'] ) ) {
            $weight = (float) WC()->cart->get_cart_contents_weight();
        }
        $weight = (float) wc_get_weight( $weight, 'kg' );
        if ( $weight <= 0 ) {
            return $rates;
        }

        $cost    = $this->calculate_shipping_cost( $weight );
        $methods = array_filter( array_map( 'trim', explode( ',', (string) $this->settings->get( 'woocommerce', 'shipping_methods', 'flat_rate' ) ) ) );
        $label_prefix = trim( (string) $this->settings->get( 'woocommerce', 'shipping_currency_label', '' ) );
        if ( '' === $label_prefix ) {
            $label_prefix = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
        }

        foreach ( $rates as $rate_id => $rate ) {
            if ( in_array( $rate->method_id, $methods, true ) ) {
                $rates[ $rate_id ]->set_cost( $cost );
                // The tax worked out for the method's own price no longer fits.
                if ( wc_tax_enabled() && array_sum( (array) $rate->get_taxes() ) > 0 ) {
                    $rates[ $rate_id ]->set_taxes( WC_Tax::calc_shipping_tax( $cost, WC_Tax::get_shipping_tax_rates() ) );
                }
                /* translators: 1: weight in kg, 2: currency label, 3: delivery cost */
                $rates[ $rate_id ]->set_label( sprintf( __( 'Delivery (%1$skg): %2$s %3$s', 'dango-system-utilities' ), number_format_i18n( $weight, 1 ), $label_prefix, number_format_i18n( $cost ) ) );
            }
        }

        return $rates;
    }

    /**
     * Resolve a cart weight to a shipping cost using the configured weight bands.
     * The cost of the first band whose "max" the weight does not exceed is used.
     * Weight above the heaviest band adds shipping_extra_per_kg per whole extra kg.
     * Falls back to the legacy half-kg/one-kg fields if no bands are configured.
     */
    private function calculate_shipping_cost( float $weight ): float {
        $bands = $this->settings->get( 'woocommerce', 'shipping_bands', array() );

        if ( ! is_array( $bands ) || empty( $bands ) ) {
            $half = (float) $this->settings->get( 'woocommerce', 'shipping_base_half_kg', 250 );
            $one  = (float) $this->settings->get( 'woocommerce', 'shipping_base_one_kg', 400 );
            $bands = array(
                array( 'max' => 0.5, 'cost' => $half ),
                array( 'max' => 1.0, 'cost' => $one ),
            );
        }

        usort( $bands, static function ( $a, $b ) {
            return ( (float) ( $a['max'] ?? 0 ) ) <=> ( (float) ( $b['max'] ?? 0 ) );
        } );

        foreach ( $bands as $band ) {
            if ( $weight <= (float) ( $band['max'] ?? 0 ) ) {
                return (float) ( $band['cost'] ?? 0 );
            }
        }

        $top   = end( $bands );
        $extra = (float) $this->settings->get( 'woocommerce', 'shipping_extra_per_kg', 200 );

        return (float) ( $top['cost'] ?? 0 ) + ( ceil( $weight - (float) ( $top['max'] ?? 0 ) ) * $extra );
    }

    public function add_empty_cart_button(): void {
        wp_nonce_field( 'dango_utilities_empty_cart', 'dango_utilities_empty_cart_nonce' );
        echo '<button type="submit" class="button" name="dango_empty_cart" value="1">' . esc_html__( 'Empty Cart', 'dango-system-utilities' ) . '</button>';
    }

    public function process_empty_cart(): void {
        if ( isset( $_POST['dango_empty_cart'] ) && function_exists( 'WC' ) && WC()->cart ) {
            if ( empty( $_POST['dango_utilities_empty_cart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dango_utilities_empty_cart_nonce'] ) ), 'dango_utilities_empty_cart' ) ) {
                return;
            }
            WC()->cart->empty_cart();
            wc_add_notice( __( 'Cart emptied.', 'dango-system-utilities' ), 'notice' );
        }
    }

    public function autocomplete_virtual_orders( $order_id, $order ): void {
        if ( ! $order ) {
            return;
        }

        $items = $order->get_items();
        if ( empty( $items ) ) {
            return;
        }

        $all_virtual = true;
        foreach ( $items as $item ) {
            if ( $item->is_type( 'line_item' ) ) {
                $product = $item->get_product();
                if ( ! $product || ( ! $product->is_virtual() && ! $product->is_downloadable() ) ) {
                    $all_virtual = false;
                    break;
                }
            }
        }

        if ( $all_virtual ) {
            $order->update_status( 'completed', __( 'Order auto-completed by System Utilities (all items are virtual/downloadable).', 'dango-system-utilities' ) );
        }
    }

    /**
     * Normalize and clean international phone number on checkout submission.
     * Strips invalid punctuation while preserving international + dial prefix.
     */
    public function sanitize_checkout_phone( $phone ): string {
        $phone = trim( (string) $phone );
        if ( '' === $phone ) {
            return '';
        }
        // Normalize leading 00 to +
        if ( 0 === strpos( $phone, '00' ) ) {
            $phone = '+' . substr( $phone, 2 );
        }
        $has_plus = ( 0 === strpos( $phone, '+' ) );
        $digits   = preg_replace( '/\D/', '', $phone );
        return ( $has_plus ? '+' : '' ) . $digits;
    }

    /**
     * Validate checkout phone number according to international ITU-T E.164 standards (7-15 digits).
     */
    public function validate_checkout_phone(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( empty( $_POST['billing_phone'] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $raw_phone = sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) );
        $digits    = preg_replace( '/\D/', '', $raw_phone );
        $strict    = (bool) $this->settings->get( 'woocommerce', 'phone_validation_strict', false );

        if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
            wc_add_notice( __( 'Please enter a valid phone number (between 7 and 15 digits).', 'dango-system-utilities' ), 'error' );
        } elseif ( $strict && ! preg_match( '/^\+?[0-9]{7,15}$/', $this->sanitize_checkout_phone( $raw_phone ) ) ) {
            wc_add_notice( __( 'Please enter a valid phone number including country/area code.', 'dango-system-utilities' ), 'error' );
        }
    }

    /**
     * Automatically update cart totals via AJAX when quantity stepper changes.
     */
    public function auto_update_cart_script(): void {
        if ( ! function_exists( 'is_cart' ) || ! is_cart() ) {
            return;
        }
        $script = "(function($){
            var timer;
            $(document).on('change input', 'div.woocommerce form.woocommerce-cart-form input.qty', function(){
                clearTimeout(timer);
                timer = setTimeout(function(){
                    var btn = $('[name=\"update_cart\"]');
                    if (btn.length) {
                        btn.prop('disabled', false).trigger('click');
                    }
                }, 500);
            });
        })(jQuery);";

        wp_register_script( 'dango-utilities-auto-cart', false, array( 'jquery' ), DANGO_UTILITIES_VERSION, true );
        wp_enqueue_script( 'dango-utilities-auto-cart' );
        wp_add_inline_script( 'dango-utilities-auto-cart', $script );
    }
}
