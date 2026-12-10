<?php
/**
 * Shortcode to display a portfolio grid from managed project records.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The shared Ashbi look list (kit 1.2.0): every look, corner, shadow and font option.
require_once dirname( __DIR__ ) . '/assets/ashbi-ui/looks.php';

/**
 * Shortcode names. `ashbi_portfolio` is the current name; `pgtk_work` keeps
 * pages built with Portfolio Grid Toolkit 1.0 working.
 *
 * @return string[]
 */
function ashbpg_shortcode_tags() {
    return array( 'ashbi_portfolio', 'pgtk_work' );
}

add_action( 'init', 'ashbpg_register_shortcodes' );
function ashbpg_register_shortcodes() {
    foreach ( ashbpg_shortcode_tags() as $tag ) {
        add_shortcode( $tag, 'ashbpg_work_shortcode' );
    }
}

/**
 * Pick black or white text for the accent colour, whichever has more contrast.
 *
 * With pure black and white one of them always reaches at least 4.58:1.
 *
 * @param string $hex A clean #rgb or #rrggbb colour.
 * @return string '#000000' or '#ffffff'.
 */
function ashbpg_accent_ink( $hex ) {
    $hex = ltrim( (string) $hex, '#' );
    if ( 3 === strlen( $hex ) ) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
        return '#ffffff';
    }
    $lum = 0;
    foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
        $c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
        $c    = $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
        $lum += $weight * $c;
    }
    // White contrast (1.05 / (L + .05)) beats black ((L + .05) / .05) below L ≈ 0.179.
    return ( 1.05 / ( $lum + 0.05 ) ) >= ( ( $lum + 0.05 ) / 0.05 ) ? '#ffffff' : '#000000';
}

/**
 * Shared look settings, cleaned for output.
 *
 * @param array $atts Raw shortcode attributes.
 * @return array{layout:string,columns:int,look:string,corners:string,shadow:string,font:string,theme:string,accent:string,accent_ink:string,class:string}
 */
function ashbpg_style_settings( $atts ) {
    $layout = sanitize_key( (string) ( $atts['layout'] ?? 'grid' ) );
    $look   = sanitize_key( (string) ( $atts['look'] ?? 'minimal' ) );
    $theme  = sanitize_key( (string) ( $atts['theme'] ?? 'light' ) );
    $accent = sanitize_hex_color( (string) ( $atts['accent'] ?? '' ) );
    $class  = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) ( $atts['class'] ?? '' ) ) ) ) );

    $accent = $accent ? $accent : '#2457ff';

    return array(
        'layout'  => in_array( $layout, array( 'grid', 'bento', 'list' ), true ) ? $layout : 'grid',
        'columns' => max( 1, min( 6, (int) ( $atts['columns'] ?? 3 ) ) ),
        'look'    => ashbpg_kit_sanitize_look( $look, 'minimal' ),
        'corners' => ashbpg_kit_sanitize_corners( $atts['corners'] ?? '' ),
        'shadow'  => ashbpg_kit_resolve( 'shadows', $atts['shadow'] ?? '' ),
        'font'    => ashbpg_kit_resolve( 'fonts', $atts['font'] ?? '' ),
        'theme'   => in_array( $theme, array( 'light', 'dark', 'auto' ), true ) ? $theme : 'light',
        'accent'  => $accent,
        'accent_ink' => ashbpg_accent_ink( $accent ),
        'class'   => $class,
    );
}

/**
 * Render the portfolio grid and its per-instance video dialog.
 *
 * Supported attributes:
 * - posts_per_page: number of published portfolio posts to show.
 * - category: optional post_tag slug to scope the query.
 * - collection: optional Collection slug.
 * - artist: optional Artist slug.
 * - heading: optional visible page heading.
 * - variant: work|artist. Artist displays the agency credit when supplied.
 * - filters: show|hide the filter controls.
 * - filter_by: tag|collection. What the filter buttons group by. Tags by
 *   default, so grids placed before 1.2.0 keep their filters.
 */
