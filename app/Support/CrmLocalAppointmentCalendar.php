<?php

namespace App\Support;

use App\Models\BookingAppointment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Office hours and CRM-booked times used when the Bansal website calendar is unavailable.
 * The website response is still used whenever that call succeeds.
 */
class CrmLocalAppointmentCalendar
{
    public static function whenWebsiteUnavailable(int $serviceId, string $location, bool $slotOverwrite): array
    {
        $from = now(AppointmentBookingWindow::timezone())->startOfDay();
        $until = $from->copy()->addDays(120);

        return self::calendar(
            $serviceId,
            $slotOverwrite,
            self::bookedIntervals($location, $from, $until)
        );
    }

    public static function timesWhenWebsiteUnavailable(
        int $serviceId,
        string $location,
        string $selectedDate,
        bool $slotOverwrite
    ): array {
        if ($slotOverwrite) {
            return self::disabledTimes($serviceId, $selectedDate, true, []);
        }

        $date = self::parseSelectedDate($selectedDate);
        $intervals = [];
        if ($date instanceof Carbon) {
            $intervals = self::bookedIntervals(
                $location,
                $date->copy()->startOfDay(),
                $date->copy()->addDay()->startOfDay()
            );
        }

        return self::disabledTimes($serviceId, $selectedDate, false, $intervals);
    }

    /**
     * @param  list<array{start: Carbon, duration: int}>  $intervals
     * @return array<string, mixed>
     */
    public static function calendar(int $serviceId, bool $slotOverwrite, array $intervals): array
    {
        $hours = self::officeHours($serviceId);
        $disabledDates = $slotOverwrite ? [] : self::fullyBookedDates($hours, $intervals);

        return [
            'success' => true,
            'duration' => $hours['duration'],
            'weeks' => AppointmentBookingWindow::EMAIL_RESCHEDULE_CLOSED_WEEKDAYS,
            'start_time' => $hours['start_time'],
            'end_time' => $hours['end_time'],
            'disabledatesarray' => $disabledDates,
            'disableddatesarray' => $disabledDates,
            'disabledtimeslotes' => [],
        ];
    }

    /**
     * @param  list<array{start: Carbon, duration: int}>  $intervals
     * @return array{success: bool, disabledtimeslotes: list<string>, message?: string}
     */
    public static function disabledTimes(int $serviceId, string $selectedDate, bool $slotOverwrite, array $intervals): array
    {
        if ($slotOverwrite) {
            return [
                'success' => true,
                'disabledtimeslotes' => [],
            ];
        }

        $date = self::parseSelectedDate($selectedDate);
        if (! $date instanceof Carbon) {
            return [
                'success' => false,
                'message' => 'Invalid date format. Date must be in dd/mm/yyyy format',
                'disabledtimeslotes' => [],
            ];
        }

        return [
            'success' => true,
            'disabledtimeslotes' => self::takenSlotLabels($date, self::officeHours($serviceId), $intervals),
        ];
    }

    /**
     * @return array{duration: int, start_time: string, end_time: string}
     */
    public static function officeHours(int $serviceId): array
    {
        if (in_array($serviceId, [2, 3], true)) {
            return [
                'duration' => 30,
                'start_time' => '09:00',
                'end_time' => '17:00',
            ];
        }

        return [
            'duration' => 15,
            'start_time' => '10:45',
            'end_time' => '16:00',
        ];
    }

