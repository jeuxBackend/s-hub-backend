# Manager Dashboard: Blocked Students

Audience: React portal developers.

## What changed in the backend

`GET /api/v1/manager/dashboard-stats` now returns two new fields in `data`:

| Field | Type | Meaning |
|---|---|---|
| `blocked_students` | integer | Number of blocked students (`status = false`) across all the manager's schools. |
| `blocked_students_change_percent` | number | Change versus last month, in percent, one decimal. Same logic as `blocked_users_change_percent`. |

Nothing else changed. All existing fields keep their names and meaning.

The `region` query parameter still works. When it is sent, the count only includes schools in that region.

## Example

Request:

```
GET /api/v1/manager/dashboard-stats?region=Dubai
Authorization: Bearer <token>
```

Response (new fields shown, other fields unchanged):

```json
{
  "success": true,
  "message": "Manager dashboard statistics retrieved successfully.",
  "data": {
    "total_students": 40,
    "total_students_change_percent": 5.0,
    "blocked_users": 0,
    "blocked_users_change_percent": 0,
    "blocked_students": 3,
    "blocked_students_change_percent": 50.0
  }
}
```

## Required frontend changes

1. Add a "Blocked Students" card to the manager dashboard and read `data.blocked_students`.
2. Show `data.blocked_students_change_percent` as the "vs last month" indicator, the same way as the other cards.
3. Keep `blocked_users` as is. It counts blocked principals, teachers and parents, not students.

## Notes

- A negative percent is normal. For example, `-100` means students were blocked last month and have since been unblocked.
- When last month's count was 0 and the current count is above 0, the percent is `100`. When both are 0, it is `0`.
- Handle a missing field gracefully (treat as 0) in case the frontend is deployed before the backend.
