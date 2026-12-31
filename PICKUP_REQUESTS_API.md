# Pickup Requests (Extend Pickup Time / Early Pickup)

Audience: Flutter mobile team (parents) and React portal team (teachers, principals).

Base URL: `/api/v1`. All endpoints need `Authorization: Bearer <token>`.

## How it works

1. A parent (or a family member logged in as the parent) asks to **extend** the pickup time or to pick the child up **early**.
2. The student's teachers (class in-charge and class teachers) and the school's principals get an in-app notification and a push notification.
3. The **first** decision settles the request. Either a teacher or the principal can approve or decline. Once decided, nobody else can change it (the API returns `409`).
4. The parent gets a notification with the decision.
5. Every request stores the exact time it was submitted (`submitted_at`) and the exact time it was decided (`decided_at`).

Rules (set on the backend):
- The "normal pickup time" is the school's end time from its active timetable configuration (`scheduled_time`).
- An extension must be later than the normal pickup time and at most **120 minutes** later. Slider step: **15 minutes**.
- An early pickup must be earlier than the normal pickup time, and needs a **reason**.
- The date defaults to today. It can be up to 7 days ahead.
- Only one pending request per student, date and type.
- A decline note is optional.

---

## Parent app (Flutter)

### 1. Slider options
`GET /parent/pickup-requests/options?student_id=12`

```json
{ "success": true, "data": {
  "student_id": 12,
  "date": "2026-12-31",
  "scheduled_time": "16:15",
  "max_extension_minutes": 120,
  "step_minutes": 15,
  "max_extended_time": "18:15"
}}
```

Build the slider from `scheduled_time` up to `max_extended_time`, in `step_minutes` steps. `scheduled_time` is `null` when the school has not set a pickup time. In that case extension requests are rejected with `422`.

### 2. Submit a request
`POST /parent/pickup-requests`

| Field | Required | Notes |
|---|---|---|
| `student_id` | yes | Must be the parent's own child. |
| `type` | yes | `extend` or `early` |
| `requested_time` | yes | `HH:MM` (24 hour) |
| `pickup_date` | no | `YYYY-MM-DD`, default today, max 7 days ahead |
| `reason` | yes for `early` | Max 1000 characters. Optional for `extend`. |
| `scheduled_time` | no | Only used when the school has no pickup time set. |

Success: `201` with the request object (below).

Common `422` messages (in `errors`): pending request already exists, new time not later than the normal time, extension longer than 120 minutes, early time not earlier than the normal time, time already passed, reason missing.

### 3. History
`GET /parent/pickup-requests?student_id=&status=&type=` (paginated, newest first)

`status`: `pending`, `approved`, `declined`. `type`: `extend`, `early`.

### Family members
A family member who logged in as the parent uses the same endpoints. The request records who made it in `requested_by` (`type: "family_member"` plus the family member's details).

---

## Teacher / Principal portal (React)

Roles allowed: `principal`, `teacher`, `school-admin`. A principal sees every request in the school. A teacher or school-admin sees only the requests of students in their own classes.

### List
`GET /pickup-requests?status=pending&type=&date=&student_id=` (paginated)

### Details
`GET /pickup-requests/{id}`

### Decide
`PATCH /pickup-requests/{id}/approve`
`PATCH /pickup-requests/{id}/decline`

Body (optional): `{ "note": "Exam that day" }`

Errors: `403` not allowed to decide this request, `409` already decided (show "Already approved/declined by ..." and refresh the list), `404` not found or not in your classes.

---

## Request object

```json
{
  "id": 3,
  "type": "extend",
  "status": "pending",
  "student": { "id": 12, "full_name": "Ali Khan", "classroom_id": 4, "classroom": "Class 5" },
  "parent": { "id": 41, "full_name": "Naveed Khan" },
  "requested_by": { "type": "parent", "family_member": null },
  "pickup_date": "2026-12-31",
  "scheduled_time": "16:15",
  "requested_time": "17:15",
  "extension_minutes": 60,
  "reason": null,
  "submitted_at": "2026-12-31T09:08:18+00:00",
  "decided_by": null,
  "decided_at": null,
  "decision_note": null
}
```

- `extension_minutes` is only set for `extend`.
- `submitted_at` and `decided_at` are ISO 8601 in UTC. Convert to the user's timezone for display.
- `decided_by` is `{id, full_name, role}` once decided.
- `reason` and `decision_note` follow the usual translation rules (returned in the viewer's language; add `?original=1` for the original text).

## Notifications

Types you will see in the notification list and in the push `data.type`:

| Type | Sent to | When |
|---|---|---|
| `pickup_request_extend` | teachers, principals | new extension request |
| `pickup_request_early` | teachers, principals | new early pickup request |
| `pickup_request_approved` | parent | request approved |
| `pickup_request_declined` | parent | request declined |

Every notification message includes the pickup date, written in the reader's language (for example "... early at 16:00 on 31 Dec 2026."). Push `data` contains `pickup_request_id`, `student_id`, `request_type`, `status` and `pickup_date` (`YYYY-MM-DD`). Use `pickup_request_id` to open the request. The in-app notification `meta` has the same values.

## Frontend work needed

**Flutter:** the clock slider (from the options endpoint), the early pickup form (time and reason), the request history with status, and handling of the new notification types.

**React:** a pickup requests list for teachers and the principal (filter by status), approve and decline buttons with an optional note, handling `409`, and the new notification types.
