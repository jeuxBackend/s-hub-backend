# Languages & Fixed Codes: Guide for the React (Web) Team

**Audience:** React web developers (Principal, Teacher, Parent, Admin, Manager and sub-role panels).
**Date:** 2026-11-30

The API now answers in the user's language and sends notifications in the recipient's language. This guide covers how to choose and save the language, what is and is not translated, and which **fixed codes** to use in code instead of reading translated text.

**Supported languages:** English `en` (default), French `fr`, Portuguese `pt`, Spanish `es`, Swahili `sw`, Greek `el`, Arabic `ar`.

All paths are under `/api` (login and language list) or `/api/v1` (signed-in calls). Signed-in calls need `Authorization: Bearer <token>`.

---

## 1. Choosing the language of a response

Highest priority first:

1. **`locale` parameter**, query string or body: `GET /api/v1/principal/students?locale=fr`. Forces the language for that one request.
2. **The user's saved language** (section 2). Used automatically for signed-in requests that have no `locale` parameter.
3. **`Accept-Language` header**, e.g. `fr-FR,fr;q=0.9`. Used only when there is no `locale` parameter and no saved language (for example the login page).
4. English.

- Browsers add `Accept-Language` automatically. It ranks **below** the saved language on purpose, so it can never override what the user chose.
- Codes are case-insensitive, regional forms work (`fr-FR`, `pt_BR`, `AR`). An unknown code is ignored and English is used.
- Every response has a `Content-Language` header with the language that was used.

## 2. Saving the user's language

`PUT /api/v1/locale` (any signed-in account, every role)

```json
{ "locale": "fr" }
```

Response:

```json
{ "success": true, "message": "Langue mise à jour avec succès",
  "data": { "locale": "fr", "name": "French", "native_name": "Français", "rtl": false } }
```

- An unsupported code returns `422`.
- **Always call this when the user changes language.** It is what makes **notifications** (which the server sends with no request) arrive in the user's language.
- The saved value is returned as **`locale`** on the user object (`GET /api/v1/me`, login responses); `null` when never set.
- Login (`POST /api/login`, `POST /api/web/login`) also accepts an optional `locale`, saved if valid. Signup and `PUT /api/v1/update-profile` accept it too.

## 3. Language list (for a language picker)

`GET /api/locales` (public, no token)

```json
{ "success": true, "message": "Languages retrieved successfully",
  "data": { "default": "en", "current": "fr",
    "languages": [
      { "code": "en", "name": "English",    "native_name": "English",   "rtl": false },
      { "code": "fr", "name": "French",     "native_name": "Français",  "rtl": false },
      { "code": "pt", "name": "Portuguese", "native_name": "Português", "rtl": false },
      { "code": "es", "name": "Spanish",    "native_name": "Español",   "rtl": false },
      { "code": "sw", "name": "Swahili",    "native_name": "Kiswahili", "rtl": false },
      { "code": "el", "name": "Greek",      "native_name": "Ελληνικά",  "rtl": false },
      { "code": "ar", "name": "Arabic",     "native_name": "العربية",   "rtl": true }
    ] } }
```

Use `code` for requests, `native_name` for display, and set `document.documentElement.dir = rtl ? 'rtl' : 'ltr'` (Arabic is right to left).

## 4. Suggested React setup

```js
// axios: send the chosen language on every request
api.interceptors.request.use((config) => {
  const lang = localStorage.getItem('lang');          // e.g. "fr"
  if (lang) config.params = { ...(config.params || {}), locale: lang };
  return config;
});

// when the user changes language
async function changeLanguage(code) {
  localStorage.setItem('lang', code);
  i18n.changeLanguage(code);                          // your UI texts (react-i18next etc.)
  document.documentElement.dir = code === 'ar' ? 'rtl' : 'ltr';
  if (isLoggedIn) await api.put('/api/v1/locale', { locale: code }); // saves it for notifications
}
```

- Before login, send `locale` on the login call so it is saved with the account.
- Keep your own UI texts in the app (react-i18next); the server only translates what it sends.

## 5. What is translated, and what is not

| Translated | Not translated |
| ---------- | -------------- |
| The `message` of every API response (success and error) | Data people typed: names, school names, remarks, chat messages |
| Notification `title` and `message` (in-app and live) | Validation details: the `errors` object, and the first-error text used as `message` on `422` |
| | Role values and labels (`role`, `role_label`), `status` and other enum values: translate these in the app |
| | The result PDF |

