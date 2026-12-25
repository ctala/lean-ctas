<?php

declare( strict_types=1 );
/**
 * Shared helpers: defaults, getters, sanitizers.
 *
 * @package LeanCTAs
 * @since   2.0.0
 */


namespace LeanCTAs\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use const LeanCTAs\OPTION_KEY;

/**
 * Default plugin settings.
 *
 * @return array<string, mixed>
 */
const DEFAULT_COLOR = '#FF6B35';

function defaults(): array {
    return [
        'enabled'                => true,
        'insert_after_paragraph' => 3,
        'default_color'          => DEFAULT_COLOR,
        'post_types'             => [ 'post' ],
        'listmonk_url'           => '',
        'listmonk_api_user'      => '',
        'listmonk_api_token'     => '',
        'capture_webhook_url'    => '',
        'captcha_site_key'       => '',
        'captcha_secret_key'     => '',
        'ctas'                   => [],
        // Opt-in offer variants, checked in order; first match wins, 'general' otherwise.
        // Each: ['key' => 'capital', 'post_types' => ['glosario'], 'term_ids' => [853, 876]].
        'optin_variants'         => [],
        // Paso 1 (2.9.0). Written by config/<site>/optin.php; all off by default.
        // Offer copy per variant key ('general' is the fallback): ['title' => '', 'text' => ''].
        'optin_texts'            => [],
        // Copy shared by every opt-in form; empty = keep the CTA's own value.
        'optin_common'           => [ 'button_label' => '', 'proof' => '', 'secondary_label' => '', 'placeholder' => '' ],
        // Sitewide notice (popup) printed in wp_footer.
        'optin_popup'            => [ 'enabled' => false, 'threshold' => 50, 'days_closed' => 7, 'days_subscribed' => 365 ],
        // End-of-post block: theme hook ('' = off) and the post types that get it.
        'optin_end'              => [ 'hook' => '', 'post_types' => [ 'post' ] ],
        // Offers with their own list, copy and pages, keyed by form id. Each prints on an action.
        'optin_offers'           => [],
    ];
}

/**
 * Retrieve current settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function get_plugin_settings(): array {
    return wp_parse_args(
        get_option( OPTION_KEY, [] ),
        defaults()
    );
}

/**
 * Default values for a single CTA entry.
 *
 * @return array<string, mixed>
 */
function cta_defaults(): array {
    return [
        'post_type'            => '',
        'taxonomy'             => '',
        'term_id'              => 0,
        'title'                => '',
        'text'                 => '',
        'button_label'         => '',
        'button_url'           => '',
        'button_type'          => 'link',
        'accent_color'         => '',
        'position'             => 'inline',
        // Opt-in form fields (only used when button_type = 'optin_form').
        'optin_list_uuid'      => '',
        'optin_success_msg'    => '',
        'optin_secondary_uuid'  => '',
        'optin_secondary_label' => '',
    ];
}

/**
 * Sanitize the full settings array before save.
 *
 * @param mixed $input Raw form input.
 * @return array<string, mixed>
 */
