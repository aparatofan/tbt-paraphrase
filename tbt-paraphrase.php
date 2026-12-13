<?php
/**
 * Plugin Name: TBT Paraphrase
 * Description: Create, review and record sentence transformations for The Blue Tree.
 * Version: 1.1.0
 * Requires PHP: 8.0
 * Author: The Blue Tree
 */
namespace TBT\Paraphrase;
defined('ABSPATH') || exit;
require_once __DIR__.'/providers.php';

const SLUG = 'tbt-paraphrase';
const TYPE = 'tbt_paraphrase';
const CHOICES = [
    'mode'=>['Topic','My sentences'],
    'focus'=>['Grammar','Vocabulary'],
    'level'=>['A1','A2','B1','B2','C1','C2'],
    'context'=>['General','Business','Mixed']
];

function capability() {
    return apply_filters('tbt_paraphrase_capability','manage_options');
}

const GENERATOR = 'tbt_paraphrase_generator';

function can_build() {
    return is_user_logged_in() && (
        current_user_can(capability()) || current_user_can('tbt_use_teaching_tools') ||
        (function_exists('tbt_hub_is_teacher') && tbt_hub_is_teacher())
    );
}

function private_page() {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
    if (!defined('LITESPEED_NO_OPTM')) define('LITESPEED_NO_OPTM',true);
    if (!headers_sent()) {
        nocache_headers();
        header('X-LiteSpeed-Cache-Control: no-cache');
    }
}

add_action('template_redirect',function(){
    if (is_singular() && ($page = get_post()) && has_shortcode($page->post_content,GENERATOR)) {
        private_page();
    }
});

function editor_assets($front) {
    wp_enqueue_style(SLUG,plugins_url('style.css',__FILE__),[],'1.1.0');
    wp_enqueue_script(SLUG,plugins_url('admin.js',__FILE__),[],'1.1.0',true);
    wp_localize_script(SLUG,'TBTPara',[
        'nonce'=>wp_create_nonce($front ? GENERATOR : SLUG),
        'ajax'=>admin_url('admin-ajax.php'),
        'scope'=>$front ? 'teacher' : 'admin'
    ]);
}

function editor($front, $hero) {
    $query = ['post_type'=>TYPE,'post_status'=>'publish','numberposts'=>-1,'orderby'=>'modified'];
    if ($front || !current_user_can('manage_options')) $query['author'] = get_current_user_id();
    $sets = get_posts($query);
    ob_start();
    require __DIR__.'/admin.php';
    return ob_get_clean();
}

add_shortcode(GENERATOR,function($atts){
    private_page();
    if (!can_build()) return '';
    editor_assets(true);
    return editor(true,($atts['hero'] ?? 'no') === 'yes');
});

add_action('init',function(){
    register_post_type(TYPE,['public'=>false,'supports'=>['title'],'can_export'=>true]);
});
add_filter('tbt_hub_items',function($items){
    $items[] = ['slug'=>SLUG,'title'=>'TBT Paraphrase','description'=>'Create and record sentence transformations.','capability'=>capability()];
    return $items;
});
add_action('admin_menu',function(){
    $hook = add_submenu_page(defined('TBT_HUB_SLUG') ? TBT_HUB_SLUG : 'tools.php',
        'TBT Paraphrase','Paraphrase',capability(),SLUG,function(){echo editor(false,true);});
    add_action('admin_enqueue_scripts',function($page) use ($hook){
        if (!$hook || $page!==$hook) return;
        editor_assets(false);
    });
},20);

function contexts($context,$n) {
    if ($n<1 || $n>20) throw new \RuntimeException('Use 1–20 sentences.');
    if ($context==='Mixed' && $n%2) throw new \RuntimeException('Choose an even number for a 50/50 mix.');
    return $context==='Mixed' ? array_merge(...array_fill(0,intdiv($n,2),['General','Business'])) : array_fill(0,$n,$context);
}

function exercise($id) {
    if (!$id || get_post_type($id)!==TYPE || get_post_status($id)!=='publish') return null;
    return get_post_meta($id,'_tbt_para',true) ?: null;
}

