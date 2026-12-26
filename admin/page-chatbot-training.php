<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
    wp_die( 'You do not have permission to access this page.' );
}

$sections      = DSKH_Training::get_sections();
$score_data    = DSKH_Training::score();
$nonce         = wp_create_nonce( 'dskh_training_nonce' );
$ajax_url      = admin_url( 'admin-ajax.php' );

$grade_colors  = [ 'A' => '#16a34a', 'B' => '#65a30d', 'C' => '#d97706', 'D' => '#ea580c', 'F' => '#dc2626' ];
$grade_color   = $grade_colors[ $score_data['grade'] ] ?? '#6b7280';

$status_labels = [ 'good' => '✓ Good', 'weak' => '⚠ Needs Work', 'incomplete' => '◑ Incomplete', 'empty' => '○ Empty' ];
$kb_only       = DSKH_Settings::get( 'kb_only_mode', '0' ) === '1';
$status_colors = [ 'good' => '#16a34a', 'weak' => '#d97706', 'incomplete' => '#2563eb', 'empty' => '#9ca3af' ];
wp_register_style( 'dskh-training-admin', false, [], DSKH_VERSION );
ob_start();
?>

/* ── Page Variables ──────────────────────────────────────────── */
#slb-training-page {
    --navy:       #1a3a5c;
    --gold:       #e8a020;
    --gold-light: #fef3dc;
    --green:      #16a34a;
    --amber:      #d97706;
    --red:        #dc2626;
    --blue:       #2563eb;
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
    max-width: 1100px;
}

/* ── Layout ──────────────────────────────────────────────────── */
.lf-training-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin: 0 0 28px;
    gap: 20px;
    flex-wrap: wrap;
}
.lf-training-title {
    font-family: Georgia, serif;
    font-size: 28px;
    color: var(--navy);
    margin: 0 0 4px;
    line-height: 1.2;
}
.lf-training-subtitle {
    color: var(--muted);
    font-size: 14px;
    margin: 0;
}

.lf-training-layout {
    display: grid;
    grid-template-columns: 1fr 340px;
    gap: 24px;
    align-items: start;
}
@media (max-width: 900px) {
    .lf-training-layout { grid-template-columns: 1fr; }
}

/* ── Sidebar ─────────────────────────────────────────────────── */
.slb-sidebar { display: flex; flex-direction: column; gap: 20px; position: sticky; top: 32px; }

/* ── Score Card ──────────────────────────────────────────────── */
.slb-score-card {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow-lg);
    overflow: hidden;
    border: 1px solid var(--border);
}
.slb-score-header {
    background: var(--navy);
    padding: 18px 20px 14px;
    color: #fff;
}
.slb-score-header h3 {
    font-family: Georgia, serif;
    font-size: 16px;
    margin: 0 0 12px;
    color: #fff;
    font-weight: 400;
    border: none;
    padding: 0;
}
.slb-score-gauge-wrap {
    display: flex;
    align-items: center;
    gap: 16px;
}
.slb-score-grade {
    font-family: Georgia, serif;
    font-size: 52px;
    line-height: 1;
    font-weight: 400;
}
.slb-score-meta { flex: 1; }
.slb-score-number {
    font-size: 28px;
    font-weight: 600;
    line-height: 1;
}
.slb-score-label { font-size: 12px; opacity: 0.75; margin-top: 3px; }

/* Score bar */
.slb-score-bar-wrap { margin-top: 14px; }
.slb-score-bar-track {
    background: rgba(255,255,255,0.2);
    border-radius: 6px;
    height: 8px;
    overflow: hidden;
}
.slb-score-bar-fill {
    height: 100%;
    border-radius: 6px;
    background: var(--gold);
    transition: width 0.8s cubic-bezier(0.34,1.56,0.64,1);
}

/* Section scores */
.slb-section-scores { padding: 16px 20px; }
.slb-section-score-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
}
.slb-section-score-row:last-child { border-bottom: none; }
.slb-section-score-icon { font-size: 14px; width: 20px; text-align: center; flex-shrink: 0; }
.slb-section-score-name { flex: 1; color: var(--text); font-weight: 500; }
.slb-section-score-bar {
    width: 60px;
    height: 5px;
    background: var(--border);
    border-radius: 3px;
    overflow: hidden;
}
.slb-section-score-bar-fill {
    height: 100%;
    border-radius: 3px;
    transition: width 0.6s ease;
}
.slb-section-score-pct {
    font-size: 11px;
    font-weight: 600;
    width: 30px;
    text-align: right;
    color: var(--muted);
}

/* Token counter */
.slb-token-meter {
    padding: 12px 20px;
    border-top: 1px solid var(--border);
    background: #f8fafc;
}
.slb-token-label { font-size: 11px; color: var(--muted); margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.05em; }
.slb-token-bar-track {
    background: var(--border);
    border-radius: 4px;
    height: 6px;
    overflow: hidden;
    margin-bottom: 4px;
}
.slb-token-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.5s ease;
}
.slb-token-count { font-size: 12px; color: var(--muted); }
.slb-token-warning { font-size: 11px; color: var(--amber); margin-top: 4px; }

