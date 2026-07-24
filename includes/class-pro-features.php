<?php
/**
 * DSKH_Pro_Features — FREE build variant
 *
 * Two phases — swap this file between Phase 1 and Phase 2 Free releases:
 *
 * PHASE 1 (initial .org launch):
 *   badge()              → returns '' — no feature badges rendered
 *   coming_soon_notice() → returns "✦ Pro Coming Soon" HTML — single indicator in Settings header
 *
 * PHASE 2 (released alongside Pro):
 *   badge()              → returns styled ✦ Pro chip with hover tip
 *   coming_soon_notice() → returns '' — replaced by the one-time Pro launch notice
 *
 * Tip text format (Phase 2): "Pro — [Feature Name]: [what it adds]."
 * Example: "Pro — Full Color Palette: set individual colors for SMS, Email, FAQ, and Chat buttons."
 * Leading with the feature name lets users correlate the badge to a specific Pro upgrade.
 *
 * All Pro-only code blocks have been stripped by build-free.sh before this file is copied.
 * enabled() always returns false — retained as a safety net only.
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

// ── Phase flag — change to 2 when releasing alongside Pro ─────────────────
define( 'DSKH_FREE_PHASE', 1 );

class DSKH_Pro_Features {

    public static function enabled( string $feature ): bool {
        return false;
    }

    /**
     * Phase 1: returns '' — no feature badges shown.
     * Phase 2: returns styled badge with hover tip.
     *
     * @param string $feature  Pro feature key (e.g. 'full_color_palette').
     * @param string $tip      Tip text — format: "Pro — [Feature Name]: [description]."
     */
    public static function badge( string $feature, string $tip = '' ): string {
        if ( DSKH_FREE_PHASE < 2 ) return '';

        $tip_attr = esc_attr( $tip ?: 'Available in DeskHub Pro' );
        $tip_html = esc_html( $tip ?: 'Available in DeskHub Pro' );
        return '<span class="slb-pro-badge" data-pro-tip="' . $tip_attr . '" tabindex="0" aria-label="' . $tip_attr . '">✦ Pro'
             . '<span class="slb-pro-tip">' . $tip_html
             . '<a href="https://spartanlogicbuilders.com/slb-deskhub-pro" target="_blank" rel="noopener">Learn more →</a>'
             . '</span></span>';
    }

    /**
     * Phase 1: returns a single "Pro Coming Soon" indicator.
     * Phase 2+: returns '' — replaced by the one-time Pro launch admin notice.
     *
     * Rendered once in the Settings page header. Links to Help & Support → Feedback section.
     * Invites feature requests and bug reports. Makes users feel part of the Pro build process.
     */
    public static function coming_soon_notice(): string {
        if ( DSKH_FREE_PHASE >= 2 ) return '';

        $url = esc_url( admin_url( 'admin.php?page=dskh-help#feedback' ) );
        return '<a href="' . $url . '" class="slb-pro-coming-soon" title="Pro version in development — share feedback and get notified at launch">✦ Pro Coming Soon</a>';
    }

    /**
     * Phase 2 only: registers the one-time Pro launch admin notice and its dismiss handler.
     * No-op in Phase 1 or if already dismissed.
     */
    public static function maybe_init_p2_notice(): void {
        if ( DSKH_FREE_PHASE < 2 ) return;
        if ( get_option( 'dskh_p2_notice_dismissed' ) ) return;

        add_action( 'admin_notices', [ __CLASS__, 'render_p2_notice' ] );
        add_action( 'wp_ajax_dskh_dismiss_p2_notice', [ __CLASS__, 'handle_dismiss_p2_notice' ] );
    }

    public static function render_p2_notice(): void {
        $nonce = wp_create_nonce( 'dskh_p2_dismiss' );
        ?>
        <div class="notice notice-info is-dismissible" id="slb-p2-launch-notice">
            <p>
                <strong>DeskHub Pro is here.</strong>
                You helped shape it — thank you.
                <a href="<?php echo esc_url( 'https://spartanlogicbuilders.com/slb-deskhub-pro' ); ?>" target="_blank" rel="noopener">See what&rsquo;s new &rarr;</a>
            </p>
        </div>
        <?php
        wp_register_script( 'dskh-p2-notice-dismiss', false, [], DSKH_VERSION, true );
        wp_add_inline_script( 'dskh-p2-notice-dismiss',
            '(function(){' .
            'var n=' . wp_json_encode( $nonce ) . ';' .
            'var el=document.getElementById("slb-p2-launch-notice");' .
            'if(!el)return;' .
            'var btn=el.querySelector(".notice-dismiss");' .
            'if(btn)btn.addEventListener("click",function(){' .
            'var fd=new FormData();' .
            'fd.append("action","dskh_dismiss_p2_notice");' .
            'fd.append("nonce",n);' .
            'fetch(ajaxurl,{method:"POST",body:fd,credentials:"same-origin"});' .
            '});' .
            '})();'
        );
        wp_enqueue_script( 'dskh-p2-notice-dismiss' );
    }

    public static function handle_dismiss_p2_notice(): void {
        check_ajax_referer( 'dskh_p2_dismiss', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        update_option( 'dskh_p2_notice_dismissed', '1', false );
        wp_send_json_success();
    }

    public static function is_developer_version(): bool {
        return false;
    }
}
