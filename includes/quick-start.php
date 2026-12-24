<?php
/**
 * "Create portfolio page": one button on Grid Studio that makes a draft page
 * holding the Portfolio block, then offers Preview, Edit and Publish.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The portfolio page this plugin made, if it still exists and is not in the
 * trash.
 *
 * @return int Page ID, or 0.
 */
function ashbpg_portfolio_page_id() {
    $id   = (int) get_option( 'ashbpg_portfolio_page', 0 );
    $page = $id ? get_post( $id ) : null;
    if ( ! $page || 'page' !== $page->post_type || in_array( $page->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
        return 0;
    }
    return $id;
}

/**
 * Whether the portfolio page is waiting to be published. Private and
 * scheduled pages are left as their owner set them.
 *
 * @param int $id Page ID.
 * @return bool
 */
function ashbpg_portfolio_page_is_unpublished( $id ) {
    return in_array( get_post_status( $id ), array( 'draft', 'pending' ), true );
}

/**
 * The Grid Studio design sent with "Create portfolio page", cleaned like the
 * Studio preview. Only known settings pass.
 *
 * @param string $design JSON from the Studio, or empty.
 * @return array<string,string> Shortcode attributes; empty without a design.
 */
function ashbpg_page_design_atts( $design ) {
    $raw = is_string( $design ) && '' !== $design ? json_decode( $design, true ) : null;
    if ( ! is_array( $raw ) || ! function_exists( 'ashbpg_preview_atts' ) ) {
        return array();
    }
    return array_filter(
        ashbpg_preview_atts( $raw ),
        function ( $value ) {
            return '' !== $value;
        }
    );
}

/**
 * Content for a new portfolio page: the block, or the shortcode when pages
 * are edited with the classic editor, with the design picked in Grid Studio.
 *
 * @param string $design JSON settings from Grid Studio, or empty for defaults.
 * @return string
 */
function ashbpg_portfolio_page_content( $design = '' ) {
    $atts = ashbpg_page_design_atts( $design );

    if ( function_exists( 'use_block_editor_for_post_type' ) && ! use_block_editor_for_post_type( 'page' ) ) {
        if ( ! $atts ) {
            return '[ashbi_portfolio filters="show" filter_by="collection"]';
        }
        $atts  += array( 'filter_by' => 'tag' );
        $pairs = array();
        foreach ( $atts as $key => $value ) {
            $pairs[] = $key . '="' . esc_attr( str_replace( array( '[', ']', '"' ), '', $value ) ) . '"';
        }
        return '[ashbi_portfolio ' . implode( ' ', $pairs ) . ']';
    }

    // Block attributes that differ from the block's defaults (block.json).
    $defaults   = array(
        'layout'     => 'grid',
        'look'       => 'minimal',
        'theme'      => 'light',
        'accent'     => '',
        'corners'    => '',
        'shadow'     => '',
        'font'       => '',
        'collection' => '',
        'artist'     => '',
        'heading'    => '',
    );
    $attributes = array();
    foreach ( $defaults as $key => $default ) {
        if ( isset( $atts[ $key ] ) && $default !== $atts[ $key ] ) {
            $attributes[ $key ] = $atts[ $key ];
        }
    }
    if ( isset( $atts['columns'] ) && 3 !== (int) $atts['columns'] ) {
        $attributes['columns'] = (int) $atts['columns'];
    }
    if ( isset( $atts['limit'] ) ) {
        $attributes['limit'] = (int) $atts['limit'];
    }
    if ( $atts && 'hide' === ( $atts['filters'] ?? 'show' ) ) {
        $attributes['filters'] = false;
    }
    if ( $atts && 'collection' !== ( $atts['filter_by'] ?? 'tag' ) ) {
        $attributes['filterBy'] = 'tag';
    }

    if ( ! $attributes ) {
        return '<!-- wp:ashbpg/portfolio /-->';
    }
    return '<!-- wp:ashbpg/portfolio ' . serialize_block_attributes( $attributes ) . ' /-->';
}

/**
 * Grid Studio URL with an optional result flag.
 *
 * @param string $result created|published|failed, or empty.
 * @return string
 */
function ashbpg_studio_url( $result = '' ) {
    $url = admin_url( 'edit.php?post_type=ashbpg_project&page=ashbi-portfolio-grid' );
    return $result ? add_query_arg( 'ashbpg_page', $result, $url ) : $url;
}

add_action( 'admin_post_ashbpg_create_page', 'ashbpg_handle_create_page' );
function ashbpg_handle_create_page() {
    if ( ! current_user_can( 'edit_pages' ) ) {
        wp_die( esc_html__( 'You do not have permission to create pages.', 'ashbi-portfolio-grid' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'ashbpg_create_page' );

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every setting is cleaned in ashbpg_page_design_atts().
    $design = isset( $_POST['design'] ) && is_string( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : '';

    $result = 'created';
    // A double click sends two requests at once. add_option() is atomic (the
    // option name is unique), so only one of them makes the page; a lock older
    // than a minute is from a request that died and is taken over.
    $lock = 'ashbpg_creating_page';
    if ( ! add_option( $lock, time(), '', false ) ) {
        if ( time() - (int) get_option( $lock, 0 ) < MINUTE_IN_SECONDS ) {
            wp_safe_redirect( ashbpg_studio_url( $result ) );
            exit;
        }
        update_option( $lock, time(), false );
    }
    if ( ! ashbpg_portfolio_page_id() ) {
        $id = wp_insert_post(
            array(
                'post_type'    => 'page',
                'post_status'  => 'draft',
                'post_title'   => __( 'Portfolio', 'ashbi-portfolio-grid' ),
                // wp_insert_post() unslashes, which would strip the \u0022
                // escapes from block attributes such as a quoted heading.
                'post_content' => wp_slash( ashbpg_portfolio_page_content( $design ) ),
            ),
            true
        );
        if ( is_wp_error( $id ) ) {
            $result = 'failed';
        } else {
            update_option( 'ashbpg_portfolio_page', (int) $id, false );
        }
    }
    delete_option( $lock );

    wp_safe_redirect( ashbpg_studio_url( $result ) );
    exit;
}

add_action( 'admin_post_ashbpg_publish_page', 'ashbpg_handle_publish_page' );
function ashbpg_handle_publish_page() {
    // Only ever the page this plugin made; a page ID in the request is ignored.
    $id = ashbpg_portfolio_page_id();
    if ( ! current_user_can( 'publish_pages' ) || ( $id && ! current_user_can( 'edit_post', $id ) ) ) {
        wp_die( esc_html__( 'You do not have permission to publish this page.', 'ashbi-portfolio-grid' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'ashbpg_publish_page' );

    $result = 'failed';
    if ( $id && ashbpg_portfolio_page_is_unpublished( $id ) ) {
        // wp_update_post(), not wp_publish_post(): it also gives the page its
        // slug, so it gets its own address under pretty permalinks.
        $updated = wp_update_post(
            array(
                'ID'          => $id,
                'post_status' => 'publish',
            ),
            true
        );
        $result = ! is_wp_error( $updated ) && 'publish' === get_post_status( $id ) ? 'published' : 'failed';
    }

    wp_safe_redirect( ashbpg_studio_url( $result ) );
    exit;
}

/**
 * The "Your portfolio page" panel on Grid Studio.
 */
function ashbpg_render_page_panel() {
    if ( ! current_user_can( 'edit_pages' ) ) {
        return;
    }
    $id = ashbpg_portfolio_page_id();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own redirect.
    $result = isset( $_GET['ashbpg_page'] ) ? sanitize_key( wp_unslash( $_GET['ashbpg_page'] ) ) : '';
    ?>
    <div class="ashbpg-studio__card ashbpg-studio__page">
        <?php if ( 'failed' === $result ) : ?>
            <p class="ashbpg-studio__page-note" role="alert"><?php esc_html_e( 'The page could not be saved. Please try again.', 'ashbi-portfolio-grid' ); ?></p>
        <?php elseif ( 'published' === $result ) : ?>
            <p class="ashbpg-studio__page-note" role="status"><?php esc_html_e( 'Your portfolio page is live.', 'ashbi-portfolio-grid' ); ?></p>
        <?php endif; ?>

        <?php if ( ! $id ) : ?>
            <h2><?php esc_html_e( 'Portfolio page', 'ashbi-portfolio-grid' ); ?></h2>
            <p><?php esc_html_e( 'Make a draft page with your grid on it, in the design you pick below. You can change it later in the page editor.', 'ashbi-portfolio-grid' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="ashbpg_create_page">
                <input type="hidden" name="design" id="ashbpg-page-design" value="">
                <?php wp_nonce_field( 'ashbpg_create_page' ); ?>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Create portfolio page', 'ashbi-portfolio-grid' ); ?></button>
            </form>
        <?php else :
            $status    = get_post_status( $id );
            $published = 'publish' === $status;
            $waiting   = ashbpg_portfolio_page_is_unpublished( $id );
            ?>
            <h2><?php echo esc_html( get_the_title( $id ) ); ?></h2>
            <p>
                <?php
                if ( $published ) {
                    esc_html_e( 'Your portfolio page is live.', 'ashbi-portfolio-grid' );
                } elseif ( 'private' === $status ) {
                    esc_html_e( 'Your portfolio page is private. Only logged-in editors can see it.', 'ashbi-portfolio-grid' );
                } elseif ( 'future' === $status ) {
                    esc_html_e( 'Your portfolio page is scheduled. It goes live on its publish date.', 'ashbi-portfolio-grid' );
                } else {
                    esc_html_e( 'Your portfolio page is a draft. Preview it, then publish when you are happy.', 'ashbi-portfolio-grid' );
                }
                ?>
            </p>
            <p class="ashbpg-studio__page-actions">
                <?php if ( $published ) : ?>
                    <a class="button" href="<?php echo esc_url( (string) get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'ashbi-portfolio-grid' ); ?></a>
                <?php else : ?>
                    <a class="button" href="<?php echo esc_url( (string) get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'ashbi-portfolio-grid' ); ?></a>
                <?php endif; ?>
                <?php if ( current_user_can( 'edit_post', $id ) ) : ?>
                    <a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit page', 'ashbi-portfolio-grid' ); ?></a>
                <?php endif; ?>
            </p>
            <?php if ( $waiting && current_user_can( 'publish_pages' ) && current_user_can( 'edit_post', $id ) ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="ashbpg_publish_page">
                    <?php wp_nonce_field( 'ashbpg_publish_page' ); ?>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Publish', 'ashbi-portfolio-grid' ); ?></button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}
