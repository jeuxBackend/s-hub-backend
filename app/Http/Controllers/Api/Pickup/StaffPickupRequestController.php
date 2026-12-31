<?php

namespace App\Http\Controllers\Api\Pickup;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\PickupRequestResource;
use App\Models\PickupRequest;
use App\Services\PickupRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class StaffPickupRequestController extends Controller
{
    private const WITH = ['student.classroom', 'parent', 'familyMember', 'decider'];

    public function __construct(protected PickupRequestService $service)
    {
    }

    public function index(Request $request)
    {
        try {
            $data = $request->validate([
                'status' => ['nullable', 'in:pending,approved,declined'],
                'type' => ['nullable', 'in:extend,early'],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'student_id' => ['nullable', 'integer'],
            ]);

            $query = $this->scopedQuery()
                ->with(self::WITH)
                ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
                ->when($data['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->when($data['date'] ?? null, fn ($q, $v) => $q->where('pickup_date', $v))
                ->when($data['student_id'] ?? null, fn ($q, $v) => $q->where('student_id', $v))
                ->latest('id');

            return $this->paginatedResponse(
                PickupRequestResource::collection($query->paginate(20)),
                'Pickup requests retrieved successfully'
            );
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    public function show(int $id)
    {
        try {
            $pickup = $this->scopedQuery()->with(self::WITH)->findOrFail($id);

            return $this->successResponse(new PickupRequestResource($pickup), 'Pickup request retrieved successfully');
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    public function approve(Request $request, int $id)
    {
        return $this->decide($request, $id, 'approved');
    }

    public function decline(Request $request, int $id)
    {
        return $this->decide($request, $id, 'declined');
    }

    /** The first decision (teacher or principal) settles the request. */
    protected function decide(Request $request, int $id, string $status)
    {
        try {
            $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
            $user = auth()->user();

            $pickup = DB::transaction(function () use ($id, $status, $data, $user) {
                $pickup = PickupRequest::with('student.classroom')->lockForUpdate()->findOrFail($id);

                if (! $this->service->canDecide($user, $pickup)) {
                    abort(403, 'You cannot decide this request.');
                }

                if ($pickup->status !== 'pending') {
                    abort(409, 'This request has already been ' . $pickup->status . '.');
                }

                $pickup->update([
                    'status' => $status,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'decision_note' => $data['note'] ?? null,
                ]);

                return $pickup;
            });

            $this->service->notifyParentOfDecision($pickup);

            return $this->successResponse(
                new PickupRequestResource($pickup->load(self::WITH)),
                $status === 'approved' ? 'Pickup request approved' : 'Pickup request declined'
            );
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    /** Principal sees the whole school; a teacher sees the requests of their own classes. */
    protected function scopedQuery()
    {
        $user = auth()->user();
        $query = PickupRequest::where('institution_id', $user->institution_id);

        if ($user->role !== UserRole::Principal) {
            $query->whereHas('student.classroom', function ($classroom) use ($user) {
                $classroom->where('in_charge_id', $user->id)
                    ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
            });
        }

        return $query;
    }
}
