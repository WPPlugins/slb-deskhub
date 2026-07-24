<?php
/**
 * DSKH_Ajax
 *
 * Front-end AJAX handler for the DeskHub widget.
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Ajax {

    public static function init(): void {
        add_action( 'wp_ajax_nopriv_dskh_message',  [ __CLASS__, 'handle_message' ] );
        add_action( 'wp_ajax_dskh_message',          [ __CLASS__, 'handle_message' ] );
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
        $history     = json_decode( $history_raw, true );
        if ( ! is_array( $history ) ) $history = [];

        $session_id = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
        if ( $session_id && ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $session_id ) ) {
            $session_id = '';
        }
        $page_url   = sanitize_text_field( wp_unslash( $_POST['page_url']   ?? '' ) );

        // KB-only mode — skip Claude API entirely
        if ( DSKH_Settings::get( 'kb_only_mode', '0' ) === '1' ) {
            $kb_msg = self::kb_only_answer( $user_message );
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log( $session_id, 0, 0, $user_message, $kb_msg, ! self::is_deflection( $kb_msg ), $page_url );
            }
            wp_send_json_success( [ 'message' => $kb_msg ] );
            return;
        }


        // Global rate / cost limit check
        $limit_status = class_exists( 'DSKH_Usage' ) ? DSKH_Usage::check_limit() : 'disabled';

        if ( $limit_status === 'exceeded' ) {
            $fallback_mode = DSKH_Settings::get( 'rate_fallback_mode', 'message' );

            if ( $fallback_mode === 'kb' ) {
                wp_send_json_success( [ 'message' => self::kb_fallback(), 'fallback' => true ] );
                return;
            }

            $msg = DSKH_Settings::get( 'rate_fallback_msg', 'Our chat assistant is temporarily unavailable. Please contact us directly for help.' );
            $msg = str_replace( '[PHONE]', DSKH_Settings::get_support_phone(), $msg );
            wp_send_json_success( [ 'message' => $msg, 'fallback' => true ] );
            return;
        }

        if ( ! DSKH_Settings::anthropic_key_is_set() ) {
            $fallback_msg = self::kb_fallback();
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log( $session_id, 0, 0, $user_message, $fallback_msg, ! self::is_deflection( $fallback_msg ), $page_url );
            }
            wp_send_json_success( [ 'message' => $fallback_msg, 'fallback' => true ] );
            return;
        }

        $result = DSKH::send_message( $user_message, $history );

        if ( $result['success'] ) {
            if ( class_exists( 'DSKH_Usage' ) ) {
                DSKH_Usage::log(
                    $session_id,
                    $result['input_tokens']  ?? 0,
                    $result['output_tokens'] ?? 0,
                    $user_message,
                    $result['message'],
                    ! self::is_deflection( $result['message'] ),
                    $page_url
                );
                DSKH_Usage::maybe_send_alert();
            }
            wp_send_json_success( [ 'message' => $result['message'] ] );
        } else {
            wp_send_json_error( [ 'error' => $result['error'] ] );
        }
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
            'whiteLabelEnabled'  => $pro ? DSKH_Settings::get( 'white_label_enabled', '0' ) : '0',
        ] );
    }
}
