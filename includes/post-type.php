<?php
/**
 * Portfolio content model and editor fields.
 *
 * Everything is registered under the plugin's own names (`ashbpg_project`,
 * `ashbpg_collection`, `ashbpg_artist`, `ashbpg_*` meta). Data stored under the
 * 1.x generic names is moved over by includes/migrate.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Project fields: form field name => meta key.
 *
 * @return array<string,string>
 */
function ashbpg_project_fields() {
    return array(
        'subtitle'          => 'ashbpg_subtitle',
        'video_link'        => 'ashbpg_video_link',
        'client'            => 'ashbpg_client',
        'agency'            => 'ashbpg_agency',
        'director'          => 'ashbpg_director',
        'editor'            => 'ashbpg_editor',
        'production_credit' => 'ashbpg_production_credit',
    );
}

add_action( 'init', 'ashbpg_register_portfolio_post_type', 20 );
function ashbpg_register_portfolio_post_type() {
    $labels = array(
        'name'                  => __( 'Portfolios', 'ashbi-portfolio-grid' ),
        'singular_name'         => __( 'Portfolio Project', 'ashbi-portfolio-grid' ),
        'menu_name'             => __( 'Portfolios', 'ashbi-portfolio-grid' ),
        'name_admin_bar'        => __( 'Portfolio Project', 'ashbi-portfolio-grid' ),
        'add_new'               => __( 'Add Project', 'ashbi-portfolio-grid' ),
        'add_new_item'          => __( 'Add Portfolio Project', 'ashbi-portfolio-grid' ),
        'new_item'              => __( 'New Portfolio Project', 'ashbi-portfolio-grid' ),
        'edit_item'             => __( 'Edit Portfolio Project', 'ashbi-portfolio-grid' ),
        'view_item'             => __( 'View Portfolio Project', 'ashbi-portfolio-grid' ),
        'all_items'             => __( 'All Portfolio Projects', 'ashbi-portfolio-grid' ),
        'search_items'          => __( 'Search Portfolio Projects', 'ashbi-portfolio-grid' ),
        'not_found'             => __( 'No portfolio projects found.', 'ashbi-portfolio-grid' ),
        'not_found_in_trash'    => __( 'No portfolio projects found in Trash.', 'ashbi-portfolio-grid' ),
        'featured_image'        => __( 'Project Thumbnail', 'ashbi-portfolio-grid' ),
        'set_featured_image'    => __( 'Set project thumbnail', 'ashbi-portfolio-grid' ),
        'remove_featured_image' => __( 'Remove project thumbnail', 'ashbi-portfolio-grid' ),
    );

    // Projects have no public pages, archives or rewrite rules: they appear
    // only where the [ashbi_portfolio] shortcode shows them.
    register_post_type(
        'ashbpg_project',
        array(
            'labels'              => $labels,
            'public'              => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            // No public page to link to: keep projects out of Appearance >
            // Menus and the toolbar's "+ New" / "View" links.
            'show_in_nav_menus'   => false,
            'show_in_admin_bar'   => false,
            'show_in_rest'        => true,
            'publicly_queryable'  => false,
            'has_archive'         => false,
            'rewrite'             => false,
            'menu_icon'           => 'dashicons-format-video',
            'menu_position'       => 20,
            'supports'            => array( 'title', 'thumbnail', 'page-attributes', 'revisions' ),
            'taxonomies'          => array( 'post_tag' ),
            'capability_type'     => 'post',
            'map_meta_cap'        => true,
            'delete_with_user'    => false,
            'exclude_from_search' => true,
        )
    );

    register_taxonomy_for_object_type( 'post_tag', 'ashbpg_project' );
    ashbpg_register_portfolio_taxonomies();
    ashbpg_register_portfolio_meta();
}

/**
 * Collections group projects by discipline or theme; Artists link projects to
 * an optional creator. Both taxonomies are editor-managed and have no defaults.
 */
