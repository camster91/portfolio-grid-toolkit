<?php
/**
 * Migration test against real WordPress and MySQL.
 *
 * Run inside a WordPress install with the plugin active, e.g. in CI:
 *   npx wp-env run cli wp eval-file wp-content/plugins/ashbi-portfolio-grid/tests/integration/migration.php
 *
 * Checks that nothing moves on its own (a theme's own `portfolio` posts are
 * never taken), that the notice's buttons are nonce- and capability-checked,
 * and that "Move them over" migrates 1.x data in batches.
 * On a multisite install it also checks that each site migrates its own data.
 * Uses WP_CLI::error() to fail, which exits non-zero.
 */

if ( ! defined( 'WP_CLI' ) || ! function_exists( 'ashbpg_check_data_version' ) ) {
    fwrite( STDERR, "Run with wp eval-file, with Ashbi Portfolio Grid active.\n" );
    exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';

class Ashbpg_IT_Exit extends Exception {}

// Turn redirects and wp_die() into exceptions so handlers can be called here.
add_filter(
    'wp_redirect',
    function ( $location ) {
        throw new Ashbpg_IT_Exit( 'redirect:' . $location );
    },
    PHP_INT_MAX
);
add_filter(
    'wp_die_handler',
    function () {
        return function ( $message, $title = '', $args = array() ) {
            throw new Ashbpg_IT_Exit( 'die:' . ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : '' ) );
        };
    },
    PHP_INT_MAX
);

function ashbpg_it_assert( $condition, $message ) {
    if ( ! $condition ) {
        WP_CLI::error( ( is_multisite() ? '[site ' . get_current_blog_id() . '] ' : '' ) . $message );
    }
}

/**
 * Call an admin-post action as admin-post.php would. Returns "redirect:..."
 * or "die:<status>".
 *
 * @param string      $action       Action name.
 * @param string|null $nonce_action Nonce to send, or null for none.
 */
function ashbpg_it_admin_post( $action, $nonce_action ) {
    $_REQUEST = array( 'action' => $action );
    if ( null !== $nonce_action ) {
        $_REQUEST['_wpnonce'] = wp_create_nonce( $nonce_action );
    }
    $_POST = $_REQUEST;
    try {
        do_action( 'admin_post_' . $action );
    } catch ( Ashbpg_IT_Exit $exit ) {
        return $exit->getMessage();
    } finally {
        $_REQUEST = array();
        $_POST    = array();
    }
    WP_CLI::error( "{$action} did not redirect or die." );
}

function ashbpg_it_users() {
    static $users = null;
    if ( null === $users ) {
        $admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'blog_id' => get_main_site_id() ) );
        $editor = wp_insert_user( array( 'user_login' => 'ashbpg_it_editor_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
        ashbpg_it_assert( $admins && ! is_wp_error( $editor ), 'Could not set up test users.' );
        $users = array( 'admin' => (int) $admins[0], 'editor' => (int) $editor );
    }
    if ( is_multisite() ) {
        add_user_to_blog( get_current_blog_id(), $users['editor'], 'editor' );
        grant_super_admin( $users['admin'] );
    }
    return $users;
}

function ashbpg_it_notice() {
    set_current_screen( 'dashboard' );
    ob_start();
    ashbpg_migration_notice();
    return ob_get_clean();
}

/**
 * Write rows the way Ashbi Portfolio Grid 1.1.0 stored them.
 *
 * @return array{projects:int[],post:int,page:int,menu_item:int,collection:int,child:int,artist:int,tag:int}
 */
