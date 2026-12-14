<?php

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Admin\GetSubAdminAction;
use App\Actions\Admin\CreateSubAdminAction;
use App\Actions\Admin\UpdateSubAdminAction;
use App\Actions\Admin\DeleteSubAdminAction;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Enums\AdminRole;
use App\Enums\SubAdminPermission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubAdminController extends Controller
{
    public function __construct(
        protected GetSubAdminAction $getSubAdminAction,
        protected CreateSubAdminAction $createSubAdminAction,
        protected UpdateSubAdminAction $updateSubAdminAction,
        protected DeleteSubAdminAction $deleteSubAdminAction
    ) {}

    public function index(Request $request)
    {
        $subAdmins = $this->getSubAdminAction->handle($request->all());
        return $this->successResponse($subAdmins, 'Admin sub-admins list retrieved successfully');
    }

    /**
     * Available sub-admin permission values, for populating the
     * permissions field when creating/editing a sub-admin.
     */
    public function permissions()
    {
        return $this->successResponse(SubAdminPermission::options(), 'Sub-admin permissions retrieved successfully');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:255',
            'sure_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => ['required', 'email', Rule::unique('admins', 'email'), Rule::unique('users', 'email')],
            'phone_number' => 'required|string|unique:admins,phone_number',
            'state' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'password' => 'required|string|min:8',
            'region' => 'nullable|array',
            'region.*' => 'string|max:255',
            'country' => 'nullable|string|size:2|alpha',
            'profile_image' => 'nullable|image|max:2048',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
            'school_ids' => 'nullable|array',
            'school_ids.*' => 'exists:institutions,id',
            'status' => 'nullable|in:active,inactive',
        ]);

        // Only an Admin (not another sub-admin) may set a sub-admin's country.
        if (auth()->user()->role !== AdminRole::Admin) {
            unset($data['country']);
        }

        // A country admin runs their country on their own: with no permissions given they get all of them.
        if ((!array_key_exists('permissions', $data) || $data['permissions'] === null) && trim((string) ($data['country'] ?? '')) !== '') {
            $data['permissions'] = \App\Enums\SubAdminPermission::values();
        }

        $this->assertValidScope($data['country'] ?? null, $data['school_ids'] ?? []);

        $subAdmin = $this->createSubAdminAction->handle($data);
        return $this->successResponse($subAdmin, 'Sub admin created successfully', 201);
    }

    public function show($id)
    {
        $subAdmin = Admin::where('role', AdminRole::SubAdmin)
            ->with('assignedSchools:id,name,subadmin_id')
            ->findOrFail($id);
        return $this->successResponse($subAdmin, 'Sub admin retrieved successfully');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'first_name' => 'sometimes|string|max:255',
            'sure_name' => 'sometimes|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => ['sometimes', 'email', Rule::unique('admins', 'email')->ignore($id), Rule::unique('users', 'email')],
            'phone_number' => 'sometimes|string|unique:admins,phone_number,' . $id,
            'state' => 'sometimes|nullable|string|max:100',
            'province' => 'sometimes|nullable|string|max:100',
            'city' => 'sometimes|nullable|string|max:100',
            'password' => 'nullable|string|min:8',
            'region' => 'nullable|array',
            'region.*' => 'string|max:255',
            'country' => 'sometimes|nullable|string|size:2|alpha',
            'profile_image' => 'nullable|image|max:2048',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
            'school_ids' => 'nullable|array',
            'school_ids.*' => 'exists:institutions,id',
            'status' => 'sometimes|in:active,inactive',
        ]);

        // Only an Admin (not another sub-admin) may change a sub-admin's country.
        if (auth()->user()->role !== AdminRole::Admin) {
            unset($data['country']);
        }

        $current = Admin::where('role', AdminRole::SubAdmin)->findOrFail($id);
        $this->assertValidScope(
            array_key_exists('country', $data) ? $data['country'] : $current->country,
            array_key_exists('school_ids', $data) ? ($data['school_ids'] ?? []) : $current->assignedSchools()->pluck('id')->all()
        );

        $subAdmin = $this->updateSubAdminAction->handle($data, $id);
        return $this->successResponse($subAdmin, 'Sub admin updated successfully');
    }

    public function destroy($id)
    {
        $this->deleteSubAdminAction->handle($id);
        return $this->successResponse(null, 'Sub admin deleted successfully');
    }

    /**
     * A sub-admin must be limited to something (a country and/or assigned schools),
     * and assigned schools must be in the sub-admin's country when it has one.
     */
    private function assertValidScope(?string $country, array $schoolIds): void
    {
        $country = strtoupper(trim((string) $country));

        if ($country === '' && empty($schoolIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'country' => ['A sub-admin needs a country or at least one assigned school.'],
            ]);
        }

        if ($country !== '' && !empty($schoolIds)) {
            $outside = \App\Models\Institution::whereIn('id', $schoolIds)
                ->whereRaw('LOWER(TRIM(COALESCE(country, \'\'))) != ?', [strtolower($country)])
                ->exists();

            if ($outside) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'school_ids' => ["Schools outside the sub-admin's country cannot be assigned."],
                ]);
            }
        }
    }
}