function sanitize( mixed $input ): array {
    $clean = defaults();

    if ( ! is_array( $input ) ) {
        return $clean;
    }

    $clean['enabled']                = ! empty( $input['enabled'] );
    $clean['insert_after_paragraph'] = max( 1, (int) ( $input['insert_after_paragraph'] ?? 3 ) );
    $clean['default_color']          = sanitize_hex_color( $input['default_color'] ?? DEFAULT_COLOR ) ?: DEFAULT_COLOR;
    $clean['listmonk_url']           = esc_url_raw( rtrim( $input['listmonk_url'] ?? '', '/' ) );
    $clean['listmonk_api_user']      = sanitize_text_field( $input['listmonk_api_user'] ?? '' );
    $clean['listmonk_api_token']     = sanitize_text_field( $input['listmonk_api_token'] ?? '' );
    $clean['capture_webhook_url']    = esc_url_raw( $input['capture_webhook_url'] ?? '' );
    // Turnstile keys are opaque tokens, not URLs/HTML — plain text sanitize is enough.
    $clean['captcha_site_key']       = sanitize_text_field( $input['captcha_site_key'] ?? '' );
    $clean['captcha_secret_key']     = sanitize_text_field( $input['captcha_secret_key'] ?? '' );

    // Post types — accept only registered public types.
    $clean['post_types'] = [];
    if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
        $public_types = get_post_types( [ 'public' => true ], 'names' );
        foreach ( $input['post_types'] as $pt ) {
            $pt = sanitize_key( $pt );
            if ( isset( $public_types[ $pt ] ) ) {
                $clean['post_types'][] = $pt;
            }
        }
    }
    if ( empty( $clean['post_types'] ) ) {
        $clean['post_types'] = [ 'post' ];
    }

    $clean['optin_variants'] = sanitize_variants( $input['optin_variants'] ?? [] );

    // Keys the settings screen does not post: keep the stored value so saving
    // the screen never wipes what config/<site>/optin.php wrote.
    $stored = get_option( \LeanCTAs\OPTION_KEY, [] );
    foreach ( [ 'optin_texts', 'optin_common', 'optin_popup', 'optin_end', 'optin_offers' ] as $k ) {
        $clean[ $k ] = sanitize_optin_key( $k, array_key_exists( $k, $input ) ? $input[ $k ] : ( $stored[ $k ] ?? null ) );
    }

    // CTAs.
    $valid_positions = [ 'inline', 'end', 'both', 'manual' ];
    $clean['ctas']   = [];

    if ( ! empty( $input['ctas'] ) && is_array( $input['ctas'] ) ) {
        foreach ( $input['ctas'] as $cta ) {
            if ( ! is_array( $cta ) ) {
                continue;
            }

            $position = sanitize_key( $cta['position'] ?? 'inline' );

            $button_type        = sanitize_key( $cta['button_type'] ?? 'link' );
            $valid_button_types = [ 'link', 'newsletter', 'community', 'optin_form' ];
            if ( ! in_array( $button_type, $valid_button_types, true ) ) {
                $button_type = 'link';
            }

            $clean['ctas'][] = [
                'post_type'         => sanitize_key( $cta['post_type'] ?? '' ),
                'taxonomy'          => sanitize_key( $cta['taxonomy'] ?? '' ),
                'term_id'           => (int) ( $cta['term_id'] ?? 0 ),
                'title'             => sanitize_text_field( $cta['title'] ?? '' ),
                'text'              => sanitize_textarea_field( $cta['text'] ?? '' ),
                'button_label'      => sanitize_text_field( $cta['button_label'] ?? '' ),
                'button_url'        => esc_url_raw( $cta['button_url'] ?? '' ),
                'button_type'       => $button_type,
                'accent_color'      => sanitize_hex_color( $cta['accent_color'] ?? '' ) ?: '',
                'position'          => in_array( $position, $valid_positions, true ) ? $position : 'inline',
                // Opt-in form fields.
                'optin_list_uuid'   => sanitize_text_field( $cta['optin_list_uuid'] ?? '' ),
                'optin_success_msg' => sanitize_text_field( $cta['optin_success_msg'] ?? '' ),
                'optin_secondary_uuid'  => sanitize_text_field( $cta['optin_secondary_uuid'] ?? '' ),
                'optin_secondary_label' => sanitize_text_field( $cta['optin_secondary_label'] ?? '' ),
            ];
        }
    }

    return $clean;
}

/**
 * Return the list of optin_list_uuid values configured across all CTAs.
 *
 * Used as an allowlist: any UUID submitted via the opt-in form must be in
 * this set, otherwise it is rejected. Prevents the handler from being used
 * as a proxy to subscribe addresses to arbitrary Listmonk lists.
 *
 * @return string[]
 */
