<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
    wp_die( 'You do not have permission to access this page.' );
}

$settings  = DSKH_Settings::get_all();
$nonce            = wp_create_nonce( 'dskh_settings_nonce' );
$_training_nonce  = wp_create_nonce( 'dskh_training_nonce' );
$ajax_url         = admin_url( 'admin-ajax.php' );

// AI provider + key state
$ai_provider    = DSKH_AI::current();
$ai             = DSKH_AI::info();
$api_key_is_set = DSKH_Settings::ai_key_is_set();
// Google Sheets JSON state

// Wizard / health dashboard state
$setup_step = (int) get_option( 'dskh_setup_step', 0 );
$setup_done = get_option( 'dskh_setup_complete', '0' ) === '1';

// Status data used in wizard steps and health dashboard
$_ob_sections  = class_exists( 'DSKH_Training' ) ? DSKH_Training::get_sections() : [];
$_ob_gate_kb   = false;
foreach ( $_ob_sections as $_s ) {
    if ( ! empty( trim( $_s['content'] ?? '' ) ) ) { $_ob_gate_kb = true; break; }
}
$_ob_faqs      = class_exists( 'DSKH_Training' ) ? DSKH_Training::load_faqs() : [];
$_ob_faq_count = count( array_filter( $_ob_faqs, fn( $f ) => ! empty( $f['q'] ) ) );

$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ( $setup_done ? 'favorites' : 'onboarding' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab selection only, no state change

wp_enqueue_script( 'chartjs', DSKH_PLUGIN_URL . 'assets/chart.umd.min.js', [], '4.5.1', true );

$_onboarding_label = $setup_done ? '✅ Health' : '🚀 Get Started';
$_tabs_base = [
    'operate'  => [ 'label' => '🗓 Operate It',          'desc' => 'Launcher status, availability schedule, and offline behaviour' ],
    'usage'    => [ 'label' => '💰 Usage & Limits',      'desc' => 'AI model, cost controls, and alerts' ],
    'track'    => [ 'label' => '📊 Track It',            'desc' => 'Interaction reporting and delivery' ],
    'chatbot'  => [ 'label' => '🤖 Chatbot',             'desc' => 'Widget appearance and settings' ],
    'channels' => [ 'label' => '📡 Contact Channels',    'desc' => 'SMS, email, FAQ, and escalation configuration' ],
    'security' => [ 'label' => '🔒 Security & Licenses', 'desc' => 'API key, bot protection, reCAPTCHA, and Pro license' ],
];

$_onboarding_entry = [ 'onboarding' => [ 'label' => $_onboarding_label, 'desc' => $setup_done ? 'Chatbot status dashboard' : 'Setup wizard' ] ];
$_favorites_entry  = [ 'favorites'  => [ 'label' => '❤️ Favorites',      'desc' => 'Your pinned settings' ] ];

// During setup: wizard first. After setup: Favorites first, Health last.
$tabs = $setup_done
    ? array_merge( $_favorites_entry, $_tabs_base, $_onboarding_entry )
    : array_merge( $_onboarding_entry, $_tabs_base );
wp_register_style( 'slb-deskhub-settings-admin', false, [], DSKH_VERSION );
ob_start();
?>

#slb-settings-page {
    --navy:       #1a3a5c;
    --gold:       #e8a020;
    --gold-light: #fef3dc;
    --green:      #16a34a;
    --amber:      #d97706;
    --red:        #dc2626;
    --surface:    #ffffff;
    --bg:         #f4f6f9;
    --border:     #e2e8f0;
    --text:       #1e293b;
    --muted:      #64748b;
    --radius:     12px;
    --shadow:     0 2px 12px rgba(26,58,92,0.08);
    --shadow-lg:  0 8px 32px rgba(26,58,92,0.13);
    font-family: system-ui, -apple-system, sans-serif;
    color: var(--text);
    max-width: 900px;
}

/* ── Page Header ─────────────────────────────────────────────── */
.slb-settings-title {
    font-family: Georgia, serif;
    font-size: 28px;
    color: var(--navy);
    margin: 0 0 4px;
    line-height: 1.2;
}
.slb-settings-subtitle {
    color: var(--muted);
    font-size: 14px;
    margin: 0 0 24px;
}

