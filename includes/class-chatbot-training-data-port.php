<?php
/**
 * DSKH_Training_Data_Port
 *
 * Handles export and import of the chatbot knowledge base training data.
 * Version 2.0 format supports dynamic sections (JSON blob).
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Training_Data_Port {

    const EXPORT_VERSION   = '2.0.0';
    const EXPORT_TYPE      = 'dskh-training';
    const IMPORT_TRANSIENT = 'dskh_import_pending';
    const IMPORT_TTL       = 600;
    const MAX_IMPORT_BYTES = 5 * 1024 * 1024;

    // ── Export ─────────────────────────────────────────────────────────────

    public static function export(): array {
        $sections     = DSKH_Training::get_sections();
        $section_data = [];
        foreach ( $sections as $s ) {
            $section_data[] = [
                'key'         => $s['key'],
                'label'       => $s['label'],
                'icon'        => $s['icon'] ?? '📄',
                'description' => $s['description'] ?? '',
                'placeholder' => $s['placeholder'] ?? '',
                'content'     => $s['content'] ?? '',
                'order'       => $s['order'] ?? 0,
                'built_in'    => ! empty( $s['built_in'] ),
            ];
        }

        return [
            'type'        => self::EXPORT_TYPE,
            'version'     => self::EXPORT_VERSION,
            'site_url'    => get_bloginfo( 'url' ),
            'exported_at' => current_time( 'mysql' ),
            'sections'    => $section_data,
            'faqs'        => DSKH_Training::load_faqs(),
            'api_trim'    => DSKH_Training::load_api_trim(),
        ];
    }

    public static function stream_download(): void {
        $payload  = self::export();
        $json     = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        $site     = sanitize_title( (string) wp_parse_url( get_bloginfo( 'url' ), PHP_URL_HOST ) );
        $date     = gmdate( 'Y-m-d' );
        $filename = "dskh-training-{$site}-{$date}.json";

        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $json ) );
        header( 'Cache-Control: no-store, no-cache' );
        header( 'Pragma: no-cache' );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded, streaming as file download
        exit;
    }

    // ── Import ─────────────────────────────────────────────────────────────

    public static function parse_upload( array $file ): array {
        if ( empty( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
            return self::invalid( 'No file uploaded or upload error.' );
        }
        if ( ( $file['size'] ?? 0 ) > self::MAX_IMPORT_BYTES ) {
            return self::invalid( 'File exceeds the 5 MB size limit.' );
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

    public static function commit(): array {
        $data = get_transient( self::IMPORT_TRANSIENT );
        if ( ! $data ) {
            return [ 'success' => false, 'error' => 'Import session expired. Please re-upload the file.' ];
        }

        $check = self::validate( $data );
        if ( ! $check['valid'] ) {
            delete_transient( self::IMPORT_TRANSIENT );
            return [ 'success' => false, 'error' => implode( ' ', $check['errors'] ) ];
        }

        $counts = self::write( $data );
        delete_transient( self::IMPORT_TRANSIENT );

        return [ 'success' => true, 'counts' => $counts ];
    }

    // ── Private ────────────────────────────────────────────────────────────

    private static function validate( array $data ): array {
        $errors = [];
        $type   = $data['type'] ?? '';

        // Accept v1, v2.0–v2.4, and current export formats
        $valid_types = [ self::EXPORT_TYPE, 'slb-chatbot-training', 'lf-chatbot-training' ];
        if ( ! in_array( $type, $valid_types, true ) ) {
            $errors[] = 'This file is not a valid DeskHub training export.';
        }
        if ( empty( $data['version'] ) ) {
            $errors[] = 'Export version missing.';
        }
        // v2 uses 'sections' array; v1 used individual section keys in 'sections' hash
        if ( ! isset( $data['sections'] ) ) {
            $errors[] = 'Sections data missing.';
        }
        if ( empty( $errors ) && ! self::has_valid_shape( $data ) ) {
            $errors[] = 'This file is damaged or was edited incorrectly: every section and FAQ must be plain text.';
        }

        return [ 'valid' => empty( $errors ), 'errors' => $errors ];
    }

    // trim() and array_filter() throw on the wrong type, so reject malformed files before preview or import.
    private static function has_valid_shape( array $data ): bool {
        $is_text = fn( $v ) => $v === null || is_scalar( $v );

        foreach ( [ 'version', 'site_url', 'exported_at', 'api_trim' ] as $key ) {
            if ( ! $is_text( $data[ $key ] ?? null ) ) return false;
        }
        if ( ! is_array( $data['sections'] ) || ! is_array( $data['faqs'] ?? [] ) ) return false;

        $is_v2 = isset( $data['sections'][0]['key'] );
        foreach ( $data['sections'] as $section ) {
            if ( $is_v2 !== is_array( $section ) ) return false;
            foreach ( (array) $section as $value ) {
                if ( ! $is_text( $value ) ) return false;
            }
        }
        foreach ( $data['faqs'] ?? [] as $faq ) {
            if ( ! is_array( $faq ) || ! $is_text( $faq['q'] ?? null ) || ! $is_text( $faq['a'] ?? null ) ) return false;
        }
        return true;
    }

    private static function build_preview( array $data ): array {
        $changes   = [];
        $no_change = [];

        // Detect format version
        $is_v2 = is_array( $data['sections'] ) && isset( $data['sections'][0] ) && isset( $data['sections'][0]['key'] );

        $current_sections = DSKH_Training::get_sections();
        $current_map      = [];
        foreach ( $current_sections as $s ) {
            $current_map[ $s['key'] ] = $s;
        }

        if ( $is_v2 ) {
            foreach ( $data['sections'] as $incoming_s ) {
                $key      = sanitize_key( $incoming_s['key'] ?? '' );
                $label    = $incoming_s['label'] ?? $key;
                $content  = trim( $incoming_s['content'] ?? '' );
                $current  = trim( $current_map[ $key ]['content'] ?? '' );

                if ( $content === '' ) {
                    $no_change[] = [ 'label' => $label, 'reason' => 'empty in file — skipped' ];
                } elseif ( $content === $current ) {
                    $no_change[] = [ 'label' => $label, 'reason' => 'identical — no change' ];
                } else {
                    $word_count = str_word_count( $content );
                    $is_new     = ! isset( $current_map[ $key ] );
                    $changes[]  = [
                        'label'  => $label,
                        'action' => $is_new ? 'add' : 'replace',
                        'detail' => $word_count . ' word' . ( $word_count !== 1 ? 's' : '' ) . ( $is_new ? ' (new section)' : '' ),
                    ];
                }
            }
        } else {
            // v1 format: sections is a key→content hash
            foreach ( $data['sections'] as $key => $content ) {
                $key     = sanitize_key( $key );
                $content = trim( (string) $content );
                $current = trim( $current_map[ $key ]['content'] ?? '' );
                $label   = $current_map[ $key ]['label'] ?? ucfirst( str_replace( '_', ' ', $key ) );

                if ( $content === '' ) {
                    $no_change[] = [ 'label' => $label, 'reason' => 'empty in file — skipped' ];
                } elseif ( $content === $current ) {
                    $no_change[] = [ 'label' => $label, 'reason' => 'identical — no change' ];
                } else {
                    $word_count = str_word_count( $content );
                    $changes[]  = [
                        'label'  => $label,
                        'action' => $current === '' ? 'add' : 'replace',
                        'detail' => $word_count . ' word' . ( $word_count !== 1 ? 's' : '' ),
                    ];
                }
            }
        }

        // FAQs
        $incoming_faqs = $data['faqs'] ?? [];
        $faq_count     = count( array_filter( $incoming_faqs, fn( $f ) => ! empty( $f['q'] ) ) );
        $current_faqs  = DSKH_Training::load_faqs();

        if ( $faq_count > 0 ) {
            $changes[] = [
                'label'  => 'FAQs',
                'action' => 'replace',
                'detail' => $faq_count . ' entr' . ( $faq_count !== 1 ? 'ies' : 'y' )
                          . ' (currently ' . count( $current_faqs ) . ')',
            ];
        } else {
            $no_change[] = [ 'label' => 'FAQs', 'reason' => 'none in file — skipped' ];
        }


        return [
            'site_url'    => esc_html( $data['site_url'] ?? '' ),
            'exported_at' => esc_html( $data['exported_at'] ?? '' ),
            'version'     => esc_html( $data['version'] ?? '' ),
            'changes'     => $changes,
            'no_change'   => $no_change,
        ];
    }

    private static function write( array $data ): array {
        $counts = [
            'sections_written' => 0,
            'sections_skipped' => 0,
            'faqs_written'     => 0,
            'trim_written'     => false,
        ];

        $is_v2 = is_array( $data['sections'] ) && isset( $data['sections'][0] ) && isset( $data['sections'][0]['key'] );

        $current_sections = DSKH_Training::get_sections();
        $current_map      = [];
        foreach ( $current_sections as $s ) {
            $current_map[ $s['key'] ] = $s;
        }

        if ( $is_v2 ) {
            foreach ( $data['sections'] as $incoming_s ) {
                $key     = sanitize_key( $incoming_s['key'] ?? '' );
                $content = trim( $incoming_s['content'] ?? '' );
                if ( $content === '' ) { $counts['sections_skipped']++; continue; }

                if ( isset( $current_map[ $key ] ) ) {
                    DSKH_Training::save_section_content( $key, $content );
                } else {
                    // New section from import — create schema then set content
                    DSKH_Training::add_section( [
                        'key'         => $key,
                        'label'       => sanitize_text_field( $incoming_s['label'] ?? $key ),
                        'icon'        => sanitize_text_field( $incoming_s['icon'] ?? '📄' ),
                        'description' => sanitize_text_field( $incoming_s['description'] ?? '' ),
                        'placeholder' => sanitize_textarea_field( $incoming_s['placeholder'] ?? '' ),
                    ] );
                    DSKH_Training::save_section_content( $key, $content );
                }
                $counts['sections_written']++;
            }
        } else {
            // v1 format: sections is a key→content hash; no label/icon metadata in file
            foreach ( $data['sections'] as $key => $content ) {
                $key     = sanitize_key( $key );
                $content = trim( (string) $content );
                if ( $content === '' ) { $counts['sections_skipped']++; continue; }

                if ( ! isset( $current_map[ $key ] ) ) {
                    // Section doesn't exist yet — create schema with label derived from key
                    DSKH_Training::add_section( [
                        'key'   => $key,
                        'label' => ucwords( str_replace( [ '_', '-' ], ' ', $key ) ),
                    ] );
                }

                if ( DSKH_Training::save_section_content( $key, $content ) ) {
                    $counts['sections_written']++;
                } else {
                    $counts['sections_skipped']++;
                }
            }
        }

        // FAQs
        $faqs       = $data['faqs'] ?? [];
        $valid_faqs = array_filter( $faqs, fn( $f ) => ! empty( $f['q'] ) );
        if ( ! empty( $valid_faqs ) ) {
            DSKH_Training::save_faqs( array_values( $valid_faqs ) );
            $counts['faqs_written'] = count( $valid_faqs );
        }


        return $counts;
    }

    private static function invalid( string $message ): array {
        return [ 'valid' => false, 'errors' => [ $message ], 'preview' => [] ];
    }
}
