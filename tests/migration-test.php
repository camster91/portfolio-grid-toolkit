<?php
/**
 * Contract test for the 1.x data migration from the generic names
 * (`portfolio`, `portfolio_collection`, `portfolio_artist`, `subtitle`, ...)
 * to the plugin's own `ashbpg_` names.
 *
 * The migration never runs by itself. A site with no 1.x data is marked
 * current; a site with 1.x data shows an administrator a notice, and only a
 * nonce- and capability-checked click moves anything (or dismisses it).
 *
 * Runs against a small in-memory stand-in for $wpdb that understands only the
 * statements the migration is allowed to run; anything else fails the test.
 * The same migration runs against real WordPress and MySQL in CI
 * (tests/integration/migration.php).
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

$ashbpg_test_options    = array();
$ashbpg_test_flushes    = 0;
$ashbpg_test_cleaned    = array();
$ashbpg_test_batch_size = null;
$ashbpg_test_time_limit = null;
$ashbpg_test_caps       = array( 'manage_options' => true );
$ashbpg_test_post_types = array();
$ashbpg_test_screen     = null;
$ashbpg_test_cron       = array();
$ashbpg_test_actions    = array();

class Ashbpg_Test_Exit extends Exception {}

function add_action( $hook, $callback ) {
    global $ashbpg_test_actions;
    $ashbpg_test_actions[ $hook ][] = $callback;
}
function absint( $value ) { return abs( (int) $value ); }
function apply_filters( $hook, $value ) {
    global $ashbpg_test_batch_size, $ashbpg_test_time_limit;
    if ( 'ashbpg_migration_batch_size' === $hook && null !== $ashbpg_test_batch_size ) {
        return $ashbpg_test_batch_size;
    }
    if ( 'ashbpg_migration_time_limit' === $hook && null !== $ashbpg_test_time_limit ) {
        return $ashbpg_test_time_limit;
    }
    return $value;
}
function get_option( $name, $default = false ) {
    global $ashbpg_test_options;
    return array_key_exists( $name, $ashbpg_test_options ) ? $ashbpg_test_options[ $name ] : $default;
}
function update_option( $name, $value ) {
    global $ashbpg_test_options;
    $ashbpg_test_options[ $name ] = $value;
    return true;
}
function add_option( $name, $value = '' ) {
    global $ashbpg_test_options;
    if ( array_key_exists( $name, $ashbpg_test_options ) ) {
        return false;
    }
    $ashbpg_test_options[ $name ] = $value;
    return true;
}
function delete_option( $name ) {
    global $ashbpg_test_options;
    unset( $ashbpg_test_options[ $name ] );
    return true;
}
function get_transient() { throw new LogicException( 'The migration lock must not be a transient (not atomic).' ); }
function set_transient() { throw new LogicException( 'The migration lock must not be a transient (not atomic).' ); }
function flush_rewrite_rules( $hard = true ) {
    global $ashbpg_test_flushes;
    $ashbpg_test_flushes++;
}
function clean_post_cache( $post_id ) {
    global $ashbpg_test_cleaned;
    $ashbpg_test_cleaned[] = 'post:' . $post_id;
}
function clean_term_cache( $ids, $taxonomy = '' ) {
    global $ashbpg_test_cleaned;
    $ashbpg_test_cleaned[] = 'terms:' . $taxonomy . ':' . implode( ',', (array) $ids );
}
function clean_taxonomy_cache( $taxonomy ) {
    global $ashbpg_test_cleaned;
    $ashbpg_test_cleaned[] = 'taxonomy:' . $taxonomy;
}
function post_type_exists( $post_type ) {
    global $ashbpg_test_post_types;
    return in_array( $post_type, $ashbpg_test_post_types, true );
}
function taxonomy_exists() { return false; }
function current_user_can( $cap ) {
    global $ashbpg_test_caps;
    return ! empty( $ashbpg_test_caps[ $cap ] );
}
function get_current_screen() {
    global $ashbpg_test_screen;
    return $ashbpg_test_screen;
}
function check_admin_referer( $action, $query_arg = '_wpnonce' ) {
    if ( ( $_REQUEST[ $query_arg ] ?? '' ) !== 'nonce:' . $action ) {
        throw new Ashbpg_Test_Exit( 'die:bad_nonce' );
    }
    return 1;
}
function wp_die( $message = '', $title = '', $args = array() ) {
    throw new Ashbpg_Test_Exit( 'die:' . ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : 'x' ) );
}
function wp_safe_redirect( $url ) {
    throw new Ashbpg_Test_Exit( 'redirect:' . $url );
}
function wp_get_referer() { return false; }
function admin_url( $path = '' ) { return '/wp-admin/' . $path; }
function wp_next_scheduled( $hook ) {
    global $ashbpg_test_cron;
    return $ashbpg_test_cron[ $hook ] ?? false;
}
function wp_schedule_single_event( $timestamp, $hook ) {
    global $ashbpg_test_cron;
    $ashbpg_test_cron[ $hook ] = $timestamp;
    return true;
}
function wp_clear_scheduled_hook( $hook ) {
    global $ashbpg_test_cron;
    unset( $ashbpg_test_cron[ $hook ] );
    return 1;
}
function __( $text ) { return $text; }
function esc_html__( $text ) { return $text; }
function _n( $single, $plural, $number ) { return 1 === (int) $number ? $single : $plural; }
function number_format_i18n( $number ) { return number_format( (float) $number ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function esc_html_e( $text ) { echo esc_html( $text ); }
function esc_attr_e( $text ) { echo esc_attr( $text ); }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="nonce:' . esc_attr( $action ) . '">'; }

/**
 * In-memory $wpdb. Tables are arrays of rows keyed by primary key.
 */
