<?php

namespace App\Support;

use App\Models\AppointmentConsultant;
use App\Models\BookingAppointment;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BranchBookingCalendar
{
    /**
     * @var list<string>
     */
    public const RETIRED_TYPES = ['paid'];

    public static function officeIdForStaff(?Staff $staff): ?int
    {
        return BranchOffice::defaultOfficeIdForStaff($staff);
    }

    public static function officeIdForViewer(?Staff $staff = null): ?int
    {
        if ($staff === null) {
            try {
                $user = Auth::user();
                $staff = $user instanceof Staff ? $user : null;
            } catch (\Throwable) {
                $staff = null;
            }
        }

        try {
            return self::officeIdForStaff($staff);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function viewerCanManageCalendars(?Staff $staff): bool
    {
        if (! $staff) {
            return false;
        }

        return in_array((int) ($staff->role ?? 0), [1, 12], true)
            || (bool) ($staff->grant_super_admin_access ?? false);
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function optionsForOffice(?int $officeId): array
    {
        if (! self::consultantsReady() || $officeId === null) {
            return [];
        }

        $options = [];
        $seen = [];

        $query = AppointmentConsultant::query()
            ->active()
            ->where('office_id', $officeId)
            ->orderBy('id');

        if (Schema::hasColumn('appointment_consultants', 'show_in_filter')) {
            $query->shownInFilter();
        }

        $consultants = $query->get();

        foreach ($consultants as $consultant) {
            $type = strtolower(trim((string) $consultant->calendar_type));
            if ($type === '' || in_array($type, self::RETIRED_TYPES, true) || isset($seen[$type])) {
                continue;
            }

            $seen[$type] = true;
            $options[] = [
                'key' => $type,
                'label' => self::labelForConsultant($consultant),
            ];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function typeKeysForOffice(?int $officeId): array
    {
        return array_column(self::optionsForOffice($officeId), 'key');
    }

    public static function officeHasType(?int $officeId, string $type): bool
    {
        $type = strtolower(trim($type));

        return $type !== '' && in_array($type, self::typeKeysForOffice($officeId), true);
    }

    public static function defaultTypeForOffice(?int $officeId, ?string $preferred = null): string
    {
        $keys = self::typeKeysForOffice($officeId);
        $preferred = strtolower(trim((string) $preferred));

        if ($preferred !== '' && in_array($preferred, $keys, true)) {
            return $preferred;
        }

        return $keys[0] ?? 'jrp';
    }

    public static function labelForType(?int $officeId, string $type): string
    {
        foreach (self::optionsForOffice($officeId) as $option) {
            if ($option['key'] === $type) {
                return $option['label'];
            }
        }

        return ucfirst(str_replace('_', ' ', $type));
    }

    /**
     * @param  Builder<BookingAppointment>  $query
     * @return Builder<BookingAppointment>
     */
    public static function constrainAppointments(Builder $query, ?int $officeId): Builder
    {
        if ($officeId === null || ! Schema::hasColumn('booking_appointments', 'office_id')) {
            return $query;
        }

        return $query->where('booking_appointments.office_id', $officeId);
    }

    /**
     * @param  Builder<AppointmentConsultant>  $query
     * @return Builder<AppointmentConsultant>
     */
    public static function constrainConsultants(Builder $query, ?int $officeId): Builder
    {
        if ($officeId === null || ! Schema::hasColumn('appointment_consultants', 'office_id')) {
            return $query;
        }

        return $query->where('appointment_consultants.office_id', $officeId);
    }

    public static function appointmentBelongsToOffice(BookingAppointment $appointment, ?int $officeId): bool
    {
        if ($officeId === null || ! Schema::hasColumn('booking_appointments', 'office_id')) {
            return true;
        }

        $appointmentOfficeId = (int) ($appointment->office_id ?? 0);
        if ($appointmentOfficeId <= 0 && $appointment->consultant) {
            $appointmentOfficeId = (int) ($appointment->consultant->office_id ?? 0);
        }

        return $appointmentOfficeId === $officeId;
    }

    public static function consultantBelongsToOffice(?AppointmentConsultant $consultant, ?int $officeId): bool
    {
        if ($consultant === null || $officeId === null || ! Schema::hasColumn('appointment_consultants', 'office_id')) {
            return $consultant !== null;
        }

        return (int) ($consultant->office_id ?? 0) === $officeId;
    }

    public static function createForOffice(int $officeId, string $name, ?string $email = null): AppointmentConsultant
    {
        $location = BranchOffice::checkInSlugForOfficeId($officeId) ?? 'melbourne';

        $attributes = [
            'name' => $name,
            'email' => $email,
            'calendar_type' => self::uniqueTypeForOffice($officeId, $name),
            'location' => $location,
            'office_id' => $officeId,
            'is_active' => true,
        ];

        if (Schema::hasColumn('appointment_consultants', 'show_in_filter')) {
            $attributes['show_in_filter'] = true;
        }

        return AppointmentConsultant::query()->create($attributes);
    }

    public static function uniqueTypeForOffice(int $officeId, string $name): string
    {
        $base = Str::slug($name, '_');
        $base = $base !== '' ? substr($base, 0, 50) : 'calendar';
        $type = $base;
        $suffix = 2;

        while (self::typeExistsOnOffice($officeId, $type)) {
            $type = substr($base, 0, 50).'_'.$suffix;
            $suffix++;
        }

        return $type;
    }

    public static function consultantsReady(): bool
    {
        try {
            return Schema::hasTable('appointment_consultants')
                && Schema::hasColumn('appointment_consultants', 'office_id');
        } catch (\Throwable) {
            return false;
        }
    }

    protected static function typeExistsOnOffice(int $officeId, string $type): bool
    {
        if (! self::consultantsReady()) {
            return false;
        }

        return AppointmentConsultant::query()
            ->where('office_id', $officeId)
            ->where('calendar_type', $type)
            ->exists();
    }

    protected static function labelForConsultant(AppointmentConsultant $consultant): string
    {
        $name = trim((string) $consultant->name);
        if ($name !== '') {
            return $name;
        }

        return $consultant->calendar_type_display;
    }
}