function ashbpg_it_seed_legacy() {
    // The 1.1.0 taxonomies, so terms can be created through the API.
    register_taxonomy( 'portfolio_collection', 'portfolio', array( 'hierarchical' => true ) );
    register_taxonomy( 'portfolio_artist', 'portfolio' );

    $collection = wp_insert_term( 'Campaigns', 'portfolio_collection' );
    $child      = wp_insert_term( 'Spots', 'portfolio_collection', array( 'parent' => $collection['term_id'] ) );
    $artist     = wp_insert_term( 'Creator', 'portfolio_artist' );
    $tag        = wp_insert_term( 'Motion', 'post_tag' );

    $projects = array();
    foreach ( array( 'publish', 'draft', 'publish', 'private', 'publish' ) as $i => $status ) {
        $id = wp_insert_post(
            array(
                'post_type'   => 'portfolio',
                'post_status' => $status,
                'post_title'  => 'Legacy project ' . $i,
                'menu_order'  => 50 - $i,
            ),
            true
        );
        ashbpg_it_assert( ! is_wp_error( $id ), 'Could not seed a legacy project.' );
        foreach ( array( 'subtitle', 'client', 'agency', 'director', 'editor', 'production_credit' ) as $key ) {
            add_post_meta( $id, $key, ucfirst( $key ) . ' ' . $i );
        }
        add_post_meta( $id, 'video_link', 'https://vimeo.com/' . ( 100 + $i ) );
        if ( 0 === $i ) {
            add_post_meta( $id, 'portfolio_text', 'Client: Legacy Co' );
            add_post_meta( $id, '_portfolio_text', 'field_legacy_text' );
        }
        wp_set_object_terms( $id, array( (int) $child['term_id'] ), 'portfolio_collection' );
        wp_set_object_terms( $id, array( (int) $artist['term_id'] ), 'portfolio_artist' );
        wp_set_object_terms( $id, array( (int) $tag['term_id'] ), 'post_tag' );
        $projects[] = $id;
    }

    unregister_taxonomy( 'portfolio_collection' );
    unregister_taxonomy( 'portfolio_artist' );

    // Other content using the same generic meta keys must be left alone.
    $post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Blog post' ) );
    add_post_meta( $post, 'client', 'Not a project' );
    add_post_meta( $post, 'video_link', 'https://example.com/not-a-project' );

    $page = wp_insert_post(
        array(
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => 'Work',
            'post_content' => '[pgtk_work collection="campaigns"]',
        )
    );

    $menu_item = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => 'Project' ) );
    add_post_meta( $menu_item, '_menu_item_type', 'post_type' );
    add_post_meta( $menu_item, '_menu_item_object', 'portfolio' );
    add_post_meta( $menu_item, '_menu_item_object_id', $projects[0] );

    // A menu link to a `portfolio` archive: not a project, so it never moves.
    $archive_item = wp_insert_post( array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_title' => 'Portfolio' ) );
    add_post_meta( $archive_item, '_menu_item_type', 'post_type_archive' );
    add_post_meta( $archive_item, '_menu_item_object', 'portfolio' );

    delete_option( 'ashbpg_db_version' );
    delete_option( 'ashbpg_migration_status' );
    wp_cache_flush();

    return array(
        'projects'   => $projects,
        'post'       => $post,
        'page'       => $page,
        'menu_item'  => $menu_item,
        'archive'    => $archive_item,
        'collection' => (int) $collection['term_id'],
        'child'      => (int) $child['term_id'],
        'artist'     => (int) $artist['term_id'],
        'tag'        => (int) $tag['term_id'],
    );
}

function ashbpg_it_snapshot() {
    global $wpdb;
    return md5(
        serialize(
            array(
                $wpdb->get_results( "SELECT ID, post_type, post_status, menu_order, post_content FROM {$wpdb->posts} ORDER BY ID", ARRAY_N ),
                $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_N ),
                $wpdb->get_results( "SELECT term_taxonomy_id, term_id, taxonomy, parent, count FROM {$wpdb->term_taxonomy} ORDER BY term_taxonomy_id", ARRAY_N ),
                $wpdb->get_results( "SELECT object_id, term_taxonomy_id FROM {$wpdb->term_relationships} ORDER BY object_id, term_taxonomy_id", ARRAY_N ),
            )
        )
    );
}

/**
 * A theme that registers its own `portfolio` post type and taxonomies, on a
 * site that never ran an earlier version of this plugin: nothing is touched.
 */