class Ashbpg_Test_WPDB {
    public $posts         = 'wp_posts';
    public $postmeta      = 'wp_postmeta';
    public $term_taxonomy = 'wp_term_taxonomy';
    public $options       = 'wp_options';
    public $tables        = array( 'wp_posts' => array(), 'wp_postmeta' => array(), 'wp_term_taxonomy' => array() );
    public $log           = array();
    public $fail_on       = null;

    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        $i = 0;
        return preg_replace_callback(
            '/%[isd]/',
            function ( $m ) use ( &$i, $args ) {
                $value = $args[ $i++ ];
                if ( '%i' === $m[0] ) {
                    return '`' . $value . '`';
                }
                if ( '%d' === $m[0] ) {
                    return (string) (int) $value;
                }
                return "'" . addslashes( (string) $value ) . "'";
            },
            $query
        );
    }

    private function run( $sql ) {
        global $ashbpg_test_options;
        $sql         = trim( preg_replace( '/\s+/', ' ', $sql ) );
        $this->log[] = $sql;
        if ( $this->fail_on && false !== strpos( $sql, $this->fail_on ) ) {
            $this->fail_on = null;
            throw new RuntimeException( 'simulated failure' );
        }

        if ( preg_match( "/^SELECT COUNT\\(\\*\\) FROM `wp_posts` WHERE post_type = '([^']*)'$/", $sql, $m ) ) {
            return (string) count( array_filter( $this->tables['wp_posts'], fn( $row ) => $row['post_type'] === $m[1] ) );
        }
        if ( preg_match( "/^SELECT COUNT\\(\\*\\) FROM `wp_term_taxonomy` WHERE taxonomy IN \\( '([^']*)', '([^']*)' \\)$/", $sql, $m ) ) {
            return (string) count( array_filter( $this->tables['wp_term_taxonomy'], fn( $row ) => in_array( $row['taxonomy'], array( $m[1], $m[2] ), true ) ) );
        }
        if ( preg_match( "/^INSERT IGNORE INTO `wp_options` \\( `option_name`, `option_value`, `autoload` \\) VALUES \\( '([^']*)', '([^']*)', 'off' \\)$/", $sql, $m ) ) {
            if ( array_key_exists( $m[1], $ashbpg_test_options ) ) {
                return 0;
            }
            $ashbpg_test_options[ $m[1] ] = $m[2];
            return 1;
        }
        if ( preg_match( "/^SELECT ID FROM `wp_posts` WHERE post_type = '([^']*)' ORDER BY ID ASC LIMIT (\d+)$/", $sql, $m ) ) {
            $ids = array();
            foreach ( $this->tables['wp_posts'] as $id => $row ) {
                if ( $row['post_type'] === $m[1] ) {
                    $ids[] = (string) $id;
                }
            }
            sort( $ids, SORT_NUMERIC );
            return array_slice( $ids, 0, (int) $m[2] );
        }
        if ( preg_match( "/^SELECT term_id FROM `wp_term_taxonomy` WHERE taxonomy = '([^']*)'$/", $sql, $m ) ) {
            $ids = array();
            foreach ( $this->tables['wp_term_taxonomy'] as $row ) {
                if ( $row['taxonomy'] === $m[1] ) {
                    $ids[] = (string) $row['term_id'];
                }
            }
            return $ids;
        }
        if ( preg_match( "/^UPDATE `wp_postmeta` SET meta_key = '([^']*)' WHERE meta_key = '([^']*)' AND post_id IN \\( SELECT ID FROM `wp_posts` WHERE post_type = '([^']*)' AND ID <= (\\d+) \\)$/", $sql, $m ) ) {
            $count = 0;
            foreach ( $this->tables['wp_postmeta'] as $meta_id => $row ) {
                $post = $this->tables['wp_posts'][ $row['post_id'] ] ?? null;
                if ( $row['meta_key'] === $m[2] && $post && $post['post_type'] === $m[3] && $post['ID'] <= (int) $m[4] ) {
                    $this->tables['wp_postmeta'][ $meta_id ]['meta_key'] = $m[1];
                    $count++;
                }
            }
            return $count;
        }
        if ( preg_match( "/^UPDATE `wp_posts` SET post_type = '([^']*)' WHERE post_type = '([^']*)' AND ID <= (\\d+)$/", $sql, $m ) ) {
            $count = 0;
            foreach ( $this->tables['wp_posts'] as $id => $row ) {
                if ( $row['post_type'] === $m[2] && $id <= (int) $m[3] ) {
                    $this->tables['wp_posts'][ $id ]['post_type'] = $m[1];
                    $count++;
                }
            }
            return $count;
        }
        if ( preg_match( "/^UPDATE `wp_postmeta` SET meta_value = '([^']*)' WHERE meta_key = '_menu_item_object' AND meta_value = '([^']*)' AND post_id IN \\( SELECT post_id FROM \\( SELECT post_id FROM `wp_postmeta` WHERE meta_key = '_menu_item_type' AND meta_value = 'post_type' \\) AS ashbpg_menu_items \\)$/", $sql, $m ) ) {
            $items = array();
            foreach ( $this->tables['wp_postmeta'] as $row ) {
                if ( '_menu_item_type' === $row['meta_key'] && 'post_type' === $row['meta_value'] ) {
                    $items[] = $row['post_id'];
                }
            }
            $count = 0;
            foreach ( $this->tables['wp_postmeta'] as $meta_id => $row ) {
                if ( '_menu_item_object' === $row['meta_key'] && $row['meta_value'] === $m[2] && in_array( $row['post_id'], $items, true ) ) {
                    $this->tables['wp_postmeta'][ $meta_id ]['meta_value'] = $m[1];
                    $count++;
                }
            }
            return $count;
        }
        throw new LogicException( "Unexpected query: {$sql}" );
    }

    public function get_col( $sql ) {
        return $this->run( $sql );
    }

    public function get_var( $sql ) {
        return $this->run( $sql );
    }

    public function query( $sql ) {
        return $this->run( $sql );
    }

    public function update( $table, $data, $where ) {
        $this->log[] = 'update ' . $table . ' ' . json_encode( array( $data, $where ) );
        if ( $this->fail_on && false !== strpos( end( $this->log ), $this->fail_on ) ) {
            $this->fail_on = null;
            throw new RuntimeException( 'simulated failure' );
        }
        if ( ! isset( $this->tables[ $table ] ) ) {
            throw new LogicException( "Unexpected table: {$table}" );
        }
        $count = 0;
        foreach ( $this->tables[ $table ] as $key => $row ) {
            foreach ( $where as $column => $value ) {
                if ( (string) $row[ $column ] !== (string) $value ) {
                    continue 2;
                }
            }
            $this->tables[ $table ][ $key ] = array_merge( $row, $data );
            $count++;
        }
        return $count;
    }
}

