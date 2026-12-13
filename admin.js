(() => {
    'use strict';
    const el = key => document.getElementById('tp-' + key);
    const form = el('form'), fields = form.elements, list = el('list');
    const status = message => { el('status').textContent = message; };
    let id = 0, dirty = false, busy = false, promptChanged = false;
    const demo = {
        title: 'Say it differently · Part 1', mode: 'My sentences', level: 'B1',
        topic: 'Giving advice', focus: 'Grammar', context: 'General',
        rows: [
            ['It would be wise for us to take raincoats.', 'We’d', 'We’d better take raincoats.'],
            ['I think you should tell her the truth.', 'If I', 'If I were you, I’d tell her the truth.'],
            ['Why don’t we take the earlier train?', 'How', 'How about taking the earlier train?'],
            ['I don’t think you should drive in this fog.', 'If I', 'If I were you, I wouldn’t drive in this fog.'],
            ['It’s a good idea to book a table in advance.', 'You', 'You should book a table in advance.'],
            ['I suggest we ask someone for directions.', 'Why', 'Why don’t we ask someone for directions?']
        ].map(([original,opening,answer]) => ({original,opening,answer}))
    };
    async function api(op, data = {}) {
        const response = await fetch(TBTPara.ajax, {method:'POST', body:new URLSearchParams({
            action:'tbt_para', scope:TBTPara.scope, nonce:TBTPara.nonce, payload: JSON.stringify({id,op,...data})
        })});
        const result = await response.json();
        if (!result.success) throw new Error(result.data || 'Refresh the page and sign in again.');
        return result.data;
    }
    function bind(key, fn) {
        el(key).onclick = async () => {
            if (busy) return;
            busy = true;
            const controls = document.querySelectorAll('.tp-editor button, .tp-editor select, .tp-editor input, .tp-editor textarea');
            controls.forEach(c => c.disabled = true);
            try { await fn(); }
            catch (err) { status(err.message); }
            finally { controls.forEach(c => c.disabled = false); busy = false; }
        };
    }
    function sync() {
        const manual = fields.mode.value === 'My sentences';
        fields.count.parentElement.hidden = manual;
        fields.sources.parentElement.hidden = !manual;
        el('optional').hidden = !manual;
        [...el('rows').children].forEach((card,i) => {
            const context = fields.context.value;
            card.dataset.context = context === 'Mixed' ? (i%2 ? 'Business':'General') : context;
            card.firstChild.textContent = (i+1) + ' · ' + card.dataset.context + ' · Voice ' + (i%3+1);
        });
    }
    function render(rows) {
        promptChanged = false;
        el('rows').replaceChildren();
        for (const row of rows) {
            const card = document.createElement('article');
            card.append(document.createElement('strong'));
            for (const [key,label] of Object.entries({original:'Original', opening:'Opening words',answer:'Model answer'})) {
                const wrap = document.createElement('label'), input = document.createElement('input');
                input.dataset.key = key;
                input.value = row[key];
                wrap.append(label,input);
                card.append(wrap);
            }
            el('rows').append(card);
        }
        el('review').hidden = !rows.length;
        sync();
    }
    function shortcode() {
        el('copy').hidden = el('code').hidden = !id;
        el('code').textContent = '[tbt_paraphrase id="' + id + '"]';
    }
    function openSet(set, nextId) {
        form.reset();
        id = nextId;
        list.value = id || '';
        for (const key of ['title','mode','level','topic','focus','context']) {
            if (set[key]) fields[key].value = set[key];
        }
        fields.sources.value = set.rows.map(r => r.original).join('\n');
        fields.count.value = set.rows.length || 10;
        render(set.rows);
        dirty = set === demo;
        shortcode();
        status(id ? 'Editing this set updates every lesson using its shortcode.' : '');
    }
    function readRows() {
        return [...el('rows').children].map(card => {
            const row = {context:card.dataset.context};
            card.querySelectorAll('input').forEach(input => row[input.dataset.key] = input.value.trim());
            return row;
        });
    }
    const settings = () => Object.fromEntries(['title','mode','topic','level','focus','context','sources','count']
        .map(k => [k,fields[k].value.trim()]));
    const discard = () => !dirty || confirm('Discard unsaved changes?');
    bind('copy', async () => {
        try {
            await navigator.clipboard.writeText(el('code').textContent);
            status('Shortcode copied. Paste it into your lesson.');
        } catch {
            const range = document.createRange();
            range.selectNodeContents(el('code'));
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            status('Shortcode selected. Press Ctrl+C or Command+C to copy.');
        }
    });
    bind('demo', () => { if (discard()) openSet(demo,0); });
    bind('open', async () => {
        if (!discard()) return;
        const nextId = Number(list.value);
        openSet(nextId ? await api('load',{id:nextId}) : {rows:[]},nextId);
    });
    bind('generate',async () => {
        if (!el('review').hidden && !confirm('Replace the pairs below? Changes go live only when saved.')) return;
        status('Writing sentence pairs…');
        const rows = await api('generate',settings());
        render(rows);
        dirty = true;
        status('Review each pair before saving.');
    });
    async function save(record) {
        if (promptChanged && !confirm('The generation settings have changed. Save the pairs below as they are? Cancel to generate new pairs first.')) return;
        const rows = readRows(), data = settings();
        status('Saving…');
        id = await api('save',{...data,rows});
        promptChanged = false;
        dirty = false;
        shortcode();
        if (![...list.options].some(o => Number(o.value) === id)) list.add(new Option('',id));
        list.value = id;
        list.selectedOptions[0].textContent = data.title + ' (#' + id + ')';
        fields.sources.value = rows.map(r => r.original).join('\n');
        fields.count.value = rows.length;
        if (!record) return status('Text saved. Changed pairs need new recordings.');
        for (let index=0; index<rows.length; index++) {
            status('Text saved. Checking audio ' + (index+1) + ' of ' + rows.length + '…');
            try {
                const src = await api('record',{index});
                const card = el('rows').children[index];
                card.querySelector('audio')?.remove();
                const audio = new Audio();
                audio.controls = true;
                audio.preload = 'none';
                audio.src = src;
                card.append(audio);
            } catch (e) {
                throw new Error('Text saved. Pair ' + (index+1) + ' — ' + e.message + ' Retry to resume.');
            }
        }
        status('Saved with audio. Copy this shortcode into your lesson.');
    }
    bind('save', () => save(false));
    bind('record', () => save(true));
    form.onsubmit = e => e.preventDefault();
    form.oninput = e => {
        dirty = true;
        if (e.target.name && e.target.name !== 'title') promptChanged = true;
        e.target.closest('article')?.querySelector('audio')?.remove();
        sync();
        status('Unsaved changes. Save uses the reviewed pairs below. Generate again to apply new prompts.');
    };
    window.addEventListener('beforeunload', e => {
        if (dirty || busy) { e.preventDefault(); e.returnValue = ''; }
    });
    sync();
})();
