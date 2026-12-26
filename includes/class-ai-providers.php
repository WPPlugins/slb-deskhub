<?php
defined( 'ABSPATH' ) || exit;

// Claude, ChatGPT and Gemini. The rest of the plugin builds one request format (Claude's);
// this class translates it for the other two providers and normalises their replies.
class DSKH_AI {

    // Extra room for ChatGPT / Gemini thinking tokens, which count toward the output limit.
    const THINKING_ROOM = 4096;

    // Model tiers keep the setting values used since v3: auto = fast, sonnet = higher quality, opus = best.
    // prices: [ input, output ] USD per 1M tokens, list prices checked 2026-12-26.
    const PROVIDERS = [
        'anthropic' => [
            'label'       => 'Claude (Anthropic)',
            'short'       => 'Claude',
            'company'     => 'Anthropic',
            'key_option'  => 'dskh_anthropic_key_enc',
            'constant'    => 'DSKH_ANTHROPIC_API_KEY',
            'key_url'     => 'https://console.anthropic.com/',
            'placeholder' => 'sk-ant-…',
            'prices'      => [ 'auto' => [ 0.10, 0.50 ], 'sonnet' => [ 2.00, 10.00 ], 'opus' => [ 4.00, 20.00 ] ],
        ],
        'openai' => [
            // @free-start
            'label'       => 'ChatGPT (OpenAI) - Beta',
            // @free-end
            'short'       => 'ChatGPT',
            'company'     => 'OpenAI',
            'key_option'  => 'dskh_openai_key_enc',
            'constant'    => 'DSKH_OPENAI_API_KEY',
            'key_url'     => 'https://platform.openai.com/api-keys',
            'placeholder' => 'sk-…',
            'prices'      => [ 'auto' => [ 0.10, 0.50 ], 'sonnet' => [ 1.00, 5.00 ], 'opus' => [ 2.00, 10.00 ] ],
        ],
        'gemini' => [
            // @free-start
            'label'       => 'Gemini (Google) - Beta',
            // @free-end
            'short'       => 'Gemini',
            'company'     => 'Google',
            'key_option'  => 'dskh_gemini_key_enc',
            'constant'    => 'DSKH_GEMINI_API_KEY',
            'key_url'     => 'https://aistudio.google.com/apikey',
            'placeholder' => 'AIza…',
            // Flash uses the price that starts 2027-01-01.
            'prices'      => [ 'auto' => [ 0.30, 2.50 ], 'sonnet' => [ 1.50, 7.50 ], 'opus' => [ 4.00, 20.00 ] ],
        ],
    ];

    public static function current(): string {
        $provider = DSKH_Settings::get( 'ai_provider', 'anthropic' );
        return isset( self::PROVIDERS[ $provider ] ) ? $provider : 'anthropic';
    }

    public static function info( string $provider = '' ): array {
        return self::PROVIDERS[ $provider ] ?? self::PROVIDERS[ self::current() ];
    }

    public static function price( string $tier ): array {
        $prices = self::info()['prices'];
        return $prices[ $tier ] ?? $prices['auto'];
    }

    // ── Request ────────────────────────────────────────────────────────────

    public static function http_args( string $provider, string $api_key ): array {
        $headers = [
            'content-type' => 'application/json',
            'User-Agent'   => 'DeskHub/' . DSKH_VERSION . ' (WordPress)',
        ];
        if ( $provider === 'openai' ) {
            $headers['Authorization'] = 'Bearer ' . $api_key;
        } elseif ( $provider === 'gemini' ) {
            $headers['x-goog-api-key'] = $api_key;
        } else {
            $headers['x-api-key']         = $api_key;
            $headers['anthropic-version'] = DSKH::API_VERSION;
        }
        return [ 'headers' => $headers ];
    }

