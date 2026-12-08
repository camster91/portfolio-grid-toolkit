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
    'Tested up to'      => '7.2',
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

// 1.2.0: the version that renames the stored data and asks before moving it.
if ( '1.2.0' !== ashbpg_readme_field( $readme, 'Stable tag' ) || '1.2.0' !== ashbpg_readme_field( $main, 'Version' ) ) {
    ashbpg_readme_test_fail( 'This release is 1.2.0: plugin header Version and readme Stable tag must say so.' );
}
if ( ! preg_match( "/define\\( 'ASHBPG_VERSION', '1\\.2\\.0' \\);/", $main ) ) {
    ashbpg_readme_test_fail( 'ASHBPG_VERSION must be 1.2.0.' );
}

function ashbpg_readme_section( $readme, $name ) {
    return preg_match( '/^== ' . preg_quote( $name, '/' ) . ' ==\R(.*?)(?=^== |\z)/ms', $readme, $m ) ? $m[1] : '';
}
function ashbpg_readme_entry( $section, $version ) {
    return preg_match( '/^= ' . preg_quote( $version, '/' ) . ' =\R(.*?)(?=^= |\z)/ms', $section, $m ) ? trim( $m[1] ) : '';
}

$changelog = ashbpg_readme_entry( ashbpg_readme_section( $readme, 'Changelog' ), '1.2.0' );
$notice    = ashbpg_readme_entry( ashbpg_readme_section( $readme, 'Upgrade Notice' ), '1.2.0' );
if ( '' === $changelog || false === stripos( $changelog, 'ashbpg_project' ) || false === stripos( $changelog, 'move' ) ) {
    ashbpg_readme_test_fail( 'The 1.2.0 changelog must describe the rename to ashbpg_ names and the "move my projects" step.' );
}
if ( '' === $notice || strlen( $notice ) > 300 || false === stripos( $notice, 'move' ) ) {
    ashbpg_readme_test_fail( 'The 1.2.0 Upgrade Notice must tell upgraders to move their projects, in at most 300 characters.' );
}

// The FAQ must describe the button, not an automatic move.
$faq = ashbpg_readme_section( $readme, 'Frequently Asked Questions' );
foreach ( array( 'Nothing you need to do', 'a few hundred projects per page load', 'move to the plugin\'s post type when you update' ) as $stale ) {
    if ( false !== stripos( $faq, $stale ) ) {
        ashbpg_readme_test_fail( "The FAQ still says the move is automatic: \"{$stale}\"." );
    }
}
if ( false === stripos( $faq, 'Move them over' ) || false === stripos( $faq, 'Not mine' ) ) {
    ashbpg_readme_test_fail( 'The FAQ must explain the "Move them over" and "Not mine" buttons.' );
}

// WordPress.org guideline 7: a dedicated section for every outside service.
$services = ashbpg_readme_section( $readme, 'External services' );
if ( '' === $services ) {
    ashbpg_readme_test_fail( 'readme.txt needs an == External services == section.' );
}
foreach ( array(
    'youtube-nocookie.com',
    'player.vimeo.com',
    'dnt=1',
    'IP address',
    'https://www.youtube.com/t/terms',
    'https://policies.google.com/privacy',
    'https://vimeo.com/terms',
    'https://vimeo.com/privacy',
) as $needle ) {
    if ( false === stripos( $services, $needle ) ) {
        ashbpg_readme_test_fail( "External services section must mention {$needle}." );
    }
}
if ( ! preg_match( '/only when a visitor (opens|plays)/i', $services ) ) {
    ashbpg_readme_test_fail( 'External services section must say data is sent only when a visitor opens a video.' );
}

// The upgrade FAQ quotes the notice as it is now, and asks for a backup.
if ( false !== strpos( $readme, 'from an earlier version of Ashbi Portfolio Grid. Move them over?' ) ) {
    ashbpg_readme_test_fail( 'The FAQ quotes the old migration notice; it no longer claims the posts are this plugin\'s.' );
}
if ( false === stripos( $readme, 'back up your database' ) ) {
    ashbpg_readme_test_fail( 'The upgrade FAQ must ask for a database backup before moving.' );
}
// The second shortcode name is explained: it is this plugin's own 1.0 name.
if ( ! preg_match( '/`\[pgtk_work\]`[^\n]*1\.0[^\n]*same as `\[ashbi_portfolio\]`/', $readme ) ) {
    ashbpg_readme_test_fail( 'The FAQ must explain that [pgtk_work] is the 1.0 name and works the same as [ashbi_portfolio].' );
}

// When another theme or plugin owns `portfolio`, only Not mine is offered.
if ( false !== strpos( $readme, 'warns you when another theme or plugin registers that post type' ) || ! preg_match( '/only \*\*Not mine\*\* is offered/', ashbpg_readme_section( $readme, 'Frequently Asked Questions' ) ) ) {
    ashbpg_readme_test_fail( 'The theme FAQ must say only Not mine is offered when another theme or plugin uses `portfolio`.' );
}
// Other video links play from wherever the file is stored, not always this site.
if ( false !== strpos( $readme, 'Videos you host yourself (MP4 links) load from your own site' ) || false === strpos( $readme, 'loads from wherever that file is stored' ) ) {
    ashbpg_readme_test_fail( 'The privacy FAQ must say other video links load from wherever the file is stored.' );
}

echo "readme.txt directory rules passed.\n";
