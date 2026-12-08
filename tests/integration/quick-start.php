<?php
/**
 * Portfolio block and "Create portfolio page" against real WordPress.
 *
 * Run inside a WordPress install with the plugin active, e.g. in CI:
 *   npx wp-env run cli wp eval-file wp-content/plugins/ashbi-portfolio-grid/tests/integration/quick-start.php
 *
 * Every check runs; failures are listed together and the run exits non-zero.
 */

if ( ! defined( 'WP_CLI' ) || ! function_exists( 'ashbpg_work_shortcode' ) ) {
    fwrite( STDERR, "Run with wp eval-file, with Ashbi Portfolio Grid active.\n" );
    exit( 1 );
}

class Ashbpg_QS_Exit extends Exception {}

// Lets a run before the feature exists report every failing check.
if ( ! function_exists( 'ashbpg_portfolio_page_id' ) ) {
    function ashbpg_portfolio_page_id() {
        return 0;
    }
}

// Note the address before anything else filters it (WP-CLI hooks
// wp_redirect too), then stop the request.
add_filter(
    'wp_redirect',
    function ( $location ) {
        $GLOBALS['ashbpg_qs_redirect'] = (string) $location;
        return $location;
    },
    -PHP_INT_MAX
);
add_filter(
    'wp_redirect',
    function () {
        throw new Ashbpg_QS_Exit( 'redirect:' . $GLOBALS['ashbpg_qs_redirect'] );
    },
    PHP_INT_MAX
);
add_filter(
    'wp_die_handler',
    function () {
        return function ( $message, $title = '', $args = array() ) {
            throw new Ashbpg_QS_Exit( 'die:' . ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : '' ) );
        };
    },
    PHP_INT_MAX
);

// wp eval-file runs this file inside a function, so failures live in
// $GLOBALS rather than a top-level variable.
$GLOBALS['ashbpg_qs_failures'] = array();
function ashbpg_qs_check( $condition, $message ) {
    if ( $condition ) {
        WP_CLI::log( 'ok   ' . $message );
    } else {
        WP_CLI::log( 'FAIL ' . $message );
        $GLOBALS['ashbpg_qs_failures'][] = $message;
    }
}

/**
 * Call an admin-post action as admin-post.php would.
 *
 * @param string      $action       Action name.
 * @param string|null $nonce_action Nonce to send, or null for none.
 * @param array       $fields       Extra POST fields.
 * @return string "redirect:<url>", "die:<status>" or "none".
 */
function ashbpg_qs_post( $action, $nonce_action, $fields = array() ) {
    $_REQUEST = array_merge( array( 'action' => $action ), $fields );
    if ( null !== $nonce_action ) {
        $_REQUEST['_wpnonce'] = wp_create_nonce( $nonce_action );
    }
    $_POST = $_REQUEST;
    try {
        do_action( 'admin_post_' . $action );
    } catch ( Ashbpg_QS_Exit $exit ) {
        return $exit->getMessage();
    } catch ( Throwable $error ) {
        return 'error:' . $error->getMessage();
    } finally {
        $_REQUEST = array();
        $_POST    = array();
    }
    return 'none';
}

