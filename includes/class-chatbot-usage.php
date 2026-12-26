<?php
/**
 * DSKH_Usage
 *
 * Logs each chatbot API interaction to a custom DB table and provides:
 *  - Cost calculation (list prices, see DSKH_AI)
 *  - Period-based spend tracking with configurable limits
 *  - Threshold alerting via email
 *  - Fallback enforcement when limit is reached
 *  - Data retrieval for the Reports system
 *
 * Developed by Spartan Logic Builders.
 *
 * Table: {prefix}dskh_logs
 *
 * Cost estimate uses list prices per 1M tokens for the selected model family (current generation).
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- all queries operate on the plugin's own table; $table is always $wpdb->prefix + hardcoded suffix; real-time analytics cannot be cached

class DSKH_Usage {

    const TABLE_SUFFIX      = 'dskh_logs';

    // ── Schema ─────────────────────────────────────────────────────────────

    public static function install(): void {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE_SUFFIX;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id      VARCHAR(64)     NOT NULL DEFAULT '',
            created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            input_tokens    INT UNSIGNED    NOT NULL DEFAULT 0,
            output_tokens   INT UNSIGNED    NOT NULL DEFAULT 0,
            estimated_cost  DECIMAL(10,6)   NOT NULL DEFAULT 0.000000,
            question        TEXT,
            answer          TEXT,
            was_answered    TINYINT(1)      NOT NULL DEFAULT 1,
            topic_hint      VARCHAR(100)    NOT NULL DEFAULT '',
            page_url        VARCHAR(500)    NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY idx_created (created_at),
            KEY idx_session (session_id),
            KEY idx_unanswered (was_answered, id)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // dbDelta doesn't reliably add columns to existing tables — explicit guard
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL on plugin's own table; $table is $wpdb->prefix + hardcoded suffix
        $columns = $wpdb->get_col( "DESCRIBE {$table}" );
        if ( ! in_array( 'page_url', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN page_url VARCHAR(500) NOT NULL DEFAULT '' AFTER topic_hint" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
        if ( ! in_array( 'was_answered', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN was_answered TINYINT(1) NOT NULL DEFAULT 1 AFTER answer" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
    }

    // ── Logging ────────────────────────────────────────────────────────────

    /**
     * Log a single chatbot exchange.
     * Anonymised — no IP, no user ID. Session IDs are random hashes.
     */
    public static function log(
        string $session_id,
        int    $input_tokens,
        int    $output_tokens,
        string $question      = '',
        string $answer        = '',
        bool   $was_answered  = true,
        string $page_url      = ''
    ): int {
        global $wpdb;

        $cost       = self::calculate_cost( $input_tokens, $output_tokens );
        $topic_hint = self::detect_topic( $question );

        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        $wpdb->insert( $table, [
            'session_id'     => sanitize_text_field( substr( $session_id, 0, 64 ) ),
            'created_at'     => current_time( 'mysql' ),
            'input_tokens'   => $input_tokens,
            'output_tokens'  => $output_tokens,
            'estimated_cost' => $cost,
            'question'       => sanitize_textarea_field( substr( $question, 0, 2000 ) ),
            'answer'         => sanitize_textarea_field( substr( $answer, 0, 4000 ) ),
            'was_answered'   => $was_answered ? 1 : 0,
            'topic_hint'     => $topic_hint,
            'page_url'       => sanitize_text_field( substr( $page_url, 0, 500 ) ),
        ], [ '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%d', '%s', '%s' ] );

        $row_id = (int) $wpdb->insert_id;

        if ( $row_id ) {
            self::maybe_alert();
        }

        return $row_id;
    }

    // ── Cost Calculation ───────────────────────────────────────────────────

    public static function calculate_cost( int $input_tokens, int $output_tokens ): float {
        $price       = DSKH_AI::price( DSKH_Settings::get( 'chatbot_model', 'auto' ) );
        $input_cost  = ( $input_tokens  / 1_000_000 ) * $price[0];
        $output_cost = ( $output_tokens / 1_000_000 ) * $price[1];
        return round( $input_cost + $output_cost, 6 );
    }

    // ── Period Boundaries ─────────────────────────────────────────────────

    public static function get_period_start( string $period = '' ): string {
        if ( ! $period ) {
            $period = DSKH_Settings::get( 'rate_limit_period', 'monthly' );
        }
        $tz  = wp_timezone();
        $now = new DateTime( 'now', $tz );
        switch ( $period ) {
            case 'daily':
                return $now->format( 'Y-m-d' ) . ' 00:00:00';
            case 'weekly':
                $dow = (int) $now->format( 'w' );
                $now->modify( '-' . $dow . ' days' );
                return $now->format( 'Y-m-d' ) . ' 00:00:00';
            case 'monthly':
            default:
                return $now->format( 'Y-m' ) . '-01 00:00:00';
        }
    }

    // ── Period Summary ────────────────────────────────────────────────────

    public static function get_period_summary( string $period = '' ): ?array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return null;
        }

        $since = self::get_period_start( $period );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is $wpdb->prefix + hardcoded suffix
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT session_id)           AS conversations,
                COUNT(*)                             AS messages,
                SUM(input_tokens)                    AS input_tokens,
                SUM(output_tokens)                   AS output_tokens,
                SUM(estimated_cost)                  AS estimated_cost,
                SUM(was_answered = 0)                AS unanswered_count
             FROM {$table}
             WHERE created_at >= %s",
            $since
        ), ARRAY_A );

        if ( ! $row || $row['messages'] === null ) {
            return [ 'conversations' => 0, 'messages' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'estimated_cost' => 0, 'unanswered_count' => 0 ];
        }

        return [
            'conversations'    => (int)   $row['conversations'],
            'messages'         => (int)   $row['messages'],
            'input_tokens'     => (int)   $row['input_tokens'],
            'output_tokens'    => (int)   $row['output_tokens'],
            'estimated_cost'   => (float) $row['estimated_cost'],
            'unanswered_count' => (int)   $row['unanswered_count'],
        ];
    }

    // ── Rate Limit Check ──────────────────────────────────────────────────

    public static function check_limit(): string {
        if ( DSKH_Settings::get( 'rate_limit_enabled', '0' ) !== '1' ) {
            return 'disabled';
        }
        $max_usd = (float) DSKH_Settings::get( 'rate_limit_usd', '0' );
        if ( $max_usd <= 0 ) {
            return 'disabled';
        }
        $summary = self::get_period_summary();
        if ( ! $summary ) {
            return 'disabled';
        }
        return $summary['estimated_cost'] >= $max_usd ? 'exceeded' : 'ok';
    }

    // ── Threshold Alerting ────────────────────────────────────────────────

    public static function maybe_send_alert(): void {
        self::maybe_alert();
    }

    public static function maybe_alert(): void {
        if ( DSKH_Settings::get( 'rate_limit_enabled', '0' ) !== '1' ) return;
        $max_usd   = (float) DSKH_Settings::get( 'rate_limit_usd', '0' );
        $alert_pct = (float) DSKH_Settings::get( 'rate_alert_pct', '50' );
        if ( $max_usd <= 0 || $alert_pct <= 0 ) return;

        $threshold = $max_usd * ( $alert_pct / 100 );
        $transient = 'dskh_alert_sent_' . gmdate( 'Ymd' );

        if ( get_transient( $transient ) ) return;

        $summary = self::get_period_summary();
        if ( ! $summary || $summary['estimated_cost'] < $threshold ) return;

        self::send_alert( $summary, $max_usd, $alert_pct );
        set_transient( $transient, '1', DAY_IN_SECONDS );
    }

    private static function send_alert( array $summary, float $max_usd, float $alert_pct ): void {
        $period   = DSKH_Settings::get( 'rate_limit_period', 'monthly' );
        $spent    = number_format( $summary['estimated_cost'], 4 );
        $limit    = number_format( $max_usd, 2 );
        $pct_used = $max_usd > 0 ? round( ( $summary['estimated_cost'] / $max_usd ) * 100 ) : 0;
        $site     = get_bloginfo( 'name' );

        $subject = "[{$site}] Chatbot Cost Alert — {$pct_used}% of {$period} limit used";
        $body    = "This is an automated alert from DeskHub.\n\n"
                 . "Your chatbot has reached {$alert_pct}% of its {$period} cost limit.\n\n"
                 . "Current spend:  \${$spent}\n"
                 . "Period limit:   \${$limit}\n"
                 . "Conversations:  {$summary['conversations']}\n"
                 . "Messages:       {$summary['messages']}\n\n"
                 . "Log in to WordPress → DeskHub → Settings → Reports to review.\n\n"
                 . "— DeskHub by Spartan Logic Builders";

        $alert_email = DSKH_Settings::get( 'rate_alert_email', '' );
        if ( $alert_email ) {
            wp_mail( $alert_email, $subject, $body );
        }

    }

    // ── Topic Detection ───────────────────────────────────────────────────

    private static function detect_topic( string $question ): string {
        $q      = strtolower( $question );
        $topics = [
            'pricing'          => [ 'price', 'cost', 'how much', 'payment', 'pay', 'charge', 'fee', 'discount', 'rate', 'quote', 'afford' ],
            'products_services'=> [ 'product', 'service', 'offer', 'provide', 'available', 'option', 'package', 'plan', 'what do you' ],
            'hours_location'   => [ 'hour', 'open', 'close', 'location', 'address', 'where', 'directions', 'near', 'parking', 'find you' ],
            'booking_orders'   => [ 'book', 'reserve', 'appointment', 'schedule', 'order', 'purchase', 'buy', 'sign up', 'register', 'how do i' ],
            'policies'         => [ 'cancel', 'refund', 'return', 'policy', 'guarantee', 'warranty', 'terms', 'condition', 'reschedule', 'change' ],
            'contact_support'  => [ 'contact', 'phone', 'email', 'help', 'support', 'reach', 'talk', 'human', 'speak', 'call' ],
        ];

        foreach ( $topics as $topic => $keywords ) {
            foreach ( $keywords as $kw ) {
                if ( str_contains( $q, $kw ) ) {
                    return $topic;
                }
            }
        }
        return 'other';
    }

    // ── Report Data ───────────────────────────────────────────────────────

    public static function get_report_data( string $since, string $until ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return [];
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is $wpdb->prefix + hardcoded suffix throughout this method
        $summary = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT session_id)  AS conversations,
                COUNT(*)                    AS messages,
                SUM(input_tokens)           AS input_tokens,
                SUM(output_tokens)          AS output_tokens,
                SUM(estimated_cost)         AS estimated_cost,
                SUM(was_answered = 0)       AS unanswered_count,
                AVG(was_answered)           AS answer_rate
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s",
            $since, $until
        ), ARRAY_A );

        $session_lengths = $wpdb->get_col( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE created_at >= %s AND created_at < %s
             GROUP BY session_id",
            $since, $until
        ) );
        $avg_session = count( $session_lengths ) > 0
            ? round( array_sum( $session_lengths ) / count( $session_lengths ), 1 )
            : 0;

        $topics = $wpdb->get_results( $wpdb->prepare(
            "SELECT topic_hint AS topic, COUNT(*) AS count
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s
             GROUP BY topic_hint ORDER BY count DESC LIMIT 10",
            $since, $until
        ), ARRAY_A );

        $unanswered = $wpdb->get_results( $wpdb->prepare(
            "SELECT question, COUNT(*) AS count
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s AND was_answered = 0
             GROUP BY question ORDER BY count DESC LIMIT 20",
            $since, $until
        ), ARRAY_A );

        $new_questions = $wpdb->get_results( $wpdb->prepare(
            "SELECT question, COUNT(*) AS count
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s AND was_answered = 0
             GROUP BY question ORDER BY count DESC LIMIT 15",
            $since, $until
        ), ARRAY_A );

        $peak_hours = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(created_at) AS hour, COUNT(*) AS count
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s
             GROUP BY HOUR(created_at) ORDER BY count DESC LIMIT 5",
            $since, $until
        ), ARRAY_A );

        $peak_days = $wpdb->get_results( $wpdb->prepare(
            "SELECT DAYNAME(created_at) AS day, COUNT(*) AS count
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s
             GROUP BY DAYNAME(created_at) ORDER BY count DESC",
            $since, $until
        ), ARRAY_A );

        return [
            'summary'       => $summary       ?? [],
            'avg_session'   => $avg_session,
            'topics'        => $topics        ?? [],
            'unanswered'    => $unanswered    ?? [],
            'new_questions' => $new_questions ?? [],
            'peak_hours'    => $peak_hours    ?? [],
            'peak_days'     => $peak_days     ?? [],
        ];
    }

    // ── Utilization Query ─────────────────────────────────────────────────

    public static function get_utilization_data( string $since, string $until ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return [ 'granularity' => 'daily', 'rows' => [] ];
        }

        $diff_hours = ( strtotime( $until ) - strtotime( $since ) ) / 3600;

        if ( $diff_hours <= 24 ) {
            $granularity  = 'hourly';
            $group_format = '%%Y-%%m-%%d %%H:00';
            $label_sql    = "DATE_FORMAT(created_at, '%%H:00')";
        } elseif ( $diff_hours <= 168 ) {
            $granularity  = 'daily';
            $group_format = '%%Y-%%m-%%d';
            $label_sql    = "DATE_FORMAT(created_at, '%%a %%m/%%d')";
        } elseif ( $diff_hours <= 744 ) {
            $granularity  = 'weekly';
            $group_format = '%%x-W%%v';
            $label_sql    = "CONCAT('Wk ', WEEK(created_at, 1))";
        } else {
            $granularity  = 'monthly';
            $group_format = '%%Y-%%m';
            $label_sql    = "DATE_FORMAT(created_at, '%%b %%Y')";
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $label_sql and $group_format are hardcoded SQL fragments, $table is $wpdb->prefix + hardcoded name
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                {$label_sql}                               AS label,
                DATE_FORMAT(created_at, '{$group_format}') AS bucket,
                COUNT(DISTINCT session_id)                 AS conversations,
                COUNT(*)                                   AS messages,
                SUM(input_tokens + output_tokens)          AS tokens,
                SUM(estimated_cost)                        AS cost
             FROM {$table}
             WHERE created_at >= %s AND created_at < %s
             GROUP BY bucket
             ORDER BY bucket ASC",
            $since, $until
        ), ARRAY_A );

        return [
            'granularity' => $granularity,
            'rows'        => $rows ?: [],
        ];
    }

    // ── Unanswered Sessions Query ─────────────────────────────────────────

    public static function get_unanswered_since( int $since_id ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
            return [];
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is $wpdb->prefix + hardcoded suffix
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT id, created_at, session_id, question, page_url
             FROM {$table}
             WHERE was_answered = 0 AND id > %d
             ORDER BY id ASC
             LIMIT 500",
            $since_id
        ), ARRAY_A ) ?: [];
    }

    // ── Log Purge ─────────────────────────────────────────────────────────

    public static function purge_before( string $date ): int {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is $wpdb->prefix + hardcoded suffix
        return (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$table} WHERE created_at < %s",
            $date
        ) );
    }
}