/* ── Action Buttons Card ─────────────────────────────────────── */
.slb-action-card {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    padding: 18px 20px;
}
.slb-action-card h3 {
    font-family: Georgia, serif;
    font-size: 15px;
    color: var(--navy);
    margin: 0 0 14px;
    font-weight: 400;
    border: none;
    padding: 0;
}
.slb-action-btn {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 11px 14px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: var(--bg);
    color: var(--text);
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    margin-bottom: 8px;
    text-align: left;
    transition: background 0.15s, border-color 0.15s, transform 0.1s;
}
.slb-action-btn:last-child { margin-bottom: 0; }
.slb-action-btn:hover { background: #eef2f7; border-color: var(--navy); }
.slb-action-btn:active { transform: scale(0.98); }
.slb-action-btn.slb-btn-primary {
    background: var(--navy);
    color: #fff;
    border-color: var(--navy);
}
.slb-action-btn.slb-btn-primary:hover { background: #15304d; }
.slb-action-btn.slb-btn-gold {
    background: #fef3c7;
    border-color: #f59e0b;
    color: #92540a;
    border-width: 2px;
}
.slb-action-btn.slb-btn-gold:hover { background: #fde68a; border-color: #d97706; }
.slb-action-btn .slb-btn-icon { font-size: 16px; }
.slb-action-btn .slb-btn-text { flex: 1; }
.slb-action-btn .slb-btn-sub { font-size: 11px; opacity: 0.65; display: block; }
.slb-action-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* ── Main Panel — Accordion ──────────────────────────────────── */
.slb-accordion { display: flex; flex-direction: column; gap: 10px; }

.slb-card {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    border: 1px solid var(--border);
    overflow: hidden;
    transition: box-shadow 0.2s;
}
.slb-card.slb-card-open { box-shadow: var(--shadow-lg); }

.slb-card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    cursor: pointer;
    user-select: none;
    transition: background 0.15s;
}
.slb-card-header:hover { background: #f8fafc; }

.slb-card-icon { font-size: 20px; flex-shrink: 0; width: 28px; text-align: center; }
.slb-card-title-wrap { flex: 1; min-width: 0; }
.slb-card-title { font-weight: 600; font-size: 15px; color: var(--navy); display: block; }
.slb-card-desc { font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 380px; }

.slb-card-status {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 10px;
    border-radius: 20px;
    flex-shrink: 0;
    letter-spacing: 0.02em;
}

.slb-card-chevron {
    color: var(--muted);
    font-size: 11px;
    transition: transform 0.25s ease;
    flex-shrink: 0;
}
.slb-card-open .slb-card-chevron { transform: rotate(180deg); }

/* Card Body */
.slb-card-body {
    display: none;
    border-top: 1px solid var(--border);
    padding: 20px 20px 16px;
    background: #fdfdfe;
}
.slb-card-open .slb-card-body { display: block; }

.slb-field-label {
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--muted);
    margin-bottom: 8px;
    display: block;
}
.slb-field-hint {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 10px;
    line-height: 1.5;
}

.slb-textarea {
    width: 100%;
    min-height: 140px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13.5px;
    line-height: 1.6;
    color: var(--text);
    background: var(--surface);
    resize: vertical;
    box-sizing: border-box;
    transition: border-color 0.15s;
}
.slb-textarea:focus { outline: none; border-color: var(--navy); }

.slb-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 12px;
    gap: 10px;
}
.slb-word-count { font-size: 12px; color: var(--muted); }
.slb-save-btn {
    padding: 8px 20px;
    background: #1a3a5c;
    color: #fff;
    border: none;
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s, transform 0.1s;
}
.slb-save-btn:hover { background: #15304d; }
.slb-save-btn:active { transform: scale(0.97); }
.slb-save-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.slb-save-feedback {
    font-size: 12px;
    font-weight: 600;
    color: var(--green);
    opacity: 0;
    transition: opacity 0.3s;
}
.slb-save-feedback.slb-visible { opacity: 1; }
.slb-save-feedback.slb-error { color: var(--red); }

/* ── FAQ Manager ─────────────────────────────────────────────── */
#slb-faq-list { margin-bottom: 14px; }

.slb-faq-item {
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 14px;
    margin-bottom: 10px;
    background: var(--surface);
    position: relative;
    transition: box-shadow 0.15s;
}
.slb-faq-item:hover { box-shadow: 0 2px 8px rgba(26,58,92,0.08); }

.slb-faq-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
@media (max-width: 700px) { .slb-faq-row { grid-template-columns: 1fr; } }

.slb-faq-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.07em; color: var(--muted); margin-bottom: 5px; display: block; }
.slb-faq-input {
    width: 100%;
    padding: 8px 11px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    color: var(--text);
    background: #f8fafc;
    box-sizing: border-box;
    resize: none;
    min-height: 60px;
    line-height: 1.5;
    transition: border-color 0.15s;
}
.slb-faq-input:focus { outline: none; border-color: var(--navy); background: #fff; }

.slb-faq-remove {
    position: absolute;
    top: 10px;
    right: 10px;
    background: none;
    border: none;
    color: var(--muted);
    cursor: pointer;
    font-size: 16px;
    line-height: 1;
    padding: 2px 6px;
    border-radius: 4px;
    transition: color 0.15s, background 0.15s;
}
.slb-faq-remove:hover { color: var(--red); background: #fef2f2; }

.slb-faq-add-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 16px;
    background: var(--gold-light);
    border: 1px dashed var(--gold);
    border-radius: 8px;
    color: #92540a;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    width: 100%;
    justify-content: center;
    transition: background 0.15s;
    margin-bottom: 14px;
}
.slb-faq-add-btn:hover { background: #fde8b5; }

.slb-faq-count {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 12px;
}

/* ── Modal — Preview & Claude Review ────────────────────────── */
.slb-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,0.65);
    z-index: 999999;
    align-items: center;
    justify-content: center;
    padding: 24px;
}
.slb-modal-overlay.slb-modal-open { display: flex; }

.slb-modal {
    background: var(--surface);
    border-radius: var(--radius);
    box-shadow: var(--shadow-lg);
    max-width: 740px;
    width: 100%;
    max-height: 80vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
.slb-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border);
    background: var(--navy);
    color: #fff;
}
.slb-modal-title {
    font-family: Georgia, serif;
    font-size: 18px;
    font-weight: 400;
}
.slb-modal-close {
    background: none;
    border: none;
    color: rgba(255,255,255,0.7);
    font-size: 22px;
    cursor: pointer;
    padding: 0 4px;
    line-height: 1;
    transition: color 0.15s;
}
.slb-modal-close:hover { color: #fff; }
.slb-modal-body {
    flex: 1;
    overflow-y: auto;
    padding: 22px;
    background: #ffffff;
}
.slb-modal-body pre {
    white-space: pre-wrap;
    font-family: 'Courier New', monospace;
    font-size: 12.5px;
    line-height: 1.7;
    color: var(--text);
    background: #f8fafc;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 16px;
    margin: 0;
    overflow-x: auto;
}
.slb-modal-body .slb-review-content {
    font-size: 14px;
    line-height: 1.8;
    color: var(--text);
    white-space: pre-wrap;
}
.slb-modal-loading {
    text-align: center;
    padding: 40px;
    color: var(--muted);
    font-size: 14px;
}
.slb-modal-spinner {
    width: 36px;
    height: 36px;
    border: 3px solid var(--border);
    border-top-color: var(--navy);
    border-radius: 50%;
    animation: slb-spin 0.7s linear infinite;
    margin: 0 auto 14px;
}
@keyframes slb-spin { to { transform: rotate(360deg); } }

/* ── Notification Toast ──────────────────────────────────────── */
#slb-toast {
    position: fixed;
    bottom: 28px;
    left: 50%;
    transform: translateX(-50%) translateY(20px);
    background: var(--navy);
    color: #fff;
    padding: 10px 20px;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 500;
    box-shadow: var(--shadow-lg);
    opacity: 0;
    transition: opacity 0.25s, transform 0.25s;
    z-index: 200000;
    pointer-events: none;
    white-space: nowrap;
}
#slb-toast.slb-toast-show {
    opacity: 1;
    transform: translateX(-50%) translateY(0);
}
#slb-toast.slb-toast-error { background: var(--red); }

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
.slb-pro-tip a { display:block; margin-top:6px; color:#93c5fd; font-size:11px; pointer-events:auto; }
.slb-pro-badge:hover .slb-pro-tip,
.slb-pro-badge:focus .slb-pro-tip,
.slb-pro-badge:focus-within .slb-pro-tip { display: block; }
.slb-pro-note-row { padding: 6px 0; }

/* ── KB-only inactive sections ── */
.slb-kb-inactive { opacity: 0.45; }
.slb-kb-inactive .slb-card-header { background: #f1f5f9 !important; }
<?php wp_add_inline_style( 'dskh-training-admin', ob_get_clean() ); wp_print_styles( 'dskh-training-admin' ); ?>

<div id="slb-training-page">

    <?php
    // Setup wizard step 4 banner — shown while onboarding is in progress
    $_setup_step_tr = (int) get_option( 'dskh_setup_step', 0 );
    $_setup_done_tr = get_option( 'dskh_setup_complete', '0' ) === '1';
    if ( ! $_setup_done_tr && $_setup_step_tr === 4 ):
    ?>
    <div style="display:flex;align-items:center;gap:14px;padding:14px 18px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;margin-bottom:20px;font-size:13px;color:#1e40af;">
        <span style="font-size:20px;flex-shrink:0;">🧠</span>
        <div style="flex:1;">
            <strong>Setup step 4 of 6 — Teach it.</strong> Add your business knowledge and FAQs below. When you're done, return to Settings to go live.
        </div>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-hub&tab=onboarding' ) ); ?>" style="flex-shrink:0;white-space:nowrap;font-weight:700;color:#1e40af;text-decoration:none;padding:6px 12px;background:#dbeafe;border-radius:6px;">← Back to Setup</a>
    </div>
    <?php endif; ?>

    <?php if ( ! DSKH_Settings::ai_key_is_set() ): ?>
    <div style="display:flex;align-items:center;gap:12px;padding:12px 16px;background:#fef2f2;border:1px solid #fecaca;border-radius:10px;margin-bottom:20px;font-size:13px;color:#991b1b;">
        <span style="font-size:18px;flex-shrink:0;">🔑</span>
        <span>No AI provider key configured — the chatbot won't respond until you add one.</span>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-hub&tab=security' ) ); ?>" style="margin-left:auto;white-space:nowrap;font-weight:600;color:#dc2626;">Add Key →</a>
    </div>
    <?php endif; ?>

    <!-- Header -->
    <div class="lf-training-header">
        <div>
            <h1 class="lf-training-title">🤖 Chatbot Training</h1>
            <p class="lf-training-subtitle">Manage the knowledge base that powers your DeskHub.</p>
        </div>
    </div>

    <!-- Main Layout -->
    <div class="lf-training-layout">

        <!-- Left: Accordion sections -->
        <div>

            <div style="margin-bottom:12px;">
                <button type="button" id="slb-expand-all-btn" onclick="slbTraining.toggleAllCards(this)"
                    style="background:none;border:1px solid #e2e8f0;color:#64748b;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;font-family:'DM Sans',sans-serif;transition:border-color .15s,color .15s;"
                    onmouseover="this.style.borderColor='#1a3a5c';this.style.color='#1a3a5c'"
                    onmouseout="this.style.borderColor='#e2e8f0';this.style.color='#64748b'">Expand All</button>
            </div>

            <div class="slb-accordion">



                <!-- Add Section Button -->


                <!-- FAQ Card -->
                <?php
                    $faq_score  = $score_data['sections']['faqs'] ?? [];
                    $faq_status = $faq_score['status'] ?? 'empty';
                    $faq_color  = $status_colors[ $faq_status ] ?? '#9ca3af';
                    $faq_label  = $status_labels[ $faq_status ] ?? '○ Empty';
                ?>
                <div class="slb-card" data-key="faqs">
                    <div class="slb-card-header" onclick="slbTraining.toggleCard(this)">
                        <span class="slb-card-icon">❓</span>
                        <div class="slb-card-title-wrap">
                            <span class="slb-card-title">FAQ Manager</span>
                            <span class="slb-card-desc">Add question & answer pairs for common customer inquiries.</span>
                        </div>
                        <span class="slb-card-status" style="color:<?php echo esc_attr( $faq_color ); ?>;background:<?php echo esc_attr( $faq_color ); ?>18"><?php echo esc_html( $faq_label ); ?></span>
                        <span class="slb-card-chevron">▼</span>
                    </div>
                    <div class="slb-card-body">
                        <p class="slb-field-hint">Aim for <strong>20–30 entries</strong> based on your most common customer emails. Each Q&A pair is scored separately.</p>
                        <p class="slb-faq-count" id="slb-faq-count"><?php echo count( DSKH_Training::load_faqs() ); ?> FAQ entries</p>
                        <div id="slb-faq-list">
                            <?php foreach ( DSKH_Training::load_faqs() as $i => $faq ): ?>
                            <div class="slb-faq-item">
                                <button class="slb-faq-remove" onclick="slbTraining.removeFaq(this)" title="Remove">×</button>
                                <div class="slb-faq-row">
                                    <div>
                                        <label class="slb-faq-label">Q — Question</label>
                                        <textarea class="slb-faq-input slb-faq-q" rows="2" placeholder="e.g. What are your business hours?"><?php echo esc_textarea( $faq['q'] ); ?></textarea>
                                    </div>
                                    <div>
                                        <label class="slb-faq-label">A — Answer</label>
                                        <textarea class="slb-faq-input slb-faq-a" rows="2" placeholder="e.g. We're open Monday–Friday, 9am to 5pm."><?php echo esc_textarea( $faq['a'] ); ?></textarea>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="slb-faq-add-btn" onclick="slbTraining.addFaq()">＋ Add FAQ Entry</button>
                        <div class="slb-card-footer">
                            <div style="display:flex;gap:8px;align-items:center;">
                                <button type="button" onclick="slbTraining.openFaqImport()" style="background:none;border:1px solid #e2e8f0;color:#64748b;padding:6px 12px;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;" title="Import FAQs from CSV file">⬆️ Import CSV</button>
                                <button type="button" onclick="slbTraining.downloadFaqCsv(this)" style="background:none;border:1px solid #e2e8f0;color:#64748b;padding:6px 12px;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;" title="Download FAQs as CSV">⬇️ Export CSV</button>
                            </div>
                            <div style="display:flex;align-items:center;gap:12px;">
                                <span class="slb-save-feedback" data-key="faqs">✓ Saved</span>
                                <button class="slb-save-btn" onclick="slbTraining.saveFaqs(this)">Save All FAQs</button>
                            </div>
                        </div>
                        <?php if ( ! empty( $faq_score['tips'] ) ): ?>
                        <div style="margin-top:12px;padding:10px 13px;background:#fffbeb;border:1px solid #fde68a;border-radius:7px;">
                            <?php foreach ( $faq_score['tips'] as $tip ): ?>
                                <p style="margin:0 0 4px;font-size:12px;color:#92400e;">💡 <?php echo esc_html( $tip ); ?></p>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

            <!-- ── API Payload Card ─────────────────────────────────────── -->

            <!-- ── Live Site Content Card ───────────────────────────────── -->

            </div><!-- .slb-accordion -->
        </div>

        <!-- Right: Sidebar -->
        <div class="slb-sidebar">

            <!-- Score Card -->
            <div class="slb-score-card">
                <?php $b = DSKH_Pro_Features::badge( 'ai_kb_review', 'Pro — Advanced Training Tools: custom knowledge sections, drag-to-reorder, AI-powered KB review, and system prompt preview.' ); if ( $b ): ?>
                <div style="padding:12px 16px 0;"><?php echo wp_kses_post( $b ); ?></div>
                <?php endif; ?>
                <div class="slb-score-header">
                    <h3>Chatbot Readiness Score</h3>
                    <div class="slb-score-gauge-wrap">
                        <div class="slb-score-grade" id="slb-score-grade" style="color:<?php echo esc_attr( $grade_color ); ?>"><?php echo esc_html( $score_data['grade'] ); ?></div>
                        <div class="slb-score-meta">
                            <div class="slb-score-number" id="slb-score-number"><?php echo esc_html( $score_data['score'] ); ?></div>
                            <div class="slb-score-label">out of 100</div>
                        </div>
                    </div>
                    <div class="slb-score-bar-wrap">
                        <div class="slb-score-bar-track">
                            <div class="slb-score-bar-fill" id="slb-score-bar" style="width:<?php echo esc_attr( $score_data['score'] ); ?>%"></div>
                        </div>
                    </div>
                    <?php $ans = $score_data['answered']; ?>
                    <div id="slb-answered-rate" style="margin-top:12px;font-size:12px;opacity:0.9;">
                        <?php if ( $ans['total'] > 0 ) : ?>
                            Real chats, last <?php echo (int) $ans['days']; ?> days: <strong><?php echo (int) $ans['pct']; ?>% answered</strong> of <?php echo (int) $ans['total']; ?>
                        <?php else : ?>
                            Real chats, last <?php echo (int) $ans['days']; ?> days: none yet
                        <?php endif; ?>
                        &nbsp;·&nbsp; <a href="<?php echo esc_url( admin_url( 'admin.php?page=dskh-reporting' ) ); ?>" style="color:inherit;">see gaps</a>
                    </div>
                    <?php if ( ! empty( $score_data['live'] ) ) : ?>
                    <div style="margin-top:4px;font-size:11px;opacity:0.75;">Scored for training data + live site content</div>
                    <?php endif; ?>
                </div>

                <div class="slb-section-scores" id="slb-section-scores">
                    <?php foreach ( $score_data['sections'] as $key => $s ): ?>
                    <div class="slb-section-score-row" data-score-key="<?php echo esc_attr( $key ); ?>" onclick="slbTraining.jumpToSection('<?php echo esc_js( $key ); ?>')" title="Click to jump to this section" style="cursor:pointer;">
                        <span class="slb-section-score-icon"><?php echo esc_html( $s['icon'] ); ?></span>
                        <span class="slb-section-score-name"><?php echo esc_html( $s['label'] ); ?></span>
                        <div class="slb-section-score-bar">
                            <div class="slb-section-score-bar-fill" style="width:<?php echo esc_attr( $s['pct'] ); ?>%;background:<?php echo $s['pct'] >= 70 ? '#16a34a' : ( $s['pct'] >= 40 ? '#d97706' : '#dc2626' ); ?>"></div>
                        </div>
                        <span class="slb-section-score-pct"><?php echo esc_html( $s['pct'] ); ?>%</span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php
                    $token_est        = $score_data['token_estimate'];
                    $token_trim_active = ! empty( $score_data['token_trim_active'] );
                    $token_full_est   = $score_data['token_full_est'] ?? $token_est;
                    $token_target     = (int) ( $score_data['token_target'] ?? 4000 );
                    $token_pct        = min( round( ( $token_est / $token_target ) * 100 ), 100 );
                    $token_color      = $token_pct < 60 ? '#16a34a' : ( $token_pct < 90 ? '#d97706' : '#dc2626' );
                ?>
                <div class="slb-token-meter">
                    <div class="slb-token-label">Estimated Prompt Size</div>
                    <div class="slb-token-bar-track">
                        <div class="slb-token-bar-fill" id="slb-token-bar" style="width:<?php echo esc_attr( (int) $token_pct ); ?>%;background:<?php echo esc_attr( $token_color ); ?>"></div>
                    </div>
                    <?php if ( $token_trim_active ): ?>
                        <div class="slb-token-count" id="slb-token-count">
                            ~<?php echo number_format( $token_est ); ?> tokens (trimmed) &nbsp;·&nbsp;
                            <span style="color:#9ca3af;text-decoration:line-through">~<?php echo number_format( $token_full_est ); ?></span> full
                        </div>
                        <div style="font-size:11px;color:#16a34a;margin-top:3px;" id="slb-token-trim-note">✓ API Payload active — sending trimmed version</div>
                    <?php else: ?>
                        <div class="slb-token-count" id="slb-token-count">~<?php echo number_format( $token_est ); ?> tokens &nbsp;·&nbsp; <?php echo esc_html( number_format( $token_target ) ); ?> target max</div>
                    <?php endif; ?>
                    <?php if ( ! empty( $score_data['token_warning'] ) ): ?>
                        <div class="slb-token-warning" id="slb-token-warning">⚠ <?php echo esc_html( $score_data['token_warning'] ); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Actions Card -->
            <div class="slb-action-card">
                <h3>Tools</h3>
                <button class="slb-action-btn" onclick="slbTraining.refreshScore()">
                    <span class="slb-btn-icon">🔄</span>
                    <span class="slb-btn-text">
                        Refresh Score
                        <span class="slb-btn-sub">Recalculate readiness after saving</span>
                    </span>
                </button>
                <button class="slb-action-btn" onclick="slbTraining.exportTraining(this)">
                    <span class="slb-btn-icon">⬇️</span>
                    <span class="slb-btn-text">
                        Export Training Data
                        <span class="slb-btn-sub">Download a backup JSON file</span>
                    </span>
                </button>
                <button class="slb-action-btn" onclick="slbTraining.openImport()">
                    <span class="slb-btn-icon">⬆️</span>
                    <span class="slb-btn-text">
                        Import Training Data
                        <span class="slb-btn-sub">Restore from a backup file</span>
                    </span>
                </button>
            </div>

        </div><!-- .slb-sidebar -->
    </div><!-- .lf-training-layout -->
