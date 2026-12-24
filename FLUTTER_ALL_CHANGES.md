# S HUB Backend: All Changes for the Flutter Mobile Team

**Audience:** Flutter developers (Principal, Teacher, Parent apps).
**Date:** 2026-12-24
Paths are under `/api` (login, language list) or `/api/v1` (signed-in calls) with `Authorization: Bearer <token>`.

Contents: 1 Languages · 2 Fixed codes · 3 Translation of typed text · 4 Country field · 5 Location filters · 6 Principal chat · 7 Report-book remarks · 8 Live notifications · 9 Checklist

---

## 1. Languages

**Supported:** `en` (default), `fr`, `pt`, `es`, `sw`, `el`, `ar` (right to left).

**Which language a response uses** (highest first): the `locale` param (query or body) → the user's saved language (automatic when signed in) → `Accept-Language` header → English. Codes are case-insensitive; `fr-FR` works. Responses carry a `Content-Language` header.

- **Language list (public):** `GET /api/locales` → `data.languages[]` with `code`, `name`, `native_name`, `rtl`.
- **Save the language:** `PUT /api/v1/locale` body `{ "locale": "fr" }` (`422` if unsupported). **Call it every time the user changes the app language.** This is what makes **push notifications** arrive in that language, because the server sends them with no request.
- The saved value comes back as `locale` on the user object (`GET /api/v1/me`, login). Login, signup and `PUT /api/v1/update-profile` also accept `locale`.
- Send the app language as `locale` (or `Accept-Language`) on requests. Set the text direction to RTL for Arabic.

**Translated:** the `message` of every response and notification `title` / `message`.
**Not translated:** validation `errors` (and the first-error `message` on `422`), role values, `status` and other enums (translate in the app), the result PDF.

## 2. Fixed codes: never read translated text

`title` and `message` change with the language. **Never compare or search them.** Use the fixed English identifiers below.

### 2.1 Notification `type`
Present in the push `data.type`, the stored notification and the live payload.

| `type` | Used for | Useful `meta` |
| ------ | -------- | ------------- |
| `teacher_attendance_reminder` | "Time for Class" reminder (this type only for that) | `subject_id`, `classroom_id`, `start_time` |
| `teacher_absent_self_alert` | Teacher was automatically marked absent | `subject_id`, `classroom_id`, `attendance_status` |
| `proxy_class_assignment` | Teacher assigned a proxy class | `subject_id`, `classroom_id`, **`mark_student_attendance`** |
| `teacher_auto_signout` | Teacher automatically signed out | `subject_id`, `attendance_id` |
| `school_alert` | New alert or confirmation request | see 2.3 |
| `school_alert_resolved` | Alert resolved | see 2.3 |

`data.type` is now present on every push, including birthday notifications.

### 2.2 Proxy class: `mark_student_attendance`
- In `meta`: boolean `true` / `false`. In FCM `data`: string `"true"` / `"false"`. `classroom_id` is also in FCM `data`.
- `true` when the class has an in-charge teacher: after the teacher marks proxy attendance, also show the "mark student attendance" step. Notifications created by the automatic reassignment always carry `false`. Older notifications may not have the flag. Do not read the message text.

### 2.3 School alerts (push `data`, stored `meta` and live payload)

| Field | Values |
| ----- | ------ |
| `type` | `school_alert` or `school_alert_resolved` (not `abduction` / `emergency`) |
| `alert_type` | `abduction` or `emergency`: **read the kind from here** |
| `alert_id` | e.g. `57` |
| `school_id` / `institution_id` | same value |
| `alert_status` / `status` / `state` | `potential`, `active` or `resolved` |
| `action` | `confirm_alert` for confirmation requests, otherwise the state |
| `requires_confirmation` | `"true"` or `"false"` |
| `ring`, `ring_duration_seconds` | `"true"`, `"180"` |

For a confirmation request use `action == "confirm_alert"` or `requires_confirmation == "true"`.

### 2.4 Errors: optional `error_code`
Error responses keep their shape (`success`, `message`, `errors`). When a fixed code exists, `error_code` is added. Branch on it, not on the HTTP status alone and not on `message`.

| `error_code` | HTTP | Where | Meaning |
| ------------ | ---- | ----- | ------- |
| `notification_expired` | 403 | `POST /api/v1/principal/teachers/free-during-time` | The absence / late notification is too old (15 minutes or less remain). Show "expired" and refresh the list. The body also has `data.is_expired: "Yes"`. |
| `proxy_session_expired` | 403 | Proxy attendance sign-in | The proxy session is over (15 minutes or less remain). |

## 3. Translation of user-typed text (Gemini)

Text users type is translated once, in the background, when saved, into all 7 languages. Reads return the text in the request's language (the original if the translation is not ready). A save never fails because of translation.

**Translated:** people's names (users, students, admins, family members; written out in each script, e.g. `Ahsan Ali` becomes `احسن علي` in Arabic), school `name` and `slogan`, assignments (`title`, `assignment_text`), submission `feedback`, general reports, school-alert response `note`, report-book remarks, performance and attendance `remarks` / `reason`, names of subjects, classes, classrooms, categories and institute types, document and student-report `title` / `description`, and **Settings** (`about_us`, `privacy_policy`, `terms_conditions`).
**School name and slogan** are included: the name is written out phonetically in each script (e.g. `Sun Rise School System` becomes `سن رايز سكول سستم` in Arabic; French, Portuguese, Spanish and Swahili keep it as typed); the slogan is translated.
**Not translated:** chat messages, the result PDF, texts inside push notifications that come from user input.

