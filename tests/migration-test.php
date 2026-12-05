<?php
/**
 * Contract test for the 1.x data migration from the generic names
 * (`portfolio`, `portfolio_collection`, `portfolio_artist`, `subtitle`, ...)
 * to the plugin's own `ashbpg_` names.
 *
 * Runs against a small in-memory stand-in for $wpdb that understands only the
 * statements the migration is allowed to run; anything else fails the test.
 * The same migration runs against real WordPress and MySQL in CI
 * (tests/integration/migration.php).
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

$ashbpg_test_options    = array();
$ashbpg_test_transients = array();
$ashbpg_test_flushes    = 0;
$ashbpg_test_cleaned    = array();
$ashbpg_test_batch_size = null;

function add_action() {}
function absint( $value ) { return abs( (int) $value ); }
function apply_filters( $hook, $value ) {
    global $ashbpg_test_batch_size;
    if ( 'ashbpg_migration_batch_size' === $hook && null !== $ashbpg_test_batch_size ) {
        return $ashbpg_test_batch_size;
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
function delete_option( $name ) {
    global $ashbpg_test_options;
    unset( $ashbpg_test_options[ $name ] );
    return true;
}
function get_transient( $name ) {
    global $ashbpg_test_transients;
    return $ashbpg_test_transients[ $name ] ?? false;
}
function set_transient( $name, $value ) {
    global $ashbpg_test_transients;
    $ashbpg_test_transients[ $name ] = $value;
    return true;
}
function delete_transient( $name ) {
    global $ashbpg_test_transients;
    unset( $ashbpg_test_transients[ $name ] );
    return true;
}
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

/**
 * In-memory $wpdb. Tables are arrays of rows keyed by primary key.
 */
class Ashbpg_Test_WPDB {
    public $posts         = 'wp_posts';
    public $postmeta      = 'wp_postmeta';
    public $term_taxonomy = 'wp_term_taxonomy';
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
        $sql         = trim( preg_replace( '/\s+/', ' ', $sql ) );
        $this->log[] = $sql;
        if ( $this->fail_on && false !== strpos( $sql, $this->fail_on ) ) {
            $this->fail_on = null;
            throw new RuntimeException( 'simulated failure' );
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
        throw new LogicException( "Unexpected query: {$sql}" );
    }

