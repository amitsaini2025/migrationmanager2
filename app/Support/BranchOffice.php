<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\ClientMatter;
use App\Models\Document;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class BranchOffice
{
    /**
     * @return Collection<int, Branch>
     */
    public static function dropdownOffices(): Collection
    {
        return self::workingOffices();
    }

    /**
     * Working branches are every office except India and Remote.
     *
     * @return Collection<int, Branch>
     */
    public static function workingOffices(): Collection
    {
        if (! Schema::hasTable('branches')) {
            return collect();
        }

        return Branch::query()
            ->orderBy('office_name')
            ->get()
            ->filter(fn (Branch $branch) => self::isWorkingOfficeName((string) $branch->office_name))
            ->values();
    }

    /**
     * @return list<int>
     */
    public static function workingOfficeIds(): array
    {
        return self::workingOffices()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array<int, string>
     */
    public static function officeNameMap(): array
    {
        if (! Schema::hasTable('branches')) {
            return [];
        }

        return Branch::query()
            ->pluck('office_name', 'id')
            ->map(fn ($name) => (string) $name)
            ->all();
    }

    /**
     * @return list<int|string>
     */
    public static function workingOfficeRule(): array
    {
        return ['required', 'integer', Rule::in(self::workingOfficeIds())];
    }

    public static function melbourneId(): ?int
    {
        if (! Schema::hasTable('branches')) {
            return null;
        }

        $id = Branch::query()
            ->whereRaw('UPPER(office_name) = ?', ['MELBOURNE'])
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    public static function adelaideId(): ?int
    {
        return self::officeIdByName('ADELAIDE');
    }

    public static function sydneyId(): ?int
    {
        return self::officeIdByName('SYDNEY');
    }

    public static function officeIdByName(string $officeName): ?int
    {
        if (! Schema::hasTable('branches')) {
            return null;
        }

        $id = Branch::query()
            ->whereRaw('UPPER(office_name) = ?', [strtoupper(trim($officeName))])
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Booked office owns the appointment. Phone and video bookings follow the same location.
     */
    public static function officeIdFromAppointmentLocation(mixed $location): ?int
    {
        $normalized = strtolower(trim((string) $location));
        if ($normalized === 'adelaide') {
            return self::adelaideId() ?? self::melbourneId();
        }

        if ($normalized === 'sydney') {
            return self::sydneyId() ?? self::melbourneId();
        }

        return self::melbourneId();
    }

    /**
     * Public check-in URL slug for a working branch.
     */
    public static function checkInSlugForOfficeId(?int $officeId): ?string
    {
        if (! self::isWorkingOfficeId($officeId) || ! Schema::hasTable('branches')) {
            return null;
        }

        $name = strtolower(trim((string) Branch::query()->whereKey($officeId)->value('office_name')));

        return in_array($name, ['melbourne', 'adelaide', 'sydney'], true) ? $name : null;
    }

    public static function officeIdFromCheckInSlug(mixed $slug): ?int
    {
        $normalized = strtolower(trim((string) $slug));

        return match ($normalized) {
            'melbourne' => self::melbourneId(),
            'adelaide' => self::adelaideId(),
            'sydney' => self::sydneyId(),
            default => null,
        };
    }

    public static function checkInOfficeIdForStaff(?Staff $staff): ?int
    {
        return self::defaultOfficeIdForStaff($staff);
    }

    public static function viewerCanInspectAllCheckIns(?Staff $staff): bool
    {
        if (! $staff) {
            return false;
        }

        return (int) ($staff->role ?? 0) === 1
            || (bool) ($staff->grant_super_admin_access ?? false);
    }

    /**
     * Office used when listing or acting on check-ins. Super admin may pass a
     * requested office, or null to inspect every branch.
     */
    public static function checkInOfficeFilterForViewer(?Staff $staff, mixed $requestedOffice = null): ?int
    {
        if (! Schema::hasTable('branches')) {
            return null;
        }

        if (self::viewerCanInspectAllCheckIns($staff)) {
            $requested = ($requestedOffice !== null && trim((string) $requestedOffice) !== '')
                ? (int) $requestedOffice
                : 0;

            return self::isWorkingOfficeId($requested) ? $requested : null;
        }

        return self::checkInOfficeIdForStaff($staff);
    }

    public static function resolvedCheckInOfficeId(mixed $officeId): ?int
    {
        return self::officeIdOrMelbourne($officeId);
    }

    public static function viewerCanAccessCheckInOffice(?Staff $staff, mixed $officeId): bool
    {
        if (! Schema::hasTable('branches')) {
            return true;
        }

        if (self::viewerCanInspectAllCheckIns($staff)) {
            return true;
        }

        $viewerOfficeId = self::checkInOfficeIdForStaff($staff);
        $visitOfficeId = self::resolvedCheckInOfficeId($officeId);

        return $viewerOfficeId !== null && $visitOfficeId !== null && $viewerOfficeId === $visitOfficeId;
    }

    public static function receptionStaffIdForOffice(?int $officeId): ?int
    {
        $configuredId = (int) config('constants.reception_user_id', 0);
        if ($configuredId > 0 && Schema::hasTable('staff')) {
            $configured = Staff::query()->whereKey($configuredId)->first(['id', 'office_id']);
            if ($configured && ($officeId === null || (int) $configured->office_id === (int) $officeId)) {
                return (int) $configured->id;
            }
        }

        if ($officeId === null || ! Schema::hasTable('staff') || ! Schema::hasColumn('staff', 'office_id')) {
            return $configuredId > 0 ? $configuredId : null;
        }

        $branchReceptionId = Staff::query()
            ->where('status', 1)
            ->where('office_id', $officeId)
            ->where('role', 14)
            ->orderBy('id')
            ->value('id');

        return $branchReceptionId ? (int) $branchReceptionId : null;
    }

    public static function officeIdFromCheckInPayload(array $payload): ?int
    {
        $officeId = isset($payload['office_id']) ? (int) $payload['office_id'] : 0;
        if (self::isWorkingOfficeId($officeId)) {
            return $officeId;
        }

        foreach (['office', 'location', 'branch'] as $key) {
            $value = strtolower(trim((string) ($payload[$key] ?? '')));
            if ($value === '') {
                continue;
            }

            if (ctype_digit($value) && self::isWorkingOfficeId((int) $value)) {
                return (int) $value;
            }

            $namedId = self::officeIdByName($value);
            if (self::isWorkingOfficeId($namedId)) {
                return $namedId;
            }
        }

        return self::melbourneId();
    }

    public static function assignAppointmentOfficeFromLocation(object $model): void
    {
        $table = method_exists($model, 'getTable') ? (string) $model->getTable() : '';
        if ($table === '' || ! Schema::hasColumn($table, 'office_id')) {
            return;
        }

        $resolved = self::officeIdFromAppointmentLocation($model->location ?? null);
        if ($resolved !== null) {
            $model->office_id = $resolved;
        }
    }

    public static function defaultOfficeIdForStaff(?Staff $staff): ?int
    {
        $staffOfficeId = (int) ($staff?->office_id ?? 0);
        if (self::isWorkingOfficeId($staffOfficeId)) {
            return $staffOfficeId;
        }

        return self::melbourneId();
    }

    public static function defaultOfficeIdForLead(?Admin $lead, ?Staff $staff): ?int
    {
        $leadOfficeId = (int) ($lead?->office_id ?? 0);
        if (self::isWorkingOfficeId($leadOfficeId)) {
            return $leadOfficeId;
        }

        return self::defaultOfficeIdForStaff($staff);
    }

    public static function officeName(?int $officeId, ?array $officeNames = null): string
    {
        if ($officeId === null || $officeId <= 0) {
            return 'No office';
        }

        $names = $officeNames ?? self::officeNameMap();
        $name = $names[$officeId] ?? null;

        return $name !== null && $name !== '' ? (string) $name : 'Office '.$officeId;
    }

    public static function isWorkingOfficeId(?int $officeId): bool
    {
        if ($officeId === null || $officeId <= 0 || ! Schema::hasTable('branches')) {
            return false;
        }

        $name = Branch::query()->whereKey($officeId)->value('office_name');
        if ($name === null) {
            return false;
        }

        return self::isWorkingOfficeName((string) $name);
    }

    public static function isWorkingOfficeName(string $officeName): bool
    {
        return ! in_array(strtoupper(trim($officeName)), ['INDIA', 'REMOTE'], true);
    }

    public static function isIncompleteMatterOffice(?int $officeId): bool
    {
        if ($officeId === null || $officeId <= 0) {
            return true;
        }

        if ($officeId === 4) {
            return true;
        }

        return ! self::isWorkingOfficeId($officeId);
    }

    public static function isIncompleteLeadOffice(?int $officeId): bool
    {
        return ! self::isWorkingOfficeId($officeId);
    }

    /**
     * Keep a working branch. Anything undefined or closed defaults to Melbourne.
     */
    public static function officeIdOrMelbourne(mixed $officeId): ?int
    {
        $id = ($officeId !== null && $officeId !== '') ? (int) $officeId : 0;
        if (self::isWorkingOfficeId($id)) {
            return $id;
        }

        return self::melbourneId();
    }

    public static function assignMelbourneIfOfficeUndefined(object $model, string $column = 'office_id'): void
    {
        $table = method_exists($model, 'getTable') ? (string) $model->getTable() : '';
        if ($table === '' || ! Schema::hasColumn($table, $column)) {
            return;
        }

        $resolved = self::officeIdOrMelbourne($model->{$column} ?? null);
        if ($resolved !== null) {
            $model->{$column} = $resolved;
        }
    }

    /**
     * @return array<string, int>
     */
    public static function backfillUndefinedOfficesToMelbourne(): array
    {
        $melbourneId = self::melbourneId();
        if ($melbourneId === null) {
            return [];
        }

        $workingIds = self::workingOfficeIds();
        $counts = [];

        foreach (['staff', 'admins', 'client_matters', 'documents', 'client_access_grants'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'office_id')) {
                continue;
            }

            $counts[$table] = DB::table($table)
                ->where(function ($query) use ($workingIds) {
                    $query->whereNull('office_id')
                        ->orWhere('office_id', 0)
                        ->orWhere('office_id', 4);
                    if ($workingIds !== []) {
                        $query->orWhereNotIn('office_id', $workingIds);
                    }
                })
                ->update(['office_id' => $melbourneId]);
        }

        if (Schema::hasTable('checkin_logs') && Schema::hasColumn('checkin_logs', 'office')) {
            $counts['checkin_logs'] = DB::table('checkin_logs')
                ->where(function ($query) use ($workingIds) {
                    $query->whereNull('office')
                        ->orWhere('office', 0)
                        ->orWhere('office', 4);
                    if ($workingIds !== []) {
                        $query->orWhereNotIn('office', $workingIds);
                    }
                })
                ->update(['office' => $melbourneId]);
        }

        return $counts;
    }

    /**
     * Conversion uses the office chosen on the form, then the lead branch, then the staff default.
     */
    public static function officeIdForConvertedLeadMatter(?Admin $record, mixed $formOfficeId, ?Staff $staff): ?int
    {
        if ($formOfficeId !== null && $formOfficeId !== '') {
            return (int) $formOfficeId;
        }

        if ($record) {
            $leadOfficeId = (int) ($record->office_id ?? 0);
            $existingMatterCount = ClientMatter::query()->where('client_id', $record->id)->count();
            if ($existingMatterCount === 0 && self::isWorkingOfficeId($leadOfficeId)) {
                return $leadOfficeId;
            }
        }

        return self::defaultOfficeIdForStaff($staff);
    }

    /**
     * @return Collection<int, Staff>
     */
    public static function principalCandidates(?int $branchId, ?int $currentPrincipalId = null): Collection
    {
        if ($branchId === null || $branchId <= 0 || ! Schema::hasTable('staff')) {
            return collect();
        }

        $candidates = Staff::query()
            ->where('status', 1)
            ->where('is_migration_agent', 1)
            ->where('office_id', $branchId)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);

        if ($currentPrincipalId && ! $candidates->contains('id', $currentPrincipalId)) {
            $current = Staff::query()->find($currentPrincipalId, ['id', 'first_name', 'last_name', 'email']);
            if ($current) {
                $candidates->prepend($current);
            }
        }

        return $candidates->values();
    }

    public static function isValidPrincipal(?int $staffId, ?int $branchId): bool
    {
        if ($staffId === null || $staffId <= 0) {
            return true;
        }

        if ($branchId === null || $branchId <= 0) {
            return false;
        }

        return Staff::query()
            ->whereKey($staffId)
            ->where('status', 1)
            ->where('is_migration_agent', 1)
            ->where('office_id', $branchId)
            ->exists();
    }

    public static function principalNeedsReplacement(?int $staffId, ?int $branchId): bool
    {
        if ($staffId === null || $staffId <= 0) {
            return false;
        }

        return ! self::isValidPrincipal($staffId, $branchId);
    }

    public static function staffDisplayName(?Staff $staff): string
    {
        if (! $staff) {
            return '';
        }

        return trim($staff->first_name.' '.$staff->last_name);
    }

    public static function assignLeadOfficeIfMissing(Admin $lead, ?int $officeId = null): void
    {
        if (! Schema::hasColumn('admins', 'office_id')) {
            return;
        }

        if ((int) ($lead->office_id ?? 0) > 0) {
            return;
        }

        $lead->office_id = $officeId && self::isWorkingOfficeId($officeId)
            ? $officeId
            : self::melbourneId();
        $lead->save();
    }

    public static function deleteBlockReason(int $branchId): ?string
    {
        if ($branchId <= 0 || ! Schema::hasTable('branches') || ! Branch::query()->whereKey($branchId)->exists()) {
            return 'Branch not found.';
        }

        if (Schema::hasTable('staff') && Schema::hasColumn('staff', 'office_id')
            && Staff::query()->where('office_id', $branchId)->exists()) {
            return 'This branch still has staff assigned. Move those staff first.';
        }

        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'office_id')
            && Admin::query()->where('office_id', $branchId)->exists()) {
            return 'This branch still has leads or clients assigned. Move those records first.';
        }

        if (Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')
            && ClientMatter::query()->where('office_id', $branchId)->exists()) {
            return 'This branch still has matters assigned. Move those matters first.';
        }

        if (Schema::hasTable('documents') && Schema::hasColumn('documents', 'office_id')
            && Document::query()->where('office_id', $branchId)->exists()) {
            return 'This branch still has documents assigned. Move those documents first.';
        }

        return null;
    }
}