**What you must change**
1. **Edit screens** (a teacher or principal editing an assignment, remark, feedback or name): call the GET with **`original=1`** (for example `GET /api/v1/assignments/12?original=1`) to fill the form. Otherwise saving would overwrite the typed text with a translation. Do not use it on normal display screens.
2. **Privacy Policy / Terms / About Us screens:** call `GET /settings` with the app `locale`, and re-fetch when the user changes language. If the text is still in the original language, the translation is not ready yet: show it as it is.
3. **Search fields** match the language the text was typed in, not the language shown. Prefer ID-based filters.
4. Do not cache one language's response and show it after the language changes. A just-saved record returns the original; the translation appears on a later fetch. No polling, no error if missing.

## 4. Country field

A user's `country` is a **2-letter code** (`GM`), shown as a name in a picker and sent as the code (never free text). Saved uppercase, optional. `"Gambia"` returns `422`. On update send it only when it changes; omit or `null` keeps it empty.

| Where | Endpoint |
| ----- | -------- |
| Signup | `POST /signup` |
| Own profile | `PUT /update-profile` |
| Principal adding people | `POST` / `PUT /principal/teachers`, `/principal/parents` |

- Responses return `country` as stored (`"GM"` or `null`); look the name up in your country list.
- **Students have no country**: show the school's country read-only and do not send `country` for students.
- Users saved earlier with a full name keep it until edited, so `?country=GM` will not find them.

## 5. Location filters (Principal app lists)

Optional params `country`, `state`, `province`, `city`, case-insensitive exact match, combined with existing filters. Missing or empty changes nothing.

`GET /principal/students`, `/principal/teachers`, `/principal/parents`, `/principal/school-admins`. For students, `country` means the student's school's country, and counts such as `gender_counts` follow the filter. The principal's parents list shows registered parents only; add `registration_status=all` for the rest.

## 6. Principal chat

| Situation | Result |
| --------- | ------ |
| Parent / teacher / school admin opens the chat list | The principal is always listed first, even with no messages |
| Principal replies after the other person has written | `201` |
| Principal sends where nobody else wrote | `403` "Principals can only reply to messages sent to them." |
| Principal starts a conversation (`POST /chat/conversations`) | `403` "Principals cannot start conversations." |
| Principal marks read (`PATCH /chat/conversations/{id}/read`) | `200` `{ "marked_read": 0 }`, nothing changed |

Endpoints: `GET /chat/conversations`, `GET /chat/conversations/{id}`, `POST /chat/conversations/{id}/messages` (`body` max 5000 and/or `attachment` max 20 MB), `PATCH .../read`, `GET /chat/users`.

- **Principal app:** message box in an open chat, **disabled until the other person has sent a message**; show server `403` messages; no "new chat" or contact picker. Marking read needs no special error handling.
- **Teacher and Parent apps:** show the principal first and an empty conversation as normal.

## 7. Report-book remarks (Teacher and Principal apps)

`GET /student-result-remarks?student_id=7&term=second` and `PUT /student-result-remarks`. `term`: `first`, `second`, `third`, `final`.

| Field | Teacher | Principal / school admin |
| ----- | :-----: | :----------------------: |
| `conduct` (max 255), `possible_attendance`, `times_absent`, `times_late` (0 to 65535), `teacher_remarks` (max 2000) | yes | yes |
| `head_teacher_remarks` (max 2000), `next_term_begins` (date) | **no** | yes |

- A teacher can only use students of a class they are assigned to (class teacher, subject teacher or timetable); otherwise `403` "Unauthorized access to this student."
- A teacher sending the two principal-only fields gets `403`. The `GET` returns them for everyone, so the **Teacher app must hide them**.
- Partial saves are safe; `null` / `""` clears a field. A student with no classroom: `422`. `student_id` and `term` are required on `PUT`.
- Save before parents download the result PDF.

## 8. Live notifications

- School users (principal, teacher, parent): private channel **`notifications.{userId}`**, event `NewNotificationEvent`, payload `id`, `title`, `message`, `type`, `meta`, `sent_at`. The text is already in the user's language; use `type` / `meta` for behaviour.
- List: `POST /get-noticeboard`; also `POST /read-noticeboard/{id}`, `POST /notifications/mark-all-read`, `GET /notifications/unread-count`.

## 9. Checklist

- [ ] Language picker from `GET /api/locales`; `PUT /api/v1/locale` on every language change; RTL for Arabic.
- [ ] Send `locale` on requests.
- [ ] Translate role names and enum values in the app.
- [ ] Never read `message` / `title` in code: use `error_code`, notification `type`, `meta` and the alert fields.
- [ ] Teacher notifications by `type`; proxy: `meta.mark_student_attendance`.
- [ ] `free-during-time`: `error_code: notification_expired` means expired, refresh the list.
- [ ] Alerts: `alert_type`, `status`, `alert_id`, `action == "confirm_alert"`.
- [ ] Edit screens use `original=1`.
- [ ] Privacy / Terms / About Us from `GET /settings` with the app locale.
- [ ] Country picker (2-letter code) on signup and profile.
- [ ] Principal chat reply rules; Teacher report-book form without the two principal-only fields.

## Deployment prerequisites
Needs the latest backend deployed: `php artisan migrate --force` (includes the `translations` table), `GEMINI_API_KEY` in `.env`, a running queue worker, and `php artisan translations:backfill` for existing data. `LOCALIZATION_BACKEND_REPLY.md` is the earlier reply for items 2.1 to 2.4.
