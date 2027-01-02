<?php

namespace Tests\Unit;

use App\Models\AppointmentConsultant;
use App\Models\BookingAppointment;
use App\Models\Staff;
use App\Support\BranchBookingCalendar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BranchBookingCalendarTest extends TestCase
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

        AppointmentConsultant::query()->create([
            'name' => 'Ajay Calendar',
            'calendar_type' => 'ajay',
            'location' => 'melbourne',
            'office_id' => 6,
            'is_active' => true,
            'show_in_filter' => true,
        ]);
        AppointmentConsultant::query()->create([
            'name' => 'Vipul Goyal',
            'calendar_type' => 'ajay',
            'location' => 'adelaide',
            'office_id' => 7,
            'is_active' => true,
            'show_in_filter' => true,
        ]);
        AppointmentConsultant::query()->create([
            'name' => 'Adelaide Office',
            'calendar_type' => 'adelaide',
            'location' => 'adelaide',
            'office_id' => 7,
            'is_active' => true,
            'show_in_filter' => true,
        ]);
    }

    public function test_each_branch_only_lists_its_own_calendars(): void
    {
        $melbourne = collect(BranchBookingCalendar::optionsForOffice(6))->pluck('key')->all();
        $adelaide = collect(BranchBookingCalendar::optionsForOffice(7))->pluck('label', 'key')->all();
        $sydney = BranchBookingCalendar::optionsForOffice(10);

        $this->assertSame(['ajay'], $melbourne);
        $this->assertSame('Vipul Goyal', $adelaide['ajay']);
        $this->assertArrayHasKey('adelaide', $adelaide);
        $this->assertSame([], $sydney);
        $this->assertFalse(BranchBookingCalendar::officeHasType(6, 'adelaide'));
        $this->assertTrue(BranchBookingCalendar::officeHasType(7, 'ajay'));
    }

    public function test_staff_office_owns_calendar_visibility(): void
    {
        $adelaideStaff = new Staff(['office_id' => 7, 'role' => 13]);
        $melbourneAppointment = new BookingAppointment(['office_id' => 6]);
        $adelaideAppointment = new BookingAppointment(['office_id' => 7]);

        $officeId = BranchBookingCalendar::officeIdForStaff($adelaideStaff);

        $this->assertSame(7, $officeId);
        $this->assertFalse(BranchBookingCalendar::appointmentBelongsToOffice($melbourneAppointment, $officeId));
        $this->assertTrue(BranchBookingCalendar::appointmentBelongsToOffice($adelaideAppointment, $officeId));
    }

    public function test_branch_can_create_its_own_calendar_type(): void
    {
        $calendar = BranchBookingCalendar::createForOffice(10, 'Sydney Consults', 'sydney@example.test');

        $this->assertSame(10, (int) $calendar->office_id);
        $this->assertSame('sydney', $calendar->location);
        $this->assertSame('sydney_consults', $calendar->calendar_type);
        $this->assertTrue(BranchBookingCalendar::officeHasType(10, 'sydney_consults'));
        $this->assertFalse(BranchBookingCalendar::officeHasType(6, 'sydney_consults'));
    }

    public function test_appointment_queries_stay_on_the_viewer_branch(): void
    {
        BookingAppointment::query()->create([
            'location' => 'melbourne',
            'client_name' => 'Melbourne Client',
            'office_id' => 6,
        ]);
        BookingAppointment::query()->create([
            'location' => 'adelaide',
            'client_name' => 'Adelaide Client',
            'office_id' => 7,
        ]);

        $visible = BranchBookingCalendar::constrainAppointments(BookingAppointment::query(), 7)
            ->pluck('client_name')
            ->all();

        $this->assertSame(['Adelaide Client'], $visible);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('appointment_consultants', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('calendar_type')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->boolean('is_active')->nullable();
            $table->boolean('show_in_filter')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_appointments', function (Blueprint $table) {
            $table->id();
            $table->string('location')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->string('client_name')->nullable();
            $table->timestamps();
        });
    }
}
