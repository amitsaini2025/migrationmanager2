<?php

namespace App\Services\BansalAppointmentSync;

use App\Models\BookingAppointment;
use App\Support\BookingAppointmentStatus;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class RestoreMissingBansalAppointmentsService
{
    public const MIN_BANSAL_APPOINTMENT_ID = 7678;

    public const MAX_BANSAL_APPOINTMENT_ID = 8343;

    public const APPOINTMENT_DATETIME_AFTER = '2027-01-03 00:00:00';

    public const EXPECTED_COUNT = 32;

    public function __construct(
        protected BansalApiClient $apiClient,
        protected BansalAppointmentRecoveryService $recoveryService
    ) {}

    public function eligibleQuery(?int $bansalAppointmentId = null, ?int $limit = null): Builder
    {
        $query = BookingAppointment::query()
            ->where('bansal_appointment_id', '>=', self::MIN_BANSAL_APPOINTMENT_ID)
            ->where('bansal_appointment_id', '<=', self::MAX_BANSAL_APPOINTMENT_ID)
            ->where('appointment_datetime', '>', self::APPOINTMENT_DATETIME_AFTER)
            ->orderByDesc('bansal_appointment_id');

        if ($bansalAppointmentId !== null) {
            $query->where('bansal_appointment_id', $bansalAppointmentId);
        }

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        return $query;
    }

    public function isWithinLockedRange(int $bansalAppointmentId): bool
    {
        return $bansalAppointmentId >= self::MIN_BANSAL_APPOINTMENT_ID
            && $bansalAppointmentId <= self::MAX_BANSAL_APPOINTMENT_ID;
    }

    /**
     * @return array{action: string, bansal_appointment_id: ?int, error: ?string}
     */
    public function preview(BookingAppointment $appointment): array
    {
        if ($appointment->status === BookingAppointmentStatus::CANCELLED) {
            return $this->result('skipped_cancelled', $appointment->bansal_appointment_id);
        }

        $oldId = (int) $appointment->bansal_appointment_id;

        if ($this->apiClient->appointmentExists($oldId)) {
            return $this->result('already_on_bansal', $oldId);
        }

        $existingId = $this->recoveryService->findExistingBansalAppointmentId($appointment);

        if ($existingId !== null) {
            return $this->result('link', $existingId);
        }

        return $this->result('create', null);
    }

    /**
     * @return array{action: string, bansal_appointment_id: ?int, error: ?string}
     */
    public function restore(BookingAppointment $appointment): array
    {
        $preview = $this->preview($appointment);

        if (in_array($preview['action'], ['skipped_cancelled', 'already_on_bansal'], true)) {
            return $preview;
        }

        $oldId = (int) $appointment->bansal_appointment_id;
        $result = $this->recoveryService->recoverWithCreate(
            $appointment,
            'CRM appointment missing on Bansal website.'
        );

        if (! $result['synced'] || $result['bansal_appointment_id'] === null) {
            return $this->result('failed', $oldId, $result['error'] ?? 'Failed to restore appointment on Bansal website.');
        }

        $appointment->refresh();
        $this->syncWebsiteStatus($appointment);

        $action = $result['created_new'] ? 'created' : 'linked';

        Log::info('Restored missing Bansal appointment for CRM record', [
            'appointment_id' => $appointment->id,
            'old_bansal_appointment_id' => $oldId,
            'bansal_appointment_id' => $result['bansal_appointment_id'],
            'action' => $action,
        ]);

        return $this->result($action, (int) $result['bansal_appointment_id']);
    }

    protected function syncWebsiteStatus(BookingAppointment $appointment): void
    {
        $status = (string) $appointment->status;

        if (! in_array($status, [
            BookingAppointmentStatus::CONFIRMED,
            BookingAppointmentStatus::PAID,
            BookingAppointmentStatus::COMPLETED,
        ], true)) {
            return;
        }

        $sync = $this->recoveryService->syncStatus($appointment, $status);

        if (! $sync['synced']) {
            throw new Exception(
                'Appointment was restored on Bansal, but status sync failed: '.($sync['error'] ?? 'unknown error')
            );
        }
    }

    /**
     * @return array{action: string, bansal_appointment_id: ?int, error: ?string}
     */
    protected function result(string $action, ?int $bansalAppointmentId, ?string $error = null): array
    {
        return [
            'action' => $action,
            'bansal_appointment_id' => $bansalAppointmentId,
            'error' => $error,
        ];
    }
}
