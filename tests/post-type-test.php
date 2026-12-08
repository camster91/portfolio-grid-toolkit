<?php
/**
 * Minimal contract test for the plugin-owned portfolio content model.
 */

define( 'ABSPATH', __DIR__ );

$ashbpg_test_actions         = array();
$ashbpg_test_post_types      = array();
$ashbpg_test_taxonomy_links  = array();
$ashbpg_test_taxonomies      = array();
$ashbpg_test_meta            = array();
$ashbpg_test_post_type_exists = false;

function add_action( $hook, $callback, $priority = 10 ) {
    global $ashbpg_test_actions;
    $ashbpg_test_actions[] = array( $hook, $callback, $priority );
}

function __( $text ) {
    return $text;
}

function post_type_exists( $post_type ) {
    global $ashbpg_test_post_type_exists;
    return $ashbpg_test_post_type_exists && 'portfolio' === $post_type;
}

function register_post_type( $post_type, $args ) {
    global $ashbpg_test_post_types;
    $ashbpg_test_post_types[ $post_type ] = $args;
}

function register_taxonomy_for_object_type( $taxonomy, $post_type ) {
    global $ashbpg_test_taxonomy_links;
    $ashbpg_test_taxonomy_links[] = array( $taxonomy, $post_type );
}

function taxonomy_exists() {
    return false;
}

function register_taxonomy( $taxonomy, $object_type, $args ) {
    global $ashbpg_test_taxonomies;
    $ashbpg_test_taxonomies[ $taxonomy ] = array( $object_type, $args );
}

function register_post_meta( $post_type, $key, $args ) {
    global $ashbpg_test_meta;
    $ashbpg_test_meta[ $key ] = array( $post_type, $args );
}

function current_user_can() {
    if ( isset( $GLOBALS['ashbpg_test_user_can'] ) && ! $GLOBALS['ashbpg_test_user_can'] ) {
        return false;
    }
    return true;
}

function add_filter() {}

function admin_url( $path = '' ) {
    return 'https://example.test/wp-admin/' . $path;
}

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

