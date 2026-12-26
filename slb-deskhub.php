<?php
/**
 * Plugin Name: DeskHub – All-in-One Contact Widget (AI Chatbot, SMS, Email, FAQ)
 * Plugin URI:  https://spartanlogicbuilders.com/slb-deskhub/
 * Description: Easy SMS, Email & contact widget with an AI-ready knowledge base. Free local FAQ matching — add your own Claude, ChatGPT or Gemini key to enable AI chat responses. No platform fees.
 * Version:     5.0.0
 * Author:      Spartan Logic Builders
 * Author URI:  https://spartanlogicbuilders.com
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: slb-deskhub
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

// ── Constants ──────────────────────────────────────────────────────────────

defined( 'DSKH_VERSION'    ) || define( 'DSKH_VERSION',    '5.0.0' );
defined( 'DSKH_PLUGIN_DIR' ) || define( 'DSKH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
defined( 'DSKH_PLUGIN_URL' ) || define( 'DSKH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'DSKH_NONCE'      ) || define( 'DSKH_NONCE',      'dskh_nonce' );


// ── Conflict guard: two versions of DeskHub cannot run simultaneously ─────
if ( DSKH_PLUGIN_DIR !== plugin_dir_path( __FILE__ ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>DeskHub:</strong> A conflicting version of DeskHub is already active. Please deactivate the other DeskHub plugin before using this one.</p></div>';
    } );
    return;
}

// ── Admin notices ──────────────────────────────────────────────────────────

add_action( 'admin_notices', function () {
    if ( wp_doing_ajax() ) return;
    $screen = get_current_screen();
    if ( ! $screen || strpos( $screen->id, 'dskh-hub' ) === false ) return;

    // API key missing — only relevant when AI mode is active (KB-only mode does not require a key)
    $kb_only = DSKH_Settings::get( 'kb_only_mode', '1' ) === '1';
    if ( ! $kb_only && ! DSKH_Settings::ai_key_is_set() ) {
        echo '<div class="notice notice-warning is-dismissible"><p><strong>DeskHub:</strong> No AI provider key configured. Add one in <a href="' . esc_url( admin_url( 'admin.php?page=dskh-hub&tab=security' ) ) . '">Settings → Security</a>, or enable KB-only mode to answer from your FAQ list without AI.</p></div>';
    }

    // HTTPS warning
    if ( ! is_ssl() ) {
        echo '<div class="notice notice-warning is-dismissible"><p><strong>DeskHub:</strong> Your site is not using HTTPS. Some plugin features (media library, external scripts) may not load correctly. <a href="https://wordpress.org/support/article/https-for-wordpress/" target="_blank" rel="noopener">Learn more →</a></p></div>';
    }
} );


// ── Includes ───────────────────────────────────────────────────────────────

require_once DSKH_PLUGIN_DIR . 'includes/class-dskh-crypto.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-pro-features.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-lead-capture.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-lead-capture-ajax.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-ai-providers.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-settings.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-settings-port.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-settings-ajax.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-training.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-training-data-port.php';
require_once DSKH_PLUGIN_DIR . 'includes/dskh-chatbot-knowledge.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-models.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-ajax.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-training-ajax.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-usage.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-chatbot-reports.php';
require_once DSKH_PLUGIN_DIR . 'includes/class-migration.php';

// ── Activation ─────────────────────────────────────────────────────────────

register_activation_hook( __FILE__, function () {
    DSKH_Migration::run();
    DSKH_Usage::install();
    DSKH_Training::seed_defaults();
    DSKH_Lead_Capture::install();
    // Flag for onboarding redirect
    if ( ! get_option( 'dskh_onboarded', false ) ) {
        set_transient( 'dskh_show_onboarding', true, 30 );
    }
} );


register_deactivation_hook( __FILE__, function () {
    wp_clear_scheduled_hook( 'dskh_model_refresh_cron' );
} );

// ── Onboarding redirect ────────────────────────────────────────────────────

add_action( 'admin_init', function () {
    if ( get_transient( 'dskh_show_onboarding' ) ) {
        delete_transient( 'dskh_show_onboarding' );
        wp_safe_redirect( admin_url( 'admin.php?page=dskh-hub' ) );
        exit;
    }
} );

// ── Cron recurrences ───────────────────────────────────────────────────────

add_filter( 'cron_schedules', function ( $schedules ) {
    if ( ! isset( $schedules['monthly'] ) ) {
        $schedules['monthly'] = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => 'Once a month',
        ];
    }
    if ( ! isset( $schedules['quarterly'] ) ) {
        $schedules['quarterly'] = [
            'interval' => 90 * DAY_IN_SECONDS,
            'display'  => 'Every 3 months',
        ];
    }
    if ( ! isset( $schedules['yearly'] ) ) {
        $schedules['yearly'] = [
            'interval' => 365 * DAY_IN_SECONDS,
            'display'  => 'Once a year',
        ];
    }
    return $schedules;
} );

// ── Upgrade ────────────────────────────────────────────────────────────────

// Activation hooks don't fire on Upload + Replace updates, so tables are (re)checked whenever the version changes.
class DSKH_Upgrade {
    const OPTION = 'dskh_db_version';

    public static function maybe_run(): void {
        if ( get_option( self::OPTION ) === DSKH_VERSION ) {
            return;
        }
        DSKH_Usage::install();
        DSKH_Lead_Capture::install();
        delete_option( 'dskh_model_catalog' ); // replaced by dskh_model_catalogs in 5.0.0
        DSKH_Models::refresh();
        update_option( self::OPTION, DSKH_VERSION, true );
    }
}

// ── Boot ───────────────────────────────────────────────────────────────────

add_action( 'plugins_loaded', function () {
    DSKH_Upgrade::maybe_run();
    DSKH_Models::init();
    DSKH_Settings_Ajax::init();
    DSKH_Admin::init();
    DSKH_Ajax::init();
    DSKH_Training_Ajax::init();
    DSKH_Reports::init();
    DSKH_Pro_Features::maybe_init_p2_notice();
    DSKH_Lead_Capture_Ajax::init();
} );

// ── Admin menu ─────────────────────────────────────────────────────────────

class DSKH_Admin {

    public static function init(): void {
        add_action( 'admin_menu',             [ __CLASS__, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts',  [ __CLASS__, 'hide_reporting_until_launched' ] );
    }

    public static function register_menu(): void {
        $capability = DSKH_Settings::get_admin_capability();

        add_menu_page(
            'DeskHub by Spartan Logic Builders',
            'DeskHub',
            $capability,
            'dskh-hub',
            [ __CLASS__, 'render_settings_page' ],
            'dashicons-format-chat',
            57
        );

        $setup_badge = get_option( 'dskh_setup_complete', '0' ) === '1'
            ? ''
            : ' <span style="background:#dc2626;color:#fff;font-size:9px;font-weight:700;padding:1px 5px;border-radius:10px;vertical-align:middle;line-height:1.4;">SETUP</span>';

        // Reporting is always first so it becomes the default DeskHub landing after launch.
        // It is hidden via CSS until the launcher has been enabled at least once.
        add_submenu_page( 'dskh-hub', 'DeskHub — Reporting', '📊 Reporting', $capability, 'dskh-reporting', [ __CLASS__, 'render_reporting_page' ] );
        add_submenu_page( 'dskh-hub', 'DeskHub — Settings', '⚙️ Settings' . $setup_badge, $capability, 'dskh-hub', [ __CLASS__, 'render_settings_page' ] );
        add_submenu_page( 'dskh-hub', 'Training Data', '🤖 Training Data', $capability, 'dskh-training', [ __CLASS__, 'render_training_page' ] );
        add_submenu_page( 'dskh-hub', 'DeskHub — Help & Support', '❓ Help & Support', $capability, 'dskh-help', [ __CLASS__, 'render_faq_page' ] );
    }

    public static function hide_reporting_until_launched(): void {
        $ever_launched = get_option( 'dskh_ever_launched', '0' ) === '1';

        // Always: flex-column the submenu and pull Reporting to the top visually.
        // WordPress forces the parent-slug item (Settings) to index 0 in the DOM
        // regardless of registration order, so CSS order is the only reliable fix.
        $css = '#adminmenu .toplevel_page_dskh-hub .wp-submenu { display: flex !important; flex-direction: column !important; }'
             . '#adminmenu .toplevel_page_dskh-hub .wp-submenu .wp-submenu-head { order: -2; }'
             . '#adminmenu .toplevel_page_dskh-hub .wp-submenu li:has(a[href*="dskh-reporting"]) { order: -1; }';

        if ( ! $ever_launched ) {
            $css .= '#adminmenu .toplevel_page_dskh-hub .wp-submenu li:has(a[href*="dskh-reporting"]) { display: none !important; }';
        }

        wp_add_inline_style( 'wp-admin', $css );
    }

    public static function render_training_page(): void {
        require_once DSKH_PLUGIN_DIR . 'admin/page-chatbot-training.php';
    }

    public static function render_reporting_page(): void {
        require_once DSKH_PLUGIN_DIR . 'admin/page-reporting.php';
    }

    public static function render_settings_page(): void {
        require_once DSKH_PLUGIN_DIR . 'admin/page-settings.php';
    }

    public static function render_faq_page(): void {
        require_once DSKH_PLUGIN_DIR . 'admin/page-faq.php';
    }
}
