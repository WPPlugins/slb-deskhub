<?php
/**
 * DSKH_Training_Ajax
 *
 * AJAX handler for the Chatbot Training admin page.
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Training_Ajax {

    public static function init(): void {
        foreach ( [
            'dskh_save_section',
            'dskh_save_faqs',
            'dskh_get_score',
        ] as $action ) {
            add_action( 'wp_ajax_' . $action, [ __CLASS__, 'handle' ] );
        }

        add_action( 'wp_ajax_dskh_export_training',    [ __CLASS__, 'handle_export' ] );
        add_action( 'wp_ajax_dskh_export_faqs_csv',   [ __CLASS__, 'handle_export_faqs_csv' ] );
        add_action( 'wp_ajax_dskh_bulk_import_faqs',  [ __CLASS__, 'handle_bulk_import_faqs_upload' ] );
        add_action( 'wp_ajax_dskh_import_preview',    [ __CLASS__, 'handle_import_preview' ] );
        add_action( 'wp_ajax_dskh_import_commit',     [ __CLASS__, 'handle_import_commit' ] );
        add_action( 'wp_ajax_dskh_wc_import_preview', [ __CLASS__, 'handle_wc_import_preview' ] );
        add_action( 'wp_ajax_dskh_wc_import_commit',  [ __CLASS__, 'handle_wc_import_commit' ] );
    }

    private static function verify(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }
    }

    public static function handle(): void {
        self::verify();

        $action = sanitize_key( $_POST['action'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above

        switch ( $action ) {
            case 'dskh_save_section':
                self::handle_save_section();
                break;
            case 'dskh_save_faqs':
                self::handle_save_faqs();
                break;
            case 'dskh_get_score':
                self::handle_get_score();
                break;
            default:
                wp_send_json_error( [ 'message' => 'Unknown action.' ], 400 );
        }
    }

    private static function handle_save_section(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by self::verify() in the dispatcher
        $key     = sanitize_key( $_POST['section_key'] ?? '' );
        $content = sanitize_textarea_field( wp_unslash( $_POST['content'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $saved = DSKH_Training::save_section_content( $key, $content );
        if ( $saved ) {
            $score = DSKH_Training::score();
            wp_send_json_success( [ 'message' => 'Section saved.', 'score' => $score ] );
        } else {
            wp_send_json_error( [ 'message' => 'Invalid section key.' ], 400 );
        }
    }

    private static function handle_save_faqs(): void {
        $raw  = wp_unslash( $_POST['faqs'] ?? '[]' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by dispatcher; JSON decoded and each entry sanitized below
        $faqs = json_decode( $raw, true );

        if ( ! is_array( $faqs ) ) {
            wp_send_json_error( [ 'message' => 'Invalid FAQ data.' ], 400 );
        }

        DSKH_Training::save_faqs( $faqs );
        $score = DSKH_Training::score();
        wp_send_json_success( [ 'message' => 'FAQs saved.', 'score' => $score ] );
    }

    private static function handle_get_score(): void {
        wp_send_json_success( DSKH_Training::score() );
    }


    // ── Export ─────────────────────────────────────────────────────────────

    public static function handle_export(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Security check failed.', 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }
        DSKH_Training_Data_Port::stream_download();
    }

    // ── Import ─────────────────────────────────────────────────────────────

    public static function handle_import_preview(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }

        $file   = $_FILES['import_file'] ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_ajax_referer() above; file array validated (error code, size, content) in parse_upload()
        $result = DSKH_Training_Data_Port::parse_upload( $file );

        if ( ! $result['valid'] ) {
            wp_send_json_error( [ 'message' => implode( ' ', $result['errors'] ) ] );
        }

        wp_send_json_success( $result['preview'] );
    }

    public static function handle_import_commit(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }

        $result = DSKH_Training_Data_Port::commit();

        if ( ! $result['success'] ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }

        wp_send_json_success( [
            'message' => 'Import complete.',
            'counts'  => $result['counts'],
        ] );
    }
    // ── FAQ Bulk Import (CSV) ─────────────────────────────────────────────

    public static function handle_bulk_import_faqs_upload(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }

        $file = $_FILES['faq_csv'] ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_ajax_referer() above; file array validated (error code, size) immediately below
        if ( empty( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
            wp_send_json_error( [ 'message' => 'No file uploaded or upload error.' ] );
        }

        if ( ( $file['size'] ?? 0 ) > 2 * 1024 * 1024 ) {
            wp_send_json_error( [ 'message' => 'File exceeds 2 MB limit.' ] );
        }

        $content = file_get_contents( $file['tmp_name'] );
        if ( $content === false ) {
            wp_send_json_error( [ 'message' => 'Could not read file.' ] );
        }

        // Detect and strip UTF-8 BOM
        $content = ltrim( $content, "\xEF\xBB\xBF" );

        $lines  = preg_split( '/\r?\n/', trim( $content ) );
        $faqs   = [];
        $skipped = 0;

        foreach ( $lines as $i => $line ) {
            if ( trim( $line ) === '' ) continue;
            // Parse CSV — handle quoted fields
            $cols = str_getcsv( $line );
            if ( count( $cols ) < 2 ) { $skipped++; continue; }

            $q = trim( sanitize_textarea_field( $cols[0] ) );
            $a = trim( sanitize_textarea_field( $cols[1] ) );

            // Skip header rows matching the standard template format
            if ( preg_match( '/^(q[-_\s]?question|question)$/i', $q ) ) { continue; }

            if ( empty( $q ) ) { $skipped++; continue; }

            $faqs[] = [ 'q' => $q, 'a' => $a ];
        }

        if ( empty( $faqs ) ) {
            wp_send_json_error( [ 'message' => 'No valid Q&A pairs found in file. Expected format: Question,Answer (one per line, CSV).' ] );
        }

        $mode     = sanitize_key( $_POST['import_mode'] ?? 'append' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_ajax_referer() called above
        $existing = ( $mode === 'replace' ) ? [] : DSKH_Training::load_faqs();

        if ( $mode === 'replace' ) {
            DSKH_Training::save_faqs( $faqs );
            $total_saved = count( $faqs );
        } else {
            $merged      = array_merge( $existing, $faqs );
            DSKH_Training::save_faqs( $merged );
            $total_saved = count( $merged );
        }

        $score = DSKH_Training::score();

        wp_send_json_success( [
            'message' => count( $faqs ) . ' FAQ' . ( count( $faqs ) !== 1 ? 's' : '' ) . ' imported'
                . ( $skipped > 0 ? " ({$skipped} rows skipped — missing data)" : '' ) . '.',
            'count'   => count( $faqs ),
            'total'   => $total_saved,
            'skipped' => $skipped,
            'score'   => $score,
        ] );
    }

    // ── FAQ CSV Export ────────────────────────────────────────────────────

    public static function handle_export_faqs_csv(): void {
        if ( ! check_ajax_referer( 'dskh_training_nonce', 'nonce', false ) ) {
            wp_die( 'Security check failed.', '', [ 'response' => 403 ] );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_die( 'Permission denied.', '', [ 'response' => 403 ] );
        }

        $faqs     = DSKH_Training::load_faqs();
        $filename = 'chat-training-faq-' . gmdate( 'Y-m-d' ) . '.csv';

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Excel
        fputcsv( $out, [ 'Q-Question', 'A-Answer' ] );
        foreach ( $faqs as $faq ) {
            fputcsv( $out, [ $faq['q'] ?? '', $faq['a'] ?? '' ] );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    // ── WooCommerce Import ─────────────────────────────────────────────────

    public static function handle_wc_import_preview(): void {
        self::verify();
        $result = DSKH_Training::wc_import_preview();
        if ( $result['success'] ) {
            wp_send_json_success( $result );
        } else {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }
    }

    public static function handle_wc_import_commit(): void {
        self::verify();
        $content = sanitize_textarea_field( wp_unslash( $_POST['content'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via self::verify() above
        if ( empty( $content ) ) {
            wp_send_json_error( [ 'message' => 'No content provided.' ], 400 );
        }
        $saved = DSKH_Training::wc_import_commit( $content );
        if ( $saved ) {
            wp_send_json_success( [
                'message' => 'Products & Services section updated.',
                'score'   => DSKH_Training::score(),
            ] );
        } else {
            wp_send_json_error( [ 'message' => 'Could not save section content.' ] );
        }
    }

}