</div><!-- #slb-training-page -->


<!-- FAQ Bulk Import Modal -->
<div class="slb-modal-overlay" id="slb-faq-import-modal">
    <div class="slb-modal" style="max-width:520px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">⬆️ Import FAQs from CSV</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-faq-import-modal')">×</button>
        </div>
        <div class="slb-modal-body">
            <p style="font-size:13px;color:#64748b;margin:0 0 12px;">Two columns: <strong>Q-Question</strong> and <strong>A-Answer</strong>. One row per FAQ. Header row auto-detected and skipped.</p>

            <p style="font-size:13px;color:#64748b;margin:0 0 16px;">
                <a href="<?php echo esc_url( DSKH_PLUGIN_URL . 'assets/faq-import-template.csv' ); ?>" download style="color:#1a3a5c;font-weight:600;text-decoration:none;">⬇ Download CSV Template</a>
                — populate and upload.
            </p>

            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">CSV File <span style="color:#dc2626;">*</span></label>
                <input type="file" id="slb-faq-csv-file" accept=".csv,.txt" style="font-size:13px;">
            </div>

            <div style="margin-bottom:20px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:8px;">Import Mode</label>
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin-bottom:6px;cursor:pointer;">
                    <input type="radio" name="slb-faq-import-mode" value="append" checked> Add to existing FAQs
                </label>
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
                    <input type="radio" name="slb-faq-import-mode" value="replace"> Replace all existing FAQs
                </label>
            </div>

            <p id="slb-faq-import-error" style="display:none;color:#dc2626;font-size:13px;margin:0 0 12px;"></p>
            <p id="slb-faq-import-success" style="display:none;color:#16a34a;font-size:13px;margin:0 0 12px;"></p>

            <div style="display:flex;gap:10px;align-items:center;">
                <button class="slb-save-btn" onclick="slbTraining.submitFaqImport(this)">Import FAQs</button>
                <button class="button button-secondary" onclick="slbTraining.closeModal('slb-faq-import-modal')">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Section Modal -->
