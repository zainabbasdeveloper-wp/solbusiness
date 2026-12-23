<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * SOL Training Academy design for WordPress, built with Secure Custom Fields (no Elementor).
 * Setup: Appearance → SOL Setup. Field reference: _dev/FIELD-REFERENCE.md
 */
define( 'SOL_THEME_VERSION', '2.47.0' );

// Never print PHP notices and warnings on screen (admin or public), even if WP_DEBUG_DISPLAY is on in
// wp-config.php: plugin notices were showing at the top of the dashboard. Errors still go to the server's
// error log. To see them on screen while debugging, add define( 'SOL_SHOW_PHP_NOTICES', true ); to wp-config.php.
if ( ! ( defined( 'SOL_SHOW_PHP_NOTICES' ) && SOL_SHOW_PHP_NOTICES ) ) {
	@ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.IniSet
}
define( 'SOL_DIR', trailingslashit( get_stylesheet_directory() ) );
define( 'SOL_URI', trailingslashit( get_stylesheet_directory_uri() ) );
define( 'SOL_OPTIONS_SLUG', 'sol-site-settings' );
define( 'SOL_TPL_BUILDER', 'page-templates/sol-builder.php' );
define( 'SOL_TPL_SERVICE', 'page-templates/sol-service.php' );

require_once SOL_DIR . 'inc/helpers.php';
require_once SOL_DIR . 'inc/old-address.php';
require_once SOL_DIR . 'inc/menu.php';
require_once SOL_DIR . 'inc/setup.php';
require_once SOL_DIR . 'inc/render.php';
require_once SOL_DIR . 'inc/shorter-pages.php';
require_once SOL_DIR . 'inc/seo.php';
require_once SOL_DIR . 'inc/schema.php';
require_once SOL_DIR . 'inc/chat.php';
require_once SOL_DIR . 'inc/chat-admin.php';
require_once SOL_DIR . 'inc/live-chat.php';
require_once SOL_DIR . 'inc/a11y.php';
require_once SOL_DIR . 'inc/components.php';
require_once SOL_DIR . 'inc/forms.php';
require_once SOL_DIR . 'inc/emails.php';
require_once SOL_DIR . 'inc/mail-identity.php';
require_once SOL_DIR . 'inc/recaptcha.php';
require_once SOL_DIR . 'inc/mail-check.php';
require_once SOL_DIR . 'inc/crm-forward.php';
require_once SOL_DIR . 'inc/cleanup.php';
require_once SOL_DIR . 'inc/help-desk.php';
require_once SOL_DIR . 'inc/wording.php';
require_once SOL_DIR . 'inc/speed.php';
require_once SOL_DIR . 'inc/booking.php';
require_once SOL_DIR . 'inc/seo-gaps.php';
require_once SOL_DIR . 'inc/search-console.php';
require_once SOL_DIR . 'inc/keyword-pages.php';
require_once SOL_DIR . 'inc/draft-find-clients.php';
require_once SOL_DIR . 'inc/analytics.php';
require_once SOL_DIR . 'inc/audit-fixes.php';
require_once SOL_DIR . 'inc/setup-tool.php';
require_once SOL_DIR . 'inc/updates.php';
require_once SOL_DIR . 'inc/home-options.php';
add_action( 'after_setup_theme', function () {
	require_once SOL_DIR . 'inc/woocommerce.php';
	require_once SOL_DIR . 'inc/gst.php';
	require_once SOL_DIR . 'inc/course-bundle.php';
	require_once SOL_DIR . 'inc/service-payments.php';
} );