    public static function endpoint( string $provider, string $model ): string {
        if ( $provider === 'openai' ) return 'https://api.openai.com/v1/responses';
        if ( $provider === 'gemini' ) return 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
        return DSKH::API_ENDPOINT;
    }

    public static function build_body( string $provider, array $body ): array {
        if ( $provider === 'openai' ) return self::openai_body( $body );
        if ( $provider === 'gemini' ) return self::gemini_body( $body );
        return $body;
    }

    private static function system_text( array $body ): string {
        return implode( "\n\n", array_column( (array) ( $body['system'] ?? [] ), 'text' ) );
    }

    private static function openai_body( array $body ): array {
        $input  = [];
        $system = self::system_text( $body );
        if ( $system !== '' ) {
            $input[] = [ 'role' => 'developer', 'content' => $system ];
        }
        foreach ( $body['messages'] as $m ) {
            if ( isset( $m['native'] ) ) {
                $input = array_merge( $input, $m['native'] );
            } elseif ( is_string( $m['content'] ) ) {
                $input[] = [ 'role' => $m['role'], 'content' => $m['content'] ];
            } else {
                foreach ( $m['content'] as $block ) {
                    $input[] = [ 'type' => 'function_call_output', 'call_id' => $block['tool_use_id'], 'output' => $block['content'] ];
                }
            }
        }
        $out = [
            'model'             => $body['model'],
            'input'             => $input,
            'max_output_tokens' => $body['max_tokens'] + self::THINKING_ROOM,
            'reasoning'         => [ 'effort' => 'low' ],
            'store'             => false,
        ];
        foreach ( $body['tools'] ?? [] as $tool ) {
            $out['tools'][] = [
                'type'        => 'function',
                'name'        => $tool['name'],
                'description' => $tool['description'],
                'parameters'  => $tool['input_schema'],
                'strict'      => true,
            ];
        }
        if ( isset( $out['tools'] ) ) {
            $out['tool_choice'] = $body['tool_choice']['type'] ?? 'auto';
        }
        return $out;
    }

