<?php

namespace App\Support;

/**
 * Plain text shown after a CRM booking. The website error page is never included.
 */
class AppointmentBookingNotice
{
    public static function successMessage(bool $websiteSyncFailed, bool $confirmationEmailFailed): string
    {
        if ($confirmationEmailFailed && $websiteSyncFailed) {
            return 'Appointment saved, but the confirmation email could not be sent. The website could not be updated.';
        }

        if ($confirmationEmailFailed) {
            return 'Appointment saved, but the confirmation email could not be sent.';
        }

        if ($websiteSyncFailed) {
            return 'Appointment saved in the CRM. The website could not be updated.';
        }

        return 'Appointment booked successfully';
    }
}
