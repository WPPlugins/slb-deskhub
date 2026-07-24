<?php
/**
 * DSKH_Migration
 *
 * Handles all one-time data migrations on activation.
 *
 * Run order (each step is idempotent — safe to call repeatedly):
 *   0. slb_frontdesk_* → dskh_* (v2.5–v2.9 prefix rename — runs first)
 *   1. slb_chatbot_* → dskh_* (v2.0–v2.4 rename)
 *   2. lf_* → dskh_* (v1.x direct upgrades)
 *   3. Training sections: individual lf_ options → single JSON blob
 *   4. Misc: clear legacy cron hooks and transients
 *   5. DB table rename chain
 *   6. Set migration version flag
 *
 * Safe to call on every activation — version check exits early when already done.
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Migration {

    const MIGRATION_VERSION = '3.0.0';
    const MIGRATION_FLAG    = 'dskh_migration_version';

    public static function run(): void {
        if ( get_option( self::MIGRATION_FLAG ) === self::MIGRATION_VERSION ) {
            return;
        }

        // Step 0 runs first — existing installs have slb_frontdesk_* keys; rename them so
        // subsequent steps find dskh_* and skip correctly.
        self::migrate_v3_option_keys();

        // Step 1 must run second — ensures dskh_* keys exist before
        // subsequent steps check for them and skip.
        self::migrate_v2_option_keys();

        self::migrate_settings();
        self::migrate_encrypted_keys();
        self::migrate_training_sections();
        self::migrate_misc_options();
        self::migrate_db_table_lf();

        update_option( self::MIGRATION_FLAG, self::MIGRATION_VERSION );
    }

    // ── v2.5–v2.9 rename: slb_frontdesk_* → dskh_* ──────────────────────

    private static function migrate_v3_option_keys(): void {
        if ( ! get_option( 'slb_frontdesk_settings' ) && ! get_option( 'slb_frontdesk_sections' ) ) return;

        $keys = [
            'slb_frontdesk_settings',
            'slb_frontdesk_sections',
            'slb_frontdesk_faqs',
            'slb_frontdesk_api_trim',
            'slb_frontdesk_anthropic_key_enc',
            'slb_frontdesk_recaptcha_secret_enc',
            'slb_frontdesk_sheets_json_enc',
            'slb_frontdesk_migration_version',
            'slb_frontdesk_onboarded',
            'slb_frontdesk_onboarding_complete',
            'slb_frontdesk_setup_step',
            'slb_frontdesk_setup_complete',
            'slb_frontdesk_ever_launched',
            'slb_frontdesk_waitlist_emails',
            'slb_frontdesk_p2_notice_dismissed',
            'slb_frontdesk_pro_setup_complete',
            'slb_frontdesk_pro_setup_step',
            'slb_frontdesk_license_key',
            'slb_frontdesk_last_unans_sync_id',
            'slb_frontdesk_contact_submissions',
            'slb_frontdesk_kb_reminder_version',
        ];

        foreach ( $keys as $old_key ) {
            $new_key = str_replace( 'slb_frontdesk_', 'dskh_', $old_key );
            $value   = get_option( $old_key, null );
            if ( $value !== null && get_option( $new_key, null ) === null ) {
                update_option( $new_key, $value );
            }
            delete_option( $old_key );
        }

        // Clear old cron hooks — new hooks use dskh_ prefix
        wp_clear_scheduled_hook( 'slb_frontdesk_report_cron' );
        wp_clear_scheduled_hook( 'slb_frontdesk_sheets_cron' );
        wp_clear_scheduled_hook( 'slb_frontdesk_retention_cron' );
        wp_clear_scheduled_hook( 'slb_frontdesk_kb_reminder_cron' );
        wp_clear_scheduled_hook( 'slb_frontdesk_lead_digest_cron' );
        wp_clear_scheduled_hook( 'slb_frontdesk_license_check' );

        // DB table rename
        self::rename_table( 'slb_frontdesk_logs', 'dskh_logs' );
    }

    // ── v2.0–v2.4 rename: slb_chatbot_* → dskh_* ────────────────

    private static function migrate_v2_option_keys(): void {
        // Skip if nothing to migrate (fresh install or already done)
        if ( ! get_option( 'slb_chatbot_settings' ) ) return;

        $keys = [
            'slb_chatbot_settings',
            'slb_chatbot_sections',
            'slb_chatbot_faqs',
            'slb_chatbot_api_trim',
            'slb_chatbot_anthropic_key_enc',
            'slb_chatbot_sheets_json_enc',
            'slb_chatbot_recaptcha_secret_enc',
            'slb_chatbot_onboarded',
            'slb_chatbot_onboarding_complete',
            'slb_chatbot_setup_step',
            'slb_chatbot_setup_complete',
            'slb_chatbot_waitlist_emails',
            'dskh_p2_notice_dismissed',
            'slb_chatbot_pro_setup_complete',
            'slb_chatbot_pro_setup_step',
            'slb_chatbot_license_key',
            'slb_chatbot_last_unans_sync_id',
            'slb_chatbot_contact_submissions',
            'slb_chatbot_kb_reminder_version',
        ];

        foreach ( $keys as $old_key ) {
            $new_key = str_replace( 'slb_chatbot_', 'dskh_', $old_key );
            $value   = get_option( $old_key, null );
            if ( $value !== null && get_option( $new_key, null ) === null ) {
                update_option( $new_key, $value );
            }
            delete_option( $old_key );
        }

        // Clear old cron hooks — new hooks register on first settings save / boot check
        wp_clear_scheduled_hook( 'slb_chatbot_report_cron' );
        wp_clear_scheduled_hook( 'slb_chatbot_sheets_cron' );
        wp_clear_scheduled_hook( 'slb_chatbot_retention_cron' );
        wp_clear_scheduled_hook( 'slb_chatbot_kb_reminder_cron' );

        // Clean up v2.0 transients and orphan migration flag
        delete_transient( 'slb_chatbot_import_pending' );
        delete_transient( 'slb_chatbot_show_onboarding' );
        delete_transient( 'slb_chatbot_pro_deactivated_free' );
        delete_transient( 'slb_chatbot_license_status' );
        delete_transient( 'slb_chatbot_license_grace' );
        delete_option( 'slb_chatbot_migration_version' );

        // DB table rename: slb_chatbot_logs → dskh_logs
        self::rename_table( 'slb_chatbot_logs', 'dskh_logs' );
    }

    // ── v1.x (lf_*) → dskh_* ────────────────────────────────────

    private static function migrate_settings(): void {
        if ( get_option( 'dskh_settings' ) ) return;

        $old = get_option( 'lf_chatbot_settings', '' );
        if ( $old ) {
            update_option( 'dskh_settings', $old );
            delete_option( 'lf_chatbot_settings' );
        }
    }

    private static function migrate_encrypted_keys(): void {
        if ( ! get_option( 'dskh_anthropic_key_enc' ) ) {
            $old = get_option( 'lf_chatbot_anthropic_key_enc', '' );
            if ( $old ) update_option( 'dskh_anthropic_key_enc', $old );
        }
        delete_option( 'lf_chatbot_anthropic_key_enc' );

        if ( ! get_option( 'dskh_sheets_json_enc' ) ) {
            $old = get_option( 'lf_chatbot_sheets_json_enc', '' );
            if ( $old ) update_option( 'dskh_sheets_json_enc', $old );
        }
        delete_option( 'lf_chatbot_sheets_json_enc' );
    }

    private static function migrate_training_sections(): void {
        if ( get_option( 'dskh_sections' ) ) return;

        $about_content = get_option( 'lf_chatbot_about', '' );

        $sections = [
            [
                'key'         => 'about',
                'label'       => 'About Us',
                'icon'        => '🏢',
                'description' => 'Who your business is, who you serve, and your service area or location.',
                'placeholder' => "Tell your chatbot about your business. Include:\n\n• Business name and what you do\n• Who you serve (your target customers)\n• Where you operate (city, region, or online)\n• Your hours of operation\n• What makes you different from competitors",
                'content'     => $about_content,
                'order'       => 0,
                'built_in'    => true,
            ],
        ];

        update_option( 'dskh_sections', wp_json_encode( $sections ) );

        foreach ( [ 'about', 'routes', 'pricing', 'booking', 'cancellations', 'luggage', 'safety', 'contact' ] as $key ) {
            delete_option( 'lf_chatbot_' . $key );
        }

        if ( ! get_option( 'dskh_faqs' ) ) {
            $old_faqs = get_option( 'lf_chatbot_faqs', '[]' );
            update_option( 'dskh_faqs', $old_faqs );
        }
        delete_option( 'lf_chatbot_faqs' );

        if ( ! get_option( 'dskh_api_trim' ) ) {
            $old_trim = get_option( 'lf_chatbot_api_trim', '' );
            if ( $old_trim ) update_option( 'dskh_api_trim', $old_trim );
        }
        delete_option( 'lf_chatbot_api_trim' );
    }

    private static function migrate_misc_options(): void {
        delete_transient( 'lf_chatbot_import_pending' );
        wp_clear_scheduled_hook( 'lf_chatbot_report_cron' );
        wp_clear_scheduled_hook( 'lf_chatbot_sheets_cron' );
        wp_clear_scheduled_hook( 'lf_chatbot_retention_cron' );
    }

    // ── DB table rename: lf_chatbot_logs → dskh_logs ─────────────

    private static function migrate_db_table_lf(): void {
        self::rename_table( 'lf_chatbot_logs', 'dskh_logs' );
    }

    // ── Shared helper ──────────────────────────────────────────────────────

    private static function rename_table( string $old_suffix, string $new_suffix ): void {
        global $wpdb;
        $old_table = $wpdb->prefix . $old_suffix;
        $new_table = $wpdb->prefix . $new_suffix;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table existence check required during migration; caching would cause incorrect results
        $old_exists = (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
            DB_NAME, $old_table
        ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $new_exists = (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
            DB_NAME, $new_table
        ) );

        if ( ! $old_exists ) return;

        if ( ! $new_exists ) {
            $wpdb->query( "RENAME TABLE `{$old_table}` TO `{$new_table}`" ); // phpcs:ignore
        } else {
            $wpdb->query( "INSERT IGNORE INTO `{$new_table}` SELECT * FROM `{$old_table}`" ); // phpcs:ignore
            $wpdb->query( "DROP TABLE `{$old_table}`" ); // phpcs:ignore
        }
    }

}
