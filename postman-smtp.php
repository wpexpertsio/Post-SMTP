<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

$ps_gmail_oneclick_guard = __DIR__ . '/includes/gmail-oneclick-request-guard.php';
if ( is_readable( $ps_gmail_oneclick_guard ) ) {
	require_once $ps_gmail_oneclick_guard;
	if ( function_exists( 'post_smtp_gmail_oneclick_guard_strip_request' ) ) {
		post_smtp_gmail_oneclick_guard_strip_request();
	}
}

/*
 * Plugin Name: Post SMTP
 * Plugin URI: https://postmansmtp.com/
 * Description: Email not reliable? Post SMTP is the first and only WordPress SMTP plugin to implement OAuth 2.0 for Gmail, Hotmail and Yahoo Mail. Setup is a breeze with the Configuration Wizard and integrated Port Tester. Enjoy worry-free delivery even if your password changes!
 * Version: 5.0.0
 * Author: Post SMTP
 * Text Domain: post-smtp
 * Author URI: https://profiles.wordpress.org/saadiqbal/
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.1
 * Requires at least: 5.9
 */

/*
 * Post SMTP (aka Postman SMTP) was originally developed by Jason Hendriks
 */
// The Postman Mail API
//
// filter postman_test_email: before calling wp_mail, implement this filter and return true to disable the success/fail counters
// filter postman_wp_mail_result: apply this filter after calling wp_mail for an array containing the SMTP error, transcript and time
// filter postman_get_plugin_metadata: apply this filter to get plugin metadata
// filter postman_wp_mail_bind_status: apply this filter to get wp_mail bind status
// filter print_postman_status: apply this filter to print the human-readable plugin state
// filter postman_module: implement this filter and return the instance of the module
// filter postman_register_modules: apply this filter to register the module

/** 
 * Freemius initialization
 * 
 * @since 2.1.1
 * @version 1.0
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Freemius SDK boilerplate and legacy global API.
if ( ! function_exists( 'ps_fs' ) ) {
    // Create a helper function for easy SDK access.
    function ps_fs() {
        global $ps_fs;

        if ( ! isset( $ps_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';

            $ps_fs = fs_dynamic_init( array(
                'id'                  => '10461',
                'slug'                => 'post-smtp',
                'type'                => 'plugin',
                'public_key'          => 'pk_28fcefa3d0ae86f8cdf6b7f71c0cc',
                'is_premium'          => false,
                'has_addons'          => true,
				'bundle_id' 		  => '10910',
				'bundle_public_key'   => 'pk_c5110ef04ba30cd57dd970a269a1a',
                'has_paid_plans'      => false,
                'menu'                => array(
                    'slug'           => 'postman',
                    'first-path'     => 'admin.php?page=postman/configuration_wizard',
                    'account'        => false,
                ),
            ) );
        }

        return $ps_fs;
    }

    // Init Freemius.
    ps_fs();
    // Signal that SDK was initiated.
    do_action( 'ps_fs_loaded' );
}

function ps_fs_custom_connect_message_on_update(
    $message,
    $user_first_name,
    $product_title,
    $user_login,
    $site_link,
    $freemius_link
) {
    return sprintf(
		'<div class="ps-optin-popup">' .
        '<h1>' . __( 'Stay on the safe side', 'post-smtp' ) . '</h1>' .
		'<p>'.__( 'Receive our plugin\'s alert in case of critical security and feature updates and allow non-sensitive diagnostic tracking.', 'post-smtp' ).'</p>' .
		'</div>' . 
		'<div style="clear: both;"></div>'
    );
}
 
ps_fs()->add_filter('connect_message', 'ps_fs_custom_connect_message_on_update', 10, 6);

function ps_fs_custom_icon() {
    return dirname( __FILE__ ) . '/assets/images/icons/optin.png';
}
 
ps_fs()->add_filter( 'plugin_icon' , 'ps_fs_custom_icon' );


/**
 * DO some check and Start Postman
 */
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals

