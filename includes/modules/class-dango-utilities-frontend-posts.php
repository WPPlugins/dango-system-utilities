<?php

defined( 'ABSPATH' ) || exit;

/**
 * Frontend posting: chosen customers write blog articles from the website,
 * never from wp-admin.
 *
 * Who may write is opt-in. Nobody gets the form just because the module is
 * on: a user is a writer when an administrator ticks "Can write articles" on
 * their profile (or picks them in bulk on the Users screen), or holds one of
 * the roles chosen in the settings. Editors and administrators can always use
 * it. A writer only ever sees, edits and deletes their own articles.
 *
 * Review is WordPress's own: a submitted article lands as "Pending Review" in
 * Posts, and whoever publishes posts publishes it there. An edit to a
 * published article goes back to Pending Review by default, so an approved
 * article cannot be changed into something else without being looked at again.
 *
 * Nothing is sent anywhere: emails go through wp_mail(), uploads stay in the
 * media library.
 */
final class Dango_Utilities_Frontend_Posts {

    const CAP        = 'dango_write_articles';
    const SOURCE     = '_dango_fp_source';   // 1 on every article created from the website
    const TEMP       = '_dango_fp_upload';   // time: uploaded for a form, not attached to an article yet
    const SENT_BACK  = '_dango_fp_sent_back'; // time: a reviewer moved it back to Draft; cleared when it leaves Draft
    const NONCE      = 'dango_fp';
    const SHORTCODE  = 'dango_articles';
    const FLUSH_FLAG = 'dango_utilities_fp_flush';
    const HONEYPOT   = 'dango_fp_website';

    /** @var Dango_Utilities_Settings */
    private $settings;

    /** @var self|null */
    private static $instance = null;

    public function __construct( Dango_Utilities_Settings $settings ) {
        $this->settings = $settings;
        self::$instance = $this;
    }

    public static function instance(): ?self {
        return self::$instance;
    }

    public static function defaults(): array {
        return Dango_Utilities_Settings::defaults()['frontend_posts'];
    }

    public function opt( string $key ) {
        $d = self::defaults();
        return $this->settings->get( 'frontend_posts', $key, $d[ $key ] ?? null );
    }

    /* ------------------------------------------------------------------ *
     * Hooks
     * ------------------------------------------------------------------ */

    public function register(): void {
        add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );

        add_action( 'wp_ajax_dango_fp_save', array( $this, 'ajax_save' ) );
        add_action( 'wp_ajax_dango_fp_delete', array( $this, 'ajax_delete' ) );
        add_action( 'wp_ajax_dango_fp_upload', array( $this, 'ajax_upload' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'wp_footer', array( $this, 'write_button' ) );

        add_action( 'transition_post_status', array( $this, 'published_email' ), 10, 3 );
        add_action( 'transition_post_status', array( $this, 'sent_back' ), 10, 3 );
        add_filter( 'display_post_states', array( $this, 'post_state' ), 10, 2 );
        add_action( 'dango_utilities_weekly_maintenance_run', array( __CLASS__, 'prune_uploads' ) );

        // Who may write: a tick on the user's profile, and in bulk on the Users screen.
        add_action( 'show_user_profile', array( $this, 'profile_field' ) );
        add_action( 'edit_user_profile', array( $this, 'profile_field' ) );
        add_action( 'personal_options_update', array( $this, 'profile_save' ) );
        add_action( 'edit_user_profile_update', array( $this, 'profile_save' ) );
        add_filter( 'bulk_actions-users', array( $this, 'user_bulk_actions' ) );
        add_filter( 'handle_bulk_actions-users', array( $this, 'user_bulk_handle' ), 10, 3 );
        add_filter( 'manage_users_columns', array( $this, 'user_column' ) );
        add_filter( 'manage_users_custom_column', array( $this, 'user_column_value' ), 10, 3 );
        add_action( 'admin_notices', array( $this, 'user_bulk_notice' ) );
        add_action( 'pre_get_users', array( $this, 'filter_writers' ) );
        add_filter( 'views_users', array( $this, 'users_view' ) );

        add_action( 'admin_post_dango_fp_create_page', array( $this, 'create_page' ) );
        // "Sign in" sends guests to My Account with ?redirect_to=; WooCommerce's
        // own login form only follows a posted "redirect" or the referring
        // page, so without this the writer landed on the account dashboard.
        add_filter( 'woocommerce_login_redirect', array( $this, 'account_login_redirect' ), 20 );

        if ( class_exists( 'WooCommerce' ) && $this->opt( 'account_tab' ) ) {
            add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
            add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu' ), 40 );
            add_action( 'woocommerce_account_' . $this->slug() . '_endpoint', array( $this, 'account_endpoint' ) );
            add_filter( 'woocommerce_endpoint_' . $this->slug() . '_title', array( $this, 'account_title' ) );
        }
        // A changed tab address only works once the rewrite rules are rebuilt,
        // which must happen after WooCommerce has registered the new endpoint.
        add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush' ) );
    }

    /** Ask for the rewrite rules to be rebuilt on the next request (slug changed, module switched). */
    public static function request_flush(): void {
        update_option( self::FLUSH_FLAG, 1, false );
    }

    public static function maybe_flush(): void {
        if ( get_option( self::FLUSH_FLAG ) ) {
            delete_option( self::FLUSH_FLAG );
            flush_rewrite_rules( false );
        }
    }

    /* ------------------------------------------------------------------ *
     * Who may do what
     * ------------------------------------------------------------------ */

    /** Roles chosen in the settings. */
    private function writer_roles(): array {
        return array_filter( explode( ',', (string) $this->opt( 'writer_roles' ) ) );
    }

