<?php
/**
 * Verify that the release zip holds only runtime files.
 *
 * Builds the plugin from a scratch copy of the repository that also contains
 * files a release must never ship (source maps, dotfiles, directory art and its sources,
 * node_modules, tests, docs), then inspects the zip.
 */

$repo    = dirname( __DIR__ );
$scratch = sys_get_temp_dir() . '/ashbpg-package-test-' . getmypid();

function ashbpg_package_test_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

function ashbpg_package_test_run( $command ) {
    exec( $command . ' 2>&1', $output, $status );
    if ( 0 !== $status ) {
        ashbpg_package_test_fail( "Command failed: {$command}\n" . implode( "\n", $output ) );
    }
    return $output;
}

ashbpg_package_test_run( 'rm -rf ' . escapeshellarg( $scratch ) . ' && mkdir -p ' . escapeshellarg( $scratch . '/repo' ) );
register_shutdown_function(
    function () use ( $scratch ) {
        exec( 'rm -rf ' . escapeshellarg( $scratch ) );
    }
);

// Copy the working tree (not .git) so uncommitted changes are tested too.
ashbpg_package_test_run( 'cd ' . escapeshellarg( $repo ) . ' && tar --exclude=./.git --exclude=./dist --exclude=./build -cf - . | (cd ' . escapeshellarg( $scratch . '/repo' ) . ' && tar -xf -)' );

$junk = array(
    'assets/js/main.js.map',
    'assets/css/.DS_Store',
    'assets/.eslintrc.json',
    '.wordpress-org/icon-128x128.png',
    'design/brand/banner.svg',
    'node_modules/example/index.js',
    'docs/notes.md',
    'tests/extra-test.php',
    '.env',
);
foreach ( $junk as $path ) {
    $full = $scratch . '/repo/' . $path;
    if ( ! is_dir( dirname( $full ) ) ) {
        mkdir( dirname( $full ), 0777, true );
    }
    file_put_contents( $full, 'x' );
}

$output  = ashbpg_package_test_run( 'bash ' . escapeshellarg( $scratch . '/repo/scripts/build-plugin.sh' ) . ' ' . escapeshellarg( $scratch . '/dist' ) );
$archive = trim( (string) end( $output ) );
if ( ! is_file( $archive ) ) {
    ashbpg_package_test_fail( 'The build script did not report the zip it wrote.' );
}

$listing = ashbpg_package_test_run( 'zipinfo -1 ' . escapeshellarg( $archive ) );
$files   = array_values( array_filter( $listing, fn( $line ) => '/' !== substr( $line, -1 ) ) );

foreach ( $files as $file ) {
    if ( 0 !== strpos( $file, 'ashbi-portfolio-grid/' ) ) {
        ashbpg_package_test_fail( "Everything must sit in the ashbi-portfolio-grid/ folder: {$file}" );
    }
    $relative = substr( $file, strlen( 'ashbi-portfolio-grid/' ) );
    foreach ( explode( '/', $relative ) as $part ) {
        if ( '' !== $part && '.' === $part[0] ) {
            ashbpg_package_test_fail( "Release zip contains a dotfile: {$file}" );
        }
    }
    if ( preg_match( '#^(tests|docs|design|scripts|node_modules|dist|build)/#', $relative ) ) {
        ashbpg_package_test_fail( "Release zip contains a development folder: {$file}" );
    }
    if ( preg_match( '/\.(map|md|mp4|mov)$/i', $relative ) ) {
        ashbpg_package_test_fail( "Release zip contains a non-runtime file: {$file}" );
    }
}

foreach ( array( 'ashbi-portfolio-grid.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'includes/shortcode.php', 'assets/js/main.js', 'assets/ashbi-ui/front.css', 'assets/ashbi-ui/looks.php' ) as $required ) {
    if ( ! in_array( 'ashbi-portfolio-grid/' . $required, $files, true ) ) {
        ashbpg_package_test_fail( "Release zip is missing {$required}." );
    }
}

echo "Release package boundary contract passed.\n";
