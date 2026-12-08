<?php
/**
 * Contract test for the markup of grid items: tag filters, ordering and
 * accessible names.
 *
 * Tags are matched through a data-tags attribute of term IDs, never through
 * CSS classes made from slugs: a non-Latin slug is percent-encoded and would
 * be stripped, and a tag called "hidden" or "featured" would pick up the
 * theme's styles for those classes.
 */

define( 'ABSPATH', __DIR__ );

$ashbpg_test_query_args = array();
$ashbpg_test_terms      = array(
    // A Cyrillic tag ("видео"): WordPress stores the slug percent-encoded.
    7 => (object) array( 'term_id' => 7, 'slug' => '%d0%b2%d0%b8%d0%b4%d0%b5%d0%be', 'name' => 'видео' ),
    8 => (object) array( 'term_id' => 8, 'slug' => 'hidden', 'name' => 'Hidden' ),
    9 => (object) array( 'term_id' => 9, 'slug' => 'featured', 'name' => 'Featured' ),
);
$ashbpg_test_collections = array(
    21 => (object) array( 'term_id' => 21, 'slug' => 'films', 'name' => 'Films' ),
    22 => (object) array( 'term_id' => 22, 'slug' => 'ads', 'name' => 'Ads' ),
);
$ashbpg_test_posts = array(
    101 => array( 'title' => 'First film', 'tags' => array( 7, 8 ), 'collections' => array( 21, 22 ) ),
    102 => array( 'title' => 'Second film', 'tags' => array( 9 ), 'collections' => array( 21 ) ),
    103 => array( 'title' => 'Untagged film', 'tags' => array(), 'collections' => array() ),
);
$ashbpg_test_current = null;