function ashbpg_work_shortcode( $atts ) {
    static $instance = 0;
    $instance++;

    $instance_id      = 'ashbpg-work-' . $instance;
    $modal_id         = $instance_id . '-modal';
    $modal_title_id   = $modal_id . '-title';
    $modal_caption_id = $modal_id . '-caption';

    // Most pages get these in the <head> (see ashbpg_enqueue_current_page_assets()).
    // Grids rendered from widgets, archives or theme templates enqueue them here,
    // so the styles print in the footer and the script still loads.
    wp_enqueue_style( 'ashbpg-style' );
    wp_enqueue_script( 'ashbpg-script' );

    // Prevent loading scripts and breaking layout if we are inside the
    // Elementor editor. The front-end preview remains available on the page
    // preview route.
    if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
        return '<div class="ashbpg-ui"><div class="ashbpg-placeholder"><strong>' . esc_html__( 'Ashbi Portfolio Grid', 'ashbi-portfolio-grid' ) . '</strong>' . esc_html__( 'View the page preview to see the grid.', 'ashbi-portfolio-grid' ) . '</div></div>';
    }

    $atts = shortcode_atts(
        array(
            'posts_per_page' => -1,
            'limit'          => '',
            'layout'         => 'grid',
            'columns'        => 3,
            'look'           => 'minimal',
            'corners'        => '',
            'shadow'         => '',
            'font'           => '',
            'theme'          => 'light',
            'accent'         => '',
            'class'          => '',
            'category'       => '',
            'collection'     => '',
            'artist'         => '',
            'heading'        => '',
            'variant'        => 'work',
            'filters'        => 'hide',
            'filter_by'      => 'tag',
        ),
        $atts,
        'ashbi_portfolio'
    );
    $style = ashbpg_style_settings( $atts );
    if ( (int) $atts['limit'] > 0 ) {
        $atts['posts_per_page'] = (int) $atts['limit'];
    }

    $category       = sanitize_title( $atts['category'] );
    $collection     = sanitize_title( $atts['collection'] );
    $artist         = sanitize_title( $atts['artist'] );
    $heading        = sanitize_text_field( $atts['heading'] );
    $variant        = 'artist' === sanitize_title( $atts['variant'] ) ? 'artist' : 'work';
    $posts_per_page = (int) $atts['posts_per_page'];
    if ( -1 !== $posts_per_page ) {
        $posts_per_page = max( 1, min( 100, $posts_per_page ) );
    }
    $show_filters = in_array(
        strtolower( sanitize_text_field( $atts['filters'] ) ),
        array( 'show', 'true', 'yes' ),
        true
    );

    $filter_taxonomy = 'collection' === sanitize_key( (string) $atts['filter_by'] ) ? 'ashbpg_collection' : 'post_tag';

    $post_status = array( 'publish' );
    if ( is_preview() && current_user_can( 'edit_posts' ) ) {
        $post_status = array( 'publish', 'draft', 'pending', 'future', 'private' );
    }

    $args = array(
        'post_type'      => 'ashbpg_project',
        'posts_per_page' => $posts_per_page,
        // Ties (new projects all have menu_order 0) fall back to newest
        // first, then ID, so the order is the same on every page load.
        'orderby'        => array(
            'menu_order' => 'DESC',
            'date'       => 'DESC',
            'ID'         => 'DESC',
        ),
        'post_status'    => $post_status,
        'no_found_rows'  => true,
    );

    $tax_query = array();
    if ( $category ) {
        $tax_query[] = array(
            'taxonomy' => 'post_tag',
            'field'    => 'slug',
            'terms'    => $category,
        );
    }
    if ( $collection ) {
        $tax_query[] = array(
            'taxonomy' => 'ashbpg_collection',
            'field'    => 'slug',
            'terms'    => $collection,
        );
    }
    if ( $artist ) {
        $tax_query[] = array(
            'taxonomy' => 'ashbpg_artist',
            'field'    => 'slug',
            'terms'    => $artist,
        );
    }
    if ( $tax_query ) {
        if ( count( $tax_query ) > 1 ) {
            $tax_query['relation'] = 'AND';
        }
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering by tag, Collection or Artist is the point of these attributes; only used when one is set.
        $args['tax_query'] = $tax_query;
    }

    $query = new WP_Query( $args );
    $items = array();

    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();

            $post_id       = get_the_ID();
            $item_status   = get_post_status( $post_id );
            if ( 'publish' !== $item_status && ! current_user_can( 'edit_post', $post_id ) ) {
                continue;
            }
            $title         = get_the_title();
            $agency        = get_post_meta( $post_id, 'ashbpg_subtitle', true );
            $main_video    = esc_url_raw( trim( (string) get_post_meta( $post_id, 'ashbpg_video_link', true ) ) );
            $thumbnail     = get_the_post_thumbnail_url( $post_id, 'ashbpg-thumb' );
            // A project without a video shows this larger image in the pop-up.
            $image         = $main_video ? '' : get_the_post_thumbnail_url( $post_id, 'large' );

            // Thumbnail: fall back to the legacy ACF image field (moved to
            // `ashbpg_legacy_image` on upgrade) when no featured image is set.
            if ( ! $thumbnail ) {
                $image_id = get_post_meta( $post_id, 'ashbpg_legacy_image', true );
                if ( $image_id ) {
                    $thumbnail = wp_get_attachment_image_url( (int) $image_id, 'ashbpg-thumb' );
                    $image     = $main_video ? '' : wp_get_attachment_image_url( (int) $image_id, 'large' );
                }
            }

            // Term IDs, not slugs: slugs can be percent-encoded (non-Latin
            // tags) and must not become classes ("hidden", "featured").
            // Term IDs are unique across taxonomies, so the script does not
            // need to know which one the filters use.
            $tags    = get_the_terms( $post_id, $filter_taxonomy );
            $tag_ids = array();
            if ( $tags && ! is_wp_error( $tags ) ) {
                $tag_ids = array_map( 'intval', wp_list_pluck( $tags, 'term_id' ) );
            }

            $items[] = array(
                'id'             => $post_id,
                'title'          => $title ? $title : __( 'Untitled project', 'ashbi-portfolio-grid' ),
                'agency'         => is_scalar( $agency ) ? (string) $agency : '',
                'main_video'     => $main_video,
                'thumbnail'      => $thumbnail ? esc_url( $thumbnail ) : '',
                'image'          => $image ? esc_url( $image ) : '',
                'caption_lines'  => ashbpg_get_caption_lines( $post_id ),
                'grid_subtitle'  => 'artist' === $variant ? ashbpg_get_artist_grid_subtitle( $post_id ) : '',
                'tag_ids'        => $tag_ids,
            );
        }
        wp_reset_postdata();
    }

    $filter_terms = array();
    if ( $show_filters && ! empty( $items ) ) {
        $item_ids     = wp_list_pluck( $items, 'id' );
        $filter_terms = get_terms(
            array(
                'taxonomy'   => $filter_taxonomy,
                'hide_empty' => true,
                'object_ids' => array_map( 'intval', $item_ids ),
            )
        );
        if ( is_wp_error( $filter_terms ) ) {
            $filter_terms = array();
        }
        // A Collection bar with a single Collection would only offer "All".
        // Tag bars keep their 1.1 behavior.
        if ( 'ashbpg_collection' === $filter_taxonomy && count( $filter_terms ) < 2 ) {
            $filter_terms = array();
        }
    }

    ob_start();
    ?>
    <section
        class="ashbpg-ui ashbpg-container ashbpg-container--<?php echo esc_attr( $variant ); ?> ashbpg-container--<?php echo esc_attr( $style['layout'] ); ?><?php echo $show_filters ? '' : ' ashbpg-container--filters-hidden'; ?><?php echo $style['class'] ? ' ' . esc_attr( $style['class'] ) : ''; ?>"
        data-ashbpg-instance="<?php echo esc_attr( $instance_id ); ?>"
        data-ashbpg-look="<?php echo esc_attr( $style['look'] ); ?>"
        data-ashbpg-theme="<?php echo esc_attr( $style['theme'] ); ?>"
        <?php if ( $style['corners'] ) : ?>data-ashbpg-corners="<?php echo esc_attr( $style['corners'] ); ?>"<?php endif; ?>
        <?php if ( $style['shadow'] ) : ?>data-ashbpg-shadow="<?php echo esc_attr( $style['shadow'] ); ?>"<?php endif; ?>
        <?php if ( $style['font'] ) : ?>data-ashbpg-font="<?php echo esc_attr( $style['font'] ); ?>"<?php endif; ?>
        style="<?php echo esc_attr( '--ashbpg-accent:' . $style['accent'] . ';--ashbpg-accent-ink:' . $style['accent_ink'] . ';--ashbpg-cols:' . $style['columns'] ); ?>"
        aria-label="<?php esc_attr_e( 'Portfolio projects', 'ashbi-portfolio-grid' ); ?>"
    >
        <?php if ( $heading ) : ?>
            <h2 class="ashbpg-page-title"><?php echo esc_html( $heading ); ?></h2>
        <?php endif; ?>
        <?php if ( $show_filters && ! empty( $filter_terms ) ) : ?>
            <nav class="ashbpg-filters ashbpg-pills" aria-label="<?php esc_attr_e( 'Filter portfolio projects', 'ashbi-portfolio-grid' ); ?>">
                <button class="ashbpg-filter-btn ashbpg-pill ashbpg-active" type="button" data-filter="all" aria-pressed="true">
                    <?php esc_html_e( 'All', 'ashbi-portfolio-grid' ); ?>
                </button>
                <?php foreach ( $filter_terms as $term ) : ?>
                    <button class="ashbpg-filter-btn ashbpg-pill" type="button" data-filter="<?php echo esc_attr( (string) (int) $term->term_id ); ?>" aria-pressed="false">
                        <?php echo esc_html( $term->name ); ?>
                    </button>
                <?php endforeach; ?>
                <?php /* translators: %d: number of projects the selected filter shows. */ ?>
                <p class="ashbpg-filter-status ashbpg-sr-only" role="status" data-template="<?php esc_attr_e( 'Projects shown: %d', 'ashbi-portfolio-grid' ); ?>"></p>
            </nav>
        <?php endif; ?>

        <div class="ashbpg-grid ashbpg-layout-<?php echo esc_attr( $style['layout'] ); ?>">
            <?php if ( ! empty( $items ) ) : ?>
                <?php foreach ( $items as $item ) :
                    $caption       = implode( "\n", $item['caption_lines'] );
                    $aria_label    = $item['main_video']
                        /* translators: %s: project title. */
                        ? sprintf( __( 'View %s project video', 'ashbi-portfolio-grid' ), $item['title'] )
                        /* translators: %s: project title. */
                        : sprintf( __( 'View %s project', 'ashbi-portfolio-grid' ), $item['title'] );
                    /* translators: %s: project title. */
                    $video_label   = sprintf( __( '%s project video', 'ashbi-portfolio-grid' ), $item['title'] );
                    ?>
                    <button
                        class="ashbpg-item"
                        type="button"
                        data-tags="<?php echo esc_attr( implode( ' ', $item['tag_ids'] ) ); ?>"
                        data-video="<?php echo esc_url( $item['main_video'] ); ?>"
                        <?php if ( $item['image'] ) : ?>
                            data-image="<?php echo esc_url( $item['image'] ); ?>"
                        <?php endif; ?>
                        data-caption="<?php echo esc_attr( $caption ); ?>"
                        data-title="<?php echo esc_attr( $item['title'] ); ?>"
                        data-video-label="<?php echo esc_attr( $video_label ); ?>"
                        data-modal="<?php echo esc_attr( $modal_id ); ?>"
                        aria-label="<?php echo esc_attr( $aria_label ); ?>"
                    >
                        <span class="ashbpg-item-inner">
                            <span class="ashbpg-media">
                                <?php if ( $item['thumbnail'] ) : ?>
                                    <img src="<?php echo esc_url( $item['thumbnail'] ); ?>" alt="" class="ashbpg-thumb" loading="lazy" decoding="async">
                                <?php endif; ?>
                            </span>
                            <span class="ashbpg-info">
                                <span class="ashbpg-title"><?php echo esc_html( $item['title'] ); ?></span>
                                <?php if ( 'artist' === $variant && $item['grid_subtitle'] ) : ?>
                                    <span class="ashbpg-agency ashbpg-muted"><?php echo esc_html( $item['grid_subtitle'] ); ?></span>
                                <?php elseif ( $item['agency'] ) : ?>
                                    <span class="ashbpg-agency ashbpg-muted"><?php echo esc_html( $item['agency'] ); ?></span>
                                <?php endif; ?>
                            </span>
                        </span>
                    </button>
                <?php endforeach; ?>
            <?php else : ?>
                <p class="ashbpg-empty"><?php esc_html_e( 'No work items found.', 'ashbi-portfolio-grid' ); ?></p>
            <?php endif; ?>
        </div>

        <dialog class="ashbpg-modal" id="<?php echo esc_attr( $modal_id ); ?>" data-default-title="<?php esc_attr_e( 'Portfolio project', 'ashbi-portfolio-grid' ); ?>" aria-labelledby="<?php echo esc_attr( $modal_title_id ); ?>" aria-describedby="<?php echo esc_attr( $modal_caption_id ); ?>">
            <div class="ashbpg-modal-overlay" data-ashbpg-dismiss="true"></div>
            <div class="ashbpg-modal-content">
                <button class="ashbpg-modal-close" type="button" aria-label="<?php esc_attr_e( 'Close project', 'ashbi-portfolio-grid' ); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
                <h2 class="ashbpg-modal-title" id="<?php echo esc_attr( $modal_title_id ); ?>"><?php esc_html_e( 'Portfolio project', 'ashbi-portfolio-grid' ); ?></h2>
                <div class="ashbpg-video-container"></div>
                <div class="ashbpg-modal-caption" id="<?php echo esc_attr( $modal_caption_id ); ?>"></div>
            </div>
        </dialog>
    </section>
    <?php

    return ob_get_clean();
}

