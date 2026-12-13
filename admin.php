<?php
namespace TBT\Paraphrase;
defined('ABSPATH') || exit;

?>
<div class="tbpara tp-editor <?php echo $front ? 'tp-front' : 'wrap'; ?>">
    <?php if ($hero): ?>
    <div class="tp-kicker">The Blue Tree · Teacher tools</div>
    <h1>Paraphrase</h1>
    <?php endif; ?>
    <h2><?php echo $front ? 'Your exercises' : 'Saved exercises'; ?></h2>
    <div class="tp-bar">
        <select id="tp-list" aria-label="Saved exercises">
            <option value="">New exercise</option>
            <?php foreach ($sets as $set): ?>
            <option value="<?php echo (int)$set->ID; ?>"><?php echo esc_html($set->post_title.' (#'.$set->ID.')'); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" id="tp-open">Open</button>
        <button type="button" id="tp-demo">Try Say it differently · Part 1</button>
    </div>
    <form id="tp-form">
        <article>
            <label>Exercise title<input name="title" placeholder="Say it differently · Part 1"></label>
            <div class="tp-bar">
            <?php foreach (CHOICES as $key=>$options): ?>
                <label><?php echo esc_html(ucfirst($key)); ?><select name="<?php echo esc_attr($key); ?>">
                    <?php foreach ($options as $option): ?>
                    <option <?php selected($option,'B1'); ?>><?php echo esc_html($option); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endforeach; ?>
            <label>Pairs<input type="number" name="count" value="10" min="1" max="20"></label>
            </div>
            <label>Topic <span id="tp-optional">(optional)</span><input name="topic" placeholder="e.g. giving advice with had better and should"></label>
            <label>Originals · one per line<textarea name="sources" rows="5"></textarea></label>
            <p>Mixed needs an even number. Alternate general and business sentences, starting with general.</p>
            <button type="button" id="tp-generate">Generate pairs</button>
            <p>Generation sends the topic and any supplied sentences to OpenAI. Recording sends approved pairs to ElevenLabs. Both may use paid credits.</p>
            <?php foreach (['OPENAI','ELEVENLABS'] as $provider) if (!key_for($provider)) echo '<p>Missing '.esc_html($provider).' key in wp-config.php.</p>'; ?>
        </article>
        <div id="tp-review" hidden>
            <h2>Review the pairs</h2>
            <p>Check meaning and level. Copy the first words of the model answer exactly, without dots. Edit originals here after generation.</p>
            <div id="tp-rows"></div>
            <div class="tp-bar">
                <button type="button" id="tp-save">Save text</button>
                <button type="button" class="tp-primary" id="tp-record">Save &amp; record missing audio</button>
            </div>
        </div>
    </form>
    <div class="tp-status"><div role="status" id="tp-status"></div><code id="tp-code" hidden></code><button id="tp-copy" type="button" hidden>Copy shortcode</button></div>
</div>
