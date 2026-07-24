<?php
/**
 * DSKH
 *
 * Handles all communication with the Anthropic Messages API.
 * Developed by Spartan Logic Builders.
 *
 * Model, max_tokens, and history depth are all configurable via Settings.
 * Uses prompt caching on the system prompt for cost efficiency.
 */

defined( 'ABSPATH' ) || exit;

class DSKH {

    const API_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    const API_VERSION  = '2023-06-01';
    const BETA_HEADER  = 'prompt-caching-2024-07-31';

    /**
     * Send a customer message to Claude and return the reply.
     */
    public static function send_message( string $user_message, array $history = [] ): array {

        $api_key = DSKH_Settings::get_anthropic_api_key();

        if ( empty( $api_key ) ) {
            return [
                'success' => false,
                'error'   => 'API key not configured.',
            ];
        }

        $model     = DSKH_Settings::get_resolved_model();
        $token_map = [
            'concise'   => 300,
            'balanced'  => 512,
        ];
        $style      = DSKH_Settings::get( 'response_style', 'balanced' );
        $max_tokens = $token_map[ $style ] ?? 512;
        $messages   = self::build_messages( $history, $user_message );

        $body = [
            'model'      => $model,
            'max_tokens' => $max_tokens,
            'system'     => [
                [
                    'type'          => 'text',
                    'text'          => DSKH_Training::build_api_payload(),
                    'cache_control' => [ 'type' => 'ephemeral' ],
                ],
                [
                    'type' => 'text',
                    'text' => DSKH_Training::get_response_style_block(),
                ],
            ],
            'messages'   => $messages,
        ];

        $response = wp_remote_post( self::API_ENDPOINT, [
            'timeout' => 30,
            'headers' => [
                'x-api-key'         => $api_key,
                'anthropic-version' => self::API_VERSION,
                'anthropic-beta'    => self::BETA_HEADER,
                'content-type'      => 'application/json',
                'User-Agent'        => 'DeskHub/' . DSKH_VERSION . ' (WordPress)',
            ],
            'body' => wp_json_encode( $body ),
        ] );

        if ( is_wp_error( $response ) ) {
            return [
                'success' => false,
                'error'   => $response->get_error_message(),
            ];
        }

        $status = wp_remote_retrieve_response_code( $response );
        $data   = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $status !== 200 || empty( $data['content'][0]['text'] ) ) {
            $api_error = $data['error']['message'] ?? 'Unexpected API response.';
            return [
                'success' => false,
                'error'   => $api_error,
            ];
        }

        return [
            'success'       => true,
            'message'       => trim( $data['content'][0]['text'] ),
            'input_tokens'  => (int) ( $data['usage']['input_tokens']  ?? 0 ),
            'output_tokens' => (int) ( $data['usage']['output_tokens'] ?? 0 ),
        ];
    }

    private static function build_messages( array $history, string $current_message ): array {
        $max_turns    = (int) DSKH_Settings::get( 'history_turns', '4' );
        $max_messages = $max_turns * 2;

        $valid = [];
        foreach ( $history as $entry ) {
            $role    = isset( $entry['role'] )    ? sanitize_text_field( $entry['role'] )       : '';
            $content = isset( $entry['content'] ) ? sanitize_textarea_field( $entry['content'] ) : '';

            if ( in_array( $role, [ 'user', 'assistant' ], true ) && ! empty( $content ) ) {
                $valid[] = [ 'role' => $role, 'content' => $content ];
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
            'content' => '<customer_message>' . sanitize_textarea_field( $current_message ) . '</customer_message>',
        ];

        return $valid;
    }
}
