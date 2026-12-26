<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( DSKH_Settings::get_admin_capability() ) ) {
    wp_die( 'You do not have permission to access this page.' );
}

$settings_url   = admin_url( 'admin.php?page=dskh-hub' );
$training_url   = admin_url( 'admin.php?page=dskh-training' );
$security_url   = admin_url( 'admin.php?page=dskh-hub&tab=security' );
$channels_url   = admin_url( 'admin.php?page=dskh-hub&tab=channels' );
$waitlist_nonce      = wp_create_nonce( 'dskh_waitlist_nonce' );
$contact_nonce       = wp_create_nonce( 'dskh_contact_nonce' );
$contact_user_email  = sanitize_email( wp_get_current_user()->user_email );

// Bug report settings snapshot
$_snap_settings = json_decode( get_option( 'dskh_settings', '{}' ), true ) ?: [];
$_snap_faqs     = json_decode( get_option( 'dskh_faqs',     '[]' ), true );
$_snap_sections = json_decode( get_option( 'dskh_sections', '[]' ), true );
$_snapshot_text = implode( "\n", [
    '',
    '',
    '--- Settings Snapshot ---',
    'Plugin version : ' . DSKH_VERSION,
    'WordPress      : ' . get_bloginfo( 'version' ),
    'PHP            : ' . PHP_VERSION,
    'Theme          : ' . wp_get_theme()->get( 'Name' ),
    'Widget enabled : ' . ( ! empty( $_snap_settings['widget_enabled'] ) ? 'Yes' : 'No' ),
    'Mode           : ' . ( ! empty( $_snap_settings['kb_only_mode'] ) ? 'FAQ/KB only' : 'AI-powered' ),
    'AI model       : ' . ( $_snap_settings['model'] ?? 'auto' ),
    'AI provider    : ' . DSKH_AI::info()['label'],
    'API key set    : ' . ( DSKH_Settings::ai_key_is_set() ? 'Yes' : 'No' ),
    'FAQ count      : ' . ( is_array( $_snap_faqs ) ? count( $_snap_faqs ) : 0 ),
    'KB sections    : ' . ( is_array( $_snap_sections ) ? count( $_snap_sections ) : 0 ),
    '-------------------------',
] );
?>
<?php wp_register_style( 'slb-deskhub-faq-admin', false, [], DSKH_VERSION ); ob_start(); ?>
@import url('https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;600&display=swap');
#slb-faq-page {
    --navy: #1a3a5c; --gold: #e8a020; --green: #16a34a; --red: #dc2626;
    --border: #e2e8f0; --text: #1e293b; --muted: #64748b; --radius: 12px;
    font-family: 'DM Sans', sans-serif; color: var(--text); max-width: 860px;
}
.slb-faq-title  { font-family: 'DM Serif Display', serif; font-size: 28px; color: var(--navy); margin: 0 0 4px; }
.slb-faq-sub    { color: var(--muted); font-size: 14px; margin: 0 0 24px; }

