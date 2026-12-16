<?php
/**
 * Plugin Name:       FX Trading Today Core
 * Description:       Broker reviews, test evidence, country data, blocks and demo import for the FX Trading Today theme. Content and data live here so they survive a theme change.
 * Version:           1.5.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            FX Trading Today
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fxt-core
 * Domain Path:       /languages
 *
 * @package FXT\Core
 */

defined( 'ABSPATH' ) || exit;

define( 'FXT_CORE_VERSION', '1.5.2' );
define( 'FXT_CORE_FILE', __FILE__ );
define( 'FXT_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'FXT_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once FXT_CORE_DIR . 'includes/schema.php';
require_once FXT_CORE_DIR . 'includes/class-fields.php';
require_once FXT_CORE_DIR . 'includes/class-block-templates.php';
require_once FXT_CORE_DIR . 'includes/class-content-types.php';
require_once FXT_CORE_DIR . 'includes/class-repository.php';
require_once FXT_CORE_DIR . 'includes/class-accounts.php';
require_once FXT_CORE_DIR . 'includes/class-countries.php';
require_once FXT_CORE_DIR . 'includes/functions.php';
require_once FXT_CORE_DIR . 'includes/class-blocks.php';
require_once FXT_CORE_DIR . 'includes/class-assets.php';
require_once FXT_CORE_DIR . 'includes/class-rest.php';
require_once FXT_CORE_DIR . 'includes/class-seo.php';
require_once FXT_CORE_DIR . 'includes/class-markdown.php';
require_once FXT_CORE_DIR . 'includes/class-markdown-import.php';
require_once FXT_CORE_DIR . 'includes/class-admin.php';
require_once FXT_CORE_DIR . 'includes/class-importer.php';
require_once FXT_CORE_DIR . 'includes/class-sync.php';
require_once FXT_CORE_DIR . 'includes/class-sitemap.php';
require_once FXT_CORE_DIR . 'includes/class-broker-posts.php';
require_once FXT_CORE_DIR . 'includes/class-country-content.php';

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'fxt-core', false, dirname( plugin_basename( FXT_CORE_FILE ) ) . '/languages' );

		FXT\Core\Content_Types::init();
		FXT\Core\Repository::init();
		FXT\Core\Countries::init();
		FXT\Core\Blocks::init();
		FXT\Core\Assets::init();
		FXT\Core\Rest::init();
		FXT\Core\Seo::init();
		FXT\Core\Markdown_Import::init();
		FXT\Core\Importer::init();
		FXT\Core\Sync::init();
		FXT\Core\Sitemap::init();
		FXT\Core\Broker_Posts::init();
		FXT\Core\Country_Content::init();
		if ( is_admin() ) {
			FXT\Core\Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once FXT_CORE_DIR . 'includes/class-cli.php';
			WP_CLI::add_command( 'fxt demo', 'FXT\Core\CLI' );
		}
	}
);

/*
 * One-time data updates after a plugin update (only values still equal to an
 * old default change; anything an administrator wrote stays).
 */
add_action(
	'init',
	static function () {
		$done = (string) get_option( 'fxt_core_db_version', '' );
		if ( version_compare( $done, FXT_CORE_VERSION, '>=' ) ) {
			return;
		}
		if ( version_compare( $done, '1.5.0', '<' ) ) {
			$settings = get_option( FXT\Core\Repository::SETTINGS );
			if ( is_array( $settings ) && isset( $settings['country_context']['none_message'] )
				&& 'Select your country to check if this broker accepts residents from your location.' === $settings['country_context']['none_message'] ) {
				// 1.5.0: new default prompt wording.
				$settings['country_context']['none_message'] = FXT\Core\Schema::default_country_context()['none_message'];
				update_option( FXT\Core\Repository::SETTINGS, $settings );
			}
		}
		// 1.5.1: "How to read this comparison" becomes ordinary blocks in the
		// page content (it was a reference to a theme pattern, edited only in
		// the theme file). Same blocks, same styling; a revision keeps the old
		// version. Retried on a later request while the theme pattern is not
		// available (theme not active).
		if ( ! FXT\Core\Importer::expand_pattern_references( 'fx-trading-today/compare-read-guide' ) ) {
			return;
		}
		update_option( 'fxt_core_db_version', FXT_CORE_VERSION, true );
	},
	30
);

register_activation_hook(
	__FILE__,
	static function () {
		FXT\Core\Content_Types::register_post_types();
		FXT\Core\Content_Types::register_broker_posts();
		FXT\Core\Content_Types::register_taxonomies();
		FXT\Core\Countries::sync();
		flush_rewrite_rules();
	}
);

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
