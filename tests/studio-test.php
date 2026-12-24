<?php
/**
 * Contract tests for the Grid Studio preview input.
 */

define( 'ABSPATH', __DIR__ );
define( 'ASHBPG_PATH', dirname( __DIR__ ) . '/' );

function add_action() {}
function add_filter() {}
function plugin_basename( $file ) { return basename( $file ); }
function __( $text ) { return $text; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_title( $value ) { return preg_replace( '/[^a-z0-9%_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null; }

require dirname( __DIR__ ) . '/includes/admin.php';

$atts = ashbpg_preview_atts(
    array(
        'layout'     => 'Bento<script>',
        'accent'     => 'javascript:alert(1)',
        'columns'    => '40',
        'limit'      => '-5',
        'heading'    => '<b>Work</b>',
        'filters'    => '1',
        'post_type'  => 'page',
        'collection' => array( 'x' ),
    )
);

$expected = array(
    'layout'  => 'bentoscript',
    'accent'  => '',
    'columns' => '6',
    'heading' => 'Work',
    'filters' => 'show',
);

if ( $expected !== $atts ) {
    fwrite( STDERR, "Studio preview input was not cleaned as expected:\n" . var_export( $atts, true ) . "\n" );
    exit( 1 );
}

if ( 'hide' !== ashbpg_preview_atts( array( 'filters' => '0' ) )['filters'] || 'hide' !== ashbpg_preview_atts( 'nope' )['filters'] ) {
    fwrite( STDERR, "Filters must default to hidden.\n" );
    exit( 1 );
}

if ( 'collection' !== ( ashbpg_preview_atts( array( 'filter_by' => 'collection' ) )['filter_by'] ?? '' ) || 'tag' !== ( ashbpg_preview_atts( array( 'filter_by' => 'x<y' ) )['filter_by'] ?? '' ) ) {
    fwrite( STDERR, "Studio preview must pass filter_by as collection or tag.\n" );
    exit( 1 );
}

// Non-Latin slugs are stored percent-encoded; they must survive cleaning.
$slugs = ashbpg_preview_atts( array( 'collection' => '%d0%b2%d0%b8%d0%b4%d0%b5%d0%be', 'artist' => '%d0%b0%d0%bd%d0%bd%d0%b0' ) );
if ( '%d0%b2%d0%b8%d0%b4%d0%b5%d0%be' !== ( $slugs['collection'] ?? '' ) || '%d0%b0%d0%bd%d0%bd%d0%b0' !== ( $slugs['artist'] ?? '' ) ) {
    fwrite( STDERR, "Non-Latin Collection and Artist slugs must keep their %-encoding:\n" . var_export( $slugs, true ) . "\n" );
    exit( 1 );
}

$source = file_get_contents( dirname( __DIR__ ) . '/includes/admin.php' );
if ( false === strpos( $source, "check_ajax_referer( 'ashbpg_preview', 'nonce' )" ) || false === strpos( $source, "current_user_can( 'edit_posts' )" ) ) {
    fwrite( STDERR, "The preview endpoint must check its nonce and capability.\n" );
    exit( 1 );
}

// Kit 1.0.1 says "Preview updated." after each change; it must be translatable.
if ( false === strpos( $source, "'updated'      => __( 'Preview updated.', 'ashbi-portfolio-grid' )" ) ) {
    fwrite( STDERR, "Grid Studio must pass a translated 'updated' string to the kit.\n" );
    exit( 1 );
}

// Kit 1.1.0: the Look field lists the kit's seven looks, and Corners is a field.
foreach ( array( 'taxonomy_exists' => 'return false;', 'admin_url' => 'return "/wp-admin/" . $a;', 'wp_create_nonce' => 'return "nonce";' ) as $stub => $body ) {
    if ( ! function_exists( $stub ) ) {
        eval( "function {$stub}( \$a = '' ) { {$body} }" );
    }
}
// A theme with a red button and square corners, for Match my site.
function wp_get_global_settings() { return array(); }
function wp_get_global_styles() { return array( 'elements' => array( 'button' => array( 'color' => array( 'background' => '#c0392b' ), 'border' => array( 'radius' => '0' ) ) ) ); }
function wp_sprintf( $text, $list ) { return str_replace( '%l', implode( ' and ', $list ), $text ); }
$config = ashbpg_studio_config();
$fields = array();
foreach ( $config['fields'] as $field ) {
    $fields[ $field['key'] ] = $field;
}
if ( array( 'minimal', 'editorial', 'bold', 'glass', 'glow', 'brutal', 'aura' ) !== array_column( $fields['look']['options'] ?? array(), 0 ) ) {
    fwrite( STDERR, "The Look field must list the kit's seven looks in order.\n" );
    exit( 1 );
}
if ( 'seg' !== ( $fields['corners']['type'] ?? '' ) || '' !== ( $fields['corners']['default'] ?? null ) || array( '', 'sharp', 'soft', 'round' ) !== array_column( $fields['corners']['options'] ?? array(), 0 ) ) {
    fwrite( STDERR, "Studio needs a Corners field (Look default, Sharp, Soft, Round).\n" );
    exit( 1 );
}
if ( 'round' !== ( ashbpg_preview_atts( array( 'corners' => 'round' ) )['corners'] ?? '' ) ) {
    fwrite( STDERR, "The Studio preview must pass corners.\n" );
    exit( 1 );
}

// Kit 1.2.0: Shadow, Font and Match my site.
foreach ( array( 'shadow' => array( '', 'none', 'soft', 'hard' ), 'font' => array( '', 'serif', 'grotesk', 'mono' ) ) as $key => $values ) {
    if ( 'seg' !== ( $fields[ $key ]['type'] ?? '' ) || '' !== ( $fields[ $key ]['default'] ?? null ) || $values !== array_column( $fields[ $key ]['options'] ?? array(), 0 ) ) {
        fwrite( STDERR, "Studio needs a {$key} field with the kit's options.\n" );
        exit( 1 );
    }
    if ( $values[3] !== ( ashbpg_preview_atts( array( $key => $values[3] ) )[ $key ] ?? '' ) ) {
        fwrite( STDERR, "The Studio preview must pass {$key}.\n" );
        exit( 1 );
    }
}
$match = $config['match'] ?? array();
$got   = $match['values'] ?? array();
ksort( $got );
if ( array( 'accent' => '#c0392b', 'corners' => 'sharp', 'font' => '' ) !== $got || 'Match my site' !== ( $match['label'] ?? '' ) || 'Filled in accent and corners from your theme. Copy the shortcode to use them.' !== ( $match['notice'] ?? '' ) ) {
    fwrite( STDERR, "Match my site must fill in what the theme gave, and say so:\n" . var_export( $match, true ) . "\n" );
    exit( 1 );
}

echo "Grid Studio preview contract passed.\n";
