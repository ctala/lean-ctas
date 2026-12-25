<?php
/**
 * Ecosistema Startup — opt-in configuration (source of truth).
 *
 * Applies ONLY the opt-in keys of lean_ctas_settings (optin_variants, optin_texts,
 * optin_common, optin_popup, optin_end, optin_offers); CTAs (CAR kit blocks,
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

// Offer copy, approved word by word by Cristian on 2026-12-10 (change
// captura-daily-shot, task 6.2). Any change needs his OK again.
$texts = [
    'capital'  => [ 'title' => 'Quién levantó capital y quién compró a quién', 'text' => 'Cada mañana, las rondas, las compras y todo lo demás que pasó en el ecosistema startup.' ],
    'ia'       => [ 'title' => 'Lo que se mueve en IA y startups, cada mañana', 'text' => 'Qué lanzaron, quién levantó capital y qué más pasó en el ecosistema. En 2 minutos.' ],
    'general'  => [ 'title' => 'Lo que pasó hoy en el ecosistema startup', 'text' => 'Rondas, lanzamientos y noticias del mundo hispano y de afuera, resumidas cada mañana.' ],
    'glosario' => [ 'title' => 'Lo que pasa en el ecosistema startup, cada mañana', 'text' => 'Rondas, lanzamientos y compras donde vas a ver estos términos en uso. En 2 minutos.' ],
];

$common = [
    'button_label'    => 'Quiero recibirlo',
    'proof'           => 'Lo leen miles de emprendedores · Gratis · Te das de baja con un clic',
    'secondary_label' => 'También quiero Navegando Sin Un Mapa, el análisis semanal de Cristian Tala',
    'placeholder'     => 'tu@correo.com',
];

// Notice: opens at 50% of the post; 7 days after closing, 365 after subscribing.
$popup = [ 'enabled' => true, 'threshold' => 50, 'days_closed' => 7, 'days_subscribed' => 365 ];

// End-of-post block: same hook and post type as GP Element 55568 (post:post).
$end = [ 'hook' => 'generate_after_main_content', 'post_types' => [ 'post' ] ];

// Weekly calls alert: its own Listmonk list (confirmed opt-in). Copy approved by
// Cristian on 2026-12-25 (change alerta-de-convocatorias, repo ctala/ecosistema-agents).
// Listmonk list 23 (public, double opt-in).
$offers = [
    'convocatorias' => [
        'list_uuid'    => 'b1d635ee-1949-4a8e-a0ee-48b8bba95f4a',
        'title'        => 'Convocatorias para tu startup, los martes',
        'text'         => 'Las nuevas y las que están por cerrar, con país, fecha de cierre y enlace a cada una.',
        'button_label' => 'Quiero recibirlas',
        'proof'        => 'Gratis · Te das de baja con un clic',
        'success_msg'  => 'Falta un paso: abre el correo que te enviamos y confirma. Sin eso no podemos escribirte.',
        'extras'       => [
            [
                'list_uuid' => '2c6f425d-96d9-47b6-bc7b-761dd04e185f', // Daily Shot.
                'name'      => 'Suma el Daily Shot, cada mañana.',
                'label'     => 'Quién levantó capital, quién compró a quién y qué se lanzó. En español y en 2 minutos.',
            ],
            [
                'list_uuid' => '2bef0687-a63d-4717-aa4e-8389cf8dcebb', // Navegando Sin Un Mapa.
                'name'      => 'Suma Navegando Sin Un Mapa, los lunes.',
                'label'     => 'Cristian Tala vendió su startup y ahora construye con agentes de IA. Cuenta qué le funcionó, qué le salió mal y te deja algo para aplicar esa semana.',
            ],
        ],
        // Section, calls and country pages (ecosistema-convocatorias 1.10.1).
        'hook'         => 'eco_conv_alert_slot',
    ],
];

$option = get_option( LeanCTAs\OPTION_KEY, [] );
$keys   = [ 'optin_variants', 'optin_texts', 'optin_common', 'optin_popup', 'optin_end', 'optin_offers' ];
$before = wp_json_encode( array_intersect_key( $option, array_flip( $keys ) ) );

$option['optin_variants'] = LeanCTAs\Helpers\sanitize_variants( $variants );
$option['optin_texts']    = LeanCTAs\Helpers\sanitize_optin_key( 'optin_texts', $texts );
$option['optin_common']   = LeanCTAs\Helpers\sanitize_optin_key( 'optin_common', $common );
$option['optin_popup']    = LeanCTAs\Helpers\sanitize_optin_key( 'optin_popup', $popup );
$option['optin_end']      = LeanCTAs\Helpers\sanitize_optin_key( 'optin_end', $end );
$option['optin_offers']   = LeanCTAs\Helpers\sanitize_optin_key( 'optin_offers', $offers );

$after = wp_json_encode( array_intersect_key( $option, array_flip( $keys ) ) );
if ( $after === $before ) {
    echo "lean-ctas: opt-in sin cambios\n";
    return;
}

update_option( LeanCTAs\OPTION_KEY, $option );
wp_cache_delete( LeanCTAs\OPTION_KEY, 'options' );
wp_cache_delete( 'alloptions', 'options' );

$saved = array_intersect_key( get_option( LeanCTAs\OPTION_KEY ), array_flip( $keys ) );
echo 'lean-ctas: opt-in actualizado: ' . implode( ', ', array_keys( $saved ) ) . "\n";
