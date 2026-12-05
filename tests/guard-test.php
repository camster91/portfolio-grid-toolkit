<?php
/**
 * Every PHP file that ships must refuse to run when loaded directly.
 */

$root  = dirname( __DIR__ );
$files = array_merge(
    array( $root . '/ashbi-portfolio-grid.php', $root . '/uninstall.php' ),
    glob( $root . '/includes/*.php' )
);

foreach ( $files as $file ) {
    $source = file_get_contents( $file );
    if ( ! preg_match( "/defined\(\s*'ABSPATH'\s*\)/", $source ) ) {
        fwrite( STDERR, 'Missing ABSPATH guard: ' . substr( $file, strlen( $root ) + 1 ) . "\n" );
        exit( 1 );
    }
}

echo "Direct-access guard contract passed.\n";
