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

// Credits and the empty message stay close to the text colour: the kit's 68%
// muted fails on a darker-grey theme text such as #444 (3.95:1).
$credit = ashbpg_looks_rules( $css, '.ashbpg-agency' );
if ( ! preg_match( '/color:\s*color-mix\(in srgb, currentColor (\d+)%, transparent\)/', $credit, $mix ) || (int) $mix[1] < 85 ) {
    ashbpg_looks_fail( 'Credits must use at least 85% of the text colour.' );
}
if ( $credit !== ashbpg_looks_rules( $css, '.ashbpg-empty' ) && false === strpos( ashbpg_looks_rules( $css, '.ashbpg-empty' ), $mix[0] ) ) {
    ashbpg_looks_fail( 'The empty message must use the same colour as credits.' );
}

// Filter buttons: the ring sits inside the pill in its own text colour, so
// it contrasts on the accent (active) and on the page (inactive) alike.
$pill = ashbpg_looks_rules( $css, '.ashbpg-filter-btn:focus-visible' );
if ( ! preg_match( '/outline:\s*3px solid currentColor/', $pill ) || ! preg_match( '/outline-offset:\s*-\d+px/', $pill ) ) {
    ashbpg_looks_fail( 'Filter buttons need a 3px currentColor focus ring inside the pill.' );
}

// Glass outside Dark tints from the text colour, not Canvas, so the card
// stays dark under light text on a dark page.
$glass_tokens = ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-look="glass"]:not([data-ashbpg-theme="dark"])' );
if ( false === strpos( $glass_tokens, '--ashbpg-card-bg: color-mix(in srgb, currentColor' ) || false === strpos( $glass_tokens, '--ashbpg-card-border: 1px solid color-mix(in srgb, currentColor' ) ) {
    ashbpg_looks_fail( 'Glass cards must tint from currentColor, not Canvas.' );
}

// Bento: white titles sit on the image, so the shade under them must be
// dark enough (white on black at 55% over white is 4.7:1).
$bento = ashbpg_looks_rules( $css, '.ashbpg-layout-bento .ashbpg-info' );
if ( ! preg_match( '/linear-gradient\(to top,\s*rgb\(0 0 0 \/ ([\d.]+)\),\s*rgb\(0 0 0 \/ ([\d.]+)\) (\d+)%/', $bento, $shade ) || (float) $shade[1] < 0.75 || (float) $shade[2] < 0.55 || (int) $shade[3] < 60 ) {
    ashbpg_looks_fail( 'The bento shade must be at least 75% black at the bottom and 55% up to 60% of the caption.' );
}

// The filter bar is only hidden when filters are turned off.
if ( preg_match( '/display:\s*none/', ashbpg_looks_rules( $css, '.ashbpg-filters' ) ) || ! preg_match( '/display:\s*none/', ashbpg_looks_rules( $css, '.ashbpg-container--filters-hidden .ashbpg-filters' ) ) ) {
    ashbpg_looks_fail( 'Only .ashbpg-container--filters-hidden may hide the filter bar.' );
}

// Nothing smaller than 12px, also on phones.
if ( preg_match_all( '/font-size:\s*(\d+(?:\.\d+)?)px/', $css, $sizes ) && min( array_map( 'floatval', $sizes[1] ) ) < 12 ) {
    ashbpg_looks_fail( 'Text must be at least 12px; found ' . min( $sizes[1] ) . 'px.' );
}

