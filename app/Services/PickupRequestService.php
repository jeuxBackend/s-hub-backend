<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Events\NewNotificationEvent;
use App\Models\NotificationLog;
use App\Models\PickupRequest;
use App\Models\SchoolTimetableConfig;
use App\Models\Student;
use App\Models\User;
use App\Support\Lang;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class PickupRequestService
{
    /** Furthest a parent can push the pickup past the normal time. */
    public const MAX_EXTENSION_MINUTES = 120;

    /** Slider step. */
    public const STEP_MINUTES = 15;

    public function __construct(protected FirebaseNotificationService $firebase)
    {
    }

    /** The school's normal pickup (dismissal) time, "HH:MM", or null when the school has not set one. */
    public function scheduledTime(int $institutionId): ?string
    {
        $end = SchoolTimetableConfig::where('institution_id', $institutionId)
            ->where('is_active', true)
            ->latest('id')
            ->value('school_end_time');

        return $end ? substr($end, 0, 5) : null;
    }

    /** Teachers of the student's class (in-charge + allocated class teachers) and the school's principals. */
    public function staffFor(Student $student): Collection
    {
        $classroom = $student->classroom;

        $teachers = collect();
        if ($classroom) {
            $teachers = $classroom->teachers()->get();
            if ($classroom->inCharge) {
                $teachers->push($classroom->inCharge);
            }
        }

        $principals = User::where('institution_id', $student->institution_id)
            ->where('role', UserRole::Principal->value)
            ->get();

        return $teachers->merge($principals)->unique('id')->values();
    }

    public function canDecide(User $user, PickupRequest $request): bool
    {
        if ($user->institution_id !== $request->institution_id) {
            return false;
        }

        if ($user->role === UserRole::Principal) {
            return true;
        }

        return in_array($user->role, [UserRole::Teacher, UserRole::SchoolAdmin], true)
            && $this->staffFor($request->student)->contains('id', $user->id);
    }

    public function notifyStaffOfNewRequest(PickupRequest $request): void
    {
        $request->loadMissing(['student', 'parent']);
        $student = $request->student;
        $time = substr($request->requested_time, 0, 5);

        foreach ($this->staffFor($student) as $staff) {
            $title = $request->type === 'extend'
                ? Lang::t('Pickup time extension request', [], $staff)
                : Lang::t('Early pickup request', [], $staff);

            $message = $request->type === 'extend'
                ? Lang::t(':parent asked to extend the pickup of :student until :time on :date.', ['parent' => $this->name($request->parent), 'student' => $student->full_name, 'time' => $time, 'date' => $this->date($request, $staff)], $staff)
                : Lang::t(':parent asked to pick up :student early at :time on :date.', ['parent' => $this->name($request->parent), 'student' => $student->full_name, 'time' => $time, 'date' => $this->date($request, $staff)], $staff);

            $this->send($staff, 'pickup_request_' . $request->type, $title, $message, $request);
        }
    }

    public function notifyParentOfDecision(PickupRequest $request): void
    {
        $request->loadMissing(['student', 'parent']);
        $parent = $request->parent;
        $approved = $request->status === 'approved';
        $time = substr($request->requested_time, 0, 5);

        $title = $approved
            ? Lang::t('Pickup request approved', [], $parent)
            : Lang::t('Pickup request declined', [], $parent);

        $message = $request->type === 'extend'
            ? ($approved
                ? Lang::t('Your request to extend the pickup of :student until :time on :date was approved.', ['student' => $request->student->full_name, 'time' => $time, 'date' => $this->date($request, $parent)], $parent)
                : Lang::t('Your request to extend the pickup of :student until :time on :date was declined.', ['student' => $request->student->full_name, 'time' => $time, 'date' => $this->date($request, $parent)], $parent))
            : ($approved
                ? Lang::t('Your request to pick up :student early at :time on :date was approved.', ['student' => $request->student->full_name, 'time' => $time, 'date' => $this->date($request, $parent)], $parent)
                : Lang::t('Your request to pick up :student early at :time on :date was declined.', ['student' => $request->student->full_name, 'time' => $time, 'date' => $this->date($request, $parent)], $parent));

        $this->send($parent, 'pickup_request_' . $request->status, $title, $message, $request);
    }

    protected function send(User $recipient, string $type, string $title, string $message, PickupRequest $request): void
    {
        $notification = NotificationLog::create([
            'user_id' => $recipient->id,
            'student_id' => $request->student_id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'meta' => [
                'pickup_request_id' => $request->id,
                'request_type' => $request->type,
                'status' => $request->status,
                'student_id' => $request->student_id,
                'requested_time' => substr($request->requested_time, 0, 5),
                'pickup_date' => $request->pickup_date->toDateString(),
            ],
        ]);

        try {
            event(new NewNotificationEvent($notification));
        } catch (Throwable $e) {
            Log::warning('Pickup request broadcast failed', ['error' => $e->getMessage()]);
        }

        if (! $recipient->notifications_enabled || ! $recipient->fcm_token) {
            return;
        }

        try {
            $this->firebase->sendToToken($recipient->fcm_token, $title, $message, [
                'type' => $type,
                'pickup_request_id' => (string) $request->id,
                'student_id' => (string) $request->student_id,
                'request_type' => $request->type,
                'status' => $request->status,
                'pickup_date' => $request->pickup_date->toDateString(),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to send pickup request push notification', [
                'pickup_request_id' => $request->id,
                'user_id' => $recipient->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Pickup date written in the recipient's language, e.g. "31 Dec 2026". */
    protected function date(PickupRequest $request, User $recipient): string
    {
        return $request->pickup_date->copy()->locale(\App\Support\Locale::forAccount($recipient))->translatedFormat('j M Y');
    }

    protected function name(?User $user): string
    {
        return $user ? trim("{$user->first_name} {$user->last_name} {$user->sur_name}") : '';
    }
}
