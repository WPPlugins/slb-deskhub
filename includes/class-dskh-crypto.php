<?php
/**
 * DSKH_Crypto
 *
 * AES-256-GCM encryption/decryption for storing sensitive values
 * (API keys, Service Account JSON) in wp_options.
 *
 * Key derivation: SHA-256 hash of WordPress AUTH_KEY constant.
 * If AUTH_KEY is not defined or is a placeholder, falls back to
 * storing plain text with a warning logged.
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

class DSKH_Crypto {

    const CIPHER   = 'aes-256-gcm';
    const TAG_LEN  = 16;
    const PREFIX   = 'slbenc::';

    // ── Encrypt ────────────────────────────────────────────────────────────

    public static function encrypt( string $plaintext ): string {
        if ( ! self::is_available() || empty( $plaintext ) ) {
            return $plaintext;
        }

        $key  = self::derive_key();
        $iv   = random_bytes( 12 );
        $tag  = '';

        $cipher = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LEN );

        if ( $cipher === false ) {
            return $plaintext; // Fallback plain if encryption fails
        }

        return self::PREFIX . base64_encode( $iv . $tag . $cipher );
    }

    // ── Decrypt ────────────────────────────────────────────────────────────

    public static function decrypt( string $stored ): string {
        if ( empty( $stored ) ) return '';

        // Not encrypted — return as-is (handles migrated plain-text values)
        if ( ! str_starts_with( $stored, self::PREFIX ) ) {
            return $stored;
        }

        if ( ! self::is_available() ) return '';

        $raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ) );
        if ( $raw === false || strlen( $raw ) < 12 + self::TAG_LEN + 1 ) {
            return '';
        }

        $iv     = substr( $raw, 0, 12 );
        $tag    = substr( $raw, 12, self::TAG_LEN );
        $cipher = substr( $raw, 12 + self::TAG_LEN );
        $key    = self::derive_key();

        $plain = openssl_decrypt( $cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );

        return $plain !== false ? $plain : '';
    }

    // ── Availability check ─────────────────────────────────────────────────

    public static function is_available(): bool {
        return function_exists( 'openssl_encrypt' )
            && in_array( self::CIPHER, openssl_get_cipher_methods(), true )
            && self::auth_key_is_usable();
    }

    // ── Key derivation ─────────────────────────────────────────────────────

    private static function derive_key(): string {
        $auth_key = defined( 'AUTH_KEY' ) ? AUTH_KEY : '';
        return hash( 'sha256', $auth_key . 'dskh_v2', true );
    }

    private static function auth_key_is_usable(): bool {
        if ( ! defined( 'AUTH_KEY' ) ) return false;
        $k = AUTH_KEY;
        return strlen( $k ) >= 32
            && $k !== 'put your unique phrase here'
            && ! str_contains( $k, 'put your unique' );
    }
}
