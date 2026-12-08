<?php
/**
 * Made-up demo content for the WordPress.org screenshots (scripts/screenshots/capture.js).
 * Runs once inside a throwaway WordPress Playground site. Not part of the plugin ZIP.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
wp_set_current_user( (int) $admins[0] );
update_option( 'blogname', 'Northlight Studio' );
// Front-end shots show the site as a visitor sees it, without the toolbar.
update_user_meta( (int) $admins[0], 'show_admin_bar_front', 'false' );
update_option( 'blogdescription', 'Films, brands and music videos' );

$media = '/ashbpg-shots/media';

// Copy a demo file into uploads and return its attachment ID (no network).
$attach = static function ( $file, $parent = 0 ) {
	$tmp = wp_tempnam( basename( $file ) );
	copy( $file, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $file ), 'tmp_name' => $tmp ), $parent );
	return is_wp_error( $id ) ? 0 : (int) $id;
};

$video_url = '';
if ( file_exists( $media . '/reel.mp4' ) ) {
	$video_url = (string) wp_get_attachment_url( $attach( $media . '/reel.mp4' ) );
}

$collections = array();
foreach ( array( 'Film', 'Brand', 'Music video' ) as $name ) {
	$term                 = wp_insert_term( $name, 'ashbpg_collection' );
	$collections[ $name ] = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
}
$artists = array();
foreach ( array( 'Mara Ellison', 'Theo Grant' ) as $name ) {
	$term             = wp_insert_term( $name, 'ashbpg_artist' );
	$artists[ $name ] = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
}

$projects = array(
	array( 'Low Tide', 'Short film', 'Film', 'Mara Ellison', 'Harbor Pictures', 'Field & Co.' ),
	array( 'Signal Fire', 'Brand campaign', 'Brand', 'Theo Grant', 'Kestrel Outdoors', 'Field & Co.' ),
	array( 'Glass Rooms', 'Music video', 'Music video', 'Mara Ellison', 'Paper Moons', 'Lumen Records' ),
	array( 'North Line', 'Documentary', 'Film', 'Theo Grant', 'Coastline Trust', 'Open Door' ),
	array( 'Afterglow', 'Music video', 'Music video', 'Theo Grant', 'Vela', 'Lumen Records' ),
	array( 'First Light', 'Brand film', 'Brand', 'Mara Ellison', 'Dawn Coffee', 'Field & Co.' ),
	array( 'Undertow', 'Short film', 'Film', 'Theo Grant', 'Harbor Pictures', 'Open Door' ),
	array( 'Paper Kites', 'Campaign', 'Brand', 'Mara Ellison', 'Kite Bikes', 'Field & Co.' ),
);
foreach ( $projects as $i => $p ) {
	list( $title, $subtitle, $collection, $artist, $client, $agency ) = $p;
	$id = wp_insert_post(
		array(
			'post_type'   => 'ashbpg_project',
			'post_status' => 'publish',
			'post_title'  => $title,
			// The grid shows the highest order first; keep the list order.
			'menu_order'  => count( $projects ) - $i,
		)
	);
	update_post_meta( $id, 'ashbpg_subtitle', $subtitle );
	update_post_meta( $id, 'ashbpg_client', $client );
	update_post_meta( $id, 'ashbpg_agency', $agency );
	update_post_meta( $id, 'ashbpg_director', $artist );
	update_post_meta( $id, 'ashbpg_editor', 'Sam Okafor' );
	update_post_meta( $id, 'ashbpg_production_credit', 'Northlight Studio' );
	if ( $video_url ) {
		update_post_meta( $id, 'ashbpg_video_link', $video_url );
	}
	wp_set_object_terms( $id, array( $collections[ $collection ] ), 'ashbpg_collection' );
	wp_set_object_terms( $id, array( $artists[ $artist ] ), 'ashbpg_artist' );
	$image = sprintf( '%s/project-%d.jpg', $media, $i + 1 );
	if ( file_exists( $image ) ) {
		set_post_thumbnail( $id, $attach( $image, $id ) );
	}
}

$pages = array(
	'work' => array( 'Work', '<!-- wp:shortcode -->[ashbi_portfolio look="minimal" columns="3" filters="show" filter_by="collection"]<!-- /wp:shortcode -->' ),
	'showcase' => array( 'Showcase', '<!-- wp:group {"align":"full","style":{"color":{"background":"#0d0f14"},"spacing":{"padding":{"top":"48px","bottom":"48px","left":"32px","right":"32px"}}},"layout":{"type":"constrained","contentSize":"1200px"}} --><div class="wp-block-group alignfull has-background" style="background-color:#0d0f14;padding-top:48px;padding-right:32px;padding-bottom:48px;padding-left:32px"><!-- wp:shortcode -->[ashbi_portfolio layout="bento" look="glass" theme="dark" filters="show" filter_by="collection"]<!-- /wp:shortcode --></div><!-- /wp:group -->' ),
);
foreach ( $pages as $slug => $page ) {
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $page[0], 'post_content' => $page[1] ) );
}
