<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\ClientMatter;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class BranchOffice
{
    /**
     * @return Collection<int, Branch>
     */
    public static function dropdownOffices(): Collection
    {
        if (! Schema::hasTable('branches')) {
            return collect();
        }

        return Branch::query()->orderBy('office_name')->get();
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

    public static function defaultOfficeIdForStaff(?Staff $staff): ?int
    {
        $staffOfficeId = (int) ($staff?->office_id ?? 0);
        if ($staffOfficeId > 0 && Branch::query()->whereKey($staffOfficeId)->exists()) {
            return $staffOfficeId;
        }

        return self::melbourneId();
    }

    public static function defaultOfficeIdForLead(?Admin $lead, ?Staff $staff): ?int
    {
        $leadOfficeId = (int) ($lead?->office_id ?? 0);
        if ($leadOfficeId > 0 && Branch::query()->whereKey($leadOfficeId)->exists()) {
            return $leadOfficeId;
        }

        return self::defaultOfficeIdForStaff($staff);
    }

    public static function officeName(?int $officeId): string
    {
        if ($officeId === null || $officeId <= 0) {
            return 'No office';
        }

        $name = Branch::query()->whereKey($officeId)->value('office_name');

        return $name !== null && $name !== '' ? (string) $name : 'Office '.$officeId;
    }

    public static function isIncompleteMatterOffice(?int $officeId): bool
    {
        if ($officeId === null || $officeId <= 0) {
            return true;
        }

        if ($officeId === 4) {
            return true;
        }

        $branch = Branch::query()->find($officeId);
        if (! $branch) {
            return true;
        }

        $name = strtoupper(trim((string) $branch->office_name));

        return in_array($name, ['INDIA', 'REMOTE'], true);
    }

    /**
     * First matter on conversion takes the lead branch when the lead has one.
     */
    public static function officeIdForConvertedLeadMatter(?Admin $record, mixed $formOfficeId, ?Staff $staff): ?int
    {
        if ($record) {
            $leadOfficeId = (int) ($record->office_id ?? 0);
            $existingMatterCount = ClientMatter::query()->where('client_id', $record->id)->count();
            if ($existingMatterCount === 0 && $leadOfficeId > 0) {
                return $leadOfficeId;
            }
        }

        if ($formOfficeId !== null && $formOfficeId !== '') {
            return (int) $formOfficeId;
        }

        return self::defaultOfficeIdForStaff($staff);
    }

    /**
     * @return Collection<int, Staff>
     */
    public static function principalCandidates(?int $branchId): Collection
    {
        if ($branchId === null || $branchId <= 0 || ! Schema::hasTable('staff')) {
            return collect();
        }

        return Staff::query()
            ->where('status', 1)
            ->where('is_migration_agent', 1)
            ->where('office_id', $branchId)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);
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

    public static function staffDisplayName(?Staff $staff): string
    {
        if (! $staff) {
            return '';
        }

        return trim($staff->first_name.' '.$staff->last_name);
    }
}
