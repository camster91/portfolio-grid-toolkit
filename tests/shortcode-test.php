<?php
/**
 * Contract tests for the reusable portfolio renderer.
 */

define( 'ABSPATH', __DIR__ );

$ashbpg_test_shortcodes = array();
$ashbpg_test_query_args = array();
$ashbpg_test_preview    = false;
$ashbpg_test_meta       = array();
$ashbpg_test_can_edit_page = true;

function add_shortcode( $tag, $callback ) {
    global $ashbpg_test_shortcodes;
    $ashbpg_test_shortcodes[ $tag ] = $callback;
}

function add_action( $hook, $callback ) {}

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

function sanitize_hex_color( $color ) {
    return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null;
}

function sanitize_html_class( $class ) {
    return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
}

function shortcode_atts( $pairs, $atts ) {
    return array_merge( $pairs, array_intersect_key( $atts, $pairs ) );
}

function sanitize_title( $value ) {
    $value = strtolower( trim( (string) $value ) );
    return preg_replace( '/[^a-z0-9-]+/', '-', $value );
}

function sanitize_text_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function is_preview() {
    global $ashbpg_test_preview;
    return $ashbpg_test_preview;
}

function current_user_can() {
    global $ashbpg_test_can_edit_page;
    return $ashbpg_test_can_edit_page;
}

$ashbpg_test_translations = array();
$ashbpg_test_enqueued     = array();

function __( $text ) {
    global $ashbpg_test_translations;
    return $ashbpg_test_translations[ $text ] ?? $text;
}

function wp_enqueue_style( $handle ) {
    global $ashbpg_test_enqueued;
    $ashbpg_test_enqueued[] = $handle;
}

function wp_enqueue_script( $handle ) {
    global $ashbpg_test_enqueued;
    $ashbpg_test_enqueued[] = $handle;
}

