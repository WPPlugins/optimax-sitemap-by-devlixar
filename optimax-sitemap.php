<?php
/**
 * Plugin Name:       Optimax Sitemap by Devlixar
 * Plugin URI:        https://optimax.devlixar.com/developers
 * Description:       Crawls your site with Optimax (JavaScript pages included), saves a complete XML sitemap at /sitemap.xml and keeps it up to date on a schedule. Applies Optimax content plans: SEO titles and descriptions, and drafts for new pages.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Devlixar
 * Author URI:        https://devlixar.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       optimax-sitemap-by-devlixar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPTIMAX_SITEMAP_VERSION', '1.1.0' );
define( 'OPTIMAX_SITEMAP_FILE', __FILE__ );
define( 'OPTIMAX_SITEMAP_DIR', plugin_dir_path( __FILE__ ) );

// The service address. Only changed for testing against a copy of Optimax.
if ( ! defined( 'OPTIMAX_API_BASE' ) ) {
	define( 'OPTIMAX_API_BASE', 'https://optimax.devlixar.com/api/v1' );
}
if ( ! defined( 'OPTIMAX_APP_URL' ) ) {
	define( 'OPTIMAX_APP_URL', 'https://optimax.devlixar.com' );
}

require_once OPTIMAX_SITEMAP_DIR . 'includes/class-optimax-client.php';
require_once OPTIMAX_SITEMAP_DIR . 'includes/class-optimax-sitemap.php';
require_once OPTIMAX_SITEMAP_DIR . 'includes/class-optimax-server.php';
require_once OPTIMAX_SITEMAP_DIR . 'includes/class-optimax-admin.php';
require_once OPTIMAX_SITEMAP_DIR . 'includes/class-optimax-content.php';

Optimax_Sitemap_Server::init();
Optimax_Sitemap::init();

// After other plugins load, so the SEO plugin in use is known.
add_action( 'plugins_loaded', array( 'Optimax_Sitemap_Content', 'init' ) );

if ( is_admin() ) {
	Optimax_Sitemap_Admin::init();
}

register_activation_hook( __FILE__, array( 'Optimax_Sitemap', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Optimax_Sitemap', 'deactivate' ) );