function ashbpg_it_run_theme_site() {
    $users = ashbpg_it_users();
    register_post_type( 'portfolio', array( 'public' => true, 'label' => 'Theme portfolio' ) );
    $seed = ashbpg_it_seed_legacy();
    register_taxonomy( 'portfolio_collection', 'portfolio', array( 'hierarchical' => true ) );

    $before = ashbpg_it_snapshot();
    for ( $i = 0; $i < 3; $i++ ) {
        ashbpg_check_data_version();
    }
    ashbpg_it_assert( $before === ashbpg_it_snapshot(), "Page loads changed the theme's portfolio data." );
    ashbpg_it_assert( false === get_option( 'ashbpg_db_version' ) && 'pending' === get_option( 'ashbpg_migration_status' ), 'The site must wait for an administrator.' );
    ashbpg_it_assert( false === wp_next_scheduled( 'ashbpg_migration_continue' ), 'Nothing may be scheduled before a click.' );

    wp_set_current_user( $users['admin'] );
    $notice = ashbpg_it_notice();
    ashbpg_it_assert( false !== strpos( $notice, 'This site has 5 posts of the type “portfolio”.' ), "Notice text is wrong:\n{$notice}" );
    ashbpg_it_assert( false !== stripos( $notice, 'another theme or plugin registers' ), 'The notice must say that another theme or plugin owns portfolio.' );
    ashbpg_it_assert( false === strpos( $notice, 'value="ashbpg_migrate"' ), "The notice must not offer to move another theme's posts:\n{$notice}" );
    $result = ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
    ashbpg_it_assert( 0 === strpos( $result, 'redirect:' ) && $before === ashbpg_it_snapshot() && 'pending' === get_option( 'ashbpg_migration_status' ), "A Move click must not take another theme's posts." );
    wp_set_current_user( $users['editor'] );
    ashbpg_it_assert( '' === ashbpg_it_notice(), 'Editors must not see the notice.' );

    // "Not mine": marked current, nothing moved, notice gone for good.
    wp_set_current_user( $users['admin'] );
    $result = ashbpg_it_admin_post( 'ashbpg_migrate_dismiss', 'ashbpg_migrate_dismiss' );
    ashbpg_it_assert( 0 === strpos( $result, 'redirect:' ), "Dismiss did not redirect: {$result}" );
    ashbpg_it_assert( ASHBPG_DB_VERSION === (int) get_option( 'ashbpg_db_version' ), 'Dismiss must mark the site current.' );
    ashbpg_check_data_version();
    ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
    ashbpg_it_assert( $before === ashbpg_it_snapshot(), "Dismissing (or a stale Move click after it) changed the theme's data." );
    ashbpg_it_assert( '' === ashbpg_it_notice(), 'The notice must not come back after dismissing.' );
    wp_set_current_user( 0 );

    foreach ( array_merge( $seed['projects'], array( $seed['post'], $seed['page'], $seed['menu_item'], $seed['archive'] ) ) as $id ) {
        wp_delete_post( $id, true );
    }
    foreach ( array( $seed['child'], $seed['collection'] ) as $term_id ) {
        wp_delete_term( $term_id, 'portfolio_collection' );
    }
    register_taxonomy( 'portfolio_artist', 'portfolio' );
    wp_delete_term( $seed['artist'], 'portfolio_artist' );
    wp_delete_term( $seed['tag'], 'post_tag' );
    unregister_taxonomy( 'portfolio_collection' );
    unregister_taxonomy( 'portfolio_artist' );
    unregister_post_type( 'portfolio' );
    delete_option( 'ashbpg_db_version' );
    delete_option( 'ashbpg_migration_status' );
}

/**
 * Seed 1.1.0 data, check nothing moves without a click, then migrate in
 * batches through the notice's button and check one site.
 */
