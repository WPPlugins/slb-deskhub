<?php
/**
 * Reporting Dashboard — DeskHub
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) wp_die( 'Unauthorized' );

// ── Date range ────────────────────────────────────────────────────────────

$range     = sanitize_text_field( wp_unslash( $_GET['range'] ?? 'period' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$valid     = [ 'period', '30days', '90days', 'alltime' ];
if ( ! in_array( $range, $valid, true ) ) $range = 'period';

$tz  = wp_timezone();
$now = new DateTime( 'now', $tz );

$settings      = DSKH_Settings::get_all();
$limit_period  = $settings['rate_limit_period'] ?? 'monthly';

switch ( $range ) {
    case '30days':
        $since       = ( clone $now )->modify( '-30 days' )->format( 'Y-m-d' ) . ' 00:00:00';
        $until       = $now->format( 'Y-m-d H:i:s' );
        $range_label = 'Last 30 Days';
        break;
    case '90days':
        $since       = ( clone $now )->modify( '-90 days' )->format( 'Y-m-d' ) . ' 00:00:00';
        $until       = $now->format( 'Y-m-d H:i:s' );
        $range_label = 'Last 90 Days';
        break;
    case 'alltime':
        $since       = '2000-01-01 00:00:00';
        $until       = $now->format( 'Y-m-d H:i:s' );
        $range_label = 'All Time';
        break;
    case 'period':
    default:
        $since       = DSKH_Usage::get_period_start( $limit_period );
        $until       = $now->format( 'Y-m-d H:i:s' );
        $range_label = 'This Month';
        break;
}

// ── Data ──────────────────────────────────────────────────────────────────

$data     = DSKH_Usage::get_report_data( $since, $until );
$util     = DSKH_Usage::get_utilization_data( $since, $until );
$s        = $data['summary'] ?? [];

$conversations = (int)   ( $s['conversations']    ?? 0 );
$messages      = (int)   ( $s['messages']         ?? 0 );
$cost          = (float) ( $s['estimated_cost']   ?? 0 );
$unanswered    = (int)   ( $s['unanswered_count'] ?? 0 );
$input_tok     = (int)   ( $s['input_tokens']     ?? 0 );
$output_tok    = (int)   ( $s['output_tokens']    ?? 0 );
$avg_session   = $data['avg_session'] ?? 0;
$unans_rate    = $messages > 0 ? round( ( $unanswered / $messages ) * 100, 1 ) : 0;
$deflect_value = $conversations * 5;

// Rate limit context
$limit_enabled = $settings['rate_limit_enabled'] ?? '0';
$limit_usd     = (float) ( $settings['rate_limit_usd'] ?? 0 );
$limit_pct     = ( $limit_enabled === '1' && $limit_usd > 0 )
    ? min( round( ( $cost / $limit_usd ) * 100 ), 100 )
    : null;

// Sparkline: daily conversation counts for selected range
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- real-time sparkline on plugin's own table; not cacheable
$spark_rows = $wpdb->get_results( $wpdb->prepare(
    "SELECT DATE(created_at) AS day, COUNT(DISTINCT session_id) AS convs
     FROM {$wpdb->prefix}dskh_logs
     WHERE created_at >= %s AND created_at < %s
     GROUP BY DATE(created_at)
     ORDER BY day ASC",
    $since, $until
), ARRAY_A ) ?: [];

$spark_data   = array_column( $spark_rows, 'convs' );
$spark_labels = array_column( $spark_rows, 'day' );
$spark_max    = max( array_merge( [1], $spark_data ) );

// Topics
$topics      = $data['topics']      ?? [];
$top_topics  = array_slice( $topics, 0, 6 );
$topic_max   = (int) ( $top_topics[0]['count'] ?? 1 );

// Knowledge gaps
$unanswered_qs = array_slice( $data['unanswered'] ?? [], 0, 8 );

// Util table
$util_rows = $util['rows'] ?? [];

// Leads data
$lead_count   = class_exists( 'DSKH_Lead_Capture' ) ? DSKH_Lead_Capture::get_count() : 0;
$recent_leads = class_exists( 'DSKH_Lead_Capture' ) ? DSKH_Lead_Capture::get_leads( 200, 0 ) : [];
$export_url   = class_exists( 'DSKH_Lead_Capture' )
    ? wp_nonce_url( admin_url( 'admin-ajax.php?action=dskh_export_leads_csv' ), 'slb_export_leads' )
    : '';
$leads_nonce      = wp_create_nonce( 'dskh_leads_action' );
$run_today_nonce  = wp_create_nonce( 'dskh_nonce' );
$report_enabled   = ( $settings['report_enabled'] ?? '0' ) === '1';

?>
<div class="wrap" id="lf-reporting-wrap">
<?php wp_register_style( 'dskh-reporting-admin', false, [], DSKH_VERSION ); ob_start(); ?>
/* ── Layout ── */
#lf-reporting-wrap { max-width:1200px; }
.lf-rpt-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:24px; }
.lf-rpt-title  { font-size:22px; font-weight:700; color:#1a3a5c; margin:0; }
.lf-rpt-range  { display:flex; gap:6px; flex-wrap:wrap; }
.lf-rpt-range a {
    display:inline-block; padding:6px 14px; border-radius:6px; font-size:13px; font-weight:500;
    text-decoration:none; border:1px solid #e2e8f0; color:#475569; background:#fff;
    transition:all .15s;
}
.lf-rpt-range a:hover  { border-color:#1a3a5c; color:#1a3a5c; }
.lf-rpt-range a.active { background:#1a3a5c; color:#fff; border-color:#1a3a5c; }

/* ── Grid ── */
.lf-rpt-grid-4 { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:24px; }
.lf-rpt-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:24px; }
.lf-rpt-grid-3 { display:grid; grid-template-columns:2fr 1fr; gap:20px; margin-bottom:24px; }
@media(max-width:900px) {
    .lf-rpt-grid-4 { grid-template-columns:repeat(2,1fr); }
    .lf-rpt-grid-2, .lf-rpt-grid-3 { grid-template-columns:1fr; }
}
@media(max-width:500px) { .lf-rpt-grid-4 { grid-template-columns:1fr; } }

/* ── Cards ── */
.lf-card {
    background:#fff; border:1px solid #e2e8f0; border-radius:12px;
    padding:20px; box-shadow:0 1px 3px rgba(0,0,0,.04);
}
.lf-card-title {
    font-size:12px; font-weight:700; letter-spacing:.06em; text-transform:uppercase;
    color:#94a3b8; margin:0 0 16px;
}

/* ── Collapsible section cards ── */
.lf-section-card {
    background:#fff; border:1px solid #e2e8f0; border-radius:12px;
    box-shadow:0 1px 3px rgba(0,0,0,.04); margin-bottom:24px; overflow:hidden;
}
.lf-section-summary {
    display:flex; align-items:center; gap:12px;
    padding:16px 20px; cursor:pointer;
    font-size:15px; font-weight:700; color:#1a3a5c;
    user-select:none; background:#fff; border-bottom:1px solid transparent;
    transition:border-color .15s;
}
.lf-section-card:not(.lf-collapsed) > .lf-section-summary { border-bottom-color:#e2e8f0; }
.lf-section-arrow { font-size:11px; color:#94a3b8; transition:transform .2s; flex-shrink:0; }
.lf-section-card:not(.lf-collapsed) > .lf-section-summary .lf-section-arrow { transform:rotate(90deg); }
.lf-section-count {
    margin-left:auto; font-size:13px; font-weight:500; color:#64748b;
    background:#f1f5f9; padding:3px 10px; border-radius:20px;
}
.lf-section-body { padding:20px; }
.lf-section-card.lf-collapsed .lf-section-body { display:none; }

/* ── Stat cards ── */
.lf-stat-card { display:flex; flex-direction:column; justify-content:space-between; }
.lf-stat-value { font-size:32px; font-weight:800; color:#1a3a5c; line-height:1; }
.lf-stat-label { font-size:12px; color:#64748b; margin-top:6px; }
.lf-stat-sub   { font-size:11px; color:#94a3b8; margin-top:4px; }
.lf-stat-bar-wrap { margin-top:12px; background:#f1f5f9; border-radius:20px; height:6px; overflow:hidden; }
.lf-stat-bar      { height:6px; border-radius:20px; transition:width .4s; }

/* ── Sparkline ── */
.lf-spark-wrap { overflow-x:auto; }
.lf-spark-bars { display:flex; align-items:flex-end; gap:3px; height:80px; }
.lf-spark-bar  {
    flex:1; min-width:4px; border-radius:3px 3px 0 0;
    background:#1a3a5c; opacity:.75; transition:opacity .15s; cursor:default;
    position:relative;
}
.lf-spark-bar:hover { opacity:1; }
.lf-spark-bar .lf-tip {
    display:none; position:absolute; bottom:calc(100% + 6px); left:50%;
    transform:translateX(-50%); background:#1e293b; color:#fff;
    font-size:11px; padding:3px 7px; border-radius:4px; white-space:nowrap; z-index:10;
}
.lf-spark-bar:hover .lf-tip { display:block; }

/* ── Topics bars ── */
.lf-topic-row  { display:flex; align-items:center; gap:10px; margin-bottom:10px; font-size:13px; }
.lf-topic-name { width:110px; color:#475569; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.lf-topic-track { flex:1; background:#f1f5f9; border-radius:20px; height:10px; }
.lf-topic-fill  { height:10px; border-radius:20px; background:linear-gradient(90deg,#1a3a5c,#3b6da8); }
.lf-topic-count { width:36px; text-align:right; color:#64748b; font-weight:600; }

/* ── Gap list ── */
.lf-gap-list { list-style:none; margin:0; padding:0; }
.lf-gap-item {
    display:flex; align-items:flex-start; gap:10px; padding:9px 0;
    border-bottom:1px solid #f1f5f9; font-size:13px; color:#475569;
}
.lf-gap-item:last-child { border-bottom:none; }
.lf-gap-badge {
    flex-shrink:0; background:#fef3c7; color:#92400e;
    font-size:11px; font-weight:700; padding:2px 7px; border-radius:20px;
}
.lf-gap-q { flex:1; line-height:1.4; }
.lf-empty { color:#94a3b8; font-size:13px; font-style:italic; }

/* ── Table ── */
.lf-rpt-table { width:100%; border-collapse:collapse; font-size:13px; }
.lf-rpt-table th {
    text-align:left; padding:8px 10px; color:#64748b; font-weight:600;
    border-bottom:2px solid #e2e8f0; font-size:12px;
}
.lf-rpt-table td { padding:8px 10px; border-bottom:1px solid #f1f5f9; color:#1e293b; }
.lf-rpt-table tr:last-child td { border-bottom:none; }
.lf-rpt-table tr:hover td { background:#f8fafc; }

/* ── Limit meter ── */
.lf-meter-wrap { margin-top:12px; }
.lf-meter-track { background:#f1f5f9; border-radius:20px; height:10px; overflow:hidden; }
.lf-meter-fill  { height:10px; border-radius:20px; transition:width .4s; }
.lf-meter-ok      { background:linear-gradient(90deg,#16a34a,#4ade80); }
.lf-meter-warn    { background:linear-gradient(90deg,#d97706,#fbbf24); }
.lf-meter-danger  { background:linear-gradient(90deg,#dc2626,#f87171); }
.lf-meter-labels  { display:flex; justify-content:space-between; font-size:11px; color:#94a3b8; margin-top:4px; }

/* ── Value callout ── */
.lf-value-callout {
    background:linear-gradient(135deg,#ecfdf5,#d1fae5);
    border:1px solid #a7f3d0; border-radius:10px; padding:16px;
    display:flex; align-items:center; gap:14px; margin-top:16px;
}
.lf-value-icon { font-size:28px; }
.lf-value-text .lf-value-num { font-size:22px; font-weight:800; color:#065f46; }
.lf-value-text .lf-value-sub { font-size:12px; color:#047857; margin-top:2px; }

/* ── Leads table actions ── */
.lf-lead-actions { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
.lf-role-select {
    padding:2px 6px; border-radius:5px; font-size:11px; font-weight:500;
    border:1px solid #d1d5db; color:#475569; background:#fff; cursor:pointer;
    height:26px; min-width:110px;
}
.lf-btn-save-user, .lf-btn-delete {
    padding:3px 10px; border-radius:5px; font-size:11px; font-weight:600;
    border:1px solid; cursor:pointer; line-height:1.6; background:#fff; transition:all .15s;
    white-space:nowrap;
}
.lf-btn-save-user { border-color:#a3e635; color:#3f6212; }
.lf-btn-save-user:hover { background:#f7fee7; border-color:#65a30d; }
.lf-btn-save-user:disabled { opacity:.5; cursor:default; }
.lf-btn-delete  { border-color:#fecaca; color:#dc2626; }
.lf-btn-delete:hover  { background:#fef2f2; }

/* ── Info bubble ── */
.lf-info-bubble {
    display:inline-flex; align-items:center; justify-content:center;
    width:16px; height:16px; border-radius:50%; border:1px solid #cbd5e1;
    font-size:10px; font-weight:700; color:#64748b; background:#f8fafc;
    cursor:pointer; position:relative; flex-shrink:0; line-height:1;
    vertical-align:middle;
}
.lf-info-bubble:hover .lf-info-popover { display:block; }
.lf-info-popover {
    display:none; position:absolute; bottom:calc(100% + 8px); left:50%;
    transform:translateX(-50%); width:260px; background:#1e293b; color:#e2e8f0;
    font-size:12px; font-weight:400; padding:12px 14px; border-radius:8px;
    z-index:100; line-height:1.55; text-align:left;
    box-shadow:0 4px 16px rgba(0,0,0,.2);
}
.lf-info-popover::after {
    content:''; position:absolute; top:100%; left:50%; transform:translateX(-50%);
    border:6px solid transparent; border-top-color:#1e293b;
}
<?php wp_add_inline_style( 'dskh-reporting-admin', ob_get_clean() ); wp_print_styles( 'dskh-reporting-admin' ); ?>

<!-- ── Page header ── -->
<div class="lf-rpt-header">
    <h1 class="lf-rpt-title">📊 Chatbot Reporting</h1>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <div class="lf-rpt-range">
            <?php
            $ranges = [
                'period'  => 'This Month',
                '30days'  => 'Last 30 Days',
                '90days'  => 'Last 90 Days',
                'alltime' => 'All Time',
            ];
            $base = admin_url( 'admin.php?page=dskh-reporting&range=' );
            foreach ( $ranges as $key => $label ):
            ?>
            <a href="<?php echo esc_url( $base . $key ); ?>"
               class="<?php echo $range === $key ? 'active' : ''; ?>">
                <?php echo esc_html( $label ); ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php if ( $report_enabled ): ?>
        <div>
            <button type="button" id="lf-run-today-btn" onclick="slbReport.runToday(this)"
                    style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:#1a3a5c;color:#fff;border:none;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;">
                ▶ Run Today's Report
            </button>
            <div id="lf-run-today-result" style="display:none;margin-top:8px;padding:8px 12px;border-radius:6px;font-size:12px;font-weight:600;border:1px solid;"></div>
        </div>
        <?php endif; ?>
    </div>
</div>
<p style="color:#64748b;font-size:13px;margin:-12px 0 24px;">
    Showing: <strong><?php echo esc_html( $range_label ); ?></strong>
    &nbsp;·&nbsp;
    <?php echo esc_html( substr( $since, 0, 10 ) ); ?> → <?php echo esc_html( substr( $until, 0, 10 ) ); ?>
</p>

<!-- ══════════════════════════════════════════════════════════════════════════
     Card 1: Usage Stats (collapsible, default closed)
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="lf-section-card lf-collapsed" id="lf-card-usage">
    <div class="lf-section-summary" onclick="slbReport.toggleCard('lf-card-usage')">
        <span class="lf-section-arrow">▶</span>
        📈 Usage Stats
        <span class="lf-section-count"><?php echo number_format( $conversations ); ?> conversation<?php echo $conversations !== 1 ? 's' : ''; ?></span>
    </div>
    <div class="lf-section-body">

<?php if ( $conversations === 0 && $messages === 0 ): ?>
<div class="lf-card" style="text-align:center;padding:40px;color:#94a3b8;">
    <div style="font-size:40px;margin-bottom:12px;">💬</div>
    <div style="font-size:16px;font-weight:600;color:#475569;margin-bottom:6px;">No activity in this period</div>
    <div style="font-size:13px;">Try selecting a different date range above, or check that reporting is enabled in Settings.</div>
</div>
<?php else: ?>

<!-- ── Stat cards row ── -->
<div class="lf-rpt-grid-4">

    <div class="lf-card lf-stat-card">
        <div class="lf-card-title">Conversations</div>
        <div class="lf-stat-value"><?php echo number_format( $conversations ); ?></div>
        <div class="lf-stat-label">Unique sessions</div>
        <div class="lf-stat-sub">Avg <?php echo esc_html( $avg_session ); ?> msgs each</div>
    </div>

    <div class="lf-card lf-stat-card">
        <div class="lf-card-title">Messages</div>
        <div class="lf-stat-value"><?php echo number_format( $messages ); ?></div>
        <div class="lf-stat-label">Total exchanges</div>
        <div class="lf-stat-sub"><?php echo number_format( $input_tok + $output_tok ); ?> tokens used</div>
    </div>

    <div class="lf-card lf-stat-card">
        <div class="lf-card-title">Unanswered Rate</div>
        <div class="lf-stat-value" style="color:<?php echo esc_attr( $unans_rate > 20 ? '#dc2626' : ( $unans_rate > 10 ? '#d97706' : '#16a34a' ) ); ?>">
            <?php echo esc_html( $unans_rate ); ?>%
        </div>
        <div class="lf-stat-label"><?php echo number_format( $unanswered ); ?> of <?php echo number_format( $messages ); ?> msgs</div>
        <div class="lf-stat-sub"><?php echo esc_html( $unans_rate <= 10 ? '✅ Knowledge base healthy' : ( $unans_rate <= 20 ? '⚠️ Review gaps below' : '🔴 Action needed' ) ); ?></div>
    </div>

    <div class="lf-card lf-stat-card">
        <div class="lf-card-title">Est. API Cost</div>
        <div class="lf-stat-value">$<?php echo number_format( $cost, 4 ); ?></div>
        <div class="lf-stat-label">
            <?php if ( $limit_pct !== null ): ?>
                <?php echo esc_html( $limit_pct ); ?>% of $<?php echo number_format( $limit_usd, 2 ); ?> limit
                <div class="lf-stat-bar-wrap">
                    <div class="lf-stat-bar" style="width:<?php echo esc_attr( $limit_pct ); ?>%;background:<?php echo esc_attr( $limit_pct >= 90 ? '#dc2626' : ( $limit_pct >= 60 ? '#d97706' : '#16a34a' ) ); ?>;"></div>
                </div>
            <?php else: ?>
                No spend limit set
            <?php endif; ?>
        </div>
        <div class="lf-stat-sub">In: <?php echo number_format($input_tok); ?> · Out: <?php echo number_format($output_tok); ?> tokens</div>
    </div>

</div>

<!-- ── Activity sparkline + Value callout ── -->
<div class="lf-rpt-grid-3">

    <div class="lf-card">
        <div class="lf-card-title">Conversation Volume Over Time</div>
        <?php if ( ! empty( $spark_data ) ): ?>
        <div class="lf-spark-wrap">
            <div class="lf-spark-bars">
                <?php foreach ( $spark_data as $i => $val ):
                    $h = $spark_max > 0 ? round( ( $val / $spark_max ) * 80 ) : 4;
                    $h = max( $h, 4 );
                ?>
                <div class="lf-spark-bar" style="height:<?php echo (int) $h; ?>px;">
                    <span class="lf-tip"><?php echo esc_html( $spark_labels[ $i ] ?? '' ); ?>: <?php echo (int)$val; ?> conv.</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:11px;color:#94a3b8;margin-top:6px;">
            <span><?php echo esc_html( $spark_labels[0] ?? '' ); ?></span>
            <span><?php echo esc_html( end( $spark_labels ) ?: '' ); ?></span>
        </div>
        <?php else: ?>
        <p class="lf-empty">No data available for this range.</p>
        <?php endif; ?>
    </div>

    <div class="lf-card" style="display:flex;flex-direction:column;justify-content:center;">
        <div class="lf-card-title">Estimated Value Delivered</div>
        <p style="font-size:13px;color:#475569;margin:0 0 4px;">Based on <?php echo number_format($conversations); ?> conversations deflected from support.</p>
        <div class="lf-value-callout">
            <div class="lf-value-icon">💰</div>
            <div class="lf-value-text">
                <div class="lf-value-num">$<?php echo number_format( $deflect_value ); ?></div>
                <div class="lf-value-sub">Est. @ $5 per deflected ticket</div>
            </div>
        </div>
        <p style="font-size:11px;color:#94a3b8;margin:10px 0 0;">API cost: $<?php echo number_format($cost,4); ?> · ROI: <?php echo $cost > 0 ? number_format( $deflect_value / $cost, 0 ) . 'x' : '∞'; ?></p>
    </div>

</div>

<!-- ── Topics + Knowledge gaps ── -->
<div class="lf-rpt-grid-2">

    <div class="lf-card">
        <div class="lf-card-title">Top Topics</div>
        <?php if ( ! empty( $top_topics ) ): ?>
            <?php foreach ( $top_topics as $t ):
                $w = $topic_max > 0 ? round( ( $t['count'] / $topic_max ) * 100 ) : 0;
            ?>
            <div class="lf-topic-row">
                <span class="lf-topic-name"><?php echo esc_html( ucfirst( $t['topic'] ) ); ?></span>
                <div class="lf-topic-track"><div class="lf-topic-fill" style="width:<?php echo esc_attr( $w ); ?>%;"></div></div>
                <span class="lf-topic-count"><?php echo (int)$t['count']; ?></span>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="lf-empty">No topic data for this period.</p>
        <?php endif; ?>
    </div>

    <div class="lf-card">
        <div class="lf-card-title">Knowledge Gaps <span style="font-weight:400;text-transform:none;letter-spacing:0;color:#94a3b8;font-size:11px;">— unanswered questions</span></div>
        <?php if ( ! empty( $unanswered_qs ) ): ?>
        <ul class="lf-gap-list">
            <?php foreach ( $unanswered_qs as $q ): ?>
            <li class="lf-gap-item">
                <span class="lf-gap-badge"><?php echo (int)$q['count']; ?>×</span>
                <span class="lf-gap-q"><?php echo esc_html( mb_strimwidth( $q['question'], 0, 120, '…' ) ); ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <p style="font-size:11px;color:#94a3b8;margin:10px 0 0;">Add these to your knowledge base to reduce the <?php echo esc_html( $unans_rate ); ?>% unanswered rate.</p>
        <?php else: ?>
            <p class="lf-empty">🎉 No unanswered questions in this period.</p>
        <?php endif; ?>
    </div>

</div>

<!-- ── Period breakdown table ── -->
<div class="lf-card" style="margin-bottom:24px;">
    <div class="lf-card-title">Activity Breakdown by <?php echo esc_html( ucfirst( $util['granularity'] ) ); ?></div>
    <?php if ( ! empty( $util_rows ) ): ?>
    <div style="overflow-x:auto;">
    <table class="lf-rpt-table">
        <thead>
            <tr>
                <th>Period</th>
                <th>Conversations</th>
                <th>Messages</th>
                <th>Est. Cost</th>
                <th>Tokens</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $util_rows as $row ): ?>
            <tr>
                <td><?php echo esc_html( $row['label'] ); ?></td>
                <td><?php echo number_format( (int)$row['conversations'] ); ?></td>
                <td><?php echo number_format( (int)$row['messages'] ); ?></td>
                <td>$<?php echo number_format( (float)$row['cost'], 4 ); ?></td>
                <td><?php echo number_format( round( (int)$row['tokens'] / 1000, 1 ) ); ?>K</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
        <p class="lf-empty">No breakdown data available.</p>
    <?php endif; ?>
</div>

<!-- ── Peak usage ── -->
<?php if ( ! empty( $data['peak_hours'] ) || ! empty( $data['peak_days'] ) ): ?>
<div class="lf-rpt-grid-2">

    <?php if ( ! empty( $data['peak_hours'] ) ): ?>
    <div class="lf-card">
        <div class="lf-card-title">Peak Hours</div>
        <?php
        $ph_max = (int)( $data['peak_hours'][0]['count'] ?? 1 );
        foreach ( $data['peak_hours'] as $ph ):
            $hw = $ph_max > 0 ? round( ( $ph['count'] / $ph_max ) * 100 ) : 0;
            $h  = (int)$ph['hour'];
            $hl = $h === 0 ? '12am' : ( $h < 12 ? $h . 'am' : ( $h === 12 ? '12pm' : ( $h - 12 ) . 'pm' ) );
        ?>
        <div class="lf-topic-row">
            <span class="lf-topic-name" style="width:50px;"><?php echo esc_html( $hl ); ?></span>
            <div class="lf-topic-track"><div class="lf-topic-fill" style="width:<?php echo esc_attr( $hw ); ?>%;background:linear-gradient(90deg,#7c3aed,#a78bfa);"></div></div>
            <span class="lf-topic-count"><?php echo (int)$ph['count']; ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ( ! empty( $data['peak_days'] ) ): ?>
    <div class="lf-card">
        <div class="lf-card-title">Peak Days</div>
        <?php
        $pd_max = (int)( $data['peak_days'][0]['count'] ?? 1 );
        foreach ( $data['peak_days'] as $pd ):
            $dw = $pd_max > 0 ? round( ( $pd['count'] / $pd_max ) * 100 ) : 0;
        ?>
        <div class="lf-topic-row">
            <span class="lf-topic-name" style="width:80px;"><?php echo esc_html( $pd['day'] ); ?></span>
            <div class="lf-topic-track"><div class="lf-topic-fill" style="width:<?php echo esc_attr( $dw ); ?>%;background:linear-gradient(90deg,#0891b2,#67e8f9);"></div></div>
            <span class="lf-topic-count"><?php echo (int)$pd['count']; ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>
<?php endif; ?>

<?php endif; // end has-data check ?>

    </div><!-- /lf-section-body usage -->
</div><!-- /card usage -->


<!-- ══════════════════════════════════════════════════════════════════════════
     Card 2: Captured Leads (collapsible, default closed)
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="lf-section-card lf-collapsed" id="lf-card-leads">
    <div class="lf-section-summary" onclick="slbReport.toggleCard('lf-card-leads')">
        <span class="lf-section-arrow">▶</span>
        📋 Captured Leads
        <span class="lf-section-count"><?php echo (int) $lead_count; ?> lead<?php echo $lead_count !== 1 ? 's' : ''; ?></span>
    </div>
    <div class="lf-section-body">

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="font-size:13px;color:#475569;font-weight:500;"><?php echo (int) $lead_count; ?> active lead<?php echo $lead_count !== 1 ? 's' : ''; ?></span>
            </div>
            <?php if ( $lead_count > 0 && $export_url ): ?>
            <a href="<?php echo esc_url( $export_url ); ?>" style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:#1a3a5c;color:#fff;border-radius:6px;font-size:12px;font-weight:600;text-decoration:none;">⬇️ Download CSV</a>
            <?php endif; ?>
        </div>

        <?php if ( empty( $recent_leads ) ): ?>
        <p style="font-size:13px;color:#94a3b8;margin:0;">No contacts yet. Turn on Send to Our Team in Settings → Contact Channels to start collecting.</p>
        <?php else: ?>
        <div style="overflow-x:auto;">
        <table class="lf-rpt-table" id="lf-leads-table">
            <thead><tr>
                <th>Name</th>
                <th>Contact</th>
                <th>Message</th>
                <th>Page</th>
                <th>Date</th>
                <th style="width:240px;">Actions</th>
            </tr></thead>
            <tbody>
                <?php foreach ( $recent_leads as $lead ): ?>
                <tr id="lf-lead-row-<?php echo (int) $lead['id']; ?>">
                    <td><?php echo esc_html( $lead['name'] ); ?></td>
                    <td><?php echo esc_html( implode( ' / ', array_filter( [ $lead['email'], $lead['phone'] ] ) ) ); ?></td>
                    <td style="max-width:320px;">
                        <?php echo nl2br( esc_html( $lead['message'] ?? '' ) ); ?>
                        <?php if ( ! empty( $lead['transcript'] ) ) : ?>
                        <details style="font-size:12px;color:#64748b;"><summary style="cursor:pointer;">Chat transcript</summary><?php echo nl2br( esc_html( $lead['transcript'] ) ); ?></details>
                        <?php endif; ?>
                    </td>
                    <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#94a3b8;font-size:12px;"><?php echo esc_html( $lead['page_url'] ); ?></td>
                    <td style="color:#94a3b8;font-size:12px;white-space:nowrap;"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', strtotime( $lead['created_at'] ) ) ); ?></td>
                    <td>
                        <div class="lf-lead-actions">
                            <button class="lf-btn-delete" onclick="slbLeads.delete(<?php echo (int) $lead['id']; ?>, this)" title="Permanently delete this lead">Delete</button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

    </div><!-- /lf-section-body leads -->
</div><!-- /card leads -->

<?php wp_register_script( 'dskh-reporting-leads-js', false, [], DSKH_VERSION, false ); ob_start(); ?>
var slbLeadsNonce = '<?php echo esc_js( $leads_nonce ); ?>';
var slbLeadsAjax  = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';

var slbLeads = {
    _fadeRow: function(id) {
        var row = document.getElementById('lf-lead-row-' + id);
        if (row) {
            row.style.transition = 'opacity .3s';
            row.style.opacity = '0';
            setTimeout(function(){ row.remove(); }, 310);
        }
    },
    _post: function(action, id, btn, label, extraData, cb) {
        btn.disabled = true;
        btn.textContent = '…';
        var fd = new FormData();
        fd.append('action', action);
        fd.append('id', id);
        fd.append('nonce', slbLeadsNonce);
        if (extraData) {
            Object.keys(extraData).forEach(function(k){ fd.append(k, extraData[k]); });
        }
        fetch(slbLeadsAjax, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (data.success) {
                    cb(id, data.data);
                } else {
                    btn.disabled = false;
                    btn.textContent = label;
                    alert('Error: ' + (data.data || 'Unknown error'));
                }
            })
            .catch(function() {
                btn.disabled = false;
                btn.textContent = label;
                alert('Request failed.');
            });
    },
    delete: function(id, btn) {
        if (!confirm('Permanently delete this lead? This cannot be undone.')) return;
        var self = this;
        this._post('dskh_delete_lead', id, btn, 'Delete', null, function(id) {
            self._fadeRow(id);
        });
    }
};
<?php wp_add_inline_script( 'dskh-reporting-leads-js', ob_get_clean() ); wp_print_scripts( 'dskh-reporting-leads-js' ); ?>

<?php wp_register_script( 'dskh-reporting-js', false, [], DSKH_VERSION, false ); ob_start(); ?>
var slbRunTodayNonce = '<?php echo esc_js( $run_today_nonce ); ?>';
var slbReportAjax    = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';

var slbReport = {
    toggleCard: function(id) {
        var card = document.getElementById(id);
        if (card) card.classList.toggle('lf-collapsed');
    },
    runToday: function(btn) {
        var resultEl = document.getElementById('lf-run-today-result');
        btn.disabled = true;
        btn.textContent = '⏳ Sending…';
        if (resultEl) resultEl.style.display = 'none';
        var fd = new FormData();
        fd.append('action', 'dskh_run_today_report');
        fd.append('nonce', slbRunTodayNonce);
        fetch(slbReportAjax, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (resultEl) {
                    resultEl.style.display     = 'block';
                    resultEl.style.borderColor = data.success ? '#a7f3d0' : '#fca5a5';
                    resultEl.style.background  = data.success ? '#f0fdf4' : '#fff5f5';
                    resultEl.style.color       = data.success ? '#065f46' : '#dc2626';
                    resultEl.textContent       = (data.data && data.data.message) ? data.data.message : (data.success ? 'Report sent.' : 'Failed.');
                }
            })
            .catch(function(e) {
                if (resultEl) {
                    resultEl.style.display     = 'block';
                    resultEl.style.borderColor = '#fca5a5';
                    resultEl.style.background  = '#fff5f5';
                    resultEl.style.color       = '#dc2626';
                    resultEl.textContent       = 'Request failed: ' + e.message;
                }
            })
            .finally(function() {
                btn.disabled    = false;
                btn.textContent = '▶ Run Today\'s Report';
            });
    }
};
<?php wp_add_inline_script( 'dskh-reporting-js', ob_get_clean() ); wp_print_scripts( 'dskh-reporting-js' ); ?>

</div><!-- /wrap -->
