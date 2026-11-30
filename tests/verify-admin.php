<?php
/**
 * Verifies module 4 (settings screen) without a browser. Prints one PASS/FAIL
 * line per check and exits with an error when a check fails.
 *
 * Usage, on a local test site only:
 *
 *   wp --path=/var/www/local-sites/floating-labels-for-cf7.gorres.local eval-file tests/verify-admin.php
 *
 * WP-CLI is not an admin request, so the script loads the admin includes the
 * Settings API needs, starts the module by hand and renders the page into a
 * buffer. Checks: menu placement (Contact Form 7 parent and the fallback),
 * registered sections and fields, the rendered form (names, nonce, defaults,
 * escaping), settings fixed through the filter jgor_flcf7_settings, the
 * capability check, the "Settings" action link, the contextual help tabs,
 * the design fields with the colour picker assets, and that the CSS snippet
 * matches the custom properties in assets/css/floating-labels.css.
 *
 * The checks assume the default settings: the script saves the stored
 * option, runs on the defaults and restores the saved option afterwards.
 *
 * @package Floating_Labels_For_CF7
 */

( defined( 'WP_CLI' ) && WP_CLI ) || exit;

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';

// eval-file runs this file inside a function scope: the counter lives in $GLOBALS.
$GLOBALS['jgor_flcf7_failed'] = 0;

/**
 * Records one check.
 *
 * @param string $label  Check description.
 * @param bool   $ok     Result.
 * @param string $detail Optional detail shown on failure.
 * @return void
 */
function jgor_flcf7_check( string $label, bool $ok, string $detail = '' ): void {
	global $jgor_flcf7_failed;

	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $detail && ! $ok ? ' -- ' . $detail : '' ) );

	if ( ! $ok ) {
		++$jgor_flcf7_failed;
	}
}

/**
 * Renders the settings page into a string.
 *
 * @param JGOR_FLCF7_Admin $admin Module instance.
 * @return string
 */
function jgor_flcf7_render_page( JGOR_FLCF7_Admin $admin ): string {
	ob_start();
	$admin->render_page();

	return (string) ob_get_clean();
}

/**
 * Returns the submenu entries registered under a parent slug.
 *
 * @param string $parent_slug Parent slug.
 * @return array<int, array<int, string>>
 */
function jgor_flcf7_submenu( string $parent_slug ): array {
	global $submenu;

	return isset( $submenu[ $parent_slug ] ) && is_array( $submenu[ $parent_slug ] ) ? $submenu[ $parent_slug ] : array();
}

$jgor_flcf7_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
);
if ( ! $jgor_flcf7_admins ) {
	WP_CLI::error( 'No administrator found on this site.' );
}
wp_set_current_user( (int) $jgor_flcf7_admins[0]->ID );

$jgor_flcf7_settings = JGOR_FLCF7_Settings::instance();

// Save the stored option and run on the defaults.
$jgor_flcf7_saved_option = get_option( 'jgor_flcf7_settings', false );
update_option( 'jgor_flcf7_settings', $jgor_flcf7_settings->defaults() );
$jgor_flcf7_settings->reset_cache();
$jgor_flcf7_admin   = new JGOR_FLCF7_Admin( $jgor_flcf7_settings );
$jgor_flcf7_samples = new JGOR_FLCF7_Samples();
$jgor_flcf7_samples->init();

/**
 * Pretends that a top-level menu is registered, as add_menu_page() would.
 *
 * @param string|null $slug Top-level slug, null for none.
 * @return void
 */
function jgor_flcf7_fake_parent( ?string $slug ): void {
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the check fakes the menu globals of an admin request on purpose.
	$GLOBALS['admin_page_hooks'] = null === $slug ? array() : array( $slug => 'contact' );
	$GLOBALS['_parent_pages']    = null === $slug ? array() : array( $slug => false );
	$GLOBALS['submenu']          = array();
	// phpcs:enable
}

