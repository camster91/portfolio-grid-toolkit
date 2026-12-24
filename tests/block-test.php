<?php
/**
 * Contract tests for the Portfolio block: its block.json and how block
 * attributes become shortcode attributes for the shared renderer.
 */

define( 'ABSPATH', __DIR__ );
define( 'ASHBPG_PATH', dirname( __DIR__ ) . '/' );
define( 'ASHBPG_URL', 'https://example.test/' );
define( 'ASHBPG_VERSION', 'test' );

function add_action() {}
function add_filter() {}
function __( $text ) { return $text; }

function ashbpg_block_test_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

$json = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/blocks/portfolio/block.json' ), true );
if ( ! is_array( $json ) ) {
    ashbpg_block_test_fail( 'blocks/portfolio/block.json is missing or not valid JSON.' );
}
foreach ( array(
    'apiVersion'   => 3,
    'name'         => 'ashbpg/portfolio',
    'textdomain'   => 'ashbi-portfolio-grid',
    'editorScript' => 'ashbpg-block-editor',
) as $key => $value ) {
    if ( ( $json[ $key ] ?? null ) !== $value ) {
        ashbpg_block_test_fail( "block.json {$key} must be " . var_export( $value, true ) . '.' );
    }
}
$defaults = array(
    'collection' => '',
    'artist'     => '',
    'layout'     => 'grid',
    'columns'    => 3,
    'look'       => 'minimal',
    'corners'    => '',
    'shadow'     => '',
    'font'       => '',
    'theme'      => 'light',
    'accent'     => '',
    'limit'      => 0,
    'heading'    => '',
    'filters'    => true,
    'filterBy'   => 'collection',
);
$found = array();
foreach ( (array) ( $json['attributes'] ?? array() ) as $name => $spec ) {
    $found[ $name ] = $spec['default'] ?? null;
}
if ( $defaults !== $found ) {
    ashbpg_block_test_fail( "block.json attributes and defaults differ from the spec:\n" . var_export( $found, true ) );
}
if ( false !== ( $json['supports']['html'] ?? true ) ) {
    ashbpg_block_test_fail( 'The block is server-rendered; supports.html must be false.' );
}

require dirname( __DIR__ ) . '/includes/block.php';

// New blocks: filters on, by Collection.
$atts = ashbpg_block_atts( $defaults );
$want = array(
    'layout'    => 'grid',
    'columns'   => '3',
    'look'      => 'minimal',
    'theme'     => 'light',
    'filters'   => 'show',
    'filter_by' => 'collection',
);
if ( $want !== $atts ) {
    ashbpg_block_test_fail( "Default block attributes map wrongly:\n" . var_export( $atts, true ) );
}

// Missing attributes fall back to the same defaults.
if ( $want !== ashbpg_block_atts( array() ) ) {
    ashbpg_block_test_fail( "An empty attribute list must give the block defaults:\n" . var_export( ashbpg_block_atts( array() ), true ) );
}

$atts = ashbpg_block_atts(
    array(
        'collection' => 'films',
        'artist'     => 'jane-doe',
        'columns'    => 9,
        'limit'      => 5,
        'heading'    => 'Work',
        'accent'     => '#e4572e',
        'filters'    => false,
        'filterBy'   => 'tag',
        'post_type'  => 'page',
        'layout'     => array( 'grid' ),
    )
);
$want = array(
    'layout'     => 'grid',
    'columns'    => '6',
    'look'       => 'minimal',
    'theme'      => 'light',
    'filters'    => 'hide',
    'filter_by'  => 'tag',
    'collection' => 'films',
    'artist'     => 'jane-doe',
    'accent'     => '#e4572e',
    'limit'      => '5',
    'heading'    => 'Work',
);
ksort( $want );
ksort( $atts );
if ( $want !== $atts ) {
    ashbpg_block_test_fail( "Block attributes must map to clean shortcode attributes:\n" . var_export( $atts, true ) );
}

if ( ! preg_match( "/getEntityRecords\\('taxonomy', 'ashbpg_artist'/", file_get_contents( dirname( __DIR__ ) . '/assets/js/block.js' ) ) || false === strpos( file_get_contents( dirname( __DIR__ ) . '/assets/js/block.js' ), "set('artist')" ) ) {
    ashbpg_block_test_fail( 'The block needs an Artist picker, like Grid Studio.' );
}
if ( 'collection' !== ashbpg_block_atts( array( 'filterBy' => 'nonsense' ) )['filter_by'] ) {
    ashbpg_block_test_fail( 'An unknown filterBy must fall back to the block default, collection.' );
}

$script = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/block.js' );
if ( false === strpos( $script, "registerBlockType('ashbpg/portfolio'" ) || false === strpos( $script, 'ServerSideRender' ) ) {
    ashbpg_block_test_fail( 'assets/js/block.js must register ashbpg/portfolio with a server-rendered preview.' );
}

// Authors and Contributors cannot read terms in the edit context, so the
// Collection list must ask for the view context.
if ( ! preg_match( "/getEntityRecords\\('taxonomy', 'ashbpg_collection', \\{[^}]*context: 'view'/", $script ) ) {
    ashbpg_block_test_fail( 'The Collection list must load terms with context: view, or Authors see an empty list.' );
}

// Kit 1.1.0: corners pass through only when set.
if ( 'round' !== ( ashbpg_block_atts( array( 'corners' => 'round' ) )['corners'] ?? '' ) || array_key_exists( 'corners', ashbpg_block_atts( array( 'corners' => '' ) ) ) ) {
    ashbpg_block_test_fail( 'Block corners must pass through when set, and only then.' );
}
$block_json = json_decode( file_get_contents( dirname( __DIR__ ) . '/blocks/portfolio/block.json' ), true );
if ( array( 'type' => 'string', 'default' => '' ) !== ( $block_json['attributes']['corners'] ?? null ) ) {
    ashbpg_block_test_fail( 'block.json needs a corners attribute (string, default empty).' );
}

// Kit 1.2.0: so do shadow and font, and the block offers both.
foreach ( array( 'shadow' => 'hard', 'font' => 'mono' ) as $key => $value ) {
    if ( $value !== ( ashbpg_block_atts( array( $key => $value ) )[ $key ] ?? '' ) || array_key_exists( $key, ashbpg_block_atts( array( $key => '' ) ) ) ) {
        ashbpg_block_test_fail( "Block {$key} must pass through when set, and only then." );
    }
    if ( false === strpos( $script, "set('{$key}')" ) || false === strpos( $script, "kitOptions('{$key}s')" ) ) {
        ashbpg_block_test_fail( "The block needs a {$key} picker listing the kit's options." );
    }
}
$block_source = file_get_contents( dirname( __DIR__ ) . '/includes/block.php' );
if ( false === strpos( $block_source, "ashbpg_kit_options( 'shadows' )" ) || false === strpos( $block_source, "ashbpg_kit_options( 'fonts' )" ) ) {
    ashbpg_block_test_fail( 'The editor script needs the kit shadow and font lists.' );
}

echo "Portfolio block contract passed.\n";
