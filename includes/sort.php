<?php
/**
 * Ashbi Portfolio Grid — Sort Order screen
 *
 * Adds a "Sort Order" submenu under Projects where content managers set the
 * order of one Collection/Artist/status set, by dragging or with each item's
 * Move up / Move down buttons. Saves after every change via AJAX.
 *
 * Hooks:
 *   - admin_menu                 : register page
 *   - admin_enqueue_scripts      : enqueue jQuery UI Sortable + our CSS
 *   - wp_ajax_ashbpg_save_order  : persist new menu_order values
 *
 * Capability: edit_others_posts (global ordering affects every published item).
 * Nonce: ashbpg_sort_nonce (per-page scoped action).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'ashbpg_sort_register_page' );
function ashbpg_sort_register_page() {
    $GLOBALS['ashbpg_sort_hook'] = add_submenu_page(
        'edit.php?post_type=ashbpg_project',
        __( 'Sort Order', 'ashbi-portfolio-grid' ),
        __( 'Sort Order', 'ashbi-portfolio-grid' ),
        'edit_others_posts',
        'ashbpg-sort',
        'ashbpg_sort_render_page'
    );
}

add_action( 'admin_enqueue_scripts', 'ashbpg_sort_enqueue' );
function ashbpg_sort_enqueue( $hook ) {
    // Only on our page, identified by the hook suffix add_submenu_page()
    // returned (not a hard-coded name, which can differ between hosts).
    if ( empty( $GLOBALS['ashbpg_sort_hook'] ) || $GLOBALS['ashbpg_sort_hook'] !== $hook ) {
        return;
    }

    wp_enqueue_script( 'jquery-ui-sortable' );
    wp_enqueue_style(
        'ashbpg-sort',
        ASHBPG_URL . 'assets/css/sort.css',
        array(),
        ASHBPG_VERSION
    );
    wp_enqueue_script(
        'ashbpg-sort',
        ASHBPG_URL . 'assets/js/sort.js',
        array( 'jquery', 'jquery-ui-sortable' ),
        ASHBPG_VERSION,
        true
    );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter; every value is allow-listed or sanitized in ashbpg_sort_context_from_request(). Saving checks a nonce.
    $context = ashbpg_sort_context_from_request( $_GET );
    wp_localize_script( 'ashbpg-sort', 'AshbiPortfolioGridSort', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'ashbpg_sort_nonce' ),
        'context' => array(
            'postStatus' => $context['post_status'],
            'collection' => $context['collection'],
            'artist'     => $context['artist'],
        ),
        'i18n'    => array(
            'saving'   => __( 'Saving…', 'ashbi-portfolio-grid' ),
            'saved'    => __( 'Saved', 'ashbi-portfolio-grid' ),
            'error'    => __( 'Could not save order. Refresh and try again.', 'ashbi-portfolio-grid' ),
            'untitled' => __( '(untitled)', 'ashbi-portfolio-grid' ),
            /* translators: %s: project title. */
            'moveUp'   => __( 'Move “%s” up', 'ashbi-portfolio-grid' ),
            /* translators: %s: project title. */
            'moveDown' => __( 'Move “%s” down', 'ashbi-portfolio-grid' ),
            /* translators: 1: project title, 2: new position, 3: number of projects. */
            'moved'    => __( '“%1$s” moved to position %2$s of %3$s.', 'ashbi-portfolio-grid' ),
        ),
    ) );
}

/**
 * Normalize the independently sortable portfolio set selected by an editor.
 */
function ashbpg_sort_context_from_request( $source ) {
    $allowed_statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
    $raw_status       = isset( $source['post_status'] ) && is_scalar( $source['post_status'] ) ? wp_unslash( $source['post_status'] ) : 'publish';
    $raw_collection   = isset( $source['collection'] ) && is_scalar( $source['collection'] ) ? wp_unslash( $source['collection'] ) : '';
    $raw_artist       = isset( $source['artist'] ) && is_scalar( $source['artist'] ) ? wp_unslash( $source['artist'] ) : '';
    $post_status      = sanitize_key( $raw_status );
    if ( ! in_array( $post_status, $allowed_statuses, true ) ) {
        $post_status = 'publish';
    }

    return array(
        'post_status' => $post_status,
        'collection'  => sanitize_title( $raw_collection ),
        'artist'      => sanitize_title( $raw_artist ),
    );
}

/**
 * Build the query for one sortable collection/artist/status set.
 */
