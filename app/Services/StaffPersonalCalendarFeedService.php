<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AppointmentConsultant;
use App\Models\BookingAppointment;
use App\Models\Staff;
use App\Support\BookingAppointmentStatus;
use App\Support\BranchBookingCalendar;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Dashboard appointment calendar feed.
 *
 * Appointments only (no personal events, hearings, or deadlines).
 * Does not change booking calendar controllers or views.
 */
class StaffPersonalCalendarFeedService
{
    public const DEFAULT_TYPE = 'jrp';

    /**
     * Retired from dashboard + booking calendar UIs. Key kept in CALENDAR_TYPES so
     * existing consultants/appointments and normalizeCalendarType() still work.
     *
     * @var list<string>
     */
    public const RETIRED_BOOKING_CALENDAR_TYPES = ['paid'];

    public const CALENDAR_TYPES = [
        'paid' => 'Employer Sponsored',
        'jrp' => 'JRP',
        'education' => 'Education',
        'tourist' => 'Vijay',
        'adelaide' => 'Adelaide',
        'adelaide_education' => 'Adelaide Education',
        'ajay' => 'Ajay',
        'arun' => 'Arun',
    ];

    /**
     * Email local-part / first-name hints for the staff member's home calendar.
     * Employer Sponsored (`paid`) is retired from UI; Arun falls back to JRP.
     *
     * @var array<string, string>
     */
    public const STAFF_CALENDAR_HINTS = [
        'ajay' => 'ajay',
        'vijay' => 'tourist',
        'shubham' => 'jrp',
        'education' => 'education',
        'adelaide' => 'adelaide',
        'arun' => 'jrp',
        'tourist' => 'tourist',
    ];

    public function normalizeCalendarType(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        if (array_key_exists($type, self::CALENDAR_TYPES)) {
            return $type;
        }

        if ($this->customCalendarTypeExists($type)) {
            return $type;
        }

        return self::DEFAULT_TYPE;
    }

    /**
     * Calendar type safe for dashboard / booking switchers (retired types → DEFAULT_TYPE).
     */
    public function resolveForUi(?string $type, ?Staff $staff = null): string
    {
        $type = $this->normalizeCalendarType($type);
        $officeId = BranchBookingCalendar::officeIdForViewer($staff);
        $officeKeys = BranchBookingCalendar::typeKeysForOffice($officeId);

        if ($officeKeys !== []) {
            return BranchBookingCalendar::defaultTypeForOffice($officeId, $type);
        }

        if (in_array($type, self::RETIRED_BOOKING_CALENDAR_TYPES, true)) {
            return self::DEFAULT_TYPE;
        }

        return $type;
    }

