<?php

namespace Tests\Unit\Support;

use App\Support\CrmLocalAppointmentCalendar;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CrmLocalAppointmentCalendarTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function office_hours_follow_the_service_selected_on_the_form(): void
    {
        $free = CrmLocalAppointmentCalendar::officeHours(1);
        $paid = CrmLocalAppointmentCalendar::officeHours(2);
        $overseas = CrmLocalAppointmentCalendar::officeHours(3);

        $this->assertSame(15, $free['duration']);
        $this->assertSame('10:45', $free['start_time']);
        $this->assertSame('16:00', $free['end_time']);
        $this->assertSame(30, $paid['duration']);
        $this->assertSame('09:00', $paid['start_time']);
        $this->assertSame('17:00', $paid['end_time']);
        $this->assertSame($paid, $overseas);
    }

    #[Test]
    public function a_booked_appointment_hides_every_slot_it_overlaps(): void
    {
        $monday = Carbon::parse('2026-08-24', 'Australia/Melbourne');
        $this->assertSame(Carbon::MONDAY, $monday->dayOfWeek);

        $response = CrmLocalAppointmentCalendar::disabledTimes(1, '24/08/2026', false, [[
            'start' => $monday->copy()->setTime(10, 45),
            'duration' => 30,
        ]]);

        $this->assertTrue($response['success']);
        $this->assertSame(['10:45 AM', '11:00 AM'], $response['disabledtimeslotes']);
    }

    #[Test]
    public function a_full_day_is_closed_on_the_calendar_and_overwrite_keeps_it_open(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-23 09:00:00', 'Australia/Melbourne'));

        $monday = Carbon::parse('2026-08-24', 'Australia/Melbourne');
        $intervals = [];
        for ($minutes = (10 * 60) + 45; $minutes < 16 * 60; $minutes += 15) {
            $intervals[] = [
                'start' => $monday->copy()->startOfDay()->addMinutes($minutes),
                'duration' => 15,
            ];
        }

        $calendar = CrmLocalAppointmentCalendar::calendar(1, false, $intervals);
        $openCalendar = CrmLocalAppointmentCalendar::calendar(1, true, $intervals);
        $openTimes = CrmLocalAppointmentCalendar::disabledTimes(1, '24/08/2026', true, $intervals);

        $this->assertContains('24/08/2026', $calendar['disabledatesarray']);
        $this->assertSame([], $openCalendar['disabledatesarray']);
        $this->assertSame([], $openTimes['disabledtimeslotes']);
        $this->assertNotContains('22/08/2026', $calendar['disabledatesarray']);
    }
}
