<?php
/**
 * Contract tests for the global portfolio sort endpoint.
 */

define( 'ABSPATH', __DIR__ );

$ashbpg_test_published_ids = array( 1, 2, 3 );
$ashbpg_test_denied_ids    = array();
$ashbpg_test_updates       = array();

function add_action() {}
$ashbpg_test_sort_enqueued = array();
$ashbpg_test_submenu_parents = array();
function add_submenu_page( $parent ) { global $ashbpg_test_submenu_parents; $ashbpg_test_submenu_parents[] = $parent; return 'ashbpg_project_page_ashbpg-sort'; }
function __( $text ) { return $text; }
function admin_url( $path = '' ) { return '/wp-admin/' . $path; }
function wp_create_nonce() { return 'nonce'; }
function wp_enqueue_script( $handle ) { global $ashbpg_test_sort_enqueued; $ashbpg_test_sort_enqueued[] = $handle; }
function wp_enqueue_style( $handle ) { global $ashbpg_test_sort_enqueued; $ashbpg_test_sort_enqueued[] = $handle; }
function wp_localize_script() {}
function is_admin() { return true; }
function check_ajax_referer() { return true; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return (string) $value; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $value ) ); }
function sanitize_title( $value ) { return preg_replace( '/[^a-z0-9-]+/', '-', strtolower( trim( (string) $value ) ) ); }
function wp_parse_id_list( $value ) {
    return array_values( array_filter( array_map( 'intval', explode( ',', (string) $value ) ) ) );
}
function get_posts() {
    global $ashbpg_test_published_ids;
    return $ashbpg_test_published_ids;
}
function current_user_can( $capability, $post_id = 0 ) {
    global $ashbpg_test_denied_ids;
    if ( 'edit_others_posts' === $capability ) {
        return true;
    }
    return 'edit_post' !== $capability || ! in_array( (int) $post_id, $ashbpg_test_denied_ids, true );
}
function wp_update_post( $post ) {
    global $ashbpg_test_updates;
    $ashbpg_test_updates[] = $post;
    return $post['ID'];
}
function is_wp_error() { return false; }
function wp_send_json_error( $data, $status = 400 ) {
    throw new RuntimeException( 'error:' . $data['message'] . ':' . $status );
}
function wp_send_json_success( $data ) {
    throw new RuntimeException( 'success:' . $data['updated'] . ':' . $data['total'] );
}

define( 'ASHBPG_URL', '/wp-content/plugins/ashbi-portfolio-grid/' );
define( 'ASHBPG_VERSION', 'test' );
require dirname( __DIR__ ) . '/includes/sort.php';

// The Sort Order assets load on the Sort Order screen only, identified by the
// hook WordPress returned when the page was registered.
ashbpg_sort_register_page();
ashbpg_sort_enqueue( 'edit.php' );
if ( $ashbpg_test_sort_enqueued ) {
    fwrite( STDERR, "Sort Order assets loaded on another admin screen.\n" );
    exit( 1 );
}
ashbpg_sort_enqueue( 'ashbpg_project_page_ashbpg-sort' );
if ( array( 'edit.php?post_type=ashbpg_project' ) !== $ashbpg_test_submenu_parents ) {
    fwrite( STDERR, "Sort Order must sit under the ashbpg_project menu.\n" );
    exit( 1 );
}
if ( ! in_array( 'ashbpg-sort', $ashbpg_test_sort_enqueued, true ) || ! in_array( 'jquery-ui-sortable', $ashbpg_test_sort_enqueued, true ) ) {
    fwrite( STDERR, "Sort Order assets did not load on the Sort Order screen.\n" );
    exit( 1 );
}

$scoped_context = ashbpg_sort_context_from_request(
    array(
        'post_status' => 'draft',
        'collection'  => 'Campaigns',
        'artist'      => 'Creator',
    )
);
if ( array( 'post_status' => 'draft', 'collection' => 'campaigns', 'artist' => 'creator' ) !== $scoped_context ) {
    fwrite( STDERR, "Sort context was not normalized.\n" );
    exit( 1 );
}

$invalid_context = ashbpg_sort_context_from_request(
    array(
        'post_status' => array( 'draft' ),
        'collection'  => array( 'campaigns' ),
        'artist'      => array( 'creator' ),
    )
);
if ( array( 'post_status' => 'publish', 'collection' => '', 'artist' => '' ) !== $invalid_context ) {
    fwrite( STDERR, "Sort context did not reject non-scalar request values.\n" );
    exit( 1 );
}

$scoped_args = ashbpg_sort_query_args( $scoped_context, 'ids' );
if ( 'draft' !== $scoped_args['post_status'] || 'ids' !== $scoped_args['fields'] || 'AND' !== $scoped_args['tax_query']['relation'] ) {
    fwrite( STDERR, "Scoped sort query is incomplete.\n" );
    exit( 1 );
}
if ( 'ashbpg_project' !== $scoped_args['post_type'] || 'ashbpg_collection' !== $scoped_args['tax_query'][0]['taxonomy'] || 'ashbpg_artist' !== $scoped_args['tax_query'][1]['taxonomy'] ) {
    fwrite( STDERR, "Sort query must use the prefixed post type and taxonomies.\n" );
    exit( 1 );
}
if ( 'campaigns' !== $scoped_args['tax_query'][0]['terms'] || 'creator' !== $scoped_args['tax_query'][1]['terms'] ) {
    fwrite( STDERR, "Scoped sort query did not retain collection and artist filters.\n" );
    exit( 1 );
}

function ashbpg_expect_sort_result( $order, $expected ) {
    $_POST['order'] = $order;
    try {
        ashbpg_sort_save_order();
    } catch ( RuntimeException $exception ) {
        if ( $expected === $exception->getMessage() ) {
            return;
        }
        fwrite( STDERR, 'Expected ' . $expected . ', got ' . $exception->getMessage() . ".\n" );
        exit( 1 );
    }
    fwrite( STDERR, 'Expected endpoint response ' . $expected . ".\n" );
    exit( 1 );
}

ashbpg_expect_sort_result( '3,2', 'error:stale_or_invalid_order:409' );

$ashbpg_test_denied_ids = array( 2 );
ashbpg_expect_sort_result( '3,2,1', 'error:forbidden_post:403' );

$ashbpg_test_denied_ids = array();
$ashbpg_test_updates    = array();
$_POST['post_status']      = 'draft';
$_POST['collection']       = 'campaigns';
$_POST['artist']           = 'creator';
ashbpg_expect_sort_result( '3,2,1', 'success:3:3' );

$expected_updates = array(
    array( 'ID' => 3, 'menu_order' => 3 ),
    array( 'ID' => 2, 'menu_order' => 2 ),
    array( 'ID' => 1, 'menu_order' => 1 ),
);
if ( $expected_updates !== $ashbpg_test_updates ) {
    fwrite( STDERR, "Sort order updates did not match the submitted complete set.\n" );
    exit( 1 );
}

echo "Portfolio sort endpoint contract passed.\n";
