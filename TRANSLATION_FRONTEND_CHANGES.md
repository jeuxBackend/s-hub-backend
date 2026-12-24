# Translation of Typed Text: What the Frontend Must Change

**Audience:** React web team and Flutter mobile team.
**Date:** 2026-12-24
Only the changes you need to make. Full background is in `USER_INPUT_TRANSLATION_API.md`.

## What the backend now does (one paragraph)

Text people type is translated by the backend, once, a few seconds after it is saved, into `en`, `fr`, `pt`, `es`, `sw`, `el`, `ar`. Every GET then returns that text **in the language of the request** (`locale` param, else the user's saved language, else `Accept-Language`, else English). If the translation is not ready, the original text is returned. Responses keep the same fields and shape: **no new fields, no new endpoints.**

Covered: **people's names** (first, family and last name of every user, student, admin, family member and authorized pickup, plus the guardian name), school **name** and **slogan**, assignments, submission feedback, general reports, report-book remarks, performance and attendance remarks, alert-response notes, names of subjects, classes, classrooms, categories and institute types, document and student-report titles / descriptions, and **Settings** (About Us, Privacy Policy, Terms & Conditions).
Not covered: chat messages, the report-book PDF, notification texts built from user text.

School names and people's names are **written out in the letters of the language**, not translated: `Sun Rise School System` shows as `سن رايز سكول سستم` in Arabic and `Ahsan Ali` as `احسن علي`. French, Portuguese, Spanish and Swahili show a name as typed (a name typed in Arabic letters is shown in Latin letters there).

---

## Required change 1: edit forms must send `original=1`

When a screen loads a record **to edit it**, add `original=1` to that GET. This returns the text exactly as the user typed it.

```
GET /api/v1/assignments/12?original=1
GET /api/v1/student-result-remarks?student_id=7&term=second&original=1
GET /api/v1/settings?original=1
```

**Why:** without it, a user viewing in Arabic would load the Arabic translation into the form, and saving would replace their original text with the translation.

Use it on every request that fills an edit form or an inline-editable table for:
- school name and slogan (school edit, principal institution settings)
- **user, student, admin and manager profile forms** (first / family / last name, guardian name), including `GET /me` for the "edit my profile" screen
- assignments and submission feedback
- general reports and their response
- report-book remarks and performance remarks
- attendance remarks and reasons
- subject, class, classroom, category and institute-type names
- subject documents, student reports, academic documents
- the Settings editor (About Us, Privacy Policy, Terms & Conditions)

**Do not** use `original=1` on normal display screens, lists for viewing, or dropdowns.

If one list is used both to display and to edit inline (for example an editable remarks table), request it with `original=1` so the editable cells hold the original text.

## Required change 2: keep sending the language on every request

Display screens need no other change, but the language must reach the API:
- send `locale=<code>` on requests (or rely on the saved language set with `PUT /api/v1/locale`);
- call `PUT /api/v1/locale` whenever the user changes language;
- **re-fetch the screen's data when the language changes.** Do not reuse a response cached in another language (React Query / SWR cache keys and Flutter caches must include the language).

## Required change 3: Privacy Policy / Terms / About Us screens

Call `GET /api/v1/settings` with the user's `locale` and show the returned text as is. Re-fetch when the language changes. A text that is still in its original language means the translation is not ready yet: show it, no error.

## Required change 4: search and filters

Text search boxes match the language the text was **typed** in, not the language shown. Example: a French user searching "Sciences" will not find a subject typed as "Science".

- Prefer dropdown filters that send an **ID**.
- Do not try to translate search words on the client.
- Filters on country, state, city, status, dates and IDs are unaffected.

## Things to expect (no code change, but test them)

- **Just saved text:** the save response and the next fetch may still show the original for a few seconds. Do not poll and do not show an error.
- **Right-to-left:** an Arabic school name inside an English sentence, or the reverse, needs correct bidirectional rendering. Test headers, tables and dropdowns that now show Arabic or Greek names. Use `dir="auto"` (web) / normal `Text` bidi handling (Flutter) on name fields.
- **Sorting:** the server sorts by the original text, so a list may look unsorted in Arabic. If the list must look sorted in the viewer's language, sort on the client.
- **Names of people** now differ per language too. Show `full_name` / name fields as returned, and never build a name on the client from another language's response.
- **Same record, different text per language:** do not compare names between two responses fetched with different languages. Compare IDs.
- **Edited text:** when a user edits a text, the old translations disappear at once (the original shows) and new ones appear a few seconds later.

## Quick test

1. Log in with the app language set to Arabic and open a school: the name shows in Arabic letters.
2. Open the school **edit** form: the name field shows the original English text (the GET sent `original=1`).
3. Save without changes, then reopen the normal screen: the name is still Arabic.
4. Add an assignment as a French teacher, then open it as an Arabic parent after about 10 seconds: it shows in Arabic. Opening it for editing shows the French original.

## Checklist

- [ ] Every edit form / inline-edit table (including profile forms) sends `original=1` on its GET (list above).
- [ ] `locale` is sent on requests; `PUT /api/v1/locale` on language change.
- [ ] Data is re-fetched and caches are keyed by language when the language changes.
- [ ] Settings screens (Privacy / Terms / About Us) use `GET /settings` with the locale.
- [ ] Text search relies on the original language; ID dropdowns preferred.
- [ ] Bidirectional text checked for school names and slogans.

## Backend prerequisites (for the release)

`php artisan migrate --force`, `GEMINI_API_KEY` and `GEMINI_MODEL` in `.env`, `php artisan config:cache`, a running queue worker (`queue:restart`), then `php artisan translations:backfill` to translate existing data.
