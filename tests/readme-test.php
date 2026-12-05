<?php
/**
 * WordPress.org readme and header rules for the Ashbi plugin family.
 */

$root   = dirname( __DIR__ );
$readme = file_get_contents( $root . '/readme.txt' );
$main   = file_get_contents( $root . '/ashbi-portfolio-grid.php' );

function ashbpg_readme_test_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

function ashbpg_readme_field( $source, $field ) {
    return preg_match( '/^(?:\s*\*\s*)?' . preg_quote( $field, '/' ) . ':\s*(.+)$/m', $source, $m ) ? trim( $m[1] ) : '';
}

$expected = array(
    'Requires at least' => '6.6',
    'Requires PHP'      => '8.2',
    'Tested up to'      => '7.1',
);
foreach ( $expected as $field => $value ) {
    if ( $value !== ashbpg_readme_field( $readme, $field ) ) {
        ashbpg_readme_test_fail( "readme.txt \"{$field}\" must be {$value}, found \"" . ashbpg_readme_field( $readme, $field ) . '".' );
    }
}
foreach ( array( 'Requires at least', 'Requires PHP' ) as $field ) {
    if ( ashbpg_readme_field( $main, $field ) !== ashbpg_readme_field( $readme, $field ) ) {
        ashbpg_readme_test_fail( "Plugin header and readme.txt disagree on \"{$field}\"." );
    }
}

$tags = array_filter( array_map( 'trim', explode( ',', ashbpg_readme_field( $readme, 'Tags' ) ) ) );
if ( ! $tags || count( $tags ) > 5 ) {
    ashbpg_readme_test_fail( 'readme.txt needs between 1 and 5 tags.' );
}

// The short description is the first paragraph after the header block.
$parts = preg_split( '/\R\R/', trim( $readme ) );
$short = trim( $parts[1] ?? '' );
if ( '' === $short || 0 === strpos( $short, '==' ) || strlen( $short ) > 150 ) {
    ashbpg_readme_test_fail( 'readme.txt short description must exist and be at most 150 characters (' . strlen( $short ) . ').' );
}

if ( 'ashbi-portfolio-grid' !== ashbpg_readme_field( $main, 'Text Domain' ) ) {
    ashbpg_readme_test_fail( 'The plugin header must declare the ashbi-portfolio-grid text domain.' );
}

if ( false === stripos( $readme, 'youtube' ) || false === stripos( $readme, 'vimeo' ) || ! preg_match( '/= .*(personal data|privacy).* =/i', $readme ) ) {
    ashbpg_readme_test_fail( 'readme.txt must explain, in a privacy FAQ, what happens when a visitor plays a YouTube or Vimeo video.' );
}

echo "readme.txt directory rules passed.\n";