<div class="slb-modal-overlay" id="slb-edit-section-modal">
    <div class="slb-modal" style="max-width:500px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">✏️ Edit Section</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-edit-section-modal')">×</button>
        </div>
        <div class="slb-modal-body">
            <input type="hidden" id="slb-edit-section-key">

            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Section Name <span style="color:#dc2626;">*</span></label>
                <input type="text" id="slb-edit-section-label" class="slb-textarea" style="min-height:unset;padding:9px 12px;" placeholder="e.g. Services, Menu, Opening Hours…">
            </div>

            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Icon (Emoji)</label>
                <input type="text" id="slb-edit-section-icon" class="slb-textarea" style="min-height:unset;padding:9px 12px;width:80px;" placeholder="📄" maxlength="8">
                <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">Paste or type an emoji. Examples: 📋 🛒 💬 🏷️ ⭐ 📞</p>
            </div>

            <div style="margin-bottom:20px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Description <span style="font-weight:400;text-transform:none;">(optional)</span></label>
                <input type="text" id="slb-edit-section-desc" class="slb-textarea" style="min-height:unset;padding:9px 12px;" placeholder="e.g. Our core services and what's included">
            </div>

            <p id="slb-edit-section-error" style="display:none;color:#dc2626;font-size:13px;margin:0 0 12px;"></p>

            <div style="display:flex;gap:10px;align-items:center;">
                <button class="slb-save-btn" onclick="slbTraining.submitEditSection(this)">Save Changes</button>
                <button class="button button-secondary" onclick="slbTraining.closeModal('slb-edit-section-modal')">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Add Section Modal -->