function add_query_arg( $args, $url ) {
    return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

require dirname( __DIR__ ) . '/includes/migrate.php';
require dirname( __DIR__ ) . '/includes/post-type.php';

ashbpg_register_portfolio_post_type();

// The plugin registers only its own prefixed post type, never `portfolio`.
if ( array( 'ashbpg_project' ) !== array_keys( $ashbpg_test_post_types ) ) {
    fwrite( STDERR, "Only the ashbpg_project post type may be registered:\n" . var_export( array_keys( $ashbpg_test_post_types ), true ) . "\n" );
    exit( 1 );
}

$args = $ashbpg_test_post_types['ashbpg_project'];
if ( empty( $args['show_ui'] ) || empty( $args['show_in_rest'] ) || ! empty( $args['publicly_queryable'] ) ) {
    fwrite( STDERR, "Portfolio visibility contract is invalid.\n" );
    exit( 1 );
}

// Projects have never had public URLs (no single pages, archives or rewrite
// rules), so renaming the post type cannot change or break a public URL.
if ( false !== $args['rewrite'] || false !== $args['has_archive'] || true !== $args['exclude_from_search'] ) {
    fwrite( STDERR, "Projects must keep having no public URLs.\n" );
    exit( 1 );
}

// Projects cannot be viewed on their own, so they must not be offered as
// menu items or under "+ New"/"View" in the toolbar (dead links).
if ( false !== ( $args['show_in_nav_menus'] ?? null ) || false !== ( $args['show_in_admin_bar'] ?? null ) ) {
    fwrite( STDERR, "Projects must set show_in_nav_menus and show_in_admin_bar to false.\n" );
    exit( 1 );
}

foreach ( array( 'title', 'thumbnail', 'page-attributes', 'revisions' ) as $support ) {
    if ( ! in_array( $support, $args['supports'], true ) ) {
        fwrite( STDERR, "Missing portfolio support: {$support}.\n" );
        exit( 1 );
    }
}

$expected_meta = array( 'ashbpg_subtitle', 'ashbpg_video_link', 'ashbpg_client', 'ashbpg_agency', 'ashbpg_director', 'ashbpg_editor', 'ashbpg_production_credit' );
if ( $expected_meta !== array_keys( $ashbpg_test_meta ) ) {
    fwrite( STDERR, "Registered project metadata must use prefixed keys:\n" . var_export( array_keys( $ashbpg_test_meta ), true ) . "\n" );
    exit( 1 );
}
foreach ( $expected_meta as $meta_key ) {
    if ( 'ashbpg_project' !== $ashbpg_test_meta[ $meta_key ][0] || empty( $ashbpg_test_meta[ $meta_key ][1]['show_in_rest'] ) ) {
        fwrite( STDERR, "Missing registered portfolio metadata: {$meta_key}.\n" );
        exit( 1 );
    }
}
if ( 'esc_url_raw' !== $ashbpg_test_meta['ashbpg_video_link'][1]['sanitize_callback'] ) {
    fwrite( STDERR, "The video URL must be sanitized as a URL.\n" );
    exit( 1 );
}

if ( array( 'ashbpg_collection', 'ashbpg_artist' ) !== array_keys( $ashbpg_test_taxonomies ) ) {
    fwrite( STDERR, "Only the prefixed taxonomies may be registered.\n" );
    exit( 1 );
}
foreach ( array( 'ashbpg_collection', 'ashbpg_artist' ) as $taxonomy ) {
    if ( array( 'ashbpg_project' ) !== $ashbpg_test_taxonomies[ $taxonomy ][0] ) {
        fwrite( STDERR, "Taxonomy {$taxonomy} must belong to ashbpg_project.\n" );
        exit( 1 );
    }
    if ( empty( $ashbpg_test_taxonomies[ $taxonomy ][1]['show_ui'] ) || empty( $ashbpg_test_taxonomies[ $taxonomy ][1]['show_in_rest'] ) ) {
        fwrite( STDERR, "Missing managed taxonomy: {$taxonomy}.\n" );
        exit( 1 );
    }
    if ( ! empty( $ashbpg_test_taxonomies[ $taxonomy ][1]['publicly_queryable'] ) || false !== $ashbpg_test_taxonomies[ $taxonomy ][1]['rewrite'] ) {
        fwrite( STDERR, "Managed taxonomy must not create public archive routes: {$taxonomy}.\n" );
        exit( 1 );
    }
}

// Hooks are attached to the new post type.
$hooks = array_column( $ashbpg_test_actions, 0 );
foreach ( array( 'add_meta_boxes_ashbpg_project', 'save_post_ashbpg_project', 'manage_ashbpg_project_posts_custom_column' ) as $hook ) {
    if ( ! in_array( $hook, $hooks, true ) ) {
        fwrite( STDERR, "Missing hook: {$hook}.\n" );
        exit( 1 );
    }
}

// Old admin bookmarks (Portfolios list, Add Project, Grid Studio, Sort Order)
// lead to the same screens under the new post type.
$redirects = array(
    array( 'edit.php', array( 'post_type' => 'portfolio' ), 'https://example.test/wp-admin/edit.php?post_type=ashbpg_project' ),
    array( 'post-new.php', array( 'post_type' => 'portfolio' ), 'https://example.test/wp-admin/post-new.php?post_type=ashbpg_project' ),
    array( 'edit.php', array( 'post_type' => 'portfolio', 'page' => 'ashbi-portfolio-grid' ), 'https://example.test/wp-admin/edit.php?post_type=ashbpg_project&page=ashbi-portfolio-grid' ),
    array( 'edit.php', array( 'post_type' => 'portfolio', 'page' => 'ashbpg-sort', 'x' => '<script>' ), 'https://example.test/wp-admin/edit.php?post_type=ashbpg_project&page=ashbpg-sort' ),
    array( 'edit-tags.php', array( 'taxonomy' => 'portfolio_collection', 'post_type' => 'portfolio' ), 'https://example.test/wp-admin/edit-tags.php?taxonomy=ashbpg_collection&post_type=ashbpg_project' ),
    array( 'edit-tags.php', array( 'taxonomy' => 'portfolio_artist' ), 'https://example.test/wp-admin/edit-tags.php?taxonomy=ashbpg_artist&post_type=ashbpg_project' ),
    array( 'edit.php', array( 'post_type' => 'post' ), null ),
    array( 'edit.php', array(), null ),
    array( 'post.php', array( 'post' => '12', 'action' => 'edit' ), null ),
    array( 'edit.php', array( 'post_type' => array( 'portfolio' ) ), null ),
);
foreach ( $redirects as list( $screen, $query, $expected ) ) {
    $actual = ashbpg_legacy_admin_url( $screen, $query );
    if ( $expected !== $actual ) {
        fwrite( STDERR, "Legacy admin URL for {$screen} " . json_encode( $query ) . " should be " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . "\n" );
        exit( 1 );
    }
}

// If something else on the site still registers `portfolio`, its own screens
// keep working: no redirect away from them.
$ashbpg_test_post_type_exists = true;
if ( null !== ashbpg_legacy_admin_url( 'edit.php', array( 'post_type' => 'portfolio' ) ) ) {
    fwrite( STDERR, "Do not redirect away from another plugin's portfolio screens.\n" );
    exit( 1 );
}
$ashbpg_test_post_type_exists = false;

// Saving the Project Details box: nonce and capability first, then each
// known field is sanitized; empty fields are removed; unknown keys ignored.
$ashbpg_test_saved       = array();
$ashbpg_test_nonce_ok    = true;
$ashbpg_test_user_can    = true;
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function esc_url_raw( $url ) { return preg_match( '#^https?://#', (string) $url ) ? (string) $url : ''; }
function wp_verify_nonce() { global $ashbpg_test_nonce_ok; return $ashbpg_test_nonce_ok; }
function wp_is_post_revision() { return false; }
function update_post_meta( $post_id, $key, $value ) { global $ashbpg_test_saved; $ashbpg_test_saved[ $key ] = $value; }
function delete_post_meta( $post_id, $key ) { global $ashbpg_test_saved; $ashbpg_test_saved[ $key ] = null; }

$portfolio_post = (object) array( 'post_type' => 'ashbpg_project' );
$_POST = array(
    'ashbpg_project_details_nonce' => 'nonce',
    'ashbpg_project'               => array(
        'subtitle'   => 'Agency <b>Name</b>',
        'video_link' => 'javascript:alert(1)',
        'client'     => 'O\\\'Brien',
        'director'   => array( 'not', 'scalar' ),
        'post_title' => 'Ignored',
    ),
);
ashbpg_save_portfolio_meta( 12, $portfolio_post );
$expected_saved = array(
    'ashbpg_subtitle'          => 'Agency Name',
    'ashbpg_video_link'        => null,
    'ashbpg_client'            => "O'Brien",
    'ashbpg_agency'            => null,
    'ashbpg_director'          => null,
    'ashbpg_editor'            => null,
    'ashbpg_production_credit' => null,
);
if ( $expected_saved !== $ashbpg_test_saved ) {
    fwrite( STDERR, "Project details were not sanitized as expected:\n" . var_export( $ashbpg_test_saved, true ) . "\n" );
    exit( 1 );
}

$ashbpg_test_saved = array();
$_POST['ashbpg_project']['video_link'] = 'https://vimeo.com/123';
ashbpg_save_portfolio_meta( 12, $portfolio_post );
if ( 'https://vimeo.com/123' !== $ashbpg_test_saved['ashbpg_video_link'] ) {
    fwrite( STDERR, "A valid video URL must be saved.\n" );
    exit( 1 );
}

foreach ( array( 'nonce' => 'ashbpg_test_nonce_ok', 'capability' => 'ashbpg_test_user_can' ) as $label => $flag ) {
    $ashbpg_test_saved = array();
    $GLOBALS[ $flag ]  = false;
    ashbpg_save_portfolio_meta( 12, $portfolio_post );
    $GLOBALS[ $flag ]  = true;
    if ( $ashbpg_test_saved ) {
        fwrite( STDERR, "Project details must not save without a valid {$label}.\n" );
        exit( 1 );
    }
}

// A post of another type is never written to, even with a valid nonce.
$ashbpg_test_saved = array();
ashbpg_save_portfolio_meta( 12, (object) array( 'post_type' => 'portfolio' ) );
if ( $ashbpg_test_saved ) {
    fwrite( STDERR, "Only ashbpg_project posts may be saved by the Project Details box.\n" );
    exit( 1 );
}

// Video is optional: a project without one opens its image, so the list
// must not warn, and the field help must say so.
$ashbpg_test_meta = array();
function get_post_meta( $post_id, $key ) { global $ashbpg_test_meta; return $ashbpg_test_meta[ $key ] ?? ''; }
function esc_attr__( $text ) { return $text; }
function esc_html__( $text ) { return $text; }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function wp_nonce_field() {}
function get_the_post_thumbnail() { return ''; }

ob_start();
ashbpg_render_portfolio_column( 'ashbpg_video', 5 );
$ashbpg_cell = ob_get_clean();
if ( false !== strpos( $ashbpg_cell, 'warning' ) || false !== stripos( $ashbpg_cell, 'missing' ) || false === strpos( $ashbpg_cell, 'No video' ) ) {
    fwrite( STDERR, "A project without a video must show a calm 'No video' cell, not a warning: {$ashbpg_cell}\n" );
    exit( 1 );
}

ob_start();
ashbpg_render_portfolio_meta_box( (object) array( 'ID' => 5 ) );
$ashbpg_box = ob_get_clean();
if ( false === strpos( $ashbpg_box, 'Optional. Without a video, the project opens its featured image and credits.' ) ) {
    fwrite( STDERR, "The video field must say it is optional and what happens without one.\n" );
    exit( 1 );
}

echo "Portfolio content model contract passed.\n";
