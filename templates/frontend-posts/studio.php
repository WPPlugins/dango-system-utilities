<?php
/**
 * The writer's studio: their articles, or the form.
 *
 * Override: copy to {theme}/dango-system-utilities/frontend-posts/studio.php.
 *
 * @var Dango_Utilities_Frontend_Posts $fp
 * @var array                          $vars { view: list|form, post: WP_Post|null }
 */

defined( 'ABSPATH' ) || exit;

$dango_fp_saved = isset( $_GET['dfp_saved'] ) ? sanitize_key( wp_unslash( $_GET['dfp_saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
$dango_fp_notes = array(
    'draft'   => __( 'Saved as a draft. Only you can see it.', 'dango-system-utilities' ),
    'pending' => __( 'Thank you! Your article is waiting for review. You will get an email when it is published.', 'dango-system-utilities' ),
    'publish' => __( 'Published. Your article is live.', 'dango-system-utilities' ),
);
?>
<div class="dfp-wrapper" id="dfp-studio">
    <?php if ( isset( $dango_fp_notes[ $dango_fp_saved ] ) && 'list' === $vars['view'] ) : ?>
        <div class="dfp-alert dfp-alert-success" role="status"><?php echo esc_html( $dango_fp_notes[ $dango_fp_saved ] ); ?></div>
    <?php endif; ?>
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their output.
    echo 'form' === $vars['view'] ? $fp->template( 'form', array( 'post' => $vars['post'] ) ) : $fp->template( 'list', array() );
    ?>
</div>
