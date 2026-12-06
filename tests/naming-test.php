<?php
/**
 * Every name the plugin registers or stores carries its own prefix.
 *
 * WordPress.org reviewers reject generic names such as a `portfolio` post type
 * or a `client` meta key, because they collide with themes and other plugins.
 * The old 1.x names may appear only in includes/migrate.php (which moves data
 * off them) and uninstall.php (which cleans up after them).
 */

$root  = dirname( __DIR__ );
$files = array_merge( array( $root . '/ashbi-portfolio-grid.php' ), glob( $root . '/includes/*.php' ) );
$legacy_allowed = array( 'includes/migrate.php' );
$failures = array();

function ashbpg_naming_fail( &$failures, $file, $source, $offset, $message ) {
    $line       = substr_count( substr( $source, 0, $offset ), "\n" ) + 1;
    $failures[] = "{$file}:{$line}: {$message}";
}

foreach ( $files as $path ) {
    $file   = substr( $path, strlen( $root ) + 1 );
    $source = file_get_contents( $path );

    // 1. Old 1.x names only in the migration.
    if ( ! in_array( $file, $legacy_allowed, true ) ) {
        $legacy = '/(?<!\[)[\'"](portfolio|portfolio_collection|portfolio_artist|portfolio_text|subtitle|video_link|client|agency|director|editor|production_credit|image)[\'"](?!\s*=>)|post_type=portfolio\b|(?:save_post|add_meta_boxes|manage)_portfolio\b/';
        // Array keys used as short field names are fine ('client' => ...,
        // $item['agency']); a value or argument with a generic name is not.
        if ( preg_match_all( $legacy, $source, $matches, PREG_OFFSET_CAPTURE ) ) {
            foreach ( $matches[0] as $match ) {
                ashbpg_naming_fail( $failures, $file, $source, $match[1], "generic name {$match[0]}" );
            }
        }
    }

    // 2. Literal names passed to registration and storage APIs.
    $rules = array(
        '/register_post_type\(\s*\'([^\']+)\'/'                                  => '/^ashbpg_/',
        '/register_taxonomy\(\s*\'([^\']+)\'/'                                   => '/^ashbpg_/',
        '/(?:get|add|update|delete|register)_post_meta\(\s*[^,]+,\s*\'([^\']+)\'/' => '/^(ashbpg_|_elementor_data$|_thumbnail_id$)/',
        '/(?:get|add|update|delete)_(?:option|transient|site_option)\(\s*\'([^\']+)\'/' => '/^ashbpg_/',
        '/set_transient\(\s*\'([^\']+)\'/'                                       => '/^ashbpg_/',
        '/(?:do_action|apply_filters)\(\s*\'([^\']+)\'/'                         => '/^ashbpg_/',
        '/wp_(?:register|enqueue)_(?:script|style)\(\s*\'([^\']+)\'/'            => '/^(ashbpg-|jquery)/',
        '/(?:wp_create_nonce|wp_verify_nonce|check_ajax_referer|wp_nonce_field)\(\s*\'([^\']+)\'/' => '/^ashbpg_/',
        '/add_action\(\s*\'wp_ajax_(?:nopriv_)?([^\']+)\'/'                       => '/^ashbpg_/',
        '/add_shortcode\(\s*\'([^\']+)\'/'                                        => '/^(ashbi_portfolio|pgtk_work)$/',
        // `page` is WordPress's own type: the plugin makes one portfolio page.
        '/\'post_type\'\s*=>\s*\'([^\']+)\'/'                                    => '/^(ashbpg_|page$)/',
        '/\'taxonomy\'\s*=>\s*\'([^\']+)\'/'                                     => '/^(ashbpg_|post_tag$)/',
        '/add_image_size\(\s*\'([^\']+)\'/'                                      => '/^ashbpg-/',
    );
    foreach ( $rules as $pattern => $allowed ) {
        if ( preg_match_all( $pattern, $source, $matches, PREG_OFFSET_CAPTURE ) ) {
            foreach ( $matches[1] as $match ) {
                if ( ! preg_match( $allowed, $match[0] ) ) {
                    ashbpg_naming_fail( $failures, $file, $source, $match[1], "unprefixed name '{$match[0]}'" );
                }
            }
        }
    }
}

if ( $failures ) {
    fwrite( STDERR, "Unprefixed or legacy names found:\n" . implode( "\n", $failures ) . "\n" );
    exit( 1 );
}

echo "Prefixed naming contract passed.\n";
