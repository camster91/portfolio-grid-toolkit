<?php
/**
 * The Portfolio block. It renders through the same code as the shortcode, so
 * a block and a shortcode with the same settings look the same.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'init', 'ashbpg_register_block' );
function ashbpg_register_block() {
    wp_register_script(
        'ashbpg-block-editor',
        ASHBPG_URL . 'assets/js/block.js',
        array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render', 'wp-core-data', 'wp-data' ),
        ASHBPG_VERSION,
        true
    );
    wp_set_script_translations( 'ashbpg-block-editor', 'ashbi-portfolio-grid' );
    // The shared kit list, as [ value, label, hint ] rows.
    wp_add_inline_script(
        'ashbpg-block-editor',
        'window.ashbpgKitOptions = ' . wp_json_encode( array( 'looks' => ashbpg_kit_options( 'looks' ), 'corners' => ashbpg_kit_options( 'corners' ), 'shadows' => ashbpg_kit_options( 'shadows' ), 'fonts' => ashbpg_kit_options( 'fonts' ) ) ) . ';',
        'before'
    );
    register_block_type(
        ASHBPG_PATH . 'blocks/portfolio',
        array( 'render_callback' => 'ashbpg_render_block' )
    );
}

/**
 * Block attributes as shortcode attributes. Only known keys pass; the
 * shortcode cleans each value again before use.
 *
 * @param mixed $attributes Block attributes.
 * @return array<string,string>
 */
function ashbpg_block_atts( $attributes ) {
    $attributes = is_array( $attributes ) ? $attributes : array();
    $text       = function ( $key, $fallback ) use ( $attributes ) {
        return isset( $attributes[ $key ] ) && is_scalar( $attributes[ $key ] ) ? trim( (string) $attributes[ $key ] ) : $fallback;
    };

    $atts = array(
        'layout'    => $text( 'layout', 'grid' ),
        'columns'   => (string) max( 1, min( 6, (int) $text( 'columns', '3' ) ) ),
        'look'      => $text( 'look', 'minimal' ),
        'theme'     => $text( 'theme', 'light' ),
        'filters'   => array_key_exists( 'filters', $attributes ) && ! $attributes['filters'] ? 'hide' : 'show',
        'filter_by' => 'tag' === $text( 'filterBy', 'collection' ) ? 'tag' : 'collection',
    );
    foreach ( array( 'collection', 'artist', 'accent', 'heading', 'corners', 'shadow', 'font' ) as $key ) {
        $value = $text( $key, '' );
        if ( '' !== $value ) {
            $atts[ $key ] = $value;
        }
    }
    $limit = (int) $text( 'limit', '0' );
    if ( $limit > 0 ) {
        $atts['limit'] = (string) min( 100, $limit );
    }
    return $atts;
}

/**
 * Render callback for ashbpg/portfolio.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function ashbpg_render_block( $attributes ) {
    // The wrapper carries block supports (alignment, extra CSS class).
    return sprintf(
        '<div %1$s>%2$s</div>',
        get_block_wrapper_attributes(),
        ashbpg_work_shortcode( ashbpg_block_atts( $attributes ) )
    );
}
