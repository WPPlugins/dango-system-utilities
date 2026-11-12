<?php
/**
 * The writer's own articles.
 *
 * Override: copy to {theme}/dango-system-utilities/frontend-posts/list.php.
 *
 * @var Dango_Utilities_Frontend_Posts $fp
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
$dango_fp_me     = get_current_user_id();
$dango_fp_status = isset( $_GET['dfp_status'] ) ? sanitize_key( wp_unslash( $_GET['dfp_status'] ) ) : 'all';
$dango_fp_status = in_array( $dango_fp_status, array( 'all', 'publish', 'pending', 'draft' ), true ) ? $dango_fp_status : 'all';
$dango_fp_search = isset( $_GET['dfp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['dfp_search'] ) ) : '';
$dango_fp_paged  = isset( $_GET['dfp_page'] ) ? max( 1, absint( $_GET['dfp_page'] ) ) : 1;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$dango_fp_base   = $fp->studio_url();
$dango_fp_counts = array(
    'publish' => 0,
    'pending' => 0,
    'draft'   => 0,
);
foreach ( array_keys( $dango_fp_counts ) as $dango_fp_s ) {
    $dango_fp_counts[ $dango_fp_s ] = (int) ( new WP_Query(
        array(
            'post_type'      => 'post',
            'author'         => $dango_fp_me,
            'post_status'    => $dango_fp_s,
            'fields'         => 'ids',
            'posts_per_page' => 1,
        )
    ) )->found_posts;
}
$dango_fp_total = array_sum( $dango_fp_counts );

$dango_fp_query = new WP_Query(
    array(
        'post_type'      => 'post',
        'author'         => $dango_fp_me, // Only ever this writer's own articles.
        'post_status'    => 'all' === $dango_fp_status ? array( 'publish', 'pending', 'draft' ) : $dango_fp_status,
        's'              => $dango_fp_search,
        'posts_per_page' => 10,
        'paged'          => $dango_fp_paged,
    )
);

$dango_fp_labels = array(
    'publish' => array( __( 'Published', 'dango-system-utilities' ), 'success' ),
    'pending' => array( __( 'Waiting for review', 'dango-system-utilities' ), 'warning' ),
    'draft'   => array( __( 'Draft', 'dango-system-utilities' ), 'draft' ),
);
?>
<div class="dfp-dashboard-header">
    <div>
        <h2 class="dfp-title"><?php esc_html_e( 'My articles', 'dango-system-utilities' ); ?></h2>
        <p class="dfp-subtitle"><?php esc_html_e( 'Write a new article, finish a draft, or see where your articles stand.', 'dango-system-utilities' ); ?></p>
    </div>
    <a class="dfp-btn dfp-btn-primary" href="<?php echo esc_url( add_query_arg( 'dfp', 'new', $dango_fp_base ) ); ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <?php esc_html_e( 'Write an article', 'dango-system-utilities' ); ?>
    </a>
</div>

<div class="dfp-alert" id="dfp-list-alert" role="alert" hidden></div>

<?php if ( $dango_fp_total ) : ?>
    <div class="dfp-toolbar">
        <nav class="dfp-filter-pills" aria-label="<?php esc_attr_e( 'Filter articles', 'dango-system-utilities' ); ?>">
            <?php
            $dango_fp_pills = array( 'all' => array( __( 'All', 'dango-system-utilities' ), $dango_fp_total ) );
            foreach ( $dango_fp_labels as $dango_fp_s => $dango_fp_l ) {
                $dango_fp_pills[ $dango_fp_s ] = array( $dango_fp_l[0], $dango_fp_counts[ $dango_fp_s ] );
            }
            foreach ( $dango_fp_pills as $dango_fp_s => $dango_fp_p ) :
                $dango_fp_url = 'all' === $dango_fp_s ? $dango_fp_base : add_query_arg( 'dfp_status', $dango_fp_s, $dango_fp_base );
                ?>
                <a href="<?php echo esc_url( $dango_fp_url ); ?>" class="dfp-pill<?php echo $dango_fp_status === $dango_fp_s ? ' active' : ''; ?>"<?php echo $dango_fp_status === $dango_fp_s ? ' aria-current="page"' : ''; ?>>
                    <?php echo esc_html( $dango_fp_p[0] ); ?> <span class="dfp-pill-badge"><?php echo esc_html( number_format_i18n( $dango_fp_p[1] ) ); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <form method="get" action="<?php echo esc_url( $dango_fp_base ); ?>" class="dfp-search-box" role="search">
            <?php if ( 'all' !== $dango_fp_status ) : ?>
                <input type="hidden" name="dfp_status" value="<?php echo esc_attr( $dango_fp_status ); ?>">
            <?php endif; ?>
            <?php
            // Without pretty permalinks the page address is itself a query (?page_id=12); a GET form would drop it.
            wp_parse_str( (string) wp_parse_url( $dango_fp_base, PHP_URL_QUERY ), $dango_fp_keep );
            foreach ( $dango_fp_keep as $dango_fp_k => $dango_fp_v ) :
                if ( is_scalar( $dango_fp_v ) ) :
                    ?>
                    <input type="hidden" name="<?php echo esc_attr( (string) $dango_fp_k ); ?>" value="<?php echo esc_attr( (string) $dango_fp_v ); ?>">
                    <?php
                endif;
            endforeach;
            ?>
            <label class="screen-reader-text" for="dfp-search"><?php esc_html_e( 'Search your articles', 'dango-system-utilities' ); ?></label>
            <input type="search" id="dfp-search" name="dfp_search" value="<?php echo esc_attr( $dango_fp_search ); ?>" class="dfp-search-input" placeholder="<?php esc_attr_e( 'Search your articles…', 'dango-system-utilities' ); ?>">
        </form>
    </div>
<?php endif; ?>

<?php if ( $dango_fp_query->have_posts() ) : ?>
    <ul class="dfp-article-list">
        <?php
        while ( $dango_fp_query->have_posts() ) :
            $dango_fp_query->the_post();
            $dango_fp_post  = get_post();
            $dango_fp_label = $dango_fp_labels[ $dango_fp_post->post_status ] ?? $dango_fp_labels['draft'];
            if ( 'draft' === $dango_fp_post->post_status && get_post_meta( $dango_fp_post->ID, Dango_Utilities_Frontend_Posts::SENT_BACK, true ) ) {
                $dango_fp_label = array( __( 'Needs a few changes', 'dango-system-utilities' ), 'changes' );
            }
            $dango_fp_thumb = get_the_post_thumbnail_url( $dango_fp_post, 'thumbnail' );
            $dango_fp_cats  = get_the_category( $dango_fp_post->ID );
            ?>
            <li class="dfp-article" id="dfp-article-<?php echo esc_attr( (string) $dango_fp_post->ID ); ?>">
                <div class="dfp-article-thumb">
                    <?php if ( $dango_fp_thumb ) : ?>
                        <img src="<?php echo esc_url( $dango_fp_thumb ); ?>" alt="" loading="lazy">
                    <?php else : ?>
                        <span class="dfp-thumb-placeholder" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></span>
                    <?php endif; ?>
                </div>
                <div class="dfp-article-main">
                    <h3 class="dfp-article-title">
                        <?php if ( 'publish' === $dango_fp_post->post_status ) : ?>
                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                        <?php else : ?>
                            <?php echo esc_html( '' !== get_the_title() ? get_the_title() : __( '(no title)', 'dango-system-utilities' ) ); ?>
                        <?php endif; ?>
                    </h3>
                    <p class="dfp-article-info">
                        <span class="dfp-badge dfp-badge-<?php echo esc_attr( $dango_fp_label[1] ); ?>"><span class="dfp-badge-dot"></span><?php echo esc_html( $dango_fp_label[0] ); ?></span>
                        <span><?php echo esc_html( get_the_modified_date() ); ?></span>
                        <?php if ( $dango_fp_cats ) : ?>
                            <span><?php echo esc_html( $dango_fp_cats[0]->name ); ?></span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="dfp-action-btns">
                    <?php if ( $fp->can_edit( $dango_fp_post ) ) : ?>
                        <a class="dfp-btn dfp-btn-outline dfp-btn-sm" href="<?php echo esc_url( add_query_arg( array( 'dfp' => 'edit', 'article' => $dango_fp_post->ID ), $dango_fp_base ) ); ?>"><?php echo 'draft' === $dango_fp_post->post_status ? esc_html__( 'Continue', 'dango-system-utilities' ) : esc_html__( 'Edit', 'dango-system-utilities' ); ?></a>
                    <?php endif; ?>
                    <?php if ( $fp->can_delete( $dango_fp_post ) ) : ?>
                        <button type="button" class="dfp-icon-btn dfp-icon-btn-danger dfp-delete" data-article="<?php echo esc_attr( (string) $dango_fp_post->ID ); ?>" data-title="<?php echo esc_attr( get_the_title() ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: article title */ __( 'Delete "%s"', 'dango-system-utilities' ), get_the_title() ) ); ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    <?php endif; ?>
                </div>
            </li>
        <?php endwhile; ?>
    </ul>
    <?php
    wp_reset_postdata();
    if ( $dango_fp_query->max_num_pages > 1 ) {
        echo '<nav class="dfp-pagination">' . wp_kses_post(
            (string) paginate_links(
                array(
                    'base'    => add_query_arg( 'dfp_page', '%#%' ),
                    'format'  => '',
                    'current' => $dango_fp_paged,
                    'total'   => (int) $dango_fp_query->max_num_pages,
                )
            )
        ) . '</nav>';
    }
    ?>
