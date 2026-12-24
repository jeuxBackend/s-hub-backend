# S HUB Backend: All Changes for the React Team

**Audience:** React web developers (Admin / Super Admin, Country Admin, Manager and sub-roles, Principal, Teacher, Parent panels).
**Date:** 2026-12-24
All paths are under `/api` (login, language list) or `/api/v1` (signed-in calls) with `Authorization: Bearer <token>`.

Contents: 1 Languages · 2 Translation of typed text · 3 Country Admin · 4 Country field on users · 5 Location filters · 6 Principal chat · 7 Report-book remarks · 8 Admin notifications · 9 Checklist

---

## 1. Languages (localization)

**Supported:** `en` (default), `fr`, `pt`, `es`, `sw`, `el`, `ar` (right to left).

**Which language a response uses** (highest first): the `locale` param (query or body) → the user's saved language (automatic for signed-in calls) → `Accept-Language` header → English. Codes are case-insensitive and regional forms work (`fr-FR`). Every response carries a `Content-Language` header.

**Language list (public):** `GET /api/locales`

```json
{ "data": { "default": "en", "current": "fr",
  "languages": [ { "code": "fr", "name": "French", "native_name": "Français", "rtl": false } ] } }
```

**Save the user's language:** `PUT /api/v1/locale` body `{ "locale": "fr" }` (any signed-in role; `422` for an unsupported code). Call it **every time the user changes language**, so notifications (sent by the server with no request) arrive in that language. The saved value is returned as `locale` on the user object (`GET /api/v1/me`, login). Login (`POST /api/login`, `POST /api/web/login`), signup and `PUT /api/v1/update-profile` also accept `locale`.

```js
api.interceptors.request.use((config) => {
  const lang = localStorage.getItem('lang');
  if (lang) config.params = { ...(config.params || {}), locale: lang };
  return config;
});
async function changeLanguage(code) {
  localStorage.setItem('lang', code);
  i18n.changeLanguage(code);
  document.documentElement.dir = code === 'ar' ? 'rtl' : 'ltr';
  if (isLoggedIn) await api.put('/api/v1/locale', { locale: code });
}
```

**Translated:** the `message` of every response, and notification `title` / `message`.
**Not translated:** validation `errors` (and the first-error `message` on `422`), role values / labels, `status` and other enum values (translate these in the app), the result PDF.

**Never compare or search `message` / `title` text in code.** Use `success`, the HTTP status, the optional **`error_code`** field, and notification **`type`** / **`meta`**. Known `error_code` values: `notification_expired` (403, `POST /principal/teachers/free-during-time`), `proxy_session_expired` (403, proxy attendance).

## 2. Translation of user-typed text (Gemini)

Text users type is translated once, in the background, when saved, into all 7 languages. Reads return the text in the request's language (the original if the translation is not ready yet). A save never fails because of translation.

**Translated fields:** people's names (users, students, admins, family members; written out in each script, e.g. `Ahsan Ali` becomes `احسن علي` in Arabic), school `name` and `slogan`, assignments (`title`, `assignment_text`), submission `feedback`, general reports (`title`, `description`, `response`), school-alert response `note`, report-book remarks (`conduct`, `teacher_remarks`, `head_teacher_remarks`), performance `remarks`, attendance `remarks` / `reason`, names of subjects, classes, classrooms, categories, institute types, subject-document and student-report `title` / `description`, academic-document `title`, and **Settings** (`about_us`, `privacy_policy`, `terms_conditions`).
**School name and slogan** are included: the name is written out phonetically in each script (e.g. `Sun Rise School System` becomes `سن رايز سكول سستم` in Arabic; French, Portuguese, Spanish and Swahili keep it as typed); the slogan is translated.
**Not translated:** chat messages, the report-book PDF (always the original), notification texts built from user text.

**What you must change**
1. **Edit forms: add `original=1` to the GET** that fills the form (e.g. `GET /api/v1/assignments/12?original=1`), including the Settings editor. Without it, saving would overwrite the typed text with a translation. Do not use it on display screens.
2. Display screens: nothing to change; keep sending `locale`. `GET /settings` shows the Privacy Policy / Terms / About Us in that language.
3. **Search boxes** match the language the text was typed in, not the language shown. Prefer dropdown filters that send an ID.
4. Do not cache one language's response and show it after the user changes language.
5. A just-saved record returns the original; the translation appears on the next fetch (usually seconds). No polling, no error if missing.

## 3. Country Admin

**Terms:** Super Admin = `role: admin`. **Country Admin** = `role: sub_admin` with a `country` (2-letter code, only the Super Admin can set it). Country Admin staff = `sub_sub_admin` (same country limits). Sub-managers (`sub_manager`) are created by managers.

### 3.1 Scope: what is limited to the country
Schools, teachers, students and search, dashboard numbers, class toppers, academic analytics, managers list counts, class names, school alerts and manager invoices only cover the Country Admin's country. Outside the country: `404` (view / edit / delete) or `403` (create / trigger). Show the server `message`; do not crash.

