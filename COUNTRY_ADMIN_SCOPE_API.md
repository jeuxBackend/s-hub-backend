# Country Admin Scope, Managers Created by Sub-Admins & Free-Text Examination System

**Audience:** Frontend team (Admin panel, Manager panel).
**Date:** 2026-12-09

## 1. Country Admin: what the API now enforces

A **Country Admin** is a sub-admin (`role: sub_admin`) that has a `country` (2-letter code, e.g. `GM`). Only the platform admin can set it. Sub-sub-admins created by a country admin get exactly the same limits.

A country admin only sees and acts on **schools registered in their country**, and on the people and data that belong to those schools. Anything outside the country returns `404` (not found) or `403` (not allowed).

### What is limited

| Area | Behaviour for a country admin |
| ---- | ----------------------------- |
| Schools, teachers, students, student search, school names | Only the country's data. A school outside the country: `404` on view, edit, approve, delete, classrooms. |
| Dashboard numbers, class toppers, academic analytics | Count only the country's data. |
| Managers list | Counts such as `total_schools`, `total_student`, `total_teachers`, `total_school_sub_admin` only include schools in the country. |
| Class names (`POST /classnames`) | A school outside the country: `403`. |
| School alerts (trigger / resolve) | A school outside the country: `403` "This institution does not belong to your schools." |
| Manager invoices | Visible only if the invoice is for a school in the country, or for a manager whose schools are **all** in the country. Opening, editing, confirming or deleting an out-of-scope invoice: `404`. Creating one for an out-of-scope manager or school: `403`. |

### Creating or editing a school (`POST /admin/schools`, `PUT /admin/schools/{id}`)

- A country admin's schools are always saved with **their** country. Hide the country picker (or show it read-only) for them. If `country` is sent and differs: `403` "You can only manage schools in your own country."
- Moving a school to another country: `403` (same message).
- When the **platform admin** assigns a school to a sub-admin (`subadmin_id`), the school must be in the sub-admin's country: `422` "The school must be in the sub-admin's country."

### Creating or editing a sub-admin (platform admin only)

- A sub-admin needs a **country or at least one assigned school**. Neither: `422` on `country` ("A sub-admin needs a country or at least one assigned school."). This also applies when an update would clear both.
- If the sub-admin has a country, every assigned school (`school_ids`) must be in that country: `422` on `school_ids`. Filter the school picker by the chosen country.
- The country always applies. Assigned schools can only **narrow** it, never add schools from another country.
- **Existing sub-admins with no country and no assigned schools now see nothing** (they used to see every school). Give them a country or schools.
- The messages above are validation errors: they arrive in `errors` and are not translated.

## 2. Managers created by a sub-admin now show up

Before, a sub-admin saw a manager only after that manager owned a school in their scope, so a brand-new manager (with no school yet) was invisible in the list, in the dashboard "total managers" card and on the detail page.

Now a sub-admin sees managers that:

1. own a school in their scope, **or**
2. are registered in the sub-admin's country, **or**
3. were **created by them** (a manager created by a sub-sub-admin counts for their sub-admin too).

- `POST /admin/managers` by a country admin: the manager gets the sub-admin's country automatically; sending another country returns `403` "You can only manage managers in your own country." (Hide or lock the country field.)
- `GET`, `PUT`, `DELETE /admin/managers/{id}` and `GET /admin/managers/{id}/schools` on a manager outside the scope: `404`. (Update and delete used to have no scope check.)
- The new manager appears in the list and the dashboard card **immediately**.
- Managers a sub-admin created **before** this change have no recorded creator, so they stay hidden until they meet rule 1 or 2 above (or the team links them manually).

## 3. Examination system accepts any text

`examination_system` on school create and edit is **free text, up to 255 characters**. It does not have to be one of the dropdown options, so the form can let the user pick an option **or type their own value**, and send it as a string.

| Endpoint | Field |
| -------- | ----- |
| `POST` / `PUT /manager/schools`, `POST` / `PUT /admin/schools`, principal institution update | `examination_system` (string, max 255) |
| `POST /signup` | `examination_system` (string, max **100**) |

Show a character counter or limit (255) in the input; a longer value returns `422`.

## 4. Frontend checklist

- [ ] School form: for a country admin, hide or lock the country (always their own).
- [ ] Sub-admin form (platform admin): require a country or at least one school; filter the school picker by the selected country.
- [ ] Manager form: for a country admin, hide or lock the country.
- [ ] Handle `403` and `404` on out-of-scope schools, managers and invoices (show "not available", not a crash).
- [ ] Examination system: dropdown plus a "type your own" option, max 255 characters.
- [ ] Dashboard and managers list: use the numbers as returned (they are already limited to the admin's scope).

## 5. Backend notes (deployment)

- Run `php artisan migrate` (adds `admins.created_by`).
- Clear caches and restart PHP-FPM.
- Check existing sub-admins with no country and no schools (they now see nothing):
  `SELECT id, email FROM admins WHERE role='sub_admin' AND (country IS NULL OR country='') AND id NOT IN (SELECT subadmin_id FROM institutions WHERE subadmin_id IS NOT NULL);`