A message that contains a name or number may still arrive in English. A missing translation always falls back to English, never to an error.

## 6. Fixed codes: use these in code, never the text

`title` and `message` change with the language, so **never compare or search them** (for example `message.includes("expired")`). Use the fields below. They are always English identifiers.

### 6.1 Notifications

Applies to `POST /api/v1/get-noticeboard` items, and to the live event payload (`id`, `title`, `message`, `type`, `meta`, `sent_at`). Decide by **`type`** and **`meta`**:

| `type` | Used for | Useful `meta` fields |
| ------ | -------- | -------------------- |
| `teacher_attendance_reminder` | "Time for Class" reminder to a teacher | `subject_id`, `classroom_id`, `start_time` |
| `teacher_absent_self_alert` | Teacher was automatically marked absent | `subject_id`, `classroom_id`, `attendance_status` |
| `proxy_class_assignment` | Teacher assigned a proxy class | `subject_id`, `classroom_id`, **`mark_student_attendance`** (boolean) |
| `teacher_auto_signout` | Teacher automatically signed out of class | `subject_id`, `attendance_id` |
| `school_alert` | A school alert (new or needing confirmation) | see 6.3 |
| `school_alert_resolved` | A school alert was resolved | see 6.3 |

- `proxy_class_assignment`: when `meta.mark_student_attendance` is `true`, also show the "mark student attendance" step after the teacher marks proxy attendance. (Older notifications created before this change may not have the flag.)
- Admin-side accounts get these types: `school_request`, `school_approved`, `school_rejected`, `manager_invoice_created`, `manager_invoice_updated`, `manager_payment_submitted`, `manager_payment_confirmed`, `general_report`, `school_alert`, `account_created`, `account_unblocked`.

### 6.2 Errors: optional `error_code`

Error responses keep their shape (`success`, `message`, `errors`). When a fixed code exists, an extra **`error_code`** is added:

| `error_code` | HTTP | Where | Meaning |
| ------------ | ---- | ----- | ------- |
| `notification_expired` | 403 | `POST /api/v1/principal/teachers/free-during-time` | The absence or late notification is too old (15 minutes or less remain). Show an "expired" message and refresh the notification list. The response also has `data.is_expired: "Yes"`. |
| `proxy_session_expired` | 403 | Proxy attendance sign-in | The proxy session is over (15 minutes or less remain). |

Branch on **`error_code`**, not on the HTTP status alone (other `403` errors exist) and not on `message`.

### 6.3 School alerts

For a notification of `type` `school_alert` or `school_alert_resolved`, read these from `meta` (and the live payload):

| Field | Values |
| ----- | ------ |
| `alert_id` | alert id |
| `alert_type` | `abduction` or `emergency` (the kind of alert; `type` itself is `school_alert`) |
| `institution_id` (same as `school_id`) | school id |
| `status` (same as `alert_status` and `state`) | `potential`, `active` or `resolved` |

## 7. Live notifications (Reverb / Pusher)

- School users (principal, teacher, parent, school admin): private channel **`notifications.{userId}`**.
- Admin-side accounts (admin, manager, sub-admins, sub-managers): private channel **`admin-notifications.{adminId}`**.
- Event name: `NewNotificationEvent`. Payload: `id`, `title`, `message`, `type`, `meta`, `sent_at`.
- The text is already in the recipient's language. Show it as received and use `type` and `meta` for any behaviour.

## 8. Checklist

- [ ] Language picker fed by `GET /api/locales`.
- [ ] Call `PUT /api/v1/locale` whenever the user changes language; send `locale` on login.
- [ ] Send `locale` (or rely on the saved language) on API calls; set `dir="rtl"` for Arabic.
- [ ] Translate role names and other enum values in the app (the server does not).
- [ ] Never compare or search `message` or `title` text in code: use `success`, the HTTP status, `error_code`, notification `type` and `meta`.
- [ ] Teacher notifications: handle `teacher_attendance_reminder`, `teacher_absent_self_alert` and `proxy_class_assignment` (`meta.mark_student_attendance`) by `type`.
- [ ] `free-during-time`: treat `error_code: notification_expired` as "expired" and refresh the list.
- [ ] Alerts: use `alert_type`, `status` and `alert_id` from `meta`.
