<?php

namespace Tests\Unit;

use App\Models\AppointmentConsultant;
use App\Models\BookingAppointment;
use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookingOfficeAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);
    }

    #[Test]
    public function booked_location_owns_the_appointment_office(): void
    {
        $this->assertSame(6, BranchOffice::officeIdFromAppointmentLocation('melbourne'));
        $this->assertSame(7, BranchOffice::officeIdFromAppointmentLocation('adelaide'));
        $this->assertSame(10, BranchOffice::officeIdFromAppointmentLocation('sydney'));
        $this->assertSame(6, BranchOffice::officeIdFromAppointmentLocation(null));
    }

    #[Test]
    public function phone_booking_keeps_the_booked_office(): void
    {
        $appointment = BookingAppointment::query()->create([
            'location' => 'melbourne',
            'client_name' => 'Phone Client',
        ]);

        $this->assertSame(6, (int) $appointment->office_id);
    }

    #[Test]
    public function adelaide_booking_and_calendar_belong_to_adelaide(): void
    {
        $appointment = BookingAppointment::query()->create([
            'location' => 'adelaide',
            'client_name' => 'Adelaide Client',
        ]);
        $consultant = AppointmentConsultant::query()->create([
            'name' => 'Adelaide Office',
            'location' => 'adelaide',
        ]);

        $this->assertSame(7, (int) $appointment->office_id);
        $this->assertSame(7, (int) $consultant->office_id);
    }

    #[Test]
    public function check_in_payload_uses_the_receiving_branch(): void
    {
        $this->assertSame(7, BranchOffice::officeIdFromCheckInPayload(['location' => 'adelaide']));
        $this->assertSame(10, BranchOffice::officeIdFromCheckInPayload(['office' => 'Sydney']));
        $this->assertSame(7, BranchOffice::officeIdFromCheckInPayload(['office_id' => 7]));
        $this->assertSame(6, BranchOffice::officeIdFromCheckInPayload([]));
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('booking_appointments', function (Blueprint $table) {
            $table->id();
            $table->string('location')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->string('client_name')->nullable();
            $table->timestamps();
        });
        Schema::create('appointment_consultants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
    }
}