function ashbpg_qs_live_pages() {
    return get_posts(
        array(
            'post_type'   => 'page',
            'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
            'title'       => 'Portfolio',
            'numberposts' => -1,
            'fields'      => 'ids',
        )
    );
}

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$admin  = (int) $admins[0];
$sub    = wp_insert_user( array( 'user_login' => 'ashbpg_qs_sub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
add_role( 'ashbpg_qs_drafter', 'Page drafter', array( 'read' => true, 'edit_posts' => true, 'edit_pages' => true ) );
add_role( 'ashbpg_qs_publisher', 'Own-page publisher', array( 'read' => true, 'edit_posts' => true, 'edit_pages' => true, 'publish_pages' => true, 'edit_published_pages' => true ) );
$publisher = wp_insert_user( array( 'user_login' => 'ashbpg_qs_pub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'ashbpg_qs_publisher' ) );
$drafter = wp_insert_user( array( 'user_login' => 'ashbpg_qs_drafter_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'ashbpg_qs_drafter' ) );

// ---- The block -----------------------------------------------------------

$registry = WP_Block_Type_Registry::get_instance();
ashbpg_qs_check( $registry->is_registered( 'ashbpg/portfolio' ), 'The Portfolio block is registered.' );
ashbpg_qs_check( wp_script_is( 'ashbpg-block-editor', 'registered' ), 'The block editor script is registered.' );

$collection_a = wp_insert_term( 'QS Films ' . wp_rand(), 'ashbpg_collection' );
$collection_b = wp_insert_term( 'QS Ads ' . wp_rand(), 'ashbpg_collection' );
$project_a    = wp_insert_post( array( 'post_type' => 'ashbpg_project', 'post_status' => 'publish', 'post_title' => 'QS project A' ) );
$project_b    = wp_insert_post( array( 'post_type' => 'ashbpg_project', 'post_status' => 'publish', 'post_title' => 'QS project B' ) );
wp_set_object_terms( $project_a, array( (int) $collection_a['term_id'] ), 'ashbpg_collection' );
wp_set_object_terms( $project_b, array( (int) $collection_b['term_id'] ), 'ashbpg_collection' );

$html = do_blocks( '<!-- wp:ashbpg/portfolio /-->' );
ashbpg_qs_check( false !== strpos( $html, 'ashbpg-container' ) && false !== strpos( $html, 'QS project A' ), 'The block renders the grid with projects.' );
ashbpg_qs_check( false !== strpos( $html, 'data-filter="' . (int) $collection_a['term_id'] . '"' ), 'A new block shows Collection filters.' );

$slug = get_term( (int) $collection_b['term_id'] )->slug;
$html = do_blocks( '<!-- wp:ashbpg/portfolio {"collection":"' . $slug . '","filters":false} /-->' );
ashbpg_qs_check( false !== strpos( $html, 'QS project B' ) && false === strpos( $html, 'QS project A' ), 'The block limits the grid to its Collection.' );
ashbpg_qs_check( false === strpos( $html, 'data-filter=' ), 'Filters can be turned off on the block.' );

// Block supports (alignment, extra CSS class) reach the front end.
$html = do_blocks( '<!-- wp:ashbpg/portfolio {"align":"full","className":"qs-extra"} /-->' );
ashbpg_qs_check( false !== strpos( $html, 'alignfull' ) && false !== strpos( $html, 'qs-extra' ) && false !== strpos( $html, 'wp-block-ashbpg-portfolio' ), 'Block alignment and extra class are on the front end.' );

// A page that only holds the block gets the grid styles in the <head>.
$block_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'QS block only', 'post_content' => '<!-- wp:ashbpg/portfolio /-->' ) );
$GLOBALS['wp_the_query'] = new WP_Query( array( 'page_id' => $block_page ) );
$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
wp_dequeue_style( 'ashbpg-style' );
wp_dequeue_script( 'ashbpg-script' );
ashbpg_register_frontend_assets();
ashbpg_enqueue_current_page_assets();
ashbpg_qs_check( wp_style_is( 'ashbpg-style', 'enqueued' ) && wp_script_is( 'ashbpg-script', 'enqueued' ), 'A page with only the block loads the grid assets in the head.' );
wp_reset_query();
wp_delete_post( $block_page, true );

// ---- Create portfolio page ----------------------------------------------

delete_option( 'ashbpg_portfolio_page' );
foreach ( ashbpg_qs_live_pages() as $old ) {
    wp_delete_post( $old, true );
}

wp_set_current_user( $sub );
$result = ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
ashbpg_qs_check( 'die:403' === $result && ! ashbpg_qs_live_pages(), "A subscriber cannot create the page ({$result})." );

wp_set_current_user( $admin );
$result = ashbpg_qs_post( 'ashbpg_create_page', null );
ashbpg_qs_check( 0 === strpos( $result, 'die:' ) && ! ashbpg_qs_live_pages(), "Create without a nonce is refused ({$result})." );

$result = ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page', array( 'design' => wp_slash( wp_json_encode( array( 'look' => 'glass', 'layout' => 'list', 'heading' => 'Our "best" work' ) ) ) ) );
$pages  = ashbpg_qs_live_pages();
$page   = function_exists( 'ashbpg_portfolio_page_id' ) ? ashbpg_portfolio_page_id() : 0;
ashbpg_qs_check( 0 === strpos( $result, 'redirect:' ) && false !== strpos( $result, 'page=ashbi-portfolio-grid' ), "Create returns to Grid Studio ({$result})." );
ashbpg_qs_check( 1 === count( $pages ) && $page === (int) $pages[0], 'Create makes one page and remembers it.' );
ashbpg_qs_check( $page && 'draft' === get_post_status( $page ), 'The new page is a draft.' );
ashbpg_qs_check( $page && has_block( 'ashbpg/portfolio', $page ), 'The new page holds the Portfolio block.' );
$blocks = $page ? parse_blocks( get_post( $page )->post_content ) : array();
$attrs  = $blocks ? $blocks[0]['attrs'] : array();
ashbpg_qs_check( 'glass' === ( $attrs['look'] ?? '' ) && 'list' === ( $attrs['layout'] ?? '' ) && 'Our "best" work' === ( $attrs['heading'] ?? '' ), 'The new page uses the design sent from Grid Studio: ' . wp_json_encode( $attrs ) );

ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
ashbpg_qs_check( 1 === count( ashbpg_qs_live_pages() ) && ashbpg_portfolio_page_id() === $page, 'Running create again reuses the page.' );

wp_trash_post( $page );
ashbpg_qs_check( 0 === ashbpg_portfolio_page_id(), 'A trashed page no longer counts.' );
ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
$second = ashbpg_portfolio_page_id();
ashbpg_qs_check( $second && $second !== $page && 'draft' === get_post_status( $second ), 'After the page is trashed, create makes a new one.' );

wp_delete_post( $second, true );
ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
$third = ashbpg_portfolio_page_id();
ashbpg_qs_check( $third && $third !== $second, 'After the page is deleted, create makes a new one.' );

// Publish.
wp_set_current_user( $drafter );
$result = ashbpg_qs_post( 'ashbpg_publish_page', 'ashbpg_publish_page' );
ashbpg_qs_check( 'die:403' === $result && 'draft' === get_post_status( $third ), "A user who cannot publish pages cannot publish it ({$result})." );

// Someone who may publish pages, but not edit other people's, cannot publish
// the admin's page.
wp_set_current_user( $publisher );
$result = ashbpg_qs_post( 'ashbpg_publish_page', 'ashbpg_publish_page' );
ashbpg_qs_check( 'die:403' === $result && 'draft' === get_post_status( $third ), "Publishing someone else's page needs edit rights on it ({$result}, " . get_post_status( $third ) . ').' );

wp_set_current_user( $admin );
$result = ashbpg_qs_post( 'ashbpg_publish_page', null );
ashbpg_qs_check( 0 === strpos( $result, 'die:' ) && 'draft' === get_post_status( $third ), "Publish without a nonce is refused ({$result})." );

$other  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'QS someone else' ) );
$result = ashbpg_qs_post( 'ashbpg_publish_page', 'ashbpg_publish_page', array( 'page_id' => $other ) );
ashbpg_qs_check( 'draft' === get_post_status( $other ), 'Publish only ever touches the remembered portfolio page.' );
wp_delete_post( $other, true );

wp_set_current_user( $admin );
// A private or scheduled page is never published by this button.
wp_set_current_user( $admin );
foreach ( array( 'private' => null, 'future' => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) ) as $status => $date ) {
    $fields = array( 'ID' => $third, 'post_status' => $status );
    if ( $date ) {
        $fields['post_date_gmt'] = $date;
        $fields['post_date']     = get_date_from_gmt( $date );
    }
    wp_update_post( $fields );
    ob_start();
    ashbpg_render_admin_page();
    $studio = (string) ob_get_clean();
    ashbpg_qs_check( false === strpos( $studio, 'ashbpg_publish_page' ) && false === strpos( $studio, 'is a draft' ), "A {$status} page gets no Publish button and is not called a draft." );
    ashbpg_qs_post( 'ashbpg_publish_page', 'ashbpg_publish_page' );
    ashbpg_qs_check( $status === get_post_status( $third ), "Publish leaves a {$status} page alone." );
}
// Status changes above gave that page a slug; publish a fresh one instead.
wp_delete_post( $third, true );
ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
$third = ashbpg_portfolio_page_id();

// Publishing gives the page a real address under pretty permalinks.
global $wp_rewrite;
$old_structure = get_option( 'permalink_structure' );
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$result = ashbpg_qs_post( 'ashbpg_publish_page', 'ashbpg_publish_page' );
ashbpg_qs_check( 0 === strpos( $result, 'redirect:' ) && 'publish' === get_post_status( $third ), "Publish makes the page live ({$result})." );
clean_post_cache( $third );
$slug = (string) get_post_field( 'post_name', $third );
ashbpg_qs_check( 0 === strpos( $slug, 'portfolio' ) && untrailingslashit( get_permalink( $third ) ) !== untrailingslashit( home_url( '/' ) ), "The published page has its own address (slug \"{$slug}\", " . get_permalink( $third ) . ').' );
$wp_rewrite->set_permalink_structure( $old_structure );

// A user who may draft pages but not publish them can still create one.
delete_option( 'ashbpg_portfolio_page' );
wp_set_current_user( $drafter );
$result = ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
$draft  = ashbpg_portfolio_page_id();
ashbpg_qs_check( $draft && 'draft' === get_post_status( $draft ), "A page drafter can create the draft ({$result})." );

// The Studio shows the right buttons for each user.
set_current_screen( 'dashboard' );
ob_start();
ashbpg_render_admin_page();
$studio = (string) ob_get_clean();
ashbpg_qs_check( false === strpos( $studio, 'ashbpg_publish_page' ), 'A user who cannot publish sees no Publish button.' );
wp_set_current_user( $admin );
ob_start();
ashbpg_render_admin_page();
$studio = (string) ob_get_clean();
ashbpg_qs_check( false !== strpos( $studio, 'ashbpg_publish_page' ), 'A user who can publish sees the Publish button for the draft.' );
wp_delete_post( $draft, true );
delete_option( 'ashbpg_portfolio_page' );
ob_start();
ashbpg_render_admin_page();
$studio = (string) ob_get_clean();
ashbpg_qs_check( false !== strpos( $studio, 'ashbpg_create_page' ), 'With no page yet, Grid Studio offers Create portfolio page.' );

// Block editor off for pages: the page gets the shortcode instead.
add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
ashbpg_qs_post( 'ashbpg_create_page', 'ashbpg_create_page' );
remove_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
$classic = ashbpg_portfolio_page_id();
$content = $classic ? (string) get_post_field( 'post_content', $classic ) : '';
ashbpg_qs_check( false !== strpos( $content, '[ashbi_portfolio' ) && false !== strpos( $content, 'filter_by="collection"' ) && ! has_block( 'ashbpg/portfolio', $classic ), 'Without the block editor the page holds the shortcode.' );

// Clean up.
foreach ( ashbpg_qs_live_pages() as $id ) {
    wp_delete_post( $id, true );
}
foreach ( array( $third, $page ) as $id ) {
    wp_delete_post( $id, true );
}
delete_option( 'ashbpg_portfolio_page' );
wp_delete_post( $project_a, true );
wp_delete_post( $project_b, true );
wp_delete_term( (int) $collection_a['term_id'], 'ashbpg_collection' );
wp_delete_term( (int) $collection_b['term_id'], 'ashbpg_collection' );
wp_delete_user( $sub );
wp_delete_user( $drafter );
remove_role( 'ashbpg_qs_drafter' );
wp_delete_user( $publisher );
remove_role( 'ashbpg_qs_publisher' );

if ( $GLOBALS['ashbpg_qs_failures'] ) {
    WP_CLI::error( count( $GLOBALS['ashbpg_qs_failures'] ) . " check(s) failed:\n- " . implode( "\n- ", $GLOBALS['ashbpg_qs_failures'] ) );
}
WP_CLI::success( 'Portfolio block and Create portfolio page work on real WordPress.' );
