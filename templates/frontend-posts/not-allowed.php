<?php
/**
 * Shown to a signed-in user who is not a writer (or cannot open an article).
 *
 * @var Dango_Utilities_Frontend_Posts $fp
 * @var array                          $vars { message?: string }
 */

defined( 'ABSPATH' ) || exit;

$dango_fp_message = $vars['message'] ?? __( 'Writing articles here is by invitation. If you would like to write for us, please get in touch and we will set you up.', 'dango-system-utilities' );
?>
<div class="dfp-wrapper">
    <div class="dfp-guest-card">
        <p class="dfp-guest-desc"><?php echo esc_html( $dango_fp_message ); ?></p>
        <?php if ( isset( $vars['message'] ) ) : ?>
            <div class="dfp-guest-actions"><a class="dfp-btn dfp-btn-outline" href="<?php echo esc_url( $fp->studio_url() ); ?>"><?php esc_html_e( 'Back to my articles', 'dango-system-utilities' ); ?></a></div>
        <?php endif; ?>
    </div>
</div>