function ashbpg_test_fail( $message ) {
    fwrite( STDERR, $message . "\n" );
    exit( 1 );
}

/**
 * A site as Ashbi Portfolio Grid 1.1.0 left it (or a theme that uses the same
 * generic names: the data looks the same).
 */
function ashbpg_test_seed_legacy_site( $project_count ) {
    global $wpdb, $ashbpg_test_options, $ashbpg_test_flushes, $ashbpg_test_cleaned, $ashbpg_test_cron, $ashbpg_test_post_types, $ashbpg_test_caps;
    $wpdb                   = new Ashbpg_Test_WPDB();
    $ashbpg_test_options    = array( 'portfolio_collection_children' => array( 10 => array( 11 ) ) );
    $ashbpg_test_flushes    = 0;
    $ashbpg_test_cleaned    = array();
    $ashbpg_test_cron       = array();
    $ashbpg_test_post_types = array();
    $ashbpg_test_caps       = array( 'manage_options' => true );
    $_REQUEST               = array();

    $statuses = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );
    $meta_id  = 1;
    for ( $id = 1; $id <= $project_count; $id++ ) {
        $wpdb->tables['wp_posts'][ $id ] = array(
            'ID'          => $id,
            'post_type'   => 'portfolio',
            'post_status' => $statuses[ $id % count( $statuses ) ],
            'menu_order'  => 1000 - $id,
            'post_title'  => "Project {$id}",
        );
        $fields = array(
            'subtitle'          => "Agency {$id}",
            'video_link'        => "https://vimeo.com/{$id}",
            'client'            => "Client {$id}",
            'agency'            => "Agency {$id}",
            'director'          => "Director {$id}",
            'editor'            => "Editor {$id}",
            'production_credit' => "Production {$id}",
            '_thumbnail_id'     => (string) ( 5000 + $id ),
        );
        if ( 0 === $id % 7 ) {
            // Sites that used ACF before 1.0: each value has an underscore
            // reference key pointing at its ACF field.
            $fields['image']           = (string) ( 9000 + $id );
            $fields['_image']          = 'field_5f1a00000001';
            $fields['portfolio_text']  = "Client: Legacy {$id}";
            $fields['_portfolio_text'] = 'field_5f1a00000002';
            $fields['_client']         = 'field_5f1a00000003';
        }
        foreach ( $fields as $key => $value ) {
            $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => $value );
        }
    }

    // Content that is not a portfolio project and must be left alone, even
    // where it uses the same generic meta keys.
    $wpdb->tables['wp_posts'][9001] = array( 'ID' => 9001, 'post_type' => 'post', 'post_status' => 'publish', 'menu_order' => 0, 'post_title' => 'Blog post' );
    $wpdb->tables['wp_posts'][9002] = array( 'ID' => 9002, 'post_type' => 'page', 'post_status' => 'publish', 'menu_order' => 0, 'post_title' => 'Work', 'post_content' => '[pgtk_work collection="campaigns"] [ashbi_portfolio]' );
    $wpdb->tables['wp_posts'][9003] = array( 'ID' => 9003, 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'menu_order' => 1, 'post_title' => '' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9001, 'meta_key' => 'client', 'meta_value' => 'Not a project' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9001, 'meta_key' => '_client', 'meta_value' => 'field_other' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9001, 'meta_key' => 'subtitle', 'meta_value' => 'Blog subtitle' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9003, 'meta_key' => '_menu_item_object', 'meta_value' => 'portfolio' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9003, 'meta_key' => '_menu_item_type', 'meta_value' => 'post_type' );
    // A menu link to the theme's portfolio archive: not a project, so it stays.
    $wpdb->tables['wp_posts'][9004] = array( 'ID' => 9004, 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'menu_order' => 2, 'post_title' => 'Portfolio' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9004, 'meta_key' => '_menu_item_type', 'meta_value' => 'post_type_archive' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9004, 'meta_key' => '_menu_item_object', 'meta_value' => 'portfolio' );

    $wpdb->tables['wp_term_taxonomy'] = array(
        1 => array( 'term_taxonomy_id' => 1, 'term_id' => 10, 'taxonomy' => 'portfolio_collection', 'parent' => 0, 'count' => 3 ),
        2 => array( 'term_taxonomy_id' => 2, 'term_id' => 11, 'taxonomy' => 'portfolio_collection', 'parent' => 10, 'count' => 1 ),
        3 => array( 'term_taxonomy_id' => 3, 'term_id' => 12, 'taxonomy' => 'portfolio_artist', 'parent' => 0, 'count' => 2 ),
        4 => array( 'term_taxonomy_id' => 4, 'term_id' => 13, 'taxonomy' => 'post_tag', 'parent' => 0, 'count' => 4 ),
        5 => array( 'term_taxonomy_id' => 5, 'term_id' => 14, 'taxonomy' => 'category', 'parent' => 0, 'count' => 1 ),
    );
}