/* ── About / Free-vs-Pro matrix ──────────────────────────────── */
.slb-about-matrix { width:100%; border-collapse:collapse; font-size:13px; margin-top:4px; }
.slb-about-matrix thead th { text-align:left; padding:8px 12px; font-size:11px; font-weight:600;
    color:#64748b; border-bottom:1px solid #e2e8f0; text-transform:uppercase; letter-spacing:.05em;
    background:#f8fafc; }
.slb-col-free { text-align:center; width:80px; }
.slb-col-pro  { text-align:center; width:80px; color:#1a3a5c; font-weight:600; }
.slb-about-matrix tbody td { padding:8px 12px; border-bottom:1px solid #f1f5f9; }
.slb-about-matrix tbody td:not(:first-child) { text-align:center; color:#16a34a; }
.slb-about-matrix tr.slb-matrix-group td { background:#f8fafc; font-size:11px; font-weight:600;
    color:#64748b; text-transform:uppercase; letter-spacing:.05em; padding:6px 12px; }

/* ── Tab Nav ─────────────────────────────────────────────────── */
.slb-tab-nav {
    display: flex;
    gap: 4px;
    border-bottom: 2px solid var(--border);
    margin-bottom: 24px;
    flex-wrap: wrap;
}
.slb-tab-btn {
    padding: 10px 18px;
    border: none;
    background: none;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 14px;
    font-weight: 500;
    color: var(--muted);
    cursor: pointer;
    border-bottom: 2px solid transparent;
    margin-bottom: -2px;
    border-radius: 6px 6px 0 0;
    transition: color 0.15s, background 0.15s;
    white-space: nowrap;
}
.slb-tab-btn:hover { color: var(--navy); background: #f0f4f8; }
.slb-tab-btn.slb-active {
    color: var(--navy);
    border-bottom-color: var(--navy);
    font-weight: 600;
}

/* ── Tab Panels ──────────────────────────────────────────────── */
.slb-tab-panel { display: none; }
.slb-tab-panel.slb-active { display: block; }

/* ── Tab nav divider ─────────────────────────────────────────── */
.slb-tab-nav { align-items: center; }

/* ── Favorites heart button ──────────────────────────────────── */
.slb-settings-card { position: relative; }
.slb-card-fav-btn {
    position: absolute;
    top: 14px;
    right: 16px;
    background: none;
    border: none;
    font-size: 16px;
    cursor: pointer;
    opacity: 0.3;
    transition: opacity 0.15s, transform 0.15s;
    padding: 0;
    line-height: 1;
    z-index: 1;
}
.slb-card-fav-btn:hover { opacity: 0.7; transform: scale(1.2); }
.slb-card-fav-btn.slb-fav-active { opacity: 1; }

/* ── Card ────────────────────────────────────────────────────── */
.slb-settings-card {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    margin-bottom: 20px;
    overflow: hidden;
}
.slb-settings-card-header {
    padding: 16px 22px;
    border-bottom: 1px solid var(--border);
    background: #f8fafc;
}
.slb-settings-card-header h3 {
    font-family: Georgia, serif;
    font-size: 16px;
    color: var(--navy);
    margin: 0 0 2px;
    font-weight: 400;
    border: none;
    padding: 0;
}
.slb-settings-card-header p {
    font-size: 12px;
    color: var(--muted);
    margin: 0;
}
.slb-settings-card-body { padding: 22px; }

/* ── Form Fields ─────────────────────────────────────────────── */
.slb-field-row {
    display: grid;
    grid-template-columns: 220px 1fr;
    gap: 16px;
    align-items: start;
    padding: 14px 0;
    border-bottom: 1px solid var(--border);
}
.slb-field-row:last-child { border-bottom: none; padding-bottom: 0; }
.slb-field-row:first-child { padding-top: 0; }

.slb-field-label {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text);
    padding-top: 8px;
}
.slb-field-hint {
    font-size: 12px;
    color: var(--muted);
    margin-top: 3px;
    line-height: 1.5;
    font-weight: 400;
}

.slb-input,
.slb-select,
.slb-textarea {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13.5px;
    color: var(--text);
    background: #f8fafc;
    box-sizing: border-box;
    transition: border-color 0.15s, background 0.15s;
}
.slb-input:focus,
.slb-select:focus,
.slb-textarea:focus {
    outline: none;
    border-color: var(--navy);
    background: #fff;
}
.slb-textarea { min-height: 80px; resize: vertical; line-height: 1.6; }
.slb-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24'%3E%3Cpath fill='%2364748b' d='M7 10l5 5 5-5z'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 32px; }

/* Toggle Switch */
.slb-toggle-wrap {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-top: 4px;
}
.slb-toggle {
    position: relative;
    width: 44px;
    height: 24px;
    flex-shrink: 0;
}
.slb-toggle input { opacity: 0; width: 0; height: 0; }
.slb-toggle-slider {
    position: absolute;
    inset: 0;
    background: var(--border);
    border-radius: 24px;
    cursor: pointer;
    transition: background 0.2s;
}
.slb-toggle-slider::before {
    content: '';
    position: absolute;
    width: 18px;
    height: 18px;
    left: 3px;
    top: 3px;
    background: #fff;
    border-radius: 50%;
    transition: transform 0.2s;
    box-shadow: 0 1px 3px rgba(0,0,0,0.2);
}
.slb-toggle input:checked + .slb-toggle-slider { background: var(--navy); }
.slb-toggle input:checked + .slb-toggle-slider::before { transform: translateX(20px); }
.slb-toggle-label { font-size: 13px; color: var(--muted); }

/* ── Save Button Bar ─────────────────────────────────────────── */
.slb-save-bar {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 0 0;
}
.slb-save-primary {
    padding: 10px 26px;
    background: var(--navy);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s, transform 0.1s;
}
.slb-save-primary:hover { background: #15304d; }
.slb-save-primary:active { transform: scale(0.97); }
.slb-save-primary:disabled { opacity: 0.5; cursor: not-allowed; }
.slb-save-status {
    font-size: 13px;
    font-weight: 600;
    color: var(--green);
    opacity: 0;
    transition: opacity 0.3s;
}
.slb-save-status.slb-visible { opacity: 1; }
.slb-save-status.slb-error { color: var(--red); }

/* ── Coming Soon Badge ───────────────────────────────────────── */
.slb-coming-soon {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--gold-light);
    border: 1px solid var(--gold);
    color: #92540a;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    padding: 3px 10px;
    border-radius: 20px;
    margin-left: 10px;
    vertical-align: middle;
}
.slb-coming-soon-notice {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 8px;
    padding: 14px 16px;
    font-size: 13px;
    color: #92400e;
    line-height: 1.6;
    margin-bottom: 20px;
}

/* ── Templates ───────────────────────────────────────────────── */
#slb-template-list { margin-bottom: 16px; }

.slb-template-item {
    border: 1px solid var(--border);
    border-radius: 10px;
    margin-bottom: 12px;
    background: var(--surface);
    overflow: hidden;
    transition: box-shadow 0.15s;
}
.slb-template-item:hover { box-shadow: var(--shadow); }

.slb-template-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    background: #f8fafc;
    border-bottom: 1px solid var(--border);
}
.slb-template-name-input {
    flex: 1;
    padding: 6px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--navy);
    background: #fff;
}
.slb-template-name-input:focus { outline: none; border-color: var(--navy); }
.slb-template-channel-select {
    padding: 6px 28px 6px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 12px;
    font-weight: 600;
    color: var(--muted);
    background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24'%3E%3Cpath fill='%2364748b' d='M7 10l5 5 5-5z'/%3E%3C/svg%3E") no-repeat right 8px center;
    appearance: none;
    flex-shrink: 0;
}
.slb-template-channel-select:focus { outline: none; border-color: var(--navy); }
.slb-template-remove {
    background: none;
    border: none;
    color: var(--muted);
    cursor: pointer;
    font-size: 18px;
    padding: 2px 6px;
    border-radius: 4px;
    line-height: 1;
    flex-shrink: 0;
    transition: color 0.15s, background 0.15s;
}
.slb-template-remove:hover { color: var(--red); background: #fef2f2; }

.slb-template-body { padding: 14px 16px; }
.slb-template-subject {
    width: 100%;
    padding: 7px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    margin-bottom: 10px;
    background: #f8fafc;
    box-sizing: border-box;
}
.slb-template-subject:focus { outline: none; border-color: var(--navy); background: #fff; }
.slb-template-subject-wrap { display: none; }
.slb-template-subject-wrap.slb-visible { display: block; }

.slb-template-message {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    min-height: 80px;
    resize: vertical;
    line-height: 1.6;
    background: #f8fafc;
    box-sizing: border-box;
}
.slb-template-message:focus { outline: none; border-color: var(--navy); background: #fff; }
.slb-template-char-count { font-size: 11px; color: var(--muted); margin-top: 4px; text-align: right; }
.slb-template-char-count.slb-warn { color: var(--amber); font-weight: 600; }

.slb-add-template-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 12px;
    background: var(--gold-light);
    border: 1px dashed var(--gold);
    border-radius: 10px;
    color: #92540a;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s;
    margin-bottom: 16px;
}
.slb-add-template-btn:hover { background: #fde8b5; }

/* ── Chat Icon Upload ────────────────────────────────────────── */
.slb-icon-upload-wrap {
    display: flex;
    align-items: flex-start;
    gap: 16px;
}
.slb-icon-preview {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    border: 2px solid var(--border);
    overflow: hidden;
    background: var(--navy);
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}
.slb-icon-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    border-radius: 50%;
}
.slb-icon-placeholder svg {
    width: 28px;
    height: 28px;
    fill: #ffffff;
}
.slb-icon-actions {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding-top: 4px;
}
.slb-icon-select-btn {
    padding: 7px 14px;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 7px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 500;
    color: var(--navy);
    cursor: pointer;
    transition: background 0.15s, border-color 0.15s;
    text-align: left;
}
.slb-icon-select-btn:hover { background: #e8eef5; border-color: var(--navy); }
.slb-icon-remove-btn {
    padding: 5px 12px;
    background: none;
    border: 1px solid var(--border);
    border-radius: 7px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 12px;
    color: var(--red);
    cursor: pointer;
    transition: background 0.15s;
    text-align: left;
    width: fit-content;
}
.slb-icon-remove-btn:hover { background: #fef2f2; }

/* ── Template Summary Card ───────────────────────────────────── */
.slb-templates-layout {
    display: grid;
    grid-template-columns: 1fr 260px;
    gap: 20px;
    align-items: start;
}
@media (max-width: 780px) { .slb-templates-layout { grid-template-columns: 1fr; } }

.slb-template-summary-card {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    overflow: hidden;
    position: sticky;
    top: 32px;
}
.slb-template-summary-header {
    background: var(--navy);
    padding: 14px 18px;
    color: #fff;
}
.slb-template-summary-header h3 {
    font-family: Georgia, serif;
    font-size: 15px;
    font-weight: 400;
    margin: 0;
    color: #fff;
    border: none;
    padding: 0;
}
.slb-template-summary-header p {
    font-size: 11px;
    color: rgba(255,255,255,0.6);
    margin: 3px 0 0;
}
.slb-template-summary-list { padding: 8px 0; }
.slb-template-summary-empty {
    padding: 20px 18px;
    font-size: 13px;
    color: var(--muted);
    text-align: center;
}
.slb-summary-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 18px;
    border-bottom: 1px solid var(--border);
    transition: background 0.1s;
}
.slb-summary-row:last-child { border-bottom: none; }
.slb-summary-row:hover { background: #f8fafc; }
.slb-summary-name {
    flex: 1;
    font-size: 13px;
    font-weight: 600;
    color: var(--text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.slb-summary-channel {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    padding: 2px 8px;
    border-radius: 12px;
    flex-shrink: 0;
}
.slb-summary-channel.sms  { background: #dbeafe; color: #1d4ed8; }
.slb-summary-channel.email { background: #dcfce7; color: #15803d; }
.slb-summary-channel.both  { background: var(--gold-light); color: #92540a; }

/* ── Crop Modal ──────────────────────────────────────────────── */
#lf-crop-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(10, 20, 35, 0.80);
    z-index: 999999;
    align-items: center;
    justify-content: center;
    padding: 24px;
}
#lf-crop-modal-overlay.lf-open { display: flex; }

#slb-crop-modal {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow-lg);
    max-width: 560px;
    width: 100%;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.slb-crop-modal-header {
    background: var(--navy);
    padding: 16px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #fff;
}
.slb-crop-modal-title {
    font-family: Georgia, serif;
    font-size: 17px;
    font-weight: 400;
}
.slb-crop-modal-close {
    background: none;
    border: none;
    color: rgba(255,255,255,0.7);
    font-size: 22px;
    cursor: pointer;
    padding: 0 4px;
    line-height: 1;
    transition: color 0.15s;
}
.slb-crop-modal-close:hover { color: #fff; }

.slb-crop-modal-body {
    padding: 22px;
    background: #1a1a2e;
    position: relative;
}
.slb-crop-container {
    width: 100%;
    height: 340px;
    position: relative;
    overflow: hidden;
}
.slb-crop-container img {
    max-width: 100%;
    display: block;
}
.slb-crop-container cropper-canvas {
    display: block;
    width: 100%;
    height: 100%;
}

/* Circle crop overlay hint */
.slb-crop-circle-hint {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 200px;
    height: 200px;
    border-radius: 50%;
    border: 2px dashed rgba(232,160,32,0.6);
    pointer-events: none;
    z-index: 10;
    box-shadow: 0 0 0 9999px rgba(10,20,35,0.45);
}

.slb-crop-modal-footer {
    padding: 16px 22px;
    border-top: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.slb-crop-hint-text {
    font-size: 12px;
    color: var(--muted);
    flex: 1;
}
.slb-crop-actions { display: flex; gap: 10px; }
.slb-crop-cancel-btn {
    padding: 9px 18px;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 7px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 500;
    color: var(--muted);
    cursor: pointer;
    transition: background 0.15s;
}
.slb-crop-cancel-btn:hover { background: #e8eef5; }
.slb-crop-apply-btn {
    padding: 9px 22px;
    background: var(--navy);
    border: none;
    border-radius: 7px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 600;
    color: #fff;
    cursor: pointer;
    transition: background 0.15s;
}
.slb-crop-apply-btn:hover { background: #15304d; }
.slb-crop-apply-btn:disabled { opacity: 0.5; cursor: not-allowed; }


/* ── Toast ───────────────────────────────────────────────────── */
#slb-settings-toast {
    position: fixed;
    bottom: 28px;
    left: 50%;
    transform: translateX(-50%) translateY(20px);
    background: var(--navy);
    color: #fff;
    padding: 10px 22px;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 500;
    box-shadow: var(--shadow-lg);
    opacity: 0;
    transition: opacity 0.25s, transform 0.25s;
    z-index: 200000;
    pointer-events: none;
}
#slb-settings-toast.slb-show { opacity: 1; transform: translateX(-50%) translateY(0); }
#slb-settings-toast.slb-error { background: var(--red); }
/* ── Modal ────────────────────────────────────────────────────── */
.slb-modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:99999; align-items:center; justify-content:center; padding:20px; }
.slb-modal-overlay.slb-modal-open { display:flex; }
.slb-modal { background:#fff; border-radius:14px; width:100%; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,.25); }
.slb-modal-header { display:flex; align-items:center; justify-content:space-between; padding:16px 20px; background:var(--navy); border-radius:14px 14px 0 0; }
.slb-modal-title { font-family:'DM Serif Display',serif; font-size:18px; color:#fff; }
.slb-modal-close { background:none; border:none; cursor:pointer; color:#93c5fd; font-size:22px; padding:0 4px; line-height:1; transition:color .15s; }
.slb-modal-close:hover { color:#fff; }
.slb-modal-body { padding:20px; }

/* ── Pro hint badge ──────────────────────────────────────────────── */
.slb-pro-badge {
    position: relative;
    display: inline-flex;
    align-items: center;
    background: #fef3dc;
    color: #d97706;
    border: 1px solid #f59e0b;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 700;
    padding: 2px 6px;
    vertical-align: middle;
    margin-left: 6px;
    cursor: default;
    user-select: none;
    white-space: nowrap;
    line-height: 1.4;
}
.slb-pro-tip {
    display: none;
    position: absolute;
    left: 0;
    bottom: calc(100% + 6px);
    width: 240px;
    background: #1e293b;
    color: #f8fafc;
    font-size: 12px;
    font-weight: 400;
    padding: 10px 12px;
    border-radius: 8px;
    box-shadow: 0 4px 16px rgba(0,0,0,.25);
    z-index: 9999;
    line-height: 1.5;
    white-space: normal;
    pointer-events: none;
}
.slb-pro-tip a {
    display: block;
    margin-top: 6px;
    color: #93c5fd;
    font-size: 11px;
    pointer-events: auto;
}
.slb-pro-badge:hover .slb-pro-tip,
.slb-pro-badge:focus .slb-pro-tip,
.slb-pro-badge:focus-within .slb-pro-tip { display: block; }
.slb-pro-note-row { padding: 6px 0; }
.slb-pro-coming-soon {
    display: inline-flex;
    align-items: center;
    background: #f0f9ff;
    color: #0369a1;
    border: 1px solid #bae6fd;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 700;
    padding: 2px 8px;
    vertical-align: middle;
    margin-left: 8px;
    text-decoration: none;
    white-space: nowrap;
}
.slb-pro-coming-soon:hover { background: #e0f2fe; color: #0369a1; }
<?php wp_add_inline_style( 'slb-deskhub-settings-admin', ob_get_clean() ); wp_print_styles( 'slb-deskhub-settings-admin' ); ?>

<div id="slb-settings-page">

    <!-- Page Header -->
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;gap:16px;flex-wrap:wrap;">
        <div>
            <h1 class="slb-settings-title" style="margin:0 0 4px;">⚙️ Settings</h1>
            <p class="slb-settings-subtitle" style="margin:0;">Configure your AI chatbot appearance, behaviour, and integrations. <?php echo wp_kses_post( DSKH_Pro_Features::coming_soon_notice() ); ?></p>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-shrink:0;padding-top:4px;">
            <button type="button" onclick="slbSettings.exportSettings(this)"
                style="display:flex;align-items:center;gap:6px;padding:7px 13px;background:#fff;border:1px solid var(--border);border-radius:8px;font-size:12px;font-weight:600;color:var(--navy);cursor:pointer;font-family:'DM Sans',sans-serif;transition:border-color .15s,background .15s;"
                onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
                ⬇️ Export Settings
            </button>
            <button type="button" onclick="slbSettings.openImportSettings()"
                style="display:flex;align-items:center;gap:6px;padding:7px 13px;background:#fff;border:1px solid var(--border);border-radius:8px;font-size:12px;font-weight:600;color:var(--navy);cursor:pointer;font-family:'DM Sans',sans-serif;transition:border-color .15s,background .15s;"
                onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
                ⬆️ Import Settings
            </button>
        </div>
    </div>


    <!-- Tab Navigation -->
    <?php $_config_tab_keys = [ 'usage', 'track', 'chatbot', 'channels', 'security', 'onboarding' ]; ?>
    <div class="slb-tab-nav">
        <?php $divider_done = false; foreach ( $tabs as $key => $tab ): ?>
        <?php if ( ! $divider_done && in_array( $key, $_config_tab_keys, true ) ): $divider_done = true; ?>
        <div style="width:1px;background:var(--border);margin:6px 4px;align-self:stretch;flex-shrink:0;"></div>
        <?php endif; ?>
        <button class="slb-tab-btn <?php echo $active_tab === $key ? 'slb-active' : ''; ?>"
                onclick="slbSettings.switchTab('<?php echo esc_js( $key ); ?>', this)">
            <?php echo esc_html( $tab['label'] ); ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- ── Tab: Favorites ───────────────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'favorites' ? 'slb-active' : ''; ?>" id="slb-tab-favorites">
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>❤️ Favorites</h3>
                <p>Quick access to the settings you use most. Click ❤️ on any settings card to pin it here.</p>
            </div>
            <div class="slb-settings-card-body" id="slb-favorites-body">
                <p id="slb-favorites-empty" style="color:var(--muted);font-size:13px;margin:0;">No favorites yet. Browse your settings tabs and click <strong>❤️</strong> on any card to pin it here.</p>
                <div id="slb-favorites-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-top:0;"></div>
            </div>
        </div>
    </div>

    <!-- ── Tab: Onboarding / Health ─────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'onboarding' ? 'slb-active' : ''; ?>" id="slb-tab-onboarding">
    <?php if ( ! $setup_done ): ?>

        <?php
        // Step definitions for progress track
        $_wizard_steps = [
            0 => [ 'icon' => '🔌', 'label' => 'Connect' ],
            1 => [ 'icon' => '📡', 'label' => 'Channels' ],
            2 => [ 'icon' => '🎨', 'label' => 'Brand it' ],
            3 => [ 'icon' => '💰', 'label' => 'Spending' ],
            4 => [ 'icon' => '🧠', 'label' => 'Teach it' ],
            5 => [ 'icon' => '🚀', 'label' => 'Go Live' ],
        ];
        ?>
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>🚀 Get Started</h3>
                <p>Complete each step to set up your chatbot. Your progress is saved automatically.</p>
            </div>
            <div class="slb-settings-card-body">

                <!-- Progress Track -->
                <div style="display:flex;align-items:center;justify-content:center;padding:4px 0 28px;gap:0;">
                    <?php foreach ( $_wizard_steps as $i => $step ):
                        $state      = $setup_step > $i ? 'done' : ( $setup_step === $i ? 'active' : 'pending' );
                        $node_bg    = $state === 'done' ? '#16a34a' : ( $state === 'active' ? '#1a3a5c' : '#e2e8f0' );
                        $node_color = $state === 'pending' ? '#94a3b8' : '#fff';
                        $label_w    = $state === 'active' ? '700' : '500';
                        $label_c    = $state === 'active' ? '#1a3a5c' : '#94a3b8';
                        $line_bg    = $setup_step > $i ? '#16a34a' : '#e2e8f0';
                    ?>
                    <div style="display:flex;flex-direction:column;align-items:center;gap:6px;flex:0 0 auto;min-width:64px;<?php echo $state === 'done' ? 'cursor:pointer;' : ''; ?>"<?php if ( $state === 'done' ): ?> onclick="slbSettings.goBackStep(<?php echo (int) $i; ?>,this)" title="Back to <?php echo esc_attr( $step['label'] ); ?>"<?php endif; ?>>
                        <div style="width:40px;height:40px;border-radius:50%;background:<?php echo esc_attr( $node_bg ); ?>;color:<?php echo esc_attr( $node_color ); ?>;display:flex;align-items:center;justify-content:center;font-size:<?php echo esc_attr( $state === 'done' ? '16px' : '17px' ); ?>;font-weight:700;flex-shrink:0;">
                            <?php echo $state === 'done' ? '✓' : esc_html( $step['icon'] ); ?>
                        </div>
                        <span style="font-size:11px;font-weight:<?php echo esc_attr( $label_w ); ?>;color:<?php echo esc_attr( $label_c ); ?>;text-align:center;white-space:nowrap;"><?php echo esc_html( $step['label'] ); ?></span>
                    </div>
                    <?php if ( $i < 5 ): ?>
                    <div style="height:2px;flex:1;background:<?php echo esc_attr( $line_bg ); ?>;margin-bottom:22px;"></div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <!-- Step Content -->
                <div style="border-top:1px solid #e2e8f0;padding-top:24px;">

                    <?php if ( $setup_step === 0 ): /* ─ Step 0: Connect ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">How will your chatbot answer questions?</h3>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">You can always change this later in Security settings.</p>
                    <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:20px;">
                        <label style="cursor:pointer;padding:16px;border:2px solid <?php echo ($settings['kb_only_mode'] ?? '0') !== '1' ? '#1a3a5c' : '#e2e8f0'; ?>;border-radius:10px;display:flex;gap:14px;align-items:flex-start;" id="slb-onboard-ai-card">
                            <input type="radio" name="slb-onboard-mode" id="slb-onboard-mode-ai" value="ai" <?php checked( ($settings['kb_only_mode'] ?? '0'), '0' ); ?> onchange="slbSettings.onboardModeChange()">
                            <div>
                                <div style="font-weight:700;color:#1a3a5c;font-size:14px;">🤖 AI-Powered <span style="background:#e8f5e9;color:#2e7d32;font-size:10px;font-weight:700;padding:2px 6px;border-radius:8px;margin-left:6px;">Recommended</span></div>
                                <div style="font-size:13px;color:#64748b;margin-top:4px;">Your chatbot uses Claude, ChatGPT or Gemini to understand questions and answer intelligently from your business content. Typical cost: $0.50–$3/month.</div>
                            </div>
                        </label>
                        <label style="cursor:pointer;padding:16px;border:2px solid <?php echo ($settings['kb_only_mode'] ?? '0') === '1' ? '#1a3a5c' : '#e2e8f0'; ?>;border-radius:10px;display:flex;gap:14px;align-items:flex-start;" id="slb-onboard-kb-card">
                            <input type="radio" name="slb-onboard-mode" id="slb-onboard-mode-kb" value="kb" <?php checked( ($settings['kb_only_mode'] ?? '0'), '1' ); ?> onchange="slbSettings.onboardModeChange()">
                            <div>
                                <div style="font-weight:700;color:#1a3a5c;font-size:14px;">📋 FAQ-Only Mode</div>
                                <div style="font-size:13px;color:#64748b;margin-top:4px;">Your chatbot matches visitor questions against your FAQ list using keyword search. No AI subscription needed. Best for predictable Q&amp;A.</div>
                            </div>
                        </label>
                    </div>
                    <div id="slb-onboard-api-key-section" style="<?php echo ($settings['kb_only_mode'] ?? '0') === '1' ? 'display:none;' : ''; ?>">
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:16px;">
                            <label for="slb-onboard-provider" style="display:block;font-weight:600;font-size:13px;color:#1a3a5c;margin-bottom:8px;">AI Provider</label>
                            <select id="slb-onboard-provider" class="slb-select" style="max-width:400px;display:block;margin-bottom:12px;" onchange="slbSettings.showProvider(this.value)">
                                <?php foreach ( DSKH_AI::PROVIDERS as $_pid => $_p ) : ?>
                                <option value="<?php echo esc_attr( $_pid ); ?>" <?php selected( $ai_provider, $_pid ); ?>><?php echo esc_html( $_p['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php foreach ( DSKH_AI::PROVIDERS as $_pid => $_p ) : ?>
                            <div data-ai-provider="<?php echo esc_attr( $_pid ); ?>" style="<?php echo $_pid === $ai_provider ? '' : 'display:none;'; ?>">
                                <?php if ( DSKH_Settings::ai_key_is_set( $_pid ) ) : ?>
                                <div style="color:#16a34a;font-size:13px;">✓ API key already saved. You're ready to continue.</div>
                                <?php else : ?>
                                <input type="password" id="slb-onboard-key-<?php echo esc_attr( $_pid ); ?>" class="slb-input" style="max-width:400px;font-family:monospace;display:block;margin-bottom:6px;" placeholder="<?php echo esc_attr( $_p['placeholder'] ); ?>" autocomplete="new-password" aria-label="<?php echo esc_attr( $_p['company'] ); ?> API key">
                                <div class="slb-field-hint">Get your key at <a href="<?php echo esc_url( $_p['key_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $_p['key_url'], PHP_URL_HOST ) ); ?></a>. Encrypted with AES-256-GCM.</div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;margin-top:0;">
                        <button class="slb-save-primary" onclick="slbSettings.saveStep0(this)">Save &amp; Continue →</button>
                        <span class="slb-save-status" id="slb-step0-status"></span>
                    </div>

                    <?php elseif ( $setup_step === 1 ): /* ─ Step 1: Channels ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">How can visitors reach you?</h3>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">Choose which contact options appear in the launcher. Icons and colors are customizable in the Channels tab.</p>
                    <div class="slb-field-row">
                        <div class="slb-field-label">💬 Chat<div class="slb-field-hint">AI chat (or FAQ-only).</div></div>
                        <div class="slb-toggle-wrap"><label class="slb-toggle"><input type="checkbox" id="slb-onboard-show-chat" <?php checked( $settings['fab_show_chat'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label><span class="slb-toggle-label">Show Chat</span></div>
                    </div>
                    <div class="slb-field-row">
                        <div class="slb-field-label">📱 SMS / Text<div class="slb-field-hint">A "Text Us" button using your phone number.</div></div>
                        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                            <div class="slb-toggle-wrap"><label class="slb-toggle"><input type="checkbox" id="slb-onboard-show-sms" <?php checked( $settings['fab_show_sms'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label><span class="slb-toggle-label">Show SMS</span></div>
                            <input type="text" class="slb-input" id="slb-onboard-phone" placeholder="555-867-5309" value="<?php echo esc_attr( $settings['support_phone'] ?? '' ); ?>" style="max-width:240px;">
                        </div>
                    </div>
                    <div class="slb-field-row">
                        <div class="slb-field-label">✉️ Email<div class="slb-field-hint">An "Email Us" button.</div></div>
                        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                            <div class="slb-toggle-wrap"><label class="slb-toggle"><input type="checkbox" id="slb-onboard-show-email" <?php checked( $settings['fab_show_email'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label><span class="slb-toggle-label">Show Email</span></div>
                            <input type="email" class="slb-input" id="slb-onboard-email" placeholder="support@yourbusiness.com" value="<?php echo esc_attr( $settings['fab_email'] ?? '' ); ?>" style="max-width:300px;">
                        </div>
                    </div>
                    <div class="slb-field-row">
                        <div class="slb-field-label">❓ FAQ Page<div class="slb-field-hint">A link to your FAQ page on your website.</div></div>
                        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                            <div class="slb-toggle-wrap"><label class="slb-toggle"><input type="checkbox" id="slb-onboard-show-faq" <?php checked( $settings['fab_show_faq'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label><span class="slb-toggle-label">Show FAQ</span></div>
                            <input type="url" class="slb-input" id="slb-onboard-faq-url" placeholder="https://yourbusiness.com/faq" value="<?php echo esc_attr( $settings['fab_faq_url'] ?? '' ); ?>" style="max-width:320px;">
                        </div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(0,this)">← Back</button>
                        <button class="slb-save-primary" onclick="slbSettings.saveStep1(this)">Save &amp; Continue →</button>
                        <span class="slb-save-status" id="slb-step1-status"></span>
                    </div>

                    <?php elseif ( $setup_step === 2 ): /* ─ Step 2: Brand it ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">How should your chatbot introduce itself?</h3>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">You can fine-tune every color and the full color palette in the Chatbot tab.</p>
                    <div class="slb-field-row">
                        <div class="slb-field-label">Chatbot Name<div class="slb-field-hint">Shown in the chat window header.</div></div>
                        <input type="text" id="slb-onboard-name" class="slb-input" placeholder="e.g. Ask Maya" value="<?php echo esc_attr( $settings['chatbot_name'] ?? '' ); ?>">
                    </div>
                    <div class="slb-field-row">
                        <div class="slb-field-label">Opening Greeting<div class="slb-field-hint">The first message shown when a visitor opens the chat.</div></div>
                        <textarea id="slb-onboard-greeting" class="slb-textarea"><?php echo esc_textarea( $settings['widget_greeting'] ?? '' ); ?></textarea>
                    </div>
                    <div class="slb-field-row">
                        <div class="slb-field-label">Button Color<div class="slb-field-hint">Accent color for the chat launcher button.</div></div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <input type="color" id="slb-onboard-fab-color" value="<?php echo esc_attr( $settings['fab_color'] ?? '#1a3a5c' ); ?>" style="width:48px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" oninput="document.getElementById('slb-onboard-fab-color-hex').value=this.value">
                            <input type="text" class="slb-input" id="slb-onboard-fab-color-hex" value="<?php echo esc_attr( $settings['fab_color'] ?? '#1a3a5c' ); ?>" style="width:110px;" maxlength="7" oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value)){document.getElementById('slb-onboard-fab-color').value=this.value}">
                        </div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(1,this)">← Back</button>
                        <button class="slb-save-primary" onclick="slbSettings.saveStep2(this)">Save &amp; Continue →</button>
                        <span class="slb-save-status" id="slb-step2-status"></span>
                    </div>

                    <?php elseif ( $setup_step === 3 ): /* ─ Step 3: Spending ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">Set AI spending limits</h3>
                    <?php if ( ($settings['kb_only_mode'] ?? '0') === '1' ): ?>
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:14px 16px;color:#15803d;font-size:13px;margin-bottom:20px;">
                        ✓ In FAQ-only mode your chatbot doesn't use an AI provider, so there's no spending to limit. You can skip this step.
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(2,this)">← Back</button>
                        <button class="slb-save-primary" onclick="slbSettings.advanceStep(4, this)">Skip →</button>
                    </div>
                    <?php else: ?>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">Prevent runaway API costs. You can adjust this any time in Usage &amp; Limits.</p>
                    <div class="slb-field-row">
                        <div class="slb-field-label">Enable spending limit</div>
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle">
                                <input type="checkbox" id="slb-onboard-rate-enabled" <?php checked( $settings['rate_limit_enabled'] ?? '0', '1' ); ?>
                                       onchange="const f=document.getElementById('slb-onboard-rate-fields');f.style.opacity=this.checked?'1':'0.4';f.style.pointerEvents=this.checked?'':'none'">
                                <span class="slb-toggle-slider"></span>
                            </label>
                            <span class="slb-toggle-label"><?php echo ( $settings['rate_limit_enabled'] ?? '0' ) === '1' ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                    </div>
                    <div id="slb-onboard-rate-fields" style="<?php echo ($settings['rate_limit_enabled'] ?? '0') !== '1' ? 'opacity:0.4;pointer-events:none;' : ''; ?>">
                        <div class="slb-field-row">
                            <div class="slb-field-label">Spending cap (USD)<div class="slb-field-hint">Chatbot pauses when this amount is reached for the period.</div></div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span style="font-size:15px;color:#64748b;">$</span>
                                <input type="number" class="slb-input" id="slb-onboard-rate-usd" min="0.01" step="0.01" style="width:110px;" value="<?php echo esc_attr( $settings['rate_limit_usd'] ?? '10' ); ?>">
                                <select class="slb-select" id="slb-onboard-rate-period" style="width:130px;">
                                    <option value="monthly" <?php selected( $settings['rate_limit_period'] ?? 'monthly', 'monthly' ); ?>>/&nbsp;month</option>
                                    <option value="weekly"  <?php selected( $settings['rate_limit_period'] ?? 'monthly', 'weekly' ); ?>>/&nbsp;week</option>
                                    <option value="daily"   <?php selected( $settings['rate_limit_period'] ?? 'monthly', 'daily' ); ?>>/&nbsp;day</option>
                                </select>
                            </div>
                        </div>
                        <div class="slb-field-row">
                            <div class="slb-field-label">Alert email<div class="slb-field-hint">Notified at 80% of your cap.</div></div>
                            <input type="email" class="slb-input" id="slb-onboard-rate-email" style="max-width:320px;" placeholder="admin@yourdomain.com" value="<?php echo esc_attr( $settings['rate_alert_email'] ?? '' ); ?>">
                        </div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(2,this)">← Back</button>
                        <button class="slb-save-primary" onclick="slbSettings.saveStep3(this)">Save &amp; Continue →</button>
                        <span class="slb-save-status" id="slb-step3-status"></span>
                    </div>
                    <?php endif; ?>

                    <?php elseif ( $setup_step === 4 ): /* ─ Step 4: Teach it ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">Add your business knowledge</h3>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">Your chatbot answers from your knowledge base and FAQ list. Add your business details, policies, and common questions — the more content, the better the answers.</p>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:20px;">
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;text-align:center;">
                            <div style="font-size:28px;margin-bottom:4px;"><?php echo $_ob_gate_kb ? '✅' : '⬜'; ?></div>
                            <div style="font-weight:600;color:#1a3a5c;font-size:13px;">Knowledge Base</div>
                            <div style="font-size:12px;color:#64748b;margin-top:2px;"><?php echo $_ob_gate_kb ? 'Content added' : 'No content yet'; ?></div>
                        </div>
                        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;text-align:center;">
                            <div style="font-size:28px;margin-bottom:4px;"><?php echo $_ob_faq_count >= 5 ? '✅' : '⬜'; ?></div>
                            <div style="font-weight:600;color:#1a3a5c;font-size:13px;">FAQ Entries</div>
                            <div style="font-size:12px;color:#64748b;margin-top:2px;"><?php echo (int) $_ob_faq_count; ?> entries<?php echo $_ob_faq_count < 5 ? ' (5+ recommended)' : ''; ?></div>
                        </div>
                    </div>
                    <p style="font-size:13px;color:#64748b;margin:0 0 12px;">Add content to your knowledge base sections in Training Data. For FAQs, download the CSV template, fill it in, then upload it here.</p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-training' ) ); ?>" style="display:inline-block;padding:9px 20px;background:#1a3a5c;color:#fff;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;">📚 Open Training Data →</a>
                    </div>
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:20px;">
                        <div style="font-weight:700;font-size:13px;color:#1a3a5c;margin-bottom:6px;">Upload FAQ CSV</div>
                        <p style="font-size:12px;color:#64748b;margin:0 0 10px;">Two columns: <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;font-size:11px;">question</code> and <code style="background:#e2e8f0;padding:1px 5px;border-radius:3px;font-size:11px;">answer</code>. Header row auto-detected.</p>
                        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
                            <a href="<?php echo esc_url( DSKH_PLUGIN_URL . 'assets/faq-import-template.csv' ); ?>" download style="font-size:12px;font-weight:600;color:#1a3a5c;text-decoration:none;">⬇ Download Template</a>
                        </div>
                        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                            <input type="file" id="slb-wizard-faq-csv" accept=".csv,.txt" style="font-size:12px;flex:1;min-width:0;">
                            <button type="button" onclick="slbSettings.wizardImportFaq(this)" style="padding:7px 16px;background:#1a3a5c;color:#fff;border:none;border-radius:7px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;">Upload FAQs</button>
                        </div>
                        <div id="slb-wizard-faq-status" style="font-size:12px;margin-top:8px;display:none;"></div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(3,this)">← Back</button>
                        <button class="slb-save-primary" style="background:#16a34a;" onclick="slbSettings.advanceStep(5, this)">I've added my content →</button>
                        <span class="slb-save-status" id="slb-step4-status"></span>
                    </div>

                    <?php else: /* ─ Step 5: Go Live ─ */ ?>
                    <h3 style="font-size:16px;font-weight:700;color:#1a3a5c;margin:0 0 6px;">Ready to go live?</h3>
                    <p style="font-size:13px;color:#64748b;margin:0 0 18px;">Enable the launcher to make it visible to your visitors. You can turn it off at any time from the Channels tab.</p>
                    <div class="slb-field-row">
                        <div class="slb-field-label">Launcher<div class="slb-field-hint">Makes the floating button visible on your website.</div></div>
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle"><input type="checkbox" id="slb-onboard-widget-enabled" <?php checked( $settings['widget_enabled'] ?? '0', '1' ); ?> onchange="document.getElementById('slb-onboard-widget-label').textContent=this.checked?'Enabled':'Disabled'"><span class="slb-toggle-slider"></span></label>
                            <span class="slb-toggle-label" id="slb-onboard-widget-label"><?php echo ($settings['widget_enabled'] ?? '0') === '1' ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                    </div>
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:12px 0 20px;">
                        <div style="font-weight:600;font-size:13px;color:#1a3a5c;margin-bottom:10px;">Setup Summary</div>
                        <div style="display:flex;flex-direction:column;gap:7px;font-size:13px;">
                            <div style="display:flex;gap:8px;">
                                <span><?php echo $api_key_is_set || ($settings['kb_only_mode'] ?? '0') === '1' ? '✅' : '⚠️'; ?></span>
                                <span><strong>Mode:</strong> <?php echo ($settings['kb_only_mode'] ?? '0') === '1' ? 'FAQ-only (no AI)' : ($api_key_is_set ? 'AI-powered (' . esc_html( $ai['short'] ) . ')' : 'AI-powered — API key not yet set'); ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <span><?php echo !empty($settings['chatbot_name']) ? '✅' : '⚠️'; ?></span>
                                <span><strong>Chatbot name:</strong> <?php echo !empty($settings['chatbot_name']) ? esc_html($settings['chatbot_name']) : 'Not set'; ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <span><?php echo $_ob_gate_kb ? '✅' : '⚠️'; ?></span>
                                <span><strong>Knowledge base:</strong> <?php echo $_ob_gate_kb ? 'Has content' : 'Empty — add content in Training Data'; ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <span><?php echo $_ob_faq_count >= 5 ? '✅' : '⚠️'; ?></span>
                                <span><strong>FAQs:</strong> <?php echo (int) $_ob_faq_count; ?> entries<?php echo $_ob_faq_count < 5 ? ' (5+ recommended)' : ''; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="slb-save-bar" style="border-top:1px solid #e2e8f0;padding-top:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <button type="button" class="button button-secondary" onclick="slbSettings.goBackStep(4,this)">← Back</button>
                        <button class="slb-save-primary" style="background:#16a34a;font-size:15px;padding:10px 28px;" onclick="slbSettings.saveStep5(this)">🚀 Go Live!</button>
                        <span class="slb-save-status" id="slb-step5-status"></span>
                    </div>
                    <?php endif; ?>

                </div><!-- /step content -->
            </div>
        </div>

    <?php else: /* ── Health Dashboard ── */ ?>

        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>✅ Chatbot Health</h3>
                <p>Quick overview of your chatbot's status. Use the tabs above to adjust any settings.</p>
            </div>
            <div class="slb-settings-card-body">
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:14px;margin-bottom:16px;">

                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                        <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:8px;">Widget</div>
                        <div style="font-size:16px;font-weight:700;color:<?php echo ($settings['widget_enabled'] ?? '0') === '1' ? '#16a34a' : '#dc2626'; ?>;"><?php echo ($settings['widget_enabled'] ?? '0') === '1' ? '● Live' : '○ Off'; ?></div>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-hub&tab=channels' ) ); ?>" style="font-size:12px;color:#1a3a5c;display:block;margin-top:6px;">Manage →</a>
                    </div>

                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                        <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:8px;">Mode</div>
                        <div style="font-size:14px;font-weight:600;color:#1a3a5c;"><?php echo ($settings['kb_only_mode'] ?? '0') === '1' ? '📋 FAQ-only' : '🤖 AI-powered'; ?></div>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-hub&tab=security' ) ); ?>" style="font-size:12px;color:#1a3a5c;display:block;margin-top:6px;">Change →</a>
                    </div>

                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                        <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:8px;">Knowledge Base</div>
                        <div style="font-size:14px;font-weight:600;color:<?php echo $_ob_gate_kb ? '#16a34a' : '#d97706'; ?>;"><?php echo $_ob_gate_kb ? '✓ Has content' : '⚠ Empty'; ?></div>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-training' ) ); ?>" style="font-size:12px;color:#1a3a5c;display:block;margin-top:6px;">Edit →</a>
                    </div>

                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                        <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:8px;">FAQs</div>
                        <div style="font-size:22px;font-weight:700;color:#1a3a5c;"><?php echo (int) $_ob_faq_count; ?></div>
                        <div style="font-size:12px;color:#64748b;margin-top:1px;">entries</div>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-training' ) ); ?>" style="font-size:12px;color:#1a3a5c;display:block;margin-top:4px;">Manage →</a>
                    </div>

                </div>
                <div style="border-top:1px solid #e2e8f0;padding-top:14px;">
                    <button type="button" onclick="slbSettings.resetSetup(this)" style="background:none;border:none;color:#64748b;font-size:12px;cursor:pointer;text-decoration:underline;padding:0;">Re-run setup wizard</button>
                </div>
            </div>
        </div>

    <?php endif; ?>
    </div><!-- /slb-tab-onboarding -->

    <!-- ── Tab: Contact Channels ────────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'channels' ? 'slb-active' : ''; ?>" id="slb-tab-channels">

        <!-- Contact Channels -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>Contact Channels</h3>
                <p>Choose which channels appear in the launcher and configure their destinations.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        💬 Chat
                        <div class="slb-field-hint">Show the AI chatbot option in the launcher.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle"><input type="checkbox" id="slb-fab-show-chat" data-autosave="true" data-setting-key="fab_show_chat" <?php checked( $settings['fab_show_chat'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label>
                            <span class="slb-toggle-label">Show Chat</span>
                        </div>
                        <select class="slb-select" id="slb-icon-chat" style="width:180px;">
                            <?php foreach(['bubble'=>'💬 Speech Bubble','bubbles'=>'🗨️ Double Bubbles','headset'=>'🎧 Headset','robot'=>'🤖 Robot'] as $v=>$l): ?>
                            <option value="<?php echo esc_attr( $v ); ?>" <?php selected($settings['icon_chat']??'bubble',$v); ?>><?php echo esc_html( $l ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="color" id="slb-color-chat" value="<?php echo esc_attr( $settings['color_chat'] ?? '#1a3a5c' ); ?>" style="width:38px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" title="Chat button color">
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        📱 SMS / Text
                        <div class="slb-field-hint">Show a Text Us button. Uses the Support Phone number below.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle"><input type="checkbox" id="slb-fab-show-sms" data-autosave="true" data-setting-key="fab_show_sms" <?php checked( $settings['fab_show_sms'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label>
                            <span class="slb-toggle-label">Show SMS</span>
                        </div>
                        <select class="slb-select" id="slb-icon-sms" style="width:180px;">
                            <?php foreach(['message'=>'💬 Message Bubble','phone'=>'📞 Phone','comment'=>'🗨️ Comment','dialpad'=>'🔢 Dialpad'] as $v=>$l): ?>
                            <option value="<?php echo esc_attr( $v ); ?>" <?php selected($settings['icon_sms']??'message',$v); ?>><?php echo esc_html( $l ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="color" id="slb-color-sms" value="<?php echo esc_attr( $settings['color_sms'] ?? '#16a34a' ); ?>" style="width:38px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" title="SMS button color">
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Support Phone / SMS
                        <div class="slb-field-hint">Number customers text when they tap "Text Us". Also shown in chatbot fallback messages.</div>
                    </div>
                    <input type="text" class="slb-input" id="slb-support-phone"
                           value="<?php echo esc_attr( $settings['support_phone'] ); ?>"
                           placeholder="e.g. 555-867-5309">
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        ✉️ Email
                        <div class="slb-field-hint">Show an Email Us button. Leave blank to use the Reply-To address from Messaging settings.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle"><input type="checkbox" id="slb-fab-show-email" data-autosave="true" data-setting-key="fab_show_email" <?php checked( $settings['fab_show_email'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label>
                            <span class="slb-toggle-label">Show Email</span>
                        </div>
                        <select class="slb-select" id="slb-icon-email" style="width:180px;">
                            <?php foreach(['envelope'=>'✉️ Envelope','inbox'=>'📥 Inbox','send'=>'📤 Send Arrow','draft'=>'📝 Draft'] as $v=>$l): ?>
                            <option value="<?php echo esc_attr( $v ); ?>" <?php selected($settings['icon_email']??'envelope',$v); ?>><?php echo esc_html( $l ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="color" id="slb-color-email" value="<?php echo esc_attr( $settings['color_email'] ?? '#2563eb' ); ?>" style="width:38px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" title="Email button color">
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Email Address
                        <div class="slb-field-hint">Overrides the Messaging Reply-To for the launcher button only.</div>
                    </div>
                    <input type="email" class="slb-input" id="slb-fab-email"
                           value="<?php echo esc_attr( $settings['fab_email'] ?? '' ); ?>"
                           placeholder="e.g. support@yourbusiness.com">
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        ❓ FAQ
                        <div class="slb-field-hint">Show an FAQ link button. Requires a URL below.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                        <div class="slb-toggle-wrap">
                            <label class="slb-toggle"><input type="checkbox" id="slb-fab-show-faq" data-autosave="true" data-setting-key="fab_show_faq" <?php checked( $settings['fab_show_faq'] ?? '1', '1' ); ?>><span class="slb-toggle-slider"></span></label>
                            <span class="slb-toggle-label">Show FAQ</span>
                        </div>
                        <select class="slb-select" id="slb-icon-faq" style="width:180px;">
                            <?php foreach(['question'=>'❓ Question Mark','info'=>'ℹ️ Info Circle','book'=>'📖 Book','search'=>'🔍 Search'] as $v=>$l): ?>
                            <option value="<?php echo esc_attr( $v ); ?>" <?php selected($settings['icon_faq']??'question',$v); ?>><?php echo esc_html( $l ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="color" id="slb-color-faq" value="<?php echo esc_attr( $settings['color_faq'] ?? '#7c3aed' ); ?>" style="width:38px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;" title="FAQ button color">
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        FAQ Page URL
                        <div class="slb-field-hint">Where the FAQ button links. Opens in a new tab.</div>
                    </div>
                    <input type="url" class="slb-input" id="slb-fab-faq-url"
                           value="<?php echo esc_attr( $settings['fab_faq_url'] ?? '' ); ?>"
                           placeholder="https://yourbusiness.com/faq">
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Icon Padding
                        <div class="slb-field-hint">Space between icon and button edge. 0 = icon fills circle, 12 = default.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:12px;">
                        <input type="range" id="slb-icon-padding" min="0" max="20" step="1"
                               value="<?php echo esc_attr( $settings['icon_padding'] ?? '12' ); ?>"
                               style="width:160px;" oninput="document.getElementById('slb-icon-padding-val').textContent=this.value+'px'">
                        <span id="slb-icon-padding-val"><?php echo esc_html( $settings['icon_padding'] ?? '12' ); ?>px</span>
                    </div>
                </div>

            </div>
        </div>

        <!-- Send this to our team -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>🆘 Send to Our Team <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'webhook', 'Pro — App Link & Webhook: send visitors to your app and deliver requests to your own app, CRM or Zapier.' ) ); ?></h3>
                <p>When the chat can't answer, visitors can send their question to your team. Each request is emailed to you and saved under Reporting &gt; Captured Leads.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">Enable Team Form<div class="slb-field-hint">Also shows a "Talk to a human" button in the chat widget.</div></div>
                    <div class="slb-toggle-wrap">
                        <label class="slb-toggle"><input type="checkbox" id="slb-escalation-enabled" data-autosave="true" data-setting-key="escalation_enabled" <?php checked( $settings['escalation_enabled'] ?? '0', '1' ); ?> onchange="document.getElementById('slb-escalation-enabled-label').textContent=this.checked?'Enabled':'Disabled'"><span class="slb-toggle-slider"></span></label>
                        <span class="slb-toggle-label" id="slb-escalation-enabled-label"><?php echo ( $settings['escalation_enabled'] ?? '0' ) === '1' ? 'Enabled' : 'Disabled'; ?></span>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">Triggers<div class="slb-field-hint">When to offer the form, in addition to the "Talk to a human" button.</div></div>
                    <div>
                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer;">
                            <input type="checkbox" id="slb-escalation-trigger-fallback" <?php checked( $settings['escalation_trigger_fallback'] ?? '1', '1' ); ?>>
                            Offer "Send this to our team" when the chat can't answer
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
                            <input type="checkbox" id="slb-escalation-trigger-keyword" <?php checked( $settings['escalation_trigger_keyword'] ?? '1', '1' ); ?>>
                            Open the form when a visitor asks for a person
                        </label>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">Visitor Contact Channels<div class="slb-field-hint">How visitors can ask you to reply.</div></div>
                    <?php
                    $esc_channels = array_filter( array_map( 'trim', explode( ',', $settings['escalation_channels'] ?? 'email' ) ) );
                    ?>
                    <div>
                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer;">
                            <input type="checkbox" id="slb-esc-channel-email" value="email" <?php checked( in_array( 'email', $esc_channels, true ), true ); ?>>
                            📧 Email
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer;">
                            <input type="checkbox" id="slb-esc-channel-sms" value="sms" <?php checked( in_array( 'sms', $esc_channels, true ), true ); ?>>
                            💬 Text/SMS
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
                            <input type="checkbox" id="slb-esc-channel-phone" value="phone" <?php checked( in_array( 'phone', $esc_channels, true ), true ); ?>>
                            📞 Phone Call
                        </label>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">Notification Email(s)<div class="slb-field-hint">Who gets the requests, with the chat transcript. Separate multiple with commas. Leave blank to use <?php echo esc_html( get_option( 'admin_email' ) ); ?>.</div></div>
                    <input type="text" class="slb-input" id="slb-escalation-notify-email" placeholder="team@yourdomain.com" value="<?php echo esc_attr( $settings['escalation_notify_email'] ?? '' ); ?>" style="max-width:360px;">
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">Auto-Reply Message<div class="slb-field-hint">Shown in the chat after the visitor sends the form.</div></div>
                    <input type="text" class="slb-input" id="slb-escalation-auto-reply" placeholder="We will reply within 24 hours." value="<?php echo esc_attr( $settings['escalation_auto_reply'] ?? 'We will reply within 24 hours.' ); ?>" style="max-width:460px;">
                </div>


            </div>
        </div>

        <div class="slb-save-bar">
            <button class="slb-save-primary" onclick="slbSettings.saveChannels(this)">Save Channel Settings</button>
            <span class="slb-save-status" id="slb-channels-status"></span>
        </div>
    </div><!-- /slb-tab-channels -->

    <!-- ── Tab: Chatbot ────────────────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'chatbot' ? 'slb-active' : ''; ?>" id="slb-tab-chatbot">

        <!-- Chatbot Identity -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>Chatbot Identity</h3>
                <p>How your chatbot presents itself to visitors.</p>
            </div>
            <div class="slb-settings-card-body">
                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Chatbot Display Name
                        <div class="slb-field-hint">Appears in the chat window header as seen by visitors.</div>
                    </div>
                    <input type="text"
                           id="slb-chatbot-name"
                           class="slb-input"
                           placeholder="YOUR COMPANY NAME"
                           value="<?php echo esc_attr( $settings['chatbot_name'] ); ?>">
                </div>
            </div>
        </div>

        <!-- Chatbot Widget -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>Chatbot Settings</h3>
                <p>Configure the AI chat window that opens when a visitor taps Chat.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Greeting Message
                        <div class="slb-field-hint">The first message shown when a customer opens the chat window.</div>
                    </div>
                    <textarea class="slb-textarea" id="slb-widget-greeting"><?php echo esc_textarea( $settings['widget_greeting'] ); ?></textarea>
                </div>


            </div>
        </div>


        <?php $b = DSKH_Pro_Features::badge( 'custom_css', 'Pro — Custom CSS: full visual control over the chat widget appearance.' ); if ( $b ): ?>
        <div class="slb-pro-note-row"><?php echo wp_kses_post( $b ); ?></div>
        <?php endif; ?>

        <div class="slb-save-bar">
            <button class="slb-save-primary" onclick="slbSettings.saveChatbot(this)">Save Chatbot Settings</button>
            <span class="slb-save-status" id="slb-chatbot-status"></span>
        </div>
    </div>

    <!-- ── Tab: Operate It ───────────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'operate' ? 'slb-active' : ''; ?>" id="slb-tab-operate">

        <!-- Contact Launcher (FAB) -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>Contact Launcher</h3>
                <p>The unified floating button your visitors use to reach you. Click expands to show Chat, SMS, Email, and FAQ options.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Launcher Status
                        <div class="slb-field-hint">Master toggle — disables the entire contact launcher sitewide.</div>
                    </div>
                    <div class="slb-toggle-wrap">
                        <label class="slb-toggle">
                            <input type="checkbox" id="slb-widget-enabled" data-autosave="true" data-setting-key="widget_enabled" <?php checked( $settings['widget_enabled'], '1' ); ?>>
                            <span class="slb-toggle-slider"></span>
                        </label>
                        <span class="slb-toggle-label" id="slb-widget-enabled-label"><?php echo $settings['widget_enabled'] === '1' ? 'Enabled' : 'Disabled'; ?></span>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Launcher Icon
                        <div class="slb-field-hint">Shown in the main FAB button. Recommended: square image, min 120×120px, cropped to circle.</div>
                    </div>
                    <div class="slb-icon-upload-wrap">
                        <div class="slb-icon-preview" id="slb-icon-preview">
                            <?php
                            $icon_id  = (int) $settings['widget_icon_id'];
                            $icon_url = $icon_id ? wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '';
                            ?>
                            <?php if ( $icon_url ): ?>
                                <img src="<?php echo esc_url( $icon_url ); ?>" alt="Chat icon preview">
                            <?php else: ?>
                                <span class="slb-icon-placeholder">
                                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
                                </span>
                            <?php endif; ?>
                        </div>
                        <input type="hidden" id="slb-widget-icon-id" value="<?php echo esc_attr( $icon_id ); ?>">
                        <div class="slb-icon-actions">
                            <button type="button" class="slb-icon-select-btn" onclick="slbSettings.openMediaLibrary()">
                                <?php echo $icon_url ? '🔄 Change Icon' : '📁 Select from Media Library'; ?>
                            </button>
                            <?php if ( $icon_url ): ?>
                            <button type="button" class="slb-icon-remove-btn" id="slb-icon-remove-btn" onclick="slbSettings.removeIcon()">✕ Remove</button>
                            <?php else: ?>
                            <button type="button" class="slb-icon-remove-btn" id="slb-icon-remove-btn" onclick="slbSettings.removeIcon()" style="display:none">✕ Remove</button>
                            <?php endif; ?>
                            <p class="slb-field-hint" style="margin-top:6px">PNG, JPG, GIF, or SVG · Cropping available after selection</p>
                        </div>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Position
                        <div class="slb-field-hint">Where the launcher appears on screen.</div>
                    </div>
                    <select class="slb-select" id="slb-widget-position">
                        <option value="bottom-right" <?php selected( $settings['widget_position'], 'bottom-right' ); ?>>Bottom Right</option>
                        <option value="bottom-left"  <?php selected( $settings['widget_position'], 'bottom-left' ); ?>>Bottom Left</option>
                        <option value="top-right"    <?php selected( $settings['widget_position'], 'top-right' ); ?>>Top Right (opens downward)</option>
                    </select>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Button Color <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'full_color_palette', 'Pro — Full Color Palette: set individual colors for SMS, Email, FAQ, and Chat buttons.' ) ); ?>
                        <div class="slb-field-hint">Accent color for the main FAB button and the Chat action button.</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <input type="color" id="slb-fab-color" value="<?php echo esc_attr( $settings['fab_color'] ?? '#1a3a5c' ); ?>" style="width:48px;height:38px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;padding:2px;">
                        <input type="text" class="slb-input" id="slb-fab-color-hex" value="<?php echo esc_attr( $settings['fab_color'] ?? '#1a3a5c' ); ?>" style="width:110px;" maxlength="7" placeholder="#1a3a5c">
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Exclude from Pages
                        <div class="slb-field-hint" style="grid-column:1/-1;">Comma-separated WordPress page IDs where the launcher should NOT appear. To find a page ID, go to Pages in your WordPress admin and click to edit the page — the ID appears in the browser URL as <code>post=123</code>.</div>
                    </div>
                    <input type="text" class="slb-input" id="slb-widget-exclude"
                           value="<?php echo esc_attr( $settings['widget_exclude_pages'] ); ?>"
                           placeholder="e.g. 42, 107, 203">
                </div>

            </div>
        </div>

        <div class="slb-save-bar">
            <button class="slb-save-primary" onclick="slbSettings.saveOperate(this)">Save Settings</button>
            <span class="slb-save-status" id="slb-operate-status"></span>
        </div>
    </div>

    <!-- ── Tab: Usage & Limits ───────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'usage' ? 'slb-active' : ''; ?>" id="slb-tab-usage">

        <!-- AI Model & Behaviour -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>AI Model &amp; Behaviour <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'api_payload_optimizer', 'Pro — API Payload Optimizer: compresses knowledge base context by up to 70%, reducing API cost per conversation.' ) ); ?></h3>
                <p>Control which <?php echo esc_html( $ai['short'] ); ?> model powers the chatbot and how it manages conversations. Switch between Claude, ChatGPT and Gemini in the Security tab.
                   <span style="font-size:11px;color:#64748b;">ⓘ Faster/cheaper models respond quickly and cost less. Higher quality models understand complex questions better but cost more per conversation.</span></p>
            </div>
            <div class="slb-settings-card-body">

                <?php if ( ! $api_key_is_set && ( $settings['kb_only_mode'] ?? '0' ) !== '1' ) : ?>
                <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#92400e;">
                    ⚠ AI features require an API key. <a href="#" onclick="slbSettings.switchTab('security');return false;" style="color:#1a3a5c;font-weight:600;">Add your API key →</a>
                </div>
                <?php endif; ?>

                <div class="slb-field-row" <?php if ( ! $api_key_is_set ) echo 'style="opacity:0.4;pointer-events:none;"'; ?>>
                    <div class="slb-field-label">
                        AI Model <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'model_selector', 'Pro — AI Model Selector: choose a higher-quality model for more complex or nuanced conversations.' ) ); ?>
                        <div class="slb-field-hint">Always uses the newest model in each family (checked daily).</div>
                    </div>
                    <select class="slb-select" id="slb-chatbot-model" style="max-width:320px;">
                        <option value="auto"   <?php selected( $settings['chatbot_model'] ?? 'auto', 'auto' ); ?>>⚡ Auto — <?php echo esc_html( DSKH_Models::get( 'auto' )['name'] ); ?> (fast &amp; cost-efficient, recommended)</option>
                    </select>
                </div>

                <div class="slb-field-row" <?php if ( ! $api_key_is_set ) echo 'style="opacity:0.4;pointer-events:none;"'; ?>>
                    <div class="slb-field-label">
                        Response Style <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'max_tokens_control', 'Pro — Response Styles: unlocks Short, Detailed, and Professor styles for terse or high-depth responses.' ) ); ?>
                        <div class="slb-field-hint">Controls both answer length and tone. Each preset sets its own token budget — no separate length control needed.</div>
                    </div>
                    <select class="slb-select" id="slb-response-style" style="max-width:420px;">
                        <option value="concise"   <?php selected( $settings['response_style'] ?? 'balanced', 'concise' ); ?>>Concise — 1-2 sentences, straight to the answer (~300 tokens)</option>
                        <option value="balanced"  <?php selected( $settings['response_style'] ?? 'balanced', 'balanced' ); ?>>Balanced — helpful and clear, no padding (~512 tokens) — recommended</option>
                    </select>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        KB-Only Mode
                        <div class="slb-field-hint">When enabled, bypasses the AI entirely — the chatbot answers using your FAQ entries only via keyword matching. No API calls, no usage logging.</div>
                    </div>
                    <div class="slb-toggle-wrap">
                        <label class="slb-toggle">
                            <input type="checkbox" id="slb-kb-only-mode" data-autosave="true" data-setting-key="kb_only_mode" <?php checked( $settings['kb_only_mode'] ?? '0', '1' ); ?> onchange="slbSettings.toggleKbOnly(this)">
                            <span class="slb-toggle-slider"></span>
                        </label>
                        <span class="slb-toggle-label" id="slb-kb-only-label"><?php echo ( $settings['kb_only_mode'] ?? '0' ) === '1' ? 'Bypass AI' : 'AI Enabled'; ?></span>
                    </div>
                    <div id="slb-kb-only-notice" style="display:none;font-size:12px;color:#92400e;margin-top:6px;">An API key is required to enable AI mode. <a href="#" onclick="slbSettings.switchTab('security');return false;" style="color:#1a3a5c;font-weight:600;">Add your key →</a></div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        No-Answer Fallback Message
                        <div class="slb-field-hint">Shown to visitors when KB-only mode can't find a matching answer, or when no API key is configured. Use [PHONE] and [EMAIL] to insert your contact details.</div>
                    </div>
                    <textarea class="slb-textarea" id="slb-kb-fallback-msg" rows="2" style="max-width:460px;"><?php echo esc_textarea( $settings['kb_fallback_msg'] ?? '' ); ?></textarea>
                    <p style="font-size:11px;color:#64748b;margin:4px 0 0;">Leave blank to use the default: "I couldn't find an answer to that in our knowledge base. Please contact us directly for help."</p>
                </div>


            </div>
        </div>

        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>API Cost Limits</h3>
                <p>Set a spending cap on AI use. This is separate from any limits in your <?php echo esc_html( $ai['company'] ); ?> account. Estimates use list prices per 1M tokens (input / output): <?php $_pr = []; foreach ( $ai['prices'] as $_tier => $_c ) { $_pr[] = DSKH_Models::get( $_tier )['name'] . ' $' . number_format( $_c[0], 2 ) . ' / $' . number_format( $_c[1], 2 ); } echo esc_html( implode( ', ', $_pr ) ); ?>.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Enable Cost Limits
                        <div class="slb-field-hint">Track usage and enforce a spending cap.</div>
                    </div>
                    <div class="slb-toggle-wrap">
                        <label class="slb-toggle">
                            <input type="checkbox" id="slb-rate-enabled" data-autosave="true" data-setting-key="rate_limit_enabled" <?php checked( $settings['rate_limit_enabled'] ?? '0', '1' ); ?> onchange="slbSettings.toggleRateUI(this)">
                            <span class="slb-toggle-slider"></span>
                        </label>
                        <span class="slb-toggle-label" id="slb-rate-enabled-label"><?php echo ( $settings['rate_limit_enabled'] ?? '0' ) === '1' ? 'Enabled' : 'Disabled'; ?></span>
                    </div>
                </div>

                <div id="slb-rate-fields" style="<?php echo ( $settings['rate_limit_enabled'] ?? '0' ) !== '1' ? 'opacity:0.4;pointer-events:none;' : ''; ?>">

                    <div class="slb-field-row">
                        <div class="slb-field-label">
                            Limit Period <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'cost_limit_periods', 'Pro — Cost Limit Periods: adds daily and weekly reset periods for tighter cost control.' ) ); ?>
                            <div class="slb-field-hint">Usage resets at the start of each period.</div>
                        </div>
                        <select class="slb-select" id="slb-rate-period">
                            <option value="monthly" <?php selected( $settings['rate_limit_period'] ?? 'monthly', 'monthly' ); ?>>Monthly (resets 1st of month)</option>
                        </select>
                    </div>

                    <div class="slb-field-row">
                        <div class="slb-field-label">
                            Maximum Spend (USD)
                            <div class="slb-field-hint">API calls stop (or fall back) when this amount is reached in the current period.</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span style="font-size:16px;color:#64748b;">$</span>
                            <input type="number" class="slb-input" id="slb-rate-usd" style="width:120px;"
                                   value="<?php echo esc_attr( $settings['rate_limit_usd'] ?? '' ); ?>"
                                   min="0" step="0.01" placeholder="e.g. 10.00">
                        </div>
                    </div>

                    <div class="slb-field-row">
                        <div class="slb-field-label">
                            Alert Threshold
                            <div class="slb-field-hint">Send an alert when spending reaches this percentage of the limit.</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <input type="number" class="slb-input" id="slb-rate-alert-pct" style="width:80px;"
                                   value="<?php echo esc_attr( $settings['rate_alert_pct'] ?? '50' ); ?>"
                                   min="1" max="99" placeholder="50">
                            <span style="color:#64748b;font-size:14px;">% of limit</span>
                        </div>
                    </div>

                    <div class="slb-field-row">
                        <div class="slb-field-label">
                            Alert Recipients
                            <div class="slb-field-hint">Where threshold alerts are sent. Leave blank to skip that channel.</div>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:8px;">
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span style="width:50px;font-size:13px;color:#64748b;">Email</span>
                                <input type="email" class="slb-input" id="slb-rate-alert-email"
                                       value="<?php echo esc_attr( $settings['rate_alert_email'] ?? '' ); ?>"
                                       placeholder="admin@yourdomain.com" style="flex:1;">
                            </div>
                        </div>
                    </div>

                    <div class="slb-field-row">
                        <div class="slb-field-label">
                            When Limit is Reached
                            <div class="slb-field-hint">Choose what happens when the spend cap is hit.</div>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:10px;">
                            <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:14px;">
                                <input type="radio" name="slb-rate-fallback" value="message" id="slb-rate-fallback-message"
                                    <?php checked( $settings['rate_fallback_mode'] ?? 'message', 'message' ); ?>
                                    onchange="slbSettings.toggleFallbackMsg(this)">
                                <span><strong>Show a fallback message</strong><br><span style="font-size:12px;color:#64748b;">The chatbot displays a static message directing customers to contact you directly.</span></span>
                            </label>
                            <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:14px;">
                                <input type="radio" name="slb-rate-fallback" value="kb" id="slb-rate-fallback-kb"
                                    <?php checked( $settings['rate_fallback_mode'] ?? 'message', 'kb' ); ?>
                                    onchange="slbSettings.toggleFallbackMsg(this)">
                                <span><strong>Answer from knowledge base only (no API)</strong><br><span style="font-size:12px;color:#64748b;">The chatbot uses keyword matching against your training data. Quality is limited.</span></span>
                            </label>
                        </div>
                    </div>

                    <div class="slb-field-row" id="slb-rate-fallback-msg-row" style="<?php echo ( $settings['rate_fallback_mode'] ?? 'message' ) === 'kb' ? 'display:none;' : ''; ?>">
                        <div class="slb-field-label">
                            Fallback Message
                            <div class="slb-field-hint">Use [PHONE] to insert the support phone number automatically.</div>
                        </div>
                        <textarea class="slb-textarea" id="slb-rate-fallback-msg"><?php echo esc_textarea( $settings['rate_fallback_msg'] ?? 'Our chat assistant is temporarily unavailable. Please text us at [PHONE] for help.' ); ?></textarea>
                    </div>

                </div><!-- /slb-rate-fields -->

            </div>
        </div>


        <div class="slb-save-bar">
            <button class="slb-save-primary" onclick="slbSettings.saveUsage(this)">Save Usage Settings</button>
            <span class="slb-save-status" id="slb-usage-status"></span>
        </div>
    </div>

    <!-- ── Tab: Track It ─────────────────────────────────────── -->
    <div class="slb-tab-panel <?php echo $active_tab === 'track' ? 'slb-active' : ''; ?>" id="slb-tab-track">

        <!-- ── Master Enable ── -->
        <div class="slb-settings-card">
            <div class="slb-settings-card-header">
                <h3>Interaction Reporting</h3>
                <p>Periodic reports to quantify chatbot value, identify knowledge gaps, and track cost vs. deflection savings.</p>
            </div>
            <div class="slb-settings-card-body">
                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Enable Reporting
                        <div class="slb-field-hint">Logs anonymized conversations to generate reports. No PII or IP addresses are stored.</div>
                    </div>
                    <div class="slb-toggle-wrap">
                        <label class="slb-toggle">
                            <input type="checkbox" id="slb-report-enabled" data-autosave="true" data-setting-key="report_enabled" <?php checked( $settings['report_enabled'] ?? '0', '1' ); ?> onchange="slbSettings.toggleReportUI(this)">
                            <span class="slb-toggle-slider"></span>
                        </label>
                        <span class="slb-toggle-label" id="slb-report-enabled-label"><?php echo ( $settings['report_enabled'] ?? '0' ) === '1' ? 'Enabled' : 'Disabled'; ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Email Report ── -->
        <div class="slb-settings-card" id="slb-report-fields" style="<?php echo ( $settings['report_enabled'] ?? '0' ) !== '1' ? 'opacity:0.4;pointer-events:none;' : ''; ?>">
            <div class="slb-settings-card-header">
                <h3>📧 Email Report</h3>
                <p>Scheduled email summary delivered on your chosen frequency.</p>
            </div>
            <div class="slb-settings-card-body">

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Email Report Frequency <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'email_report_frequency', 'Pro — Email Report Frequency: unlocks daily, monthly, and quarterly sending. Free is weekly only.' ) ); ?>
                        <div class="slb-field-hint">How often to generate and email the report.</div>
                    </div>
                    <select class="slb-select" id="slb-report-frequency" onchange="slbSettings.updateReportScheduleInfo()">
                        <option value="weekly"  <?php selected( $settings['report_frequency'] ?? 'weekly', 'weekly' ); ?>>Weekly (every Monday)</option>
                    </select>
                </div>
                <div id="slb-report-schedule-info" style="display:none;margin:-8px 0 14px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;font-size:12px;line-height:1.8;color:#475569;">
                    <div>📅 <strong>Next scheduled run:</strong> <span id="slb-sched-next" style="color:#1a3a5c;"></span></div>
                    <div>📊 <strong>Period covered:</strong> <span id="slb-sched-period" style="color:#1a3a5c;"></span></div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Email Report Time
                        <div class="slb-field-hint">Time of day to send the email, in your WordPress site timezone: <strong><span id="slb-email-tz-label" style="color:#1a3a5c;"><?php echo esc_html( wp_timezone_string() ); ?></span></strong></div>
                    </div>
                    <select class="slb-select" id="slb-report-time" onchange="slbSettings.updateReportScheduleInfo()">
                        <?php
                        $saved_time = $settings['report_time'] ?? '03:00';
                        $times = ['00:00'=>'12:00 AM','01:00'=>'1:00 AM','02:00'=>'2:00 AM','03:00'=>'3:00 AM','04:00'=>'4:00 AM','05:00'=>'5:00 AM','06:00'=>'6:00 AM','07:00'=>'7:00 AM','08:00'=>'8:00 AM','09:00'=>'9:00 AM','10:00'=>'10:00 AM','11:00'=>'11:00 AM','12:00'=>'12:00 PM','13:00'=>'1:00 PM','14:00'=>'2:00 PM','15:00'=>'3:00 PM','16:00'=>'4:00 PM','17:00'=>'5:00 PM','18:00'=>'6:00 PM','19:00'=>'7:00 PM','20:00'=>'8:00 PM','21:00'=>'9:00 PM','22:00'=>'10:00 PM','23:00'=>'11:00 PM'];
                        foreach ( $times as $val => $label ) {
                            echo '<option value="' . esc_attr( $val ) . '"' . selected( $saved_time, $val, false ) . '>' . esc_html( $label ) . '</option>';
                        }
                        ?>
                    </select>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Deliver To
                        <div class="slb-field-hint">Leave blank to skip that delivery channel.</div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span style="width:50px;font-size:13px;color:#64748b;">Email</span>
                            <input type="email" class="slb-input" id="slb-report-email"
                                   value="<?php echo esc_attr( $settings['report_email'] ?? '' ); ?>"
                                   placeholder="admin@yourdomain.com" style="flex:1;">
                        </div>
                    </div>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Log Retention Period <?php echo wp_kses_post( DSKH_Pro_Features::badge( 'log_retention_custom', 'Pro — Log Retention: keep logs up to 1 year or forever. Free is capped at 30 days.' ) ); ?>
                        <div class="slb-field-hint">Conversation logs older than this are automatically purged nightly. Both email and Sheets sync run before purge. Choose "Forever" to disable automatic deletion.</div>
                    </div>
                    <select class="slb-select" id="slb-log-retention">
                        <option value="30"      <?php selected( $settings['log_retention_days'] ?? '90', '30' ); ?>>30 days</option>
                    </select>
                </div>

                <div class="slb-field-row">
                    <div class="slb-field-label">
                        Report Contents
                        <div class="slb-field-hint">Select which metrics to include in each email report.</div>
                    </div>
                    <?php
                    $report_field_options = [
                        'volume'         => '📊 Total conversations & messages',
                        'unanswered'     => '❓ Unanswered question rate (knowledge gaps)',
                        'topics'         => '🗂️ Top topics by category',
                        'cost'           => '💰 Estimated API cost vs. deflection value',
                        'sessions'       => '⏱️ Average messages per session (engagement)',
                        'peak'           => '📅 Peak usage hours and days',
                        'new_questions'  => '💡 New questions not in FAQ (suggested additions)',
                    ];
                    $active_fields = explode( ',', $settings['report_fields'] ?? 'volume,unanswered,topics,cost,sessions,peak,new_questions' );
                    ?>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <?php foreach ( $report_field_options as $field_key => $field_label ): ?>
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                            <input type="checkbox" name="slb-report-fields[]" value="<?php echo esc_attr( $field_key ); ?>"
                                <?php checked( in_array( $field_key, $active_fields, true ) ); ?>>
                            <?php echo esc_html( $field_label ); ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
        </div>


        <?php $b = DSKH_Pro_Features::badge( 'google_sheets_sync', 'Pro — Google Sheets Sync & KB Reminders: sync conversation logs to Sheets daily and receive automated knowledge review reminders.' ); if ( $b ): ?>
        <div class="slb-pro-note-row"><?php echo wp_kses_post( $b ); ?></div>
        <?php endif; ?>


        <div class="slb-save-bar">
            <button class="slb-save-primary" onclick="slbSettings.saveTrack(this)">Save Report Settings</button>
            <span class="slb-save-status" id="slb-track-status"></span>
        </div>
    </div>



<!-- ── Crop Modal ──────────────────────────────────────────── -->
<div id="lf-crop-modal-overlay">
    <div id="lf-crop-modal">
        <div class="slb-crop-modal-header">
            <span class="slb-crop-modal-title">✂️ Crop Chat Icon</span>
            <button class="slb-crop-modal-close" onclick="slbSettings.closeCropModal()">×</button>
        </div>
        <div class="slb-crop-modal-body">
            <div class="slb-crop-container">
                <img id="slb-crop-image" src="" alt="Crop preview">
            </div>
        </div>
        <div class="slb-crop-modal-footer">
            <span class="slb-crop-hint-text">Drag to reposition · Scroll to zoom · The circle shows what will appear in the chat bubble</span>
            <div class="slb-crop-actions">
                <button class="slb-crop-cancel-btn" onclick="slbSettings.closeCropModal()">Cancel</button>
                <button class="slb-crop-apply-btn" id="slb-crop-apply-btn" onclick="slbSettings.applyCrop()">Apply & Use Icon</button>
            </div>
        </div>
    </div>
</div>

<div class="slb-tab-panel <?php echo $active_tab === 'security' ? 'slb-active' : ''; ?>" id="slb-tab-security">
    <div class="slb-settings-section">

        <!-- ── AI Provider + API Key ──────────────────────────── -->
        <div style="margin-top:32px;border-top:1px solid #e2e8f0;padding-top:28px;">
            <h3>🤖 AI Provider &amp; API Key</h3>
            <p style="font-size:13px;color:#64748b;margin-bottom:16px;">
                Choose which AI answers your visitors. You need an account and API key with that provider, and you pay them directly. Now in use: <strong id="slb-ai-current"><?php echo esc_html( $ai['label'] . ( $api_key_is_set ? '' : ' - no key yet' ) ); ?></strong>
            </p>

            <div class="slb-field-group">
                <label class="slb-label" for="slb-ai-provider">Provider</label>
                <select id="slb-ai-provider" class="slb-select" style="max-width:420px;" onchange="slbSettings.showProvider(this.value)">
                    <?php foreach ( DSKH_AI::PROVIDERS as $_pid => $_p ) : ?>
                    <option value="<?php echo esc_attr( $_pid ); ?>" <?php selected( $ai_provider, $_pid ); ?>><?php echo esc_html( $_p['label'] ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php foreach ( DSKH_AI::PROVIDERS as $_pid => $_p ) :
                $_has_key    = DSKH_Settings::ai_key_is_set( $_pid );
                $_via_config = DSKH_Settings::ai_key_via_config( $_pid );
            ?>
            <div class="slb-field-group" data-ai-provider="<?php echo esc_attr( $_pid ); ?>" style="<?php echo $_pid === $ai_provider ? '' : 'display:none;'; ?>">
                <?php if ( $_via_config ) : ?>
                <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:10px 14px;font-size:13px;margin-bottom:12px;">
                    <strong><?php echo esc_html( $_p['constant'] ); ?> found in wp-config.php</strong> - this key is used automatically.
                </div>
                <?php else : ?>
                <label class="slb-label" for="slb-ai-key-<?php echo esc_attr( $_pid ); ?>"><?php echo esc_html( $_p['company'] ); ?> API Key</label>
                <input type="password"
                       id="slb-ai-key-<?php echo esc_attr( $_pid ); ?>"
                       class="slb-input"
                       style="max-width:420px;font-family:monospace;"
                       autocomplete="new-password"
                       placeholder="<?php echo esc_attr( $_has_key ? 'Key saved - enter a new one to replace it' : $_p['placeholder'] ); ?>" />
                <div class="slb-field-hint">
                    Get a key at <a href="<?php echo esc_url( $_p['key_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $_p['key_url'], PHP_URL_HOST ) ); ?></a>.
                    Stored encrypted (AES-256-GCM). You can define <code><?php echo esc_html( $_p['constant'] ); ?></code> in wp-config.php instead.
                </div>
                <?php endif; ?>
                <?php // @free-start ?>
                <?php if ( $_pid !== 'anthropic' ) : ?>
                <div class="slb-field-hint"><strong>Beta:</strong> <?php echo esc_html( $_p['short'] ); ?> support is new and still being tested. Send yourself a few test questions before relying on it, and <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-help' ) ); ?>">tell us how it works for you</a>. If a reply fails, visitors see your fallback message.</div>
                <?php endif; ?>
                <?php // @free-end ?>
                <?php if ( $_pid === 'gemini' ) : ?>
                <div class="slb-field-hint" style="color:#92400e;">Use a Google project with billing turned on. On Google's free tier, chat messages can be read by reviewers and used to improve Google products.</div>
                <?php endif; ?>
                <div style="margin-top:8px;display:flex;align-items:center;gap:12px;">
                    <button type="button" class="slb-btn-save" onclick="slbSettings.saveApiKey(this, '<?php echo esc_js( $_pid ); ?>')">Save &amp; Use <?php echo esc_html( $_p['short'] ); ?></button>
                    <span id="slb-ai-msg-<?php echo esc_attr( $_pid ); ?>" role="status" style="font-size:13px;"></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

    </div>


</div><!-- /slb-tab-security -->

<div id="slb-settings-toast"></div>

<?php wp_register_script( 'slb-deskhub-settings-admin-js', false, [], DSKH_VERSION, false ); ob_start(); ?>
const AJAX  = <?php echo wp_json_encode( $ajax_url ); ?>;
const NONCE = <?php echo wp_json_encode( $nonce ); ?>;

const slbSettings = (function() {
    'use strict';

    const SMS_WARN = 160;
    const REPORT_SITE_TZ    = <?php echo wp_json_encode( wp_timezone_string() ); ?>;
    const REPORT_NEXT_SCHED = <?php echo (int) wp_next_scheduled( 'dskh_report_cron' ); ?>;

    // ── Tab Switching ─────────────────────────────────────────
    function switchTab(key, btn) {
        document.querySelectorAll('.slb-tab-panel').forEach(p => p.classList.remove('slb-active'));
        document.querySelectorAll('.slb-tab-btn').forEach(b => b.classList.remove('slb-active'));
        document.getElementById('slb-tab-' + key).classList.add('slb-active');
        // Links inside a tab pass no button.
        (btn || document.querySelector('.slb-tab-btn[onclick*="\'' + key + '\'"]'))?.classList.add('slb-active');
    }

    // ── Collect Settings ──────────────────────────────────────

    function getCheckedValues(name) {
        return Array.from(document.querySelectorAll('input[name="' + name + '"]:checked'))
            .map(el => el.value).join(',');
    }

    const AI_KEYS_SET = <?php echo wp_json_encode( array_map( [ 'DSKH_Settings', 'ai_key_is_set' ], array_combine( array_keys( DSKH_AI::PROVIDERS ), array_keys( DSKH_AI::PROVIDERS ) ) ) ); ?>;
    let API_KEY_IS_SET = <?php echo wp_json_encode( $api_key_is_set ); ?>;

    function collectChatbotSettings() {
        const getVal = (id, fallback='') => { const el = document.getElementById(id); return el ? el.value.trim() : fallback; };
        const getColor = (pickerId, hexId) => {
            const hex = document.getElementById(hexId); const picker = document.getElementById(pickerId);
            return (hex && /^#[0-9a-fA-F]{6}$/.test(hex.value)) ? hex.value : (picker ? picker.value : '');
        };
        return {
            chatbot_name:        getVal('slb-chatbot-name'),
            widget_greeting:     getVal('slb-widget-greeting'),
        };
    }

    function collectChannelSettings() {
        const getVal = (id, fallback='') => { const el = document.getElementById(id); return el ? el.value.trim() : fallback; };
        return {
            widget_enabled:       document.getElementById('slb-widget-enabled')?.checked  ? '1' : '0',
            widget_position:      document.getElementById('slb-widget-position')?.value   || 'bottom-right',
            widget_icon_id:       getVal('slb-widget-icon-id'),
            widget_exclude_pages: getVal('slb-widget-exclude'),
            fab_color:            (document.getElementById('slb-fab-color-hex')?.value.trim()) || document.getElementById('slb-fab-color')?.value || '#1a3a5c',
            support_phone:        getVal('slb-support-phone'),
            fab_email:            getVal('slb-fab-email'),
            fab_faq_url:          getVal('slb-fab-faq-url'),
            fab_show_chat:        document.getElementById('slb-fab-show-chat')?.checked  ? '1' : '0',
            fab_show_sms:         document.getElementById('slb-fab-show-sms')?.checked   ? '1' : '0',
            fab_show_email:       document.getElementById('slb-fab-show-email')?.checked ? '1' : '0',
            fab_show_faq:         document.getElementById('slb-fab-show-faq')?.checked   ? '1' : '0',
            icon_chat:            document.getElementById('slb-icon-chat')?.value  || 'bubble',
            icon_sms:             document.getElementById('slb-icon-sms')?.value   || 'message',
            icon_email:           document.getElementById('slb-icon-email')?.value || 'envelope',
            icon_faq:             document.getElementById('slb-icon-faq')?.value   || 'question',
            color_chat:           document.getElementById('slb-color-chat')?.value  || '#1a3a5c',
            color_sms:            document.getElementById('slb-color-sms')?.value   || '#16a34a',
            color_email:          document.getElementById('slb-color-email')?.value || '#2563eb',
            color_faq:            document.getElementById('slb-color-faq')?.value   || '#7c3aed',
            icon_padding:         document.getElementById('slb-icon-padding')?.value || '12',
            escalation_enabled:          document.getElementById('slb-escalation-enabled')?.checked ? '1' : '0',
            escalation_trigger_fallback: document.getElementById('slb-escalation-trigger-fallback')?.checked ? '1' : '0',
            escalation_trigger_keyword:  document.getElementById('slb-escalation-trigger-keyword')?.checked ? '1' : '0',
            escalation_channels:         ['email','sms','phone'].filter(function(ch){ return document.getElementById('slb-esc-channel-'+ch)?.checked; }).join(',') || 'email',
            escalation_notify_email:     document.getElementById('slb-escalation-notify-email')?.value.trim() ?? '',
            escalation_auto_reply:       document.getElementById('slb-escalation-auto-reply')?.value.trim() ?? '',
        };
    }


    function collectUsageSettings() {
        const getVal = (id, fallback='') => { const el = document.getElementById(id); return el ? el.value.trim() : fallback; };
        return {
            kb_only_mode:       document.getElementById('slb-kb-only-mode')?.checked ? '1' : '0',
            kb_fallback_msg:    getVal('slb-kb-fallback-msg'),
            chatbot_model:      document.getElementById('slb-chatbot-model')?.value    || 'auto',
            history_turns:      document.getElementById('slb-history-turns')?.value  || '4',
            rate_limit_enabled: document.getElementById('slb-rate-enabled').checked ? '1' : '0',
            rate_limit_period:  document.getElementById('slb-rate-period').value,
            rate_limit_usd:     getVal('slb-rate-usd'),
            rate_alert_pct:     document.getElementById('slb-rate-alert-pct').value,
            rate_alert_email:   getVal('slb-rate-alert-email'),
            rate_fallback_mode:    document.querySelector('input[name="slb-rate-fallback"]:checked')?.value || 'message',
            rate_fallback_msg:     getVal('slb-rate-fallback-msg'),
            response_style:        document.getElementById('slb-response-style')?.value || 'balanced',
        };
    }

    function collectReportSettings() {
        return {
            report_enabled:           document.getElementById('slb-report-enabled').checked ? '1' : '0',
            report_frequency:         document.getElementById('slb-report-frequency').value,
            report_time:              document.getElementById('slb-report-time').value,
            report_email:             document.getElementById('slb-report-email').value.trim(),
            log_retention_days:       document.getElementById('slb-log-retention').value,
            report_fields:            getCheckedValues('slb-report-fields[]'),
        };
    }


    // Legacy alias used by templates (no-op fields merged server-side)
    function collectSettings() {
        return Object.assign({},
            collectChatbotSettings(),
            collectChannelSettings(),
            collectUsageSettings(),
            collectReportSettings(),
        );
    }

    function saveSection(section, btn, statusId) {
        const collectors = {
            chatbot:  collectChatbotSettings,
            channels: collectChannelSettings,
            usage:    collectUsageSettings,
            track:    collectReportSettings,
        };
        const fn = collectors[section];
        if (fn) postSettings(fn(), btn, statusId);
    }

    function postSettings(data, btn, statusId) {
        btn.disabled = true;
        btn.textContent = 'Saving…';
        const fd = new FormData();
        fd.append('action',   'dskh_save_settings');
        fd.append('nonce',    NONCE);
        fd.append('settings', JSON.stringify(data));
        return fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(r => r.json())
            .then(res => {
                btn.disabled = false;
                btn.textContent = btn.dataset.label || btn.textContent.replace('Saving…','Save ' + btn.textContent.split('Save ')[1]);
                const el = document.getElementById(statusId);
                if (res.success) {
                    showStatus(el, '✓ Saved', false);
                    toast('Settings saved');
                } else {
                    showStatus(el, '✗ Error', true);
                    toast('Save failed', true);
                }
            })
            .catch(() => {
                btn.disabled = false;
                toast('Connection error', true);
            });
    }

    function saveChatbot(btn) {
        btn.dataset.label = 'Save Chatbot Settings';
        postSettings(collectChatbotSettings(), btn, 'slb-chatbot-status');
    }
    function saveChannels(btn) {
        btn.dataset.label = 'Save Channel Settings';
        postSettings(collectChannelSettings(), btn, 'slb-channels-status');
    }
    function saveOperate(btn) {
        btn.dataset.label = 'Save Settings';
        const getVal = (id, fb='') => { const el = document.getElementById(id); return el ? el.value.trim() : fb; };
        let data = {
            widget_enabled:       document.getElementById('slb-widget-enabled')?.checked ? '1' : '0',
            widget_position:      document.getElementById('slb-widget-position')?.value  || 'bottom-right',
            widget_icon_id:       getVal('slb-widget-icon-id'),
            widget_exclude_pages: getVal('slb-widget-exclude'),
            fab_color:            (document.getElementById('slb-fab-color-hex')?.value.trim()) || document.getElementById('slb-fab-color')?.value || '#1a3a5c',
        };
        postSettings(data, btn, 'slb-operate-status');
    }
    function saveUsage(btn) {
        btn.dataset.label = 'Save Usage Settings';
        postSettings(collectUsageSettings(), btn, 'slb-usage-status');
    }
    function saveTrack(btn) {
        btn.dataset.label = 'Save Report Settings';
        postSettings(collectReportSettings(), btn, 'slb-track-status');
    }

    // ── Onboarding wizard ─────────────────────────────────────

    function onboardModeChange() {
        const mode    = document.querySelector('input[name="slb-onboard-mode"]:checked')?.value;
        const section = document.getElementById('slb-onboard-api-key-section');
        const aiCard  = document.getElementById('slb-onboard-ai-card');
        const kbCard  = document.getElementById('slb-onboard-kb-card');
        if (section) section.style.display = mode === 'ai' ? '' : 'none';
        if (aiCard)  aiCard.style.borderColor  = mode === 'ai' ? '#1a3a5c' : '#e2e8f0';
        if (kbCard)  kbCard.style.borderColor  = mode === 'kb' ? '#1a3a5c' : '#e2e8f0';
    }

    async function _advanceStep(nextStep) {
        const fd = new FormData();
        fd.append('action', 'dskh_update_setup_step');
        fd.append('nonce', NONCE);
        fd.append('step', nextStep);
        const res = await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd }).then(r => r.json());
        if (!res.success) throw new Error('Step advance failed');
    }

    async function _saveAndAdvance(data, nextStep, btn) {
        btn.disabled = true; btn.textContent = 'Saving…';
        try {
            const fd = new FormData();
            fd.append('action', 'dskh_save_settings');
            fd.append('nonce', NONCE);
            fd.append('settings', JSON.stringify(data));
            const res = await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd }).then(r => r.json());
            if (!res.success) throw new Error(res.data?.message || 'Save failed');
            await _advanceStep(nextStep);
            location.reload();
        } catch(e) {
            btn.disabled = false; btn.textContent = 'Save & Continue →';
            toast(e.message || 'Error saving', true);
        }
    }

    async function advanceStep(nextStep, btn) {
        if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
        try {
            await _advanceStep(nextStep);
            location.reload();
        } catch(e) {
            if (btn) { btn.disabled = false; btn.textContent = btn.dataset.orig || 'Continue'; }
            toast('Error: ' + e.message, true);
        }
    }

    async function saveStep0(btn) {
        const mode   = document.querySelector('input[name="slb-onboard-mode"]:checked')?.value || 'ai';
        const provider = document.getElementById('slb-onboard-provider')?.value || 'anthropic';
        const apiKey   = document.getElementById('slb-onboard-key-' + provider)?.value.trim() || '';
        if (mode === 'ai' && !apiKey && !AI_KEYS_SET[provider]) {
            toast('Please enter your API key', true);
            return;
        }
        btn.disabled = true; btn.textContent = 'Saving…';
        try {
            const fdMode = new FormData();
            fdMode.append('action', 'dskh_save_settings');
            fdMode.append('nonce', NONCE);
            fdMode.append('settings', JSON.stringify({ kb_only_mode: mode === 'kb' ? '1' : '0' }));
            await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fdMode });
            if (mode === 'ai') {
                const fdKey = new FormData();
                fdKey.append('action', 'dskh_save_api_key');
                fdKey.append('nonce', NONCE);
                fdKey.append('provider', provider);
                fdKey.append('api_key', apiKey);
                await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fdKey });
            }
            await _advanceStep(1);
            location.reload();
        } catch(e) {
            btn.disabled = false; btn.textContent = 'Save & Continue →';
            toast(e.message || 'Error', true);
        }
    }

    function saveStep1(btn) {
        _saveAndAdvance({
            fab_show_chat:  document.getElementById('slb-onboard-show-chat')?.checked  ? '1' : '0',
            fab_show_sms:   document.getElementById('slb-onboard-show-sms')?.checked   ? '1' : '0',
            fab_show_email: document.getElementById('slb-onboard-show-email')?.checked ? '1' : '0',
            fab_show_faq:   document.getElementById('slb-onboard-show-faq')?.checked   ? '1' : '0',
            support_phone:  document.getElementById('slb-onboard-phone')?.value.trim()   || '',
            fab_email:      document.getElementById('slb-onboard-email')?.value.trim()   || '',
            fab_faq_url:    document.getElementById('slb-onboard-faq-url')?.value.trim() || '',
        }, 2, btn);
    }

    function saveStep2(btn) {
        _saveAndAdvance({
            chatbot_name:    document.getElementById('slb-onboard-name')?.value.trim() || '',
            widget_greeting: document.getElementById('slb-onboard-greeting')?.value.trim() || '',
            fab_color:       document.getElementById('slb-onboard-fab-color-hex')?.value.trim() || document.getElementById('slb-onboard-fab-color')?.value || '#1a3a5c',
        }, 3, btn);
    }

    async function goBackStep(targetStep, btn) {
        if (btn) btn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'dskh_update_setup_step');
        fd.append('nonce', NONCE);
        fd.append('step', String(targetStep));
        fd.append('back', '1');
        try {
            await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd });
            location.reload();
        } catch(e) {
            if (btn) btn.disabled = false;
            toast('Error navigating back', true);
        }
    }

    function saveStep3(btn) {
        _saveAndAdvance({
            rate_limit_enabled: document.getElementById('slb-onboard-rate-enabled')?.checked ? '1' : '0',
            rate_limit_usd:     document.getElementById('slb-onboard-rate-usd')?.value     || '10',
            rate_limit_period:  document.getElementById('slb-onboard-rate-period')?.value   || 'monthly',
            rate_alert_email:   document.getElementById('slb-onboard-rate-email')?.value.trim() || '',
            rate_alert_pct:     '80',
        }, 4, btn);
    }

    function saveStep5(btn) {
        _saveAndAdvance({
            widget_enabled: document.getElementById('slb-onboard-widget-enabled')?.checked ? '1' : '0',
        }, 6, btn);
    }

    async function resetSetup(btn) {
        if (!confirm('This will reset your setup wizard progress. Your settings will be kept. Continue?')) return;
        btn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'dskh_update_setup_step');
        fd.append('nonce', NONCE);
        fd.append('step', '0');
        fd.append('reset', '1');
        try {
            await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd });
            location.reload();
        } catch { btn.disabled = false; }
    }


    // ── KB-only mode gate ─────────────────────────────────────
    function toggleKbOnly(cb) {
        const notice = document.getElementById('slb-kb-only-notice');
        if (!cb.checked && !API_KEY_IS_SET) {
            cb.checked = true;
            if (notice) { notice.style.display = 'block'; setTimeout(() => { notice.style.display = 'none'; }, 5000); }
            return;
        }
        if (notice) notice.style.display = 'none';
        document.getElementById('slb-kb-only-label').textContent = cb.checked ? 'Bypass AI' : 'AI Enabled';
    }

    // ── Rate limit UI toggle ──────────────────────────────────
    function toggleRateUI(cb) {
        const fields = document.getElementById('slb-rate-fields');
        const label  = document.getElementById('slb-rate-enabled-label');
        if (fields) { fields.style.opacity = cb.checked ? '1' : '0.4'; fields.style.pointerEvents = cb.checked ? '' : 'none'; }
        if (label)  label.textContent = cb.checked ? 'Enabled' : 'Disabled';
    }

    function toggleFallbackMsg(radio) {
        const row = document.getElementById('slb-rate-fallback-msg-row');
        if (row) row.style.display = radio.value === 'kb' ? 'none' : '';
    }

    // ── Report UI toggle ──────────────────────────────────────
    function toggleReportUI(cb) {
        const fields = document.getElementById('slb-report-fields');
        const sheets = document.getElementById('slb-sheets-card');
        const label  = document.getElementById('slb-report-enabled-label');
        if (fields) { fields.style.opacity = cb.checked ? '1' : '0.4'; fields.style.pointerEvents = cb.checked ? '' : 'none'; }
        if (sheets) { sheets.style.opacity = cb.checked ? '1' : '0.4'; sheets.style.pointerEvents = cb.checked ? '' : 'none'; }
        if (label)  label.textContent = cb.checked ? 'Enabled' : 'Disabled';
    }

    function toggleSessionLimitUI(cb) {
        const fields = document.getElementById('slb-session-limit-fields');
        const label  = document.getElementById('slb-session-limit-label');
        if (fields) { fields.style.opacity = cb.checked ? '1' : '0.4'; fields.style.pointerEvents = cb.checked ? '' : 'none'; }
        if (label)  label.textContent = cb.checked ? 'Enabled' : 'Disabled';
    }

    function toggleKbReminderUI(cb) {
        const fields = document.getElementById('slb-kb-reminder-fields');
        const label  = document.getElementById('slb-kb-reminder-label');
        if (fields) { fields.style.opacity = cb.checked ? '1' : '0.4'; fields.style.pointerEvents = cb.checked ? '' : 'none'; }
        if (label)  label.textContent = cb.checked ? 'Enabled' : 'Disabled';
    }

    function toggleSheetsUI(cb) {
        const fields = document.getElementById('slb-sheets-fields');
        const testWrap = document.getElementById('slb-sheets-test-wrap');
        if (fields)   fields.style.display   = cb.checked ? '' : 'none';
        if (testWrap) testWrap.style.display  = cb.checked ? '' : 'none';
    }

    // ── FAB color sync ────────────────────────────────────────
    const fabColorPicker = document.getElementById('slb-fab-color');
    const fabColorHex    = document.getElementById('slb-fab-color-hex');
    if (fabColorPicker && fabColorHex) {
        fabColorPicker.addEventListener('input', () => { fabColorHex.value = fabColorPicker.value; });
        fabColorHex.addEventListener('input', () => {
            const val = fabColorHex.value.trim();
            if (/^#[0-9a-fA-F]{6}$/.test(val)) fabColorPicker.value = val;
        });
    }

    // ── Toggle Label ──────────────────────────────────────────
    document.getElementById('slb-widget-enabled')?.addEventListener('change', function() {
        document.getElementById('slb-widget-enabled-label').textContent = this.checked ? 'Enabled' : 'Disabled';
    });

    // ── Templates ─────────────────────────────────────────────
    function addTemplate() {
        const list = document.getElementById('slb-template-list');
        const id   = 'tpl_' + Date.now();
        const item = document.createElement('div');
        item.className = 'slb-template-item';
        item.dataset.id = id;
        item.innerHTML = `
            <div class="slb-template-header">
                <input type="text" class="slb-template-name-input" placeholder="Template name…">
                <select class="slb-template-channel-select" onchange="slbSettings.toggleSubject(this)">
                    <option value="sms">SMS</option>
                    <option value="email">Email</option>
                    <option value="both">Both</option>
                </select>
                <button class="slb-template-remove" onclick="slbSettings.removeTemplate(this)" title="Delete">×</button>
            </div>
            <div class="slb-template-body">
                <div class="slb-template-subject-wrap">
                    <input type="text" class="slb-template-subject" placeholder="Email subject line…">
                </div>
                <textarea class="slb-template-message" rows="3" placeholder="Message body…" oninput="slbSettings.updateCharCount(this)"></textarea>
                <div class="slb-template-char-count">0 characters</div>
            </div>`;
        list.appendChild(item);
        item.querySelector('.slb-template-name-input').focus();
    }

    function removeTemplate(btn) {
        if (confirm('Delete this template?')) {
            btn.closest('.slb-template-item').remove();
        }
    }

    function toggleSubject(select) {
        const wrap = select.closest('.slb-template-item').querySelector('.slb-template-subject-wrap');
        if (select.value === 'email' || select.value === 'both') {
            wrap.classList.add('slb-visible');
        } else {
            wrap.classList.remove('slb-visible');
        }
    }

    function updateCharCount(textarea) {
        const len = textarea.value.length;
        const el  = textarea.closest('.slb-template-body').querySelector('.slb-template-char-count');
        if (el) {
            el.textContent = len + ' characters';
            el.className = 'slb-template-char-count' + (len > SMS_WARN ? ' slb-warn' : '');
        }
    }

    // ── Media Library + Cropper.js — Chat Icon ────────────────
    let mediaFrame  = null;
    let cropperInst = null;
    let pendingAttachment = null; // original attachment before crop

    function openMediaLibrary() {
        // Reset mediaFrame each time so 'select' fires fresh
        mediaFrame = wp.media({
            title:    'Select Chat Icon',
            button:   { text: 'Crop & Use as Chat Icon' },
            library:  { type: 'image' },
            multiple: false,
        });

        mediaFrame.on('select', function() {
            pendingAttachment = mediaFrame.state().get('selection').first().toJSON();
            const fullUrl = pendingAttachment.url;
            openCropModal(fullUrl);
        });

        mediaFrame.open();
    }

    // ── Crop Modal ────────────────────────────────────────────
    function openCropModal(imageUrl) {
        const overlay = document.getElementById('lf-crop-modal-overlay');
        const img     = document.getElementById('slb-crop-image');

        // Reset previous cropper
        if (cropperInst) { cropperInst.destroy(); cropperInst = null; }

        img.src = imageUrl;
        overlay.classList.add('lf-open');

        // Init Cropper.js v2 after image loads
        img.onload = function() {
            cropperInst = new Cropper.default(img, {
                template:
                    '<cropper-canvas background>' +
                    '<cropper-image scalable translatable></cropper-image>' +
                    '<cropper-shade hidden></cropper-shade>' +
                    '<cropper-handle action="select" plain></cropper-handle>' +
                    '<cropper-selection aspect-ratio="1" initial-coverage="0.85" movable resizable>' +
                    '<cropper-grid role="grid" bordered covered></cropper-grid>' +
                    '<cropper-crosshair centered></cropper-crosshair>' +
                    '<cropper-handle action="move" theme-color="rgba(255,255,255,0.35)"></cropper-handle>' +
                    '<cropper-handle action="n-resize"></cropper-handle>' +
                    '<cropper-handle action="e-resize"></cropper-handle>' +
                    '<cropper-handle action="s-resize"></cropper-handle>' +
                    '<cropper-handle action="w-resize"></cropper-handle>' +
                    '<cropper-handle action="ne-resize"></cropper-handle>' +
                    '<cropper-handle action="nw-resize"></cropper-handle>' +
                    '<cropper-handle action="se-resize"></cropper-handle>' +
                    '<cropper-handle action="sw-resize"></cropper-handle>' +
                    '</cropper-selection>' +
                    '</cropper-canvas>',
            });
        };
    }

    function closeCropModal() {
        document.getElementById('lf-crop-modal-overlay').classList.remove('lf-open');
        if (cropperInst) { cropperInst.destroy(); cropperInst = null; }
        pendingAttachment = null;
    }

    function applyCrop() {
        if (!cropperInst || !pendingAttachment) return;

        const applyBtn = document.getElementById('slb-crop-apply-btn');
        applyBtn.disabled    = true;
        applyBtn.textContent = 'Processing…';

        // Get cropped canvas at 300×300 (good quality for a ~60px circle)
        cropperInst.getCropperSelection().$toCanvas({ width: 300, height: 300 }).then(function(canvas) {
        canvas.toBlob(function(blob) {
            // Build a filename: originalname-chatwidget.png
            const originalName  = (pendingAttachment.filename || 'icon').replace(/\.[^.]+$/, '');
            const filename      = originalName + '-chatwidget.png';

            // Upload via WordPress async-upload.php (correct endpoint for media uploads)
            const formData = new FormData();
            formData.append('action',        'upload-attachment');
            formData.append('_wpnonce',      <?php echo wp_json_encode( wp_create_nonce( 'media-form' ) ); ?>);
            formData.append('name',          filename);
            formData.append('async-upload',  blob, filename);

            const uploadUrl = <?php echo wp_json_encode( admin_url( 'async-upload.php' ) ); ?>;

            fetch(uploadUrl, {
                method:      'POST',
                credentials: 'same-origin',
                body:        formData,
            })
            .then(r => r.json())
            .then(res => {
                applyBtn.disabled    = false;
                applyBtn.textContent = 'Apply & Use Icon';

                // async-upload.php returns { success: true, data: { id, url, ... } }
                const attachData = res.success ? res.data : null;

                if (attachData && attachData.id) {
                    const newId  = attachData.id;
                    const newUrl = attachData.url
                        || attachData.sizes?.thumbnail?.url
                        || canvas.toDataURL('image/png');

                    // Store new attachment ID
                    document.getElementById('slb-widget-icon-id').value = newId;

                    // Update settings page preview
                    const preview = document.getElementById('slb-icon-preview');
                    preview.innerHTML = '<img src="' + newUrl + '" alt="Chat icon preview" style="width:100%;height:100%;object-fit:cover;display:block;border-radius:50%;">';

                    // Update button states
                    document.querySelector('.slb-icon-select-btn').textContent = '🔄 Change Icon';
                    const removeBtn = document.getElementById('slb-icon-remove-btn');
                    if (removeBtn) removeBtn.style.display = '';

                    closeCropModal();
                    toast('Icon cropped and saved as "' + filename + '" — click Save Chatbot Settings to apply');
                } else {
                    console.error('CT icon upload response:', res);
                    toast('Upload failed — ' + (res.data?.message || JSON.stringify(res)), true);
                }
            })
            .catch(err => {
                applyBtn.disabled    = false;
                applyBtn.textContent = 'Apply & Use Icon';
                console.error('CT icon upload error:', err);
                toast('Upload error — ' + err.message, true);
            });

        }, 'image/png', 1.0);
        }).catch(function(err) {
            applyBtn.disabled    = false;
            applyBtn.textContent = 'Apply & Use Icon';
            toast('Crop failed — ' + (err?.message || 'try again'), true);
        });
    }

    function removeIcon() {
        document.getElementById('slb-widget-icon-id').value = '';
        const preview = document.getElementById('slb-icon-preview');
        preview.innerHTML = '<span class="slb-icon-placeholder"><svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg></span>';
        document.querySelector('.slb-icon-select-btn').textContent = '📁 Select from Media Library';
        const removeBtn = document.getElementById('slb-icon-remove-btn');
        if (removeBtn) removeBtn.style.display = 'none';
        toast('Icon removed — click Save Chatbot Settings to apply');
    }

    // ── Template Summary Card ─────────────────────────────────
    function refreshSummaryCard() {
        const items = document.querySelectorAll('.slb-template-item');
        const list  = document.getElementById('slb-template-summary-list');
        if (!list) return;

        const channelLabels = { sms: 'SMS', email: 'Email', both: 'Both' };
        const rows = [];
        items.forEach(item => {
            const name    = item.querySelector('.slb-template-name-input').value.trim();
            const channel = item.querySelector('.slb-template-channel-select').value;
            if (name) rows.push({ name, channel });
        });

        if (rows.length === 0) {
            list.innerHTML = '<div class="slb-template-summary-empty">No templates saved yet.</div>';
        } else {
            list.innerHTML = rows.map(r =>
                `<div class="slb-summary-row">
                    <span class="slb-summary-name">${r.name.replace(/</g,'&lt;')}</span>
                    <span class="slb-summary-channel ${r.channel}">${channelLabels[r.channel] || r.channel}</span>
                </div>`
            ).join('');
        }
    }


    // ── Helpers ───────────────────────────────────────────────
    function showStatus(el, msg, isError) {
        if (!el) return;
        el.textContent = msg;
        el.className   = 'slb-save-status slb-visible' + (isError ? ' slb-error' : '');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.remove('slb-visible'), 3500);
    }

    function toast(msg, isError) {
        const el = document.getElementById('slb-settings-toast');
        el.textContent = msg;
        el.className   = 'slb-show' + (isError ? ' slb-error' : '');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.className = '', 3000);
    }

    // Init char counts on load
    document.querySelectorAll('.slb-template-message').forEach(updateCharCount);

    // ── View Utilization ──────────────────────────────────────
    let utilChart = null;

    function runUtilization() {
        const start  = document.getElementById('slb-util-start').value;
        const end    = document.getElementById('slb-util-end').value;
        const status = document.getElementById('slb-util-status');

        if ( ! start || ! end ) { status.textContent = 'Please select both a start and end date/time.'; return; }
        if ( start >= end )     { status.textContent = 'End must be after start.'; return; }

        status.textContent = 'Loading…';

        const fd = new FormData();
        fd.append('action', 'dskh_utilization');
        fd.append('nonce',  NONCE);
        fd.append('since',  start.replace('T', ' ') + ':00');
        fd.append('until',  end.replace('T', ' ')   + ':00');

        fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(r => r.json())
            .then(res => {
                if ( ! res.success ) { status.textContent = 'Error: ' + ( res.data?.message || 'Unknown error' ); return; }
                status.textContent = '';
                document.getElementById('slb-util-results').style.display = '';
                renderUtilChart(res.data.rows);
                renderUtilTable(res.data.rows);
            })
            .catch(() => { status.textContent = 'Connection error.'; });
    }

    function renderUtilChart(rows) {
        const labels   = rows.map(r => r.label);
        const messages = rows.map(r => r.messages);
        const costs    = rows.map(r => parseFloat(r.cost));

        if ( utilChart ) utilChart.destroy();

        const ctx = document.getElementById('slb-util-chart').getContext('2d');
        utilChart = new Chart(ctx, {
            data: {
                labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Messages',
                        data: messages,
                        backgroundColor: 'rgba(26,58,92,0.75)',
                        yAxisID: 'yMsgs',
                        borderRadius: 3,
                    },
                    {
                        type: 'line',
                        label: 'Est. Cost ($)',
                        data: costs,
                        borderColor: '#16a34a',
                        backgroundColor: 'rgba(22,163,74,0.1)',
                        yAxisID: 'yCost',
                        tension: 0.3,
                        pointRadius: 3,
                        fill: true,
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { labels: { font: { size: 11 } } } },
                scales: {
                    yMsgs: {
                        type: 'linear', position: 'left',
                        title: { display: true, text: 'Messages', font: { size: 11 } },
                        ticks: { font: { size: 10 } },
                        beginAtZero: true,
                    },
                    yCost: {
                        type: 'linear', position: 'right',
                        title: { display: true, text: 'Cost ($)', font: { size: 11 } },
                        ticks: { font: { size: 10 }, callback: v => '$' + v.toFixed(4) },
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                    },
                    x: { ticks: { font: { size: 10 }, maxRotation: 45 } }
                }
            }
        });
    }

    function renderUtilTable(rows) {
        const tbody = document.getElementById('slb-util-tbody');
        tbody.innerHTML = '';
        if ( ! rows.length ) {
            tbody.innerHTML = '<tr><td colspan="5" style="padding:12px 8px;color:#94a3b8;text-align:center;">No data for this range.</td></tr>';
            return;
        }
        rows.forEach((r, i) => {
            const bg = i % 2 === 0 ? '#ffffff' : '#f8fafc';
            tbody.innerHTML += `<tr style="background:${bg};border-bottom:1px solid #e2e8f0;">
                <td style="padding:7px 8px;color:#1e293b;">${r.label}</td>
                <td style="padding:7px 8px;color:#475569;">${r.conversations}</td>
                <td style="padding:7px 8px;color:#475569;">${r.messages}</td>
                <td style="padding:7px 8px;color:#475569;">$${parseFloat(r.cost).toFixed(4)}</td>
                <td style="padding:7px 8px;color:#475569;">${(r.tokens/1000).toFixed(1)}K</td>
            </tr>`;
        });
    }

    // ── Test Sheets Connection ────────────────────────────────────────────
    async function testSheetsSync(btn) {
        const resultBox = document.getElementById('slb-sheets-test-result');
        const msgEl     = document.getElementById('slb-sheets-test-message');
        const stepsEl   = document.getElementById('slb-sheets-test-steps');
        const detailEl  = document.getElementById('slb-sheets-test-detail');

        btn.disabled    = true;
        btn.textContent = '⏳ Testing…';
        resultBox.style.display = 'none';
        stepsEl.innerHTML = '';
        detailEl.textContent = '';

        try {
            const fd = new FormData();
            fd.append('action', 'dskh_test_sheets');
            fd.append('nonce',  NONCE);

            const resp = await fetch(ajaxurl, { method: 'POST', body: fd });
            const json = await resp.json();

            resultBox.style.display = 'block';
            resultBox.style.borderColor = json.success ? '#a7f3d0' : '#fca5a5';
            resultBox.style.background  = json.success ? '#f0fdf4' : '#fff5f5';

            msgEl.style.color   = json.success ? '#065f46' : '#dc2626';
            msgEl.textContent   = json.data?.message ?? ( json.success ? 'Success.' : 'Failed.' );
            detailEl.textContent = json.data?.detail ?? '';

            const steps = json.data?.steps ?? [];
            stepsEl.innerHTML = steps.map(s => `<li style="margin-bottom:3px;">${s}</li>`).join('');

        } catch(e) {
            resultBox.style.display = 'block';
            resultBox.style.borderColor = '#fca5a5';
            resultBox.style.background  = '#fff5f5';
            msgEl.style.color    = '#dc2626';
            msgEl.textContent    = 'Request failed: ' + e.message;
        }

        btn.disabled    = false;
        btn.innerHTML   = '<span>🔌</span> Test Sheets Connection';
    }

    async function runSheetsNow(btn) {
        const resultBox = document.getElementById('slb-sheets-test-result');
        const msgEl     = document.getElementById('slb-sheets-test-message');
        const stepsEl   = document.getElementById('slb-sheets-test-steps');
        const detailEl  = document.getElementById('slb-sheets-test-detail');

        btn.disabled    = true;
        btn.textContent = '⏳ Running…';
        resultBox.style.display = 'none';
        stepsEl.innerHTML    = '';
        detailEl.textContent = '';

        try {
            const fd = new FormData();
            fd.append('action', 'dskh_run_sheets_now');
            fd.append('nonce',  NONCE);

            const resp = await fetch(ajaxurl, { method: 'POST', body: fd });
            const json = await resp.json();

            resultBox.style.display     = 'block';
            resultBox.style.borderColor = json.success ? '#a7f3d0' : '#fca5a5';
            resultBox.style.background  = json.success ? '#f0fdf4' : '#fff5f5';
            msgEl.style.color           = json.success ? '#065f46' : '#dc2626';
            msgEl.textContent           = json.data?.message ?? ( json.success ? 'Sync complete.' : 'Sync failed.' );
            stepsEl.innerHTML           = '';
            detailEl.textContent        = json.data?.detail ?? '';

        } catch(e) {
            resultBox.style.display     = 'block';
            resultBox.style.borderColor = '#fca5a5';
            resultBox.style.background  = '#fff5f5';
            msgEl.style.color           = '#dc2626';
            msgEl.textContent           = 'Request failed: ' + e.message;
        }

        btn.disabled    = false;
        btn.textContent = '▶️ Run Sync Now';
    }

    async function copyCronCmd(btn) {
        const cmd = document.getElementById('slb-cron-command')?.textContent?.trim();
        if ( ! cmd ) return;
        try {
            await navigator.clipboard.writeText(cmd);
            const orig = btn.textContent;
            btn.textContent = '✅ Copied';
            setTimeout(() => btn.textContent = orig, 2000);
        } catch(e) {
            btn.textContent = '❌ Copy failed';
            setTimeout(() => btn.textContent = '📋 Copy', 2000);
        }
    }

    // ── Timezone-aware time labels (site TZ, not browser TZ) ─────────────
    (function initTzLabels() {
        try {
            const shortTz = new Date().toLocaleTimeString('en-US', { timeZone: REPORT_SITE_TZ, timeZoneName: 'short' }).split(' ').pop();
            const label = REPORT_SITE_TZ + ' (' + shortTz + ')';
            const el1 = document.getElementById('slb-email-tz-label');
            const el2 = document.getElementById('slb-sheets-tz-label');
            if (el1) el1.textContent = label;
            if (el2) el2.textContent = label;
        } catch(e) {}
    })();

    // ── Report schedule info ───────────────────────────────────────────
    function updateReportScheduleInfo() {
        const info  = document.getElementById('slb-report-schedule-info');
        if (!info) return;
        const freq    = document.getElementById('slb-report-frequency')?.value || 'weekly';
        const timeSel = document.getElementById('slb-report-time');
        const time    = timeSel?.value || '03:00';
        const tz      = REPORT_SITE_TZ;
        const now     = new Date();
        const fmtDate = (d) => new Intl.DateTimeFormat('en-CA', { timeZone: tz, year:'numeric', month:'2-digit', day:'2-digit' }).format(d);

        // Period covered
        const todayStr = fmtDate(now);
        const [y, mo]  = todayStr.split('-').map(Number);
        let periodText;
        if (freq === 'daily') {
            const since = fmtDate(new Date(now - 86400000));
            periodText = since + ' 00:00 → ' + todayStr + ' 00:00';
        } else if (freq === 'weekly') {
            const since = fmtDate(new Date(now - 7 * 86400000));
            periodText = since + ' 00:00 → ' + todayStr + ' 00:00';
        } else {
            const pm = mo === 1 ? 12 : mo - 1, py = mo === 1 ? y - 1 : y;
            const since = py + '-' + String(pm).padStart(2,'0') + '-01';
            const until = y  + '-' + String(mo).padStart(2,'0') + '-01';
            periodText = since + ' 00:00 → ' + until + ' 00:00';
        }
        periodText += ' (' + tz + ')';

        // Next scheduled run
        let nextText;
        if (REPORT_NEXT_SCHED > 0) {
            const d = new Date(REPORT_NEXT_SCHED * 1000);
            nextText = d.toLocaleString('en-US', { timeZone: tz, weekday:'short', month:'short', day:'numeric', year:'numeric', hour:'numeric', minute:'2-digit', timeZoneName:'short' });
        } else {
            // Approximate: use selected time + site TZ to compute today vs tomorrow
            const nowTzH = parseInt(new Date().toLocaleTimeString('en-US', { timeZone: tz, hour:'2-digit', hour12:false }).replace('24','0'));
            const [rH, rM] = time.split(':').map(Number);
            const timeLabel = timeSel?.options[timeSel.selectedIndex]?.text || time;
            const shortTz   = now.toLocaleTimeString('en-US', { timeZone: tz, timeZoneName:'short' }).split(' ').pop();
            nextText = (rH * 60 + rM > nowTzH * 60 ? 'Today' : 'Tomorrow') + ' at ' + timeLabel + ' ' + shortTz + ' — save to schedule';
        }

        document.getElementById('slb-sched-next').textContent   = nextText;
        document.getElementById('slb-sched-period').textContent  = periodText;
        info.style.display = 'block';
    }
    (function(){ if (document.getElementById('slb-report-frequency')) updateReportScheduleInfo(); })();

    // ── AI provider + key ─────────────────────────────────────
    function showProvider(id) {
        document.querySelectorAll('[data-ai-provider]').forEach(function (el) {
            el.style.display = el.dataset.aiProvider === id ? '' : 'none';
        });
    }

    async function saveApiKey(btn, provider) {
        const input = document.getElementById('slb-ai-key-' + provider);
        const msg   = document.getElementById('slb-ai-msg-' + provider);
        const key   = input ? input.value.trim() : '';
        const label = btn.textContent;
        if (!key && !AI_KEYS_SET[provider]) {
            msg.textContent = 'Enter your API key first.';
            msg.style.color = '#dc2626';
            return;
        }
        btn.disabled = true;
        btn.textContent = 'Checking key…';
        msg.textContent = '';
        try {
            const fd = new FormData();
            fd.append('action', 'dskh_save_api_key');
            fd.append('nonce', NONCE);
            fd.append('provider', provider);
            fd.append('api_key', key);
            const json = await (await fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: fd })).json();
            const ok = json.success && json.data.verified;
            msg.textContent = (ok ? '✅ ' : '⚠ ') + (json.data?.message ?? 'Error saving key.');
            msg.style.color = ok ? '#166534' : '#b45309';
            if (json.success) {
                AI_KEYS_SET[provider] = true;
                API_KEY_IS_SET = true;
                if (input) { input.value = ''; input.placeholder = 'Key saved - enter a new one to replace it'; }
                const select = document.getElementById('slb-ai-provider');
                document.getElementById('slb-ai-current').textContent = select.options[select.selectedIndex].text;
            }
        } catch (e) {
            msg.textContent = 'Request failed: ' + e.message;
            msg.style.color = '#dc2626';
        }
        btn.disabled = false;
        btn.textContent = label;
    }


    // ── Google Sheets JSON save (encrypted) ───────────────────
    async function saveSheetsJson(btn) {
        const textarea = document.getElementById('slb-report-sheets-json');
        const msg      = document.getElementById('slb-sheets-json-msg');
        const val      = textarea ? textarea.value.trim() : '';

        if ( ! val ) {
            msg.textContent   = 'Please paste your Service Account JSON first.';
            msg.style.color   = '#dc2626';
            msg.style.display = 'block';
            return;
        }

        // Basic JSON parse check before sending
        try { JSON.parse(val); } catch(e) {
            msg.textContent   = 'Invalid JSON — please check the pasted content.';
            msg.style.color   = '#dc2626';
            msg.style.display = 'block';
            return;
        }

        btn.disabled    = true;
        btn.textContent = 'Saving…';
        msg.style.display = 'none';

        try {
            const fd = new FormData();
            fd.append('action',      'dskh_save_sheets_json');
            fd.append('nonce',       NONCE);
            fd.append('sheets_json', val);

            const resp = await fetch(AJAX, { method: 'POST', body: fd });
            const json = await resp.json();

            if ( json.success ) {
                // Show saved-state, hide replace-state
                const savedState   = document.getElementById('slb-sheets-json-saved-state');
                const replaceState = document.getElementById('slb-sheets-json-replace-state');
                if ( savedState ) {
                    savedState.style.display = '';
                    savedState.innerHTML = '<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;font-size:13px;color:#166534;margin-bottom:8px;">🔒 Service Account JSON saved and encrypted.</div><button type="button" class="button button-secondary" onclick="slbSettings.showSheetsJsonReplace()">Replace JSON</button>';
                }
                if ( replaceState ) replaceState.style.display = 'none';
            } else {
                msg.textContent   = '❌ ' + (json.data?.message ?? 'Error saving JSON.');
                msg.style.color   = '#dc2626';
                msg.style.display = 'block';
                btn.disabled      = false;
                btn.textContent   = 'Save JSON';
            }
        } catch(e) {
            msg.textContent   = '❌ Request failed: ' + e.message;
            msg.style.color   = '#dc2626';
            msg.style.display = 'block';
            btn.disabled      = false;
            btn.textContent   = 'Save JSON';
        }
    }

    function showSheetsJsonReplace() {
        const replaceState = document.getElementById('slb-sheets-json-replace-state');
        if ( replaceState ) replaceState.style.display = '';
    }

    function cancelSheetsJsonReplace() {
        const replaceState = document.getElementById('slb-sheets-json-replace-state');
        if ( replaceState ) replaceState.style.display = 'none';
    }

    // ── Settings Export ────────────────────────────────────────────────────

    async function exportSettings( btn ) {
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Exporting…';

        try {
            const fd = new FormData();
            fd.append( 'action', 'dskh_export_settings' );
            fd.append( 'nonce', NONCE );

            const resp = await fetch( AJAX, { method: 'POST', body: fd } );
            const json = await resp.json();

            if ( json.success ) {
                const blob = new Blob( [ json.data.json ], { type: 'application/json' } );
                const url  = URL.createObjectURL( blob );
                const a    = document.createElement( 'a' );
                a.href     = url;
                a.download = json.data.filename;
                a.click();
                URL.revokeObjectURL( url );
            } else {
                alert( '❌ ' + ( json.data?.message ?? 'Export failed.' ) );
            }
        } catch(e) {
            alert( '❌ Request failed: ' + e.message );
        }

        btn.disabled = false;
        btn.textContent = orig;
    }

    // ── Settings Import ────────────────────────────────────────────────────

    function openImportSettings() {
        document.getElementById( 'slb-import-settings-step-upload' ).style.display = '';
        document.getElementById( 'slb-import-settings-step-preview' ).style.display = 'none';
        document.getElementById( 'slb-import-settings-file' ).value = '';
        document.getElementById( 'slb-import-settings-error' ).style.display = 'none';
        document.getElementById( 'slb-import-settings-modal' ).classList.add( 'slb-modal-open' );
    }

    function closeImportSettings() {
        document.getElementById( 'slb-import-settings-modal' ).classList.remove( 'slb-modal-open' );
    }

    async function previewImportSettings( btn ) {
        const file = document.getElementById( 'slb-import-settings-file' ).files[0];
        const err  = document.getElementById( 'slb-import-settings-error' );
        err.style.display = 'none';

        if ( ! file ) { err.textContent = 'Please select a file.'; err.style.display = 'block'; return; }

        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Checking…';

        try {
            const fd = new FormData();
            fd.append( 'action', 'dskh_import_settings_preview' );
            fd.append( 'nonce', NONCE );
            fd.append( 'file', file );

            const resp = await fetch( AJAX, { method: 'POST', body: fd } );
            const json = await resp.json();

            if ( json.success ) {
                renderImportPreview( json.data );
                document.getElementById( 'slb-import-settings-step-upload' ).style.display = 'none';
                document.getElementById( 'slb-import-settings-step-preview' ).style.display = '';
            } else {
                err.textContent = '❌ ' + ( json.data?.message ?? 'Validation failed.' );
                err.style.display = 'block';
            }
        } catch(e) {
            err.textContent = '❌ Request failed: ' + e.message;
            err.style.display = 'block';
        }

        btn.disabled = false;
        btn.textContent = orig;
    }

    function renderImportPreview( data ) {
        const el = document.getElementById( 'slb-import-settings-preview-body' );
        let html = '';

        if ( data.site_url ) html += `<p style="font-size:12px;color:#64748b;margin:0 0 12px;">From <strong>${data.site_url}</strong> exported ${data.exported_at} (v${data.version})</p>`;

        if ( data.changes.length === 0 ) {
            html += `<p style="font-size:13px;color:#64748b;">No changes detected — imported settings match current settings.</p>`;
        } else {
            html += `<table style="width:100%;font-size:12px;border-collapse:collapse;margin-bottom:8px;">
                <thead><tr style="background:#f8fafc;">
                    <th style="text-align:left;padding:6px 8px;font-weight:600;color:#64748b;border-bottom:1px solid #e2e8f0;">Setting</th>
                    <th style="text-align:left;padding:6px 8px;font-weight:600;color:#64748b;border-bottom:1px solid #e2e8f0;">Action</th>
                    <th style="text-align:left;padding:6px 8px;font-weight:600;color:#64748b;border-bottom:1px solid #e2e8f0;">New Value</th>
                </tr></thead><tbody>`;
            for ( const c of data.changes ) {
                const isChange = c.action === 'change';
                const action   = isChange
                    ? `<span data-key="${escHtml(c.key)}" onclick="slbSettings.toggleIgnore(this)" style="color:#d97706;cursor:pointer;text-decoration:underline;text-underline-offset:2px;" title="Click to ignore this change">change</span>`
                    : `<span style="color:#2563eb;">add</span>`;
                const from = c.from ? `<span style="color:#9ca3af;text-decoration:line-through;">${escHtml(c.from)}</span> → ` : '';
                html += `<tr data-key="${escHtml(c.key)}" style="border-bottom:1px solid #f1f5f9;">
                    <td style="padding:5px 8px;font-family:monospace;color:#475569;">${escHtml(c.key)}</td>
                    <td style="padding:5px 8px;">${action}</td>
                    <td style="padding:5px 8px;">${from}${escHtml(c.to)}</td>
                </tr>`;
            }
            html += `</tbody></table>`;
            html += `<p style="font-size:12px;color:#64748b;margin:4px 0 0;">${data.unchanged} setting${data.unchanged !== 1 ? 's' : ''} unchanged. Encrypted credentials (API key, reCAPTCHA secret, Sheets JSON) are never overwritten.</p>`;
        }
        el.innerHTML = html;
    }

    function toggleIgnore( span ) {
        const key     = span.dataset.key;
        const row     = span.closest( 'tr' );
        const ignored = span.dataset.ignored === '1';

        if ( ignored ) {
            span.dataset.ignored    = '0';
            span.textContent        = 'change';
            span.style.color        = '#d97706';
            span.style.textDecoration = 'underline';
            span.title              = 'Click to ignore this change';
            row.style.opacity       = '1';
        } else {
            span.dataset.ignored    = '1';
            span.textContent        = 'ignore';
            span.style.color        = '#9ca3af';
            span.style.textDecoration = 'line-through';
            span.title              = 'Click to apply this change';
            row.style.opacity       = '0.45';
        }
    }

    function escHtml( s ) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    async function commitImportSettings( btn ) {
        const err = document.getElementById( 'slb-import-settings-preview-error' );
        err.style.display = 'none';
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Applying…';

        const ignoredKeys = Array.from(
            document.querySelectorAll( '#slb-import-settings-preview-body [data-ignored="1"]' )
        ).map( el => el.dataset.key );

        try {
            const fd = new FormData();
            fd.append( 'action', 'dskh_import_settings_commit' );
            fd.append( 'nonce', NONCE );
            if ( ignoredKeys.length ) fd.append( 'ignored_keys', JSON.stringify( ignoredKeys ) );

            const resp = await fetch( AJAX, { method: 'POST', body: fd } );
            const json = await resp.json();

            if ( json.success ) {
                closeImportSettings();
                location.reload();
            } else {
                err.textContent = '❌ ' + ( json.data?.message ?? 'Import failed.' );
                err.style.display = 'block';
                btn.disabled = false;
                btn.textContent = orig;
            }
        } catch(e) {
            err.textContent = '❌ Request failed: ' + e.message;
            err.style.display = 'block';
            btn.disabled = false;
            btn.textContent = orig;
        }
    }

    // ── Wizard FAQ CSV upload ─────────────────────────────────────────────

    async function wizardImportFaq(btn) {
        const fileInput = document.getElementById('slb-wizard-faq-csv');
        const statusEl  = document.getElementById('slb-wizard-faq-status');
        const file = fileInput?.files?.[0];

        statusEl.style.display = 'none';

        if (!file) {
            statusEl.style.display = 'block'; statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Select a CSV file first.';
            return;
        }

        btn.disabled = true; btn.textContent = 'Uploading…';

        const fd = new FormData();
        fd.append('action',   'dskh_bulk_import_faqs');
        fd.append('nonce',    <?php echo wp_json_encode( $_training_nonce ); ?>);
        fd.append('import_mode', 'append');
        fd.append('faq_csv',     file, file.name);

        try {
            const resp = await fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await resp.json();
            btn.disabled = false; btn.textContent = 'Upload FAQs';
            statusEl.style.display = 'block';
            if (json.success) {
                statusEl.style.color = '#16a34a';
                const imported = json.data?.count ?? 0;
                statusEl.textContent = imported + ' FAQ' + (imported !== 1 ? 's' : '') + ' imported.';
                fileInput.value = '';
                // update the FAQ count tile
                const faqTile = document.querySelector('#slb-step4-faq-count');
                if (faqTile && json.data?.total != null) faqTile.textContent = json.data.total + ' entries';
            } else {
                statusEl.style.color = '#dc2626';
                statusEl.textContent = json.data?.message ?? 'Import failed.';
            }
        } catch(e) {
            btn.disabled = false; btn.textContent = 'Upload FAQs';
            statusEl.style.display = 'block'; statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Connection error — please try again.';
        }
    }

    // ── Onboarding dismiss ─────────────────────────────────────────────────

    async function dismissOnboarding( btn ) {
        btn.disabled = true;
        try {
            const fd = new FormData();
            fd.append( 'action', 'dskh_dismiss_onboarding' );
            fd.append( 'nonce', NONCE );
            await fetch( AJAX, { method: 'POST', body: fd } );
        } catch(_) {}
        const card = document.getElementById( 'slb-onboarding-card' );
        if ( card ) card.remove();
    }


    function openSheetsHelp(section) {
        const content = {
            sheet_id: `
                <p style="font-size:13px;color:#374151;margin:0 0 12px;">Open the Google Sheet you want to sync with and look at the URL in your browser's address bar:</p>
                <p style="font-size:12px;font-family:monospace;background:#f1f5f9;padding:10px 12px;border-radius:6px;margin:0 0 12px;word-break:break-all;">docs.google.com/spreadsheets/d/<strong style="background:#fef3c7;padding:1px 3px;">1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgVE2upms</strong>/edit</p>
                <p style="font-size:13px;color:#374151;margin:0 0 12px;">The highlighted portion between <code>/d/</code> and <code>/edit</code> is your Sheet ID. Copy and paste it into the Sheet ID field.</p>
                <p style="font-size:12px;color:#64748b;margin:0;">Make sure the service account email has <strong>Editor</strong> access to this sheet — click Share in the sheet and paste the <code>client_email</code> from your JSON file.</p>`,
            service_account: `
                <p style="font-size:13px;color:#374151;margin:0 0 10px;">Create a Google Cloud Service Account to allow DeskHub to write to your sheet:</p>
                <ol style="font-size:13px;color:#374151;margin:0 0 12px;padding-left:20px;line-height:2;">
                    <li>Go to <a href="https://console.cloud.google.com/" target="_blank" rel="noopener" style="color:#7B2FBE;">console.cloud.google.com</a> and select or create a project</li>
                    <li>Open <strong>IAM &amp; Admin → Service Accounts</strong></li>
                    <li>Click <strong>Create Service Account</strong>, give it a name, click Done</li>
                    <li>Click the service account row, then open the <strong>Keys</strong> tab</li>
                    <li>Click <strong>Add Key → Create new key → JSON</strong> — a file downloads automatically</li>
                    <li>Open the downloaded file, copy all contents, and paste them here</li>
                    <li>In your Google Sheet, click <strong>Share</strong> and add the <code>client_email</code> from the JSON as an <strong>Editor</strong></li>
                </ol>
                <p style="font-size:12px;color:#64748b;margin:0;">The JSON key is stored encrypted using AES-256-GCM — the private key is never saved in plain text.</p>`
        };
        document.getElementById('slb-sheets-help-body').innerHTML = content[section] || '';
        document.getElementById('slb-sheets-help-modal').classList.add('slb-modal-open');
    }
    function closeSheetsHelp() {
        document.getElementById('slb-sheets-help-modal').classList.remove('slb-modal-open');
    }

    // ── Favorites ─────────────────────────────────────────────────────────
    (function initFavorites() {
        const STORAGE_KEY = 'slb_deskhub_favorites';
        function getFavs() {
            try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]'); } catch(_) { return []; }
        }
        function setFavs(arr) { localStorage.setItem(STORAGE_KEY, JSON.stringify(arr)); }

        document.querySelectorAll('.slb-settings-card-header').forEach(function(header) {
            const card  = header.closest('.slb-settings-card');
            if (!card) return;
            const titleEl = header.querySelector('h3');
            if (!titleEl) return;
            const label   = titleEl.textContent.trim();
            const panel   = card.closest('.slb-tab-panel');
            if (!panel || panel.id === 'slb-tab-favorites') return;
            const tabKey  = panel.id.replace('slb-tab-', '');
            const cardId  = tabKey + '::' + label;

            const btn = document.createElement('button');
            btn.className = 'slb-card-fav-btn';
            btn.title     = 'Pin to Favorites';
            btn.type      = 'button';
            btn.textContent = getFavs().includes(cardId) ? '❤️' : '♡';
            if (getFavs().includes(cardId)) btn.classList.add('slb-fav-active');

            btn.addEventListener('click', function() {
                const favs = getFavs();
                const idx  = favs.indexOf(cardId);
                if (idx === -1) { favs.push(cardId); btn.textContent = '❤️'; btn.classList.add('slb-fav-active'); }
                else            { favs.splice(idx,1); btn.textContent = '♡'; btn.classList.remove('slb-fav-active'); }
                setFavs(favs);
                renderFavoritesTab();
            });
            card.appendChild(btn);
        });

        const TAB_LABELS = {
            operate:  '🗓 Operate It',
            usage:    '💰 Usage & Limits',
            track:    '📊 Track It',
            chatbot:  '🤖 Chatbot',
            channels: '📡 Contact Channels',
            security: '🔒 Security & Licenses',
        };

        function renderFavoritesTab() {
            const empty = document.getElementById('slb-favorites-empty');
            const grid  = document.getElementById('slb-favorites-grid');
            if (!empty || !grid) return;
            grid.innerHTML = '';

            const resolved = [];
            getFavs().forEach(function(cardId) {
                const parts  = cardId.split('::');
                const tabKey = parts[0];
                const label  = parts.slice(1).join('::');
                const panel  = document.getElementById('slb-tab-' + tabKey);
                if (!panel) return;
                panel.querySelectorAll('.slb-settings-card-header h3').forEach(function(h3) {
                    if (h3.textContent.trim() === label) resolved.push({ tabKey, label, cardId });
                });
            });

            if (resolved.length === 0) { empty.style.display = ''; return; }
            empty.style.display = 'none';

            resolved.forEach(function(item) {
                const el = document.createElement('div');
                el.style.cssText = 'background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;cursor:pointer;transition:box-shadow .15s,border-color .15s;position:relative;';
                el.innerHTML = '<div style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px;">' + (TAB_LABELS[item.tabKey]||item.tabKey) + '</div>'
                    + '<div style="font-size:13px;font-weight:600;color:#1a3a5c;line-height:1.3;">' + item.label + '</div>'
                    + '<div style="font-size:11px;color:#94a3b8;margin-top:8px;">Click to open →</div>'
                    + '<button type="button" style="position:absolute;top:8px;right:10px;background:none;border:none;font-size:13px;cursor:pointer;opacity:0.45;padding:0;" data-card-id="' + item.cardId + '" title="Remove">✕</button>';
                el.addEventListener('click', function(e) {
                    if (e.target.dataset.cardId) return;
                    switchTab(item.tabKey);
                });
                el.querySelector('[data-card-id]').addEventListener('click', function(e) {
                    e.stopPropagation();
                    const favs = getFavs();
                    const idx  = favs.indexOf(item.cardId);
                    if (idx !== -1) { favs.splice(idx,1); setFavs(favs); }
                    const srcPanel = document.getElementById('slb-tab-' + item.tabKey);
                    if (srcPanel) {
                        srcPanel.querySelectorAll('.slb-settings-card-header h3').forEach(function(h3) {
                            if (h3.textContent.trim() === item.label) {
                                const b = h3.closest('.slb-settings-card')?.querySelector('.slb-card-fav-btn');
                                if (b) { b.textContent = '♡'; b.classList.remove('slb-fav-active'); }
                            }
                        });
                    }
                    renderFavoritesTab();
                });
                el.addEventListener('mouseover',  function() { this.style.borderColor='#1a3a5c'; this.style.boxShadow='0 2px 8px rgba(26,58,92,0.10)'; });
                el.addEventListener('mouseout',   function() { this.style.borderColor='#e2e8f0'; this.style.boxShadow='none'; });
                grid.appendChild(el);
            });
        }

        renderFavoritesTab();
    })();

    return {
        switchTab, saveChatbot, saveChannels, saveUsage, saveTrack, saveSection,
        onboardModeChange, advanceStep, goBackStep,
        saveStep0, saveStep1, saveStep2, saveStep3, saveStep5,
        resetSetup, openMediaLibrary, removeIcon, closeCropModal, applyCrop,
        saveOperate,
        toggleKbOnly, toggleRateUI, toggleFallbackMsg, toggleReportUI, toggleSheetsUI,
        testSheetsSync, runSheetsNow, copyCronCmd, runUtilization, updateReportScheduleInfo,
        saveApiKey, showProvider, saveSheetsJson, showSheetsJsonReplace, cancelSheetsJsonReplace,
        toggleKbReminderUI, toggleSessionLimitUI,
        exportSettings, openImportSettings, closeImportSettings, previewImportSettings, commitImportSettings,
        toggleIgnore, dismissOnboarding, wizardImportFaq,
        openSheetsHelp, closeSheetsHelp,
    };
})();


