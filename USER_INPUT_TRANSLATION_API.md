# Translation of User-Typed Text (Gemini)

**Audience:** React web team and Flutter mobile team. Backend setup steps are at the end.
**Date:** 2026-12-24

## What it does

When a user saves text (an assignment, a remark, a subject name...), the backend translates it **once, in the background**, into all 7 portal languages (`en`, `fr`, `pt`, `es`, `sw`, `el`, `ar`) using the Gemini API. The translations are stored. When anyone reads the data, the API returns the text **in the language of the request**, so reading is fast and Gemini is not called.

The original text is always kept as the user typed it.

## What the apps must change

Reading needs **no change**: the same fields come back in the same place, now in the viewer's language. The language follows the existing rules: `locale` param, then the user's saved language, then `Accept-Language`, then English.

If a translation is not ready yet (a few seconds after saving, longer if Gemini is busy or down), the **original text** is returned. A save never fails because of translation.

### React web team
1. **Edit forms: send `original=1`.** Any GET that fills an edit form must send `original=1`, so the user edits the text exactly as typed. Without it, saving would overwrite the original with a translation. Do not use it on display screens.
   ```
   GET /api/v1/assignments/12?original=1
   ```
   Applies to the edit screens of: assignments, submission feedback, general reports and responses, report-book remarks, performance remarks, attendance remarks, subject / class / classroom / category / institute-type names, subject documents, student reports, academic documents, and the **Settings screen** (About Us, Privacy Policy, Terms & Conditions).
2. **Display screens:** keep sending the portal language as `locale` (or let the saved language apply). The Settings pages (`GET /settings`) will then show the policy text in that language.
3. **Text search boxes:** the search matches the language the text was typed in, not the language shown. Prefer dropdown filters that send an ID. Do not translate search words on the client.
4. **After saving:** the response contains the original text. The translated version appears on the next fetch, usually within a few seconds. Do not show an error if the translation is missing, and do not poll.

### Flutter mobile team
1. **Display screens:** send the app language as `locale` (or `Accept-Language`) as you already do. Assignments, remarks, names, and Privacy Policy / Terms / About Us now arrive in that language, no parsing needed.
2. **Edit screens** (a teacher or principal editing an assignment, remark, feedback or name): call the GET with **`original=1`** before filling the form. Otherwise the saved text would be the translation.
3. **Privacy Policy / Terms / About Us screens:** call `GET /settings` with the app's `locale`. Re-fetch when the user changes the app language. If the text is still in the original language, the translation is not ready yet, so show it as it is.
4. **Search fields:** same as web: search matches the original language. Use ID-based filters where possible.
5. **Notifications:** texts built from user input (for example an assignment title inside a push) keep the original language.

### What is the same for both teams
- No new endpoints, no new response fields, no request body changes.
- Responses can differ between languages for the same record. Do not cache one language's response and show it after the user changes language.

## Which fields are translated

| Data | Fields |
| ---- | ------ |
| Assignments | `title`, `assignment_text` |
| Assignment submissions | `feedback` |
| General reports | `title`, `description`, `response` |
| School alert responses | `note` |
| Report-book remarks | `conduct`, `teacher_remarks`, `head_teacher_remarks` |
| Student performance | `remarks` |
| Student attendance | `remarks`, `reason` |
| Subjects, class names, classrooms | `name` |
| Categories | `name` |
| Institute types | `type` |
| Subject documents | `title`, `description` |
| Student reports | `title`, `description` |
| Academic documents | `title` |
| People's names: `first_name`, `sur_name` (`sure_name` for admins), `last_name`, `guardian_name` on users, students, admins, family members and authorized pickups | Written out in each script (e.g. `Ahsan Ali` becomes `احسن علي` in Arabic), not translated |
| School name and slogan (`name`, `slogan`) | The name is written out in each script (e.g. Arabic and Greek letters), not translated; Latin-script languages keep it as typed |
| App settings: About Us, Privacy Policy, Terms & Conditions | `about_us`, `privacy_policy`, `terms_conditions` |

## What is NOT translated
- Chat messages.
- The report-book PDF: it always uses the original text.
- Push and in-app notification texts built from user text keep the original text.
- Role values, enums, status values and validation messages (unchanged).
- Filtering and sorting on these fields use the original text.

## Behaviour to know
- Editing a text removes its old translations at once (the original is shown), then a new translation is made.
- Language written in: if the text is already in the viewer's language, the viewer sees the exact original words.
- Names of people, schools and codes are kept as they are.

---

## Backend setup (for whoever deploys)

1. Add to `.env`:
   ```
   GEMINI_API_KEY=your-key
   GEMINI_MODEL=gemini-3.5-flash-lite   # optional, this is the default
   GEMINI_FALLBACK_MODEL=gemini-3.5-flash-lite   # optional: used when the main model is busy (503/429) or removed
   ```
   Without a key nothing is translated and everything keeps working with the original text.
2. `php artisan migrate --force` (creates the `translations` table).
3. `php artisan config:cache` and `php artisan queue:restart`. A queue worker must be running, because translation happens in a queued job.
4. Translate data that already exists:
   ```
   php artisan translations:backfill --dry-run     # count only
   php artisan translations:backfill --delay=2     # queue, 2 s between calls
   ```
   Use `--model=Assignment` to do one model at a time.
5. Long texts (Privacy Policy, Terms) are translated one per request and can take up to about a minute.
6. Failed translations are retried 6 times (1 min, 3 min, 10 min, 30 min, 1 hour); a busy model (503/429) is also retried once at once and then switched to the fallback model. Anything still failing appears in `failed_jobs`.

**Privacy note:** the text users type, including student remarks, is sent to Google's Gemini API to be translated.
