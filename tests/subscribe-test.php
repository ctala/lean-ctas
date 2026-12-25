<?php
declare(strict_types=1);
namespace LeanCTAs\Helpers {
    function get_plugin_settings() {return $GLOBALS['settings'];}
    function get_ga_ids(){return ['client_id'=>'qa','session_id'=>'1'];}
}
namespace {
    if(PHP_SAPI!=='cli') exit;
    define('ABSPATH',__DIR__.'/');
    function add_action(...$args){}
    function wp_json_encode($d){return json_encode($d);}
    function trailingslashit($s){return rtrim($s,'/').'/';}
    function __($s,...$args){return $s;}
    class WP_Error { public function __construct(public string $code, public string $message){} }
    function is_wp_error($x){return $x instanceof WP_Error;}
    function wp_remote_retrieve_response_code($r){return $r['response']['code'];}
    function wp_remote_retrieve_body($r){return $r['body'];}
    function reply(int $n,string $b=''): array{return ['response'=>['code'=>$n],'body'=>$b];}
    function check(bool $ok,string $name): void{if(!$ok)throw new RuntimeException($name);}
    function wp_remote_post($url,$args){
        global $requests,$responses;
        $requests[]=[$url,$args];
        check(!empty($responses),'Unexpected request');
        return array_shift($responses);
    }
    require __DIR__.'/../includes/subscribe.php';
    $fallback='https://list.test/api/public/subscription';
    $settings=['listmonk_url'=>'https://list.test/'];
    $sample='test@example.com';
    $ids=['11111111-1111-4111-a111-111111111111','22222222-2222-4222-8222-222222222222'];
    $ok=reply(200,'{"data":{"has_optin":true}}');
    $already=reply(200,'{"data":{"has_optin":false}}');
    $offline=new WP_Error('offline','Network failed');
    $tests=0;
    function attempt(array $mocks,bool $accepted,bool $webhook=false): void{
        global $settings,$sample,$ids,$fallback,$requests,$responses,$tests;
        $tests++; $requests=[];$responses=$mocks;
        $settings['capture_webhook_url']=$webhook?'https://hooks.test/capture':'';
        $out=\LeanCTAs\Subscribe\deliver_capture($sample,$ids,'https://blog.test');
        check($accepted? $out===true : is_wp_error($out),"Unexpected outcome for #".$tests);
        check(empty($responses) && count($requests)===count($mocks),'Unexpected retries');
        if($webhook){
            check($requests[0][0]==='https://hooks.test/capture','Webhook not called');
            check($requests[0][1]['timeout']>8,'Webhook cut off downstream request');
        }
        if(!$webhook || count($requests)>1){
            [$url,$req]=end($requests);
            check($url===$fallback && ($req['redirection']??null)===0,'Redirects or unexpected API');
            check(json_decode($req['body'],true)===['email'=>$sample,'list_uuids'=>$ids],'Changed lists or extra data');
            check(!isset($req['headers']['Authorization']),'Privileged mutation');
            if(!$accepted)check(!str_contains($out->message,'private-detail'),'Leaked response');
        }
    }
    attempt([$ok],true);attempt([$already],true);
    foreach([301,302,307,308,400,401,403,404,409,410,422,429,500,502,503] as $code)
        attempt([reply($code,'{"message":"private-detail","data":{"has_optin":true}}')],false);
    foreach(['','bad','<html>ok</html>','{"data":true}','{"data":{}}','{"data":{"has_optin":"false"}}']as $bad)
        attempt([reply(200,$bad)],false);
    attempt([$offline],false);
    attempt([reply(200,'{"success":true}')],true,true);
    foreach (['', '<html>error</html>', '{}', '{"success":false}', '{"success":"true"}', '{"success":1}', 'null', 'not-json'] as $body) {
        attempt([reply(200,$body),$ok],true,true);
        attempt([reply(200,$body),reply(429)],false,true);
    }
    foreach ([202,204,301,302,307,400] as $code) {
        attempt([reply($code,'{"success":true}'),$already],true,true);
    }
    attempt([reply(503),$ok],true,true);
    attempt([$offline,$already],true,true);
    attempt([$offline,reply(429)],false,true);
    attempt([reply(502),$offline],false,true);
    echo PHP_VERSION, " ", $tests, " cases OK\n";
}
