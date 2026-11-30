# Languages (Localization) — API Guide for Web, Mobile & Admin Apps

**Audience:** All frontend teams (React web, Flutter mobile, admin panel).
**Date:** 2026-11-30

The API can now answer in the user's language. **Supported languages:** English `en` (default), French `fr`, Portuguese `pt`, Spanish `es`, Swahili `sw`, Greek `el`, Arabic `ar`.

## 1. What is translated, and what is not

| Translated | Not translated |
| ---------- | -------------- |
| The `message` text of every API response (success and error), e.g. "Student created successfully." | Data people typed: names, school names, notes, remarks, chat messages |
| **Push and in-app notification** titles and messages | Validation details in the `errors` object (and the first-error text used as `message` for 422 responses) |
| | Role values and codes: `role`, `role_label`, `status`, enums stay in English. Translate them in the app. |
| | The result PDF |

Some messages that contain a name or number may still arrive in English; the rest of the text is translated. A missing translation always falls back to English, never to an error. Arabic is right-to-left; layout is the app's job (`rtl: true` is returned for it).

## 2. How to choose the language

Priority, highest first:

1. **`locale` parameter** on the request (query string or body): `GET /api/v1/...?locale=fr`. Use this to force a language for one request.
2. **The user's saved language** (see 3). Used automatically for every authenticated request that has no `locale` parameter.
3. **`Accept-Language` header**, e.g. `fr-FR,fr;q=0.9`. Used only when there is no `locale` parameter and no saved language (for example on the login screen).
4. English.

Notes:
- Browsers send `Accept-Language` automatically. It ranks **below** the saved language on purpose, so it cannot override what the user chose.
- Codes are case-insensitive and regional forms are accepted (`fr-FR`, `pt_BR`, `AR` all work). An unknown code is ignored and English is used.
- Every response carries a `Content-Language` header with the language that was used.

## 3. Saving the user's language (do this when the user picks a language)

`PUT /api/v1/locale`, any signed-in account (principal, teacher, parent, school admin, admin, manager, sub-admin, ...).

```json
{ "locale": "fr" }
```

Response:

```json
{ "success": true, "message": "Langue mise à jour avec succès",
  "data": { "locale": "fr", "name": "French", "native_name": "Français", "rtl": false } }
```

- An unsupported code returns `422`.
- Saving is what makes **push and in-app notifications** arrive in the user's language, because the server sends them without a request. **Always call this when the user changes language**, not only the `locale` parameter.
- The saved value is returned as `locale` on the user object (`GET /me`, login responses), `null` when never set. You can also send `locale` in these:
  - **Login** (`POST /api/login`, `POST /api/web/login`): optional `locale`. It is saved if valid, together with `fcm_token`.
  - **Signup** and **`PUT /api/v1/update-profile`**: optional `locale`.

## 4. Language list for the "Select Language" screen

`GET /api/locales` (public, no token needed)

```json
{ "success": true, "message": "Languages retrieved successfully",
  "data": {
    "default": "en", "current": "fr",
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

Use `code` for requests, `name` or `native_name` for display, `rtl` to flip the layout.

## 5. Recommended app flow

1. **Before login:** let the user pick a language and send `?locale=xx` (or the header) on `login`. Send the same `locale` in the login body so it is saved.
2. **After login:** nothing more is needed. The saved language is used. Optionally also send `locale` on every request.
3. **User changes language in Settings:** call `PUT /api/v1/locale`, then refresh the screens.
4. **Notifications:** nothing to do in the app. The text already arrives in the user's language; show it as received.

## 6. Checklist

- [ ] "Select Language" screen fed by `GET /api/locales` (7 languages).
- [ ] Call `PUT /api/v1/locale` whenever the user changes language.
- [ ] Send `locale` on login (and signup).
- [ ] Optionally send `?locale=` (or `Accept-Language`) on requests so the response language matches the screen instantly.
- [ ] Translate role names and other enum values inside the app (the server does not).
- [ ] Right-to-left layout when `rtl` is `true` (Arabic).
- [ ] Do not parse or compare `message` text in code; it now changes with the language. Use `success` and the HTTP status.

## 7. Backend notes (deployment)

- Run `php artisan migrate` (migration `2026_11_30_100000_add_locale_to_users_and_admins.php` adds `locale` to `users` and `admins`).
- The translations live in `lang/{code}.json` (key = the English sentence). Deploy the `lang` folder with the code.
- Clear caches and restart PHP-FPM after deploying.
- The translations were drafted by a translator and should be reviewed by native speakers, especially Swahili, Arabic and Greek.
