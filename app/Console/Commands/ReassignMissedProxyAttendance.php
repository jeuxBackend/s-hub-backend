<?php

namespace App\Console\Commands;

use App\Actions\Teacher\FindFreeTeachersAction;
use App\Models\NotificationLog;
use App\Models\Subject;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\FirebaseNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ReassignMissedProxyAttendance extends Command
{
    protected $signature = 'attendance:reassign-missed-proxy';

    protected $description = 'Reassign proxy classes when the current proxy teacher does not mark attendance in time.';

    private const RESPONSE_GRACE_MINUTES = 5; // Changed from 3 to 5 minutes

    private const MINUTES_REQUIRED_FOR_NEW_PROXY = 15;

    public function handle(
        FindFreeTeachersAction $findFreeTeachersAction,
        FirebaseNotificationService $firebaseNotificationService
    ): int {
        // $now will be set per subject after we know the appropriate timezone

        \Log::info('Cron checking for missed proxy attendance at ' . Carbon::now()->format('Y-m-d H:i:s'));

        $subjects = Subject::where('is_proxy', true)
            ->whereNotNull('proxy_teacher_id')
            ->whereNotNull('proxy_start_time')
            ->whereNotNull('proxy_end_time')
            ->with(['classroom', 'institution.principal'])
            ->get();

        $processed = 0;
        $reassigned = 0;
        $cleared = 0;
        $escalated = 0;
        $skipped = 0;

        foreach ($subjects as $subject) {
            $processed++;

            if (!$subject->institution) {
                \Log::debug("Proxy subject {$subject->id} missing institution, skipping");
                $skipped++;
                continue;
            }

            $assignmentNotification = NotificationLog::query()
                ->where('type', 'proxy_class_assignment')
                ->whereJsonContains('meta->subject_id', (string) $subject->id)
                ->whereJsonContains('meta->proxy_teacher_id', (string) $subject->proxy_teacher_id)
                ->latest()
                ->first();
            $timetableEntryId = $assignmentNotification?->meta['timetable_entry_id'] ?? null;
            $timetableEntry = $timetableEntryId
                ? TimetableEntry::query()
                    ->where('institution_id', $subject->institution_id)
                    ->where('subject_id', $subject->id)
                    ->find($timetableEntryId)
                : null;
            $originalTeacherId = (int) ($assignmentNotification?->meta['original_teacher_id'] ?? $timetableEntry?->teacher_id ?? 0);
            $originalTeacher = $originalTeacherId ? User::find($originalTeacherId) : null;

            if (!$originalTeacher) {
                \Log::debug("Proxy subject {$subject->id} missing original teacher assignment, skipping");
                $skipped++;
                continue;
            }

            // Resolve the timezone for this subject (teacher > proxy teacher > app default)
            $teacherTimezone = $originalTeacher->timezone
                ?? ($subject->proxy_teacher_id ? User::find($subject->proxy_teacher_id)->timezone : null)
                ?? config('app.timezone', 'UTC');

            // Current time in the resolved timezone
            $now = Carbon::now($teacherTimezone);

            $today = $now->toDateString();
            $currentProxyTeacherId = (int) $subject->proxy_teacher_id;
            $currentProxyTeacher = User::find($currentProxyTeacherId);

            if (!$currentProxyTeacher) {
                \Log::warning("Proxy subject {$subject->id} has an invalid proxy teacher id {$currentProxyTeacherId}, skipping");
                $skipped++;
                continue;
            }

            // Check if proxy teacher already marked attendance
            $attendanceExists = NotificationLog::attendanceRequestCompleted(
                (int) $subject->id,
                $today,
                $currentProxyTeacherId
            );

            // Check if original teacher has already completed attendance (any status)
            $originalTeacherAttendanceCompleted = NotificationLog::attendanceRequestCompleted(
                (int) $subject->id,
                $today,
                $originalTeacherId
            );

            // Retrieve original teacher's attendance record to see if they are absent
            $originalTeacherAttendance = \App\Models\TeacherAttendance::where('subject_id', (int) $subject->id)
                ->whereDate('date', $today)
                ->where('teacher_id', $originalTeacherId)
                ->first();

            if ($originalTeacherAttendance && $originalTeacherAttendance->status === 'absent') {
                // Original teacher is already absent; we will reassign proxy without marking absent again
                \Log::info("Original teacher {$originalTeacherId} is absent for subject {$subject->id}; proxy reassignment will proceed.");
            } elseif ($originalTeacherAttendanceCompleted) {
                // Original teacher already completed attendance (present), clear proxy state
                $this->clearProxyState($subject);
                NotificationLog::expireAttendanceRequest(
                    NotificationLog::attendanceRequestKey(
                        (int) $subject->id,
                        $today,
                        $currentProxyTeacherId
                    )
                );
                $cleared++;
                \Log::info("Original teacher attendance completed for subject {$subject->id}; proxy state cleared.");
                continue;
            }

            if ($attendanceExists) {
                $this->clearProxyState($subject);
                $cleared++;
                \Log::info("Proxy attendance already completed for subject {$subject->id}; proxy state cleared.");
                continue;
            }

            // Use Carbon::parse which is tolerant of H:i or H:i:s formats
            $proxyStartTime = Carbon::parse(trim($subject->proxy_start_time), $teacherTimezone)
                ->setDate($now->year, $now->month, $now->day);
            $proxyEndTime = Carbon::parse(trim($subject->proxy_end_time), $teacherTimezone)
                ->setDate($now->year, $now->month, $now->day);
            $proxyResponseDeadline = $proxyStartTime->copy()->addMinutes(self::RESPONSE_GRACE_MINUTES); // Now 3 minutes
            $latestSafeAssignmentTime = $proxyEndTime->copy()->subMinutes(self::MINUTES_REQUIRED_FOR_NEW_PROXY);

            if ($now->lessThan($proxyResponseDeadline)) {
                \Log::debug("Proxy response grace window still active for subject {$subject->id}, skipping reassignment.");
                $skipped++;
                continue;
            }

            if ($now->greaterThanOrEqualTo($latestSafeAssignmentTime)) {
                $this->notifyPrincipalProxyExpired($subject, $currentProxyTeacher, $firebaseNotificationService, $now);
                $escalated++;
                continue;
            }

            $candidateTeacherIds = $findFreeTeachersAction->handle((int) $subject->id, (int) $subject->institution_id);
            $candidateTeacherIds = array_values(array_diff(
                $candidateTeacherIds,
                [
                    $currentProxyTeacherId,
                    $originalTeacherId,
                ]
            ));

            if (!empty($candidateTeacherIds)) {
                $alreadyNotifiedTeacherIds = NotificationLog::query()
                    ->where('type', 'proxy_class_assignment')
                    ->whereDate('sent_at', $today)
                    ->whereJsonContains('meta->subject_id', (string) $subject->id)
                    ->pluck('user_id')
                    ->map(fn($userId) => (int) $userId)
                    ->all();

                $candidateTeacherIds = array_values(array_diff(
                    $candidateTeacherIds,
                    $alreadyNotifiedTeacherIds
                ));
            }

            if (empty($candidateTeacherIds)) {
                $this->notifyPrincipalNoProxyAvailable($subject, $currentProxyTeacher, $firebaseNotificationService, $now);
                $escalated++;
                continue;
            }

            $nextProxyTeacher = User::whereIn('id', $candidateTeacherIds)
                ->where('status', true)
                ->orderBy('id')
                ->first();

            if (!$nextProxyTeacher) {
                $this->notifyPrincipalNoProxyAvailable($subject, $currentProxyTeacher, $firebaseNotificationService, $now);
                $escalated++;
                continue;
            }

            $attendanceRequestKey = NotificationLog::attendanceRequestKey(
                (int) $subject->id,
                $today,
                (int) $nextProxyTeacher->id
            );

            $subject->update([
    'is_proxy' => true,
    'proxy_teacher_id' => $nextProxyTeacher->id,
    'proxy_start_time' => $proxyStartTime,
    'proxy_end_time' => $proxyEndTime,
]);

// Log reassignment details
\Log::info("Proxy for subject {$subject->id} reassigned from teacher {$currentProxyTeacherId} ({$currentProxyTeacher->full_name}) to {$nextProxyTeacher->id} ({$nextProxyTeacher->full_name})");

            NotificationLog::expireAttendanceRequest(
                NotificationLog::attendanceRequestKey(
                    (int) $subject->id,
                    $today,
                    $currentProxyTeacherId
                )
            );

            $title = \App\Support\Lang::t('Proxy Class Reassigned', [], $nextProxyTeacher);


            $message = "";

            if (!empty($subject->classroom->in_charge_id)) { // Fixed: was $lecture

                $message = \App\Support\Lang::t("You have assigned :subject in :class and marks student attendance also.", ['subject' => $subject->name, 'class' => $subject->classroom->name], $nextProxyTeacher);

            } else {

                $message = \App\Support\Lang::t("You have assigned :subject in :class.", ['subject' => $subject->name, 'class' => $subject->classroom->name], $nextProxyTeacher);

            }

            $log = NotificationLog::create([
                'user_id' => $nextProxyTeacher->id,
                'type' => 'proxy_class_assignment',
                'title' => $title,
                'message' => $message,
                'is_read' => false,
                'attendance_request_key' => $attendanceRequestKey,
                'meta' => [
                    'subject_id' => (string) $subject->id,
                    'subject_name' => $subject->name,
                    'classroom_id' => (string) $subject->classroom_id,
                    'classroom_name' => $subject->classroom?->name ?? 'N/A',
                    'start_time' => $this->displayTime($subject->proxy_start_time ?? $timetableEntry?->start_time),
                    'end_time' => $this->displayTime($subject->proxy_end_time ?? $timetableEntry?->end_time),
                    'proxy_start_time' => $proxyStartTime->format('g:i a'),
                    'proxy_end_time' => $proxyEndTime->format('g:i a'),
                    'original_teacher_id' => (string) $originalTeacherId,
                    'original_teacher_name' => $originalTeacher->full_name,
                    'timetable_entry_id' => $timetableEntry ? (string) $timetableEntry->id : null,
                    'previous_proxy_teacher_id' => (string) $currentProxyTeacherId,
                    'previous_proxy_teacher_name' => $currentProxyTeacher->full_name,
                    'attendance_request_key' => $attendanceRequestKey,
                    'mark_student_attendance' => false,
                ],
                // store sent_at using the proxy teacher's timezone (fallback to app timezone)
                'sent_at' => now($nextProxyTeacher->timezone ?? config('app.timezone')),
            ]);

            \Log::info('Sending proxy reassignment notification to ' . $log);

            if ($nextProxyTeacher->notifications_enabled && $nextProxyTeacher->fcm_token) {
                $firebaseNotificationService->sendToToken(
                    $nextProxyTeacher->fcm_token,
                    $title,
                    $message,
                    [
                        'type' => 'proxy_class_assignment',
                        'subject_id' => (string) $subject->id,
                        'subject_name' => $subject->name,
                        'classroom_id' => (string) $subject->classroom_id,
                        'classroom_name' => $subject->classroom?->name ?? 'N/A',
                        'mark_student_attendance' => 'false',
                    ]
                );
            }

            // Notify the principal about the proxy reassignment
            $this->notifyPrincipalAboutProxyReassignment(
                $subject,
                $currentProxyTeacher,
                $nextProxyTeacher,
                $originalTeacher,
                $timetableEntry,
                $firebaseNotificationService,
                $now
            );

            \Log::info("Proxy subject {$subject->id} reassigned from teacher {$currentProxyTeacherId} to {$nextProxyTeacher->id}");
            $reassigned++;
        }

        $summary = "Processed: {$processed}, Reassigned: {$reassigned}, Cleared: {$cleared}, Escalated: {$escalated}, Skipped: {$skipped}";
        \Log::info("Missed proxy attendance cron completed. {$summary}");
        $this->info($summary);

        return Command::SUCCESS;
    }

    private function clearProxyState(Subject $subject): void
    {
        $subject->update([
            'is_proxy' => false,
            'proxy_teacher_id' => null,
            'proxy_start_time' => null,
            'proxy_end_time' => null,
        ]);
    }

    private function notifyPrincipalAboutProxyReassignment(
        Subject $subject,
        User $currentProxyTeacher,
        User $nextProxyTeacher,
        User $originalTeacher,
        ?TimetableEntry $timetableEntry,
        FirebaseNotificationService $firebaseNotificationService,
        Carbon $now
    ): void {
        $principal = $subject->institution?->principal;

        if (!$principal) {
            return;
        }

        $attendanceRequestKey = NotificationLog::attendanceRequestKey(
            (int) $subject->id,
            $now->toDateString(),
            (int) $nextProxyTeacher->id
        );

        $alreadySent = NotificationLog::query()
            ->where('user_id', $principal->id)
            ->where('type', 'proxy_reassigned_to_principal')
            ->whereDate('sent_at', $now->toDateString())
            ->whereJsonContains('meta->subject_id', (string) $subject->id)
            ->whereJsonContains('meta->new_proxy_teacher_id', (string) $nextProxyTeacher->id)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $title = \App\Support\Lang::t('Proxy Teacher Reassigned', [], $principal);
        $message = \App\Support\Lang::t("Proxy teacher for :subject has been reassigned from :from to :to.", ['subject' => $subject->name, 'from' => $currentProxyTeacher->full_name, 'to' => $nextProxyTeacher->full_name], $principal);

        $log = NotificationLog::create([
            'user_id' => $principal->id,
            'type' => 'proxy_reassigned_to_principal',
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'attendance_request_key' => $attendanceRequestKey,
            'meta' => [
                'recipient_role' => 'principal',
                'subject_id' => (string) $subject->id,
                'subject_name' => $subject->name,
                'classroom_id' => (string) $subject->classroom_id,
                'classroom_name' => $subject->classroom?->name ?? 'N/A',
                'original_teacher_id' => (string) $originalTeacher->id,
                'original_teacher_name' => $originalTeacher->full_name,
                'timetable_entry_id' => $timetableEntry ? (string) $timetableEntry->id : null,
                'previous_proxy_teacher_id' => (string) $currentProxyTeacher->id,
                'previous_proxy_teacher_name' => $currentProxyTeacher->full_name,
                'new_proxy_teacher_id' => (string) $nextProxyTeacher->id,
                'new_proxy_teacher_name' => $nextProxyTeacher->full_name,
                'start_time' => $this->displayTime($subject->proxy_start_time ?? $timetableEntry?->start_time),
                'end_time' => $this->displayTime($subject->proxy_end_time ?? $timetableEntry?->end_time),
                'attendance_request_key' => $attendanceRequestKey,
            ],
            'sent_at' => now($principal->timezone ?? config('app.timezone', 'UTC')),
        ]);

        if ($principal->notifications_enabled && $principal->fcm_token) {
            $firebaseNotificationService->sendToToken(
                $principal->fcm_token,
                $title,
                $message,
                [
                    'type' => 'proxy_reassigned_to_principal',
                    'subject_id' => (string) $subject->id,
                    'subject_name' => $subject->name,
                    'classroom_name' => $subject->classroom?->name ?? 'N/A',
                    'new_proxy_teacher_name' => $nextProxyTeacher->full_name,
                ]
            );
        }

        \Log::info("Proxy reassignment notification sent to principal for subject {$subject->id}.");
    }

    private function notifyPrincipalNoProxyAvailable(
        Subject $subject,
        User $currentProxyTeacher,
        FirebaseNotificationService $firebaseNotificationService,
        Carbon $now
    ): void {
        $principal = $subject->institution?->principal;

        if (!$principal) {
            return;
        }

        $attendanceRequestKey = NotificationLog::attendanceRequestKey(
            (int) $subject->id,
            $now->toDateString(),
            (int) $subject->proxy_teacher_id
        );

        $alreadySent = NotificationLog::query()
            ->where('user_id', $principal->id)
            ->where('type', 'proxy_reassignment_alert')
            ->whereDate('sent_at', $now->toDateString())
            ->whereJsonContains('meta->subject_id', (string) $subject->id)
            ->whereJsonContains('meta->proxy_teacher_id', (string) $subject->proxy_teacher_id)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $title = \App\Support\Lang::t('Proxy Teacher Needs Attention', [], $principal);
        $message = \App\Support\Lang::t("No available replacement teacher could be assigned for :subject.", ['subject' => $subject->name], $principal);

        $log = NotificationLog::create([
            'user_id' => $principal->id,
            'type' => 'proxy_reassignment_alert',
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'attendance_request_key' => $attendanceRequestKey,
            'meta' => [
                'recipient_role' => 'principal',
                'subject_id' => (string) $subject->id,
                'subject_name' => $subject->name,
                'classroom_id' => (string) $subject->classroom_id,
                'classroom_name' => $subject->classroom?->name ?? 'N/A',
                'proxy_teacher_id' => (string) $subject->proxy_teacher_id,
                'proxy_teacher_name' => $currentProxyTeacher->full_name,
                'start_time' => $this->displayTime($subject->proxy_start_time),
                'end_time' => $this->displayTime($subject->proxy_end_time),
                'attendance_request_key' => $attendanceRequestKey,
            ],
            'sent_at' => now($principal->timezone ?? config('app.timezone', 'UTC')),
        ]);

        if ($principal->notifications_enabled && $principal->fcm_token) {
            $firebaseNotificationService->sendToToken(
                $principal->fcm_token,
                $title,
                $message,
                [
                    'type' => 'proxy_reassignment_alert',
                    'subject_id' => (string) $subject->id,
                    'subject_name' => $subject->name,
                    'classroom_name' => $subject->classroom?->name ?? 'N/A',
                ]
            );
        }

        \Log::warning("No proxy replacement available for subject {$subject->id}; principal notified.");
    }

    private function notifyPrincipalProxyExpired(
        Subject $subject,
        User $currentProxyTeacher,
        FirebaseNotificationService $firebaseNotificationService,
        Carbon $now
    ): void {
        $principal = $subject->institution?->principal;

        if (!$principal) {
            return;
        }

        $alreadySent = NotificationLog::query()
            ->where('user_id', $principal->id)
            ->where('type', 'proxy_reassignment_expired')
            ->whereDate('sent_at', $now->toDateString())
            ->whereJsonContains('meta->subject_id', (string) $subject->id)
            ->whereJsonContains('meta->proxy_teacher_id', (string) $subject->proxy_teacher_id)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $attendanceRequestKey = NotificationLog::attendanceRequestKey(
            (int) $subject->id,
            $now->toDateString(),
            (int) $subject->proxy_teacher_id
        );

        $title = \App\Support\Lang::t('Proxy Session Expired', [], $principal);
        $message = \App\Support\Lang::t("The proxy session for :subject has expired before attendance was marked.", ['subject' => $subject->name], $principal);

        $log = NotificationLog::create([
            'user_id' => $principal->id,
            'type' => 'proxy_reassignment_expired',
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'attendance_request_key' => $attendanceRequestKey,
            'meta' => [
                'recipient_role' => 'principal',
                'subject_id' => (string) $subject->id,
                'subject_name' => $subject->name,
                'classroom_id' => (string) $subject->classroom_id,
                'classroom_name' => $subject->classroom?->name ?? 'N/A',
                'proxy_teacher_id' => (string) $subject->proxy_teacher_id,
                'proxy_teacher_name' => $currentProxyTeacher->full_name,
                'start_time' => $this->displayTime($subject->proxy_start_time),
                'end_time' => $this->displayTime($subject->proxy_end_time),
                'attendance_request_key' => $attendanceRequestKey,
            ],
            'sent_at' => now($principal->timezone ?? config('app.timezone', 'UTC')),
        ]);

        if ($principal->notifications_enabled && $principal->fcm_token) {
            $firebaseNotificationService->sendToToken(
                $principal->fcm_token,
                $title,
                $message,
                [
                    'type' => 'proxy_reassignment_expired',
                    'subject_id' => (string) $subject->id,
                    'subject_name' => $subject->name,
                    'classroom_name' => $subject->classroom?->name ?? 'N/A',
                ]
            );
        }

        \Log::warning("Proxy session expired for subject {$subject->id}; principal notified.");
    }

    private function displayTime(?string $time): ?string
    {
        if (!$time) {
            return null;
        }

        return Carbon::parse($time)->format('g:i a');
    }
}