    /** May this user write articles from the website? */
    public function can_write( int $user_id = 0 ): bool {
        $user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
        if ( ! $user || ! $user->exists() ) {
            return false;
        }
        $ok = $user->has_cap( 'edit_others_posts' ) || $user->has_cap( self::CAP ) || (bool) array_intersect( (array) $user->roles, $this->writer_roles() );

        /**
         * Whether a user may write articles from the website.
         *
         * @param bool    $ok
         * @param WP_User $user
         */
        return (bool) apply_filters( 'dango_utilities_fp_can_write', $ok, $user );
    }

    /** Is this a blog post the current user owns (or may edit as an editor)? */
    private function owns( ?WP_Post $post ): bool {
        if ( ! $post || 'post' !== $post->post_type ) {
            return false;
        }
        $me = get_current_user_id();
        if ( ! $me ) {
            return false;
        }
        return (int) $post->post_author === $me || current_user_can( 'edit_post', $post->ID );
    }

    /** May the current user open this article in the form? */
    public function can_edit( ?WP_Post $post ): bool {
        if ( ! $this->can_write() || ! $this->owns( $post ) || in_array( $post->post_status, array( 'trash', 'future', 'private' ), true ) ) {
            return false;
        }
        if ( 'publish' === $post->post_status && 'locked' === $this->opt( 'edit_published' ) && ! current_user_can( 'edit_others_posts' ) ) {
            return false;
        }
        return true;
    }

    /** May the current user delete (move to the bin) this article? */
    public function can_delete( ?WP_Post $post ): bool {
        // Same gate as editing: someone whose writing access was taken away,
        // or an article an editor scheduled or made private, is not theirs to bin.
        if ( ! $this->owns( $post ) || ( ! $this->can_write() && ! current_user_can( 'delete_others_posts' ) ) ) {
            return false;
        }
        if ( in_array( $post->post_status, array( 'trash', 'future', 'private' ), true ) && ! current_user_can( 'delete_others_posts' ) ) {
            return false;
        }
        if ( current_user_can( 'delete_others_posts' ) ) {
            return true;
        }
        $rule = (string) $this->opt( 'delete' );
        if ( 'none' === $rule ) {
            return false;
        }
        return 'any' === $rule || 'publish' !== $post->post_status;
    }

    /** Can this user skip the review queue? */
    private function trusted(): bool {
        return current_user_can( 'publish_posts' ) && current_user_can( 'edit_others_posts' );
    }

    /* ------------------------------------------------------------------ *
     * Where writers find it
     * ------------------------------------------------------------------ */

    public function slug(): string {
        $slug = sanitize_title( (string) $this->opt( 'account_slug' ) );
        return '' !== $slug ? $slug : 'my-articles';
    }

    /** The writer's own page: the chosen page, else the My Account tab, else the home page. */
    public function studio_url(): string {
        $page = (int) $this->opt( 'page_id' );
        if ( $page && 'publish' === get_post_status( $page ) && self::page_shows_studio( $page ) ) {
            return (string) get_permalink( $page );
        }
        if ( class_exists( 'WooCommerce' ) && $this->opt( 'account_tab' ) ) {
            return (string) wc_get_account_endpoint_url( $this->slug() );
        }
        return home_url( '/' );
    }