function ashbpg_test_meta_of( $post_id ) {
    global $wpdb;
    $meta = array();
    foreach ( $wpdb->tables['wp_postmeta'] as $row ) {
        if ( $row['post_id'] === $post_id ) {
            $meta[ $row['meta_key'] ][] = $row['meta_value'];
        }
    }
    ksort( $meta );
    return $meta;
}

function ashbpg_test_count_type( $post_type ) {
    global $wpdb;
    return count( array_filter( $wpdb->tables['wp_posts'], fn( $row ) => $row['post_type'] === $post_type ) );
}

/**
 * Call an admin-post handler the way admin-post.php would, and return how it
 * ended: "redirect:<url>" or "die:<reason>".
 */
function ashbpg_test_admin_post( $action, $nonce_action = null ) {
    global $ashbpg_test_actions;
    $_REQUEST = array( 'action' => $action );
    if ( null !== $nonce_action ) {
        $_REQUEST['_wpnonce'] = 'nonce:' . $nonce_action;
    }
    $_POST = $_REQUEST;
    $_GET  = array();
    if ( empty( $ashbpg_test_actions[ 'admin_post_' . $action ] ) ) {
        ashbpg_test_fail( "No admin-post handler for {$action}." );
    }
    if ( ! empty( $ashbpg_test_actions[ 'admin_post_nopriv_' . $action ] ) ) {
        ashbpg_test_fail( "{$action} must not be open to logged-out visitors." );
    }
    try {
        foreach ( $ashbpg_test_actions[ 'admin_post_' . $action ] as $callback ) {
            call_user_func( $callback );
        }
    } catch ( Ashbpg_Test_Exit $exit ) {
        return $exit->getMessage();
    }
    ashbpg_test_fail( "{$action} must end with a redirect or wp_die()." );
}

function ashbpg_test_notice( $screen_id, $post_type = '' ) {
    global $ashbpg_test_screen;
    $ashbpg_test_screen = (object) array( 'id' => $screen_id, 'post_type' => $post_type );
    ob_start();
    ashbpg_migration_notice();
    return ob_get_clean();
}

require dirname( __DIR__ ) . '/includes/migrate.php';

foreach ( array( 'ashbpg_check_data_version', 'ashbpg_migration_notice', 'ashbpg_migration_run', 'ashbpg_handle_migration_start', 'ashbpg_handle_migration_dismiss' ) as $function ) {
    if ( ! function_exists( $function ) ) {
        ashbpg_test_fail( "Missing migration function {$function}()." );
    }
}
if ( function_exists( 'ashbpg_maybe_migrate' ) ) {
    ashbpg_test_fail( 'The automatic migration entry point must be gone.' );
}