function ashbpg_it_run_site() {
    global $wpdb;
    $users = ashbpg_it_users();
    $seed  = ashbpg_it_seed_legacy();

    // No click: nothing moves.
    $before = ashbpg_it_snapshot();
    ashbpg_check_data_version();
    ashbpg_check_data_version();
    ashbpg_it_assert( $before === ashbpg_it_snapshot(), 'Legacy data moved without a click.' );

    // Rejected clicks: no nonce, wrong nonce, no capability.
    wp_set_current_user( $users['admin'] );
    ashbpg_it_assert( 'die:403' === ashbpg_it_admin_post( 'ashbpg_migrate', null ), 'A request without a nonce must be rejected.' );
    ashbpg_it_assert( 'die:403' === ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate_dismiss' ), 'A request with the wrong nonce must be rejected.' );
    wp_set_current_user( $users['editor'] );
    ashbpg_it_assert( 'die:403' === ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' ), 'An editor must not be able to start the move.' );
    ashbpg_it_assert( 'die:403' === ashbpg_it_admin_post( 'ashbpg_migrate_dismiss', 'ashbpg_migrate_dismiss' ), 'An editor must not be able to dismiss.' );
    ashbpg_it_assert( $before === ashbpg_it_snapshot() && 'pending' === get_option( 'ashbpg_migration_status' ), 'A rejected request changed data.' );

    // The click: one batch of two per request, continued through the notice.
    wp_set_current_user( $users['admin'] );
    $batch = function () {
        return 2;
    };
    $time  = function () {
        return 0;
    };
    add_filter( 'ashbpg_migration_batch_size', $batch );
    add_filter( 'ashbpg_migration_time_limit', $time );
    $runs = 0;
    while ( (int) get_option( 'ashbpg_db_version' ) < ASHBPG_DB_VERSION && $runs < 10 ) {
        $result = ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
        ashbpg_it_assert( 0 === strpos( $result, 'redirect:' ), "Move did not redirect: {$result}" );
        if ( 0 === $runs ) {
            ashbpg_it_assert( false !== wp_next_scheduled( 'ashbpg_migration_continue' ), 'An unfinished move must schedule cron to continue.' );
        }
        $runs++;
    }
    remove_filter( 'ashbpg_migration_batch_size', $batch );
    remove_filter( 'ashbpg_migration_time_limit', $time );
    wp_set_current_user( 0 );
    ashbpg_it_assert( 3 === $runs, "Five projects in batches of two should take three requests, took {$runs}." );
    ashbpg_it_assert( ASHBPG_DB_VERSION === (int) get_option( 'ashbpg_db_version' ), 'Data version was not recorded.' );
    ashbpg_it_assert( false === wp_next_scheduled( 'ashbpg_migration_continue' ), 'A finished move must unschedule cron.' );
    ashbpg_it_assert( false === get_option( 'ashbpg_migration_lock' ), 'The lock was not released.' );

    // Every project moved, with its status, order and credits.
    ashbpg_it_assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'portfolio' ) ), 'Legacy portfolio rows remain.' );
    $statuses = array( 'publish', 'draft', 'publish', 'private', 'publish' );
    foreach ( $seed['projects'] as $i => $id ) {
        $post = get_post( $id );
        ashbpg_it_assert( 'ashbpg_project' === $post->post_type, "Project {$id} was not converted." );
        ashbpg_it_assert( $statuses[ $i ] === $post->post_status && 50 - $i === (int) $post->menu_order, "Project {$id} lost its status or order." );
        ashbpg_it_assert( 'Client ' . $i === get_post_meta( $id, 'ashbpg_client', true ), "Project {$id} lost its client credit." );
        ashbpg_it_assert( 'https://vimeo.com/' . ( 100 + $i ) === get_post_meta( $id, 'ashbpg_video_link', true ), "Project {$id} lost its video." );
        ashbpg_it_assert( '' === get_post_meta( $id, 'client', true ) && '' === get_post_meta( $id, 'video_link', true ), "Project {$id} still has generic meta keys." );
        ashbpg_it_assert( 1 === count( get_post_meta( $id, 'ashbpg_director' ) ), "Project {$id} has duplicated credits." );

        $collections = wp_get_object_terms( $id, 'ashbpg_collection', array( 'fields' => 'ids' ) );
        $artists     = wp_get_object_terms( $id, 'ashbpg_artist', array( 'fields' => 'ids' ) );
        $tags        = wp_get_object_terms( $id, 'post_tag', array( 'fields' => 'ids' ) );
        ashbpg_it_assert( array( $seed['child'] ) === array_map( 'intval', $collections ), "Project {$id} lost its Collection." );
        ashbpg_it_assert( array( $seed['artist'] ) === array_map( 'intval', $artists ), "Project {$id} lost its Artist." );
        ashbpg_it_assert( array( $seed['tag'] ) === array_map( 'intval', $tags ), "Project {$id} lost its tag." );
    }
    ashbpg_it_assert( 'Client: Legacy Co' === get_post_meta( $seed['projects'][0], 'ashbpg_legacy_credits', true ), 'Legacy credits were not moved.' );
    ashbpg_it_assert( 'field_legacy_text' === get_post_meta( $seed['projects'][0], '_ashbpg_legacy_credits', true ) && '' === get_post_meta( $seed['projects'][0], '_portfolio_text', true ), 'The ACF reference key did not move with its value.' );

    // Terms keep their IDs, slugs and hierarchy.
    $child = get_term( $seed['child'], 'ashbpg_collection' );
    ashbpg_it_assert( $child && ! is_wp_error( $child ) && 'spots' === $child->slug && $seed['collection'] === (int) $child->parent, 'Collection hierarchy was not preserved.' );
    ashbpg_it_assert( 'ashbpg_artist' === get_term( $seed['artist'] )->taxonomy, 'Artist taxonomy was not renamed.' );
    ashbpg_it_assert( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ('portfolio_collection','portfolio_artist')" ), 'Legacy taxonomy rows remain.' );

    // Other content is untouched; menu items follow the project.
    ashbpg_it_assert( 'Not a project' === get_post_meta( $seed['post'], 'client', true ) && '' === get_post_meta( $seed['post'], 'ashbpg_client', true ), 'A blog post\'s meta was changed.' );
    ashbpg_it_assert( '[pgtk_work collection="campaigns"]' === get_post( $seed['page'] )->post_content, 'Page content was changed.' );
    ashbpg_it_assert( 'ashbpg_project' === get_post_meta( $seed['menu_item'], '_menu_item_object', true ), 'Menu item was not pointed at the new post type.' );
    ashbpg_it_assert( 'portfolio' === get_post_meta( $seed['archive'], '_menu_item_object', true ), 'A portfolio archive menu link must be left alone.' );

    // Running again changes nothing.
    $before = ashbpg_it_snapshot();
    ashbpg_check_data_version();
    wp_set_current_user( $users['admin'] );
    ashbpg_it_admin_post( 'ashbpg_migrate', 'ashbpg_migrate' );
    wp_set_current_user( 0 );
    ashbpg_migration_cron();
    ashbpg_it_assert( $before === ashbpg_it_snapshot(), 'Running the migration again changed data.' );

    // The old shortcode still renders the migrated projects.
    foreach ( array( '[pgtk_work collection="spots"]', '[ashbi_portfolio artist="creator" filters="show"]' ) as $shortcode ) {
        $html = do_shortcode( $shortcode );
        ashbpg_it_assert( false !== strpos( $html, 'Legacy project 0' ) && false !== strpos( $html, 'Legacy project 4' ), "{$shortcode} did not render migrated projects." );
        ashbpg_it_assert( false === strpos( $html, 'Legacy project 1' ), "{$shortcode} rendered a draft." );
        ashbpg_it_assert( false !== strpos( $html, 'https://vimeo.com/100' ), "{$shortcode} lost the video link." );
    }

    // Projects still have no public URLs, so no URL changed.
    $type = get_post_type_object( 'ashbpg_project' );
    ashbpg_it_assert( $type && ! $type->publicly_queryable && false === $type->rewrite && ! $type->has_archive, 'Projects must keep having no public URLs.' );
    ashbpg_it_assert( ! post_type_exists( 'portfolio' ) && ! taxonomy_exists( 'portfolio_collection' ) && ! taxonomy_exists( 'portfolio_artist' ), 'Generic names are still registered.' );
    ashbpg_it_assert( ! is_post_type_viewable( 'ashbpg_project' ), 'Projects became viewable.' );

    // Clean up so the next site starts empty.
    foreach ( array_merge( $seed['projects'], array( $seed['post'], $seed['page'], $seed['menu_item'], $seed['archive'] ) ) as $id ) {
        wp_delete_post( $id, true );
    }
    foreach ( array( $seed['child'], $seed['collection'] ) as $term_id ) {
        wp_delete_term( $term_id, 'ashbpg_collection' );
    }
    wp_delete_term( $seed['artist'], 'ashbpg_artist' );
    wp_delete_term( $seed['tag'], 'post_tag' );
}

