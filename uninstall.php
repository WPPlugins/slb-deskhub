<?php
/**
 * Uninstall DeskHub by Spartan Logic Builders
 *
 * Runs when the plugin is deleted from WordPress admin.
 * Removes all custom tables, options, transients, and scheduled crons.
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Free and Pro share the same tables and options, so keep the data while another copy of DeskHub is installed.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
foreach ( array_keys( get_plugins() ) as $dskh_file ) {
    if ( $dskh_file !== WP_UNINSTALL_PLUGIN
        && in_array( basename( $dskh_file ), [ 'slb-deskhub.php', 'slb-deskhub-pro.php' ], true )
        && file_exists( WP_PLUGIN_DIR . '/' . $dskh_file ) ) { // get_plugins() is cached, so confirm it wasn't just deleted
        return;
    }
}

global $wpdb;

// ── Remove custom roles ────────────────────────────────────────────────────
remove_role( 'lead' );

// ── Drop custom tables ─────────────────────────────────────────────────────
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dskh_logs" );   // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dskh_leads" );  // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dskh_live_docs" );  // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}slb_frontdesk_logs" );   // phpcs:ignore -- v2.5-v2.9 legacy table
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}slb_chatbot_logs" );     // phpcs:ignore -- v2.0-v2.4 legacy table
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lf_chatbot_logs" );      // phpcs:ignore -- v1.x legacy table

// ── Remove settings options ────────────────────────────────────────────────
$options = [
    // SLB v2 keys
    'dskh_settings',
    'dskh_sections',
    'dskh_faqs',
    'dskh_api_trim',
    'dskh_anthropic_key_enc',
    'dskh_openai_key_enc',
    'dskh_gemini_key_enc',
    'dskh_webhook_secret_enc',
    'dskh_last_lead_sync_ids',
    'dskh_license_status',
    'dskh_license_check_fails',
    'dskh_model_catalogs',
    'external_updates-slb-deskhub-pro',
    'dskh_sheets_json_enc',
    'dskh_migration_version',
    'dskh_onboarded',
    'dskh_kb_reminder_version',
    'dskh_recaptcha_secret_enc',
    'dskh_onboarding_complete',
    'dskh_setup_step',
    'dskh_setup_complete',
    'dskh_ever_launched',
    'dskh_waitlist_emails',
    'dskh_p2_notice_dismissed',
    'dskh_pro_setup_complete',
    'dskh_pro_setup_step',
    'dskh_license_key',
    'dskh_contact_submissions',
    'dskh_last_unans_sync_id',
    'dskh_db_version',
    'dskh_model_catalog',
    'dskh_live_content',
    'dskh_live_refreshed',
    'dskh_question_insights',

    // v2.5–v2.9 legacy keys (clean up if migration never ran)
    'slb_frontdesk_settings',
    'slb_frontdesk_sections',
    'slb_frontdesk_faqs',
    'slb_frontdesk_api_trim',
    'slb_frontdesk_anthropic_key_enc',
    'slb_frontdesk_sheets_json_enc',
    'slb_frontdesk_recaptcha_secret_enc',
    'slb_frontdesk_migration_version',
    'slb_frontdesk_onboarded',
    'slb_frontdesk_kb_reminder_version',
    'slb_frontdesk_onboarding_complete',
    'slb_frontdesk_setup_step',
    'slb_frontdesk_setup_complete',
    'slb_frontdesk_ever_launched',
    'slb_frontdesk_waitlist_emails',
    'slb_frontdesk_p2_notice_dismissed',
    'slb_frontdesk_pro_setup_complete',
    'slb_frontdesk_pro_setup_step',
    'slb_frontdesk_license_key',
    'slb_frontdesk_contact_submissions',
    'slb_frontdesk_last_unans_sync_id',

    // v2.0–v2.4 legacy keys (clean up if migration never ran)
    'slb_chatbot_settings',
    'slb_chatbot_sections',
    'slb_chatbot_faqs',
    'slb_chatbot_api_trim',
    'slb_chatbot_anthropic_key_enc',
    'slb_chatbot_sheets_json_enc',
    'slb_chatbot_migration_version',
    'slb_chatbot_onboarded',
    'slb_chatbot_kb_reminder_version',
    'slb_chatbot_onboarding_complete',
    'slb_chatbot_setup_step',
    'slb_chatbot_setup_complete',
    'slb_chatbot_waitlist_emails',
    'dskh_p2_notice_dismissed',
    'slb_chatbot_pro_setup_complete',
    'slb_chatbot_pro_setup_step',
    'slb_chatbot_license_key',
    'slb_chatbot_recaptcha_secret_enc',
    'slb_chatbot_last_unans_sync_id',
    'slb_chatbot_contact_submissions',

    // LF v1 legacy keys (clean up if migration never ran)
    'lf_chatbot_settings',
    'lf_chatbot_about',
    'lf_chatbot_routes',
    'lf_chatbot_pricing',
    'lf_chatbot_booking',
    'lf_chatbot_cancellations',
    'lf_chatbot_luggage',
    'lf_chatbot_safety',
    'lf_chatbot_contact',
    'lf_chatbot_faqs',
    'lf_chatbot_api_trim',
    'lf_chatbot_anthropic_key_enc',
    'lf_chatbot_sheets_json_enc',
];

foreach ( $options as $option ) {
    delete_option( $option );
}

// ── Clear scheduled cron hooks ─────────────────────────────────────────────
$cron_hooks = [
    'dskh_model_refresh_cron',
    'dskh_live_refresh_cron',
    'dskh_lead_digest_cron',
    'dskh_license_check',
    'puc_cron_check_updates-slb-deskhub-pro',
    'dskh_report_cron',
    'dskh_sheets_cron',
    'dskh_retention_cron',
    'dskh_kb_reminder_cron',
    // session transients expire naturally — no hook needed
    // v2.5–v2.9 legacy
    'slb_frontdesk_report_cron',
    'slb_frontdesk_sheets_cron',
    'slb_frontdesk_retention_cron',
    'slb_frontdesk_kb_reminder_cron',
    'slb_frontdesk_lead_digest_cron',
    'slb_frontdesk_license_check',
    // v2.0–v2.4 legacy
    'slb_chatbot_report_cron',
    'slb_chatbot_sheets_cron',
    'slb_chatbot_retention_cron',
    'slb_chatbot_kb_reminder_cron',
    // v1.x legacy
    'lf_chatbot_report_cron',
    'lf_chatbot_sheets_cron',
    'lf_chatbot_retention_cron',
];

foreach ( $cron_hooks as $hook ) {
    wp_clear_scheduled_hook( $hook );
}

wp_unschedule_hook( 'dskh_webhook_retry' );

// ── Delete any remaining transients ───────────────────────────────────────
delete_transient( 'dskh_import_pending' );
delete_transient( 'dskh_settings_import_pending' );
delete_transient( 'slb_chatbot_import_pending' );
delete_transient( 'slb_chatbot_settings_import_pending' );
delete_transient( 'lf_chatbot_import_pending' );
delete_transient( 'dskh_show_onboarding' );
delete_transient( 'dskh_pro_deactivated_free' );
delete_transient( 'dskh_license_status' );
delete_transient( 'dskh_license_grace' );

// Note: dskh_session_count_* transients expire automatically after 24h — no manual cleanup needed.