function ashbpg_sort_query_args( $context, $fields = '' ) {
    $args = array(
        'post_type'      => 'ashbpg_project',
        'post_status'    => $context['post_status'],
        'posts_per_page' => -1,
        // Same order as the grid, ties included (see ashbpg_work_shortcode()).
        'orderby'        => array(
            'menu_order' => 'DESC',
            'date'       => 'DESC',
            'ID'         => 'DESC',
        ),
        'no_found_rows'  => true,
    );

    if ( $fields ) {
        $args['fields'] = $fields;
    }

    $tax_query = array();
    if ( $context['collection'] ) {
        $tax_query[] = array(
            'taxonomy' => 'ashbpg_collection',
            'field'    => 'slug',
            'terms'    => $context['collection'],
        );
    }
    if ( $context['artist'] ) {
        $tax_query[] = array(
            'taxonomy' => 'ashbpg_artist',
            'field'    => 'slug',
            'terms'    => $context['artist'],
        );
    }
    if ( $tax_query ) {
        if ( count( $tax_query ) > 1 ) {
            $tax_query['relation'] = 'AND';
        }
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Needed to order one Collection or Artist; admin-only.
        $args['tax_query'] = $tax_query;
    }

    return $args;
}

function ashbpg_sort_render_page() {
    if ( ! current_user_can( 'edit_others_posts' ) ) {
        wp_die( esc_html__( 'You do not have permission to reorder portfolio items.', 'ashbi-portfolio-grid' ) );
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter; every value is allow-listed or sanitized in ashbpg_sort_context_from_request(). Saving checks a nonce.
    $context     = ashbpg_sort_context_from_request( $_GET );
    $items       = get_posts( ashbpg_sort_query_args( $context ) );
    $collections = get_terms(
        array(
            'taxonomy'   => 'ashbpg_collection',
            'hide_empty' => false,
        )
    );
    $artists     = get_terms(
        array(
            'taxonomy'   => 'ashbpg_artist',
            'hide_empty' => false,
        )
    );
    if ( is_wp_error( $collections ) ) {
        $collections = array();
    }
    if ( is_wp_error( $artists ) ) {
        $artists = array();
    }

    ?>
    <div class="wrap ashbpg-sort-wrap">
        <h1><?php esc_html_e( 'Sort Portfolio Order', 'ashbi-portfolio-grid' ); ?></h1>
        <p class="description">
            <?php esc_html_e( 'Choose one portfolio set, then drag its items, or use Move up and Move down, into display order. Top of the list = first in that grid. Saves automatically.', 'ashbi-portfolio-grid' ); ?>
        </p>

        <form class="ashbpg-sort-filters" method="get">
            <input type="hidden" name="post_type" value="ashbpg_project">
            <input type="hidden" name="page" value="ashbpg-sort">
            <label>
                <span><?php esc_html_e( 'Status', 'ashbi-portfolio-grid' ); ?></span>
                <select name="post_status">
                    <?php foreach ( array( 'publish' => __( 'Published', 'ashbi-portfolio-grid' ), 'draft' => __( 'Draft', 'ashbi-portfolio-grid' ), 'pending' => __( 'Pending', 'ashbi-portfolio-grid' ), 'private' => __( 'Private', 'ashbi-portfolio-grid' ), 'future' => __( 'Scheduled', 'ashbi-portfolio-grid' ) ) as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $context['post_status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e( 'Collection', 'ashbi-portfolio-grid' ); ?></span>
                <select name="collection">
                    <option value=""><?php esc_html_e( 'All collections', 'ashbi-portfolio-grid' ); ?></option>
                    <?php foreach ( $collections as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $context['collection'], $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e( 'Artist', 'ashbi-portfolio-grid' ); ?></span>
                <select name="artist">
                    <option value=""><?php esc_html_e( 'All artists', 'ashbi-portfolio-grid' ); ?></option>
                    <?php foreach ( $artists as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $context['artist'], $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="button" type="submit"><?php esc_html_e( 'Load set', 'ashbi-portfolio-grid' ); ?></button>
        </form>

        <?php if ( empty( $items ) ) : ?>
            <p><?php esc_html_e( 'No portfolio items found in this set.', 'ashbi-portfolio-grid' ); ?></p>
        <?php else : ?>
            <ul id="ashbpg-sort-list" class="ashbpg-sort-list" aria-label="<?php esc_attr_e( 'Sortable portfolio items', 'ashbi-portfolio-grid' ); ?>">
                <?php foreach ( $items as $item ) :
                    $thumb      = get_the_post_thumbnail_url( $item->ID, 'thumbnail' );
                    $edit_link  = get_edit_post_link( $item->ID, 'raw' );
                    $title      = get_the_title( $item->ID );
                    $name       = $title ? $title : __( '(untitled)', 'ashbi-portfolio-grid' );
                    /* translators: %s: project title. */
                    $up_label   = sprintf( __( 'Move “%s” up', 'ashbi-portfolio-grid' ), $name );
                    /* translators: %s: project title. */
                    $down_label = sprintf( __( 'Move “%s” down', 'ashbi-portfolio-grid' ), $name );
                    ?>
                    <li class="ashbpg-sort-item" data-id="<?php echo esc_attr( $item->ID ); ?>" data-title="<?php echo esc_attr( $name ); ?>">
                        <span class="ashbpg-sort-handle" aria-hidden="true">⋮⋮</span>
                        <span class="ashbpg-sort-thumb">
                            <?php if ( $thumb ) : ?>
                                <img src="<?php echo esc_url( $thumb ); ?>" alt="" />
                            <?php else : ?>
                                <span class="ashbpg-sort-thumb-placeholder"></span>
                            <?php endif; ?>
                        </span>
                        <span class="ashbpg-sort-title">
                            <?php echo $title ? esc_html( $title ) : '<em>' . esc_html__( '(untitled)', 'ashbi-portfolio-grid' ) . '</em>'; ?>
                        </span>
                        <span class="ashbpg-sort-meta">#<?php echo (int) $item->menu_order; ?></span>
                        <span class="ashbpg-sort-actions">
                            <button type="button" class="button button-small ashbpg-sort-move" data-direction="up" aria-label="<?php echo esc_attr( $up_label ); ?>"><span aria-hidden="true">↑</span> <?php esc_html_e( 'Up', 'ashbi-portfolio-grid' ); ?></button>
                            <button type="button" class="button button-small ashbpg-sort-move" data-direction="down" aria-label="<?php echo esc_attr( $down_label ); ?>"><span aria-hidden="true">↓</span> <?php esc_html_e( 'Down', 'ashbi-portfolio-grid' ); ?></button>
                            <?php if ( $edit_link ) : ?>
                                <a href="<?php echo esc_url( $edit_link ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'ashbi-portfolio-grid' ); ?></a>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div id="ashbpg-sort-status" class="ashbpg-sort-status" role="status" aria-live="polite"></div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * AJAX: persist new menu_order values.
 *
 * Expects: $_POST['nonce'], $_POST['order'] = "12,11,10,..."
 */
add_action( 'wp_ajax_ashbpg_save_order', 'ashbpg_sort_save_order' );
function ashbpg_sort_save_order() {
    check_ajax_referer( 'ashbpg_sort_nonce', 'nonce' );

    if ( ! current_user_can( 'edit_others_posts' ) ) {
        wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
    }

    $raw = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '';
    if ( $raw === '' ) {
        wp_send_json_error( array( 'message' => 'empty' ), 400 );
    }

    $ids = array_values( array_unique( wp_parse_id_list( $raw ) ) );
    if ( empty( $ids ) ) {
        wp_send_json_error( array( 'message' => 'invalid' ), 400 );
    }

    $context = ashbpg_sort_context_from_request( $_POST );

    // Require the complete current scoped set. This prevents a stale or
    // tampered request from creating duplicate menu_order values or silently
    // omitting a project from that collection/artist/status view.
    $existing = array();
    foreach ( get_posts( ashbpg_sort_query_args( $context ) ) as $post ) {
        $existing[ (int) $post->ID ] = (int) $post->menu_order;
    }
    $expected_ids = array_keys( $existing );

    $submitted_set = $ids;
    sort( $submitted_set, SORT_NUMERIC );
    sort( $expected_ids, SORT_NUMERIC );
    if ( $submitted_set !== $expected_ids ) {
        wp_send_json_error( array( 'message' => 'stale_or_invalid_order' ), 409 );
    }

    foreach ( $ids as $id ) {
        if ( ! current_user_can( 'edit_post', $id ) ) {
            wp_send_json_error( array( 'message' => 'forbidden_post' ), 403 );
        }
    }

    // Reuse this set's own menu_order values in the new order, so projects
    // in other Collections' and Artists' grids keep their places.
    $orders  = ashbpg_sort_assign_orders( $ids, $existing );
    $updated = 0;
    foreach ( $orders as $id => $menu_order ) {
        if ( $existing[ $id ] === $menu_order ) {
            continue;
        }
        $result = wp_update_post( array(
            'ID'         => $id,
            'menu_order' => $menu_order,
        ), true );
        if ( ! is_wp_error( $result ) ) {
            $updated++;
        }
    }

    wp_send_json_success( array(
        'updated' => $updated,
        'total'   => count( $ids ),
        'orders'  => $orders,
    ) );
}

/**
 * New menu_order values for one set: the set's existing values, highest
 * first, handed out in the new order. Ties (new projects are all 0) are
 * spread upwards from the lowest value so the new order sticks.
 *
 * @param int[]           $ids      Project IDs in their new order, first = top.
 * @param array<int, int> $existing Project ID => current menu_order.
 * @return array<int, int> Project ID => new menu_order, in list order.
 */
function ashbpg_sort_assign_orders( $ids, $existing ) {
    $values = array_values( array_map( 'intval', $existing ) );
    rsort( $values, SORT_NUMERIC );
    for ( $i = count( $values ) - 2; $i >= 0; $i-- ) {
        $values[ $i ] = max( $values[ $i ], $values[ $i + 1 ] + 1 );
    }

    $orders = array();
    foreach ( array_values( $ids ) as $index => $id ) {
        $orders[ (int) $id ] = $values[ $index ];
    }
    return $orders;
}
