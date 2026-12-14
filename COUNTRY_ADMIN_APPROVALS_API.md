# Country Admin Approvals, Pending Managers & Super Admin Notifications

**Audience:** Frontend team (Admin panel).
**Date:** 2026-12-14
Builds on COUNTRY_ADMIN_SCOPE_API.md. Terms: **Super Admin** = platform admin (`role: admin`), **Country Admin** = sub-admin with a country (`role: sub_admin`), **sub-admin staff** = the Country Admin's sub-sub-admins (`role: sub_sub_admin`).

## 1. Who approves what

| Action | Super Admin | Country Admin | Sub-sub-admin |
| ------ | :---------: | :-----------: | :-----------: |
| Approve / reject a school (`PATCH /admin/schools/{id}/approve`, `/reject`) | yes | yes (own country, needs `School_Requests`) | **no (403)** |
| Approve / reject a manager (`PATCH /admin/managers/{id}/approve`, `/reject`) | yes | yes (own country, needs `Managers`) | **no (403)** |
| Create a manager | yes | yes (active at once) | yes (**pending**, see 2) |
| Suspend or deactivate a Country Admin | yes | no | no |

Sub-sub-admins can still view school requests with the `School_Requests` permission; they just cannot approve or reject.

## 2. Managers created by sub-sub-admins wait for approval

- `POST /admin/managers` by a **sub-sub-admin**: the manager is saved with **`status: "pending"`** (any `status` sent is ignored) and `created_by` = their Country Admin. By a Country Admin or Super Admin the manager is `active` at once.
- A **pending manager cannot sign in**: login returns `403` "Your account is awaiting approval."
- Manager `status` values are now `active`, `inactive` and `pending`.
- List them: `GET /admin/managers?status=pending` (also `active` / `inactive`).
- A pending manager's `status` cannot be changed through `PUT /admin/managers/{id}` (`403` "This manager is waiting for approval. Approve or reject it first."). Use the two endpoints below.

| Method | Endpoint | Result |
| ------ | -------- | ------ |
| `PATCH` | `/admin/managers/{id}/approve` | `status` becomes `active`; the manager is notified and can sign in. |
| `PATCH` | `/admin/managers/{id}/reject` | `status` becomes `inactive`. |

- Both return `422` "This manager is not waiting for approval." when the manager is not pending, and `404` when the manager is outside the caller's scope. Sub-sub-admins get `403`.
- Show **Approve / Reject** buttons only for `role == "admin"` or `"sub_admin"`, and only for managers with `status == "pending"`.

## 3. Managers are shown under their Country Admin

- Every manager created by a Country Admin or their sub-sub-admins is stored with that Country Admin as its owner and appears in **that** Country Admin's managers list and dashboard, with the Country Admin's country applied automatically.
- The Super Admin still sees **all** managers (oversight).
- A Country Admin also sees managers that own a school in their country or are registered in their country.

## 4. Super Admin notifications (changed)

The Super Admin is now told only about:

| `type` | When |
| ------ | ---- |
| `school_request` | A school is registered (waiting for approval) |
| `invoice_generated` | **New.** Someone other than the Super Admin (e.g. a Country Admin) generated a manager invoice |
| `manager_payment_submitted` | A manager submitted payment for an invoice |

The Super Admin **no longer** receives `general_report` or `school_alert` notifications. Country Admins (and their staff, within scope) still do.

New notification types for the other admin accounts:

| `type` | Sent to | When |
| ------ | ------- | ---- |
| `manager_pending_approval` | The Country Admin | A sub-sub-admin added a manager that needs approval |
| `manager_approved` | The manager | Their account was approved |

(`meta` carries `manager_id`, or `invoice_id` / `invoice_number` / `manager_id` for `invoice_generated`.) Notification text is translated; branch on `type`.

## 5. Super Admin control over Country Admins

- Use `PUT /admin/sub-admins/{id}` with `status: "inactive"` to suspend or deactivate a Country Admin, and `"active"` to reactivate (also create, edit, delete as before).
- A suspended Country Admin is locked out **immediately** (every request returns `403`, existing sessions end). Their sub-sub-admins stop working at once too.
- A new Country Admin created **with a country and no `permissions`** gets **all** permissions automatically, so they can run their country without further setup. Send an explicit `permissions` array to limit them.

## 6. Frontend checklist

- [ ] Managers list: add a `pending` filter/badge; show Approve / Reject for pending managers to Super Admin and Country Admin only.
- [ ] Hide Approve / Reject for sub-sub-admins; hide school approve / reject for sub-sub-admins.
- [ ] Manager form: country is fixed to the creator's country for a Country Admin and their staff.
- [ ] Handle `403` on login for pending managers ("awaiting approval").
- [ ] Notification bell: handle the new types above; Super Admin only gets the three listed.
- [ ] Sub-admin form (Super Admin): "Suspend / Reactivate" action using `status`.

## 7. Backend notes (deployment)

- Run `php artisan migrate` (adds the `pending` value to `admins.status`).
- Clear caches and restart PHP-FPM.
- Behaviour change: sub-sub-admins can no longer approve or reject schools (they could before if they held `School_Requests`).