- **School create / edit** (`POST /admin/schools`, `PUT /admin/schools/{id}`): a Country Admin's schools always get their country. Hide or lock the country picker. A different country → `403` "You can only manage schools in your own country."
- When the Super Admin assigns a school to a sub-admin (`subadmin_id`), the school must be in that sub-admin's country (`422`).
- **Manager create** (`POST /admin/managers`) by a Country Admin: the country is set automatically; another country → `403`. Lock the field.
- **Sub-admin form (Super Admin):** send a `country` **or** at least one `school_ids` entry, else `422`. Assigned schools must be in that country (`422`); filter the school picker by country. Leaving `permissions` empty when a country is set gives all 11 permissions.
- Existing sub-admins with no country and no schools now see nothing.
- **`region` on sub-admins enforces nothing.** Only `country` limits access.

### 3.2 Managers are shown under their Country Admin
A manager created by a Country Admin or their staff appears at once in that Country Admin's managers list and dashboard "total managers" card (not under the Super Admin). The Super Admin still sees all managers.

### 3.3 Manager approval (new `pending` status)
- Manager `status` is `active`, `inactive` or `pending`.
- A manager created by Country Admin **staff** (`sub_sub_admin`) is saved as `pending` (any `status` sent is ignored) and **cannot log in** (`403` "Your account is awaiting approval."). One created by the Country Admin or Super Admin is active at once.
- List: `GET /admin/managers?status=pending` (also `active`, `inactive`).
- A pending manager's `status` cannot be changed through `PUT /admin/managers/{id}` (`403` "This manager is waiting for approval. Approve or reject it first.").

| Method | Endpoint | Result |
| ------ | -------- | ------ |
| `PATCH` | `/admin/managers/{id}/approve` | `active`; the manager is notified |
| `PATCH` | `/admin/managers/{id}/reject` | `inactive` |

Show Approve / Reject only when `status === "pending"` **and** the logged-in `role` is `admin` or `sub_admin`. Hide for `sub_sub_admin` and `sub_manager` (`403`). `422` "This manager is not waiting for approval." means it was already handled: refresh.

### 3.4 School approval
`PATCH /admin/schools/{id}/approve` and `/reject`: show only for `admin` and `sub_admin`. Hide for `sub_sub_admin` (`403`); they can still view requests.

### 3.5 Super Admin control
The Super Admin sees everything and can suspend / deactivate a Country Admin. A suspended Country Admin and their staff get `403` and are signed out on their next request.

### 3.6 Examination system
`examination_system` on school create / edit is free text, max 255 characters (`POST /signup`: max 100). Offer a dropdown plus "type your own" and a character counter.

## 4. Country field on users, sub-managers and students

Country is a **2-letter code** (`GM`), shown as a name in a picker, sent as the code (not free text), saved uppercase, optional. A name like `"Gambia"` returns `422`. On update, send it only when it changes; omit or `null` keeps it empty.

| Who | Endpoint | Create / Update |
| --- | -------- | --------------- |
| Admin / sub-admin | `POST` / `PUT /admin/teachers` | yes |
| Manager / sub-manager | `POST` / `PUT /manager/teachers` | yes |
| Manager | `POST` / `PUT /manager/principals` | yes |
| Manager | `POST` / `PUT` / `PATCH /manager/sub-managers` | yes |
| Principal | `POST` / `PUT /principal/teachers`, `/principal/parents` | yes |
| Any user | `PUT /update-profile` | update |
| Self signup | `POST /signup` | create |
| Admin | `POST` / `PUT /admin/managers`, `/admin/sub-admins` | now letters only, saved uppercase |

- **Students have no country.** Show the school's country read-only; do not send `country` for students.
- Users saved earlier with a full name ("Gambia") keep that text until edited, so `?country=GM` will not find them.
- The principal's parents list shows registered parents only; add `registration_status=all` to include the rest.

## 5. Location filters on list endpoints

