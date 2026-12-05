<?php
/**
 * Optional, one-time move from the 1.x generic names to the plugin's own
 * `ashbpg_` names.
 *
 * Up to 1.1.0 projects were stored as the `portfolio` post type, grouped by the
 * `portfolio_collection` and `portfolio_artist` taxonomies, with credits in
 * meta keys such as `client` and `video_link`. Those names are shared with many
 * themes and plugins, so this plugin cannot tell its old projects from another
 * theme's or plugin's. Nothing is therefore moved on its own:
 *
 * - A site with no `portfolio` posts and no Collection or Artist terms (every
 *   new install) is marked current on activation or its first load.
 * - A site with such data shows administrators a notice on the dashboard and
 *   the Projects screens: "Move them over?" or "Not mine". It warns when
 *   another theme or plugin registers `portfolio` right now.
 * - "Move them over" (nonce- and capability-checked) renames the data in
 *   place, in batches: each project row's post_type, with its own meta keys
 *   (and their ACF `_key` references) renamed first; the taxonomy column of
 *   the term rows, so term IDs, slugs, hierarchy and assignments stay; and
 *   menu items that point at a project. It runs in that admin request, then
 *   continues in WP-Cron or from the notice's Continue button.
 * - "Not mine" marks the site current and touches nothing.
 *
 * Shortcodes are not renamed (`[ashbi_portfolio]`, and `[pgtk_work]` from 1.0,
 * keep working), and projects have never had public URLs, so no content or
 * links need rewriting. Each site of a multisite network has its own tables
 * and options, so each site decides for itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'ASHBPG_DB_VERSION' ) ) {
    define( 'ASHBPG_DB_VERSION', 2 );
}

/**
 * Old name => new name, for everything renamed in data version 2.
 *
 * @return array{post_types:array<string,string>,taxonomies:array<string,string>,meta_keys:array<string,string>}
 */
function ashbpg_legacy_name_map() {
    return array(
        'post_types' => array( 'portfolio' => 'ashbpg_project' ),
        'taxonomies' => array(
            'portfolio_collection' => 'ashbpg_collection',
            'portfolio_artist'     => 'ashbpg_artist',
        ),
        'meta_keys'  => array(
            'subtitle'          => 'ashbpg_subtitle',
            'video_link'        => 'ashbpg_video_link',
            'client'            => 'ashbpg_client',
            'agency'            => 'ashbpg_agency',
            'director'          => 'ashbpg_director',
            'editor'            => 'ashbpg_editor',
            'production_credit' => 'ashbpg_production_credit',
            // Read-only fallbacks from sites that used ACF fields before 1.0.
            'image'             => 'ashbpg_legacy_image',
            'portfolio_text'    => 'ashbpg_legacy_credits',
        ),
    );
}

/**
 * How many projects to convert per request.
 *
 * @return int
 */
function ashbpg_migration_batch_size() {
    $size = (int) apply_filters( 'ashbpg_migration_batch_size', 200 );
    return $size > 0 ? $size : 200;
}

/**
 * Longest a request spends moving projects before handing over to cron.
 *
 * @return int Seconds. 0 runs one batch per request.
 */
function ashbpg_migration_time_limit() {
    return max( 0, (int) apply_filters( 'ashbpg_migration_time_limit', 15 ) );
}

/**
 * How much 1.x-style data the site holds.
 *
 * @return array{projects:int,terms:int}
 */
function ashbpg_legacy_counts() {
    global $wpdb;
    $map        = ashbpg_legacy_name_map();
    $taxonomies = array_keys( $map['taxonomies'] );

    return array(
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts rows of every status for a post type that may not be registered; runs once per site, then only on the migration notice.
        'projects' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, 'portfolio' ) ),
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts terms of taxonomies that are no longer registered; runs once per site, then only on the migration notice.
        'terms'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE taxonomy IN ( %s, %s )', $wpdb->term_taxonomy, $taxonomies[0], $taxonomies[1] ) ),
    );
}

/**
 * Whether this site's data is already at the current version.
 *
 * @return bool
 */