function add_shortcode() {}
function add_action() {}
function __( $text ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null; }
function sanitize_html_class( $class ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }
function shortcode_atts( $pairs, $atts ) { return array_merge( $pairs, array_intersect_key( $atts, $pairs ) ); }
function sanitize_title( $value ) { return preg_replace( '/[^a-z0-9-]+/', '-', strtolower( trim( (string) $value ) ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function is_preview() { return false; }
function current_user_can() { return false; }
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $text ) { echo esc_attr( $text ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $text ) { echo esc_html( $text ); }
function esc_url( $url ) { return (string) $url; }
function esc_url_raw( $url ) { return (string) $url; }
// Project 103 has no video, only an image.
function get_post_meta( $post_id, $key ) { return 'ashbpg_video_link' === $key && 103 !== $post_id ? 'https://vimeo.com/' . $post_id : ''; }
function wp_kses_post( $text ) { return $text; }
function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
function get_the_ID() { global $ashbpg_test_current; return $ashbpg_test_current; }
function get_post_status() { return 'publish'; }
function get_the_title() { global $ashbpg_test_posts, $ashbpg_test_current; return $ashbpg_test_posts[ $ashbpg_test_current ]['title']; }
function get_the_post_thumbnail_url( $post_id, $size = 'post-thumbnail' ) { return 'https://example.test/' . ( 'large' === $size ? 'large' : 'thumb' ) . '-' . $post_id . '.jpg'; }
function wp_get_attachment_image_url() { return ''; }
function wp_reset_postdata() {}
function is_wp_error( $thing ) { return false; }
function disabled( $disabled ) { echo $disabled ? ' disabled="disabled"' : ''; }
function wp_list_pluck( $list, $field ) { return array_map( fn( $item ) => is_object( $item ) ? $item->$field : $item[ $field ], $list ); }
function get_the_terms( $post_id, $taxonomy ) {
    global $ashbpg_test_posts, $ashbpg_test_terms, $ashbpg_test_collections;
    if ( 'post_tag' === $taxonomy ) {
        $terms = array_map( fn( $id ) => $ashbpg_test_terms[ $id ], $ashbpg_test_posts[ $post_id ]['tags'] );
    } elseif ( 'ashbpg_collection' === $taxonomy ) {
        $terms = array_map( fn( $id ) => $ashbpg_test_collections[ $id ], $ashbpg_test_posts[ $post_id ]['collections'] );
    } else {
        return false;
    }
    return $terms ? $terms : false;
}
function wp_get_post_terms() {
    throw new LogicException( 'Use get_the_terms(), which is cached with the query, instead of wp_get_post_terms().' );
}
function get_terms( $args ) {
    global $ashbpg_test_terms, $ashbpg_test_collections, $ashbpg_test_posts;
    $field = 'ashbpg_collection' === $args['taxonomy'] ? 'collections' : 'tags';
    $pool  = 'collections' === $field ? $ashbpg_test_collections : $ashbpg_test_terms;
    $used  = array();
    foreach ( (array) ( $args['object_ids'] ?? array() ) as $post_id ) {
        $used = array_merge( $used, $ashbpg_test_posts[ $post_id ][ $field ] );
    }
    return array_values( array_intersect_key( $pool, array_flip( $used ) ) );
}

class WP_Query {
    private $ids;
    public function __construct( $args ) {
        global $ashbpg_test_query_args, $ashbpg_test_posts;
        $ashbpg_test_query_args = $args;
        $this->ids              = array_keys( $ashbpg_test_posts );
    }
    public function have_posts() { return ! empty( $this->ids ); }
    public function the_post() {
        global $ashbpg_test_current;
        $ashbpg_test_current = array_shift( $this->ids );
    }
}

function ashbpg_items_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

require dirname( __DIR__ ) . '/includes/shortcode.php';

$html = ashbpg_work_shortcode( array( 'filters' => 'show' ) );
// Screen readers hear how many projects a filter leaves.
if ( ! preg_match( '/<p class="ashbpg-filter-status ashbpg-sr-only" role="status" data-template="Projects shown: %d"><\/p>/', $html ) ) {
    fwrite( STDERR, "Filters need a role=status line with a translated 'Projects shown: %d' template.\n" );
    exit( 1 );
}

// Stable order: menu_order first, then a tie-breaker.
$orderby = $ashbpg_test_query_args['orderby'] ?? null;
if ( ! is_array( $orderby ) || 'menu_order' !== array_key_first( $orderby ) || 'DESC' !== $orderby['menu_order'] || ! array_intersect( array( 'date', 'ID' ), array_keys( $orderby ) ) ) {
    ashbpg_items_fail( "The grid query needs menu_order DESC plus a date or ID tie-breaker:\n" . var_export( $orderby, true ) );
}

// Items carry their tags as data, and only the plugin's own class.
if ( ! preg_match_all( '/<button\s+class="([^"]*)"[^>]*data-tags="([^"]*)"[^>]*data-title="([^"]*)"/s', $html, $items, PREG_SET_ORDER ) || 3 !== count( $items ) ) {
    ashbpg_items_fail( "Every item must carry a data-tags attribute:\n{$html}" );
}
$expected = array( 'First film' => '7 8', 'Second film' => '9', 'Untagged film' => '' );
foreach ( $items as $item ) {
    if ( 'ashbpg-item' !== trim( $item[1] ) ) {
        ashbpg_items_fail( "Tag slugs must not become classes on an item (got class=\"{$item[1]}\")." );
    }
    if ( $expected[ $item[3] ] !== $item[2] ) {
        ashbpg_items_fail( "{$item[3]} must have data-tags=\"{$expected[ $item[3] ]}\", got \"{$item[2]}\"." );
    }
}

// Filter buttons point at the same term IDs and show the readable name.
foreach ( array( 7 => 'видео', 8 => 'Hidden', 9 => 'Featured' ) as $id => $name ) {
    if ( ! preg_match( '/data-filter="' . $id . '"[^>]*>\s*' . preg_quote( $name, '/' ) . '\s*</u', $html ) ) {
        ashbpg_items_fail( "Missing filter button for tag {$id} ({$name})." );
    }
}
if ( false === strpos( $html, 'data-filter="all"' ) ) {
    ashbpg_items_fail( 'The "All" filter is missing.' );
}

// Prefixed state class on the selected filter.
if ( preg_match( '/class="[^"]*(?<![\w-])active(?![\w-])[^"]*"/', $html ) || false === strpos( $html, 'ashbpg-active' ) ) {
    ashbpg_items_fail( 'The selected filter must use the prefixed ashbpg-active class, not "active".' );
}

// The grid div is not a landmark, so no aria-label on it; the thumbnail sits
// inside a button that already has a name, so it is decorative.
if ( preg_match( '/<div class="ashbpg-grid[^"]*"[^>]*aria-label=/', $html ) ) {
    ashbpg_items_fail( 'The plain grid <div> must not have an aria-label.' );
}
if ( ! preg_match_all( '/<img [^>]*class="ashbpg-thumb"[^>]*>/', $html, $imgs ) || 3 !== count( $imgs[0] ) ) {
    ashbpg_items_fail( "Expected three thumbnails:\n{$html}" );
}
foreach ( $imgs[0] as $img ) {
    if ( false === strpos( $img, 'alt=""' ) ) {
        ashbpg_items_fail( "Thumbnails inside a labelled button need alt=\"\": {$img}" );
    }
}

// Projects without a video still open (image and credits), so nothing is
// disabled; the pop-up gets the large image, and the name doesn't promise a video.
if ( false !== strpos( $html, 'disabled' ) ) {
    ashbpg_items_fail( "Projects without a video must not be disabled:\n{$html}" );
}
if ( ! preg_match( '/<button\s+class="ashbpg-item"(?=[^>]*data-title="Untagged film")(?=[^>]*data-image="https:\/\/example\.test\/large-103\.jpg")(?=[^>]*aria-label="View Untagged film project")[^>]*>/', $html ) ) {
    ashbpg_items_fail( "An image-only project needs data-image (large size) and the label \"View Untagged film project\":\n{$html}" );
}
if ( false === strpos( $html, 'aria-label="View First film project video"' ) ) {
    ashbpg_items_fail( 'A project with a video keeps the label "View … project video".' );
}

// Filter by Collection: items carry Collection IDs and the bar lists Collections.
$html = ashbpg_work_shortcode( array( 'filters' => 'show', 'filter_by' => 'collection' ) );
preg_match_all( '/<button\s+class="ashbpg-item"[^>]*data-tags="([^"]*)"[^>]*data-title="([^"]*)"/s', $html, $items, PREG_SET_ORDER );
$expected = array( 'First film' => '21 22', 'Second film' => '21', 'Untagged film' => '' );
if ( 3 !== count( $items ) ) {
    ashbpg_items_fail( "Collection mode must still render every item:\n{$html}" );
}
foreach ( $items as $item ) {
    if ( $expected[ $item[2] ] !== $item[1] ) {
        ashbpg_items_fail( "Collection mode: {$item[2]} must have data-tags=\"{$expected[ $item[2] ]}\", got \"{$item[1]}\"." );
    }
}
foreach ( array( 21 => 'Films', 22 => 'Ads' ) as $id => $name ) {
    if ( ! preg_match( '/data-filter="' . $id . '"[^>]*>\s*' . $name . '\s*</', $html ) ) {
        ashbpg_items_fail( "Collection mode: missing filter button for {$name}." );
    }
}
if ( false !== strpos( $html, 'data-filter="7"' ) ) {
    ashbpg_items_fail( 'Collection mode must not list tag filters.' );
}

// One Collection in the grid: a bar with only "All" is noise, so none.
$ashbpg_test_posts[101]['collections'] = array( 21 );
$html = ashbpg_work_shortcode( array( 'filters' => 'show', 'filter_by' => 'collection' ) );
if ( false !== strpos( $html, 'ashbpg-filters' ) && false !== strpos( $html, '<nav' ) ) {
    ashbpg_items_fail( 'With one Collection in the grid, no filter bar should show.' );
}

// Unknown filter_by falls back to tags.
$html = ashbpg_work_shortcode( array( 'filters' => 'show', 'filter_by' => 'bogus' ) );
if ( false === strpos( $html, 'data-filter="9"' ) ) {
    ashbpg_items_fail( 'An unknown filter_by must fall back to tag filters.' );
}

echo "Grid item markup contract passed.\n";
