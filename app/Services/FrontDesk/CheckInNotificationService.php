<?php

namespace App\Services\FrontDesk;

use App\Events\OfficeVisitNotificationCreated;
use App\Models\Admin;
use App\Models\BookingAppointment;
use App\Models\FrontDeskCheckIn;
use App\Models\Notification;
use App\Models\Staff;
use App\Support\BranchOffice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CheckInNotificationService
{
    /**
     * Resolve the assignee for a check-in and send an in-app notification.
     *
     * Priority:
     *  1. Appointment assigner (booking_appointments.assigned_by_admin_id → staff)
     *  2. CRM record assignee (admins.user_id → staff), typical for leads
     *  3. Client migration agent (admins.agent_id → staff) when type = client
     *
     * Returns the Staff notified, or null if no one could be resolved.
     */
    public function notify(FrontDeskCheckIn $checkIn, Staff $sender): ?Staff
    {
        $recipient = $this->resolveRecipient($checkIn);

        if (! $recipient) {
            Log::info('[FrontDeskCheckIn] No notification recipient resolved', ['check_in_id' => $checkIn->id]);

            return null;
        }

        $clientName = $this->resolveClientName($checkIn);
        $message = "Front-desk check-in: {$clientName} has arrived".
                      ($checkIn->claimed_appointment ? ' (has appointment)' : '').
                      '. Checked in by '.$sender->full_name.'.';

        $notification = Notification::create([
            'sender_id' => $sender->id,
            'receiver_id' => $recipient->id,
            'module_id' => $checkIn->id,
            'url' => url('/office-visits/waiting'),
            'notification_type' => 'front_desk_checkin',
            'message' => $message,
            'seen' => 0,
            'receiver_status' => 0,
            'sender_status' => 1,
        ]);

        // Broadcast via Reverb (reuse the office-visit event shape)
        try {
            broadcast(new OfficeVisitNotificationCreated(
                $notification->id,
                $notification->receiver_id,
                [
                    'id' => $notification->id,
                    'checkin_id' => $checkIn->id,
                    'message' => $message,
                    'sender_name' => $sender->full_name,
                    'client_name' => $clientName,
                    'visit_purpose' => $checkIn->visit_reason ?? 'Front-desk check-in',
                    'created_at' => $notification->created_at?->toIso8601String() ?? now()->toIso8601String(),
                    'url' => $notification->url,
                ]
            ));
        } catch (\Exception $e) {
            Log::warning('[FrontDeskCheckIn] Broadcast failed (notification still saved)', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }

        // Persist who was notified and when
        $checkIn->update([
            'notified_staff_id' => $recipient->id,
            'notified_at' => now(),
        ]);

        return $recipient;
    }

    /**
     * Tell reception that a visitor checked in on the public page.
     * Does not notify the client's assignee. The staff wizard still uses notify().
     */
    public function notifyPublicArrival(FrontDeskCheckIn $checkIn): ?Staff
    {
        $officeId = Schema::hasColumn('front_desk_check_ins', 'office_id')
            ? (int) ($checkIn->office_id ?? 0)
            : 0;
        $receptionId = (int) (BranchOffice::receptionStaffIdForOffice($officeId > 0 ? $officeId : null) ?? 0);
        $recipient = $receptionId > 0 ? Staff::query()->find($receptionId) : null;

        if (! $recipient) {
            Log::info('[PublicCheckIn] No notification recipient resolved', ['check_in_id' => $checkIn->id]);

            return null;
        }

        $clientName = $this->resolveClientName($checkIn);
        $message = "Front-desk check-in: {$clientName} has arrived"
            .($checkIn->claimed_appointment ? ' (has appointment)' : '')
            .'.';

        $notification = Notification::create([
            'sender_id' => null,
            'receiver_id' => $recipient->id,
            'module_id' => $checkIn->id,
            'url' => url('/office-visits/waiting'),
            'notification_type' => 'front_desk_checkin',
            'message' => $message,
            'seen' => 0,
            'receiver_status' => 0,
            'sender_status' => 1,
        ]);

        try {
            broadcast(new OfficeVisitNotificationCreated(
                $notification->id,
                $notification->receiver_id,
                [
                    'id' => $notification->id,
                    'checkin_id' => $checkIn->id,
                    'message' => $message,
                    'sender_name' => 'Front desk',
                    'client_name' => $clientName,
                    'visit_purpose' => $checkIn->visit_reason ?? 'Front-desk check-in',
                    'created_at' => $notification->created_at?->toIso8601String() ?? now()->toIso8601String(),
                    'url' => $notification->url,
                ]
            ));
        } catch (\Exception $e) {
            Log::warning('[PublicCheckIn] Broadcast failed (notification still saved)', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }

        $checkIn->update([
            'notified_staff_id' => $recipient->id,
            'notified_at' => now(),
        ]);

        return $recipient;
    }

    private function resolveRecipient(FrontDeskCheckIn $checkIn): ?Staff
    {
        // 1. Via appointment's assigning staff member
        if ($checkIn->appointment_id) {
            $appt = BookingAppointment::find($checkIn->appointment_id);
            if ($appt) {
                if ($appt->assigned_by_admin_id) {
                    $staff = Staff::find($appt->assigned_by_admin_id);
                    if ($staff && $this->recipientMatchesOffice($staff, $checkIn)) {
                        return $staff;
                    }
                }
            }
        }

        $adminId = $checkIn->client_id ?? $checkIn->lead_id;
        if ($adminId) {
            $admin = Admin::find($adminId);
            if ($admin) {
                if ($admin->user_id) {
                    $staff = Staff::find($admin->user_id);
                    if ($staff && $this->recipientMatchesOffice($staff, $checkIn)) {
                        return $staff;
                    }
                }
                if ($admin->type === 'client' && $admin->agent_id) {
                    $staff = Staff::find($admin->agent_id);
                    if ($staff && $this->recipientMatchesOffice($staff, $checkIn)) {
                        return $staff;
                    }
                }
            }
        }

        return null;
    }

    private function resolveClientName(FrontDeskCheckIn $checkIn): string
    {
        $adminId = $checkIn->client_id ?? $checkIn->lead_id;
        if ($adminId) {
            $admin = Admin::find($adminId);
            if ($admin) {
                return trim($admin->first_name.' '.$admin->last_name) ?: 'Walk-in';
            }
        }

        return 'Walk-in';
    }

    private function recipientMatchesOffice(Staff $staff, FrontDeskCheckIn $checkIn): bool
    {
        if (! Schema::hasColumn('front_desk_check_ins', 'office_id') || ! Schema::hasColumn('staff', 'office_id')) {
            return true;
        }

        $officeId = (int) ($checkIn->office_id ?? 0);
        if ($officeId <= 0) {
            return true;
        }

        return (int) ($staff->office_id ?? 0) === $officeId;
    }
}
