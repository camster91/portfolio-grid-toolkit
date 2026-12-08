<?php
/**
 * Deleting the plugin removes its own settings under both the 1.x and the
 * current names, on every site of a network, and keeps the site's content.
 */

define( 'ABSPATH', __DIR__ );
define( 'WP_UNINSTALL_PLUGIN', 'ashbi-portfolio-grid/ashbi-portfolio-grid.php' );

$ashbpg_test_multisite = false;
$ashbpg_test_blog      = 1;
$ashbpg_test_deleted   = array();
$ashbpg_test_switches  = array();

function is_multisite() { global $ashbpg_test_multisite; return $ashbpg_test_multisite; }
function get_sites( $args ) {
    if ( 'ids' !== ( $args['fields'] ?? '' ) ) {
        throw new LogicException( 'Expected site IDs only.' );
    }
    return array( 1, 2, 3 );
}
function switch_to_blog( $id ) { global $ashbpg_test_blog, $ashbpg_test_switches; $ashbpg_test_blog = $id; $ashbpg_test_switches[] = $id; }
function restore_current_blog() { global $ashbpg_test_blog; $ashbpg_test_blog = 1; }
function delete_option( $name ) { global $ashbpg_test_deleted, $ashbpg_test_blog; $ashbpg_test_deleted[ $ashbpg_test_blog ][] = 'option:' . $name; }
function delete_transient( $name ) { global $ashbpg_test_deleted, $ashbpg_test_blog; $ashbpg_test_deleted[ $ashbpg_test_blog ][] = 'transient:' . $name; }
function wp_clear_scheduled_hook( $hook ) { global $ashbpg_test_deleted, $ashbpg_test_blog; $ashbpg_test_deleted[ $ashbpg_test_blog ][] = 'cron:' . $hook; }
function wp_delete_post() { throw new LogicException( 'Uninstall must not delete projects.' ); }
function wp_delete_term() { throw new LogicException( 'Uninstall must not delete terms.' ); }

$expected = array(
    'option:ashbpg_db_version',
    'option:ashbpg_migration_status',
    'option:ashbpg_migration_lock',
    'transient:ashbpg_migration_lock', // Lock used by unreleased 1.2 development builds.
    'cron:ashbpg_migration_continue',
    'option:ashbpg_collection_children',
    'option:portfolio_collection_children',
    'option:ashbpg_portfolio_page',
    'option:ashbpg_creating_page',
);

function ashbpg_uninstall_test_check( $deleted, $expected, $label ) {
    $missing = array_diff( $expected, (array) $deleted );
    if ( $missing ) {
        fwrite( STDERR, "{$label}: uninstall did not remove " . implode( ', ', $missing ) . "\n" );
        exit( 1 );
    }
}

require dirname( __DIR__ ) . '/uninstall.php';
ashbpg_uninstall_test_check( $ashbpg_test_deleted[1] ?? array(), $expected, 'Single site' );
if ( array( 1 ) !== array_keys( $ashbpg_test_deleted ) ) {
    fwrite( STDERR, "A single site must not switch blogs.\n" );
    exit( 1 );
}

// Multisite: every site has its own options table.
$ashbpg_test_multisite = true;
$ashbpg_test_deleted   = array();
ashbpg_uninstall_site_cleanup_all();
foreach ( array( 1, 2, 3 ) as $blog_id ) {
    ashbpg_uninstall_test_check( $ashbpg_test_deleted[ $blog_id ] ?? array(), $expected, "Site {$blog_id}" );
}
if ( 1 !== $ashbpg_test_blog ) {
    fwrite( STDERR, "Uninstall must restore the current site.\n" );
    exit( 1 );
}

echo "Uninstall contract passed.\n";
