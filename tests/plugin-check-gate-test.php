<?php
/**
 * The CI Plugin Check gate fails on any finding, warnings included.
 *
 * WordPress/plugin-check-action only fails on errors by default, so warnings
 * used to pass silently. scripts/plugin-check-gate.php reads the action's
 * results file and must exit non-zero for any error or warning, and also when
 * the results file is missing or unreadable (so a broken check never passes).
 */

$root  = dirname( __DIR__ );
$gate  = $root . '/scripts/plugin-check-gate.php';
$tmp   = sys_get_temp_dir() . '/ashbpg-gate-' . getmypid();
$fails = array();

if ( ! is_dir( $tmp ) ) {
    mkdir( $tmp );
}

function ashbpg_gate_run( $gate, $file ) {
    $output = array();
    $code   = 0;
    exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $gate ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $output, $code );
    return array( $code, implode( "\n", $output ) );
}

function ashbpg_gate_fixture( $tmp, $name, $content ) {
    $path = $tmp . '/' . $name . '.txt';
    file_put_contents( $path, $content );
    return $path;
}

$warning = '{"line":3,"column":1,"type":"WARNING","code":"WordPress.PHP.DevelopmentFunctions.error_log_error_log","message":"error_log() found.","docs":"","severity":5}';
$error   = '{"line":0,"column":0,"type":"ERROR","code":"textdomain_mismatch","message":"Wrong text domain.","docs":"","severity":5}';

$cases = array(
    // name => array( results file content or null for a missing file, expected exit code 0/1 ).
    'clean (no output)'        => array( '', 0 ),
    'clean (success message)'  => array( "Success: Checks complete. No errors found.\n", 0 ),
    'only a warning'           => array( "FILE: includes/admin.php\n[{$warning}]\n", 1 ),
    'only an error'            => array( "FILE: readme.txt\n[{$error}]\n", 1 ),
    'warning in second file'   => array( "FILE: a.php\n[]\nFILE: b.php\n[{$warning}]\n", 1 ),
    'wp-env noise around JSON' => array( "ℹ Starting 'wp plugin check' on the cli container.\nFILE: a.php\n[{$warning}]\n✔ Ran `wp plugin check` in 'cli'. (in 2s 10ms)\n", 1 ),
    'unparseable results'      => array( "FILE: a.php\n[{not json\n", 1 ),
    'missing results file'     => array( null, 1 ),
);

foreach ( $cases as $name => $case ) {
    list( $content, $expected ) = $case;
    $path = null === $content ? $tmp . '/does-not-exist.txt' : ashbpg_gate_fixture( $tmp, md5( $name ), $content );
    list( $code, $output ) = ashbpg_gate_run( $gate, $path );
    $ok = 0 === $expected ? 0 === $code : 0 !== $code;
    if ( ! $ok ) {
        $fails[] = "{$name}: expected " . ( $expected ? 'failure' : 'success' ) . ", got exit {$code}. Output: {$output}";
    }
}

// The CI job must run the gate on the action's results file.
$ci = (string) file_get_contents( $root . '/.github/workflows/ci.yml' );
if ( ! preg_match( '/php scripts\/plugin-check-gate\.php "?\$\{\{ runner\.temp \}\}\/plugin-check-results\.txt"?/', $ci ) ) {
    $fails[] = 'ci.yml plugin-check job does not run scripts/plugin-check-gate.php on ${{ runner.temp }}/plugin-check-results.txt.';
}
if ( ! preg_match( '/plugin-check-action@[^\n]+\n(?:[ \t]+[^\n]*\n)*?[ \t]+strict:\s*[\'"]?true/', $ci ) ) {
    $fails[] = 'ci.yml plugin-check-action step does not set strict: true.';
}

array_map( 'unlink', glob( $tmp . '/*' ) ?: array() );
rmdir( $tmp );

if ( $fails ) {
    fwrite( STDERR, "Plugin Check gate:\n- " . implode( "\n- ", $fails ) . "\n" );
    exit( 1 );
}
echo "Plugin Check gate fails on any warning or error, and on missing results.\n";