// Kit 1.1.0: Glow, Brutal and Aura give each project a card from the kit's card
// tokens (Bold and Glass draw their own). Bold's rules need no counterpart: it
// fills the card with the accent; the new looks keep a page-coloured card.
foreach ( array( 'glow', 'brutal', 'aura' ) as $look ) {
    $card = ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-look="' . $look . '"] .ashbpg-item-inner' );
    foreach ( array( 'background: var(--ashbpg-card-bg)', 'background-image: var(--ashbpg-card-image)', 'border: var(--ashbpg-card-border)', 'border-radius: var(--ashbpg-card-radius)', 'box-shadow: var(--ashbpg-card-shadow)', 'color: var(--ashbpg-card-ink)' ) as $want ) {
        if ( false === strpos( $card, $want ) ) {
            ashbpg_looks_fail( "{$look} must give each project a card ({$want})." );
        }
    }
    if ( false === strpos( ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-look="' . $look . '"] .ashbpg-layout-bento .ashbpg-item-inner' ), 'padding: 0' ) ) {
        ashbpg_looks_fail( "{$look} bento tiles fill their cell (padding 0), like Bold and Glass." );
    }
    // The image sits inside the card; never a negative radius (Brutal and Sharp are 0).
    if ( false === strpos( ashbpg_looks_rules( $css, '.ashbpg-ui[data-ashbpg-look="' . $look . '"] .ashbpg-media' ), 'border-radius: max(0px, calc(var(--ashbpg-card-radius) - 6px))' ) ) {
        ashbpg_looks_fail( "{$look} images round a little less than their card." );
    }
}

// The browser check covers all seven looks, a very light accent, and Corners.
$browser = file_get_contents( dirname( __DIR__ ) . '/tests/browser-looks.cjs' );
$fixture = file_get_contents( dirname( __DIR__ ) . '/tests/integration/looks-fixture.php' );
foreach ( array( 'glow', 'brutal', 'aura' ) as $look ) {
    if ( false === strpos( $browser, "'{$look}'" ) ) {
        ashbpg_looks_fail( "tests/browser-looks.cjs must check {$look}." );
    }
}
if ( false === strpos( $fixture, '#ffd400' ) || false === strpos( $fixture, 'corners=\\"round\\"' ) || false === strpos( $fixture, 'corners=\\"sharp\\"' ) || false === strpos( $browser, 'corners-round' ) ) {
    ashbpg_looks_fail( 'The looks fixture needs #ffd400 cases and round/sharp corners, checked in the browser.' );
}

// A chosen shadow goes on Bold's accent card, not on the image inside its padding.
if ( ! preg_match( '/^\.ashbpg-ui\[data-ashbpg-look="bold"\]\[data-ashbpg-shadow\] \.ashbpg-item-inner \{\s*box-shadow: var\(--ashbpg-card-shadow\);/m', $css )
    || ! preg_match( '/^\.ashbpg-ui\[data-ashbpg-look="bold"\]\[data-ashbpg-shadow\] \.ashbpg-media[,\s][^}]*box-shadow: none;/m', $css ) ) {
    ashbpg_looks_fail( 'A chosen shadow must be on the Bold card, not its image.' );
}

// Every Bold rule needs a Brutal counterpart, or a reason it does not (the plan's drift guard).
$ashbpg_bold_allow = array(
    // Bold puts the credit on an accent block; Brutal's card is a light tint with CanvasText ink, where the muted credit reads.
    '.ashbpg-agency' => true,
    // Brutal's card already carries the shadow and its image never does.
    '[data-ashbpg-shadow] .ashbpg-item-inner' => true,
    '[data-ashbpg-shadow] .ashbpg-media' => true,
);
preg_match_all( '/^\.ashbpg-ui\[data-ashbpg-look="bold"\]([^,{]+)/m', $css, $ashbpg_bold );
foreach ( $ashbpg_bold[1] as $ashbpg_rest ) {
    $ashbpg_rest = trim( $ashbpg_rest );
    if ( isset( $ashbpg_bold_allow[ $ashbpg_rest ] ) ) {
        continue;
    }
    if ( false === strpos( $css, '.ashbpg-ui[data-ashbpg-look="brutal"] ' . $ashbpg_rest ) ) {
        ashbpg_looks_fail( "Bold styles \"{$ashbpg_rest}\" but Brutal does not: add a Brutal rule or a reason to the allowlist." );
    }
}

echo "Looks stylesheet contract passed.\n";