<div class="slb-modal-overlay" id="slb-add-section-modal">
    <div class="slb-modal" style="max-width:500px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">➕ Add Knowledge Section</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-add-section-modal')">×</button>
        </div>
        <div class="slb-modal-body">
            <p style="font-size:13px;color:#64748b;margin:0 0 20px;">Create a new section in your knowledge base. Give it a clear name and your chatbot will use the content to answer relevant customer questions.</p>

            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Section Name <span style="color:#dc2626;">*</span></label>
                <input type="text" id="slb-add-section-label" class="slb-textarea" style="min-height:unset;padding:9px 12px;"
                       placeholder="e.g. Services, Menu, Opening Hours, Team, Guarantees…">
                <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">Choose something descriptive — this becomes the section header in the training view.</p>
            </div>

            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Icon (Emoji)</label>
                <input type="text" id="slb-add-section-icon" class="slb-textarea" style="min-height:unset;padding:9px 12px;width:80px;"
                       placeholder="📄" maxlength="8">
                <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">Paste or type an emoji to use as this section's icon. Examples: 📋 🛒 💬 🏷️ ⭐ 📞</p>
            </div>

            <div style="margin-bottom:20px;">
                <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:6px;">Description <span style="font-weight:400;text-transform:none;">(optional)</span></label>
                <input type="text" id="slb-add-section-desc" class="slb-textarea" style="min-height:unset;padding:9px 12px;"
                       placeholder="e.g. Our core services and what's included">
            </div>

            <p id="slb-add-section-error" style="display:none;color:#dc2626;font-size:13px;margin:0 0 12px;"></p>

            <div style="display:flex;gap:10px;align-items:center;">
                <button class="slb-save-btn" onclick="slbTraining.submitAddSection(this)">Save Section</button>
                <button class="button button-secondary" onclick="slbTraining.closeModal('slb-add-section-modal')">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Preview Modal -->
<div class="slb-modal-overlay" id="slb-preview-modal">
    <div class="slb-modal">
        <div class="slb-modal-header">
            <span class="slb-modal-title">Full System Prompt Preview</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-preview-modal')">×</button>
        </div>
        <div class="slb-modal-body" id="slb-preview-content">
            <div class="slb-modal-loading"><div class="slb-modal-spinner"></div>Loading prompt…</div>
        </div>
    </div>
</div>

<!-- Claude Review Modal -->
<div class="slb-modal-overlay" id="slb-review-modal">
    <div class="slb-modal">
        <div class="slb-modal-header">
            <span class="slb-modal-title">✨ AI Knowledge Base Review</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-review-modal')">×</button>
        </div>
        <div class="slb-modal-body" id="slb-review-content">
            <div class="slb-modal-loading"><div class="slb-modal-spinner"></div>Sending to the AI for review…<br><small style="color:#94a3b8;margin-top:8px;display:block">This may take 10–15 seconds</small></div>
        </div>
    </div>
</div>

<!-- Import Training Data Modal -->
<div class="slb-modal-overlay" id="slb-import-modal">
    <div class="slb-modal" style="max-width:560px;">
        <div class="slb-modal-header">
            <span class="slb-modal-title">⬆️ Import Training Data</span>
            <button class="slb-modal-close" onclick="slbTraining.closeModal('slb-import-modal')">×</button>
        </div>
        <div class="slb-modal-body" id="slb-import-body">

            <!-- Step 1: File picker -->
            <div id="slb-import-step-1">
                <p style="font-size:13px;color:#64748b;margin:0 0 16px;">
                    Select a previously exported <code>.json</code> training file.
                    A preview of what will change is shown before anything is written.
                </p>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <input type="file" id="slb-import-file" accept=".json"
                           style="font-size:13px;flex:1;min-width:0;" />
                    <button class="slb-save-btn" id="slb-import-preview-btn"
                            onclick="slbTraining.previewImport(this)"
                            style="white-space:nowrap;">
                        Preview Import
                    </button>
                </div>
                <p id="slb-import-step1-error"
                   style="display:none;color:#dc2626;font-size:13px;margin:10px 0 0;"></p>
            </div>

            <!-- Step 2: Preview before commit -->
            <div id="slb-import-step-2" style="display:none;">
                <div id="slb-import-meta"
                     style="font-size:12px;color:#94a3b8;margin-bottom:14px;"></div>

                <table id="slb-import-preview-table"
                       style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
                    <thead>
                        <tr style="background:#f8fafc;">
                            <th style="text-align:left;padding:7px 10px;border-bottom:1px solid #e2e8f0;font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Item</th>
                            <th style="text-align:left;padding:7px 10px;border-bottom:1px solid #e2e8f0;font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;width:90px;">Action</th>
                            <th style="text-align:left;padding:7px 10px;border-bottom:1px solid #e2e8f0;font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Detail</th>
                        </tr>
                    </thead>
                    <tbody id="slb-import-preview-rows"></tbody>
                </table>

                <p style="font-size:12px;color:#94a3b8;margin:0 0 14px;">
                    Items marked as <em>no change</em> or <em>skipped</em> will not be touched.
                </p>

                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <button class="slb-save-btn" id="slb-import-commit-btn"
                            onclick="slbTraining.commitImport(this)">
                        Confirm &amp; Import
                    </button>
                    <button class="button button-secondary"
                            onclick="slbTraining.resetImport()">
                        Cancel
                    </button>
                    <span id="slb-import-commit-error"
                          style="display:none;color:#dc2626;font-size:13px;"></span>
                </div>
            </div>

            <!-- Step 3: Result -->
            <div id="slb-import-step-3" style="display:none;">
                <div id="slb-import-result-msg"
                     style="font-size:14px;margin-bottom:14px;"></div>
                <button class="button button-secondary"
                        onclick="slbTraining.closeModal('slb-import-modal');window.location.reload();">
                    Close &amp; Reload Page
                </button>
            </div>

        </div>
    </div>
