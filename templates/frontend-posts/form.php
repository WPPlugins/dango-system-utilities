<?php
/**
 * The article form (new or edit).
 *
 * Override: copy to {theme}/dango-system-utilities/frontend-posts/form.php.
 *
 * @var Dango_Utilities_Frontend_Posts $fp
 * @var array                          $vars { post: WP_Post|null }
 */

defined( 'ABSPATH' ) || exit;

$dango_fp_post    = $vars['post'] ?? null;
$dango_fp_edit    = $dango_fp_post instanceof WP_Post;
$dango_fp_live    = $dango_fp_edit && 'publish' === $dango_fp_post->post_status;
$dango_fp_image   = $dango_fp_edit ? (int) get_post_thumbnail_id( $dango_fp_post ) : 0;
$dango_fp_img_url = $dango_fp_image ? wp_get_attachment_image_url( $dango_fp_image, 'medium_large' ) : '';
$dango_fp_rule    = (string) $fp->opt( 'featured_image' );
$dango_fp_cats_on = (string) $fp->opt( 'categories' );
$dango_fp_tags_on = (string) $fp->opt( 'tags' );
$dango_fp_chosen  = $dango_fp_edit ? wp_get_post_categories( $dango_fp_post->ID ) : array();
$dango_fp_tags    = $dango_fp_edit ? implode( ', ', wp_list_pluck( wp_get_post_tags( $dango_fp_post->ID ), 'name' ) ) : '';
$dango_fp_trusted = current_user_can( 'publish_posts' ) && current_user_can( 'edit_others_posts' );
$dango_fp_review  = ! $dango_fp_trusted && ( $dango_fp_live ? 'live' !== $fp->opt( 'edit_published' ) : 'publish' !== $fp->opt( 'new_status' ) );

if ( $dango_fp_live ) {
    $dango_fp_submit = $dango_fp_review ? __( 'Send changes for review', 'dango-system-utilities' ) : __( 'Update article', 'dango-system-utilities' );
} else {
    $dango_fp_submit = $dango_fp_review ? __( 'Send for review', 'dango-system-utilities' ) : __( 'Publish', 'dango-system-utilities' );
}
?>
<div class="dfp-form-header">
    <div>
        <h2 class="dfp-title"><?php echo $dango_fp_edit ? esc_html__( 'Edit article', 'dango-system-utilities' ) : esc_html__( 'Write an article', 'dango-system-utilities' ); ?></h2>
        <p class="dfp-subtitle">
            <?php
            if ( $dango_fp_live && $dango_fp_review ) {
                esc_html_e( 'This article is live. If you send changes, it is hidden from the site until they are approved.', 'dango-system-utilities' );
            } elseif ( $dango_fp_review ) {
                esc_html_e( 'When you send it, our team reads it before it is published. You can save a draft and finish later.', 'dango-system-utilities' );
            } else {
                esc_html_e( 'Your article is published as soon as you press Publish.', 'dango-system-utilities' );
            }
            ?>
        </p>
    </div>
    <a class="dfp-btn dfp-btn-ghost dfp-btn-sm dfp-back" href="<?php echo esc_url( $fp->studio_url() ); ?>">&larr; <?php esc_html_e( 'My articles', 'dango-system-utilities' ); ?></a>
</div>

<div class="dfp-alert" id="dfp-form-alert" role="alert" hidden></div>