function ashbpg_data_is_current() {
    return (int) get_option( 'ashbpg_db_version', 0 ) >= ASHBPG_DB_VERSION;
}

/**
 * Record that the site's data is current, whatever was decided.
 *
 * @param string $status done, dismissed or fresh.
 */
function ashbpg_mark_data_current( $status ) {
    update_option( 'ashbpg_db_version', ASHBPG_DB_VERSION );
    update_option( 'ashbpg_migration_status', $status );
    wp_clear_scheduled_hook( 'ashbpg_migration_continue' );
}

add_action( 'init', 'ashbpg_check_data_version', 30 );
/**
 * On activation and on load: mark a site with nothing to move as current,
 * or flag a site with 1.x-style data for an administrator to decide.
 * Never moves anything.
 */
function ashbpg_check_data_version() {
    if ( ashbpg_data_is_current() ) {
        return;
    }
    if ( in_array( get_option( 'ashbpg_migration_status' ), array( 'pending', 'running' ), true ) ) {
        return;
    }
    $counts = ashbpg_legacy_counts();
    if ( 0 === $counts['projects'] && 0 === $counts['terms'] ) {
        ashbpg_mark_data_current( 'fresh' );
        return;
    }
    update_option( 'ashbpg_migration_status', 'pending' );
}

/**
 * Take the migration lock with one atomic INSERT IGNORE, as WordPress core's
 * own upgrader lock does. add_option() is not atomic: it upserts with
 * ON DUPLICATE KEY UPDATE, so two requests could both "win". A lock left by
 * a request that crashed expires after ten minutes.
 *
 * @return bool Whether this request holds the lock.
 */
function ashbpg_migration_lock() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, as WP_Upgrader::create_lock(); no API inserts only if missing.
    $inserted = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, \'off\' )', $wpdb->options, 'ashbpg_migration_lock', (string) time() ) );
    if ( $inserted ) {
        return true;
    }
    $since = (int) get_option( 'ashbpg_migration_lock', 0 );
    if ( $since && $since < time() - 10 * MINUTE_IN_SECONDS ) {
        delete_option( 'ashbpg_migration_lock' );
        return ashbpg_migration_lock();
    }
    return false;
}

/**
 * Move projects in batches until done or out of time. Only call after an
 * administrator chose to move (status "running").
 *
 * @return bool True when everything has moved.
 */
function ashbpg_migration_run() {
    if ( ashbpg_data_is_current() || 'running' !== get_option( 'ashbpg_migration_status' ) ) {
        return ashbpg_data_is_current();
    }
    if ( ! ashbpg_migration_lock() ) {
        return false;
    }

    $done = false;
    try {
        $deadline = microtime( true ) + ashbpg_migration_time_limit();
        do {
            $done = ashbpg_migrate_legacy_names( ashbpg_migration_batch_size() );
        } while ( ! $done && microtime( true ) < $deadline );

        if ( $done ) {
            ashbpg_mark_data_current( 'done' );
            flush_rewrite_rules( false );
        } elseif ( ! wp_next_scheduled( 'ashbpg_migration_continue' ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'ashbpg_migration_continue' );
        }
    } finally {
        delete_option( 'ashbpg_migration_lock' );
    }
    return $done;
}

add_action( 'ashbpg_migration_continue', 'ashbpg_migration_cron' );
/**
 * WP-Cron: continue a move an administrator started.
 */
function ashbpg_migration_cron() {
    ashbpg_migration_run();
}

/**
 * Stop unless the request carries the right nonce and the user is an
 * administrator.
 *
 * @param string $action Nonce action.
 */
function ashbpg_migration_check_request( $action ) {
    check_admin_referer( $action );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to move portfolio projects.', 'ashbi-portfolio-grid' ), '', array( 'response' => 403 ) );
    }
}

/**
 * Send the administrator back to where they clicked.
 */
function ashbpg_migration_redirect_back() {
    $back = wp_get_referer();
    wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=ashbpg_project' ) );
    exit;
}

