<?php
/**
 * Browser fixture: a "Looks" page with every look in every theme, plus a
 * bento and a list grid, for tests/browser-looks.cjs.
 *
 * Runs inside WordPress: `wp eval-file` in wp-env (CI), or `require` from a
 * Playground blueprint. Safe to run more than once.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$ashbpg_fixture_projects = array(
    array( 'Harbour Lights', 'Northwind Agency', 'https://vimeo.com/76979871' ),
    array( 'Quiet Fields', 'Fieldwork Studio', 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' ),
    array( 'Paper Moon', 'Moonlight Films', '' ),
);

if ( ! get_page_by_path( 'looks' ) ) {
    $ashbpg_collection = wp_insert_term( 'Film', 'ashbpg_collection' );
    $ashbpg_other      = wp_insert_term( 'Brand', 'ashbpg_collection' );
    foreach ( $ashbpg_fixture_projects as $ashbpg_i => $ashbpg_project ) {
        $ashbpg_id = wp_insert_post(
            array(
                'post_type'   => 'ashbpg_project',
                'post_status' => 'publish',
                'post_title'  => $ashbpg_project[0],
                'menu_order'  => $ashbpg_i,
            )
        );
        update_post_meta( $ashbpg_id, 'ashbpg_agency', $ashbpg_project[1] );
        // The grid's credit line.
        update_post_meta( $ashbpg_id, 'ashbpg_subtitle', $ashbpg_project[1] );
        update_post_meta( $ashbpg_id, 'ashbpg_client', 'Client ' . ( $ashbpg_i + 1 ) );
        update_post_meta( $ashbpg_id, 'ashbpg_director', 'Director ' . ( $ashbpg_i + 1 ) );
        if ( $ashbpg_project[2] ) {
            update_post_meta( $ashbpg_id, 'ashbpg_video_link', $ashbpg_project[2] );
        }
        $ashbpg_term = 0 === $ashbpg_i % 2 ? $ashbpg_collection : $ashbpg_other;
        if ( ! is_wp_error( $ashbpg_term ) ) {
            wp_set_object_terms( $ashbpg_id, array( (int) $ashbpg_term['term_id'] ), 'ashbpg_collection' );
        }
    }

    $ashbpg_content = '';
    // Every look in the shared kit list (kit 1.1.0: seven).
    foreach ( array_keys( ashbpg_kit_looks() ) as $ashbpg_look ) {
        foreach ( array( 'light', 'dark', 'auto' ) as $ashbpg_theme ) {
            $ashbpg_content .= sprintf(
                "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"%1\$s\" theme=\"%2\$s\" filters=\"show\" filter_by=\"collection\" class=\"ashbpg-case-%1\$s-%2\$s\"]\n<!-- /wp:shortcode -->\n",
                $ashbpg_look,
                $ashbpg_theme
            );
        }
    }
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio layout=\"bento\" look=\"glass\" theme=\"dark\" class=\"ashbpg-case-bento\"]\n<!-- /wp:shortcode -->\n";
    // Kit 1.1.0: the new looks with a very light accent, and both corner extremes.
    foreach ( array( 'glow', 'brutal', 'aura' ) as $ashbpg_look ) {
        foreach ( array( 'light', 'dark' ) as $ashbpg_theme ) {
            $ashbpg_content .= sprintf( "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"%1\$s\" theme=\"%2\$s\" accent=\"#ffd400\" filters=\"show\" filter_by=\"collection\" class=\"ashbpg-case-%1\$s-yellow-%2\$s\"]\n<!-- /wp:shortcode -->\n", $ashbpg_look, $ashbpg_theme );
        }
    }
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"brutal\" corners=\"round\" class=\"ashbpg-case-corners-round\"]\n<!-- /wp:shortcode -->\n";
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"aura\" corners=\"sharp\" class=\"ashbpg-case-corners-sharp\"]\n<!-- /wp:shortcode -->\n";
    // Kit 1.2.0: every Shadow and every Font on every look.
    foreach ( array_keys( ashbpg_kit_looks() ) as $ashbpg_look ) {
        foreach ( array( 'light', 'dark' ) as $ashbpg_theme ) {
            foreach ( array( 'none' => 'serif', 'soft' => 'grotesk', 'hard' => 'mono' ) as $ashbpg_shadow => $ashbpg_font ) {
                $ashbpg_content .= sprintf( "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"%1\$s\" theme=\"%2\$s\" shadow=\"%3\$s\" font=\"%4\$s\" filters=\"show\" filter_by=\"collection\" class=\"ashbpg-case-style-%1\$s-%2\$s-%3\$s\"]\n<!-- /wp:shortcode -->\n", $ashbpg_look, $ashbpg_theme, $ashbpg_shadow, $ashbpg_font );
            }
        }
    }
    // Light accents need dark text on Bold cards and the active filter.
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"bold\" accent=\"#e4572e\" filters=\"show\" filter_by=\"collection\" class=\"ashbpg-case-orange\"]\n<!-- /wp:shortcode -->\n";
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio look=\"minimal\" accent=\"#0f8a4b\" filters=\"show\" filter_by=\"collection\" class=\"ashbpg-case-green\"]\n<!-- /wp:shortcode -->\n";
    // Glass on a dark page (theme Match page) and credits under darker-grey text.
    $ashbpg_content .= "<!-- wp:html -->\n<div class=\"ashbpg-case-darkpage\" style=\"background:#14161c;color:#eceef2;padding:24px\">[ashbi_portfolio look=\"glass\" filters=\"show\" filter_by=\"collection\"]</div>\n<!-- /wp:html -->\n";
    // Brutal and Aura fill their pills with Canvas: on a dark page with "Match page" the labels must still read.
    foreach ( array( 'brutal', 'aura' ) as $ashbpg_dark_look ) {
        $ashbpg_content .= "<!-- wp:html -->\n<div class=\"ashbpg-case-darkpage-{$ashbpg_dark_look}\" style=\"background:#14161c;color:#eceef2;padding:24px\">[ashbi_portfolio look=\"{$ashbpg_dark_look}\" filters=\"show\" filter_by=\"collection\"]</div>\n<!-- /wp:html -->\n";
    }
    $ashbpg_content .= "<!-- wp:html -->\n<div class=\"ashbpg-case-greytext\" style=\"background:#fff;color:#444;padding:24px\">[ashbi_portfolio filters=\"show\" filter_by=\"collection\"]</div>\n<!-- /wp:html -->\n";
    $ashbpg_content .= "<!-- wp:shortcode -->\n[ashbi_portfolio layout=\"list\" look=\"editorial\" class=\"ashbpg-case-list\"]\n<!-- /wp:shortcode -->\n";

    wp_insert_post(
        array(
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => 'Looks',
            'post_name'    => 'looks',
            'post_content' => $ashbpg_content,
        )
    );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    WP_CLI::success( 'Looks page: ' . get_permalink( get_page_by_path( 'looks' ) ) );
}
