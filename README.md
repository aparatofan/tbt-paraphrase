# TBT Paraphrase

Sentence transformations for speaking practice. Each pair is an **original sentence**, the **opening words** of a paraphrase, and the **model answer**. Students say the paraphrase, show the model answer, then listen to both sentences and repeat.

Since 2.0 it works like the other TBT Teacher Tools (Translation Drill is the reference): a front-end teacher page with a library and a four-stage builder, a student link with QR code, and the lesson shortcode. wp-admin holds settings only.

## Setup (once)

1. **TBT Hub 1.10.0 or newer**, then TBT → **AI Keys** → the **Paraphrase** rows: an OpenAI key (and model, if you don't want the default `gpt-4.1-mini`) and an ElevenLabs key. Paraphrase uses only these keys — never another tool's.
2. **Teacher page:** a page with `[tbt_paraphrase_generator]` (the 1.x page keeps working). `hero="yes"` adds the built-in blue header for a bare page.
3. **Student page:** a page with just `[tbt_paraphrase]` (no id).
4. TBT → **Paraphrase**: choose both pages. Voices are here too (three ElevenLabs voice IDs, used in turn).
5. Purge LiteSpeed. Both pages send no-cache headers.

Who can make exercises (unchanged): administrators, TBT teachers (`tbt_hub_is_teacher()`), or anyone with `tbt_use_teaching_tools`. Each teacher sees and edits only their own exercises, administrators included. TBT → Paraphrase lists everyone's, read-only.

## The teacher page

- **Library** (`/teacher-page/`): search (titles and sentences), level filter, Create new exercise. Rows: Open/Preview, Edit, Copy link, QR code, Delete. Published rows also show their lesson shortcode.
- **Builder** (`?tbtpr_new=1` / `?tbtpr_edit=ID`):
  1. **Details** — title, level, focus (grammar / vocabulary).
  2. **Pairs** — *Generate with AI* (how many, context General / Business / Mixed, what to practise) or *Use my sentences* (paste originals for the AI to paraphrase, or write whole pairs by hand). Every pair is editable; the AI tag marks pairs to check.
  3. **Audio** — records only pairs with no recording. Recordings are reused whenever text and voice match, so nothing is paid for twice.
  4. **Approve and share** — the TBT standard: Save draft · Preview as a student · Approve and publish / Save changes · Back to draft, then the student link + QR code and **Put it in a lesson** (`[tbt_paraphrase id="7"]`).

A pair can be published when the model answer starts with the opening words (curly and straight apostrophes count as the same) and differs from the original. Missing audio is a warning, not a block.

## What students see

- `[tbt_paraphrase id="7"]` in a lesson: the published exercise, as in 1.x. The lesson's own access rules apply.
- The student link (`/student-page/?paraphrase=abc123`): students must be logged in. A draft opens only for its owner, with a preview banner.

Neither ever calls a paid API.

## Data (contracts — additive only)

- Post type `tbt_paraphrase`, meta `_tbt_para` (`title, mode, focus, level, context, topic, rows[{original, opening, answer, context}]`), `post_status` publish/draft. All 1.x sets are published and keep their IDs and shortcodes.
- `_tbt_para_slug` — the student-link slug, created on first use.
- Recordings: `uploads/tbt-paraphrase/<sha256(voice + {"model_id","text"})>.mp3` — unchanged from 1.x, so existing audio is found again. Voice = pair position mod 3.
- Options: `tbtpr_builder_page_id`, `tbtpr_player_page_id`, `tbtpr_voices` (defaults to the 1.x `TBT_PARAPHRASE_VOICES` constant if it was set).

## Checks

```bash
for f in tbt-paraphrase.php includes/*.php; do php -l "$f"; done
php tests/test.php
node --check assets/js/teacher.js && node --check assets/js/player.js
```

Merging to `main` deploys by FTPS (GitHub Actions). Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (ends in `/tbt-paraphrase/`).
