<?php
/**
 * "Create portfolio page" uses the design picked in Grid Studio: the Studio
 * sends its settings with the button, and the new page's block (or shortcode,
 * with the classic editor) carries them. Without settings (no JavaScript) the
 * page gets the default block.
 */

define( 'ABSPATH', __DIR__ );
define( 'ASHBPG_PATH', dirname( __DIR__ ) . '/' );

$ashbpg_test_block_editor = true;

function add_action() {}
function add_filter() {}
function plugin_basename( $file ) { return basename( $file ); }
function __( $text ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_title( $value ) { return preg_replace( '/[^a-z0-9%_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null; }
function use_block_editor_for_post_type() { global $ashbpg_test_block_editor; return $ashbpg_test_block_editor; }
function serialize_block_attributes( $attributes ) {
    $json = json_encode( $attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    return str_replace( array( '--', '<', '>', '&', '\\"' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026', '\\u0022' ), $json );
}
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }

function ashbpg_qs_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

require dirname( __DIR__ ) . '/includes/admin.php';
require dirname( __DIR__ ) . '/includes/quick-start.php';

// No design sent: the default block, as before.
if ( '<!-- wp:ashbpg/portfolio /-->' !== ashbpg_portfolio_page_content() ) {
    ashbpg_qs_fail( 'Without Studio settings the page gets the default block.' );
}

// The design from Grid Studio, as the Studio sends it.
$design = json_encode(
    array(
        'layout'    => 'bento',
        'look'      => 'glass',
        'theme'     => 'dark',
        'accent'    => '#ff5a36',
        'columns'   => 4,
        'collection' => 'films',
        'artist'    => 'jane-doe',
        'limit'     => 12,
        'heading'   => 'Selected <b>work</b>',
        'filters'   => true,
        'filter_by' => 'collection',
        'post_type' => 'page',
    )
);
$content = ashbpg_portfolio_page_content( $design );
if ( ! preg_match( '/^<!-- wp:ashbpg\/portfolio (\{.*\}) \/-->$/', $content, $m ) ) {
    ashbpg_qs_fail( "The page must hold one Portfolio block with attributes, got:\n{$content}" );
}
$attributes = json_decode( $m[1], true );
$expected   = array(
    'layout'     => 'bento',
    'look'       => 'glass',
    'theme'      => 'dark',
    'accent'     => '#ff5a36',
    'columns'    => 4,
    'collection' => 'films',
    'artist'     => 'jane-doe',
    'limit'      => 12,
    'heading'    => 'Selected work',
);
ksort( $attributes );
ksort( $expected );
if ( $expected !== $attributes ) {
    ashbpg_qs_fail( "The block must carry the Studio design (defaults left out, unknown keys dropped):\n" . var_export( $attributes, true ) );
}

// Studio off-by-default filters and tag filters reach the block too.
$attributes = json_decode( substr( ashbpg_portfolio_page_content( json_encode( array( 'look' => 'bold', 'filters' => false, 'filter_by' => 'tag' ) ) ), strlen( '<!-- wp:ashbpg/portfolio ' ), -4 ), true );
if ( array( 'look' => 'bold', 'filters' => false, 'filterBy' => 'tag' ) != $attributes ) {
    ashbpg_qs_fail( 'Filters off and tag filters must be kept: ' . var_export( $attributes, true ) );
}

// Corners, Shadow and Font reach the new page too, and only when chosen.
$content = ashbpg_portfolio_page_content( json_encode( array( 'look' => 'glass', 'corners' => 'round', 'shadow' => 'hard', 'font' => 'mono', 'filter_by' => 'collection' ) ) );
foreach ( array( '"corners":"round"', '"shadow":"hard"', '"font":"mono"' ) as $needle ) {
    if ( false === strpos( $content, $needle ) ) {
        ashbpg_qs_fail( "The new page drops {$needle}: {$content}" );
    }
}
$content = ashbpg_portfolio_page_content( json_encode( array( 'look' => 'glass', 'corners' => '', 'shadow' => '', 'font' => '', 'filter_by' => 'collection' ) ) );
if ( preg_match( '/corners|shadow|font/', $content ) ) {
    ashbpg_qs_fail( "Unset corners, shadow and font must stay out of the block: {$content}" );
}

// Junk input falls back to the default block.
if ( '<!-- wp:ashbpg/portfolio /-->' !== ashbpg_portfolio_page_content( 'not json' ) ) {
    ashbpg_qs_fail( 'Bad settings must fall back to the default block.' );
}

// Classic editor: the same design as a shortcode.
$ashbpg_test_block_editor = false;
$shortcode = ashbpg_portfolio_page_content( $design );
foreach ( array( '[ashbi_portfolio ', 'layout="bento"', 'look="glass"', 'theme="dark"', 'accent="#ff5a36"', 'columns="4"', 'collection="films"', 'limit="12"', 'heading="Selected work"', 'filters="show"', 'filter_by="collection"' ) as $needle ) {
    if ( false === strpos( $shortcode, $needle ) ) {
        ashbpg_qs_fail( "The classic-editor shortcode is missing {$needle}: {$shortcode}" );
    }
}
if ( '[ashbi_portfolio filters="show" filter_by="collection"]' !== ashbpg_portfolio_page_content() ) {
    ashbpg_qs_fail( 'Without settings the classic page keeps the default shortcode.' );
}

// The Create button sends the Studio's settings, and the Studio fills them in.
$source = file_get_contents( dirname( __DIR__ ) . '/includes/quick-start.php' ) . file_get_contents( dirname( __DIR__ ) . '/includes/admin.php' );
if ( false === strpos( $source, 'name="design"' ) || false === strpos( $source, 'id="ashbpg-page-design"' ) ) {
    ashbpg_qs_fail( 'The Create form needs a hidden design field (#ashbpg-page-design).' );
}
if ( ! preg_match( '/onChange\s*=\s*function[^}]*ashbpg-page-design/s', $source ) ) {
    ashbpg_qs_fail( "The Studio must copy its settings into #ashbpg-page-design on every change." );
}

// ---- A double click makes one page -----------------------------------------
// The second request arrives while the first is still creating the page: it
// must not make a second page.
$ashbpg_qs_options = array();
$ashbpg_qs_inserts = 0;
class Ashbpg_QS_Redirect extends Exception {}
define( 'MINUTE_IN_SECONDS', 60 );
function current_user_can() { return true; }
function check_admin_referer() { return 1; }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function esc_html__( $t ) { return $t; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function add_query_arg( $k, $v, $url ) { return $url . '&' . $k . '=' . $v; }
function get_post() { return null; }
function is_wp_error() { return false; }
function get_option( $k, $d = false ) { global $ashbpg_qs_options; return array_key_exists( $k, $ashbpg_qs_options ) ? $ashbpg_qs_options[ $k ] : $d; }
function update_option( $k, $v ) { global $ashbpg_qs_options; $ashbpg_qs_options[ $k ] = $v; return true; }
function add_option( $k, $v ) { global $ashbpg_qs_options; if ( array_key_exists( $k, $ashbpg_qs_options ) ) { return false; } $ashbpg_qs_options[ $k ] = $v; return true; }
function delete_option( $k ) { global $ashbpg_qs_options; unset( $ashbpg_qs_options[ $k ] ); return true; }
function wp_insert_post() { global $ashbpg_qs_inserts; return 900 + ++$ashbpg_qs_inserts; }
function wp_safe_redirect( $url ) { throw new Ashbpg_QS_Redirect( $url ); }
function ashbpg_qs_create() {
    try { ashbpg_handle_create_page(); } catch ( Ashbpg_QS_Redirect $r ) { return $r->getMessage(); }
    return '';
}

$_POST = array();
$ashbpg_qs_options['ashbpg_creating_page'] = time(); // First click still running.
$url = ashbpg_qs_create();
if ( 0 !== $ashbpg_qs_inserts || false === strpos( $url, 'ashbpg_page=created' ) ) {
    ashbpg_qs_fail( "A second click while the page is being made must not make another page ({$ashbpg_qs_inserts} made, {$url})." );
}

$ashbpg_qs_options = array( 'ashbpg_creating_page' => time() - 120 ); // A crashed request: old lock.
ashbpg_qs_create();
if ( 1 !== $ashbpg_qs_inserts || isset( $ashbpg_qs_options['ashbpg_creating_page'] ) || 901 !== ( $ashbpg_qs_options['ashbpg_portfolio_page'] ?? 0 ) ) {
    ashbpg_qs_fail( 'An old lock must not block Create forever, and the lock must be cleared after making the page.' );
}

echo "Create portfolio page design contract passed.\n";