add_action( 'admin_post_ashbpg_migrate', 'ashbpg_handle_migration_start' );
/**
 * "Move them over" (and "Continue"): start or continue the move.
 */
function ashbpg_handle_migration_start() {
    ashbpg_migration_check_request( 'ashbpg_migrate' );
    if ( ! ashbpg_data_is_current() && in_array( get_option( 'ashbpg_migration_status' ), array( 'pending', 'running' ), true ) ) {
        update_option( 'ashbpg_migration_status', 'running' );
        ashbpg_migration_run();
    }
    ashbpg_migration_redirect_back();
}

add_action( 'admin_post_ashbpg_migrate_dismiss', 'ashbpg_handle_migration_dismiss' );
/**
 * "Not mine": mark the site current and leave every row alone.
 */
function ashbpg_handle_migration_dismiss() {
    ashbpg_migration_check_request( 'ashbpg_migrate_dismiss' );
    if ( ! ashbpg_data_is_current() && 'running' !== get_option( 'ashbpg_migration_status' ) ) {
        ashbpg_mark_data_current( 'dismissed' );
    }
    ashbpg_migration_redirect_back();
}

add_action( 'admin_notices', 'ashbpg_migration_notice' );
/**
 * Ask administrators, on the dashboard and the Projects screens, whether
 * 1.x-style data is theirs to move.
 */
function ashbpg_migration_notice() {
    if ( ashbpg_data_is_current() || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $status = get_option( 'ashbpg_migration_status' );
    if ( ! in_array( $status, array( 'pending', 'running' ), true ) ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ( 'dashboard' !== $screen->id && 'ashbpg_project' !== $screen->post_type ) ) {
        return;
    }

    $counts = ashbpg_legacy_counts();
    if ( 0 === $counts['projects'] && 0 === $counts['terms'] ) {
        // Whatever was there is gone (moved, or deleted by its owner).
        ashbpg_mark_data_current( 'running' === $status ? 'done' : 'fresh' );
        return;
    }
    $action_url = admin_url( 'admin-post.php' );
    ?>
    <div class="notice notice-warning ashbpg-migration-notice">
        <?php if ( 'running' === $status ) : ?>
            <p>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: number of projects still to move. */
                        _n( 'Moving your projects to Ashbi Portfolio Grid: %s project left.', 'Moving your projects to Ashbi Portfolio Grid: %s projects left.', $counts['projects'], 'ashbi-portfolio-grid' ),
                        number_format_i18n( $counts['projects'] )
                    )
                );
                ?>
            </p>
            <form method="post" action="<?php echo esc_url( $action_url ); ?>">
                <input type="hidden" name="action" value="ashbpg_migrate">
                <?php wp_nonce_field( 'ashbpg_migrate' ); ?>
                <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Continue now', 'ashbi-portfolio-grid' ); ?></button></p>
            </form>
        <?php else : ?>
            <p><strong>
                <?php
                if ( $counts['projects'] ) {
                    echo esc_html(
                        sprintf(
                            /* translators: %s: number of projects found. */
                            _n( 'Found %s project from an earlier version of Ashbi Portfolio Grid. Move it over?', 'Found %s projects from an earlier version of Ashbi Portfolio Grid. Move them over?', $counts['projects'], 'ashbi-portfolio-grid' ),
                            number_format_i18n( $counts['projects'] )
                        )
                    );
                } else {
                    esc_html_e( 'Found Collections or Artists from an earlier version of Ashbi Portfolio Grid. Move them over?', 'ashbi-portfolio-grid' );
                }
                ?>
            </strong></p>
            <p><?php esc_html_e( 'Earlier versions stored projects as “portfolio” posts with “portfolio_collection” and “portfolio_artist” terms. Moving gives them the plugin’s own names so they show in your grids again. Content, order and IDs stay the same.', 'ashbi-portfolio-grid' ); ?></p>
            <?php if ( post_type_exists( 'portfolio' ) || taxonomy_exists( 'portfolio_collection' ) || taxonomy_exists( 'portfolio_artist' ) ) : ?>
                <p><strong><?php esc_html_e( 'Warning:', 'ashbi-portfolio-grid' ); ?></strong>
                <?php esc_html_e( 'another theme or plugin on this site registers the “portfolio” post type (or its Collections or Artists) right now. If these posts belong to it, moving them takes them away from it and it will stop showing them. If they are not from this plugin, choose “Not mine”.', 'ashbi-portfolio-grid' ); ?></p>
            <?php endif; ?>
            <div class="ashbpg-migration-actions" style="display:flex;gap:8px;margin:0 0 10px">
                <form method="post" action="<?php echo esc_url( $action_url ); ?>">
                    <input type="hidden" name="action" value="ashbpg_migrate">
                    <?php wp_nonce_field( 'ashbpg_migrate' ); ?>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Move them over', 'ashbi-portfolio-grid' ); ?></button>
                </form>
                <form method="post" action="<?php echo esc_url( $action_url ); ?>">
                    <input type="hidden" name="action" value="ashbpg_migrate_dismiss">
                    <?php wp_nonce_field( 'ashbpg_migrate_dismiss' ); ?>
                    <button type="submit" class="button"><?php esc_html_e( 'Not mine — dismiss', 'ashbi-portfolio-grid' ); ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Convert up to $batch_size legacy projects. Safe to repeat: every statement
 * only matches rows that still carry an old name.
 *
 * @param int $batch_size Projects to convert in this call.
 * @return bool True when nothing is left to convert.
 */