ashbpg_it_run_theme_site();
WP_CLI::log( 'A theme\'s own portfolio posts are left alone.' );
ashbpg_it_run_site();
WP_CLI::log( 'Single site migration passed.' );

if ( is_multisite() ) {
    $network = get_network();
    $site_id = wp_insert_site(
        array(
            'domain' => $network->domain,
            'path'   => $network->path . 'ashbpg-it-' . wp_rand() . '/',
            'title'  => 'Migration test',
        )
    );
    ashbpg_it_assert( ! is_wp_error( $site_id ), 'Could not create a test site.' );

    // The main site is current; the new site gets legacy data of its own.
    update_option( 'ashbpg_db_version', ASHBPG_DB_VERSION );
    switch_to_blog( $site_id );
    ashbpg_it_run_site();
    restore_current_blog();
    ashbpg_it_assert( ASHBPG_DB_VERSION === (int) get_option( 'ashbpg_db_version' ), 'Main site version changed while another site migrated.' );

    switch_to_blog( $site_id );
    ashbpg_it_assert( ASHBPG_DB_VERSION === (int) get_option( 'ashbpg_db_version' ), 'The second site did not record its own version.' );
    restore_current_blog();
    wp_delete_site( $site_id );
    WP_CLI::log( 'Per-site multisite migration passed.' );
}

WP_CLI::success( 'Legacy name migration works on real WordPress.' );