// Menu: Contact Form 7 parent (6.2.3 slug), then the fallback under Settings.
jgor_flcf7_fake_parent( 'wpcf7-dashboard' );
$jgor_flcf7_admin->add_menu();
$jgor_flcf7_entries = jgor_flcf7_submenu( 'wpcf7-dashboard' );
jgor_flcf7_check( 'menu: submenu added under wpcf7-dashboard', 1 === count( $jgor_flcf7_entries ) && JGOR_FLCF7_Admin::PAGE_SLUG === $jgor_flcf7_entries[0][2] );
jgor_flcf7_check( 'menu: capability manage_options', isset( $jgor_flcf7_entries[0][1] ) && 'manage_options' === $jgor_flcf7_entries[0][1] );
jgor_flcf7_check( 'menu: page url points at the parent', str_contains( $jgor_flcf7_admin->page_url(), 'admin.php?page=' . JGOR_FLCF7_Admin::PAGE_SLUG ) );

jgor_flcf7_fake_parent( 'wpcf7' );
$jgor_flcf7_admin->add_menu();
jgor_flcf7_check( 'menu: older Contact Form 7 parent wpcf7 used when wpcf7-dashboard is missing', 1 === count( jgor_flcf7_submenu( 'wpcf7' ) ) );

jgor_flcf7_fake_parent( null );
$jgor_flcf7_admin->add_menu();
jgor_flcf7_check( 'menu: falls back to Settings without a Contact Form 7 menu', 1 === count( jgor_flcf7_submenu( 'options-general.php' ) ) );
jgor_flcf7_check( 'menu: page url under Settings', str_contains( $jgor_flcf7_admin->page_url(), 'options-general.php?page=' . JGOR_FLCF7_Admin::PAGE_SLUG ) );

// Back to the normal case for the remaining checks.
jgor_flcf7_fake_parent( 'wpcf7-dashboard' );
$jgor_flcf7_admin->add_menu();