<form id="dfp-form" class="dfp-form" method="post" novalidate data-required-image="<?php echo 'required' === $dango_fp_rule ? '1' : '0'; ?>">
    <input type="hidden" name="article" value="<?php echo esc_attr( (string) ( $dango_fp_edit ? $dango_fp_post->ID : 0 ) ); ?>">
    <input type="hidden" name="intent" value="submit">
    <input type="hidden" name="image" id="dfp-image" value="<?php echo esc_attr( (string) $dango_fp_image ); ?>">
    <input type="hidden" name="image_remove" id="dfp-image-remove" value="">
    <div class="dfp-hp" aria-hidden="true">
        <label for="dfp-hp-field"><?php esc_html_e( 'Leave this empty', 'dango-system-utilities' ); ?></label>
        <input type="text" id="dfp-hp-field" name="<?php echo esc_attr( Dango_Utilities_Frontend_Posts::HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off">
    </div>

    <div class="dfp-form-group">
        <label for="dfp-title" class="dfp-label"><?php esc_html_e( 'Title', 'dango-system-utilities' ); ?> <span class="dfp-required" aria-hidden="true">*</span></label>
        <input type="text" name="title" id="dfp-title" class="dfp-input dfp-input-title" maxlength="200" required value="<?php echo esc_attr( $dango_fp_edit ? $dango_fp_post->post_title : '' ); ?>" placeholder="<?php esc_attr_e( 'A clear title readers will click', 'dango-system-utilities' ); ?>">
    </div>

    <?php if ( 'off' !== $dango_fp_rule ) : ?>
        <div class="dfp-form-group">
            <span class="dfp-label" id="dfp-cover-label"><?php esc_html_e( 'Cover image', 'dango-system-utilities' ); ?>
                <?php if ( 'required' === $dango_fp_rule ) : ?>
                    <span class="dfp-required" aria-hidden="true">*</span>
                <?php else : ?>
                    <span class="dfp-optional"><?php esc_html_e( '(optional)', 'dango-system-utilities' ); ?></span>
                <?php endif; ?>
            </span>
            <div class="dfp-dropzone<?php echo $dango_fp_img_url ? ' dfp-has-image' : ''; ?>" id="dfp-dropzone">
                <input type="file" id="dfp-file" class="dfp-file-input" accept="image/jpeg,image/png,image/webp,image/gif" aria-labelledby="dfp-cover-label">
                <label for="dfp-file" class="dfp-dropzone-prompt">
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
                    <span><strong><?php esc_html_e( 'Choose an image', 'dango-system-utilities' ); ?></strong> <?php esc_html_e( 'or drop it here', 'dango-system-utilities' ); ?></span>
                    <span class="dfp-dropzone-hint">
                        <?php
                        /* translators: %s: size in MB */
                        echo esc_html( sprintf( __( 'JPG, PNG, WEBP or GIF, up to %s MB', 'dango-system-utilities' ), number_format_i18n( $fp->max_upload_mb(), 1 ) ) );
                        ?>
                    </span>
                </label>
                <div class="dfp-image-preview-box">
                    <img id="dfp-preview" src="<?php echo esc_url( (string) $dango_fp_img_url ); ?>" alt="">
                    <div class="dfp-image-progress" hidden><span></span></div>
                    <div class="dfp-image-preview-overlay">
                        <label for="dfp-file" class="dfp-btn dfp-btn-sm dfp-btn-light"><?php esc_html_e( 'Change', 'dango-system-utilities' ); ?></label>
                        <button type="button" class="dfp-btn dfp-btn-sm dfp-btn-danger" id="dfp-image-clear"><?php esc_html_e( 'Remove', 'dango-system-utilities' ); ?></button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="dfp-form-group">
        <label for="dfp_content" class="dfp-label"><?php esc_html_e( 'Your article', 'dango-system-utilities' ); ?> <span class="dfp-required" aria-hidden="true">*</span></label>
        <div class="dfp-editor-container">
            <?php
            wp_editor(
                $dango_fp_edit ? $dango_fp_post->post_content : '',
                'dfp_content',
                array(
                    'textarea_name' => 'content',
                    'textarea_rows' => 16,
                    'media_buttons' => false,
                    'quicktags'     => false,
                    'tinymce'       => array(
                        'toolbar1' => 'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo',
                        'toolbar2' => '',
                        'block_formats' => 'Paragraph=p;Heading=h2;Subheading=h3',
                    ),
                )
            );
            ?>
        </div>
    </div>

    <?php
    $dango_fp_cat_list = 'off' !== $dango_fp_cats_on ? $fp->category_choices() : array();
    if ( $dango_fp_cat_list || 'off' !== $dango_fp_tags_on ) :
        ?>
        <div class="dfp-form-row">
            <?php if ( $dango_fp_cat_list ) : ?>
                <div class="dfp-form-group dfp-form-col">
                    <input type="hidden" name="cats_sent" value="1">
                    <?php if ( 'single' === $dango_fp_cats_on ) : ?>
                        <label for="dfp-cat" class="dfp-label"><?php esc_html_e( 'Category', 'dango-system-utilities' ); ?></label>
                        <select name="cats[]" id="dfp-cat" class="dfp-select">
                            <option value=""><?php esc_html_e( 'Choose a category', 'dango-system-utilities' ); ?></option>
                            <?php foreach ( $dango_fp_cat_list as $dango_fp_cat ) : ?>
                                <option value="<?php echo esc_attr( (string) $dango_fp_cat->term_id ); ?>" <?php selected( in_array( (int) $dango_fp_cat->term_id, $dango_fp_chosen, true ) ); ?>><?php echo esc_html( $dango_fp_cat->name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <span class="dfp-label"><?php esc_html_e( 'Categories', 'dango-system-utilities' ); ?></span>
                        <div class="dfp-categories-checkbox-list">
                            <?php foreach ( $dango_fp_cat_list as $dango_fp_cat ) : ?>
                                <label class="dfp-checkbox-label"><input type="checkbox" name="cats[]" value="<?php echo esc_attr( (string) $dango_fp_cat->term_id ); ?>" <?php checked( in_array( (int) $dango_fp_cat->term_id, $dango_fp_chosen, true ) ); ?>> <?php echo esc_html( $dango_fp_cat->name ); ?></label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ( 'off' !== $dango_fp_tags_on ) : ?>
                <div class="dfp-form-group dfp-form-col">
                    <label for="dfp-tag-input" class="dfp-label"><?php esc_html_e( 'Tags', 'dango-system-utilities' ); ?> <span class="dfp-optional"><?php esc_html_e( '(up to 5)', 'dango-system-utilities' ); ?></span></label>
                    <input type="hidden" name="tags" id="dfp-tags" value="<?php echo esc_attr( $dango_fp_tags ); ?>">
                    <div class="dfp-tags-widget">
                        <span class="dfp-tags-pills" id="dfp-tag-pills"></span>
                        <input type="text" id="dfp-tag-input" class="dfp-tags-input" maxlength="30" placeholder="<?php esc_attr_e( 'Type a tag and press Enter', 'dango-system-utilities' ); ?>">
                    </div>
                    <?php if ( 'existing' === $dango_fp_tags_on && ! $dango_fp_trusted ) : ?>
                        <span class="dfp-field-hint"><?php esc_html_e( 'Only tags already used on this site are kept.', 'dango-system-utilities' ); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ( $fp->opt( 'excerpt' ) ) : ?>
        <div class="dfp-form-group">
            <label for="dfp-excerpt" class="dfp-label"><?php esc_html_e( 'Short summary', 'dango-system-utilities' ); ?> <span class="dfp-optional"><?php esc_html_e( '(optional)', 'dango-system-utilities' ); ?></span></label>
            <textarea name="excerpt" id="dfp-excerpt" class="dfp-textarea" rows="3" maxlength="400" placeholder="<?php esc_attr_e( 'One or two sentences shown on the blog page', 'dango-system-utilities' ); ?>"><?php echo esc_textarea( $dango_fp_edit ? $dango_fp_post->post_excerpt : '' ); ?></textarea>
        </div>
    <?php endif; ?>

    <div class="dfp-form-footer">
        <button type="submit" class="dfp-btn dfp-btn-primary dfp-btn-lg" data-intent="submit"><?php echo esc_html( $dango_fp_submit ); ?></button>
        <?php if ( ! $dango_fp_live ) : ?>
            <button type="submit" class="dfp-btn dfp-btn-secondary dfp-btn-lg" data-intent="draft"><?php esc_html_e( 'Save draft', 'dango-system-utilities' ); ?></button>
        <?php endif; ?>
        <a class="dfp-btn dfp-btn-ghost dfp-back" href="<?php echo esc_url( $fp->studio_url() ); ?>"><?php esc_html_e( 'Cancel', 'dango-system-utilities' ); ?></a>
    </div>
</form>
