<?php
/**
 * Lean CTAs — sitewide opt-in notice (popup) and end-of-post block.
 *
 * Both render the same opt-in form as the rest of the site, with the offer
 * variant of the page. Everything here is off until config/<site>/optin.php
 * turns it on (optin_popup.enabled, optin_end.hook).
 *
 * The notice follows Google's intrusive-interstitial rules: no overlay, a
 * bottom sheet (≤ 35% of the viewport) on mobile and a corner card on desktop.
 * It opens on a scroll marker placed in the post (IntersectionObserver, no
 * scroll listener), or on exit intent on desktop; never on a timer. The
 * "seen" memory is written only on close (7 days) or on subscribe (365 days).
 *
 * @package LeanCTAs
 */

namespace LeanCTAs\Popup;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use function LeanCTAs\Helpers\get_plugin_settings;
use function LeanCTAs\Helpers\rendered_forms;
use function LeanCTAs\Frontend\render;
use function LeanCTAs\Frontend\insert_after_paragraph;

const MARK = '<div class="lc-ds-mark" aria-hidden="true" style="height:1px;margin-top:-1px"></div>';

// After leanautolinks (999) and the inline CTAs (1001).
add_filter( 'the_content', __NAMESPACE__ . '\\marker', 1002 );
add_action( 'wp_footer', __NAMESPACE__ . '\\print_popup', 20 );
add_action( 'init', __NAMESPACE__ . '\\hook_end_block' );

/** The configured opt-in form CTA, or null. */
function optin_cta(): ?array {
    foreach ( get_plugin_settings()['ctas'] as $c ) {
        if ( ( $c['button_type'] ?? '' ) === 'optin_form' ) {
            return $c;
        }
    }
    return null;
}

function popup_on(): bool {
    $s = get_plugin_settings();
    return ! empty( $s['enabled'] ) && ! empty( $s['optin_popup']['enabled'] );
}

/** A single post of one of the plugin's post types: the scroll trigger applies. */
function is_note(): bool {
    return is_singular( get_plugin_settings()['post_types'] );
}

/**
 * Invisible scroll marker at the configured share of the post's paragraphs.
 */
function marker( string $content ): string {
    static $done = false;
    if ( $done || is_admin() || ! in_the_loop() || ! is_main_query() || ! popup_on() || ! is_note() ) {
        return $content;
    }
    $done = true;

    $paragraphs = substr_count( strtolower( $content ), '</p>' );
    if ( $paragraphs < 2 ) {
        return $content . MARK;
    }
    $after = max( 1, (int) ceil( $paragraphs * get_plugin_settings()['optin_popup']['threshold'] / 100 ) );
    return insert_after_paragraph( $content, MARK, $after );
}