// The rename map is the single source of truth for old and new names.
$map = ashbpg_legacy_name_map();
$expected_map = array(
    'post_types' => array( 'portfolio' => 'ashbpg_project' ),
    'taxonomies' => array( 'portfolio_collection' => 'ashbpg_collection', 'portfolio_artist' => 'ashbpg_artist' ),
    'meta_keys'  => array(
        'subtitle'          => 'ashbpg_subtitle',
        'video_link'        => 'ashbpg_video_link',
        'client'            => 'ashbpg_client',
        'agency'            => 'ashbpg_agency',
        'director'          => 'ashbpg_director',
        'editor'            => 'ashbpg_editor',
        'production_credit' => 'ashbpg_production_credit',
        'image'             => 'ashbpg_legacy_image',
        'portfolio_text'    => 'ashbpg_legacy_credits',
    ),
);
if ( $expected_map !== $map ) {
    ashbpg_test_fail( "Unexpected rename map:\n" . var_export( $map, true ) );
}
foreach ( $map['post_types'] as $new ) {
    if ( strlen( $new ) > 20 ) {
        ashbpg_test_fail( "Post type key is longer than 20 characters: {$new}" );
    }
}
foreach ( $map['taxonomies'] as $new ) {
    if ( strlen( $new ) > 32 ) {
        ashbpg_test_fail( "Taxonomy key is longer than 32 characters: {$new}" );
    }
}
if ( ! preg_match( '/function ashbpg_plugin_activate\(\) \{[^}]*ashbpg_check_data_version\(\)/', file_get_contents( dirname( __DIR__ ) . '/ashbi-portfolio-grid.php' ) ) ) {
    ashbpg_test_fail( 'Activation must check the data version (and never migrate).' );
}
if ( empty( $ashbpg_test_actions['init'] ) || ! in_array( 'ashbpg_check_data_version', $ashbpg_test_actions['init'], true ) ) {
    ashbpg_test_fail( 'The data version must be checked on init.' );
}
if ( ! in_array( 'ashbpg_migration_notice', $ashbpg_test_actions['admin_notices'] ?? array(), true ) ) {
    ashbpg_test_fail( 'The migration notice must be hooked to admin_notices.' );
}

// 1. A brand-new site with nothing to move is marked current at once, and
//    later loads run no queries.
ashbpg_test_seed_legacy_site( 0 );
$wpdb->tables['wp_term_taxonomy'] = array_filter( $wpdb->tables['wp_term_taxonomy'], fn( $row ) => 0 !== strpos( $row['taxonomy'], 'portfolio' ) );
$snapshot = $wpdb->tables;
ashbpg_check_data_version();
if ( ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) || $snapshot !== $wpdb->tables ) {
    ashbpg_test_fail( 'A fresh install with no 1.x data must be marked current without changing anything.' );
}
$wpdb->log = array();
ashbpg_check_data_version();
if ( array() !== $wpdb->log ) {
    ashbpg_test_fail( 'A current site must not query anything on load.' );
}
if ( '' !== ashbpg_test_notice( 'dashboard' ) ) {
    ashbpg_test_fail( 'A current site must not show the migration notice.' );
}

// 2. A fresh install on a site whose theme registers its own `portfolio` post
//    type, with posts, Collections and the same generic meta keys: nothing is
//    touched, on activation or any number of loads.
ashbpg_test_seed_legacy_site( 12 );
$ashbpg_test_post_types = array( 'portfolio' );
$snapshot = $wpdb->tables;
ashbpg_check_data_version(); // What activation runs.
for ( $i = 0; $i < 5; $i++ ) {
    ashbpg_check_data_version();
}
if ( $snapshot !== $wpdb->tables ) {
    ashbpg_test_fail( "Activation and page loads must never move another theme's portfolio posts." );
}
if ( false !== get_option( 'ashbpg_db_version' ) || 'pending' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( 'A site with 1.x-style data must wait for an administrator to choose.' );
}
$wpdb->log = array();
ashbpg_check_data_version();
if ( array() !== $wpdb->log ) {
    ashbpg_test_fail( 'A pending site must not query the database on every load.' );
}
if ( array() !== $ashbpg_test_cron ) {
    ashbpg_test_fail( 'Nothing may be scheduled before an administrator chooses to move projects.' );
}