    /** The URL a guest signs in at, coming back here afterwards. */
    public function login_url(): string {
        $back = is_singular() ? (string) get_permalink() : $this->studio_url();
        if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_page_permalink' ) ) {
            $account = wc_get_page_permalink( 'myaccount' );
            if ( $account ) {
                return add_query_arg( 'redirect_to', rawurlencode( $back ), $account );
            }
        }
        return wp_login_url( $back );
    }

    /**
     * Follow a redirect_to carried by the My Account page the shopper signed
     * in from (the referring page WooCommerce falls back to).
     *
     * @param string $redirect Where WooCommerce would go.
     */
    public function account_login_redirect( $redirect ) {
        $query = (string) wp_parse_url( (string) $redirect, PHP_URL_QUERY );
        if ( '' === $query ) {
            return $redirect;
        }
        parse_str( $query, $args );
        if ( empty( $args['redirect_to'] ) || ! is_string( $args['redirect_to'] ) ) {
            return $redirect;
        }
        return wp_validate_redirect( $args['redirect_to'], $redirect );
    }

    public function query_vars( $vars ) {
        $vars[ $this->slug() ] = $this->slug();
        return $vars;
    }

    public function account_menu( $items ) {
        if ( ! is_array( $items ) || ! $this->can_write() ) {
            return $items;
        }
        $title = (string) $this->opt( 'account_title' );
        $title = '' !== $title ? $title : __( 'My Articles', 'dango-system-utilities' );
        $out   = array();
        foreach ( $items as $key => $label ) {
            if ( 'customer-logout' === $key ) {
                $out[ $this->slug() ] = $title;
            }
            $out[ $key ] = $label;
        }
        if ( ! isset( $out[ $this->slug() ] ) ) {
            $out[ $this->slug() ] = $title;
        }
        return $out;
    }

    public function account_title( $title ) {
        $mine = (string) $this->opt( 'account_title' );
        return '' !== $mine ? $mine : $title;
    }

    public function account_endpoint(): void {
        $this->enqueue();
        echo $this->studio( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their output.
    }

    /* ------------------------------------------------------------------ *
     * Screens
     * ------------------------------------------------------------------ */

    /** [dango_articles] — the writer's studio: their articles and the form. */
    public function shortcode( $atts = array() ): string {
        $this->enqueue();
        return $this->studio( (array) $atts );
    }

    private function studio( array $atts ): string {
        if ( ! is_user_logged_in() ) {
            return $this->template( 'login', array() );
        }
        if ( ! $this->can_write() ) {
            return $this->template( 'not-allowed', array() );
        }
        // Read-only view state from the URL; nothing changes without a nonce.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $view = isset( $_GET['dfp'] ) ? sanitize_key( wp_unslash( $_GET['dfp'] ) ) : 'list';
        $id   = isset( $_GET['article'] ) ? absint( $_GET['article'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $post = null;
        if ( 'edit' === $view ) {
            $post = get_post( $id );
            if ( ! $this->can_edit( $post ) ) {
                return $this->template( 'not-allowed', array( 'message' => __( 'This article cannot be edited here.', 'dango-system-utilities' ) ) );
            }
        }
        return $this->template(
            'studio',
            array(
                'view' => in_array( $view, array( 'new', 'edit' ), true ) ? 'form' : 'list',
                'post' => $post,
                'atts' => $atts,
            )
        );
    }

    /**
     * Render a template. A theme can override any of them by copying it to
     * {theme}/dango-system-utilities/frontend-posts/{name}.php.
     */
    public function template( string $name, array $vars ): string {
        $name = sanitize_key( $name );
        $file = locate_template( array( 'dango-system-utilities/frontend-posts/' . $name . '.php' ) );
        if ( ! $file ) {
            $file = DANGO_UTILITIES_DIR . 'templates/frontend-posts/' . $name . '.php';
        }
        if ( ! is_readable( $file ) ) {
            return '';
        }
        $fp = $this;
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    /** Load the studio's files only where the studio is drawn. */
    public function assets(): void {
        global $post;
        $here = $post instanceof WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
        $here = $here || ( function_exists( 'is_wc_endpoint_url' ) && $this->opt( 'account_tab' ) && is_wc_endpoint_url( $this->slug() ) );
        if ( $here ) {
            $this->enqueue();
        } elseif ( $this->shows_write_button() ) {
            wp_register_style( 'dango-fp-button', DANGO_UTILITIES_URL . 'assets/frontend-posts-button.css', array(), DANGO_UTILITIES_VERSION );
            wp_enqueue_style( 'dango-fp-button' );
        }
    }

    /**
     * Should this visitor see the "Write an article" button here? Writers only,
     * on the blog (posts page, post archives, single posts), and only when
     * there is somewhere for the button to lead.
     */
    private function shows_write_button(): bool {
        if ( ! $this->opt( 'write_button' ) || ! is_user_logged_in() || ! $this->can_write() ) {
            return false;
        }
        if ( ! ( is_home() || is_singular( 'post' ) || is_category() || is_tag() || is_author() ) ) {
            return false;
        }
        return $this->has_studio();
    }

    /** Is there a page or My Account tab where the studio is drawn? */
    public function has_studio(): bool {
        $page = (int) $this->opt( 'page_id' );
        if ( $page && 'publish' === get_post_status( $page ) && self::page_shows_studio( $page ) ) {
            return true;
        }
        return class_exists( 'WooCommerce' ) && (bool) $this->opt( 'account_tab' );
    }

    /**
     * Can this page actually show the studio? Not when WordPress uses it as the
     * posts page or the front page (the page's own text is then not shown), and
     * not when it lacks the shortcode.
     */
    public static function page_shows_studio( int $page_id ): bool {
        return '' === self::page_problem( $page_id );
    }

    /**
     * What stops a page from showing the studio: 'posts_page', 'no_shortcode'
     * or '' when the page is fine.
     */
    public static function page_problem( int $page_id ): string {
        if ( $page_id && (int) get_option( 'page_for_posts' ) === $page_id ) {
            return 'posts_page';
        }
        $content = (string) get_post_field( 'post_content', $page_id );
        if ( ! has_shortcode( $content, self::SHORTCODE ) ) {
            return 'no_shortcode';
        }
        return '';
    }

    /** The floating "Write an article" button, for writers on the blog. */
    public function write_button(): void {
        if ( ! $this->shows_write_button() ) {
            return;
        }
        $url = add_query_arg( 'dfp', 'new', $this->studio_url() );
        echo '<a class="dfp-write-button" href="' . esc_url( $url ) . '"><span aria-hidden="true">&#9998;</span> ' . esc_html__( 'Write an article', 'dango-system-utilities' ) . '</a>';
    }

    /**
     * Enqueue the studio's files. Also called while the studio is drawn, which
     * a block theme does before wp_head (and before wp_enqueue_scripts), so it
     * registers them itself rather than relying on that hook having run.
     */
    private function enqueue(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        wp_register_style( 'dango-fp', DANGO_UTILITIES_URL . 'assets/frontend-posts.css', array(), DANGO_UTILITIES_VERSION );
        wp_register_script( 'dango-fp', DANGO_UTILITIES_URL . 'assets/frontend-posts.js', array(), DANGO_UTILITIES_VERSION, true );
        wp_enqueue_style( 'dango-fp' );
        wp_enqueue_script( 'dango-fp' );
        // WoodMart draws an icon beside every My Account link; give ours the one it uses for account details.
        if ( function_exists( 'woodmart_get_opt' ) ) {
            wp_add_inline_style( 'dango-fp', '.wd-my-acc-' . $this->slug() . '{--wd-my-acc-nav-icon:"\f135"}' );
        }
        $mb = $this->max_upload_mb();
        wp_localize_script(
            'dango-fp',
            'dangoFp',
            array(
                'ajax'    => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( self::NONCE ),
                'maxSize' => (int) ( $mb * MB_IN_BYTES ),
                'i18n'    => array(
                    'saving'     => __( 'Saving…', 'dango-system-utilities' ),
                    'sending'    => __( 'Sending…', 'dango-system-utilities' ),
                    'uploading'  => __( 'Uploading the image…', 'dango-system-utilities' ),
                    'deleting'   => __( 'Deleting…', 'dango-system-utilities' ),
                    /* translators: %s: size in MB */
                    'tooBig'     => sprintf( __( 'That image is larger than %s MB.', 'dango-system-utilities' ), number_format_i18n( $mb, 1 ) ),
                    'notImage'   => __( 'Choose a JPG, PNG, WEBP or GIF image.', 'dango-system-utilities' ),
                    'noTitle'    => __( 'Give your article a title.', 'dango-system-utilities' ),
                    'noContent'  => __( 'Write something in your article first.', 'dango-system-utilities' ),
                    'needImage'  => __( 'Add a cover image.', 'dango-system-utilities' ),
                    'waitImage'  => __( 'Wait for the image to finish uploading.', 'dango-system-utilities' ),
                    'failed'     => __( 'Something went wrong. Please try again.', 'dango-system-utilities' ),
                    'unsaved'    => __( 'You have changes that are not saved.', 'dango-system-utilities' ),
                    'tooManyTags'=> __( 'That is the most tags an article can have.', 'dango-system-utilities' ),
                ),
                'maxTags' => self::MAX_TAGS,
            )
        );
    }

    const MAX_TAGS = 5;

    /** The upload limit: the setting, never above what the server accepts. */
    public function max_upload_mb(): float {
        $mb     = max( 0.5, (float) $this->opt( 'max_upload_mb' ) );
        $server = wp_max_upload_size() / MB_IN_BYTES;
        return $server > 0 ? min( $mb, $server ) : $mb;
    }

    /** Categories a writer may pick from (all, unless the settings narrow them). */
    public function category_choices(): array {
        $allowed = array_filter( array_map( 'absint', explode( ',', (string) $this->opt( 'allowed_cats' ) ) ) );
        $terms   = get_terms(
            array(
                'taxonomy'   => 'category',
                'hide_empty' => false,
                'include'    => $allowed ? $allowed : array(),
            )
        );
        return is_array( $terms ) ? $terms : array();
    }

    /** How many articles this user started in the last 24 hours. */
    private function started_today( int $user_id ): int {
        $q = new WP_Query(
            array(
                'post_type'      => 'post',
                'author'         => $user_id,
                'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private', 'trash' ),
                'date_query'     => array( array( 'after' => '24 hours ago' ) ),
                'fields'         => 'ids',
                'posts_per_page' => 1,
                'no_found_rows'  => false,
            )
        );
        return (int) $q->found_posts;
    }

    /* ------------------------------------------------------------------ *
     * Saving
     * ------------------------------------------------------------------ */

    public function ajax_save(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! is_user_logged_in() || ! $this->can_write() ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to write articles.', 'dango-system-utilities' ) ), 403 );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
        // A filled-in hidden field is a bot. Answer as if it worked, save nothing.
        if ( ! empty( $_POST[ self::HONEYPOT ] ) ) {
            wp_send_json_success( array( 'message' => __( 'Thank you.', 'dango-system-utilities' ), 'redirect' => $this->studio_url() ) );
        }
        $done = $this->save( wp_unslash( $_POST ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( is_wp_error( $done ) ) {
            wp_send_json_error( array( 'message' => $done->get_error_message() ), 400 );
        }
        wp_send_json_success( $done );
    }

    /**
     * Create or update an article from the form.
     *
     * @param array $in Unslashed POST data.
     * @return array|WP_Error { message, redirect, status }
     */
    public function save( array $in ) {
        $me      = get_current_user_id();
        $id      = absint( $in['article'] ?? 0 );
        $old     = $id ? get_post( $id ) : null;
        $trusted = $this->trusted();
        // A published article has no draft: saving it would take it off the site.
        $draft = 'draft' === ( $in['intent'] ?? '' ) && ! ( $old && 'publish' === $old->post_status );

        if ( $id && ! $this->can_edit( $old ) ) {
            return new WP_Error( 'dango_fp', __( 'You cannot edit this article.', 'dango-system-utilities' ) );
        }
        if ( ! $id && ! $trusted ) {
            $limit = (int) $this->opt( 'daily_limit' );
            if ( $limit > 0 && $this->started_today( $me ) >= $limit ) {
                /* translators: %d: number of articles */
                return new WP_Error( 'dango_fp', sprintf( _n( 'You can start %d article a day. Please come back tomorrow.', 'You can start %d articles a day. Please come back tomorrow.', $limit, 'dango-system-utilities' ), $limit ) );
            }
        }

        $title = trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) );
        if ( '' === $title ) {
            return new WP_Error( 'dango_fp', __( 'Give your article a title.', 'dango-system-utilities' ) );
        }
        $content = wp_kses_post( (string) ( $in['content'] ?? '' ) );
        if ( ! $draft && '' === trim( wp_strip_all_tags( $content ) ) ) {
            return new WP_Error( 'dango_fp', __( 'Write something in your article first.', 'dango-system-utilities' ) );
        }
        // Links in a writer's article are marked as user content, so a link
        // placed there for search ranking earns nothing.
        if ( ! $trusted && $this->opt( 'nofollow_links' ) && function_exists( 'wp_rel_ugc' ) ) {
            $content = wp_unslash( wp_rel_ugc( wp_slash( $content ) ) );
        }

        // The cover image: only an image this user uploaded, or the one already on the article.
        $rule   = (string) $this->opt( 'featured_image' );
        $image  = absint( $in['image'] ?? 0 );
        $remove = ! empty( $in['image_remove'] );
        $had    = $old ? (int) get_post_thumbnail_id( $old ) : 0;
        if ( $image && $image !== $had && ! $this->usable_image( $image ) ) {
            return new WP_Error( 'dango_fp', __( 'Upload the cover image again, please.', 'dango-system-utilities' ) );
        }
        $final_image = 'off' === $rule ? $had : ( $image ? $image : ( $remove ? 0 : $had ) );
        if ( ! $draft && 'required' === $rule && ! $final_image ) {
            return new WP_Error( 'dango_fp', __( 'Add a cover image.', 'dango-system-utilities' ) );
        }

        // The status, by the site's rules — never what the browser asks for.
        if ( $draft ) {
            $status = 'draft';
        } elseif ( $trusted ) {
            $status = 'publish';
        } elseif ( $old && 'publish' === $old->post_status ) {
            $status = 'live' === $this->opt( 'edit_published' ) ? 'publish' : 'pending';
        } else {
            $status = 'publish' === $this->opt( 'new_status' ) ? 'publish' : 'pending';
        }

        $args = array(
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $status,
            'post_type'    => 'post',
        );
        if ( $this->opt( 'excerpt' ) && isset( $in['excerpt'] ) ) {
            $args['post_excerpt'] = sanitize_textarea_field( (string) $in['excerpt'] );
        }
        if ( $old ) {
            $args['ID'] = $old->ID;
            $saved      = wp_update_post( wp_slash( $args ), true );
        } else {
            $args['post_author'] = $me;
            $saved               = wp_insert_post( wp_slash( $args ), true );
        }
        if ( is_wp_error( $saved ) ) {
            return $saved;
        }
        $id = (int) $saved;
        if ( ! $old ) {
            update_post_meta( $id, self::SOURCE, 1 );
        }

        $this->save_terms( $id, $in );

        if ( $final_image ) {
            set_post_thumbnail( $id, $final_image );
            if ( get_post_meta( $final_image, self::TEMP, true ) ) {
                delete_post_meta( $final_image, self::TEMP );
                wp_update_post(
                    array(
                        'ID'          => $final_image,
                        'post_parent' => $id,
                    )
                );
            }
        } elseif ( $had && 'off' !== $rule ) {
            delete_post_thumbnail( $id );
        }

        $post = get_post( $id );
        if ( 'pending' === $post->post_status && ( ! $old || 'pending' !== $old->post_status ) ) {
            $this->review_email( $post, (bool) $old );
        }

        /**
         * An article was saved from the website.
         *
         * @param int          $id
         * @param WP_Post      $post
         * @param WP_Post|null $old  The article before this save, null for a new one.
         */
        do_action( 'dango_utilities_fp_saved', $id, $post, $old );

        $messages = array(
            'draft'   => __( 'Saved as a draft. Only you can see it.', 'dango-system-utilities' ),
            'pending' => $old && 'publish' === $old->post_status
                ? __( 'Your changes were sent for review. The article is hidden from the site until they are approved.', 'dango-system-utilities' )
                : __( 'Thank you! Your article was sent for review. You will get an email when it is published.', 'dango-system-utilities' ),
            'publish' => __( 'Published. Your article is live.', 'dango-system-utilities' ),
        );
        return array(
            'message'  => $messages[ $post->post_status ] ?? $messages['pending'],
            'status'   => $post->post_status,
            'redirect' => add_query_arg( 'dfp_saved', $post->post_status, $this->studio_url() ),
        );
    }

    private function save_terms( int $id, array $in ): void {
        $mode = (string) $this->opt( 'categories' );
        if ( 'off' !== $mode ) {
            $allowed = wp_list_pluck( $this->category_choices(), 'term_id' );
            $picked  = array_values( array_intersect( array_map( 'absint', (array) ( $in['cats'] ?? array() ) ), array_map( 'intval', $allowed ) ) );
            if ( 'single' === $mode ) {
                $picked = array_slice( $picked, 0, 1 );
            }
            // The form marks that its category field was on screen, so taking
            // every category off is saved too (WordPress then files the
            // article under the default category, as it always does).
            if ( $picked || ! empty( $in['cats_sent'] ) ) {
                wp_set_post_categories( $id, $picked, false );
            }
        }

        $tags = (string) $this->opt( 'tags' );
        if ( 'off' === $tags || ! isset( $in['tags'] ) ) {
            return;
        }
        $names = array();
        foreach ( explode( ',', (string) $in['tags'] ) as $name ) {
            $name = trim( mb_substr( sanitize_text_field( $name ), 0, 30 ) );
            if ( '' === $name ) {
                continue;
            }
            // "Existing tags only" never creates a new one, so writers cannot fill the tag list.
            if ( 'existing' === $tags && ! $this->trusted() && ! term_exists( $name, 'post_tag' ) ) {
                continue;
            }
            $names[ mb_strtolower( $name ) ] = $name;
        }
        wp_set_post_tags( $id, array_slice( array_values( $names ), 0, self::MAX_TAGS ), false );
    }

    /** An image this user uploaded and nobody else's article uses. */
    private function usable_image( int $id ): bool {
        $a = get_post( $id );
        if ( ! $a || 'attachment' !== $a->post_type || ! wp_attachment_is_image( $id ) ) {
            return false;
        }
        return (int) $a->post_author === get_current_user_id() || current_user_can( 'edit_others_posts' );
    }

    /* ------------------------------------------------------------------ *
     * Uploading and deleting
     * ------------------------------------------------------------------ */

    public function ajax_upload(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! is_user_logged_in() || ! $this->can_write() || 'off' === $this->opt( 'featured_image' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to upload images here.', 'dango-system-utilities' ) ), 403 );
        }
        // A writer's form needs one cover image at a time; 20 a day is far more than honest use.
        if ( ! $this->trusted() && $this->uploads_today( get_current_user_id() ) >= 20 ) {
            wp_send_json_error( array( 'message' => __( 'You have uploaded a lot of images today. Please try again tomorrow.', 'dango-system-utilities' ) ), 429 );
        }
        if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No image arrived. Please try again.', 'dango-system-utilities' ) ), 400 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_handle_upload() below.
        $id = $this->upload( $_FILES['file'] );
        if ( is_wp_error( $id ) ) {
            wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
        }
        $url = wp_get_attachment_image_url( $id, 'medium_large' );
        wp_send_json_success(
            array(
                'id'  => $id,
                'url' => $url ? $url : wp_get_attachment_url( $id ),
            )
        );
    }

    private function uploads_today( int $user_id ): int {
        $q = new WP_Query(
            array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'author'         => $user_id,
                'date_query'     => array( array( 'after' => '24 hours ago' ) ),
                'fields'         => 'ids',
                'posts_per_page' => 1,
            )
        );
        return (int) $q->found_posts;
    }

    /** @return int|WP_Error Attachment id. */
    private function upload( array $file ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $mb = $this->max_upload_mb();
        if ( (int) ( $file['size'] ?? 0 ) > $mb * MB_IN_BYTES ) {
            /* translators: %s: size in MB */
            return new WP_Error( 'dango_fp', sprintf( __( 'That image is larger than %s MB.', 'dango-system-utilities' ), number_format_i18n( $mb, 1 ) ) );
        }
        $mimes = array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'webp'         => 'image/webp',
            'gif'          => 'image/gif',
        );
        $check = wp_check_filetype_and_ext( (string) ( $file['tmp_name'] ?? '' ), (string) ( $file['name'] ?? '' ), $mimes );
        if ( empty( $check['ext'] ) || empty( $check['type'] ) || ! @getimagesize( (string) $file['tmp_name'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- an unreadable file is answered below.
            return new WP_Error( 'dango_fp', __( 'Choose a JPG, PNG, WEBP or GIF image.', 'dango-system-utilities' ) );
        }
        $moved = wp_handle_upload(
            $file,
            array(
                'test_form' => false,
                'mimes'     => $mimes,
            )
        );
        if ( isset( $moved['error'] ) ) {
            return new WP_Error( 'dango_fp', (string) $moved['error'] );
        }
        $id = wp_insert_attachment(
            array(
                'post_mime_type' => $moved['type'],
                'post_title'     => sanitize_text_field( pathinfo( (string) $file['name'], PATHINFO_FILENAME ) ),
                'post_status'    => 'inherit',
                'post_author'    => get_current_user_id(),
            ),
            $moved['file'],
            0,
            true
        );
        if ( is_wp_error( $id ) ) {
            return $id;
        }
        wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $moved['file'] ) );
        update_post_meta( $id, self::TEMP, time() );
        return (int) $id;
    }

    /**
     * Weekly maintenance: images uploaded in a form that was never saved,
     * older than two days. Only this module's own uploads are touched.
     */
    public static function prune_uploads(): void {
        $ids = get_posts(
            array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => 200,
                'fields'         => 'ids',
                'post_parent'    => 0,
                'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- weekly, small.
                    array(
                        'key'     => self::TEMP,
                        'value'   => time() - 2 * DAY_IN_SECONDS,
                        'compare' => '<',
                        'type'    => 'NUMERIC',
                    ),
                ),
            )
        );
        foreach ( $ids as $id ) {
            // Still a cover somewhere (set by hand): keep it.
            if ( get_posts( array( 'post_type' => 'any', 'meta_key' => '_thumbnail_id', 'meta_value' => $id, 'fields' => 'ids', 'posts_per_page' => 1 ) ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery
                delete_post_meta( $id, self::TEMP );
                continue;
            }
            wp_delete_attachment( $id, true );
        }
    }

    public function ajax_delete(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $post = get_post( absint( $_POST['article'] ?? 0 ) );
        if ( ! is_user_logged_in() || ! $this->can_delete( $post ) ) {
            wp_send_json_error( array( 'message' => __( 'You cannot delete this article.', 'dango-system-utilities' ) ), 403 );
        }
        if ( ! wp_trash_post( $post->ID ) ) {
            wp_send_json_error( array( 'message' => __( 'The article could not be deleted. Please try again.', 'dango-system-utilities' ) ), 500 );
        }
        wp_send_json_success( array( 'message' => __( 'Article deleted.', 'dango-system-utilities' ) ) );
    }

    /* ------------------------------------------------------------------ *
     * Emails
     * ------------------------------------------------------------------ */

    /** Tell the site's reviewers an article is waiting (a new one, or a changed published one). */
    private function review_email( WP_Post $post, bool $changed ): void {
        if ( ! $this->opt( 'notify_admin' ) ) {
            return;
        }
        $to = Dango_Utilities_Settings::sanitize_email_list( (string) $this->opt( 'notify_to' ) );
        $to = '' !== $to ? $to : (string) get_option( 'admin_email' );
        $by = get_userdata( (int) $post->post_author );
        $site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        $subject = $changed
            /* translators: 1: site, 2: article title */
            ? sprintf( __( '[%1$s] Changes to review: "%2$s"', 'dango-system-utilities' ), $site, $post->post_title )
            /* translators: 1: site, 2: article title */
            : sprintf( __( '[%1$s] New article to review: "%2$s"', 'dango-system-utilities' ), $site, $post->post_title );
        $lead = $changed
            /* translators: %s: writer */
            ? sprintf( __( '%s changed a published article. It is hidden from the site until you approve it again.', 'dango-system-utilities' ), $by ? $by->display_name : '' )
            /* translators: %s: writer */
            : sprintf( __( '%s sent a new article for review.', 'dango-system-utilities' ), $by ? $by->display_name : '' );
        $body = '<p>' . esc_html( $lead ) . '</p><p><strong>' . esc_html( $post->post_title ) . '</strong></p>'
            . '<p>' . esc_html__( 'To publish it, open it in Posts and press Publish. To turn it down, move it to the bin.', 'dango-system-utilities' ) . '</p>'
            . ( $this->opt( 'notify_sent_back' )
                ? '<p>' . esc_html__( 'To ask for changes, switch it to Draft: the writer gets a friendly email asking them to edit it and send it again.', 'dango-system-utilities' ) . '</p>'
                : '' )
            . '<p><a href="' . esc_url( admin_url( 'post.php?post=' . $post->ID . '&action=edit' ) ) . '">' . esc_html__( 'Review the article', 'dango-system-utilities' ) . '</a></p>';
        $this->mail( $to, $subject, __( 'An article is waiting for review', 'dango-system-utilities' ), $body );
    }

    /** Tell the writer their article is live — only for articles written from the website. */
    public function published_email( $new, $old, $post ): void {
        if ( 'publish' !== $new || 'publish' === $old || ! $post instanceof WP_Post || 'post' !== $post->post_type || ! $this->opt( 'notify_writer' ) ) {
            return;
        }
        if ( ! get_post_meta( $post->ID, self::SOURCE, true ) || (int) $post->post_author === get_current_user_id() ) {
            return; // Not a website article, or the writer published it themselves.
        }
        $user = get_userdata( (int) $post->post_author );
        if ( ! $user || ! is_email( $user->user_email ) ) {
            return;
        }
        $site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: 1: site, 2: article title */
        $subject = sprintf( __( '[%1$s] Your article is published: "%2$s"', 'dango-system-utilities' ), $site, $post->post_title );
        /* translators: %s: name */
        $body = '<p>' . esc_html( sprintf( __( 'Hi %s,', 'dango-system-utilities' ), $user->display_name ) ) . '</p>'
            /* translators: %s: article title */
            . '<p>' . esc_html( sprintf( __( 'Your article "%s" was approved and is now live.', 'dango-system-utilities' ), $post->post_title ) ) . '</p>'
            . '<p><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Read it on the site', 'dango-system-utilities' ) . '</a></p>';
        $this->mail( $user->user_email, $subject, __( 'Your article is live', 'dango-system-utilities' ), $body );
    }

    /**
     * A reviewer moved a website article back to Draft: mark it and ask the writer,
     * kindly, for changes. Runs only on a status change; trashing is untouched.
     */
    public function sent_back( $new, $old, $post ): void {
        if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || $new === $old ) {
            return;
        }
        if ( 'draft' !== $new ) {
            if ( 'draft' === $old && get_post_meta( $post->ID, self::SENT_BACK, true ) ) {
                delete_post_meta( $post->ID, self::SENT_BACK ); // Sent again, or published: no longer "needs changes".
            }
            return;
        }
        if ( ! in_array( $old, array( 'pending', 'publish' ), true ) || ! get_post_meta( $post->ID, self::SOURCE, true ) ) {
            return;
        }
        $me = get_current_user_id();
        if ( ! $me || (int) $post->post_author === $me ) {
            return; // The writer saving their own draft, or no person behind the change (cron, a script).
        }
        update_post_meta( $post->ID, self::SENT_BACK, time() );
        if ( ! $this->opt( 'notify_sent_back' ) ) {
            return;
        }
        $user = get_userdata( (int) $post->post_author );
        if ( ! $user || ! is_email( $user->user_email ) ) {
            return;
        }
        $site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        $title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'dango-system-utilities' );
        $link  = $this->has_studio()
            ? add_query_arg( array( 'dfp' => 'edit', 'article' => $post->ID ), $this->studio_url() )
            : $this->studio_url();
        /* translators: %s: article title */
        $subject = sprintf( __( 'A few changes before "%s" goes live', 'dango-system-utilities' ), $title );
        /* translators: %s: name */
        $body = '<p>' . esc_html( sprintf( __( 'Hi %s,', 'dango-system-utilities' ), $user->display_name ) ) . '</p>'
            /* translators: %s: article title */
            . '<p>' . esc_html( sprintf( __( 'Thank you for writing "%s". Our editors have read it and would like a few changes before it is published.', 'dango-system-utilities' ), $title ) ) . '</p>'
            . '<p>' . esc_html__( 'It is saved as a draft in your articles, so nothing is lost. Open it, make your edits, and send it to us again when you are ready.', 'dango-system-utilities' ) . '</p>'
            . '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit your article', 'dango-system-utilities' ) . '</a></p>'
            /* translators: %s: site name */
            . '<p>' . esc_html( sprintf( __( 'Thanks again for writing for %s.', 'dango-system-utilities' ), $site ) ) . '</p>';
        $this->mail( $user->user_email, $subject, __( 'A few changes, please', 'dango-system-utilities' ), $body );
    }

    /** HTML mail; in the store's own email template when WooCommerce is there. */
    private function mail( string $to, string $subject, string $heading, string $body ): void {
        if ( function_exists( 'WC' ) && WC()->mailer() ) {
            $html = WC()->mailer()->wrap_message( $heading, $body );
            WC()->mailer()->send( $to, $subject, $html );
            return;
        }
        wp_mail( $to, $subject, '<h2>' . esc_html( $heading ) . '</h2>' . $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
    }

    /* ------------------------------------------------------------------ *
     * wp-admin: posts and users
     * ------------------------------------------------------------------ */

    /** "From the website" beside an article's title in Posts. */
    public function post_state( $states, $post ) {
        if ( $post instanceof WP_Post && 'post' === $post->post_type && get_post_meta( $post->ID, self::SOURCE, true ) ) {
            $states['dango_fp'] = __( 'From the website', 'dango-system-utilities' );
        }
        return $states;
    }

    public function profile_field( $user ): void {
        if ( ! $user instanceof WP_User || ! current_user_can( 'promote_users' ) || $user->has_cap( 'edit_others_posts' ) ) {
            return;
        }
        $by_role = (bool) array_intersect( (array) $user->roles, $this->writer_roles() );
        echo '<h2>' . esc_html__( 'Articles', 'dango-system-utilities' ) . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Writing', 'dango-system-utilities' ) . '</th><td>';
        wp_nonce_field( 'dango_fp_profile', 'dango_fp_profile_nonce' );
        echo '<label><input type="checkbox" name="dango_fp_writer" value="1" ' . checked( isset( $user->caps[ self::CAP ] ) && $user->caps[ self::CAP ], true, false ) . '> ' . esc_html__( 'Can write articles from the website', 'dango-system-utilities' ) . '</label>';
        echo '<p class="description">' . esc_html__( 'They get a form on the site to write blog articles and manage their own. They never see wp-admin, and can only change their own articles.', 'dango-system-utilities' );
        if ( $by_role ) {
            echo ' ' . esc_html__( 'Their role already allows this (DANGO System Utilities → Frontend Posting).', 'dango-system-utilities' );
        }
        echo '</p></td></tr></table>';
    }

    public function profile_save( $user_id ): void {
        if ( ! current_user_can( 'promote_users' ) || ! isset( $_POST['dango_fp_profile_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dango_fp_profile_nonce'] ) ), 'dango_fp_profile' ) ) {
            return;
        }
        self::set_writer( (int) $user_id, ! empty( $_POST['dango_fp_writer'] ) );
    }

    public static function set_writer( int $user_id, bool $on ): void {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }
        if ( $on ) {
            $user->add_cap( self::CAP );
        } else {
            $user->remove_cap( self::CAP );
        }
    }

    public function user_bulk_actions( $actions ) {
        if ( current_user_can( 'promote_users' ) ) {
            $actions['dango_fp_allow'] = __( 'Allow writing articles', 'dango-system-utilities' );
            $actions['dango_fp_deny']  = __( 'Remove writing access', 'dango-system-utilities' );
        }
        return $actions;
    }

    public function user_bulk_handle( $redirect, $action, $ids ) {
        if ( ! in_array( $action, array( 'dango_fp_allow', 'dango_fp_deny' ), true ) || ! current_user_can( 'promote_users' ) ) {
            return $redirect;
        }
        $n = 0;
        foreach ( array_map( 'absint', (array) $ids ) as $id ) {
            if ( current_user_can( 'promote_user', $id ) ) {
                self::set_writer( $id, 'dango_fp_allow' === $action );
                ++$n;
            }
        }
        return add_query_arg( 'dango_fp_users', ( 'dango_fp_allow' === $action ? 'a' : 'd' ) . $n, $redirect );
    }

    public function user_bulk_notice(): void {
        // Read-only display of our own redirect argument.
        $v = isset( $_GET['dango_fp_users'] ) ? sanitize_key( wp_unslash( $_GET['dango_fp_users'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( '' === $v ) {
            return;
        }
        $n    = absint( substr( $v, 1 ) );
        $text = 'a' === $v[0]
            /* translators: %d: users */
            ? sprintf( _n( '%d user can now write articles from the website.', '%d users can now write articles from the website.', $n, 'dango-system-utilities' ), $n )
            /* translators: %d: users */
            : sprintf( _n( 'Writing access removed from %d user.', 'Writing access removed from %d users.', $n, 'dango-system-utilities' ), $n );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
    }

    public function user_column( $columns ) {
        $columns['dango_fp'] = __( 'Writes articles', 'dango-system-utilities' );
        return $columns;
    }

    public function user_column_value( $value, $column, $user_id ) {
        if ( 'dango_fp' !== $column ) {
            return $value;
        }
        $user = get_userdata( (int) $user_id );
        if ( ! $user ) {
            return $value;
        }
        if ( $user->has_cap( 'edit_others_posts' ) ) {
            return '<span aria-hidden="true">&#10003;</span> ' . esc_html__( 'Editor', 'dango-system-utilities' );
        }
        if ( ! empty( $user->caps[ self::CAP ] ) || array_intersect( (array) $user->roles, $this->writer_roles() ) ) {
            return '<span aria-hidden="true">&#10003;</span> ' . esc_html__( 'Yes', 'dango-system-utilities' );
        }
        return '&mdash;';
    }

    /** "Writers" above the Users list. */
    public function users_view( $views ) {
        if ( ! current_user_can( 'list_users' ) ) {
            return $views;
        }
        // Read-only list filter.
        $on = ! empty( $_GET['dango_writers'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $views['dango_writers'] = '<a href="' . esc_url( admin_url( 'users.php?dango_writers=1' ) ) . '"' . ( $on ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html__( 'Article writers', 'dango-system-utilities' ) . ' <span class="count">(' . esc_html( number_format_i18n( self::writer_count() ) ) . ')</span></a>';
        return $views;
    }

    public function filter_writers( $query ): void {
        // Read-only list filter.
        if ( ! is_admin() || empty( $_GET['dango_writers'] ) || ! $query instanceof WP_User_Query ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $query->set( 'meta_query', self::writer_meta_query() );
    }

    /** Users given the tick on their profile (the per-user capability lives in the capabilities meta). */
    private static function writer_meta_query(): array {
        global $wpdb;
        return array(
            array(
                'key'     => $wpdb->get_blog_prefix() . 'capabilities',
                'value'   => '"' . self::CAP . '";b:1;',
                'compare' => 'LIKE',
            ),
        );
    }

    public static function writer_count(): int {
        $q = new WP_User_Query(
            array(
                'meta_query'  => self::writer_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'fields'      => 'ID',
                'number'      => 1,
                'count_total' => true,
            )
        );
        return (int) $q->get_total();
    }

    /**
     * The first few people ticked as writers, for the settings screen.
     *
     * @return WP_User[]
     */
    public static function writers( int $limit = 8 ): array {
        $q = new WP_User_Query(
            array(
                'meta_query' => self::writer_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'number'     => max( 1, $limit ),
                'orderby'    => 'display_name',
                'order'      => 'ASC',
                'count_total' => false,
            )
        );
        return (array) $q->get_results();
    }

    /** One click from the settings: a page holding the studio, set as the writers' page. */
    public function create_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'dango-system-utilities' ), 403 );
        }
        check_admin_referer( 'dango_fp_create_page' );
        // Clicking twice must not make a second page: reuse a published one that already holds the form.
        foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $existing ) {
            if ( '' === self::page_problem( (int) $existing->ID ) ) {
                $id = (int) $existing->ID;
                break;
            }
        }
        $id = $id ?? wp_insert_post(
            array(
                'post_title'   => __( 'Write for us', 'dango-system-utilities' ),
                'post_content' => '<!-- wp:shortcode -->[' . self::SHORTCODE . ']<!-- /wp:shortcode -->',
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ),
            true
        );
        if ( ! is_wp_error( $id ) ) {
            $all = get_option( DANGO_UTILITIES_OPTION, array() );
            $all = is_array( $all ) ? $all : array();
            $all['frontend_posts']['page_id'] = (int) $id;
            update_option( DANGO_UTILITIES_OPTION, $all, false );
        }
        wp_safe_redirect( add_query_arg( array( 'page' => 'dango-utilities', 'tab' => 'content', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
