/**
 * DeskHub — Unified FAB + Chat Widget
 * [Business Name].com
 *
 * Depends on dskhChatbot (wp_localize_script):
 *   ajaxUrl, nonce, smsNumber, iconUrl, greeting, position,
 *   fabColor, fabEmail, fabFaqUrl,
 *   showSms, showEmail, showFaq, showChat
 */
(function () {
    'use strict';

    // ── Config ───────────────────────────────────────────────────────────
    const cfg = {
        greeting:  (dskhChatbot.greeting  || '').trim() || 'Hi there! 👋 How can I help you today?',
        position:  dskhChatbot.position  || 'bottom-right',
        iconUrl:   dskhChatbot.iconUrl   || '',
        fabColor:        dskhChatbot.fabColor        || '#1a3a5c',
        headerColor:     dskhChatbot.headerColor     || dskhChatbot.fabColor || '#1a3a5c',
        userBubbleColor: dskhChatbot.userBubbleColor || dskhChatbot.fabColor || '#1a3a5c',
        botBubbleColor:  dskhChatbot.botBubbleColor  || '#ffffff',
        userTextColor:   dskhChatbot.userTextColor   || '#ffffff',
        botTextColor:    dskhChatbot.botTextColor    || '#1a2533',

        // Send this to our team
        escalationEnabled:         dskhChatbot.escalationEnabled         === '1',
        escalationTriggerFallback: dskhChatbot.escalationTriggerFallback !== '0',
        escalationTriggerKeyword:  dskhChatbot.escalationTriggerKeyword  !== '0',
        escalationChannels:        (dskhChatbot.escalationChannels || 'email').split(',').map(function(s){return s.trim();}).filter(Boolean),
        escalationAutoReply:       (dskhChatbot.escalationAutoReply || '').trim() || 'We will reply within 24 hours.',
        whiteLabelEnabled: dskhChatbot.whiteLabelEnabled === '1',
        smsNumber: dskhChatbot.smsNumber || '',
        email:     dskhChatbot.fabEmail  || '',
        faqUrl:    dskhChatbot.fabFaqUrl || '',
        showSms:      dskhChatbot.showSms   !== '0',
        showEmail:    dskhChatbot.showEmail !== '0',
        showFaq:      dskhChatbot.showFaq   !== '0',
        showChat:     dskhChatbot.showChat  !== '0',
        colorChat:    dskhChatbot.color_chat  || '#1a3a5c',
        colorSms:     dskhChatbot.color_sms   || '#16a34a',
        colorEmail:   dskhChatbot.color_email || '#2563eb',
        colorFaq:     dskhChatbot.color_faq   || '#7c3aed',
        iconPadding:  dskhChatbot.icon_padding !== undefined ? dskhChatbot.icon_padding : '12',
    };

    // position locked to bottom-right

    // ── State ────────────────────────────────────────────────────────────
    const state = {
        fabOpen:   false,
        chatOpen:  false,
        loading:   false,
        history:   [],
        sessionId: (typeof crypto !== 'undefined' && crypto.randomUUID) ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16); }),
    };

    // ── DOM refs ─────────────────────────────────────────────────────────
    let fabRoot, fabMain, fabActions, fabBadge, chatWindow, chatMessages, chatInput, chatSend;

    // ── Boot ─────────────────────────────────────────────────────────────
    function init() {
        injectHTML();
        cacheRefs();
        applyPosition();
        applyColor();
        applyIcon();
        applyGreeting();
        applyAttribution();
        checkChannels();
        bindEvents();
    }

    // ── HTML Injection ───────────────────────────────────────────────────
    function injectHTML() {
        const wrapper = document.createElement('div');
        wrapper.id = 'slb-fab-root';
        // position handled entirely by CSS and injected <style> tag

        // Build action items (chat is always last = visually first above FAB)
        let actions = '';

        if (cfg.showFaq && cfg.faqUrl) {
            actions += actionItem('faq', 'FAQ', cfg.faqUrl, svgQuestion(), true);
        }
        if (cfg.showEmail && cfg.email) {
            actions += actionItem('email', 'Email Us', cfg.email, svgEmail(), false);
        }
        if (cfg.showSms && cfg.smsNumber) {
            const smsHref = 'sms:' + cfg.smsNumber.replace(/[^\d+]/g, '');
            actions += actionItem('sms', 'Text Us', smsHref, svgSms(), true);
        }
        if (cfg.showChat) {
            actions += actionItem('chat', 'Chat with Us', null, svgChat(), false);
        }

        wrapper.innerHTML = `
            <div id="slb-fab-actions">${actions}</div>

            <div id="slb-fab-main" role="button" tabindex="0" aria-label="Open contact options" aria-expanded="false">
                ${svgMain()}
                ${svgClose()}
                <span id="slb-fab-badge" aria-hidden="true"></span>
            </div>

            <div id="slb-fab-need-help" aria-hidden="true">Need Help?</div>
        `;

        // Chat window (appended to body, not inside FAB root)
        const chatEl = document.createElement('div');
        chatEl.id = 'slb-chat-window';
        chatEl.setAttribute('role', 'dialog');
        chatEl.setAttribute('aria-label', (dskhChatbot.chatbotName || 'AI Assistant') + ' Chat');
        chatEl.setAttribute('aria-hidden', 'true');

        chatEl.innerHTML = `
            <div id="slb-chat-header">
                <div class="slb-header-avatar">
                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2C6.477 2 2 6.477 2 12c0 1.82.487 3.53 1.338 5L2 22l5.162-1.322A9.953 9.953 0 0012 22c5.523 0 10-4.477 10-10S17.523 2 12 2z"/>
                    </svg>
                </div>
                <div class="slb-header-text">
                <div class="slb-header-name">${escHtml(dskhChatbot.chatbotName || 'AI Assistant')}</div>
                    <div class="slb-header-status">Online now</div>
                </div>
                <button id="slb-chat-download-btn" aria-label="Download transcript" title="Download transcript" style="background:none;border:none;cursor:pointer;padding:4px;color:rgba(255,255,255,0.7);display:flex;align-items:center;" onclick="slbChatWidget.downloadTranscript()">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                </button>
                <button id="slb-chat-close-btn" aria-label="Close chat">
                    <svg viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
                </button>
            </div>
            <div id="slb-chat-messages" role="log" aria-live="polite">
                <div class="slb-intro-message">
                    <strong>Hi there! 👋</strong>
                    How can I help you today?
                </div>
            </div>
            <div id="slb-chat-input-area">
                <textarea id="slb-chat-input" placeholder="Type your question…" rows="1" aria-label="Your message" maxlength="1000"></textarea>
                <button id="slb-chat-send" aria-label="Send message" disabled>
                    <span>Send</span>
                </button>
            </div>
            <div id="slb-chat-footer-note" style="display:none">Powered by Spartan Logic Builders</div>
        `;

        document.body.appendChild(wrapper);
        document.body.appendChild(chatEl);

        if (cfg.escalationEnabled) {
            const escBar = document.createElement('div');
            escBar.id = 'slb-escalation-bar';
            escBar.style.cssText = 'padding:8px 14px;border-top:1px solid #e2e8f0;display:flex;justify-content:center;align-items:center;transition:background .2s,border-color .2s;';
            escBar.innerHTML = '<button id="slb-escalate-btn" aria-label="Talk to a human" style="background:none;border:1px solid #e2e8f0;border-radius:20px;font-size:12px;color:#64748b;padding:5px 14px;cursor:pointer;display:flex;align-items:center;gap:5px;font-family:inherit;transition:background .15s,color .15s,border-color .15s;">👤 Talk to a human</button>';
            const inputArea = chatEl.querySelector('#slb-chat-input-area');
            if (inputArea) chatEl.insertBefore(escBar, inputArea);
        }
    }

    function actionItem(type, label, href, iconSvg, isLink) {
        const colors  = { chat: cfg.colorChat, sms: cfg.colorSms, email: cfg.colorEmail, faq: cfg.colorFaq };
        const pad     = parseInt(cfg.iconPadding, 10) || 0;
        const btnSize = 44;
        const iconSize = Math.max(8, btnSize - (pad * 2));
        const color   = colors[type] || '#1a3a5c';
        const btnClass = 'slb-fab-action-btn slb-fab-btn-' + type;
        const svgFixed = iconSvg.replace('<svg ', '<svg width="' + iconSize + '" height="' + iconSize + '" style="width:' + iconSize + 'px;height:' + iconSize + 'px;fill:#ffffff;flex-shrink:0;position:relative;z-index:1;" ');
        const btnStyle = 'background:' + color + ';padding:' + pad + 'px;';
        const emailAttr = (type === 'email' && href) ? ' data-email="' + escHtml(href) + '"' : '';
        const btn = isLink
            ? `<a class="${btnClass}" href="${href}" target="${type === 'faq' ? '_blank' : '_self'}" rel="noopener" aria-label="${label}" style="${btnStyle}">${svgFixed}</a>`
            : `<button class="${btnClass}" data-action="${type}"${emailAttr} aria-label="${label}" style="${btnStyle}">${svgFixed}</button>`;
        return `<div class="slb-fab-action-item" data-channel="${type}"><span class="slb-fab-action-label">${label}</span>${btn}</div>`;
    }

    // ── SVG Icon Libraries ───────────────────────────────────────────────
    const iconSets = {
        chat: {
            bubble:   '<svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>',
            bubbles:  '<svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h14l4 4V4c0-1.1-.9-2-2-2zm-3 9H7V9h10v2zm0-3H7V6h10v2z"/></svg>',
            headset:  '<svg viewBox="0 0 24 24"><path d="M12 1C7.03 1 3 5.03 3 10v3c0 1.1.9 2 2 2h1v-6H5c0-3.87 3.13-7 7-7s7 3.13 7 7h-1v6h1c1.1 0 2-.9 2-2v-3c0-4.97-4.03-9-9-9z"/><path d="M9 14H7v-4h2v4zm8 0h-2v-4h2v4z"/></svg>',
            robot:    '<svg viewBox="0 0 24 24"><path d="M20 9V7c0-1.1-.9-2-2-2h-3V3h-2v2H9V3H7v2H4c-1.1 0-2 .9-2 2v2H1v6h1v1c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2v-1h1V9h-3zM9 15H7v-2h2v2zm4 0h-2v-2h2v2zm4 0h-2v-2h2v2zM5 9h14v4H5V9zM9 11H7V9h2v2zm4 0h-2V9h2v2zm4 0h-2V9h2v2z"/></svg>',
        },
        sms: {
            message:  '<svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm-2 12H6v-2h12v2zm0-3H6V9h12v2zm0-3H6V6h12v2z"/></svg>',
            phone:    '<svg viewBox="0 0 24 24"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/></svg>',
            comment:  '<svg viewBox="0 0 24 24"><path d="M21.99 4c0-1.1-.89-2-1.99-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h14l4 4-.01-18z"/></svg>',
            dialpad:  '<svg viewBox="0 0 24 24"><path d="M12 19c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm-6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm12 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm-12-6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zM6 7c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2S7.1 7 6 7zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zM6 1C4.9 1 4 1.9 4 3s.9 2 2 2 2-.9 2-2-.9-2-2-2zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm6 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z"/></svg>',
        },
        email: {
            envelope: '<svg viewBox="0 0 24 24"><path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>',
            inbox:    '<svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 12h-4c0 1.66-1.34 3-3 3s-3-1.34-3-3H5V5h14v10z"/></svg>',
            send:     '<svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>',
            draft:    '<svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm-6 9h-2V5h2v6zm0 4h-2v-2h2v2z"/></svg>',
        },
        faq: {
            question: '<svg viewBox="0 0 24 24"><path d="M11 18h2v-2h-2v2zm1-16C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm0-14c-2.21 0-4 1.79-4 4h2c0-1.1.9-2 2-2s2 .9 2 2c0 2-3 1.75-3 5h2c0-2.25 3-2.5 3-5 0-2.21-1.79-4-4-4z"/></svg>',
            info:     '<svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>',
            book:     '<svg viewBox="0 0 24 24"><path d="M18 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zM6 4h5v8l-2.5-1.5L6 12V4z"/></svg>',
            search:   '<svg viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>',
        },
    };

    function getIcon(channel) {
        const key = (dskhChatbot['icon_' + channel] || Object.keys(iconSets[channel] || {})[0]);
        const set = iconSets[channel] || {};
        return set[key] || Object.values(set)[0] || '';
    }

    function svgMain()  { return '<svg class="slb-fab-icon-main" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>'; }
    function svgClose() { return '<svg class="slb-fab-icon-close" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>'; }
    function svgChat()     { return getIcon('chat'); }
    function svgSms()      { return getIcon('sms'); }
    function svgEmail()    { return getIcon('email'); }
    function svgQuestion() { return getIcon('faq'); }

    // ── Cache References ─────────────────────────────────────────────────
    function cacheRefs() {
        fabRoot      = document.getElementById('slb-fab-root');
        fabMain      = document.getElementById('slb-fab-main');
        fabActions   = document.getElementById('slb-fab-actions');
        fabBadge     = document.getElementById('slb-fab-badge');
        chatWindow   = document.getElementById('slb-chat-window');
        chatMessages = document.getElementById('slb-chat-messages');
        chatInput    = document.getElementById('slb-chat-input');
        chatSend     = document.getElementById('slb-chat-send');
    }

    // ── Apply Settings ───────────────────────────────────────────────────
    function applyPosition() {
        const adminBar = document.getElementById('wpadminbar');
        const barH     = adminBar ? adminBar.offsetHeight : 0;
        const isLeft   = (cfg.position || 'bottom-right') === 'bottom-left';

        const hSide    = isLeft ? 'left' : 'right';
        const hOpp     = isLeft ? 'right' : 'left';

        let css = '#slb-fab-root { ' + hSide + ': 24px !important; ' + hOpp + ': auto !important; }' +
                  '#slb-chat-window { ' + hSide + ': 0 !important; ' + hOpp + ': auto !important; }' +
                  '#slb-fab-actions { ' + hSide + ': 0 !important; ' + hOpp + ': auto !important; }';

        if ( isLeft ) {
            css += ' #slb-fab-need-help { left: 66px !important; right: auto !important; }' +
                   ' .slb-fab-action-label { right: auto !important; left: 66px !important; }';
        }

        if (barH > 0) {
            css += ' #slb-fab-root { bottom: ' + (24 + barH) + 'px !important; }' +
                   ' #slb-chat-window { bottom: ' + (96 + barH) + 'px !important; }';
        }

        const styleTag = document.createElement('style');
        styleTag.id = 'slb-fab-position-override';
        styleTag.textContent = css;
        document.head.appendChild(styleTag);
    }

    function applyColor() {
        const root = document.documentElement;
        if (cfg.fabColor)        { fabMain.style.background = cfg.fabColor; root.style.setProperty('--slb-primary', cfg.fabColor); }
        if (cfg.headerColor)     root.style.setProperty('--slb-header-bg',   cfg.headerColor);
        if (cfg.userBubbleColor) root.style.setProperty('--slb-user-bg',     cfg.userBubbleColor);
        if (cfg.botBubbleColor)  root.style.setProperty('--slb-bot-bg',      cfg.botBubbleColor);
        if (cfg.userTextColor)   root.style.setProperty('--slb-user-text',   cfg.userTextColor);
        if (cfg.botTextColor)    root.style.setProperty('--slb-bot-text',    cfg.botTextColor);
    }

    function applyIcon() {
        if (!cfg.iconUrl) return;
        const img = document.createElement('img');
        img.className = 'slb-fab-custom-icon';
        img.src = cfg.iconUrl;
        img.alt = '';
        // Hide default SVGs when custom icon present
        fabMain.querySelectorAll('svg.slb-fab-icon-main').forEach(s => s.style.display = 'none');
        fabMain.insertBefore(img, fabBadge);

        // Also show icon in chat header avatar
        const avatar = document.querySelector('.slb-header-avatar');
        if (avatar) {
            avatar.innerHTML = '';
            const hImg = document.createElement('img');
            hImg.src = cfg.iconUrl;
            hImg.alt = dskhChatbot.chatbotName || 'AI Assistant';
            avatar.appendChild(hImg);
        }
    }

    function applyGreeting() {
        const introEl = chatMessages.querySelector('.slb-intro-message');
        if (!introEl) return;
        const greetMatch = cfg.greeting.match(/^(.+?[.!?])\s+(.+)$/);
        if (greetMatch) {
            introEl.innerHTML = `<strong>${escHtml(greetMatch[1])}</strong> ${escHtml(greetMatch[2])}`;
        } else {
            introEl.innerHTML = `<strong>${escHtml(cfg.greeting)}</strong>`;
        }
    }

    // ── Events ───────────────────────────────────────────────────────────
    function bindEvents() {
        fabMain.addEventListener('click', toggleFab);

        // "Need Help?" bubble — same action as clicking the FAB itself
        const needHelp = document.getElementById('slb-fab-need-help');
        if (needHelp) needHelp.addEventListener('click', toggleFab);

        // Chat action button (not a link)
        const chatBtn = document.querySelector('.slb-fab-action-btn[data-action="chat"]');
        if (chatBtn) chatBtn.addEventListener('click', function () { openChat(); });

        // Email action — try mailto, always show address + copy fallback
        const emailBtn = document.querySelector('.slb-fab-action-btn[data-action="email"]');
        if (emailBtn) {
            emailBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                const addr    = emailBtn.dataset.email || '';
                const item    = emailBtn.closest('.slb-fab-action-item');
                const labelEl = item ? item.querySelector('.slb-fab-action-label') : null;

                window.location.href = 'mailto:' + addr;

                if (!labelEl || !addr) return;
                if (item.querySelector('.slb-email-copy-btn')) return;

                const origText = labelEl.textContent;
                labelEl.textContent = addr;

                const copyBtn = document.createElement('button');
                copyBtn.className   = 'slb-email-copy-btn';
                copyBtn.textContent = 'Copy';
                copyBtn.setAttribute('aria-label', 'Copy email address');
                item.insertBefore(copyBtn, emailBtn);

                copyBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    navigator.clipboard.writeText(addr).then(revertAfterCopy).catch(revertAfterCopy);
                    function revertAfterCopy() {
                        copyBtn.textContent = 'Copied!';
                        setTimeout(revertLabel, 1500);
                    }
                });

                var revertTimer = setTimeout(revertLabel, 6000);

                function revertLabel() {
                    clearTimeout(revertTimer);
                    labelEl.textContent = origText;
                    if (copyBtn.parentNode) copyBtn.parentNode.removeChild(copyBtn);
                }
            });
        }

        // Close button inside chat window header
        const closeBtn = document.getElementById('slb-chat-close-btn');
        if (closeBtn) closeBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            closeChat();
        });

        // Close FAB when clicking outside
        document.addEventListener('click', function (e) {
            if (state.fabOpen && !fabRoot.contains(e.target) && !chatWindow.contains(e.target)) {
                closeFab();
            }
        });

        chatSend.addEventListener('click', handleSend);

        chatInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); handleSend(); }
        });

        chatInput.addEventListener('input', function () {
            chatSend.disabled = chatInput.value.trim() === '' || state.loading;
            autoResize();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                if (state.chatOpen) closeChat();
                else if (state.fabOpen) closeFab();
            }
        });

        const escBtn = document.getElementById('slb-escalate-btn');
        if (escBtn) escBtn.addEventListener('click', function () { openTeamForm(lastQuestion()); });
    }

    // ── FAB Toggle ───────────────────────────────────────────────────────
    function toggleFab() {
        if (state.chatOpen) { closeChat(); return; }
        state.fabOpen ? closeFab() : openFab();
    }

    function openFab() {
        state.fabOpen = true;
        fabMain.classList.add('slb-fab-open');
        fabMain.setAttribute('aria-expanded', 'true');
        fabActions.classList.add('slb-fab-open');
        const nh = document.getElementById('slb-fab-need-help');
        if (nh) nh.style.display = 'none';
    }

    function closeFab() {
        state.fabOpen = false;
        fabMain.classList.remove('slb-fab-open');
        fabMain.setAttribute('aria-expanded', 'false');
        fabActions.classList.remove('slb-fab-open');
        const nh = document.getElementById('slb-fab-need-help');
        if (nh) nh.style.display = '';
    }

    // ── Chat Open/Close ──────────────────────────────────────────────────
    function openChat() {
        state.chatOpen = true;
        chatWindow.classList.add('slb-visible');
        chatWindow.setAttribute('aria-hidden', 'false');
        fabMain.classList.add('slb-fab-open');
        fabMain.setAttribute('aria-expanded', 'true');
        fabActions.classList.remove('slb-fab-open');
        fabBadge.classList.remove('slb-visible');
        const nh = document.getElementById('slb-fab-need-help');
        if (nh) nh.style.display = 'none';
        setTimeout(() => chatInput.focus(), 220);
    }

    function closeChat() {
        state.chatOpen = false;
        chatWindow.classList.remove('slb-visible');
        chatWindow.setAttribute('aria-hidden', 'true');
        fabMain.classList.remove('slb-fab-open');
        fabMain.setAttribute('aria-expanded', 'false');
        const nh = document.getElementById('slb-fab-need-help');
        if (nh) nh.style.display = '';
    }

    // ── Send Message ─────────────────────────────────────────────────────
    function handleSend() {
        const text = chatInput.value.trim();
        if (!text || state.loading) return;


        // "Talk to a human" phrases open the team form instead of asking the bot
        if (cfg.escalationEnabled && cfg.escalationTriggerKeyword) {
            if (asksForHuman(text)) {
                appendMessage('user', text);
                state.history.push({ role: 'user', content: text });
                chatInput.value   = '';
                chatSend.disabled = true;
                autoResize();
                openTeamForm('');
                return;
            }
        }

        appendMessage('user', text);
        state.history.push({ role: 'user', content: text });

        chatInput.value    = '';
        chatSend.disabled  = true;
        autoResize();
        showTyping();
        setLoading(true);

        sendChat(text, '');
    }

    function sendChat(text, focusIds) {
        const recaptchaEnabled = dskhChatbot.recaptchaEnabled === '1';
        const siteKey          = dskhChatbot.recaptchaSiteKey || '';

        function doSend(token) {
            const fd = new FormData();
            fd.append('action',     'dskh_message');
            fd.append('nonce',      dskhChatbot.nonce);
            fd.append('message',    text);
            fd.append('history',    JSON.stringify(state.history.slice(0, -1)));
            fd.append('session_id', state.sessionId);
            fd.append('page_url',   window.location.pathname);
            if (focusIds) fd.append('focus_ids', focusIds);
            if (token) fd.append('recaptcha_token', token);

            fetch(dskhChatbot.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(r => r.json())
                .then(data => {
                    removeTyping();
                    setLoading(false);

                    if (data.success && data.data && data.data.message) {
                        const reply = data.data.message;
                        appendMessage('assistant', reply);
                        state.history.push({ role: 'assistant', content: reply });
                        if (data.data.answered === false || data.data.fallback) offerTeamForm(text);
                    } else {
                        const msg = (data.data && (data.data.message || data.data.error))
                            || 'Something went wrong. Please try again or contact us directly.';
                        appendMessage('assistant', msg);
                    }
                })
                .catch(() => {
                    removeTyping();
                    setLoading(false);
                    appendMessage('assistant', 'Unable to connect. Please try again or contact us directly.');
                });
        }

        if (recaptchaEnabled && siteKey && typeof grecaptcha !== 'undefined') {
            grecaptcha.ready(function () {
                grecaptcha.execute(siteKey, { action: 'chat' })
                    .then(function (token) { doSend(token); })
                    .catch(function () { doSend(''); });
            });
        } else {
            doSend('');
        }
    }


    // ── Render Helpers ────────────────────────────────────────────────────
    function formatMessage(text) {
        // Escape HTML first
        let s = escHtml(text);
        // Convert URLs to clickable links
        s = s.replace(/(https?:\/\/[^\s<>"]+)/g, '<a href="$1" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;">$1</a>');
        // Convert phone numbers to sms: links (formats: 123-456-7890, (123) 456-7890, +1xxxxxxxxxx, 10-digit)
        s = s.replace(/(\+?1?[\s.-]?\(?\d{3}\)?[\s.-]?\d{3}[\s.-]?\d{4})/g, function(match) {
            const digits = match.replace(/\D/g, '');
            return '<a href="sms:' + digits + '" style="color:inherit;text-decoration:underline;">' + match + '</a>';
        });
        // Convert newlines to <br>
        s = s.replace(/\n/g, '<br>');
        return s;
    }

    function appendMessage(role, content) {
        const row    = document.createElement('div');
        row.className = 'slb-message-row slb-' + (role === 'user' ? 'user' : 'bot');

        const bubble = document.createElement('div');
        bubble.className = 'slb-message-bubble';
        if (role === 'user') {
            bubble.textContent = content; // user input stays plain for safety
        } else {
            bubble.innerHTML = formatMessage(content); // bot responses get link formatting
        }

        row.appendChild(bubble);
        chatMessages.appendChild(row);
        chatMessages.scrollTop = chatMessages.scrollHeight;

        if (!state.chatOpen && role !== 'user') {
            fabBadge.classList.add('slb-visible');
        }
    }

    function showTyping() {
        const row    = document.createElement('div');
        row.className = 'slb-message-row slb-bot';
        row.id        = 'slb-typing-row';

        const bubble = document.createElement('div');
        bubble.className = 'slb-message-bubble slb-typing-indicator';
        bubble.innerHTML  = '<span></span><span></span><span></span>';
        bubble.setAttribute('aria-label', 'Assistant is typing');

        row.appendChild(bubble);
        chatMessages.appendChild(row);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    function removeTyping() {
        const el = document.getElementById('slb-typing-row');
        if (el) el.remove();
    }

    function setLoading(v) {
        state.loading     = v;
        chatSend.disabled = v || chatInput.value.trim() === '';
        chatInput.disabled = v;
    }

    function autoResize() {
        chatInput.style.height = 'auto';
        chatInput.style.height = Math.min(chatInput.scrollHeight, 100) + 'px';
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }



    // ── White label ───────────────────────────────────────────────────────
    function applyAttribution() {
        if (!cfg.whiteLabelEnabled) return;
        const el = document.getElementById('slb-chat-footer-note');
        if (el) el.style.display = 'none';
    }

    // ── Channel gate — hide FAB if no channels are enabled ───────────────
    function checkChannels() {
        const anyOn = cfg.showSms || cfg.showEmail || cfg.showFaq || cfg.showChat;
        if (!anyOn) {
            const root = document.getElementById('slb-fab-root');
            if (root) root.style.display = 'none';
        }
    }

        // ── Boot ─────────────────────────────────────────────────────────────
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }


    // ── Transcript Download ───────────────────────────────────────────────
    function downloadTranscript() {
        if (!state.history || state.history.length === 0) {
            return;
        }
        const lines = [];
        const name  = dskhChatbot.chatbotName || 'AI Assistant';
        const site  = window.location.hostname;
        const date  = new Date().toLocaleString();

        lines.push('Conversation Transcript');
        lines.push('Site: ' + site);
        lines.push('Date: ' + date);
        lines.push('Session: ' + state.sessionId);
        lines.push('');
        lines.push('=' .repeat(50));
        lines.push('');

        state.history.forEach(function(msg) {
            const speaker = msg.role === 'user' ? 'You' : name;
            // Strip <customer_message> tags if present
            const text = msg.content.replace(/<\/?customer_message>/g, '').trim();
            lines.push('[' + speaker + ']');
            lines.push(text);
            lines.push('');
        });

        lines.push('=' .repeat(50));
        lines.push('Powered by SLB FrontDesk Chat — Spartan Logic Builders');

        const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href     = url;
        a.download = 'chat-transcript-' + state.sessionId.slice(0, 8) + '.txt';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }


    // ── Send this to our team ─────────────────────────────────────────────

    const PILL = 'background:#fff;border:1px solid #cbd5e1;border-radius:16px;padding:6px 14px;font-size:12px;color:#334155;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;';

    function asksForHuman(text) {
        return ['talk to a human', 'speak to someone', 'real person', 'live agent', 'human agent', 'speak with a person', 'actual person']
            .some(function (kw) { return text.toLowerCase().includes(kw); });
    }

    function lastQuestion() {
        const asked = state.history.filter(function (m) { return m.role === 'user' && !asksForHuman(m.content); });
        return asked.length ? asked[asked.length - 1].content : '';
    }

    function addRow(id, child) {
        document.getElementById(id)?.remove();
        const row = document.createElement('div');
        row.className = 'slb-message-row slb-bot';
        row.id = id;
        row.appendChild(child);
        chatMessages.appendChild(row);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        return row;
    }

    function offerTeamForm(question) {
        const box = document.createElement('div');
        box.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;';
        if (cfg.escalationEnabled && cfg.escalationTriggerFallback) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = 'Send this to our team';
            btn.style.cssText = PILL;
            btn.addEventListener('click', function () {
                document.getElementById('slb-team-offer')?.remove();
                openTeamForm(question);
            });
            box.appendChild(btn);
        }
        if (box.children.length) addRow('slb-team-offer', box);
    }


    function openTeamForm(question) {
        const FIELD = 'width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;font-family:inherit;margin:0 0 8px;color:#1a2533;background:#fff;';
        const labels = { email: 'Email', sms: 'Text message', phone: 'Phone call' };
        const form = document.createElement('form');
        form.className = 'slb-message-bubble';
        form.noValidate = true;
        form.style.width = '100%';

        const title = document.createElement('div');
        title.textContent = 'Send a message to our team';
        title.style.cssText = 'font-weight:700;font-size:13px;margin-bottom:8px;';
        form.appendChild(title);

        function field(tag, label, props) {
            const el = document.createElement(tag);
            Object.assign(el, props);
            el.setAttribute('aria-label', label);
            el.style.cssText = FIELD;
            form.appendChild(el);
            return el;
        }

        const name = field('input', 'Your name', { type: 'text', placeholder: 'Your name', autocomplete: 'name', maxLength: 100 });
        let channel = null;
        if (cfg.escalationChannels.length > 1) {
            channel = field('select', 'How should we reply?', {});
            cfg.escalationChannels.forEach(function (ch) {
                channel.add(new Option('Reply by: ' + (labels[ch] || ch), ch));
            });
        }
        const contact = field('input', 'Your email', { maxLength: 200 });
        function chosen() { return channel ? channel.value : cfg.escalationChannels[0]; }
        function syncContact() {
            const isEmail = chosen() === 'email';
            contact.type = isEmail ? 'email' : 'tel';
            contact.autocomplete = isEmail ? 'email' : 'tel';
            contact.placeholder = isEmail ? 'Your email' : 'Your phone number';
            contact.setAttribute('aria-label', contact.placeholder);
        }
        syncContact();
        if (channel) channel.addEventListener('change', function () { contact.value = ''; syncContact(); });

        const message = field('textarea', 'Your message', { placeholder: 'How can we help?', rows: 3, maxLength: 2000, value: question || '' });
        message.style.resize = 'vertical';

        const error = document.createElement('div');
        error.setAttribute('role', 'alert');
        error.style.cssText = 'color:#dc2626;font-size:12px;margin-bottom:8px;display:none;';
        form.appendChild(error);

        const send = document.createElement('button');
        send.type = 'submit';
        send.textContent = 'Send';
        send.style.cssText = 'background:' + cfg.headerColor + ';color:#fff;border:none;border-radius:8px;padding:8px 18px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.textContent = 'Cancel';
        cancel.style.cssText = 'background:none;border:none;color:#64748b;font-size:12px;cursor:pointer;font-family:inherit;margin-left:8px;';
        form.append(send, cancel);

        const row = addRow('slb-team-form', form);
        cancel.addEventListener('click', function () { row.remove(); chatInput.focus(); });
        // A plain focus() scrolls only far enough to show the first field.
        name.focus({ preventScroll: true });
        chatMessages.scrollTo({ top: chatMessages.scrollHeight, behavior: 'instant' });

        function fail(text) {
            error.textContent = text;
            error.style.display = 'block';
            send.disabled = false;
            send.textContent = 'Send';
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            error.style.display = 'none';
            const value = contact.value.trim();
            if (!name.value.trim()) { fail('Please enter your name.'); name.focus(); return; }
            if (chosen() === 'email' ? !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) : value.replace(/\D/g, '').length < 7) {
                fail(chosen() === 'email' ? 'Please enter a valid email address.' : 'Please enter a valid phone number.');
                contact.focus();
                return;
            }
            if (!message.value.trim()) { fail('Please enter a message.'); message.focus(); return; }

            send.disabled = true;
            send.textContent = 'Sending…';
            const fd = new FormData();
            fd.append('action',          'dskh_escalate');
            fd.append('nonce',           dskhChatbot.nonce);
            fd.append('session_id',      state.sessionId);
            fd.append('page_url',        window.location.pathname);
            fd.append('visitor_name',    name.value.trim());
            fd.append('visitor_channel', chosen());
            fd.append('visitor_contact', value);
            fd.append('visitor_message', message.value.trim());
            fd.append('history',         JSON.stringify(state.history));

            fetch(dskhChatbot.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.success) {
                        fail((data && data.data && data.data.error) || 'Your message could not be sent. Please try again.');
                        return;
                    }
                    row.remove();
                    appendMessage('assistant', 'Thanks, ' + name.value.trim() + '. Your message was sent. ' + (data.data.auto_reply || cfg.escalationAutoReply));
                })
                .catch(function () { fail('Unable to connect. Please try again.'); });
        });
    }

    // Expose to inline onclick
    window.slbChatWidget = {
        downloadTranscript,
    };

})();
