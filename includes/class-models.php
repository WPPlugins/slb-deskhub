<?php
defined( 'ABSPATH' ) || exit;

// Keeps the newest model IDs for the selected AI provider, checked once a day against its own model list.
class DSKH_Models {

    const OPTION = 'dskh_model_catalogs';
    const CRON   = 'dskh_model_refresh_cron';

    const FALLBACK = [
        'anthropic' => [
            'auto'   => [ 'id' => 'claude-haiku-5-5',  'name' => 'Claude Haiku 5.5' ],
            'sonnet' => [ 'id' => 'claude-sonnet-5-5', 'name' => 'Claude Sonnet 5.5' ],
            'opus'   => [ 'id' => 'claude-opus-5-5',   'name' => 'Claude Opus 5.5' ],
        ],
        'openai' => [
            'auto'   => [ 'id' => 'gpt-6-luna',    'name' => 'GPT-6 Luna' ],
            'sonnet' => [ 'id' => 'gpt-6.1-terra', 'name' => 'GPT-6.1 Terra' ],
            'opus'   => [ 'id' => 'gpt-6.2-sol',   'name' => 'GPT-6.2 Sol' ],
        ],
        'gemini' => [
            'auto'   => [ 'id' => 'gemini-3.5-flash-lite', 'name' => 'Gemini 3.5 Flash-Lite' ],
            'sonnet' => [ 'id' => 'gemini-3.8-flash',      'name' => 'Gemini 3.8 Flash' ],
            'opus'   => [ 'id' => 'gemini-4-carbon',       'name' => 'Gemini 4 Carbon' ],
        ],
    ];

    // Dated snapshots, previews and special-purpose variants don't match on purpose.
    const PATTERNS = [
        'anthropic' => '/^claude-(haiku|sonnet|opus)-[a-z0-9-]+$/',
        'openai'    => '/^gpt-(\d+(?:\.\d+)?)-(luna|terra|sol)$/',
        'gemini'    => '/^gemini-(\d+(?:\.\d+)?)-(flash-lite|flash|carbon)$/',
    ];

    const TIERS = [
        'haiku' => 'auto', 'luna' => 'auto', 'flash-lite' => 'auto',
        'sonnet' => 'sonnet', 'terra' => 'sonnet', 'flash' => 'sonnet',
        'opus' => 'opus', 'sol' => 'opus', 'carbon' => 'opus',
    ];

    public static function init(): void {
        add_action( self::CRON, [ __CLASS__, 'refresh' ] );
        add_action( 'admin_init', function () {
            if ( ! wp_next_scheduled( self::CRON ) ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
            }
        } );
    }

    public static function get( string $tier, string $provider = '' ): array {
        $provider = $provider ?: DSKH_AI::current();
        $catalog  = get_option( self::OPTION, [] );
        if ( ! empty( $catalog[ $provider ][ $tier ]['id'] ) ) {
            return $catalog[ $provider ][ $tier ];
        }
        return self::FALLBACK[ $provider ][ $tier ] ?? self::FALLBACK[ $provider ]['auto'];
    }

    // True when the provider accepted the key and returned its model list.
    public static function refresh(): bool {
        $provider = DSKH_AI::current();
        $api_key  = DSKH_Settings::get_ai_api_key();
        if ( empty( $api_key ) ) {
            return false;
        }

        $urls = [
            'anthropic' => 'https://api.anthropic.com/v1/models?limit=100',
            'openai'    => 'https://api.openai.com/v1/models',
            'gemini'    => 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000',
        ];
        $response = wp_remote_get( $urls[ $provider ], [ 'timeout' => 15 ] + DSKH_AI::http_args( $provider, $api_key ) );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return false;
        }

        $data   = json_decode( wp_remote_retrieve_body( $response ), true );
        $models = $data['data'] ?? $data['models'] ?? null;
        if ( empty( $models ) || ! is_array( $models ) ) {
            return false;
        }

        $newest = self::pick_newest( $provider, $models );
        if ( $newest ) {
            $catalogs = get_option( self::OPTION, [] );
            if ( ! is_array( $catalogs ) ) $catalogs = [];
            $catalogs[ $provider ] = array_merge( self::FALLBACK[ $provider ], $catalogs[ $provider ] ?? [], $newest );
            update_option( self::OPTION, $catalogs, true );
        }
        return true;
    }

    private static function pick_newest( string $provider, array $models ): array {
        $newest = [];
        $best   = [];
        foreach ( $models as $model ) {
            $id = (string) preg_replace( '#^models/#', '', (string) ( $model['id'] ?? $model['name'] ?? '' ) );
            if ( ! preg_match( self::PATTERNS[ $provider ], $id, $m ) || ! empty( $model['shutdown_date'] ) ) {
                continue;
            }
            if ( $provider === 'gemini' && ! in_array( 'generateContent', (array) ( $model['supportedGenerationMethods'] ?? [] ), true ) ) {
                continue;
            }
            $tier = self::TIERS[ $provider === 'anthropic' ? $m[1] : $m[2] ];
            $rank = $provider === 'anthropic' ? (string) ( $model['created_at'] ?? '' ) : $m[1];
            $wins = ! isset( $best[ $tier ] )
                || ( $provider === 'anthropic' ? strcmp( $rank, $best[ $tier ] ) > 0 : version_compare( $rank, $best[ $tier ], '>' ) );
            if ( $wins ) {
                $best[ $tier ]   = $rank;
                $name            = $model['display_name'] ?? $model['displayName'] ?? ( $provider === 'openai' ? 'GPT-' . $m[1] . ' ' . ucfirst( $m[2] ) : $id );
                $newest[ $tier ] = [ 'id' => $id, 'name' => sanitize_text_field( (string) $name ) ];
            }
        }
        return $newest;
    }
}
