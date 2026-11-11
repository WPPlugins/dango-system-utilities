<?php
/**
 * Shown to visitors who are not signed in.
 *
 * @var Dango_Utilities_Frontend_Posts $fp
 */

defined( 'ABSPATH' ) || exit;

// WoodMart opens its own sign-in panel for links with this class when the
// header has one; without the panel the link simply goes to the account page.
$dango_fp_class = 'dfp-btn dfp-btn-primary' . ( function_exists( 'woodmart_get_opt' ) ? ' login-side-opener' : '' );
?>
<div class="dfp-wrapper">
    <div class="dfp-guest-card">
        <div class="dfp-guest-icon" aria-hidden="true">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
        </div>
        <h2 class="dfp-guest-title"><?php esc_html_e( 'Write for us', 'dango-system-utilities' ); ?></h2>
        <p class="dfp-guest-desc"><?php esc_html_e( 'Sign in to write articles and see the ones you have already sent.', 'dango-system-utilities' ); ?></p>
        <div class="dfp-guest-actions">
            <a href="<?php echo esc_url( $fp->login_url() ); ?>" class="<?php echo esc_attr( $dango_fp_class ); ?>"><?php esc_html_e( 'Sign in', 'dango-system-utilities' ); ?></a>
        </div>
    </div>
</div>