// 3. The notice: administrators only, on the dashboard and Projects screens.
//    It never claims the posts are this plugin's: `portfolio` is a generic
//    name. When another theme or plugin registers `portfolio` right now, the
//    posts are that theme's, so only "Not mine" is offered.
$notice = ashbpg_test_notice( 'dashboard' );
foreach ( array( 'This site has 12 posts of the type “portfolio”', 'many themes and plugins use the same name', 'admin-post.php', 'name="action" value="ashbpg_migrate_dismiss"', 'value="nonce:ashbpg_migrate_dismiss"', 'Not mine' ) as $needle ) {
    if ( false === strpos( $notice, $needle ) ) {
        ashbpg_test_fail( "Migration notice is missing {$needle}:\n{$notice}" );
    }
}
if ( false !== strpos( $notice, 'from an earlier version of Ashbi Portfolio Grid. Move' ) ) {
    ashbpg_test_fail( "The notice must not claim generic portfolio posts are this plugin's:\n{$notice}" );
}
if ( false === stripos( $notice, 'another theme or plugin' ) || false === strpos( $notice, 'portfolio' ) ) {
    ashbpg_test_fail( "The notice must say that another theme or plugin registers portfolio:\n{$notice}" );
}
if ( false !== strpos( $notice, 'name="action" value="ashbpg_migrate"' ) ) {
    ashbpg_test_fail( "When another theme or plugin owns portfolio, the notice must not offer to move its posts:\n{$notice}" );
}
if ( '' === ashbpg_test_notice( 'edit-ashbpg_project', 'ashbpg_project' ) ) {
    ashbpg_test_fail( 'The notice must show on the Projects screens.' );
}
if ( '' !== ashbpg_test_notice( 'edit-post', 'post' ) ) {
    ashbpg_test_fail( 'The notice must stay off unrelated screens.' );
}
$ashbpg_test_caps = array( 'edit_posts' => true );
if ( '' !== ashbpg_test_notice( 'dashboard' ) ) {
    ashbpg_test_fail( 'Only administrators may see the migration notice.' );
}
$ashbpg_test_caps = array( 'manage_options' => true );
$ashbpg_test_post_types = array();
$notice = ashbpg_test_notice( 'dashboard' );
if ( false !== stripos( $notice, 'another theme or plugin registers' ) ) {
    ashbpg_test_fail( 'The ownership warning is only for sites where someone else registers portfolio.' );
}
foreach ( array( 'Only move them if they came from Ashbi Portfolio Grid', 'Back up your database first', 'name="action" value="ashbpg_migrate"', 'value="nonce:ashbpg_migrate"', 'Not mine' ) as $needle ) {
    if ( false === strpos( $notice, $needle ) ) {
        ashbpg_test_fail( "With no other owner, the notice must offer the move with a backup warning; missing {$needle}:\n{$notice}" );
    }
}
if ( false !== strpos( $notice, 'style=' ) ) {
    ashbpg_test_fail( 'The notice must not use inline styles.' );
}

// 3b. A Move click while another theme or plugin registers `portfolio` (a
//     stale page, or a hand-made request) moves nothing.
$ashbpg_test_post_types = array( 'portfolio' );
$before_click = $wpdb->tables;
ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
if ( $before_click !== $wpdb->tables || 'pending' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( "Move must refuse while another theme or plugin registers portfolio." );
}

// 4. Rejected clicks change nothing: bad nonce, no nonce, or not an admin.
$ashbpg_test_post_types = array( 'portfolio' );
foreach ( array( 'ashbpg_migrate', 'ashbpg_migrate_dismiss' ) as $action ) {
    if ( 'die:bad_nonce' !== ashbpg_test_admin_post( $action, 'wrong_action' ) || 'die:bad_nonce' !== ashbpg_test_admin_post( $action ) ) {
        ashbpg_test_fail( "{$action} must reject a missing or wrong nonce." );
    }
    $ashbpg_test_caps = array( 'edit_posts' => true );
    if ( 'die:403' !== ashbpg_test_admin_post( $action, $action ) ) {
        ashbpg_test_fail( "{$action} must reject users who cannot manage options." );
    }
    $ashbpg_test_caps = array( 'manage_options' => true );
}
if ( $snapshot !== $wpdb->tables || false !== get_option( 'ashbpg_db_version' ) || 'pending' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( 'A rejected request must not change anything.' );
}

