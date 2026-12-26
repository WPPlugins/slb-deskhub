<?php
/**
 * DSKH_Settings_Port
 *
 * Handles export and import of chatbot settings configuration.
 * Encrypted credentials (API key, Sheets JSON, reCAPTCHA secret) are excluded.
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Settings_Port {

    const EXPORT_TYPE      = 'slb-deskhub-settings';
    const IMPORT_TRANSIENT = 'dskh_settings_import_pending';
    const IMPORT_TTL       = 600;
    const MAX_IMPORT_BYTES = 2 * 1024 * 1024;

    // Never include or apply these keys — credentials stored separately or legacy plaintext.
    const EXCLUDED_KEYS = [ 'recaptcha_secret_key' ];

    // ── Export ─────────────────────────────────────────────────────────────

    public static function export(): array {
        $settings = DSKH_Settings::get_all();

        foreach ( self::EXCLUDED_KEYS as $key ) {
            unset( $settings[ $key ] );
        }

        return [
            'type'        => self::EXPORT_TYPE,
            'version'     => DSKH_VERSION,
            'site_url'    => get_bloginfo( 'url' ),
            'exported_at' => current_time( 'mysql' ),
            '_note'       => 'Encrypted credentials (AI provider keys, webhook secret, reCAPTCHA secret, Google Sheets JSON) are excluded. Re-enter them after importing.',
            'settings'    => $settings,
        ];
    }

    // ── Import ─────────────────────────────────────────────────────────────

    public static function parse_upload( array $file ): array {
        if ( empty( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
            return self::invalid( 'No file uploaded or upload error.' );
        }
        if ( ( $file['size'] ?? 0 ) > self::MAX_IMPORT_BYTES ) {
            return self::invalid( 'File exceeds the 2 MB size limit.' );
        }

        $raw = file_get_contents( $file['tmp_name'] );
        if ( $raw === false || $raw === '' ) {
            return self::invalid( 'Could not read the uploaded file.' );
        }

        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) ) {
            return self::invalid( 'File is not valid JSON.' );
        }

        $result = self::validate( $data );
        if ( ! $result['valid'] ) return $result;

        $result['preview'] = self::build_preview( $data );
        set_transient( self::IMPORT_TRANSIENT, $data, self::IMPORT_TTL );

        return $result;
    }

    public static function commit( array $ignored_keys = [] ): array {
        $data = get_transient( self::IMPORT_TRANSIENT );
        if ( ! $data ) {
            return [ 'success' => false, 'error' => 'Import session expired. Please re-upload the file.' ];
        }

        $check = self::validate( $data );
        if ( ! $check['valid'] ) {
            delete_transient( self::IMPORT_TRANSIENT );
            return [ 'success' => false, 'error' => implode( ' ', $check['errors'] ) ];
        }

        $incoming = $data['settings'] ?? [];
        foreach ( self::EXCLUDED_KEYS as $key ) {
            unset( $incoming[ $key ] );
        }
        foreach ( $ignored_keys as $key ) {
            unset( $incoming[ $key ] );
        }

        $existing = DSKH_Settings::get_all();
        $merged   = array_merge( $existing, $incoming );

        // Ensure any excluded keys from $existing are preserved untouched.
        foreach ( self::EXCLUDED_KEYS as $key ) {
            if ( array_key_exists( $key, $existing ) ) {
                $merged[ $key ] = $existing[ $key ];
            } else {
                unset( $merged[ $key ] );
            }
        }

        DSKH_Settings::save( $merged );
        delete_transient( self::IMPORT_TRANSIENT );

        return [ 'success' => true ];
    }

    // ── Private ────────────────────────────────────────────────────────────

    private static function validate( array $data ): array {
        $errors = [];

        // Accept v2.0–v2.4 exports alongside current format
        $valid_types = [ self::EXPORT_TYPE, 'slb-chatbot-settings' ];
        if ( ! in_array( $data['type'] ?? '', $valid_types, true ) ) {
            $errors[] = 'This file is not a valid DeskHub settings export.';
        }
        if ( empty( $data['version'] ) ) {
            $errors[] = 'Export version missing.';
        }
        if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
            $errors[] = 'Settings data missing or invalid.';
        }

        return [ 'valid' => empty( $errors ), 'errors' => $errors ];
    }

    private static function build_preview( array $data ): array {
        $incoming = $data['settings'] ?? [];
        foreach ( self::EXCLUDED_KEYS as $key ) {
            unset( $incoming[ $key ] );
        }

        $current   = DSKH_Settings::get_all();
        $changes   = [];
        $unchanged = 0;

        foreach ( $incoming as $key => $value ) {
            $cur = $current[ $key ] ?? '__not_set__';

            if ( $cur === '__not_set__' ) {
                $changes[] = [
                    'key'    => $key,
                    'action' => 'add',
                    'to'     => self::trim_val( $value ),
                ];
            } elseif ( (string) $cur !== (string) $value ) {
                $changes[] = [
                    'key'    => $key,
                    'action' => 'change',
                    'from'   => self::trim_val( $cur ),
                    'to'     => self::trim_val( $value ),
                ];
            } else {
                $unchanged++;
            }
        }

        return [
            'site_url'    => esc_html( $data['site_url'] ?? '' ),
            'exported_at' => esc_html( $data['exported_at'] ?? '' ),
            'version'     => esc_html( $data['version'] ?? '' ),
            'changes'     => $changes,
            'unchanged'   => $unchanged,
        ];
    }

    private static function trim_val( $value ): string {
        if ( is_array( $value ) ) return '(array)';
        $s = (string) $value;
        return strlen( $s ) > 60 ? substr( $s, 0, 57 ) . '…' : $s;
    }

    private static function invalid( string $message ): array {
        return [ 'valid' => false, 'errors' => [ $message ], 'preview' => [] ];
    }
}
