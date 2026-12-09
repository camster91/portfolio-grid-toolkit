<?php
/**
 * Kit 1.1.0: every look list comes from the kit (assets/ashbi-ui/looks.php),
 * so a look added to the kit reaches every place without a code change.
 */

$root     = dirname( __DIR__ );
$problems = array();
$scan     = function ( $path ) use ( &$scan, &$problems, $root ) {
    if ( is_dir( $path ) ) {
        foreach ( scandir( $path ) as $entry ) {
            if ( '.' !== $entry[0] ) {
                $scan( $path . '/' . $entry );
            }
        }
        return;
    }
    if ( ! preg_match( '/\.(php|js)$/', $path ) ) {
        return;
    }
    foreach ( file( $path ) as $number => $line ) {
        if ( preg_match( '/[\'"]editorial[\'"]/', $line ) ) {
            $problems[] = substr( $path, strlen( $root ) + 1 ) . ':' . ( $number + 1 ) . ': ' . trim( $line );
        }
    }
};
foreach ( array( 'includes', 'assets/js', 'blocks', 'ashbi-portfolio-grid.php', 'tests/integration' ) as $part ) {
    $scan( $root . '/' . $part );
}
if ( $problems ) {
    fwrite( STDERR, "Hard-coded look lists remain; read them from the kit:\n" . implode( "\n", $problems ) . "\n" );
    exit( 1 );
}

$looks = $root . '/assets/ashbi-ui/looks.php';
if ( ! is_file( $looks ) || false === strpos( (string) file_get_contents( $looks ), "'ashbi-portfolio-grid'" ) || false === strpos( (string) file_get_contents( $looks ), 'function ashbpg_kit_looks(' ) ) {
    fwrite( STDERR, "assets/ashbi-ui/looks.php must be the kit list built for ashbpg / ashbi-portfolio-grid.\n" );
    exit( 1 );
}
if ( '1.1.0' !== trim( (string) @file_get_contents( $root . '/assets/ashbi-ui/VERSION' ) ) ) {
    fwrite( STDERR, "The shared kit must be 1.1.0.\n" );
    exit( 1 );
}
foreach ( array( '.github/workflows/ci.yml', 'scripts/build-plugin.sh' ) as $file ) {
    if ( false === strpos( (string) file_get_contents( $root . '/' . $file ), 'assets/ashbi-ui/looks.php' ) ) {
        fwrite( STDERR, "{$file} must require assets/ashbi-ui/looks.php.\n" );
        exit( 1 );
    }
}

echo "No hard-coded look lists.\n";