    public function labelForType(string $type, ?Staff $staff = null): string
    {
        $type = $this->normalizeCalendarType($type);
        $officeId = BranchBookingCalendar::officeIdForViewer($staff);

        if (BranchBookingCalendar::officeHasType($officeId, $type)) {
            return BranchBookingCalendar::labelForType($officeId, $type);
        }

        return self::CALENDAR_TYPES[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }

    public function optionalCalendarType(?string $type): ?string
    {
        $type = strtolower(trim((string) $type));
        if ($type === '') {
            return null;
        }

        if (in_array($type, self::RETIRED_BOOKING_CALENDAR_TYPES, true)) {
            return null;
        }

        if (array_key_exists($type, self::CALENDAR_TYPES) || $this->customCalendarTypeExists($type)) {
            return $type;
        }

        return null;
    }

    protected function customCalendarTypeExists(string $type): bool
    {
        if ($type === '' || preg_match('/^[a-z0-9_]+$/', $type) !== 1) {
            return false;
        }

        if (! BranchBookingCalendar::consultantsReady()) {
            return false;
        }

        return AppointmentConsultant::query()
            ->where('calendar_type', $type)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Home calendar for a logged-in staff member.
     * Admin Console default wins when set; otherwise name/email hints; else JRP.
     */
    public function defaultTypeForStaff(?Staff $staff): string
    {
        if ($staff === null) {
            return self::DEFAULT_TYPE;
        }

        $officeId = BranchBookingCalendar::officeIdForStaff($staff);
        $officeKeys = BranchBookingCalendar::typeKeysForOffice($officeId);

        $configured = $this->optionalCalendarType($staff->default_calendar_type ?? null);
        if ($configured !== null && ($officeKeys === [] || in_array($configured, $officeKeys, true))) {
            return $configured;
        }

        $email = strtolower(trim((string) $staff->email));
        $local = $email !== '' ? Str::before($email, '@') : '';
        if ($local !== '' && isset(self::STAFF_CALENDAR_HINTS[$local])) {
            $hinted = $this->resolveForUi(self::STAFF_CALENDAR_HINTS[$local], $staff);
            if ($officeKeys === [] || in_array($hinted, $officeKeys, true)) {
                return $hinted;
            }
        }

        $first = strtolower(trim((string) $staff->first_name));
        if ($first !== '' && isset(self::STAFF_CALENDAR_HINTS[$first])) {
            $hinted = $this->resolveForUi(self::STAFF_CALENDAR_HINTS[$first], $staff);
            if ($officeKeys === [] || in_array($hinted, $officeKeys, true)) {
                return $hinted;
            }
        }

        if ($officeKeys !== []) {
            return $officeKeys[0];
        }

        return self::DEFAULT_TYPE;
    }

    /**
     * Calendar types on the CRM dashboard switcher (excludes retired types).
     *
     * @return list<array{key: string, label: string}>
     */
    public function calendarTypeOptions(?int $officeId = null): array
    {
        return $this->bookingCalendarTypeOptions($officeId);
    }

    /**
     * Calendar types exposed on the full booking calendar pages (sidebar + booking calendar switcher).
     *
     * @return list<array{key: string, label: string}>
     */
    public function bookingCalendarTypeOptions(?int $officeId = null): array
    {
        $officeId ??= BranchBookingCalendar::officeIdForViewer();
        $officeOptions = BranchBookingCalendar::optionsForOffice($officeId);
        if ($officeOptions !== []) {
            return $officeOptions;
        }

        if (BranchBookingCalendar::consultantsReady()) {
            return [];
        }

        $keys = array_values(array_diff(
            array_keys(self::CALENDAR_TYPES),
            self::RETIRED_BOOKING_CALENDAR_TYPES
        ));

        return $this->calendarTypeOptionsForKeys($keys);
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string}>
     */
    protected function calendarTypeOptionsForKeys(array $keys): array
    {
        $options = [];
        foreach ($keys as $key) {
            if (! array_key_exists($key, self::CALENDAR_TYPES)) {
                continue;
            }
            $options[] = ['key' => $key, 'label' => self::CALENDAR_TYPES[$key]];
        }

        return $options;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function appointmentsForType(string $calendarType, Request $request): array
    {
        $staff = Auth::user() instanceof Staff ? Auth::user() : null;
        $officeId = BranchBookingCalendar::officeIdForViewer($staff);
        $calendarType = $this->resolveForUi($calendarType, $staff);

        if (! Schema::hasTable('booking_appointments')) {
            return [];
        }

        $query = BookingAppointment::query()->with(['client', 'consultant']);
        BranchBookingCalendar::constrainAppointments($query, $officeId);
        $query->whereHas('consultant', function (Builder $q) use ($calendarType, $officeId) {
            $q->where('calendar_type', $calendarType);
            BranchBookingCalendar::constrainConsultants($q, $officeId);
        });
        $query->whereNotIn('status', ['cancelled', 'no_show']);

        $this->applyDatetimeWindow($query, 'appointment_datetime', $request);

        return $query->orderBy('appointment_datetime')->get()
            ->map(fn (BookingAppointment $appointment) => $this->payloadFromBookingAppointment($appointment))
            ->values()
            ->all();
    }

    /**
     * @return array{today: int, this_week: int, upcoming: int}
     */
    public function statsForType(string $calendarType): array
    {
        $staff = Auth::user() instanceof Staff ? Auth::user() : null;
        $officeId = BranchBookingCalendar::officeIdForViewer($staff);
        $calendarType = $this->resolveForUi($calendarType, $staff);
        $tz = config('app.timezone');
        $today = Carbon::today($tz);
        $weekEnd = $today->copy()->endOfWeek();

        if (! Schema::hasTable('booking_appointments')) {
            return ['today' => 0, 'this_week' => 0, 'upcoming' => 0];
        }

        $base = BookingAppointment::query();
        BranchBookingCalendar::constrainAppointments($base, $officeId);
        $base->whereHas('consultant', function (Builder $q) use ($calendarType, $officeId) {
            $q->where('calendar_type', $calendarType);
            BranchBookingCalendar::constrainConsultants($q, $officeId);
        });
        $base->whereNotIn('status', ['cancelled', 'no_show']);
        $base->where('appointment_datetime', '>=', $today);

        return [
            'today' => (clone $base)->whereDate('appointment_datetime', $today->toDateString())->count(),
            'this_week' => (clone $base)->where('appointment_datetime', '<=', $weekEnd)->count(),
            'upcoming' => (clone $base)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function payloadFromBookingAppointment(BookingAppointment $appointment): array
    {
        $tz = config('app.timezone');
        $start = $appointment->appointment_datetime
            ? $appointment->appointment_datetime->copy()->timezone($tz)
            : Carbon::now($tz);
        $duration = (int) ($appointment->duration_minutes ?: 15);
        if ($duration < 15) {
            $duration = 15;
        }
        $end = $start->copy()->addMinutes($duration);

        $clientName = $this->clientDisplayName($appointment->client)
            ?: trim((string) ($appointment->client_name ?? ''))
            ?: 'Client';
        $status = (string) ($appointment->status ?? 'pending');
        $meetingType = trim((string) ($appointment->meeting_type ?? ''));
        $meetingTypeDisplay = $meetingType !== ''
            ? ucwords(str_replace('_', ' ', $meetingType))
            : 'Appointment';

        return [
            'id' => (string) $appointment->id,
            'booking_appointment_id' => $appointment->id,
            'title' => $clientName.' ('.$meetingTypeDisplay.')',
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
            'appointment_datetime' => $start->toIso8601String(),
            'duration_minutes' => $duration,
            'is_all_day' => false,
            'client_id' => $appointment->client_id,
            'client_id_encoded' => $appointment->client_id
                ? base64_encode(convert_uuencode((string) $appointment->client_id))
                : null,
            'client_name' => $clientName,
            'client_email' => $appointment->client_email ?: $this->clientEmail($appointment->client),
            'client_phone' => $appointment->client_phone,
            'location' => $appointment->location,
            'meeting_type' => $appointment->meeting_type,
            'meeting_type_label' => $meetingTypeDisplay,
            'status' => $status,
            'status_label' => $this->bookingStatusLabel($status),
            'is_paid' => (bool) $appointment->is_paid,
            'payment_status' => $appointment->is_paid ? 'Paid' : 'Free',
            'final_amount' => $appointment->final_amount ?? 0,
            'service_type' => $appointment->service_type,
            'preferred_language' => $appointment->preferred_language ?? 'English',
            'consultant_id' => $appointment->consultant_id,
            'consultant' => $appointment->consultant?->crm_display_label
                ?? $appointment->consultant?->name
                ?? 'Not Assigned',
            'consultant_name_raw' => $appointment->consultant?->name ?? '',
            'consultant_calendar_type' => $appointment->consultant?->calendar_type ?? '',
            'detail_url' => url('/booking/appointments/'.$appointment->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function toFullCalendarEvent(array $row): array
    {
        $status = (string) ($row['status'] ?? 'pending');
        $color = $this->colorForBookingStatus($status);

        return [
            'id' => (string) ($row['id'] ?? ''),
            'title' => (string) ($row['title'] ?? 'Appointment'),
            'start' => $row['starts_at'] ?? $row['appointment_datetime'] ?? null,
            'end' => $row['ends_at'] ?? null,
            'allDay' => false,
            'color' => $color,
            'contrastColor' => $status === 'pending' ? '#1A2C40' : '#fff',
            'className' => 'event-appointment event-status-'.$status,
            'url' => (string) ($row['detail_url'] ?? ''),
            'extendedProps' => $row,
        ];
    }

    protected function applyDatetimeWindow(Builder $query, string $column, Request $request): void
    {
        $tz = config('app.timezone');
        $floor = Carbon::today($tz)->startOfDay();

        if ($request->boolean('upcoming')) {
            $horizon = $floor->copy()->addMonths(6)->endOfDay();
            $query->where($column, '>=', $floor)->where($column, '<=', $horizon);

            return;
        }

        try {
            $rangeStart = $request->filled('start')
                ? Carbon::parse((string) $request->get('start'), $tz)
                : $floor->copy();
        } catch (Exception) {
            $rangeStart = $floor->copy();
        }

        if ($rangeStart->lt($floor)) {
            $rangeStart = $floor->copy();
        }

        $query->where($column, '>=', $rangeStart);

        if ($request->filled('end')) {
            try {
                $rangeEnd = Carbon::parse((string) $request->get('end'), $tz);
                $query->where($column, '<', $rangeEnd);
            } catch (Exception) {
                // Ignore invalid end; keep open-ended from start.
            }
        }
    }

    protected function clientDisplayName(?Admin $client): ?string
    {
        if (! $client) {
            return null;
        }

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        return $name !== '' ? $name : ($client->client_id ?? 'Client #'.$client->id);
    }

    protected function clientEmail(?Admin $client): ?string
    {
        if (! $client) {
            return null;
        }

        $email = trim((string) ($client->email ?? ''));

        return $email !== '' ? $email : null;
    }

    protected function bookingStatusLabel(string $status): string
    {
        return BookingAppointmentStatus::label($status);
    }

    protected function colorForBookingStatus(string $status): string
    {
        return BookingAppointmentStatus::color($status);
    }
}
