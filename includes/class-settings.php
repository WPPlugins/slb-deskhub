<?php
/**
 * DSKH_Settings
 *
 * Manages all DeskHub settings stored in wp_options.
 * Developed by Spartan Logic Builders.
 *
 * Option key:
 *   dskh_settings — JSON object of all chatbot settings
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Settings {

    const OPTION_SETTINGS = 'dskh_settings';

    // ── Default values ─────────────────────────────────────────────────────

    public static function get_defaults(): array {
        return [
            // Chatbot widget identity
            'chatbot_name'         => 'AI Assistant',
            'support_phone'        => '',
            'widget_enabled'       => '0',
            'widget_position'      => 'bottom-right',
            'widget_greeting'      => 'Hi there! 👋 I\'m here to help. What can I assist you with today?',
            'widget_exclude_pages' => '',
            'widget_icon_id'       => '',
            'offline_message'      => 'We\'re currently unavailable. Please check back during our regular hours or contact us directly.',

            // Widget color palette
            'fab_color'            => '#1a3a5c',

            // FAB contact channels — all off by default until configured
            'fab_email'            => '',
            'fab_faq_url'          => '',
            'fab_show_sms'         => '0',
            'fab_show_email'       => '0',
            'fab_show_faq'         => '0',
            'fab_show_chat'        => '0',
            'icon_chat'            => 'bubble',
            'icon_sms'             => 'message',
            'icon_email'           => 'envelope',
            'icon_faq'             => 'question',
            'color_chat'           => '#1a3a5c',
            'color_sms'            => '#16a34a',
            'color_email'          => '#2563eb',
            'color_faq'            => '#7c3aed',
            'icon_padding'         => '12',

            // Chatbot model & behaviour
            'ai_provider'          => 'anthropic', // anthropic | openai | gemini
            'chatbot_model'        => 'auto',   // tier: auto = fast, sonnet = higher quality, opus = best
            'max_tokens'           => '512',
            'history_turns'        => '4',


            // Rate limiting
            'rate_limit_enabled'   => '0',
            'rate_limit_period'    => 'monthly',
            'rate_limit_usd'       => '',
            'rate_alert_pct'       => '50',
            'rate_alert_email'     => '',
            'rate_fallback_mode'   => 'message',
            'rate_fallback_msg'    => 'Our chat assistant is temporarily unavailable. Please contact us directly for help.',
            'kb_fallback_msg'      => '',


            // Reporting
            'report_enabled'          => '0',
            'report_frequency'        => 'weekly',
            'report_time'             => '03:00',
            'report_email'            => '',
            'log_retention_days'      => '90',
            'report_fields'           => 'volume,unanswered,topics,cost,sessions,peak,new_questions',


            // Response style — controls max_tokens as % of ceiling
            'response_style'           => 'balanced',  // short|concise|balanced|detailed|professor


            // Send this to our team
            'escalation_enabled'          => '0',
            'escalation_trigger_fallback' => '1',
            'escalation_trigger_keyword'  => '1',
            'escalation_channels'         => 'email',
            'escalation_notify_email'     => '',
            'escalation_auto_reply'       => 'We will reply within 24 hours.',


            // KB-only mode — bypass Claude API, answer from FAQs only
            'kb_only_mode'             => '0',
        ];
    }

    // ── Load ───────────────────────────────────────────────────────────────

    public static function get_all(): array {
        $saved = get_option( self::OPTION_SETTINGS, '' );
        $saved = $saved ? json_decode( $saved, true ) : [];
        return array_merge( self::get_defaults(), is_array( $saved ) ? $saved : [] );
    }

    public static function get( string $key, $fallback = '' ) {
        $all = self::get_all();
        return $all[ $key ] ?? $fallback;
    }

    // ── Save ───────────────────────────────────────────────────────────────

    public static function save( array $data ): bool {
        $defaults = self::get_defaults();
        $clean    = [];

        foreach ( $defaults as $key => $default ) {
            if ( ! isset( $data[ $key ] ) ) {
                $clean[ $key ] = $default;
                continue;
            }
            $clean[ $key ] = match( $key ) {
                'widget_enabled',
                'fab_show_sms',
                'fab_show_email',
                'fab_show_faq',
                'fab_show_chat',
                'rate_limit_enabled',
                'report_enabled',
                'escalation_enabled',
                'escalation_trigger_fallback',
                'escalation_trigger_keyword',
                'kb_only_mode'                  => $data[ $key ] ? '1' : '0',

                'ai_provider'                  => isset( DSKH_AI::PROVIDERS[ $data[ $key ] ] ) ? $data[ $key ] : 'anthropic',



                'widget_icon_id'               => absint( $data[ $key ] ),

                'widget_greeting',
                'rate_fallback_msg'            => sanitize_textarea_field( $data[ $key ] ),
                'kb_fallback_msg'              => sanitize_textarea_field( $data[ $key ] ),


                'chatbot_model'                => 'auto',

                'max_tokens'                   => in_array( $data[ $key ], [ '256', '512', '1024', '2048' ], true )
                                                    ? $data[ $key ] : '512',

                'history_turns'                => '4',


                'log_retention_days'           => '30',

                'widget_exclude_pages'         => sanitize_text_field( $data[ $key ] ),



                'response_style'               => in_array( $data[ $key ], [ 'concise', 'balanced' ], true )
                                                    ? $data[ $key ] : 'balanced',


                'escalation_channels'          => implode( ',', array_filter(
                                                    array_map( 'trim', explode( ',', $data[ $key ] ) ),
                                                    fn( $v ) => in_array( $v, [ 'email', 'sms', 'phone' ], true )
                                                ) ) ?: 'email',

                'report_fields'                => sanitize_text_field( $data[ $key ] ),

                // Color fields — validate hex
                'fab_color',
                'color_chat',
                'color_sms',
                'color_email',
                'color_faq'                    => preg_match( '/^#[0-9a-fA-F]{3,8}$/', $data[ $key ] )
                                                    ? sanitize_text_field( $data[ $key ] ) : $default,

                default                        => sanitize_text_field( $data[ $key ] ),
            };
        }

        return update_option( self::OPTION_SETTINGS, wp_json_encode( $clean ) );
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    public static function get_support_phone(): string {
        $from_db = self::get( 'support_phone' );
        if ( ! empty( $from_db ) ) return $from_db;
        if ( defined( 'DSKH_SUPPORT_PHONE' ) && DSKH_SUPPORT_PHONE ) return DSKH_SUPPORT_PHONE;
        return '[SUPPORT NUMBER]';
    }

    public static function get_admin_capability(): string {
        $cap = self::get( 'admin_capability', 'manage_options' );
        return in_array( $cap, self::allowed_capabilities(), true ) ? $cap : 'manage_options';
    }

    private static function allowed_capabilities(): array {
        return [ 'manage_options', 'manage_woocommerce', 'edit_others_posts', 'publish_posts' ];
    }

    // ── AI provider API keys ───────────────────────────────────────────────
    // An empty $provider means the one currently selected.

    public static function get_ai_api_key( string $provider = '' ): string {
        if ( self::ai_key_via_config( $provider ) ) {
            return (string) constant( DSKH_AI::info( $provider )['constant'] );
        }
        $stored = get_option( DSKH_AI::info( $provider )['key_option'], '' );
        return $stored ? DSKH_Crypto::decrypt( (string) $stored ) : '';
    }

    public static function save_ai_api_key( string $provider, string $raw_key ): bool {
        return update_option( DSKH_AI::info( $provider )['key_option'], DSKH_Crypto::encrypt( $raw_key ) );
    }

    public static function ai_key_is_set( string $provider = '' ): bool {
        return self::ai_key_via_config( $provider ) || ! empty( get_option( DSKH_AI::info( $provider )['key_option'], '' ) );
    }

    public static function ai_key_via_config( string $provider = '' ): bool {
        $constant = DSKH_AI::info( $provider )['constant'];
        return defined( $constant ) && (bool) constant( $constant );
    }

    // ── reCAPTCHA secret key ───────────────────────────────────────────────


    // ── Google Sheets JSON ─────────────────────────────────────────────────


    // ── Widget state ───────────────────────────────────────────────────────

    public static function widget_enabled(): bool {
        return self::get( 'widget_enabled', '0' ) === '1';
    }

    public static function get_widget_icon_url(): string {
        $id = (int) self::get( 'widget_icon_id', 0 );
        if ( ! $id ) return '';
        $url = wp_get_attachment_image_url( $id, 'thumbnail' );
        return $url ?: '';
    }

    public static function get_email_reply_to(): string {
        return get_bloginfo( 'admin_email' );
    }

    public static function fab_enabled(): bool {
        if ( ! self::widget_enabled() ) return false;

        // FAB is hidden if no channels are active
        $any_channel_on = self::get( 'fab_show_sms',   '0' ) === '1'
                       || self::get( 'fab_show_email', '0' ) === '1'
                       || self::get( 'fab_show_faq',   '0' ) === '1'
                       || self::get( 'fab_show_chat',  '0' ) === '1';

        if ( ! $any_channel_on ) return false;


        return true; // Free: widget follows master toggle only
    }


    // ── Model resolution ───────────────────────────────────────────────────

    /**
     * Return the actual Anthropic model string to use.
     * 'auto'   → latest Claude Haiku (budget-optimised, fast)
     * 'sonnet' → latest Claude Sonnet (higher quality)
     * 'opus'   → latest Claude Opus (highest quality)
     */
    public static function get_resolved_model(): string {
        $setting = self::get( 'chatbot_model', 'auto' );
        return match( $setting ) {
            default  => DSKH_Models::get( 'auto' )['id'],
        };
    }
}
