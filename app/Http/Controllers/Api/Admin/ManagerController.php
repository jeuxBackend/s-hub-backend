<?php

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Admin\GetManagerAction;
use App\Actions\Admin\CreateManagerAction;
use App\Actions\Admin\UpdateManagerAction;
use App\Actions\Admin\DeleteManagerAction;
use App\Actions\Dashboard\GetManagerSchoolsAction;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ManagerController extends Controller
{
    public function __construct(
        protected GetManagerAction $getManagerAction,
        protected CreateManagerAction $createManagerAction,
        protected UpdateManagerAction $updateManagerAction,
        protected DeleteManagerAction $deleteManagerAction,
        protected GetManagerSchoolsAction $getManagerSchoolsAction
    ) {}

    public function index(Request $request)
    {
        $data = $request->all();
        $data['institution_ids'] = auth()->user()->assignedInstitutionIds();

        $managers = $this->getManagerAction->handle($data);
        return $this->paginatedResponse(
            \Illuminate\Http\Resources\Json\JsonResource::collection($managers),
            'Admin managers list'
        );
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
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,inactive',
            'country' => 'nullable|string|size:2|alpha',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $actor = auth()->user();
        if (in_array($actor->role, [\App\Enums\AdminRole::SubAdmin, \App\Enums\AdminRole::SubSubAdmin], true)) {
            // Remember who created it so they can see and manage it, and keep it in their country.
            $owner = $actor->scopeAdmin();
            $data['created_by'] = $owner->id;

            // Only the country admin (or the super admin) can approve a manager: one added by a
            // sub-sub-admin waits as "pending" and cannot sign in until it is approved.
            if ($actor->role === \App\Enums\AdminRole::SubSubAdmin) {
                $data['status'] = 'pending';
            }

            $own = strtoupper(trim((string) $owner->country));
            if ($own !== '') {
                if (!empty($data['country']) && strtoupper($data['country']) !== $own) {
                    return $this->errorResponse('You can only manage managers in your own country.', 403);
                }
                $data['country'] = $own;
            }
        }

        $manager = $this->createManagerAction->handle($data);
        \App\Actions\Admin\Dashboard\AdminDashboardAction::refresh();

        if (($data['status'] ?? null) === 'pending') {
            app(\App\Services\AdminNotificationService::class)->managerAwaitingApproval($manager, $actor->scopeAdmin());
        }

        return $this->successResponse($manager, 'Manager created successfully', 201);
    }

    public function show($id)
    {
        $manager = Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id);
        $this->assertInScope($manager);
        return $this->successResponse($manager, 'Manager retrieved successfully');
    }

    public function update(Request $request, $id)
    {
        // Uniqueness is only checked when the email is actually being changed, so saving a
        // manager with their current email never fails (even if a user shares that email).
        $current = Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id);
        $this->assertInScope($current);

        $emailRules = ['sometimes', 'email'];

        if (strcasecmp((string) $request->input('email'), (string) $current->email) !== 0) {
            $emailRules[] = Rule::unique('admins', 'email')->ignore($id);
            $emailRules[] = Rule::unique('users', 'email');
        }

        $data = $request->validate([
            'first_name' => 'sometimes|string|max:255',
            'sure_name' => 'sometimes|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => $emailRules,
            'phone_number' => 'sometimes|string|unique:admins,phone_number,' . $id,
            'state' => 'sometimes|nullable|string|max:100',
            'province' => 'sometimes|nullable|string|max:100',
            'city' => 'sometimes|nullable|string|max:100',
            'password' => 'nullable|string|min:8',
            'emergency_contact_name' => 'sometimes|nullable|string|max:255',
            'emergency_contact_phone' => 'sometimes|nullable|string|max:255',
            'status' => 'sometimes|in:active,inactive',
            'country' => 'sometimes|nullable|string|size:2|alpha',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $actor = auth()->user();
        if (in_array($actor->role, [\App\Enums\AdminRole::SubAdmin, \App\Enums\AdminRole::SubSubAdmin], true)) {
            $own = strtoupper(trim((string) $actor->scopeAdmin()->country));
            if ($own !== '' && !empty($data['country']) && strtoupper($data['country']) !== $own) {
                return $this->errorResponse('You can only manage managers in your own country.', 403);
            }
        }

        // A pending manager can only be activated through approve (country admin / super admin).
        if ($current->status === 'pending' && array_key_exists('status', $data)) {
            return $this->errorResponse('This manager is waiting for approval. Approve or reject it first.', 403);
        }

        $manager = $this->updateManagerAction->handle($data, $id);
        \App\Actions\Admin\Dashboard\AdminDashboardAction::refresh();

        return $this->successResponse($manager, 'Manager updated successfully');
    }

    public function destroy($id)
    {
        $this->assertInScope(Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id));

        $this->deleteManagerAction->handle($id);
        \App\Actions\Admin\Dashboard\AdminDashboardAction::refresh();

        return $this->successResponse(null, 'Manager deleted successfully');
    }

    public function getManagerSchools($id)
    {
        $manager = Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id);
        $this->assertInScope($manager);

        $ids = auth()->user()->assignedInstitutionIds();
        $schools = $this->getManagerSchoolsAction->handle($id, $ids);
        return $this->successResponse($schools, 'Manager schools list');
    }

    /**
     * Abort with 404 if this manager owns none of the sub-admin's assigned
     * schools (no-op for admin, manager, or an unrestricted sub-admin).
     */
    private function assertInScope(Admin $manager): void
    {
        if (auth()->user()->assignedInstitutionIds() === null) {
            return;
        }

        if (!Admin::whereKey($manager->id)->managersVisibleTo(auth()->user())->exists()) {
            abort(404);
        }
    }

    /**
     * Approve a manager that is waiting for approval. Country admin or super admin only
     * (sub-sub-admins cannot approve; see routes).
     */
    public function approve($id)
    {
        $manager = Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id);
        $this->assertInScope($manager);

        if ($manager->status !== 'pending') {
            return $this->errorResponse('This manager is not waiting for approval.', 422);
        }

        $manager->update(['status' => 'active']);
        \App\Actions\Admin\Dashboard\AdminDashboardAction::refresh();
        app(\App\Services\AdminNotificationService::class)->managerApproved($manager);

        return $this->successResponse($manager->fresh(), 'Manager approved successfully');
    }

    public function reject($id)
    {
        $manager = Admin::where('role', \App\Enums\AdminRole::Manager)->findOrFail($id);
        $this->assertInScope($manager);

        if ($manager->status !== 'pending') {
            return $this->errorResponse('This manager is not waiting for approval.', 422);
        }

        $manager->update(['status' => 'inactive']);
        \App\Actions\Admin\Dashboard\AdminDashboardAction::refresh();

        return $this->successResponse($manager->fresh(), 'Manager rejected successfully');
    }
}