function esc_attr( $text ) {
    return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr_e( $text ) {
    echo esc_attr( $text );
}

function esc_html( $text ) {
    return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html_e( $text ) {
    echo esc_html( $text );
}

function esc_url( $url ) {
    return filter_var( (string) $url, FILTER_SANITIZE_URL );
}

function get_post_meta( $post_id, $key ) {
    global $ashbpg_test_meta;
    return isset( $ashbpg_test_meta[ $post_id ][ $key ] ) ? $ashbpg_test_meta[ $post_id ][ $key ] : '';
}

function wp_kses_post( $text ) {
    return $text;
}

function wp_strip_all_tags( $text ) {
    return strip_tags( $text );
}

class WP_Query {
    public function __construct( $args ) {
        global $ashbpg_test_query_args;
        $ashbpg_test_query_args = $args;
    }

    public function have_posts() {
        return false;
    }
}

require dirname( __DIR__ ) . '/includes/shortcode.php';

ashbpg_register_shortcodes();
if ( empty( $ashbpg_test_shortcodes['ashbi_portfolio'] ) || empty( $ashbpg_test_shortcodes['pgtk_work'] ) ) {
    fwrite( STDERR, "The shortcode and its 1.0 alias must both be registered.\n" );
    exit( 1 );
}

$ashbpg_test_preview = true;
$markup = ashbpg_work_shortcode(
    array(
        'collection'     => 'Campaigns',
        'artist'         => 'Creator',
        'heading'        => 'Selected <script>work',
        'variant'        => 'artist',
        'posts_per_page' => '6',
    )
);

if ( array( 'publish', 'draft', 'pending', 'future', 'private' ) !== $ashbpg_test_query_args['post_status'] ) {
    fwrite( STDERR, "Authenticated previews must include editable draft portfolio records.\n" );
    exit( 1 );
}

if ( 'ashbpg_project' !== $ashbpg_test_query_args['post_type'] ) {
    fwrite( STDERR, "The grid must query the ashbpg_project post type.\n" );
    exit( 1 );
}

$tax_query = $ashbpg_test_query_args['tax_query'];
if ( 'ashbpg_collection' !== $tax_query[0]['taxonomy'] || 'ashbpg_artist' !== $tax_query[1]['taxonomy'] ) {
    fwrite( STDERR, "Collection and Artist filters must use the prefixed taxonomies.\n" );
    exit( 1 );
}
if ( 'AND' !== $tax_query['relation'] || 'campaigns' !== $tax_query[0]['terms'] || 'creator' !== $tax_query[1]['terms'] ) {
    fwrite( STDERR, "Artist portfolio query was not scoped to the requested collection and artist.\n" );
    exit( 1 );
}

if ( false === strpos( $markup, 'ashbpg-container--artist' ) || false === strpos( $markup, '>Selected work<' ) || false !== strpos( $markup, '<script>' ) ) {
    fwrite( STDERR, "Artist portfolio markup did not preserve the safe visual contract.\n" );
    exit( 1 );
}

if ( array() !== ashbpg_get_caption_lines( 3729 ) ) {
    fwrite( STDERR, "Temporary grid labels must not leak into the modal credits.\n" );
    exit( 1 );
}

if ( '' !== ashbpg_get_artist_grid_subtitle( 3729 ) ) {
    fwrite( STDERR, "Missing credits must not create a placeholder subtitle.\n" );
    exit( 1 );
}

// Generic, unprefixed keys belong to other plugins and are never read.
$ashbpg_test_meta[3729] = array(
    'agency'   => 'Someone else\'s agency',
    'client'   => 'Someone else\'s client',
    'subtitle' => 'Someone else\'s subtitle',
);
if ( array() !== ashbpg_get_caption_lines( 3729 ) || '' !== ashbpg_get_artist_grid_subtitle( 3729 ) ) {
    fwrite( STDERR, "Credits must only be read from the plugin's own prefixed meta keys.\n" );
    exit( 1 );
}

$ashbpg_test_meta[3729] = array(
    'ashbpg_agency'   => '<strong>Confirmed Agency</strong>',
    'ashbpg_client'   => 'Example client',
    'ashbpg_director' => 'Director Name',
);

if ( 'Confirmed Agency' !== ashbpg_get_artist_grid_subtitle( 3729 ) ) {
    fwrite( STDERR, "Artist grid subtitles must prefer the sanitized confirmed agency value.\n" );
    exit( 1 );
}

if ( array( 'Client: Example client', 'Agency: Confirmed Agency', 'Director: Director Name' ) !== ashbpg_get_caption_lines( 3729 ) ) {
    fwrite( STDERR, "Full structured credits must remain available to the project modal.\n" );
    exit( 1 );
}

$shortcode_source = file_get_contents( dirname( __DIR__ ) . '/includes/shortcode.php' );
$style_source     = file_get_contents( dirname( __DIR__ ) . '/assets/css/style.css' );
if ( false === strpos( $shortcode_source, 'class="ashbpg-agency ashbpg-muted"' ) || false !== strpos( $shortcode_source, 'foreach ( $item[\'caption_lines\'] as $credit_line )' ) ) {
    fwrite( STDERR, "Artist cards must render exactly one agency subtitle instead of every modal credit line.\n" );
    exit( 1 );
}

if ( false !== strpos( $style_source, '.ashbpg-container--artist .ashbpg-info {' . "\n" . '    position: absolute;' ) ) {
    fwrite( STDERR, "Artist project information must not be visually hidden.\n" );
    exit( 1 );
}

$plugin_source = file_get_contents( dirname( __DIR__ ) . '/ashbi-portfolio-grid.php' );
if ( false === strpos( $plugin_source, "wp_enqueue_style( 'ashbpg-style' )" ) || false !== strpos( $plugin_source, 'global-fixes' ) ) {
    fwrite( STDERR, "Only the portfolio assets should load for pages containing the grid shortcode.\n" );
    exit( 1 );
}

$ashbpg_test_preview = false;
ashbpg_work_shortcode( array( 'artist' => 'creator' ) );
if ( array( 'publish' ) !== $ashbpg_test_query_args['post_status'] ) {
    fwrite( STDERR, "Public portfolio renders must not include draft records.\n" );
    exit( 1 );
}

// Shared Ashbi look: look, theme, accent, columns and layout.
$styled = ashbpg_work_shortcode(
    array(
        'layout'  => 'bento',
        'look'  => 'glass',
        'theme'   => 'dark',
        'accent'  => '#e4572e',
        'columns' => '4',
        'class'   => 'my-grid <bad>',
    )
);
foreach ( array( 'ashbpg-ui', 'data-ashbpg-look="glass"', 'data-ashbpg-theme="dark"', '--ashbpg-accent:#e4572e;--ashbpg-accent-ink:#000000;--ashbpg-cols:4', 'ashbpg-layout-bento', 'my-grid' ) as $needle ) {
    if ( false === strpos( $styled, $needle ) ) {
        fwrite( STDERR, "Styled grid is missing {$needle}.\n" );
        exit( 1 );
    }
}
if ( false !== strpos( $styled, '<bad>' ) ) {
    fwrite( STDERR, "Custom classes must be sanitized.\n" );
    exit( 1 );
}

// Text on the accent (Bold cards, the active filter) is dark or white,
// whichever reads better: white on #e4572e is only 3.68:1. Pure black
// or white always gives at least 4.58:1.
foreach ( array( '#2457ff' => '#ffffff', '#e4572e' => '#000000', '#0f8a4b' => '#000000', '#1f2430' => '#ffffff', '#7c3aed' => '#ffffff', '#ffd400' => '#000000', '#fff' => '#000000' ) as $accent => $ink ) {
    $got = ashbpg_style_settings( array( 'accent' => $accent ) )['accent_ink'] ?? null;
    if ( $ink !== $got ) {
        fwrite( STDERR, "Accent {$accent} needs {$ink} text, got " . var_export( $got, true ) . ".\n" );
        exit( 1 );
    }
}

$fallback = ashbpg_style_settings( array( 'layout' => 'carousel', 'look' => 'neon', 'theme' => 'sepia', 'accent' => 'red;}', 'columns' => '99' ) );
if ( array( 'grid', 'minimal', 'light', '#2457ff', 6 ) !== array( $fallback['layout'], $fallback['look'], $fallback['theme'], $fallback['accent'], $fallback['columns'] ) ) {
    fwrite( STDERR, "Unknown style values must fall back to safe defaults.\n" );
    exit( 1 );
}

ashbpg_work_shortcode( array( 'limit' => '0' ) );
if ( -1 !== $ashbpg_test_query_args['posts_per_page'] ) {
    fwrite( STDERR, "limit=0 must mean all projects.\n" );
    exit( 1 );
}
ashbpg_work_shortcode( array( 'limit' => '4' ) );
if ( 4 !== $ashbpg_test_query_args['posts_per_page'] ) {
    fwrite( STDERR, "limit must set how many projects show.\n" );
    exit( 1 );
}

// Grids rendered outside post content (widgets, archives, theme templates)
// still need their styles and script, so rendering enqueues them.
$ashbpg_test_enqueued = array();
ashbpg_work_shortcode( array() );
if ( ! in_array( 'ashbpg-style', $ashbpg_test_enqueued, true ) || ! in_array( 'ashbpg-script', $ashbpg_test_enqueued, true ) ) {
    fwrite( STDERR, "Rendering the grid must enqueue its style and script.\n" );
    exit( 1 );
}

// Credit labels are translatable and the "Label: value" pattern is one
// translatable format, so languages can change the order or punctuation.
$ashbpg_test_translations = array(
    'Client'    => 'Cliente',
    'Director'  => 'Réalisateur',
    '%1$s: %2$s' => '%1$s : %2$s',
);
if ( array( 'Cliente : Example client', 'Agency : Confirmed Agency', 'Réalisateur : Director Name' ) !== ashbpg_get_caption_lines( 3729 ) ) {
    fwrite( STDERR, "Credit labels must be translated with a single label/value format string.\n" );
    exit( 1 );
}

// The player gets an accessible, translated name from PHP.
$ashbpg_test_translations = array( '%s project video' => 'Vidéo du projet %s' );
$html = ashbpg_work_shortcode( array() );
if ( false === strpos( $shortcode_source, 'data-video-label=' ) || false === strpos( $shortcode_source, "__( '%s project video', 'ashbi-portfolio-grid' )" ) ) {
    fwrite( STDERR, "Each project must carry a translated video label for the player.\n" );
    exit( 1 );
}
if ( false === strpos( $html, 'data-default-title="Portfolio project"' ) ) {
    fwrite( STDERR, "The dialog must carry its translated default title for the script.\n" );
    exit( 1 );
}
$ashbpg_test_translations = array();

// Legacy credits imported from older sites: the prefixed copies the migration
// writes are read, line by line, when no structured credit is set.
$ashbpg_test_meta[4100] = array( 'ashbpg_legacy_credits' => "Client: Legacy Co<br>Director:  Someone" );
if ( array( 'Client: Legacy Co', 'Director: Someone' ) !== ashbpg_get_caption_lines( 4100 ) ) {
    fwrite( STDERR, "Legacy credits must be read from ashbpg_legacy_credits.\n" );
    exit( 1 );
}
if ( false === strpos( $shortcode_source, "'ashbpg_legacy_image'" ) || preg_match( "/get_post_meta\\(\\s*\\\$post_id,\\s*'(image|portfolio_text)'/", $shortcode_source ) ) {
    fwrite( STDERR, "The legacy thumbnail fallback must read ashbpg_legacy_image only.\n" );
    exit( 1 );
}

// Pages built with the old shortcode keep rendering the same grid, from the
// same (migrated) projects.
foreach ( array( 'pgtk_work', 'ashbi_portfolio' ) as $tag ) {
    $ashbpg_test_query_args = array();
    $html = call_user_func( $ashbpg_test_shortcodes[ $tag ], array( 'collection' => 'campaigns' ) );
    if ( 'ashbpg_project' !== ( $ashbpg_test_query_args['post_type'] ?? null ) || 'ashbpg_collection' !== $ashbpg_test_query_args['tax_query'][0]['taxonomy'] || false === strpos( $html, 'ashbpg-container' ) ) {
        fwrite( STDERR, "[{$tag}] must render the grid from migrated projects.\n" );
        exit( 1 );
    }
}

// Kit 1.1.0: seven looks from the kit list, and Corners.
$kit_style = ashbpg_style_settings( array( 'look' => 'aura', 'corners' => 'soft' ) );
if ( 'aura' !== $kit_style['look'] || 'soft' !== ( $kit_style['corners'] ?? null ) ) {
    fwrite( STDERR, "Aura with soft corners must pass through:\n" . var_export( $kit_style, true ) . "\n" );
    exit( 1 );
}
$swiss_style = ashbpg_style_settings( array( 'look' => 'swiss', 'corners' => 'swiss' ) );
if ( 'minimal' !== $swiss_style['look'] || '' !== ( $swiss_style['corners'] ?? null ) ) {
    fwrite( STDERR, "An unknown look and corners must fall back to Minimal and no corners.\n" );
    exit( 1 );
}
if ( '' !== ( ashbpg_style_settings( array() )['corners'] ?? null ) ) {
    fwrite( STDERR, "Corners default to the look's own.\n" );
    exit( 1 );
}
$plain_html  = call_user_func( $ashbpg_test_shortcodes['ashbi_portfolio'], array( 'look' => 'brutal' ) );
$corner_html = call_user_func( $ashbpg_test_shortcodes['ashbi_portfolio'], array( 'look' => 'brutal', 'corners' => 'soft' ) );
if ( false !== strpos( $plain_html, 'data-ashbpg-corners' ) || false === strpos( $corner_html, 'data-ashbpg-corners="soft"' ) || false === strpos( $plain_html, 'data-ashbpg-look="brutal"' ) ) {
    fwrite( STDERR, "The grid must carry data-ashbpg-corners only when corners are set.\n" );
    exit( 1 );
}

// Kit 1.2.0: Shadow and Font print only when chosen.
$styled_html = ashbpg_work_shortcode( array( 'shadow' => 'hard', 'font' => 'mono' ) );
if ( false === strpos( $styled_html, 'data-ashbpg-shadow="hard"' ) || false === strpos( $styled_html, 'data-ashbpg-font="mono"' ) ) {
    fwrite( STDERR, "shadow and font must reach the grid.\n" );
    exit( 1 );
}
foreach ( array( array(), array( 'shadow' => '', 'font' => '' ), array( 'shadow' => 'look', 'font' => 'theme' ), array( 'shadow' => 'huge', 'font' => 'comic' ) ) as $unstyled ) {
    if ( preg_match( '/data-ashbpg-(shadow|font)/', ashbpg_work_shortcode( $unstyled ) ) ) {
        fwrite( STDERR, "No shadow or font attribute may print for: " . json_encode( $unstyled ) . "\n" );
        exit( 1 );
    }
}

echo "Portfolio shortcode contract passed.\n";