/* ── Top-level collapsible sections ── */
.slb-top { background: #fff; border: 1px solid var(--border); border-radius: var(--radius); margin-bottom: 16px; overflow: hidden; }
.slb-top > summary {
    list-style: none; padding: 16px 20px; font-size: 15px; font-weight: 700; color: var(--navy);
    cursor: pointer; display: flex; align-items: center; gap: 10px; background: #f8fafc;
    border-bottom: 1px solid transparent; user-select: none;
}
.slb-top > summary::-webkit-details-marker { display: none; }
.slb-top[open] > summary { border-bottom-color: var(--border); }
.slb-top > summary::after { content: '▼'; font-size: 10px; color: var(--muted); margin-left: auto; transition: transform .2s; }
.slb-top[open] > summary::after { transform: rotate(180deg); }
.slb-top-body { padding: 0; }

/* ── FAQ subsection headers inside the FAQ panel ── */
.slb-sub-header { background: #f8fafc; border-bottom: 1px solid var(--border); border-top: 1px solid var(--border); padding: 10px 20px; font-size: 13px; font-weight: 700; color: var(--navy); display: flex; align-items: center; gap: 8px; }
.slb-sub-header:first-child { border-top: none; }

/* ── FAQ accordion items ── */
.slb-qa { border-bottom: 1px solid #f1f5f9; }
.slb-qa:last-child { border-bottom: none; }
.slb-q { padding: 13px 20px; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; display: flex; justify-content: space-between; align-items: center; user-select: none; }
.slb-q:hover { background: #f8fafc; }
.slb-q::after { content: '▼'; font-size: 10px; color: var(--muted); transition: transform .2s; flex-shrink: 0; margin-left: 12px; }
.slb-q.open::after { transform: rotate(180deg); }
.slb-a { display: none; padding: 0 20px 14px; font-size: 13px; color: #334155; line-height: 1.7; }
.slb-a.open { display: block; }
.slb-a a { color: var(--navy); }
.slb-a code { background: #f1f5f9; padding: 1px 5px; border-radius: 4px; font-size: 12px; }

/* ── About plugin matrix ── */
.slb-matrix { width: 100%; border-collapse: collapse; font-size: 13px; }
.slb-matrix th { padding: 10px 14px; text-align: left; font-weight: 600; color: var(--navy); border-bottom: 2px solid var(--border); }
.slb-matrix th.cf { text-align: center; color: var(--muted); width: 80px; }
.slb-matrix th.cp { text-align: center; color: var(--navy); width: 80px; }
.slb-matrix td { padding: 8px 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.slb-matrix td:not(:first-child) { text-align: center; color: var(--muted); }
.slb-matrix tr.mg td { background: #f8fafc; font-weight: 700; color: var(--navy); font-size: 12px; text-transform: uppercase; letter-spacing: .06em; }
<?php wp_add_inline_style( 'slb-deskhub-faq-admin', ob_get_clean() ); wp_print_styles( 'slb-deskhub-faq-admin' ); ?>

<div id="slb-faq-page">
    <h1 class="slb-faq-title">🤖 Help &amp; Support</h1>
    <p class="slb-faq-sub">Plugin info, common questions, and how to reach us.</p>

    <!-- ── 1. Feedback & Support — top of page ── -->
    <details class="slb-top" id="feedback" open>
        <summary>💬 Feedback &amp; Support</summary>
        <div class="slb-top-body" style="padding:20px;">

            <!-- Waitlist opt-in -->
            <div style="background:#f0f9ff;border:1px solid #bae6fd;border-radius:10px;padding:20px;margin-bottom:16px;">
                <div style="display:flex;align-items:flex-start;gap:14px;">
                    <div style="font-size:24px;line-height:1;color:#0369a1;flex-shrink:0;">✦</div>
                    <div style="flex:1;">
                        <div style="font-weight:700;color:#0369a1;font-size:14px;margin-bottom:4px;">Pro version in development — be part of the process</div>
                        <p style="font-size:13px;color:#0c4a6e;margin:0 0 12px;line-height:1.6;">Share feedback, request features, and shape what Pro becomes. Early adopters get a discount on launch day.</p>
                        <ul style="font-size:12px;color:#0369a1;margin:0 0 16px;padding-left:18px;display:grid;grid-template-columns:1fr 1fr;gap:3px;list-style:disc;">
                            <li>Early access to Pro features</li>
                            <li>Discount code on launch day</li>
                            <li>FAQ template pack (free)</li>
                            <li>Development updates</li>
                        </ul>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <input type="email" id="slb-waitlist-email" placeholder="your@email.com"
                                style="flex:1;min-width:200px;max-width:300px;padding:7px 12px;border:1px solid #7dd3fc;border-radius:6px;font-size:13px;outline:none;background:#fff;">
                            <button id="slb-waitlist-btn" type="button"
                                style="padding:7px 18px;background:#0369a1;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap;">Join the List</button>
                        </div>
                        <div id="slb-waitlist-msg" style="font-size:12px;margin-top:8px;display:none;"></div>
                    </div>
                </div>
            </div>

            <!-- Contact form -->
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:20px;">
                <div id="slb-contact-form-wrap">
                    <p style="font-size:13px;color:#64748b;margin:0 0 16px;line-height:1.6;">Tell us about a bug or share a feature idea. We respond within 1–2 business days and will send a confirmation to your account email.</p>
                    <div style="display:flex;gap:20px;margin-bottom:14px;flex-wrap:wrap;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#1a3a5c;cursor:pointer;">
                            <input type="radio" name="slb-contact-type" id="slb-ct-bug" value="bug" checked> 🐛 Bug Report
                        </label>
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#1a3a5c;cursor:pointer;">
                            <input type="radio" name="slb-contact-type" id="slb-ct-feature" value="feature"> 💡 Feature Request
                        </label>
                    </div>
                    <div style="margin-bottom:12px;">
                        <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:5px;">Reply email</label>
                        <input type="email" id="slb-contact-email" value="<?php echo esc_attr( $contact_user_email ); ?>" readonly
                            style="width:100%;box-sizing:border-box;padding:8px 12px;border:1px solid #cbd5e1;border-radius:7px;font-size:13px;outline:none;background:#f1f5f9;color:#64748b;cursor:default;max-width:340px;">
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;display:block;margin-bottom:5px;">Message <span style="color:#dc2626;">*</span></label>
                        <textarea id="slb-contact-message" rows="5" placeholder="Describe the issue or your idea..." required
                            style="width:100%;box-sizing:border-box;padding:8px 12px;border:1px solid #cbd5e1;border-radius:7px;font-size:13px;outline:none;resize:vertical;font-family:inherit;line-height:1.6;background:#fff;"></textarea>
                    </div>
                    <div id="slb-snapshot-row" style="margin-bottom:12px;">
                        <label style="display:flex;align-items:center;gap:7px;font-size:13px;color:#64748b;cursor:pointer;">
                            <input type="checkbox" id="slb-attach-snapshot">
                            📋 Attach settings snapshot (helps us diagnose faster)
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <button id="slb-contact-submit" type="button" onclick="slbSubmitContact(this)"
                            style="padding:9px 22px;background:#1a3a5c;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;">Send Message</button>
                        <span id="slb-contact-status" style="font-size:13px;display:none;"></span>
                    </div>
                </div>
            </div>
        </div>
    </details>

    <!-- ── 2. FAQ ── -->
    <details class="slb-top" open>
        <summary>❓ FAQ</summary>
        <div class="slb-top-body">

            <div class="slb-sub-header">🚀 Getting Started</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What's the difference between AI-powered and FAQ-only mode?</div>
                <div class="slb-a">
                    <strong>AI-powered:</strong> Your chatbot uses Claude, ChatGPT or Gemini to read your knowledge base and answer visitor questions intelligently — it can handle variations in phrasing, summarize content, and follow the conversation context. Requires an API key from the provider you choose. Typical cost for a small business: $0.50–$3/month.<br><br>
                    <strong>FAQ-only:</strong> Your chatbot matches visitor messages against your FAQ list using keyword search. No AI subscription needed. Best for predictable Q&amp;A where visitors ask questions with predictable phrasing.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">Where do I get an API key?</div>
                <div class="slb-a">
                    Create an account with the provider you want, then create an API key: <?php echo wp_kses( implode( ', ', array_map( fn( $p ) => '<a href="' . esc_url( $p['key_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['label'] ) . '</a>', DSKH_AI::PROVIDERS ) ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ); ?>. Enter it in <a href="<?php echo esc_url($security_url); ?>">Settings → Security</a>. Keys are encrypted with AES-256-GCM and never stored in plain text.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">How do I make the chat launcher appear on my site?</div>
                <div class="slb-a">
                    Go to <a href="<?php echo esc_url($channels_url); ?>">Settings → Channels</a> and enable the <strong>Launcher Status</strong> toggle. The launcher appears on every page by default. You can exclude specific pages using their WordPress page IDs in the <strong>Exclude from Pages</strong> field.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">I completed the setup wizard but I don't see the chat bubble on my site.</div>
                <div class="slb-a">
                    Check three things:<br>
                    1. <strong>Launcher Status</strong> — go to <a href="<?php echo esc_url($channels_url); ?>">Channels</a> and confirm the Launcher Status toggle is <em>Enabled</em>.<br>
                    2. <strong>Cache</strong> — clear your site's caching plugin and browser cache after any settings change.<br>
                    3. <strong>Theme conflict</strong> — some themes override <code>position:fixed</code> styles. If the launcher appears but is offset, use the <strong>Custom CSS</strong> field in the Chatbot tab to add positioning overrides scoped to <code>#slb-fab-root</code>.
                </div>
            </div>

            <div class="slb-sub-header">🧠 Training &amp; Knowledge Base</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What should I put in the knowledge base?</div>
                <div class="slb-a">
                    Add content that visitors commonly ask about: your business hours, pricing, services, policies, location, shipping, return policy, team bios, and product descriptions. Each section (e.g. "Pricing", "Shipping") gets its own editor block in <a href="<?php echo esc_url($training_url); ?>">Training Data</a>. The more specific and accurate the content, the better the chatbot answers.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">How many FAQs do I need?</div>
                <div class="slb-a">
                    Five FAQs is the minimum to get a useful readiness score. In AI-powered mode, the chatbot can already answer from your knowledge base even with zero FAQs — but adding 10–30 FAQs significantly improves accuracy for your most common questions. In FAQ-only mode, your FAQ list is the entire brain of the chatbot.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What does the readiness score mean?</div>
                <div class="slb-a">
                    The A–F grade in the Training Data sidebar reflects how complete your knowledge base is across all sections. Sections marked <em>Empty</em> or <em>Needs Work</em> lower your score. A score of B or higher means the chatbot has enough context to handle most common questions well.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">Can I import my existing FAQs?</div>
                <div class="slb-a">
                    Yes. In <a href="<?php echo esc_url($training_url); ?>">Training Data → FAQ Manager</a>, use <strong>Import CSV</strong>. The CSV format is two columns with headers: <code>question</code> and <code>answer</code>. You can also export your current FAQs with <strong>Export CSV</strong> to back them up or edit them in a spreadsheet. Download the <a href="<?php echo esc_url( DSKH_PLUGIN_URL . 'assets/faq-import-template.csv' ); ?>" download>FAQ CSV template</a> to get started.
                </div>
            </div>

            <div class="slb-sub-header">💰 Costs &amp; API Usage</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">How much does the AI cost?</div>
                <div class="slb-a">
                    The plugin defaults to your provider's fastest, most affordable model. A typical small business with 50–200 chat sessions per month pays roughly <strong>$0.50–$3.00/month</strong> in API fees. Costs depend on how much content is in your knowledge base (larger = more tokens per request) and how many visitors use the chat. You can set a spending cap in <a href="<?php echo esc_url(admin_url('admin.php?page=dskh-hub&tab=usage')); ?>">Settings → Usage &amp; Limits</a>.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What happens when the spending limit is reached?</div>
                <div class="slb-a">
                    When the configured spending cap is hit for the period, the chatbot stops responding to new chat requests. Depending on your <strong>Fallback Mode</strong> setting (in Usage &amp; Limits), it will either show a polite message or hide the chat option in the launcher. The SMS, Email, and FAQ buttons remain unaffected.
                </div>
            </div>


            <div class="slb-sub-header">📡 Channels &amp; Launcher</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What are the channel buttons?</div>
                <div class="slb-a">
                    When a visitor clicks your launcher, a tray expands showing up to four contact options: <strong>Chat</strong> (AI or FAQ chatbot), <strong>SMS/Text</strong> (opens the visitor's messaging app with your number pre-filled), <strong>Email</strong> (opens mailto: with your email), and <strong>FAQ</strong> (links to your FAQ page). You can enable/disable each channel and configure their colors and icons in <a href="<?php echo esc_url($channels_url); ?>">Settings → Channels</a>.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">How do I hide the launcher on specific pages?</div>
                <div class="slb-a">
                    Go to <a href="<?php echo esc_url($channels_url); ?>">Settings → Channels → Exclude from Pages</a> and enter a comma-separated list of WordPress page IDs. To find a page ID, go to Pages in your WordPress admin and click to edit the page — the ID appears in the browser URL as <code>post=123</code>.
                </div>
            </div>


            <div class="slb-sub-header">🔧 Troubleshooting</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">The chatbot says "I don't have information on that" for everything.</div>
                <div class="slb-a">
                    This usually means your knowledge base is empty or too sparse. Go to <a href="<?php echo esc_url($training_url); ?>">Training Data</a> and add content to your sections. Run the readiness scorer to see which sections need work.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">I get a "Security check failed" error when saving settings.</div>
                <div class="slb-a">
                    Your WordPress session likely expired. Refresh the page and try saving again. If the error persists, check that your browser isn't blocking cookies on the admin domain.
                </div>
            </div>


            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">How do I reset and re-run the setup wizard?</div>
                <div class="slb-a">
                    Go to <a href="<?php echo esc_url(admin_url('admin.php?page=dskh-hub&tab=onboarding')); ?>">Settings → Health</a> (the last tab) and click <strong>Re-run setup wizard</strong> at the bottom of the status card. Your settings are preserved — only the wizard progress is reset.
                </div>
            </div>

            <div class="slb-sub-header">📊 Reporting</div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What data is logged?</div>
                <div class="slb-a">
                    When reporting is enabled, the plugin logs anonymized conversation data: the number of messages, whether the session was answered or fell back to a human channel, and the page URL where the conversation happened. These logs hold no visitor names, emails or IP addresses. If you turn on Send to Our Team, contacts who fill in the form are saved separately under Captured Leads until you delete them. Data is retained for the number of days set in <strong>Log Retention</strong>.
                </div>
            </div>

            <div class="slb-qa">
                <div class="slb-q" onclick="slbFaqToggle(this)">What does the Utilization chart show?</div>
                <div class="slb-a">
                    The chart in <a href="<?php echo esc_url(admin_url('admin.php?page=dskh-reporting')); ?>">Reporting</a> shows daily session and message volume over the selected date range. Use it to see growth trends, spot high-traffic days, and measure the impact of knowledge base updates.
                </div>
            </div>

        </div><!-- /slb-top-body FAQ -->
    </details>

    <?php if ( DSKH_FREE_PHASE >= 2 ) : ?>
    <!-- ── 3. About This Plugin — shown in Phase 2 Free and Dev ── -->
    <details class="slb-top">
        <summary>ℹ️ About This Plugin</summary>
        <div class="slb-top-body" style="padding:20px;">
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:12px;">
                <span style="font-size:36px;">🤖</span>
                <div>
                    <div style="font-size:16px;font-weight:600;color:#1a3a5c;">DeskHub</div>
                    <div style="font-size:13px;color:#64748b;">v<?php echo esc_html( DSKH_VERSION ); ?> &mdash; <?php
                        if ( DSKH_Pro_Features::is_developer_version() ) {
                            echo 'Developer Version';
                        } elseif ( class_exists( 'DSKH_License' ) && DSKH_License::is_active() ) {
                            echo 'Pro';
                        } else {
                            echo 'Free';
                        }
                    ?></div>
                    <div style="font-size:12px;color:#94a3b8;margin-top:2px;">by <a href="https://spartanlogicbuilders.com" target="_blank" rel="noopener" style="color:#1a3a5c;">Spartan Logic Builders</a></div>
                </div>
                <?php if ( DSKH_Pro_Features::is_developer_version() ) : ?>
                <span style="margin-left:auto;background:#1a3a5c;color:#fff;font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px;letter-spacing:.06em;">DEV</span>
                <?php endif; ?>
            </div>
            <p style="font-size:13px;color:#64748b;margin:0 0 20px;">The Free/Pro comparison below reflects the available tiers.</p>
            <table class="slb-matrix">
                <thead><tr><th>Feature</th><th class="cf">Free</th><th class="cp">Pro</th></tr></thead>
                <tbody>
                    <tr class="mg"><td colspan="3">Chatbot Widget</td></tr>
                    <tr><td>AI-powered chat widget (Claude, ChatGPT or Gemini)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Floating action button (SMS, Email, FAQ, Chat)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Single brand colour (FAB button)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Full widget colour palette (header, bubbles, text)</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Custom CSS overrides</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Custom widget icon (media library)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Offline / unavailable message</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Page exclusion list</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Schedule-based availability (hours, days, months)</td><td>Toggle only</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">AI Model &amp; Behaviour</td></tr>
                    <tr><td>AI model selection (fast / higher quality / best)</td><td>Fast only</td><td>&#10003;</td></tr>
                    <tr><td>Configurable max response length</td><td>Fixed</td><td>&#10003;</td></tr>
                    <tr><td>Configurable conversation memory (turns)</td><td>Fixed</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">Knowledge Base &amp; Training</td></tr>
                    <tr><td>Visual knowledge base editor <span style="font-size:11px;color:#94a3b8;">(default sections)</span></td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Add / delete / reorder custom sections</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>FAQ manager</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Training readiness score</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>AI-powered knowledge base review</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>API Payload Optimizer (token compression)</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>System prompt preview</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Training data export &amp; import (JSON)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Knowledge base review reminders</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">Cost &amp; Rate Control</td></tr>
                    <tr><td>Monthly / weekly / daily cost cap</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Cost threshold email alerts</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Graceful fallback message when limit reached</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Per-session rate limiting</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">Lead Capture &amp; Escalation</td></tr>
                    <tr><td>"Send this to our team" form, saved contacts and email</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Pre-chat lead capture form</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>"Open our app" button, webhook and Google Sheets for requests</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">Security</td></tr>
                    <tr><td>Google reCAPTCHA v3 bot protection</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>API key via wp-config.php</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Encrypted API key storage (AES-256-GCM)</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Configurable admin capability</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">Reporting</td></tr>
                    <tr><td>Conversation &amp; message volume tracking</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Topic detection &amp; unanswered question log</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>API cost tracking &amp; utilisation chart</td><td>&#10003;</td><td>&#10003;</td></tr>
                    <tr><td>Email reports (daily / weekly / monthly)</td><td>Weekly only</td><td>&#10003;</td></tr>
                    <tr><td>Google Sheets daily sync</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Configurable log retention</td><td>30 days</td><td>&#10003;</td></tr>
                    <tr><td>White-label (remove Spartan Logic attribution)</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr class="mg"><td colspan="3">On the Roadmap (Pro)</td></tr>
                    <tr><td>Dark mode widget theme</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Conversation transcript download</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Outbound webhooks (CRM / helpdesk)</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Multilingual support</td><td>&mdash;</td><td>&#10003;</td></tr>
                    <tr><td>Multisite / multi-brand</td><td>&mdash;</td><td>&#10003;</td></tr>
                </tbody>
            </table>
        </div>
    </details>
    <?php endif; ?>

</div>

<?php wp_register_script( 'slb-deskhub-faq-admin-js', false, [], DSKH_VERSION, false ); ob_start(); ?>
function slbFaqToggle(qEl) {
    const aEl = qEl.nextElementSibling;
    const isOpen = qEl.classList.contains('open');
    qEl.classList.toggle('open', !isOpen);
    aEl.classList.toggle('open', !isOpen);
}

(function() {
    const btn = document.getElementById('slb-waitlist-btn');
    if (!btn) return;
    const inp = document.getElementById('slb-waitlist-email');
    const msg = document.getElementById('slb-waitlist-msg');

    btn.addEventListener('click', function() {
        const email = inp.value.trim();
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            msg.style.display = 'block';
            msg.style.color   = '#dc2626';
            msg.textContent   = 'Please enter a valid email address.';
            return;
        }
        btn.disabled    = true;
        btn.textContent = 'Joining…';
        const fd = new FormData();
        fd.append('action', 'dskh_subscribe_waitlist');
        fd.append('nonce',  <?php echo wp_json_encode( $waitlist_nonce ); ?>);
        fd.append('email',  email);
        fetch(ajaxurl, {method: 'POST', body: fd})
            .then(r => r.json())
            .then(data => {
                msg.style.display = 'block';
                if (data.success) {
                    msg.style.color = '#16a34a';
                    msg.textContent = data.data.message || "You're on the list — thank you!";
                    inp.style.display  = 'none';
                    btn.style.display  = 'none';
                } else {
                    msg.style.color = '#dc2626';
                    msg.textContent = (data.data && data.data.message) || 'Something went wrong. Please try again.';
                    btn.disabled    = false;
                    btn.textContent = 'Join the List';
                }
            })
            .catch(() => {
                msg.style.display = 'block';
                msg.style.color   = '#dc2626';
                msg.textContent   = 'Request failed. Please try again.';
                btn.disabled      = false;
                btn.textContent   = 'Join the List';
            });
    });
})();

async function slbSubmitContact(btn) {
    const email   = document.getElementById('slb-contact-email')?.value.trim();
    const message = document.getElementById('slb-contact-message')?.value.trim();
    const type    = document.querySelector('input[name="slb-contact-type"]:checked')?.value || 'bug';
    const status  = document.getElementById('slb-contact-status');

    status.style.display = 'none';

    if (!message || message.length < 10) {
        status.style.display = 'inline'; status.style.color = '#dc2626';
        status.textContent = 'Message is too short.';
        return;
    }

    btn.disabled = true; btn.textContent = 'Sending…';

    const fd = new FormData();
    fd.append('action',  'dskh_contact_form');
    fd.append('nonce',   <?php echo wp_json_encode( $contact_nonce ); ?>);
    fd.append('type',    type);
    fd.append('email',   email);
    fd.append('message', message);

    try {
        const resp = await fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await resp.json();
        status.style.display = 'inline';
        if (json.success) {
            status.style.color = '#16a34a';
            status.textContent = json.data?.message ?? 'Message sent — thank you!';
            document.getElementById('slb-contact-message').value = '';
            const cb = document.getElementById('slb-attach-snapshot');
            if (cb) cb.checked = false;
        } else {
            status.style.color = '#dc2626';
            status.textContent = json.data?.message ?? 'Could not send — please try again.';
        }
    } catch(e) {
        status.style.display = 'inline'; status.style.color = '#dc2626';
        status.textContent = 'Connection error. Please try again.';
    }

    btn.disabled = false; btn.textContent = 'Send Message';
}

// Settings snapshot checkbox
(function () {
    const snapshot = <?php echo wp_json_encode( $_snapshot_text ); ?>;
    const MARKER   = '\n\n--- Settings Snapshot ---';

    function applySnapshot(checked) {
        const ta = document.getElementById('slb-contact-message');
        if (!ta) return;
        const idx  = ta.value.indexOf(MARKER);
        const base = idx >= 0 ? ta.value.slice(0, idx) : ta.value;
        ta.value   = checked ? base + snapshot : base;
    }

    document.addEventListener('change', function (e) {
        if (e.target.id === 'slb-attach-snapshot') {
            applySnapshot(e.target.checked);
        }
        if (e.target.name === 'slb-contact-type') {
            const cb  = document.getElementById('slb-attach-snapshot');
            const row = document.getElementById('slb-snapshot-row');
            if (!cb || !row) return;
            const isBug = e.target.value === 'bug';
            row.style.display = isBug ? '' : 'none';
            if (!isBug && cb.checked) { cb.checked = false; applySnapshot(false); }
        }
    });
})();

// Open any <details> element whose id matches the URL hash
(function() {
    function openHash() {
        if (!location.hash) return;
        try {
            var el = document.querySelector(location.hash);
            if (el && el.tagName === 'DETAILS') {
                el.open = true;
                setTimeout(function() { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
            }
        } catch(e) {}
    }
    openHash();
    window.addEventListener('hashchange', openHash);
})();
<?php wp_add_inline_script( 'slb-deskhub-faq-admin-js', ob_get_clean() ); wp_print_scripts( 'slb-deskhub-faq-admin-js' ); ?>
