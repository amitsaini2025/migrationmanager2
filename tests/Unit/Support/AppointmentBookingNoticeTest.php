<?php

namespace Tests\Unit\Support;

use App\Support\AppointmentBookingNotice;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppointmentBookingNoticeTest extends TestCase
{
    #[Test]
    public function a_normal_booking_keeps_the_success_message(): void
    {
        $this->assertSame(
            'Appointment booked successfully',
            AppointmentBookingNotice::successMessage(false, false)
        );
    }

    #[Test]
    public function an_email_failure_keeps_its_own_message_when_the_website_was_updated(): void
    {
        $this->assertSame(
            'Appointment saved, but the confirmation email could not be sent.',
            AppointmentBookingNotice::successMessage(false, true)
        );
    }

    #[Test]
    public function a_website_outage_uses_a_short_message_without_the_website_page(): void
    {
        $message = AppointmentBookingNotice::successMessage(true, false);

        $this->assertSame('Appointment saved in the CRM. The website could not be updated.', $message);
        $this->assertStringNotContainsString('<', $message);
    }

    #[Test]
    public function an_email_failure_during_a_website_outage_mentions_both_without_the_website_page(): void
    {
        $message = AppointmentBookingNotice::successMessage(true, true);

        $this->assertSame(
            'Appointment saved, but the confirmation email could not be sent. The website could not be updated.',
            $message
        );
        $this->assertStringNotContainsString('<', $message);
    }
}