// 5. "Not mine": the site is marked current and nothing is touched, now or later.
$result = ashbpg_test_admin_post( 'ashbpg_migrate_dismiss', 'ashbpg_migrate_dismiss' );
if ( 0 !== strpos( $result, 'redirect:' ) ) {
    ashbpg_test_fail( "Dismissing must redirect back, got {$result}." );
}
if ( ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) || 'dismissed' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( 'Dismissing must mark the site current.' );
}
for ( $i = 0; $i < 3; $i++ ) {
    ashbpg_check_data_version();
}
if ( $snapshot !== $wpdb->tables || '' !== ashbpg_test_notice( 'dashboard' ) || array() !== $ashbpg_test_cron ) {
    ashbpg_test_fail( 'A dismissed site must never be migrated or nagged again.' );
}
if ( 'redirect:' !== substr( ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' ), 0, 9 ) || $snapshot !== $wpdb->tables ) {
    ashbpg_test_fail( 'After "Not mine", a stale Move button must not migrate.' );
}

// 6. "Move them over": a large site migrates in batches. The click runs as
//    many batches as fit in the time limit, then cron or the notice continues.
ashbpg_test_seed_legacy_site( 250 );
$ashbpg_test_batch_size = 100;
$ashbpg_test_time_limit = 0; // One batch per request.
ashbpg_check_data_version();
$before = array();
for ( $id = 1; $id <= 250; $id++ ) {
    $before[ $id ] = array( $wpdb->tables['wp_posts'][ $id ], ashbpg_test_meta_of( $id ) );
}
$untouched_before = array(
    $wpdb->tables['wp_posts'][9001],
    $wpdb->tables['wp_posts'][9002],
    ashbpg_test_meta_of( 9001 ),
);

$result = ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
if ( 0 !== strpos( $result, 'redirect:' ) ) {
    ashbpg_test_fail( "Starting the move must redirect back, got {$result}." );
}
if ( 100 !== ashbpg_test_count_type( 'ashbpg_project' ) || 150 !== ashbpg_test_count_type( 'portfolio' ) ) {
    ashbpg_test_fail( 'The click must convert exactly one batch of projects when the time limit allows one.' );
}
if ( false !== get_option( 'ashbpg_db_version' ) || 'running' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( 'The migration must not be marked done while projects remain.' );
}
if ( 0 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( 'Rewrite rules must be flushed once, when the migration finishes.' );
}
if ( false !== get_option( 'ashbpg_migration_lock' ) ) {
    ashbpg_test_fail( 'The migration lock must be released after each batch.' );
}
if ( empty( $ashbpg_test_cron['ashbpg_migration_continue'] ) || ! in_array( 'ashbpg_migration_cron', $ashbpg_test_actions['ashbpg_migration_continue'] ?? array(), true ) ) {
    ashbpg_test_fail( 'An unfinished migration must schedule cron to continue.' );
}
if ( false === strpos( ashbpg_test_notice( 'dashboard' ), '150' ) ) {
    ashbpg_test_fail( 'While moving, the notice must show how many projects are left.' );
}

// Front-end page loads do not continue it.
$snapshot = $wpdb->tables;
ashbpg_check_data_version();
if ( $snapshot !== $wpdb->tables ) {
    ashbpg_test_fail( 'Page loads must not migrate; only admin requests and cron may.' );
}

// Cron continues, then the notice's Continue button finishes.
unset( $ashbpg_test_cron['ashbpg_migration_continue'] );
ashbpg_migration_cron();
if ( 200 !== ashbpg_test_count_type( 'ashbpg_project' ) ) {
    ashbpg_test_fail( 'Cron must continue a started migration.' );
}
ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
if ( 250 !== ashbpg_test_count_type( 'ashbpg_project' ) || 0 !== ashbpg_test_count_type( 'portfolio' ) ) {
    ashbpg_test_fail( 'Every portfolio project must be converted.' );
}
if ( ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) || 'done' !== get_option( 'ashbpg_migration_status' ) ) {
    ashbpg_test_fail( 'The migration must record the new data version when it finishes.' );
}
if ( 1 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( "Rewrite rules must be flushed exactly once (flushed {$ashbpg_test_flushes} times)." );
}
if ( array() !== $ashbpg_test_cron || '' !== ashbpg_test_notice( 'dashboard' ) ) {
    ashbpg_test_fail( 'A finished migration must unschedule cron and hide the notice.' );
}

// 7. Data is preserved: same rows, same values, same order, same status.
for ( $id = 1; $id <= 250; $id++ ) {
    list( $old_post, $old_meta ) = $before[ $id ];
    $new_post = $wpdb->tables['wp_posts'][ $id ];
    $old_post['post_type'] = 'ashbpg_project';
    if ( $old_post !== $new_post ) {
        ashbpg_test_fail( "Project {$id} changed beyond its post type." );
    }
    $expected = array();
    foreach ( $old_meta as $key => $values ) {
        $bare = ltrim( $key, '_' );
        if ( isset( $map['meta_keys'][ $bare ] ) ) {
            $key = ( '_' === $key[0] ? '_' : '' ) . $map['meta_keys'][ $bare ];
        }
        $expected[ $key ] = $values;
    }
    ksort( $expected );
    if ( $expected !== ashbpg_test_meta_of( $id ) ) {
        ashbpg_test_fail( "Project {$id} credits were not carried over:\n" . var_export( ashbpg_test_meta_of( $id ), true ) );
    }
}
$meta_7 = ashbpg_test_meta_of( 7 );
if ( ! isset( $meta_7['ashbpg_legacy_image'], $meta_7['ashbpg_legacy_credits'] ) ) {
    ashbpg_test_fail( 'Legacy image and credit fields must move to prefixed keys.' );
}
foreach ( array( '_image', '_portfolio_text', '_client' ) as $acf_key ) {
    if ( isset( $meta_7[ $acf_key ] ) ) {
        ashbpg_test_fail( "ACF reference key {$acf_key} must move with its value." );
    }
}
if ( array( 'field_5f1a00000001' ) !== ( $meta_7['_ashbpg_legacy_image'] ?? null ) || array( 'field_5f1a00000003' ) !== ( $meta_7['_ashbpg_client'] ?? null ) ) {
    ashbpg_test_fail( "ACF reference keys must be renamed alongside their values:\n" . var_export( $meta_7, true ) );
}

// 8. Nothing outside the plugin's projects is touched.
if ( $untouched_before !== array( $wpdb->tables['wp_posts'][9001], $wpdb->tables['wp_posts'][9002], ashbpg_test_meta_of( 9001 ) ) ) {
    ashbpg_test_fail( 'Posts, pages and their meta that are not projects must be left alone.' );
}
if ( array( '_menu_item_object' => array( 'ashbpg_project' ), '_menu_item_type' => array( 'post_type' ) ) !== ashbpg_test_meta_of( 9003 ) ) {
    ashbpg_test_fail( 'Menu items that point to a project must follow it to the new post type:' . var_export( ashbpg_test_meta_of( 9003 ), true ) );
}
if ( array( '_menu_item_object' => array( 'portfolio' ), '_menu_item_type' => array( 'post_type_archive' ) ) !== ashbpg_test_meta_of( 9004 ) ) {
    ashbpg_test_fail( 'A menu link to a portfolio archive is not a project and must be left alone:' . var_export( ashbpg_test_meta_of( 9004 ), true ) );
}