    private static function gemini_body( array $body ): array {
        $contents = [];
        foreach ( $body['messages'] as $m ) {
            if ( isset( $m['native'] ) ) {
                $contents[] = $m['native'];
            } elseif ( is_string( $m['content'] ) ) {
                $contents[] = [ 'role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [ [ 'text' => $m['content'] ] ] ];
            } else {
                $parts = [];
                foreach ( $m['content'] as $block ) {
                    $response = [ 'name' => $block['tool_name'], 'response' => [ 'result' => $block['content'] ] ];
                    if ( ! str_starts_with( $block['tool_use_id'], 'dskh_' ) ) {
                        $response['id'] = $block['tool_use_id'];
                    }
                    $parts[] = [ 'functionResponse' => $response ];
                }
                $contents[] = [ 'role' => 'user', 'parts' => $parts ];
            }
        }
        $out = [
            'contents'         => $contents,
            'generationConfig' => [
                'maxOutputTokens' => $body['max_tokens'] + self::THINKING_ROOM,
                'thinkingConfig'  => [ 'thinkingLevel' => 'LOW' ],
            ],
        ];
        $system = self::system_text( $body );
        if ( $system !== '' ) {
            $out['systemInstruction'] = [ 'parts' => [ [ 'text' => $system ] ] ];
        }
        $functions = [];
        foreach ( $body['tools'] ?? [] as $tool ) {
            $functions[] = [
                'name'                 => $tool['name'],
                'description'          => $tool['description'],
                'parametersJsonSchema' => $tool['input_schema'],
            ];
        }
        if ( $functions ) {
            $out['tools']      = [ [ 'functionDeclarations' => $functions ] ];
            $out['toolConfig'] = [ 'functionCallingConfig' => [ 'mode' => ( $body['tool_choice']['type'] ?? 'auto' ) === 'none' ? 'NONE' : 'AUTO' ] ];
        }
        return $out;
    }

    // ── Response ───────────────────────────────────────────────────────────

    // Returns text, content (Claude-style blocks), native (what to send back on the next round), stop_reason and token counts.
    public static function parse( string $provider, array $data ): array {
        if ( $provider === 'openai' ) return self::parse_openai( $data );
        if ( $provider === 'gemini' ) return self::parse_gemini( $data );

        $text = '';
        foreach ( (array) ( $data['content'] ?? [] ) as $block ) {
            // Thinking blocks can come before the text block, so never read content[0] directly.
            if ( ( $block['type'] ?? '' ) === 'text' ) $text .= $block['text'] ?? '';
        }
        return [
            'text'          => trim( $text ),
            'content'       => (array) ( $data['content'] ?? [] ),
            'native'        => null,
            'stop_reason'   => (string) ( $data['stop_reason'] ?? '' ),
            'input_tokens'  => (int) ( $data['usage']['input_tokens'] ?? 0 ),
            'output_tokens' => (int) ( $data['usage']['output_tokens'] ?? 0 ),
        ];
    }

    private static function parse_openai( array $data ): array {
        $text    = '';
        $content = [];
        foreach ( (array) ( $data['output'] ?? [] ) as $item ) {
            $type = $item['type'] ?? '';
            if ( $type === 'message' ) {
                foreach ( (array) ( $item['content'] ?? [] ) as $part ) {
                    $text .= $part['text'] ?? $part['refusal'] ?? '';
                }
            } elseif ( $type === 'function_call' ) {
                $args      = json_decode( (string) ( $item['arguments'] ?? '' ), true );
                $content[] = [ 'type' => 'tool_use', 'id' => $item['call_id'] ?? '', 'name' => $item['name'] ?? '', 'input' => is_array( $args ) ? $args : [] ];
            }
        }
        $stop = $content ? 'tool_use' : 'end_turn';
        if ( ( $data['incomplete_details']['reason'] ?? '' ) === 'max_output_tokens' ) $stop = 'max_tokens';
        return [
            'text'          => trim( $text ),
            'content'       => $content,
            'native'        => (array) ( $data['output'] ?? [] ),
            'stop_reason'   => $stop,
            'input_tokens'  => (int) ( $data['usage']['input_tokens'] ?? 0 ),
            'output_tokens' => (int) ( $data['usage']['output_tokens'] ?? 0 ),
        ];
    }

    private static function parse_gemini( array $data ): array {
        $candidate = $data['candidates'][0] ?? [];
        $native    = (array) ( $candidate['content'] ?? [] );
        $text      = '';
        $content   = [];
        foreach ( (array) ( $native['parts'] ?? [] ) as $i => $part ) {
            if ( isset( $part['functionCall'] ) ) {
                $call      = $part['functionCall'];
                $content[] = [ 'type' => 'tool_use', 'id' => $call['id'] ?? 'dskh_' . $i, 'name' => $call['name'] ?? '', 'input' => (array) ( $call['args'] ?? [] ) ];
                // PHP decodes {} as an empty array, which would be sent back as [] and rejected.
                if ( empty( $call['args'] ) ) $native['parts'][ $i ]['functionCall']['args'] = new stdClass();
            } elseif ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
                $text .= $part['text'];
            }
        }
        $stop = $content ? 'tool_use' : 'end_turn';
        if ( ( $candidate['finishReason'] ?? '' ) === 'MAX_TOKENS' ) $stop = 'max_tokens';
        $usage = $data['usageMetadata'] ?? [];
        return [
            'text'          => trim( $text ),
            'content'       => $content,
            'native'        => $native,
            'stop_reason'   => $stop,
            'input_tokens'  => (int) ( $usage['promptTokenCount'] ?? 0 ),
            'output_tokens' => (int) ( $usage['candidatesTokenCount'] ?? 0 ) + (int) ( $usage['thoughtsTokenCount'] ?? 0 ),
        ];
    }
}
