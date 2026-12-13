<?php
/**
 * Plugin Name: TBT Paraphrase
 * Description: Create, review and record sentence transformations for The Blue Tree.
 * Version: 1.0.0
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

add_action('init',function(){
    register_post_type(TYPE,['public'=>false,'supports'=>['title'],'can_export'=>true]);
});
add_filter('tbt_hub_items',function($items){
    $items[] = ['slug'=>SLUG,'title'=>'TBT Paraphrase','description'=>'Create and record sentence transformations.','capability'=>capability()];
    return $items;
});
add_action('admin_menu',function(){
    $hook = add_submenu_page(defined('TBT_HUB_SLUG') ? TBT_HUB_SLUG : 'tools.php',
        'TBT Paraphrase','Paraphrase',capability(),SLUG,function(){require __DIR__.'/admin.php';});
    add_action('admin_enqueue_scripts',function($page) use ($hook){
        if (!$hook || $page!==$hook) return;
        wp_enqueue_style(SLUG,plugins_url('style.css',__FILE__),[],'1.0.0');
        wp_enqueue_script(SLUG,plugins_url('admin.js',__FILE__),[],'1.0.0',true);
        wp_localize_script(SLUG,'TBTPara',['nonce'=>wp_create_nonce(SLUG),'ajax'=>admin_url('admin-ajax.php')]);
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

function handle($data) {
    $op = $data['op'] ?? '';
    $id = absint($data['id'] ?? 0);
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
    $post = wp_insert_post(wp_slash(['ID'=>$id,'post_type'=>TYPE,'post_title'=>$settings['title'],'post_status'=>'publish']),true);
    if (is_wp_error($post) || !$post) throw new \RuntimeException('Could not save the exercise.');
    update_post_meta($post,'_tbt_para',wp_slash($settings));
    if (exercise($post)!==$settings) throw new \RuntimeException('Could not verify the saved pairs.');
    return $post;
}

add_action('wp_ajax_tbt_para',function(){
    check_ajax_referer(SLUG,'nonce');
    if (!current_user_can(capability())) wp_send_json_error('Access denied.',403);
    try {
        $data = json_decode(wp_unslash($_POST['payload'] ?? ''),true);
        wp_send_json_success(handle($data));
    } catch (\RuntimeException $e) {
        wp_send_json_error($e->getMessage(),400);
    }
});

add_action('wp_enqueue_scripts',function(){
    wp_enqueue_style(SLUG,plugins_url('style.css',__FILE__),[],'1.0.0');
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