function get_configured_optin_uuids(): array {
    $settings = get_plugin_settings();
    $uuids    = [];

    foreach ( $settings['ctas'] as $cta ) {
        if (
            ( $cta['button_type'] ?? '' ) === 'optin_form'
            && ! empty( $cta['optin_list_uuid'] )
        ) {
            // optin_list_uuid may be a single UUID or several comma-separated
            // (matches the old Forminator addon behaviour of one form → many lists).
            $uuids = array_merge( $uuids, parse_uuid_list( $cta['optin_list_uuid'] ) );
            // Secondary (cross-sell checkbox) list is also legitimate.
            if ( ! empty( $cta['optin_secondary_uuid'] ) ) {
                $uuids = array_merge( $uuids, parse_uuid_list( $cta['optin_secondary_uuid'] ) );
            }
        }
    }

    foreach ( $settings['optin_offers'] as $offer ) {
        $uuids[] = $offer['list_uuid'];
        $uuids   = array_merge( $uuids, array_column( $offer['extras'], 'list_uuid' ) );
    }

    return array_values( array_unique( $uuids ) );
}

/**
 * Parse a comma-separated list of Listmonk list UUIDs into a clean array.
 *
 * @param string $raw Raw value (one UUID or "uuid1,uuid2,…").
 * @return array<string>
 */
function parse_uuid_list( string $raw ): array {
    $parts = array_map( 'trim', explode( ',', $raw ) );
    return array_values( array_filter( $parts, static fn( $p ) => $p !== '' ) );
}

/**
 * Extract GA4 client_id and session_id from the visitor's GA cookies.
 *
 * Same-origin form POSTs (admin-post and REST fetch) carry the cookies, so the
 * server can read them and pass them to the capture webhook — the GA4
 * Measurement Protocol event then attributes to the visitor's real session.
 *
 * _ga cookie:        "GA1.1.123456789.1700000000"      → client_id "123456789.1700000000"
 * _ga_<stream>:      "GS1.1.1700000000.5.1...."        → session_id "1700000000"
 *
 * @return array{client_id: string, session_id: string}
 */
function get_ga_ids(): array {
    $client_id  = '';
    $session_id = '';

    if ( ! empty( $_COOKIE['_ga'] ) ) {
        $parts = explode( '.', sanitize_text_field( wp_unslash( $_COOKIE['_ga'] ) ) );
        if ( count( $parts ) >= 4 ) {
            $client_id = $parts[2] . '.' . $parts[3];
        }
    }

    foreach ( $_COOKIE as $name => $value ) {
        if ( 0 === strpos( (string) $name, '_ga_' ) ) {
            $parts = explode( '.', sanitize_text_field( wp_unslash( (string) $value ) ) );
            if ( count( $parts ) >= 3 ) {
                $session_id = $parts[2];
            }
            break;
        }
    }

    return [ 'client_id' => $client_id, 'session_id' => $session_id ];
}

/**
 * Cloudflare's published edge IP ranges (cloudflare.com/ips — v4 + v6).
 * Verify periodically; this list has been stable for years but is not
 * guaranteed permanent. Used to decide whether CF-Connecting-IP can be
 * trusted (see get_client_ip()).
 */
const CLOUDFLARE_IPV4_RANGES = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
    '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
];
const CLOUDFLARE_IPV6_RANGES = [
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
    '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

/**
 * Whether $ip falls inside $cidr (works for both IPv4 and IPv6).
 */
function ip_in_cidr( string $ip, string $cidr ): bool {
    [ $subnet, $bits ] = array_pad( explode( '/', $cidr ), 2, '0' );
    $bits = (int) $bits;

    $ip_bin     = @inet_pton( $ip );
    $subnet_bin = @inet_pton( $subnet );

    if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
        return false;
    }

    $full_bytes = intdiv( $bits, 8 );
    $rem_bits   = $bits % 8;

    if ( $full_bytes > 0 && substr( $ip_bin, 0, $full_bytes ) !== substr( $subnet_bin, 0, $full_bytes ) ) {
        return false;
    }

    if ( $rem_bits > 0 ) {
        $mask = chr( ( 0xFF << ( 8 - $rem_bits ) ) & 0xFF );
        if ( ( substr( $ip_bin, $full_bytes, 1 ) & $mask ) !== ( substr( $subnet_bin, $full_bytes, 1 ) & $mask ) ) {
            return false;
        }
    }

    return true;
}

