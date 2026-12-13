# TBT Paraphrase

Create reusable sentence transformations in WordPress (PHP 8.0+). Open **TBT Hub → Paraphrase** or **Tools → Paraphrase** without Hub.

## Teacher page

Place `[tbt_paraphrase_generator]` once in a Divi Text module. Use `[tbt_paraphrase_generator hero="yes"]` for a standalone page with a built-in title. Purge LiteSpeed after deployment and exclude the page from any upstream full-page cache.

Signed-out visitors and students see no generator. Signed-in teachers qualify through TBT Hub's tbt_hub_is_teacher(), tbt_use_teaching_tools or the configured management capability (default manage_options). Teachers can spend provider credits. Only grant teaching access to trusted accounts.

The front-end list and edits are restricted to the current user's own exercises, including for administrators. Choose a set and click Open, or select New exercise and click Open. Save, then use Copy shortcode to embed the exercise. Existing administrator-created sets remain with their original authors. Only administrators with manage_options and access to the WordPress admin editor can manage everyone's sets there. The tbt_paraphrase_capability filter configures management access.

## Say it differently · Part 1

1. Choose **Try Say it differently · Part 1**. The six editable B1 examples begin with the raincoats exercise. The remaining five are new practice material. The starter needs no OpenAI call.
2. Check each answer, then choose **Save & record missing audio**. Use **Save text** for silent practice. Each save updates every use of that set. To make another set, select New exercise and click Open.
3. Paste the displayed shortcode, for example `[tbt_paraphrase id="7"]`, into a Divi Text module. Preview before removing the old toggles. Keep lesson access controls on the containing page.
4. Learners say a paraphrase, select Show sentence, then play both sentences and repeat. Model answers are examples. No grading or student data is sent to providers.

## New exercises

Choose Topic and specify the target grammar or vocabulary, or choose My sentences and paste one original per line with an optional target. Choose A1–C2 and 1–20 pairs. Mixed requires an even count and alternates General and Business. In manual mode supply sentences in that order. The generator preserves originals after whitespace and plain-text cleanup. Check context, meaning, level and ambiguity yourself. After generation edit the individual pairs below. Regenerating replaces the review list.

## Server configuration

By default the plugin reads TBT_NOTES_OPENAI_API_KEY and TBT_NOTES_ELEVENLABS_API_KEY. To override them, set the following in wp-config.php before WordPress loads, using your own keys. Never commit real keys.

```php
define('TBT_PARAPHRASE_OPENAI_API_KEY', 'replace-me');
define('TBT_PARAPHRASE_ELEVENLABS_API_KEY', 'replace-me');
define('TBT_PARAPHRASE_MODEL', 'gpt-4.1-mini');
define('TBT_PARAPHRASE_VOICES', ['UaYTS0wayjmO9KD1LR4R','JBFqnCBsd6RMkjVDRZzb','EXAVITQu4vr4xnSDxMaL']);
```

The last two settings are optional defaults. Use a Chat Completions model supporting JSON object output and three distinct voice IDs available to your ElevenLabs account. OpenAI receives the settings, topic and supplied sentences only on generation. ElevenLabs receives both sentences in one request per uncached pair, with one voice per pair in rotation. Avoid personal or confidential content.

Recordings are public MP3s under the WordPress uploads folder in tbt-paraphrase. Identical text, voice and model reuse the file. Changing a voice or text requires recording again. Retry the save and record button after a failure to reuse successful recordings. Older MP3s are retained. The shortcode never calls paid APIs.

## Deployment and checks

Set GitHub secrets FTP_SERVER (host matching the FTPS certificate), FTP_USERNAME, FTP_PASSWORD and FTP_SERVER_DIR (absolute FTP path ending in /tbt-paraphrase/). Use a dedicated plugin directory. Merging runtime changes into main validates and syncs files via explicit FTPS on port 21. Manual dispatch supports dry runs. Activate TBT Paraphrase in WordPress after first upload.

Run `php tests/test.php` and `node --check admin.js`. PHP tests stub WordPress and both providers. For a live check, generate four B1 mixed advice pairs, confirm two examples of each context, review and record, then check voices 1, 2, 3, 1 and replay both sentences on the lesson page.
