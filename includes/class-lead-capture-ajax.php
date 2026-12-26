<?php
defined( 'ABSPATH' ) || exit;

class DSKH_Lead_Capture_Ajax {

    public static function init(): void {
        add_action( 'wp_ajax_dskh_export_leads_csv',    [ __CLASS__, 'handle_export_csv' ] );
        add_action( 'wp_ajax_dskh_archive_lead',        [ __CLASS__, 'handle_archive_lead' ] );
        add_action( 'wp_ajax_dskh_delete_lead',         [ __CLASS__, 'handle_delete_lead' ] );
    }


    public static function handle_export_csv(): void {
        if ( ! check_admin_referer( 'slb_export_leads' ) ) {
            wp_die( 'Security check failed.' );
        }
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_die( 'Permission denied.' );
        }

        $leads = DSKH_Lead_Capture::get_leads( 5000, 0 );
        $site  = sanitize_file_name( get_bloginfo( 'name' ) );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $site . '-chat-leads-' . gmdate( 'Y-m-d' ) . '.csv"' );
        header( 'Pragma: no-cache' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fputcsv( $out, [ 'Name', 'Email', 'Phone', 'Source', 'Message', 'Page', 'Date' ] );
        foreach ( $leads as $lead ) {
            $row = [ $lead['name'], $lead['email'], $lead['phone'], $lead['source'] === 'escalation' ? 'Sent to team' : 'Lead form', $lead['message'], $lead['page_url'], $lead['created_at'] ];
            // Visitors type these values: a leading quote stops spreadsheets running them as formulas.
            fputcsv( $out, array_map( fn( $v ) => preg_match( '/^\s*[=+\-@]/', (string) $v ) ? "'" . $v : $v, $row ) );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    public static function handle_archive_lead(): void {
        check_ajax_referer( 'dskh_leads_action', 'nonce' );
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) {
            wp_send_json_error( 'Invalid lead ID.', 400 );
        }

        $ok = DSKH_Lead_Capture::archive_lead( $id );
        $ok ? wp_send_json_success() : wp_send_json_error( 'Archive failed.' );
    }

    public static function handle_delete_lead(): void {
        check_ajax_referer( 'dskh_leads_action', 'nonce' );
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) {
            wp_send_json_error( 'Invalid lead ID.', 400 );
        }

        $ok = DSKH_Lead_Capture::delete_lead( $id );
        $ok ? wp_send_json_success() : wp_send_json_error( 'Delete failed.' );
    }

}
