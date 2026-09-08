<?php

defined( 'ABSPATH' ) || exit;

final class Dango_Utilities_Assets {
    public function register(): void {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
    }

    public function enqueue_admin( string $hook ): void {
        // Read-only check of the current admin screen to decide whether to enqueue
        // our assets; no state change, so no nonce applies.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        // The settings screen plus its report sub-pages, all of which share the
        // same admin stylesheet and behaviours.
        if ( 'dango-utilities' !== $page && 0 !== strpos( $page, 'dango-utilities-' ) ) {
            return;
        }

        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_style( 'dango-utilities-admin', DANGO_UTILITIES_URL . 'assets/admin.css', array(), DANGO_UTILITIES_VERSION );
        wp_enqueue_style( 'dango-utilities-pro-admin', DANGO_UTILITIES_URL . 'assets/pro-admin.css', array( 'dango-utilities-admin' ), DANGO_UTILITIES_VERSION );
        wp_enqueue_script( 'dango-utilities-admin', DANGO_UTILITIES_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), DANGO_UTILITIES_VERSION, true );
    }
}