/**
 * Whether $ip is a Cloudflare edge IP.
 */
function is_cloudflare_ip( string $ip ): bool {
    foreach ( array_merge( CLOUDFLARE_IPV4_RANGES, CLOUDFLARE_IPV6_RANGES ) as $cidr ) {
        if ( ip_in_cidr( $ip, $cidr ) ) {
            return true;
        }
    }
    return false;
}

/**
 * Get the real client IP.
 *
 * The site runs behind Cloudflare, so REMOTE_ADDR at the origin is always a
 * CF edge IP and CF-Connecting-IP carries the real visitor IP — UNLESS a
 * request reaches the origin directly (bypassing Cloudflare, e.g. if the
 * origin IP leaks), in which case CF-Connecting-IP is just an attacker-
 * supplied header and trusting it would let one spoofed IP evade the
 * per-IP rate limit entirely.
 *
 * Fix: only trust CF-Connecting-IP when REMOTE_ADDR (the TCP peer — cannot
 * be spoofed) is itself a known Cloudflare edge IP. Otherwise fall back to
 * REMOTE_ADDR, which is always the real connecting peer.
 *
 * @return string Sanitized IP string (empty string if not determinable).
 */
function get_client_ip(): string {
    $remote_addr = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );

    if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && is_cloudflare_ip( $remote_addr ) ) {
        return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
    }

    return $remote_addr;
}

/**
 * Get all public taxonomies with their terms, grouped for the admin selector.
 *
 * @return array<string, array{label: string, terms: \WP_Term[]}>
 */
function get_taxonomy_options(): array {
    $options    = [];
    $taxonomies = get_taxonomies( [ 'public' => true ], 'objects' );

    foreach ( $taxonomies as $tax ) {
        $terms = get_terms( [
            'taxonomy'   => $tax->name,
            'hide_empty' => false,
            'number'     => 200,
        ] );

        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            $options[ $tax->name ] = [
                'label' => $tax->labels->singular_name,
                'terms' => $terms,
            ];
        }
    }

    return $options;
}

/* ─────────────────────────────────────────────
   Opt-in attribution: form id + offer variant
───────────────────────────────────────────── */

/** Form ids an opt-in can report. Anything else becomes FORM_FALLBACK. */
const FORMS         = [ 'popup', 'fin_nota', 'pagina_suscripcion', 'otro' ];
const FORM_FALLBACK = 'otro';
/** Variant used when nothing matches (and outside single posts). */
const VARIANT_FALLBACK = 'general';

/**
 * Sanitize the ordered list of offer variants.
 *
 * Accepts either rows (['key'=>…, 'post_types'=>…, 'term_ids'=>…]) or the
 * admin textarea format "key | post_type,… | term_id,…" one per line.
 *
 * @param mixed $raw Raw value.
 * @return array<int, array{key: string, post_types: string[], term_ids: int[]}>
 */
