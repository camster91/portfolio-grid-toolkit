<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes the plugin's own bookkeeping (its data version, migration status,
 * migration lock, any scheduled migration step and which page is the
 * portfolio page)
 * and the term hierarchy cache WordPress keeps for its Collections, under both
 * the current names and the generic names used up to 1.1.0, on every site of a
 * network. Projects, their credits, Collections and Artists are the site's
 * content and stay in place.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Remove the plugin's settings from the current site.
 */
function ashbpg_uninstall_site_cleanup() {
    delete_option( 'ashbpg_db_version' );
    delete_option( 'ashbpg_migration_status' );
    delete_option( 'ashbpg_migration_lock' );
    delete_transient( 'ashbpg_migration_lock' ); // Lock used by earlier development builds.
    wp_clear_scheduled_hook( 'ashbpg_migration_continue' );
    // Hierarchy caches WordPress stores as "{taxonomy}_children".
    delete_option( 'ashbpg_collection_children' );
    delete_option( 'portfolio_collection_children' );
    // The page itself is the site's content and stays.
    delete_option( 'ashbpg_portfolio_page' );
    delete_option( 'ashbpg_creating_page' );
}

/**
 * Clean up this site, or every site of a multisite network.
 */
function ashbpg_uninstall_site_cleanup_all() {
    if ( ! is_multisite() ) {
        ashbpg_uninstall_site_cleanup();
        return;
    }
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ashbpg_site_id ) {
        switch_to_blog( (int) $ashbpg_site_id );
        ashbpg_uninstall_site_cleanup();
        restore_current_blog();
    }
}

ashbpg_uninstall_site_cleanup_all();
