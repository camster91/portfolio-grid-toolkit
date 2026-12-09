<?php
/**
 * Ashbi UI kit: the shared list of looks and corner options (1.1.0).
 *
 * Built for one plugin by kit/build.js: "ashbpg" is the plugin's prefix and
 * "ashbi-portfolio-grid" its text domain, so the labels translate with the plugin and
 * two Ashbi plugins on one site never share these functions.
 *
 * Every setting, block, widget, shortcode and Studio reads this list. To add
 * a look, add it here and in front.css, then rebuild every plugin's kit.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'ASHBI_KIT_TEST' ) ) {
	exit;
}

if ( ! function_exists( 'ashbpg_kit_looks' ) ) {
	/**
	 * Every look, in display order.
	 *
	 * @return array<string, array{label: string, hint: string}>
	 */
	function ashbpg_kit_looks() {
		return array(
			'minimal'   => array( 'label' => __( 'Minimal', 'ashbi-portfolio-grid' ), 'hint' => __( 'Hairlines, no shadow', 'ashbi-portfolio-grid' ) ),
			'editorial' => array( 'label' => __( 'Editorial', 'ashbi-portfolio-grid' ), 'hint' => __( 'Big type, rules', 'ashbi-portfolio-grid' ) ),
			'bold'      => array( 'label' => __( 'Bold', 'ashbi-portfolio-grid' ), 'hint' => __( 'Accent cards', 'ashbi-portfolio-grid' ) ),
			'glass'     => array( 'label' => __( 'Glass', 'ashbi-portfolio-grid' ), 'hint' => __( 'Soft, layered', 'ashbi-portfolio-grid' ) ),
			'glow'      => array( 'label' => __( 'Glow', 'ashbi-portfolio-grid' ), 'hint' => __( 'Deep surfaces, soft light', 'ashbi-portfolio-grid' ) ),
			'brutal'    => array( 'label' => __( 'Brutal', 'ashbi-portfolio-grid' ), 'hint' => __( 'Thick lines, hard shadow', 'ashbi-portfolio-grid' ) ),
			'aura'      => array( 'label' => __( 'Aura', 'ashbi-portfolio-grid' ), 'hint' => __( 'Soft colour, round corners', 'ashbi-portfolio-grid' ) ),
		);
	}
}

if ( ! function_exists( 'ashbpg_kit_corners' ) ) {
	/**
	 * Corner options. The empty value keeps the look's own corners.
	 *
	 * @return array<string, string>
	 */
	function ashbpg_kit_corners() {
		return array(
			''      => __( 'Look default', 'ashbi-portfolio-grid' ),
			'sharp' => __( 'Sharp', 'ashbi-portfolio-grid' ),
			'soft'  => __( 'Soft', 'ashbi-portfolio-grid' ),
			'round' => __( 'Round', 'ashbi-portfolio-grid' ),
		);
	}
}

if ( ! function_exists( 'ashbpg_kit_sanitize_look' ) ) {
	/**
	 * A known look, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Returned for anything unknown (may be '').
	 * @return string
	 */
	function ashbpg_kit_sanitize_look( $value, $fallback = 'minimal' ) {
		return is_string( $value ) && '' !== $value && array_key_exists( $value, ashbpg_kit_looks() ) ? $value : $fallback;
	}
}

if ( ! function_exists( 'ashbpg_kit_sanitize_corners' ) ) {
	/**
	 * A known corner option, or '' (look default).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	function ashbpg_kit_sanitize_corners( $value ) {
		return is_string( $value ) && array_key_exists( $value, ashbpg_kit_corners() ) ? $value : '';
	}
}

if ( ! function_exists( 'ashbpg_kit_options' ) ) {
	/**
	 * The list as [ value, label, hint ] rows, for Studio, blocks and widgets.
	 *
	 * @param string $kind 'looks' or 'corners'.
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	function ashbpg_kit_options( $kind ) {
		$rows = array();
		if ( 'corners' === $kind ) {
			foreach ( ashbpg_kit_corners() as $value => $label ) {
				$rows[] = array( (string) $value, $label, '' );
			}
			return $rows;
		}
		foreach ( ashbpg_kit_looks() as $value => $look ) {
			$rows[] = array( $value, $look['label'], $look['hint'] );
		}
		return $rows;
	}
}