function ashbpg_register_portfolio_taxonomies() {
    register_taxonomy(
        'ashbpg_collection',
        array( 'ashbpg_project' ),
        array(
            'labels'             => array(
                'name'          => __( 'Collections', 'ashbi-portfolio-grid' ),
                'singular_name' => __( 'Collection', 'ashbi-portfolio-grid' ),
                'menu_name'     => __( 'Collections', 'ashbi-portfolio-grid' ),
                'all_items'     => __( 'All Collections', 'ashbi-portfolio-grid' ),
                'edit_item'     => __( 'Edit Collection', 'ashbi-portfolio-grid' ),
                'add_new_item'  => __( 'Add Collection', 'ashbi-portfolio-grid' ),
                'search_items'  => __( 'Search Collections', 'ashbi-portfolio-grid' ),
            ),
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'show_in_rest'       => true,
            'hierarchical'       => true,
            'rewrite'            => false,
        )
    );

    register_taxonomy(
        'ashbpg_artist',
        array( 'ashbpg_project' ),
        array(
            'labels'             => array(
                'name'          => __( 'Artists', 'ashbi-portfolio-grid' ),
                'singular_name' => __( 'Artist', 'ashbi-portfolio-grid' ),
                'menu_name'     => __( 'Artists', 'ashbi-portfolio-grid' ),
                'all_items'     => __( 'All Artists', 'ashbi-portfolio-grid' ),
                'edit_item'     => __( 'Edit Artist', 'ashbi-portfolio-grid' ),
                'add_new_item'  => __( 'Add Artist', 'ashbi-portfolio-grid' ),
                'search_items'  => __( 'Search Artists', 'ashbi-portfolio-grid' ),
            ),
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'show_in_rest'       => true,
            'hierarchical'       => false,
            'rewrite'            => false,
        )
    );
}

function ashbpg_register_portfolio_meta() {
    foreach ( ashbpg_project_fields() as $meta_key ) {
        register_post_meta(
            'ashbpg_project',
            $meta_key,
            array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'ashbpg_video_link' === $meta_key ? 'esc_url_raw' : 'sanitize_text_field',
                'auth_callback'     => 'ashbpg_can_edit_portfolio_meta',
            )
        );
    }
}

function ashbpg_can_edit_portfolio_meta( $allowed, $meta_key, $post_id ) {
    return $post_id
        ? current_user_can( 'edit_post', (int) $post_id )
        : current_user_can( 'edit_posts' );
}

add_action( 'add_meta_boxes_ashbpg_project', 'ashbpg_add_portfolio_meta_box' );
function ashbpg_add_portfolio_meta_box() {
    add_meta_box(
        'ashbpg-project-details',
        __( 'Project Details', 'ashbi-portfolio-grid' ),
        'ashbpg_render_portfolio_meta_box',
        'ashbpg_project',
        'normal',
        'high'
    );
}

