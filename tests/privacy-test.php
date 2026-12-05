<?php
/**
 * Video embeds start only when a visitor opens a project, and use the
 * providers' privacy-friendly players.
 */

$script = file_get_contents( dirname( __DIR__ ) . '/assets/js/main.js' );

$rules = array(
    'https://www.youtube-nocookie.com/embed/' => 'YouTube videos must use the youtube-nocookie.com player.',
    'dnt=1'                                   => 'Vimeo videos must ask Vimeo not to track the visitor (dnt=1).',
);
foreach ( $rules as $needle => $message ) {
    if ( false === strpos( $script, $needle ) ) {
        fwrite( STDERR, $message . "\n" );
        exit( 1 );
    }
}
if ( false !== strpos( $script, 'https://www.youtube.com/embed/' ) ) {
    fwrite( STDERR, "YouTube videos must not use the tracking youtube.com player.\n" );
    exit( 1 );
}

echo "Video embed privacy contract passed.\n";
