<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * The plugin keeps no options, transients or scheduled jobs of its own, so
 * there is nothing of its own to remove. Projects, their credits, Collections
 * and Artists are the site's content and stay in place.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
