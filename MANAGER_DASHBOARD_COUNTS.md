# Manager Dashboard: Student, Parent and Teacher Counts

Audience: React portal developers.

## What changed in the backend

`GET /api/v1/manager/dashboard-stats` now returns these new fields in `data`. Each count has a matching `<name>_change_percent` field (change versus last month, in percent, one decimal).

| Field | Type | Meaning |
|---|---|---|
| `active_students` | integer | Students with status active. |
| `blocked_students` | integer | Students who are blocked. |
| `active_parents` | integer | Active parents. |
| `blocked_parents` | integer | Blocked parents. |
| `active_teachers` | integer | Active teachers (includes school-admin users, same as `total_teachers`). |
| `blocked_teachers` | integer | Blocked teachers. |

Already returned before, unchanged: `total_students`, `total_parents`, `total_teachers` (each with `_change_percent`).

So for each of students, parents and teachers you now have total, active and blocked.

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
    "active_students": 37,
    "active_students_change_percent": 5.7,
    "blocked_students": 3,
    "blocked_students_change_percent": 50.0,
    "total_parents": 27,
    "active_parents": 26,
    "active_parents_change_percent": 4.0,
    "blocked_parents": 1,
    "blocked_parents_change_percent": 0,
    "total_teachers": 23,
    "active_teachers": 22,
    "active_teachers_change_percent": 0,
    "blocked_teachers": 1,
    "blocked_teachers_change_percent": 100.0
  }
}
```

## Required frontend changes

1. Add Active and Blocked cards for students, parents and teachers, reading the fields in the table above.
2. Show each `_change_percent` as the "vs last month" indicator, the same way as the other cards.
3. Keep `blocked_users` and `total_active_users` as they are. They count principals, teachers and parents together, not students.

## Notes

- A negative percent is normal. For example, `-100` means students were blocked last month and have since been unblocked.
- When last month's count was 0 and the current count is above 0, the percent is `100`. When both are 0, it is `0`.
- Handle a missing field gracefully (treat as 0) in case the frontend is deployed before the backend.