/**
 * Build plain-text caption lines from structured credits or the legacy field.
 * The browser turns these lines into DOM nodes with textContent, so credits
 * cannot become executable markup through a post meta value.
 */
function ashbpg_get_caption_lines( $post_id ) {
    $credit_fields = array(
        'ashbpg_client'            => __( 'Client', 'ashbi-portfolio-grid' ),
        'ashbpg_agency'            => __( 'Agency', 'ashbi-portfolio-grid' ),
        'ashbpg_director'          => __( 'Director', 'ashbi-portfolio-grid' ),
        'ashbpg_editor'            => __( 'Editor', 'ashbi-portfolio-grid' ),
        'ashbpg_production_credit' => __( 'Production', 'ashbi-portfolio-grid' ),
    );
    /* translators: 1: credit label such as "Director", 2: the credited name. */
    $credit_format = __( '%1$s: %2$s', 'ashbi-portfolio-grid' );

    $lines = array();
    foreach ( $credit_fields as $meta_name => $label ) {
        $value = get_post_meta( $post_id, $meta_name, true );
        if ( ! is_scalar( $value ) ) {
            continue;
        }
        $value = trim( wp_strip_all_tags( (string) $value ) );
        if ( $value ) {
            $lines[] = sprintf( $credit_format, $label, $value );
        }
    }

    if ( ! empty( $lines ) ) {
        return $lines;
    }

    // Legacy fallback: parse credit lines such as "Client: Example" from the
    // pre-1.0 text field (moved to `ashbpg_legacy_credits` on upgrade).
    $caption_raw       = wp_kses_post( (string) get_post_meta( $post_id, 'ashbpg_legacy_credits', true ) );
    $caption_processed = str_replace( '\\n', "\n", $caption_raw );
    $caption_lines     = preg_split( '/<br\s*\/?>|\r\n|\n|\r/', $caption_processed );

    foreach ( $caption_lines as $line ) {
        $line_text = html_entity_decode( trim( wp_strip_all_tags( $line ) ), ENT_QUOTES, 'UTF-8' );
        if ( preg_match( '/^([^:]+):\s*(.+)$/u', $line_text, $matches ) ) {
            $lines[] = trim( $matches[1] ) . ': ' . trim( $matches[2], " \t\n\r\0\x0B\xA0" );
        } elseif ( $line_text ) {
            $lines[] = trim( $line_text );
        }
    }

    return $lines;
}

/**
 * Return a single confirmed subtitle for an artist project. Never invent a
 * placeholder credit when no agency or subtitle has been supplied.
 */
function ashbpg_get_artist_grid_subtitle( $post_id ) {
    $agency = get_post_meta( $post_id, 'ashbpg_agency', true );
    if ( ! is_scalar( $agency ) || ! trim( (string) $agency ) ) {
        $agency = get_post_meta( $post_id, 'ashbpg_subtitle', true );
    }

    if ( is_scalar( $agency ) ) {
        $agency = trim( wp_strip_all_tags( (string) $agency ) );
    } else {
        $agency = '';
    }

    return $agency;
}
