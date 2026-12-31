<?php

namespace App\Http\Controllers\Api\Pickup;

use App\Http\Controllers\Controller;
use App\Http\Resources\PickupRequestResource;
use App\Models\FamilyMember;
use App\Models\PickupRequest;
use App\Models\Student;
use App\Services\PickupRequestService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class ParentPickupRequestController extends Controller
{
    public function __construct(protected PickupRequestService $service)
    {
    }

    /** GET parent/pickup-requests/options?student_id= : what the slider needs. */
    public function options(Request $request)
    {
        try {
            $data = $request->validate(['student_id' => ['required', 'integer']]);
            $student = $this->ownStudent((int) $data['student_id']);

            $scheduled = $this->service->scheduledTime($student->institution_id);
            $max = $scheduled
                ? Carbon::createFromFormat('H:i', $scheduled)->addMinutes(PickupRequestService::MAX_EXTENSION_MINUTES)->format('H:i')
                : null;

            return $this->successResponse([
                'student_id' => $student->id,
                'date' => $this->now()->toDateString(),
                'scheduled_time' => $scheduled,
                'max_extension_minutes' => PickupRequestService::MAX_EXTENSION_MINUTES,
                'step_minutes' => PickupRequestService::STEP_MINUTES,
                'max_extended_time' => $max,
            ], 'Pickup request options retrieved successfully');
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    public function index(Request $request)
    {
        try {
            $data = $request->validate([
                'student_id' => ['nullable', 'integer'],
                'status' => ['nullable', 'in:pending,approved,declined'],
                'type' => ['nullable', 'in:extend,early'],
            ]);

            $query = PickupRequest::with(['student.classroom', 'parent', 'familyMember', 'decider'])
                ->where('parent_id', auth()->id())
                ->when($data['student_id'] ?? null, fn ($q, $v) => $q->where('student_id', $v))
                ->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
                ->when($data['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->latest('id');

            return $this->paginatedResponse(
                PickupRequestResource::collection($query->paginate(20)),
                'Pickup requests retrieved successfully'
            );
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'student_id' => ['required', 'integer'],
                'type' => ['required', 'in:extend,early'],
                'requested_time' => ['required', 'date_format:H:i'],
                'pickup_date' => ['nullable', 'date_format:Y-m-d'],
                // Only used when the school has not set its pickup time.
                'scheduled_time' => ['nullable', 'date_format:H:i'],
                'reason' => ['required_if:type,early', 'nullable', 'string', 'max:1000'],
            ]);

            $student = $this->ownStudent((int) $data['student_id']);
            $now = $this->now();
            $date = $data['pickup_date'] ?? $now->toDateString();

            if ($date < $now->toDateString() || $date > $now->copy()->addDays(7)->toDateString()) {
                throw ValidationException::withMessages(['pickup_date' => 'The pickup date must be today or within the next 7 days.']);
            }

            $scheduled = $this->service->scheduledTime($student->institution_id) ?? ($data['scheduled_time'] ?? null);
            $requested = $data['requested_time'];

            if ($data['type'] === 'extend') {
                if (! $scheduled) {
                    throw ValidationException::withMessages(['scheduled_time' => 'The school has not set a pickup time yet.']);
                }

                $minutes = $this->minutesBetween($scheduled, $requested);
                if ($minutes <= 0) {
                    throw ValidationException::withMessages(['requested_time' => 'The new pickup time must be later than the normal pickup time.']);
                }
                if ($minutes > PickupRequestService::MAX_EXTENSION_MINUTES) {
                    throw ValidationException::withMessages(['requested_time' => 'You can extend the pickup by at most ' . PickupRequestService::MAX_EXTENSION_MINUTES . ' minutes.']);
                }
            } elseif ($scheduled && $this->minutesBetween($scheduled, $requested) >= 0) {
                throw ValidationException::withMessages(['requested_time' => 'An early pickup time must be earlier than the normal pickup time.']);
            }

            if ($date === $now->toDateString() && $requested <= $now->format('H:i')) {
                throw ValidationException::withMessages(['requested_time' => 'That time has already passed.']);
            }

            $duplicate = PickupRequest::where('student_id', $student->id)
                ->where('pickup_date', $date)
                ->where('type', $data['type'])
                ->where('status', 'pending')
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['type' => 'There is already a pending request of this type for this student and date.']);
            }

            $pickup = PickupRequest::create([
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'parent_id' => auth()->id(),
                'requested_by_family_member_id' => $this->familyMemberId(),
                'type' => $data['type'],
                'pickup_date' => $date,
                'scheduled_time' => $scheduled,
                'requested_time' => $requested,
                'reason' => $data['reason'] ?? null,
                'status' => 'pending',
            ]);

            $this->service->notifyStaffOfNewRequest($pickup);

            $pickup->load(['student.classroom', 'parent', 'familyMember', 'decider']);

            return $this->successResponse(new PickupRequestResource($pickup), 'Pickup request submitted successfully', 201);
        } catch (Throwable $e) {
            return $this->exceptionResponse($e);
        }
    }

    protected function ownStudent(int $id): Student
    {
        return Student::where('id', $id)->where('guardian_id', auth()->id())->firstOrFail();
    }

    protected function now(): Carbon
    {
        return Carbon::now(auth()->user()->timezone ?: config('app.timezone', 'UTC'));
    }

    protected function minutesBetween(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 60);
    }

    /** The family member behind this login, if the token came from a family-member login. */
    protected function familyMemberId(): ?int
    {
        $name = auth()->user()->currentAccessToken()?->name;

        if (is_string($name) && str_starts_with($name, 'family_member:')) {
            return FamilyMember::where('parent_id', auth()->id())
                ->whereKey((int) substr($name, strlen('family_member:')))
                ->value('id');
        }

        return null;
    }
}
