# Translation of User-Typed Text (Gemini)

**Audience:** Frontend (React) and mobile teams. Setup steps for the backend are at the end.
**Date:** 2026-12-24

## What it does

When a user saves text (an assignment, a remark, a subject name...), the backend translates it **once, in the background**, into all 7 portal languages (`en`, `fr`, `pt`, `es`, `sw`, `el`, `ar`) using the Gemini API. The translations are stored. When anyone reads the data, the API returns the text **in the language of the request**, so reading is fast and Gemini is not called.

The original text is always kept as the user typed it.

## What the apps must change

**Nothing for reading.** The same fields come back in the same place, now in the viewer's language. Which language is used follows the existing rules: `locale` param, then the user's saved language, then `Accept-Language`, then English.

If a translation is not ready yet (it takes a few seconds after saving, longer if Gemini is busy or down), the **original text** is returned. A save never fails because of translation.

### One thing to handle: edit forms
When a user opens an edit form, the text may come back translated, and saving it would overwrite their original with the translation. For edit screens, add **`original=1`** to the GET request to receive the text exactly as it was typed:

```
GET /api/v1/.../assignments/12?original=1
```

Use it on any request that fills an edit form. Do not use it on normal display screens.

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
   GEMINI_MODEL=gemini-2.5-flash   # optional, this is the default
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
5. Failed translations are retried 5 times (30 s, 2 min, 5 min, 15 min). Anything still failing appears in `failed_jobs`.

**Privacy note:** the text users type, including student remarks, is sent to Google's Gemini API to be translated.
