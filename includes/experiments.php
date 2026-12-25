<?php
declare(strict_types=1);

namespace LeanCTAs\Experiments;

use WP_Error;
use WP_REST_Request;
use function LeanCTAs\Frontend\{insert_after_paragraph,render};

defined('ABSPATH') || exit;

const META = '_lean_cta_article_v1';
const API = 'lean-ctas/v1';
const SCRIPT = 'lean-cta-article';

add_action('rest_api_init', __NAMESPACE__ . '\\routes');
function problem(string $message, int $status = 400): WP_Error {
    return new WP_Error('lean_cta_article', $message, ['status' => $status]);
}

function authorize(WP_REST_Request $request): bool {
    $id = (int) $request->get_url_params()['id'];
    return get_post_type($id) === 'post' && current_user_can('edit_post', $id)
        && current_user_can('publish_posts');
}

function routes(): void {
    $uri = '/articles/(?P<id>[1-9][0-9]{0,9})';
    register_rest_route(API, $uri, [
        'methods' => 'GET,PUT,DELETE',
        'permission_callback' => __NAMESPACE__ . '\\authorize',
        'callback' => __NAMESPACE__ . '\\article',
    ]);
}

// No CTA URL, HTML, shortcode or tracking script may come from generated copy.
function validate($body) {
    if (!is_array($body) || array_diff(array_keys($body), ['key','position','ends_at','variants'])) {
        return problem('Unexpected fields.');
    }
    $key = $body['key'] ?? null;
    $position = $body['position'] ?? 'inline';
    $end = $body['ends_at'] ?? null;
    $arms = $body['variants'] ?? null;
    if (!is_string($key) || !preg_match('/^[a-z][a-z0-9]{0,19}$/D', $key)
        || !in_array($position, ['inline','end'], true)
        || !is_int($end) || $end <= time() || $end > time() + 90 * DAY_IN_SECONDS
        || !is_array($arms) || !array_is_list($arms) || !in_array(count($arms), [1,2], true)) {
        return problem('Expected a short key, inline/end, a future Unix expiry within 90 days and one or two variants.');
    }
    $out = [];
    foreach ($arms as $arm) {
        if (!is_array($arm) || count($arm) !== 3) {
            return problem('Invalid variant.');
        }
        $copy = [];
        foreach (['title'=>120,'text'=>480,'button_label'=>65] as $field=>$max) {
            $v = $arm[$field] ?? null;
            if (!is_string($v) || !trim($v) || preg_match('~[<>\[\]\x00-\x1f]|https?://~i', $v)
                || count(preg_split('//u', $v, -1, PREG_SPLIT_NO_EMPTY)) > $max) {
                return problem('Invalid field: ' . $field);
            }
            $copy[$field] = trim($v);
        }
        $out[] = $copy;
    }
    if (isset($out[1]) && $out[0] === $out[1]) {
        return problem('Variants must differ.');
    }
    return ['key'=>$key, 'position'=>$position, 'ends_at'=>$end, 'variants'=>$out];
}

function token(int $id, array $cfg, int $index): string {
    $digest = substr(hash('sha256', wp_json_encode($cfg)),0,12);
    return 'lc-' . $id . '-' . $cfg['key'] . '-' . $digest . '-' . ($index ? 'b' : 'a') . '-' . $cfg['position'];
}

function article(WP_REST_Request $request) {
    $id = (int) $request->get_url_params()['id'];
    $old = get_post_meta($id, META, true);
    if ($request->get_method() === 'DELETE') {
        if ($old && !delete_post_meta($id, META, $old)) {
            return problem('Conflict removing override.',409);
        }
        if ($old) {
            clean_post_cache($id);
            do_action('lean_ctas_article_changed', $id);
        }
        return ['enabled'=>false];
    }
    $cfg = $old;
    if ($request->get_method() === 'PUT') {
        $cfg = validate($request->get_json_params());
        if (is_wp_error($cfg)) {
            return $cfg;
        }
        if ($old !== $cfg) {
            if ($old && $old['ends_at'] > time()) {
                return problem('Active experiment. Delete before replacing.',409);
            }
            $ok = $old ? update_post_meta($id, META, wp_slash($cfg), $old) : add_post_meta($id, META, wp_slash($cfg), true);
            if (!$ok) {
                return problem('Configuration conflict.',409);
            }
            clean_post_cache($id);
            do_action('lean_ctas_article_changed', $id);
        }
    }
    if (!$cfg) {
        return ['enabled'=>false];
    }
    $tokens = [];
    foreach (array_keys($cfg['variants']) as $i) {
        $tokens[] = token($id, $cfg, $i);
    }
    return ['enabled'=>$cfg['ends_at'] > time(),'config'=>$cfg,'utm_content'=>$tokens];
}

function inject(string $content, array $base, int $paragraph): ?string {
    $id = (int) get_the_ID();
    if (!is_singular('post') || get_queried_object_id() !== $id || is_feed() || is_preview()
        || is_user_logged_in() && current_user_can('edit_post',$id)
        || !in_array($base['button_type'] ?? '', ['community','link'], true)
        || !preg_match('~^https://[^/]+/~i', $base['button_url'] ?? '')) {
        return null;
    }
    $cfg = get_post_meta($id, META, true);
    if (!$cfg || $cfg['ends_at'] <= time()) {
        return null;
    }
    $arms = [];
    foreach ($cfg['variants'] as $i=>$copy) {
        $t = token($id,$cfg,$i);
        $cta = array_replace($base,$copy);
        $cta['button_url'] = add_query_arg('utm_content',$t,$base['button_url']);
        $arms[] = ['token'=>$t,'html'=>render($cta)];
    }
    $data = ['arms'=>$arms,'end'=>$cfg['ends_at'],
        'pageOnly'=>(bool) apply_filters('lean_ctas_page_only', false, $id)];
    wp_enqueue_script(SCRIPT, plugins_url('assets/article.js',dirname(__DIR__).'/lean-ctas.php'), [], \LeanCTAs\VERSION, true);
    $html = '<div data-lean-test="' . esc_attr(wp_json_encode($data)) . '">' . render($base) . '</div>';
    return $cfg['position'] === 'end' ? $content . $html : insert_after_paragraph($content,$html,$paragraph);
}