function sanitize_variants( mixed $raw ): array {
    if ( is_string( $raw ) ) {
        $rows = [];
        foreach ( preg_split( '/\R/', $raw ) as $line ) {
            $parts = array_map( 'trim', explode( '|', $line ) );
            if ( '' === ( $parts[0] ?? '' ) ) {
                continue;
            }
            $rows[] = [
                'key'        => $parts[0],
                'post_types' => explode( ',', $parts[1] ?? '' ),
                'term_ids'   => explode( ',', $parts[2] ?? '' ),
            ];
        }
        $raw = $rows;
    }

    $clean = [];
    $seen  = [];
    foreach ( is_array( $raw ) ? $raw : [] as $row ) {
        if ( ! is_array( $row ) ) {
            continue;
        }
        $key = sanitize_key( (string) ( $row['key'] ?? '' ) );
        if ( '' === $key || VARIANT_FALLBACK === $key || isset( $seen[ $key ] ) ) {
            continue;
        }
        $seen[ $key ] = true;
        $clean[]      = [
            'key'        => $key,
            'post_types' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $row['post_types'] ?? [] ) ) ) ),
            'term_ids'   => array_values( array_filter( array_map( 'intval', (array) ( $row['term_ids'] ?? [] ) ) ) ),
        ];
    }

    return $clean;
}

/**
 * Variant keys that are valid on this site (configured ones + fallback).
 *
 * @return string[]
 */
function variant_keys(): array {
    $keys = array_column( get_plugin_settings()['optin_variants'], 'key' );
    $keys[] = VARIANT_FALLBACK;
    return $keys;
}

/** Clamp a submitted form id to the closed list. */
function normalize_form( string $form ): string {
    $form = sanitize_key( $form );
    return in_array( $form, FORMS, true ) || isset( get_plugin_settings()['optin_offers'][ $form ] ) ? $form : FORM_FALLBACK;
}

/** Clamp a submitted variant to the configured keys. */
function normalize_variant( string $variant ): string {
    $variant = sanitize_key( $variant );
    return in_array( $variant, variant_keys(), true ) ? $variant : VARIANT_FALLBACK;
}

/**
 * Offer variant for the page being rendered.
 *
 * Depends only on the URL (queried post), so it is safe under full-page
 * cache. Outside single posts it is always the fallback. Works from
 * the_content, theme hooks and wp_footer alike.
 */
function resolve_variant(): string {
    static $memo = null;
    if ( null !== $memo ) {
        return $memo;
    }

    $memo    = VARIANT_FALLBACK;
    $post_id = is_singular() ? (int) get_queried_object_id() : 0;
    if ( ! $post_id ) {
        return $memo;
    }

    $type = (string) get_post_type( $post_id );
    $tags = null;

    foreach ( get_plugin_settings()['optin_variants'] as $v ) {
        if ( in_array( $type, $v['post_types'], true ) ) {
            return $memo = $v['key'];
        }
        if ( $v['term_ids'] ) {
            if ( null === $tags ) {
                // All taxonomies of the post (term ids are unique site-wide).
                // get_the_terms() reads the term cache primed by the main query.
                $tags = [];
                foreach ( get_object_taxonomies( $type ) as $tax ) {
                    $terms = get_the_terms( $post_id, $tax );
                    if ( is_array( $terms ) ) {
                        $tags = array_merge( $tags, array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) );
                    }
                }
            }
            if ( array_intersect( $v['term_ids'], $tags ) ) {
                return $memo = $v['key'];
            }
        }
    }

    return $memo;
}

/**
 * Sanitize one of the paso-1 opt-in keys (texts, common copy, popup, end block).
 *
 * @param string $key   Setting key.
 * @param mixed  $value Raw value.
 * @return array<string, mixed>
 */