// 9. Terms keep their IDs, names, hierarchy and counts; only the taxonomy changes.
$taxonomies = array_column( $wpdb->tables['wp_term_taxonomy'], 'taxonomy', 'term_taxonomy_id' );
if ( array( 1 => 'ashbpg_collection', 2 => 'ashbpg_collection', 3 => 'ashbpg_artist', 4 => 'post_tag', 5 => 'category' ) !== $taxonomies ) {
    ashbpg_test_fail( "Taxonomies were not renamed as expected:\n" . var_export( $taxonomies, true ) );
}
if ( 10 !== $wpdb->tables['wp_term_taxonomy'][2]['parent'] || 3 !== $wpdb->tables['wp_term_taxonomy'][1]['count'] ) {
    ashbpg_test_fail( 'Collection hierarchy and counts must be preserved.' );
}
if ( false !== get_option( 'portfolio_collection_children' ) ) {
    ashbpg_test_fail( 'The stale term hierarchy cache for the old taxonomy must be removed.' );
}
foreach ( array( 'taxonomy:ashbpg_collection', 'taxonomy:ashbpg_artist', 'terms:ashbpg_collection:10,11', 'terms:ashbpg_artist:12', 'post:1', 'post:250' ) as $cleaned ) {
    if ( ! in_array( $cleaned, $ashbpg_test_cleaned, true ) ) {
        ashbpg_test_fail( "Cache was not cleared: {$cleaned}" );
    }
}

// 10. Running again is a no-op: no queries, no changes, no extra flush.
$snapshot  = $wpdb->tables;
$wpdb->log = array();
ashbpg_check_data_version();
ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
ashbpg_migration_cron();
if ( $snapshot !== $wpdb->tables || array() !== $wpdb->log || 1 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( "A finished migration must not run again:\n" . implode( "\n", $wpdb->log ) );
}

// 11. The lock is an atomic INSERT: a request that is already migrating holds
//     it and others wait; a lock left by a crashed request expires.
ashbpg_test_seed_legacy_site( 3 );
$ashbpg_test_batch_size = null;
$ashbpg_test_time_limit = null;
ashbpg_check_data_version();
update_option( 'ashbpg_migration_status', 'running' );
add_option( 'ashbpg_migration_lock', (string) time() );
$wpdb->log = array();
ashbpg_migration_run();
if ( 3 !== ashbpg_test_count_type( 'portfolio' ) ) {
    ashbpg_test_fail( 'A second request must not migrate while another holds the lock.' );
}
if ( ! preg_grep( '/^INSERT IGNORE INTO `wp_options`/', $wpdb->log ) ) {
    ashbpg_test_fail( "The lock must be taken with one atomic INSERT IGNORE:\n" . implode( "\n", $wpdb->log ) );
}
update_option( 'ashbpg_migration_lock', (string) ( time() - 20 * MINUTE_IN_SECONDS ) );
ashbpg_migration_run();
if ( 3 !== ashbpg_test_count_type( 'ashbpg_project' ) || false !== get_option( 'ashbpg_migration_lock' ) ) {
    ashbpg_test_fail( 'A stale lock from a crashed request must not block the migration forever.' );
}

// 12. An interrupted batch (meta renamed, post type not yet) resumes cleanly.
ashbpg_test_seed_legacy_site( 3 );
ashbpg_check_data_version();
$wpdb->fail_on = 'SET post_type';
$failed        = false;
try {
    ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
} catch ( RuntimeException $e ) {
    $failed = true;
}
if ( ! $failed || false !== get_option( 'ashbpg_migration_lock' ) || false !== get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'A failed batch must release the lock and leave the migration pending.' );
}
ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
if ( 3 !== ashbpg_test_count_type( 'ashbpg_project' ) || ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'The migration must resume after an interrupted batch.' );
}
foreach ( array( 1, 2, 3 ) as $id ) {
    $meta = ashbpg_test_meta_of( $id );
    if ( isset( $meta['client'] ) || array( "Client {$id}" ) !== ( $meta['ashbpg_client'] ?? null ) ) {
        ashbpg_test_fail( "Project {$id} lost or duplicated a credit after resuming." );
    }
}

// 13. If the legacy data disappears while pending (the theme's posts were
//     deleted), the notice marks the site current instead of nagging.
ashbpg_test_seed_legacy_site( 2 );
ashbpg_check_data_version();
$wpdb->tables['wp_posts']         = array();
$wpdb->tables['wp_term_taxonomy'] = array();
if ( '' !== ashbpg_test_notice( 'dashboard' ) || ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'With nothing left to move, the site must be marked current.' );
}

// 14. The batch size cannot be filtered to zero or a negative number.
ashbpg_test_seed_legacy_site( 2 );
ashbpg_check_data_version();
$ashbpg_test_batch_size = 0;
ashbpg_test_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
if ( 2 !== ashbpg_test_count_type( 'ashbpg_project' ) ) {
    ashbpg_test_fail( 'A zero batch size must fall back to a working size.' );
}

echo "Legacy name migration contract passed.\n";
