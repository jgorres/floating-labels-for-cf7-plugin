<?php
/**
 * Plugin Name:       Floating Labels for CF7
 * Plugin URI:        https://github.com/jgorres/floating-labels-for-cf7-plugin
 * Description:       Turns placeholders and labels of Contact Form 7 fields into floating labels. Pure CSS, no JavaScript.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  contact-form-7
 * Author:            Jörn Gorres
 * Author URI:        https://joern.gorres.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       floating-labels-for-cf7
 * Domain Path:       /languages
 *
 * @package Floating_Labels_For_CF7
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin constants.
 *
 * JGOR_FLCF7_VERSION must be kept in sync with the "Version" header above on
 * every release; build.sh refuses to package the plugin otherwise.
 */
define( 'JGOR_FLCF7_VERSION', '1.1.0' );
define( 'JGOR_FLCF7_MIN_PHP', '8.1' );
define( 'JGOR_FLCF7_FILE', __FILE__ );
define( 'JGOR_FLCF7_PATH', plugin_dir_path( __FILE__ ) );
define( 'JGOR_FLCF7_URL', plugin_dir_url( __FILE__ ) );

/**
 * Includes the class files from includes/.
 *
 * Every file holds exactly one class and covers one module of the concept.
 * The file_exists() check keeps a partial deployment from fataling the site
 * and lets the bootstrap start only the modules that are present.
 *
 * @return void
 */
function jgor_flcf7_includes() {
	$files = array(
		'class-jgor-flcf7-settings.php',
		'class-jgor-flcf7-markup.php',
		'class-jgor-flcf7-assets.php',
		'class-jgor-flcf7-admin.php',
		'class-jgor-flcf7-editor.php',
		'class-jgor-flcf7-placement-design.php',
		'class-jgor-flcf7-samples.php',
		'class-jgor-flcf7-form-panel.php',
		'class-jgor-flcf7-review-notice.php',
		'class-jgor-flcf7-plugin.php',
	);

	foreach ( $files as $file ) {
		$path = JGOR_FLCF7_PATH . 'includes/' . $file;
		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
}
jgor_flcf7_includes();

/**
 * Tells the review notice whether the plugin is in use.
 *
 * The plugin does nothing without Contact Form 7, so it does not ask for a
 * review while Contact Form 7 is missing or inactive. The notice calls this
 * on "admin_notices", long after all plugins are loaded; the check is a
 * class lookup and costs no database query.
 *
 * @return bool True when Contact Form 7 is active.
 */
function jgor_flcf7_is_in_use(): bool {
	return class_exists( 'WPCF7_ContactForm' );
}

/*
 * Review notice (shared module): asks administrators for a review on
 * WordPress.org once the plugin has been active for 14 days. Shown on the
 * dashboard, the plugin list and the plugin's own settings screen only.
 *
 * The 'screens' argument stays empty on purpose: the settings screen lives
 * below the menu of Contact Form 7, and WordPress builds its screen ID from
 * the translated title of that menu ("contact_page_…" in English,
 * "formulare_page_…" in German). JGOR_FLCF7_Admin adds the real ID at run
 * time through the filter jgor_flcf7_review_notice_screens.
 */
if ( class_exists( 'JGOR_FLCF7_Review_Notice' ) ) {
	JGOR_FLCF7_Review_Notice::init(
		array(
			'name'      => 'Floating Labels for CF7',
			'screens'   => array(),
			'is_in_use' => 'jgor_flcf7_is_in_use',
		)
	);
}

/**
 * Starts the plugin once all plugins are loaded.
 *
 * Contact Form 7 loads its classes while its main file is included, so on
 * "plugins_loaded" the check for WPCF7_ContactForm is reliable regardless of
 * the plugin order. Priority 20 runs after Contact Form 7's own hook on
 * priority 10.
 *
 * @return void
 */
function jgor_flcf7_boot() {
	if ( class_exists( 'JGOR_FLCF7_Plugin' ) ) {
		JGOR_FLCF7_Plugin::instance()->init();
	}
}
add_action( 'plugins_loaded', 'jgor_flcf7_boot', 20 );

/**
 * Runs on plugin activation.
 *
 * WordPress already honours the "Requires PHP" header, the explicit check is a
 * second layer for installations that bypass the plugin screen (WP-CLI, code).
 * The dependency on Contact Form 7 is enforced by the "Requires Plugins"
 * header; without it the plugin shows an admin notice (see the bootstrap).
 *
 * @return void
 */
function jgor_flcf7_activate() {
	if ( version_compare( PHP_VERSION, JGOR_FLCF7_MIN_PHP, '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: required PHP version */
					__( 'This plugin requires PHP %s or newer.', 'floating-labels-for-cf7' ),
					JGOR_FLCF7_MIN_PHP
				)
			),
			esc_html__( 'Plugin activation stopped', 'floating-labels-for-cf7' ),
			array( 'back_link' => true )
		);
	}

	if ( class_exists( 'JGOR_FLCF7_Settings' ) ) {
		JGOR_FLCF7_Settings::instance()->ensure_option();
	}

	// Asks once, on the next admin screen, whether to create the sample page.
	if ( class_exists( 'JGOR_FLCF7_Samples' ) ) {
		set_transient( JGOR_FLCF7_Samples::TRANSIENT, 1, HOUR_IN_SECONDS );
	}

	// Starts the waiting period of the review notice; never overwrites an
	// existing date, so deactivating and reactivating does not reset it.
	if ( class_exists( 'JGOR_FLCF7_Review_Notice' ) ) {
		JGOR_FLCF7_Review_Notice::activate();
	}
}
register_activation_hook( __FILE__, 'jgor_flcf7_activate' );
