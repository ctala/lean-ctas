<?php
/**
 * Offers with their own list. Runs inside a throwaway WordPress:
 *   wp eval-file wp-content/plugins/lean-ctas/tests/offer-test.php
 * It overwrites the plugin settings: never run it on a real site.
 */
defined( 'ABSPATH' ) || exit( 1 );
if ( ! getenv( 'LEAN_CTAS_SANDBOX' ) ) {
    exit( "Only in a sandbox\n" );
}

use function LeanCTAs\Helpers\{get_configured_optin_uuids, normalize_form, optin_copy, sanitize_optin_key};

$n     = 0;
$check = function ( bool $ok, string $name ) use ( &$n ): void {
    if ( ! $ok ) {
        echo "FAIL $name\n";
        exit( 1 );
    }
    $n++;
};
$daily = '11111111-1111-4111-a111-111111111111';
$calls = '22222222-2222-4222-8222-222222222222';
$week  = '33333333-3333-4333-8333-333333333333';
$note  = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Nota', 'post_content' => '<p>Uno</p><p>Dos</p>' ] );
$call  = wp_insert_post( [ 'post_type' => 'convocatoria', 'post_status' => 'publish', 'post_title' => 'Fondo', 'post_content' => '<p>Uno</p><p>Dos</p>' ] );
update_post_meta( $call, 'conv_status', 'abierta' );
update_post_meta( $call, 'conv_fecha_cierre', gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
wp_set_object_terms( $call, 'abierta', 'conv-estado' );
$hub   = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Chile', 'post_content' => '[convocatorias_pais pais="Chile" en="en Chile"]' ] );
$other = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Otra', 'post_content' => '<p>Otra</p>' ] );
$offer = [ 'list_uuid' => $calls, 'title' => 'Título <b>x</b>', 'text' => 'Texto', 'button_label' => 'Quiero recibirlas', 'proof' => 'Gratis', 'success_msg' => 'Falta un paso', 'hook' => 'eco_conv_alert_slot', 'extras' => [ [ 'list_uuid' => $daily, 'label' => 'También el diario' ], [ 'list_uuid' => $week, 'label' => 'También el semanal <i>x</i>' ], [ 'list_uuid' => 'mala', 'label' => 'No sale' ] ] ];
$base  = [
    'enabled'      => true,
    'post_types'   => [ 'post', 'convocatoria' ],
    'ctas'         => [ [ 'button_type' => 'optin_form', 'position' => 'manual', 'optin_list_uuid' => $daily, 'optin_secondary_uuid' => '33333333-3333-4333-8333-333333333333' ] + LeanCTAs\Helpers\cta_defaults() ],
    'optin_common' => [ 'button_label' => 'Quiero recibirlo', 'proof' => 'Lo leen miles', 'secondary_label' => 'También Navegando', 'placeholder' => 'tu@correo.com' ],
    'optin_popup'  => [ 'enabled' => true, 'threshold' => 50, 'days_closed' => 7, 'days_subscribed' => 365 ],
];
$save  = fn( array $o ) => update_option( LeanCTAs\OPTION_KEY, $o );
$page  = fn( int $id ): string => wp_remote_retrieve_body( wp_remote_get( str_replace( home_url(), 'http://web', get_permalink( $id ) ), [ 'headers' => [ 'Host' => 'localhost:8099' ] ] ) );
$form  = fn( string $id ): string => 'data-form="' . $id . '"';
$clean = fn( string $h ): string => preg_replace( '/lc\d+|lc_(email|hp|sec)_\w+/', '', $h );

$save( $base );
$before = [ $page( $note ), $page( $other ), $page( $call ) ];
$check( str_contains( $before[0], $form( 'popup' ) ), 'the daily notice renders' );
$check( ! str_contains( $before[2], $form( 'convocatorias' ) ), 'no offer configured, no offer form' );
$check( ! in_array( $calls, get_configured_optin_uuids(), true ), 'the list is refused until configured' );

$save( $base + [ 'optin_offers' => sanitize_optin_key( 'optin_offers', [ 'convocatorias' => $offer, 'popup' => $offer, 'sin_lista' => [ 'list_uuid' => '' ] + $offer ] ) ] );
$check( [ 'convocatorias' ] === array_keys( get_option( LeanCTAs\OPTION_KEY )['optin_offers'] ), 'no list or a taken id is not an offer' );
$check( in_array( $calls, get_configured_optin_uuids(), true ) && in_array( $daily, get_configured_optin_uuids(), true ), 'both lists allowed' );
$check( 'convocatorias' === normalize_form( 'convocatorias' ) && 'otro' === normalize_form( 'nope' ) && 'popup' === normalize_form( 'popup' ), 'form ids' );
$check( 'Lo leen miles' === optin_copy( 'popup', 'general' )['proof'] && 'Gratis' === optin_copy( 'convocatorias', 'general' )['proof'], 'each form keeps its own copy' );

$after = [ $page( $note ), $page( $other ) ];
$list  = wp_remote_retrieve_body( wp_remote_get( 'http://web/?post_type=convocatoria', [ 'headers' => [ 'Host' => 'localhost:8099' ] ] ) );
$check( str_contains( $list, 'post-type-archive-convocatoria' ) && str_contains( $list, 'eco-conv-archive' ), 'the archive is the one of the plugin' );
$check( str_contains( $list, "new CustomEvent('leanctas:subscribed'" ), 'the archive carries the script of the form' );
$check( $clean( $after[0] ) === $clean( $before[0] ) && $clean( $after[1] ) === $clean( $before[1] ), 'notes and other pages do not change' );
foreach ( [ $call, $hub, 0 ] as $id ) {
    $html = $id ? $page( $id ) : $list;
    $check( 1 === substr_count( $html, $form( 'convocatorias' ) ), 'one offer form' );
    preg_match( '~<form[^>]*data-form="convocatorias".*?</form>~s', $html, $m );
    $check( str_contains( $m[0], 'data-list="' . $calls . '"' ) && str_contains( $m[0], 'name="lc_list" value="' . $calls . '"' ), 'only its own list by default' );
    $check( ! str_contains( $m[0], 'También Navegando' ) && ! str_contains( $m[0], 'Lo leen miles' ), 'nothing from the daily offer' );
    preg_match_all( '~<input type="checkbox"[^>]*>~', $m[0], $boxes );
    $check( 2 === count( $boxes[0] ) && ! str_contains( implode( $boxes[0] ), 'checked' ), 'two boxes, neither ticked' );
    $check( str_contains( $boxes[0][0], $daily ) && str_contains( $boxes[0][1], $week ) && ! str_contains( $m[0], '<i>' ), 'each box with its list' );
    $check( str_contains( $m[0], 'data-success="Falta un paso"' ) && ! str_contains( $html, 'Título <b>' ), 'closing message, no markup in the title' );
    $check( 1 === substr_count( $html, $form( 'popup' ) ), 'the daily notice stays' );
}
$sent = [];
add_filter( 'pre_http_request', function ( $r, $args, $url ) use ( &$sent ) {
    $sent[] = [ $url, json_decode( $args['body'], true ) ];
    return [ 'response' => [ 'code' => 200 ], 'body' => '{"success":true}', 'headers' => [], 'cookies' => [] ];
}, 10, 3 );
$save( [ 'capture_webhook_url' => 'https://hooks.test/x' ] + get_option( LeanCTAs\OPTION_KEY ) );
$post = function ( string $uuid ): WP_REST_Response {
    $r = new WP_REST_Request( 'POST', '/lean-ctas/v1/subscribe' );
    $r->set_header( 'content-type', 'application/json' );
    $r->set_body( wp_json_encode( [ 'email' => 'persona@example.com', 'list_uuid' => $uuid, 'hp' => '', 'form' => 'convocatorias', 'variant' => 'general' ] ) );
    return rest_do_request( $r );
};
$check( ! empty( $post( $calls )->get_data()['success'] ), 'a signup is accepted' );
$check( [ $calls ] === $sent[0][1]['list_uuids'] && 'convocatorias' === $sent[0][1]['form'], 'it travels with its list and form' );
$post( "$calls,$daily,$week" );
$check( [ $calls, $daily, $week ] === $sent[1][1]['list_uuids'], 'the ticked lists travel together' );
$post( '99999999-9999-4999-8999-999999999999' );
$post( "$calls,99999999-9999-4999-8999-999999999999" );
$check( 2 === count( $sent ), 'an unknown list never leaves the site' );
echo "OK $n\n";
