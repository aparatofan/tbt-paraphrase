<?php
// Run with php tests/test.php. No network or WordPress installation required.
if (PHP_SAPI !== 'cli' && !defined('WASM_TEST')) exit;
define('ABSPATH',__DIR__);
define('TBT_NOTES_OPENAI_API_KEY','stub');
define('TBT_NOTES_ELEVENLABS_API_KEY','stub');
function add_action($name,$callback,...$args){$GLOBALS['actions'][$name]=$callback;}
function apply_filters($name,$value){return $value;}
function is_user_logged_in(){return get_current_user_id()>0;}
function get_current_user_id(){return $GLOBALS['uid']??1;}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps']??[],true);}
function tbt_hub_is_teacher(){return current_user_can('manage_tbt_notes');}
function get_post_field($name,$id){return $GLOBALS['author'];}
function nocache_headers(){}
function wp_enqueue_style(...$args){}
function wp_enqueue_script(...$args){}
function wp_localize_script($handle,$object,$vars){$GLOBALS['vars']=$vars;}
function wp_create_nonce($action){return $action;}
function check_ajax_referer($action,$key){if ($_POST[$key]!==$action) throw new RuntimeException('Bad nonce');}
function wp_send_json_error($message,$code){throw new RuntimeException($message);}
function wp_send_json_success($data){throw new Exception('Unexpected success');}
function wp_unslash($value){return $value;}
function admin_url($path){return $path;}
function plugins_url($path,$file){return $path;}
function add_filter(...$args){}
function add_shortcode($name,$callback){$GLOBALS['shortcodes'][$name]=$callback;}
function sanitize_text_field($s){return trim(strip_tags($s));}
function absint($s){return abs((int)$s);}
function wp_slash($s){return $s;}
function wp_insert_post($post,$errors){$GLOBALS['author']=$post['post_author'];return $post['ID'] ?: 7;}
function get_post_type($id){return $id===7?'tbt_paraphrase':'';}
function get_post_status($id){return 'publish';}
function update_post_meta($id,$key,$data){$GLOBALS['meta']=$data;}
function get_post_meta(...$args){return $GLOBALS['meta'];}
function is_wp_error($thing){return false;}
function wp_json_encode($thing){return json_encode($thing);}
function wp_remote_retrieve_response_code($r){return $GLOBALS['http']??200;}
function wp_remote_retrieve_body($r){return $r;}
function wp_remote_post($url,$options){
    $GLOBALS['calls'][]=$url;
    if (isset($options['headers']['xi-api-key'])) return 'ID3'.str_repeat('x',500);
    return json_encode(['choices'=>[['message'=>['content'=>json_encode(['rows'=>$GLOBALS['rows']])]]]]);
}
function wp_upload_dir(){return ['basedir'=>$GLOBALS['tmp'],'baseurl'=>'https://example.test','error'=>false];}
function wp_mkdir_p($d){return is_dir($d)||mkdir($d,0700,true);}
function wp_generate_password(...$args){return 'test';}
function esc_html($s){return htmlspecialchars($s);}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function selected($a,$b){if ($a===$b) echo 'selected';}
function get_posts($opts){$GLOBALS["query"]=$opts;return [];}
function check($ok,$msg){if (!$ok) throw new Exception($msg);}
function rejects($fn){try{$fn();}catch(RuntimeException $e){return;} throw new Exception('Expected rejection');}
use function TBT\Paraphrase\{handle,contexts,recording,exercise};
require dirname(__DIR__).'/tbt-paraphrase.php';
$tmp=sys_get_temp_dir().'/para-'.bin2hex(random_bytes(5));
$rows=[
    ['original'=>'It would be wise for us to take raincoats.','opening'=>'We’d','answer'=>'We’d better take raincoats.','context'=>'General'],
    ['original'=>'I suggest we call the client.','opening'=>'Why','answer'=>'Why don’t we call the client?','context'=>'Business']
];
$data=['title'=>'Say it differently','topic'=>'Advice','mode'=>'Topic','focus'=>'Grammar','level'=>'B1','context'=>'Mixed','count'=>2];
rejects(fn()=>contexts('Mixed',3));
rejects(fn()=>contexts('General',21));
check(handle($data+['op'=>'generate'])===$rows,'Topic mode');
$data['mode']='My sentences';
$data['sources']="We should bring raincoats.\r\nI suggest we call the client.";
check(handle($data+['op'=>'generate'])[0]['original']==='We should bring raincoats.','Preserve sources');
$bad=$rows;
$bad[0]['opening']='We';
rejects(fn()=>handle($data+['op'=>'save','rows'=>$bad]));
$id=handle($data+['op'=>'save','rows'=>$rows]);
check(handle(['op'=>'load','id'=>$id])['rows']===$rows,'Reopen');
$record=['op'=>'record','id'=>$id,'index'=>0];
$a=handle($record);
$http=429;
$record['index']=1;
rejects(fn()=>handle($record));
$http=200;
check(handle($record)!==$a,'Resume');
check(recording($rows[0],0,true)===$a && count($calls)===5,'Cached recording');
check(recording($rows[0],3)===$a && recording($rows[0],2)==='','Voice rotation');
check(recording(array_merge($rows[0],['answer'=>'New answer']),0)==='','Invalidate changed text');
$shortcode=$shortcodes['tbt_paraphrase'];
$html=$shortcode(['id'=>$id]);
check(substr_count($html,'<details>')===2 && substr_count($html,'<audio')===2 && count($calls)===5,'Public rendering');
check($shortcode(['id'=>99])==='','Unknown shortcode');
$generator=$shortcodes['tbt_paraphrase_generator'];
$uid=0;
check($generator([])==='' && !isset($vars),'Anonymous');
$uid=2;
check($generator([])==='' && !isset($vars),'Student');
$ajax=$actions['wp_ajax_tbt_para'];
$_POST=['scope'=>'teacher','nonce'=>'tbt_paraphrase_generator','payload'=>'{"op":"load","id":7}'];
rejects($ajax);
$caps=['tbt_use_teaching_tools'];
$admin=$generator([]);
check(str_contains($admin,'tp-form') && !str_contains($admin,'<h1>'),'Divi');
check(DONOTCACHEPAGE && LITESPEED_NO_OPTM && $vars['scope']==='teacher' && $query['author']===2,'Private library');
foreach (['load','record','save','generate'] as $op) {
    rejects(fn()=>handle(['op'=>$op,'id'=>7,'index'=>0,'rows'=>$rows]+$data));
}
check(count($calls)===5,'No paid requests for another teacher');
rejects($ajax);
$_POST['scope']='admin';
rejects($ajax);
$caps=['manage_tbt_notes'];
check(str_contains($generator(['hero'=>'yes']),'<h1>Paraphrase</h1>'),'Hub teacher');
$caps=['manage_options'];
$generator([]);
check($query['author']===2,'Admin front-end library');
rejects($ajax);
TBT\Paraphrase\editor(false,true);
check(!isset($query['author']),'Admin full library');
handle(['op'=>'save','id'=>7,'rows'=>$rows]+$data,true);
check($author===1,'Admin preserves original author');
if(defined('WASM_TEST')) { file_put_contents('/teacher',$admin);file_put_contents('/student',$html); }
foreach(glob($tmp.'/tbt-paraphrase/*.mp3') as $path) unlink($path);
rmdir($tmp.'/tbt-paraphrase');
rmdir($tmp);
echo "All tests passed.\n";
