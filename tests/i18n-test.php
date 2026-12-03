<?php
/**
 * Translation rules: one text domain, translator comments on placeholders,
 * and no visitor-facing English hard-coded in the front-end script.
 */

$root  = dirname( __DIR__ );
$files = array_merge( array( $root . '/ashbi-portfolio-grid.php' ), glob( $root . '/includes/*.php' ) );

function ashbpg_i18n_test_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

$gettext = '(?:__|_e|_x|_ex|_n|_nx|esc_html__|esc_html_e|esc_html_x|esc_attr__|esc_attr_e|esc_attr_x)';
foreach ( $files as $file ) {
    $name   = substr( $file, strlen( $root ) + 1 );
    $source = file_get_contents( $file );
    $lines  = explode( "\n", $source );

    if ( ! preg_match_all( '/\b' . $gettext . '\(\s*(\'(?:[^\'\\\\]|\\\\.)*\')(.*?)\)/', $source, $calls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
        continue;
    }
    foreach ( $calls as $call ) {
        $line_no = substr_count( substr( $source, 0, $call[0][1] ), "\n" );
        $args    = $call[2][0];
        if ( ! preg_match( "/'([a-z0-9-]+)'\s*$/", $args, $domain ) || 'ashbi-portfolio-grid' !== $domain[1] ) {
            ashbpg_i18n_test_fail( "{$name}:" . ( $line_no + 1 ) . " must use the ashbi-portfolio-grid text domain." );
        }
        if ( preg_match( '/%(\d+\$)?[sd]/', $call[1][0] ) ) {
            $context = implode( "\n", array_slice( $lines, max( 0, $line_no - 3 ), 4 ) );
            if ( false === strpos( $context, 'translators:' ) ) {
                ashbpg_i18n_test_fail( "{$name}:" . ( $line_no + 1 ) . ' needs a translators: comment for its placeholder.' );
            }
        }
    }
}

$script = file_get_contents( $root . '/assets/js/main.js' );
foreach ( array( "' project video'", "'Portfolio project'" ) as $english ) {
    if ( false !== strpos( $script, $english ) ) {
        ashbpg_i18n_test_fail( "assets/js/main.js hard-codes {$english}; pass the translated text from PHP." );
    }
}

echo "Translation contract passed.\n";