    public function get_col( $sql ) {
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
 * A site as Ashbi Portfolio Grid 1.1.0 left it.
 */
function ashbpg_test_seed_legacy_site( $project_count ) {
    global $wpdb, $ashbpg_test_options, $ashbpg_test_transients, $ashbpg_test_flushes, $ashbpg_test_cleaned;
    $wpdb                   = new Ashbpg_Test_WPDB();
    $ashbpg_test_options    = array( 'portfolio_collection_children' => array( 10 => array( 11 ) ) );
    $ashbpg_test_transients = array();
    $ashbpg_test_flushes    = 0;
    $ashbpg_test_cleaned    = array();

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
            $fields['image']          = (string) ( 9000 + $id );
            $fields['portfolio_text'] = "Client: Legacy {$id}";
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
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9001, 'meta_key' => 'subtitle', 'meta_value' => 'Blog subtitle' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9003, 'meta_key' => '_menu_item_object', 'meta_value' => 'portfolio' );
    $wpdb->tables['wp_postmeta'][ $meta_id++ ] = array( 'post_id' => 9003, 'meta_key' => '_menu_item_object', 'meta_value' => 'page' );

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

require dirname( __DIR__ ) . '/includes/migrate.php';

if ( ! function_exists( 'ashbpg_maybe_migrate' ) || ! defined( 'ASHBPG_DB_VERSION' ) ) {
    ashbpg_test_fail( 'The migration entry point is missing.' );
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

// 1. A large site migrates in batches, one batch per request.
ashbpg_test_seed_legacy_site( 250 );
$ashbpg_test_batch_size = 100;
$before = array();
for ( $id = 1; $id <= 250; $id++ ) {
    $before[ $id ] = array( $wpdb->tables['wp_posts'][ $id ], ashbpg_test_meta_of( $id ) );
}
$untouched_before = array(
    $wpdb->tables['wp_posts'][9001],
    $wpdb->tables['wp_posts'][9002],
    ashbpg_test_meta_of( 9001 ),
);

ashbpg_maybe_migrate();
if ( 100 !== ashbpg_test_count_type( 'ashbpg_project' ) || 150 !== ashbpg_test_count_type( 'portfolio' ) ) {
    ashbpg_test_fail( 'The first request must convert exactly one batch of projects.' );
}
if ( false !== get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'The migration must not be marked done while projects remain.' );
}
if ( 0 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( 'Rewrite rules must be flushed once, when the migration finishes.' );
}
if ( get_transient( 'ashbpg_migration_lock' ) ) {
    ashbpg_test_fail( 'The migration lock must be released after each batch.' );
}

ashbpg_maybe_migrate();
ashbpg_maybe_migrate();
if ( 250 !== ashbpg_test_count_type( 'ashbpg_project' ) || 0 !== ashbpg_test_count_type( 'portfolio' ) ) {
    ashbpg_test_fail( 'Every portfolio project must be converted.' );
}
if ( ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'The migration must record the new data version when it finishes.' );
}
if ( 1 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( "Rewrite rules must be flushed exactly once (flushed {$ashbpg_test_flushes} times)." );
}

// 2. Data is preserved: same rows, same values, same order, same status.
for ( $id = 1; $id <= 250; $id++ ) {
    list( $old_post, $old_meta ) = $before[ $id ];
    $new_post = $wpdb->tables['wp_posts'][ $id ];
    $old_post['post_type'] = 'ashbpg_project';
    if ( $old_post !== $new_post ) {
        ashbpg_test_fail( "Project {$id} changed beyond its post type." );
    }
    $expected = array();
    foreach ( $old_meta as $key => $values ) {
        $expected[ $map['meta_keys'][ $key ] ?? $key ] = $values;
    }
    ksort( $expected );
    if ( $expected !== ashbpg_test_meta_of( $id ) ) {
        ashbpg_test_fail( "Project {$id} credits were not carried over:\n" . var_export( ashbpg_test_meta_of( $id ), true ) );
    }
}
if ( ! isset( ashbpg_test_meta_of( 7 )['ashbpg_legacy_image'], ashbpg_test_meta_of( 7 )['ashbpg_legacy_credits'] ) ) {
    ashbpg_test_fail( 'Legacy image and credit fields must move to prefixed keys.' );
}

// 3. Nothing outside the plugin's projects is touched.
if ( $untouched_before !== array( $wpdb->tables['wp_posts'][9001], $wpdb->tables['wp_posts'][9002], ashbpg_test_meta_of( 9001 ) ) ) {
    ashbpg_test_fail( 'Posts, pages and their meta that are not projects must be left alone.' );
}
if ( array( '_menu_item_object' => array( 'ashbpg_project', 'page' ) ) !== ashbpg_test_meta_of( 9003 ) ) {
    ashbpg_test_fail( 'Menu items that point to a project must follow it to the new post type:' . var_export( ashbpg_test_meta_of( 9003 ), true ) );
}

// 4. Terms keep their IDs, names, hierarchy and counts; only the taxonomy changes.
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

// 5. Running again is a no-op: no queries, no changes, no extra flush.
$snapshot          = $wpdb->tables;
$wpdb->log         = array();
ashbpg_maybe_migrate();
ashbpg_maybe_migrate();
if ( $snapshot !== $wpdb->tables || array() !== $wpdb->log || 1 !== $ashbpg_test_flushes ) {
    ashbpg_test_fail( "A finished migration must not run again:\n" . implode( "\n", $wpdb->log ) );
}

// 6. A request that is already migrating holds the lock; others wait.
ashbpg_test_seed_legacy_site( 3 );
$ashbpg_test_batch_size = null;
set_transient( 'ashbpg_migration_lock', 1 );
ashbpg_maybe_migrate();
if ( 3 !== ashbpg_test_count_type( 'portfolio' ) || array() !== $wpdb->log ) {
    ashbpg_test_fail( 'A second request must not migrate while another holds the lock.' );
}
delete_transient( 'ashbpg_migration_lock' );

// 7. An interrupted batch (meta renamed, post type not yet) resumes cleanly.
$wpdb->fail_on = 'SET post_type';
$failed        = false;
try {
    ashbpg_maybe_migrate();
} catch ( RuntimeException $e ) {
    $failed = true;
}
if ( ! $failed || get_transient( 'ashbpg_migration_lock' ) || false !== get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'A failed batch must release the lock and leave the migration pending.' );
}
ashbpg_maybe_migrate();
if ( 3 !== ashbpg_test_count_type( 'ashbpg_project' ) || ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'The migration must resume after an interrupted batch.' );
}
foreach ( array( 1, 2, 3 ) as $id ) {
    $meta = ashbpg_test_meta_of( $id );
    if ( isset( $meta['client'] ) || array( "Client {$id}" ) !== ( $meta['ashbpg_client'] ?? null ) ) {
        ashbpg_test_fail( "Project {$id} lost or duplicated a credit after resuming." );
    }
}

// 8. A new install has nothing to move and is marked current straight away.
ashbpg_test_seed_legacy_site( 0 );
$wpdb->tables['wp_term_taxonomy'] = array();
ashbpg_maybe_migrate();
if ( ASHBPG_DB_VERSION !== (int) get_option( 'ashbpg_db_version' ) ) {
    ashbpg_test_fail( 'A fresh install must be marked current after one check.' );
}

// 9. The batch size cannot be filtered to zero or a negative number.
ashbpg_test_seed_legacy_site( 2 );
$ashbpg_test_batch_size = 0;
ashbpg_maybe_migrate();
if ( 2 !== ashbpg_test_count_type( 'ashbpg_project' ) ) {
    ashbpg_test_fail( 'A zero batch size must fall back to a working size.' );
}

echo "Legacy name migration contract passed.\n";