define( 'POST_SMTP_BASE', __FILE__ );
define( 'POST_SMTP_PATH', __DIR__ );
define( 'POST_SMTP_URL', plugins_url('', POST_SMTP_BASE ) );
define( 'POST_SMTP_VER', '5.0.0' );
define( 'POST_SMTP_DB_VERSION', '1.0.2' );
define( 'POST_SMTP_ASSETS', plugin_dir_url( __FILE__ ) . 'assets/' );

$composer_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
	require_once $composer_autoload;
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefixes = array(
				'PostSMTP\\Kernel\\' => __DIR__ . '/kernel/',
				'PostSMTP\\'         => __DIR__ . '/src/',
			);
			foreach ( $prefixes as $prefix => $base_dir ) {
				$len = strlen( $prefix );
				if ( strncmp( $prefix, $class, $len ) !== 0 ) {
					continue;
				}
				$relative = substr( $class, $len );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
					return;
				}
			}
		}
	);
}

if ( function_exists( 'post_smtp_gmail_oneclick_guard_strip_request' ) ) {
	post_smtp_gmail_oneclick_guard_strip_request();
}

if ( ! function_exists( 'post_smtp_capture_gmail_oneclick_request_early' ) ) {
	/**
	 * Copy stripped one-click params into GmailRevampOAuth once autoload is available.
	 */
	function post_smtp_capture_gmail_oneclick_request_early() {
		$has_incoming = ! empty( $GLOBALS['post_smtp_gmail_oneclick_incoming'] );
		$is_callback  = function_exists( 'post_smtp_gmail_oneclick_guard_is_callback' )
			&& post_smtp_gmail_oneclick_guard_is_callback();

		if ( ! $has_incoming && ! $is_callback ) {
			return;
		}

		if ( class_exists( '\PostSMTP\Connections\GmailRevampOAuth' ) ) {
			\PostSMTP\Connections\GmailRevampOAuth::captureOneClickMiddlewarePayloadEarly();
		}
	}
}

post_smtp_capture_gmail_oneclick_request_early();

\PostSMTP\Bootstrap\Plugin::init( __FILE__ );

$postman_smtp_exist = in_array( 'postman-smtp/postman-smtp.php', (array) get_option( 'active_plugins', array() ) );
$required_php_version = version_compare( PHP_VERSION, '7.1.0', '<' );

if( ! function_exists( 'post_smtp_load_textdomain' ) ):
function post_smtp_load_textdomain() {
	// had to hardcode the third parameter, Relative path to WP_PLUGIN_DIR,
	// because __FILE__ returns the wrong path if the plugin is installed as a symlink
	$shortLocale = substr( get_locale(), 0, 2 );
	if ( $shortLocale != 'en' ) {
		$langDir = 'post-smtp/Postman/languages';
		$success = load_plugin_textdomain( 'post-smtp', false, $langDir );
	}
}
endif;

add_action( 'init', 'post_smtp_load_textdomain' );

if ( $postman_smtp_exist || $required_php_version ) {
	add_action( 'admin_init', 'post_smtp_plugin_deactivate' );

	if ( $postman_smtp_exist ) {
		add_action( 'admin_notices', 'post_smtp_plugin_admin_notice' );
	}

	if ( $required_php_version ) {
		add_action( 'admin_notices', 'post_smtp_plugin_admin_notice_version' );
	}
} else {
	post_smtp_start( memory_get_usage() );
}


function post_smtp_plugin_deactivate() {
	deactivate_plugins( plugin_basename( __FILE__ ) );
	
	$timestamp = wp_next_scheduled( 'postman_rat_email_report' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'postman_rat_email_report' );
	}

}

