<?php
/**
 * DSKH_Ajax
 *
 * Front-end AJAX handler for the DeskHub widget.
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Ajax {

    const VISITOR_HOURLY_LIMIT = 100;
    const TEAM_HOURLY_LIMIT    = 5;

    public static function init(): void {
        add_action( 'wp_ajax_nopriv_dskh_message',  [ __CLASS__, 'handle_message' ] );
        add_action( 'wp_ajax_dskh_message',          [ __CLASS__, 'handle_message' ] );
        add_action( 'wp_ajax_nopriv_dskh_escalate', [ __CLASS__, 'handle_escalate' ] );
        add_action( 'wp_ajax_dskh_escalate',         [ __CLASS__, 'handle_escalate' ] );
        add_action( 'wp_enqueue_scripts',                     [ __CLASS__, 'enqueue_widget' ] );
    }

    // ── Message handler ────────────────────────────────────────────────────

    public static function handle_message(): void {
        if ( ! check_ajax_referer( 'dskh_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'error' => 'Invalid nonce.' ], 403 );
        }


        $user_message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
        if ( empty( $user_message ) ) {
            wp_send_json_error( [ 'error' => 'Empty message.' ], 400 );
        }

        $history_raw = wp_unslash( $_POST['history'] ?? '[]' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded; each message sanitized when appended to prompt
        $history     = is_string( $history_raw ) ? json_decode( $history_raw, true ) : [];
        if ( ! is_array( $history ) ) $history = [];

        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        if ( $session_id && ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $session_id ) ) {
            $session_id = '';
        }
        $page_url   = sanitize_text_field( wp_unslash( $_POST['page_url']   ?? '' ) );

        // KB-only mode — skip the AI entirely
        if ( DSKH_Settings::get( 'kb_only_mode', '0' ) === '1' ) {
            $kb_msg   = self::kb_only_answer( $user_message );
            $answered = $kb_msg !== self::kb_fallback();
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log( $session_id, 0, 0, $user_message, $kb_msg, $answered, $page_url );
            }
            wp_send_json_success( [ 'message' => $kb_msg, 'answered' => $answered ] );
            return;
        }


        // Global rate / cost limit check
        $limit_status = class_exists( 'DSKH_Usage' ) ? DSKH_Usage::check_limit() : 'disabled';

        if ( $limit_status === 'exceeded' ) {
            wp_send_json_success( [ 'message' => self::unavailable_message(), 'fallback' => true ] );
            return;
        }

        if ( ! DSKH_Settings::ai_key_is_set() ) {
            $fallback_msg = self::kb_fallback();
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log( $session_id, 0, 0, $user_message, $fallback_msg, ! self::is_deflection( $fallback_msg ), $page_url );
            }
            wp_send_json_success( [ 'message' => $fallback_msg, 'fallback' => true ] );
            return;
        }

        if ( self::visitor_limit_reached( 'ip', (int) apply_filters( 'dskh_visitor_hourly_limit', self::VISITOR_HOURLY_LIMIT ) ) ) {
            wp_send_json_success( [ 'message' => self::unavailable_message(), 'fallback' => true ] );
            return;
        }

        $focus_ids = array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['focus_ids'] ?? '' ) ) ) ) ), 0, 3 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at top of handler
        $result    = DSKH::send_message( $user_message, $history, $focus_ids );

        if ( $result['success'] ) {
            $answered = $result['answered'] ?? ! self::is_deflection( $result['message'] );
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log(
                    $session_id,
                    $result['input_tokens']  ?? 0,
                    $result['output_tokens'] ?? 0,
                    $user_message,
                    $result['message'],
                    $answered,
                    $page_url
                );
                DSKH_Usage::maybe_send_alert();
            }
            wp_send_json_success( [ 'message' => $result['message'], 'answered' => $answered, 'suggestions' => $result['suggestions'] ?? [] ] );
        } elseif ( current_user_can( DSKH_Settings::get_admin_capability() ) ) {
            // Only admins see the provider's own error (billing, key, model); visitors get the fallback message.
            wp_send_json_error( [ 'error' => $result['error'] ] );
        } else {
            wp_send_json_success( [ 'message' => self::unavailable_message(), 'fallback' => true ] );
        }
    }

    private static function unavailable_message(): string {
        if ( DSKH_Settings::get( 'rate_fallback_mode', 'message' ) === 'kb' ) {
            return self::kb_fallback();
        }
        $msg = DSKH_Settings::get( 'rate_fallback_msg', 'Our chat assistant is temporarily unavailable. Please contact us directly for help.' );
        return str_replace( '[PHONE]', DSKH_Settings::get_support_phone(), $msg );
    }

    // Counts requests per IP per clock hour. Only a hash of the IP is kept.
    private static function visitor_limit_reached( string $bucket, int $limit ): bool {
        $ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ), FILTER_VALIDATE_IP );
        if ( $limit <= 0 || ! $ip ) return false;

        $key   = 'dskh_' . $bucket . '_' . substr( wp_hash( $ip ), 0, 20 ) . '_' . gmdate( 'YmdH' );
        $count = (int) get_transient( $key );
        if ( $count >= $limit ) return true;

        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
        return false;
    }

    private static function is_deflection( string $reply ): bool {
        $lower = strtolower( $reply );
        $phrases = [
            "don't know", "dont know", "not sure", "i'm not sure", "i am not sure",
            "unable to help", "can't help", "cannot help",
            "contact us", "contact support", "contact us directly",
            "reach out", "please contact", "call us",
            "i don't have", "i do not have", "no information",
            "outside my knowledge", "not in my knowledge",
            "not covered", "don't have that information",
        ];
        foreach ( $phrases as $phrase ) {
            if ( str_contains( $lower, $phrase ) ) return true;
        }
        return false;
    }

    private static function kb_fallback(): string {
        $custom = trim( DSKH_Settings::get( 'kb_fallback_msg', '' ) );
        if ( $custom ) {
            $phone = DSKH_Settings::get_support_phone();
            $email = DSKH_Settings::get( 'fab_email', '' );
            $custom = str_replace( '[PHONE]', $phone ?: '', $custom );
            $custom = str_replace( '[EMAIL]', $email ?: '', $custom );
            return $custom;
        }
        $phone = DSKH_Settings::get_support_phone();
        $email = DSKH_Settings::get( 'fab_email', '' );
        $msg   = "I couldn't find an answer to that in our knowledge base.";
        $contact = [];
        if ( $phone && $phone !== '[SUPPORT NUMBER]' ) $contact[] = $phone;
        if ( $email ) $contact[] = $email;
        if ( $contact ) {
            $msg .= ' Please contact us at ' . implode( ' or ', $contact ) . ' for help.';
        } else {
            $msg .= ' Please contact us directly for help.';
        }
        return $msg;
    }

    private static function kb_only_answer( string $user_message ): string {
        $faqs    = class_exists( 'DSKH_Training' ) ? DSKH_Training::load_faqs() : [];
        $q_lower = strtolower( $user_message );

        $stop = [ 'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
                  'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could',
                  'should', 'may', 'might', 'can', 'i', 'you', 'we', 'they', 'he', 'she',
                  'it', 'my', 'your', 'our', 'their', 'what', 'how', 'when', 'where',
                  'why', 'who', 'which', 'this', 'that', 'these', 'those', 'to', 'of',
                  'in', 'on', 'at', 'for', 'with', 'about', 'and', 'or', 'not', 'no' ];

        $words = array_values( array_filter(
            preg_split( '/\W+/u', $q_lower ) ?: [],
            fn( $w ) => strlen( $w ) > 2 && ! in_array( $w, $stop, true )
        ) );

        $best_score  = 0;
        $best_answer = '';

        foreach ( $faqs as $faq ) {
            if ( empty( $faq['q'] ) || empty( $faq['a'] ) ) continue;

            // Exact question match (case-insensitive)
            if ( strtolower( trim( $faq['q'] ) ) === $q_lower ) {
                return $faq['a'];
            }

            $faq_words = array_filter(
                preg_split( '/\W+/u', strtolower( $faq['q'] ) ) ?: [],
                fn( $w ) => strlen( $w ) > 2 && ! in_array( $w, $stop, true )
            );
            $score = count( array_intersect( $words, $faq_words ) );
            if ( $score > $best_score ) {
                $best_score  = $score;
                $best_answer = $faq['a'];
            }
        }

        return ( $best_score >= 1 && $best_answer ) ? $best_answer : self::kb_fallback();
    }

    // ── Send this to our team ──────────────────────────────────────────────

    public static function handle_escalate(): void {
        if ( ! check_ajax_referer( 'dskh_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'error' => 'This page has expired. Please refresh it and try again.' ], 403 );
        }
        if ( DSKH_Settings::get( 'escalation_enabled', '0' ) !== '1' ) {
            wp_send_json_error( [ 'error' => 'This form is not available right now.' ], 400 );
        }

        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $session_id ) ) {
            $session_id = '';
        }
        $page_url = sanitize_text_field( wp_unslash( $_POST['page_url']           ?? '' ) );
        $name     = sanitize_text_field( wp_unslash( $_POST['visitor_name']       ?? '' ) );
        $channel  = sanitize_key( wp_unslash( $_POST['visitor_channel']           ?? '' ) );
        $contact  = sanitize_text_field( wp_unslash( $_POST['visitor_contact']    ?? '' ) );
        $message  = sanitize_textarea_field( wp_unslash( $_POST['visitor_message'] ?? '' ) );
        $history  = wp_unslash( $_POST['history'] ?? '[]' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; each message is sanitized in build_transcript()
        $history  = is_string( $history ) ? json_decode( $history, true ) : [];

        if ( ! in_array( $channel, explode( ',', DSKH_Settings::get( 'escalation_channels', 'email' ) ), true ) ) {
            wp_send_json_error( [ 'error' => 'Please choose how we should contact you.' ], 400 );
        }
        if ( $name === '' || $message === '' ) {
            wp_send_json_error( [ 'error' => 'Please enter your name and message.' ], 400 );
        }
        if ( $channel === 'email' && ! is_email( $contact ) ) {
            wp_send_json_error( [ 'error' => 'Please enter a valid email address.' ], 400 );
        }
        $digits = strlen( preg_replace( '/\D/', '', $contact ) );
        if ( $channel !== 'email' && ( $digits < 7 || $digits > 15 ) ) {
            wp_send_json_error( [ 'error' => 'Please enter a valid phone number.' ], 400 );
        }
        if ( self::visitor_limit_reached( 'team', self::TEAM_HOURLY_LIMIT ) ) {
            wp_send_json_error( [ 'error' => 'Too many requests. Please try again in an hour.' ], 429 );
        }

        $transcript = self::build_transcript( is_array( $history ) ? $history : [] );
        $lead_id    = DSKH_Lead_Capture::save( $session_id, $name, $channel === 'email' ? $contact : '', $page_url, [
            'phone'      => $channel === 'email' ? '' : $contact,
            'contact_by' => $channel,
            'source'     => 'escalation',
            'message'    => $message,
            'transcript' => $transcript,
        ] );
        if ( $lead_id < 1 ) {
            wp_send_json_error( [ 'error' => 'Your message could not be sent. Please try again.' ], 500 );
        }

        $labels  = [ 'email' => 'Email', 'sms' => 'Text/SMS', 'phone' => 'Phone call' ];
        $site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $body    = "A visitor asked your team for help.\n\n"
                 . "Name:     {$name}\n"
                 . "Reply by: {$labels[ $channel ]} - {$contact}\n"
                 . "Page:     {$page_url}\n\n"
                 . "Message:\n{$message}\n"
                 . ( $transcript !== '' ? "\n--- Chat transcript ---\n{$transcript}\n" : '' )
                 . "\n- DeskHub";
        $headers = $channel === 'email' ? [ 'Reply-To: ' . $contact ] : [];
        $to      = array_filter( array_map( 'trim', explode( ',', DSKH_Settings::get( 'escalation_notify_email', '' ) ) ), 'is_email' );
        foreach ( $to ?: [ get_option( 'admin_email' ) ] as $address ) {
            wp_mail( $address, "[{$site}] Chat message from {$name}", $body, $headers );
        }


        wp_send_json_success( [ 'auto_reply' => DSKH_Settings::get( 'escalation_auto_reply', 'We will reply within 24 hours.' ) ] );
    }

    private static function build_transcript( array $history ): string {
        $bot   = DSKH_Settings::get( 'chatbot_name', 'AI Assistant' );
        $lines = [];
        foreach ( array_slice( $history, -40 ) as $msg ) {
            if ( ! is_array( $msg ) || ! is_string( $msg['content'] ?? null ) ) continue;
            $speaker = ( $msg['role'] ?? '' ) === 'user' ? 'Visitor' : $bot;
            $lines[] = "[{$speaker}] " . sanitize_textarea_field( mb_substr( $msg['content'], 0, 4000 ) );
        }
        return implode( "\n", $lines );
    }

    // ── Widget enqueue ─────────────────────────────────────────────────────

    public static function enqueue_widget(): void {
        if ( ! DSKH_Settings::fab_enabled() ) return;

        $exclude = DSKH_Settings::get( 'widget_exclude_pages', '' );
        if ( $exclude ) {
            $excluded_ids = array_map( 'intval', explode( ',', $exclude ) );
            if ( in_array( get_the_ID(), $excluded_ids, true ) ) return;
        }

        $plugin_url = DSKH_PLUGIN_URL;
        $version    = DSKH_VERSION;

        wp_enqueue_style(  'dskh-chatbot', $plugin_url . 'assets/dskh-chatbot.css', [], $version );
        wp_enqueue_script( 'dskh-chatbot', $plugin_url . 'assets/dskh-chatbot.js',  [], $version, true );


        $fab_email = DSKH_Settings::get( 'fab_email', '' );
        if ( ! $fab_email ) $fab_email = DSKH_Settings::get_email_reply_to();


        wp_localize_script( 'dskh-chatbot', 'dskhChatbot', [
            'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
            'nonce'              => wp_create_nonce( 'dskh_nonce' ),
            'iconUrl'            => DSKH_Settings::get_widget_icon_url(),
            'greeting'           => DSKH_Settings::get( 'widget_greeting' ),
            'position'           => DSKH_Settings::get( 'widget_position', 'bottom-right' ),
            'chatbotName'        => DSKH_Settings::get( 'chatbot_name', 'AI Assistant' ),
            'smsNumber'          => DSKH_Settings::get_support_phone(),
            'fabColor'           => DSKH_Settings::get( 'fab_color',           '#1a3a5c' ),
            'headerColor'        => DSKH_Settings::get( 'widget_header_color', '#1a3a5c' ),
            'userBubbleColor'    => DSKH_Settings::get( 'widget_user_bubble',  '#1a3a5c' ),
            'botBubbleColor'     => DSKH_Settings::get( 'widget_bot_bubble',   '#ffffff' ),
            'userTextColor'      => DSKH_Settings::get( 'widget_user_text',    '#ffffff' ),
            'botTextColor'       => DSKH_Settings::get( 'widget_bot_text',     '#1a2533' ),
            'fabEmail'           => $fab_email,
            'fabFaqUrl'          => DSKH_Settings::get( 'fab_faq_url', '' ),
            'showSms'            => DSKH_Settings::get( 'fab_show_sms',   '1' ),
            'showEmail'          => DSKH_Settings::get( 'fab_show_email', '1' ),
            'showFaq'            => DSKH_Settings::get( 'fab_show_faq',   '1' ),
            'showChat'           => DSKH_Settings::get( 'fab_show_chat',  '1' ),
            'icon_chat'          => DSKH_Settings::get( 'icon_chat',  'bubble' ),
            'icon_sms'           => DSKH_Settings::get( 'icon_sms',   'message' ),
            'icon_email'         => DSKH_Settings::get( 'icon_email', 'envelope' ),
            'icon_faq'           => DSKH_Settings::get( 'icon_faq',   'question' ),
            'color_chat'         => DSKH_Settings::get( 'color_chat',  '#1a3a5c' ),
            'color_sms'          => DSKH_Settings::get( 'color_sms',   '#16a34a' ),
            'color_email'        => DSKH_Settings::get( 'color_email', '#2563eb' ),
            'color_faq'          => DSKH_Settings::get( 'color_faq',   '#7c3aed' ),
            'icon_padding'       => DSKH_Settings::get( 'icon_padding', '12' ),

            // Send this to our team
            'escalationEnabled'         => DSKH_Settings::get( 'escalation_enabled', '0' ),
            'escalationTriggerFallback' => DSKH_Settings::get( 'escalation_trigger_fallback', '1' ),
            'escalationTriggerKeyword'  => DSKH_Settings::get( 'escalation_trigger_keyword', '1' ),
            'escalationChannels'        => DSKH_Settings::get( 'escalation_channels', 'email' ),
            'escalationAutoReply'       => DSKH_Settings::get( 'escalation_auto_reply', '' ),
        ] );
    }
}