function ashbpg_migrate_legacy_names( $batch_size ) {
    global $wpdb;
    $map = ashbpg_legacy_name_map();

    // Terms: rename the taxonomy on each term row; IDs and assignments stay.
    foreach ( $map['taxonomies'] as $old => $new ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; no API renames a taxonomy.
        $term_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s', $wpdb->term_taxonomy, $old ) );
        if ( $term_ids ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; caches are cleared below.
            $wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => $new ), array( 'taxonomy' => $old ) );
            clean_term_cache( array_map( 'intval', $term_ids ), $new );
        }
        delete_option( $old . '_children' );
        clean_taxonomy_cache( $new );
    }

    // Projects: one batch of post IDs per call. Each batch renames its meta
    // keys, then its post type, so an interrupted batch is picked up again.
    $done = true;
    foreach ( $map['post_types'] as $old_type => $new_type ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration over every post status.
        $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s ORDER BY ID ASC LIMIT %d', $wpdb->posts, $old_type, $batch_size ) );
        $ids = array_filter( array_map( 'absint', (array) $ids ) );
        if ( ! $ids ) {
            continue;
        }
        if ( count( $ids ) >= $batch_size ) {
            $done = false;
        }

        // The batch is every remaining project up to the highest ID selected,
        // so each statement is fully prepared and scoped to that batch.
        $max_id    = max( $ids );
        $meta_keys = $map['meta_keys'];
        // ACF keeps a "_{key}" reference to its field next to each value.
        foreach ( $map['meta_keys'] as $old_key => $new_key ) {
            $meta_keys[ '_' . $old_key ] = '_' . $new_key;
        }
        foreach ( $meta_keys as $old_key => $new_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration scoped to this batch's projects.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE meta_key = %s AND post_id IN ( SELECT ID FROM %i WHERE post_type = %s AND ID <= %d )', $wpdb->postmeta, $new_key, $old_key, $wpdb->posts, $old_type, $max_id ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration scoped to this batch's projects.
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_type = %s WHERE post_type = %s AND ID <= %d', $wpdb->posts, $new_type, $old_type, $max_id ) );

        foreach ( $ids as $id ) {
            clean_post_cache( $id );
        }
    }

    if ( ! $done ) {
        return false;
    }

    // Menu items that link to a project follow it to the new post type.
    foreach ( $map['post_types'] as $old_type => $new_type ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-time data migration.
        $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new_type ), array( 'meta_key' => '_menu_item_object', 'meta_value' => $old_type ) );
    }

    return true;
}