function sanitize_optin_key( string $key, mixed $value ): array {
    $value = is_array( $value ) ? $value : [];
    $def   = defaults()[ $key ];

    switch ( $key ) {
        case 'optin_texts':
            $out = [];
            foreach ( $value as $variant => $t ) {
                $variant = sanitize_key( (string) $variant );
                if ( '' !== $variant && is_array( $t ) ) {
                    $out[ $variant ] = [
                        'title' => sanitize_text_field( $t['title'] ?? '' ),
                        'text'  => sanitize_text_field( $t['text'] ?? '' ),
                    ];
                }
            }
            return $out;
        case 'optin_common':
            $out = [];
            foreach ( array_keys( $def ) as $k ) {
                $out[ $k ] = sanitize_text_field( (string) ( $value[ $k ] ?? '' ) );
            }
            return $out;
        case 'optin_popup':
            return [
                'enabled'         => ! empty( $value['enabled'] ),
                'threshold'       => min( 95, max( 5, (int) ( $value['threshold'] ?? $def['threshold'] ) ) ),
                'days_closed'     => max( 1, (int) ( $value['days_closed'] ?? $def['days_closed'] ) ),
                'days_subscribed' => max( 1, (int) ( $value['days_subscribed'] ?? $def['days_subscribed'] ) ),
            ];
        case 'optin_end':
            $types = array_values( array_filter( array_map( 'sanitize_key', (array) ( $value['post_types'] ?? $def['post_types'] ) ) ) );
            return [
                'hook'       => preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $value['hook'] ?? '' ) ) ),
                'post_types' => $types ?: $def['post_types'],
            ];
        case 'optin_offers':
            $out = [];
            foreach ( $value as $form => $o ) {
                $form = sanitize_key( (string) $form );
                $uuid = is_array( $o ) ? parse_uuid_list( (string) ( $o['list_uuid'] ?? '' ) ) : [];
                $hook = is_array( $o ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $o['hook'] ?? '' ) ) ) : '';
                // One list and one place per offer; a form id the plugin already uses is not an offer.
                if ( '' === $form || '' === $hook || in_array( $form, FORMS, true ) || 1 !== count( $uuid ) || ! wp_is_uuid( $uuid[0] ) ) {
                    continue;
                }
                $out[ $form ] = [ 'list_uuid' => $uuid[0], 'hook' => $hook ];
                // Other lists the reader can tick. Never ticked beforehand.
                $extras = [];
                foreach ( (array) ( $o['extras'] ?? [] ) as $extra ) {
                    $extra_uuid = is_array( $extra ) ? parse_uuid_list( (string) ( $extra['list_uuid'] ?? '' ) ) : [];
                    if ( 1 === count( $extra_uuid ) && wp_is_uuid( $extra_uuid[0] ) ) {
                        $extras[] = [ 'list_uuid' => $extra_uuid[0], 'name' => sanitize_text_field( (string) ( $extra['name'] ?? '' ) ), 'label' => sanitize_text_field( (string) ( $extra['label'] ?? '' ) ) ];
                    }
                }
                $out[ $form ]['extras'] = $extras;
                foreach ( [ 'title', 'text', 'button_label', 'proof', 'success_msg' ] as $k ) {
                    $out[ $form ][ $k ] = sanitize_text_field( (string) ( $o[ $k ] ?? '' ) );
                }
            }
            return $out;
    }
    return $def;
}

/**
 * Copy for an opt-in form: title/text of the variant (popup and end block
 * only, falling back to 'general') plus the common overrides.
 *
 * @return array{title: string, text: string, button_label: string, proof: string, secondary_label: string}
 */
function optin_copy( string $form, string $variant ): array {
    $s     = get_plugin_settings();
    $offer = $s['optin_offers'][ $form ] ?? null;
    if ( $offer ) {
        return array_intersect_key( $offer, array_flip( [ 'title', 'text', 'button_label', 'proof' ] ) )
            + [ 'secondary_label' => '', 'placeholder' => $s['optin_common']['placeholder'] ?? '' ];
    }
    $texts = $s['optin_texts'];
    $t     = in_array( $form, [ 'popup', 'fin_nota' ], true )
        ? ( $texts[ $variant ] ?? $texts[ VARIANT_FALLBACK ] ?? [] )
        : [];
    return [ 'title' => $t['title'] ?? '', 'text' => $t['text'] ?? '' ] + wp_parse_args( $s['optin_common'], defaults()['optin_common'] );
}

/**
 * Forms rendered on this request (lets the popup stay away from pages that
 * already show the subscription form).
 *
 * @return string[]
 */
function rendered_forms( string $add = '' ): array {
    static $forms = [];
    if ( '' !== $add ) {
        $forms[] = $add;
    }
    return $forms;
}

