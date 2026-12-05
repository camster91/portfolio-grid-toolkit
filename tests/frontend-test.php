<?php
/**
 * Front-end behaviour: runs assets/js/main.js in Node against a small fake DOM
 * (tests/js/main-harness.js), and checks the stylesheet rules that behaviour
 * relies on.
 */

$root = dirname( __DIR__ );

function ashbpg_frontend_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

$css = file_get_contents( $root . '/assets/css/style.css' );

// `.ashbpg-item { display: block }` beats the browser's [hidden] rule, so
// filtered-out items stayed visible. The plugin must hide them itself.
if ( ! preg_match( '/\.ashbpg-item\[hidden\]\s*\{[^}]*display:\s*none/', $css ) ) {
    ashbpg_frontend_fail( 'style.css must hide filtered-out items: .ashbpg-item[hidden] { display: none }.' );
}

// Every class the plugin styles carries its prefix.
if ( preg_match_all( '/(?<![\w-])\.(?!ashbpg-)(active|caption-block|caption-label|caption-value)(?![\w-])/', $css, $m ) ) {
    ashbpg_frontend_fail( 'style.css uses unprefixed classes: ' . implode( ', ', array_unique( $m[0] ) ) );
}
foreach ( array( '.ashbpg-caption-block', '.ashbpg-caption-label', '.ashbpg-caption-value' ) as $selector ) {
    if ( false === strpos( $css, $selector ) ) {
        ashbpg_frontend_fail( "style.css must style {$selector}." );
    }
}

$node = trim( (string) shell_exec( 'command -v node' ) );
if ( '' === $node ) {
    ashbpg_frontend_fail( 'Node.js is needed to run tests/js/main-harness.js.' );
}
exec( escapeshellarg( $node ) . ' ' . escapeshellarg( $root . '/tests/js/main-harness.js' ) . ' 2>&1', $output, $status );
if ( 0 !== $status ) {
    ashbpg_frontend_fail( implode( "\n", $output ) );
}

echo "Front-end behaviour contract passed.\n";