// Contextual help: registered on the load hook of the page, three tabs and a sidebar.
$jgor_flcf7_hook   = get_plugin_page_hookname( JGOR_FLCF7_Admin::PAGE_SLUG, 'wpcf7-dashboard' );
$jgor_flcf7_hooked = has_action( 'load-' . $jgor_flcf7_hook, array( $jgor_flcf7_admin, 'add_help_tabs' ) );
jgor_flcf7_check( 'help: add_help_tabs() hooked to load-' . $jgor_flcf7_hook, false !== $jgor_flcf7_hooked );
set_current_screen( $jgor_flcf7_hook );
$jgor_flcf7_admin->add_help_tabs();
$jgor_flcf7_screen = get_current_screen();
$jgor_flcf7_tabs   = $jgor_flcf7_screen instanceof WP_Screen ? $jgor_flcf7_screen->get_help_tabs() : array();
jgor_flcf7_check( 'help: three tabs', 3 === count( $jgor_flcf7_tabs ) && array( 'jgor-flcf7-help-overview', 'jgor-flcf7-help-controls', 'jgor-flcf7-help-design' ) === array_keys( $jgor_flcf7_tabs ), implode( ', ', array_keys( $jgor_flcf7_tabs ) ) );
jgor_flcf7_check( 'help: controls tab carries the escaped examples', isset( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'] ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor_nofloat placeholder &quot;Your name&quot;]' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor_floating_labels_types: text email textarea' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor-flcf7-style-minimal' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor-flcf7-effect-sweep' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor_floating_labels_effect: glow' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor_floating_labels: text' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'jgor-flcf7-mode-text' ) );
jgor_flcf7_check( 'help: controls tab and screen name the tab "Floating labels" of the form editor', isset( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'] ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-controls']['content'], 'Open the tab &quot;Floating labels&quot; in the editor of the form' ) );
jgor_flcf7_check( 'help: design tab carries the css snippet', isset( $jgor_flcf7_tabs['jgor-flcf7-help-design']['content'] ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-design']['content'], '--jgor-flcf7-duration: 0.15s;' ) );

// Colour picker assets: only on the hook of the page.
$jgor_flcf7_admin->enqueue_assets( 'edit.php' );
jgor_flcf7_check( 'assets: nothing enqueued on other admin pages', ! wp_script_is( JGOR_FLCF7_Admin::SCRIPT_HANDLE, 'enqueued' ) && ! wp_style_is( JGOR_FLCF7_Admin::SCRIPT_HANDLE, 'enqueued' ) && ! wp_style_is( 'wp-color-picker', 'enqueued' ) );
$jgor_flcf7_admin->enqueue_assets( $jgor_flcf7_hook );
$jgor_flcf7_admin_script = wp_scripts()->registered[ JGOR_FLCF7_Admin::SCRIPT_HANDLE ] ?? null;
$jgor_flcf7_admin_style  = wp_styles()->registered[ JGOR_FLCF7_Admin::SCRIPT_HANDLE ] ?? null;
jgor_flcf7_check( 'assets: colour picker style and screen script enqueued on the page', wp_style_is( 'wp-color-picker', 'enqueued' ) && wp_script_is( JGOR_FLCF7_Admin::SCRIPT_HANDLE, 'enqueued' ) && $jgor_flcf7_admin_script instanceof _WP_Dependency && array( 'wp-color-picker' ) === $jgor_flcf7_admin_script->deps && JGOR_FLCF7_Plugin::asset_version( 'assets/js/admin.js' ) === $jgor_flcf7_admin_script->ver && 1 === (int) wp_scripts()->get_data( JGOR_FLCF7_Admin::SCRIPT_HANDLE, 'group' ) );
jgor_flcf7_check( 'assets: screen stylesheet enqueued after the colour picker, plugin version', wp_style_is( JGOR_FLCF7_Admin::SCRIPT_HANDLE, 'enqueued' ) && $jgor_flcf7_admin_style instanceof _WP_Dependency && is_string( $jgor_flcf7_admin_style->src ) && str_ends_with( $jgor_flcf7_admin_style->src, '/assets/css/admin.css' ) && array( 'wp-color-picker' ) === $jgor_flcf7_admin_style->deps && JGOR_FLCF7_Plugin::asset_version( 'assets/css/admin.css' ) === $jgor_flcf7_admin_style->ver );
jgor_flcf7_check( 'assets: asset_version() appends the file time to the plugin version, falls back to the version for unknown files', (bool) preg_match( '/^' . preg_quote( JGOR_FLCF7_VERSION, '/' ) . '\.\d{9,}$/', JGOR_FLCF7_Plugin::asset_version( 'assets/css/floating-labels.css' ) ) && JGOR_FLCF7_VERSION === JGOR_FLCF7_Plugin::asset_version( 'assets/css/missing.css' ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file, no URL.
jgor_flcf7_check( 'assets: screen script file exists and calls wpColorPicker', file_exists( JGOR_FLCF7_PATH . 'assets/js/admin.js' ) && str_contains( (string) file_get_contents( JGOR_FLCF7_PATH . 'assets/js/admin.js' ), '.wpColorPicker()' ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file, no URL.
$jgor_flcf7_admin_css = file_exists( JGOR_FLCF7_PATH . 'assets/css/admin.css' ) ? (string) file_get_contents( JGOR_FLCF7_PATH . 'assets/css/admin.css' ) : '';
jgor_flcf7_check( 'assets: screen stylesheet lays the column groups out as a grid of 16em columns, three at most', str_contains( $jgor_flcf7_admin_css, '.' . JGOR_FLCF7_Admin::COLUMNS_CLASS . ' {' ) && str_contains( $jgor_flcf7_admin_css, 'grid-template-columns: repeat(auto-fill, 16em);' ) && str_contains( $jgor_flcf7_admin_css, 'max-width: 51em;' ) && str_contains( $jgor_flcf7_admin_css, '.' . JGOR_FLCF7_Admin::COLUMNS_CLASS . '.' . JGOR_FLCF7_Admin::COLUMNS_FOUR_CLASS . ' {' ) && str_contains( $jgor_flcf7_admin_css, 'max-width: 68.5em;' ) );
jgor_flcf7_check( 'help: overview tab mentions the conditional loading of the stylesheet', isset( $jgor_flcf7_tabs['jgor-flcf7-help-overview']['content'] ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-overview']['content'], 'Tick &quot;Only on pages with a form&quot; under &quot;Stylesheet&quot;' ) );
jgor_flcf7_check( 'help: overview tab escapes <label> and mentions the text option', isset( $jgor_flcf7_tabs['jgor-flcf7-help-overview']['content'] ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-overview']['content'], 'a &lt;label&gt; that encloses' ) && str_contains( $jgor_flcf7_tabs['jgor-flcf7-help-overview']['content'], 'With the option &quot;Text before the field&quot;' ) );
jgor_flcf7_check( 'help: sidebar links to the plugin page and the Contact Form 7 docs', $jgor_flcf7_screen instanceof WP_Screen && str_contains( $jgor_flcf7_screen->get_help_sidebar(), 'https://github.com/jgorres/floating-labels-for-cf7-plugin' ) && str_contains( $jgor_flcf7_screen->get_help_sidebar(), 'https://contactform7.com/additional-settings/' ) );

// Sections and fields.
$jgor_flcf7_admin->register_fields();
$jgor_flcf7_sections = isset( $GLOBALS['wp_settings_sections'][ JGOR_FLCF7_Admin::PAGE_SLUG ] ) ? $GLOBALS['wp_settings_sections'][ JGOR_FLCF7_Admin::PAGE_SLUG ] : array();
$jgor_flcf7_fields   = isset( $GLOBALS['wp_settings_fields'][ JGOR_FLCF7_Admin::PAGE_SLUG ] ) ? $GLOBALS['wp_settings_fields'][ JGOR_FLCF7_Admin::PAGE_SLUG ] : array();
jgor_flcf7_check( 'fields: 5 sections registered', 5 === count( $jgor_flcf7_sections ), (string) count( $jgor_flcf7_sections ) );
$jgor_flcf7_field_ids = array();
foreach ( $jgor_flcf7_fields as $jgor_flcf7_section_fields ) {
	$jgor_flcf7_field_ids = array_merge( $jgor_flcf7_field_ids, array_keys( $jgor_flcf7_section_fields ) );
}
sort( $jgor_flcf7_field_ids );
jgor_flcf7_check(
	'fields: one field per setting key (14 rows) plus the five design rows',
	array( 'jgor_flcf7_design_colors', 'jgor_flcf7_design_effect', 'jgor_flcf7_design_motion', 'jgor_flcf7_design_sizes', 'jgor_flcf7_design_snippet', 'jgor_flcf7_effect', 'jgor_flcf7_load_css', 'jgor_flcf7_mode_label', 'jgor_flcf7_mode_placeholder', 'jgor_flcf7_mode_text', 'jgor_flcf7_required_marker', 'jgor_flcf7_style', 'jgor_flcf7_submit_error_text', 'jgor_flcf7_types' ) === $jgor_flcf7_field_ids,
	implode( ', ', $jgor_flcf7_field_ids )
);
$jgor_flcf7_grouped = array_merge( ...array_values( JGOR_FLCF7_Admin::DESIGN_GROUPS ) );
sort( $jgor_flcf7_grouped );
$jgor_flcf7_all_keys = array_keys( JGOR_FLCF7_Settings::DESIGN_TYPES );
sort( $jgor_flcf7_all_keys );
jgor_flcf7_check( 'fields: the design groups cover every property exactly once', $jgor_flcf7_grouped === $jgor_flcf7_all_keys );

// Rendered page with the default settings.
$jgor_flcf7_html = jgor_flcf7_render_page( $jgor_flcf7_admin );
jgor_flcf7_check( 'page: posts to options.php', str_contains( $jgor_flcf7_html, '<form action="options.php" method="post">' ) );
jgor_flcf7_check( 'page: option_page and nonce from settings_fields()', (bool) preg_match( '#name=[\'"]option_page[\'"] value=[\'"]jgor_flcf7[\'"]#', $jgor_flcf7_html ) && (bool) preg_match( '#name=[\'"]_wpnonce[\'"]#', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: submit button', str_contains( $jgor_flcf7_html, 'id="submit"' ) );
jgor_flcf7_check( 'page: box "Sample page" of module 6 between the intro and the settings form, with its own nonce', (bool) preg_match( '#</p>\s*<div class="card jgor-flcf7-samples">.*?</div>\s*<form action="options.php"#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, 'name="action" value="jgor_flcf7_samples"' ) && 2 === preg_match_all( '#name=[\'"]_wpnonce[\'"]#', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, $jgor_flcf7_samples->is_created() ? 'Remove sample page and forms' : 'Create sample page and forms' ) );
$_GET['jgor_flcf7_samples'] = 'created';
$jgor_flcf7_html_result     = jgor_flcf7_render_page( $jgor_flcf7_admin );
unset( $_GET['jgor_flcf7_samples'] );
jgor_flcf7_check( 'page: result flag of module 6 becomes a notice', str_contains( $jgor_flcf7_html_result, 'Sample page and forms created.' ) && str_contains( $jgor_flcf7_html_result, 'notice-success' ) && ! str_contains( $jgor_flcf7_html, 'Sample page and forms created.' ) );
jgor_flcf7_check( 'page: intro below the heading names the defaults, the form and the block editor', (bool) preg_match( '#</h1>\s*<p>These are the defaults for every Contact Form 7 form on this site\. You can override them in two more places:</p>\s*<ul class="ul-disc">\s*<li><strong>Per form:</strong> Open the tab &quot;Floating labels&quot; in the form editor of Contact Form 7 \(or its &quot;Additional Settings&quot; tab\)\.</li>\s*<li><strong>Per placement, in the block editor:</strong> Select the Contact Form 7 block#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, 'open the panels &quot;Floating labels&quot; in the block sidebar.</li>' ) && (bool) preg_match( '#</ul>\s*<p>The section &quot;Per form, per placement, per field&quot; at the end of this screen has the details\.</p>#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: both mode checkboxes checked by default', (bool) preg_match( '#name="jgor_flcf7_settings\[mode_label\]"[^>]*checked#s', $jgor_flcf7_html ) && (bool) preg_match( '#name="jgor_flcf7_settings\[mode_placeholder\]"[^>]*checked#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: text mode checkbox present, unchecked by default, with the hint on old templates', (bool) preg_match( '#<label for="jgor-flcf7-mode-text">\s*<input type="checkbox" id="jgor-flcf7-mode-text" value="1"\s+name="jgor_flcf7_settings\[mode_text\]"\s*>#s', $jgor_flcf7_html ) && ! preg_match( '#name="jgor_flcf7_settings\[mode_text\]"[^>]*checked#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, 'Contact Form 7 before version 5.4' ) && str_contains( $jgor_flcf7_html, 'loose text is used only when there is neither' ) );
jgor_flcf7_check( 'page: 8 type checkboxes, all checked', 8 === preg_match_all( '#name="jgor_flcf7_settings\[types\]\[\]"[^>]*checked#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: textarea, date and select type labels', str_contains( $jgor_flcf7_html, 'Text area (textarea)' ) && str_contains( $jgor_flcf7_html, 'Date (date)' ) && str_contains( $jgor_flcf7_html, 'Select (select)' ) );
jgor_flcf7_check( 'page: types intro explains date and select, excludes multiple selects', str_contains( $jgor_flcf7_html, 'The label of a date field stays floated' ) && str_contains( $jgor_flcf7_html, 'selects with multiple choice' ) );
jgor_flcf7_check( 'page: outlined radio checked, 3 radios', 3 === preg_match_all( '#type="radio"[^>]*name="jgor_flcf7_settings\[style\]"#s', $jgor_flcf7_html ) && (bool) preg_match( '#value="outlined"[^>]*name="jgor_flcf7_settings\[style\]"[^>]*checked#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: focus effect radios, 4 radios, none checked', 4 === preg_match_all( '#type="radio"[^>]*name="jgor_flcf7_settings\[effect\]"#s', $jgor_flcf7_html ) && (bool) preg_match( '#value="none"[^>]*name="jgor_flcf7_settings\[effect\]"[^>]*checked#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, '<strong>Running light</strong>' ) );
jgor_flcf7_check( 'page: submit error text input with the default', (bool) preg_match( '#<input type="text" class="regular-text" id="jgor-flcf7-submit-error-text" value="Please check the highlighted fields"\s+name="jgor_flcf7_settings\[submit_error_text\]"#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: load_css and required_marker checked by default', (bool) preg_match( '#name="jgor_flcf7_settings\[load_css\]"[^>]*checked#s', $jgor_flcf7_html ) && (bool) preg_match( '#name="jgor_flcf7_settings\[required_marker\]"[^>]*checked#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: load_css_forms_only in the same row, unchecked by default, with the footer hint', (bool) preg_match( '#<label for="jgor-flcf7-load-css-forms-only">\s*<input type="checkbox" id="jgor-flcf7-load-css-forms-only" value="1"\s+name="jgor_flcf7_settings\[load_css_forms_only\]"\s*>\s*Only on pages with a form#s', $jgor_flcf7_html ) && ! preg_match( '#name="jgor_flcf7_settings\[load_css_forms_only\]"[^>]*checked#s', $jgor_flcf7_html ) && (bool) preg_match( '#\[load_css\]"(?:(?!</td>).)*\[load_css_forms_only\]"#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, 'late in the footer, so it may show unstyled for a moment.' ) );
// The type checkboxes are grid items: no line break inside their fieldset.
jgor_flcf7_check( 'page: five column groups (types, colours, sizes, motion, effect), the effect row with four columns, no line breaks between the type checkboxes', 5 === preg_match_all( '#<fieldset class="' . JGOR_FLCF7_Admin::COLUMNS_CLASS . '(?: [a-z0-9-]+)?"#', $jgor_flcf7_html ) && 1 === preg_match_all( '#<fieldset class="' . JGOR_FLCF7_Admin::COLUMNS_CLASS . ' ' . JGOR_FLCF7_Admin::COLUMNS_FOUR_CLASS . '"\s*>\s*<legend class="screen-reader-text">Glow and running light</legend>#', $jgor_flcf7_html ) && (bool) preg_match( '#<fieldset class="' . JGOR_FLCF7_Admin::COLUMNS_CLASS . '"\s*>\s*<legend class="screen-reader-text">Fields with floating labels</legend>#', $jgor_flcf7_html ) && ! preg_match( '#<legend class="screen-reader-text">Fields with floating labels</legend>(?:(?!</fieldset>).)*<br>#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: no disabled controls and no locked notice by default', ! str_contains( $jgor_flcf7_html, 'disabled=' ) && ! str_contains( $jgor_flcf7_html, 'fixed in code' ) );
jgor_flcf7_check( 'page: label ids match for attributes', (bool) preg_match( '#<label for="jgor-flcf7-mode-label">\s*<input type="checkbox" id="jgor-flcf7-mode-label"#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: section "Per form" names the tab of the form editor', str_contains( $jgor_flcf7_html, 'Open the tab &quot;Floating labels&quot; in the editor of the form and pick the values' ) );
jgor_flcf7_check( 'page: control examples escaped', str_contains( $jgor_flcf7_html, 'jgor_nofloat placeholder &quot;Your name&quot;]' ) && str_contains( $jgor_flcf7_html, 'html_class=&quot;jgor-flcf7-style-filled&quot;' ) && str_contains( $jgor_flcf7_html, 'jgor_floating_labels_types: text email textarea' ) && str_contains( $jgor_flcf7_html, 'jgor_floating_labels: text' ) && str_contains( $jgor_flcf7_html, 'jgor-flcf7-mode-text' ) );
jgor_flcf7_check( 'page: description with <label> escaped', str_contains( $jgor_flcf7_html, 'The &lt;label&gt; that encloses the field' ) );
jgor_flcf7_check( 'page: css snippet in a readonly textarea', (bool) preg_match( '#<textarea id="jgor-flcf7-css-snippet"[^>]*readonly>\.wpcf7 \{\n\t--jgor-flcf7-padding-x: 0\.75em;\n#s', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, "\t--jgor-flcf7-effect-duration: 1.5s;\n}</textarea>" ) );
jgor_flcf7_check( 'page: 11 colour fields, empty, with the picker class and hex defaults', 11 === preg_match_all( '#<input type="text" class="jgor-flcf7-color" id="jgor-flcf7-design-[a-z-]+" value=""#', $jgor_flcf7_html ) && 10 === preg_match_all( '#data-default-color="\#[0-9a-f]{3,6}"#', $jgor_flcf7_html ) && (bool) preg_match( '#id="jgor-flcf7-design-label-color" value=""\s+data-default-color="\#5f6368"\s+name="jgor_flcf7_settings\[design\]\[label-color\]"#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: 8 size fields and 2 durations with the default as placeholder', 10 === preg_match_all( '#<input type="text" class="small-text code" id="jgor-flcf7-design-[a-z-]+" value="" placeholder="[0-9.]+(?:px|em|rem|%|s)"#', $jgor_flcf7_html ) && str_contains( $jgor_flcf7_html, 'id="jgor-flcf7-design-font-size" value="" placeholder="1em"' ) && str_contains( $jgor_flcf7_html, 'id="jgor-flcf7-design-duration" value="" placeholder="0.15s"' ) );
jgor_flcf7_check( 'page: scale as number input 0.5 to 1', (bool) preg_match( '#<input type="number" class="small-text" id="jgor-flcf7-design-label-scale" value="" min="0.5" max="1" step="0.01" placeholder="0.75"#', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: every design field has a label', 22 === preg_match_all( '#<label for="jgor-flcf7-design-[a-z-]+">#', $jgor_flcf7_html ) );
jgor_flcf7_check( 'page: no settings-saved notice without the flag', ! str_contains( $jgor_flcf7_html, 'Settings saved.' ) );

// Settings fixed in code: disabled controls without name attributes.
$jgor_flcf7_lock = function ( $settings ) {
	$settings['style']               = 'minimal';
	$settings['load_css']            = false;
	$settings['load_css_forms_only'] = true;
	$settings['types']               = array( 'text', 'email' );
	$settings['design']              = array( 'label-color' => '#000000' );
	return $settings;
};
add_filter( 'jgor_flcf7_settings', $jgor_flcf7_lock );
$jgor_flcf7_settings->reset_cache();
$jgor_flcf7_html = jgor_flcf7_render_page( $jgor_flcf7_admin );
jgor_flcf7_check( 'locked: notice at the top', str_contains( $jgor_flcf7_html, 'fixed in code through the filter jgor_flcf7_settings. They are shown disabled.' ) );
jgor_flcf7_check( 'locked: style radios disabled without name, minimal checked', 0 === preg_match_all( '#name="jgor_flcf7_settings\[style\]"#', $jgor_flcf7_html ) && (bool) preg_match( '#value="minimal"\s+checked=\'checked\'\s+disabled=\'disabled\'#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'locked: load_css disabled, unchecked, without name', ! str_contains( $jgor_flcf7_html, 'name="jgor_flcf7_settings[load_css]"' ) && (bool) preg_match( '#id="jgor-flcf7-load-css" value="1"\s+disabled=\'disabled\'#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'locked: load_css_forms_only disabled, checked, without name', ! str_contains( $jgor_flcf7_html, 'name="jgor_flcf7_settings[load_css_forms_only]"' ) && (bool) preg_match( '#id="jgor-flcf7-load-css-forms-only" value="1"\s+checked=\'checked\'\s+disabled=\'disabled\'#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'locked: type checkboxes disabled without name, 2 checked', 0 === preg_match_all( '#name="jgor_flcf7_settings\[types\]\[\]"#', $jgor_flcf7_html ) && 2 === preg_match_all( '#id="jgor-flcf7-type-[a-z]+" value="[a-z]+"\s+checked=\'checked\'\s+disabled=\'disabled\'#s', $jgor_flcf7_html ) );
jgor_flcf7_check( 'locked: free settings keep their name', str_contains( $jgor_flcf7_html, 'name="jgor_flcf7_settings[mode_label]"' ) && str_contains( $jgor_flcf7_html, 'name="jgor_flcf7_settings[required_marker]"' ) );
jgor_flcf7_check( 'locked: design fields disabled without name, value in effect shown', 0 === preg_match_all( '#name="jgor_flcf7_settings\[design\]#', $jgor_flcf7_html ) && (bool) preg_match( '#id="jgor-flcf7-design-label-color" value="\#000000"\s+data-default-color="\#5f6368"\s+disabled=\'disabled\'#s', $jgor_flcf7_html ) && 22 === preg_match_all( '#id="jgor-flcf7-design-[a-z-]+"[^>]*disabled=\'disabled\'#', $jgor_flcf7_html ) );
jgor_flcf7_check( 'locked: snippet shows the value in effect', str_contains( $jgor_flcf7_html, "\t--jgor-flcf7-label-color: #000000;\n" ) );
jgor_flcf7_check( 'locked: 8 notes below the locked settings (four design rows, two stylesheet checkboxes)', 8 === preg_match_all( '#Fixed in code through the filter jgor_flcf7_settings; the value shown is the one in effect\.#', $jgor_flcf7_html ) );
remove_filter( 'jgor_flcf7_settings', $jgor_flcf7_lock );
$jgor_flcf7_settings->reset_cache();

// Capability: a visitor without manage_options is stopped by wp_die().
$jgor_flcf7_die = static function () {
	return static function ( $message ) {
		throw new RuntimeException( esc_html( is_string( $message ) ? $message : 'wp_die' ) );
	};
};
add_filter( 'wp_die_handler', $jgor_flcf7_die );
wp_set_current_user( 0 );
$jgor_flcf7_died = '';
try {
	ob_start();
	$jgor_flcf7_admin->render_page();
	ob_end_clean();
} catch ( RuntimeException $jgor_flcf7_e ) {
	ob_end_clean();
	$jgor_flcf7_died = $jgor_flcf7_e->getMessage();
}
remove_filter( 'wp_die_handler', $jgor_flcf7_die );
wp_set_current_user( (int) $jgor_flcf7_admins[0]->ID );
jgor_flcf7_check( 'capability: render_page() dies without manage_options', str_contains( $jgor_flcf7_died, 'not allowed' ), $jgor_flcf7_died );

// Action link on the Plugins screen.
$jgor_flcf7_links = $jgor_flcf7_admin->action_links( array( 'deactivate' => '<a href="#">Deactivate</a>' ) );
jgor_flcf7_check( 'plugins screen: Settings link first', 2 === count( $jgor_flcf7_links ) && str_contains( (string) reset( $jgor_flcf7_links ), 'page=' . JGOR_FLCF7_Admin::PAGE_SLUG ) && str_contains( (string) reset( $jgor_flcf7_links ), '>Settings</a>' ) );
wp_set_current_user( 0 );
jgor_flcf7_check( 'plugins screen: no link without manage_options', 1 === count( $jgor_flcf7_admin->action_links( array( 'deactivate' => 'x' ) ) ) );
wp_set_current_user( (int) $jgor_flcf7_admins[0]->ID );

// CSS snippet mirrors the .wpcf7 rule of the stylesheet.
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file, no URL.
$jgor_flcf7_css = (string) file_get_contents( JGOR_FLCF7_PATH . 'assets/css/floating-labels.css' );
preg_match( '#^\.wpcf7 \{\n(.*?)\n\}#ms', $jgor_flcf7_css, $jgor_flcf7_block );
$jgor_flcf7_in_css = array();
if ( isset( $jgor_flcf7_block[1] ) ) {
	preg_match_all( '#^\s*(--jgor-flcf7-[a-z-]+):\s*(.+?);\s*$#m', $jgor_flcf7_block[1], $jgor_flcf7_decls, PREG_SET_ORDER );
	foreach ( $jgor_flcf7_decls as $jgor_flcf7_decl ) {
		$jgor_flcf7_in_css[ $jgor_flcf7_decl[1] ] = $jgor_flcf7_decl[2];
	}
}
jgor_flcf7_check( 'css: design defaults equal the .wpcf7 rule of the stylesheet (same order)', JGOR_FLCF7_Settings::css_defaults() === $jgor_flcf7_in_css, wp_json_encode( array_diff_assoc( $jgor_flcf7_in_css, JGOR_FLCF7_Settings::css_defaults() ) ) . ' / ' . wp_json_encode( array_diff_assoc( JGOR_FLCF7_Settings::css_defaults(), $jgor_flcf7_in_css ) ) );
jgor_flcf7_check( 'css: snippet has one line per property', count( JGOR_FLCF7_Settings::css_defaults() ) + 2 === count( explode( "\n", $jgor_flcf7_admin->css_snippet() ) ) );

// Restore the option as it was before the run.
if ( false === $jgor_flcf7_saved_option ) {
	delete_option( 'jgor_flcf7_settings' );
	$jgor_flcf7_settings->ensure_option();
} else {
	update_option( 'jgor_flcf7_settings', $jgor_flcf7_saved_option );
}
$jgor_flcf7_settings->reset_cache();

if ( $GLOBALS['jgor_flcf7_failed'] > 0 ) {
	WP_CLI::error( $GLOBALS['jgor_flcf7_failed'] . ' check(s) failed.' );
}
WP_CLI::success( 'All checks passed.' );
