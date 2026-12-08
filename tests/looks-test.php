<?php
/**
 * Stylesheet contract for the family looks. The browser test
 * (tests/browser-looks.cjs) checks the rendered result; this one catches the
 * same mistakes without a browser.
 */

$css = file_get_contents( dirname( __DIR__ ) . '/assets/css/style.css' );

function ashbpg_looks_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

/**
 * Declarations of every rule whose selector list contains $selector exactly.
 */
function ashbpg_looks_rules( $css, $selector ) {
    $found = '';
    preg_match_all( '/([^{}]+)\{([^{}]*)\}/', preg_replace( '#/\*.*?\*/#s', '', $css ), $rules, PREG_SET_ORDER );
    foreach ( $rules as $rule ) {
        $selectors = array_map( 'trim', explode( ',', $rule[1] ) );
        if ( in_array( $selector, $selectors, true ) ) {
            $found .= $rule[2];
        }
    }
    return $found;
}

// Credits and the empty message follow the theme's text colour (kit muted),
// never a fixed grey that fails on dark or coloured backgrounds.
foreach ( array( '.ashbpg-agency', '.ashbpg-empty' ) as $selector ) {
    if ( preg_match( '/color:\s*#/', ashbpg_looks_rules( $css, $selector ) ) ) {
        ashbpg_looks_fail( "{$selector} must not hard-code a grey; use the kit's muted colour." );
    }
}

// Focus ring: currentColor always contrasts with what's behind the text.
if ( false !== stripos( $css, '#ffb568' ) ) {
    ashbpg_looks_fail( 'The focus ring must not use #ffb568 (under 3:1 on white).' );
}
if ( ! preg_match( '/outline:\s*3px solid currentColor/', ashbpg_looks_rules( $css, '.ashbpg-item:focus-visible' ) ) ) {
    ashbpg_looks_fail( 'The project focus ring must be 3px solid currentColor.' );
}

// Dark paints its own panel; Auto does when the system is dark.
if ( ! preg_match( '/background(-color)?:/', ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-theme="dark"]' ) ) ) {
    ashbpg_looks_fail( 'The Dark theme must paint its own panel background.' );
}
if ( ! preg_match( '/@media \(prefers-color-scheme: dark\)\s*\{[^@]*\.ashbpg-ui\[data-ashbpg-theme="auto"\][^{]*\{[^}]*background/s', $css ) ) {
    ashbpg_looks_fail( 'The Auto theme must paint the dark panel when the system is dark.' );
}

// Glass draws a card from the kit's card tokens.
$glass = ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-look="glass"] .ashbpg-item-inner' );
foreach ( array( 'var(--ashbpg-card-bg)', 'var(--ashbpg-card-border)', 'var(--ashbpg-card-shadow)' ) as $token ) {
    if ( false === strpos( $glass, $token ) ) {
        ashbpg_looks_fail( "The Glass card must use {$token}." );
    }
}

echo "Looks stylesheet contract passed.\n";