function ashbpg_render_portfolio_meta_box( $post ) {
    wp_nonce_field( 'ashbpg_save_project_details', 'ashbpg_project_details_nonce' );

    $fields = array(
        'subtitle'      => array( __( 'Grid subtitle / agency', 'ashbi-portfolio-grid' ), 'text', __( 'Shown directly beneath the project title.', 'ashbi-portfolio-grid' ) ),
        'video_link'    => array( __( 'Main video URL', 'ashbi-portfolio-grid' ), 'url', __( 'Vimeo, YouTube, or a direct MP4 URL. Optional. Without a video, the project opens its featured image and credits.', 'ashbi-portfolio-grid' ) ),
        'client'        => array( __( 'Client credit', 'ashbi-portfolio-grid' ), 'text', '' ),
        'agency'        => array( __( 'Agency credit', 'ashbi-portfolio-grid' ), 'text', '' ),
        'director'      => array( __( 'Director credit', 'ashbi-portfolio-grid' ), 'text', '' ),
        'editor'        => array( __( 'Editor credit', 'ashbi-portfolio-grid' ), 'text', '' ),
        'production_credit' => array( __( 'Additional production credit', 'ashbi-portfolio-grid' ), 'text', '' ),
    );

    echo '<table class="form-table" role="presentation"><tbody>';
    $meta_keys = ashbpg_project_fields();
    foreach ( $fields as $key => $field ) {
        $value = get_post_meta( $post->ID, $meta_keys[ $key ], true );
        echo '<tr>';
        echo '<th scope="row"><label for="ashbpg-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th>';
        echo '<td><input class="regular-text" id="ashbpg-' . esc_attr( $key ) . '" name="ashbpg_project[' . esc_attr( $key ) . ']" type="' . esc_attr( $field[1] ) . '" value="' . esc_attr( $value ) . '">';
        if ( $field[2] ) {
            echo '<p class="description">' . esc_html( $field[2] ) . '</p>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<p class="description">' . esc_html__( 'Use the Featured Image panel for the project thumbnail. Assign its Collection and Artist in the editor sidebar, then publish it when it is ready to appear on the associated portfolio page.', 'ashbi-portfolio-grid' ) . '</p>';
}

add_action( 'save_post_ashbpg_project', 'ashbpg_save_portfolio_meta', 10, 2 );
function ashbpg_save_portfolio_meta( $post_id, $post ) {
    if ( ! isset( $_POST['ashbpg_project_details_nonce'] ) ) {
        return;
    }

    $nonce = sanitize_text_field( wp_unslash( $_POST['ashbpg_project_details_nonce'] ) );
    if ( ! wp_verify_nonce( $nonce, 'ashbpg_save_project_details' ) ) {
        return;
    }

    if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
        return;
    }

    if ( ! $post || 'ashbpg_project' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    foreach ( ashbpg_project_fields() as $key => $meta_key ) {
        $value = '';
        if ( isset( $_POST['ashbpg_project'][ $key ] ) && is_scalar( $_POST['ashbpg_project'][ $key ] ) ) {
            $value = 'ashbpg_video_link' === $meta_key
                ? esc_url_raw( wp_unslash( $_POST['ashbpg_project'][ $key ] ) )
                : sanitize_text_field( wp_unslash( $_POST['ashbpg_project'][ $key ] ) );
        }

        if ( '' === $value ) {
            delete_post_meta( $post_id, $meta_key );
        } else {
            update_post_meta( $post_id, $meta_key, $value );
        }
    }
}

add_filter( 'manage_ashbpg_project_posts_columns', 'ashbpg_portfolio_columns' );
function ashbpg_portfolio_columns( $columns ) {
    $updated = array();
    foreach ( $columns as $key => $label ) {
        $updated[ $key ] = $label;
        if ( 'title' === $key ) {
            $updated['ashbpg_thumbnail'] = __( 'Thumbnail', 'ashbi-portfolio-grid' );
            $updated['ashbpg_video']     = __( 'Video', 'ashbi-portfolio-grid' );
        }
    }
    return $updated;
}

add_action( 'manage_ashbpg_project_posts_custom_column', 'ashbpg_render_portfolio_column', 10, 2 );
function ashbpg_render_portfolio_column( $column, $post_id ) {
    if ( 'ashbpg_thumbnail' === $column ) {
        echo get_the_post_thumbnail( $post_id, array( 80, 45 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    if ( 'ashbpg_video' === $column ) {
        $video_url = get_post_meta( $post_id, 'ashbpg_video_link', true );
        echo $video_url
            ? '<span class="dashicons dashicons-yes-alt" aria-label="' . esc_attr__( 'Video configured', 'ashbi-portfolio-grid' ) . '"></span>'
            // Video is optional: without one the project opens its image.
            : '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'No video', 'ashbi-portfolio-grid' ) . '</span>';
    }
}

/**
 * Where an old admin screen of the 1.x `portfolio` post type now lives.
 *
 * Covers the project list, Add Project, Grid Studio, Sort Order and the
 * Collection and Artist screens, so bookmarks keep working. Returns null when
 * nothing needs to change, including when another plugin or theme still
 * registers its own `portfolio` post type.
 *
 * @param string $screen Admin file name, e.g. edit.php.
 * @param array  $query  The request's query arguments.
 * @return string|null
 */
function ashbpg_legacy_admin_url( $screen, $query ) {
    $map = ashbpg_legacy_name_map();
    $old_type = isset( $query['post_type'] ) && is_string( $query['post_type'] ) ? $query['post_type'] : '';
    $old_tax  = isset( $query['taxonomy'] ) && is_string( $query['taxonomy'] ) ? $query['taxonomy'] : '';
    $args     = array();

    if ( in_array( $screen, array( 'edit.php', 'post-new.php' ), true ) ) {
        if ( ! isset( $map['post_types'][ $old_type ] ) || post_type_exists( $old_type ) ) {
            return null;
        }
        $args['post_type'] = $map['post_types'][ $old_type ];
        if ( isset( $query['page'] ) && is_string( $query['page'] ) && '' !== sanitize_key( $query['page'] ) ) {
            $args['page'] = sanitize_key( $query['page'] );
        }
    } elseif ( in_array( $screen, array( 'edit-tags.php', 'term.php' ), true ) ) {
        if ( ! isset( $map['taxonomies'][ $old_tax ] ) || taxonomy_exists( $old_tax ) ) {
            return null;
        }
        $args['taxonomy']  = $map['taxonomies'][ $old_tax ];
        $args['post_type'] = 'ashbpg_project';
        if ( 'term.php' === $screen && isset( $query['tag_ID'] ) && is_scalar( $query['tag_ID'] ) ) {
            $args['tag_ID'] = absint( $query['tag_ID'] );
        }
    } else {
        return null;
    }

    return add_query_arg( $args, admin_url( $screen ) );
}

add_action( 'admin_init', 'ashbpg_redirect_legacy_admin_screens' );
function ashbpg_redirect_legacy_admin_screens() {
    global $pagenow;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only redirect of a screen URL; only allow-listed or sanitized values are used, in ashbpg_legacy_admin_url().
    $target = ashbpg_legacy_admin_url( (string) $pagenow, wp_unslash( $_GET ) );
    if ( $target ) {
        wp_safe_redirect( $target, 301 );
        exit;
    }
}
