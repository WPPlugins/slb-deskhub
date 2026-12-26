<?php
/**
 * DSKH_Settings_Ajax
 *
 * AJAX endpoints for the DeskHub Settings admin page.
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Settings_Ajax {

    public static function init(): void {
        add_action( 'wp_ajax_dskh_save_settings',              [ __CLASS__, 'handle_save_settings' ] );
        add_action( 'wp_ajax_dskh_save_api_key',               [ __CLASS__, 'handle_save_api_key' ] );
        add_action( 'wp_ajax_dskh_utilization',                [ __CLASS__, 'handle_utilization' ] );
        add_action( 'wp_ajax_dskh_export_settings',            [ __CLASS__, 'handle_export_settings' ] );
        add_action( 'wp_ajax_dskh_import_settings_preview',    [ __CLASS__, 'handle_import_settings_preview' ] );
        add_action( 'wp_ajax_dskh_import_settings_commit',     [ __CLASS__, 'handle_import_settings_commit' ] );
        add_action( 'wp_ajax_dskh_dismiss_onboarding',         [ __CLASS__, 'handle_dismiss_onboarding' ] );
        add_action( 'wp_ajax_dskh_update_setup_step',          [ __CLASS__, 'handle_update_setup_step' ] );
        add_action( 'wp_ajax_dskh_subscribe_waitlist',         [ __CLASS__, 'handle_subscribe_waitlist' ] );
        add_action( 'wp_ajax_dskh_contact_form',               [ __CLASS__, 'handle_contact_form' ] );
        add_action( 'wp_ajax_dskh_toggle_save',                 [ __CLASS__, 'handle_toggle_save' ] );
    }

    private static function verify(): void {
        if ( ! check_ajax_referer( 'dskh_settings_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }
    }

    // ── General settings ───────────────────────────────────────────────────

    public static function handle_save_settings(): void {
        self::verify();

        $data = isset( $_POST['settings'] ) ? json_decode( wp_unslash( $_POST['settings'] ), true ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by self::verify(); JSON decoded and individual keys sanitized on read

        if ( ! is_array( $data ) ) {
            wp_send_json_error( [ 'message' => 'Invalid data.' ], 400 );
        }


        $existing = DSKH_Settings::get_all();
        $merged   = array_merge( $existing, $data );

        DSKH_Settings::save( $merged );

        if ( ( $merged['widget_enabled'] ?? '' ) === '1' ) {
            update_option( 'dskh_ever_launched', '1', false );
        }

        if ( class_exists( 'DSKH_Usage' ) ) {
            DSKH_Usage::install();
        }

        wp_send_json_success( [ 'message' => 'Settings saved.' ] );
    }

    // ── AI provider + API key ──────────────────────────────────────────────

    // Switches provider only together with a usable key, so the live chat never points at a provider without one.
    public static function handle_save_api_key(): void {
        self::verify();

        $provider = sanitize_key( wp_unslash( $_POST['provider'] ?? 'anthropic' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        if ( ! isset( DSKH_AI::PROVIDERS[ $provider ] ) ) {
            wp_send_json_error( [ 'message' => 'Unknown AI provider.' ], 400 );
        }

        $key = sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        if ( $key !== '' && ! DSKH_Settings::ai_key_via_config( $provider ) ) {
            DSKH_Settings::save_ai_api_key( $provider, $key );
        } elseif ( ! DSKH_Settings::ai_key_is_set( $provider ) ) {
            wp_send_json_error( [ 'message' => 'No key provided.' ], 400 );
        }

        DSKH_Settings::save( [ 'ai_provider' => $provider ] + DSKH_Settings::get_all() );
        $verified = DSKH_Models::refresh();
        $name     = DSKH_AI::info( $provider )['short'];

        wp_send_json_success( [
            'encrypted' => DSKH_Crypto::is_available(),
            'verified'  => $verified,
            'message'   => $verified
                ? "{$name} accepted the key and now answers your chat."
                : "Saved, but {$name} did not confirm this key. Check that it is correct and that billing is set up.",
        ] );
    }

    // ── Google Sheets JSON ─────────────────────────────────────────────────


    // ── Utilization chart ──────────────────────────────────────────────────

    public static function handle_utilization(): void {
        self::verify();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        $since = isset( $_POST['since'] ) ? sanitize_text_field( wp_unslash( $_POST['since'] ) ) : '';
        $until = isset( $_POST['until'] ) ? sanitize_text_field( wp_unslash( $_POST['until'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ) {
            wp_send_json_error( [ 'message' => 'Invalid date format. Expected YYYY-MM-DD.' ], 400 );
        }

        if ( ! class_exists( 'DSKH_Usage' ) ) {
            wp_send_json_error( [ 'message' => 'Usage class not available.' ], 500 );
        }

        try {
            $data = DSKH_Usage::get_utilization_data( $since . ' 00:00:00', $until . ' 23:59:59' );
            wp_send_json_success( $data );
        } catch ( \Throwable $e ) {
            wp_send_json_error( [ 'message' => 'Query error: ' . $e->getMessage() ], 500 );
        }
    }

    // ── Sheets test ────────────────────────────────────────────────────────


    // ── Settings export ────────────────────────────────────────────────────

    public static function handle_export_settings(): void {
        self::verify();

        $payload  = DSKH_Settings_Port::export();
        $json     = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        $site     = sanitize_title( (string) wp_parse_url( get_bloginfo( 'url' ), PHP_URL_HOST ) );
        $date     = gmdate( 'Y-m-d' );
        $filename = "slb-deskhub-settings-{$site}-{$date}.json";

        wp_send_json_success( [ 'json' => $json, 'filename' => $filename ] );
    }

    // ── Settings import preview ────────────────────────────────────────────

    public static function handle_import_settings_preview(): void {
        self::verify();

        $file   = $_FILES['file'] ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by self::verify(); file array validated in parse_upload()
        $result = DSKH_Settings_Port::parse_upload( $file );

        if ( ! $result['valid'] ) {
            wp_send_json_error( [ 'message' => implode( ' ', $result['errors'] ) ] );
        }

        wp_send_json_success( $result['preview'] );
    }

    // ── Settings import commit ─────────────────────────────────────────────

    public static function handle_import_settings_commit(): void {
        self::verify();

        $ignored_raw  = sanitize_text_field( wp_unslash( $_POST['ignored_keys'] ?? '[]' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        $ignored_keys = json_decode( $ignored_raw, true );
        $ignored_keys = is_array( $ignored_keys ) ? array_map( 'sanitize_key', $ignored_keys ) : [];

        $result = DSKH_Settings_Port::commit( $ignored_keys );

        if ( ! $result['success'] ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }

        wp_send_json_success( [ 'message' => 'Settings imported successfully.' ] );
    }

    // ── Dismiss onboarding ─────────────────────────────────────────────────

    public static function handle_dismiss_onboarding(): void {
        self::verify();
        update_option( 'dskh_onboarding_complete', '1' );
        wp_send_json_success();
    }


    // ── Setup step advancement ─────────────────────────────────────────────

    public static function handle_update_setup_step(): void {
        self::verify();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce verified by self::verify(); all values cast to int/bool
        $step    = (int) wp_unslash( $_POST['step'] ?? 0 );
        $reset   = ! empty( $_POST['reset'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $back    = ! empty( $_POST['back'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $current = (int) get_option( 'dskh_setup_step', 0 );

        if ( $reset ) {
            update_option( 'dskh_setup_step', 0 );
            update_option( 'dskh_setup_complete', '0' );
            wp_send_json_success( [ 'step' => 0 ] );
        }

        if ( $back ) {
            $new_step = max( 0, min( 5, $step ) );
            update_option( 'dskh_setup_step', $new_step );
            wp_send_json_success( [ 'step' => $new_step ] );
        }

        // Never regress — only advance
        if ( $step > $current ) {
            update_option( 'dskh_setup_step', $step );
        }

        if ( $step >= 6 ) {
            update_option( 'dskh_setup_complete', '1' );
        }

        wp_send_json_success( [ 'step' => max( $step, $current ) ] );
    }

    // ── Force Sheets sync ──────────────────────────────────────────────────


    // ── Toggle auto-save ──────────────────────────────────────────────────

    public static function handle_toggle_save(): void {
        self::verify();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        $key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
        $val = ( isset( $_POST['value'] ) && $_POST['value'] === '1' ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $allowed = [
            'widget_enabled', 'fab_show_chat', 'fab_show_sms', 'fab_show_email', 'fab_show_faq',
            'kb_only_mode', 'rate_limit_enabled', 'escalation_enabled',
            'report_enabled',
        ];

        if ( ! in_array( $key, $allowed, true ) ) {
            wp_send_json_error( [ 'message' => 'Invalid key.' ], 400 );
        }

        $settings         = DSKH_Settings::get_all();
        $settings[ $key ] = $val;
        DSKH_Settings::save( $settings );

        if ( $key === 'widget_enabled' && $val === '1' ) {
            update_option( 'dskh_ever_launched', '1', false );
        }

        wp_send_json_success( [ 'message' => 'Saved.' ] );
    }

    // ── Pro waitlist subscription ──────────────────────────────────────────

    public static function handle_subscribe_waitlist(): void {
        if ( ! check_ajax_referer( 'dskh_waitlist_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }

        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        if ( ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => 'Please enter a valid email address.' ], 400 );
        }

        $list = get_option( 'dskh_waitlist_emails', [] );
        if ( ! is_array( $list ) ) {
            $list = [];
        }

        if ( in_array( $email, $list, true ) ) {
            wp_send_json_success( [ 'message' => "You're already on the list - we'll be in touch!" ] );
            return;
        }

        $list[] = $email;
        update_option( 'dskh_waitlist_emails', $list, false );

        // Push to SLB Admin waitlist log (non-blocking)
        wp_remote_post( 'https://spartanlogicbuilders.com/wp-json/slb/v1/waitlist', [
            'body'       => [
                'email'  => $email,
                'plugin' => 'dskh-hub',
            ],
            'timeout'    => 10,
            'blocking'   => false,
            'user-agent' => 'DeskHub/' . DSKH_VERSION . ' (WordPress)',
        ] );

        wp_mail(
            'info@spartanlogicbuilders.com',
            '[Waitlist] New Pro signup - DeskHub',
            "New waitlist signup:\n\nEmail: {$email}\nSite: " . home_url() . "\nDate: " . current_time( 'Y-m-d H:i:s' ),
            [ 'Content-Type: text/plain; charset=UTF-8' ]
        );

        wp_send_json_success( [ 'message' => "You're on the list - thank you for being part of it!" ] );
    }

    // ── In-browser contact / bug report form ───────────────────────────────

    public static function handle_contact_form(): void {
        if ( ! check_ajax_referer( 'dskh_contact_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }

        $current_user   = wp_get_current_user();
        $expected_email = sanitize_email( $current_user->user_email );

        $type    = isset( $_POST['type'] )    ? sanitize_key( wp_unslash( $_POST['type'] ) )               : 'feedback';
        $email   = isset( $_POST['email'] )   ? sanitize_email( wp_unslash( $_POST['email'] ) )             : '';
        $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) )  : '';

        if ( $email !== $expected_email ) {
            wp_send_json_error( [ 'message' => 'Email does not match your account.' ] );
        }
        if ( strlen( $message ) < 10 ) {
            wp_send_json_error( [ 'message' => 'Message is too short - please add more detail.' ] );
        }

        $type_labels = [ 'bug' => 'Bug Report', 'feature' => 'Feature Request' ];
        $type_label  = $type_labels[ $type ] ?? 'Feedback';
        $ticket_id   = 'SLB-' . strtoupper( substr( md5( uniqid( '', true ) ), 0, 6 ) );
        $timestamp   = current_time( 'Y-m-d H:i:s' );

        // Store submission before mailing — primary record, no data loss on mail failure
        $submissions = get_option( 'dskh_contact_submissions', [] );
        if ( ! is_array( $submissions ) ) $submissions = [];
        $submissions[] = [
            'ticket'    => $ticket_id,
            'type'      => $type_label,
            'email'     => $email,
            'message'   => $message,
            'site'      => home_url(),
            'version'   => DSKH_VERSION,
            'timestamp' => $timestamp,
        ];
        update_option( 'dskh_contact_submissions', $submissions, false );


        // Notify SLB
        $slb_subject = "[{$ticket_id}] [{$type_label}] DeskHub v" . DSKH_VERSION;
        $slb_body    = "Ticket: {$ticket_id}\nType: {$type_label}\nFrom: {$email}\nSite: " . home_url() . "\nDate: {$timestamp}\n\n{$message}";
        wp_mail(
            'info@spartanlogicbuilders.com',
            $slb_subject,
            $slb_body,
            [ 'Reply-To: ' . $email, 'Content-Type: text/plain; charset=UTF-8' ]
        );

        // Confirmation to submitter
        $conf_subject = "[{$ticket_id}] {$type_label} Received - DeskHub";
        $conf_body    = "Hi,\n\nWe received your submission. Here is a copy for your records.\n\nTicket: {$ticket_id}\nType: {$type_label}\nDate: {$timestamp}\n\n--- Your Message ---\n{$message}\n--------------------\n\nWe will reply to this email within 1-2 business days.\n\nSpartan Logic Builders\ninfo@spartanlogicbuilders.com";
        wp_mail(
            $email,
            $conf_subject,
            $conf_body,
            [ 'From: DeskHub <info@spartanlogicbuilders.com>', 'Content-Type: text/plain; charset=UTF-8' ]
        );

        wp_send_json_success( [ 'message' => "Submitted! Your ticket is {$ticket_id}. We will reply to {$email} within 1-2 business days." ] );
    }
}
