<?php
/**
 * Contract tests for the global portfolio sort endpoint.
 */

define( 'ABSPATH', __DIR__ );

// Project ID => menu_order for the set being sorted. Project 4 belongs to
// another Collection's grid (menu_order 5) and must never change.
$ashbpg_test_posts         = array( 1 => 3, 2 => 2, 3 => 1 );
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
$ashbpg_test_localized = array();
function wp_localize_script( $handle, $name, $data ) { global $ashbpg_test_localized; $ashbpg_test_localized = $data; }
function is_admin() { return true; }
function check_ajax_referer() { return true; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return (string) $value; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $value ) ); }
function sanitize_title( $value ) { return preg_replace( '/[^a-z0-9-]+/', '-', strtolower( trim( (string) $value ) ) ); }
function wp_parse_id_list( $value ) {
    return array_values( array_filter( array_map( 'intval', explode( ',', (string) $value ) ) ) );
}
function get_posts( $args ) {
    global $ashbpg_test_posts;
    $posts = array();
    foreach ( $ashbpg_test_posts as $id => $order ) {
        $posts[] = (object) array( 'ID' => $id, 'menu_order' => $order );
    }
    usort( $posts, fn( $a, $b ) => array( $b->menu_order, $b->ID ) <=> array( $a->menu_order, $a->ID ) );
    if ( 'ids' === ( $args['fields'] ?? '' ) ) {
        return array_map( fn( $post ) => $post->ID, $posts );
    }
    return $posts;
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
$ashbpg_test_response = null;
function wp_send_json_success( $data ) {
    global $ashbpg_test_response;
    $ashbpg_test_response = $data;
    throw new RuntimeException( 'success:' . $data['updated'] . ':' . $data['total'] );
}
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function esc_html__( $text ) { return $text; }
function esc_attr__( $text ) { return $text; }
function esc_html_e( $text ) { echo esc_html( $text ); }
function esc_attr_e( $text ) { echo esc_attr( $text ); }
function selected() { return ''; }
function get_terms() { return array(); }
function get_the_post_thumbnail_url() { return ''; }
function get_edit_post_link( $id ) { return '/wp-admin/post.php?post=' . $id . '&action=edit'; }
function get_the_title( $id ) { return array( 1 => 'Alpha <b>', 2 => 'Beta', 3 => '' )[ $id ] ?? ''; }
function wp_die() { throw new RuntimeException( 'die' ); }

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

function ashbpg_test_sort_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

// Both the grid and the Sort Order screen break menu_order ties the same,
// stable way, so equal values never shuffle between page loads.
foreach ( array( 'scoped' => $scoped_args, 'all' => ashbpg_sort_query_args( $invalid_context ) ) as $label => $args ) {
    $orderby = $args['orderby'] ?? null;
    if ( ! is_array( $orderby ) || 'menu_order' !== array_key_first( $orderby ) || 'DESC' !== $orderby['menu_order'] || count( $orderby ) < 2 || ! array_intersect( array( 'date', 'ID' ), array_keys( $orderby ) ) ) {
        ashbpg_test_sort_fail( "Sort query ({$label}) needs menu_order DESC plus a date or ID tie-breaker:\n" . var_export( $orderby, true ) );
    }
}

function ashbpg_test_sort_expect( $posts, $order, $expected_orders, $label ) {
    global $ashbpg_test_posts, $ashbpg_test_updates, $ashbpg_test_response, $ashbpg_test_denied_ids;
    $ashbpg_test_posts      = $posts;
    $ashbpg_test_updates    = array();
    $ashbpg_test_response   = null;
    $ashbpg_test_denied_ids = array();
    $_POST['order']         = $order;
    try {
        ashbpg_sort_save_order();
    } catch ( RuntimeException $exception ) {
        if ( 0 !== strpos( $exception->getMessage(), 'success:' ) ) {
            ashbpg_test_sort_fail( "{$label}: expected success, got " . $exception->getMessage() );
        }
    }
    $changed = array();
    foreach ( $expected_orders as $id => $menu_order ) {
        if ( $posts[ $id ] !== $menu_order ) {
            $changed[] = array( 'ID' => $id, 'menu_order' => $menu_order );
        }
    }
    if ( $changed !== $ashbpg_test_updates ) {
        ashbpg_test_sort_fail( "{$label}: expected updates\n" . var_export( $changed, true ) . "\ngot\n" . var_export( $ashbpg_test_updates, true ) );
    }
    if ( $expected_orders !== ( $ashbpg_test_response['orders'] ?? null ) ) {
        ashbpg_test_sort_fail( "{$label}: the response must report every item's new menu_order in list order:\n" . var_export( $ashbpg_test_response, true ) );
    }
}

$_POST['post_status'] = 'draft';
$_POST['collection']  = 'campaigns';
$_POST['artist']      = 'creator';

// The set reuses its own menu_order values in the new order, so its place
// among projects of other sets (project 4 at 5) does not change.
ashbpg_test_sort_expect( array( 1 => 10, 2 => 7, 3 => 3 ), '1,3,2', array( 1 => 10, 3 => 7, 2 => 3 ), 'Reorder within own values' );
ashbpg_test_sort_expect( array( 1 => 10, 2 => 7, 3 => 3 ), '3,2,1', array( 3 => 10, 2 => 7, 1 => 3 ), 'Reverse within own values' );
foreach ( $ashbpg_test_updates as $update ) {
    if ( $update['menu_order'] < 3 || $update['menu_order'] > 10 ) {
        ashbpg_test_sort_fail( 'Sorting a set must not move it past projects of other sets.' );
    }
}
// New projects all have menu_order 0: ties are spread so the order sticks.
ashbpg_test_sort_expect( array( 1 => 0, 2 => 0, 3 => 0 ), '3,1,2', array( 3 => 2, 1 => 1, 2 => 0 ), 'All ties' );
ashbpg_test_sort_expect( array( 1 => 5, 2 => 5, 3 => 1 ), '2,1,3', array( 2 => 6, 1 => 5, 3 => 1 ), 'Some ties' );

if ( array( 2, 1, 0 ) !== array_values( ashbpg_sort_assign_orders( array( 7, 8, 9 ), array( 7 => 0, 8 => 0, 9 => 0 ) ) ) ) {
    ashbpg_test_sort_fail( 'ashbpg_sort_assign_orders() must spread ties.' );
}

// Keyboard and screen-reader users: every item has Move up / Move down
// buttons named after the project, and moves are announced.
$_GET = array();
ob_start();
ashbpg_sort_render_page();
$page = ob_get_clean();
foreach ( array(
    'class="button button-small ashbpg-sort-move" data-direction="up" aria-label="Move “Alpha &lt;b&gt;” up"',
    'class="button button-small ashbpg-sort-move" data-direction="down" aria-label="Move “Beta” down"',
    'aria-label="Move “(untitled)” down"',
    'id="ashbpg-sort-status"',
    'aria-live="polite"',
    'data-title="Beta"',
) as $needle ) {
    if ( false === strpos( $page, $needle ) ) {
        ashbpg_test_sort_fail( "Sort Order screen is missing {$needle}:\n{$page}" );
    }
}
foreach ( array( 'moveUp', 'moveDown', 'moved' ) as $key ) {
    if ( empty( $ashbpg_test_localized['i18n'][ $key ] ) ) {
        ashbpg_test_sort_fail( "Sort Order script needs the translated {$key} string." );
    }
}
if ( false === strpos( $ashbpg_test_localized['i18n']['moved'], '%1$s' ) || false === strpos( $ashbpg_test_localized['i18n']['moved'], '%2$s' ) ) {
    ashbpg_test_sort_fail( 'The move announcement must name the project and its new position.' );
}

$sort_js = file_get_contents( dirname( __DIR__ ) . '/assets/js/sort.js' );
foreach ( array( '.ashbpg-sort-move', "'data-direction'", 'saveOrder(', 'i18n.moved', 'response.data.orders' ) as $needle ) {
    if ( false === strpos( $sort_js, $needle ) ) {
        ashbpg_test_sort_fail( "sort.js must handle Move up / Move down and announce it ({$needle} missing)." );
    }
}

$sort_source = file_get_contents( dirname( __DIR__ ) . '/includes/sort.php' );
if ( false !== strpos( $sort_source, 'wp_ajax_ashbpg_get_order' ) ) {
    ashbpg_test_sort_fail( 'The docblock still lists an AJAX action that does not exist.' );
}

echo "Portfolio sort endpoint contract passed.\n";