function post_smtp_plugin_admin_notice_version() {
	echo '<div class="error">
				<p>
				<strong>Post SMTP</strong> requires PHP 7.1 or newer. Contact your hosting provider to upgrade PHP.
				</p>
				<p>
				<a href="https://secure.php.net/supported-versions.php">See supported versions on PHP.net</a>
				</p>
				</div>';

	if ( isset( $_GET['activate'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Clears activate flag after deactivate flow.
		unset( $_GET['activate'] );
	}
}

function post_smtp_plugin_admin_notice() {
		echo '<div class="error"><p><strong>Post SMTP</strong> plugin is a fork (twin brother) of the original Postman SMTP, you must disable Postman SMTP to use this plugin.</p></div>';

	if ( isset( $_GET['activate'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Clears activate flag after deactivate flow.
		unset( $_GET['activate'] );
	}
}

/**
 * @todo
 */
function post_dismiss_not_configured() {
	?>
	<script>
		(function($) {
			$(document).on('click','.postman-not-configured-notice .notice-dismiss', function(e) {
				e.preventDefault();

				var $this = $(this);
				var args = {
					action: 'dismiss_version_notify',
					security: $('.postman-not-configured-notice').find('.security').val(),
					version: 'not_configured',
				};

				$.post(ajaxurl, args, function() {
					$this.parent().slideUp();
				});
			});
		})(jQuery);
	</script>
<?php
}
add_action( 'admin_footer', 'post_dismiss_not_configured' );

function post_smtp_general_scripts( $hook ) {
	if ( false === strpos( $hook, 'postman' ) ) {
		return;
	}
    $localize = include( POST_SMTP_PATH . '/Postman/Localize.php' );
    wp_register_script( 'post-smtp-localize', POST_SMTP_URL . '/script/localize.js', array(), POST_SMTP_VER, true );
    wp_localize_script( 'post-smtp-localize', 'post_smtp_localize', $localize );
    wp_enqueue_script( 'post-smtp-localize' );
    wp_enqueue_script( 'post-smtp-hooks', POST_SMTP_URL . '/script/post-smtp-hooks.js', array(), POST_SMTP_VER, true );
	// Add admin bar notification for Log Only or No Action delivery modes (only one message at a time)
	add_action( 'admin_bar_menu', array( 'PostmanViewController', 'addDeliveryModeAdminBarNotice' ), 100 );
}
add_action( 'admin_enqueue_scripts', 'post_smtp_general_scripts', 8 );

/**
 * Create the main Postman class to start Postman
 *
 * @param mixed $startingMemory
 */
function post_smtp_start( $startingMemory ) {
	post_setupPostman();
	PostmanUtils::logMemoryUse( $startingMemory, 'Postman' );
}

/**
 * Instantiate the mail Postman class
 */
function post_setupPostman() {
	require_once 'Postman/Postman.php';
	$kevinCostner = new Postman( __FILE__, POST_SMTP_VER );
	do_action( 'post_smtp_init');
}

/**
 * Hide Freemius submenus under Post SMTP (addons on all cohorts; others revamp-only).
 *
 * @param bool   $is_visible Current visibility state.
 * @param string $id         Submenu ID.
 *
 * @return bool Updated visibility state.
 */
function ps_fs_submenu_addon_visibility_handler( $is_visible, $id ) {
	if ( 'addons' === $id ) {
		return false;
	}

	if (
		class_exists( '\PostSMTP\Rollout\CohortResolver' )
		&& \PostSMTP\Rollout\CohortResolver::usesReactAdmin()
		&& in_array(
			$id,
			array(
				'contact',
				'support',
				'pricing',
				'account',
				'addons',
				'affiliation',
				'contact_us',
				'support_forum',
			),
			true
		)
	) {
		return false;
	}

	return $is_visible;
}
ps_fs()->add_filter( 'is_submenu_visible', 'ps_fs_submenu_addon_visibility_handler', 10, 2 );

/**
 * Skip Freemius post-activation redirect to the wizard when the user cannot access Post SMTP admin.
 *
 * @param bool $do_redirect Whether Freemius should redirect after activation.
 * @return bool
 */
function ps_fs_redirect_on_activation_if_capable( $do_redirect ) {
	if ( ! $do_redirect || ! class_exists( 'Postman' ) ) {
		return $do_redirect;
	}

	return current_user_can( Postman::MANAGE_POSTMAN_CAPABILITY_NAME );
}
ps_fs()->add_filter( 'redirect_on_activation', 'ps_fs_redirect_on_activation_if_capable', 10, 1 );