<?php
/**
 * One-time move from the 1.x generic names to the plugin's own `ashbpg_` names.
 *
 * Up to 1.1.0 projects were stored as the `portfolio` post type, grouped by the
 * `portfolio_collection` and `portfolio_artist` taxonomies, with credits in
 * meta keys such as `client` and `video_link`. Those names are shared with many
 * themes and plugins, so they are renamed in place:
 *
 * - each project row's post_type, in batches, with its own meta keys renamed
 *   first (meta on any other post is never touched);
 * - the taxonomy column of the Collection and Artist term rows, so term IDs,
 *   slugs, hierarchy, counts and assignments stay the same;
 * - navigation menu items that point at a project.
 *
 * Shortcodes are not renamed (`[ashbi_portfolio]`, and `[pgtk_work]` from 1.0,
 * keep working), and projects have never had public URLs, so no content or
 * links need rewriting.
 *
 * The migration runs on `init` until it is done, one batch per request, and
 * records ASHBPG_DB_VERSION in the `ashbpg_db_version` option so it never runs
 * again. Each site of a multisite network has its own tables and option, so
 * each site migrates itself on its own first requests after the update.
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

add_action( 'init', 'ashbpg_maybe_migrate', 30 );
/**
 * Run the next migration step if this site's data is older than the code.
 */
function ashbpg_maybe_migrate() {
    if ( (int) get_option( 'ashbpg_db_version', 0 ) >= ASHBPG_DB_VERSION ) {
        return;
    }
    if ( get_transient( 'ashbpg_migration_lock' ) ) {
        return;
    }
    set_transient( 'ashbpg_migration_lock', 1, MINUTE_IN_SECONDS );

    try {
        if ( ashbpg_migrate_legacy_names( ashbpg_migration_batch_size() ) ) {
            update_option( 'ashbpg_db_version', ASHBPG_DB_VERSION );
            flush_rewrite_rules( false );
        }
    } finally {
        delete_transient( 'ashbpg_migration_lock' );
    }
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
        $max_id = max( $ids );
        foreach ( $map['meta_keys'] as $old_key => $new_key ) {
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
