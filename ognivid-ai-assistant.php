<?php
/**
 * Plugin Name: OGNIVID AI Assistant
 * Plugin URI: https://wordpress.org/plugins/ognivid-ai-assistant/
 * Description: AI intake assistant that interviews website visitors about their project and emails you a structured project brief (HTML + PDF). Works with Claude, OpenAI and other AI providers, with a no-AI form fallback.
 * Version: 2.2.0
 * Author: Dimas Agung Prakasa
 * Author URI: https://diimasogan.github.io/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ognivid-ai-assistant
 *
 * @package OgnividAIAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OGNIVID_AI_VERSION', '2.2.0' );
define( 'OGNIVID_AI_FILE', __FILE__ );
define( 'OGNIVID_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'OGNIVID_AI_URL', plugin_dir_url( __FILE__ ) );

require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-settings.php';
require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-provider.php';
require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-brief.php';
require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-chat.php';
require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-integrations.php';
require_once OGNIVID_AI_DIR . 'includes/class-ognivid-ai-privacy.php';

register_activation_hook( __FILE__, array( 'Ognivid_AI_Settings', 'activate' ) );
register_deactivation_hook( __FILE__, 'ognivid_ai_deactivate' );

/**
 * Deactivation: stop the daily retention job.
 */
function ognivid_ai_deactivate() {
	wp_clear_scheduled_hook( 'ognivid_ai_cleanup' );
}

add_action( 'init', array( 'Ognivid_AI_Brief', 'register_post_type' ) );
add_action( 'admin_menu', array( 'Ognivid_AI_Settings', 'admin_menu' ) );
add_action( 'admin_init', array( 'Ognivid_AI_Settings', 'register' ) );
add_action( 'add_meta_boxes', array( 'Ognivid_AI_Brief', 'meta_boxes' ) );
add_action( 'admin_post_ognivid_ai_brief_pdf', array( 'Ognivid_AI_Brief', 'download_pdf' ) );
add_action( 'admin_menu', array( 'Ognivid_AI_Brief', 'menu_badge' ), 99 );
add_action( 'admin_enqueue_scripts', array( 'Ognivid_AI_Brief', 'admin_css' ) );
add_action( 'plugins_loaded', array( 'Ognivid_AI_Settings', 'maybe_upgrade' ) );
add_action( 'save_post_ognivid_ai_brief', array( 'Ognivid_AI_Brief', 'save_status' ) );
add_action( 'restrict_manage_posts', array( 'Ognivid_AI_Brief', 'filter_dropdown' ) );
add_action( 'pre_get_posts', array( 'Ognivid_AI_Brief', 'apply_filter' ) );
add_filter( 'manage_ognivid_ai_brief_posts_columns', array( 'Ognivid_AI_Brief', 'columns' ) );
add_action( 'manage_ognivid_ai_brief_posts_custom_column', array( 'Ognivid_AI_Brief', 'column' ), 10, 2 );
add_filter( 'post_class', array( 'Ognivid_AI_Brief', 'row_class' ), 10, 3 );
add_action( 'rest_api_init', array( 'Ognivid_AI_Chat', 'routes' ) );
add_action( 'wp_enqueue_scripts', array( 'Ognivid_AI_Chat', 'enqueue' ) );
add_action( 'wp_footer', array( 'Ognivid_AI_Chat', 'render_root' ) );
add_action( 'init', array( 'Ognivid_AI_Chat', 'register_embed' ) );

// Integrations, privacy and retention (2.1).
add_action( 'ognivid_ai_brief_created', array( 'Ognivid_AI_Integrations', 'on_brief' ), 10, 5 );
add_action( 'ognivid_ai_send_webhook', array( 'Ognivid_AI_Integrations', 'deliver' ) );
add_action( 'admin_post_ognivid_ai_test_webhook', array( 'Ognivid_AI_Integrations', 'test' ) );
add_action( 'admin_notices', array( 'Ognivid_AI_Integrations', 'notice' ) );
add_filter( 'wp_privacy_personal_data_exporters', array( 'Ognivid_AI_Privacy', 'exporters' ) );
add_filter( 'wp_privacy_personal_data_erasers', array( 'Ognivid_AI_Privacy', 'erasers' ) );
add_action( 'admin_init', array( 'Ognivid_AI_Privacy', 'policy_content' ) );
add_action( 'ognivid_ai_cleanup', array( 'Ognivid_AI_Brief', 'cleanup' ) );
add_action( 'before_delete_post', array( 'Ognivid_AI_Brief', 'delete_files' ) );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'ognivid_ai_action_links' );

/**
 * Settings link (and a Pro link while the add-on is not installed) on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function ognivid_ai_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ognivid-ai-assistant' ) ) . '">Settings</a>' );
	if ( ! defined( 'OGNIVID_AI_PRO_VERSION' ) ) {
		$links[] = '<a href="' . esc_url( Ognivid_AI_Settings::PRO_URL ) . '" target="_blank" rel="noopener" style="font-weight:600">Go Pro</a>';
	}
	return $links;
}
