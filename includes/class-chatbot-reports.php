<?php
/**
 * DSKH_Reports
 *
 * Generates periodic chatbot interaction reports and delivers them via
 * email and/or Google Sheets.
 * Developed by Spartan Logic Builders.
 *
 * Two independent cron hooks:
 *   dskh_report_cron  — email delivery
 *   dskh_sheets_cron  — Google Sheets daily sync
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Reports {

    // ── Cron Hooks ────────────────────────────────────────────────────────

    public static function init(): void {
        add_action( 'dskh_report_cron',     [ __CLASS__, 'run_email' ] );
        add_action( 'dskh_retention_cron',  [ __CLASS__, 'run_retention' ] );
        add_action( 'wp_ajax_dskh_run_today_report', [ __CLASS__, 'ajax_run_today_report' ] );
        add_action( 'init', [ __CLASS__, 'maybe_schedule_crons' ] );
    }

    public static function maybe_schedule_crons(): void {
        self::maybe_schedule_email_cron();
        self::maybe_schedule_retention_cron();
    }

    // ── Email cron scheduling ─────────────────────────────────────────────

    private static function maybe_schedule_email_cron(): void {
        $enabled = DSKH_Settings::get( 'report_enabled', '0' ) === '1'
                && DSKH_Settings::get( 'report_email', '' ) !== '';

        if ( ! $enabled ) {
            wp_clear_scheduled_hook( 'dskh_report_cron' );
            return;
        }

        $freq      = self::report_frequency();
        $wp_freq   = self::freq_to_recurrence( $freq );
        $scheduled = wp_next_scheduled( 'dskh_report_cron' );

        $time = DSKH_Settings::get( 'report_time', '03:00' );

        if ( $scheduled ) {
            $same_freq = wp_get_schedule( 'dskh_report_cron' ) === $wp_freq;
            $sched_dt  = ( new DateTime( '@' . $scheduled ) )->setTimezone( wp_timezone() );
            $same_time = $sched_dt->format( 'H:i' ) === $time;
            // The day check also moves events that were scheduled on the wrong weekday, or that drifted off the 1st.
            if ( $same_freq && $same_time && self::is_report_day( $freq, $sched_dt ) ) return;
            wp_clear_scheduled_hook( 'dskh_report_cron' );
        }

        $first_dt = self::next_report_run( $freq, $time, new DateTime( 'now', wp_timezone() ) );
        wp_schedule_event( $first_dt->getTimestamp(), $wp_freq, 'dskh_report_cron' );
    }

    private static function report_frequency(): string {
        $freq    = DSKH_Settings::get( 'report_frequency', 'weekly' );
        $allowed = [ 'weekly' ];
        return in_array( $freq, $allowed, true ) ? $freq : 'weekly';
    }

    private static function is_report_day( string $freq, DateTime $day ): bool {
        return match ( $freq ) {
            default   => $day->format( 'N' ) === '1',
        };
    }

    private static function next_report_run( string $freq, string $time, DateTime $now ): DateTime {
        $run = new DateTime( $now->format( 'Y-m-d' ) . ' ' . $time, $now->getTimezone() );
        while ( $run <= $now || ! self::is_report_day( $freq, $run ) ) {
            $run->modify( '+1 day' );
        }
        return $run;
    }

    // ── Sheets cron scheduling ────────────────────────────────────────────


    private static function freq_to_recurrence( string $freq ): string {
        return match ( $freq ) {
            default   => 'weekly',
        };
    }

    // ── Email Report ──────────────────────────────────────────────────────

    public static function run_email(): void {
        if ( DSKH_Settings::get( 'report_enabled', '0' ) !== '1' ) return;

        // Scheduled for the right day, so send even if WP-Cron runs late (low-traffic sites).
        $freq = self::report_frequency();

        [ $since, $until ] = self::get_report_range( $freq );

        $data          = DSKH_Usage::get_report_data( $since, $until );
        $active_fields = explode( ',', DSKH_Settings::get( 'report_fields', 'volume,unanswered,topics,cost,sessions,peak,new_questions' ) );

        $report_text = self::build_report_text( $data, $active_fields, $since, $until, $freq );
        $report_html = self::build_report_html( $data, $active_fields, $since, $until, $freq );

        self::deliver_email( $report_text, $report_html, $since, $until );
    }

    // ── Today's manual report ──────────────────────────────────────────────

    public static function run_today(): void {
        $tz    = wp_timezone();
        $now   = new DateTime( 'now', $tz );
        $since = $now->format( 'Y-m-d' ) . ' 00:00:00';
        $until = $now->format( 'Y-m-d H:i:s' );

        $active_fields = explode( ',', DSKH_Settings::get( 'report_fields', 'volume,unanswered,topics,cost,sessions,peak,new_questions' ) );
        $data          = DSKH_Usage::get_report_data( $since, $until );
        $report_text   = self::build_report_text( $data, $active_fields, $since, $until, 'daily' );
        $report_html   = self::build_report_html( $data, $active_fields, $since, $until, 'daily' );
        self::deliver_email( $report_text, $report_html, $since, $until );
    }

    public static function ajax_run_today_report(): void {
        check_ajax_referer( 'dskh_nonce', 'nonce' );
        if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            wp_send_json_error( [ 'message' => 'Insufficient permissions.' ], 403 );
        }
        if ( DSKH_Settings::get( 'report_enabled', '0' ) !== '1' ) {
            wp_send_json_error( [ 'message' => 'Reporting is disabled. Enable it in Track It → Email Report.' ] );
            return;
        }
        self::run_today();
        wp_send_json_success( [ 'message' => 'Today\'s report sent successfully.' ] );
    }

    // ── Retention cron scheduling ─────────────────────────────────────────

    private static function maybe_schedule_retention_cron(): void {
        $days = DSKH_Settings::get( 'log_retention_days', '30' );
        if ( ! wp_next_scheduled( 'dskh_retention_cron' ) ) {
            wp_schedule_event( strtotime( 'tomorrow 02:00' ), 'daily', 'dskh_retention_cron' );
        }
    }

    // ── Retention purge ───────────────────────────────────────────────────

    public static function run_retention(): void {
        $days = DSKH_Settings::get( 'log_retention_days', '30' );
        $cutoff = ( new DateTime( 'now', wp_timezone() ) )
            ->modify( '-' . (int)$days . ' days' )
            ->format( 'Y-m-d H:i:s' );
        $deleted = DSKH_Usage::purge_before( $cutoff );
        unset( $deleted, $cutoff );
    }

    // ── Sheets Sync ───────────────────────────────────────────────────────


    // ── Date Range ────────────────────────────────────────────────────────

    private static function get_report_range( string $freq ): array {
        $tz  = wp_timezone();
        $now = new DateTime( 'now', $tz );

        switch ( $freq ) {
            case 'weekly':
                $monday = ( clone $now )->modify( 'monday this week' );
                $until  = $monday->format( 'Y-m-d' ) . ' 00:00:00';
                $since  = ( clone $monday )->modify( '-7 days' )->format( 'Y-m-d' ) . ' 00:00:00';
                break;
            default:
                $until = $now->format( 'Y-m' ) . '-01 00:00:00';
                $since = ( clone $now )->modify( 'first day of last month' )->format( 'Y-m' ) . '-01 00:00:00';
                break;
        }

        return [ $since, $until ];
    }

    // ── Report Builder — Plain Text ───────────────────────────────────────

    private static function build_report_text( array $data, array $fields, string $since, string $until, string $freq ): string {
        $site = get_bloginfo( 'name' );
        $s    = $data['summary'] ?? [];

        $report  = "==============================================\n";
        $report .= "{$site} — Chatbot Report\n";
        $report .= ucfirst( $freq ) . " period: " . substr( $since, 0, 10 ) . " to " . substr( $until, 0, 10 ) . "\n";
        $report .= "==============================================\n\n";

        if ( in_array( 'volume', $fields ) ) {
            $report .= "VOLUME\n------\n";
            $report .= "Conversations:  " . number_format( (int) ( $s['conversations'] ?? 0 ) ) . "\n";
            $report .= "Messages:       " . number_format( (int) ( $s['messages'] ?? 0 ) ) . "\n\n";
        }

        if ( in_array( 'sessions', $fields ) ) {
            $report .= "ENGAGEMENT\n----------\n";
            $report .= "Avg msgs/session: " . $data['avg_session'] . "\n\n";
        }

        if ( in_array( 'unanswered', $fields ) ) {
            $total      = (int) ( $s['messages'] ?? 0 );
            $unanswered = (int) ( $s['unanswered_count'] ?? 0 );
            $rate       = $total > 0 ? round( ( $unanswered / $total ) * 100, 1 ) : 0;
            $report .= "KNOWLEDGE GAPS\n--------------\n";
            $report .= "Unanswered rate: {$rate}% ({$unanswered} of {$total} messages)\n";
            if ( ! empty( $data['unanswered'] ) ) {
                $report .= "Top unanswered questions:\n";
                foreach ( array_slice( $data['unanswered'], 0, 5 ) as $row ) {
                    $report .= "  [{$row['count']}x] " . substr( $row['question'], 0, 100 ) . "\n";
                }
            }
            $report .= "\n";
        }

        if ( in_array( 'topics', $fields ) && ! empty( $data['topics'] ) ) {
            $report .= "TOP TOPICS\n----------\n";
            foreach ( $data['topics'] as $row ) {
                $report .= "  " . ucfirst( $row['topic'] ) . ": " . $row['count'] . " messages\n";
            }
            $report .= "\n";
        }

        if ( in_array( 'cost', $fields ) ) {
            $cost      = (float) ( $s['estimated_cost'] ?? 0 );
            $deflected = (int) ( $s['conversations'] ?? 0 );
            $value_est = $deflected * 5;
            $report .= "COST & VALUE\n------------\n";
            $report .= "Est. API cost:   \$" . number_format( $cost, 4 ) . "\n";
            $report .= "Input tokens:    " . number_format( (int) ( $s['input_tokens'] ?? 0 ) ) . "\n";
            $report .= "Output tokens:   " . number_format( (int) ( $s['output_tokens'] ?? 0 ) ) . "\n";
            $report .= "Conversations:   {$deflected} (est. deflected support tickets)\n";
            $report .= "Est. value:      \$" . number_format( $value_est ) . " at \$5/ticket\n\n";
        }

        if ( in_array( 'peak', $fields ) ) {
            $report .= "PEAK USAGE\n----------\n";
            if ( ! empty( $data['peak_hours'] ) ) {
                $hours = array_map( fn($r) => self::format_hour( (int) $r['hour'] ) . " ({$r['count']})", array_slice( $data['peak_hours'], 0, 3 ) );
                $report .= "Top hours: " . implode( ', ', $hours ) . "\n";
            }
            if ( ! empty( $data['peak_days'] ) ) {
                $days = array_map( fn($r) => "{$r['day']} ({$r['count']})", array_slice( $data['peak_days'], 0, 3 ) );
                $report .= "Top days:  " . implode( ', ', $days ) . "\n";
            }
            $report .= "\n";
        }

        if ( in_array( 'new_questions', $fields ) && ! empty( $data['new_questions'] ) ) {
            $report .= "SUGGESTED FAQ ADDITIONS\n-----------------------\n";
            $report .= "These questions were asked but not answered — consider adding them to your knowledge base:\n";
            foreach ( array_slice( $data['new_questions'], 0, 10 ) as $row ) {
                $q       = substr( $row['question'], 0, 120 );
                $add_url = admin_url( 'admin.php?page=dskh-training&prefill_faq=' . rawurlencode( $q ) );
                $report .= "  [{$row['count']}x] {$q}\n";
                $report .= "  Add to FAQ: {$add_url}\n";
            }
            $report .= "\n";
        }

        $report .= "==============================================\n";
        $report .= "Generated by DeskHub (Spartan Logic Builders) — " . current_time( 'Y-m-d H:i' ) . "\n";
        $report .= get_admin_url( null, 'admin.php?page=dskh-hub&tab=track' ) . "\n";

        return $report;
    }

    // ── Report Builder — HTML ─────────────────────────────────────────────

    private static function build_report_html( array $data, array $fields, string $since, string $until, string $freq ): string {
        $site = get_bloginfo( 'name' );
        $s    = $data['summary'] ?? [];

        ob_start();
        ?>
        <div style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;max-width:640px;margin:0 auto;padding:24px;color:#1e293b;">
            <div style="background:#1a3a5c;padding:24px;border-radius:12px 12px 0 0;text-align:center;">
                <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:600;"><?php echo esc_html( $site ); ?> — Chatbot Report</h1>
                <p style="margin:6px 0 0;color:rgba(255,255,255,0.7);font-size:14px;"><?php echo esc_html( ucfirst( $freq ) ); ?> period: <?php echo esc_html( substr( $since, 0, 10 ) ); ?> → <?php echo esc_html( substr( $until, 0, 10 ) ); ?></p>
            </div>
            <div style="background:#ffffff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 12px 12px;padding:24px;">

                <?php if ( in_array( 'volume', $fields ) ): ?>
                <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-bottom:24px;">
                    <?php
                    self::stat_card( 'Conversations', number_format( (int) ( $s['conversations'] ?? 0 ) ) );
                    self::stat_card( 'Messages', number_format( (int) ( $s['messages'] ?? 0 ) ) );
                    if ( in_array( 'sessions', $fields ) ) self::stat_card( 'Avg Msgs/Session', $data['avg_session'] );
                    if ( in_array( 'cost', $fields ) ) self::stat_card( 'Est. API Cost', '$' . number_format( (float)( $s['estimated_cost'] ?? 0 ), 4 ) );
                    ?>
                </div>
                <?php endif; ?>

                <?php if ( in_array( 'unanswered', $fields ) ):
                    $total      = (int)( $s['messages'] ?? 0 );
                    $unanswered = (int)( $s['unanswered_count'] ?? 0 );
                    $rate       = $total > 0 ? round( ( $unanswered / $total ) * 100, 1 ) : 0;
                ?>
                <h3 style="color:#1a3a5c;font-size:15px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;">❓ Knowledge Gaps</h3>
                <p style="margin:0 0 8px;font-size:14px;">Unanswered rate: <strong><?php echo esc_html( $rate ); ?>%</strong> (<?php echo esc_html( $unanswered ); ?> of <?php echo esc_html( $total ); ?> messages)</p>
                <?php if ( ! empty( $data['unanswered'] ) ): ?>
                <ul style="padding-left:18px;font-size:13px;color:#475569;">
                    <?php foreach ( array_slice( $data['unanswered'], 0, 5 ) as $row ): ?>
                    <li style="margin-bottom:4px;">[<?php echo (int) $row['count']; ?>x] <?php echo esc_html( substr( $row['question'], 0, 100 ) ); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; endif; ?>

                <?php if ( in_array( 'topics', $fields ) && ! empty( $data['topics'] ) ): ?>
                <h3 style="color:#1a3a5c;font-size:15px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;margin-top:20px;">🗂️ Top Topics</h3>
                <?php foreach ( $data['topics'] as $row ): ?>
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;font-size:13px;">
                    <span style="width:100px;color:#475569;"><?php echo esc_html( ucfirst( $row['topic'] ) ); ?></span>
                    <div style="flex:1;background:#f1f5f9;border-radius:20px;height:8px;">
                        <?php $w = min( round( ( $row['count'] / ( $data['topics'][0]['count'] ?: 1 ) ) * 100 ), 100 ); ?>
                        <div style="width:<?php echo esc_attr( $w ); ?>%;background:#1a3a5c;height:8px;border-radius:20px;"></div>
                    </div>
                    <span style="width:30px;text-align:right;color:#64748b;"><?php echo (int) $row['count']; ?></span>
                </div>
                <?php endforeach; endif; ?>

                <?php if ( in_array( 'new_questions', $fields ) && ! empty( $data['new_questions'] ) ): ?>
                <h3 style="color:#1a3a5c;font-size:15px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;margin-top:20px;">💡 Suggested FAQ Additions</h3>
                <ul style="padding-left:18px;font-size:13px;color:#475569;">
                    <?php foreach ( array_slice( $data['new_questions'], 0, 10 ) as $row ):
                        $q       = substr( $row['question'], 0, 120 );
                        $add_url = admin_url( 'admin.php?page=dskh-training&prefill_faq=' . rawurlencode( $q ) );
                    ?>
                    <li style="margin-bottom:6px;">
                        [<?php echo (int) $row['count']; ?>x] <?php echo esc_html( $q ); ?>
                        &mdash; <a href="<?php echo esc_url( $add_url ); ?>" style="color:#1a3a5c;font-weight:600;font-size:12px;">Add to FAQ &rarr;</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <?php if ( in_array( 'peak', $fields ) && ( ! empty( $data['peak_hours'] ) || ! empty( $data['peak_days'] ) ) ): ?>
                <h3 style="color:#1a3a5c;font-size:15px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;margin-top:20px;">📅 Peak Usage</h3>
                <?php if ( ! empty( $data['peak_hours'] ) ): ?>
                <p style="font-size:13px;color:#475569;margin:0 0 4px;"><strong>Top hours:</strong>
                    <?php echo esc_html( implode( ', ', array_map( fn($r) => self::format_hour( (int)$r['hour'] ) . " ({$r['count']})", array_slice( $data['peak_hours'], 0, 3 ) ) ) ); ?>
                </p>
                <?php endif; if ( ! empty( $data['peak_days'] ) ): ?>
                <p style="font-size:13px;color:#475569;margin:0;"><strong>Top days:</strong>
                    <?php echo esc_html( implode( ', ', array_map( fn($r) => "{$r['day']} ({$r['count']})", array_slice( $data['peak_days'], 0, 3 ) ) ) ); ?>
                </p>
                <?php endif; endif; ?>

            </div>
            <p style="text-align:center;font-size:11px;color:#94a3b8;margin-top:16px;">Generated <?php echo esc_html( current_time( 'Y-m-d H:i' ) ); ?> · DeskHub by Spartan Logic Builders</p>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function stat_card( string $label, string $value ): void {
        echo '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;text-align:center;">';
        echo '<div style="font-size:22px;font-weight:700;color:#1a3a5c;">' . esc_html( $value ) . '</div>';
        echo '<div style="font-size:12px;color:#64748b;margin-top:4px;">' . esc_html( $label ) . '</div>';
        echo '</div>';
    }

    private static function format_hour( int $h ): string {
        if ( $h === 0 )  return '12am';
        if ( $h < 12 )   return $h . 'am';
        if ( $h === 12 ) return '12pm';
        return ( $h - 12 ) . 'pm';
    }

    // ── Email Delivery ────────────────────────────────────────────────────

    private static function deliver_email( string $text, string $html, string $since, string $until ): void {
        $site    = get_bloginfo( 'name' );
        $subject = "[{$site}] Chatbot Report: " . substr( $since, 0, 10 ) . " – " . substr( $until, 0, 10 );

        $to = DSKH_Settings::get( 'report_email', '' );
        if ( $to ) {
            wp_mail( $to, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
        }

    }
    // ── KB Reminder cron scheduling ───────────────────────────────────────


    // ── KB Reminder email ─────────────────────────────────────────────────


}
