<?php
/**
 * DSKH
 *
 * Builds the chat request and sends it to the selected AI provider (see DSKH_AI).
 * Developed by Spartan Logic Builders.
 *
 * Model, max_tokens, and history depth are all configurable via Settings.
 * Uses prompt caching on the system prompt for cost efficiency.
 */

defined( 'ABSPATH' ) || exit;

class DSKH {

    const API_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    const API_VERSION  = '2023-06-01';

    // The widget's own limit is 1,000 characters; these stop oversized requests running up API costs.
    const MAX_USER_CHARS      = 2000;
    const MAX_ASSISTANT_CHARS = 8000;

    const TAG_ANSWERED   = '[[ANSWERED]]';
    const TAG_UNANSWERED = '[[UNANSWERED]]';

    /**
     * Send a customer message to the AI and return the reply.
     */
    public static function send_message( string $user_message, array $history = [], array $focus_ids = [] ): array {

        $api_key = DSKH_Settings::get_ai_api_key();

        if ( empty( $api_key ) ) {
            return [
                'success' => false,
                'error'   => 'API key not configured.',
            ];
        }

        $token_map = [
            'concise'   => 300,
            'balanced'  => 512,
        ];
        $style = DSKH_Settings::get( 'response_style', 'balanced' );
        // Current models think before answering and thinking counts toward max_tokens; reply length is set by the style block.
        $max_tokens = ( $token_map[ $style ] ?? 512 ) + 2048;

        $system = [
            [ 'type' => 'text', 'text' => DSKH_Training::build_api_payload() ],
            [ 'type' => 'text', 'text' => DSKH_Training::get_answer_rules_block() ],
        ];
        $live    = false;
        $context = '';
        $system[] = [ 'type' => 'text', 'text' => DSKH_Training::get_response_style_block() ];
        // Everything above is stable per site, so one breakpoint caches the whole system prompt.
        $system[ count( $system ) - 1 ]['cache_control'] = [ 'type' => 'ephemeral' ];

        $body = [
            'model'         => DSKH_Settings::get_resolved_model(),
            'max_tokens'    => $max_tokens,
            'output_config' => [ 'effort' => 'low' ],
            'system'        => $system,
            'messages'      => self::build_messages( $history, $user_message, $context ),
        ];

        $in_tokens  = 0;
        $out_tokens = 0;
        $rounds     = 0;
        $read_ids   = $focus_ids;
        do {
            $result = self::request( $body, 30, $api_key );
            if ( ! $result['success'] ) {
                return $result;
            }
            $in_tokens  += $result['input_tokens'];
            $out_tokens += $result['output_tokens'];
            $rounds++;

            if ( $result['stop_reason'] !== 'tool_use' ) {
                break;
            }
        } while ( $rounds < 3 );

        $parsed = self::split_answer_tag( $result['text'] );
        if ( $parsed['message'] === '' ) {
            return [ 'success' => false, 'error' => 'Unexpected API response.' ];
        }

        $suggestions = [];

        return [
            'success'       => true,
            'message'       => $parsed['message'],
            'answered'      => $parsed['answered'],
            'suggestions'   => $suggestions,
            'input_tokens'  => $in_tokens,
            'output_tokens' => $out_tokens,
        ];
    }

    /**
     * Send a request to the selected AI provider. $body uses the Claude Messages format; DSKH_AI translates it.
     */
    public static function request( array $body, int $timeout = 30, string $api_key = '' ): array {
        if ( $api_key === '' ) {
            $api_key = DSKH_Settings::get_ai_api_key();
        }
        if ( empty( $api_key ) ) {
            return [ 'success' => false, 'error' => 'API key not configured.' ];
        }

        $provider = DSKH_AI::current();
        $response = wp_remote_post( DSKH_AI::endpoint( $provider, $body['model'] ), [
            'timeout' => $timeout,
            'body'    => wp_json_encode( DSKH_AI::build_body( $provider, $body ) ),
        ] + DSKH_AI::http_args( $provider, $api_key ) );

        if ( is_wp_error( $response ) ) {
            return [ 'success' => false, 'error' => $response->get_error_message() ];
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        $data = is_array( $data ) ? $data : [];
        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return [ 'success' => false, 'error' => $data['error']['message'] ?? 'Unexpected API response.' ];
        }

        $result = DSKH_AI::parse( $provider, $data );
        // A cut-off reply would otherwise be saved as a partial trim or shown half-finished.
        if ( $result['stop_reason'] === 'max_tokens' ) {
            return [ 'success' => false, 'error' => 'The AI response was cut off before it finished. Please try again.' ];
        }
        if ( $result['text'] === '' && $result['stop_reason'] !== 'tool_use' ) {
            return [ 'success' => false, 'error' => $data['error']['message'] ?? 'Unexpected API response.' ];
        }
        return [ 'success' => true ] + $result;
    }

    /**
     * Strip the hidden answered/unanswered tag. answered is null when the model left it out.
     */
    public static function split_answer_tag( string $reply ): array {
        $suggest = [];
        if ( preg_match( '/\[\[SUGGEST:\s*([0-9,\s]*)\]\]/', $reply, $m ) ) {
            $suggest = array_values( array_filter( array_map( 'intval', explode( ',', $m[1] ) ) ) );
        }
        $reply    = preg_replace( '/\[\[SUGGEST:[^\]]*\]\]/', '', $reply );
        $answered = null;
        if ( str_contains( $reply, self::TAG_UNANSWERED ) ) {
            $answered = false;
        } elseif ( str_contains( $reply, self::TAG_ANSWERED ) ) {
            $answered = true;
        }
        $message = trim( str_replace( [ self::TAG_UNANSWERED, self::TAG_ANSWERED ], '', $reply ) );
        return [ 'message' => $message, 'answered' => $answered, 'suggest' => $suggest ];
    }

    private static function build_messages( array $history, string $current_message, string $context = '' ): array {
        $max_turns    = (int) DSKH_Settings::get( 'history_turns', '4' );
        $max_messages = $max_turns * 2;

        $valid = [];
        foreach ( array_slice( $history, - $max_messages ) as $entry ) {
            if ( ! is_array( $entry ) ) continue;
            $role    = isset( $entry['role'] )    ? sanitize_text_field( $entry['role'] )       : '';
            $content = isset( $entry['content'] ) ? sanitize_textarea_field( $entry['content'] ) : '';

            if ( in_array( $role, [ 'user', 'assistant' ], true ) && ! empty( $content ) ) {
                $max     = $role === 'user' ? self::MAX_USER_CHARS : self::MAX_ASSISTANT_CHARS;
                $valid[] = [ 'role' => $role, 'content' => mb_substr( $content, 0, $max ) ];
            }
        }

        if ( count( $valid ) > $max_messages ) {
            $valid = array_slice( $valid, - $max_messages );
        }

        while ( ! empty( $valid ) && $valid[0]['role'] !== 'user' ) {
            array_shift( $valid );
        }

        $valid[] = [
            'role'    => 'user',
            'content' => '<customer_message>' . mb_substr( sanitize_textarea_field( $current_message ), 0, self::MAX_USER_CHARS ) . '</customer_message>' . $context,
        ];

        return $valid;
    }
}