    /**
     * @return list<array{start: Carbon, duration: int}>
     */
    public static function bookedIntervals(string $location, Carbon $from, Carbon $until): array
    {
        $location = strtolower(trim($location));

        try {
            $rows = BookingAppointment::query()
                ->where(function ($query) use ($location): void {
                    $query->where('location', $location)
                        ->orWhere('location', ucfirst($location));
                })
                ->whereNotIn('status', [
                    BookingAppointmentStatus::CANCELLED,
                    BookingAppointmentStatus::NO_SHOW,
                    BookingAppointmentStatus::RESCHEDULED,
                ])
                ->whereNotNull('appointment_datetime')
                ->where('appointment_datetime', '>=', $from)
                ->where('appointment_datetime', '<', $until)
                ->orderByDesc('appointment_datetime')
                ->get(['appointment_datetime', 'duration_minutes']);
        } catch (\Throwable $e) {
            Log::warning('CRM local appointment calendar could not read booked times', [
                'location' => $location,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        $intervals = [];
        foreach ($rows as $row) {
            if (! $row->appointment_datetime instanceof Carbon) {
                continue;
            }

            $duration = (int) $row->duration_minutes;
            if ($duration < 5) {
                $duration = 15;
            }

            $intervals[] = [
                'start' => $row->appointment_datetime->copy()->timezone(AppointmentBookingWindow::timezone()),
                'duration' => $duration,
            ];
        }

        return $intervals;
    }

    /**
     * @param  array{duration: int, start_time: string, end_time: string}  $hours
     * @param  list<array{start: Carbon, duration: int}>  $intervals
     * @return list<string>
     */
    private static function fullyBookedDates(array $hours, array $intervals): array
    {
        $timezone = AppointmentBookingWindow::timezone();
        $cursor = now($timezone)->startOfDay()->addDay();
        $last = $cursor->copy()->addDays(120);
        $closed = AppointmentBookingWindow::EMAIL_RESCHEDULE_CLOSED_WEEKDAYS;
        $slotCount = self::slotCount($hours);
        $dates = [];

        while ($cursor->lt($last)) {
            if ($slotCount > 0 && ! in_array($cursor->dayOfWeek, $closed, true)) {
                $labels = self::takenSlotLabels($cursor, $hours, $intervals);
                if (count($labels) >= $slotCount) {
                    $dates[] = $cursor->format('d/m/Y');
                }
            }

            $cursor->addDay();
        }

        return $dates;
    }

    /**
     * @param  array{duration: int, start_time: string, end_time: string}  $hours
     * @param  list<array{start: Carbon, duration: int}>  $intervals
     * @return list<string>
     */
    private static function takenSlotLabels(Carbon $date, array $hours, array $intervals): array
    {
        $start = AppointmentOpenSlots::parseMinutes($hours['start_time']);
        $end = AppointmentOpenSlots::parseMinutes($hours['end_time']);
        $duration = (int) $hours['duration'];
        if ($start === null || $end === null || $duration < 5 || $end <= $start) {
            return [];
        }

        $dayStart = $date->copy()->timezone(AppointmentBookingWindow::timezone())->startOfDay();
        $labels = [];

        for ($cursor = $start; $cursor < $end; $cursor += $duration) {
            $slotStart = $dayStart->copy()->addMinutes($cursor);
            $slotEnd = $slotStart->copy()->addMinutes($duration);
            if (self::overlaps($slotStart, $slotEnd, $intervals)) {
                $labels[] = AppointmentOpenSlots::minutesToLabel($cursor);
            }
        }

        return $labels;
    }

    /**
     * @param  list<array{start: Carbon, duration: int}>  $intervals
     */
    private static function overlaps(Carbon $slotStart, Carbon $slotEnd, array $intervals): bool
    {
        foreach ($intervals as $interval) {
            $appointmentStart = $interval['start'] ?? null;
            if (! $appointmentStart instanceof Carbon) {
                continue;
            }

            $appointmentEnd = $appointmentStart->copy()->addMinutes(max(5, (int) ($interval['duration'] ?? 15)));
            if ($slotStart->lt($appointmentEnd) && $slotEnd->gt($appointmentStart)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{duration: int, start_time: string, end_time: string}  $hours
     */
    private static function slotCount(array $hours): int
    {
        $start = AppointmentOpenSlots::parseMinutes($hours['start_time']);
        $end = AppointmentOpenSlots::parseMinutes($hours['end_time']);
        $duration = (int) $hours['duration'];
        if ($start === null || $end === null || $duration < 5 || $end <= $start) {
            return 0;
        }

        return (int) floor(($end - $start) / $duration);
    }

    private static function parseSelectedDate(string $selectedDate): ?Carbon
    {
        $selectedDate = trim($selectedDate);
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $selectedDate) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('d/m/Y', $selectedDate, AppointmentBookingWindow::timezone());
        } catch (\Throwable) {
            return null;
        }

        if (! $parsed instanceof Carbon) {
            return null;
        }

        return $parsed->startOfDay();
    }
}