<?php else : ?>
    <div class="dfp-empty-state">
        <?php if ( '' !== $dango_fp_search || 'all' !== $dango_fp_status ) : ?>
            <h3><?php esc_html_e( 'Nothing matches', 'dango-system-utilities' ); ?></h3>
            <p><a href="<?php echo esc_url( $dango_fp_base ); ?>"><?php esc_html_e( 'Show all my articles', 'dango-system-utilities' ); ?></a></p>
        <?php else : ?>
            <h3><?php esc_html_e( 'You have not written anything yet', 'dango-system-utilities' ); ?></h3>
            <p><?php esc_html_e( 'Share what you know. Your first article is a few minutes away.', 'dango-system-utilities' ); ?></p>
            <a class="dfp-btn dfp-btn-primary" href="<?php echo esc_url( add_query_arg( 'dfp', 'new', $dango_fp_base ) ); ?>"><?php esc_html_e( 'Write your first article', 'dango-system-utilities' ); ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="dfp-modal-backdrop" id="dfp-delete-modal" hidden>
    <div class="dfp-modal-box" role="dialog" aria-modal="true" aria-labelledby="dfp-delete-title">
        <h3 id="dfp-delete-title"><?php esc_html_e( 'Delete this article?', 'dango-system-utilities' ); ?></h3>
        <p class="dfp-delete-name"></p>
        <p class="dfp-muted"><?php esc_html_e( 'It is removed from your list. The site\'s team can still restore it.', 'dango-system-utilities' ); ?></p>
        <div class="dfp-modal-footer">
            <button type="button" class="dfp-btn dfp-btn-ghost dfp-modal-cancel"><?php esc_html_e( 'Keep it', 'dango-system-utilities' ); ?></button>
            <button type="button" class="dfp-btn dfp-btn-danger dfp-modal-confirm"><?php esc_html_e( 'Delete', 'dango-system-utilities' ); ?></button>
        </div>
    </div>
</div>