// ── Toggle auto-save ──────────────────────────────────────────────────────
(function() {
    function slbToast(msg, ok) {
        let t = document.getElementById('slb-autosave-toast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'slb-autosave-toast';
            t.style.cssText = 'position:fixed;bottom:24px;right:24px;padding:8px 16px;border-radius:8px;font-size:12px;font-weight:600;z-index:99999;transition:opacity .4s;pointer-events:none;opacity:0;';
            document.body.appendChild(t);
        }
        t.textContent = msg;
        t.style.background = ok ? '#16a34a' : '#dc2626';
        t.style.color = '#fff';
        t.style.opacity = '1';
        clearTimeout(t._tid);
        t._tid = setTimeout(() => { t.style.opacity = '0'; }, 1600);
    }

    document.addEventListener('change', function(e) {
        const cb = e.target;
        if (!cb.dataset || !cb.dataset.autosave) return;
        const key = cb.dataset.settingKey;
        const val = cb.checked ? '1' : '0';
        const fd  = new FormData();
        fd.append('action', 'dskh_toggle_save');
        fd.append('nonce',  NONCE);
        fd.append('key',    key);
        fd.append('value',  val);
        fetch(AJAX, {method: 'POST', body: fd})
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    slbToast('Saved ✓', true);
                } else {
                    cb.checked = !cb.checked;
                    slbToast('Not saved — try again', false);
                }
            })
            .catch(() => {
                cb.checked = !cb.checked;
                slbToast('Not saved — try again', false);
            });
    });
})();
<?php wp_add_inline_script( 'slb-deskhub-settings-admin-js', ob_get_clean() ); wp_print_scripts( 'slb-deskhub-settings-admin-js' ); ?>

