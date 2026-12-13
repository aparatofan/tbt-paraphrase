# TBT Paraphrase — Claude Code guidance

Keep this file concise. It is loaded at the start of every Claude Code session.

## Project basics

- WordPress 6.x plugin; PHP 8.0+. Pure PHP + vanilla JS, no build step.
- Bootstrap: `tbt-paraphrase.php` (never rename it or the plugin folder). Server code: `includes/`. Assets: `assets/`.
- Built like TBT Translation Drill (`aparatofan/translation-drill`), the reference teacher tool. When the two differ in look or behaviour, Drill wins. The "Approve and share" stage follows the TBT standard (project doc `specs/TBT-Approve-and-Share-STANDARD.md`).

## Architecture to preserve

- `[tbt_paraphrase_generator]` (alias `[tbt_paraphrase_builder]`) is the teacher page: library and builder on one URL, switched by `?tbtpr_new=1` / `?tbtpr_edit={id}`. wp-admin (TBT → Paraphrase) is settings plus a read-only list of everyone's exercises.
- `[tbt_paraphrase id="N"]` is the lesson embed (data contract since 1.0). `[tbt_paraphrase]` without id is the student page, `?paraphrase={slug}`, login required.
- Storage: post type `tbt_paraphrase`, meta `_tbt_para`, `_tbt_para_slug`. Meta keys are additive only.
- Recording file names (`TBTPR_AI::recording()`) must not change: lessons rely on existing MP3s.
- AI keys come only from TBT Hub's `TBT_AI`, slot `paraphrase` (text + audio). No fallback to another tool's key.
- Teacher lists and writes are owner-scoped, administrators included.
- Prefix is `TBTPR_` / `tbtpr_` / `tbtpr-` everywhere (classes, constants, options, CSS, JS). Never `TBTP_`: TBT Points owns it — sharing it took the site down in 2.0.0.
- CSS classes carry the `tbtpr-` prefix. `assets/css/tbt-tokens.css` is Drill's copy of the shared tokens; don't edit it locally.

## Security

- Never print or commit a key. REST writes keep the wp_rest nonce, `TBTPR_Store::can_build()` and ownership checks. No public read route.

## Validation

```bash
for f in tbt-paraphrase.php includes/*.php; do php -l "$f"; done
php tests/test.php
node --check assets/js/teacher.js && node --check assets/js/player.js
```

## Git and deployment

- Never push or merge to `main` — a merge deploys to the live site; that's Mariusz's call. Work on a branch and stop at an open PR.
- Bump `TBTPR_VERSION` and the header on every release (cache bust).
