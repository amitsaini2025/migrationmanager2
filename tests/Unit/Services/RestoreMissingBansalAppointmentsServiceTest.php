<?php

namespace Tests\Unit\Services;

use App\Models\BookingAppointment;
use App\Services\BansalAppointmentSync\BansalApiClient;
use App\Services\BansalAppointmentSync\BansalAppointmentRecoveryService;
use App\Services\BansalAppointmentSync\RestoreMissingBansalAppointmentsService;
use App\Support\BookingAppointmentStatus;
use Tests\TestCase;

class RestoreMissingBansalAppointmentsServiceTest extends TestCase
{
    public function test_locked_filter_constants_match_the_requested_record_set(): void
    {
        $this->assertSame(7678, RestoreMissingBansalAppointmentsService::MIN_BANSAL_APPOINTMENT_ID);
        $this->assertSame(8343, RestoreMissingBansalAppointmentsService::MAX_BANSAL_APPOINTMENT_ID);
        $this->assertSame('2027-01-03 00:00:00', RestoreMissingBansalAppointmentsService::APPOINTMENT_DATETIME_AFTER);
        $this->assertSame(32, RestoreMissingBansalAppointmentsService::EXPECTED_COUNT);
    }

    public function test_is_within_locked_range_accepts_only_ids_from_the_requested_set(): void
    {
        $service = new RestoreMissingBansalAppointmentsService(
            $this->createMock(BansalApiClient::class),
            $this->createMock(BansalAppointmentRecoveryService::class)
        );

        $this->assertTrue($service->isWithinLockedRange(7678));
        $this->assertTrue($service->isWithinLockedRange(8343));
        $this->assertFalse($service->isWithinLockedRange(7677));
        $this->assertFalse($service->isWithinLockedRange(8344));
    }

    public function test_preview_skips_cancelled_appointments_without_calling_bansal(): void
    {
        $apiClient = $this->createMock(BansalApiClient::class);
        $apiClient->expects($this->never())->method('appointmentExists');

        $recovery = $this->createMock(BansalAppointmentRecoveryService::class);
        $recovery->expects($this->never())->method('findExistingBansalAppointmentId');

        $service = new RestoreMissingBansalAppointmentsService($apiClient, $recovery);
        $appointment = new BookingAppointment([
            'bansal_appointment_id' => 7801,
            'status' => BookingAppointmentStatus::CANCELLED,
        ]);

        $preview = $service->preview($appointment);

        $this->assertSame('skipped_cancelled', $preview['action']);
        $this->assertSame(7801, $preview['bansal_appointment_id']);
    }

    public function test_preview_leaves_rows_unchanged_when_old_bansal_id_still_exists(): void
    {
        $apiClient = $this->createMock(BansalApiClient::class);
        $apiClient->expects($this->once())
            ->method('appointmentExists')
            ->with(7801)
            ->willReturn(true);

        $recovery = $this->createMock(BansalAppointmentRecoveryService::class);
        $recovery->expects($this->never())->method('findExistingBansalAppointmentId');
        $recovery->expects($this->never())->method('recoverWithCreate');

        $service = new RestoreMissingBansalAppointmentsService($apiClient, $recovery);
        $appointment = new BookingAppointment([
            'bansal_appointment_id' => 7801,
            'status' => BookingAppointmentStatus::CONFIRMED,
        ]);

        $preview = $service->preview($appointment);

        $this->assertSame('already_on_bansal', $preview['action']);
        $this->assertSame(7801, $preview['bansal_appointment_id']);
    }

    public function test_preview_plans_create_when_old_id_is_missing_and_no_matching_bansal_row_exists(): void
    {
        $apiClient = $this->createMock(BansalApiClient::class);
        $apiClient->expects($this->once())
            ->method('appointmentExists')
            ->with(7801)
            ->willReturn(false);

        $recovery = $this->createMock(BansalAppointmentRecoveryService::class);
        $recovery->expects($this->once())
            ->method('findExistingBansalAppointmentId')
            ->willReturn(null);

        $service = new RestoreMissingBansalAppointmentsService($apiClient, $recovery);
        $appointment = new BookingAppointment([
            'bansal_appointment_id' => 7801,
            'status' => BookingAppointmentStatus::PENDING,
        ]);

        $preview = $service->preview($appointment);

        $this->assertSame('create', $preview['action']);
        $this->assertNull($preview['bansal_appointment_id']);
    }

    public function test_restore_does_not_create_when_old_bansal_id_still_exists(): void
    {
        $apiClient = $this->createMock(BansalApiClient::class);
        $apiClient->method('appointmentExists')->willReturn(true);

        $recovery = $this->createMock(BansalAppointmentRecoveryService::class);
        $recovery->expects($this->never())->method('recoverWithCreate');

        $service = new RestoreMissingBansalAppointmentsService($apiClient, $recovery);
        $appointment = new BookingAppointment([
            'bansal_appointment_id' => 7801,
            'status' => BookingAppointmentStatus::CONFIRMED,
        ]);

        $result = $service->restore($appointment);

        $this->assertSame('already_on_bansal', $result['action']);
        $this->assertSame(7801, $result['bansal_appointment_id']);
    }
}