function handle($data, $all=false) {
    $op = $data['op'] ?? '';
    $id = absint($data['id'] ?? 0);
    if ($id && !$all && (int)get_post_field('post_author',$id)!==get_current_user_id()) {
        throw new \RuntimeException('Exercise unavailable.');
    }
    $saved = exercise($id);
    if ($id && !$saved) throw new \RuntimeException('Exercise unavailable.');
    if ($op==='load' && $saved) return $saved;
    if ($op==='record' && $saved) {
        $i = (int)($data['index'] ?? -1);
        if (!isset($saved['rows'][$i])) throw new \RuntimeException('Missing pair.');
        return recording($saved['rows'][$i],$i,true);
    }
    $settings = [];
    foreach (CHOICES as $name=>$values) {
        if (!in_array($data[$name] ?? null,$values,true)) throw new \RuntimeException('Check your settings.');
        $settings[$name] = $data[$name];
    }
    $manual = $settings['mode']==='My sentences';
    $settings['topic'] = $manual && empty($data['topic']) ? '' : field($data['topic']);
    if ($op==='generate') {
        $sources = $manual ? preg_split('/\R+/u',trim((string)$data['sources'])) : [];
        $labels = contexts($settings['context'],$manual ? count($sources) : (int)$data['count']);
        return generate($settings,$labels,array_map(__NAMESPACE__.'\\field',$sources));
    }
    if ($op!=='save' || !is_array($data['rows'] ?? null)) throw new \RuntimeException('Invalid request.');
    $settings['title'] = field($data['title'],150);
    $settings['rows'] = validate_rows($data['rows'],contexts($settings['context'],count($data['rows'])));
    $author = $id ? (int)get_post_field('post_author',$id) : get_current_user_id();
    $post = wp_insert_post(wp_slash(['ID'=>$id,'post_author'=>$author,'post_type'=>TYPE,'post_title'=>$settings['title'],'post_status'=>'publish']),true);
    if (is_wp_error($post) || !$post) throw new \RuntimeException('Could not save the exercise.');
    update_post_meta($post,'_tbt_para',wp_slash($settings));
    if (exercise($post)!==$settings) throw new \RuntimeException('Could not verify the saved pairs.');
    return $post;
}

add_action('wp_ajax_tbt_para',function(){
    $front = ($_POST['scope'] ?? '') === 'teacher';
    check_ajax_referer($front ? GENERATOR : SLUG,'nonce');
    if ($front ? !can_build() : !current_user_can(capability())) wp_send_json_error('Access denied.',403);
    $all = !$front && current_user_can('manage_options');
    try {
        $data = json_decode(wp_unslash($_POST['payload'] ?? ''),true);
        wp_send_json_success(handle($data,$all));
    } catch (\RuntimeException $e) {
        wp_send_json_error($e->getMessage(),400);
    }
});

add_action('wp_enqueue_scripts',function(){
    wp_enqueue_style(SLUG,plugins_url('style.css',__FILE__),[],'1.1.0');
});
add_shortcode('tbt_paraphrase',function($atts){
    $set = exercise(absint($atts['id'] ?? 0));
    if (!$set) return '';
    ob_start(); ?>
    <section class="tbpara" lang="en">
        <div class="tp-kicker"><?php echo esc_html($set['level'].' · '.$set['focus'].' · '.count($set['rows']).' pairs'); ?></div>
        <h3><?php echo esc_html($set['title']); ?></h3>
        <p>Say the same thing using the opening words. Show the model answer, then listen and repeat both sentences.</p>
        <?php foreach ($set['rows'] as $i=>$row):
            try { $audio = recording($row,$i); } catch (\RuntimeException $e) { $audio = ''; } ?>
            <article>
                <span class="tp-num"><?php echo $i+1; ?></span>
                <div class="tp-text"><?php echo esc_html($row['original']); ?></div>
                <div class="tp-cue"><?php echo esc_html($row['opening']); ?> …</div>
                <details>
                    <summary><span>Show sentence</span><span>Hide sentence</span></summary>
                    <div class="tp-answer"><div class="tp-kicker">Model answer</div>
                        <?php echo esc_html($row['answer']); ?>
                        <?php if ($audio): ?>
                        <audio controls preload="none" aria-label="Listen to both sentences" src="<?php echo esc_url($audio); ?>"></audio>
                        <?php endif; ?>
                    </div>
                </details>
            </article>
        <?php endforeach; ?>
    </section>
    <?php return ob_get_clean();
});