function print_popup(): void {
    if ( ! popup_on() || is_admin() || is_feed() || is_embed() ) {
        return;
    }
    // Pages that already carry the subscription form don't get the notice.
    if ( in_array( 'pagina_suscripcion', rendered_forms(), true ) ) {
        return;
    }
    $cta = optin_cta();
    if ( null === $cta ) {
        return;
    }
    $cta['_form'] = 'popup';
    $p            = get_plugin_settings()['optin_popup'];
    $cfg          = [ (int) is_note(), (int) $p['days_closed'], (int) $p['days_subscribed'] ];

    echo '<div id="lc-ds" class="lc-ds" role="region" aria-label="' . esc_attr__( 'Newsletter subscription', 'lean-ctas' ) . '" hidden>'
        . '<button type="button" class="lc-ds-x" aria-label="' . esc_attr__( 'Close', 'lean-ctas' ) . '">&times;</button>'
        . render( $cta )
        . '</div>';
    ?>
<style id="lc-ds-css">
.lc-ds{position:fixed;z-index:99999;right:24px;bottom:24px;width:380px;max-width:calc(100vw - 32px);box-sizing:border-box;background:#fff;color:#111;border-radius:12px;box-shadow:0 8px 40px rgba(0,0,0,.18);padding:18px 20px 14px;animation:lc-ds-in .35s cubic-bezier(.16,1,.3,1)}
.lc-ds[hidden]{display:none}
.lc-ds .lean-cta-block{margin:0;padding:0;border:0;background:none;text-align:left;--lean-title:#111;--lean-text:#444}
.lc-ds p{text-align:left}
.lc-ds .lean-cta-optin-row{flex-wrap:nowrap}.lc-ds .lean-cta-optin-row .lean-cta-btn{white-space:nowrap}
.lc-ds .lean-cta-title{padding-right:32px}
.lc-ds-x{position:absolute;top:0;right:0;width:44px;height:44px;padding:0;background:none;border:0;font-size:24px;line-height:1;color:#666;cursor:pointer}
.lc-ds-x:hover,.lc-ds-x:focus-visible{color:#111}
@keyframes lc-ds-in{from{transform:translateY(24px);opacity:0}to{transform:none;opacity:1}}
@media(max-width:600px){.lc-ds{left:0;right:0;bottom:0;width:auto;max-width:none;max-height:35vh;overflow:auto;border-radius:12px 12px 0 0;padding:12px 16px 10px}
.lc-ds .lean-cta-title{font-size:1em;margin-bottom:4px}.lc-ds .lean-cta-text{font-size:.85em;margin-bottom:8px;line-height:1.4}
.lc-ds .lean-cta-optin-row{flex-direction:row}.lc-ds .lean-cta-optin-row .lean-cta-btn{width:auto}
.lc-ds .lean-cta-optin-secondary{margin-top:6px}}
@media(prefers-reduced-motion:reduce){.lc-ds{animation:none}}
</style>
<script>
(function(c){var d=document,b=d.getElementById('lc-ds'),o=0,io=null;if(!b)return;
function has(n){return new RegExp('(^|; )'+n+'=').test(d.cookie)}
function set(n,days){d.cookie=n+'=1;max-age='+days*86400+';path=/;SameSite=Lax'}
function hide(){b.hidden=true}
function close(){hide();set('lc_ds_cerrado',c[1])}
d.addEventListener('leanctas:subscribed',function(e){var f=b.querySelector('form');if(f&&e.detail.list.indexOf(f.dataset.list.split(',')[0])<0)return;set('lc_ds_suscrito',c[2]);if(o&&!b.hidden)setTimeout(hide,2500);o=1});
if(has('lc_ds_cerrado')||has('lc_ds_suscrito'))return;
function show(){if(o)return;o=1;b.hidden=false;if(io)io.disconnect()}
b.querySelector('.lc-ds-x').addEventListener('click',close);
d.addEventListener('keydown',function(e){if(e.key==='Escape'&&!b.hidden)close()});
var m=d.querySelector('.lc-ds-mark');
if(c[0]&&m&&'IntersectionObserver'in window){io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting||e.boundingClientRect.top<0)show()})});io.observe(m)}
if(matchMedia('(pointer:fine) and (min-width:1024px)').matches)d.documentElement.addEventListener('mouseleave',function(e){if(e.clientY<=0)show()});
})(<?php echo wp_json_encode( $cfg ); ?>);
</script>
    <?php
}

/**
 * End-of-post block on the configured theme hook (GeneratePress:
 * generate_after_main_content, where GP Element 55568 used to print it).
 */
function hook_end_block(): void {
    $hook = get_plugin_settings()['optin_end']['hook'] ?? '';
    if ( '' !== $hook ) {
        add_action( $hook, __NAMESPACE__ . '\\print_end_block' );
    }
}

function print_end_block(): void {
    static $done = false;
    $s = get_plugin_settings();
    if ( $done || empty( $s['enabled'] ) || ! is_singular( $s['optin_end']['post_types'] ) ) {
        return;
    }
    $cta = optin_cta();
    if ( null === $cta ) {
        return;
    }
    $done         = true;
    $cta['_form'] = 'fin_nota';
    echo '<div class="lc-end">' . render( $cta ) . '</div>';
}