</div>

<!-- Toast Notification -->
<div id="slb-toast"></div>

<?php wp_register_script( 'dskh-training-admin-js', false, [], DSKH_VERSION, false ); ob_start(); ?>
const slbTraining = (function() {
    'use strict';

    const AJAX_URL = <?php echo wp_json_encode( $ajax_url ); ?>;
    const NONCE    = <?php echo wp_json_encode( $nonce ); ?>;

    // ── Accordion ─────────────────────────────────────────────
    function toggleCard(header) {
        const card = header.closest('.slb-card');
        card.classList.toggle('slb-card-open');
    }

    function jumpToSection(key) {
        const card = key === 'live' ? document.getElementById('slb-live-card') : document.querySelector('.slb-card[data-key="' + key + '"]');
        if (!card) return;
        card.classList.add('slb-card-open');
        setTimeout(function() { card.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
    }

    // ── Word Count ────────────────────────────────────────────
    function updateWordCount(textarea) {
        const key   = textarea.dataset.key;
        const words = textarea.value.trim() ? textarea.value.trim().split(/\s+/).length : 0;
        const el    = document.querySelector('.slb-word-count[data-key="' + key + '"]');
        if (el) el.textContent = words + ' words';
    }

    // ── Save Section ──────────────────────────────────────────
    function saveSection(key, btn) {
        const textarea = document.querySelector('.slb-section-textarea[data-key="' + key + '"]');
        const feedback = document.querySelector('.slb-save-feedback[data-key="' + key + '"]');
        if (!textarea) return;

        btn.disabled    = true;
        btn.textContent = 'Saving…';

        const fd = new FormData();
        fd.append('action',      'dskh_save_section');
        fd.append('nonce',       NONCE);
        fd.append('section_key', key);
        fd.append('content',     textarea.value);

        fetch(AJAX_URL, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(r => r.json())
            .then(data => {
                btn.disabled    = false;
                btn.textContent = 'Save Section';
                if (data.success) {
                    showFeedback(feedback, '✓ Saved', false);
                    toast('Section saved successfully');
                } else {
                    showFeedback(feedback, '✗ Error', true);
                    toast('Save failed — try again', true);
                }
            })
            .catch(() => {
                btn.disabled    = false;
                btn.textContent = 'Save Section';
                showFeedback(feedback, '✗ Error', true);
                toast('Connection error', true);
            });
    }

    // ── FAQ Manager ───────────────────────────────────────────
    function addFaq() {
        const list = document.getElementById('slb-faq-list');
        const item = document.createElement('div');
        item.className = 'slb-faq-item';
        item.innerHTML = `
            <button class="slb-faq-remove" onclick="slbTraining.removeFaq(this)" title="Remove">×</button>
            <div class="slb-faq-row">
                <div>
                    <label class="slb-faq-label">Q — Question</label>
                    <textarea class="slb-faq-input slb-faq-q" rows="2" placeholder="e.g. What are your business hours?"></textarea>
                </div>
                <div>
                    <label class="slb-faq-label">A — Answer</label>
                    <textarea class="slb-faq-input slb-faq-a" rows="2" placeholder="e.g. We're open Monday–Friday, 9am to 5pm."></textarea>
                </div>
            </div>`;
        list.appendChild(item);
        updateFaqCount();
        item.querySelector('.slb-faq-q').focus();
    }

    function removeFaq(btn) {
        btn.closest('.slb-faq-item').remove();
        updateFaqCount();
    }

    function updateFaqCount() {
        const count = document.querySelectorAll('.slb-faq-item').length;
        const el = document.getElementById('slb-faq-count');
        if (el) el.textContent = count + ' FAQ ' + (count === 1 ? 'entry' : 'entries');
    }

    function collectFaqs() {
        const items = document.querySelectorAll('.slb-faq-item');
        const faqs = [];
        items.forEach(item => {
            const q = item.querySelector('.slb-faq-q').value.trim();
            const a = item.querySelector('.slb-faq-a').value.trim();
            if (q || a) faqs.push({ q, a });
        });
        return faqs;
    }

    function saveFaqs(btn) {
        const feedback = document.querySelector('.slb-save-feedback[data-key="faqs"]');
        btn.disabled    = true;
        btn.textContent = 'Saving…';

        const fd = new FormData();
        fd.append('action', 'dskh_save_faqs');
        fd.append('nonce',  NONCE);
        fd.append('faqs',   JSON.stringify(collectFaqs()));

        fetch(AJAX_URL, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(r => r.json())
            .then(data => {
                btn.disabled    = false;
                btn.textContent = 'Save All FAQs';
                if (data.success) {
                    showFeedback(feedback, '✓ Saved', false);
                    toast('FAQs saved successfully');
                } else {
                    showFeedback(feedback, '✗ Error', true);
                    toast('Save failed — try again', true);
                }
            })
            .catch(() => {
                btn.disabled    = false;
                btn.textContent = 'Save All FAQs';
                toast('Connection error', true);
            });
    }

    // ── Score Refresh ─────────────────────────────────────────
    function refreshScore() {
        const gradeColors = { A: '#16a34a', B: '#65a30d', C: '#d97706', D: '#ea580c', F: '#dc2626' };

        const fd = new FormData();
        fd.append('action', 'dskh_get_score');
        fd.append('nonce',  NONCE);

        fetch(AJAX_URL, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                const s = data.data;

                // Overall score, bar, grade
                const numEl   = document.getElementById('slb-score-number');
                const barEl   = document.getElementById('slb-score-bar');
                const gradeEl = document.getElementById('slb-score-grade');
                if (numEl)   numEl.textContent   = s.score;
                const ansEl = document.getElementById('slb-answered-rate');
                if (ansEl && s.answered) {
                    const strong = ansEl.querySelector('strong');
                    if (strong && s.answered.total) strong.textContent = s.answered.pct + '% answered';
                }
                if (barEl)   barEl.style.width   = s.score + '%';
                if (gradeEl) {
                    gradeEl.textContent = s.grade;
                    gradeEl.style.color = gradeColors[s.grade] || '#6b7280';
                }

                // Per-section bars
                if (s.sections) {
                    Object.entries(s.sections).forEach(([key, sec]) => {
                        const row = document.querySelector('.slb-section-score-row[data-score-key="' + key + '"]');
                        if (!row) return;
                        const fill = row.querySelector('.slb-section-score-bar-fill');
                        const pct  = row.querySelector('.slb-section-score-pct');
                        const p    = sec.pct || 0;
                        const color = p >= 70 ? '#16a34a' : (p >= 40 ? '#d97706' : '#dc2626');
                        if (fill) { fill.style.width = p + '%'; fill.style.background = color; }
                        if (pct)  pct.textContent = p + '%';
                    });
                }

                // Token meter
                const tokenEst    = s.token_estimate || 0;
                const tokenActive = !! s.token_trim_active;
                const tokenFullEst = s.token_full_est || tokenEst;
                const tokenTarget = s.token_target || 4000;
                const tokenPct    = Math.min(Math.round((tokenEst / tokenTarget) * 100), 100);
                const tokenColor  = tokenPct < 60 ? '#16a34a' : (tokenPct < 90 ? '#d97706' : '#dc2626');
                const tokenBar    = document.getElementById('slb-token-bar');
                const tokenCount  = document.getElementById('slb-token-count');
                const tokenWarn   = document.getElementById('slb-token-warning');
                const tokenNote   = document.getElementById('slb-token-trim-note');
                if (tokenBar) { tokenBar.style.width = tokenPct + '%'; tokenBar.style.background = tokenColor; }
                if (tokenCount) {
                    if (tokenActive) {
                        tokenCount.innerHTML = '~' + tokenEst.toLocaleString() + ' tokens (trimmed) &nbsp;·&nbsp; <span style="color:#9ca3af;text-decoration:line-through">~' + tokenFullEst.toLocaleString() + '</span> full';
                    } else {
                        tokenCount.textContent = '~' + tokenEst.toLocaleString() + ' tokens · ' + tokenTarget.toLocaleString() + ' target max';
                    }
                }
                if (tokenNote) tokenNote.style.display = tokenActive ? 'block' : 'none';
                if (tokenWarn) tokenWarn.textContent = s.token_warning ? '⚠ ' + s.token_warning : '';

                toast('Score updated: ' + s.score + '/100 (Grade ' + s.grade + ')');
            })
            .catch(() => toast('Could not refresh score', true));
    }


    // ── Modal Helpers ─────────────────────────────────────────
    function openModal(id) {
        document.getElementById(id).classList.add('slb-modal-open');
    }
    function closeModal(id) {
        document.getElementById(id).classList.remove('slb-modal-open');
    }

    // Close modal on overlay click
    document.querySelectorAll('.slb-modal-overlay').forEach(overlay => {
        overlay.addEventListener('click', e => {
            if (e.target === overlay) overlay.classList.remove('slb-modal-open');
        });
    });

    // ── Toast ─────────────────────────────────────────────────
    function toast(msg, isError) {
        const el = document.getElementById('slb-toast');
        el.textContent = msg;
        el.className   = 'slb-toast-show' + (isError ? ' slb-toast-error' : '');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => { el.className = ''; }, 3000);
    }

    // ── Save Feedback ─────────────────────────────────────────
    function showFeedback(el, msg, isError) {
        if (!el) return;
        el.textContent = msg;
        el.className   = 'slb-save-feedback slb-visible' + (isError ? ' slb-error' : '');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => { el.classList.remove('slb-visible'); }, 3000);
    }

    // ── Expand / Collapse All ─────────────────────────────────
    function toggleAllCards(btn) {
        const cards  = document.querySelectorAll('.slb-accordion .slb-card');
        const expand = btn.textContent.trim() === 'Expand All';
        cards.forEach(c => c.classList.toggle('slb-card-open', expand));
        btn.textContent = expand ? 'Collapse All' : 'Expand All';
    }

    // ── Init word counts ──────────────────────────────────────
    document.querySelectorAll('.slb-section-textarea').forEach(ta => updateWordCount(ta));

    function parseMarkdown(text) {
        return text
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/^## (.+)$/gm, '<h3 style="font-family:\'DM Serif Display\',serif;color:var(--navy);margin:18px 0 6px;font-size:16px;font-weight:400">$1</h3>')
            .replace(/^### (.+)$/gm, '<h4 style="color:var(--navy);margin:14px 0 4px;font-size:14px;font-weight:600">$1</h4>')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/^- (.+)$/gm, '<li style="margin:4px 0;padding-left:4px">$1</li>')
            .replace(/^(\d+)\. (.+)$/gm, '<li style="margin:6px 0;padding-left:4px"><span style="font-weight:600;color:var(--navy)">$1.</span> $2</li>')
            .replace(/(<li[^>]*>.*?<\/li>\n?)+/gs, '<ul style="margin:8px 0;padding-left:16px;list-style:none">$&</ul>')
            .replace(/^---$/gm, '<hr style="border:none;border-top:1px solid var(--border);margin:14px 0">')
            .replace(/\n\n/g, '<br><br>');
    }

    // ── API Trim ──────────────────────────────────────────────


    // ── Export Training Data ───────────────────────────────────
    function exportTraining(btn) {
        btn.disabled = true;
        const orig   = btn.querySelector('.slb-btn-sub').textContent;
        btn.querySelector('.slb-btn-sub').textContent = 'Preparing download…';

        // Use a hidden form POST so the browser handles the file download
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = AJAX_URL;
        form.style.display = 'none';

        [
            ['action', 'dskh_export_training'],
            ['nonce',  NONCE],
        ].forEach(([name, value]) => {
            const input = document.createElement('input');
            input.name  = name;
            input.value = value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        // Re-enable button after a short delay (download is handled by browser)
        setTimeout(() => {
            btn.disabled = false;
            btn.querySelector('.slb-btn-sub').textContent = orig;
        }, 2000);
    }

    // ── Import Training Data ──────────────────────────────────
    function openImport() {
        resetImport();
        document.getElementById('slb-import-modal').classList.add('slb-modal-open');
    }

    function resetImport() {
        document.getElementById('slb-import-step-1').style.display = '';
        document.getElementById('slb-import-step-2').style.display = 'none';
        document.getElementById('slb-import-step-3').style.display = 'none';
        document.getElementById('slb-import-step1-error').style.display = 'none';
        document.getElementById('slb-import-step1-error').textContent = '';
        document.getElementById('slb-import-file').value = '';
    }

    async function previewImport(btn) {
        const fileInput = document.getElementById('slb-import-file');
        const errEl     = document.getElementById('slb-import-step1-error');
        errEl.style.display = 'none';

        if (!fileInput.files || !fileInput.files[0]) {
            errEl.textContent   = 'Please select a JSON file first.';
            errEl.style.display = 'block';
            return;
        }

        btn.disabled    = true;
        btn.textContent = 'Parsing…';

        const fd = new FormData();
        fd.append('action',      'dskh_import_preview');
        fd.append('nonce',       NONCE);
        fd.append('import_file', fileInput.files[0]);

        try {
            const resp = await fetch(AJAX_URL, { method: 'POST', body: fd });
            const json = await resp.json();

            btn.disabled    = false;
            btn.textContent = 'Preview Import';

            if (!json.success) {
                errEl.textContent   = json.data?.message ?? 'Parse failed.';
                errEl.style.display = 'block';
                return;
            }

            renderImportPreview(json.data);
            document.getElementById('slb-import-step-1').style.display = 'none';
            document.getElementById('slb-import-step-2').style.display = '';

        } catch(e) {
            btn.disabled    = false;
            btn.textContent = 'Preview Import';
            errEl.textContent   = 'Upload failed: ' + e.message;
            errEl.style.display = 'block';
        }
    }

    function renderImportPreview(p) {
        // Meta info
        const meta = document.getElementById('slb-import-meta');
        meta.textContent = 'Exported from: ' + (p.site_url || '—')
                         + '  ·  Date: ' + (p.exported_at || '—')
                         + '  ·  v' + (p.version || '—');

        const tbody  = document.getElementById('slb-import-preview-rows');
        let   rows   = '';

        const actionBadge = (action) => {
            if (action === 'add')     return '<span style="color:#166534;background:#dcfce7;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;">Add</span>';
            if (action === 'replace') return '<span style="color:#92400e;background:#fef3c7;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;">Replace</span>';
            return '';
        };

        (p.changes || []).forEach(c => {
            rows += `<tr>
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;font-weight:500;">${escHtml(c.label)}</td>
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;">${actionBadge(c.action)}</td>
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;color:#64748b;font-size:12px;">${escHtml(c.detail)}</td>
            </tr>`;
        });

        (p.no_change || []).forEach(c => {
            rows += `<tr style="opacity:0.45;">
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;">${escHtml(c.label)}</td>
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;font-size:11px;color:#94a3b8;">—</td>
                <td style="padding:7px 10px;border-bottom:1px solid #f1f5f9;font-size:12px;color:#94a3b8;">${escHtml(c.reason)}</td>
            </tr>`;
        });

        if (!rows) {
            rows = '<tr><td colspan="3" style="padding:14px 10px;color:#94a3b8;font-size:13px;">No changes detected — file matches current content.</td></tr>';
        }

        tbody.innerHTML = rows;
    }

    async function commitImport(btn) {
        const errEl = document.getElementById('slb-import-commit-error');
        errEl.style.display = 'none';

        if (!confirm('Confirm import? This will overwrite the sections shown above. This cannot be undone — make sure you have a current export first.')) {
            return;
        }

        btn.disabled    = true;
        btn.textContent = 'Importing…';

        const fd = new FormData();
        fd.append('action', 'dskh_import_commit');
        fd.append('nonce',  NONCE);

        try {
            const resp = await fetch(AJAX_URL, { method: 'POST', body: fd });
            const json = await resp.json();

            btn.disabled    = false;
            btn.textContent = 'Confirm & Import';

            if (!json.success) {
                errEl.textContent   = json.data?.message ?? 'Import failed.';
                errEl.style.display = 'block';
                return;
            }

            const c    = json.data?.counts ?? {};
            const msg  = document.getElementById('slb-import-result-msg');
            msg.innerHTML = '<span style="color:#166534;font-weight:600;">✅ Import complete.</span>'
                          + '<br><span style="font-size:13px;color:#475569;margin-top:6px;display:block;">'
                          + (c.sections_written ?? 0) + ' section' + (c.sections_written !== 1 ? 's' : '') + ' written, '
                          + (c.sections_skipped ?? 0) + ' skipped, '
                          + (c.faqs_written ?? 0) + ' FAQ entr' + (c.faqs_written !== 1 ? 'ies' : 'y') + ' imported'
                          + (c.trim_written ? ', API payload restored.' : '.')
                          + '</span>';

            document.getElementById('slb-import-step-2').style.display = 'none';
            document.getElementById('slb-import-step-3').style.display = '';

        } catch(e) {
            btn.disabled    = false;
            btn.textContent = 'Confirm & Import';
            errEl.textContent   = 'Request failed: ' + e.message;
            errEl.style.display = 'block';
        }
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }


    // ── FAQ CSV Export ────────────────────────────────────────────────────
    function downloadFaqCsv(btn) {
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Preparing…';

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = AJAX_URL;
        form.style.display = 'none';

        [
            ['action', 'dskh_export_faqs_csv'],
            ['nonce',  NONCE],
        ].forEach(([name, value]) => {
            const input = document.createElement('input');
            input.name  = name;
            input.value = value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        setTimeout(() => { btn.disabled = false; btn.textContent = orig; }, 2000);
    }

    // ── FAQ Bulk Import ───────────────────────────────────────────────────
    function openFaqImport() {
        document.getElementById('slb-faq-csv-file').value = '';
        document.getElementById('slb-faq-import-error').style.display   = 'none';
        document.getElementById('slb-faq-import-success').style.display = 'none';
        document.querySelector('input[name="slb-faq-import-mode"][value="append"]').checked = true;
        openModal('slb-faq-import-modal');
    }

    async function submitFaqImport(btn) {
        const fileEl  = document.getElementById('slb-faq-csv-file');
        const errEl   = document.getElementById('slb-faq-import-error');
        const sucEl   = document.getElementById('slb-faq-import-success');
        const mode    = document.querySelector('input[name="slb-faq-import-mode"]:checked')?.value || 'append';

        errEl.style.display = 'none';
        sucEl.style.display = 'none';

        if (!fileEl.files || !fileEl.files[0]) {
            errEl.textContent = 'Please select a CSV file.';
            errEl.style.display = 'block';
            return;
        }

        btn.disabled = true; btn.textContent = 'Importing…';

        const fd = new FormData();
        fd.append('action',      'dskh_bulk_import_faqs');
        fd.append('nonce',       NONCE);
        fd.append('faq_csv',     fileEl.files[0]);
        fd.append('import_mode', mode);

        try {
            const resp = await fetch(AJAX_URL, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.success) {
                sucEl.textContent   = json.data?.message ?? 'Import complete.';
                sucEl.style.display = 'block';
                fileEl.value = '';
                if (json.data?.score) refreshScore();
                // Update FAQ count
                const countEl = document.getElementById('slb-faq-count');
                if (countEl && json.data?.count !== undefined) {
                    const existing = parseInt(countEl.textContent) || 0;
                    const added    = json.data.count;
                    countEl.textContent = (mode === 'replace' ? added : existing + added) + ' FAQ entries';
                }
                btn.disabled = false; btn.textContent = 'Import FAQs';
            } else {
                errEl.textContent   = json.data?.message ?? 'Import failed.';
                errEl.style.display = 'block';
                btn.disabled = false; btn.textContent = 'Import FAQs';
            }
        } catch(e) {
            errEl.textContent   = 'Connection error: ' + e.message;
            errEl.style.display = 'block';
            btn.disabled = false; btn.textContent = 'Import FAQs';
        }
    }


    // ── Add Section ───────────────────────────────────────────────────────

    return {
        toggleCard, jumpToSection, updateWordCount, saveSection, addFaq, removeFaq, saveFaqs, refreshScore, toggleAllCards,
        closeModal, parseMarkdown, exportTraining, openImport, previewImport, commitImport, resetImport,
        openFaqImport, submitFaqImport, downloadFaqCsv,
    };

})();

// ── prefill_faq — deep-link from unanswered-chat email ────────────────────
(function() {
    var q = new URLSearchParams(window.location.search).get('prefill_faq');
    if (!q) return;

    var faqCard = document.querySelector('.slb-card[data-key="faqs"]');
    if (faqCard) faqCard.classList.add('slb-card-open');

    slbTraining.addFaq();
    var items = document.querySelectorAll('.slb-faq-item');
    var last  = items[items.length - 1];
    if (last) {
        var qInput = last.querySelector('.slb-faq-q');
        if (qInput) qInput.value = q;
        var aInput = last.querySelector('.slb-faq-a');
        if (aInput) {
            aInput.focus();
            setTimeout(function() { last.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 100);
        }
    }

    var notice = document.createElement('div');
    notice.style.cssText = 'padding:10px 14px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;font-size:12px;color:#92400e;margin-bottom:12px;';
    notice.textContent = 'Question pre-filled from your report. Add an answer below, then click Save All FAQs.';
    var list = document.getElementById('slb-faq-list');
    if (list) list.before(notice);
})();
<?php wp_add_inline_script( 'dskh-training-admin-js', ob_get_clean() ); wp_print_scripts( 'dskh-training-admin-js' ); ?>
