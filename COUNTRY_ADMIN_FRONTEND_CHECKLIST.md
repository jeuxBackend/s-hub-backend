# Country Admin Changes: Backend Changes and Required Frontend Work

**Audience:** Frontend team (React admin panel).
**Date:** 2026-12-14

**Terms:** Super Admin = `role: admin`. Country Admin = `role: sub_admin` with a `country`. Country Admin staff = `role: sub_sub_admin`.

---

## Part 1: What changed in the backend

1. **Country scope.** A Country Admin and their staff only see and manage data of their own country: managers, schools, invoices, alerts and dashboard counts. Records outside the country return `404`. Creating a school or manager in another country returns `403`.
2. **Managers created by a Country Admin or their staff** are linked to that Country Admin. They appear in that Country Admin's manager list and dashboard, not under the Super Admin. The Super Admin still sees all managers.
3. **Manager approval.**
   - A manager created by Country Admin staff (`sub_sub_admin`) is saved with `status: "pending"` and cannot log in until approved.
   - A manager created by the Country Admin or Super Admin is `active` at once.
   - Only the Super Admin and the Country Admin can approve or reject. Staff get `403`.
4. **School approval.** Only the Super Admin and the Country Admin can approve or reject schools. Staff get `403`.
5. **Super Admin notifications.** The Super Admin now receives only `school_request`, `invoice_generated` (new) and `manager_payment_submitted`. They no longer receive `general_report` or `school_alert`. Country Admins receive those.
6. **New notification types:** `manager_pending_approval` (to the Country Admin) and `manager_approved` (to the manager).
7. **Sub-admin creation rules.** A sub-admin needs a `country`, or at least one assigned school. Assigned schools must be in that country. If `permissions` is empty and a country is set, all permissions are given.
8. **Suspending a Country Admin** logs out the Country Admin and their staff on their next request (`403`).

---

## Part 2: What the frontend must change

### 1. Manager `pending` status
- Manager `status` is now `active`, `inactive` or `pending`.
- Show a "Pending" badge in the manager list and detail pages.
- Add "Pending" to the status filter: `GET /api/v1/admin/managers?status=pending`.
- Do not show the Active/Inactive toggle for a pending manager. A status change through `PUT /admin/managers/{id}` returns `403` "This manager is waiting for approval. Approve or reject it first."

### 2. Approve / Reject manager buttons
| Method | Endpoint | Result |
| ------ | -------- | ------ |
| `PATCH` | `/admin/managers/{id}/approve` | status becomes `active`, manager is notified |
| `PATCH` | `/admin/managers/{id}/reject` | status becomes `inactive` |

- Show the buttons only when `manager.status === "pending"` and the logged-in `role` is `admin` or `sub_admin`.
- Hide them for `sub_sub_admin` and `sub_manager`.
- `422` "This manager is not waiting for approval." means it was already handled: refresh the list.

### 3. School approve / reject buttons
- Endpoints: `PATCH /admin/schools/{id}/approve` and `/reject`.
- Show them only for `role` `admin` or `sub_admin`. Hide them for `sub_sub_admin`.

### 4. New notification types
| `type` | Shown to | Click opens |
| ------ | -------- | ----------- |
| `manager_pending_approval` | Country Admin | the manager (`meta.manager_id`) |
| `manager_approved` | the manager | their account |
| `invoice_generated` | Super Admin | the invoice (`meta.invoice_id`) |

### 5. Login message
A pending manager gets `403` "Your account is awaiting approval." on login. Show the server `message`.

### 6. Sub-admin create / edit form
- Send a `country`, or at least one `school_ids` entry. Otherwise the API returns `422`.
- Assigned schools must belong to the chosen country, or the API returns `422`.

---

## No frontend change needed
- Dashboard, manager list, school list and invoice list keep the same response shape. They are filtered by country automatically.
- Mobile apps are not affected.
