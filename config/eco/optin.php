<?php
/**
 * Ecosistema Startup — opt-in configuration (source of truth).
 *
 * Applies ONLY the opt-in keys of lean_ctas_settings; CTAs (CAR kit blocks,
 * convocatorias, the optin_form entry) and credentials are left untouched.
 * Idempotent: running it twice leaves the option identical.
 *
 *   wp eval-file wp-content/plugins/lean-ctas/config/eco/optin.php          (PROD)
 *   wp --path=$HOME/staging/public_html eval-file …/config/eco/optin.php   (staging)
 *
 * Term ids verified in PROD and staging on 2026-12-10 (change captura-daily-shot,
 * repo ctala/ecosistema-startup-team). Order matters: first match wins.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$variants = [
    // Glossary entries (post type).
    [ 'key' => 'glosario', 'post_types' => [ 'glosario' ], 'term_ids' => [] ],
    // capital de riesgo · inversiones · financiacion
    [ 'key' => 'capital', 'post_types' => [], 'term_ids' => [ 853, 876, 679 ] ],
    // inteligencia artificial · software · saas · computacion en la nube · ciberseguridad
    [ 'key' => 'ia', 'post_types' => [], 'term_ids' => [ 151, 749, 1040, 1880, 195 ] ],
];

$option = get_option( LeanCTAs\OPTION_KEY, [] );
$before = wp_json_encode( $option['optin_variants'] ?? null );

$option['optin_variants'] = LeanCTAs\Helpers\sanitize_variants( $variants );

if ( wp_json_encode( $option['optin_variants'] ) === $before ) {
    echo "lean-ctas: optin_variants sin cambios\n";
    return;
}

update_option( LeanCTAs\OPTION_KEY, $option );
wp_cache_delete( LeanCTAs\OPTION_KEY, 'options' );
wp_cache_delete( 'alloptions', 'options' );

$saved = get_option( LeanCTAs\OPTION_KEY )['optin_variants'] ?? [];
echo 'lean-ctas: optin_variants = ' . wp_json_encode( $saved ) . "\n";
