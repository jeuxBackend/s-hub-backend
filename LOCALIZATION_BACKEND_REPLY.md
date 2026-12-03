# Reply to Mobile: Fixed Codes (Localization)

**From:** Backend team
**To:** Mobile (Flutter) team
**Date:** 2026-11-30
**In reply to:** `LOCALIZATION_BACKEND_REQUESTS.md`

All five items are answered. Items 2, 3, 4 and 5 needed backend changes, now done. Only `title`, `message` and (for the expired error) `message` are translated. The fields below are fixed and never translated.

## 1. Class attendance reminder: confirmed, no change

- `type` = **`teacher_attendance_reminder`**, used **only** for this "Time for Class!" notification.
- It is in the Pusher payload (`type`) and in the FCM `data.type`.

## 2. Teacher automatically marked absent: done

- `type` = **`teacher_absent_self_alert`**.
- Pusher payload: `type` was already there.
- **FCM `data.type` was missing; it is now added.** (The same fix applies to every notification sent by that helper, for example the birthday notification: `data.type` is now always present.)

## 3. Proxy class assignment: done

New fixed field **`mark_student_attendance`**:

| Where | Value |
| ----- | ----- |
| `GET` notifications / Pusher `meta` | boolean `true` or `false` |
| FCM `data` | string `"true"` or `"false"` (FCM only carries strings) |

- `true` when the class has an in-charge teacher (the same case that used to add "marks student attendance also" to the text).
- Proxy notifications created by the automatic **reassignment** always carry `mark_student_attendance: false` (they never asked for student attendance).
- `classroom_id` is now also in the FCM `data` (it was already in `meta`).
- Do not read the message text any more.

## 4. Expired notification (`POST /api/v1/principal/teachers/free-during-time`): done

- **HTTP status: `403`.**
- Response:

```json
{ "success": false,
  "message": "Notification expiree (translated)",
  "error_code": "notification_expired",
  "data": { "is_expired": "Yes", "free_teachers": [], "total_free": 0, "time_range": { "start_time": "...", "end_time": "..." } } }
```

- Branch on **`error_code == "notification_expired"`** (or `data.is_expired == "Yes"`, which is also fixed).
- The `message` is now translated. In English it is `Notification Expired` (the trailing " ! " was dropped; a check for the text "Notification Expired" still matches).
- A different `403` on this endpoint does not carry this code.
- We also added a general optional **`error_code`** field to error responses. It appears only when a fixed code exists. First use besides this one: `proxy_session_expired` (HTTP `403`, proxy attendance when 15 minutes or less remain). All other errors keep their current shape (`success`, `message`, `errors`).

## 5. School alerts: confirmed, with the exact field names

Every school alert push (new, confirmation request, resolved) carries these in FCM `data`:

| Field | Values |
| ----- | ------ |
| `type` | `school_alert` (new / confirmation request) or `school_alert_resolved` (resolved) |
| `alert_type` | `abduction` or `emergency` |
| `alert_id` | e.g. `57` |
| `school_id` | school id |
| **`institution_id`** | same value as `school_id` (**added**) |
| `alert_status` | `potential`, `active` or `resolved` |
| **`status`** | same value as `alert_status` (**added**) |
| `state` | `potential`, `active` or `resolved` |
| `action` | `confirm_alert` for confirmation requests, otherwise the state (`active`) |
| `requires_confirmation` | `"true"` or `"false"` |
| `ring`, `ring_duration_seconds` | `"true"`, `"180"` |

Differences from your table:
- **`type`** is `school_alert`, not `abduction` / `emergency`. Read the alert kind from **`alert_type`**. We did not change `type`, because existing apps branch on it.
- **`action`** for a confirmation request is **`confirm_alert`** (not `confirm_abduction`). Use `action == "confirm_alert"` or `requires_confirmation == "true"`. The abduction vs emergency kind is in `alert_type`.
- The same fields are in the stored notification `meta` and the Pusher payload.

## Rule going forward

`type`, `status`, `action`, `error_code`, `meta` and `data` flags are fixed English identifiers and are never translated. Only `title` and `message` are translated.