Optional params `country`, `state`, `province`, `city` (and `region` on schools, class toppers and the manager's academic students list). Case-insensitive exact match; combine with existing filters. Missing or empty changes nothing. Use dropdown values.

| Who | Endpoints |
| --- | --------- |
| Admin / sub-admin / sub-sub-admin | `/admin/managers`, `/admin/sub-admins`, `/admin/teachers`, `/admin/students` (+ `/search`), `/admin/class-toppers`, `/admin/sub-sub-admins`: `country`, `state`, `province`, `city`. `/admin/schools` (+ `/pending`): `country`, `region` |
| Manager / sub-manager | `/manager/schools` (`country`, `region`); `/manager/principals`, `/teachers`, `/parents`, `/students`, `/tuition`, `/academic-performance/students`, `/sub-managers` (`country`, `state`, `province`, `city`) |
| Principal / school admin | `/principal/students`, `/teachers`, `/parents`, `/school-admins` |

- Schools have no `state` / `province` / `city`, only `country` and `region`.
- A student's `country` filter means their **school's** country.
- Not filtered: manager invoices, reports, notifications.

## 6. Principal chat

| Situation | Result |
| --------- | ------ |
| Parent / teacher / school admin opens the chat list | The principal is always listed first, even with no messages |
| Principal replies after the other person has written | `201` |
| Principal sends where nobody else wrote | `403` "Principals can only reply to messages sent to them." |
| Principal starts a conversation (`POST /chat/conversations`) | `403` "Principals cannot start conversations." |
| Principal marks read (`PATCH /chat/conversations/{id}/read`) | `200` `{ "marked_read": 0 }`, nothing changed |

Endpoints: `GET /chat/conversations`, `GET /chat/conversations/{id}`, `POST /chat/conversations/{id}/messages` (`body` max 5000 and/or `attachment` max 20 MB), `PATCH .../read`, `GET /chat/users`.

- **Principal app:** message box in an open chat, **disabled until the other person has sent a message** (any message with a `sender_id` other than the principal's); show server `403` messages; no "new chat" or contact picker.
- **Teacher app:** show the principal first and an empty conversation as normal.

## 7. Report-book remarks (teacher / principal)

`GET /student-result-remarks?student_id=7&term=second` and `PUT /student-result-remarks`. `term`: `first`, `second`, `third`, `final`. Roles: principal, school admin, teacher.

| Field | Teacher | Principal / school admin |
| ----- | :-----: | :----------------------: |
| `conduct` (max 255), `possible_attendance`, `times_absent`, `times_late` (0 to 65535), `teacher_remarks` (max 2000) | yes | yes |
| `head_teacher_remarks` (max 2000), `next_term_begins` (date) | **no** | yes |

- A teacher can only use students of a class they are assigned to (class teacher, subject teacher or timetable); otherwise `403` "Unauthorized access to this student."
- A teacher sending the two principal-only fields gets `403`. The `GET` returns them for everyone, so the **Teacher app must hide them**.
- Partial saves are safe (only sent fields change); `null` / `""` clears a field. A student with no classroom: `422`. `student_id` and `term` are required on `PUT`.
- Save before parents download the result PDF; the PDF reads what is saved at download time.

## 8. Admin-side notifications and live updates

- Admin-side accounts (admin, manager, sub-admins, sub-managers, sub-sub-admins) get in-app and push notifications. Send `fcm_token` at login; it is removed at logout.
- Live: private channel **`admin-notifications.{adminId}`**; school users use **`notifications.{userId}`**. Event `NewNotificationEvent`: `id`, `title`, `message`, `type`, `meta`, `sent_at`. The text is already in the recipient's language; branch on `type` / `meta`.
- Notification list: `POST /get-noticeboard`; also `POST /read-noticeboard/{id}`, `POST /notifications/mark-all-read`, `GET /notifications/unread-count`.

**Super Admin receives only:** `school_request`, `invoice_generated` (new: someone else generated a manager invoice, `meta.invoice_id`), `manager_payment_submitted`. No more `general_report` or `school_alert`: those go to Country Admins.

**New types:** `manager_pending_approval` (to the Country Admin, opens the manager via `meta.manager_id`), `manager_approved` (to the manager).
Other admin-side types: `school_approved`, `school_rejected`, `manager_invoice_created`, `manager_invoice_updated`, `manager_payment_confirmed`, `general_report`, `school_alert`, `account_created`, `account_unblocked`.

## 9. Checklist

- [ ] Language picker from `GET /api/locales`; `PUT /api/v1/locale` on change; `locale` on login; `dir="rtl"` for Arabic.
- [ ] Never read `message` / `title` text in code; use `error_code`, `type`, `meta`.
- [ ] Edit forms (incl. Settings editor) call the GET with `original=1`.
- [ ] Prefer ID dropdown filters; free-text search matches the original language.
- [ ] Manager status `pending`: badge, filter, no Active/Inactive toggle, Approve / Reject for `admin` and `sub_admin` only.
- [ ] School approve / reject hidden for `sub_sub_admin`.
- [ ] Country locked for Country Admin on school and manager forms; sub-admin form needs country or schools.
- [ ] Handle `403` / `404` for out-of-scope records with the server message.
- [ ] Country picker (sends 2-letter code) on teacher, principal, parent, sub-manager forms, signup and profile; students show the school's country read-only.
- [ ] Location filters wired to dropdowns.
- [ ] Principal chat reply rules; Teacher report-book form without the two principal-only fields.
- [ ] Handle new notification types: `manager_pending_approval`, `manager_approved`, `invoice_generated`.
- [ ] Examination system: dropdown plus own text, max 255.

## Deployment prerequisites
Everything here needs the latest backend deployed: migrations (`php artisan migrate --force`, includes the manager `pending` status and the `translations` table), `GEMINI_API_KEY` in `.env`, a running queue worker (`queue:restart`), and `php artisan translations:backfill` for existing data.