<!-- Settings Import Modal -->
<div class="slb-modal-overlay" id="slb-import-settings-modal">
    <div class="slb-modal" style="max-width:560px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">⬆️ Import Settings</span>
            <button class="slb-modal-close" onclick="slbSettings.closeImportSettings()">×</button>
        </div>
        <div class="slb-modal-body">

            <!-- Step 1: Upload -->
            <div id="slb-import-settings-step-upload">
                <p style="font-size:13px;color:#64748b;margin:0 0 16px;">Upload a settings export file from another site or from a previous backup. Encrypted credentials (API key, reCAPTCHA secret, Sheets JSON) are never overwritten.</p>
                <div style="margin-bottom:16px;">
                    <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Settings File <span style="color:#dc2626;">*</span></label>
                    <input type="file" id="slb-import-settings-file" accept=".json" style="font-size:13px;">
                </div>
                <p id="slb-import-settings-error" style="display:none;color:#dc2626;font-size:13px;margin:0 0 12px;"></p>
                <div style="display:flex;gap:10px;align-items:center;">
                    <button class="slb-save-btn" onclick="slbSettings.previewImportSettings(this)">Preview Changes</button>
                    <button class="button button-secondary" onclick="slbSettings.closeImportSettings()">Cancel</button>
                </div>
            </div>

            <!-- Step 2: Preview + Commit -->
            <div id="slb-import-settings-step-preview" style="display:none;">
                <div id="slb-import-settings-preview-body" style="max-height:320px;overflow-y:auto;margin-bottom:16px;"></div>
                <p id="slb-import-settings-preview-error" style="display:none;color:#dc2626;font-size:13px;margin:0 0 12px;"></p>
                <div style="display:flex;gap:10px;align-items:center;">
                    <button class="slb-save-btn" onclick="slbSettings.commitImportSettings(this)">Apply Import</button>
                    <button class="button button-secondary" onclick="slbSettings.openImportSettings()">← Back</button>
                </div>
            </div>

        </div>
    </div>
</div>
<div class="slb-modal-overlay" id="slb-sheets-help-modal">
    <div class="slb-modal" style="max-width:540px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">📊 Google Sheets Setup</span>
            <button class="slb-modal-close" onclick="slbSettings.closeSheetsHelp()">×</button>
        </div>
        <div class="slb-modal-body" id="slb-sheets-help-body"></div>
    </div>
</div>

<?php
// Enqueue WordPress Media Library scripts for this admin page
wp_enqueue_media();

wp_enqueue_script( 'cropperjs', DSKH_PLUGIN_URL . 'assets/cropper.min.js', [], '2.1.1', true );
?>
