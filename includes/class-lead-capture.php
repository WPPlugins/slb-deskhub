<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- all queries operate on the plugin's own table; $table is always $wpdb->prefix + hardcoded suffix

class DSKH_Lead_Capture {

    const TABLE_SUFFIX = 'dskh_leads';

    public static function install(): void {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE_SUFFIX;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id VARCHAR(64)     NOT NULL DEFAULT '',
            name       VARCHAR(100)    NOT NULL DEFAULT '',
            email      VARCHAR(200)    NOT NULL DEFAULT '',
            phone      VARCHAR(50)     NOT NULL DEFAULT '',
            contact_by VARCHAR(10)     NOT NULL DEFAULT '',
            source     VARCHAR(20)     NOT NULL DEFAULT 'form',
            message    TEXT,
            transcript MEDIUMTEXT,
            webhook_status VARCHAR(20) NOT NULL DEFAULT '',
            page_url   VARCHAR(500)    NOT NULL DEFAULT '',
            archived   TINYINT(1)      NOT NULL DEFAULT 0,
            created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_created  (created_at),
            KEY idx_email    (email(64)),
            KEY idx_archived (archived)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // CREATE TABLE IF NOT EXISTS never adds columns to an existing table.
        $columns = $wpdb->get_col( "DESCRIBE {$table}" );
        $added   = [
            'phone'          => "VARCHAR(50) NOT NULL DEFAULT ''",
            'contact_by'     => "VARCHAR(10) NOT NULL DEFAULT ''",
            'source'         => "VARCHAR(20) NOT NULL DEFAULT 'form'",
            'message'        => 'TEXT',
            'transcript'     => 'MEDIUMTEXT',
            'webhook_status' => "VARCHAR(20) NOT NULL DEFAULT ''",
        ];
        foreach ( $added as $column => $definition ) {
            if ( ! in_array( $column, $columns, true ) ) {
                $wpdb->query( "ALTER TABLE {$table} ADD COLUMN {$column} {$definition}" );
            }
        }
    }

    // $extra: phone, contact_by, source ('form' | 'escalation'), message, transcript.
    public static function save( string $session_id, string $name, string $email, string $page_url, array $extra = [] ): int {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        $wpdb->insert( $table, [
            'session_id' => sanitize_text_field( substr( $session_id, 0, 64 ) ),
            'name'       => sanitize_text_field( mb_substr( $name, 0, 100 ) ),
            'email'      => sanitize_email( substr( $email, 0, 200 ) ),
            'page_url'   => sanitize_text_field( substr( $page_url, 0, 500 ) ),
            'created_at' => current_time( 'mysql' ),
            'phone'      => sanitize_text_field( mb_substr( $extra['phone'] ?? '', 0, 50 ) ),
            'contact_by' => sanitize_key( $extra['contact_by'] ?? '' ),
            'source'     => sanitize_key( $extra['source'] ?? 'form' ),
            'message'    => sanitize_textarea_field( mb_substr( $extra['message'] ?? '', 0, 2000 ) ),
            'transcript' => sanitize_textarea_field( mb_substr( $extra['transcript'] ?? '', 0, 50000 ) ),
        ], '%s' );

        return (int) $wpdb->insert_id;
    }

    public static function get_lead( int $id ): ?array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
    }


    public static function get_leads( int $limit = 100, int $offset = 0, bool $include_archived = false ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return [];
        }

        $where = $include_archived ? '' : 'WHERE archived = 0';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table and $where are hardcoded constants, never user input
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT id, name, email, phone, source, message, transcript, webhook_status, page_url, archived, created_at FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $limit, $offset
        ), ARRAY_A ) ?: [];
    }

    public static function get_count( bool $include_archived = false ): int {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return 0;
        }

        $where = $include_archived ? '' : 'WHERE archived = 0';
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table and $where are internally constructed
    }

    public static function archive_lead( int $id ): bool {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        return $wpdb->update( $table, [ 'archived' => 1 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] ) !== false;
    }

    public static function delete_lead( int $id ): bool {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        return $wpdb->delete( $table, [ 'id' => $id ], [ '%d' ] ) !== false;
    }

}
